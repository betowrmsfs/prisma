<?php
/**
 * PRISMA - Comunicações de Ocorrências Jurídicas (tabela juridico_comunicacoes)
 * Local: /prisma/paginas/ocorrencias/comunicacoes.php
 * Colunas juridico_comunicacoes: id, ocorrencia, tipo, destinatario, meio, detalhes, digitador, created_at
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('America/Cuiaba');

define('COM_ENDPOINT', '/prisma/paginas/ocorrencias/comunicacoes.php');
define('COM_CSS_URL', '/prisma/estilos/comunicacoes.css');
define('COM_JS_URL', '/prisma/scripts/comunicacoes.js');

$ehPost = ($_SERVER['REQUEST_METHOD'] === 'POST');
$ehAjax = isset($_GET['ajax']) && $_GET['ajax'] === '1';

if (!$ehPost && !$ehAjax && !headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

$TAB_COMUNICACOES = 'juridico_comunicacoes';
$TAB_ANDAMENTOS   = 'juridico_andamentos';

$MEIOS = ['LIGAÇÃO TELEFÔNICA', 'WHATSAPP', 'SMS', 'E-MAIL', 'PRESENCIAL', 'BILHETE NA AGENDA', 'CARTA', 'OUTRO'];

$STATUS_PERMITIDOS = [
    'ABERTURA',
    'AGUARDANDO DECISÃO JURÍDICA',
    'EM ANDAMENTO',
    'ENCERRADA',
];

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $caminhosConexao = [
        __DIR__ . '/../../includes/conexao.php',
        __DIR__ . '/../../conexao.php',
        __DIR__ . '/../../config.php',
        __DIR__ . '/../../../config.php',
        __DIR__ . '/../../../conexao.php',
        __DIR__ . '/../config.php',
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
    if ($ehPost || $ehAjax) {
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

function formatarDataHoraBr(?string $valor): string
{
    $valor = trim((string) $valor);
    if ($valor === '' || $valor === '0000-00-00 00:00:00') {
        return '—';
    }
    $ts = strtotime($valor);
    return $ts !== false ? date('d/m/Y H:i', $ts) : $valor;
}

function obterColunasTabela(?PDO $pdo, string $tabela): array
{
    if (!($pdo instanceof PDO)) {
        return [];
    }
    try {
        return $pdo->query("SHOW COLUMNS FROM `{$tabela}`")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function tabelaExiste(?PDO $pdo, string $tabela): bool
{
    if (!($pdo instanceof PDO)) {
        return false;
    }
    try {
        $stmt = $pdo->prepare(
            "SELECT 1 FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tab
              LIMIT 1"
        );
        $stmt->execute([':tab' => $tabela]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        try {
            $pdo->query("SELECT 1 FROM `{$tabela}` LIMIT 1");
            return true;
        } catch (Throwable $e2) {
            return false;
        }
    }
}

function detectarColunaDescricaoTipo(?PDO $pdo): string
{
    $cols = obterColunasTabela($pdo, 'tipos');
    foreach (['DESCRICAO', 'descricao', 'nome', 'NOME'] as $candidata) {
        if (in_array($candidata, $cols, true)) {
            return $candidata;
        }
    }
    return 'DESCRICAO';
}

function detectarColunaSexoAluno(?PDO $pdo): ?string
{
    $cols = obterColunasTabela($pdo, 'alunos');
    foreach (['sexo', 'SEXO', 'genero', 'GENERO'] as $candidata) {
        if (in_array($candidata, $cols, true)) {
            return $candidata;
        }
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

function resolverIdDigitador(?PDO $pdo, array $sessao): int
{
    if ($sessao['id'] > 0) {
        return $sessao['id'];
    }
    if (!($pdo instanceof PDO)) {
        return 0;
    }

    if ($sessao['email'] !== '') {
        foreach (['juridico_usuarios', 'usuarios'] as $tabela) {
            try {
                $stmt = $pdo->prepare("SELECT id FROM `{$tabela}` WHERE email = :email LIMIT 1");
                $stmt->execute([':email' => $sessao['email']]);
                $uid = (int) $stmt->fetchColumn();
                if ($uid > 0) {
                    $_SESSION['juridico_id'] = $uid;
                    $_SESSION['usuario_id']  = $uid;
                    return $uid;
                }
            } catch (Throwable $e) {
            }
        }
    }

    return 0;
}

function mapaNomesUsuarios(?PDO $pdo): array
{
    $mapa = [];
    if (!($pdo instanceof PDO)) {
        return $mapa;
    }
    foreach (['juridico_usuarios', 'usuarios'] as $tabUsr) {
        $colsUsr = obterColunasTabela($pdo, $tabUsr);
        if (empty($colsUsr)) {
            continue;
        }
        $colNomeUsr = null;
        foreach (['nome', 'NOME', 'usuario', 'USUARIO', 'login', 'email'] as $cNome) {
            if (in_array($cNome, $colsUsr, true)) {
                $colNomeUsr = $cNome;
                break;
            }
        }
        if ($colNomeUsr === null) {
            continue;
        }
        try {
            $rows = $pdo->query("SELECT id, `{$colNomeUsr}` AS nome_exibicao FROM `{$tabUsr}`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $uid = (int) ($r['id'] ?? 0);
                $nm  = trim((string) ($r['nome_exibicao'] ?? ''));
                if ($uid > 0 && $nm !== '' && !isset($mapa[$uid])) {
                    $mapa[$uid] = mb_strtoupper($nm, 'UTF-8');
                }
            }
        } catch (Throwable $e) {
        }
    }
    return $mapa;
}

function consultarOcorrenciasParaComunicacao(?PDO $pdo, string $tabAndamentos, string $tabComunicacoes, string $termoAluno, string $statusFiltro): array
{
    if (!($pdo instanceof PDO)) {
        throw new RuntimeException('Conexão com o banco de dados indisponível.');
    }

    $colTipoDesc   = detectarColunaDescricaoTipo($pdo);
    $colSexoAluno  = detectarColunaSexoAluno($pdo);
    $temAndamentos = tabelaExiste($pdo, $tabAndamentos);
    $temComunic    = tabelaExiste($pdo, $tabComunicacoes);
    $raizSite      = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $mapaNomes     = mapaNomesUsuarios($pdo);

    $colStatus = $temAndamentos
        ? "COALESCE(NULLIF(an.status_atual, ''), o.status)"
        : "o.status";

    $joinAnd = $temAndamentos
        ? "LEFT JOIN `{$tabAndamentos}` an
                  ON an.id = (SELECT MAX(x.id) FROM `{$tabAndamentos}` x WHERE x.ocorrencia = o.id)"
        : '';

    $qtdSql = $temComunic
        ? "(SELECT COUNT(*) FROM `{$tabComunicacoes}` cm WHERE cm.ocorrencia = o.id)"
        : "0";

    $ultDataSql = $temComunic
        ? "(SELECT MAX(cm2.created_at) FROM `{$tabComunicacoes}` cm2 WHERE cm2.ocorrencia = o.id)"
        : "o.created_at";

    $ultUsrSql = $temComunic
        ? "COALESCE((SELECT CAST(cm3.digitador AS CHAR) FROM `{$tabComunicacoes}` cm3 WHERE cm3.ocorrencia = o.id ORDER BY cm3.id DESC LIMIT 1), '')"
        : "''";

    $selectSexo = $colSexoAluno ? "COALESCE(a.`{$colSexoAluno}`, '') AS aluno_sexo" : "'' AS aluno_sexo";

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
        $where[] = "UPPER(TRIM({$colStatus})) = :status";
        $params[':status'] = $statusLimpo;
    }

    $sql = "SELECT
                o.id,
                a.codigo AS aluno_codigo,
                a.nome   AS aluno_nome,
                {$selectSexo},
                COALESCE(t.`{$colTipoDesc}`, 'NÃO INFORMADO') AS tipo_descricao,
                o.gravidade,
                {$colStatus} AS status,
                o.created_at,
                COALESCE({$ultDataSql}, o.created_at) AS ultima_modificacao,
                {$ultUsrSql} AS ultimo_usuario_raw,
                {$qtdSql} AS qtd_comunicacoes
            FROM juridico_ocorrencias o
            INNER JOIN alunos a ON a.id = o.aluno
            LEFT JOIN tipos t   ON t.id = o.tipo
            {$joinAnd}";

    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY o.created_at DESC, o.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($linhas as &$item) {
        $item['id']                   = (int) ($item['id'] ?? 0);
        $item['aluno_codigo']         = mb_strtoupper(trim((string) ($item['aluno_codigo'] ?? '')), 'UTF-8');
        $item['aluno_nome']           = mb_strtoupper(trim((string) ($item['aluno_nome'] ?? '')), 'UTF-8');
        $item['aluno_sexo']           = strtoupper(trim((string) ($item['aluno_sexo'] ?? '')));
        $item['tipo_descricao']       = mb_strtoupper(trim((string) ($item['tipo_descricao'] ?? 'NÃO INFORMADO')), 'UTF-8');
        $item['gravidade']            = mb_strtoupper(trim((string) ($item['gravidade'] ?? '')), 'UTF-8');
        $item['status']               = mb_strtoupper(trim((string) ($item['status'] ?? '')), 'UTF-8');
        $item['qtd_comunicacoes']     = (int) ($item['qtd_comunicacoes'] ?? 0);
        $item['created_at_fmt']       = formatarDataHoraBr($item['created_at'] ?? null);
        $item['ultima_modificacao_fmt'] = formatarDataHoraBr($item['ultima_modificacao'] ?? null);

        $usrRaw = trim((string) ($item['ultimo_usuario_raw'] ?? ''));
        if ($usrRaw === '') {
            $item['ultimo_usuario'] = '—';
        } elseif (ctype_digit($usrRaw)) {
            $uid = (int) $usrRaw;
            $item['ultimo_usuario'] = $mapaNomes[$uid] ?? ('USUÁRIO #' . $uid);
        } else {
            $item['ultimo_usuario'] = mb_strtoupper($usrRaw, 'UTF-8');
        }
        unset($item['ultimo_usuario_raw']);

        $item['foto_url'] = resolverFotoAlunoJuridico($item['aluno_codigo'], $item['aluno_sexo'], $raizSite);
    }
    unset($item);

    return $linhas;
}

function consultarHistoricoComunicacoes(?PDO $pdo, string $tabComunicacoes, string $tabAndamentos, int $ocorrenciaId): array
{
    if (!($pdo instanceof PDO)) {
        throw new RuntimeException('Conexão com o banco de dados indisponível.');
    }

    $colTipoDesc = detectarColunaDescricaoTipo($pdo);

    $stmtOcorr = $pdo->prepare(
        "SELECT
            o.id,
            a.codigo AS aluno_codigo,
            a.nome   AS aluno_nome,
            COALESCE(t.`{$colTipoDesc}`, 'NÃO INFORMADO') AS tipo_descricao,
            o.gravidade,
            o.status AS status_inicial,
            o.created_at
         FROM juridico_ocorrencias o
         INNER JOIN alunos a ON a.id = o.aluno
         LEFT JOIN tipos t   ON t.id = o.tipo
         WHERE o.id = :id
         LIMIT 1"
    );
    $stmtOcorr->execute([':id' => $ocorrenciaId]);
    $ocorr = $stmtOcorr->fetch(PDO::FETCH_ASSOC);

    if (!$ocorr) {
        throw new RuntimeException('Processo não encontrado.');
    }

    $statusVigente = trim((string) ($ocorr['status_inicial'] ?? ''));
    if (tabelaExiste($pdo, $tabAndamentos)) {
        try {
            $q = $pdo->prepare(
                "SELECT status_atual FROM `{$tabAndamentos}`
                  WHERE ocorrencia = :id
                  ORDER BY id DESC LIMIT 1"
            );
            $q->execute([':id' => $ocorrenciaId]);
            $ultimo = $q->fetchColumn();
            if ($ultimo !== false && $ultimo !== null && trim((string) $ultimo) !== '') {
                $statusVigente = trim((string) $ultimo);
            }
        } catch (Throwable $e) {
        }
    }

    $comunicacoes = [];
    if (tabelaExiste($pdo, $tabComunicacoes)) {
        $stmtCm = $pdo->prepare(
            "SELECT id, tipo, destinatario, meio, detalhes, digitador, created_at
               FROM `{$tabComunicacoes}`
              WHERE ocorrencia = :id
              ORDER BY created_at ASC, id ASC"
        );
        $stmtCm->execute([':id' => $ocorrenciaId]);
        $rows = $stmtCm->fetchAll(PDO::FETCH_ASSOC);

        $mapaNomes = mapaNomesUsuarios($pdo);

        foreach ($rows as $idx => $row) {
            $digRaw = trim((string) ($row['digitador'] ?? ''));
            if (ctype_digit($digRaw)) {
                $digId   = (int) $digRaw;
                $digNome = $mapaNomes[$digId] ?? ('USUÁRIO #' . $digId);
            } else {
                $digNome = $digRaw !== '' ? mb_strtoupper($digRaw, 'UTF-8') : 'NÃO INFORMADO';
            }

            $comunicacoes[] = [
                'id'             => (int) ($row['id'] ?? 0),
                'sequencia'      => $idx + 1,
                'tipo'           => trim((string) ($row['tipo'] ?? '')),
                'destinatario'   => mb_strtoupper(trim((string) ($row['destinatario'] ?? '')), 'UTF-8'),
                'meio'           => mb_strtoupper(trim((string) ($row['meio'] ?? '')), 'UTF-8'),
                'detalhes'       => trim((string) ($row['detalhes'] ?? '')),
                'digitador'      => $digNome,
                'created_at'     => (string) ($row['created_at'] ?? ''),
                'created_at_fmt' => formatarDataHoraBr($row['created_at'] ?? null),
            ];
        }
    }

    return [
        'ocorrencia' => [
            'id'             => (int) $ocorr['id'],
            'aluno_codigo'   => mb_strtoupper(trim((string) ($ocorr['aluno_codigo'] ?? '')), 'UTF-8'),
            'aluno_nome'     => mb_strtoupper(trim((string) ($ocorr['aluno_nome'] ?? '')), 'UTF-8'),
            'tipo_descricao' => mb_strtoupper(trim((string) ($ocorr['tipo_descricao'] ?? 'NÃO INFORMADO')), 'UTF-8'),
            'gravidade'      => mb_strtoupper(trim((string) ($ocorr['gravidade'] ?? '')), 'UTF-8'),
            'status_vigente' => mb_strtoupper($statusVigente, 'UTF-8'),
            'created_at_fmt' => formatarDataHoraBr($ocorr['created_at'] ?? null),
        ],
        'comunicacoes' => $comunicacoes,
    ];
}

if ($ehPost) {
    header('Content-Type: application/json; charset=utf-8');
    $flagsJson = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    $responder = function (bool $ok, string $mensagem, array $extra = []) use ($flagsJson): void {
        echo json_encode(array_merge([
            'status'   => $ok ? 'success' : 'error',
            'sucesso'  => $ok,
            'message'  => $mensagem,
            'mensagem' => $mensagem,
        ], $extra), $flagsJson);
        exit;
    };

    if (!($pdo instanceof PDO)) {
        $responder(false, 'Não foi possível conectar ao banco de dados.');
    }

    $ocorrenciaId = (int) ($_POST['ocorrencia'] ?? 0);
    $tipo         = trim((string) ($_POST['tipo'] ?? ''));
    $destinatario = mb_strtoupper(trim((string) ($_POST['destinatario'] ?? '')), 'UTF-8');
    $meio         = mb_strtoupper(trim((string) ($_POST['meio'] ?? '')), 'UTF-8');
    $detalhes     = mb_strtoupper(trim((string) ($_POST['detalhes'] ?? '')), 'UTF-8');

    if ($ocorrenciaId <= 0) {
        $responder(false, 'Selecione um processo na listagem.');
    }
    if ($destinatario === '') {
        $responder(false, 'Informe o destinatário da comunicação.');
    }
    if (mb_strlen($destinatario, 'UTF-8') > 100) {
        $responder(false, 'O destinatário deve ter no máximo 100 caracteres.');
    }
    if (mb_strlen($tipo, 'UTF-8') > 100) {
        $responder(false, 'O tipo deve ter no máximo 100 caracteres.');
    }
    if (mb_strlen($meio, 'UTF-8') > 50) {
        $responder(false, 'O meio deve ter no máximo 50 caracteres.');
    }
    if ($detalhes === '') {
        $responder(false, 'Descreva os detalhes da comunicação.');
    }

    if (!tabelaExiste($pdo, $TAB_COMUNICACOES)) {
        $responder(false, 'A tabela juridico_comunicacoes não foi encontrada no banco de dados.');
    }

    $digitadorId = resolverIdDigitador($pdo, $sessao);
    if ($digitadorId <= 0) {
        $responder(false, 'Não foi possível identificar o usuário digitador na sessão.');
    }

    try {
        $q = $pdo->prepare('SELECT 1 FROM juridico_ocorrencias WHERE id = :id LIMIT 1');
        $q->execute([':id' => $ocorrenciaId]);
        if (!$q->fetchColumn()) {
            $responder(false, 'Processo não encontrado. Atualize a listagem.');
        }
    } catch (Throwable $e) {
        $responder(false, 'Erro ao consultar o processo.');
    }

    $agoraSql = date('Y-m-d H:i:s');

    try {
        $stmtIns = $pdo->prepare(
            "INSERT INTO `{$TAB_COMUNICACOES}`
                (ocorrencia, tipo, destinatario, meio, detalhes, digitador, created_at)
             VALUES
                (:ocorrencia, :tipo, :destinatario, :meio, :detalhes, :digitador, :created_at)"
        );
        $stmtIns->execute([
            ':ocorrencia'   => $ocorrenciaId,
            ':tipo'         => $tipo !== '' ? $tipo : null,
            ':destinatario' => $destinatario,
            ':meio'         => $meio !== '' ? $meio : null,
            ':detalhes'     => $detalhes,
            ':digitador'    => $digitadorId,
            ':created_at'   => $agoraSql,
        ]);

        $novoId = (int) $pdo->lastInsertId();

        $c = $pdo->prepare("SELECT COUNT(*) FROM `{$TAB_COMUNICACOES}` WHERE ocorrencia = :id");
        $c->execute([':id' => $ocorrenciaId]);
        $total = (int) $c->fetchColumn();

        $responder(true, 'Comunicação #' . $novoId . ' registrada com sucesso!', [
            'id'             => $novoId,
            'ocorrencia_id'  => $ocorrenciaId,
            'total'          => $total,
            'created_at'     => $agoraSql,
            'created_at_fmt' => formatarDataHoraBr($agoraSql),
        ]);
    } catch (Throwable $e) {
        $responder(false, 'Erro ao gravar na tabela juridico_comunicacoes: ' . $e->getMessage());
    }
}

$filtroAluno  = trim((string) ($_GET['aluno'] ?? ''));
$filtroStatus = trim((string) ($_GET['status'] ?? ''));
$paginaAtual  = max(1, (int) ($_GET['pagina_num'] ?? $_GET['p'] ?? 1));
$porPagina    = 2;

if ($filtroStatus !== '' && !in_array(mb_strtoupper($filtroStatus, 'UTF-8'), $STATUS_PERMITIDOS, true)) {
    $filtroStatus = '';
}

if ($ehAjax) {
    header('Content-Type: application/json; charset=utf-8');
    $flagsJson = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    if (isset($_GET['historico']) && $_GET['historico'] === '1') {
        $idOcorr = (int) ($_GET['ocorrencia'] ?? 0);
        if ($idOcorr <= 0) {
            http_response_code(400);
            echo json_encode([
                'status'   => 'error',
                'sucesso'  => false,
                'mensagem' => 'Processo inválido para consulta das comunicações.',
            ], $flagsJson);
            exit;
        }

        try {
            $dadosHist = consultarHistoricoComunicacoes($pdo, $TAB_COMUNICACOES, $TAB_ANDAMENTOS, $idOcorr);
            echo json_encode(array_merge([
                'status'  => 'success',
                'sucesso' => true,
            ], $dadosHist), $flagsJson);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'status'   => 'error',
                'sucesso'  => false,
                'mensagem' => 'Erro ao carregar as comunicações: ' . $e->getMessage(),
            ], $flagsJson);
        }
        exit;
    }

    try {
        $registros = consultarOcorrenciasParaComunicacao($pdo, $TAB_ANDAMENTOS, $TAB_COMUNICACOES, $filtroAluno, $filtroStatus);
        $totalComunicacoesGeral = array_sum(array_map(static fn($r) => (int) ($r['qtd_comunicacoes'] ?? 0), $registros));
        echo json_encode([
            'status'              => 'success',
            'sucesso'             => true,
            'total'               => count($registros),
            'total_comunicacoes'  => $totalComunicacoesGeral,
            'registros'           => $registros,
        ], $flagsJson);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'status'   => 'error',
            'sucesso'  => false,
            'mensagem' => 'Erro ao consultar ocorrências para comunicações: ' . $e->getMessage(),
        ], $flagsJson);
    }
    exit;
}

$registrosIniciais = [];
$erroConsulta      = '';

try {
    $registrosIniciais = consultarOcorrenciasParaComunicacao($pdo, $TAB_ANDAMENTOS, $TAB_COMUNICACOES, $filtroAluno, $filtroStatus);
} catch (Throwable $e) {
    $erroConsulta = 'Erro ao carregar ocorrências jurídicas: ' . $e->getMessage();
}

$totalRegistrosInicial     = count($registrosIniciais);
$totalComunicacoesInicial  = array_sum(array_map(static fn($r) => (int) ($r['qtd_comunicacoes'] ?? 0), $registrosIniciais));
$totalPaginasInicial       = max(1, (int) ceil($totalRegistrosInicial / $porPagina));
if ($paginaAtual > $totalPaginasInicial) {
    $paginaAtual = $totalPaginasInicial;
}
$offsetInicial    = ($paginaAtual - 1) * $porPagina;
$cardsPaginaAtual = array_slice($registrosIniciais, $offsetInicial, $porPagina);

$nomeDigitadorExibicao = mb_strtoupper($sessao['nome'], 'UTF-8');
$usuarioImpressao      = mb_strtoupper($sessao['nome'], 'UTF-8');
$dentroDoSistema       = defined('DENTRO_DO_SISTEMA');

$verCss = @filemtime('/prisma/estilos/comunicacoes.css') ?: (defined('COM_CSS_URL') ? time() : 1);
$verJs  = @filemtime('/prisma/scripts/comunicacoes.js') ?: (defined('COM_JS_URL') ? time() : 1);
$cssHref = COM_CSS_URL . '?v=' . $verCss;
$jsSrc   = COM_JS_URL . '?v=' . $verJs;

$configJson = json_encode([
    'endpoint'          => COM_ENDPOINT,
    'usuarioImp'        => $usuarioImpressao,
    'porPagina'         => $porPagina,
    'paginaAtual'       => $paginaAtual,
    'registrosIniciais' => $registrosIniciais,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG);
?>
<?php if (!$dentroDoSistema): ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comunicações de Ocorrências Jurídicas — PRISMA</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<?php endif; ?>

    <script id="jur-comunicacoes-fouc-guard">
        (function () {
            var s = document.createElement('style');
            s.id = 'jur-comunicacoes-fouc-style';
            s.textContent = '#jurComunicacoesRoot{opacity:0;transition:opacity .12s ease;}';
            (document.head || document.documentElement).appendChild(s);
            setTimeout(function () {
                var r = document.getElementById('jurComunicacoesRoot');
                if (r) r.style.opacity = '1';
                var st = document.getElementById('jur-comunicacoes-fouc-style');
                if (st) st.remove();
            }, 600);
        })();
    </script>

    <link rel="stylesheet" href="<?= e($cssHref) ?>" onload="var r=document.getElementById('jurComunicacoesRoot');if(r)r.style.opacity='1';var s=document.getElementById('jur-comunicacoes-fouc-style');if(s)s.remove();">

    <script type="application/json" id="jur-comunicacoes-config"><?= $configJson ?></script>

    <div class="jur-wrap" id="jurComunicacoesRoot">
        <nav class="jur-path-bar" aria-label="Caminho da tela">
            <a href="/prisma/blank.php?pagina=dashboard" data-spa-nav="1">Início</a>
            <span class="jur-path-sep">/</span>
            <span class="jur-path-item"><i class="fa fa-gavel"></i> ocorrencias</span>
            <span class="jur-path-sep">/</span>
            <span class="jur-path-item"><i class="fa fa-paper-plane"></i> comunicacoes</span>
        </nav>

        <div class="jur-card">
            <div class="jur-card-header">
                <span><i class="fa fa-paper-plane"></i> Comunicações das Ocorrências Jurídicas</span>
                <div class="jur-header-totais">
                    <span class="jur-counter-badge" id="total-comunicacoes-badge">
                        <i class="fa fa-comments-o"></i>
                        <span id="total-comunicacoes-txt"><?= $totalComunicacoesInicial ?> comunicação(ões)</span>
                    </span>
                    <span class="jur-counter-badge" id="total-badge">
                        <i class="fa fa-th-large"></i>
                        <span id="total-txt"><?= $totalRegistrosInicial ?> registro(s)</span>
                    </span>
                </div>
            </div>

            <div class="jur-card-body">
                <?php if ($erroConsulta !== ''): ?>
                    <div class="jur-aviso"><i class="fa fa-exclamation-triangle"></i> <?= e($erroConsulta) ?></div>
                <?php endif; ?>

                <form id="form-filtros" class="filtros-grid" action="/prisma/blank.php" method="get">
                    <input type="hidden" name="pagina" value="ocorrencias/comunicacoes">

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
                                        if ($stUpper === 'ABERTURA') {
                                            $clsSt = 'st-abertura';
                                        } elseif ($stUpper === 'EM ANDAMENTO') {
                                            $clsSt = 'st-andamento';
                                        } elseif ($stUpper === 'ENCERRADA') {
                                            $clsSt = 'st-encerrada';
                                        } elseif ($stUpper === 'AGUARDANDO DECISÃO JURÍDICA') {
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
                                <article
                                    class="jur-ocorrencia-card"
                                    data-id="<?= (int) $reg['id'] ?>"
                                    data-codigo="<?= e($reg['aluno_codigo']) ?>"
                                    data-nome="<?= e($reg['aluno_nome']) ?>"
                                    data-tipo="<?= e($reg['tipo_descricao']) ?>"
                                    data-gravidade="<?= e($reg['gravidade']) ?>"
                                    data-status="<?= e($reg['status']) ?>"
                                    data-criado="<?= e($reg['created_at_fmt']) ?>"
                                    data-comunicacoes="<?= (int) $reg['qtd_comunicacoes'] ?>"
                                >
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

                                            <div class="jur-oc-acoes-card">
                                                <span class="qtd-pill <?= $reg['qtd_comunicacoes'] > 0 ? 'tem' : '' ?>" title="Quantidade de comunicações">
                                                    <?= (int) $reg['qtd_comunicacoes'] ?>
                                                </span>
                                                <button
                                                    type="button"
                                                    class="btn-icone-acao btn-icone-visualizar btn-visualizar-comunicacoes"
                                                    data-tooltip="Visualizar comunicações"
                                                    aria-label="Visualizar comunicações"
                                                >
                                                    <i class="fa fa-desktop" aria-hidden="true"></i>
                                                </button>
                                                <button
                                                    type="button"
                                                    class="btn-icone-acao btn-icone-imprimir-card btn-imprimir-card"
                                                    data-tooltip="Imprimir relatório (PDF)"
                                                    aria-label="Imprimir relatório (PDF)"
                                                >
                                                    <i class="fa fa-print" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </div>

                                        <div class="jur-oc-datas">
                                            <div class="jur-oc-data-linha">
                                                <span class="jur-oc-data-lbl"><i class="fa fa-calendar-plus-o"></i> Criação:</span>
                                                <span class="jur-oc-data-val"><?= e($reg['created_at_fmt']) ?></span>
                                            </div>
                                            <div class="jur-oc-data-linha">
                                                <span class="jur-oc-data-lbl"><i class="fa fa-clock-o"></i> Última comunicação:</span>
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

    <!-- Modal Popup: Lançar Comunicação -->
    <div class="jur-modal-backdrop" id="modal-comunicacao" role="dialog" aria-modal="true" aria-labelledby="modal-comunicacao-titulo" aria-hidden="true">
        <div class="jur-modal-box">
            <div class="jur-modal-header">
                <h2 id="modal-comunicacao-titulo"><i class="fa fa-paper-plane"></i> Nova Comunicação</h2>
                <button type="button" class="jur-modal-close" id="btn-fechar-modal" aria-label="Fechar modal">
                    <i class="fa fa-times"></i>
                </button>
            </div>

            <div class="jur-modal-body">
                <div class="jur-resumo-ocorrencia">
                    <div class="jur-resumo-item">
                        <span>Protocolo / ID</span>
                        <b id="res-id">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Código do Aluno</span>
                        <b id="res-codigo">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Gravidade / Tipo</span>
                        <b id="res-grav-tipo">—</b>
                    </div>
                    <div class="jur-resumo-item span-full">
                        <span>Nome Completo do Aluno</span>
                        <b id="res-nome">—</b>
                    </div>
                </div>

                <form id="form-comunicacao" novalidate>
                    <input type="hidden" id="ocorrencia-id" name="ocorrencia">

                    <div class="modal-cols">
                        <div class="full">
                            <label class="lbl" for="destinatario-comunicacao">Destinatário *</label>
                            <div class="field">
                                <span class="ico"><i class="fa fa-user"></i></span>
                                <input
                                    type="text"
                                    id="destinatario-comunicacao"
                                    name="destinatario"
                                    maxlength="100"
                                    placeholder="EX.: PAI - FULANO DE TAL"
                                    autocomplete="off"
                                    required
                                >
                            </div>
                        </div>

                        <div>
                            <label class="lbl" for="tipo-comunicacao">Tipo (contato utilizado)</label>
                            <div class="field">
                                <span class="ico"><i class="fa fa-address-book"></i></span>
                                <input
                                    type="text"
                                    id="tipo-comunicacao"
                                    name="tipo"
                                    class="livre"
                                    maxlength="100"
                                    placeholder="EX.: (65) 9 9989-6489 VIA CELULAR"
                                    autocomplete="off"
                                >
                            </div>
                        </div>

                        <div>
                            <label class="lbl" for="meio-comunicacao">Meio</label>
                            <div class="field">
                                <span class="ico"><i class="fa fa-tower-broadcast"></i></span>
                                <input
                                    type="text"
                                    id="meio-comunicacao"
                                    name="meio"
                                    list="lista-meios"
                                    maxlength="50"
                                    placeholder="EX.: WHATSAPP, LIGAÇÃO, E-MAIL"
                                    autocomplete="off"
                                >
                                <datalist id="lista-meios">
                                    <?php foreach ($MEIOS as $mo): ?>
                                        <option value="<?= e($mo) ?>"></option>
                                    <?php endforeach; ?>
                                </datalist>
                            </div>
                        </div>

                        <div>
                            <label class="lbl" for="digitador-nome">Digitador</label>
                            <div class="field ro">
                                <span class="ico"><i class="fa fa-user-pen"></i></span>
                                <input type="text" id="digitador-nome" value="<?= e($nomeDigitadorExibicao) ?>" readonly tabindex="-1">
                            </div>
                        </div>

                        <div>
                            <label class="lbl" for="data-digitacao">Data e hora da digitação</label>
                            <div class="field ro">
                                <span class="ico"><i class="fa fa-calendar-days"></i></span>
                                <input type="text" id="data-digitacao" readonly tabindex="-1">
                            </div>
                        </div>

                        <div class="full">
                            <label class="lbl" for="detalhes-comunicacao">Detalhes da comunicação *</label>
                            <div class="field">
                                <span class="ico"><i class="fa fa-commenting-o"></i></span>
                                <textarea
                                    id="detalhes-comunicacao"
                                    name="detalhes"
                                    placeholder="DESCREVA A COMUNICAÇÃO: O QUE FOI INFORMADO, A RESPOSTA RECEBIDA E OS ENCAMINHAMENTOS COMBINADOS."
                                    required
                                ></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="modal-acoes">
                        <button type="button" class="btn-prisma btn-prisma-light" id="btn-cancelar-modal">
                            <i class="fa fa-times"></i> Cancelar
                        </button>
                        <button type="submit" id="btn-salvar-comunicacao" class="btn-prisma btn-prisma-primary">
                            <i class="fa fa-save"></i> <span id="btn-salvar-txt">Gravar Comunicação</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Popup: Linha do Tempo das Comunicações -->
    <div class="jur-modal-backdrop" id="modal-timeline" role="dialog" aria-modal="true" aria-labelledby="modal-timeline-titulo" aria-hidden="true">
        <div class="jur-modal-box timeline-box">
            <div class="jur-modal-header">
                <h2 id="modal-timeline-titulo"><i class="fa fa-paper-plane"></i> Comunicações — Linha do Tempo</h2>
                <button type="button" class="jur-modal-close" id="btn-fechar-timeline" aria-label="Fechar linha do tempo">
                    <i class="fa fa-times"></i>
                </button>
            </div>

            <div class="jur-modal-body">
                <div class="jur-resumo-ocorrencia">
                    <div class="jur-resumo-item">
                        <span>Protocolo / ID</span>
                        <b id="tl-res-id">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Código do Aluno</span>
                        <b id="tl-res-codigo">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Status Vigente</span>
                        <b id="tl-res-status">—</b>
                    </div>
                    <div class="jur-resumo-item span-full">
                        <span>Nome Completo do Aluno</span>
                        <b id="tl-res-nome">—</b>
                    </div>
                </div>

                <div class="tl-cabecalho-barra">
                    <div class="tl-cabecalho-titulo">
                        <i class="fa fa-desktop"></i> Histórico Cronológico das Comunicações
                    </div>
                    <span class="tl-qtd-pill" id="tl-qtd-pill">0 comunicação(ões)</span>
                </div>

                <div id="tl-conteudo"></div>

                <div class="modal-acoes">
                    <button type="button" class="btn-prisma btn-prisma-light" id="btn-imprimir-historico">
                        <i class="fa fa-print"></i> Imprimir relatório
                    </button>
                    <button type="button" class="btn-prisma btn-prisma-primary" id="btn-lancar-da-timeline">
                        <i class="fa fa-paper-plane"></i> Nova comunicação
                    </button>
                    <button type="button" class="btn-prisma btn-prisma-light" id="btn-fechar-timeline-rodape">
                        <i class="fa fa-times"></i> Fechar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= e($jsSrc) ?>"></script>

<?php if (!$dentroDoSistema): ?>
</body>
</html>
<?php endif; ?>
