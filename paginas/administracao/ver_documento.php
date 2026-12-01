<?php
/**
 * PRISMA - Visualização de documento do aluno
 * Caminho: /prisma/paginas/administracao/ver_documento.php
 * Uso: ver_documento.php?secao=documentos&id=5
 *
 * O caminho do arquivo nunca é exibido ao usuário. O arquivo é entregue pelo servidor
 * somente se existir e estiver dentro de uma pasta de uploads permitida.
 * A resolução do caminho fica em alunos_resolver_arquivo() (alunos_dados.php, mesma pasta).
 */

// Nenhuma saída indesejada pode ir para o arquivo entregue ao navegador
ob_start();
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Responde com erro em texto simples e encerra.
 * O tipo de retorno "never" informa que a função sempre encerra a execução.
 */
function documento_erro(int $codigo, string $mensagem): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($codigo);
    header('Content-Type: text/plain; charset=utf-8');
    echo $mensagem;
    exit();
}

if (empty($_SESSION['usuario_id'])) {
    documento_erro(403, 'Sessão expirada. Entre novamente no sistema.');
}

// Conexão: /prisma/includes/conexao.php (a partir de /prisma/paginas/administracao)
if (file_exists(__DIR__ . '/../../includes/conexao.php')) {
    require_once __DIR__ . '/../../includes/conexao.php';
}

if (!isset($pdo)) {
    documento_erro(500, 'Erro de conexão com o banco de dados.');
}

if (!file_exists(__DIR__ . '/alunos_dados.php')) {
    documento_erro(500, 'Arquivo de dados do aluno não encontrado (paginas/administracao/alunos_dados.php).');
}

require_once __DIR__ . '/alunos_dados.php';

$secoes = alunos_secoes();
$secao  = (string) ($_GET['secao'] ?? 'documentos');
$id     = (int) ($_GET['id'] ?? 0);

if (!isset($secoes[$secao]) || empty($secoes[$secao]['arquivo']) || $id <= 0) {
    documento_erro(404, 'Documento não encontrado.');
}

$cfg = $secoes[$secao];

try {
    $tabela = alunos_resolver_tabela($pdo, $cfg['tabelas']);
    if ($tabela === null) {
        documento_erro(404, 'Tabela de documentos não encontrada.');
    }

    $colunas    = alunos_mapa_colunas($pdo, $tabela);
    $colId      = alunos_primeira_coluna($colunas, ['id']);
    $colArquivo = alunos_primeira_coluna($colunas, $cfg['arquivo']);

    if ($colId === null || $colArquivo === null) {
        documento_erro(404, 'Estrutura de documentos não encontrada.');
    }

    $stmt = $pdo->prepare(
        'SELECT ' . alunos_crase($colArquivo) . ' AS arquivo'
        . ' FROM ' . alunos_crase($tabela)
        . ' WHERE ' . alunos_crase($colId) . ' = :id'
        . ' LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $caminho = trim((string) $stmt->fetchColumn());
} catch (Throwable $e) {
    error_log('PRISMA ver_documento: ' . $e->getMessage());
    documento_erro(500, 'Não foi possível localizar o documento.');
}

if ($caminho === '') {
    documento_erro(404, 'Arquivo não informado para este documento.');
}

$arquivoReal = alunos_resolver_arquivo($caminho);

if ($arquivoReal === null) {
    error_log('PRISMA ver_documento: arquivo não encontrado ou fora das pastas permitidas (id ' . $id . ')');
    documento_erro(404, 'Arquivo não encontrado no servidor.');
}

$mime = 'application/octet-stream';
if (function_exists('finfo_open')) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo !== false) {
        $tipo = finfo_file($finfo, $arquivoReal);
        finfo_close($finfo);
        if (is_string($tipo) && $tipo !== '') {
            $mime = $tipo;
        }
    }
}

// Descarta qualquer saída anterior (avisos dos includes) antes do arquivo
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($arquivoReal));
header('Content-Disposition: inline; filename="' . rawurlencode(basename($arquivoReal)) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, must-revalidate');

readfile($arquivoReal);
exit();