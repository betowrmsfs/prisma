<?php
/**
 * PRISMA - Preenchimento / Geração de Cartões Resposta em PDF
 * Caminho: /prisma/paginas/simulados/gerar.php
 * Estilos: /prisma/estilos/gerar.css
 * Scripts: /prisma/scripts/gerar.js
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetGerar')) {
    function assetGerar(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

// Aumentar limites para processamento em lote
set_time_limit(600);
ini_set('memory_limit', '1024M');

$baseDir = __DIR__;
$pastaEntrada = $baseDir . '/pdfs_originais/';
$pastaSaida   = $baseDir . '/pdfs_prontos/';

// Endpoint para gravar o PDF escolhido pelo usuário em /prisma/paginas/simulados/pdfs_originais/
if (isset($_GET['acao']) && $_GET['acao'] === 'gravar_pdf') {
    if (ob_get_level()) {
        while (ob_get_level()) {
            ob_end_clean();
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    header('X-Accel-Buffering: no');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['pdf_cartao'])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensagem' => 'Nenhum arquivo PDF enviado.']);
        exit;
    }

    $arquivoUpload = $_FILES['pdf_cartao'];
    if ($arquivoUpload['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensagem' => 'Erro no upload do arquivo (código ' . (int)$arquivoUpload['error'] . ').']);
        exit;
    }

    $nomeOriginal = basename((string) $arquivoUpload['name']);
    $ext = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));
    if ($ext !== 'pdf') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensagem' => 'Apenas arquivos com extensão .pdf são permitidos.']);
        exit;
    }

    if (!is_dir($pastaEntrada) && !mkdir($pastaEntrada, 0777, true)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'mensagem' => 'Não foi possível criar a pasta pdfs_originais.']);
        exit;
    }

    $nomeSeguro = preg_replace('/[^A-Za-z0-9._-]/', '_', $nomeOriginal);
    if ($nomeSeguro === '' || strtolower(pathinfo($nomeSeguro, PATHINFO_EXTENSION)) !== 'pdf') {
        $nomeSeguro = 'cartao_' . time() . '.pdf';
    }

    $destino = $pastaEntrada . $nomeSeguro;
    if (!move_uploaded_file($arquivoUpload['tmp_name'], $destino)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'mensagem' => 'Falha ao gravar o PDF em pdfs_originais/.']);
        exit;
    }

    echo json_encode(['ok' => true, 'arquivo' => $nomeSeguro]);
    exit;
}

$vendorAutoload = null;
foreach ([
    $baseDir . '/vendor/autoload.php',
    dirname($baseDir, 1) . '/vendor/autoload.php',
    dirname($baseDir, 2) . '/vendor/autoload.php',
    dirname($baseDir, 3) . '/vendor/autoload.php'
] as $candidato) {
    if (file_exists($candidato)) {
        $vendorAutoload = $candidato;
        break;
    }
}
if ($vendorAutoload !== null) {
    require_once $vendorAutoload;
}

use setasign\Fpdi\Fpdi;
use Smalot\PdfParser\Parser;

if (!class_exists('MyFpdi') && class_exists(Fpdi::class)) {
    class MyFpdi extends Fpdi
    {
        // Elipse/círculo com 4 curvas de Bézier (aproximação padrão, kappa = 0.5523)
        function Ellipse($x, $y, $rx, $ry, $style = 'D') {
            $op = ($style === 'F') ? 'f' : (($style === 'FD' || $style === 'DF') ? 'B' : 'S');
            $kp = 4 / 3 * (M_SQRT2 - 1);
            $lx = $kp * $rx;
            $ly = $kp * $ry;
            $k  = $this->k;
            $h  = $this->h;
            $c = function ($px, $py) use ($k, $h) {
                return sprintf('%.3F %.3F', $px * $k, ($h - $py) * $k);
            };
            $this->_out($c($x + $rx, $y) . ' m');
            $this->_out($c($x + $rx, $y - $ly) . ' ' . $c($x + $lx, $y - $ry) . ' ' . $c($x, $y - $ry) . ' c');
            $this->_out($c($x - $lx, $y - $ry) . ' ' . $c($x - $rx, $y - $ly) . ' ' . $c($x - $rx, $y) . ' c');
            $this->_out($c($x - $rx, $y + $ly) . ' ' . $c($x - $lx, $y + $ry) . ' ' . $c($x, $y + $ry) . ' c');
            $this->_out($c($x + $lx, $y + $ry) . ' ' . $c($x + $rx, $y + $ly) . ' ' . $c($x + $rx, $y) . ' c ' . $op);
        }
    }
}

// Deslocamento global de todas as marcações (1 px = 0,3528 mm a 72 dpi)
// Y negativo = sobe 80 px; X negativo = esquerda 40 px
if (!defined('OFFSET_X_MM')) define('OFFSET_X_MM', -40 * 0.3528);
if (!defined('OFFSET_Y_MM')) define('OFFSET_Y_MM', -80 * 0.3528);

// RA: centro REAL de cada círculo da grade (medido na imagem da grade, que é idêntica em todas as páginas)
// Valores em mm, absolutos na página (sem OFFSET global). Colunas = dígitos 0 a 9; linhas = 1º ao 8º dígito do RA.
if (!defined('RA_COLUNAS_X_MM')) define('RA_COLUNAS_X_MM', [17.39, 24.25, 31.00, 37.60, 44.35, 50.75, 57.67, 64.36, 70.97, 77.76]);
if (!defined('RA_LINHAS_Y_MM'))  define('RA_LINHAS_Y_MM',  [48.92, 56.46, 63.90, 71.42, 78.96, 86.58, 94.13, 101.71]);

// Configurações Base
if (!defined('RA_FIRST_X_MM')) define('RA_FIRST_X_MM', 29.40);
if (!defined('RA_FIRST_Y_MM')) define('RA_FIRST_Y_MM', 76.90);
if (!defined('RA_COL_SPACING_MM')) define('RA_COL_SPACING_MM', 11.02);
if (!defined('RA_ROW_SPACING_MM')) define('RA_ROW_SPACING_MM', 4.51);

// Raio com 15% acumulado de aumento sobre o original (1.5 * 1.05 * 1.10 = 1.7325)
if (!defined('RA_BUBBLE_RADIUS_MM')) define('RA_BUBBLE_RADIUS_MM', 1.7325);

// Ajuste acumulado: (31.75 + 1.06) - 0.35 para X (Esquerda)
// Ajuste acumulado: (-31.75 - 1.06) + 0.35 para Y (Baixo)
$ajusteFinalX = 32.46;
$ajusteFinalY = -32.46;

$colunaUltimoCirculo = RA_FIRST_X_MM + (9 * RA_COL_SPACING_MM);

// CADERNO (Mantido inalterado)
if (!defined('CADERNO_X_BASE')) define('CADERNO_X_BASE', $colunaUltimoCirculo + $ajusteFinalX + 0.35);
if (!defined('CADERNO_Y_BASE')) define('CADERNO_Y_BASE', (RA_FIRST_Y_MM + (4 * RA_ROW_SPACING_MM) + 32.0 + $ajusteFinalY) - 11.66 + 1.77 + 14.13 - 3.53 - 0.35);
if (!defined('CADERNO_H_SPACING')) define('CADERNO_H_SPACING', RA_COL_SPACING_MM);

// LINGUA: círculos abaixo de I, E, S (posição absoluta medida no PDF, em mm, sem OFFSET global)
// I = 1º círculo (1-Inglês), E = 2º círculo (2-Espanhol), S = 3º círculo (3-Sem língua)
if (!defined('LINGUA_CIRCULOS_X_MM')) define('LINGUA_CIRCULOS_X_MM', [151.22, 157.92, 164.66]);
if (!defined('LINGUA_CIRCULO_Y_MM')) define('LINGUA_CIRCULO_Y_MM', 92.73);

// SERIE / SALA (Movido 1 pixel [~0.35 mm] para a esquerda na horizontal)
if (!defined('SERIE_X_BASE')) define('SERIE_X_BASE', $colunaUltimoCirculo + $ajusteFinalX + 0.35 - 0.35);
if (!defined('SERIE_Y_BASE')) define('SERIE_Y_BASE', (RA_FIRST_Y_MM + (5 * RA_ROW_SPACING_MM) + 32.0 + $ajusteFinalY) - 28.25 + 8.83 + 1.77);
if (!defined('SERIE_H_SPACING')) define('SERIE_H_SPACING', RA_COL_SPACING_MM);

if (!function_exists('desenharBolha')) {
    function desenharBolha($pdf, $x, $y) {
        $pdf->Ellipse($x + OFFSET_X_MM, $y + OFFSET_Y_MM, RA_BUBBLE_RADIUS_MM, RA_BUBBLE_RADIUS_MM, 'F');
    }
}

if (!function_exists('preencherBolhasRA')) {
    function preencherBolhasRA($pdf, $ra) {
        $ra = preg_replace('/\D/', '', $ra); $ra = str_pad(substr($ra, -8), 8, '0', STR_PAD_LEFT);
        $pdf->SetFillColor(0, 0, 0);
        for ($linha = 0; $linha < 8; $linha++) {
            $digito = (int)$ra[$linha];
            $x = RA_COLUNAS_X_MM[$digito];
            $y = RA_LINHAS_Y_MM[$linha];
            // Desenho direto (sem OFFSET_X_MM / OFFSET_Y_MM), pois as coordenadas já são as reais do PDF
            $pdf->Ellipse($x, $y, RA_BUBBLE_RADIUS_MM, RA_BUBBLE_RADIUS_MM, 'F');
        }
    }
}

if (!function_exists('preencherLingua')) {
    function preencherLingua($pdf, $opcao) {
        // 1 = 1º círculo (abaixo de I), 2 = 2º círculo (abaixo de E), 3 = 3º círculo (abaixo de S)
        if ($opcao < 1 || $opcao > 3) return;
        $x = LINGUA_CIRCULOS_X_MM[$opcao - 1];
        $pdf->SetFillColor(0, 0, 0);
        // Desenho direto (sem OFFSET_X_MM / OFFSET_Y_MM), pois as coordenadas já são as reais do PDF
        $pdf->Ellipse($x, LINGUA_CIRCULO_Y_MM, RA_BUBBLE_RADIUS_MM, RA_BUBBLE_RADIUS_MM, 'F');
    }
}

if (!function_exists('preencherCaderno')) {
    function preencherCaderno($pdf, $numero) {
        $x = CADERNO_X_BASE + (($numero - 1) * CADERNO_H_SPACING);
        $pdf->SetFillColor(0, 0, 0);
        desenharBolha($pdf, $x, CADERNO_Y_BASE);
    }
}

if (!function_exists('preencherSerie')) {
    function preencherSerie($pdf, $sala) {
        $sala = trim($sala);
        if (!empty($sala)) {
            $primeiroCaractere = (int)substr($sala, 0, 1);
            if ($primeiroCaractere >= 1 && $primeiroCaractere <= 3) {
                $x = SERIE_X_BASE + (($primeiroCaractere - 1) * SERIE_H_SPACING);
                $pdf->SetFillColor(0, 0, 0);
                desenharBolha($pdf, $x, SERIE_Y_BASE);
            }
        }
    }
}

function executarProcessamentoGabaritos(string $pastaEntrada, string $pastaSaida, string $arquivoAlvo = ''): string {
    if (ob_get_level()) {
        while (ob_get_level()) {
            ob_end_flush();
        }
    }

    ob_start();
    echo "<h3>Iniciando processamento dos gabaritos...</h3>";
    echo str_repeat(' ', 1024);
    flush();

    if (!is_dir($pastaSaida)) {
        mkdir($pastaSaida, 0777, true);
    }

    $parser = new Parser();
    $arquivos = [];

    if ($arquivoAlvo !== '') {
        $nomeLimpo = basename($arquivoAlvo);
        $caminhoAlvo = rtrim($pastaEntrada, '/\\') . '/' . $nomeLimpo;
        if (is_file($caminhoAlvo)) {
            $arquivos = [$caminhoAlvo];
        }
    }

    if (empty($arquivos)) {
        echo "Nenhum arquivo PDF encontrado para processar.<br>";
    }

    foreach ($arquivos as $caminhoPdf) {
        $nomeArquivo = basename($caminhoPdf);
        echo "Lendo arquivo: <strong>{$nomeArquivo}</strong>...<br>";
        flush();

        $pdf = new MyFpdi();
        $pageCount = $pdf->setSourceFile($caminhoPdf);
        $pagesText = $parser->parseFile($caminhoPdf)->getPages();

        for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
            $textoPagina = $pagesText[$pageNo - 1]->getText();

            // Normaliza o texto extraído (espaços/quebras/tabs variam conforme o PDF)
            $textoPagina = str_replace("\xC2\xA0", ' ', $textoPagina); // NBSP
            $textoPagina = preg_replace('/[ \t]+/u', ' ', $textoPagina);

            // RA: o PDF traz "RA:" seguido (em outra linha) de 8 dígitos.
            // O lookbehind evita casar o "RA:" final de "Estrangeira:".
            preg_match('/(?<![A-Za-zÀ-ÿ])RA\s*:\s*(\d{8})(?!\d)/u', $textoPagina, $mRA);
            // Língua: o PDF traz o cabeçalho "Língua" e, na linha de baixo, o valor (ex.: "1-Inglês").
            // O texto extraído fica assim: "Sala: Língua \n1-EM-5401C 1-Inglês"
            // -> pega o 1º dígito do valor (1 = I, 2 = E, 3 = S)
            $opcaoLingua = 0;
            if (preg_match('/(?<![\d-])([123])\s*-\s*(?:INGL|ESPANH|SEM\s+L)/iu', $textoPagina, $mLingua)) {
                $opcaoLingua = (int)$mLingua[1];
            } elseif (preg_match('/L[ÍI]NGUA[^\n]*\n[^\n]*\s([123])\s*-\s*[A-Za-zÀ-ÿ]/iu', $textoPagina, $mLingua)) {
                // Reserva: último "N-Texto" da linha logo abaixo de "Língua"
                $opcaoLingua = (int)$mLingua[1];
            } elseif (preg_match('/L[ÍI]NGUA\s+ESTRANGEIRA\s*:\s*([123])\s*-/iu', $textoPagina, $mLingua)) {
                $opcaoLingua = (int)$mLingua[1];
            } elseif (preg_match('/L[ÍI]NGUA\s+ESTRANGEIRA\s*:\s*(?:\d\s*-\s*)?(SEM\s+L[ÍI]NGUA|ESPANHOL|INGL[ÊE]S)/iu', $textoPagina, $mNomeLingua)) {
                $nomeLingua = mb_strtoupper(preg_replace('/\s+/u', ' ', $mNomeLingua[1]), 'UTF-8');
                if ($nomeLingua === 'ESPANHOL') $opcaoLingua = 2;
                elseif (strpos($nomeLingua, 'SEM') === 0) $opcaoLingua = 3;
                else $opcaoLingua = 1;
            }
            // Caderno: não existe neste modelo de PDF; só preenche se o campo existir
            preg_match('/CADERNO(?:\s+DE\s+PROVA)?\s*:\s*(\d)/iu', $textoPagina, $mCaderno);
            // Sala: "Sala: 1-EM-5401C" -> primeiro dígito = série
            preg_match('/SALA\s*:\s*(\S+)/iu', $textoPagina, $mSala);

            $tpl = $pdf->importPage($pageNo);
            $size = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($tpl);

            if (!empty($mRA)) {
                preencherBolhasRA($pdf, $mRA[1]);
                if ($opcaoLingua > 0) preencherLingua($pdf, $opcaoLingua);
                if (!empty($mCaderno)) preencherCaderno($pdf, (int)$mCaderno[1]);
                if (!empty($mSala)) preencherSerie($pdf, $mSala[1]);

                echo "&nbsp;&nbsp;&rarr; Página {$pageNo}: RA {$mRA[1]} processada.<br>";
            } else {
                $amostra = htmlspecialchars(mb_substr(trim(preg_replace('/\s+/u', ' ', $textoPagina)), 0, 160));
                echo "&nbsp;&nbsp;&rarr; Página {$pageNo}: RA não encontrado. Texto lido: {$amostra}<br>";
            }
            flush();
        }

        $pdf->Output('F', rtrim($pastaSaida, '/\\') . '/' . $nomeArquivo);
        echo "<strong>Arquivo {$nomeArquivo} salvo com sucesso!</strong><br><br>";
        flush();
    }

    echo "<h3>Processamento concluído!</h3>";
    flush();

    return (string) ob_get_clean();
}

if (isset($_GET['executar']) && $_GET['executar'] === '1') {
    if (ob_get_level()) {
        while (ob_get_level()) {
            ob_end_clean();
        }
    }
    header('Content-Type: text/html; charset=utf-8');
    header('X-Accel-Buffering: no');
    $arquivoParam = isset($_GET['arquivo']) ? (string) $_GET['arquivo'] : '';
    echo '<div id="gerarLogSaida">' . executarProcessamentoGabaritos($pastaEntrada, $pastaSaida, $arquivoParam) . '</div>';
    exit;
}

$endpointGerar = assetGerar('paginas/simulados/gerar.php');
?>

<link rel="stylesheet" href="<?= e(assetGerar('estilos/gerar.css')) ?>">

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js"></script>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">gerar</span>
</nav>

<section class="card">
  <div class="gerar-header">
    <div>
      <div class="card-title">Processamento e Preenchimento de Cartões</div>
      <div class="card-note">Selecione um arquivo PDF para gravar em <code>pdfs_originais/</code> e liberar o processamento</div>
    </div>
  </div>

  <p class="gerar-desc">
    1. Escolha um arquivo <strong>.pdf</strong> para gravar na pasta <code>pdfs_originais/</code>.
    2. Após a gravação, o restante do formulário é liberado para preencher as marcações e salvar em <code>pdfs_prontos/</code>.
  </p>

  <div class="gerar-upload-linha">
    <label class="gerar-btn gerar-btn-secundario" id="btnEscolherPdfGerar" for="inputPdfGerar">
      <i class="ti ti-file-type-pdf" aria-hidden="true"></i>1. Selecionar e gravar PDF
    </label>
    <input id="inputPdfGerar" type="file" accept=".pdf,application/pdf" hidden>
    <span class="gerar-arquivo-info" id="infoArquivoGerar">Nenhum PDF selecionado.</span>
  </div>

  <div id="areaFormularioGerar" class="gerar-formulario-bloqueado">
    <div class="gerar-status-grid">
      <div class="gerar-status-box">
        <i class="ti ti-file-check" aria-hidden="true"></i>
        <div>
          <div class="gerar-status-label">Arquivo gravado em pdfs_originais/</div>
          <div class="gerar-status-valor" id="arquivoAtivoGerar">Nenhum arquivo gravado</div>
        </div>
      </div>

      <div class="gerar-status-box">
        <i class="ti ti-activity" aria-hidden="true"></i>
        <div>
          <div class="gerar-status-label">Status atual</div>
          <div class="gerar-status-valor" id="statusGerar">Aguardando PDF</div>
        </div>
      </div>
    </div>

    <div class="gerar-linha-acoes">
      <button type="button" class="gerar-btn gerar-btn-primario" id="btnIniciarGerar" data-endpoint="<?= e($endpointGerar) ?>" disabled>
        <i class="ti ti-player-play" aria-hidden="true"></i>2. Iniciar processamento
      </button>

      <button type="button" class="gerar-btn gerar-btn-secundario" id="btnLimparConsoleGerar" disabled>
        <i class="ti ti-eraser" aria-hidden="true"></i>Limpar console
      </button>
    </div>

    <div class="gerar-console-wrap">
      <div class="gerar-console" id="consoleGerar">
        <span class="gerar-console-vazio">Selecione e grave um arquivo PDF para liberar o processamento.</span>
      </div>
    </div>
  </div>
</section>

<script src="<?= e(assetGerar('scripts/gerar.js')) ?>"></script>
