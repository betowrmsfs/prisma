<?php
/**
 * PRISMA - Processamento AJAX de Cadastro e Alteração de Correlação
 * Local: /prisma/paginas/administracao/salvar_correlacao.php
 */

ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
}

$flags_json = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

$responder = function (bool $sucesso, string $mensagem) use ($flags_json) {
    echo json_encode(['sucesso' => $sucesso, 'mensagem' => $mensagem], $flags_json);
    exit();
};

$caminho_conexao = __DIR__ . '/../../includes/conexao.php';
if (file_exists($caminho_conexao)) {
    require_once $caminho_conexao;
} elseif (file_exists('../includes/conexao.php')) {
    require_once '../includes/conexao.php';
} elseif (file_exists('../../includes/conexao.php')) {
    require_once '../../includes/conexao.php';
}

if (!isset($pdo)) {
    $responder(false, 'Erro de conexão com o banco de dados.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $responder(false, 'Método de requisição inválido.');
}

$acao      = trim($_POST['acao'] ?? '');
$id        = intval($_POST['id'] ?? 0);
$alunoId   = intval($_POST['alunoId'] ?? 0);
$parenteId = intval($_POST['parenteId'] ?? 0);
$tipo      = trim($_POST['tipo'] ?? '');

if ($parenteId <= 0 || $tipo === '') {
    $responder(false, 'Preencha o aluno relacionado e o tipo de correlação.');
}

try {
    if ($acao === 'inserir') {
        if ($alunoId <= 0) {
            $responder(false, 'Selecione o aluno principal para o novo registro.');
        }

        if ($alunoId === $parenteId) {
            $responder(false, 'Um aluno não pode ser correlacionado com ele mesmo.');
        }

        $sql = "INSERT INTO correlacao (alunoId, parenteId, tipo) VALUES (:alunoId, :parenteId, :tipo)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':alunoId'   => $alunoId,
            ':parenteId' => $parenteId,
            ':tipo'      => $tipo
        ]);

        $responder(true, 'Nova correlação cadastrada com sucesso!');

    } elseif ($acao === 'alterar') {
        if ($id <= 0) {
            $responder(false, 'ID de correlação inválido para alteração.');
        }

        // Valida se o aluno atual da correlação não ficará igual ao parenteId
        $stmt_chk = $pdo->prepare("SELECT alunoId FROM correlacao WHERE id = :id");
        $stmt_chk->execute([':id' => $id]);
        $reg_atual = $stmt_chk->fetch(PDO::FETCH_ASSOC);

        if ($reg_atual && intval($reg_atual['alunoId']) === $parenteId) {
            $responder(false, 'O aluno não pode ser correlacionado com ele mesmo.');
        }

        $sql = "UPDATE correlacao SET parenteId = :parenteId, tipo = :tipo WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':parenteId' => $parenteId,
            ':tipo'      => $tipo,
            ':id'        => $id
        ]);

        $responder(true, 'Correlação alterada com sucesso!');

    } else {
        $responder(false, 'Ação desconhecida.');
    }

} catch (Throwable $e) {
    $responder(false, 'Erro ao salvar no banco de dados: ' . $e->getMessage());
}