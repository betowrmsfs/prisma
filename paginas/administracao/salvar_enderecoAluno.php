<?php
/**
 * PRISMA - Alterar endereço (resposta JSON)
 * Não há inserção de endereço: o endereço pertence ao responsável (enderecos.responsavelId)
 * e é acessado pelo vínculo de filiação do aluno. O responsável não é alterado aqui.
 * Local: /prisma/administracao/salvar_enderecoAluno.php
 */

// Evita que avisos ou saídas do PHP quebrem a resposta JSON
ob_start();
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function responderJson(bool $sucesso, string $mensagem): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    echo json_encode(
        ['sucesso' => $sucesso, 'mensagem' => $mensagem],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit();
}

if (empty($_SESSION['usuario_id'])) {
    responderJson(false, 'Sessão expirada. Entre novamente no sistema.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderJson(false, 'Método de requisição inválido.');
}

// Conexão com o banco: tenta o caminho a partir de /prisma/administracao e de /prisma/paginas/administracao
if (!isset($pdo)) {
    if (file_exists(__DIR__ . '/../includes/conexao.php')) {
        require_once __DIR__ . '/../includes/conexao.php';
    } elseif (file_exists(__DIR__ . '/../../includes/conexao.php')) {
        require_once __DIR__ . '/../../includes/conexao.php';
    }
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    responderJson(false, 'Erro de conexão com o banco de dados.');
}

$acao            = trim((string) ($_POST['acao'] ?? 'alterar'));
$id              = (int) ($_POST['id'] ?? 0);
$cep             = preg_replace('/\D/', '', (string) ($_POST['cep'] ?? ''));
$rua             = trim((string) ($_POST['rua'] ?? ''));
$numero          = trim((string) ($_POST['numero'] ?? ''));
$bairro          = trim((string) ($_POST['bairro'] ?? ''));
$cidade          = trim((string) ($_POST['cidade'] ?? ''));
$estado          = mb_strtoupper(trim((string) ($_POST['estado'] ?? '')), 'UTF-8');
$complemento     = trim((string) ($_POST['complemento'] ?? ''));

if ($acao !== 'alterar') {
    responderJson(false, 'Ação não permitida.');
}

try {
    // ----------------------------------------------------------------
    // VALIDAÇÕES (alteração)
    // ----------------------------------------------------------------
    if ($rua === '' || $cidade === '') {
        responderJson(false, 'Os campos Logradouro/Rua e Cidade são obrigatórios.');
    }
    if ($cep !== '' && strlen($cep) !== 8) {
        responderJson(false, 'O CEP deve conter 8 dígitos.');
    }
    if ($estado !== '' && !preg_match('/^[A-Z]{2}$/u', $estado)) {
        responderJson(false, 'Informe a UF com 2 letras.');
    }
    if (mb_strlen($rua) > 150 || mb_strlen($cidade) > 100 || mb_strlen($bairro) > 100
        || mb_strlen($numero) > 20 || mb_strlen($complemento) > 150) {
        responderJson(false, 'Um dos campos excede o tamanho máximo permitido.');
    }

    $dados = [
        ':cep'         => $cep !== '' ? substr($cep, 0, 5) . '-' . substr($cep, 5) : null,
        ':rua'         => $rua,
        ':numero'      => $numero,
        ':bairro'      => $bairro,
        ':cidade'      => $cidade,
        ':estado'      => $estado,
        ':complemento' => $complemento,
    ];

    // ----------------------------------------------------------------
    // ALTERAR
    // ----------------------------------------------------------------
    if ($id <= 0) {
        responderJson(false, 'ID do endereço inválido para alteração.');
    }

    $stmt = $pdo->prepare(
        "UPDATE enderecos
            SET cep           = :cep,
                rua           = :rua,
                numero        = :numero,
                bairro        = :bairro,
                cidade        = :cidade,
                estado        = :estado,
                complemento   = :complemento
          WHERE id = :id"
    );
    $stmt->execute($dados + [':id' => $id]);

    if ($stmt->rowCount() === 0) {
        // Confirma se o registro existe (rowCount é 0 quando nenhum dado mudou)
        $stmt_existe = $pdo->prepare("SELECT COUNT(id) FROM enderecos WHERE id = :id");
        $stmt_existe->execute([':id' => $id]);
        if ((int) $stmt_existe->fetchColumn() === 0) {
            responderJson(false, 'Registro de endereço não encontrado.');
        }
    }

    responderJson(true, 'Endereço atualizado com sucesso!');
} catch (PDOException $e) {
    error_log('PRISMA salvar_enderecoAluno: ' . $e->getMessage());
    responderJson(false, 'Erro ao salvar no banco de dados.');
}