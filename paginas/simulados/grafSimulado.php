<?php
/**
 * PRISMA - Gráfico de Notas do Simulado por Disciplina
 * Caminho: /prisma/paginas/simulados/grafSimulado.php (blank.php?pagina=simulados/grafSimulado)
 * Estilos: /prisma/estilos/grafSimulado.css
 * Scripts: /prisma/scripts/grafSimulado.js
 */

if (!isset($pdo)) {
    $raizPrisma = dirname(__DIR__, 2); // /prisma
    $arquivoConexao = $raizPrisma . '/includes/conexao.php';
    if (is_file($arquivoConexao)) {
        require_once $arquivoConexao;
    } elseif (is_file('config.php')) {
        require_once 'config.php';
    } elseif (is_file('../config.php')) {
        require_once '../config.php';
    }
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    echo '<div class="card-principal"><p class="card-note">Não foi possível conectar ao banco de dados (<code>$pdo</code> não disponível).</p></div>';
    return;
}

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (Throwable $erro) {
    error_log('grafSimulado: falha ao configurar PDO: ' . $erro->getMessage());
    echo '<div class="card-principal"><p class="card-note">Não foi possível inicializar a conexão com o banco de dados.</p></div>';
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

if (!function_exists('assetPontuacao')) {
    function assetPontuacao(string $caminhoRelativo): string
    {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

function ptLimparBuffersSaida(): void
{
    while (ob_get_level() > 0) {
        if (!@ob_end_clean()) {
            break;
        }
    }
}

/**
 * Responde em JSON e encerra o script.
 * Funciona mesmo que o blank.php já tenha enviado HTML (headers already sent):
 * nesse caso o JavaScript localiza o JSON no final da resposta.
 */
function ptResponderJson(array $dados): void
{
    ptLimparBuffersSaida();
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function ptTabelaExiste(PDO $pdo, string $tabela): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabela)) {
        return false;
    }
    try {
        $stmt = $pdo->prepare("SHOW TABLES LIKE :t");
        $stmt->execute([':t' => $tabela]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $erro) {
        error_log('grafSimulado - verificar tabela ' . $tabela . ': ' . $erro->getMessage());
        return false;
    }
}

function ptColunas(PDO $pdo, string $tabela): array
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabela)) {
        return [];
    }
    try {
        $mapa = [];
        foreach ($pdo->query("SHOW COLUMNS FROM `{$tabela}`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $mapa[strtolower($c['Field'])] = $c;
        }
        return $mapa;
    } catch (Throwable $erro) {
        error_log('grafSimulado - colunas de ' . $tabela . ': ' . $erro->getMessage());
        return [];
    }
}

function ptBuscarCelulasPorPeriodo(PDO $pdo, int $periodoId): array
{
    if ($periodoId <= 0) {
        return [];
    }
    if (ptTabelaExiste($pdo, 'celulas') && ptTabelaExiste($pdo, 'concursos')) {
        $stmt = $pdo->prepare(
            "SELECT DISTINCT c.id, c.descricao
               FROM `celulas` c
               INNER JOIN `concursos` co ON co.celula = c.id
              WHERE co.periodo = :periodo_id
              ORDER BY c.descricao ASC, c.id ASC"
        );
        $stmt->execute([':periodo_id' => $periodoId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    return [];
}

/**
 * Busca somente as provas/concursos pertencentes ao período e à célula selecionados.
 */
function ptBuscarConcursosPorPeriodoCelula(PDO $pdo, int $periodoId, int $celulaId): array
{
    if ($periodoId <= 0 || $celulaId <= 0 || !ptTabelaExiste($pdo, 'concursos')) {
        return [];
    }
    $cols = ptColunas($pdo, 'concursos');
    $hasAno = isset($cols['ano']);
    $sql = $hasAno
        ? "SELECT id, descricao, ano FROM `concursos` WHERE periodo = :periodo_id AND celula = :celula_id ORDER BY id DESC, descricao ASC"
        : "SELECT id, descricao, '' AS ano FROM `concursos` WHERE periodo = :periodo_id AND celula = :celula_id ORDER BY id DESC, descricao ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':periodo_id' => $periodoId,
        ':celula_id'  => $celulaId,
    ]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $desc = trim((string) ($r['descricao'] ?? ''));
        $ano  = trim((string) ($r['ano'] ?? ''));
        $rot  = $desc !== '' ? $desc : ('Concurso #' . $r['id']);
        if ($ano !== '') {
            $rot .= ' (' . $ano . ')';
        }
        $r['rotulo'] = $rot;
    }
    unset($r);
    return $rows;
}

/**
 * Busca somente as séries da tabela `series` (id, descricao, celula) pertencentes à célula selecionada.
 */
function ptBuscarSeriesPorCelula(PDO $pdo, int $celulaId): array
{
    if ($celulaId <= 0 || !ptTabelaExiste($pdo, 'series')) {
        return [];
    }
    $stmt = $pdo->prepare(
        "SELECT id, descricao, celula
           FROM `series`
          WHERE celula = :celula_id
          ORDER BY descricao ASC, id ASC"
    );
    $stmt->execute([':celula_id' => $celulaId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Busca somente as salas pertencentes à célula selecionada.
 */
function ptBuscarSalasPorCelula(PDO $pdo, int $celulaId): array
{
    if ($celulaId <= 0 || !ptTabelaExiste($pdo, 'salas')) {
        return [];
    }
    $cols = ptColunas($pdo, 'salas');
    $colCelula = $cols['celula']['Field'] ?? null;
    $colGstp   = $cols['gstp']['Field'] ?? 'gstp';
    $colSerie  = $cols['serie']['Field'] ?? null;
    $colTurno  = $cols['turno']['Field'] ?? null;

    $extraSelect = '';
    if ($colSerie) {
        $extraSelect .= ", `{$colSerie}` AS serie";
    }
    if ($colTurno) {
        $extraSelect .= ", `{$colTurno}` AS turno";
    }

    if ($colCelula) {
        $stmt = $pdo->prepare(
            "SELECT id, `{$colGstp}` AS gstp{$extraSelect}
               FROM `salas`
              WHERE `{$colCelula}` = :celula_id
              ORDER BY `{$colGstp}` ASC, id ASC"
        );
        $stmt->execute([':celula_id' => $celulaId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $stmt = $pdo->query("SELECT id, `{$colGstp}` AS gstp{$extraSelect} FROM `salas` ORDER BY `{$colGstp}` ASC, id ASC");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Carrega as divisões da prova na tabela `divisoes` (id, prova, disciplina, questaoInicial, questaoFinal, valor)
 * e busca o `codigo` da disciplina na tabela `disciplinas` (ID, codigo, nome, area).
 */
function ptCarregarDivisoesConcurso(PDO $pdo, int $concursoId): array
{
    if ($concursoId <= 0 || !ptTabelaExiste($pdo, 'divisoes')) {
        return [];
    }

    $temDisciplinas = ptTabelaExiste($pdo, 'disciplinas');
    $colsDisc = $temDisciplinas ? ptColunas($pdo, 'disciplinas') : [];
    $colDiscId   = $colsDisc['id']['Field'] ?? 'id';
    $colDiscCod  = $colsDisc['codigo']['Field'] ?? null;
    $colDiscNome = $colsDisc['nome']['Field'] ?? null;

    if ($temDisciplinas && $colDiscCod) {
        $nomeSelect = $colDiscNome ? ", d.`{$colDiscNome}` AS disciplina_nome" : ", '' AS disciplina_nome";
        $sql = "SELECT dv.id,
                       dv.prova,
                       dv.disciplina,
                       dv.questaoInicial,
                       dv.questaoFinal,
                       dv.valor,
                       d.`{$colDiscCod}` AS codigo_disciplina
                       {$nomeSelect}
                  FROM `divisoes` dv
                  LEFT JOIN `disciplinas` d ON d.`{$colDiscId}` = dv.disciplina
                 WHERE dv.prova = :prova
                 ORDER BY dv.questaoInicial ASC, dv.id ASC";
    } else {
        $sql = "SELECT dv.id,
                       dv.prova,
                       dv.disciplina,
                       dv.questaoInicial,
                       dv.questaoFinal,
                       dv.valor,
                       CAST(dv.disciplina AS CHAR) AS codigo_disciplina,
                       '' AS disciplina_nome
                  FROM `divisoes` dv
                 WHERE dv.prova = :prova
                 ORDER BY dv.questaoInicial ASC, dv.id ASC";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':prova' => $concursoId]);
    $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $divisoes = [];
    foreach ($linhas as $idx => $row) {
        $qIni = (int) ($row['questaoInicial'] ?? 0);
        $qFim = (int) ($row['questaoFinal'] ?? 0);
        if ($qIni < 1 || $qFim > 100 || $qIni > $qFim) {
            continue;
        }
        $codigo = trim((string) ($row['codigo_disciplina'] ?? ''));
        if ($codigo === '') {
            $codigo = trim((string) ($row['disciplina_nome'] ?? ''));
        }
        if ($codigo === '') {
            $codigo = 'DISC_' . (int) ($row['disciplina'] ?? ($idx + 1));
        }

        $chave = $codigo . '#' . $qIni . '_' . $qFim . '_' . (int) ($row['id'] ?? $idx);
        $divisoes[] = [
            'chave'          => $chave,
            'id'             => (int) ($row['id'] ?? 0),
            'prova'          => (int) ($row['prova'] ?? $concursoId),
            'disciplina_id'  => (int) ($row['disciplina'] ?? 0),
            'codigo'         => $codigo,
            'nome'           => trim((string) ($row['disciplina_nome'] ?? '')),
            'questaoInicial' => $qIni,
            'questaoFinal'   => $qFim,
            'valor'          => (float) ($row['valor'] ?? 0),
        ];
    }

    return $divisoes;
}

/**
 * Busca os alunos relacionando:
 * - `respostas` (RA, SERIE, prova) -> `alunos` (id, codigo, nome) via `a.codigo = r.RA`
 * - `respostas.SERIE` -> `series.id` (id, descricao, celula)
 * - `alunos_sala` (id, Aluno, Sala, Ano) -> `alunos.id` e `salas.id` (id, gstp, turno, serie, celula)
 * - `concursos` (id, periodo, celula) e `periodos` (id, descricao)
 */
function buscarAlunosRelatorio(
    PDO $pdo,
    string $sala_selecionada,
    string $serie_selecionada,
    string $celula_selecionada,
    string $periodo_selecionado,
    string $concurso_selecionado,
    string &$nome_sala_selecionada
): array {
    $colsAlunos     = ptColunas($pdo, 'alunos');
    $colsAlunosSala = ptColunas($pdo, 'alunos_sala');
    $colsSalas      = ptColunas($pdo, 'salas');
    $colsRespostas  = ptColunas($pdo, 'respostas');

    $colAlunoId     = $colsAlunos['id']['Field'] ?? 'id';
    $colAlunoCodigo = $colsAlunos['codigo']['Field'] ?? 'codigo';
    $colAlunoNome   = $colsAlunos['nome']['Field'] ?? 'nome';

    $colRespRa      = $colsRespostas['ra']['Field'] ?? 'RA';
    $colRespSerie   = $colsRespostas['serie']['Field'] ?? 'SERIE';
    $colRespProva   = $colsRespostas['prova']['Field'] ?? 'prova';

    $colAlunoFk     = $colsAlunosSala['aluno']['Field'] ?? 'Aluno';
    $colSalaFk      = $colsAlunosSala['sala']['Field'] ?? 'Sala';
    $colGstp        = $colsSalas['gstp']['Field'] ?? 'gstp';

    $todasAsSalas = ($sala_selecionada === '__TODAS__');
    $salaIdNum = (!$todasAsSalas && $sala_selecionada !== '' && (int) $sala_selecionada > 0)
        ? (int) $sala_selecionada
        : 0;
    $serieIdNum = ($serie_selecionada !== '' && (int) $serie_selecionada > 0)
        ? (int) $serie_selecionada
        : 0;

    $whereExtras = [];
    $params = [
        ':periodo_id'  => (int) $periodo_selecionado,
        ':celula_id'   => (int) $celula_selecionada,
        ':concurso_id' => (int) $concurso_selecionado,
    ];

    $partesRotulo = [];

    if ($serieIdNum > 0 && ptTabelaExiste($pdo, 'series')) {
        $stmtSerie = $pdo->prepare("SELECT descricao FROM `series` WHERE id = :sid LIMIT 1");
        $stmtSerie->execute([':sid' => $serieIdNum]);
        $descSerie = trim((string) ($stmtSerie->fetchColumn() ?? ''));
        $partesRotulo[] = $descSerie !== '' ? $descSerie : ('Série #' . $serieIdNum);
    }

    if ($salaIdNum > 0) {
        $stmtSalaNome = $pdo->prepare("SELECT `{$colGstp}` AS gstp FROM `salas` WHERE id = :sid LIMIT 1");
        $stmtSalaNome->execute([':sid' => $salaIdNum]);
        $gstpSala = trim((string) ($stmtSalaNome->fetchColumn() ?? ''));

        $partesRotulo[] = $gstpSala !== '' ? $gstpSala : ('Sala #' . $salaIdNum);
        $params[':sala_id'] = $salaIdNum;
        $whereExtras[] = "al.`{$colSalaFk}` = :sala_id";
        if ($serieIdNum > 0) {
            $params[':serie_id'] = $serieIdNum;
            $whereExtras[] = "CAST(r.`{$colRespSerie}` AS UNSIGNED) = :serie_id";
        }
    } elseif ($todasAsSalas) {
        $partesRotulo[] = 'Todas as Salas';
        if ($serieIdNum > 0) {
            $params[':serie_id'] = $serieIdNum;
            $whereExtras[] = "CAST(r.`{$colRespSerie}` AS UNSIGNED) = :serie_id";
        }
    } elseif ($serieIdNum > 0) {
        $params[':serie_id'] = $serieIdNum;
        $whereExtras[] = "CAST(r.`{$colRespSerie}` AS UNSIGNED) = :serie_id";
    }

    $nome_sala_selecionada = empty($partesRotulo)
        ? 'Todas as Séries e Salas'
        : implode(' · ', $partesRotulo);

    $whereExtraSql = '';
    if (!empty($whereExtras)) {
        $whereExtraSql = ' AND ' . implode(' AND ', $whereExtras);
    }

    $joinAlunosSalaSql = $salaIdNum > 0
        ? "INNER JOIN `alunos_sala` al ON al.`{$colAlunoFk}` = a.`{$colAlunoId}`"
        : "LEFT JOIN `alunos_sala` al ON al.`{$colAlunoFk}` = a.`{$colAlunoId}`";

    $joinSeriesSql = ptTabelaExiste($pdo, 'series')
        ? "LEFT JOIN `series` sr ON sr.id = CAST(r.`{$colRespSerie}` AS UNSIGNED)"
        : "";

    $selectSerieDesc = ptTabelaExiste($pdo, 'series')
        ? ", sr.descricao AS nome_serie"
        : ", '' AS nome_serie";

    $sql = "SELECT DISTINCT r.*,
                       a.`{$colAlunoCodigo}` AS codigo_aluno,
                       a.`{$colAlunoNome}` AS nome_aluno,
                       COALESCE(s.`{$colGstp}`, sr.descricao, 'Sem Sala Definida') AS nome_sala
                       {$selectSerieDesc}
                  FROM `respostas` r
                  INNER JOIN `concursos` c ON c.id = r.`{$colRespProva}`
                  INNER JOIN `alunos` a
                    ON CONVERT(TRIM(CAST(a.`{$colAlunoCodigo}` AS CHAR)) USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(TRIM(CAST(r.`{$colRespRa}` AS CHAR)) USING utf8mb4) COLLATE utf8mb4_general_ci
                  {$joinAlunosSalaSql}
                  LEFT JOIN `salas` s
                    ON s.id = al.`{$colSalaFk}`
                  {$joinSeriesSql}
                 WHERE c.periodo = :periodo_id
                   AND c.celula = :celula_id
                   AND r.`{$colRespProva}` = :concurso_id
                   {$whereExtraSql}
                 ORDER BY nome_sala ASC, a.`{$colAlunoNome}` ASC";

    $stmtAlunos = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        if (is_int($v)) {
            $stmtAlunos->bindValue($k, $v, PDO::PARAM_INT);
        } else {
            $stmtAlunos->bindValue($k, $v, PDO::PARAM_STR);
        }
    }

    $stmtAlunos->execute();
    return $stmtAlunos->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Calcula acertos e notas por divisão da tabela `divisoes`, agrupando também
 * a nota total de cada disciplina (`notas_por_disciplina`) e a média simples
 * entre todas as disciplinas consideradas (`media_disciplinas`).
 */
function ptCalcularPontuacoesAlunos(array $alunos, array $divisoes): array
{
    $agrupado = [];
    $totalAlunos = 0;

    foreach ($alunos as $aluno) {
        $codigoAluno = trim((string) ($aluno['codigo_aluno'] ?? ($aluno['RA'] ?? '')));
        $nomeAluno   = trim((string) ($aluno['nome_aluno'] ?? 'Nome não encontrado'));
        $salaAluno   = !empty($aluno['nome_sala'])
            ? $aluno['nome_sala']
            : (!empty($aluno['nome_serie']) ? $aluno['nome_serie'] : 'Sem Sala Definida');

        $pontucoes          = [];
        $notasPorDisciplina = [];
        $totalAcertosGeral  = 0;
        $totalNotaGeral     = 0.0;

        foreach ($divisoes as $div) {
            $acertos = 0;
            $notaDiv = 0.0;

            for ($i = $div['questaoInicial']; $i <= $div['questaoFinal']; $i++) {
                $campo = 'Q' . $i;
                if (isset($aluno[$campo]) && (int) $aluno[$campo] === 1) {
                    $acertos++;
                    $notaDiv += $div['valor'];
                }
            }

            $totalQuestoesDiv = ($div['questaoFinal'] - $div['questaoInicial']) + 1;
            $codDisc = (string) $div['codigo'];

            $pontucoes[$div['chave']] = [
                'codigo'         => $codDisc,
                'questaoInicial' => $div['questaoInicial'],
                'questaoFinal'   => $div['questaoFinal'],
                'valor_questao'  => $div['valor'],
                'acertos'        => $acertos,
                'total_questoes' => $totalQuestoesDiv,
                'nota'           => $notaDiv,
            ];

            if (!isset($notasPorDisciplina[$codDisc])) {
                $notasPorDisciplina[$codDisc] = 0.0;
            }
            $notasPorDisciplina[$codDisc] += $notaDiv;

            $totalAcertosGeral += $acertos;
            $totalNotaGeral += $notaDiv;
        }

        $qtdDisciplinas = count($notasPorDisciplina);
        $somaNotasDisciplinas = array_sum($notasPorDisciplina);
        $mediaDisciplinas = $qtdDisciplinas > 0 ? ($somaNotasDisciplinas / $qtdDisciplinas) : 0.0;

        $agrupado[$salaAluno][] = [
            'codigo'               => $codigoAluno,
            'ra'                   => $codigoAluno,
            'nome'                 => $nomeAluno,
            'sala'                 => $salaAluno,
            'pontucoes'            => $pontucoes,
            'notas_por_disciplina' => $notasPorDisciplina,
            'qtd_disciplinas'      => $qtdDisciplinas,
            'media_disciplinas'    => $mediaDisciplinas,
            'total_geral'          => $totalAcertosGeral,
            'total_acertos_geral'  => $totalAcertosGeral,
            'total_nota_geral'     => $totalNotaGeral,
        ];
        $totalAlunos++;
    }

    return [
        'agrupado'     => $agrupado,
        'total_alunos' => $totalAlunos,
    ];
}

function ptFormatarNumero(float $valor): string
{
    $arredondado = round($valor, 2);
    if (abs($arredondado - round($arredondado)) < 0.00001) {
        return number_format($arredondado, 1, ',', '.');
    }
    return rtrim(rtrim(number_format($arredondado, 2, ',', '.'), '0'), ',');
}

/* ==========================================================================
   AJAX: PERÍODOS -> CÉLULAS -> CONCURSOS / SÉRIES / SALAS -> DIVISÕES
   ========================================================================== */
if (isset($_GET['acao_ajax']) || isset($_GET['ajax_celulas']) || isset($_GET['ajax_concursos']) || isset($_GET['ajax_salas'])) {
    $acao = trim((string) ($_GET['acao_ajax'] ?? ''));
    if ($acao === '' && isset($_GET['ajax_celulas'])) {
        $acao = 'celulas';
    } elseif ($acao === '' && isset($_GET['ajax_concursos'])) {
        $acao = 'concursos';
    } elseif ($acao === '' && isset($_GET['ajax_salas'])) {
        $acao = 'salas';
    }

    try {
        if ($acao === 'celulas') {
            $periodoReq = (int) ($_GET['periodo_id'] ?? 0);
            $celulas = ptBuscarCelulasPorPeriodo($pdo, $periodoReq);
            ptResponderJson(['sucesso' => true, 'celulas' => $celulas]);
        }

        if ($acao === 'concursos') {
            $periodoReq = (int) ($_GET['periodo_id'] ?? 0);
            $celulaReq  = (int) ($_GET['celula_id'] ?? 0);
            $concursos = ptBuscarConcursosPorPeriodoCelula($pdo, $periodoReq, $celulaReq);
            ptResponderJson(['sucesso' => true, 'concursos' => $concursos]);
        }

        if ($acao === 'series') {
            $celulaReq = (int) ($_GET['celula_id'] ?? 0);
            $series = ptBuscarSeriesPorCelula($pdo, $celulaReq);
            ptResponderJson(['sucesso' => true, 'series' => $series]);
        }

        if ($acao === 'salas') {
            $celulaReq = (int) ($_GET['celula_id'] ?? 0);
            $salas = ptBuscarSalasPorCelula($pdo, $celulaReq);
            ptResponderJson(['sucesso' => true, 'salas' => $salas]);
        }

        if ($acao === 'divisoes') {
            $concursoReq = (int) ($_GET['concurso_id'] ?? 0);
            $divisoes = ptCarregarDivisoesConcurso($pdo, $concursoReq);
            ptResponderJson(['sucesso' => true, 'divisoes' => $divisoes]);
        }

        ptResponderJson(['sucesso' => false, 'mensagem' => 'Ação AJAX inválida.']);
    } catch (Throwable $erro) {
        error_log('grafSimulado AJAX: ' . $erro->getMessage());
        ptResponderJson(['sucesso' => false, 'mensagem' => 'Falha ao consultar dados.']);
    }
}

$mensagem_feedback = '';
$tipo_alerta = '';
$relatorio_geral = null;
$divisoes_ativas = [];
$total_alunos_relatorio = 0;

$periodo_selecionado    = trim((string) ($_POST['periodo_id'] ?? $_GET['periodo_id'] ?? ''));
$celula_selecionada     = trim((string) ($_POST['celula_id'] ?? $_GET['celula_id'] ?? ''));
$concurso_selecionado   = trim((string) ($_POST['concurso_id'] ?? $_GET['concurso_id'] ?? ''));
$serie_selecionada      = trim((string) ($_POST['serie_id'] ?? $_GET['serie_id'] ?? ''));
$sala_selecionada       = trim((string) ($_POST['sala_id'] ?? $_GET['sala_id'] ?? ''));
$disciplina_selecionada = trim((string) ($_POST['disciplina'] ?? ''));
$nome_sala_selecionada  = '';

$lista_periodos  = [];
$lista_celulas   = [];
$lista_concursos = [];
$lista_series    = [];
$lista_salas     = [];

try {
    if (ptTabelaExiste($pdo, 'periodos')) {
        $lista_periodos = $pdo->query("SELECT id, descricao FROM `periodos` ORDER BY descricao ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
    }
    if ($periodo_selecionado !== '' && (int) $periodo_selecionado > 0) {
        $lista_celulas = ptBuscarCelulasPorPeriodo($pdo, (int) $periodo_selecionado);
    }
    if ($periodo_selecionado !== '' && $celula_selecionada !== '' && (int) $periodo_selecionado > 0 && (int) $celula_selecionada > 0) {
        $lista_concursos = ptBuscarConcursosPorPeriodoCelula($pdo, (int) $periodo_selecionado, (int) $celula_selecionada);
    }
    if ($celula_selecionada !== '' && (int) $celula_selecionada > 0) {
        $lista_series = ptBuscarSeriesPorCelula($pdo, (int) $celula_selecionada);
        $lista_salas  = ptBuscarSalasPorCelula($pdo, (int) $celula_selecionada);
    }
    if ($concurso_selecionado !== '' && (int) $concurso_selecionado > 0) {
        $divisoes_ativas = ptCarregarDivisoesConcurso($pdo, (int) $concurso_selecionado);
    }
} catch (Throwable $erro) {
    error_log('grafSimulado carregar filtros: ' . $erro->getMessage());
    $mensagem_feedback = 'Erro ao carregar dados iniciais do banco.';
    $tipo_alerta = 'error';
}

$dados_grafico = null;
$nota_maxima = 0.0;
$total_questoes = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if ((int) $periodo_selecionado <= 0 || (int) $celula_selecionada <= 0 || (int) $concurso_selecionado <= 0) {
            throw new RuntimeException('Selecione o período, a célula e o concurso.');
        }

        $ehMediaGeral = ($disciplina_selecionada === '__media__');

        // Uma disciplina pode ter mais de um intervalo de questões na mesma prova
        $divisoesDisciplina = array_values(array_filter(
            $divisoes_ativas,
            static function (array $d) use ($disciplina_selecionada, $ehMediaGeral): bool {
                return $ehMediaGeral || $d['codigo'] === $disciplina_selecionada;
            }
        ));
        if (empty($divisoesDisciplina)) {
            throw new RuntimeException('Selecione uma disciplina.');
        }

        $maxPorDisciplina = [];
        foreach ($divisoesDisciplina as $d) {
            $qtd = $d['questaoFinal'] - $d['questaoInicial'] + 1;
            $total_questoes += $qtd;
            $maxDiv = $qtd * (float) $d['valor'];
            $codDisc = (string) $d['codigo'];
            if (!isset($maxPorDisciplina[$codDisc])) {
                $maxPorDisciplina[$codDisc] = 0.0;
            }
            $maxPorDisciplina[$codDisc] += $maxDiv;
        }

        $qtdDisciplinasTotal = count($maxPorDisciplina);
        if ($ehMediaGeral) {
            $nota_maxima = $qtdDisciplinasTotal > 0
                ? (array_sum($maxPorDisciplina) / $qtdDisciplinasTotal)
                : 0.0;
        } else {
            $nota_maxima = array_sum($maxPorDisciplina);
        }

        $alunos = buscarAlunosRelatorio(
            $pdo,
            $sala_selecionada,
            $serie_selecionada,
            $celula_selecionada,
            $periodo_selecionado,
            $concurso_selecionado,
            $nome_sala_selecionada
        );
        $calculo = ptCalcularPontuacoesAlunos($alunos, $divisoesDisciplina);

        // Indexa por RA para que o mesmo aluno não apareça duas vezes
        $porRa = [];
        foreach ($calculo['agrupado'] as $lista) {
            foreach ($lista as $aluno) {
                $notasDisc = $aluno['notas_por_disciplina'] ?? [];
                $qtdDiscAluno = count($notasDisc);
                $somaDiscAluno = array_sum($notasDisc);

                if ($ehMediaGeral) {
                    // Soma todas as notas das disciplinas do aluno e divide pela quantidade de notas/disciplinas
                    $notaFinal = $qtdDiscAluno > 0 ? round($somaDiscAluno / $qtdDiscAluno, 2) : 0.0;
                } else {
                    $notaFinal = round((float) $aluno['total_nota_geral'], 2);
                }

                $porRa[$aluno['ra']] = [
                    'ra'             => (string) $aluno['ra'],
                    'nome'           => $aluno['nome'],
                    'sala'           => (string) $aluno['sala'],
                    'nota'           => $notaFinal,
                    'qtdDisciplinas' => $qtdDiscAluno,
                    'acertos'        => (int) $aluno['total_geral'],
                ];
            }
        }
        $dados_grafico = array_values($porRa);
    } catch (Throwable $erro) {
        error_log('grafSimulado processar: ' . $erro->getMessage());
        $mensagem_feedback = $erro->getMessage();
        $tipo_alerta = 'error';
    }
}

$disciplinas = array_values(array_unique(array_column($divisoes_ativas, 'codigo')));
$endpointAjaxPhp = 'blank.php?pagina=simulados/grafSimulado';
$temCelula = ($celula_selecionada !== '' && (int) $celula_selecionada > 0);
?>
<link rel="stylesheet" href="<?= e(assetPontuacao('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetPontuacao('estilos/grafSimulado.css')) ?>">

<?php if ($mensagem_feedback !== ''): ?>
  <div id="flashPontuacaoData" hidden data-tipo="<?= e($tipo_alerta) ?>" data-titulo="Erro!"
       data-texto="<?= e($mensagem_feedback) ?>"></div>
<?php endif; ?>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">grafSimulado</span>
</nav>

<section class="card-principal">
  <div class="disc-toolbar">
    <div>
      <div class="card-title">Gráfico de notas do simulado</div>
      <div class="card-note">Nota de cada aluno (RA) na disciplina escolhida ou média das disciplinas</div>
    </div>
  </div>

  <form method="post" action="<?= e($endpointAjaxPhp) ?>" id="formPontuacaoGeral">
    <div class="filtros-grid">
      <div class="filtros-linha filtros-linha--topo">
        <label class="campo-filtro">
          <i class="ti ti-calendar" aria-hidden="true"></i>
          <select name="periodo_id" id="selectPeriodoId" required>
            <option value="">Selecione o período...</option>
            <?php foreach ($lista_periodos as $p): ?>
              <option value="<?= e($p['id']) ?>" <?= (string) $p['id'] === $periodo_selecionado ? 'selected' : '' ?>>
                <?= e($p['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="campo-filtro">
          <i class="ti ti-users-group" aria-hidden="true"></i>
          <select name="celula_id" id="selectCelulaId" required <?= empty($lista_celulas) ? 'disabled' : '' ?>>
            <option value=""><?= empty($lista_celulas) ? 'Selecione primeiro o período...' : 'Selecione a célula...' ?></option>
            <?php foreach ($lista_celulas as $c): ?>
              <option value="<?= e($c['id']) ?>" <?= (string) $c['id'] === $celula_selecionada ? 'selected' : '' ?>>
                <?= e($c['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="campo-filtro">
          <i class="ti ti-stack-2" aria-hidden="true"></i>
          <select name="serie_id" id="selectSerieId" <?= !$temCelula ? 'disabled' : '' ?>>
            <option value=""><?= !$temCelula ? 'Selecione primeiro a célula...' : 'Todas as séries da célula...' ?></option>
            <?php foreach ($lista_series as $sr): ?>
              <option value="<?= e($sr['id']) ?>" <?= (string) $sr['id'] === $serie_selecionada ? 'selected' : '' ?>>
                <?= e($sr['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="campo-filtro">
          <i class="ti ti-school" aria-hidden="true"></i>
          <select name="sala_id" id="selectSalaId" <?= !$temCelula ? 'disabled' : '' ?>>
            <option value=""><?= !$temCelula ? 'Selecione primeiro a célula...' : 'Selecione a sala...' ?></option>
            <?php if ($temCelula): ?>
              <option value="__TODAS__" <?= '__TODAS__' === $sala_selecionada ? 'selected' : '' ?>>TODAS AS SALAS</option>
            <?php endif; ?>
            <?php foreach ($lista_salas as $s): ?>
              <option value="<?= e($s['id']) ?>" <?= (string) $s['id'] === $sala_selecionada ? 'selected' : '' ?>>
                <?= e((string) ($s['gstp'] ?? '')) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>

      <div class="filtros-linha filtros-linha--base">
        <label class="campo-filtro">
          <i class="ti ti-file-text" aria-hidden="true"></i>
          <select name="concurso_id" id="selectConcursoId" required <?= empty($lista_concursos) ? 'disabled' : '' ?>>
            <option value=""><?= empty($lista_concursos) ? 'Selecione primeiro a célula...' : 'Selecione o concurso...' ?></option>
            <?php foreach ($lista_concursos as $co): ?>
              <option value="<?= e($co['id']) ?>" <?= (string) $co['id'] === $concurso_selecionado ? 'selected' : '' ?>>
                <?= e($co['rotulo'] ?? $co['descricao']) ?> (#<?= e($co['id']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="campo-filtro">
          <i class="ti ti-book" aria-hidden="true"></i>
          <select name="disciplina" id="selectDisciplinaId" aria-label="Disciplina" required <?= empty($disciplinas) ? 'disabled' : '' ?>>
            <option value=""><?= empty($disciplinas) ? 'Selecione primeiro o concurso...' : 'Selecione a disciplina...' ?></option>
            <?php if (!empty($disciplinas)): ?>
              <option value="__media__" <?= $disciplina_selecionada === '__media__' ? 'selected' : '' ?>>Média Geral</option>
            <?php endif; ?>
            <?php foreach ($disciplinas as $disc): ?>
              <option value="<?= e($disc) ?>" <?= $disc === $disciplina_selecionada ? 'selected' : '' ?>><?= e($disc) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <div class="filtros-acoes">
          <button type="submit" class="btn-primary">
            <i class="ti ti-chart-bar" aria-hidden="true"></i> Gerar gráfico
          </button>
          <a href="<?= e($endpointAjaxPhp) ?>" class="btn-ghost">Limpar</a>
        </div>
      </div>
    </div>
  </form>

  <?php if (is_array($dados_grafico)): ?>
    <div class="relatorio-bloco">
      <div class="card-title"><?= e($disciplina_selecionada === '__media__' ? 'Média Geral' : $disciplina_selecionada) ?> — <?= e($nome_sala_selecionada) ?></div>
      <div class="card-note">
        <?= count($dados_grafico) ?> aluno(s) · <?= (int) $total_questoes ?> questões · Nota máxima: <?= e(ptFormatarNumero($nota_maxima)) ?>
      </div>
      <div class="grafico" id="graficoNotas"></div>
    </div>
  <?php endif; ?>
</section>

<script>
window.__PONTUACAO_CONFIG__ = <?= json_encode([
    'endpointAjax'          => $endpointAjaxPhp,
    'celulaSelecionada'     => $celula_selecionada,
    'concursoSelecionado'   => $concurso_selecionado,
    'serieSelecionada'      => $serie_selecionada,
    'salaSelecionada'       => $sala_selecionada,
    'disciplinaSelecionada' => $disciplina_selecionada,
    'dados'                 => $dados_grafico ?? [],
    'notaMaxima'            => $nota_maxima,
    'totalQuestoes'         => $total_questoes,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
</script>
<script src="<?= e(assetPontuacao('scripts/grafSimulado.js')) ?>"></script>
