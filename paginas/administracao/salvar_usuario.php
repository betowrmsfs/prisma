<?php
/**
 * PRISMA - Gravação de usuários (cadastro e alteração)
 * Local: /prisma/paginas/administracao/salvar_usuario.php
 * Fotos:  /prisma/uploads/usuarios/{codigo}.{ext}
 * Sempre responde em JSON: {"sucesso": bool, "mensagem": string}
 */

define('DENTRO_DO_SISTEMA', true);

// Evita que avisos/erros do PHP sejam impressos antes do JSON
ini_set('display_errors', '0');
error_reporting(E_ALL);
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

/** Encerra a requisição devolvendo JSON limpo */
function responder(bool $sucesso, string $mensagem): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    echo json_encode(['sucesso' => $sucesso, 'mensagem' => $mensagem], JSON_UNESCAPED_UNICODE);
    exit();
}

// Qualquer erro fatal ou exceção não tratada também vira JSON
register_shutdown_function(function () {
    $erro = error_get_last();
    if ($erro !== null && in_array($erro['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'sucesso'  => false,
            'mensagem' => 'Erro interno do servidor ao salvar. Detalhe: ' . $erro['message'],
        ], JSON_UNESCAPED_UNICODE);
    }
});

if (!isset($_SESSION['usuario_id'])) {
    responder(false, 'Sessão expirada. Faça login novamente.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(false, 'Requisição inválida.');
}

$conexao = __DIR__ . '/../../includes/conexao.php';
if (file_exists($conexao)) {
    require_once $conexao;
}
if (!isset($pdo)) {
    responder(false, 'Não foi possível conectar ao banco de dados.');
}

$pasta_uploads = __DIR__ . '/../../uploads';
$diretorio_fotos = $pasta_uploads . '/usuarios/';

/** Remove um arquivo de foto, somente se estiver dentro de uploads/usuarios */
function excluirArquivoFotoUsuario(string $caminho_salvo, string $pasta_uploads): void
{
    if ($caminho_salvo === '' || preg_match('#^https?://#i', $caminho_salvo)) {
        return;
    }
    $relativo   = preg_replace('#^prisma/#', '', ltrim($caminho_salvo, '/'));
    $pasta_base = realpath($pasta_uploads . '/usuarios');
    $arquivo    = realpath($pasta_uploads . '/../' . $relativo);
    if ($pasta_base && $arquivo && is_file($arquivo)
        && strpos($arquivo, $pasta_base . DIRECTORY_SEPARATOR) === 0) {
        @unlink($arquivo);
    }
}

$acao     = trim($_POST['acao'] ?? '');
$id       = intval($_POST['id'] ?? 0);
$codigo   = trim($_POST['codigo'] ?? '');
$nome     = trim($_POST['nome'] ?? '');
$email    = trim($_POST['email'] ?? '');
$celular  = trim($_POST['celular'] ?? '');
$senha    = trim($_POST['senha'] ?? '');
$cargo    = trim($_POST['cargo'] ?? '');
$ativo    = strtoupper(trim($_POST['ativo'] ?? 'ATIVO')) === 'INATIVO' ? 'INATIVO' : 'ATIVO';
$foto_atual = trim($_POST['foto_atual'] ?? '');
$foto       = $foto_atual;

// Celular sem número informado: grava vazio
if ($celular === '(65) 9 ' || $celular === '(65) 9') {
    $celular = '';
}

if ($nome === '' || $email === '') {
    responder(false, 'Preencha os campos obrigatórios (Nome e E-mail).');
}

// 1) Foto enviada como arquivo
if (isset($_FILES['foto_arquivo']) && $_FILES['foto_arquivo']['error'] !== UPLOAD_ERR_NO_FILE) {
    $arquivo_envio = $_FILES['foto_arquivo'];

    if ($arquivo_envio['error'] !== UPLOAD_ERR_OK) {
        $motivos = [
            UPLOAD_ERR_INI_SIZE   => 'o arquivo é maior que o limite do servidor (upload_max_filesize).',
            UPLOAD_ERR_FORM_SIZE  => 'o arquivo é maior que o limite do formulário.',
            UPLOAD_ERR_PARTIAL    => 'o envio da foto foi interrompido.',
            UPLOAD_ERR_NO_TMP_DIR => 'o servidor não tem pasta temporária para uploads.',
            UPLOAD_ERR_CANT_WRITE => 'o servidor não conseguiu gravar a foto no disco.',
            UPLOAD_ERR_EXTENSION  => 'uma extensão do PHP bloqueou o envio.',
        ];
        $motivo = $motivos[$arquivo_envio['error']] ?? 'erro desconhecido no envio.';
        responder(false, 'Não foi possível enviar a foto: ' . $motivo);
    }

    $extensao = strtolower(pathinfo($arquivo_envio['name'], PATHINFO_EXTENSION));
    if (!in_array($extensao, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
        responder(false, 'Formato de foto não permitido. Use JPG, PNG, GIF ou WEBP.');
    }

    // Nome do arquivo: código do usuário, sem caracteres inseguros
    $codigo_arquivo = preg_replace('/[^A-Za-z0-9_-]/', '', $codigo);
    if ($codigo_arquivo === '') {
        $codigo_arquivo = 'user_' . uniqid();
    }
    $nome_foto = $codigo_arquivo . '.' . $extensao;

    // Garante que a pasta existe e pode ser escrita
    if (!is_dir($diretorio_fotos) && !@mkdir($diretorio_fotos, 0775, true)) {
        responder(false, 'Não foi possível criar a pasta de fotos: /prisma/uploads/usuarios/. Verifique as permissões do diretório uploads.');
    }
    if (!is_writable($diretorio_fotos)) {
        responder(false, 'Sem permissão de escrita na pasta /prisma/uploads/usuarios/. Ajuste o dono ou as permissões (ex.: chown www-data e chmod 775).');
    }

    $destino = $diretorio_fotos . $nome_foto;
    if (!move_uploaded_file($arquivo_envio['tmp_name'], $destino)) {
        responder(false, 'Não foi possível gravar a foto em /prisma/uploads/usuarios/' . $nome_foto . '.');
    }

    // Remove outras fotos do mesmo código com extensão diferente
    foreach (glob($diretorio_fotos . $codigo_arquivo . '.*') ?: [] as $arquivo_antigo) {
        if (is_file($arquivo_antigo) && basename($arquivo_antigo) !== $nome_foto) {
            @unlink($arquivo_antigo);
        }
    }

    $novo_caminho = 'uploads/usuarios/' . $nome_foto;
    if ($acao === 'alterar' && $foto_atual !== '' && $foto_atual !== $novo_caminho) {
        excluirArquivoFotoUsuario($foto_atual, $pasta_uploads);
    }
    $foto = $novo_caminho;

// 2) Foto informada por URL
} elseif (!empty($_POST['foto_url'])) {
    $url_foto = trim((string) $_POST['foto_url']);
    if (!filter_var($url_foto, FILTER_VALIDATE_URL)) {
        responder(false, 'A URL da foto é inválida.');
    }
    $foto = $url_foto;
}

try {
    if ($acao === 'inserir') {
        $senha_gravar = $senha !== ''
            ? password_hash($senha, PASSWORD_DEFAULT)
            : password_hash('123456', PASSWORD_DEFAULT);

        $stmt = $pdo->prepare(
            "INSERT INTO usuarios (codigo, nome, email, celular, senha, foto, cargo, ativo)
             VALUES (:codigo, :nome, :email, :celular, :senha, :foto, :cargo, :ativo)"
        );
        $stmt->execute([
            ':codigo'  => $codigo,
            ':nome'    => $nome,
            ':email'   => $email,
            ':celular' => $celular,
            ':senha'   => $senha_gravar,
            ':foto'    => $foto,
            ':cargo'   => $cargo,
            ':ativo'   => $ativo,
        ]);
        responder(true, 'Usuário cadastrado com sucesso!');
    }

    if ($acao === 'alterar' && $id > 0) {
        if ($senha !== '') {
            $stmt = $pdo->prepare(
                "UPDATE usuarios SET codigo = :codigo, nome = :nome, email = :email, celular = :celular,
                        senha = :senha, foto = :foto, cargo = :cargo, ativo = :ativo
                  WHERE id = :id"
            );
            $stmt->execute([
                ':codigo'  => $codigo,
                ':nome'    => $nome,
                ':email'   => $email,
                ':celular' => $celular,
                ':senha'   => password_hash($senha, PASSWORD_DEFAULT),
                ':foto'    => $foto,
                ':cargo'   => $cargo,
                ':ativo'   => $ativo,
                ':id'      => $id,
            ]);
        } else {
            $stmt = $pdo->prepare(
                "UPDATE usuarios SET codigo = :codigo, nome = :nome, email = :email, celular = :celular,
                        foto = :foto, cargo = :cargo, ativo = :ativo
                  WHERE id = :id"
            );
            $stmt->execute([
                ':codigo'  => $codigo,
                ':nome'    => $nome,
                ':email'   => $email,
                ':celular' => $celular,
                ':foto'    => $foto,
                ':cargo'   => $cargo,
                ':ativo'   => $ativo,
                ':id'      => $id,
            ]);
        }
        responder(true, 'Usuário alterado com sucesso!');
    }

    responder(false, 'Requisição inválida: ação ou identificador ausente.');
} catch (Throwable $ex) {
    error_log('PRISMA salvar_usuario: ' . $ex->getMessage());
    responder(false, 'Erro ao gravar no banco de dados: ' . $ex->getMessage());
}