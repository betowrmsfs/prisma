<?php
/**
 * PRISMA - Exclusão de Gabaritos ou Respostas
 * Caminho: /prisma/paginas/simulados/excluiRespostas.php
 * Estilos: /prisma/estilos/excluiRespostas.css
 * Scripts: /prisma/scripts/excluiRespostas.js
 * Database: prisma
 * Tabelas: prisma.periodos, prisma.celulas, prisma.series, prisma.concursos, prisma.respostas, prisma.gabaritos
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetExcluiRespostas')) {
    function assetExcluiRespostas(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

function carregarPdoExcluiRespostas(): ?PDO {
    global $pdo;
    $instancia = null;

    if (isset($pdo) && $pdo instanceof PDO) {
        $instancia = $pdo;
    } else {
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim(str_replace('\\', '/', (string) $_SERVER['DOCUMENT_ROOT']), '/') : '';
        $candidatos = [
            __DIR__ . '/config.php',
            __DIR__ . '/../config.php',
            __DIR__ . '/../../config.php',
            __DIR__ . '/../../../config.php',
            $docRoot !== '' ? $docRoot . '/config.php' : '',
            $docRoot !== '' ? $docRoot . '/prisma/config.php' : '',
            $docRoot !== '' ? $docRoot . '/includes/config.php' : '',
            $docRoot !== '' ? $docRoot . '/prisma/includes/config.php' : '',
            $docRoot !== '' ? $docRoot . '/conexao.php' : '',
            $docRoot !== '' ? $docRoot . '/prisma/conexao.php' : '',
        ];

        foreach ($candidatos as $arquivo) {
            if ($arquivo !== '' && is_file($arquivo)) {
                ob_start();
                require_once $arquivo;
                @ob_end_clean();
                if (isset($pdo) && $pdo instanceof PDO) {
                    $instancia = $pdo;
                    break;
                }
                if (isset($conn) && $conn instanceof PDO) {
                    $instancia = $conn;
                    $pdo = $conn;
                    break;
                }
            }
        }
    }

    if ($instancia instanceof PDO) {
        try {
            $instancia->exec("USE `prisma`");
        } catch (Throwable $ignore) {
            // Caso a conexão já esteja restrita ao database prisma
        }
        return $instancia;
    }

    return null;
}

function enviarJsonExcluiRespostas($payload, int $statusHttp = 200): void {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($statusHttp);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$ehAjaxConcursos = $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_concursos']) && (string) $_GET['ajax_concursos'] === '1';
$ehAjaxSeries    = $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_series']) && (string) $_GET['ajax_series'] === '1';

/* ==========================================================================
   1. ENDPOINTS AJAX (SÉRIES POR CÉLULA E PROVAS POR PERÍODO + CÉLULA)
   ========================================================================== */
if ($ehAjaxSeries) {
    $celula_req = (int) ($_GET['celula_id'] ?? 0);

    try {
        if ($celula_req <= 0) {
            enviarJsonExcluiRespostas([]);
        }

        $db = carregarPdoExcluiRespostas();
        if (!$db) {
            enviarJsonExcluiRespostas([
                'erro' => true,
                'mensagem' => 'Conexão com o banco de dados prisma não encontrada.'
            ], 500);
        }

        $stmtAjax = $db->prepare(
            "SELECT id, descricao
               FROM prisma.series
              WHERE celula = :celula_id
           ORDER BY descricao ASC"
        );
        $stmtAjax->bindValue(':celula_id', $celula_req, PDO::PARAM_INT);
        $stmtAjax->execute();
        $series_retorno = $stmtAjax->fetchAll(PDO::FETCH_ASSOC);

        enviarJsonExcluiRespostas($series_retorno);
    } catch (Throwable $ex) {
        enviarJsonExcluiRespostas([
            'erro' => true,
            'mensagem' => 'Erro ao consultar séries: ' . $ex->getMessage()
        ], 500);
    }
}

if ($ehAjaxConcursos) {
    $periodo_req = (int) ($_GET['periodo_id'] ?? 0);
    $celula_req  = (int) ($_GET['celula_id'] ?? 0);

    try {
        if ($periodo_req <= 0 || $celula_req <= 0) {
            enviarJsonExcluiRespostas([]);
        }

        $db = carregarPdoExcluiRespostas();
        if (!$db) {
            enviarJsonExcluiRespostas([
                'erro' => true,
                'mensagem' => 'Conexão com o banco de dados prisma não encontrada.'
            ], 500);
        }

        $stmtAjax = $db->prepare(
            "SELECT id, descricao
               FROM prisma.concursos
              WHERE periodo = :periodo_id AND celula = :celula_id
           ORDER BY descricao ASC"
        );
        $stmtAjax->bindValue(':periodo_id', $periodo_req, PDO::PARAM_INT);
        $stmtAjax->bindValue(':celula_id', $celula_req, PDO::PARAM_INT);
        $stmtAjax->execute();
        $concursos_retorno = $stmtAjax->fetchAll(PDO::FETCH_ASSOC);

        enviarJsonExcluiRespostas($concursos_retorno);
    } catch (Throwable $ex) {
        enviarJsonExcluiRespostas([
            'erro' => true,
            'mensagem' => 'Erro ao consultar provas: ' . $ex->getMessage()
        ], 500);
    }
}

$db = carregarPdoExcluiRespostas();
if (!$db) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados prisma.</p></div>';
    return;
}

/* ==========================================================================
   2. PROCESSAMENTO DA EXCLUSÃO VIA POST ('gabaritos' OU 'respostas')
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_excluir_respostas'])) {
    $periodo_id = trim((string) ($_POST['periodo_id'] ?? ''));
    $celula_id  = trim((string) ($_POST['celula_id'] ?? ''));
    $serie_id   = trim((string) ($_POST['serie_id'] ?? ''));
    $prova_id   = trim((string) ($_POST['prova_id'] ?? ''));
    $destino    = trim((string) ($_POST['destino_exclusao'] ?? 'respostas'));

    try {
        if ($periodo_id === '' || $celula_id === '' || $serie_id === '' || $prova_id === '') {
            throw new RuntimeException('Selecione período, célula, série e prova antes de excluir.');
        }

        if ($destino === 'gabaritos') {
            $tabelaAlvo = 'prisma.gabaritos';
            $rotuloAlvo = 'Gabaritos';
        } elseif ($destino === 'respostas') {
            $tabelaAlvo = 'prisma.respostas';
            $rotuloAlvo = 'Respostas';
        } else {
            throw new RuntimeException('Destino de exclusão inválido.');
        }

        $sqlDelete = "DELETE FROM {$tabelaAlvo} WHERE prova = :prova AND SERIE = :serie";
        $stmtDelete = $db->prepare($sqlDelete);
        $stmtDelete->bindValue(':prova', $prova_id);
        $stmtDelete->bindValue(':serie', $serie_id);
        $stmtDelete->execute();

        $totalExcluidos = (int) $stmtDelete->rowCount();

        if ($totalExcluidos > 0) {
            $_SESSION['flash_exclui_respostas'] = [
                'tipo'   => 'toast',
                'titulo' => 'Excluído!',
                'texto'  => "{$rotuloAlvo} ({$tabelaAlvo}) excluídos com sucesso! Total removido: {$totalExcluidos}."
            ];
        } else {
            $_SESSION['flash_exclui_respostas'] = [
                'tipo'   => 'aviso',
                'titulo' => 'Nenhum registro',
                'texto'  => "Nenhum registro encontrado na tabela {$tabelaAlvo} para a prova e série informadas."
            ];
        }
    } catch (Throwable $erro) {
        $mensagemErro = $erro->getMessage();
        if ($erro instanceof PDOException && $erro->getCode() === '23000') {
            $mensagemErro = 'Não foi possível excluir os registros devido a vínculos no banco de dados.';
        }

        $_SESSION['flash_exclui_respostas'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $mensagemErro
        ];
    }

    $queryRedirect = ['pagina' => 'simulados/excluiRespostas'];
    if ($periodo_id !== '') {
        $queryRedirect['periodo_id'] = $periodo_id;
    }
    if ($celula_id !== '') {
        $queryRedirect['celula_id'] = $celula_id;
    }
    if ($serie_id !== '') {
        $queryRedirect['serie_id'] = $serie_id;
    }
    if ($prova_id !== '') {
        $queryRedirect['prova_id'] = $prova_id;
    }
    if ($destino !== '') {
        $queryRedirect['destino'] = $destino;
    }

    echo '<script>window.location.replace("blank.php?' . http_build_query($queryRedirect) . '");</script>';
    return;
}

/* ==========================================================================
   3. CONSULTA INICIAL (PERÍODOS E CÉLULAS CARREGAM AO ABRIR A PÁGINA)
   ========================================================================== */
$lista_periodos = [];
$lista_celulas  = [];
$erro_inicial   = '';

try {
    $stmtPeriodos = $db->query("SELECT id, descricao FROM prisma.periodos ORDER BY descricao ASC");
    $lista_periodos = $stmtPeriodos->fetchAll(PDO::FETCH_ASSOC);

    $stmtCelulas = $db->query("SELECT id, descricao FROM prisma.celulas ORDER BY descricao ASC");
    $lista_celulas = $stmtCelulas->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $erro_inicial = 'Erro ao carregar dados iniciais: ' . $e->getMessage();
}

$periodo_selecionado = trim((string) ($_GET['periodo_id'] ?? ($_POST['periodo_id'] ?? '')));
$celula_selecionada  = trim((string) ($_GET['celula_id'] ?? ($_POST['celula_id'] ?? '')));
$serie_selecionada   = trim((string) ($_GET['serie_id'] ?? ($_POST['serie_id'] ?? '')));
$prova_selecionada   = trim((string) ($_GET['prova_id'] ?? ($_POST['prova_id'] ?? '')));
$destino_selecionado = trim((string) ($_GET['destino'] ?? ($_POST['destino_exclusao'] ?? 'respostas')));
if (!in_array($destino_selecionado, ['respostas', 'gabaritos'], true)) {
    $destino_selecionado = 'respostas';
}

$docRootAtual = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim(str_replace('\\', '/', (string) $_SERVER['DOCUMENT_ROOT']), '/') : '';
$dirAtual     = str_replace('\\', '/', __DIR__);
if ($docRootAtual !== '' && strpos($dirAtual, $docRootAtual) === 0) {
    $endpointAjaxBase = substr($dirAtual, strlen($docRootAtual)) . '/' . basename(__FILE__);
} else {
    $endpointAjaxBase = '/prisma/paginas/simulados/excluiRespostas.php';
}

$flash = $_SESSION['flash_exclui_respostas'] ?? null;
unset($_SESSION['flash_exclui_respostas']);
if ($erro_inicial !== '' && !$flash) {
    $flash = [
        'tipo'   => 'erro',
        'titulo' => 'Erro!',
        'texto'  => $erro_inicial
    ];
}
?>

<link rel="stylesheet" href="<?= e(assetExcluiRespostas('estilos/excluiRespostas.css')) ?>">

<?php if ($flash): ?>
<div id="flashExcluiRespostasData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<div id="configExcluiRespostas"
     hidden
     data-endpoint="<?= e($endpointAjaxBase) ?>"
     data-periodo="<?= e($periodo_selecionado) ?>"
     data-celula="<?= e($celula_selecionada) ?>"
     data-serie="<?= e($serie_selecionada) ?>"
     data-prova="<?= e($prova_selecionada) ?>"></div>

<!-- Caminho (Breadcrumb) -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">excluiRespostas</span>
</nav>

<section class="card alunos-card">
  <div class="excl-resp-header">
    <div class="excl-resp-header-left">
      <span class="excl-resp-icone-topo" aria-hidden="true">
        <i class="ti ti-trash"></i>
      </span>
      <div>
        <div class="card-title">Excluir Gabaritos ou Respostas</div>
        <div class="card-note">Remoção permanente de registros por período, célula, série e prova</div>
      </div>
    </div>
  </div>

  <div class="excl-resp-alerta-info" role="note">
    <strong>Atenção:</strong> Selecione o <strong>Período</strong>, a <strong>Célula</strong>, a <strong>Série</strong> e a <strong>Prova</strong>, e clique em <strong>Excluir</strong> para escolher na janela se deseja apagar da tabela <strong>gabaritos</strong> ou <strong>respostas</strong>.
  </div>

  <form method="post" id="formExcluirRespostas" novalidate>
    <input type="hidden" name="acao_excluir_respostas" value="excluir">
    <input type="hidden" name="destino_exclusao" id="campoDestinoExclusao" value="<?= e($destino_selecionado) ?>">

    <div class="excl-resp-linhas">
      <!-- Linha 1: Todos os 4 dropdownlists na horizontal -->
      <div class="excl-resp-grid-filtros">
        <div class="excl-resp-campo">
          <label class="excl-resp-label" for="selectPeriodoId">
            <i class="ti ti-calendar" aria-hidden="true"></i>
            <span>Período *</span>
          </label>
          <div class="excl-resp-select-wrap">
            <i class="ti ti-calendar-event" aria-hidden="true"></i>
            <select name="periodo_id" id="selectPeriodoId" required>
              <option value="">Selecione o período...</option>
              <?php foreach ($lista_periodos as $p): ?>
                <option value="<?= e($p['id']) ?>" <?= $periodo_selecionado === (string) $p['id'] ? 'selected' : '' ?>>
                  <?= e($p['descricao']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <span class="excl-resp-ajuda">Período de referência.</span>
        </div>

        <div class="excl-resp-campo">
          <label class="excl-resp-label" for="selectCelulaId">
            <i class="ti ti-layout-grid" aria-hidden="true"></i>
            <span>Célula *</span>
          </label>
          <div class="excl-resp-select-wrap">
            <i class="ti ti-category" aria-hidden="true"></i>
            <select name="celula_id" id="selectCelulaId" required>
              <option value="">Selecione a célula...</option>
              <?php foreach ($lista_celulas as $c): ?>
                <option value="<?= e($c['id']) ?>" <?= $celula_selecionada === (string) $c['id'] ? 'selected' : '' ?>>
                  <?= e($c['descricao']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <span class="excl-resp-ajuda">Carregada independente do período.</span>
        </div>

        <div class="excl-resp-campo">
          <label class="excl-resp-label" for="selectSerieId">
            <i class="ti ti-school" aria-hidden="true"></i>
            <span>Série *</span>
          </label>
          <div class="excl-resp-select-wrap">
            <i class="ti ti-list-numbers" aria-hidden="true"></i>
            <select name="serie_id" id="selectSerieId" required>
              <option value="">Selecione a série...</option>
            </select>
          </div>
          <span class="excl-resp-ajuda">Filtrada pela célula.</span>
        </div>

        <div class="excl-resp-campo">
          <label class="excl-resp-label" for="selectConcursoId">
            <i class="ti ti-file-text" aria-hidden="true"></i>
            <span>Prova *</span>
          </label>
          <div class="excl-resp-select-wrap">
            <i class="ti ti-clipboard-list" aria-hidden="true"></i>
            <select name="prova_id" id="selectConcursoId" required>
              <option value="">Selecione a prova...</option>
            </select>
          </div>
          <span class="excl-resp-ajuda">Filtrada por período e célula.</span>
        </div>
      </div>

      <!-- Linha 2: Dois botões ocupando toda a largura com o mesmo tamanho -->
      <div class="excl-resp-grid-botoes">
        <button type="submit" class="btn-azul-acao" id="btnExcluirRespostas">
          <i class="ti ti-trash" aria-hidden="true"></i>Excluir
        </button>
        <button type="button" class="btn-azul-acao" id="btnLimparRespostas">
          <i class="ti ti-rotate-ccw" aria-hidden="true"></i>Limpar
        </button>
      </div>
    </div>
  </form>
</section>

<script src="<?= e(assetExcluiRespostas('scripts/excluiRespostas.js')) ?>"></script>