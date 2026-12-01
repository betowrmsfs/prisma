<?php
@ini_set('display_errors', 0);
@error_reporting(0);
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Sessão expirada. Faça login novamente.']);
    exit;
}

if (!isset($pdo)) {
    if (file_exists(__DIR__ . '/../includes/conexao.php')) {
        require_once __DIR__ . '/../includes/conexao.php';
    } elseif (file_exists(__DIR__ . '/../../includes/conexao.php')) {
        require_once __DIR__ . '/../../includes/conexao.php';
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Método inválido.']);
    exit;
}

$acao = $_POST['acao'] ?? '';

try {
    if (!isset($pdo)) {
        echo json_encode(['sucesso' => false, 'mensagem' => 'Erro de conexão com o banco de dados.']);
        exit;
    }

    // =========================================================================
    // AÇÃO: CLONAR ENDEREÇO
    // =========================================================================
    if ($acao === 'clonar') {
        $origemResponsavelId  = intval($_POST['origem_responsavelId'] ?? 0);
        $destinoResponsavelId = intval($_POST['destino_responsavelId'] ?? 0);

        if ($origemResponsavelId <= 0 || $destinoResponsavelId <= 0) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'Selecione corretamente o responsável de origem e o de destino.']);
            exit;
        }

        if ($origemResponsavelId === $destinoResponsavelId) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'O responsável de destino deve ser diferente do de origem.']);
            exit;
        }

        // Busca o endereço do responsável de origem
        $stmtOrigem = $pdo->prepare("SELECT cep, rua, numero, bairro, cidade, estado, complemento 
                                     FROM enderecos 
                                     WHERE responsavelId = :origemId 
                                     ORDER BY id DESC LIMIT 1");
        $stmtOrigem->execute([':origemId' => $origemResponsavelId]);
        $enderecoOrigem = $stmtOrigem->fetch(PDO::FETCH_ASSOC);

        if (!$enderecoOrigem) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'Nenhum endereço encontrado para o responsável de origem selecionado.']);
            exit;
        }

        // Verifica se o destino já possui endereço cadastrado
        $stmtCheckDestino = $pdo->prepare("SELECT COUNT(*) FROM enderecos WHERE responsavelId = :destinoId");
        $stmtCheckDestino->execute([':destinoId' => $destinoResponsavelId]);
        if ($stmtCheckDestino->fetchColumn() > 0) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'O responsável de destino já possui um endereço cadastrado.']);
            exit;
        }

        // Insere o novo registro de endereço clonado para o responsável de destino
        $sqlClone = "INSERT INTO enderecos (responsavelId, cep, rua, numero, bairro, cidade, estado, complemento) 
                     VALUES (:responsavelId, :cep, :rua, :numero, :bairro, :cidade, :estado, :complemento)";
        $stmtInsertClone = $pdo->prepare($sqlClone);
        $stmtInsertClone->execute([
            ':responsavelId' => $destinoResponsavelId,
            ':cep'           => $enderecoOrigem['cep'] ?? '',
            ':rua'           => $enderecoOrigem['rua'] ?? '',
            ':numero'        => $enderecoOrigem['numero'] ?? '',
            ':bairro'        => $enderecoOrigem['bairro'] ?? '',
            ':cidade'        => $enderecoOrigem['cidade'] ?? '',
            ':estado'        => $enderecoOrigem['estado'] ?? '',
            ':complemento'   => $enderecoOrigem['complemento'] ?? ''
        ]);

        echo json_encode(['sucesso' => true, 'mensagem' => 'Endereço clonado e gravado com sucesso!']);
        exit;
    }

    // =========================================================================
    // AÇÕES: INSERIR OU ALTERAR ENDEREÇO
    // =========================================================================
    $id = intval($_POST['id'] ?? 0);
    $responsavelId = intval($_POST['responsavelId'] ?? 0);
    $cep = trim($_POST['cep'] ?? '');
    $rua = trim($_POST['rua'] ?? '');
    $numero = trim($_POST['numero'] ?? '');
    $bairro = trim($_POST['bairro'] ?? '');
    $cidade = trim($_POST['cidade'] ?? '');
    $estado = strtoupper(trim($_POST['estado'] ?? ''));
    $complemento = trim($_POST['complemento'] ?? '');

    if ($responsavelId <= 0) {
        echo json_encode(['sucesso' => false, 'mensagem' => 'Selecione um responsável válido.']);
        exit;
    }

    if (empty($rua)) {
        echo json_encode(['sucesso' => false, 'mensagem' => 'A rua é obrigatória.']);
        exit;
    }

    if ($acao === 'inserir') {
        $sql = "INSERT INTO enderecos (responsavelId, cep, rua, numero, bairro, cidade, estado, complemento) 
                VALUES (:responsavelId, :cep, :rua, :numero, :bairro, :cidade, :estado, :complemento)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':responsavelId' => $responsavelId,
            ':cep' => $cep,
            ':rua' => $rua,
            ':numero' => $numero,
            ':bairro' => $bairro,
            ':cidade' => $cidade,
            ':estado' => $estado,
            ':complemento' => $complemento
        ]);
    } elseif ($acao === 'alterar') {
        $sql = "UPDATE enderecos 
                SET responsavelId = :responsavelId, cep = :cep, rua = :rua, numero = :numero, 
                    bairro = :bairro, cidade = :cidade, estado = :estado, complemento = :complemento 
                WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':responsavelId' => $responsavelId,
            ':cep' => $cep,
            ':rua' => $rua,
            ':numero' => $numero,
            ':bairro' => $bairro,
            ':cidade' => $cidade,
            ':estado' => $estado,
            ':complemento' => $complemento,
            ':id' => $id
        ]);
    }

    echo json_encode(['sucesso' => true, 'mensagem' => 'Endereço salvo com sucesso!']);
    exit;
} catch (Exception $e) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Erro ao salvar: ' . $e->getMessage()]);
    exit;
}