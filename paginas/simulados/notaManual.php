<?php
/**
 * PRISMA - Lançamento Manual de Respostas / Notas Individuais (Q1..Q100)
 * Caminho: /prisma/paginas/simulados/notaManual.php (blank.php?pagina=simulados/notaManual)
 * Estilos: /prisma/estilos/notaManual.css
 * Scripts: /prisma/scripts/notaManual.js
 * Database: prisma
 */

if (!isset($pdo)) {
    $raizPrisma = dirname(__DIR__, 2); // /prisma
    $arquivoConexao = $raizPrisma . '/includes/conexao.php';
    if (is_file($arquivoConexao)) {
        require_once $arquivoConexao;
    }
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados (<code>$pdo</code> não disponível).</p></div>';
    return;
}

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    try {
        $pdo->exec("USE `prisma`");
    } catch (Throwable $ignore) {
        // Caso a conexão já esteja restrita ao database prisma
    }
} catch (Throwable $erro) {
    error_log('notaManual: falha ao configurar PDO: ' . $erro->getMessage());
    echo '<div class="card"><p class="muted">Não foi possível inicializar a conexão com o banco de dados prisma.</p></div>';
    return;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('e')) {
    function e($valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetNotaManual')) {
    function assetNotaManual(string $caminhoRelativo): string
    {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

function nmTabelaExiste(PDO $pdo, string $tabela): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabela)) {
        return false;
    }
    try {
        $stmt = $pdo->prepare("SHOW TABLES FROM `prisma` LIKE :t");
        $stmt->execute([':t' => $tabela]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $erro) {
        error_log('notaManual - verificar tabela ' . $tabela . ': ' . $erro->getMessage());
        return false;
    }
}

/* Colunas da tabela: [nome em minúsculas => definição]. Vazio se a tabela não existir. */
function nmColunas(PDO $pdo, string $tabela): array
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabela)) {
        throw new InvalidArgumentException('Nome de tabela inválido.');
    }

    try {
        $mapa = [];
        foreach ($pdo->query("SHOW COLUMNS FROM `prisma`.`{$tabela}`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $mapa[strtolower($c['Field'])] = $c;
        }
        return $mapa;
    } catch (PDOException $erro) {
        error_log('notaManual - estrutura da tabela ' . $tabela . ': ' . $erro->getMessage());
        return [];
    }
}

function nmLike(string $termo): string
{
    return '%' . addcslashes($termo, '%_\\') . '%';
}

function nmDistintos(PDO $pdo, string $tabela, ?string $coluna): array
{
    if (!$coluna || !nmTabelaExiste($pdo, $tabela)) {
        return [];
    }
    $cols = nmColunas($pdo, $tabela);
    if (!isset($cols[strtolower($coluna)])) {
        return [];
    }
    $colReal = $cols[strtolower($coluna)]['Field'];
    return $pdo->query(
        "SELECT DISTINCT `{$colReal}` FROM `prisma`.`{$tabela}`
          WHERE `{$colReal}` IS NOT NULL AND `{$colReal}` <> '' ORDER BY `{$colReal}`"
    )->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Carrega períodos da tabela `prisma.periodos` (id, descricao), com fallback para `prisma.concursos.periodo`.
 */
function nmPeriodos(PDO $pdo): array
{
    $itens = [];
    if (nmTabelaExiste($pdo, 'periodos')) {
        $cols = nmColunas($pdo, 'periodos');
        if (isset($cols['id'])) {
            $idCol = $cols['id']['Field'];
            $descCol = $cols['descricao']['Field'] ?? null;
            $sql = $descCol
                ? "SELECT `{$idCol}` AS id, `{$descCol}` AS descricao FROM `prisma`.`periodos` ORDER BY `{$descCol}`, `{$idCol}`"
                : "SELECT `{$idCol}` AS id, CONCAT('Período #', `{$idCol}`) AS descricao FROM `prisma`.`periodos` ORDER BY `{$idCol}`";
            foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $desc = trim((string) ($row['descricao'] ?? ''));
                $itens[] = [
                    'id'    => (string) $row['id'],
                    'label' => $desc !== '' ? $desc : ('Período #' . $row['id']),
                ];
            }
            if ($itens) {
                return $itens;
            }
        }
    }

    foreach (nmDistintos($pdo, 'concursos', 'periodo') as $p) {
        $itens[] = ['id' => (string) $p, 'label' => 'Período ' . $p];
    }
    return $itens;
}

/**
 * Carrega células da tabela `prisma.celulas` (se existir) ou de `prisma.concursos.celula` / `prisma.series.celula`.
 */
function nmCelulas(PDO $pdo): array
{
    $itens = [];
    if (nmTabelaExiste($pdo, 'celulas')) {
        $cols = nmColunas($pdo, 'celulas');
        if (isset($cols['id'])) {
            $idCol = $cols['id']['Field'];
            $labelExpr = "`{$idCol}`";
            foreach (['descricao', 'nome', 'celula'] as $cand) {
                if (isset($cols[$cand])) {
                    $labelExpr = "`{$cols[$cand]['Field']}`";
                    break;
                }
            }
            foreach ($pdo->query("SELECT `{$idCol}` AS id, {$labelExpr} AS rotulo FROM `prisma`.`celulas` ORDER BY rotulo, `{$idCol}`")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $rot = trim((string) ($row['rotulo'] ?? ''));
                $itens[] = [
                    'id'    => (string) $row['id'],
                    'label' => $rot !== '' ? $rot : ('Célula #' . $row['id']),
                ];
            }
            if ($itens) {
                return $itens;
            }
        }
    }

    $valores = [];
    foreach (nmDistintos($pdo, 'concursos', 'celula') as $c) {
        $valores[(string) $c] = (string) $c;
    }
    foreach (nmDistintos($pdo, 'series', 'celula') as $c) {
        $valores[(string) $c] = (string) $c;
    }
    ksort($valores, SORT_NATURAL);
    foreach ($valores as $v) {
        $itens[] = ['id' => $v, 'label' => 'Célula ' . $v];
    }
    return $itens;
}

/**
 * Extrai apenas o número da série (ex.: "1ª Série" -> "1", "2º Ano" -> "2", "3" -> "3").
 */
function nmExtrairNumeroSerie(string $texto): string
{
    $t = trim($texto);
    if ($t === '') {
        return '';
    }
    if (preg_match('/^\s*(\d+)/u', $t, $m)) {
        return (string) (int) $m[1];
    }
    if (preg_match('/(\d+)/u', $t, $m)) {
        return (string) (int) $m[1];
    }
    return '';
}

/**
 * Busca séries de `prisma.series` filtradas por `celula` (opcionalmente).
 * Retorna itens com `value` (número da série), `label` (descrição/número) e `id`.
 */
function nmSeriesPorCelula(PDO $pdo, string $celulaId = ''): array
{
    $itens = [];
    $celulaTrim = trim($celulaId);

    if (nmTabelaExiste($pdo, 'series')) {
        $cols = nmColunas($pdo, 'series');
        if (isset($cols['id'], $cols['descricao'])) {
            $idCol     = $cols['id']['Field'];
            $descCol   = $cols['descricao']['Field'];
            $celulaCol = $cols['celula']['Field'] ?? null;

            $sql = "SELECT `{$idCol}` AS id, `{$descCol}` AS descricao FROM `prisma`.`series`";
            $params = [];

            if ($celulaTrim !== '' && $celulaCol) {
                $sql .= " WHERE `{$celulaCol}` = :celula";
                $params[':celula'] = $celulaTrim;
            }
            $sql .= " ORDER BY `{$descCol}` ASC, `{$idCol}` ASC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $vistos = [];
            foreach ($rows as $row) {
                $desc = trim((string) ($row['descricao'] ?? ''));
                $num  = nmExtrairNumeroSerie($desc);
                if ($num === '') {
                    $num = nmExtrairNumeroSerie((string) ($row['id'] ?? ''));
                }
                $val = $num !== '' ? $num : (string) $row['id'];
                if ($val === '' || isset($vistos[$val])) {
                    continue;
                }
                $vistos[$val] = true;
                $itens[] = [
                    'id'    => (string) $row['id'],
                    'value' => $val,
                    'label' => $desc !== '' ? $desc : $val,
                ];
            }
            return $itens;
        }
    }

    if ($celulaTrim === '') {
        foreach (nmDistintos($pdo, 'respostas', 'SERIE') as $s) {
            $num = nmExtrairNumeroSerie((string) $s);
            if ($num !== '') {
                $itens[] = ['id' => $num, 'value' => $num, 'label' => $num];
            }
        }
    }

    return $itens;
}

/**
 * Busca provas de `prisma.concursos` filtradas por `periodo` e `celula`.
 */
function nmProvasPorPeriodoECelula(PDO $pdo, string $periodoId = '', string $celulaId = ''): array
{
    $periodoTrim = trim($periodoId);
    $celulaTrim  = trim($celulaId);

    if ($periodoTrim === '' || $celulaTrim === '') {
        return [];
    }

    if (nmTabelaExiste($pdo, 'concursos')) {
        $cols = nmColunas($pdo, 'concursos');
        if (isset($cols['id'])) {
            $idCol     = $cols['id']['Field'];
            $descCol   = $cols['descricao']['Field'] ?? null;
            $anoCol    = $cols['ano']['Field'] ?? null;
            $perCol    = $cols['periodo']['Field'] ?? null;
            $celulaCol = $cols['celula']['Field'] ?? null;

            $selectParts = ["`{$idCol}` AS id"];
            $selectParts[] = $descCol ? "`{$descCol}` AS descricao" : "'' AS descricao";
            $selectParts[] = $anoCol ? "`{$anoCol}` AS ano" : "'' AS ano";

            $sql = "SELECT " . implode(', ', $selectParts) . " FROM `prisma`.`concursos` WHERE 1=1";
            $params = [];

            if ($perCol) {
                $sql .= " AND `{$perCol}` = :periodo";
                $params[':periodo'] = $periodoTrim;
            }
            if ($celulaCol) {
                $sql .= " AND `{$celulaCol}` = :celula";
                $params[':celula'] = $celulaTrim;
            }

            $sql .= $descCol ? " ORDER BY `{$descCol}` ASC, `{$idCol}` DESC" : " ORDER BY `{$idCol}` DESC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $lista = [];
            foreach ($rows as $r) {
                $desc = trim((string) ($r['descricao'] ?? ''));
                $ano  = trim((string) ($r['ano'] ?? ''));
                $nome = $desc !== '' ? $desc : ('Prova #' . $r['id']);
                if ($ano !== '') {
                    $nome .= ' (' . $ano . ')';
                }
                $lista[] = [
                    'id'   => (string) $r['id'],
                    'nome' => $nome,
                ];
            }
            return $lista;
        }
    }

    return [];
}

$opcoesGabarito = [
    '1' => 'Caderno 1 / Amarelo',
    '2' => 'Caderno 2 / Azul - Verde',
    '3' => 'Caderno 3 / Rosa',
];

$opcoesLingua = [
    '1' => '1 - Inglês',
    '2' => '2 - Espanhol',
    '3' => '3 - Sem língua',
];

function nmLabelGabarito($valor): string
{
    global $opcoesGabarito;
    $v = trim((string) $valor);
    return $opcoesGabarito[$v] ?? ($v !== '' ? $v : 'SEM COR');
}

function nmLabelLingua($valor): string
{
    global $opcoesLingua;
    $v = trim((string) $valor);
    return $opcoesLingua[$v] ?? ($v !== '' ? $v : '-');
}

$colsRespostas = nmColunas($pdo, 'respostas');
if (!$colsRespostas) {
    echo '<div class="card"><p class="muted">A tabela <strong>prisma.respostas</strong> não foi encontrada ou não está acessível no banco conectado.</p></div>';
    return;
}

$camposObrigatoriosRespostas = ['id', 'ra', 'prova', 'serie', 'cor', 'lingua'];
for ($i = 1; $i <= 100; $i++) {
    $camposObrigatoriosRespostas[] = 'q' . $i;
}
$camposAusentes = array_values(array_filter(
    $camposObrigatoriosRespostas,
    function ($campo) use ($colsRespostas) {
        return !isset($colsRespostas[strtolower($campo)]);
    }
));
if ($camposAusentes) {
    error_log('notaManual: colunas ausentes em respostas: ' . implode(', ', $camposAusentes));
    echo '<div class="card"><p class="muted">A tabela <strong>prisma.respostas</strong> não possui todas as colunas esperadas. Colunas ausentes: '
        . e(implode(', ', $camposAusentes)) . '.</p></div>';
    return;
}

$temTabelaAlunos = nmTabelaExiste($pdo, 'alunos');
$colsAlunos      = $temTabelaAlunos ? nmColunas($pdo, 'alunos') : [];
$colCodigoAluno  = $colsAlunos['codigo']['Field'] ?? ($colsAlunos['ra']['Field'] ?? null);
$colNomeAluno    = $colsAlunos['nome']['Field'] ?? null;
$temAlunos       = !empty($colCodigoAluno) && !empty($colNomeAluno);

/* ==========================================================================
   AJAX: SÉRIES POR CÉLULA, PROVAS POR PERÍODO + CÉLULA E BUSCAR ALUNO
   ========================================================================== */
$acaoAjax = (string) ($_GET['acao_ajax'] ?? '');

if ($acaoAjax === 'series') {
    if (ob_get_level() > 0) {
        ob_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $celulaAjax = trim((string) ($_GET['celula'] ?? ''));
    try {
        $series = $celulaAjax !== '' ? nmSeriesPorCelula($pdo, $celulaAjax) : [];
        echo json_encode(['sucesso' => true, 'series' => $series], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $erro) {
        error_log('notaManual ajax series: ' . $erro->getMessage());
        echo json_encode(['sucesso' => false, 'mensagem' => 'Falha ao consultar séries.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if ($acaoAjax === 'provas') {
    if (ob_get_level() > 0) {
        ob_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $periodoAjax = trim((string) ($_GET['periodo'] ?? ''));
    $celulaAjax  = trim((string) ($_GET['celula'] ?? ''));
    try {
        $provas = ($periodoAjax !== '' && $celulaAjax !== '')
            ? nmProvasPorPeriodoECelula($pdo, $periodoAjax, $celulaAjax)
            : [];
        echo json_encode(['sucesso' => true, 'provas' => $provas], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $erro) {
        error_log('notaManual ajax provas: ' . $erro->getMessage());
        echo json_encode(['sucesso' => false, 'mensagem' => 'Falha ao consultar provas.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if ($acaoAjax === 'buscar_aluno') {
    if (ob_get_level() > 0) {
        ob_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $q = trim((string) ($_GET['q'] ?? ''));
    try {
        if (!$temAlunos) {
            throw new RuntimeException('Tabela prisma.alunos (colunas codigo e nome) não encontrada.');
        }
        $alunos = [];
        if ($q !== '') {
            $stmt = $pdo->prepare(
                "SELECT `{$colCodigoAluno}` AS codigo,
                        `{$colNomeAluno}` AS nome,
                        '' AS serie,
                        '' AS periodo,
                        '' AS celula
                   FROM `prisma`.`alunos`
                  WHERE `{$colCodigoAluno}` = :exato
                     OR `{$colCodigoAluno}` LIKE :parteCod
                     OR `{$colNomeAluno}` LIKE :parteNome
                  ORDER BY `{$colNomeAluno}` ASC
                  LIMIT 25"
            );
            $like = nmLike($q);
            $stmt->execute([
                ':exato'     => $q,
                ':parteCod'  => $like,
                ':parteNome' => $like,
            ]);
            $alunos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        echo json_encode(['sucesso' => true, 'alunos' => $alunos], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $erro) {
        error_log('notaManual buscar_aluno: ' . $erro->getMessage());
        echo json_encode(['sucesso' => false, 'mensagem' => 'Falha ao consultar alunos.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* ==========================================================================
   INSERIR / ALTERAR / EXCLUIR (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_resposta'])) {
    $acao = trim((string) $_POST['acao_resposta']);
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            $stmt = $pdo->prepare("DELETE FROM `prisma`.`respostas` WHERE `ID` = :id");
            $stmt->execute([':id' => $id]);
            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('Registro de resposta não encontrado.');
            }
            $tituloMsg = 'Excluído!';
            $textoMsg  = 'Registro de respostas excluído com sucesso!';
        } else {
            $ra    = trim((string) ($_POST['RA'] ?? ''));
            $prova = (int) ($_POST['prova'] ?? 0);

            if ($ra === '' || mb_strlen($ra, 'UTF-8') > 20) {
                throw new RuntimeException('Informe o código/RA do aluno (até 20 caracteres).');
            }
            if ($prova <= 0) {
                throw new RuntimeException('Selecione uma prova válida.');
            }

            $corVal = trim((string) ($_POST['COR'] ?? ''));
            if ($corVal !== '' && !isset($opcoesGabarito[$corVal])) {
                throw new RuntimeException('Selecione um gabarito válido (1, 2 ou 3).');
            }

            $linguaVal = trim((string) ($_POST['LINGUA'] ?? ''));
            if ($linguaVal !== '' && !isset($opcoesLingua[$linguaVal])) {
                throw new RuntimeException('Selecione uma língua válida (1, 2 ou 3).');
            }

            $serieRaw = trim((string) ($_POST['SERIE'] ?? ''));
            $serieVal = $serieRaw !== '' ? nmExtrairNumeroSerie($serieRaw) : '';
            if ($serieRaw !== '' && $serieVal === '') {
                throw new RuntimeException('Selecione uma série válida (1, 2, 3, ...).');
            }

            $dados = [
                'RA'     => $ra,
                'prova'  => $prova,
                'SERIE'  => $serieVal,
                'COR'    => $corVal,
                'LINGUA' => $linguaVal,
            ];

            for ($q = 1; $q <= 100; $q++) {
                $val = trim((string) ($_POST['Q' . $q] ?? '0'));
                if ($val !== '0' && $val !== '1') {
                    throw new RuntimeException("Valor inválido em Q{$q}: apenas 0 ou 1 são permitidos.");
                }
                $dados['Q' . $q] = $val;
            }

            $colsResp = nmColunas($pdo, 'respostas');
            $colunas = $marcadores = $sets = $params = [];
            foreach ($dados as $coluna => $valor) {
                if ($valor === '' && ($colsResp[strtolower($coluna)]['Null'] ?? 'YES') === 'YES') {
                    $valor = null;
                }
                $colunas[]    = "`{$coluna}`";
                $marcadores[] = ":{$coluna}";
                $sets[]       = "`{$coluna}` = :{$coluna}";
                $params[":{$coluna}"] = $valor;
            }

            if ($acao === 'alterar') {
                $check = $pdo->prepare("SELECT COUNT(*) FROM `prisma`.`respostas` WHERE `ID` = :id");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Registro de resposta não encontrado.');
                }
                $params[':ID'] = $id;
                $pdo->prepare("UPDATE `prisma`.`respostas` SET " . implode(', ', $sets) . " WHERE `ID` = :ID")
                    ->execute($params);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Respostas do aluno alteradas com sucesso!';
            } else {
                $pdo->prepare(
                    "INSERT INTO `prisma`.`respostas` (" . implode(', ', $colunas) . ")
                     VALUES (" . implode(', ', $marcadores) . ")"
                )->execute($params);
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Respostas do aluno inseridas com sucesso!';
            }
        }
        $_SESSION['flash_respostas'] = ['tipo' => 'toast', 'titulo' => $tituloMsg, 'texto' => $textoMsg];
    } catch (Throwable $erro) {
        error_log('notaManual gravar: ' . $erro->getMessage());
        $_SESSION['flash_respostas'] = ['tipo' => 'erro', 'titulo' => 'Erro!', 'texto' => $erro->getMessage()];
    }

    $query = array_merge(['pagina' => 'simulados/notaManual'], $_GET);
    echo '<script>window.location.replace(' . json_encode('blank.php?' . http_build_query($query), JSON_HEX_TAG) . ');</script>';
    return;
}

/* ==========================================================================
   PESQUISA, FILTROS E PAGINAÇÃO (4 CARDS POR LINHA, 3 LINHAS = 12 CARDS)
   ========================================================================== */
$filtro = function (string $nome): string {
    return trim((string) ($_GET[$nome] ?? ''));
};
$fBuscaAluno = $filtro('busca_aluno');
$fPeriodo    = $filtro('periodo');
$fCelula     = $filtro('celula');
$fSerie      = $filtro('serie');
$fProva      = $filtro('prova');
$fGabarito   = $filtro('gabarito');
$fLingua     = $filtro('lingua');

$where  = [];
$params = [];

if ($fBuscaAluno !== '') {
    $params[':ra_exato'] = $fBuscaAluno;
    $params[':ra_like']  = nmLike($fBuscaAluno);
    $lista = ['`RA` = :ra_exato', '`RA` LIKE :ra_like'];

    if ($temAlunos) {
        $stmt = $pdo->prepare(
            "SELECT DISTINCT `{$colCodigoAluno}` FROM `prisma`.`alunos` WHERE `{$colNomeAluno}` LIKE :nm"
        );
        $stmt->execute([':nm' => nmLike($fBuscaAluno)]);
        $marcadores = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $i => $ra) {
            $marcadores[] = ":nm{$i}";
            $params[":nm{$i}"] = (string) $ra;
        }
        if ($marcadores) {
            $lista[] = '`RA` IN (' . implode(',', $marcadores) . ')';
        }
    }
    $where[] = '(' . implode(' OR ', $lista) . ')';
}

/* Filtra período e célula pela tabela `prisma.concursos` (via coluna `prova` em `prisma.respostas`) */
$temConcursos = nmTabelaExiste($pdo, 'concursos');
$colsConcursos = $temConcursos ? nmColunas($pdo, 'concursos') : [];

if ($fPeriodo !== '' && $temConcursos && isset($colsConcursos['periodo'], $colsConcursos['id'])) {
    $colP = $colsConcursos['periodo']['Field'];
    $colCId = $colsConcursos['id']['Field'];
    $where[] = "`prova` IN (SELECT `{$colCId}` FROM `prisma`.`concursos` WHERE `{$colP}` = :f_periodo)";
    $params[':f_periodo'] = $fPeriodo;
}

if ($fCelula !== '' && $temConcursos && isset($colsConcursos['celula'], $colsConcursos['id'])) {
    $colCel = $colsConcursos['celula']['Field'];
    $colCId = $colsConcursos['id']['Field'];
    $where[] = "`prova` IN (SELECT `{$colCId}` FROM `prisma`.`concursos` WHERE `{$colCel}` = :f_celula)";
    $params[':f_celula'] = $fCelula;
}

if ($fSerie !== '') {
    $serieFiltroNum = nmExtrairNumeroSerie($fSerie);
    if ($serieFiltroNum !== '') {
        $where[] = "`SERIE` = :f_SERIE";
        $params[':f_SERIE'] = $serieFiltroNum;
    }
}

foreach (['prova' => $fProva, 'COR' => $fGabarito, 'LINGUA' => $fLingua] as $coluna => $valor) {
    if ($valor !== '') {
        $where[] = "`{$coluna}` = :f_{$coluna}";
        $params[":f_{$coluna}"] = $valor;
    }
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$colunasSelect = ['ID', 'RA', 'prova', 'SERIE', 'COR', 'LINGUA'];
for ($q = 1; $q <= 100; $q++) {
    $colunasSelect[] = 'Q' . $q;
}
$selectSql = implode(', ', array_map(function ($c) {
    return "`{$c}` AS `{$c}`";
}, $colunasSelect));

$porPagina = 12;
$stmt = $pdo->prepare("SELECT COUNT(*) FROM `prisma`.`respostas`" . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$totalPaginas = max(1, (int) ceil($total / $porPagina));
$paginaAtual  = min(max(1, (int) ($_GET['p'] ?? 1)), $totalPaginas);
$offset       = ($paginaAtual - 1) * $porPagina;

$stmt = $pdo->prepare(
    "SELECT {$selectSql} FROM `prisma`.`respostas`{$whereSql} ORDER BY `ID` DESC LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    $stmt->bindValue($chave, $valor);
}
$stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$registros = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Recupera nome do aluno pelo código/RA */
$ras = array_values(array_unique(array_filter(array_column($registros, 'RA'), 'strlen')));
if ($temAlunos && $ras) {
    $stmt = $pdo->prepare(
        "SELECT `{$colCodigoAluno}` AS codigo, `{$colNomeAluno}` AS nome
           FROM `prisma`.`alunos`
          WHERE `{$colCodigoAluno}` IN (" . implode(',', array_fill(0, count($ras), '?')) . ")"
    );
    $stmt->execute($ras);
    $porRa = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $porRa[(string) $a['codigo']] = $a;
    }
    foreach ($registros as &$r) {
        if (isset($porRa[(string) $r['RA']])) {
            $r['aluno_nome'] = $porRa[(string) $r['RA']]['nome'];
        }
    }
    unset($r);
}

/* Períodos e Células carregam junto com a página; Séries e Provas carregam conforme seleção */
$listaPeriodos     = nmPeriodos($pdo);
$listaCelulas      = nmCelulas($pdo);
$listaSeriesFiltro = $fCelula !== '' ? nmSeriesPorCelula($pdo, $fCelula) : [];
$provasFiltro      = ($fPeriodo !== '' && $fCelula !== '') ? nmProvasPorPeriodoECelula($pdo, $fPeriodo, $fCelula) : [];
$listaCores        = nmDistintos($pdo, 'respostas', 'COR');
$listaLinguas      = nmDistintos($pdo, 'respostas', 'LINGUA');

/* Mapa de prova => [periodo, celula] para pré-preencher o modal ao editar um registro */
$mapaConcursosPorId = [];
if ($temConcursos && isset($colsConcursos['id'])) {
    $cIdCol  = $colsConcursos['id']['Field'];
    $cPerCol = $colsConcursos['periodo']['Field'] ?? null;
    $cCelCol = $colsConcursos['celula']['Field'] ?? null;
    $selConc = ["`{$cIdCol}` AS id"];
    $selConc[] = $cPerCol ? "`{$cPerCol}` AS periodo" : "'' AS periodo";
    $selConc[] = $cCelCol ? "`{$cCelCol}` AS celula" : "'' AS celula";
    foreach ($pdo->query("SELECT " . implode(', ', $selConc) . " FROM `prisma`.`concursos`")->fetchAll(PDO::FETCH_ASSOC) as $cRow) {
        $mapaConcursosPorId[(string) $cRow['id']] = [
            'periodo' => (string) ($cRow['periodo'] ?? ''),
            'celula'  => (string) ($cRow['celula'] ?? ''),
        ];
    }
}

foreach ($registros as &$regItem) {
    $idProvaReg = (string) ($regItem['prova'] ?? '');
    if ($idProvaReg !== '' && isset($mapaConcursosPorId[$idProvaReg])) {
        $regItem['periodo_id'] = $mapaConcursosPorId[$idProvaReg]['periodo'];
        $regItem['celula_id']  = $mapaConcursosPorId[$idProvaReg]['celula'];
    } else {
        $regItem['periodo_id'] = '';
        $regItem['celula_id']  = '';
    }
}
unset($regItem);

$inicioItem = $total > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $porPagina, $total);

$linkPagina = function (int $p): string {
    $query = ['pagina' => 'simulados/notaManual', 'p' => $p];
    foreach (['busca_aluno', 'periodo', 'celula', 'serie', 'prova', 'gabarito', 'lingua'] as $campo) {
        $val = trim((string) ($_GET[$campo] ?? ''));
        if ($val !== '') {
            $query[$campo] = $val;
        }
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $paginaAtual - 2);
$janelaFim    = min($totalPaginas, $paginaAtual + 2);

$flash = $_SESSION['flash_respostas'] ?? null;
unset($_SESSION['flash_respostas']);

$endpointAjaxPhp = 'blank.php?pagina=simulados/notaManual';
?>
<link rel="stylesheet" href="<?= e(assetNotaManual('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetNotaManual('estilos/notaManual.css')) ?>">

<?php if ($flash): ?>
  <div id="flashRespostasData" hidden
       data-tipo="<?= e(isset($flash['tipo']) ? $flash['tipo'] : '') ?>"
       data-titulo="<?= e(isset($flash['titulo']) ? $flash['titulo'] : '') ?>"
       data-texto="<?= e(isset($flash['texto']) ? $flash['texto'] : '') ?>"></div>
<?php endif; ?>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">notaManual</span>
</nav>

<section class="card-principal">
  <div class="disc-toolbar">
    <div>
      <div class="card-title">Lançamento de Respostas / Notas Individuais</div>
      <div class="card-note">
        CRUD na tabela <code>prisma.respostas</code> (<code>RA</code>, <code>prova</code>, <code>SERIE</code>, <code>COR</code>, <code>LINGUA</code>, <code>Q1..Q100</code>)
      </div>
    </div>
    <button type="button" class="btn-primary" id="btnNovaResposta">
      <i class="ti ti-plus" aria-hidden="true"></i> Nova resposta / nota
    </button>
  </div>

  <!-- Filtros de pesquisa: período e célula carregam com a página; série pela célula; prova por período + célula -->
  <form method="get" action="blank.php" class="filtros-grid" id="formFiltrosRespostas">
    <input type="hidden" name="pagina" value="simulados/notaManual">

    <label class="campo-filtro">
      <i class="ti ti-search" aria-hidden="true"></i>
      <input type="text" name="busca_aluno" value="<?= e($fBuscaAluno) ?>" placeholder="Código/RA ou nome...">
    </label>

    <label class="campo-filtro">
      <i class="ti ti-calendar" aria-hidden="true"></i>
      <select name="periodo" id="filtroPeriodo">
        <option value="">Todos os períodos</option>
        <?php foreach ($listaPeriodos as $per): ?>
          <option value="<?= e($per['id']) ?>" <?= (string) $per['id'] === $fPeriodo ? 'selected' : '' ?>>
            <?= e($per['label']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="campo-filtro">
      <i class="ti ti-users-group" aria-hidden="true"></i>
      <select name="celula" id="filtroCelula">
        <option value="">Todas as células</option>
        <?php foreach ($listaCelulas as $cel): ?>
          <option value="<?= e($cel['id']) ?>" <?= (string) $cel['id'] === $fCelula ? 'selected' : '' ?>>
            <?= e($cel['label']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="campo-filtro">
      <i class="ti ti-school" aria-hidden="true"></i>
      <select name="serie" id="filtroSerie">
        <option value="">Todas as séries</option>
        <?php foreach ($listaSeriesFiltro as $ser): ?>
          <option value="<?= e($ser['value']) ?>" <?= (string) $ser['value'] === $fSerie ? 'selected' : '' ?>>
            <?= e($ser['label']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="campo-filtro">
      <i class="ti ti-file-text" aria-hidden="true"></i>
      <select name="prova" id="filtroProva">
        <option value="">Todas as provas</option>
        <?php foreach ($provasFiltro as $p): ?>
          <option value="<?= e($p['id']) ?>" <?= (string) $p['id'] === $fProva ? 'selected' : '' ?>>
            <?= e($p['nome']) ?> (#<?= e($p['id']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="campo-filtro">
      <i class="ti ti-palette" aria-hidden="true"></i>
      <select name="gabarito">
        <option value="">Gabarito / Cor</option>
        <?php foreach ($opcoesGabarito as $valGab => $rotGab): ?>
          <option value="<?= e($valGab) ?>" <?= (string) $valGab === $fGabarito ? 'selected' : '' ?>>
            <?= e($rotGab) ?>
          </option>
        <?php endforeach; ?>
        <?php foreach ($listaCores as $cor): ?>
          <?php if (!isset($opcoesGabarito[(string) $cor])): ?>
            <option value="<?= e($cor) ?>" <?= (string) $cor === $fGabarito ? 'selected' : '' ?>>
              <?= e($cor) ?>
            </option>
          <?php endif; ?>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="campo-filtro">
      <i class="ti ti-language" aria-hidden="true"></i>
      <select name="lingua">
        <option value="">Língua</option>
        <?php foreach ($opcoesLingua as $valLing => $rotLing): ?>
          <option value="<?= e($valLing) ?>" <?= (string) $valLing === $fLingua ? 'selected' : '' ?>>
            <?= e($rotLing) ?>
          </option>
        <?php endforeach; ?>
        <?php foreach ($listaLinguas as $ling): ?>
          <?php if (!isset($opcoesLingua[(string) $ling])): ?>
            <option value="<?= e($ling) ?>" <?= (string) $ling === $fLingua ? 'selected' : '' ?>>
              <?= e($ling) ?>
            </option>
          <?php endif; ?>
        <?php endforeach; ?>
      </select>
    </label>

    <div class="filtros-acoes">
      <button type="submit" class="btn-primary"><i class="ti ti-filter" aria-hidden="true"></i> Filtrar</button>
      <a href="<?= e($endpointAjaxPhp) ?>" class="btn-ghost" id="btnLimparFiltrosPesquisa">Limpar</a>
    </div>
  </form>

  <!-- Grade de registros (4 cards por linha, máximo 12 por página) -->
  <div class="disc-grid">
    <?php if (empty($registros)): ?>
      <p class="card-note">Nenhum registro encontrado para os filtros selecionados.</p>
    <?php else: ?>
      <?php foreach ($registros as $reg):
        $idReg = (int) $reg['ID'];
        $marcadasUm = 0;
        for ($i = 1; $i <= 100; $i++) {
            if ((string) $reg['Q' . $i] === '1') {
                $marcadasUm++;
            }
        }
        $jsonReg = e(json_encode($reg, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        $alunoExibido = isset($reg['aluno_nome']) ? $reg['aluno_nome'] : ('RA: ' . (isset($reg['RA']) ? $reg['RA'] : '-'));
      ?>
        <article class="resp-card">
          <div class="disc-card-topo">
            <span class="disc-id-badge">ID: <?= $idReg ?></span>
            <span class="disc-tag"><?= e(nmLabelGabarito($reg['COR'] ?? '')) ?></span>
          </div>
          <div class="resp-corpo">
            <p class="resp-aluno"><?= e($alunoExibido) ?></p>
            <p class="resp-meta">Código/RA: <strong><?= e(isset($reg['RA']) ? $reg['RA'] : '-') ?></strong></p>
            <p class="resp-meta">Série: <?= e(isset($reg['SERIE']) && $reg['SERIE'] !== '' ? $reg['SERIE'] : '-') ?> · Língua: <?= e(nmLabelLingua($reg['LINGUA'] ?? '')) ?></p>
            <p class="resp-meta">Prova #<?= e(isset($reg['prova']) ? $reg['prova'] : '-') ?> · Marcadas (1): <?= $marcadasUm ?>/100</p>
          </div>
          <div class="resp-acoes">
            <button type="button" class="btn-acao btn-editar" data-registro="<?= $jsonReg ?>" title="Editar" aria-label="Editar">
              <i class="ti ti-pencil" aria-hidden="true"></i>
            </button>
            <button type="button" class="btn-acao excluir btn-excluir" data-id="<?= $idReg ?>" data-ra="<?= e(isset($reg['RA']) ? $reg['RA'] : '') ?>" title="Excluir" aria-label="Excluir">
              <i class="ti ti-trash" aria-hidden="true"></i>
            </button>
          </div>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <?php if ($total > 0): ?>
    <nav class="paginacao-alunos" aria-label="Paginação de respostas">
      <span>
        Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total ?> registro(s)
        · Página <strong><?= $paginaAtual ?></strong> de <strong><?= $totalPaginas ?></strong>
      </span>

      <?php if ($totalPaginas > 1): ?>
        <ul>
          <li class="<?= $paginaAtual <= 1 ? 'disabled' : '' ?>">
            <a href="<?= e($linkPagina(1)) ?>" title="Primeira página" aria-label="Primeira página">
              <i class="ti ti-chevrons-left" aria-hidden="true"></i>
            </a>
          </li>
          <li class="<?= $paginaAtual <= 1 ? 'disabled' : '' ?>">
            <a href="<?= e($linkPagina(max(1, $paginaAtual - 1))) ?>" title="Página anterior">
              <i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior
            </a>
          </li>

          <?php for ($i = $janelaInicio; $i <= $janelaFim; $i++): ?>
            <li class="<?= $i === $paginaAtual ? 'active' : '' ?>">
              <a href="<?= e($linkPagina($i)) ?>"><?= $i ?></a>
            </li>
          <?php endfor; ?>

          <li class="<?= $paginaAtual >= $totalPaginas ? 'disabled' : '' ?>">
            <a href="<?= e($linkPagina(min($totalPaginas, $paginaAtual + 1))) ?>" title="Próxima página">
              Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i>
            </a>
          </li>
          <li class="<?= $paginaAtual >= $totalPaginas ? 'disabled' : '' ?>">
            <a href="<?= e($linkPagina($totalPaginas)) ?>" title="Última página" aria-label="Última página">
              <i class="ti ti-chevrons-right" aria-hidden="true"></i>
            </a>
          </li>
        </ul>
      <?php endif; ?>
    </nav>
  <?php endif; ?>
</section>

<form method="post" id="formExcluirResposta" hidden>
  <input type="hidden" name="acao_resposta" value="excluir">
  <input type="hidden" name="id" id="campoExcluirRespostaId" value="0">
</form>

<!-- Modal CRUD -->
<div class="modal-overlay" id="modalResposta" hidden>
  <div class="modal-box">
    <form method="post" id="formResposta">
      <input type="hidden" name="acao_resposta" id="campoAcaoResposta" value="inserir">
      <input type="hidden" name="id" id="campoIdResposta" value="0">

      <div class="modal-topo">
        <h3 class="modal-titulo" id="modalRespostaTitulo">Nova resposta / nota individual</h3>
        <button type="button" class="btn-ghost" id="btnFecharModal" aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <!-- Passo 1: Procurar aluno por código/RA ou parte do nome -->
      <div class="busca-aluno-box">
        <label for="inputBuscaAlunoModal" class="busca-aluno-label">
          1. Localizar aluno por código/RA ou parte do nome (busca automática ao digitar)
        </label>
        <div class="busca-aluno-linha">
          <input type="text" id="inputBuscaAlunoModal" class="busca-aluno-input"
                 placeholder="Digite o código/RA ou parte do nome...">
          <button type="button" class="btn-primary" id="btnBuscarAlunoModal">Buscar</button>
        </div>
        <div class="lista-sugestoes" id="sugestoesAlunoModal"></div>
      </div>

      <!-- Passo 2: Dados principais e filtros contextuais no modal -->
      <div class="campos-meta-form">
        <div class="campo-item">
          <label for="campoRA">Código / RA *</label>
          <input type="text" name="RA" id="campoRA" maxlength="20" required>
        </div>
        <div class="campo-item">
          <label for="campoAlunoNome">Nome do Aluno</label>
          <input type="text" id="campoAlunoNome" readonly placeholder="Preenchido pela busca">
        </div>
        <div class="campo-item">
          <label for="campoPeriodo">Período *</label>
          <select id="campoPeriodo">
            <option value="">Selecione</option>
            <?php foreach ($listaPeriodos as $per): ?>
              <option value="<?= e($per['id']) ?>"><?= e($per['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="campo-item">
          <label for="campoCelula">Célula *</label>
          <select id="campoCelula">
            <option value="">Selecione</option>
            <?php foreach ($listaCelulas as $cel): ?>
              <option value="<?= e($cel['id']) ?>"><?= e($cel['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="campo-item">
          <label for="campoSerie">Série</label>
          <select name="SERIE" id="campoSerie">
            <option value="">Selecione</option>
          </select>
        </div>
        <div class="campo-item">
          <label for="campoProva">Prova *</label>
          <select name="prova" id="campoProva" required>
            <option value="">Selecione</option>
          </select>
        </div>
        <div class="campo-item">
          <label for="campoCor">Gabarito (COR)</label>
          <select name="COR" id="campoCor">
            <option value="">Selecione</option>
            <?php foreach ($opcoesGabarito as $valGab => $rotGab): ?>
              <option value="<?= e($valGab) ?>"><?= e($rotGab) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="campo-item">
          <label for="campoLingua">Língua</label>
          <select name="LINGUA" id="campoLingua">
            <option value="">Selecione</option>
            <?php foreach ($opcoesLingua as $valLing => $rotLing): ?>
              <option value="<?= e($valLing) ?>"><?= e($rotLing) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <!-- Passo 3: Notas / Respostas individuais Q1..Q100 -->
      <div class="questoes-cabecalho">
        <span class="questoes-titulo">2. Notas / Respostas individuais (Q1 a Q100 — apenas 0 ou 1; clique para alternar)</span>
        <button type="button" class="btn-ghost btn-limpar-questoes" id="btnLimparQuestoes">Limpar Q1–Q100 (Zerar)</button>
      </div>
      <div class="grade-questoes" id="gradeQuestoes"></div>

      <div class="modal-rodape">
        <button type="button" class="btn-ghost" id="btnCancelarModal">Cancelar</button>
        <button type="submit" class="btn-primary">
          <i class="ti ti-device-floppy" aria-hidden="true"></i> Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script>
window.__NOTA_MANUAL_CONFIG__ = {
  endpointAjax: <?= json_encode($endpointAjaxPhp, JSON_UNESCAPED_UNICODE) ?>,
  filtroSerieSelecionada: <?= json_encode($fSerie, JSON_UNESCAPED_UNICODE) ?>,
  filtroProvaSelecionada: <?= json_encode($fProva, JSON_UNESCAPED_UNICODE) ?>
};
</script>
<script src="<?= e(assetNotaManual('scripts/notaManual.js')) ?>"></script>