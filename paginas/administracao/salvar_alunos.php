<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['usuario_id'])) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Sessão expirada. Entre novamente no sistema.']);
    exit();
}

// Conexão com o banco de dados (/prisma/includes/conexao.php)
if (file_exists(__DIR__ . '/../../includes/conexao.php')) {
    require_once __DIR__ . '/../../includes/conexao.php';
}

if (!isset($pdo)) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Erro de conexão com o banco de dados.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Método de requisição inválido.']);
    exit();
}

$acao     = trim($_POST['acao'] ?? 'inserir');
$id       = intval($_POST['id'] ?? 0);
$codigo   = trim($_POST['codigo'] ?? '');
$nome     = trim($_POST['nome'] ?? '');
$sexo     = trim($_POST['sexo'] ?? 'Não informado');
$situacao = trim($_POST['situacao'] ?? 'ATIVO');

try {
    if ($acao === 'excluir') {
        if ($id <= 0) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'ID do aluno inválido para exclusão.']);
            exit();
        }

        $stmt = $pdo->prepare("DELETE FROM alunos WHERE id = :id");
        $stmt->execute([':id' => $id]);

        if ($stmt->rowCount() === 0) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'Aluno não encontrado.']);
        } else {
            echo json_encode(['sucesso' => true, 'mensagem' => 'Aluno excluído com sucesso!']);
        }
        exit();
    }

    if (empty($nome)) {
        echo json_encode(['sucesso' => false, 'mensagem' => 'O campo Nome é obrigatório.']);
        exit();
    }

    if ($acao === 'inserir') {
        $stmt = $pdo->prepare(
            "INSERT INTO alunos (codigo, nome, sexo, situacao) VALUES (:codigo, :nome, :sexo, :situacao)"
        );
        $stmt->execute([
            ':codigo'   => $codigo,
            ':nome'     => $nome,
            ':sexo'     => $sexo,
            ':situacao' => $situacao
        ]);

        echo json_encode(['sucesso' => true, 'mensagem' => 'Aluno cadastrado com sucesso!']);
        exit();
    }

    if ($acao === 'alterar') {
        if ($id <= 0) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'ID do aluno inválido para alteração.']);
            exit();
        }

        $stmt = $pdo->prepare(
            "UPDATE alunos SET codigo = :codigo, nome = :nome, sexo = :sexo, situacao = :situacao WHERE id = :id"
        );
        $stmt->execute([
            ':codigo'   => $codigo,
            ':nome'     => $nome,
            ':sexo'     => $sexo,
            ':situacao' => $situacao,
            ':id'       => $id
        ]);

        echo json_encode(['sucesso' => true, 'mensagem' => 'Aluno atualizado com sucesso!']);
        exit();
    }

    echo json_encode(['sucesso' => false, 'mensagem' => 'Ação desconhecida.']);
} catch (PDOException $e) {
    // 23000 = violação de integridade (há registros vinculados ao aluno)
    if ($acao === 'excluir' && $e->getCode() === '23000') {
        echo json_encode([
            'sucesso'  => false,
            'mensagem' => 'Não é possível excluir: este aluno possui registros vinculados em outras tabelas.'
        ]);
    } else {
        error_log('PRISMA salvar_alunos: ' . $e->getMessage());
        echo json_encode(['sucesso' => false, 'mensagem' => 'Erro ao salvar no banco de dados.']);
    }
}