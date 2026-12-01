<?php
/**
 * PRISMA - Salvar / Alterar Registros da Tabela Ocorrências (registros)
 * Local: /prisma/paginas/ocorrencias/salvar_ocorrencia.php
 * Tabela: registros (id, tipo, acao, periodo, aluno, digitador, dtaoco, relato, situacao)
 */

ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$flags_json = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

function responderOcorrencia(bool $sucesso, string $mensagem, array $extra = []): void
{
    global $flags_json;
    echo json_encode(array_merge([
        'sucesso'  => $sucesso,
        'mensagem' => $mensagem,
    ], $extra), $flags_json);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderOcorrencia(false, 'Método de requisição inválido.');
}

if (!isset($pdo)) {
    $caminhosConexao = [
        __DIR__ . '/../../includes/conexao.php',
        __DIR__ . '/../includes/conexao.php',
        __DIR__ . '/includes/conexao.php',
    ];
    foreach ($caminhosConexao as $arqConexao) {
        if (is_file($arqConexao)) {
            require_once $arqConexao;
            break;
        }
    }
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    responderOcorrencia(false, 'Não foi possível conectar ao banco de dados.');
}

function normalizarDataHoraOcorrencia(string $valor): ?string
{
    $valor = trim($valor);
    if ($valor === '') {
        return null;
    }
    $normalizada = str_replace('T', ' ', $valor);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $normalizada)) {
        $normalizada .= ':00';
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $normalizada);
    if (!$dt || $dt->format('Y-m-d H:i:s') !== $normalizada) {
        return null;
    }
    return $normalizada;
}

$acao              = trim((string) ($_POST['acao'] ?? 'inserir'));
$id                = isset($_POST['id']) && $_POST['id'] !== '' ? (int) $_POST['id'] : 0;
$alunoIdEdicao     = isset($_POST['alunoId_edicao']) && $_POST['alunoId_edicao'] !== '' ? (int) $_POST['alunoId_edicao'] : 0;
$alunosRaw         = $_POST['alunos'] ?? [];
$tipo              = isset($_POST['tipo']) ? (int) $_POST['tipo'] : 0;
$acaoId            = isset($_POST['acao_id']) ? (int) $_POST['acao_id'] : (int) ($_POST['acao_ocorrencia'] ?? 0);
$periodo           = isset($_POST['periodo']) ? (int) $_POST['periodo'] : 0;
$dtaoco            = normalizarDataHoraOcorrencia((string) ($_POST['dtaoco'] ?? ''));
$relato            = trim((string) ($_POST['relato'] ?? ''));
$id_usuario_logado = (int) ($_SESSION['usuario_id'] ?? $_SESSION['id_usuario'] ?? $_SESSION['id'] ?? 1);

if (!in_array($acao, ['inserir', 'alterar'], true)) {
    responderOcorrencia(false, 'Operação inválida.');
}

if ($tipo <= 0) {
    responderOcorrencia(false, 'Selecione um tipo de ocorrência válido.');
}

if ($acaoId <= 0) {
    responderOcorrencia(false, 'Selecione uma ação válida.');
}

if ($periodo <= 0) {
    responderOcorrencia(false, 'Selecione um período válido.');
}

if ($dtaoco === null) {
    responderOcorrencia(false, 'Informe uma data e hora válida para a ocorrência.');
}

if ($relato === '') {
    responderOcorrencia(false, 'Preencha o relato da ocorrência.');
}

try {
    if ($acao === 'inserir') {
        $alunosIds = [];
        if (is_array($alunosRaw)) {
            foreach ($alunosRaw as $aid) {
                $idVal = (int) $aid;
                if ($idVal > 0 && !in_array($idVal, $alunosIds, true)) {
                    $alunosIds[] = $idVal;
                }
            }
        }

        if (empty($alunosIds)) {
            responderOcorrencia(false, 'Selecione ao menos um aluno para cadastrar a ocorrência.');
        }

        $pdo->beginTransaction();

        $stmtInsert = $pdo->prepare(
            "INSERT INTO registros (tipo, acao, periodo, aluno, digitador, dtaoco, relato, situacao)
             VALUES (:tipo, :acao, :periodo, :aluno, :digitador, :dtaoco, :relato, 'ORIGINAL')"
        );

        $idsInseridos = [];
        foreach ($alunosIds as $alunoId) {
            $stmtInsert->execute([
                ':tipo'      => $tipo,
                ':acao'      => $acaoId,
                ':periodo'   => $periodo,
                ':aluno'     => $alunoId,
                ':digitador' => $id_usuario_logado,
                ':dtaoco'    => $dtaoco,
                ':relato'    => $relato,
            ]);
            $idsInseridos[] = (int) $pdo->lastInsertId();
        }

        $pdo->commit();

        $qtd = count($idsInseridos);
        $msg = $qtd === 1
            ? 'Ocorrência cadastrada com sucesso!'
            : $qtd . ' ocorrências cadastradas com sucesso!';

        responderOcorrencia(true, $msg, [
            'ids'        => $idsInseridos,
            'quantidade' => $qtd,
        ]);
    }

    // acao === 'alterar'
    if ($id <= 0) {
        responderOcorrencia(false, 'Ocorrência inválida para alteração.');
    }

    $stmtAtual = $pdo->prepare("SELECT id, aluno FROM registros WHERE id = :id LIMIT 1");
    $stmtAtual->execute([':id' => $id]);
    $registroAtual = $stmtAtual->fetch(PDO::FETCH_ASSOC);

    if (!$registroAtual) {
        responderOcorrencia(false, 'Ocorrência não encontrada.');
    }

    $alunoFinal = $alunoIdEdicao > 0 ? $alunoIdEdicao : (int) $registroAtual['aluno'];

    $pdo->beginTransaction();

    $stmtUpdate = $pdo->prepare(
        "UPDATE registros
            SET tipo = :tipo,
                acao = :acao,
                periodo = :periodo,
                aluno = :aluno,
                dtaoco = :dtaoco,
                relato = :relato,
                situacao = 'ALTERADO'
          WHERE id = :id"
    );
    $stmtUpdate->execute([
        ':tipo'    => $tipo,
        ':acao'    => $acaoId,
        ':periodo' => $periodo,
        ':aluno'   => $alunoFinal,
        ':dtaoco'  => $dtaoco,
        ':relato'  => $relato,
        ':id'      => $id,
    ]);

    $stmtLog = $pdo->prepare(
        "INSERT INTO log_registros (dta, ocorrencia, acao, usuario)
         VALUES (:dta, :ocorrencia, 'ALTERADA', :usuario)"
    );
    $stmtLog->execute([
        ':dta'        => date('Y-m-d H:i:s'),
        ':ocorrencia' => $id,
        ':usuario'    => $id_usuario_logado,
    ]);

    $pdo->commit();

    responderOcorrencia(true, 'Ocorrência alterada com sucesso!', [
        'id' => $id,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    responderOcorrencia(false, 'Erro ao salvar no banco de dados: ' . $e->getMessage());
}