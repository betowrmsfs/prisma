<?php
/**
 * PRISMA - Gráfico de Barras com Média do Aluno, Linha Conectando os Pontos da Média da Sala,
 * % Acima/Abaixo, Classificação Geral (Badges) e Classificação por Disciplina (Gráfico + Painel Lateral)
 * Caminho: /prisma/paginas/pedagogico/grafRadar.php
 */

if (!isset($pdo)) {
    if (file_exists(__DIR__ . '/../../includes/conexao.php')) {
        require_once __DIR__ . '/../../includes/conexao.php';
    } elseif (file_exists('includes/conexao.php')) {
        require_once 'includes/conexao.php';
    }
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

if (!function_exists('eRadar')) {
    function eRadar($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetRadar')) {
    function assetRadar(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('colunasTabelaRadar')) {
    function colunasTabelaRadar(PDO $pdo, string $tabela): array {
        static $cache = [];
        if (isset($cache[$tabela])) {
            return $cache[$tabela];
        }
        $cols = [];
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM `{$tabela}`");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (!empty($row['Field'])) {
                    $cols[strtolower((string) $row['Field'])] = (string) $row['Field'];
                }
            }
        } catch (Throwable $e) {
            error_log("grafRadar SHOW COLUMNS {$tabela}: " . $e->getMessage());
        }
        $cache[$tabela] = $cols;
        return $cols;
    }
}

if (!function_exists('extrairPrefixoSerieRadar')) {
    /**
     * Ex.: "5401A" -> "5401" | "5401" -> "5401" | "1º Ano A - 5401A" -> "5401"
     */
    function extrairPrefixoSerieRadar(string $identificadorSala): string {
        $limpo = trim($identificadorSala);
        if ($limpo === '') {
            return '';
        }
        if (preg_match('/(\d{3,})[A-Za-z]?$/', $limpo, $m)) {
            return (string) $m[1];
        }
        if (preg_match('/^([A-Za-z]*\d+)/', $limpo, $m)) {
            $base = (string) $m[1];
            if (preg_match('/^(\d+)[A-Za-z]+$/', $base, $m2)) {
                return (string) $m2[1];
            }
            return $base;
        }
        return $limpo;
    }
}

if (!function_exists('calcularRankingComEmpateRadar')) {
    /**
     * Recebe lista ordenada DESC de ['aluno_id' => int, 'media' => float].
     * Retorna ['posicao' => int|null, 'total' => int, 'empatados_outros' => int].
     */
    function calcularRankingComEmpateRadar(array $listaOrdenada, int $alunoAlvoId): array {
        $total = count($listaOrdenada);
        if ($total === 0 || $alunoAlvoId <= 0) {
            return ['posicao' => null, 'total' => $total, 'empatados_outros' => 0];
        }

        $posicaoAlvo = null;
        $notaAlvo    = null;
        $posAtual    = 0;
        $notaAnt     = null;

        foreach ($listaOrdenada as $idx => $item) {
            $med = (float) ($item['media'] ?? 0.0);
            if ($notaAnt === null || abs($med - $notaAnt) > 0.0001) {
                $posAtual = $idx + 1;
                $notaAnt  = $med;
            }
            if ((int) ($item['aluno_id'] ?? 0) === $alunoAlvoId) {
                $posicaoAlvo = $posAtual;
                $notaAlvo    = $med;
                break;
            }
        }

        if ($posicaoAlvo === null || $notaAlvo === null) {
            return ['posicao' => null, 'total' => $total, 'empatados_outros' => 0];
        }

        $mesmaNotaCount = 0;
        foreach ($listaOrdenada as $item) {
            $med = (float) ($item['media'] ?? 0.0);
            if (abs($med - $notaAlvo) <= 0.0001) {
                $mesmaNotaCount++;
            }
        }

        $empatadosOutros = max(0, $mesmaNotaCount - 1);

        return [
            'posicao'          => $posicaoAlvo,
            'total'            => $total,
            'empatados_outros' => $empatadosOutros
        ];
    }
}

if (!function_exists('formatarTextoEmpateRadar')) {
    function formatarTextoEmpateRadar(int $empatadosOutros): string {
        if ($empatadosOutros <= 0) {
            return '';
        }
        return ' (empatado com ' . $empatadosOutros . ' ' . ($empatadosOutros === 1 ? 'outro aluno' : 'outros alunos') . ')';
    }
}

$colsNotas = colunasTabelaRadar($pdo, 'notas');
$colsSdp   = colunasTabelaRadar($pdo, 'sala_disc_prof');
$colsDisc  = colunasTabelaRadar($pdo, 'disciplinas');
$colsSalas = colunasTabelaRadar($pdo, 'salas');
$colsAluno = colunasTabelaRadar($pdo, 'alunos');
$colsAlSal = colunasTabelaRadar($pdo, 'alunos_sala');
$colsPer   = colunasTabelaRadar($pdo, 'periodos');

$colNotaSala  = $colsNotas['sala'] ?? 'sala';
$colNotaAluno = $colsNotas['aluno'] ?? 'aluno';
$colNotaValor = $colsNotas['nota'] ?? 'nota';

$colSdpId   = $colsSdp['id'] ?? 'id';
$colSdpSala = $colsSdp['sala'] ?? 'sala';
$colSdpDisc = $colsSdp['disciplina'] ?? 'disciplina';
$colSdpPer  = $colsSdp['periodo'] ?? null;

$colDiscId    = $colsDisc['id'] ?? 'ID';
$colDiscNome  = $colsDisc['nome'] ?? (isset($colsDisc['descricao']) ? $colsDisc['descricao'] : 'nome');
$colDiscSigla = $colsDisc['sigla'] ?? (isset($colsDisc['codigo']) ? $colsDisc['codigo'] : null);

$colSalaId     = $colsSalas['id'] ?? 'id';
$colSalaGstp   = $colsSalas['gstp'] ?? (isset($colsSalas['descricao']) ? $colsSalas['descricao'] : (isset($colsSalas['nome']) ? $colsSalas['nome'] : 'id'));
$colSalaCodigo = $colsSalas['codigo'] ?? null;
$colSalaTurno  = $colsSalas['turno'] ?? null;

$colAlunoId     = $colsAluno['id'] ?? 'id';
$colAlunoNome   = $colsAluno['nome'] ?? 'nome';
$colAlunoCodigo = $colsAluno['codigo'] ?? null;

$colAlSalAluno = $colsAlSal['aluno'] ?? 'Aluno';
$colAlSalSala  = $colsAlSal['sala'] ?? 'Sala';

$colPerId        = $colsPer['id'] ?? 'id';
$colPerSigla     = $colsPer['sigla'] ?? null;
$colPerDescricao = $colsPer['descricao'] ?? (isset($colsPer['nome']) ? $colsPer['nome'] : 'id');

$filtro_sala    = max(0, (int) ($_GET['filtro_sala'] ?? 0));
$filtro_periodo = max(0, (int) ($_GET['filtro_periodo'] ?? 0));
$filtro_aluno   = max(0, (int) ($_GET['filtro_aluno'] ?? 0));

/* 1. Salas disponíveis */
$salas_lista = [];
try {
    $exprCodSala = $colSalaCodigo ? "COALESCE(s.`{$colSalaCodigo}`, '')" : "''";
    $sqlSalasComNotas = "
        SELECT DISTINCT s.`{$colSalaId}` AS id,
               s.`{$colSalaGstp}` AS gstp,
               {$exprCodSala} AS codigo_sala"
               . ($colSalaTurno ? ", s.`{$colSalaTurno}` AS turno" : ", '' AS turno") . "
          FROM `salas` s
    INNER JOIN `sala_disc_prof` sdp ON sdp.`{$colSdpSala}` = s.`{$colSalaId}`
    INNER JOIN `notas` n ON n.`{$colNotaSala}` = sdp.`{$colSdpId}`
         WHERE n.`{$colNotaValor}` IS NOT NULL
      ORDER BY s.`{$colSalaGstp}` ASC, s.`{$colSalaId}` ASC
    ";
    $salas_lista = $pdo->query($sqlSalasComNotas)->fetchAll(PDO::FETCH_ASSOC);

    if (empty($salas_lista)) {
        $sqlTodasSalas = "
            SELECT s.`{$colSalaId}` AS id,
                   s.`{$colSalaGstp}` AS gstp,
                   {$exprCodSala} AS codigo_sala"
                   . ($colSalaTurno ? ", s.`{$colSalaTurno}` AS turno" : ", '' AS turno") . "
              FROM `salas` s
          ORDER BY s.`{$colSalaGstp}` ASC, s.`{$colSalaId}` ASC
        ";
        $salas_lista = $pdo->query($sqlTodasSalas)->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    error_log('grafRadar salas: ' . $e->getMessage());
}

if ($filtro_sala <= 0 && !empty($salas_lista)) {
    $filtro_sala = (int) $salas_lista[0]['id'];
}

$prefixoSerieAtual = '';
$rotuloSalaAtual   = '';
foreach ($salas_lista as $sl) {
    if ((int) $sl['id'] === $filtro_sala) {
        $rotuloSalaAtual = (string) ($sl['gstp'] ?? '');
        $codBaseSala = trim((string) ($sl['codigo_sala'] ?? ''));
        $prefixoSerieAtual = extrairPrefixoSerieRadar($codBaseSala !== '' ? $codBaseSala : $rotuloSalaAtual);
        break;
    }
}

/* 2. Períodos disponíveis */
$periodos_lista = [];
if (!empty($colsPer)) {
    try {
        $exprPerLabel = ($colPerSigla && $colPerDescricao && $colPerSigla !== $colPerDescricao)
            ? "CONCAT(COALESCE(p.`{$colPerSigla}`, ''), ' - ', COALESCE(p.`{$colPerDescricao}`, ''))"
            : "COALESCE(p.`{$colPerDescricao}`, p.`{$colPerId}`)";

        $sqlPer = "SELECT p.`{$colPerId}` AS id, {$exprPerLabel} AS label FROM `periodos` p ORDER BY p.`{$colPerId}` ASC";
        $periodos_lista = $pdo->query($sqlPer)->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('grafRadar periodos: ' . $e->getMessage());
    }
}

/* 3. Alunos da sala (apenas com nota lançada, com fallback para alunos_sala) */
$alunos_lista = [];
if ($filtro_sala > 0) {
    try {
        $exprCodAluno = $colAlunoCodigo ? "COALESCE(a.`{$colAlunoCodigo}`, '')" : "''";
        $sqlAlunosNotas = "
            SELECT DISTINCT a.`{$colAlunoId}` AS id,
                   {$exprCodAluno} AS codigo,
                   a.`{$colAlunoNome}` AS nome
              FROM `alunos` a
        INNER JOIN `notas` n ON n.`{$colNotaAluno}` = a.`{$colAlunoId}`
        INNER JOIN `sala_disc_prof` sdp ON sdp.`{$colSdpId}` = n.`{$colNotaSala}`
             WHERE sdp.`{$colSdpSala}` = :sala_id
               AND n.`{$colNotaValor}` IS NOT NULL
          ORDER BY a.`{$colAlunoNome}` ASC, a.`{$colAlunoId}` ASC
        ";
        $stmtAlNotas = $pdo->prepare($sqlAlunosNotas);
        $stmtAlNotas->execute([':sala_id' => $filtro_sala]);
        $alunos_lista = $stmtAlNotas->fetchAll(PDO::FETCH_ASSOC);

        if (empty($alunos_lista) && !empty($colsAlSal)) {
            $sqlAlunosSala = "
                SELECT DISTINCT a.`{$colAlunoId}` AS id,
                       {$exprCodAluno} AS codigo,
                       a.`{$colAlunoNome}` AS nome
                  FROM `alunos` a
            INNER JOIN `alunos_sala` als ON als.`{$colAlSalAluno}` = a.`{$colAlunoId}`
                 WHERE als.`{$colAlSalSala}` = :sala_id
              ORDER BY a.`{$colAlunoNome}` ASC, a.`{$colAlunoId}` ASC
            ";
            $stmtAlSala = $pdo->prepare($sqlAlunosSala);
            $stmtAlSala->execute([':sala_id' => $filtro_sala]);
            $alunos_lista = $stmtAlSala->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Throwable $e) {
        error_log('grafRadar alunos: ' . $e->getMessage());
    }
}

$idsAlunos = array_map('intval', array_column($alunos_lista, 'id'));
if (!empty($idsAlunos) && !in_array($filtro_aluno, $idsAlunos, true)) {
    $filtro_aluno = (int) $idsAlunos[0];
} elseif (empty($idsAlunos)) {
    $filtro_aluno = 0;
}

$nome_aluno_atual = '';
foreach ($alunos_lista as $al) {
    if ((int) $al['id'] === $filtro_aluno) {
        $nome_aluno_atual = (string) $al['nome'];
        break;
    }
}

/* 4. Cálculo A (Geral / Badges) e Cálculo B (Por Disciplina / Gráfico) */
$labels_disciplinas  = [];
$nomes_disciplinas   = [];
$notas_aluno_barras  = [];
$medias_sala_linha   = [];
$medias_serie_linha  = [];
$percentuais_dif     = [];
$posicoes_sala_disc  = [];
$totais_sala_disc    = [];
$empates_sala_disc   = [];
$posicoes_serie_disc = [];
$totais_serie_disc   = [];
$empates_serie_disc  = [];

$media_sala_geral    = 0.0;
$media_serie_geral   = 0.0;
$media_aluno_geral   = 0.0;
$posicao_geral_sala  = null;
$total_geral_sala    = 0;
$empates_geral_sala  = 0;
$posicao_geral_serie = null;
$total_geral_serie   = 0;
$empates_geral_serie = 0;

if ($filtro_sala > 0 && $filtro_aluno > 0) {
    try {
        $wherePeriodo = ($filtro_periodo > 0 && $colSdpPer) ? " AND sdp.`{$colSdpPer}` = :periodo_id" : "";
        $exprRotuloDisc = $colDiscSigla
            ? "COALESCE(NULLIF(TRIM(d.`{$colDiscSigla}`), ''), d.`{$colDiscNome}`)"
            : "d.`{$colDiscNome}`";

        $sqlDisciplinas = "
            SELECT
                d.`{$colDiscId}` AS disciplina_id,
                d.`{$colDiscNome}` AS disciplina_nome,
                {$exprRotuloDisc} AS rotulo_eixo,
                ROUND(AVG(n.`{$colNotaValor}`), 2) AS media_sala,
                ROUND(AVG(CASE WHEN n.`{$colNotaAluno}` = :aluno_id THEN n.`{$colNotaValor}` ELSE NULL END), 2) AS nota_aluno
            FROM `sala_disc_prof` sdp
            INNER JOIN `disciplinas` d ON d.`{$colDiscId}` = sdp.`{$colSdpDisc}`
            INNER JOIN `notas` n ON n.`{$colNotaSala}` = sdp.`{$colSdpId}`
            WHERE sdp.`{$colSdpSala}` = :sala_id
              AND n.`{$colNotaValor}` IS NOT NULL
              {$wherePeriodo}
            GROUP BY d.`{$colDiscId}`, d.`{$colDiscNome}`" . ($colDiscSigla ? ", d.`{$colDiscSigla}`" : "") . "
            ORDER BY d.`{$colDiscNome}` ASC
        ";

        $params = [
            ':aluno_id' => $filtro_aluno,
            ':sala_id'  => $filtro_sala
        ];
        if ($filtro_periodo > 0 && $colSdpPer) {
            $params[':periodo_id'] = $filtro_periodo;
        }

        $stmtDisc = $pdo->prepare($sqlDisciplinas);
        $stmtDisc->execute($params);
        $rows = $stmtDisc->fetchAll(PDO::FETCH_ASSOC);

        $usouPeriodo = ($filtro_periodo > 0 && $colSdpPer && !empty($rows));
        if (empty($rows) && $filtro_periodo > 0 && $colSdpPer) {
            $sqlSemPer = "
                SELECT
                    d.`{$colDiscId}` AS disciplina_id,
                    d.`{$colDiscNome}` AS disciplina_nome,
                    {$exprRotuloDisc} AS rotulo_eixo,
                    ROUND(AVG(n.`{$colNotaValor}`), 2) AS media_sala,
                    ROUND(AVG(CASE WHEN n.`{$colNotaAluno}` = :aluno_id THEN n.`{$colNotaValor}` ELSE NULL END), 2) AS nota_aluno
                FROM `sala_disc_prof` sdp
                INNER JOIN `disciplinas` d ON d.`{$colDiscId}` = sdp.`{$colSdpDisc}`
                INNER JOIN `notas` n ON n.`{$colNotaSala}` = sdp.`{$colSdpId}`
                WHERE sdp.`{$colSdpSala}` = :sala_id
                  AND n.`{$colNotaValor}` IS NOT NULL
                GROUP BY d.`{$colDiscId}`, d.`{$colDiscNome}`" . ($colDiscSigla ? ", d.`{$colDiscSigla}`" : "") . "
                ORDER BY d.`{$colDiscNome}` ASC
            ";
            $stmtSemPer = $pdo->prepare($sqlSemPer);
            $stmtSemPer->execute([
                ':aluno_id' => $filtro_aluno,
                ':sala_id'  => $filtro_sala
            ]);
            $rows = $stmtSemPer->fetchAll(PDO::FETCH_ASSOC);
        }

        $wherePerRank = $usouPeriodo ? " AND sdp.`{$colSdpPer}` = :periodo_id" : "";
        $paramsRankSala = [':sala_id' => $filtro_sala];
        if ($usouPeriodo) {
            $paramsRankSala[':periodo_id'] = $filtro_periodo;
        }

        /* [CÁLCULO A - GERAL NA SALA] */
        $sqlMediasGeraisSala = "
            SELECT sub.aluno_id,
                   ROUND(sub.soma_notas / sub.qtd_notas, 4) AS media
              FROM (
                    SELECT n.`{$colNotaAluno}` AS aluno_id,
                           SUM(n.`{$colNotaValor}`) AS soma_notas,
                           COUNT(n.`{$colNotaValor}`) AS qtd_notas
                      FROM `sala_disc_prof` sdp
                INNER JOIN `notas` n ON n.`{$colNotaSala}` = sdp.`{$colSdpId}`
                     WHERE sdp.`{$colSdpSala}` = :sala_id
                       AND n.`{$colNotaValor}` IS NOT NULL
                       {$wherePerRank}
                  GROUP BY n.`{$colNotaAluno}`
                    HAVING COUNT(n.`{$colNotaValor}`) > 0
                   ) sub
          ORDER BY media DESC
        ";
        $stmtMedGeraisSala = $pdo->prepare($sqlMediasGeraisSala);
        $stmtMedGeraisSala->execute($paramsRankSala);
        $rankGeralSala = $stmtMedGeraisSala->fetchAll(PDO::FETCH_ASSOC);

        $resSalaGeral       = calcularRankingComEmpateRadar($rankGeralSala, $filtro_aluno);
        $posicao_geral_sala = $resSalaGeral['posicao'];
        $total_geral_sala   = $resSalaGeral['total'];
        $empates_geral_sala = $resSalaGeral['empatados_outros'];

        foreach ($rankGeralSala as $rgs) {
            if ((int) $rgs['aluno_id'] === $filtro_aluno) {
                $media_aluno_geral = round((float) $rgs['media'], 2);
                break;
            }
        }

        /* [CÁLCULO B - POR DISCIPLINA NA SALA] */
        $sqlNotasSalaDisc = "
            SELECT sdp.`{$colSdpDisc}` AS disciplina_id,
                   n.`{$colNotaAluno}` AS aluno_id,
                   ROUND(AVG(n.`{$colNotaValor}`), 4) AS media
              FROM `sala_disc_prof` sdp
        INNER JOIN `notas` n ON n.`{$colNotaSala}` = sdp.`{$colSdpId}`
             WHERE sdp.`{$colSdpSala}` = :sala_id
               AND n.`{$colNotaValor}` IS NOT NULL
               {$wherePerRank}
          GROUP BY sdp.`{$colSdpDisc}`, n.`{$colNotaAluno}`
          ORDER BY sdp.`{$colSdpDisc}` ASC, media DESC
        ";
        $stmtNotasSalaDisc = $pdo->prepare($sqlNotasSalaDisc);
        $stmtNotasSalaDisc->execute($paramsRankSala);

        $agrupSalaDisc = [];
        foreach ($stmtNotasSalaDisc->fetchAll(PDO::FETCH_ASSOC) as $rd) {
            $dId = (int) $rd['disciplina_id'];
            $agrupSalaDisc[$dId][] = [
                'aluno_id' => (int) $rd['aluno_id'],
                'media'    => (float) $rd['media']
            ];
        }

        /* [CÁLCULO A & B - SÉRIE] */
        $agrupSerieDisc     = [];
        $mapaMediaSerieDisc = [];

        if ($prefixoSerieAtual !== '') {
            $exprFiltroPrefixo = $colSalaCodigo
                ? "(s.`{$colSalaGstp}` LIKE :prefixo_gstp OR s.`{$colSalaCodigo}` LIKE :prefixo_cod)"
                : "s.`{$colSalaGstp}` LIKE :prefixo_gstp";

            $paramsSerie = [
                ':prefixo_gstp' => $prefixoSerieAtual . '%'
            ];
            if ($colSalaCodigo) {
                $paramsSerie[':prefixo_cod'] = $prefixoSerieAtual . '%';
            }
            if ($usouPeriodo) {
                $paramsSerie[':periodo_id'] = $filtro_periodo;
            }

            $sqlMediasGeraisSerie = "
                SELECT sub.aluno_id,
                       ROUND(sub.soma_notas / sub.qtd_notas, 4) AS media
                  FROM (
                        SELECT n.`{$colNotaAluno}` AS aluno_id,
                               SUM(n.`{$colNotaValor}`) AS soma_notas,
                               COUNT(n.`{$colNotaValor}`) AS qtd_notas
                          FROM `sala_disc_prof` sdp
                    INNER JOIN `salas` s ON s.`{$colSalaId}` = sdp.`{$colSdpSala}`
                    INNER JOIN `notas` n ON n.`{$colNotaSala}` = sdp.`{$colSdpId}`
                         WHERE {$exprFiltroPrefixo}
                           AND n.`{$colNotaValor}` IS NOT NULL
                           {$wherePerRank}
                      GROUP BY n.`{$colNotaAluno}`
                        HAVING COUNT(n.`{$colNotaValor}`) > 0
                       ) sub
              ORDER BY media DESC
            ";
            $stmtMedGeraisSerie = $pdo->prepare($sqlMediasGeraisSerie);
            $stmtMedGeraisSerie->execute($paramsSerie);
            $rankGeralSerie = $stmtMedGeraisSerie->fetchAll(PDO::FETCH_ASSOC);

            $resSerieGeral       = calcularRankingComEmpateRadar($rankGeralSerie, $filtro_aluno);
            $posicao_geral_serie = $resSerieGeral['posicao'];
            $total_geral_serie   = $resSerieGeral['total'];
            $empates_geral_serie = $resSerieGeral['empatados_outros'];

            $sqlNotasSerieDisc = "
                SELECT sdp.`{$colSdpDisc}` AS disciplina_id,
                       n.`{$colNotaAluno}` AS aluno_id,
                       ROUND(AVG(n.`{$colNotaValor}`), 4) AS media
                  FROM `sala_disc_prof` sdp
            INNER JOIN `salas` s ON s.`{$colSalaId}` = sdp.`{$colSdpSala}`
            INNER JOIN `notas` n ON n.`{$colNotaSala}` = sdp.`{$colSdpId}`
                 WHERE {$exprFiltroPrefixo}
                   AND n.`{$colNotaValor}` IS NOT NULL
                   {$wherePerRank}
              GROUP BY sdp.`{$colSdpDisc}`, n.`{$colNotaAluno}`
              ORDER BY sdp.`{$colSdpDisc}` ASC, media DESC
            ";
            $stmtNotasSerieDisc = $pdo->prepare($sqlNotasSerieDisc);
            $stmtNotasSerieDisc->execute($paramsSerie);

            $somaPorDiscSerie = [];
            $qtdPorDiscSerie  = [];
            foreach ($stmtNotasSerieDisc->fetchAll(PDO::FETCH_ASSOC) as $rsd) {
                $dId = (int) $rsd['disciplina_id'];
                $med = (float) $rsd['media'];
                $agrupSerieDisc[$dId][] = [
                    'aluno_id' => (int) $rsd['aluno_id'],
                    'media'    => $med
                ];
                $somaPorDiscSerie[$dId] = ($somaPorDiscSerie[$dId] ?? 0.0) + $med;
                $qtdPorDiscSerie[$dId]  = ($qtdPorDiscSerie[$dId] ?? 0) + 1;
            }

            foreach ($somaPorDiscSerie as $dId => $somaD) {
                $qtdD = $qtdPorDiscSerie[$dId] ?? 0;
                if ($qtdD > 0) {
                    $mapaMediaSerieDisc[$dId] = round($somaD / $qtdD, 2);
                }
            }
        }

        $somaSala  = 0.0;
        $somaSerie = 0.0;

        foreach ($rows as $r) {
            $discId  = (int) $r['disciplina_id'];
            $temNota = ($r['nota_aluno'] !== null && $r['nota_aluno'] !== '');
            $valAl   = $temNota ? round((float) $r['nota_aluno'], 2) : 0.0;
            $valSl   = ($r['media_sala'] !== null) ? round((float) $r['media_sala'], 2) : 0.0;
            $valSr   = $mapaMediaSerieDisc[$discId] ?? $valSl;

            if (!$temNota || $valSl <= 0) {
                $pctDif = 0.0;
            } else {
                $pctDif = round((($valAl - $valSl) / $valSl) * 100, 1);
            }

            if ($temNota) {
                $resSlD   = calcularRankingComEmpateRadar($agrupSalaDisc[$discId] ?? [], $filtro_aluno);
                $posSalaD = $resSlD['posicao'];
                $totSalaD = $resSlD['total'];
                $empSalaD = $resSlD['empatados_outros'];

                $resSrD    = calcularRankingComEmpateRadar($agrupSerieDisc[$discId] ?? [], $filtro_aluno);
                $posSerieD = $resSrD['posicao'];
                $totSerieD = $resSrD['total'];
                $empSerieD = $resSrD['empatados_outros'];
            } else {
                $posSalaD  = null;
                $totSalaD  = count($agrupSalaDisc[$discId] ?? []);
                $empSalaD  = 0;

                $posSerieD = null;
                $totSerieD = count($agrupSerieDisc[$discId] ?? []);
                $empSerieD = 0;
            }

            $labels_disciplinas[]  = (string) ($r['rotulo_eixo'] ?: $r['disciplina_nome']);
            $nomes_disciplinas[]   = (string) ($r['disciplina_nome'] ?: $r['rotulo_eixo']);
            $notas_aluno_barras[]  = $valAl;
            $medias_sala_linha[]   = $valSl;
            $medias_serie_linha[]  = $valSr;
            $percentuais_dif[]     = $pctDif;
            $posicoes_sala_disc[]  = $posSalaD;
            $totais_sala_disc[]    = $totSalaD;
            $empates_sala_disc[]   = $empSalaD;
            $posicoes_serie_disc[] = $posSerieD;
            $totais_serie_disc[]   = $totSerieD;
            $empates_serie_disc[]  = $empSerieD;

            $somaSala  += $valSl;
            $somaSerie += $valSr;
        }

        if (count($rows) > 0) {
            $media_sala_geral  = round($somaSala / count($rows), 2);
            $media_serie_geral = round($somaSerie / count($rows), 2);
        }
    } catch (Throwable $e) {
        error_log('grafRadar calculo: ' . $e->getMessage());
    }
}

$maxEscalaGrafico = 10;
$todosValores = array_merge($notas_aluno_barras, $medias_sala_linha, $medias_serie_linha);
if (!empty($todosValores)) {
    $maiorNota = max($todosValores);
    if ($maiorNota > 10) {
        $maxEscalaGrafico = (int) ceil($maiorNota / 10) * 10;
    }
}

$textoBadgeSalaGeral = '';
if ($posicao_geral_sala !== null) {
    $textoBadgeSalaGeral = 'Geral na Sala: ' . (int) $posicao_geral_sala . 'º de ' . (int) $total_geral_sala . formatarTextoEmpateRadar((int) $empates_geral_sala);
}

$textoBadgeSerieGeral = '';
if ($posicao_geral_serie !== null && $prefixoSerieAtual !== '') {
    $textoBadgeSerieGeral = 'Geral na Série ' . $prefixoSerieAtual . ': ' . (int) $posicao_geral_serie . 'º de ' . (int) $total_geral_serie . formatarTextoEmpateRadar((int) $empates_geral_serie);
}
?>

<link rel="stylesheet" href="<?= eRadar(assetRadar('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= eRadar(assetRadar('estilos/notas.css')) ?>">

<style>
  .grafada-area-grafico {
    padding: 16px;
    background: #f8fafc;
  }

  .grafada-card-grafico {
    background: #0f172a;
    border: 1px solid #1e293b;
    border-radius: 10px;
    padding: 16px;
    box-shadow: 0 8px 20px rgba(15, 23, 42, 0.16);
    color: #f8fafc;
  }

  .grafada-titulo-grafico {
    font-size: 13px;
    font-weight: 700;
    color: #e2e8f0;
    margin-bottom: 14px;
    padding-bottom: 10px;
    border-bottom: 1px solid rgba(148, 163, 184, 0.22);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
  }

  .grafada-badges-grupo {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
  }

  .grafada-posicao-tag {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 11px;
    border-radius: 999px;
    background: rgba(56, 189, 248, 0.16);
    border: 1px solid rgba(56, 189, 248, 0.45);
    color: #7dd3fc;
    font-size: 11.5px;
    font-weight: 700;
  }

  .grafada-serie-tag {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 11px;
    border-radius: 999px;
    background: rgba(167, 139, 250, 0.18);
    border: 1px solid rgba(167, 139, 250, 0.5);
    color: #ddd6fe;
    font-size: 11.5px;
    font-weight: 700;
  }

  .grafada-corpo-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 295px;
    gap: 16px;
    align-items: stretch;
  }

  .grafada-canvas-wrap {
    position: relative;
    height: 460px;
    width: 100%;
    min-width: 0;
  }

  .grafada-legenda-lateral {
    background: #162033;
    border: 1px solid rgba(148, 163, 184, 0.22);
    border-radius: 8px;
    padding: 14px;
    display: flex;
    flex-direction: column;
    gap: 12px;
  }

  .grafada-legenda-cabecalho {
    font-size: 12px;
    font-weight: 700;
    color: #f8fafc;
    padding-bottom: 8px;
    border-bottom: 1px solid rgba(148, 163, 184, 0.2);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 6px;
  }

  .grafada-legenda-dica {
    font-size: 10.5px;
    color: #94a3b8;
    font-weight: 500;
  }

  .grafada-detalhe-disciplina {
    background: rgba(15, 23, 42, 0.65);
    border: 1px solid rgba(148, 163, 184, 0.18);
    border-radius: 8px;
    padding: 12px;
    display: flex;
    flex-direction: column;
    gap: 8px;
  }

  .grafada-detalhe-nome {
    font-size: 13px;
    font-weight: 700;
    color: #7dd3fc;
    line-height: 1.3;
  }

  .grafada-metrica-linha {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 11.5px;
    padding: 4px 0;
    border-bottom: 1px dashed rgba(148, 163, 184, 0.14);
  }

  .grafada-metrica-linha:last-child {
    border-bottom: none;
  }

  .grafada-metrica-rotulo {
    color: #cbd5e1;
  }

  .grafada-metrica-valor {
    font-weight: 700;
    color: #f8fafc;
  }

  .grafada-lista-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: auto;
    padding-top: 8px;
    border-top: 1px solid rgba(148, 163, 184, 0.16);
  }

  .grafada-chip-disc {
    background: rgba(15, 23, 42, 0.7);
    border: 1px solid rgba(148, 163, 184, 0.24);
    color: #e2e8f0;
    border-radius: 6px;
    padding: 4px 8px;
    font-size: 10.5px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
  }

  .grafada-chip-disc:hover,
  .grafada-chip-disc.is-ativa {
    background: rgba(56, 189, 248, 0.22);
    border-color: #38bdf8;
    color: #ffffff;
  }

  @media (max-width: 960px) {
    .grafada-corpo-grid {
      grid-template-columns: 1fr;
    }

    .grafada-canvas-wrap {
      height: 390px;
    }
  }
</style>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">pedagogico</span>
  <span class="sep">/</span>
  <span class="atual">grafRadar.php</span>
</nav>

<section class="card alunos-card">
  <div class="notas-toolbar">
    <div class="notas-toolbar-titulo">
      <div class="card-title">Média do Aluno x Média da Sala</div>
      <div class="card-note">Barras: Média do Aluno · Linha tracejada: Média da Sala ligando os pontos por disciplina</div>
    </div>

    <form method="GET" action="blank.php" class="notas-filtros-form" id="formGrafRadar">
      <input type="hidden" name="pagina" value="pedagogico/grafRadar">

      <div class="notas-filtros-linha notas-filtros-linha-superior">
        <label class="notas-select-campo">
          <i class="ti ti-door" aria-hidden="true"></i>
          <select name="filtro_sala" id="grafada_sala" onchange="this.form.submit()" aria-label="Sala">
            <option value="">-- 1. Escolha a Sala --</option>
            <?php foreach ($salas_lista as $sala):
                $salaId = (int) $sala['id'];
                $rotuloSala = (string) ($sala['gstp'] ?? '');
                if (!empty($sala['turno'])) {
                    $rotuloSala .= ' [' . $sala['turno'] . ']';
                }
            ?>
              <option value="<?= $salaId ?>" <?= ($filtro_sala === $salaId) ? 'selected' : '' ?>>
                <?= eRadar($rotuloSala) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <?php if (!empty($periodos_lista)): ?>
          <label class="notas-select-campo <?= ($filtro_sala <= 0) ? 'is-disabled' : '' ?>">
            <i class="ti ti-calendar-event" aria-hidden="true"></i>
            <select name="filtro_periodo"
                    id="grafada_periodo"
                    class="<?= ($filtro_sala <= 0) ? 'select-disabled' : '' ?>"
                    <?= ($filtro_sala <= 0) ? 'disabled' : '' ?>
                    onchange="this.form.submit()"
                    aria-label="Período">
              <option value="0">-- Todos os Períodos --</option>
              <?php foreach ($periodos_lista as $per):
                  $perId = (int) $per['id'];
              ?>
                <option value="<?= $perId ?>" <?= ($filtro_periodo === $perId) ? 'selected' : '' ?>>
                  <?= eRadar((string) ($per['label'] ?? $perId)) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php endif; ?>

        <label class="notas-select-campo notas-select-sala <?= ($filtro_sala <= 0 || empty($alunos_lista)) ? 'is-disabled' : '' ?>">
          <i class="ti ti-user" aria-hidden="true"></i>
          <select name="filtro_aluno"
                  id="grafada_aluno"
                  class="<?= ($filtro_sala <= 0 || empty($alunos_lista)) ? 'select-disabled' : '' ?>"
                  <?= ($filtro_sala <= 0 || empty($alunos_lista)) ? 'disabled' : '' ?>
                  onchange="this.form.submit()"
                  aria-label="Aluno">
            <?php if (empty($alunos_lista)): ?>
              <option value="">-- Nenhum aluno com nota --</option>
            <?php else: ?>
              <?php foreach ($alunos_lista as $al):
                  $alId = (int) $al['id'];
                  $codAl = trim((string) ($al['codigo'] ?? ''));
                  $nomAl = (string) ($al['nome'] ?? '');
                  $txtAl = ($codAl !== '' ? $codAl . ' - ' : '') . $nomAl;
              ?>
                <option value="<?= $alId ?>" <?= ($filtro_aluno === $alId) ? 'selected' : '' ?>>
                  <?= eRadar($txtAl) ?>
                </option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
        </label>
      </div>
    </form>
  </div>

  <div class="notas-painel">
    <div class="notas-painel-topo">
      <h3 class="notas-painel-titulo">
        <i class="ti ti-chart-bar" aria-hidden="true"></i>
        <?= $nome_aluno_atual !== '' ? eRadar($nome_aluno_atual) : 'Comparativo de Notas' ?>
      </h3>
      <?php if (!empty($labels_disciplinas)): ?>
        <span class="notas-painel-badge">
          Média Geral do Aluno: <?= eRadar(number_format($media_aluno_geral, 2, ',', '.')) ?> · Média da Sala: <?= eRadar(number_format($media_sala_geral, 2, ',', '.')) ?>
        </span>
      <?php endif; ?>
    </div>

    <?php if ($filtro_sala <= 0 || $filtro_aluno <= 0): ?>
      <div class="notas-painel-corpo">
        <div class="alunos-vazio">
          Selecione a Sala e o Aluno para exibir o gráfico.
        </div>
      </div>
    <?php elseif (empty($labels_disciplinas)): ?>
      <div class="notas-painel-corpo">
        <div class="alunos-vazio">
          Nenhuma nota encontrada para esta sala.
        </div>
      </div>
    <?php else: ?>
      <div class="grafada-area-grafico">
        <div class="grafada-card-grafico">
          <div class="grafada-titulo-grafico">
            <span>Média do Aluno (Barras) vs. Média da Sala (Linha Ligando Pontos)</span>
            <div class="grafada-badges-grupo">
              <?php if ($textoBadgeSalaGeral !== ''): ?>
                <span class="grafada-posicao-tag">
                  <?= eRadar($textoBadgeSalaGeral) ?>
                </span>
              <?php endif; ?>
              <?php if ($textoBadgeSerieGeral !== ''): ?>
                <span class="grafada-serie-tag">
                  <?= eRadar($textoBadgeSerieGeral) ?>
                </span>
              <?php endif; ?>
              <span style="font-size:11.5px;color:#fbbf24;">--- Linha tracejada: Média da Sala</span>
            </div>
          </div>

          <div class="grafada-corpo-grid">
            <div class="grafada-canvas-wrap">
              <canvas id="canvasBarraMediaSala"></canvas>
            </div>

            <aside class="grafada-legenda-lateral" aria-label="Detalhes por disciplina">
              <div class="grafada-legenda-cabecalho">
                <span>Detalhes da Disciplina</span>
                <span class="grafada-legenda-dica">Passe o mouse ou clique</span>
              </div>

              <div class="grafada-detalhe-disciplina" id="grafadaDetalheBox">
                <div class="grafada-detalhe-nome" id="grafadaDetNome">-</div>

                <div class="grafada-metrica-linha">
                  <span class="grafada-metrica-rotulo">Média do Aluno</span>
                  <span class="grafada-metrica-valor" id="grafadaDetAluno">-</span>
                </div>

                <div class="grafada-metrica-linha">
                  <span class="grafada-metrica-rotulo">Média da Sala</span>
                  <span class="grafada-metrica-valor" id="grafadaDetSala" style="color:#fbbf24;">-</span>
                </div>

                <div class="grafada-metrica-linha">
                  <span class="grafada-metrica-rotulo">Média da Série</span>
                  <span class="grafada-metrica-valor" id="grafadaDetSerie" style="color:#ddd6fe;">-</span>
                </div>

                <div class="grafada-metrica-linha">
                  <span class="grafada-metrica-rotulo">Vs. Média da Sala</span>
                  <span class="grafada-metrica-valor" id="grafadaDetDif">-</span>
                </div>

                <div class="grafada-metrica-linha">
                  <span class="grafada-metrica-rotulo">Posição na Sala</span>
                  <span class="grafada-metrica-valor" id="grafadaDetPosSala" style="color:#7dd3fc;">-</span>
                </div>

                <div class="grafada-metrica-linha">
                  <span class="grafada-metrica-rotulo">Posição na Série</span>
                  <span class="grafada-metrica-valor" id="grafadaDetPosSerie" style="color:#ddd6fe;">-</span>
                </div>
              </div>

              <div class="grafada-lista-chips" id="grafadaChipsDisciplinas">
                <?php foreach ($labels_disciplinas as $idxDisc => $rotDisc): ?>
                  <button type="button"
                          class="grafada-chip-disc <?= ($idxDisc === 0) ? 'is-ativa' : '' ?>"
                          data-idx="<?= (int) $idxDisc ?>">
                    <?= eRadar($rotDisc) ?>
                  </button>
                <?php endforeach; ?>
              </div>
            </aside>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php if (!empty($labels_disciplinas)): ?>
<script>
(function () {
  function renderizarGrafico() {
    var canvas = document.getElementById('canvasBarraMediaSala');
    if (!canvas || typeof Chart === 'undefined') return;

    var labels         = <?= json_encode($labels_disciplinas, JSON_UNESCAPED_UNICODE) ?>;
    var nomesCompletos = <?= json_encode($nomes_disciplinas, JSON_UNESCAPED_UNICODE) ?>;
    var dadosAluno     = <?= json_encode($notas_aluno_barras) ?>;
    var dadosSala      = <?= json_encode($medias_sala_linha) ?>;
    var dadosSerie     = <?= json_encode($medias_serie_linha) ?>;
    var dadosPct       = <?= json_encode($percentuais_dif) ?>;
    var posSalaDisc    = <?= json_encode($posicoes_sala_disc) ?>;
    var totSalaDisc    = <?= json_encode($totais_sala_disc) ?>;
    var empSalaDisc    = <?= json_encode($empates_sala_disc) ?>;
    var posSerieDisc   = <?= json_encode($posicoes_serie_disc) ?>;
    var totSerieDisc   = <?= json_encode($totais_serie_disc) ?>;
    var empSerieDisc   = <?= json_encode($empates_serie_disc) ?>;
    var prefixoSerie   = <?= json_encode($prefixoSerieAtual, JSON_UNESCAPED_UNICODE) ?>;
    var nomeAlunoCurto = <?= json_encode($nome_aluno_atual !== '' ? $nome_aluno_atual : 'Aluno', JSON_UNESCAPED_UNICODE) ?>;
    var maxEscala      = <?= (int) $maxEscalaGrafico ?>;

    function formatarNota(val) {
      return Number(val || 0).toFixed(2).replace('.', ',');
    }

    function formatarPercentual(pct) {
      var num = Number(pct || 0);
      var txt = Math.abs(num).toFixed(1).replace('.', ',') + '%';
      if (num > 0) return '+' + txt;
      if (num < 0) return '-' + txt;
      return '0,0%';
    }

    function textoEmpateCurto(empCount) {
      var n = Number(empCount || 0);
      if (n <= 0) return '';
      return ' (emp. ' + n + ')';
    }

    function atualizarPainelLateral(idx) {
      if (idx < 0 || idx >= labels.length) return;

      var nomeFull = nomesCompletos[idx] || labels[idx] || 'Disciplina';
      var valAl    = Number(dadosAluno[idx] || 0);
      var valSl    = Number(dadosSala[idx] || 0);
      var valSr    = Number(dadosSerie[idx] || 0);
      var pctNum   = Number(dadosPct[idx] || 0);
      var pSl      = posSalaDisc[idx];
      var tSl      = Number(totSalaDisc[idx] || 0);
      var eSl      = Number(empSalaDisc[idx] || 0);
      var pSr      = posSerieDisc[idx];
      var tSr      = Number(totSerieDisc[idx] || 0);
      var eSr      = Number(empSerieDisc[idx] || 0);

      var elNome     = document.getElementById('grafadaDetNome');
      var elAluno    = document.getElementById('grafadaDetAluno');
      var elSala     = document.getElementById('grafadaDetSala');
      var elSerie    = document.getElementById('grafadaDetSerie');
      var elDif      = document.getElementById('grafadaDetDif');
      var elPosSala  = document.getElementById('grafadaDetPosSala');
      var elPosSerie = document.getElementById('grafadaDetPosSerie');

      if (elNome) elNome.textContent = nomeFull;
      if (elAluno) elAluno.textContent = formatarNota(valAl);
      if (elSala) elSala.textContent = formatarNota(valSl);
      if (elSerie) {
        elSerie.textContent = prefixoSerie ? (formatarNota(valSr) + ' (' + prefixoSerie + '*)') : formatarNota(valSr);
      }

      if (elDif) {
        elDif.textContent = formatarPercentual(pctNum);
        elDif.style.color = pctNum > 0 ? '#4ade80' : (pctNum < 0 ? '#f87171' : '#cbd5e1');
      }

      if (elPosSala) {
        elPosSala.textContent = (pSl !== null && tSl > 0)
          ? (pSl + 'º de ' + tSl + textoEmpateCurto(eSl))
          : '—';
      }

      if (elPosSerie) {
        elPosSerie.textContent = (pSr !== null && tSr > 0)
          ? (pSr + 'º de ' + tSr + textoEmpateCurto(eSr))
          : '—';
      }

      var chips = document.querySelectorAll('#grafadaChipsDisciplinas .grafada-chip-disc');
      chips.forEach(function (btn) {
        var btnIdx = Number(btn.getAttribute('data-idx'));
        btn.classList.toggle('is-ativa', btnIdx === idx);
      });
    }

    var pluginRotulosLimpos = {
      id: 'pluginRotulosLimpos',
      afterDatasetsDraw: function (chart) {
        var ctx = chart.ctx;
        var yScale = chart.scales.y;
        var chartArea = chart.chartArea;
        if (!yScale || !chartArea) return;

        var metaBarras = chart.getDatasetMeta(0);
        var metaLinhaSala = chart.getDatasetMeta(1);
        if (!metaBarras || !metaBarras.data) return;

        ctx.save();

        /* 1. Nota do aluno centralizada na barra e % discreto logo acima do topo da barra */
        metaBarras.data.forEach(function (barElem, index) {
          var valAluno = Number(dadosAluno[index] || 0);
          var pctDif   = Number(dadosPct[index] || 0);
          var yTopo    = barElem.y;
          var yBase    = yScale.getPixelForValue(0);
          var alturaBarra = Math.abs(yBase - yTopo);

          ctx.save();
          ctx.font = '700 11px "Segoe UI", sans-serif';
          ctx.textAlign = 'center';
          ctx.textBaseline = 'middle';
          if (alturaBarra >= 20) {
            ctx.fillStyle = '#ffffff';
            ctx.fillText(formatarNota(valAluno), barElem.x, yTopo + (yBase - yTopo) / 2);
          } else {
            ctx.fillStyle = '#e2e8f0';
            ctx.fillText(formatarNota(valAluno), barElem.x, Math.max(chartArea.top + 10, yTopo - 18));
          }
          ctx.restore();

          ctx.save();
          ctx.font = '700 10px "Segoe UI", sans-serif';
          ctx.textAlign = 'center';
          ctx.textBaseline = 'bottom';
          ctx.fillStyle = pctDif > 0 ? '#4ade80' : (pctDif < 0 ? '#f87171' : '#cbd5e1');
          ctx.fillText(formatarPercentual(pctDif), barElem.x, Math.max(chartArea.top + 10, yTopo - 4));
          ctx.restore();
        });

        /* 2. Média da sala acima do ponto da linha */
        if (metaLinhaSala && metaLinhaSala.data) {
          metaLinhaSala.data.forEach(function (ptElem, index) {
            var valSala = Number(dadosSala[index] || 0);
            ctx.save();
            ctx.font = '700 10px "Segoe UI", sans-serif';
            ctx.fillStyle = '#fbbf24';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'bottom';
            ctx.fillText(formatarNota(valSala), ptElem.x, Math.max(chartArea.top + 10, ptElem.y - 6));
            ctx.restore();
          });
        }

        ctx.restore();
      }
    };

    var graficoInstancia = new Chart(canvas.getContext('2d'), {
      data: {
        labels: labels,
        datasets: [
          {
            type: 'bar',
            label: 'Média do Aluno (' + nomeAlunoCurto + ')',
            data: dadosAluno,
            backgroundColor: 'rgba(56, 189, 248, 0.82)',
            borderColor: '#0284c7',
            borderWidth: 1.5,
            borderRadius: 5,
            barPercentage: 0.58,
            categoryPercentage: 0.74,
            order: 2
          },
          {
            type: 'line',
            label: 'Média da Sala',
            data: dadosSala,
            borderColor: '#fbbf24',
            backgroundColor: '#fbbf24',
            borderWidth: 2.2,
            borderDash: [6, 5],
            pointRadius: 4,
            pointHoverRadius: 6,
            pointBackgroundColor: '#fbbf24',
            pointBorderColor: '#0f172a',
            pointBorderWidth: 1.5,
            fill: false,
            tension: 0.15,
            order: 1
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: {
          mode: 'index',
          intersect: false
        },
        onHover: function (_event, elements) {
          if (elements && elements.length > 0) {
            atualizarPainelLateral(elements[0].index);
          }
        },
        onClick: function (_event, elements) {
          if (elements && elements.length > 0) {
            atualizarPainelLateral(elements[0].index);
          }
        },
        layout: {
          padding: {
            top: 24
          }
        },
        scales: {
          x: {
            ticks: {
              color: '#e2e8f0',
              font: {
                size: 11,
                weight: '600'
              }
            },
            grid: {
              color: 'rgba(148, 163, 184, 0.14)'
            }
          },
          y: {
            min: 0,
            max: maxEscala,
            beginAtZero: true,
            ticks: {
              stepSize: maxEscala === 10 ? 2 : 10,
              color: '#cbd5e1',
              font: { size: 11 }
            },
            grid: {
              color: 'rgba(148, 163, 184, 0.20)'
            }
          }
        },
        plugins: {
          legend: {
            position: 'top',
            labels: {
              color: '#f8fafc',
              usePointStyle: true,
              padding: 16,
              font: { size: 12, weight: '600' }
            }
          },
          tooltip: {
            filter: function (item) {
              return item.datasetIndex === 0;
            },
            callbacks: {
              title: function (items) {
                if (!items || !items.length) return '';
                var idx = items[0].dataIndex;
                return nomesCompletos[idx] || labels[idx] || '';
              },
              label: function (context) {
                var idx = context.dataIndex;
                var valAl = formatarNota(dadosAluno[idx]);
                var valSl = formatarNota(dadosSala[idx]);
                var pctTxt = formatarPercentual(dadosPct[idx]);
                return [
                  'Aluno: ' + valAl + ' (' + pctTxt + ' vs. sala)',
                  'Média da Sala: ' + valSl
                ];
              }
            }
          }
        }
      },
      plugins: [pluginRotulosLimpos]
    });

    document.querySelectorAll('#grafadaChipsDisciplinas .grafada-chip-disc').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var idx = Number(btn.getAttribute('data-idx'));
        atualizarPainelLateral(idx);
        if (graficoInstancia && typeof graficoInstancia.setActiveElements === 'function') {
          graficoInstancia.setActiveElements([
            { datasetIndex: 0, index: idx },
            { datasetIndex: 1, index: idx }
          ]);
          graficoInstancia.update();
        }
      });
    });

    atualizarPainelLateral(0);
  }

  if (typeof Chart !== 'undefined') {
    renderizarGrafico();
  } else {
    var s = document.createElement('script');
    s.src = 'https://cdn.jsdelivr.net/npm/chart.js';
    s.onload = renderizarGrafico;
    document.head.appendChild(s);
  }
})();
</script>
<?php endif; ?>