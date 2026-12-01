<?php
/**
 * PRISMA - Salvar / Alterar Registros da Tabela Geral
 * Local: /prisma/paginas/administracao/salvar_geral.php
 * Tabela: geral (id, alunoId, nascimento, entrou, familiar, pais, celular, email)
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

function responderGeral(bool $sucesso, string $mensagem, array $extra = []): void
{
    global $flags_json;
    echo json_encode(array_merge([
        'sucesso'  => $sucesso,
        'mensagem' => $mensagem,
    ], $extra), $flags_json);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderGeral(false, 'Método de requisição inválido.');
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
    responderGeral(false, 'Não foi possível conectar ao banco de dados.');
}

function validarSimNaoEstrito(string $valor): ?string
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

function formatarCelularMascaraGeral(string $valor): ?string
{
    $digitos = preg_replace('/\D+/', '', $valor);
    if (strlen($digitos) !== 11) {
        return null;
    }
    return sprintf(
        '(%s) %s %s-%s',
        substr($digitos, 0, 2),
        substr($digitos, 2, 1),
        substr($digitos, 3, 4),
        substr($digitos, 7, 4)
    );
}

$acao       = trim((string) ($_POST['acao'] ?? 'inserir'));
$id         = isset($_POST['id']) && $_POST['id'] !== '' ? (int) $_POST['id'] : 0;
$alunoId    = isset($_POST['alunoId']) && $_POST['alunoId'] !== '' ? (int) $_POST['alunoId'] : 0;
$nascimento = trim((string) ($_POST['nascimento'] ?? ''));
$entrouRaw  = preg_replace('/\D+/', '', (string) ($_POST['entrou'] ?? ''));
$familiar   = validarSimNaoEstrito((string) ($_POST['familiar'] ?? ''));
$pais       = validarSimNaoEstrito((string) ($_POST['pais'] ?? ''));
$celular    = formatarCelularMascaraGeral((string) ($_POST['celular'] ?? ''));
$email      = trim((string) ($_POST['email'] ?? ''));

if (!in_array($acao, ['inserir', 'alterar'], true)) {
    responderGeral(false, 'Operação inválida.');
}

$dtNasc = DateTime::createFromFormat('Y-m-d', $nascimento);
if (!$dtNasc || $dtNasc->format('Y-m-d') !== $nascimento) {
    responderGeral(false, 'Informe uma data de nascimento válida.');
}

if ($entrouRaw === '' || !ctype_digit($entrouRaw)) {
    responderGeral(false, 'O campo "Entrou" deve conter somente números inteiros.');
}
$entrou = (int) $entrouRaw;

if ($familiar === null) {
    responderGeral(false, 'O campo "Familiar" aceita somente "Sim" ou "Não".');
}

if ($pais === null) {
    responderGeral(false, 'O campo "Pais" aceita somente "Sim" ou "Não".');
}

if ($celular === null) {
    responderGeral(false, 'O campo "Celular" deve conter 11 dígitos numéricos no formato (xx) x xxxx-xxxx.');
}

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responderGeral(false, 'Informe um endereço de e-mail válido.');
}

try {
    if ($acao === 'inserir') {
        if ($alunoId <= 0) {
            responderGeral(false, 'Selecione o aluno para cadastrar o registro geral.');
        }

        $stmtAluno = $pdo->prepare("SELECT id FROM alunos WHERE id = :id LIMIT 1");
        $stmtAluno->execute([':id' => $alunoId]);
        if (!$stmtAluno->fetchColumn()) {
            responderGeral(false, 'Aluno selecionado não encontrado.');
        }

        $stmtInsert = $pdo->prepare(
            "INSERT INTO geral (alunoId, nascimento, entrou, familiar, pais, celular, email)
             VALUES (:alunoId, :nascimento, :entrou, :familiar, :pais, :celular, :email)"
        );
        $stmtInsert->execute([
            ':alunoId'    => $alunoId,
            ':nascimento' => $nascimento,
            ':entrou'     => $entrou,
            ':familiar'   => $familiar,
            ':pais'       => $pais,
            ':celular'    => $celular,
            ':email'      => $email,
        ]);

        responderGeral(true, 'Registro geral cadastrado com sucesso!', [
            'id' => (int) $pdo->lastInsertId(),
        ]);
    }

    // acao === 'alterar'
    if ($id <= 0) {
        responderGeral(false, 'Registro inválido para alteração.');
    }

    $stmtAtual = $pdo->prepare("SELECT id FROM geral WHERE id = :id LIMIT 1");
    $stmtAtual->execute([':id' => $id]);
    if (!$stmtAtual->fetchColumn()) {
        responderGeral(false, 'Registro geral não encontrado.');
    }

    $stmtUpdate = $pdo->prepare(
        "UPDATE geral
            SET nascimento = :nascimento,
                entrou = :entrou,
                familiar = :familiar,
                pais = :pais,
                celular = :celular,
                email = :email
          WHERE id = :id"
    );
    $stmtUpdate->execute([
        ':nascimento' => $nascimento,
        ':entrou'     => $entrou,
        ':familiar'   => $familiar,
        ':pais'       => $pais,
        ':celular'    => $celular,
        ':email'      => $email,
        ':id'         => $id,
    ]);

    responderGeral(true, 'Registro geral alterado com sucesso!', [
        'id' => $id,
    ]);
} catch (Throwable $e) {
    responderGeral(false, 'Erro ao salvar no banco de dados: ' . $e->getMessage());
}