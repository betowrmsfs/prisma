<?php
/**
 * PRISMA - Dados de um aluno por seção (retorna JSON)
 * Caminho: /prisma/paginas/administracao/dados_aluno.php
 * Uso: dados_aluno.php?secao=filiacao&id=76
 * Regras de tabelas e apresentação: alunos_dados.php (mesma pasta)
 */

// Qualquer saída indesejada fica no buffer e não quebra o JSON
ob_start();
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Em caso de erro fatal do PHP (ex.: erro de sintaxe em um include), responde com JSON
// informando o arquivo e a linha, em vez de uma resposta HTTP 500 vazia.
register_shutdown_function(function () {
    $erro = error_get_last();
    $fatais = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];

    if ($erro === null || !in_array($erro['type'], $fatais, true)) {
        return;
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    error_log('PRISMA dados_aluno FATAL: ' . $erro['message'] . ' em ' . $erro['file'] . ':' . $erro['line']);
    echo json_encode([
        'sucesso'  => false,
        'mensagem' => 'Erro interno ao carregar os dados desta seção.',
        'detalhe'  => $erro['message'] . ' (' . basename($erro['file']) . ', linha ' . $erro['line'] . ')',
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
});

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** Envia a resposta JSON e encerra */
function dados_aluno_responder(array $dados): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(
        $dados,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
    );
    exit();
}

if (empty($_SESSION['usuario_id'])) {
    dados_aluno_responder(['sucesso' => false, 'mensagem' => 'Sessão expirada. Entre novamente no sistema.']);
}

// Conexão: /prisma/includes/conexao.php (a partir de /prisma/paginas/administracao)
if (file_exists(__DIR__ . '/../../includes/conexao.php')) {
    require_once __DIR__ . '/../../includes/conexao.php';
}

if (!isset($pdo)) {
    dados_aluno_responder(['sucesso' => false, 'mensagem' => 'Erro de conexão com o banco de dados.']);
}

// Biblioteca de dados: mesma pasta deste arquivo
if (!file_exists(__DIR__ . '/alunos_dados.php')) {
    dados_aluno_responder([
        'sucesso'  => false,
        'mensagem' => 'Arquivo de dados do aluno não encontrado.',
        'detalhe'  => 'paginas/administracao/alunos_dados.php',
    ]);
}

require_once __DIR__ . '/alunos_dados.php';

$secoes = alunos_secoes();
$secao  = (string) ($_GET['secao'] ?? '');
$id     = (int) ($_GET['id'] ?? 0);

if (!isset($secoes[$secao]) || $id <= 0) {
    dados_aluno_responder(['sucesso' => false, 'mensagem' => 'Seção ou aluno inválido.']);
}

try {
    $dados = alunos_carregar_secao($pdo, $secao, $id);

    dados_aluno_responder([
        'sucesso'   => true,
        'titulo'    => $secoes[$secao]['titulo'],
        'registros' => $dados['registros'],
    ]);
} catch (RuntimeException $e) {
    dados_aluno_responder(['sucesso' => false, 'mensagem' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('PRISMA dados_aluno [' . $secao . ']: ' . $e->getMessage());
    dados_aluno_responder([
        'sucesso'  => false,
        'mensagem' => 'Não foi possível carregar os dados desta seção.',
        'detalhe'  => $e->getMessage(),
    ]);
}