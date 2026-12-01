<?php
/**
 * PRISMA - Salvar / Alterar Documentos de Alunos
 * Local: /prisma/administracao/salvar_documentos.php
 * Tabela: documentos (id, alunoId, tipo, localizacao)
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

function responderDoc(bool $sucesso, string $mensagem, array $extra = []): void
{
    global $flags_json;
    echo json_encode(array_merge([
        'sucesso'  => $sucesso,
        'mensagem' => $mensagem,
    ], $extra), $flags_json);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderDoc(false, 'Método de requisição inválido.');
}

if (!isset($pdo)) {
    $caminhosConexao = [
        __DIR__ . '/../includes/conexao.php',
        __DIR__ . '/../../includes/conexao.php',
        __DIR__ . '/conexao.php',
    ];
    foreach ($caminhosConexao as $arqConexao) {
        if (is_file($arqConexao)) {
            require_once $arqConexao;
            break;
        }
    }
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    responderDoc(false, 'Não foi possível conectar ao banco de dados.');
}

$acao       = trim((string) ($_POST['acao'] ?? 'inserir'));
$id         = isset($_POST['id']) && $_POST['id'] !== '' ? (int) $_POST['id'] : 0;
$alunoId    = isset($_POST['alunoId']) && $_POST['alunoId'] !== '' ? (int) $_POST['alunoId'] : 0;
$tipo       = trim((string) ($_POST['tipo'] ?? ''));

$tiposPermitidos = [
    'Avaliação Médica',
    'Carteira de Vacinação',
    'Certidão de Nascimento',
    'CPF',
    'Declarações',
    'Histórico Escolar',
    'RG',
    'Título de Eleitor',
];

if (!in_array($acao, ['inserir', 'alterar'], true)) {
    responderDoc(false, 'Operação inválida.');
}

if ($tipo === '' || !in_array($tipo, $tiposPermitidos, true)) {
    responderDoc(false, 'Selecione um tipo de documento válido.');
}

$extensoesPermitidas = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
$tamanhoMaximoBytes = 10 * 1024 * 1024; // 10 MB

$raizWeb = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
if ($raizWeb === '') {
    $raizWeb = realpath(__DIR__ . '/../..') ?: (__DIR__ . '/../..');
    $raizWeb = rtrim(str_replace('\\', '/', $raizWeb), '/');
}

function slugArquivo(string $texto): string
{
    $limpo = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);
    if ($limpo === false || $limpo === '') {
        $limpo = $texto;
    }
    $limpo = preg_replace('/[^A-Za-z0-9_-]+/', '_', $limpo);
    $limpo = trim((string) $limpo, '_');
    return $limpo !== '' ? strtolower($limpo) : 'documento';
}

function salvarUploadDocumento(array $arquivo, string $raizWeb, string $codigoAluno, string $tipoDoc, array $extensoesPermitidas, int $tamanhoMaximoBytes): array
{
    if (!isset($arquivo['error']) || $arquivo['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'mensagem' => 'Nenhum arquivo foi enviado.'];
    }

    if ($arquivo['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'mensagem' => 'Falha ao receber o arquivo (código ' . (int) $arquivo['error'] . ').'];
    }

    if (!is_uploaded_file($arquivo['tmp_name'])) {
        return ['ok' => false, 'mensagem' => 'Arquivo de upload inválido.'];
    }

    $tamanho = (int) ($arquivo['size'] ?? 0);
    if ($tamanho <= 0 || $tamanho > $tamanhoMaximoBytes) {
        return ['ok' => false, 'mensagem' => 'O arquivo deve ter tamanho maior que 0 e no máximo 10 MB.'];
    }

    $nomeOriginal = (string) ($arquivo['name'] ?? '');
    $ext = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));
    if (!in_array($ext, $extensoesPermitidas, true)) {
        return ['ok' => false, 'mensagem' => 'Formato não permitido. Envie PDF, JPG, JPEG, PNG ou WEBP.'];
    }

    $pastaRelativa = '/prisma/uploads/documentos';
    $pastaFisica  = $raizWeb . $pastaRelativa;

    if (!is_dir($pastaFisica) && !@mkdir($pastaFisica, 0775, true) && !is_dir($pastaFisica)) {
        return ['ok' => false, 'mensagem' => 'Não foi possível criar a pasta de destino dos documentos.'];
    }

    $prefixoAluno = slugArquivo($codigoAluno !== '' ? $codigoAluno : 'aluno');
    $prefixoTipo  = slugArquivo($tipoDoc);
    $nomeFinal    = $prefixoAluno . '_' . $prefixoTipo . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destinoFisico = $pastaFisica . '/' . $nomeFinal;

    if (!@move_uploaded_file($arquivo['tmp_name'], $destinoFisico)) {
        return ['ok' => false, 'mensagem' => 'Não foi possível salvar o arquivo no servidor.'];
    }

    return [
        'ok'          => true,
        'localizacao' => $pastaRelativa . '/' . $nomeFinal,
        'fisico'      => $destinoFisico,
    ];
}

function removerArquivoAntigo(?string $localizacao, string $raizWeb): void
{
    if (!$localizacao) {
        return;
    }
    $limpa = str_replace('\\', '/', $localizacao);
    if (strpos($limpa, '/prisma/uploads/documentos/') !== 0) {
        return;
    }
    $fisico = $raizWeb . $limpa;
    if (is_file($fisico)) {
        @unlink($fisico);
    }
}

try {
    if ($acao === 'inserir') {
        if ($alunoId <= 0) {
            responderDoc(false, 'Selecione o aluno antes de cadastrar o documento.');
        }

        $stmtAluno = $pdo->prepare("SELECT id, codigo, nome FROM alunos WHERE id = :id LIMIT 1");
        $stmtAluno->execute([':id' => $alunoId]);
        $aluno = $stmtAluno->fetch(PDO::FETCH_ASSOC);

        if (!$aluno) {
            responderDoc(false, 'Aluno selecionado não encontrado.');
        }

        if (!isset($_FILES['arquivo']) || ($_FILES['arquivo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            responderDoc(false, 'Selecione o arquivo do documento para realizar o cadastro.');
        }

        $upload = salvarUploadDocumento(
            $_FILES['arquivo'],
            $raizWeb,
            (string) ($aluno['codigo'] ?? $alunoId),
            $tipo,
            $extensoesPermitidas,
            $tamanhoMaximoBytes
        );

        if (!$upload['ok']) {
            responderDoc(false, $upload['mensagem']);
        }

        $stmtInsert = $pdo->prepare(
            "INSERT INTO documentos (alunoId, tipo, localizacao) VALUES (:alunoId, :tipo, :localizacao)"
        );
        $stmtInsert->execute([
            ':alunoId'     => $alunoId,
            ':tipo'        => $tipo,
            ':localizacao' => $upload['localizacao'],
        ]);

        responderDoc(true, 'Documento cadastrado com sucesso!', [
            'id'          => (int) $pdo->lastInsertId(),
            'localizacao' => $upload['localizacao'],
        ]);
    }

    // acao === 'alterar'
    if ($id <= 0) {
        responderDoc(false, 'Documento inválido para alteração.');
    }

    $stmtAtual = $pdo->prepare(
        "SELECT d.id, d.alunoId, d.tipo, d.localizacao, a.codigo
           FROM documentos d
           LEFT JOIN alunos a ON a.id = d.alunoId
          WHERE d.id = :id
          LIMIT 1"
    );
    $stmtAtual->execute([':id' => $id]);
    $atual = $stmtAtual->fetch(PDO::FETCH_ASSOC);

    if (!$atual) {
        responderDoc(false, 'Registro de documento não encontrado.');
    }

    $novaLocalizacao = (string) ($atual['localizacao'] ?? '');
    $novoArquivoEnviado = isset($_FILES['arquivo']) && ($_FILES['arquivo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $arquivoNovoSalvo = null;

    if ($novoArquivoEnviado) {
        $upload = salvarUploadDocumento(
            $_FILES['arquivo'],
            $raizWeb,
            (string) ($atual['codigo'] ?? $atual['alunoId']),
            $tipo,
            $extensoesPermitidas,
            $tamanhoMaximoBytes
        );

        if (!$upload['ok']) {
            responderDoc(false, $upload['mensagem']);
        }

        $novaLocalizacao = $upload['localizacao'];
        $arquivoNovoSalvo = $upload['fisico'];
    }

    $stmtUpdate = $pdo->prepare(
        "UPDATE documentos
            SET tipo = :tipo,
                localizacao = :localizacao
          WHERE id = :id"
    );
    $stmtUpdate->execute([
        ':tipo'        => $tipo,
        ':localizacao' => $novaLocalizacao,
        ':id'          => $id,
    ]);

    if ($novoArquivoEnviado && !empty($atual['localizacao']) && $atual['localizacao'] !== $novaLocalizacao) {
        removerArquivoAntigo((string) $atual['localizacao'], $raizWeb);
    }

    responderDoc(true, 'Documento alterado com sucesso!', [
        'id'          => $id,
        'localizacao' => $novaLocalizacao,
    ]);
} catch (Throwable $e) {
    if (!empty($arquivoNovoSalvo) && is_file($arquivoNovoSalvo)) {
        @unlink($arquivoNovoSalvo);
    }
    responderDoc(false, 'Erro ao salvar documento: ' . $e->getMessage());
}