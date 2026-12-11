<?php
/**
 * PRISMA - Relatório de Pontuação por Concurso / Divisões (Q1..Q100)
 * Caminho: /prisma/paginas/simulados/pontuacao.php (blank.php?pagina=simulados/pontuacao)
 * Estilos: /prisma/estilos/pontuacao.css
 * Scripts: /prisma/scripts/pontuacao.js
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
    error_log('pontuacao: falha ao configurar PDO: ' . $erro->getMessage());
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

/**
 * Entrega o arquivo codificado em base64 dentro do JSON.
 * O download é montado no navegador, sem depender de header().
 */
function ptEnviarArquivo(string $conteudo, string $nomeArquivo, string $mime): void
{
    ptResponderJson([
        'sucesso'  => true,
        'nome'     => $nomeArquivo,
        'mime'     => $mime,
        'conteudo' => base64_encode($conteudo),
    ]);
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
        error_log('pontuacao - verificar tabela ' . $tabela . ': ' . $erro->getMessage());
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
        error_log('pontuacao - colunas de ' . $tabela . ': ' . $erro->getMessage());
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
 * Busca as provas (registros de `concursos`) filtradas por `periodo` e `celula`.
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
        $rot  = $desc !== '' ? $desc : ('Prova #' . $r['id']);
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
 * - `salas` (id, gstp, turno, serie, celula) para obter a `serie` vinculada à turma
 * - `series` (id, descricao, celula) -> `r.SERIE`
 * - `alunos_sala` (id, Aluno, Sala, Ano) -> `alunos.id` e `salas.id`
 *
 * Regras de turma (`sala_id`):
 * - `sala_id` numérico (ex.: `1` = `5401A`): traz SOMENTE os alunos daquela turma (`al.Sala = :sala_id`).
 * - `sala_id === '__TODAS__'` ("TRAZER TODAS AS TURMAS"): traz os alunos de todas as turmas da série selecionada ou da célula.
 * - `sala_id === ''` (vazio): se houver série selecionada, filtra por `r.SERIE`; caso contrário, traz da célula/prova.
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
    $colSalaSerie   = $colsSalas['serie']['Field'] ?? 'serie';
    $colSalaCelula  = $colsSalas['celula']['Field'] ?? 'celula';

    $trazerTodasTurmas = ($sala_selecionada === '__TODAS__');
    $salaIdNum = (!$trazerTodasTurmas && $sala_selecionada !== '' && (int) $sala_selecionada > 0)
        ? (int) $sala_selecionada
        : 0;
    $serieIdNum = ($serie_selecionada !== '' && (int) $serie_selecionada > 0)
        ? (int) $serie_selecionada
        : 0;

    $serieDaSala = 0;
    $gstpSala    = '';

    if ($salaIdNum > 0 && ptTabelaExiste($pdo, 'salas')) {
        $selectSala = "`{$colGstp}` AS gstp";
        if (isset($colsSalas[strtolower($colSalaSerie)])) {
            $selectSala .= ", `{$colSalaSerie}` AS serie";
        }
        $stmtSalaInfo = $pdo->prepare("SELECT {$selectSala} FROM `salas` WHERE id = :sid LIMIT 1");
        $stmtSalaInfo->execute([':sid' => $salaIdNum]);
        $infoSala = $stmtSalaInfo->fetch(PDO::FETCH_ASSOC);
        if ($infoSala) {
            $gstpSala = trim((string) ($infoSala['gstp'] ?? ''));
            $serieDaSala = (int) ($infoSala['serie'] ?? 0);
        }
    }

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
    } elseif ($serieDaSala > 0 && ptTabelaExiste($pdo, 'series')) {
        $stmtSerie = $pdo->prepare("SELECT descricao FROM `series` WHERE id = :sid LIMIT 1");
        $stmtSerie->execute([':sid' => $serieDaSala]);
        $descSerie = trim((string) ($stmtSerie->fetchColumn() ?? ''));
        if ($descSerie !== '') {
            $partesRotulo[] = $descSerie;
        }
    }

    if ($salaIdNum > 0) {
        $partesRotulo[] = $gstpSala !== '' ? $gstpSala : ('Sala #' . $salaIdNum);
        $params[':sala_id'] = $salaIdNum;
        $whereExtras[] = "al.`{$colSalaFk}` = :sala_id";
        if ($serieIdNum > 0) {
            $params[':serie_id'] = $serieIdNum;
            $whereExtras[] = "CAST(r.`{$colRespSerie}` AS UNSIGNED) = :serie_id";
        }
    } elseif ($trazerTodasTurmas) {
        $partesRotulo[] = 'Todas as Turmas';
        if ($serieIdNum > 0) {
            $params[':serie_id'] = $serieIdNum;
            $whereExtras[] = "CAST(r.`{$colRespSerie}` AS UNSIGNED) = :serie_id";
        } elseif (ptTabelaExiste($pdo, 'series') && isset($colsSalas[strtolower($colSalaCelula)])) {
            $whereExtras[] = "CAST(r.`{$colRespSerie}` AS UNSIGNED) IN (SELECT DISTINCT `{$colSalaSerie}` FROM `salas` WHERE `{$colSalaCelula}` = :celula_serie AND `{$colSalaSerie}` IS NOT NULL)";
            $params[':celula_serie'] = (int) $celula_selecionada;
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

    $joinSeriesSql = ptTabelaExiste($pdo, 'series')
        ? "LEFT JOIN `series` sr ON sr.id = r.`{$colRespSerie}`"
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
                  LEFT JOIN `alunos_sala` al
                    ON al.`{$colAlunoFk}` = a.`{$colAlunoId}`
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
 * Calcula acertos por divisão da tabela `divisoes` e soma o total de acertos
 * obtido nas disciplinas para formar `total_geral`.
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

        $pontucoes  = [];
        $totalAcertosGeral = 0;
        $totalNotaGeral = 0.0;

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
            $pontucoes[$div['chave']] = [
                'codigo'         => $div['codigo'],
                'questaoInicial' => $div['questaoInicial'],
                'questaoFinal'   => $div['questaoFinal'],
                'valor_questao'  => $div['valor'],
                'acertos'        => $acertos,
                'total_questoes' => $totalQuestoesDiv,
                'nota'           => $notaDiv,
            ];

            $totalAcertosGeral += $acertos;
            $totalNotaGeral += $notaDiv;
        }

        $agrupado[$salaAluno][] = [
            'codigo'              => $codigoAluno,
            'ra'                  => $codigoAluno,
            'nome'                => $nomeAluno,
            'sala'                => $salaAluno,
            'pontucoes'           => $pontucoes,
            'total_geral'         => $totalAcertosGeral,
            'total_acertos_geral' => $totalAcertosGeral,
            'total_nota_geral'    => $totalNotaGeral,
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
   GERADOR DE XLSX (Excel / Numbers / LibreOffice), sem bibliotecas externas
   ========================================================================== */
function ptXml(string $texto): string
{
    $texto = htmlspecialchars($texto, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    return (string) preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $texto);
}

function ptColunaLetra(int $indice): string
{
    $letra = '';
    while ($indice > 0) {
        $indice--;
        $letra = chr(65 + ($indice % 26)) . $letra;
        $indice = intdiv($indice, 26);
    }
    return $letra;
}

/** Monta um arquivo ZIP sem compressão (não depende da extensão php-zip). */
function ptCriarZip(array $arquivos): string
{
    $dados = '';
    $indice = '';
    $dataDos = ((((int) date('Y')) - 1980) << 9) | (((int) date('n')) << 5) | (int) date('j');
    $horaDos = (((int) date('G')) << 11) | (((int) date('i')) << 5);

    foreach ($arquivos as $nome => $conteudo) {
        $posicao = strlen($dados);
        $crc = crc32($conteudo);
        $tamanho = strlen($conteudo);
        $comum = pack('vvvvvVVVvv', 20, 0, 0, $horaDos, $dataDos, $crc, $tamanho, $tamanho, strlen($nome), 0);

        $dados  .= "PK\x03\x04" . $comum . $nome . $conteudo;
        $indice .= "PK\x01\x02" . pack('v', 20) . $comum . pack('vvvVV', 0, 0, 0, 0, $posicao) . $nome;
    }

    return $dados . $indice . "PK\x05\x06"
        . pack('vvvvVVv', 0, 0, count($arquivos), count($arquivos), strlen($indice), strlen($dados), 0);
}

/**
 * $linhas: lista de linhas; cada célula é [valor, estilo].
 * Valores int/float viram números reais na planilha; strings viram texto.
 */
function ptGerarXlsx(array $linhas, array $larguras, array $mesclagens): string
{
    $cab = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $ns  = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $tipo = 'application/vnd.openxmlformats-officedocument.spreadsheetml';

    $cols = '';
    foreach ($larguras as $i => $largura) {
        $n = $i + 1;
        $cols .= '<col min="' . $n . '" max="' . $n . '" width="' . $largura . '" customWidth="1"/>';
    }

    $sheetData = '';
    foreach ($linhas as $l => $celulas) {
        $numLinha = $l + 1;
        $sheetData .= '<row r="' . $numLinha . '">';
        foreach ($celulas as $c => [$valor, $estilo]) {
            $ref = ptColunaLetra($c + 1) . $numLinha;
            if (is_int($valor) || is_float($valor)) {
                $sheetData .= '<c r="' . $ref . '" s="' . $estilo . '"><v>' . json_encode($valor) . '</v></c>';
            } else {
                $sheetData .= '<c r="' . $ref . '" s="' . $estilo . '" t="inlineStr"><is><t xml:space="preserve">' . ptXml((string) $valor) . '</t></is></c>';
            }
        }
        $sheetData .= '</row>';
    }

    $merges = '';
    foreach ($mesclagens as $m) {
        $merges .= '<mergeCell ref="' . $m . '"/>';
    }
    if ($merges !== '') {
        $merges = '<mergeCells count="' . count($mesclagens) . '">' . $merges . '</mergeCells>';
    }

    $planilha = $cab . '<worksheet xmlns="' . $ns . '">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<cols>' . $cols . '</cols>'
        . '<sheetData>' . $sheetData . '</sheetData>'
        . $merges
        . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
        . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';

    $xf = static function (int $fmt, int $fonte, int $fundo, int $borda, string $alinhamento): string {
        return '<xf numFmtId="' . $fmt . '" fontId="' . $fonte . '" fillId="' . $fundo . '" borderId="' . $borda . '" xfId="0"'
            . ' applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            . '<alignment vertical="center" ' . $alinhamento . '/></xf>';
    };
    $centro = 'horizontal="center" wrapText="1"';
    $esquerda = 'horizontal="left"';

    $fonte = static function (string $extra, int $tamanho, string $cor): string {
        return '<font>' . $extra . '<sz val="' . $tamanho . '"/><color rgb="' . $cor . '"/><name val="Calibri"/></font>';
    };
    $fundo = static function (string $cor): string {
        return '<fill><patternFill patternType="solid"><fgColor rgb="' . $cor . '"/><bgColor indexed="64"/></patternFill></fill>';
    };
    $lado = static function (string $nome): string {
        return '<' . $nome . ' style="thin"><color rgb="FFCBD5E1"/></' . $nome . '>';
    };

    $estilos = $cab . '<styleSheet xmlns="' . $ns . '">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="0.0#"/></numFmts>'
        . '<fonts count="4">'
        . $fonte('', 11, 'FF000000')
        . $fonte('<b/>', 11, 'FF000000')
        . $fonte('<b/>', 11, 'FFFFFFFF')
        . $fonte('<b/>', 14, 'FF263548')
        . '</fonts>'
        . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . $fundo('FFE2E8F0') . $fundo('FF263548')
        . '</fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border>' . $lado('left') . $lado('right') . $lado('top') . $lado('bottom') . '<diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="11">'
        . $xf(0, 0, 0, 0, $esquerda)   // 0 normal
        . $xf(0, 3, 0, 0, $esquerda)   // 1 título
        . $xf(0, 1, 2, 1, $centro)     // 2 cabeçalho
        . $xf(0, 2, 3, 1, $esquerda)   // 3 faixa da sala
        . $xf(49, 0, 0, 1, $esquerda)  // 4 texto
        . $xf(0, 0, 0, 1, $centro)     // 5 texto centralizado
        . $xf(1, 0, 0, 1, $centro)     // 6 pontos
        . $xf(164, 0, 0, 1, $centro)   // 7 nota
        . $xf(1, 1, 0, 1, $centro)     // 8 total pontos
        . $xf(164, 1, 0, 1, $centro)   // 9 total nota
        . $xf(0, 1, 0, 1, $centro)     // 10 total nota e pontos
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    return ptCriarZip([
        '[Content_Types].xml' => $cab . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="' . $tipo . '.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="' . $tipo . '.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="' . $tipo . '.styles+xml"/>'
            . '</Types>',
        '_rels/.rels' => $cab . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $rel . '/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => $cab . '<workbook xmlns="' . $ns . '" xmlns:r="' . $rel . '">'
            . '<sheets><sheet name="Pontuação" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => $cab . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $rel . '/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="' . $rel . '/styles" Target="styles.xml"/>'
            . '</Relationships>',
        'xl/styles.xml' => $estilos,
        'xl/worksheets/sheet1.xml' => $planilha,
    ]);
}

/* ==========================================================================
   AJAX: PERÍODOS -> CÉLULAS -> PROVAS (CONCURSOS) / SÉRIES / SALAS -> DIVISÕES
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
        error_log('pontuacao AJAX: ' . $erro->getMessage());
        ptResponderJson(['sucesso' => false, 'mensagem' => 'Falha ao consultar dados.']);
    }
}

$mensagem_feedback = '';
$tipo_alerta = '';
$relatorio_geral = null;
$divisoes_ativas = [];
$total_alunos_relatorio = 0;

$periodo_selecionado   = trim((string) ($_POST['periodo_id'] ?? $_GET['periodo_id'] ?? ''));
$celula_selecionada    = trim((string) ($_POST['celula_id'] ?? $_GET['celula_id'] ?? ''));
$concurso_selecionado  = trim((string) ($_POST['concurso_id'] ?? $_GET['concurso_id'] ?? ''));
$serie_selecionada     = trim((string) ($_POST['serie_id'] ?? $_GET['serie_id'] ?? ''));
$sala_selecionada      = trim((string) ($_POST['sala_id'] ?? $_GET['sala_id'] ?? ''));
$tipo_exibicao         = trim((string) ($_POST['tipo_exibicao'] ?? 'completo'));
if (!in_array($tipo_exibicao, ['somente_nota', 'somente_pontos', 'completo'], true)) {
    $tipo_exibicao = 'completo';
}
$nome_sala_selecionada = '';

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
    error_log('pontuacao carregar filtros: ' . $erro->getMessage());
    $mensagem_feedback = 'Erro ao carregar dados iniciais do banco.';
    $tipo_alerta = 'error';
}

/* ==========================================================================
   PROCESSAMENTO: VISUALIZAR NA TELA / EXPORTAR PDF / EXPORTAR EXCEL
   ========================================================================== */
$acaoPost = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['gerar_pdf'])) {
        $acaoPost = 'pdf';
    } elseif (isset($_POST['gerar_excel'])) {
        $acaoPost = 'excel';
    } elseif (isset($_POST['visualizar_tela']) || isset($_POST['concurso_id'])) {
        $acaoPost = 'tela';
    }
}

if ($acaoPost !== '') {
    try {
        if ((int) $periodo_selecionado <= 0) {
            throw new RuntimeException('Selecione um período válido.');
        }
        if ((int) $celula_selecionada <= 0) {
            throw new RuntimeException('Selecione uma célula válida.');
        }
        if ((int) $concurso_selecionado <= 0) {
            throw new RuntimeException('Selecione uma prova válida.');
        }

        $divisoes_ativas = ptCarregarDivisoesConcurso($pdo, (int) $concurso_selecionado);
        if (empty($divisoes_ativas)) {
            throw new RuntimeException('Nenhuma divisão cadastrada na tabela divisoes para esta prova.');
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

        $calculo = ptCalcularPontuacoesAlunos($alunos, $divisoes_ativas);
        $relatorio_geral = $calculo['agrupado'];
        $total_alunos_relatorio = $calculo['total_alunos'];
        $totalColunas = 3 + count($divisoes_ativas);

        $rotulosTipo = [
            'somente_nota'   => ['titulo' => 'Notas', 'arquivo' => 'notas', 'total' => 'Nota Total'],
            'somente_pontos' => ['titulo' => 'Pontos', 'arquivo' => 'pontos', 'total' => 'Total de Pontos'],
            'completo'       => ['titulo' => 'Notas e Pontos', 'arquivo' => 'notas_e_pontos', 'total' => 'Total Geral'],
        ];
        $rotulo = $rotulosTipo[$tipo_exibicao];
        $nomeBase = 'relatorio_' . $rotulo['arquivo'] . '_' . preg_replace('/[^a-zA-Z0-9]/', '_', $nome_sala_selecionada);

        if ($acaoPost === 'pdf') {
            $htmlPdf = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 8pt; color: #000000; margin: 0; padding: 10px; }
        h2 { font-size: 12pt; margin-bottom: 5px; color: #263548; }
        p { font-size: 9pt; color: #333333; margin-top: 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; }
        th { background-color: #e2e8f0; font-weight: bold; font-size: 8pt; text-align: center; color: #000000; }
        td { font-size: 7.5pt; color: #000000; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .badge { font-weight: bold; }
        .linha-quebra-sala { background-color: #263548; color: #ffffff; font-weight: bold; font-size: 9pt; padding: 6px; }
    </style>
</head>
<body>
    <h2>Relatório de ' . e($rotulo['titulo']) . ' - ' . e($nome_sala_selecionada) . '</h2>
    <p>Data de Geração: ' . date('d/m/Y H:i') . ' | Total de Alunos: ' . (int) $total_alunos_relatorio . '</p>
    <table>
        <thead>
            <tr>
                <th style="width: 12%;">Código</th>
                <th style="width: 35%;">Nome do Aluno</th>';
            foreach ($divisoes_ativas as $cd) {
                $htmlPdf .= '<th>' . e($cd['codigo']) . '<br><span style="font-weight:normal; font-size:7pt;">(Q' . (int) $cd['questaoInicial'] . '-Q' . (int) $cd['questaoFinal'] . ')</span></th>';
            }
            $htmlPdf .= '<th style="width: 12%;" class="text-right">' . e($rotulo['total']) . '</th>
            </tr>
        </thead>
        <tbody>';

            if (empty($relatorio_geral)) {
                $htmlPdf .= '<tr><td colspan="' . $totalColunas . '" class="text-center">Nenhum registro encontrado.</td></tr>';
            } else {
                foreach ($relatorio_geral as $nomeSalaGrupo => $listaAlunosSala) {
                    $htmlPdf .= '<tr>';
                    $htmlPdf .= '<td colspan="' . $totalColunas . '" class="linha-quebra-sala">SALA / TURMA: ' . e($nomeSalaGrupo) . ' (' . count($listaAlunosSala) . ' Alunos)</td>';
                    $htmlPdf .= '</tr>';

                    foreach ($listaAlunosSala as $rg) {
                        $htmlPdf .= '<tr>';
                        $htmlPdf .= '<td style="color:#000000;">' . e($rg['codigo']) . '</td>';
                        $htmlPdf .= '<td style="color:#000000;">' . e($rg['nome']) . '</td>';
                        foreach ($rg['pontucoes'] as $dadosDisc) {
                            $htmlPdf .= '<td class="text-center">';
                            if ($tipo_exibicao === 'somente_nota') {
                                $htmlPdf .= '<span class="badge" style="font-size:8pt;">' . e(ptFormatarNumero((float) $dadosDisc['nota'])) . '</span>';
                            } elseif ($tipo_exibicao === 'somente_pontos') {
                                $htmlPdf .= '<span class="badge" style="font-size:8pt;">' . (int) $dadosDisc['acertos'] . '/' . (int) $dadosDisc['total_questoes'] . '</span>';
                            } else {
                                $htmlPdf .= '<span class="badge">' . (int) $dadosDisc['acertos'] . '/' . (int) $dadosDisc['total_questoes'] . '</span><br><span style="font-size:6.5pt; color:#444444;">Nota: ' . e(ptFormatarNumero((float) $dadosDisc['nota'])) . '</span>';
                            }
                            $htmlPdf .= '</td>';
                        }
                        if ($tipo_exibicao === 'somente_nota') {
                            $totalPdf = e(ptFormatarNumero((float) $rg['total_nota_geral']));
                        } elseif ($tipo_exibicao === 'somente_pontos') {
                            $totalPdf = (string) (int) $rg['total_geral'];
                        } else {
                            $totalPdf = (int) $rg['total_geral'] . '<br><span style="font-size:6.5pt;">Nota: ' . e(ptFormatarNumero((float) $rg['total_nota_geral'])) . '</span>';
                        }
                        $htmlPdf .= '<td class="text-right" style="font-weight:bold; color:#000000;">' . $totalPdf . '</td>';
                        $htmlPdf .= '</tr>';
                    }
                }
            }

            $htmlPdf .= '</tbody></table></body></html>';

            if (is_file('vendor/autoload.php')) {
                require_once 'vendor/autoload.php';
            } elseif (is_file('../vendor/autoload.php')) {
                require_once '../vendor/autoload.php';
            } elseif (is_file(dirname(__DIR__, 2) . '/vendor/autoload.php')) {
                require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
            }

            if (class_exists('Dompdf\Dompdf')) {
                $dompdf = new Dompdf\Dompdf();
                $dompdf->loadHtml($htmlPdf);
                $dompdf->setPaper('A4', 'portrait');
                $dompdf->render();
                $nomeArq = $nomeBase . '.pdf';
                ptEnviarArquivo((string) $dompdf->output(), $nomeArq, 'application/pdf');
            }

            throw new RuntimeException('A biblioteca Dompdf não foi encontrada no servidor.');
        }

        if ($acaoPost === 'excel') {
            $ultimaColuna = ptColunaLetra($totalColunas);

            $linhas = [
                [['Relatório de ' . $rotulo['titulo'] . ' - ' . $nome_sala_selecionada, 1]],
                [['Data de Geração: ' . date('d/m/Y H:i') . ' | Total de Alunos: ' . (int) $total_alunos_relatorio, 0]],
                [],
            ];
            $mesclagens = ['A1:' . $ultimaColuna . '1', 'A2:' . $ultimaColuna . '2'];

            $cabecalho = [['Código', 2], ['Nome do Aluno', 2]];
            foreach ($divisoes_ativas as $cd) {
                $cabecalho[] = [$cd['codigo'] . "\n(Q" . (int) $cd['questaoInicial'] . '-Q' . (int) $cd['questaoFinal'] . ')', 2];
            }
            $cabecalho[] = [$rotulo['total'], 2];
            $linhas[] = $cabecalho;

            if (empty($relatorio_geral)) {
                $linhas[] = [['Nenhum registro encontrado.', 0]];
            }

            foreach ($relatorio_geral as $nomeSalaGrupo => $listaAlunosSala) {
                $faixa = [['SALA / TURMA: ' . $nomeSalaGrupo . ' (' . count($listaAlunosSala) . ' Alunos)', 3]];
                for ($i = 1; $i < $totalColunas; $i++) {
                    $faixa[] = ['', 3];
                }
                $linhas[] = $faixa;
                $mesclagens[] = 'A' . count($linhas) . ':' . $ultimaColuna . count($linhas);

                foreach ($listaAlunosSala as $rg) {
                    $linha = [[(string) $rg['codigo'], 4], [(string) $rg['nome'], 4]];
                    foreach ($rg['pontucoes'] as $dadosDisc) {
                        if ($tipo_exibicao === 'somente_nota') {
                            $linha[] = [round((float) $dadosDisc['nota'], 2), 7];
                        } elseif ($tipo_exibicao === 'somente_pontos') {
                            $linha[] = [(int) $dadosDisc['acertos'], 6];
                        } else {
                            $linha[] = [(int) $dadosDisc['acertos'] . '/' . (int) $dadosDisc['total_questoes'] . "\nNota: " . ptFormatarNumero((float) $dadosDisc['nota']), 5];
                        }
                    }
                    if ($tipo_exibicao === 'somente_nota') {
                        $linha[] = [round((float) $rg['total_nota_geral'], 2), 9];
                    } elseif ($tipo_exibicao === 'somente_pontos') {
                        $linha[] = [(int) $rg['total_geral'], 8];
                    } else {
                        $linha[] = [(int) $rg['total_geral'] . "\nNota: " . ptFormatarNumero((float) $rg['total_nota_geral']), 10];
                    }
                    $linhas[] = $linha;
                }
            }

            $larguras = array_merge([14, 45], array_fill(0, count($divisoes_ativas), 14), [17]);

            ptEnviarArquivo(
                ptGerarXlsx($linhas, $larguras, $mesclagens),
                $nomeBase . '.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            );
        }

        $mensagem_feedback = 'Relatório geral gerado com sucesso!';
        $tipo_alerta = 'toast';
    } catch (Throwable $erro) {
        error_log('pontuacao processar: ' . $erro->getMessage());
        if ($acaoPost === 'pdf' || $acaoPost === 'excel') {
            ptResponderJson(['sucesso' => false, 'mensagem' => $erro->getMessage()]);
        }
        $mensagem_feedback = $erro->getMessage();
        $tipo_alerta = 'error';
    }
}

$endpointAjaxPhp = 'blank.php?pagina=simulados/pontuacao';
$temPeriodo = ($periodo_selecionado !== '' && (int) $periodo_selecionado > 0);
$temCelula  = ($celula_selecionada !== '' && (int) $celula_selecionada > 0);
?>
<link rel="stylesheet" href="<?= e(assetPontuacao('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetPontuacao('estilos/pontuacao.css')) ?>">

<style>
  .tabela-pontuacao tbody td.col-codigo-preto,
  .tabela-pontuacao tbody td.col-nome-preto {
    color: #000000 !important;
    font-weight: 500;
  }
</style>

<?php if ($mensagem_feedback !== ''): ?>
  <div id="flashPontuacaoData" hidden
       data-tipo="<?= e($tipo_alerta) ?>"
       data-titulo="<?= e($tipo_alerta === 'error' ? 'Erro!' : 'Sucesso!') ?>"
       data-texto="<?= e($mensagem_feedback) ?>"></div>
<?php endif; ?>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">pontuacao</span>
</nav>

<section class="card-principal">
  <div class="disc-toolbar">
    <div>
      <div class="card-title">Relatório de Pontuação por Concurso</div>
      <div class="card-note">
        Calcula acertos por divisão e o total geral de acertos nas disciplinas no intervalo <code>questaoInicial..questaoFinal</code>
      </div>
    </div>
  </div>

  <form method="post" action="<?= e($endpointAjaxPhp) ?>" id="formPontuacaoGeral">
    <div class="filtros-grid">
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
        <select name="celula_id" id="selectCelulaId" required <?= !$temPeriodo ? 'disabled' : '' ?>>
          <option value=""><?= !$temPeriodo ? 'Aguardando período...' : 'Selecione a célula...' ?></option>
          <?php foreach ($lista_celulas as $c): ?>
            <option value="<?= e($c['id']) ?>" <?= (string) $c['id'] === $celula_selecionada ? 'selected' : '' ?>>
              <?= e($c['descricao']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="campo-filtro">
        <i class="ti ti-file-text" aria-hidden="true"></i>
        <select name="concurso_id" id="selectConcursoId" required <?= (!($temPeriodo && $temCelula)) ? 'disabled' : '' ?>>
          <option value=""><?= (!($temPeriodo && $temCelula)) ? 'Aguardando período e célula...' : 'Selecione a prova...' ?></option>
          <?php foreach ($lista_concursos as $co): ?>
            <option value="<?= e($co['id']) ?>" <?= (string) $co['id'] === $concurso_selecionado ? 'selected' : '' ?>>
              <?= e($co['rotulo'] ?? $co['descricao']) ?> (#<?= e($co['id']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="campo-filtro">
        <i class="ti ti-stack-2" aria-hidden="true"></i>
        <select name="serie_id" id="selectSerieId" <?= !$temCelula ? 'disabled' : '' ?>>
          <option value=""><?= !$temCelula ? 'Aguardando célula...' : 'Todas as séries...' ?></option>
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
          <option value=""><?= !$temCelula ? 'Aguardando célula...' : 'Selecione a turma...' ?></option>
          <?php if ($temCelula): ?>
            <option value="__TODAS__" <?= '__TODAS__' === $sala_selecionada ? 'selected' : '' ?>>TRAZER TODAS AS TURMAS</option>
          <?php endif; ?>
          <?php foreach ($lista_salas as $s): ?>
            <option value="<?= e($s['id']) ?>" <?= (string) $s['id'] === $sala_selecionada ? 'selected' : '' ?>>
              <?= e((string) ($s['gstp'] ?? '')) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <div class="filtros-acoes">
        <button type="submit" name="visualizar_tela" value="1" class="btn-primary">
          <i class="ti ti-table" aria-hidden="true"></i> Visualizar na Tela
        </button>
        <a href="<?= e($endpointAjaxPhp) ?>" class="btn-ghost">Limpar</a>
      </div>
    </div>

    <div class="divisoes-painel" id="painelDivisoesConcurso">
      <div class="divisoes-cabecalho">
        <span class="divisoes-titulo">
          <i class="ti ti-list-check" aria-hidden="true"></i>
          Divisões da Prova (Tabela <code>divisoes</code> · Código de <code>disciplinas</code>)
        </span>
      </div>

      <div class="divisoes-grid" id="gradeDivisoesResumo">
        <?php if (empty($divisoes_ativas)): ?>
          <p class="card-note">Selecione um período, célula e prova para visualizar as divisões, intervalos de questões e valores cadastrados.</p>
        <?php else: ?>
          <?php foreach ($divisoes_ativas as $d): ?>
            <div class="divisao-chip">
              <span class="divisao-codigo"><?= e($d['codigo']) ?></span>
              <span class="divisao-info">Q<?= (int) $d['questaoInicial'] ?> a Q<?= (int) $d['questaoFinal'] ?> · Valor/Q: <strong><?= e(ptFormatarNumero((float) $d['valor'])) ?></strong></span>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </form>

  <?php if (is_array($relatorio_geral)):
    $totalColunasTela = 3 + count($divisoes_ativas);
  ?>
    <div class="relatorio-bloco">
      <div class="relatorio-topo">
        <div>
          <div class="card-title">Listagem na Tela — <?= e($nome_sala_selecionada) ?></div>
          <div class="card-note">Gerado em <?= date('d/m/Y H:i') ?> · <?= (int) $total_alunos_relatorio ?> aluno(s)</div>
        </div>
        <div class="filtros-acoes">
          <button type="button" class="btn-ghost" id="btnExportarExcel">
            <i class="ti ti-file-spreadsheet" aria-hidden="true"></i> Baixar Excel
          </button>
          <button type="button" class="btn-primary" id="btnExportarPdf">
            <i class="ti ti-file-type-pdf" aria-hidden="true"></i> Baixar PDF
          </button>
        </div>
      </div>

      <div class="tabela-scroll">
        <table class="tabela-pontuacao">
          <thead>
            <tr>
              <th>Código</th>
              <th>Nome do Aluno</th>
              <?php foreach ($divisoes_ativas as $cd): ?>
                <th class="col-centro">
                  <?= e($cd['codigo']) ?>
                  <span class="sub-cabecalho">(Q<?= (int) $cd['questaoInicial'] ?>–Q<?= (int) $cd['questaoFinal'] ?>)</span>
                </th>
              <?php endforeach; ?>
              <th class="col-direita">Total Geral</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($relatorio_geral)): ?>
              <tr>
                <td colspan="<?= $totalColunasTela ?>" class="col-centro card-note">Nenhum registro encontrado para os filtros selecionados.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($relatorio_geral as $nomeSalaGrupo => $listaAlunosGrupo): ?>
                <tr class="linha-sala">
                  <td colspan="<?= $totalColunasTela ?>">
                    SALA / TURMA: <?= e($nomeSalaGrupo) ?> (<?= count($listaAlunosGrupo) ?> Alunos)
                  </td>
                </tr>
                <?php foreach ($listaAlunosGrupo as $rg): ?>
                  <tr>
                    <td class="col-mono col-codigo-preto" style="color: #000000;"><?= e($rg['codigo']) ?></td>
                    <td class="col-nome-preto" style="color: #000000;"><?= e($rg['nome']) ?></td>
                    <?php foreach ($rg['pontucoes'] as $dadosDisc): ?>
                      <td class="col-centro">
                        <span class="nota-celula">
                          <strong><?= (int) $dadosDisc['acertos'] ?>/<?= (int) $dadosDisc['total_questoes'] ?></strong>
                          <small>Nota: <?= e(ptFormatarNumero((float) $dadosDisc['nota'])) ?></small>
                        </span>
                      </td>
                    <?php endforeach; ?>
                    <td class="col-direita">
                      <span class="total-badge"><?= (int) $rg['total_geral'] ?></span>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</section>

<script>
window.__PONTUACAO_CONFIG__ = {
  endpointAjax: <?= json_encode($endpointAjaxPhp, JSON_UNESCAPED_UNICODE) ?>,
  periodoSelecionado: <?= json_encode($periodo_selecionado, JSON_UNESCAPED_UNICODE) ?>,
  celulaSelecionada: <?= json_encode($celula_selecionada, JSON_UNESCAPED_UNICODE) ?>,
  concursoSelecionado: <?= json_encode($concurso_selecionado, JSON_UNESCAPED_UNICODE) ?>,
  serieSelecionada: <?= json_encode($serie_selecionada, JSON_UNESCAPED_UNICODE) ?>,
  salaSelecionada: <?= json_encode($sala_selecionada, JSON_UNESCAPED_UNICODE) ?>
};
</script>
<script src="<?= e(assetPontuacao('scripts/pontuacao.js')) ?>"></script>