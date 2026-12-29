<?php
/**
 * PRISMA - Listagem de Ocorrências Jurídicas (tabela juridico_ocorrencias)
 * Local: /prisma/paginas/ocorrencias/listarGraves.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('America/Cuiaba');

$ehPost = ($_SERVER['REQUEST_METHOD'] === 'POST');
$ehAjax = (isset($_GET['ajax']) && $_GET['ajax'] === '1') || $ehPost;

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

/* Status exibidos no filtro, na ordem em que devem aparecer no dropdown */
$STATUS_PERMITIDOS = [
    'ABERTURA',
    'EM ANDAMENTO',
    'AGUARDANDO PARECER JURÍDICO',
    'ENCERRADA',
];

/**
 * Cada status exibido e os valores antigos que podem estar gravados no banco.
 */
function statusAliasesJur(): array
{
    return [
        'ABERTURA'                    => ['ABERTURA', 'ABERTURA / INVESTIGAÇÃO', 'ABERTURA / INVESTIGACAO'],
        'EM ANDAMENTO'                => ['EM ANDAMENTO'],
        'AGUARDANDO PARECER JURÍDICO' => ['AGUARDANDO PARECER JURÍDICO', 'AGUARDANDO DECISÃO JURÍDICA', 'ACOMPANHAMENTO DA SITUAÇÃO'],
        'ENCERRADA'                   => ['ENCERRADA'],
    ];
}

/**
 * Converte qualquer valor de status (novo ou antigo) para o nome exibido.
 */
function canonicalizarStatusJur(?string $status): string
{
    $s = mb_strtoupper(trim((string) $status), 'UTF-8');
    foreach (statusAliasesJur() as $canonico => $lista) {
        if (in_array($s, $lista, true)) {
            return $canonico;
        }
    }
    return $s;
}

$GRAVIDADES_PERMITIDAS = [
    'Baixa',
    'Média',
    'Alta',
    'Crítica',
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

function normalizarEnvolvidoJur(?string $valor): string
{
    $v = mb_strtolower(trim((string) $valor), 'UTF-8');
    if (in_array($v, ['funcionario', 'funcionário'], true)) {
        return 'Funcionário';
    }
    return 'Aluno';
}

function normalizarGravidadeJur(?string $valor): string
{
    $v = mb_strtolower(trim((string) $valor), 'UTF-8');
    if ($v === 'baixa') return 'Baixa';
    if ($v === 'alta') return 'Alta';
    if ($v === 'crítica' || $v === 'critica') return 'Crítica';
    return 'Média';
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

function colunaExisteOcorrencias(?PDO $pdo, string $coluna): bool
{
    if (!($pdo instanceof PDO)) {
        return false;
    }
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM juridico_ocorrencias")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($cols as $real) {
            if (strcasecmp((string) $real, $coluna) === 0) {
                return true;
            }
        }
    } catch (Throwable $e) {
    }
    return false;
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
    $temEnvolvido    = colunaExisteOcorrencias($pdo, 'envolvido');
    $temLocalFato    = colunaExisteOcorrencias($pdo, 'localFato');
    $temRelatoFatos  = colunaExisteOcorrencias($pdo, 'relatoFatos');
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

    /* Filtro de status: compara com o status atual e com os valores antigos gravados */
    $statusCanonico = canonicalizarStatusJur($statusFiltro);
    if ($statusCanonico !== '') {
        $aliasesStatus = statusAliasesJur()[$statusCanonico] ?? [$statusCanonico];
        $marcadoresSt  = [];
        foreach (array_values($aliasesStatus) as $idxSt => $valorSt) {
            $marcadoresSt[]               = ':status' . $idxSt;
            $params[':status' . $idxSt]   = $valorSt;
        }
        $where[] = 'UPPER(TRIM(o.status)) IN (' . implode(', ', $marcadoresSt) . ')';
    }

    $selectSexo      = $colSexoAluno ? "COALESCE(a.`{$colSexoAluno}`, '') AS aluno_sexo" : "'' AS aluno_sexo";
    $selectEnvolvido = $temEnvolvido ? "COALESCE(o.envolvido, 'Aluno') AS envolvido" : "'Aluno' AS envolvido";
    $selectLocal     = $temLocalFato ? "COALESCE(o.localFato, '') AS localFato" : "'' AS localFato";
    $selectRelato    = $temRelatoFatos ? "COALESCE(o.relatoFatos, '') AS relatoFatos" : "'' AS relatoFatos";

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
                {$selectEnvolvido},
                a.codigo AS aluno_codigo,
                a.nome   AS aluno_nome,
                {$selectSexo},
                COALESCE(t.`{$colTipoDesc}`, 'NÃO INFORMADO') AS tipo_descricao,
                o.gravidade,
                {$selectLocal},
                {$selectRelato},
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
        $item['envolvido']              = normalizarEnvolvidoJur($item['envolvido'] ?? 'Aluno');
        $item['aluno_codigo']           = mb_strtoupper(trim((string) ($item['aluno_codigo'] ?? '')), 'UTF-8');
        $item['aluno_nome']             = mb_strtoupper(trim((string) ($item['aluno_nome'] ?? '')), 'UTF-8');
        $item['aluno_sexo']             = strtoupper(trim((string) ($item['aluno_sexo'] ?? '')));
        $item['tipo_descricao']         = mb_strtoupper(trim((string) ($item['tipo_descricao'] ?? 'NÃO INFORMADO')), 'UTF-8');
        $item['gravidade']              = normalizarGravidadeJur($item['gravidade'] ?? 'Média');
        $item['localFato']              = mb_strtoupper(trim((string) ($item['localFato'] ?? '')), 'UTF-8');
        $item['relatoFatos']            = mb_strtoupper(trim((string) ($item['relatoFatos'] ?? '')), 'UTF-8');
        $item['status']                 = canonicalizarStatusJur($item['status'] ?? '');
        $item['created_at_fmt']         = formatarDataHoraBr($item['created_at'] ?? null);
        $item['ultima_modificacao_fmt'] = formatarDataHoraBr($item['ultima_modificacao'] ?? null);
        $usrLimpo                       = trim((string) ($item['ultimo_usuario'] ?? ''));
        $item['ultimo_usuario']         = $usrLimpo !== '' ? mb_strtoupper($usrLimpo, 'UTF-8') : '—';
        $item['foto_url']               = resolverFotoAlunoJuridico($item['aluno_codigo'], $item['aluno_sexo'], $raizSite);
    }
    unset($item);

    return $linhas;
}

/* ---------- Alteração Ajax de dados permitidos da ocorrência ---------- */
if ($ehPost) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $flagsJson = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    $responder = function (bool $ok, string $mensagem, array $extra = [], int $httpCode = 200) use ($flagsJson): void {
        http_response_code($httpCode);
        echo json_encode(array_merge([
            'status'   => $ok ? 'success' : 'error',
            'sucesso'  => $ok,
            'mensagem' => $mensagem,
        ], $extra), $flagsJson);
        exit;
    };

    if (!($pdo instanceof PDO)) {
        $responder(false, 'Conexão com o banco de dados indisponível.', [], 500);
    }

    $acao = trim((string) ($_POST['acao'] ?? 'editar_ocorrencia'));
    if ($acao !== 'editar_ocorrencia') {
        $responder(false, 'Ação inválida.', [], 400);
    }

    $idOcorrencia = (int) ($_POST['id'] ?? 0);
    if ($idOcorrencia <= 0) {
        $responder(false, 'ID da ocorrência inválido.', [], 422);
    }

    $envolvidoBruto = trim((string) ($_POST['envolvido'] ?? ''));
    $envolvidoLower = mb_strtolower($envolvidoBruto, 'UTF-8');
    if (!in_array($envolvidoLower, ['aluno', 'funcionario', 'funcionário'], true)) {
        $responder(false, 'O campo envolvido deve ser Aluno ou Funcionário.', [], 422);
    }
    $envolvido = normalizarEnvolvidoJur($envolvidoBruto);

    $gravidadeBruta = trim((string) ($_POST['gravidade'] ?? ''));
    if (!in_array($gravidadeBruta, $GRAVIDADES_PERMITIDAS, true)) {
        $responder(false, 'Selecione uma gravidade válida.', [], 422);
    }
    $gravidade = normalizarGravidadeJur($gravidadeBruta);

    $localFato   = mb_strtoupper(trim((string) ($_POST['localFato'] ?? '')), 'UTF-8');
    $relatoFatos = mb_strtoupper(trim((string) ($_POST['relatoFatos'] ?? '')), 'UTF-8');

    if (mb_strlen($localFato, 'UTF-8') > 255) {
        $responder(false, 'O local deve ter no máximo 255 caracteres.', [], 422);
    }
    if ($relatoFatos === '') {
        $responder(false, 'Preencha o relato dos fatos.', [], 422);
    }

    try {
        $stmtCheck = $pdo->prepare("SELECT id FROM juridico_ocorrencias WHERE id = :id LIMIT 1");
        $stmtCheck->execute([':id' => $idOcorrencia]);
        if (!$stmtCheck->fetchColumn()) {
            $responder(false, 'Ocorrência não encontrada.', [], 404);
        }

        $sets   = [];
        $params = [
            ':gravidade' => $gravidade,
            ':id'        => $idOcorrencia,
        ];

        $sets[] = 'gravidade = :gravidade';

        if (colunaExisteOcorrencias($pdo, 'envolvido')) {
            $sets[] = 'envolvido = :envolvido';
            $params[':envolvido'] = $envolvido;
        }
        if (colunaExisteOcorrencias($pdo, 'localFato')) {
            $sets[] = 'localFato = :localFato';
            $params[':localFato'] = $localFato !== '' ? $localFato : null;
        }
        if (colunaExisteOcorrencias($pdo, 'relatoFatos')) {
            $sets[] = 'relatoFatos = :relatoFatos';
            $params[':relatoFatos'] = $relatoFatos;
        }

        $colMod = detectarColunaModificacao($pdo);
        if (colunaExisteOcorrencias($pdo, $colMod)) {
            $sets[] = "`{$colMod}` = :modificado_em";
            $params[':modificado_em'] = date('Y-m-d H:i:s');
        }

        $sqlUpd = "UPDATE juridico_ocorrencias SET " . implode(', ', $sets) . " WHERE id = :id";
        $stmtUpd = $pdo->prepare($sqlUpd);
        $stmtUpd->execute($params);

        $filtroAlunoAtual  = trim((string) ($_POST['filtro_aluno'] ?? $_GET['aluno'] ?? ''));
        $filtroStatusAtual = trim((string) ($_POST['filtro_status'] ?? $_GET['status'] ?? ''));
        $registrosAtual    = consultarOcorrenciasJuridicas($pdo, $filtroAlunoAtual, $filtroStatusAtual);

        $registroAtualizado = null;
        foreach ($registrosAtual as $r) {
            if ((int) $r['id'] === $idOcorrencia) {
                $registroAtualizado = $r;
                break;
            }
        }

        $responder(true, 'Dados da ocorrência #' . $idOcorrencia . ' atualizados com sucesso!', [
            'id'        => $idOcorrencia,
            'registro'  => $registroAtualizado,
            'registros' => $registrosAtual,
            'total'     => count($registrosAtual),
        ]);
    } catch (Throwable $e) {
        $responder(false, 'Erro ao atualizar ocorrência: ' . $e->getMessage(), [], 500);
    }
}

$filtroAluno  = trim((string) ($_GET['aluno'] ?? ''));
$filtroStatus = trim((string) ($_GET['status'] ?? ''));
$paginaAtual  = max(1, (int) ($_GET['pagina_num'] ?? $_GET['p'] ?? 1));
$porPagina    = 2;

/* Aceita também valores antigos (ex.: ABERTURA / INVESTIGAÇÃO) e converte para o status exibido */
if ($filtroStatus !== '') {
    $filtroStatus = canonicalizarStatusJur($filtroStatus);
    if (!in_array($filtroStatus, $STATUS_PERMITIDOS, true)) {
        $filtroStatus = '';
    }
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

$endpointListar   = '/prisma/paginas/ocorrencias/listarGraves.php';
$urlCssJur        = '/prisma/estilos/listarGraves.css';
$urlJsJur         = '/prisma/scripts/listarGraves.js';
$raizSite         = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$verCssJur        = @filemtime($raizSite . $urlCssJur) ?: 1;
$verJsJur         = @filemtime($raizSite . $urlJsJur) ?: 1;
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
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<?php endif; ?>

<link rel="stylesheet" href="<?= htmlspecialchars($urlCssJur . '?v=' . $verCssJur, ENT_QUOTES, 'UTF-8') ?>">

<div class="jur-swoosh" aria-hidden="true"></div>

<div class="jur-wrap" id="jurGravesRoot">
    <nav class="jur-path-bar" aria-label="Caminho da tela">
        <a href="/prisma/blank.php?pagina=dashboard">Início</a>
        <span class="jur-path-sep">/</span>
        <span class="jur-path-item"><i class="fa fa-gavel"></i> ocorrencias</span>
        <span class="jur-path-sep">/</span>
        <span class="jur-path-item"><i class="fa fa-list-alt"></i> listarGraves</span>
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
                    <label class="lbl" for="filtro-aluno">Aluno/Funcionário (código ou parte do nome)</label>
                    <div class="field">
                        <span class="ico"><i class="fa fa-graduation-cap"></i></span>
                        <input
                            type="text"
                            id="filtro-aluno"
                            name="aluno"
                            value="<?= e($filtroAluno) ?>"
                            placeholder="Digite o código ou parte do nome"
                            autocomplete="off"
                        >
                    </div>
                </div>

                <div>
                    <label class="lbl" for="filtro-status">Status da ocorrência</label>
                    <div class="field">
                        <span class="ico"><i class="fa fa-filter"></i></span>
                        <select id="filtro-status" name="status">
                            <option value="">Todos os status</option>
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
                                $stUpper = canonicalizarStatusJur($reg['status']);
                                $clsSt = 'st-outro';
                                if ($stUpper === 'ABERTURA') {
                                    $clsSt = 'st-abertura';
                                } elseif ($stUpper === 'EM ANDAMENTO') {
                                    $clsSt = 'st-andamento';
                                } elseif ($stUpper === 'ENCERRADA') {
                                    $clsSt = 'st-encerrada';
                                } elseif ($stUpper === 'AGUARDANDO PARECER JURÍDICO') {
                                    $clsSt = 'st-acompanhamento';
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
                            <article class="jur-ocorrencia-card" data-id="<?= (int) $reg['id'] ?>">
                                <header class="jur-oc-card-header" title="<?= e($reg['tipo_descricao']) ?>">
                                    <div class="jur-oc-tipo-header">
                                        <i class="fa fa-tag"></i>
                                        <span><?= e($reg['tipo_descricao']) ?></span>
                                    </div>
                                    <div class="jur-oc-header-acoes">
                                        <span class="badge-pill <?= $clsGr ?>" title="Gravidade">
                                            <i class="fa fa-exclamation-circle"></i>
                                            <?= e($grUpper !== '' ? $grUpper : 'NÃO INFORMADA') ?>
                                        </span>
                                        <button
                                            type="button"
                                            class="jur-btn-editar"
                                            data-acao="alterar"
                                            data-id="<?= (int) $reg['id'] ?>"
                                            title="Alterar dados da ocorrência"
                                            aria-label="Alterar dados da ocorrência #<?= (int) $reg['id'] ?>"
                                        >
                                            <i class="fa fa-pencil"></i>
                                        </button>
                                    </div>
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
                                            <span class="jur-oc-rotulo-mini" style="margin-top:4px;"><?= e($reg['envolvido']) ?></span>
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

    <!-- Modal no padrão PRISMA (elemento real no DOM, sem HTML injetado no Swal) -->
    <div id="modalOcorrencia" class="jur-modal-backdrop" hidden>
        <div class="jur-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="modalOcorrenciaTitulo">
            <div class="jur-modal-header">
                <span id="modalOcorrenciaTitulo"><i class="fa fa-pencil"></i> Alterar ocorrência</span>
                <span class="jur-modal-badge" id="modalOcorrenciaId">#0</span>
                <button type="button" class="jur-modal-fechar" data-fechar aria-label="Fechar modal">
                    <i class="fa fa-times"></i>
                </button>
            </div>

            <form id="formOcorrencia" class="jur-modal-body" novalidate>
                <input type="hidden" id="campoAcaoOcorrencia" name="acao" value="editar_ocorrencia">
                <input type="hidden" id="campoIdOcorrencia" name="id" value="0">

                <div class="jur-modal-grid">
                    <div>
                        <label class="jur-modal-lbl">Envolvido</label>
                        <div class="jur-modal-switch" role="group" aria-label="Envolvido">
                            <label>
                                <input type="radio" id="campoEnvolvidoAluno" name="envolvido" value="Aluno" checked>
                                <span class="box"><i class="fa fa-graduation-cap"></i>Aluno</span>
                            </label>
                            <label>
                                <input type="radio" id="campoEnvolvidoFuncionario" name="envolvido" value="Funcionário">
                                <span class="box"><i class="fa fa-briefcase"></i>Funcionário</span>
                            </label>
                        </div>
                    </div>

                    <div>
                        <label class="jur-modal-lbl" for="campoGravidadeOcorrencia">Gravidade</label>
                        <div class="jur-modal-field">
                            <span class="ico"><i class="fa fa-exclamation-circle"></i></span>
                            <select id="campoGravidadeOcorrencia" name="gravidade">
                                <?php foreach ($GRAVIDADES_PERMITIDAS as $gr): ?>
                                    <option value="<?= e($gr) ?>"><?= e($gr) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="jur-modal-full">
                        <label class="jur-modal-lbl" for="campoLocalOcorrencia">Local</label>
                        <div class="jur-modal-field">
                            <span class="ico"><i class="fa fa-map-marker"></i></span>
                            <input
                                type="text"
                                id="campoLocalOcorrencia"
                                name="localFato"
                                maxlength="255"
                                placeholder="EX.: PÁTIO, SALA 12, QUADRA"
                                autocomplete="off"
                            >
                        </div>
                    </div>

                    <div class="jur-modal-full">
                        <label class="jur-modal-lbl" for="campoRelatoOcorrencia">Relato dos fatos</label>
                        <div class="jur-modal-field">
                            <span class="ico"><i class="fa fa-file-text-o"></i></span>
                            <textarea
                                id="campoRelatoOcorrencia"
                                name="relatoFatos"
                                placeholder="Descreva o relato dos fatos"
                            ></textarea>
                        </div>
                    </div>
                </div>

                <div class="jur-modal-footer">
                    <button type="button" class="btn-prisma btn-prisma-light" data-fechar>Cancelar</button>
                    <button type="submit" id="btnGravarOcorrencia" class="btn-prisma btn-prisma-gold">
                        <i class="fa fa-check"></i> Gravar
                    </button>
                </div>
            </form>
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