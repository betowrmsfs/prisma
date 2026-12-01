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

// Diretório físico e prefixo web onde as fotos dos responsáveis são gravadas no PRISMA
$diretorio_fotos = is_dir(__DIR__ . '/../uploads/responsaveis')
    ? __DIR__ . '/../uploads/responsaveis/'
    : __DIR__ . '/../../uploads/responsaveis/';
$prefixo_foto_web = '/prisma/uploads/responsaveis/';

// Imagens padrão do sistema: nunca podem ser sobrescritas nem excluídas
$imagens_padrao = ['imgSemMasculino.jpg', 'imgSemFeminino.jpg'];

// Verifica se o caminho salvo é uma foto enviada pelo sistema (e não uma imagem padrão)
function fotoResponsavelEhRemovivel($caminho_web, $prefixo, $imagens_padrao)
{
    if (empty($caminho_web) || strpos($caminho_web, $prefixo) !== 0) {
        return false;
    }
    $nome = basename($caminho_web);
    return $nome !== '' && !in_array($nome, $imagens_padrao, true);
}

// Grava o upload com o id do responsável (ex: 15.jpg), sobrescrevendo o existente
// e removendo outras extensões do mesmo id (ex: 15.png). Retorna o caminho web ou null.
function salvarFotoUploadResponsavel($arquivo_tmp, $extensao, $id_resp, $diretorio, $prefixo)
{
    if (!is_dir($diretorio)) {
        mkdir($diretorio, 0755, true);
    }
    $nome = $id_resp . '.' . $extensao;
    if (!move_uploaded_file($arquivo_tmp, $diretorio . $nome)) {
        return null;
    }
    foreach (glob($diretorio . $id_resp . '.*') ?: [] as $antigo) {
        if (basename($antigo) !== $nome && is_file($antigo)) {
            @unlink($antigo);
        }
    }
    return $prefixo . $nome;
}

$acao = $_POST['acao'] ?? '';
$id = intval($_POST['id'] ?? 0);
$nome = trim($_POST['nome'] ?? '');
$email = trim($_POST['email'] ?? '');
$telefone_input = trim($_POST['telefone'] ?? '');
$foto = trim($_POST['foto_atual'] ?? '');
$foto_atual = $foto;

// Formatação e validação rigorosa do telefone para o padrão (xx) x xxxx-xxxx
$telefone = '';
if (!empty($telefone_input)) {
    $numeros = preg_replace('/\D/', '', $telefone_input);
    if (strlen($numeros) === 11) {
        $telefone = '(' . substr($numeros, 0, 2) . ') ' . substr($numeros, 2, 1) . ' ' . substr($numeros, 3, 4) . '-' . substr($numeros, 7, 4);
    } else {
        echo json_encode(['sucesso' => false, 'mensagem' => 'O telefone informado é inválido. Utilize o formato (xx) x xxxx-xxxx.']);
        exit;
    }
}

// Identifica o upload válido (a gravação do arquivo acontece depois, quando o id é conhecido)
$arquivo_tmp = null;
$extensao_upload = '';
if (isset($_FILES['foto_arquivo']) && $_FILES['foto_arquivo']['error'] === UPLOAD_ERR_OK) {
    $extensao = strtolower(pathinfo($_FILES['foto_arquivo']['name'], PATHINFO_EXTENSION));
    $extensoes_permitidas = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    if (in_array($extensao, $extensoes_permitidas, true)) {
        $arquivo_tmp = $_FILES['foto_arquivo']['tmp_name'];
        $extensao_upload = $extensao;
    }
} elseif (!empty($_POST['foto_url'])) {
    $foto_url_input = trim($_POST['foto_url']);
    if (strpos($foto_url_input, 'http') !== 0 && strpos($foto_url_input, '/prisma/') !== 0) {
        $foto = '/prisma/' . ltrim($foto_url_input, '/');
    } else {
        $foto = $foto_url_input;
    }
}

if (empty($nome)) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'O nome do responsável é obrigatório.']);
    exit;
}

try {
    if (!isset($pdo)) {
        echo json_encode(['sucesso' => false, 'mensagem' => 'Erro de conexão com o banco de dados.']);
        exit;
    }

    if ($acao === 'inserir') {
        $sql = "INSERT INTO responsaveis (nome, email, telefone, foto) VALUES (:nome, :email, :telefone, :foto)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':nome' => $nome, ':email' => $email, ':telefone' => $telefone, ':foto' => $foto
        ]);
        $id_gravado = (int) $pdo->lastInsertId();

        // Com o id já conhecido, grava a foto como {id}.ext e atualiza o registro
        if ($arquivo_tmp !== null) {
            $nova_foto = salvarFotoUploadResponsavel($arquivo_tmp, $extensao_upload, $id_gravado, $diretorio_fotos, $prefixo_foto_web);
            if ($nova_foto !== null) {
                $pdo->prepare("UPDATE responsaveis SET foto = :foto WHERE id = :id")
                    ->execute([':foto' => $nova_foto, ':id' => $id_gravado]);
            }
        }
    } elseif ($acao === 'alterar' && $id > 0) {
        $foto_antiga_a_excluir = null;

        if ($arquivo_tmp !== null) {
            $nova_foto = salvarFotoUploadResponsavel($arquivo_tmp, $extensao_upload, $id, $diretorio_fotos, $prefixo_foto_web);
            if ($nova_foto !== null) {
                if ($foto_atual !== $nova_foto && fotoResponsavelEhRemovivel($foto_atual, $prefixo_foto_web, $imagens_padrao)) {
                    $foto_antiga_a_excluir = $foto_atual;
                }
                $foto = $nova_foto;
            }
        }

        $sql = "UPDATE responsaveis SET nome = :nome, email = :email, telefone = :telefone, foto = :foto WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':nome' => $nome, ':email' => $email, ':telefone' => $telefone, ':foto' => $foto, ':id' => $id
        ]);

        if ($foto_antiga_a_excluir !== null) {
            $arquivo_antigo = $diretorio_fotos . basename($foto_antiga_a_excluir);
            if (is_file($arquivo_antigo)) {
                @unlink($arquivo_antigo);
            }
        }
    }

    echo json_encode(['sucesso' => true, 'mensagem' => 'Registro salvo com sucesso!']);
    exit;
} catch (Exception $e) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Erro ao salvar: ' . $e->getMessage()]);
    exit;
}