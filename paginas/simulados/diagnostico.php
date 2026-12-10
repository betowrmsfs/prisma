<?php
/* Diagnóstico temporário do notaManual. Não grava nada. APAGUE após o uso. */
$diagPdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
$linhas = [
    'PHP: ' . PHP_VERSION,
    'Script chamado: ' . ($_SERVER['SCRIPT_NAME'] ?? '?'),
    'Conexão $pdo: ' . ($diagPdo instanceof PDO ? 'OK' : 'NÃO DISPONÍVEL'),
];

$raiz = dirname(__DIR__, 2);
foreach (['paginas/simulados/notaManual.php', 'scripts/notaManual.js', 'estilos/notaManual.css', 'estilos/alunos.css'] as $arq) {
    $linhas[] = $arq . ': ' . (is_file($raiz . '/' . $arq) ? 'existe' : 'NÃO ENCONTRADO');
}

if ($diagPdo instanceof PDO) {
    foreach (['respostas', 'alunos', 'concursos'] as $tabela) {
        try {
            $st = $diagPdo->query("SHOW COLUMNS FROM `{$tabela}`");
            if (!$st) {
                $linhas[] = "{$tabela}: ERRO " . implode(' ', $diagPdo->errorInfo());
                continue;
            }
            $cols = $st->fetchAll(PDO::FETCH_COLUMN);
            $outras = array_filter($cols, function ($c) {
                return !preg_match('/^Q\d+$/i', $c);
            });
            $total = $diagPdo->query("SELECT COUNT(*) FROM `{$tabela}`");
            $linhas[] = "{$tabela}: " . ($total ? $total->fetchColumn() : '?') . ' registros; colunas: '
                . implode(', ', $outras) . ' (+' . (count($cols) - count($outras)) . ' colunas Q)';
        } catch (Throwable $erro) {
            $linhas[] = "{$tabela}: ERRO " . $erro->getMessage();
        }
    }
}

echo '<pre>' . htmlspecialchars(implode("\n", $linhas), ENT_QUOTES, 'UTF-8') . '</pre>';