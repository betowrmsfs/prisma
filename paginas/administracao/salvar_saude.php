<?php
/**
 * PRISMA - Salvar / Alterar Registros da Tabela Saude
 * Local: /prisma/paginas/administracao/salvar_saude.php
 * Tabela: saude (id, alunoId, alergia, qualAlergia, controlada, remedios, necessidades)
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

function responderSaude(bool $sucesso, string $mensagem, array $extra = []): void
{
    global $flags_json;
    echo json_encode(array_merge([
        'sucesso'  => $sucesso,
        'mensagem' => $mensagem,
    ], $extra), $flags_json);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderSaude(false, 'Método de requisição inválido.');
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
    responderSaude(false, 'Não foi possível conectar ao banco de dados.');
}

function validarSimNaoEstritoSau(string $valor): ?string
{
    $v = mb_strtolower(trim($valor), 'UTF-8');
    if (in_array($v, ['sim', 's', '1'], true)) {
        return 'Sim';
    }
    if (in_array($v, ['nao', 'não', 'n', '0'], true)) {
        return 'Não';
    }
    return null;
}

$acao        = trim((string) ($_POST['acao'] ?? 'inserir'));
$id          = isset($_POST['id']) && $_POST['id'] !== '' ? (int) $_POST['id'] : 0;
$alunoId     = isset($_POST['alunoId']) && $_POST['alunoId'] !== '' ? (int) $_POST['alunoId'] : 0;
$alergia     = validarSimNaoEstritoSau((string) ($_POST['alergia'] ?? ''));
$qualAlergia = trim((string) ($_POST['qualAlergia'] ?? ''));
$controlada  = null;
$remedios    = trim((string) ($_POST['remedios'] ?? ''));
$necessidades = trim((string) ($_POST['necessidades'] ?? ''));

if (!in_array($acao, ['inserir', 'alterar'], true)) {
    responderSaude(false, 'Operação inválida.');
}

if ($alergia === null) {
    responderSaude(false, 'O campo "Alergia" aceita somente "Sim" ou "Não".');
}

if ($alergia === 'Sim') {
    if ($qualAlergia === '') {
        responderSaude(false, 'Informe qual é a alergia.');
    }
    if (mb_strlen($qualAlergia, 'UTF-8') > 200) {
        responderSaude(false, 'O campo "Qual alergia" aceita no máximo 200 caracteres.');
    }

    $controlada = validarSimNaoEstritoSau((string) ($_POST['controlada'] ?? ''));
    if ($controlada === null) {
        responderSaude(false, 'O campo "Controlada" aceita somente "Sim" ou "Não".');
    }
} else {
    // Sem alergia, os campos dependentes ficam vazios
    $qualAlergia = '';
    $controlada  = '';
}

if (mb_strlen($remedios, 'UTF-8') > 200) {
    responderSaude(false, 'O campo "Remédios" aceita no máximo 200 caracteres.');
}

if (mb_strlen($necessidades, 'UTF-8') > 2000) {
    responderSaude(false, 'O campo "Necessidades" aceita no máximo 2000 caracteres.');
}

try {
    if ($acao === 'inserir') {
        if ($alunoId <= 0) {
            responderSaude(false, 'Selecione o aluno para cadastrar o registro de saúde.');
        }

        $stmtAluno = $pdo->prepare("SELECT id FROM alunos WHERE id = :id LIMIT 1");
        $stmtAluno->execute([':id' => $alunoId]);
        if (!$stmtAluno->fetchColumn()) {
            responderSaude(false, 'Aluno selecionado não encontrado.');
        }

        $stmtInsert = $pdo->prepare(
            "INSERT INTO saude (alunoId, alergia, qualAlergia, controlada, remedios, necessidades)
             VALUES (:alunoId, :alergia, :qualAlergia, :controlada, :remedios, :necessidades)"
        );
        $stmtInsert->execute([
            ':alunoId'      => $alunoId,
            ':alergia'      => $alergia,
            ':qualAlergia'  => $qualAlergia,
            ':controlada'   => $controlada,
            ':remedios'     => $remedios,
            ':necessidades' => $necessidades,
        ]);

        responderSaude(true, 'Registro de saúde cadastrado com sucesso!', [
            'id' => (int) $pdo->lastInsertId(),
        ]);
    }

    // acao === 'alterar'
    if ($id <= 0) {
        responderSaude(false, 'Registro inválido para alteração.');
    }

    $stmtAtual = $pdo->prepare("SELECT id FROM saude WHERE id = :id LIMIT 1");
    $stmtAtual->execute([':id' => $id]);
    if (!$stmtAtual->fetchColumn()) {
        responderSaude(false, 'Registro de saúde não encontrado.');
    }

    $stmtUpdate = $pdo->prepare(
        "UPDATE saude
            SET alergia      = :alergia,
                qualAlergia  = :qualAlergia,
                controlada   = :controlada,
                remedios     = :remedios,
                necessidades = :necessidades
          WHERE id = :id"
    );
    $stmtUpdate->execute([
        ':alergia'      => $alergia,
        ':qualAlergia'  => $qualAlergia,
        ':controlada'   => $controlada,
        ':remedios'     => $remedios,
        ':necessidades' => $necessidades,
        ':id'           => $id,
    ]);

    responderSaude(true, 'Registro de saúde alterado com sucesso!', [
        'id' => $id,
    ]);
} catch (Throwable $e) {
    responderSaude(false, 'Erro ao salvar no banco de dados: ' . $e->getMessage());
}