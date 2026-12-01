<?php
/**
 * PRISMA - Inclusão e alteração de filiação
 * Local: /prisma/administracao/salvar_filiacao.php
 * Tabela: filiacao (banco prisma)
 */

// Evita que qualquer aviso ou saída acidental quebre o JSON enviado ao JavaScript
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

function responderFiliacao(bool $sucesso, string $mensagem): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    echo json_encode(['sucesso' => $sucesso, 'mensagem' => $mensagem], JSON_UNESCAPED_UNICODE);
    exit();
}

$caminho_conexao = __DIR__ . '/../../includes/conexao.php';
if (file_exists($caminho_conexao)) {
    require_once $caminho_conexao;
} elseif (file_exists(__DIR__ . '/../includes/conexao.php')) {
    require_once __DIR__ . '/../includes/conexao.php';
}

if (!isset($pdo)) {
    responderFiliacao(false, 'Erro de conexão com o banco de dados.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderFiliacao(false, 'Método de requisição inválido.');
}

$acao = trim($_POST['acao'] ?? '');
$id = intval($_POST['id'] ?? 0);
$alunoId = intval($_POST['alunoId'] ?? 0);
$tipo = trim($_POST['tipo'] ?? '');
$representanteId = intval($_POST['representanteId'] ?? 0);

if ($tipo === '' || $representanteId <= 0) {
    responderFiliacao(false, 'Preencha todos os campos obrigatórios (Tipo e Responsável).');
}

try {
    if ($acao === 'inserir') {
        if ($alunoId <= 0) {
            responderFiliacao(false, 'Selecione o aluno para o novo registro.');
        }

        $stmt = $pdo->prepare(
            "INSERT INTO filiacao (alunoId, tipo, representanteId) VALUES (:alunoId, :tipo, :representanteId)"
        );
        $stmt->execute([
            ':alunoId' => $alunoId,
            ':tipo' => $tipo,
            ':representanteId' => $representanteId
        ]);

        responderFiliacao(true, 'Novo registro de filiação cadastrado com sucesso!');

    } elseif ($acao === 'alterar') {
        if ($id <= 0) {
            responderFiliacao(false, 'ID de filiação inválido para alteração.');
        }

        $stmt = $pdo->prepare(
            "UPDATE filiacao SET tipo = :tipo, representanteId = :representanteId WHERE id = :id"
        );
        $stmt->execute([
            ':tipo' => $tipo,
            ':representanteId' => $representanteId,
            ':id' => $id
        ]);

        responderFiliacao(true, 'Registro de filiação alterado com sucesso!');

    } else {
        responderFiliacao(false, 'Ação desconhecida.');
    }

} catch (Throwable $e) {
    responderFiliacao(false, 'Erro ao salvar no banco de dados: ' . $e->getMessage());
}