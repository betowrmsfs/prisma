<?php
/**
 * PRISMA - Leitor de Cartão Resposta
 * Caminho: /prisma/paginas/simulados/leitor.php (blank.php?pagina=simulados/leitor)
 * Estilos: /prisma/estilos/leitor.css
 * Scripts: /prisma/scripts/leitor.js
 * Incluído pelo template.php: e() e asset() já estão disponíveis.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetLeitor')) {
    function assetLeitor(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

/* ============ CÉLULAS E SÉRIES ============ */
$celulasLeitor = [];
$seriesLeitor  = [];
$erroLeitor    = '';

// Usa a conexão já aberta pelo sistema (PDO ou mysqli).
// Se a sua variável tiver outro nome, ajuste esta linha.
$dbLeitor = $pdo ?? $conn ?? $conexao ?? $mysqli
    ?? $GLOBALS['pdo'] ?? $GLOBALS['conn'] ?? $GLOBALS['conexao'] ?? $GLOBALS['mysqli'] ?? null;

if (!function_exists('consultarLeitor')) {
    function consultarLeitor($db, string $sql): array {
        if ($db instanceof PDO) {
            $stmt = $db->query($sql);
            if ($stmt !== false) {
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        } elseif ($db instanceof mysqli) {
            $res = $db->query($sql);
            if ($res !== false) {
                return $res->fetch_all(MYSQLI_ASSOC);
            }
        } else {
            throw new RuntimeException('Conexão com o banco não encontrada.');
        }
        throw new RuntimeException('Falha na consulta: ' . $sql);
    }
}

try {
    $celulasLeitor = consultarLeitor($dbLeitor, 'SELECT id, descricao FROM celulas ORDER BY descricao');
    $seriesLeitor  = consultarLeitor($dbLeitor, 'SELECT id, descricao, celula FROM series ORDER BY descricao');
} catch (Throwable $ex) {
    error_log('Leitor: ' . $ex->getMessage());
    $erroLeitor = 'Não foi possível carregar as células e séries. Verifique a conexão com o banco.';
}

$seriesJsonLeitor = json_encode($seriesLeitor, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]';
?>

<link rel="stylesheet" href="<?= e(assetLeitor('estilos/leitor.css')) ?>">

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js"></script>

<!-- Caminho (Breadcrumb) -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">leitor</span>
</nav>

<section class="card">
  <div class="leitor-header">
    <div>
      <div class="card-title">Leitor de Cartão Resposta</div>
      <div class="card-note">Leitura óptica de cartões resposta a partir de uma pasta de imagens</div>
    </div>
  </div>

  <p class="leitor-desc">
    Escolha a pasta com as imagens. Cada imagem vira uma linha:
    <strong>COR;LINGUA;Q1…Q100;SERIE;RA</strong> (a primeira linha do TXT é o cabeçalho).
  </p>

  <div class="leitor-linha leitor-linha-filtros">
    <label class="leitor-btn leitor-btn-secundario" id="btnEscolherPastaLeitor" for="dirLeitor">
      <i class="ti ti-folder-open" aria-hidden="true"></i>1. Escolher pasta
    </label>
    <input id="dirLeitor" type="file" webkitdirectory directory multiple hidden>
    <span class="leitor-info" id="infoLeitor">Nenhuma pasta selecionada.</span>

    <div class="leitor-grupo">
      <label class="leitor-sep-label" for="sepLeitor">Separador:</label>
      <span class="leitor-select-campo">
        <i class="ti ti-separator" aria-hidden="true"></i>
        <select id="sepLeitor" aria-label="Separador de colunas do TXT">
          <option value=";">Ponto e vírgula</option>
          <option value=" ">Espaço</option>
          <option value="\t">Tabulação</option>
          <option value=",">Vírgula</option>
        </select>
      </span>
    </div>

    <div class="leitor-grupo">
      <span class="leitor-sep-label">Arquivo:</span>
      <div class="leitor-switch-wrap">
        <span class="leitor-switch-opcao is-ativa" id="labelArqRespostas">respostas.txt</span>
        <label class="leitor-switch" for="switchArqLeitor">
          <input type="checkbox" id="switchArqLeitor" aria-label="Alternar entre respostas.txt e gabaritos.txt">
          <span class="leitor-switch-trilho" aria-hidden="true"></span>
        </label>
        <span class="leitor-switch-opcao" id="labelArqGabaritos">gabaritos.txt</span>
      </div>
    </div>
  </div>

  <div class="leitor-linha-selects">
    <div class="leitor-campo">
      <label class="leitor-sep-label" for="celulaLeitor">Célula:</label>
      <span class="leitor-select-campo">
        <i class="ti ti-building" aria-hidden="true"></i>
        <select id="celulaLeitor">
          <option value="">Selecione a célula</option>
          <?php foreach ($celulasLeitor as $celula): ?>
            <option value="<?= e($celula['id']) ?>"><?= e($celula['descricao']) ?></option>
          <?php endforeach; ?>
        </select>
      </span>
    </div>

    <div class="leitor-campo">
      <label class="leitor-sep-label" for="serieLeitor">Série:</label>
      <span class="leitor-select-campo">
        <i class="ti ti-school" aria-hidden="true"></i>
        <select id="serieLeitor" data-series="<?= e($seriesJsonLeitor) ?>" disabled>
          <option value="">Selecione primeiro a célula</option>
        </select>
      </span>
    </div>
  </div>

  <?php if ($erroLeitor !== ''): ?>
    <p class="leitor-erro" role="alert"><?= e($erroLeitor) ?></p>
  <?php endif; ?>

  <div class="leitor-linha-acoes">
    <button type="button" class="leitor-btn leitor-btn-primario" id="goLeitor" disabled>
      <i class="ti ti-scan" aria-hidden="true"></i>2. Iniciar leitura
    </button>

    <button type="button" class="leitor-btn leitor-btn-secundario" id="dlLeitor" disabled>
      <i class="ti ti-download" aria-hidden="true"></i>Baixar TXT novamente
    </button>
  </div>

  <div class="leitor-saida-wrap">
    <textarea class="leitor-textarea" id="outLeitor" readonly placeholder="O resultado aparecerá aqui..."></textarea>
  </div>
</section>

<script src="<?= e(assetLeitor('scripts/leitor.js')) ?>"></script>