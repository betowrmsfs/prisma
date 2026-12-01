<?php
/**
 * PRISMA - Listagem de Ocorrências Jurídicas (tabela juridico_ocorrencias)
 * Local: /prisma/paginas/ocorrencias/listarGraves.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('America/Cuiaba');

$ehAjax = isset($_GET['ajax']) && $_GET['ajax'] === '1';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $caminhosConexao = [
        __DIR__ . '/../../includes/conexao.php',
        __DIR__ . '/../../../config.php',
        __DIR__ . '/../../../conexao.php',
        __DIR__ . '/../includes/conexao.php',
        __DIR__ . '/includes/conexao.php',
    ];
    foreach ($caminhosConexao as $arqConexao) {
        if (is_file($arqConexao)) {
            require_once $arqConexao;
            if (isset($pdo) && ($pdo instanceof PDO)) {
                break;
            }
        }
    }
}

if (isset($pdo) && ($pdo instanceof PDO)) {
    try {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("SET NAMES utf8mb4");
    } catch (Throwable $e) {
    }
}

if (!function_exists('e')) {
    function e($valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

function obterSessaoUsuarioJuridico(): array
{
    $id = (int) (
        $_SESSION['juridico_id']
        ?? $_SESSION['usuario_id']
        ?? $_SESSION['id_usuario']
        ?? $_SESSION['user_id']
        ?? $_SESSION['id']
        ?? 0
    );

    $nome = trim((string) (
        $_SESSION['juridico_user']
        ?? $_SESSION['usuario_nome']
        ?? $_SESSION['nome_usuario']
        ?? $_SESSION['nome']
        ?? ''
    ));

    $email = trim((string) (
        $_SESSION['juridico_email']
        ?? $_SESSION['usuario_email']
        ?? $_SESSION['email']
        ?? ''
    ));

    return [
        'autenticado' => ($id > 0 || $email !== '' || $nome !== ''),
        'id'          => $id,
        'nome'        => $nome !== '' ? $nome : 'Usuário Jurídico',
        'email'       => $email,
    ];
}

$sessao = obterSessaoUsuarioJuridico();

if (!$sessao['autenticado']) {
    if ($ehAjax) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode([
            'status'   => 'error',
            'sucesso'  => false,
            'mensagem' => 'Sessão expirada ou não identificada. Faça login novamente.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!defined('DENTRO_DO_SISTEMA')) {
        header('Location: /prisma/login.php');
        exit;
    }
}

$STATUS_PERMITIDOS = [
    'ABERTURA / INVESTIGAÇÃO',
    'ACOMPANHAMENTO DA SITUAÇÃO',
    'ENCERRADA',
];

function formatarDataHoraBr(?string $valor): string
{
    $valor = trim((string) $valor);
    if ($valor === '' || $valor === '0000-00-00 00:00:00') {
        return '—';
    }
    $ts = strtotime($valor);
    return $ts !== false ? date('d/m/Y H:i', $ts) : $valor;
}

function detectarColunaModificacao(?PDO $pdo): string
{
    if (!($pdo instanceof PDO)) {
        return 'updated_at';
    }
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM juridico_ocorrencias")->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('update_at', $cols, true) && !in_array('updated_at', $cols, true)) {
            return 'update_at';
        }
        if (in_array('updated_at', $cols, true)) {
            return 'updated_at';
        }
        if (in_array('update_at', $cols, true)) {
            return 'update_at';
        }
    } catch (Throwable $e) {
    }
    return 'updated_at';
}

function detectarColunaVinculoAndamento(?PDO $pdo): ?string
{
    if (!($pdo instanceof PDO)) {
        return null;
    }
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM juridico_andamentos")->fetchAll(PDO::FETCH_COLUMN);
        $candidatas = [
            'ocorrencia_id',
            'id_ocorrencia',
            'ocorrencia',
            'juridico_ocorrencia_id',
            'id_juridico_ocorrencia',
        ];
        foreach ($candidatas as $cand) {
            foreach ($cols as $real) {
                if (strcasecmp($real, $cand) === 0) {
                    return $real;
                }
            }
        }
    } catch (Throwable $e) {
    }
    return null;
}

function detectarColunaOrdenacaoAndamento(?PDO $pdo): string
{
    if (!($pdo instanceof PDO)) {
        return 'id';
    }
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM juridico_andamentos")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['updated_at', 'update_at', 'created_at', 'data_hora', 'data', 'id'] as $cand) {
            foreach ($cols as $real) {
                if (strcasecmp($real, $cand) === 0) {
                    return $real;
                }
            }
        }
    } catch (Throwable $e) {
    }
    return 'id';
}

function detectarColunaDescricaoTipo(?PDO $pdo): string
{
    if (!($pdo instanceof PDO)) {
        return 'DESCRICAO';
    }
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM tipos")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['DESCRICAO', 'descricao', 'nome', 'NOME'] as $candidata) {
            if (in_array($candidata, $cols, true)) {
                return $candidata;
            }
        }
    } catch (Throwable $e) {
    }
    return 'DESCRICAO';
}

function detectarColunaSexoAluno(?PDO $pdo): ?string
{
    if (!($pdo instanceof PDO)) {
        return null;
    }
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM alunos")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['sexo', 'SEXO', 'genero', 'GENERO'] as $candidata) {
            if (in_array($candidata, $cols, true)) {
                return $candidata;
            }
        }
    } catch (Throwable $e) {
    }
    return null;
}

function resolverFotoAlunoJuridico(string $codigo, string $sexo, string $raizSite): string
{
    $sx = strtoupper(trim($sexo));
    $arqPadrao = ($sx === 'F' || $sx === 'FEMININO' || $sx === 'FEM')
        ? 'imgSemFeminino.jpg'
        : 'imgSemMasculino.jpg';

    $urlPadrao = '/prisma/uploads/alunos/' . $arqPadrao;
    if ($raizSite !== '' && is_file($raizSite . $urlPadrao)) {
        $urlPadrao .= '?v=' . (@filemtime($raizSite . $urlPadrao) ?: 1);
    }

    $codigoLimpo = trim($codigo);
    if ($codigoLimpo === '' || preg_match('/[\/\\\\]|\.\./', $codigoLimpo)) {
        return $urlPadrao;
    }

    $candidatos = array_unique([
        $codigoLimpo,
        strtolower($codigoLimpo),
        strtoupper($codigoLimpo),
    ]);

    if ($raizSite !== '') {
        foreach ($candidatos as $cod) {
            $rel = '/prisma/uploads/alunos/' . $cod . '.jpg';
            if (is_file($raizSite . $rel)) {
                $ver = @filemtime($raizSite . $rel) ?: 1;
                return $rel . '?v=' . $ver;
            }
        }
    }

    return $urlPadrao;
}

function consultarOcorrenciasJuridicas(?PDO $pdo, string $termoAluno, string $statusFiltro): array
{
    if (!($pdo instanceof PDO)) {
        throw new RuntimeException('Conexão com o banco de dados indisponível.');
    }

    $colModificacao  = detectarColunaModificacao($pdo);
    $colVinculoAnd   = detectarColunaVinculoAndamento($pdo);
    $colOrdenacaoAnd = detectarColunaOrdenacaoAndamento($pdo);
    $colTipoDesc     = detectarColunaDescricaoTipo($pdo);
    $colSexoAluno    = detectarColunaSexoAluno($pdo);
    $raizSite        = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');

    $where  = [];
    $params = [];

    $termoLimpo = mb_strtoupper(trim($termoAluno), 'UTF-8');
    if ($termoLimpo !== '') {
        $escaped = addcslashes($termoLimpo, '%_\\');
        $where[] = '(UPPER(TRIM(a.codigo)) = :codigo OR UPPER(a.nome) LIKE :nome)';
        $params[':codigo'] = $termoLimpo;
        $params[':nome']   = '%' . $escaped . '%';
    }

    $statusLimpo = mb_strtoupper(trim($statusFiltro), 'UTF-8');
    if ($statusLimpo !== '') {
        $where[] = 'UPPER(TRIM(o.status)) = :status';
        $params[':status'] = $statusLimpo;
    }

    $selectSexo = $colSexoAluno ? "COALESCE(a.`{$colSexoAluno}`, '') AS aluno_sexo" : "'' AS aluno_sexo";

    if ($colVinculoAnd) {
        $selectUser = "COALESCE(NULLIF(TRIM(u.nome), ''), '—') AS ultimo_usuario";
        $joinUser   = "LEFT JOIN juridico_andamentos ja ON ja.id = (
                            SELECT ja2.id
                            FROM juridico_andamentos ja2
                            WHERE ja2.`{$colVinculoAnd}` = o.id
                            ORDER BY ja2.`{$colOrdenacaoAnd}` DESC, ja2.id DESC
                            LIMIT 1
                        )
                        LEFT JOIN usuarios u ON u.id = ja.digitador";
    } else {
        $selectUser = "'—' AS ultimo_usuario";
        $joinUser   = "";
    }

    $sql = "SELECT
                o.id,
                a.codigo AS aluno_codigo,
                a.nome   AS aluno_nome,
                {$selectSexo},
                COALESCE(t.`{$colTipoDesc}`, 'NÃO INFORMADO') AS tipo_descricao,
                o.gravidade,
                o.status,
                o.created_at,
                o.`{$colModificacao}` AS ultima_modificacao,
                {$selectUser}
            FROM juridico_ocorrencias o
            INNER JOIN alunos a ON a.id = o.aluno
            LEFT JOIN tipos t   ON t.id = o.tipo
            {$joinUser}";

    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= " ORDER BY o.`{$colModificacao}` DESC, o.created_at DESC, o.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($linhas as &$item) {
        $item['aluno_codigo']           = mb_strtoupper(trim((string) ($item['aluno_codigo'] ?? '')), 'UTF-8');
        $item['aluno_nome']             = mb_strtoupper(trim((string) ($item['aluno_nome'] ?? '')), 'UTF-8');
        $item['aluno_sexo']             = strtoupper(trim((string) ($item['aluno_sexo'] ?? '')));
        $item['tipo_descricao']         = mb_strtoupper(trim((string) ($item['tipo_descricao'] ?? 'NÃO INFORMADO')), 'UTF-8');
        $item['gravidade']              = trim((string) ($item['gravidade'] ?? ''));
        $item['status']                 = mb_strtoupper(trim((string) ($item['status'] ?? '')), 'UTF-8');
        $item['created_at_fmt']         = formatarDataHoraBr($item['created_at'] ?? null);
        $item['ultima_modificacao_fmt'] = formatarDataHoraBr($item['ultima_modificacao'] ?? null);
        $usrLimpo                       = trim((string) ($item['ultimo_usuario'] ?? ''));
        $item['ultimo_usuario']         = $usrLimpo !== '' ? mb_strtoupper($usrLimpo, 'UTF-8') : '—';
        $item['foto_url']               = resolverFotoAlunoJuridico($item['aluno_codigo'], $item['aluno_sexo'], $raizSite);
    }
    unset($item);

    return $linhas;
}

$filtroAluno  = trim((string) ($_GET['aluno'] ?? ''));
$filtroStatus = trim((string) ($_GET['status'] ?? ''));
$paginaAtual  = max(1, (int) ($_GET['pagina_num'] ?? $_GET['p'] ?? 1));
$porPagina    = 2;

if ($filtroStatus !== '' && !in_array(mb_strtoupper($filtroStatus, 'UTF-8'), $STATUS_PERMITIDOS, true)) {
    $filtroStatus = '';
}

if ($ehAjax) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $flagsJson = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    try {
        $registros = consultarOcorrenciasJuridicas($pdo, $filtroAluno, $filtroStatus);
        echo json_encode([
            'status'    => 'success',
            'sucesso'   => true,
            'total'     => count($registros),
            'registros' => $registros,
        ], $flagsJson);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'status'   => 'error',
            'sucesso'  => false,
            'mensagem' => 'Erro ao consultar ocorrências jurídicas: ' . $e->getMessage(),
        ], $flagsJson);
    }
    exit;
}

$registrosIniciais = [];
$erroConsulta      = '';

try {
    $registrosIniciais = consultarOcorrenciasJuridicas($pdo, $filtroAluno, $filtroStatus);
} catch (Throwable $e) {
    $erroConsulta = 'Erro ao carregar ocorrências jurídicas: ' . $e->getMessage();
}

$totalRegistrosInicial = count($registrosIniciais);
$totalPaginasInicial   = max(1, (int) ceil($totalRegistrosInicial / $porPagina));
if ($paginaAtual > $totalPaginasInicial) {
    $paginaAtual = $totalPaginasInicial;
}
$offsetInicial    = ($paginaAtual - 1) * $porPagina;
$cardsPaginaAtual = array_slice($registrosIniciais, $offsetInicial, $porPagina);

$endpointListar = '/prisma/paginas/ocorrencias/listarGraves.php';
$urlCssJur      = '/prisma/estilos/listarGraves.css';
$urlJsJur       = '/prisma/scripts/listarGraves.js';
$raizSite       = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$verCssJur      = @filemtime($raizSite . $urlCssJur) ?: 1;
$verJsJur       = @filemtime($raizSite . $urlJsJur) ?: 1;
$embutidoEmLayout = defined('DENTRO_DO_SISTEMA');
?>
<?php if (!$embutidoEmLayout): ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Listagem de Ocorrências Jurídicas — PRISMA</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
<?php endif; ?>

<link rel="stylesheet" href="<?= htmlspecialchars($urlCssJur . '?v=' . $verCssJur, ENT_QUOTES, 'UTF-8') ?>">

<div class="jur-swoosh" aria-hidden="true"></div>

<div class="jur-wrap" id="jurGravesRoot">
    <nav class="jur-path-bar" aria-label="Caminho da tela">
        <a href="/prisma/blank.php?pagina=dashboard">Início</a>
        <span class="jur-path-sep">/</span>
        <span>ocorrencias</span>
        <span class="jur-path-sep">/</span>
        <span>listarGraves</span>
    </nav>

    <div class="jur-card">
        <div class="jur-card-header">
            <span><i class="fa fa-gavel"></i> Ocorrências Jurídicas Registradas</span>
            <span class="jur-counter-badge" id="total-badge">
                <i class="fa fa-th-large"></i>
                <span id="total-txt"><?= $totalRegistrosInicial ?> registro(s)</span>
            </span>
        </div>

        <div class="jur-card-body">
            <?php if ($erroConsulta !== ''): ?>
                <div class="jur-aviso"><i class="fa fa-exclamation-triangle"></i> <?= e($erroConsulta) ?></div>
            <?php endif; ?>

            <form id="form-filtros" class="filtros-grid" action="/prisma/blank.php" method="get">
                <input type="hidden" name="pagina" value="ocorrencias/listarGraves">

                <div>
                    <label class="lbl" for="filtro-aluno">Aluno (código ou parte do nome)</label>
                    <div class="field">
                        <span class="ico"><i class="fa fa-graduation-cap"></i></span>
                        <input
                            type="text"
                            id="filtro-aluno"
                            name="aluno"
                            value="<?= e($filtroAluno) ?>"
                            placeholder="DIGITE O CÓDIGO OU PARTE DO NOME DO ALUNO"
                            autocomplete="off"
                        >
                    </div>
                </div>

                <div>
                    <label class="lbl" for="filtro-status">Status da ocorrência</label>
                    <div class="field">
                        <span class="ico"><i class="fa fa-filter"></i></span>
                        <select id="filtro-status" name="status">
                            <option value="">TODOS OS STATUS</option>
                            <?php foreach ($STATUS_PERMITIDOS as $st): ?>
                                <option value="<?= e($st) ?>" <?= mb_strtoupper($filtroStatus, 'UTF-8') === $st ? 'selected' : '' ?>>
                                    <?= e($st) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="filtros-acoes">
                    <button type="button" class="btn-prisma btn-prisma-light" id="btn-limpar-filtros">
                        <i class="fa fa-eraser"></i> Limpar
                    </button>
                </div>
            </form>

            <div id="grid-ocorrencias">
                <?php if (empty($cardsPaginaAtual)): ?>
                    <div class="estado-vazio">
                        <i class="fa fa-folder-open-o"></i>
                        Nenhuma ocorrência jurídica encontrada para os filtros informados.
                    </div>
                <?php else: ?>
                    <div class="jur-cards-grid">
                        <?php foreach ($cardsPaginaAtual as $reg): ?>
                            <?php
                                $stUpper = mb_strtoupper($reg['status'], 'UTF-8');
                                $clsSt = 'st-outro';
                                if ($stUpper === 'ABERTURA / INVESTIGAÇÃO') {
                                    $clsSt = 'st-abertura';
                                } elseif ($stUpper === 'ACOMPANHAMENTO DA SITUAÇÃO') {
                                    $clsSt = 'st-andamento';
                                } elseif ($stUpper === 'ENCERRADA') {
                                    $clsSt = 'st-encerrada';
                                }

                                $grUpper = mb_strtoupper($reg['gravidade'], 'UTF-8');
                                $clsGr = 'gr-media';
                                if ($grUpper === 'BAIXA') {
                                    $clsGr = 'gr-baixa';
                                } elseif ($grUpper === 'ALTA') {
                                    $clsGr = 'gr-alta';
                                } elseif ($grUpper === 'CRÍTICA' || $grUpper === 'CRITICA') {
                                    $clsGr = 'gr-critica';
                                }

                                $sxPadrao = ($reg['aluno_sexo'] === 'F' || $reg['aluno_sexo'] === 'FEMININO' || $reg['aluno_sexo'] === 'FEM')
                                    ? '/prisma/uploads/alunos/imgSemFeminino.jpg'
                                    : '/prisma/uploads/alunos/imgSemMasculino.jpg';
                            ?>
                            <article class="jur-ocorrencia-card">
                                <header class="jur-oc-card-header" title="<?= e($reg['tipo_descricao']) ?>">
                                    <div class="jur-oc-tipo-header">
                                        <i class="fa fa-tag"></i>
                                        <span><?= e($reg['tipo_descricao']) ?></span>
                                    </div>
                                    <span class="badge-pill <?= $clsGr ?>" title="Gravidade">
                                        <i class="fa fa-exclamation-circle"></i>
                                        <?= e($grUpper !== '' ? $grUpper : 'NÃO INFORMADA') ?>
                                    </span>
                                </header>

                                <div class="jur-oc-card-body">
                                    <div class="jur-oc-topo-foto">
                                        <div class="jur-foto-moldura">
                                            <img
                                                src="<?= e($reg['foto_url']) ?>"
                                                alt="Foto de <?= e($reg['aluno_nome']) ?>"
                                                loading="lazy"
                                                onerror="this.onerror=null;this.src='<?= e($sxPadrao) ?>';"
                                            >
                                        </div>
                                        <div class="jur-oc-resumo-aluno">
                                            <span class="jur-oc-rotulo-mini">Código do Aluno</span>
                                            <span class="jur-oc-codigo-destaque"><?= e($reg['aluno_codigo'] !== '' ? $reg['aluno_codigo'] : '—') ?></span>
                                            <span class="jur-oc-rotulo-mini" style="margin-top:4px;">Aluno</span>
                                            <span class="jur-oc-nome-destaque"><?= e($reg['aluno_nome']) ?></span>
                                        </div>
                                    </div>

                                    <div class="jur-oc-badges">
                                        <span class="badge-pill <?= $clsSt ?>" title="Status">
                                            <i class="fa fa-info-circle"></i>
                                            <?= e($reg['status'] !== '' ? $reg['status'] : 'NÃO INFORMADO') ?>
                                        </span>
                                    </div>

                                    <div class="jur-oc-datas">
                                        <div class="jur-oc-data-linha">
                                            <span class="jur-oc-data-lbl"><i class="fa fa-calendar-plus-o"></i> Criação:</span>
                                            <span class="jur-oc-data-val"><?= e($reg['created_at_fmt']) ?></span>
                                        </div>
                                        <div class="jur-oc-data-linha">
                                            <span class="jur-oc-data-lbl"><i class="fa fa-clock-o"></i> Modificação:</span>
                                            <span class="jur-oc-data-val"><?= e($reg['ultima_modificacao_fmt']) ?></span>
                                        </div>
                                        <div class="jur-oc-data-linha">
                                            <span class="jur-oc-data-lbl"><i class="fa fa-user-o"></i> Último usuário:</span>
                                            <span class="jur-oc-usuario-val"><?= e($reg['ultimo_usuario']) ?></span>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div id="paginacao-ocorrencias">
                <?php if ($totalRegistrosInicial > 0): ?>
                    <?php
                        $inicioExibido = $offsetInicial + 1;
                        $fimExibido    = min($totalRegistrosInicial, $offsetInicial + count($cardsPaginaAtual));
                    ?>
                    <div class="paginacao-container">
                        <div class="paginacao-info">
                            Exibindo <strong><?= $inicioExibido ?>–<?= $fimExibido ?></strong> de <strong><?= $totalRegistrosInicial ?></strong> ocorrência(s) · Página <strong><?= $paginaAtual ?></strong> de <strong><?= $totalPaginasInicial ?></strong>
                        </div>
                        <?php if ($totalPaginasInicial > 1): ?>
                            <ul class="pagination-azul">
                                <li class="<?= $paginaAtual <= 1 ? 'disabled' : '' ?>">
                                    <button type="button" data-pagina="<?= max(1, $paginaAtual - 1) ?>" <?= $paginaAtual <= 1 ? 'disabled' : '' ?>>
                                        <i class="fa fa-chevron-left"></i> Anterior
                                    </button>
                                </li>
                                <?php for ($p = 1; $p <= $totalPaginasInicial; $p++): ?>
                                    <li class="<?= $p === $paginaAtual ? 'active' : '' ?>">
                                        <button type="button" data-pagina="<?= $p ?>"><?= $p ?></button>
                                    </li>
                                <?php endfor; ?>
                                <li class="<?= $paginaAtual >= $totalPaginasInicial ? 'disabled' : '' ?>">
                                    <button type="button" data-pagina="<?= min($totalPaginasInicial, $paginaAtual + 1) ?>" <?= $paginaAtual >= $totalPaginasInicial ? 'disabled' : '' ?>>
                                        Próxima <i class="fa fa-chevron-right"></i>
                                    </button>
                                </li>
                            </ul>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
window.JUR_GRAVES_CFG = <?= json_encode([
    'endpointListar'    => $endpointListar,
    'porPagina'         => (int) $porPagina,
    'paginaAtual'       => (int) $paginaAtual,
    'registrosIniciais' => $registrosIniciais,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
</script>
<script src="<?= htmlspecialchars($urlJsJur . '?v=' . $verJsJur, ENT_QUOTES, 'UTF-8') ?>"></script>

<?php if (!$embutidoEmLayout): ?>
</body>
</html>
<?php endif; ?>