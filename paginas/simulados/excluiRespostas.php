<?php
/**
 * PRISMA - Exclusão de Gabaritos ou Respostas
 * Caminho: /prisma/paginas/simulados/excluiRespostas.php (blank.php?pagina=simulados/excluiRespostas)
 * Estilos: /prisma/estilos/excluiRespostas.css
 * Scripts: /prisma/scripts/excluiRespostas.js
 * Tabelas: periodos, celulas, concursos, respostas (prova, SERIE), gabaritos (prova, SERIE)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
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
    if (isset($pdo) && $pdo instanceof PDO) {
        return $pdo;
    }

    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/') : '';
    $candidatos = [
        __DIR__ . '/config.php',
        __DIR__ . '/../config.php',
        __DIR__ . '/../../config.php',
        __DIR__ . '/../../../config.php',
        $docRoot !== '' ? $docRoot . '/config.php' : '',
        $docRoot !== '' ? $docRoot . '/prisma/config.php' : '',
    ];

    foreach ($candidatos as $arquivo) {
        if ($arquivo !== '' && is_file($arquivo)) {
            ob_start();
            require_once $arquivo;
            @ob_end_clean();
            if (isset($pdo) && $pdo instanceof PDO) {
                return $pdo;
            }
        }
    }

    return null;
}

function enviarJsonExcluiRespostas($payload, int $statusHttp = 200): void {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    http_response_code($statusHttp);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ==========================================================================
   1. ENDPOINTS AJAX (CÉLULAS E CONCURSOS EM CASCATA)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_celulas']) && (string) $_GET['ajax_celulas'] === '1') {
    $periodo_req = (int) ($_GET['periodo_id'] ?? 0);

    try {
        if ($periodo_req <= 0) {
            enviarJsonExcluiRespostas([]);
        }

        $db = carregarPdoExcluiRespostas();
        if (!$db) {
            enviarJsonExcluiRespostas([
                'erro' => true,
                'mensagem' => 'Conexão com o banco de dados não encontrada.'
            ], 500);
        }

        $stmtAjax = $db->prepare(
            "SELECT DISTINCT c.id, c.descricao
               FROM celulas c
         INNER JOIN concursos co ON co.celula = c.id
              WHERE co.periodo = :periodo_id
           ORDER BY c.descricao ASC"
        );
        $stmtAjax->bindValue(':periodo_id', $periodo_req, PDO::PARAM_INT);
        $stmtAjax->execute();
        $celulas_retorno = $stmtAjax->fetchAll(PDO::FETCH_ASSOC);

        enviarJsonExcluiRespostas($celulas_retorno);
    } catch (Throwable $ex) {
        enviarJsonExcluiRespostas([
            'erro' => true,
            'mensagem' => 'Erro ao consultar células: ' . $ex->getMessage()
        ], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_concursos']) && (string) $_GET['ajax_concursos'] === '1') {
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
                'mensagem' => 'Conexão com o banco de dados não encontrada.'
            ], 500);
        }

        $stmtAjax = $db->prepare(
            "SELECT id, descricao
               FROM concursos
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
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

/* ==========================================================================
   2. PROCESSAMENTO DA EXCLUSÃO VIA POST ('gabaritos' OU 'respostas')
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_excluir_respostas'])) {
    $periodo_id = trim((string) ($_POST['periodo_id'] ?? ''));
    $celula_id  = trim((string) ($_POST['celula_id'] ?? ''));
    $prova_id   = trim((string) ($_POST['prova_id'] ?? ''));
    $serie_id   = trim((string) ($_POST['serie_id'] ?? ''));
    $destino    = trim((string) ($_POST['destino_exclusao'] ?? 'respostas'));

    try {
        if ($periodo_id === '' || $celula_id === '' || $prova_id === '' || $serie_id === '') {
            throw new RuntimeException('Selecione período, célula, prova e série antes de excluir.');
        }

        if ($destino === 'gabaritos') {
            $tabelaAlvo = 'gabaritos';
            $rotuloAlvo = 'Gabaritos';
        } elseif ($destino === 'respostas') {
            $tabelaAlvo = 'respostas';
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
    if ($prova_id !== '') {
        $queryRedirect['prova_id'] = $prova_id;
    }
    if ($serie_id !== '') {
        $queryRedirect['serie_id'] = $serie_id;
    }
    if ($destino !== '') {
        $queryRedirect['destino'] = $destino;
    }

    echo '<script>window.location.replace("blank.php?' . http_build_query($queryRedirect) . '");</script>';
    return;
}

/* ==========================================================================
   3. CONSULTA INICIAL E ESTADO DA TELA
   ========================================================================== */
$lista_periodos = [];
$erro_inicial   = '';

try {
    $stmtPeriodos = $db->query("SELECT id, descricao FROM periodos ORDER BY descricao ASC");
    $lista_periodos = $stmtPeriodos->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $erro_inicial = 'Erro ao carregar períodos: ' . $e->getMessage();
}

$periodo_selecionado = trim((string) ($_GET['periodo_id'] ?? ($_POST['periodo_id'] ?? '')));
$celula_selecionada  = trim((string) ($_GET['celula_id'] ?? ($_POST['celula_id'] ?? '')));
$prova_selecionada   = trim((string) ($_GET['prova_id'] ?? ($_POST['prova_id'] ?? '')));
$serie_selecionada   = trim((string) ($_GET['serie_id'] ?? ($_POST['serie_id'] ?? '')));
$destino_selecionado = trim((string) ($_GET['destino'] ?? ($_POST['destino_exclusao'] ?? 'respostas')));
if (!in_array($destino_selecionado, ['respostas', 'gabaritos'], true)) {
    $destino_selecionado = 'respostas';
}

$series_disponiveis = ['1', '2', '3', '6', '7', '8', '9'];

// URL direta para o próprio excluiRespostas.php em /prisma/paginas/simulados/
$docRootAtual = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim(str_replace('\\', '/', (string) $_SERVER['DOCUMENT_ROOT']), '/') : '';
$dirAtual     = str_replace('\\', '/', __DIR__);
if ($docRootAtual !== '' && strpos($dirAtual, $docRootAtual) === 0) {
    $endpointAjaxBase = substr($dirAtual, strlen($docRootAtual)) . '/excluiRespostas.php';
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
        <div class="card-note">Remoção permanente de registros por prova e série nas tabelas gabaritos ou respostas</div>
      </div>
    </div>
  </div>

  <div class="excl-resp-alerta-info" role="note">
    <strong>Atenção:</strong> Preencha os filtros e clique em excluir para escolher na janela SweetAlert se deseja apagar os registros da tabela <strong>gabaritos</strong> ou da tabela <strong>respostas</strong>.
  </div>

  <form method="post" id="formExcluirRespostas" novalidate>
    <input type="hidden" name="acao_excluir_respostas" value="excluir">
    <input type="hidden" name="destino_exclusao" id="campoDestinoExclusao" value="<?= e($destino_selecionado) ?>">

    <div class="excl-resp-linhas">
      <!-- Linha 1: Período e Célula ocupando toda a largura -->
      <div class="excl-resp-grid-topo">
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
          <span class="excl-resp-ajuda">Linha 1 · Etapa 1: escolha o período.</span>
        </div>

        <div class="excl-resp-campo">
          <label class="excl-resp-label" for="selectCelulaId">
            <i class="ti ti-layout-grid" aria-hidden="true"></i>
            <span>Célula *</span>
          </label>
          <div class="excl-resp-select-wrap is-disabled">
            <i class="ti ti-category" aria-hidden="true"></i>
            <select name="celula_id" id="selectCelulaId" required disabled>
              <option value="">Selecione primeiro o período...</option>
            </select>
          </div>
          <span class="excl-resp-ajuda">Linha 1 · Etapa 2: filtrada pelo período.</span>
        </div>
      </div>

      <!-- Linha 2: Apenas Prova (Concurso) e Série ocupando toda a largura com o mesmo tamanho -->
      <div class="excl-resp-grid-base">
        <div class="excl-resp-campo">
          <label class="excl-resp-label" for="selectConcursoId">
            <i class="ti ti-file-text" aria-hidden="true"></i>
            <span>Prova (Concurso) *</span>
          </label>
          <div class="excl-resp-select-wrap is-disabled">
            <i class="ti ti-clipboard-list" aria-hidden="true"></i>
            <select name="prova_id" id="selectConcursoId" required disabled>
              <option value="">Selecione primeiro a célula...</option>
            </select>
          </div>
          <span class="excl-resp-ajuda">Linha 2 · Etapa 3: filtrada por período e célula.</span>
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
              <?php foreach ($series_disponiveis as $serieOpcao): ?>
                <option value="<?= e($serieOpcao) ?>" <?= $serie_selecionada === $serieOpcao ? 'selected' : '' ?>>
                  <?= e($serieOpcao) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <span class="excl-resp-ajuda">Linha 2 · Etapa 4: série alvo na exclusão.</span>
        </div>
      </div>
    </div>

    <div class="excl-resp-acoes">
      <button type="button" class="btn-ghost" id="btnLimparRespostas">
        <i class="ti ti-rotate-ccw" aria-hidden="true"></i>Limpar
      </button>
      <button type="submit" class="btn-excluir-respostas" id="btnExcluirRespostas">
        <i class="ti ti-trash" aria-hidden="true"></i>Excluir Respostas
      </button>
    </div>
  </form>
</section>

<script src="<?= e(assetExcluiRespostas('scripts/excluiRespostas.js')) ?>"></script>