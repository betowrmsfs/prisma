<?php
/**
 * PRISMA - Carômetro (Foto dos Alunos por Célula e Sala)
 * Caminho: /prisma/paginas/geral/carometro.php (blank.php?pagina=geral/carometro)
 * Assets:  /prisma/estilos/carometro.css  |  /prisma/scripts/carometro.js
 *
 * Este mesmo arquivo atende o AJAX (?action=buscar_alunos), chamado diretamente pelo JS,
 * pois o blank.php devolve a página inteira (layout/menu) e não apenas o JSON.
 */

/* Pasta pública das fotos dos alunos (arquivo: {codigo}.jpg). */
$urlBaseFotos = '/prisma/uploads/alunos/';

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetCarometro')) {
    function assetCarometro(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('cmAssetVersionado')) {
    /**
     * URL do asset com ?v=timestamp do arquivo (evita cache antigo após alterações).
     * Os arquivos ficam em /prisma/estilos e /prisma/scripts (dois níveis acima de /prisma/paginas/geral).
     */
    function cmAssetVersionado(string $caminhoRelativo): string {
        $url   = assetCarometro($caminhoRelativo);
        $fs    = __DIR__ . '/../../' . ltrim($caminhoRelativo, '/');
        $mtime = is_file($fs) ? (int) @filemtime($fs) : 0;
        if ($mtime > 0) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . 'v=' . $mtime;
        }
        return $url;
    }
}

if (!function_exists('cmIdUsuarioLogado')) {
    function cmIdUsuarioLogado(): int {
        foreach (['id', 'usuario_id', 'id_usuario', 'user_id', 'usuario_logado_id', 'uid', 'prof_id', 'professor_id'] as $chave) {
            if (isset($_SESSION[$chave]) && is_numeric($_SESSION[$chave]) && (int) $_SESSION[$chave] > 0) {
                return (int) $_SESSION[$chave];
            }
        }
        foreach (['usuario', 'user', 'usuario_logado', 'login'] as $chave) {
            if (isset($_SESSION[$chave]) && is_array($_SESSION[$chave])) {
                foreach (['id', 'usuario_id', 'id_usuario'] as $sub) {
                    if (isset($_SESSION[$chave][$sub]) && is_numeric($_SESSION[$chave][$sub]) && (int) $_SESSION[$chave][$sub] > 0) {
                        return (int) $_SESSION[$chave][$sub];
                    }
                }
            }
        }
        return 0;
    }
}

/* =========================================================================
   INTERCEPTAÇÃO AJAX (antes de qualquer saída ou redirecionamento)
   ========================================================================= */
if (isset($_GET['action']) && $_GET['action'] === 'buscar_alunos') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    ini_set('display_errors', '0');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (cmIdUsuarioLogado() <= 0) {
        http_response_code(401);
        echo json_encode(['alunos' => [], 'error' => 'Sessão expirada. Faça login novamente.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (file_exists(__DIR__ . '/../../includes/conexao.php')) {
        require_once __DIR__ . '/../../includes/conexao.php';
    } elseif (file_exists('../includes/conexao.php')) {
        require_once '../includes/conexao.php';
    } elseif (file_exists('includes/conexao.php')) {
        require_once 'includes/conexao.php';
    }

    $salaId = isset($_GET['sala_id']) ? (int) $_GET['sala_id'] : 0;

    if (isset($pdo) && $salaId > 0) {
        try {
            $anoAtual = date('Y');

            /*
             * Traz todos os alunos vinculados à sala na tabela `alunos`,
             * independente de existirem ou não registros na tabela `geral`.
             */
            $sqlBase = "
                SELECT DISTINCT
                       a.id       AS aluno_id,
                       COALESCE(NULLIF(TRIM(a.codigo), ''), '') AS CODIGO,
                       COALESCE(NULLIF(TRIM(a.nome), ''), 'Sem Nome') AS NOME,
                       COALESCE(NULLIF(TRIM(g.email), ''), '')   AS EMAIL,
                       COALESCE(NULLIF(TRIM(g.celular), ''), '') AS CELULAR,
                       CASE
                           WHEN g.nascimento IS NOT NULL
                            AND CAST(g.nascimento AS CHAR) <> ''
                            AND CAST(g.nascimento AS CHAR) <> '0000-00-00'
                           THEN DATE_FORMAT(g.nascimento, '%d/%m/%Y')
                           ELSE ''
                       END        AS NASCIMENTO,
                       COALESCE(NULLIF(TRIM(a.situacao), ''), 'ATIVO') AS SITUACAO,
                       COALESCE(NULLIF(TRIM(a.sexo), ''), '') AS SEXO,
                       ast.Ano    AS ANO
                  FROM alunos_sala ast
            INNER JOIN alunos a
                    ON a.id = ast.Aluno
             LEFT JOIN geral g
                    ON g.alunoId = a.id
                 WHERE ast.Sala = :sala_id
            ";

            $stmtAno = $pdo->prepare($sqlBase . " AND ast.Ano = :ano ORDER BY NOME ASC");
            $stmtAno->execute([
                ':sala_id' => $salaId,
                ':ano'     => $anoAtual,
            ]);
            $alunos = $stmtAno->fetchAll(PDO::FETCH_ASSOC);

            if (!$alunos) {
                $stmtTodos = $pdo->prepare($sqlBase . " ORDER BY ast.Ano DESC, NOME ASC");
                $stmtTodos->execute([':sala_id' => $salaId]);
                $alunos = $stmtTodos->fetchAll(PDO::FETCH_ASSOC);
            }

            echo json_encode(['alunos' => $alunos], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $ex) {
            http_response_code(500);
            echo json_encode([
                'alunos' => [],
                'error'  => 'Não foi possível consultar os alunos desta sala.',
            ], JSON_UNESCAPED_UNICODE);
        }
    } else {
        echo json_encode([
            'alunos' => [],
            'error'  => 'Conexão PDO não disponível ou sala não informada.',
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
/* ------------------------------------------------------------------------- */

// Validação padrão de segurança da página normal
if (!defined('DENTRO_DO_SISTEMA')) {
    header('Location: ../../blank.php?pagina=geral/carometro');
    exit();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($pdo)) {
    if (file_exists(__DIR__ . '/../../includes/conexao.php')) {
        require_once __DIR__ . '/../../includes/conexao.php';
    } elseif (file_exists('../includes/conexao.php')) {
        require_once '../includes/conexao.php';
    } elseif (file_exists('includes/conexao.php')) {
        require_once 'includes/conexao.php';
    }
}

if (!isset($pdo)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

// URL deste arquivo relativa à raiz do site (o AJAX chama este arquivo diretamente)
$__docRoot = str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
$__arquivo = str_replace('\\', '/', (string) realpath(__FILE__));
if ($__docRoot !== '' && strpos($__arquivo, $__docRoot) === 0) {
    $urlAjaxAlunos = substr($__arquivo, strlen($__docRoot)) . '?action=buscar_alunos';
} else {
    $urlAjaxAlunos = 'blank.php?pagina=geral/carometro&action=buscar_alunos';
}

/* =========================================================================
   CARREGAMENTO INICIAL: CÉLULAS E SALAS
   A célula da sala é a própria (salas.celula) ou, se vazia, a da série (series.celula).
   ========================================================================= */
$todasAsCelulas = [];
$todasAsSalas   = [];

try {
    $todasAsCelulas = $pdo->query("SELECT id, descricao FROM celulas ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);

    $todasAsSalas = $pdo->query("
        SELECT s.id,
               s.gstp,
               s.turno,
               s.serie,
               COALESCE(NULLIF(s.celula, 0), ser.celula) AS celula
          FROM salas s
     LEFT JOIN series ser ON ser.id = s.serie
      ORDER BY s.gstp ASC, s.id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $ex) {
    // Tabelas ausentes: a página abre vazia
}

$filtro_celula  = max(0, (int) ($_GET['filtro_celula'] ?? 0));
$filtro_sala_id = max(0, (int) ($_GET['filtro_sala_id'] ?? 0));

$salasDaCelula = array_values(array_filter($todasAsSalas, function ($s) use ($filtro_celula) {
    return $filtro_celula > 0 && (int) $s['celula'] === $filtro_celula;
}));

if ($filtro_sala_id > 0) {
    $idsValidos = array_map(fn($s) => (int) $s['id'], $salasDaCelula);
    if (!in_array($filtro_sala_id, $idsValidos, true)) {
        $filtro_sala_id = 0;
    }
}

$tem_algum_filtro = ($filtro_celula > 0 || $filtro_sala_id > 0);

$dadosSalasJson = json_encode(
    array_map(fn($s) => [
        'id'     => (int) $s['id'],
        'gstp'   => (string) $s['gstp'],
        'turno'  => (string) ($s['turno'] ?? ''),
        'celula' => (int) $s['celula'],
    ], $todasAsSalas),
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
) ?: '[]';
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="stylesheet" href="<?= e(assetCarometro('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(cmAssetVersionado('estilos/carometro.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">geral</span>
  <span class="sep">/</span>
  <span class="atual">Foto dos Alunos</span>
</nav>

<section class="card alunos-card" id="cmApp"
         data-ajax="<?= e($urlAjaxAlunos) ?>"
         data-fotos="<?= e($urlBaseFotos) ?>"
         data-pagina="geral/carometro">

  <div class="cm-toolbar">
    <div class="cm-toolbar-titulo">
      <div class="card-title">Foto dos Alunos</div>
      <div class="card-note">Carômetro: alunos por célula e sala</div>
    </div>

    <div class="cm-filtros-linha" id="cmFiltrosLinha">
      <label class="cm-select-campo">
        <i class="ti ti-layout-grid" aria-hidden="true"></i>
        <select id="f_celula" aria-label="1. Célula">
          <option value="">-- 1. Célula --</option>
          <?php foreach ($todasAsCelulas as $c):
              $cId = (int) $c['id'];
          ?>
            <option value="<?= $cId ?>" <?= ($filtro_celula === $cId) ? 'selected' : '' ?>><?= e($c['descricao']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="cm-select-campo <?= ($filtro_celula <= 0) ? 'is-disabled' : '' ?>">
        <i class="ti ti-door" aria-hidden="true"></i>
        <select id="f_sala"
                class="<?= ($filtro_celula <= 0) ? 'select-disabled' : '' ?>"
                <?= ($filtro_celula <= 0) ? 'disabled' : '' ?>
                aria-label="2. Sala / GSTP">
          <option value=""><?= ($filtro_celula <= 0) ? '-- Aguardando Célula --' : '-- 2. Sala / GSTP --' ?></option>
          <?php foreach ($salasDaCelula as $sl):
              $slId = (int) $sl['id'];
              $rot  = $sl['gstp'] . (($sl['turno'] ?? '') !== '' ? ' — Turno: ' . $sl['turno'] : '');
          ?>
            <option value="<?= $slId ?>" <?= ($filtro_sala_id === $slId) ? 'selected' : '' ?>><?= e($rot) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <a class="btn-ghost cm-btn-limpar<?= $tem_algum_filtro ? '' : ' is-oculto' ?>"
         id="btnLimparFiltrosCm"
         href="blank.php?pagina=geral/carometro"
         <?= $tem_algum_filtro ? '' : 'aria-hidden="true" tabindex="-1"' ?>>Limpar</a>
    </div>
  </div>

  <div class="cm-painel">
    <div class="cm-painel-topo">
      <h3 class="cm-painel-titulo">
        <i class="ti ti-users" aria-hidden="true"></i>
        Quadro de Alunos
        <span class="cm-painel-badges">
          <span class="cm-painel-badge" id="cmBadgeTotal">0 alunos</span>
          <span class="cm-painel-badge is-inativos" id="cmBadgeInativos" style="display: none;">0 inativo(s)</span>
        </span>
      </h3>
    </div>

    <div class="cm-painel-corpo" id="areaResultadosCarometro" aria-live="polite">
      <div class="cm-estado" id="cmEstado">
        <i class="ti ti-users" aria-hidden="true"></i>
        Selecione uma Célula e uma Sala acima para carregar a lista de alunos.
      </div>
      <div class="cm-grid" id="lista_alunos"></div>
      <nav class="cm-paginacao" id="cmPaginacao" aria-label="Paginação do quadro de alunos" style="display: none;"></nav>
    </div>
  </div>

  <script type="application/json" id="cmDadosSalas"><?= $dadosSalasJson ?></script>
</section>

<script src="<?= e(cmAssetVersionado('scripts/carometro.js')) ?>"></script>