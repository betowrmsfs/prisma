<?php
/**
 * PRISMA - Importador Unificado de Gabaritos e Respostas
 * Caminho: /prisma/paginas/simulados/importar.php (blank.php?pagina=simulados/importar)
 * Estilos: /prisma/estilos/importar.css
 * Scripts: /prisma/scripts/importar.js
 * Tabelas destino: `gabaritos` ou `respostas`
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($pdo)) {
    if (file_exists('config.php')) {
        require_once('config.php');
    } elseif (file_exists('../config.php')) {
        require_once('../config.php');
    } elseif (file_exists(__DIR__ . '/../../config.php')) {
        require_once(__DIR__ . '/../../config.php');
    } elseif (!empty($_SERVER['DOCUMENT_ROOT']) && file_exists($_SERVER['DOCUMENT_ROOT'] . '/config.php')) {
        require_once($_SERVER['DOCUMENT_ROOT'] . '/config.php');
    }
}

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetImportar')) {
    function assetImportar(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('utf8SeguroImportar')) {
    /* Converte recursivamente textos vindos do banco (ex.: latin1) para UTF-8 válido */
    function utf8SeguroImportar($dados) {
        if (is_array($dados)) {
            foreach ($dados as $chave => $valor) {
                $dados[$chave] = utf8SeguroImportar($valor);
            }
            return $dados;
        }
        if (is_string($dados) && !mb_check_encoding($dados, 'UTF-8')) {
            return mb_convert_encoding($dados, 'UTF-8', 'ISO-8859-1');
        }
        return $dados;
    }
}

if (!function_exists('responderJsonImportar')) {
    /*
     * Envia JSON entre marcadores, assim o JavaScript consegue extrair o JSON
     * mesmo que o layout (blank.php) já tenha enviado HTML antes deste arquivo.
     */
    function responderJsonImportar($payload, int $statusCode = 200): void {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            $json = json_encode(utf8SeguroImportar($payload), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        if ($json === false) {
            $json = '{"erro":true,"mensagem":"Falha ao codificar a resposta em JSON."}';
        }

        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
        }

        echo '@@PRISMA_JSON_INI@@' . $json . '@@PRISMA_JSON_FIM@@';
        exit;
    }
}

if (!function_exists('detectarColunaImportar')) {
    /* Descobre o nome real de uma coluna (celula, celula_id, id_celula...) em uma tabela fixa do sistema */
    function detectarColunaImportar(PDO $pdo, string $tabela, array $candidatas): ?string {
        $tabelaSegura = preg_replace('/[^a-zA-Z0-9_]/', '', $tabela);
        $stmt = $pdo->query("SHOW COLUMNS FROM `{$tabelaSegura}`");
        $colunasReais = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
        foreach ($candidatas as $candidata) {
            foreach ($colunasReais as $real) {
                if (strcasecmp($candidata, (string) $real) === 0) {
                    return (string) $real;
                }
            }
        }
        return null;
    }
}

/* Endpoints AJAX internos para carregar células, concursos e séries em cascata */
if (isset($_GET['ajax_celulas']) && (string) $_GET['ajax_celulas'] === '1') {
    $periodo_req = (int) ($_GET['periodo_id'] ?? 0);
    $celulas_retorno = [];

    try {
        if (!isset($pdo)) {
            throw new RuntimeException('Conexão PDO não encontrada. Verifique o config.php.');
        }

        /* 1) Tenta filtrar as células que possuem concursos no período escolhido */
        if ($periodo_req > 0) {
            try {
                $colCelula  = detectarColunaImportar($pdo, 'concursos', ['celula', 'celula_id', 'id_celula', 'celulas']);
                $colPeriodo = detectarColunaImportar($pdo, 'concursos', ['periodo', 'periodo_id', 'id_periodo', 'periodos']);

                if ($colCelula !== null && $colPeriodo !== null) {
                    $stmtAjax = $pdo->prepare(
                        "SELECT DISTINCT c.id, c.descricao
                           FROM `celulas` c
                          INNER JOIN `concursos` co ON co.`{$colCelula}` = c.id
                          WHERE co.`{$colPeriodo}` = :periodo_id
                          ORDER BY c.descricao ASC, c.id ASC"
                    );
                    $stmtAjax->bindValue(':periodo_id', $periodo_req, PDO::PARAM_INT);
                    $stmtAjax->execute();
                    $celulas_retorno = $stmtAjax->fetchAll(PDO::FETCH_ASSOC);
                }
            } catch (Throwable $exFiltro) {
                /* Se o filtro falhar, segue para a lista completa de células */
                $celulas_retorno = [];
            }
        }

        /* 2) Fallback: lista todas as células (Educação Infantil, Anos Iniciais, Anos Finais, Ensino Médio) */
        if (empty($celulas_retorno)) {
            $stmtTodas = $pdo->query("SELECT id, descricao FROM `celulas` ORDER BY descricao ASC, id ASC");
            $celulas_retorno = $stmtTodas ? $stmtTodas->fetchAll(PDO::FETCH_ASSOC) : [];
        }

        responderJsonImportar($celulas_retorno);
    } catch (Throwable $ex) {
        responderJsonImportar([
            'erro' => true,
            'mensagem' => 'Erro ao consultar células: ' . $ex->getMessage()
        ], 500);
    }
}

if (isset($_GET['ajax_concursos']) && (string) $_GET['ajax_concursos'] === '1') {
    $periodo_req = (int) ($_GET['periodo_id'] ?? 0);
    $celula_req  = (int) ($_GET['celula_id'] ?? 0);
    $concursos_retorno = [];

    try {
        if (!isset($pdo)) {
            throw new RuntimeException('Conexão PDO não encontrada. Verifique o config.php.');
        }

        if ($periodo_req > 0 && $celula_req > 0) {
            $colCelula  = detectarColunaImportar($pdo, 'concursos', ['celula', 'celula_id', 'id_celula', 'celulas']);
            $colPeriodo = detectarColunaImportar($pdo, 'concursos', ['periodo', 'periodo_id', 'id_periodo', 'periodos']);

            if ($colCelula === null || $colPeriodo === null) {
                throw new RuntimeException('Não foi possível localizar as colunas de período e célula na tabela concursos.');
            }

            $stmtAjax = $pdo->prepare(
                "SELECT id, descricao
                   FROM `concursos`
                  WHERE `{$colPeriodo}` = :periodo_id
                    AND `{$colCelula}` = :celula_id
                  ORDER BY descricao ASC, id ASC"
            );
            $stmtAjax->bindValue(':periodo_id', $periodo_req, PDO::PARAM_INT);
            $stmtAjax->bindValue(':celula_id', $celula_req, PDO::PARAM_INT);
            $stmtAjax->execute();
            $concursos_retorno = $stmtAjax->fetchAll(PDO::FETCH_ASSOC);
        }

        responderJsonImportar($concursos_retorno);
    } catch (Throwable $ex) {
        responderJsonImportar([
            'erro' => true,
            'mensagem' => 'Erro ao consultar concursos: ' . $ex->getMessage()
        ], 500);
    }
}

if (isset($_GET['ajax_series']) && (string) $_GET['ajax_series'] === '1') {
    $celula_req = (int) ($_GET['celula_id'] ?? 0);
    $series_retorno = [];

    try {
        if (!isset($pdo)) {
            throw new RuntimeException('Conexão PDO não encontrada. Verifique o config.php.');
        }

        if ($celula_req > 0) {
            $colCelula = detectarColunaImportar($pdo, 'series', ['celula', 'celula_id', 'id_celula', 'celulas']);

            if ($colCelula === null) {
                throw new RuntimeException('Não foi possível localizar a coluna de célula na tabela series.');
            }

            $stmtAjax = $pdo->prepare(
                "SELECT id, descricao
                   FROM `series`
                  WHERE `{$colCelula}` = :celula_id
                  ORDER BY descricao ASC, id ASC"
            );
            $stmtAjax->bindValue(':celula_id', $celula_req, PDO::PARAM_INT);
            $stmtAjax->execute();
            $series_retorno = $stmtAjax->fetchAll(PDO::FETCH_ASSOC);
        }

        responderJsonImportar($series_retorno);
    } catch (Throwable $ex) {
        responderJsonImportar([
            'erro' => true,
            'mensagem' => 'Erro ao consultar séries: ' . $ex->getMessage()
        ], 500);
    }
}

$tipo_padrao_sessao = $_SESSION['importar_tipo_escolhido'] ?? null;
$tipo_importacao = isset($_POST['tipo_importacao'])
    ? strtolower(trim((string) $_POST['tipo_importacao']))
    : (isset($_GET['tipo'])
        ? strtolower(trim((string) $_GET['tipo']))
        : ($tipo_padrao_sessao ?: 'gabaritos'));

if (!in_array($tipo_importacao, ['gabaritos', 'respostas'], true)) {
    $tipo_importacao = 'gabaritos';
}

$pediu_escolha_tipo = !isset($_POST['tipo_importacao']) && !isset($_GET['tipo']) && empty($tipo_padrao_sessao);

$lista_periodos = [];
$flash_retorno  = null;

$periodo_selecionado = isset($_POST['periodo_id']) ? trim((string) $_POST['periodo_id']) : '';
$celula_selecionada  = isset($_POST['celula_id'])  ? trim((string) $_POST['celula_id'])  : '';
$prova_selecionada   = isset($_POST['prova_id'])   ? trim((string) $_POST['prova_id'])   : '';
$serie_selecionada   = isset($_POST['serie_id'])   ? trim((string) $_POST['serie_id'])   : '';

try {
    if (!isset($pdo)) {
        throw new RuntimeException('Conexão PDO não encontrada. Verifique a configuração do banco.');
    }
    $stmtPeriodos = $pdo->query("SELECT id, descricao FROM periodos ORDER BY descricao ASC");
    $lista_periodos = $stmtPeriodos->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $flash_retorno = [
        'tipo'   => 'error',
        'titulo' => 'Erro inicial',
        'texto'  => 'Erro ao carregar períodos: ' . $e->getMessage()
    ];
}

/* Processamento da Importação via POST para `gabaritos` ou `respostas` */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['arquivo_txt'])) {
    $_SESSION['importar_tipo_escolhido'] = $tipo_importacao;

    $file     = $_FILES['arquivo_txt'];
    $prova_id = trim((string) ($_POST['prova_id'] ?? ''));
    $serie_id = trim((string) ($_POST['serie_id'] ?? ''));

    if ($prova_id === '') {
        $flash_retorno = [
            'tipo'   => 'warning',
            'titulo' => 'Atenção!',
            'texto'  => 'Selecione a prova (concurso) antes de enviar o arquivo.'
        ];
    } elseif ($tipo_importacao === 'respostas' && $serie_id === '') {
        $flash_retorno = [
            'tipo'   => 'warning',
            'titulo' => 'Atenção!',
            'texto'  => 'Selecione a série para importar as respostas dos alunos.'
        ];
    } elseif ($file['error'] === UPLOAD_ERR_OK) {
        $linhas = file($file['tmp_name'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($linhas && count($linhas) > 1) {
            $cabecalhoLinha = array_shift($linhas);
            $cabecalhos     = explode(';', $cabecalhoLinha);
            $cabecalhos[0]  = preg_replace('/[\x{FEFF}-\x{FFEF}]/u', '', $cabecalhos[0]);

            $tabelaDestino = ($tipo_importacao === 'respostas') ? 'respostas' : 'gabaritos';

            try {
                if (!isset($pdo)) {
                    throw new RuntimeException('Conexão PDO não encontrada.');
                }

                $pdo->beginTransaction();

                if ($tipo_importacao === 'respostas') {
                    $camposSql = ['`prova`', '`serie`'];
                    $paramsSql = [':prova_id_val', ':serie_id_val'];
                } else {
                    $camposSql = ['`prova`'];
                    $paramsSql = [':prova_id_val'];
                }

                $colunasMapeadas = [];
                foreach ($cabecalhos as $index => $col) {
                    $colLimpa = trim($col);
                    if ($colLimpa === '') {
                        continue;
                    }
                    $colSegura = preg_replace('/[^a-zA-Z0-9_]/', '', $colLimpa);
                    if ($colSegura === '') {
                        continue;
                    }
                    if ($tipo_importacao === 'respostas') {
                        if (strcasecmp($colSegura, 'prova') !== 0 && strcasecmp($colSegura, 'serie') !== 0) {
                            $camposSql[] = "`{$colSegura}`";
                            $paramsSql[] = ":{$colSegura}";
                            $colunasMapeadas[$index] = $colSegura;
                        }
                    } else {
                        if (strcasecmp($colSegura, 'prova') !== 0) {
                            $camposSql[] = "`{$colSegura}`";
                            $paramsSql[] = ":{$colSegura}";
                            $colunasMapeadas[$index] = $colSegura;
                        }
                    }
                }

                $sql = "INSERT INTO `{$tabelaDestino}` (" . implode(', ', $camposSql) . ") VALUES (" . implode(', ', $paramsSql) . ")";
                $stmt = $pdo->prepare($sql);

                $registrosImportados = 0;

                foreach ($linhas as $linha) {
                    $dados = explode(';', $linha);
                    if (count($dados) >= count($cabecalhos)) {
                        $parametrosExec = [
                            ':prova_id_val' => $prova_id !== '' ? $prova_id : null
                        ];
                        if ($tipo_importacao === 'respostas') {
                            $parametrosExec[':serie_id_val'] = $serie_id !== '' ? $serie_id : null;
                        }

                        foreach ($colunasMapeadas as $index => $colNome) {
                            $valor = isset($dados[$index]) ? trim((string) $dados[$index]) : '';
                            $parametrosExec[":{$colNome}"] = ($valor !== '') ? $valor : null;
                        }

                        $stmt->execute($parametrosExec);
                        $registrosImportados++;
                    }
                }

                $pdo->commit();

                $flash_retorno = [
                    'tipo'   => 'toast',
                    'titulo' => 'Importação concluída',
                    'texto'  => ($tipo_importacao === 'respostas'
                        ? "Respostas de alunos importadas ({$registrosImportados} registros) em respostas!"
                        : "Gabaritos importados ({$registrosImportados} registros) em gabaritos!")
                ];
            } catch (Throwable $e) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $flash_retorno = [
                    'tipo'   => 'error',
                    'titulo' => 'Erro na importação',
                    'texto'  => "Erro ao importar dados para a tabela {$tabelaDestino}: " . $e->getMessage()
                ];
            }
        } else {
            $flash_retorno = [
                'tipo'   => 'warning',
                'titulo' => 'Arquivo vazio',
                'texto'  => 'O arquivo enviado está vazio ou contém apenas o cabeçalho.'
            ];
        }
    } else {
        $flash_retorno = [
            'tipo'   => 'error',
            'titulo' => 'Erro no upload',
            'texto'  => 'Falha ao receber o arquivo .txt (código ' . (int) $file['error'] . ').'
        ];
    }
}

$urlBaseAjax  = 'blank.php?pagina=simulados/importar';
?>

<link rel="stylesheet" href="<?= e(assetImportar('estilos/importar.css')) ?>">

<div id="configImportarData"
     hidden
     data-url-base="<?= e($urlBaseAjax) ?>"
     data-periodo="<?= e($periodo_selecionado) ?>"
     data-celula="<?= e($celula_selecionada) ?>"
     data-prova="<?= e($prova_selecionada) ?>"
     data-serie="<?= e($serie_selecionada) ?>"
     data-pedir-escolha="<?= $pediu_escolha_tipo ? '1' : '0' ?>"></div>

<?php if ($flash_retorno): ?>
<div id="flashImportarData"
     hidden
     data-tipo="<?= e($flash_retorno['tipo']) ?>"
     data-titulo="<?= e($flash_retorno['titulo']) ?>"
     data-texto="<?= e($flash_retorno['texto']) ?>"></div>
<?php endif; ?>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">importar</span>
</nav>

<div class="imp-wrapper">
  <section class="imp-card">
    <div class="imp-header">
      <div class="imp-titulo-grupo">
        <span class="imp-icone-badge" aria-hidden="true">
          <i class="ti ti-file-import"></i>
        </span>
        <div>
          <h2 class="imp-titulo">Importador de Gabaritos e Respostas</h2>
          <p class="imp-subtitulo" id="textoDestinoSubtitulo">
            <?php if ($tipo_importacao === 'respostas'): ?>
              Selecione os parâmetros, a série e o arquivo <b>.txt</b> para importar respostas de alunos na tabela <b>respostas</b>.
            <?php else: ?>
              Selecione os parâmetros e o arquivo <b>.txt</b> para importar gabaritos na tabela <b>gabaritos</b>.
            <?php endif; ?>
          </p>
        </div>
      </div>

      <div class="imp-destino-acoes">
        <span class="imp-destino-pill" id="badgeTabelaDestino">
          <i class="ti ti-database" aria-hidden="true"></i>
          Destino: <?= $tipo_importacao === 'respostas' ? 'respostas (Alunos)' : 'gabaritos' ?>
        </span>
        <button type="button" class="imp-btn-tipo" id="btnAlterarTipoImportacao">
          <i class="ti ti-switch-horizontal" aria-hidden="true"></i>
          Escolher tipo de importação
        </button>
      </div>
    </div>
  </section>

  <section class="imp-card">
    <form action="" method="POST" enctype="multipart/form-data" id="formImportar" class="imp-form" novalidate>
      <input type="hidden" name="tipo_importacao" id="campoTipoImportacao" value="<?= e($tipo_importacao) ?>">

      <div class="imp-grid-filtros">
        <div class="imp-campo">
          <label for="selectPeriodoId" class="imp-label">
            <i class="ti ti-calendar" aria-hidden="true"></i> Período *
          </label>
          <select name="periodo_id" id="selectPeriodoId" class="imp-select" required>
            <option value="">Selecione o período...</option>
            <?php foreach ($lista_periodos as $p): ?>
              <option value="<?= e($p['id']) ?>" <?= ((string) $periodo_selecionado === (string) $p['id']) ? 'selected' : '' ?>>
                <?= e($p['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="imp-campo">
          <label for="selectCelulaId" class="imp-label">
            <i class="ti ti-layout-grid" aria-hidden="true"></i> Célula *
          </label>
          <select name="celula_id" id="selectCelulaId" class="imp-select" required <?= empty($periodo_selecionado) ? 'disabled' : '' ?>>
            <option value="">Selecione primeiro o período...</option>
          </select>
        </div>

        <div class="imp-campo">
          <label for="selectConcursoId" class="imp-label">
            <i class="ti ti-file-text" aria-hidden="true"></i> Prova (Concurso) *
          </label>
          <select name="prova_id" id="selectConcursoId" class="imp-select" required <?= empty($celula_selecionada) ? 'disabled' : '' ?>>
            <option value="">Selecione primeiro a célula...</option>
          </select>
        </div>

        <div class="imp-campo">
          <label for="selectSerieId" id="labelSerieImportacao" class="imp-label">
            <i class="ti ti-school" aria-hidden="true"></i>
            <?= $tipo_importacao === 'respostas' ? 'Série *' : 'Série (Opcional)' ?>
          </label>
          <select name="serie_id" id="selectSerieId" class="imp-select" <?= $tipo_importacao === 'respostas' ? 'required' : '' ?> disabled>
            <option value=""><?= $tipo_importacao === 'respostas' ? 'Selecione primeiro a célula...' : 'Usar do arquivo TXT' ?></option>
          </select>
          <span class="imp-ajuda" id="ajudaSerieImportacao">
            <?= $tipo_importacao === 'respostas'
                ? 'Obrigatória para gravação na tabela respostas.'
                : 'Opcional: se vazio, utiliza a série do arquivo TXT.' ?>
          </span>
        </div>
      </div>

      <div class="imp-campo">
        <label for="arquivo_txt" class="imp-label">
          <i class="ti ti-file-upload" aria-hidden="true"></i> Selecione o arquivo .txt formatado *
        </label>
        <div class="imp-file-box">
          <input type="file" id="arquivo_txt" name="arquivo_txt" accept=".txt" class="imp-file-input" required>
        </div>
        <span class="imp-ajuda">Formato esperado: linhas separadas por ponto e vírgula (;) com cabeçalho na primeira linha.</span>
      </div>

      <div class="imp-acoes">
        <button type="submit" id="btnSubmitImportar" class="imp-btn-submit">
          <i class="ti ti-cloud-upload" aria-hidden="true"></i>
          <?= $tipo_importacao === 'respostas'
              ? 'Importar Respostas para o Banco'
              : 'Importar Gabaritos para o Banco' ?>
        </button>
      </div>
    </form>
  </section>
</div>

<script src="<?= e(assetImportar('scripts/importar.js')) ?>"></script>