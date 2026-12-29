<?php
/**
 * PRISMA - Andamento de Ocorrências Jurídicas (tabela juridico_andamentos)
 * Local: /prisma/paginas/ocorrencias/andamento.php
 * Colunas juridico_andamentos: id, ocorrencia, status_anterior, status_atual, comentario, digitador, created_at
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('America/Cuiaba');

$ehPost = ($_SERVER['REQUEST_METHOD'] === 'POST');
$ehAjax = isset($_GET['ajax']) && $_GET['ajax'] === '1';

if (!$ehPost && !$ehAjax && !headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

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

$TAB_ANDAMENTOS = 'juridico_andamentos';
$STATUS_ATUAL   = 'AGUARDANDO PARECER JURÍDICO';

$STATUS_PERMITIDOS = [
    'ABERTURA',
    'EM ANDAMENTO',
    'AGUARDANDO PARECER JURÍDICO',
    'ENCERRADA',
];

$STATUS_ANDAMENTO_OPCOES = [
    'EM ANDAMENTO',
    'AGUARDANDO PARECER JURÍDICO',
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

function detectarColunaModificacao(?PDO $pdo): string
{
    $cols = obterColunasTabela($pdo, 'juridico_ocorrencias');
    if (in_array('update_at', $cols, true) && !in_array('updated_at', $cols, true)) {
        return 'update_at';
    }
    if (in_array('updated_at', $cols, true)) {
        return 'updated_at';
    }
    if (in_array('update_at', $cols, true)) {
        return 'update_at';
    }
    return 'updated_at';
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

function tabelaAndamentosExiste(?PDO $pdo, string $tabAndamentos): bool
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
        $stmt->execute([':tab' => $tabAndamentos]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        try {
            $pdo->query("SELECT 1 FROM `{$tabAndamentos}` LIMIT 1");
            return true;
        } catch (Throwable $e2) {
            return false;
        }
    }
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

function obterStatusVigenteOcorrencia(?PDO $pdo, string $tabAndamentos, bool $temAndamentos, int $ocorrenciaId)
{
    $stmt = $pdo->prepare("SELECT status FROM juridico_ocorrencias WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $ocorrenciaId]);
    $status = $stmt->fetchColumn();
    if ($status === false) {
        return false;
    }

    if ($temAndamentos) {
        try {
            $q = $pdo->prepare(
                "SELECT status_atual FROM `{$tabAndamentos}`
                  WHERE ocorrencia = :id
                  ORDER BY id DESC LIMIT 1"
            );
            $q->execute([':id' => $ocorrenciaId]);
            $ultimo = $q->fetchColumn();
            if ($ultimo !== false && $ultimo !== null && trim((string) $ultimo) !== '') {
                $status = $ultimo;
            }
        } catch (Throwable $e) {
        }
    }

    return trim((string) $status);
}

function carregarMapaUsuarios(?PDO $pdo): array
{
    $mapaNomes = [];
    if (!($pdo instanceof PDO)) {
        return $mapaNomes;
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
            $rowsUsr = $pdo->query("SELECT id, `{$colNomeUsr}` AS nome_exibicao FROM `{$tabUsr}`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rowsUsr as $ru) {
                $uid = (int) ($ru['id'] ?? 0);
                $nm  = trim((string) ($ru['nome_exibicao'] ?? ''));
                if ($uid > 0 && $nm !== '' && !isset($mapaNomes[$uid])) {
                    $mapaNomes[$uid] = mb_strtoupper($nm, 'UTF-8');
                }
            }
        } catch (Throwable $e) {
        }
    }

    return $mapaNomes;
}

function consultarHistoricoOcorrencia(?PDO $pdo, string $tabAndamentos, int $ocorrenciaId): array
{
    if (!($pdo instanceof PDO)) {
        throw new RuntimeException('Conexão com o banco de dados indisponível.');
    }

    $colTipoDesc = detectarColunaDescricaoTipo($pdo);
    $colsOcorr   = obterColunasTabela($pdo, 'juridico_ocorrencias');
    $colsAnd     = obterColunasTabela($pdo, $tabAndamentos);

    $campoRelatoSql = "''";
    foreach (['relato', 'descricao', 'observacao', 'observacoes', 'detalhes', 'fato'] as $cand) {
        if (in_array($cand, $colsOcorr, true)) {
            $campoRelatoSql = "COALESCE(o.`{$cand}`, '')";
            break;
        }
    }

    $sqlOcorr = "SELECT
                    o.id,
                    a.codigo AS aluno_codigo,
                    a.nome   AS aluno_nome,
                    COALESCE(t.`{$colTipoDesc}`, 'NÃO INFORMADO') AS tipo_descricao,
                    o.gravidade,
                    o.status AS status_inicial,
                    o.created_at,
                    {$campoRelatoSql} AS relato_abertura
                 FROM juridico_ocorrencias o
                 INNER JOIN alunos a ON a.id = o.aluno
                 LEFT JOIN tipos t   ON t.id = o.tipo
                 WHERE o.id = :id
                 LIMIT 1";

    $stmtOcorr = $pdo->prepare($sqlOcorr);
    $stmtOcorr->execute([':id' => $ocorrenciaId]);
    $ocorr = $stmtOcorr->fetch(PDO::FETCH_ASSOC);

    if (!$ocorr) {
        throw new RuntimeException('Ocorrência não encontrada.');
    }

    $mapaNomes = carregarMapaUsuarios($pdo);
    $temAltPor = in_array('alterado_por', $colsAnd, true);

    $andamentos = [];
    if (!empty($colsAnd)) {
        $selectAlt = $temAltPor ? ', alterado_por' : '';
        $stmtAnd = $pdo->prepare(
            "SELECT id, ocorrencia, status_anterior, status_atual, comentario, digitador, created_at{$selectAlt}
               FROM `{$tabAndamentos}`
              WHERE ocorrencia = :id
              ORDER BY created_at ASC, id ASC"
        );
        $stmtAnd->execute([':id' => $ocorrenciaId]);
        $rawAnds = $stmtAnd->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rawAnds as $idx => $row) {
            $digRaw = trim((string) ($row['digitador'] ?? ''));
            $digId  = ctype_digit($digRaw) ? (int) $digRaw : 0;
            if ($digId > 0) {
                $digNome = $mapaNomes[$digId] ?? ('USUÁRIO #' . $digId);
            } else {
                $digNome = $digRaw !== '' ? mb_strtoupper($digRaw, 'UTF-8') : 'NÃO INFORMADO';
            }

            $altRaw = $temAltPor ? trim((string) ($row['alterado_por'] ?? '')) : '';
            $altId  = ctype_digit($altRaw) ? (int) $altRaw : 0;
            $altNome = $altId > 0 ? ($mapaNomes[$altId] ?? ('USUÁRIO #' . $altId)) : '';

            $andamentos[] = [
                'id'              => (int) ($row['id'] ?? 0),
                'sequencia'       => $idx + 1,
                'ocorrencia'      => (int) ($row['ocorrencia'] ?? $ocorrenciaId),
                'status_anterior' => mb_strtoupper(trim((string) ($row['status_anterior'] ?? '')), 'UTF-8'),
                'status_atual'    => mb_strtoupper(trim((string) ($row['status_atual'] ?? '')), 'UTF-8'),
                'comentario'      => trim((string) ($row['comentario'] ?? '')),
                'digitador_id'    => $digId,
                'digitador'       => $digNome,
                'alterado_por_id' => $altId,
                'alterado_por'    => $altNome,
                'created_at'      => (string) ($row['created_at'] ?? ''),
                'created_at_fmt'  => formatarDataHoraBr($row['created_at'] ?? null),
            ];
        }
    }

    $statusVigente = mb_strtoupper(trim((string) ($ocorr['status_inicial'] ?? '')), 'UTF-8');
    if (!empty($andamentos)) {
        $ultimoSt = $andamentos[count($andamentos) - 1]['status_atual'];
        if ($ultimoSt !== '') {
            $statusVigente = $ultimoSt;
        }
    }

    return [
        'ocorrencia' => [
            'id'              => (int) $ocorr['id'],
            'aluno_codigo'    => mb_strtoupper(trim((string) ($ocorr['aluno_codigo'] ?? '')), 'UTF-8'),
            'aluno_nome'      => mb_strtoupper(trim((string) ($ocorr['aluno_nome'] ?? '')), 'UTF-8'),
            'tipo_descricao'  => mb_strtoupper(trim((string) ($ocorr['tipo_descricao'] ?? 'NÃO INFORMADO')), 'UTF-8'),
            'gravidade'       => mb_strtoupper(trim((string) ($ocorr['gravidade'] ?? '')), 'UTF-8'),
            'status_inicial'  => mb_strtoupper(trim((string) ($ocorr['status_inicial'] ?? '')), 'UTF-8'),
            'status_vigente'  => $statusVigente,
            'created_at'      => (string) ($ocorr['created_at'] ?? ''),
            'created_at_fmt'  => formatarDataHoraBr($ocorr['created_at'] ?? null),
            'relato_abertura' => trim((string) ($ocorr['relato_abertura'] ?? '')),
        ],
        'andamentos' => $andamentos,
    ];
}

/* ---------- Gravação e Alteração Ajax na tabela juridico_andamentos ---------- */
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

    $digitadorId = resolverIdDigitador($pdo, $sessao);
    if ($digitadorId <= 0) {
        $responder(false, 'Não foi possível identificar o usuário logado na sessão.');
    }

    $temAndamentos = tabelaAndamentosExiste($pdo, $TAB_ANDAMENTOS);
    if (!$temAndamentos) {
        $responder(false, 'A tabela juridico_andamentos não foi encontrada no banco de dados.');
    }

    $acao = trim((string) ($_POST['acao'] ?? 'inserir'));

    /* Alteração EXCLUSIVA do comentário + registro do usuário logado */
    if ($acao === 'editar_andamento') {
        $andamentoId = (int) ($_POST['andamento_id'] ?? 0);
        $comentario  = mb_strtoupper(trim((string) ($_POST['comentario'] ?? '')), 'UTF-8');

        if ($andamentoId <= 0) {
            $responder(false, 'Andamento inválido para alteração.');
        }
        if ($comentario === '') {
            $responder(false, 'Preencha o comentário do andamento.');
        }

        try {
            $stmtBusca = $pdo->prepare(
                "SELECT id, ocorrencia FROM `{$TAB_ANDAMENTOS}` WHERE id = :id LIMIT 1"
            );
            $stmtBusca->execute([':id' => $andamentoId]);
            $atual = $stmtBusca->fetch(PDO::FETCH_ASSOC);

            if (!$atual) {
                $responder(false, 'Andamento não encontrado.');
            }

            $ocorrenciaId = (int) $atual['ocorrencia'];
            $colsAnd      = obterColunasTabela($pdo, $TAB_ANDAMENTOS);
            $agoraSql     = date('Y-m-d H:i:s');

            $sets   = ['comentario = :comentario', 'digitador = :digitador'];
            $params = [
                ':comentario' => $comentario,
                ':digitador'  => $digitadorId,
                ':id'         => $andamentoId,
            ];

            if (in_array('alterado_por', $colsAnd, true)) {
                $sets[] = 'alterado_por = :alterado_por';
                $params[':alterado_por'] = $digitadorId;
            }
            if (in_array('updated_at', $colsAnd, true)) {
                $sets[] = 'updated_at = :mod_at';
                $params[':mod_at'] = $agoraSql;
            } elseif (in_array('update_at', $colsAnd, true)) {
                $sets[] = 'update_at = :mod_at';
                $params[':mod_at'] = $agoraSql;
            }

            $pdo->beginTransaction();

            $sqlUpdAnd = "UPDATE `{$TAB_ANDAMENTOS}` SET " . implode(', ', $sets) . " WHERE id = :id";
            $stmtUpdAnd = $pdo->prepare($sqlUpdAnd);
            $stmtUpdAnd->execute($params);

            $colModOcorr = detectarColunaModificacao($pdo);
            try {
                $stmtUpdOc = $pdo->prepare(
                    "UPDATE juridico_ocorrencias SET `{$colModOcorr}` = :modificado WHERE id = :id"
                );
                $stmtUpdOc->execute([
                    ':modificado' => $agoraSql,
                    ':id'         => $ocorrenciaId,
                ]);
            } catch (Throwable $eOc) {
            }

            $pdo->commit();

            $mapaNomes = carregarMapaUsuarios($pdo);
            $nomeUsuarioLogado = $mapaNomes[$digitadorId] ?? mb_strtoupper($sessao['nome'], 'UTF-8');

            $responder(true, 'Comentário do andamento #' . $andamentoId . ' alterado com sucesso!', [
                'id'                     => $andamentoId,
                'ocorrencia_id'          => $ocorrenciaId,
                'comentario'             => $comentario,
                'digitador_id'           => $digitadorId,
                'digitador'              => $nomeUsuarioLogado,
                'alterado_por_id'        => $digitadorId,
                'alterado_por'           => $nomeUsuarioLogado,
                'ultima_modificacao_fmt' => formatarDataHoraBr($agoraSql),
            ]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $responder(false, 'Erro ao alterar o comentário: ' . $e->getMessage());
        }
    }

    /* Inserção de novo andamento */
    $ocorrenciaId = (int) ($_POST['ocorrencia'] ?? 0);
    $comentario   = mb_strtoupper(trim((string) ($_POST['comentario'] ?? '')), 'UTF-8');
    $statusNovo   = mb_strtoupper(trim((string) ($_POST['status_atual'] ?? '')), 'UTF-8');

    if ($ocorrenciaId <= 0) {
        $responder(false, 'Selecione uma ocorrência na listagem.');
    }
    if ($statusNovo === '' || !in_array($statusNovo, $STATUS_ANDAMENTO_OPCOES, true)) {
        $responder(false, 'Selecione EM ANDAMENTO ou AGUARDANDO PARECER JURÍDICO.');
    }
    if ($comentario === '') {
        $responder(false, 'Preencha o comentário do andamento.');
    }

    try {
        $statusAnterior = obterStatusVigenteOcorrencia($pdo, $TAB_ANDAMENTOS, $temAndamentos, $ocorrenciaId);
        if ($statusAnterior === false) {
            $responder(false, 'Ocorrência não encontrada. Atualize a listagem.');
        }
    } catch (Throwable $e) {
        $responder(false, 'Erro ao consultar o status atual da ocorrência.');
    }

    $agoraSql    = date('Y-m-d H:i:s');
    $anteriorSql = $statusAnterior !== '' ? mb_substr($statusAnterior, 0, 100, 'UTF-8') : null;

    try {
        $pdo->beginTransaction();

        $stmtIns = $pdo->prepare(
            "INSERT INTO `{$TAB_ANDAMENTOS}`
                (ocorrencia, status_anterior, status_atual, comentario, digitador, created_at)
             VALUES
                (:ocorrencia, :status_anterior, :status_atual, :comentario, :digitador, :created_at)"
        );
        $stmtIns->execute([
            ':ocorrencia'      => $ocorrenciaId,
            ':status_anterior' => $anteriorSql,
            ':status_atual'    => $statusNovo,
            ':comentario'      => $comentario,
            ':digitador'       => $digitadorId,
            ':created_at'      => $agoraSql,
        ]);

        $novoId = (int) $pdo->lastInsertId();

        $colModificacao = detectarColunaModificacao($pdo);
        try {
            $stmtUpd = $pdo->prepare(
                "UPDATE juridico_ocorrencias
                    SET status = :status_atual, `{$colModificacao}` = :modificado
                  WHERE id = :id"
            );
            $stmtUpd->execute([
                ':status_atual' => $statusNovo,
                ':modificado'   => $agoraSql,
                ':id'           => $ocorrenciaId,
            ]);
        } catch (Throwable $eUpd) {
            try {
                $stmtUpd = $pdo->prepare("UPDATE juridico_ocorrencias SET status = :status_atual WHERE id = :id");
                $stmtUpd->execute([
                    ':status_atual' => $statusNovo,
                    ':id'           => $ocorrenciaId,
                ]);
            } catch (Throwable $eUpd2) {
            }
        }

        $pdo->commit();

        $responder(true, 'Andamento #' . $novoId . ' lançado com sucesso!', [
            'id'              => $novoId,
            'ocorrencia_id'   => $ocorrenciaId,
            'status_anterior' => $statusAnterior,
            'status_atual'    => $statusNovo,
            'digitador_id'    => $digitadorId,
            'created_at'      => $agoraSql,
            'created_at_fmt'  => formatarDataHoraBr($agoraSql),
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $responder(false, 'Erro ao gravar na tabela juridico_andamentos: ' . $e->getMessage());
    }
}

function consultarOcorrenciasParaAndamento(?PDO $pdo, string $tabAndamentos, string $termoAluno, string $statusFiltro): array
{
    if (!($pdo instanceof PDO)) {
        throw new RuntimeException('Conexão com o banco de dados indisponível.');
    }

    $colModificacao = detectarColunaModificacao($pdo);
    $colTipoDesc    = detectarColunaDescricaoTipo($pdo);
    $colSexoAluno   = detectarColunaSexoAluno($pdo);
    $temAndamentos  = tabelaAndamentosExiste($pdo, $tabAndamentos);
    $raizSite       = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $mapaNomes      = carregarMapaUsuarios($pdo);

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
        $where[] = 'UPPER(TRIM(COALESCE(NULLIF(an.status_atual, \'\'), o.status))) = :status';
        $params[':status'] = $statusLimpo;
    }

    $selectSexo = $colSexoAluno ? "COALESCE(a.`{$colSexoAluno}`, '') AS aluno_sexo" : "'' AS aluno_sexo";

    if ($temAndamentos) {
        $sql = "SELECT
                    o.id,
                    a.codigo AS aluno_codigo,
                    a.nome   AS aluno_nome,
                    {$selectSexo},
                    COALESCE(t.`{$colTipoDesc}`, 'NÃO INFORMADO') AS tipo_descricao,
                    o.gravidade,
                    COALESCE(NULLIF(an.status_atual, ''), o.status) AS status,
                    o.created_at,
                    o.`{$colModificacao}` AS ultima_modificacao,
                    COALESCE(NULLIF(TRIM(an.digitador), ''), '') AS ultimo_digitador_raw,
                    (SELECT COUNT(*) FROM `{$tabAndamentos}` x2 WHERE x2.ocorrencia = o.id) AS qtd_andamentos
                FROM juridico_ocorrencias o
                INNER JOIN alunos a ON a.id = o.aluno
                LEFT JOIN tipos t   ON t.id = o.tipo
                LEFT JOIN `{$tabAndamentos}` an
                       ON an.id = (
                           SELECT MAX(x.id)
                             FROM `{$tabAndamentos}` x
                            WHERE x.ocorrencia = o.id
                       )";
    } else {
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
                    '' AS ultimo_digitador_raw,
                    0 AS qtd_andamentos
                FROM juridico_ocorrencias o
                INNER JOIN alunos a ON a.id = o.aluno
                LEFT JOIN tipos t   ON t.id = o.tipo";
    }

    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= " ORDER BY o.`{$colModificacao}` DESC, o.created_at DESC, o.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($linhas as &$item) {
        $item['id']             = (int) ($item['id'] ?? 0);
        $item['aluno_codigo']   = mb_strtoupper(trim((string) ($item['aluno_codigo'] ?? '')), 'UTF-8');
        $item['aluno_nome']     = mb_strtoupper(trim((string) ($item['aluno_nome'] ?? '')), 'UTF-8');
        $item['aluno_sexo']     = strtoupper(trim((string) ($item['aluno_sexo'] ?? '')));
        $item['tipo_descricao'] = mb_strtoupper(trim((string) ($item['tipo_descricao'] ?? 'NÃO INFORMADO')), 'UTF-8');
        $item['gravidade']      = trim((string) ($item['gravidade'] ?? ''));
        $item['status']         = mb_strtoupper(trim((string) ($item['status'] ?? '')), 'UTF-8');
        $item['qtd_andamentos'] = (int) ($item['qtd_andamentos'] ?? 0);
        $item['created_at_fmt'] = formatarDataHoraBr($item['created_at'] ?? null);
        $item['ultima_modificacao_fmt'] = formatarDataHoraBr($item['ultima_modificacao'] ?? null);

        $digRaw = trim((string) ($item['ultimo_digitador_raw'] ?? ''));
        if ($digRaw === '') {
            $item['ultimo_usuario'] = '—';
        } elseif (ctype_digit($digRaw)) {
            $uid = (int) $digRaw;
            $item['ultimo_usuario'] = $mapaNomes[$uid] ?? ('USUÁRIO #' . $uid);
        } else {
            $item['ultimo_usuario'] = mb_strtoupper($digRaw, 'UTF-8');
        }
        unset($item['ultimo_digitador_raw']);

        $item['foto_url'] = resolverFotoAlunoJuridico($item['aluno_codigo'], $item['aluno_sexo'], $raizSite);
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
    header('Content-Type: application/json; charset=utf-8');
    $flagsJson = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    if (isset($_GET['historico']) && $_GET['historico'] === '1') {
        $idOcorr = (int) ($_GET['ocorrencia'] ?? 0);
        if ($idOcorr <= 0) {
            http_response_code(400);
            echo json_encode([
                'status'   => 'error',
                'sucesso'  => false,
                'mensagem' => 'Ocorrência inválida para consulta da timeline.',
            ], $flagsJson);
            exit;
        }

        try {
            $dadosHist = consultarHistoricoOcorrencia($pdo, $TAB_ANDAMENTOS, $idOcorr);
            echo json_encode(array_merge([
                'status'  => 'success',
                'sucesso' => true,
            ], $dadosHist), $flagsJson);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'status'   => 'error',
                'sucesso'  => false,
                'mensagem' => 'Erro ao carregar timeline de andamentos: ' . $e->getMessage(),
            ], $flagsJson);
        }
        exit;
    }

    try {
        $registros = consultarOcorrenciasParaAndamento($pdo, $TAB_ANDAMENTOS, $filtroAluno, $filtroStatus);
        $totalAndamentosGeral = array_sum(array_map(static fn($r) => (int) ($r['qtd_andamentos'] ?? 0), $registros));
        echo json_encode([
            'status'           => 'success',
            'sucesso'          => true,
            'total'            => count($registros),
            'total_andamentos' => $totalAndamentosGeral,
            'registros'        => $registros,
        ], $flagsJson);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'status'   => 'error',
            'sucesso'  => false,
            'mensagem' => 'Erro ao consultar ocorrências para andamento: ' . $e->getMessage(),
        ], $flagsJson);
    }
    exit;
}

$registrosIniciais = [];
$erroConsulta      = '';

try {
    $registrosIniciais = consultarOcorrenciasParaAndamento($pdo, $TAB_ANDAMENTOS, $filtroAluno, $filtroStatus);
} catch (Throwable $e) {
    $erroConsulta = 'Erro ao carregar ocorrências jurídicas: ' . $e->getMessage();
}

$totalRegistrosInicial   = count($registrosIniciais);
$totalAndamentosInicial  = array_sum(array_map(static fn($r) => (int) ($r['qtd_andamentos'] ?? 0), $registrosIniciais));
$totalPaginasInicial     = max(1, (int) ceil($totalRegistrosInicial / $porPagina));
if ($paginaAtual > $totalPaginasInicial) {
    $paginaAtual = $totalPaginasInicial;
}
$offsetInicial    = ($paginaAtual - 1) * $porPagina;
$cardsPaginaAtual = array_slice($registrosIniciais, $offsetInicial, $porPagina);

$endpointAndamento     = '/prisma/paginas/ocorrencias/andamento.php';
$caminhoCssAndamento   = '/prisma/estilos/andamento.css';
$caminhoJsAndamento    = '/prisma/scripts/andamento.js';
$raizDoc               = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$verCssAndamento       = ($raizDoc !== '' && is_file($raizDoc . $caminhoCssAndamento)) ? (@filemtime($raizDoc . $caminhoCssAndamento) ?: time()) : time();
$verJsAndamento        = ($raizDoc !== '' && is_file($raizDoc . $caminhoJsAndamento)) ? (@filemtime($raizDoc . $caminhoJsAndamento) ?: time()) : time();
$urlCssComVersao       = $caminhoCssAndamento . '?v=' . $verCssAndamento;
$urlJsComVersao        = $caminhoJsAndamento . '?v=' . $verJsAndamento;
$nomeDigitadorExibicao = mb_strtoupper($sessao['nome'], 'UTF-8');
$usuarioImpressao      = mb_strtoupper($sessao['nome'], 'UTF-8');
$usuarioLogadoId       = resolverIdDigitador($pdo, $sessao);
$dentroDoSistema       = defined('DENTRO_DO_SISTEMA');
?>
<?php if (!$dentroDoSistema): ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Andamento de Ocorrências Jurídicas — PRISMA</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e($urlCssComVersao) ?>">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="<?= e($urlCssComVersao) ?>">
<?php endif; ?>

    <div
        class="jur-wrap"
        id="jurAndamentoRoot"
        data-build="v8-select-status-atual"
        data-endpoint="<?= e($endpointAndamento) ?>"
        data-status-atual="<?= e(mb_strtoupper($STATUS_ATUAL, 'UTF-8')) ?>"
        data-usuario-imp="<?= e($usuarioImpressao) ?>"
        data-usuario-id="<?= (int) $usuarioLogadoId ?>"
        data-por-pagina="<?= (int) $porPagina ?>"
        data-js-url="<?= e($urlJsComVersao) ?>"
    >
        <nav class="jur-path-bar" aria-label="Caminho da tela">
            <a href="/prisma/blank.php?pagina=dashboard">Início</a>
            <span class="jur-path-sep">/</span>
            <span class="jur-path-item"><i class="fa fa-gavel"></i> ocorrencias</span>
            <span class="jur-path-sep">/</span>
            <span class="jur-path-item"><i class="fa fa-history"></i> andamento</span>
        </nav>

        <div class="jur-card">
            <div class="jur-card-header">
                <span><i class="fa fa-gavel"></i> Andamento de Ocorrências Jurídicas</span>
                <div class="jur-header-totais">
                    <span class="jur-counter-badge" id="total-andamentos-badge">
                        <i class="fa-light fa-desktop"></i>
                        <span id="total-andamentos-txt"><?= $totalAndamentosInicial ?> andamento(s)</span>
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
                    <input type="hidden" name="pagina" value="ocorrencias/andamento">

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
                                <article
                                    class="jur-ocorrencia-card"
                                    data-id="<?= (int) $reg['id'] ?>"
                                    data-codigo="<?= e($reg['aluno_codigo']) ?>"
                                    data-nome="<?= e($reg['aluno_nome']) ?>"
                                    data-tipo="<?= e($reg['tipo_descricao']) ?>"
                                    data-gravidade="<?= e($reg['gravidade']) ?>"
                                    data-status="<?= e($reg['status']) ?>"
                                    data-criado="<?= e($reg['created_at_fmt']) ?>"
                                    data-andamentos="<?= (int) $reg['qtd_andamentos'] ?>"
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
                                            <span class="badge-pill <?= $clsSt ?> card-status-badge" title="Status">
                                                <i class="fa fa-info-circle"></i>
                                                <?= e($reg['status'] !== '' ? $reg['status'] : 'NÃO INFORMADO') ?>
                                            </span>

                                            <div class="jur-oc-acoes-card">
                                                <span class="qtd-pill <?= $reg['qtd_andamentos'] > 0 ? 'tem' : '' ?>" title="Quantidade de andamentos">
                                                    <?= (int) $reg['qtd_andamentos'] ?>
                                                </span>
                                                <button
                                                    type="button"
                                                    class="btn-icone-acao btn-icone-visualizar btn-visualizar-andamentos"
                                                    data-tooltip="Visualizar andamentos"
                                                    aria-label="Visualizar andamentos"
                                                >
                                                    <i class="fa fa-desktop" aria-hidden="true"></i>
                                                </button>
                                                <button
                                                    type="button"
                                                    class="btn-icone-acao btn-icone-imprimir-card btn-imprimir-card"
                                                    data-tooltip="Imprimir abertura e andamentos"
                                                    aria-label="Imprimir abertura e andamentos"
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

        <script type="application/json" id="jurAndamentoEstadoInicial"><?= json_encode([
            'registros'   => $registrosIniciais,
            'paginaAtual' => (int) $paginaAtual,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
    </div>

    <!-- Modal Popup: Lançar Andamento -->
    <div class="jur-modal-backdrop" id="modal-andamento" role="dialog" aria-modal="true" aria-labelledby="modal-andamento-titulo" aria-hidden="true">
        <div class="jur-modal-box">
            <div class="jur-modal-header">
                <h2 id="modal-andamento-titulo"><i class="fa fa-gavel"></i> Lançar Andamento Jurídico</h2>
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

                <form id="form-andamento" novalidate>
                    <input type="hidden" id="ocorrencia-id" name="ocorrencia">

                    <div class="modal-cols">
                        <div>
                            <label class="lbl" for="status-anterior">Status anterior</label>
                            <div class="field ro">
                                <span class="ico"><i class="fa fa-history"></i></span>
                                <input type="text" id="status-anterior" name="status_anterior" readonly disabled tabindex="-1">
                            </div>
                        </div>

                        <div>
                            <label class="lbl" for="status-atual">Status atual</label>
                            <div class="field">
                                <span class="ico"><i class="fa fa-flag-checkered"></i></span>
                                <select id="status-atual" name="status_atual" required>
                                    <?php foreach ($STATUS_ANDAMENTO_OPCOES as $stOp): ?>
                                        <option value="<?= e($stOp) ?>" <?= $stOp === mb_strtoupper($STATUS_ATUAL, 'UTF-8') ? 'selected' : '' ?>>
                                            <?= e($stOp) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="lbl" for="digitador-nome">Digitador</label>
                            <div class="field ro">
                                <span class="ico"><i class="fa fa-user"></i></span>
                                <input type="text" id="digitador-nome" value="<?= e($nomeDigitadorExibicao) ?>" readonly disabled tabindex="-1">
                            </div>
                        </div>

                        <div>
                            <label class="lbl" for="data-digitacao">Data e hora da digitação</label>
                            <div class="field ro">
                                <span class="ico"><i class="fa fa-clock-o"></i></span>
                                <input type="text" id="data-digitacao" readonly disabled tabindex="-1">
                            </div>
                        </div>

                        <div class="full">
                            <label class="lbl" for="comentario">Comentário do andamento</label>
                            <div class="field">
                                <span class="ico"><i class="fa fa-commenting-o"></i></span>
                                <textarea id="comentario" name="comentario" placeholder="DESCREVA O ANDAMENTO, CONTATOS REALIZADOS E PROVIDÊNCIAS." required></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="modal-acoes">
                        <button type="button" class="btn-prisma btn-prisma-light" id="btn-cancelar-modal">
                            <i class="fa fa-times"></i> Cancelar
                        </button>
                        <button type="submit" id="btn-salvar-andamento" class="btn-prisma btn-prisma-primary">
                            <i class="fa fa-save"></i> <span id="btn-salvar-txt">Gravar Andamento</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Popup: Timeline da Abertura e Andamentos -->
    <div class="jur-modal-backdrop" id="modal-timeline" role="dialog" aria-modal="true" aria-labelledby="modal-timeline-titulo" aria-hidden="true">
        <div class="jur-modal-box timeline-box">
            <div class="jur-modal-header">
                <h2 id="modal-timeline-titulo"><i class="fa fa-clock-o"></i> Linha do Tempo — Abertura e Andamentos</h2>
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
                        <i class="fa fa-clock-o"></i> Histórico Cronológico da Ocorrência
                    </div>
                    <span class="tl-qtd-pill" id="tl-qtd-pill">0 andamento(s)</span>
                </div>

                <div id="tl-conteudo"></div>

                <div class="modal-acoes">
                    <button type="button" class="btn-prisma btn-prisma-light" id="btn-imprimir-historico">
                        <i class="fa fa-print"></i> Imprimir histórico
                    </button>
                    <button type="button" class="btn-prisma btn-prisma-primary" id="btn-lancar-da-timeline">
                        <i class="fa fa-plus-circle"></i> Lançar andamento
                    </button>
                    <button type="button" class="btn-prisma btn-prisma-light" id="btn-fechar-timeline-rodape">
                        <i class="fa fa-times"></i> Fechar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        (function () {
            if (typeof window.__jurAndamentoInit === 'function') {
                window.__jurAndamentoInit();
                return;
            }
            var idScript = 'jur-andamento-script-externo';
            if (document.getElementById(idScript)) return;
            var s = document.createElement('script');
            s.id = idScript;
            s.src = <?= json_encode($urlJsComVersao, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
            s.onload = function () {
                if (typeof window.__jurAndamentoInit === 'function') {
                    window.__jurAndamentoInit();
                }
            };
            document.head.appendChild(s);
        })();
    </script>

<?php if (!$dentroDoSistema): ?>
</body>
</html>
<?php endif; ?>