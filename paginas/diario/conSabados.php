<?php
/**
 * PRISMA - Consulta de dias e feriados por Sala, Período e Disciplina
 * Caminho: /prisma/paginas/diario/conSabados.php (blank.php?pagina=diario/conSabados)
 * Estilos: /prisma/estilos/conSabados.css
 * Scripts: /prisma/scripts/conSabados.js
 * Consulta: dias, feriados e carga horária (tabelas carga_horaria e aulas)
 */

if (!isset($pdo)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetDias')) {
    function assetDias(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('hpEmitirJsonDias')) {
    function hpEmitirJsonDias(array $dados): void {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
        }
        echo '<!--HP_JSON_INI-->'
            . json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)
            . '<!--HP_JSON_FIM-->';
        exit;
    }
}

if (!function_exists('hpIdUsuarioLogadoDias')) {
    /** Id do usuário logado, lido da sessão (aceita as chaves mais comuns). */
    function hpIdUsuarioLogadoDias(): int {
        foreach (['id', 'usuario_id', 'id_usuario', 'user_id', 'usuario_logado_id', 'uid'] as $chave) {
            if (isset($_SESSION[$chave]) && is_numeric($_SESSION[$chave]) && (int) $_SESSION[$chave] > 0) {
                return (int) $_SESSION[$chave];
            }
        }
        foreach (['usuario', 'user', 'usuario_logado', 'login'] as $chave) {
            if (isset($_SESSION[$chave]) && is_array($_SESSION[$chave])) {
                foreach (['id', 'usuario_id', 'id_usuario'] as $sub) {
                    if (isset($_SESSION[$chave][$sub]) && is_numeric($_SESSION[$chave][$sub]) && (int) $_SESSION[$chave][$sub] > 0) {
                        return (int) $_SESSION[$chave][$sub];
                    }
                }
            }
        }
        return 0;
    }
}

if (!function_exists('hpUsuarioEhProfessorDias')) {
    /** O usuário é professor? (usuarios.cargo -> funcoes.id, com funcoes.cargo contendo "professor") */
    function hpUsuarioEhProfessorDias(PDO $pdo, int $usuarioId): bool {
        if ($usuarioId <= 0) {
            return false;
        }
        try {
            $stmt = $pdo->prepare(
                "SELECT f.cargo
                   FROM usuarios u
              LEFT JOIN funcoes f ON f.id = u.cargo
                  WHERE u.id = :id
                  LIMIT 1"
            );
            $stmt->execute([':id' => $usuarioId]);
            $cargo = (string) ($stmt->fetchColumn() ?: '');
            return $cargo !== '' && stripos($cargo, 'professor') !== false;
        } catch (Throwable $erro) {
            error_log('dias: falha ao identificar usuário logado - ' . $erro->getMessage());
            return false;
        }
    }
}

$professorLogadoId = hpIdUsuarioLogadoDias();
$anoAtual          = (int) date('Y');

$turnosDisponiveis = ['Matutino', 'Vespertino', 'Noturno', 'Integral'];

/* Colunas da tabela de feriados (aceita `data` ou `dia` + `mes` [+ `ano`]) */
$colunasFeriados = [];
try {
    foreach ($pdo->query("SHOW COLUMNS FROM feriados")->fetchAll(PDO::FETCH_ASSOC) as $colF) {
        if (!empty($colF['Field'])) {
            $colunasFeriados[] = (string) $colF['Field'];
        }
    }
} catch (Throwable $ignore) {
    $colunasFeriados = [];
}

/** Retorna [ 'Y-m-d' => 'descrição' ] dos feriados entre dois anos. */
$mapaFeriados = function (int $anoIni, int $anoFim) use ($pdo, $colunasFeriados): array {
    $mapa    = [];
    $descSql = in_array('descricao', $colunasFeriados, true) ? ', descricao' : '';
    try {
        if (in_array('data', $colunasFeriados, true)) {
            $st = $pdo->prepare("SELECT data{$descSql} FROM feriados WHERE YEAR(data) BETWEEN :a AND :b");
            $st->execute([':a' => $anoIni, ':b' => $anoFim]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $mapa[substr((string) $f['data'], 0, 10)] = (string) ($f['descricao'] ?? 'Feriado');
            }
        } elseif (in_array('dia', $colunasFeriados, true) && in_array('mes', $colunasFeriados, true)) {
            $temAno = in_array('ano', $colunasFeriados, true);
            $sql    = "SELECT dia, mes" . ($temAno ? ', ano' : '') . $descSql . " FROM feriados"
                    . ($temAno ? " WHERE ano BETWEEN :a AND :b" : '');
            $st = $pdo->prepare($sql);
            $st->execute($temAno ? [':a' => $anoIni, ':b' => $anoFim] : []);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $anos = $temAno ? [(int) $f['ano']] : range($anoIni, $anoFim);
                foreach ($anos as $a) {
                    if (checkdate((int) $f['mes'], (int) $f['dia'], $a)) {
                        $mapa[sprintf('%04d-%02d-%02d', $a, (int) $f['mes'], (int) $f['dia'])] = (string) ($f['descricao'] ?? 'Feriado');
                    }
                }
            }
        }
    } catch (Throwable $ignore) {
        return [];
    }
    return $mapa;
};

/* ==========================================================================
   CARGA HORÁRIA PREVISTA (tabela `carga_horaria`) E DURAÇÃO DAS AULAS (tabela `aulas`)
   --------------------------------------------------------------------------
   Os nomes das colunas de `carga_horaria` são detectados automaticamente.
   Se algum nome for diferente, informe-o abaixo (deixe null para detecção automática).
   ========================================================================== */
$cargaHorariaConfig = [
    'periodo'    => null,   /* ex.: 'periodo'    */
    'disciplina' => null,   /* ex.: 'disciplina' */
    'serie'      => null,   /* ex.: 'serie'      */
    'ano'        => null,   /* ex.: 'ano'        */
    'horas'      => null,   /* ex.: 'carga_horaria' (valor em horas: 80, 66.5 ou "80:00") */
];

if (!function_exists('hpMinutosDeHoraDias')) {
    /** "HH:MM[:SS]" -> minutos */
    function hpMinutosDeHoraDias($valor): int {
        $txt = trim((string) $valor);
        if ($txt === '' || !preg_match('/^(\d{1,3}):(\d{2})(?::(\d{2}))?$/', $txt, $m)) {
            return 0;
        }
        return ((int) $m[1] * 60) + (int) $m[2] + ((int) ($m[3] ?? 0) >= 30 ? 1 : 0);
    }
}

if (!function_exists('hpMinutosDeHorasDias')) {
    /** Valor de carga horária ("80", "66,5" ou "80:00") -> minutos */
    function hpMinutosDeHorasDias($valor): int {
        $txt = trim((string) $valor);
        if ($txt === '') {
            return 0;
        }
        if (strpos($txt, ':') !== false) {
            return hpMinutosDeHoraDias($txt);
        }
        $txt = str_replace(',', '.', $txt);
        return is_numeric($txt) ? (int) round(((float) $txt) * 60) : 0;
    }
}

if (!function_exists('hpFormatarDuracaoDias')) {
    /** minutos -> "12h 30min" */
    function hpFormatarDuracaoDias(int $minutos): string {
        $sinal = $minutos < 0 ? '-' : '';
        $minutos = abs($minutos);
        return $sinal . intdiv($minutos, 60) . 'h ' . str_pad((string) ($minutos % 60), 2, '0', STR_PAD_LEFT) . 'min';
    }
}

if (!function_exists('hpNormalizarTextoDias')) {
    function hpNormalizarTextoDias($valor): string {
        $txt = trim((string) $valor);
        return function_exists('mb_strtolower') ? mb_strtolower($txt, 'UTF-8') : strtolower($txt);
    }
}

/* Duração (em minutos) de cada aula cadastrada em `aulas` (termino - inicio) */
$aulasPorNome  = [];
$aulasPorOrdem = [];
$aulasNomeGeral  = [];
$aulasOrdemGeral = [];
try {
    foreach ($pdo->query("SELECT id, turno, nome, inicio, termino, ordem FROM aulas ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC) as $aulaCad) {
        $segIni = hpMinutosDeHoraDias(substr((string) ($aulaCad['inicio'] ?? ''), 0, 8));
        $segFim = hpMinutosDeHoraDias(substr((string) ($aulaCad['termino'] ?? ''), 0, 8));
        $dur    = max(0, $segFim - $segIni);
        $turnoC = hpNormalizarTextoDias($aulaCad['turno'] ?? '');
        $nomeC  = hpNormalizarTextoDias($aulaCad['nome'] ?? '');
        $ordemC = trim((string) ($aulaCad['ordem'] ?? ''));

        if ($nomeC !== '') {
            $aulasPorNome[$turnoC . '|' . $nomeC] = $aulasPorNome[$turnoC . '|' . $nomeC] ?? $dur;
            $aulasNomeGeral[$nomeC]               = $aulasNomeGeral[$nomeC] ?? $dur;
        }
        if ($ordemC !== '') {
            $aulasPorOrdem[$turnoC . '|' . $ordemC] = $aulasPorOrdem[$turnoC . '|' . $ordemC] ?? $dur;
            $aulasOrdemGeral[$ordemC]               = $aulasOrdemGeral[$ordemC] ?? $dur;
        }
    }
} catch (Throwable $ignore) {
    /* sem tabela `aulas`: durações ficam zeradas */
}

/** Minutos de uma aula lançada (horario_professor.aula + turno) ou null se não houver horário cadastrado. */
$minutosDaAula = function (string $aulaTxt, string $turnoTxt) use ($aulasPorNome, $aulasPorOrdem, $aulasNomeGeral, $aulasOrdemGeral): ?int {
    $turnoN = hpNormalizarTextoDias($turnoTxt);
    $nomeN  = hpNormalizarTextoDias($aulaTxt);
    $ordem  = preg_match('/\d+/', $aulaTxt, $mOrd) ? (string) ((int) $mOrd[0]) : '';

    if (isset($aulasPorNome[$turnoN . '|' . $nomeN])) {
        return $aulasPorNome[$turnoN . '|' . $nomeN];
    }
    if ($ordem !== '' && isset($aulasPorOrdem[$turnoN . '|' . $ordem])) {
        return $aulasPorOrdem[$turnoN . '|' . $ordem];
    }
    if (isset($aulasNomeGeral[$nomeN])) {
        return $aulasNomeGeral[$nomeN];
    }
    if ($ordem !== '' && isset($aulasOrdemGeral[$ordem])) {
        return $aulasOrdemGeral[$ordem];
    }
    return null;
};

/* Colunas de `carga_horaria` */
$colunasCarga = [];
try {
    foreach ($pdo->query("SHOW COLUMNS FROM carga_horaria")->fetchAll(PDO::FETCH_ASSOC) as $colC) {
        if (!empty($colC['Field'])) {
            $colunasCarga[] = (string) $colC['Field'];
        }
    }
} catch (Throwable $ignore) {
    $colunasCarga = [];
}

$resolverColunaCarga = function (?string $configurada, array $candidatas) use ($colunasCarga): ?string {
    if ($configurada !== null && in_array($configurada, $colunasCarga, true)) {
        return $configurada;
    }
    foreach ($candidatas as $cand) {
        foreach ($colunasCarga as $colReal) {
            if (strcasecmp($colReal, $cand) === 0) {
                return $colReal;
            }
        }
    }
    return null;
};

$colCargaPeriodo = $resolverColunaCarga($cargaHorariaConfig['periodo'], ['periodo', 'periodo_id', 'id_periodo']);
$colCargaDisc    = $resolverColunaCarga($cargaHorariaConfig['disciplina'], ['disciplina', 'disciplina_id', 'id_disciplina']);
$colCargaSerie   = $resolverColunaCarga($cargaHorariaConfig['serie'], ['serie', 'serie_id', 'id_serie']);
$colCargaAno     = $resolverColunaCarga($cargaHorariaConfig['ano'], ['ano']);
$colCargaHoras   = $resolverColunaCarga($cargaHorariaConfig['horas'], ['horas', 'carga_horaria', 'carga', 'total_horas', 'qtd_horas', 'quantidade_horas', 'carga_horaria_total', 'total']);

/* ==========================================================================
   CONSULTA, FILTROS E PAGINAÇÃO (4 CARDS POR LINHA, 8 CARDS POR PÁGINA)
   ========================================================================== */
$por_pagina       = 8;
$pagina_atual     = max(1, (int) ($_GET['p'] ?? 1));
$filtroPeriodo    = (int) ($_GET['filtro_periodo'] ?? 0);
$filtroDisciplina = (int) ($_GET['filtro_disciplina'] ?? 0);
$filtroSala       = (int) ($_GET['filtro_sala'] ?? 0);

$turnoGet    = trim((string) ($_GET['filtro_turno'] ?? ''));
$filtroTurno = in_array($turnoGet, $turnosDisponiveis, true) ? $turnoGet : '';

/* Usuário logado é professor: vê somente as suas salas e não pesquisa outros professores */
$bloqueadoProfessor = hpUsuarioEhProfessorDias($pdo, $professorLogadoId);
$filtroProfessor = $bloqueadoProfessor ? $professorLogadoId : (int) ($_GET['filtro_professor'] ?? 0);

if (!array_key_exists('filtro_ano', $_GET)) {
    $filtroAno = $anoAtual;
} else {
    $filtroAnoRaw = trim((string) $_GET['filtro_ano']);
    $filtroAno    = ($filtroAnoRaw === '') ? 0 : (int) $filtroAnoRaw;
}

$whereClauses = [];
$params       = [];

if ($filtroProfessor > 0) {
    $whereClauses[] = "sdp.professor = :professor_filtro";
    $params[':professor_filtro'] = $filtroProfessor;
}
if ($filtroAno > 0) {
    $whereClauses[] = "sdp.ano = :ano_filtro";
    $params[':ano_filtro'] = $filtroAno;
}
if ($filtroPeriodo > 0) {
    $whereClauses[] = "sdp.periodo = :periodo_filtro";
    $params[':periodo_filtro'] = $filtroPeriodo;
}
if ($filtroDisciplina > 0) {
    $whereClauses[] = "sdp.disciplina = :disc_filtro";
    $params[':disc_filtro'] = $filtroDisciplina;
}
if ($filtroSala > 0) {
    $whereClauses[] = "sdp.sala = :sala_filtro";
    $params[':sala_filtro'] = $filtroSala;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM sala_disc_prof sdp" . $whereSql);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtVinculos = $pdo->prepare(
    "SELECT sdp.id AS vinculo_id,
            sdp.sala,
            sdp.periodo,
            sdp.disciplina,
            sdp.professor,
            sdp.ano       AS vinculo_ano,
            sa.serie      AS sala_serie,
            u.nome        AS professor_nome,
            sa.gstp       AS sala_gstp,
            sa.turno      AS sala_turno,
            se.descricao  AS serie_descricao,
            pe.sigla      AS periodo_sigla,
            pe.descricao  AS periodo_descricao,
            pe.dtainicio  AS periodo_inicio,
            pe.dtafim     AS periodo_fim,
            di.codigo     AS disciplina_codigo,
            di.nome       AS disciplina_nome,
            di.area       AS disciplina_area
       FROM sala_disc_prof sdp
  LEFT JOIN usuarios u     ON u.id = sdp.professor
  LEFT JOIN salas sa       ON sa.id = sdp.sala
  LEFT JOIN series se      ON se.id = sa.serie
  LEFT JOIN periodos pe    ON pe.id = sdp.periodo
  LEFT JOIN disciplinas di ON di.ID = sdp.disciplina" . $whereSql . "
      ORDER BY pe.id DESC, u.nome ASC, sa.gstp ASC, di.nome ASC, sdp.id ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    $stmtVinculos->bindValue($chave, (int) $valor, PDO::PARAM_INT);
}
$stmtVinculos->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtVinculos->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtVinculos->execute();
$listaVinculos = $stmtVinculos->fetchAll(PDO::FETCH_ASSOC);

/* Aulas de horario_professor dos vínculos exibidos (respeitando filtro_turno quando ativo) */
$diasPorVinculo = [];
$anoMinDias     = null;
$anoMaxDias     = null;
if (!empty($listaVinculos)) {
    $idsVinculos = array_map(function ($v) {
        return (int) $v['vinculo_id'];
    }, $listaVinculos);
    $marcadores = implode(',', array_fill(0, count($idsVinculos), '?'));

    $sqlDias = "SELECT id, sala_id, aula, turno, dia
                  FROM horario_professor
                 WHERE sala_id IN ($marcadores)";
    $paramsDias = $idsVinculos;
    if ($filtroTurno !== '') {
        $sqlDias .= " AND turno = ?";
        $paramsDias[] = $filtroTurno;
    }
    $sqlDias .= " ORDER BY dia ASC, id ASC";

    $stmtDias = $pdo->prepare($sqlDias);
    $stmtDias->execute($paramsDias);
    foreach ($stmtDias->fetchAll(PDO::FETCH_ASSOC) as $linhaDia) {
        $diasPorVinculo[(int) $linhaDia['sala_id']][] = $linhaDia;
        $anoDia = (int) substr((string) $linhaDia['dia'], 0, 4);
        if ($anoDia > 0) {
            $anoMinDias = $anoMinDias === null ? $anoDia : min($anoMinDias, $anoDia);
            $anoMaxDias = $anoMaxDias === null ? $anoDia : max($anoMaxDias, $anoDia);
        }
    }
}

$feriadosExibidos = $anoMinDias !== null ? $mapaFeriados($anoMinDias, $anoMaxDias) : [];

/* Carga horária prevista por período + disciplina + série (+ ano) dos vínculos exibidos */
$cargaPrevista = [];
if (!empty($listaVinculos) && $colCargaPeriodo !== null && $colCargaDisc !== null && $colCargaHoras !== null) {
    $listaInt = function (string $campo) use ($listaVinculos): string {
        $valores = [];
        foreach ($listaVinculos as $v) {
            $valores[(int) ($v[$campo] ?? 0)] = true;
        }
        return implode(',', array_keys($valores));
    };

    $colsSelect = ["`{$colCargaPeriodo}` AS c_periodo", "`{$colCargaDisc}` AS c_disciplina", "`{$colCargaHoras}` AS c_horas"];
    $condCarga  = ["`{$colCargaPeriodo}` IN (" . $listaInt('periodo') . ")", "`{$colCargaDisc}` IN (" . $listaInt('disciplina') . ")"];
    if ($colCargaSerie !== null) {
        $colsSelect[] = "`{$colCargaSerie}` AS c_serie";
        $condCarga[]  = "`{$colCargaSerie}` IN (" . $listaInt('sala_serie') . ")";
    }
    if ($colCargaAno !== null) {
        $colsSelect[] = "`{$colCargaAno}` AS c_ano";
        $condCarga[]  = "`{$colCargaAno}` IN (" . $listaInt('vinculo_ano') . ")";
    }

    try {
        $stmtCarga = $pdo->query("SELECT " . implode(', ', $colsSelect) . " FROM carga_horaria WHERE " . implode(' AND ', $condCarga));
        foreach ($stmtCarga->fetchAll(PDO::FETCH_ASSOC) as $linhaCarga) {
            $chaveCarga = (int) $linhaCarga['c_periodo'] . '|' . (int) $linhaCarga['c_disciplina']
                . '|' . ($colCargaSerie !== null ? (int) $linhaCarga['c_serie'] : 0)
                . '|' . ($colCargaAno !== null ? (int) $linhaCarga['c_ano'] : 0);
            $cargaPrevista[$chaveCarga] = ($cargaPrevista[$chaveCarga] ?? 0) + hpMinutosDeHorasDias($linhaCarga['c_horas']);
        }
    } catch (Throwable $erroCarga) {
        error_log('conSabados: falha ao consultar carga_horaria - ' . $erroCarga->getMessage());
        $cargaPrevista = [];
    }
}

$cardsDias = [];
foreach ($listaVinculos as $vinc) {
    $vid        = (int) $vinc['vinculo_id'];
    $salaTurno  = trim((string) ($vinc['sala_turno'] ?? ''));

    $chaveCargaCard = (int) $vinc['periodo'] . '|' . (int) $vinc['disciplina']
        . '|' . ($colCargaSerie !== null ? (int) $vinc['sala_serie'] : 0)
        . '|' . ($colCargaAno !== null ? (int) $vinc['vinculo_ano'] : 0);
    $minPrevisto = array_key_exists($chaveCargaCard, $cargaPrevista) ? $cargaPrevista[$chaveCargaCard] : null;

    $minLancado     = 0;
    $minFeriado     = 0;
    $aulasSemHorario = 0;
    foreach ($diasPorVinculo[$vid] ?? [] as $linhaCalc) {
        $minAula = $minutosDaAula(trim((string) ($linhaCalc['aula'] ?? '')), trim((string) ($linhaCalc['turno'] ?? '')));
        if ($minAula === null) {
            $aulasSemHorario++;
            $minAula = 0;
        }
        $minLancado += $minAula;
        if (isset($feriadosExibidos[substr((string) ($linhaCalc['dia'] ?? ''), 0, 10)])) {
            $minFeriado += $minAula;
        }
    }

    $cardsDias[] = [
        'vinculo_id'        => $vid,
        'sala'              => (int) $vinc['sala'],
        'periodo'           => (int) $vinc['periodo'],
        'disciplina'        => (int) $vinc['disciplina'],
        'professor_nome'    => trim((string) ($vinc['professor_nome'] ?? '')),
        'sala_gstp'         => trim((string) ($vinc['sala_gstp'] ?? '')),
        'serie_descricao'   => trim((string) ($vinc['serie_descricao'] ?? '')),
        'sala_turno'        => $salaTurno,
        'periodo_sigla'     => trim((string) ($vinc['periodo_sigla'] ?? '')),
        'periodo_descricao' => trim((string) ($vinc['periodo_descricao'] ?? '')),
        'periodo_inicio'    => substr((string) ($vinc['periodo_inicio'] ?? ''), 0, 10),
        'periodo_fim'       => substr((string) ($vinc['periodo_fim'] ?? ''), 0, 10),
        'disciplina_codigo' => trim((string) ($vinc['disciplina_codigo'] ?? '')),
        'disciplina_nome'   => trim((string) ($vinc['disciplina_nome'] ?? '')),
        'disciplina_area'   => trim((string) ($vinc['disciplina_area'] ?? '')),
        'dias'              => $diasPorVinculo[$vid] ?? [],
        'min_previsto'      => $minPrevisto,
        'min_lancado'       => $minLancado,
        'min_feriado'       => $minFeriado,
        'aulas_sem_horario' => $aulasSemHorario,
    ];
}

/* Opções para os filtros */
$listaAnosFiltro = [(string) $anoAtual];
try {
    $anosBanco = $pdo->query(
        "SELECT DISTINCT ano FROM sala_disc_prof WHERE ano IS NOT NULL ORDER BY ano DESC"
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($anosBanco as $ab) {
        $abStr = trim((string) $ab);
        if ($abStr !== '' && !in_array($abStr, $listaAnosFiltro, true)) {
            $listaAnosFiltro[] = $abStr;
        }
    }
} catch (Throwable $ignore) {
    /* mantém ano atual */
}
rsort($listaAnosFiltro, SORT_NUMERIC);
if ($filtroAno > 0 && !in_array((string) $filtroAno, $listaAnosFiltro, true)) {
    array_unshift($listaAnosFiltro, (string) $filtroAno);
}

$listaProfessoresFiltro = [];
if (!$bloqueadoProfessor) {
    $listaProfessoresFiltro = $pdo->query(
        "SELECT DISTINCT u.id, u.nome
           FROM usuarios u
     INNER JOIN funcoes f ON f.id = u.cargo
     INNER JOIN sala_disc_prof sdp ON sdp.professor = u.id
     INNER JOIN horario_professor hpr ON hpr.sala_id = sdp.id
          WHERE LOWER(f.cargo) LIKE '%professor%'
          ORDER BY u.nome ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
}

/* Professor logado: períodos, disciplinas e salas dos filtros só trazem os vínculos dele */
$condProfLogadoFiltro = $bloqueadoProfessor ? ' WHERE sdp.professor = ' . (int) $professorLogadoId : '';

$listaPeriodosFiltro = $pdo->query(
    "SELECT DISTINCT pe.id, pe.sigla, pe.descricao
       FROM periodos pe
 INNER JOIN sala_disc_prof sdp ON sdp.periodo = pe.id" . $condProfLogadoFiltro . "
      ORDER BY pe.id DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$listaDisciplinasFiltro = $pdo->query(
    "SELECT DISTINCT di.ID AS id, di.codigo, di.nome
       FROM disciplinas di
 INNER JOIN sala_disc_prof sdp ON sdp.disciplina = di.ID" . $condProfLogadoFiltro . "
      ORDER BY di.nome ASC, di.codigo ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$listaSalasFiltro = $pdo->query(
    "SELECT DISTINCT sa.id, sa.gstp, se.descricao AS serie_descricao
       FROM salas sa
 INNER JOIN sala_disc_prof sdp ON sdp.sala = sa.id
  LEFT JOIN series se ON se.id = sa.serie" . $condProfLogadoFiltro . "
      ORDER BY sa.gstp ASC, sa.id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

$linkPagina = function (int $p) use (
    $filtroAno,
    $filtroProfessor,
    $bloqueadoProfessor,
    $filtroPeriodo,
    $filtroDisciplina,
    $filtroSala,
    $filtroTurno
): string {
    $query = ['pagina' => 'diario/conSabados', 'p' => $p];
    $query['filtro_ano'] = $filtroAno > 0 ? $filtroAno : '';
    if ($filtroProfessor > 0 && !$bloqueadoProfessor) {
        $query['filtro_professor'] = $filtroProfessor;
    }
    if ($filtroPeriodo > 0) {
        $query['filtro_periodo'] = $filtroPeriodo;
    }
    if ($filtroDisciplina > 0) {
        $query['filtro_disciplina'] = $filtroDisciplina;
    }
    if ($filtroSala > 0) {
        $query['filtro_sala'] = $filtroSala;
    }
    if ($filtroTurno !== '') {
        $query['filtro_turno'] = $filtroTurno;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

$temFiltroAtivo = ($filtroPeriodo > 0 || $filtroDisciplina > 0 || $filtroSala > 0 || $filtroTurno !== ''
    || ($filtroProfessor > 0 && !$bloqueadoProfessor)
    || ($filtroAno > 0 && $filtroAno !== $anoAtual));

$renderizarGradeDias = function () use (
    $cardsDias,
    $filtroTurno,
    $temFiltroAtivo,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPagina,
    $janelaInicio,
    $janelaFim,
    $feriadosExibidos
): void {
    if (empty($cardsDias)): ?>
      <div class="alunos-vazio">
        <?= $temFiltroAtivo
            ? 'Nenhuma sala encontrada para o filtro informado.'
            : 'Nenhum vínculo de professor, sala, período e disciplina encontrado.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid dias-grid" id="gridDias">
        <?php foreach ($cardsDias as $card):
            $salaId       = (int) $card['sala'];
            $periodoId    = (int) $card['periodo'];
            $disciplinaId = (int) $card['disciplina'];

            $salaRotulo = $card['sala_gstp'] !== '' ? ('Sala: ' . $card['sala_gstp']) : ('Sala #' . $salaId);
            if ($card['serie_descricao'] !== '') {
                $salaRotulo .= ' · ' . $card['serie_descricao'];
            }

            $periodoRotulo = $card['periodo_sigla'] !== ''
                ? $card['periodo_sigla']
                : ($card['periodo_descricao'] !== '' ? $card['periodo_descricao'] : ('Período #' . $periodoId));
            $periodoTitulo = $card['periodo_descricao'] !== '' ? $card['periodo_descricao'] : $periodoRotulo;

            $discTitulo = $card['disciplina_nome'] !== '' ? $card['disciplina_nome'] : ('Disciplina #' . $disciplinaId);
            if ($card['disciplina_codigo'] !== '') {
                $discTitulo = $card['disciplina_codigo'] . ' - ' . $discTitulo;
            }

            $profNome = $card['professor_nome'] !== '' ? $card['professor_nome'] : '-';

            $datasUnicas   = [];
            $totalFeriados = 0;
            foreach ($card['dias'] as $dItem) {
                $isoDia = substr((string) ($dItem['dia'] ?? ''), 0, 10);
                $datasUnicas[$isoDia] = true;
                if (isset($feriadosExibidos[$isoDia])) {
                    $totalFeriados++;
                }
            }
            $totalDias = count($datasUnicas);

            $totalAulas    = count($card['dias']);
            $minPrevisto   = $card['min_previsto'];
            $minLancado    = (int) $card['min_lancado'];
            $minFeriado    = (int) $card['min_feriado'];
            $minValido     = $minLancado - $minFeriado;
            $minDiferenca  = $minPrevisto !== null ? ($minPrevisto - $minValido) : null;
            if ($minDiferenca === null) {
                $classeDif = '';
                $rotuloDif = 'Diferença';
            } elseif ($minDiferenca > 0) {
                $classeDif = 'is-falta';
                $rotuloDif = 'Diferença (faltam)';
            } elseif ($minDiferenca < 0) {
                $classeDif = 'is-excesso';
                $rotuloDif = 'Diferença (excedem)';
            } else {
                $classeDif = 'is-ok';
                $rotuloDif = 'Diferença (completo)';
            }
        ?>
          <article class="aluno-card dias-card">
            <div class="dias-card-topo">
              <span class="dias-sala-titulo" title="<?= e($salaRotulo) ?>"><?= e($salaRotulo) ?></span>
              <span class="dias-periodo-tag" title="<?= e($periodoTitulo) ?>"><?= e($periodoRotulo) ?></span>
            </div>

            <div class="dias-disciplina-box">
              <strong><?= e($discTitulo) ?></strong>
              <span class="dias-disciplina-sub">Professor: <?= e($profNome) ?></span>
              <?php if ($card['disciplina_area'] !== ''): ?>
                <span class="dias-disciplina-sub">Área: <?= e($card['disciplina_area']) ?></span>
              <?php endif; ?>
            </div>

            <div class="dias-resumo">
              <div class="dias-resumo-item">
                <strong><?= $totalDias ?></strong>
                <span>Dias atribuídos<?= $filtroTurno !== '' ? (' (' . e($filtroTurno) . ')') : '' ?></span>
              </div>
              <div class="dias-resumo-item is-feriado">
                <strong><?= $totalFeriados ?></strong>
                <span>Feriados no período</span>
              </div>
            </div>

            <div class="dias-horas">
              <div class="dias-horas-linha">
                <span>Carga horária prevista</span>
                <strong><?= $minPrevisto !== null ? e(hpFormatarDuracaoDias((int) $minPrevisto)) : 'Não cadastrada' ?></strong>
              </div>
              <div class="dias-horas-linha">
                <span>Aulas lançadas (<?= $totalAulas ?>)</span>
                <strong><?= e(hpFormatarDuracaoDias($minLancado)) ?></strong>
              </div>
              <div class="dias-horas-linha is-feriado">
                <span>Aulas em feriados (<?= $totalFeriados ?>)</span>
                <strong><?= e(hpFormatarDuracaoDias($minFeriado)) ?></strong>
              </div>
              <div class="dias-horas-linha">
                <span>Lançadas sem feriados</span>
                <strong><?= e(hpFormatarDuracaoDias($minValido)) ?></strong>
              </div>
              <div class="dias-horas-linha dias-horas-diferenca <?= e($classeDif) ?>">
                <span><?= e($rotuloDif) ?></span>
                <strong><?= $minDiferenca !== null ? e(hpFormatarDuracaoDias(abs((int) $minDiferenca))) : '-' ?></strong>
              </div>
              <?php if ((int) $card['aulas_sem_horario'] > 0): ?>
                <div class="dias-horas-aviso">
                  <?= (int) $card['aulas_sem_horario'] ?> aula(s) sem horário correspondente na tabela de aulas (contadas como 0h).
                </div>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação da consulta de dias">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> registros
          · Página <strong><?= $pagina_atual ?></strong> de <strong><?= $total_paginas ?></strong>
        </span>

        <?php if ($total_paginas > 1): ?>
          <ul>
            <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
              <a href="<?= e($linkPagina(1)) ?>" title="Primeira página" aria-label="Primeira página">
                <i class="ti ti-chevrons-left" aria-hidden="true"></i>
              </a>
            </li>
            <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
              <a href="<?= e($linkPagina(max(1, $pagina_atual - 1))) ?>" title="Página anterior">
                <i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior
              </a>
            </li>

            <?php for ($i = $janelaInicio; $i <= $janelaFim; $i++): ?>
              <li class="<?= $i === $pagina_atual ? 'active' : '' ?>">
                <a href="<?= e($linkPagina($i)) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>

            <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
              <a href="<?= e($linkPagina(min($total_paginas, $pagina_atual + 1))) ?>" title="Próxima página">
                Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i>
              </a>
            </li>
            <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
              <a href="<?= e($linkPagina($total_paginas)) ?>" title="Última página" aria-label="Última página">
                <i class="ti ti-chevrons-right" aria-hidden="true"></i>
              </a>
            </li>
          </ul>
        <?php endif; ?>
      </nav>
    <?php endif;
};

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    ob_start();
    $renderizarGradeDias();
    $htmlGrade = (string) ob_get_clean();

    hpEmitirJsonDias([
        'sucesso'         => true,
        'html'            => $htmlGrade,
        'total_registros' => $total_registros,
        'pagina_atual'    => $pagina_atual,
        'total_paginas'   => $total_paginas,
    ]);
}

$mostrarBotaoLimpar = $temFiltroAtivo;
?>

<link rel="stylesheet" href="<?= e(assetDias('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetDias('estilos/conSabados.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Consulta de dias</span>
</nav>

<section class="card alunos-card">
  <div class="dias-toolbar">
    <div class="dias-toolbar-titulo">
      <div class="card-title">Consulta de dias</div>
      <div class="card-note">Dias e feriados atribuídos por sala, período e disciplina</div>
    </div>

    <div class="dias-toolbar-controles">
      <form method="get" action="blank.php" class="dias-filtro-form" id="formFiltrosDias" data-ano-padrao="<?= $anoAtual ?>">
        <input type="hidden" name="pagina" value="diario/conSabados">

        <label class="dias-select-campo">
          <i class="ti ti-calendar-event" aria-hidden="true"></i>
          <select name="filtro_ano" id="filtro_ano" aria-label="Filtrar por ano">
            <option value="">Todos os anos</option>
            <?php foreach ($listaAnosFiltro as $anoOp):
                $anoOpInt = (int) $anoOp;
            ?>
              <option value="<?= e($anoOp) ?>" <?= ($filtroAno > 0 && $filtroAno === $anoOpInt) ? 'selected' : '' ?>>
                <?= e($anoOp) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <?php if (!$bloqueadoProfessor): ?>
        <label class="dias-select-campo">
          <i class="ti ti-user" aria-hidden="true"></i>
          <select name="filtro_professor" id="filtro_professor" aria-label="Filtrar por professor">
            <option value="">Todos os professores</option>
            <?php foreach ($listaProfessoresFiltro as $profItem):
                $idProf = (int) $profItem['id'];
            ?>
              <option value="<?= $idProf ?>" <?= $idProf === $filtroProfessor ? 'selected' : '' ?>>
                <?= e(trim((string) $profItem['nome'])) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php endif; ?>

        <label class="dias-select-campo">
          <i class="ti ti-calendar-stats" aria-hidden="true"></i>
          <select name="filtro_periodo" id="filtro_periodo" aria-label="Filtrar por período">
            <option value="">Todos os períodos</option>
            <?php foreach ($listaPeriodosFiltro as $perItem):
                $idPer   = (int) $perItem['id'];
                $sigPer  = trim((string) ($perItem['sigla'] ?? ''));
                $descPer = trim((string) ($perItem['descricao'] ?? ''));
                $rotuloPer = $sigPer !== '' && $descPer !== '' ? ($sigPer . ' - ' . $descPer) : ($descPer !== '' ? $descPer : ($sigPer !== '' ? $sigPer : ('Período #' . $idPer)));
            ?>
              <option value="<?= $idPer ?>" <?= $idPer === $filtroPeriodo ? 'selected' : '' ?>>
                <?= e($rotuloPer) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="dias-select-campo">
          <i class="ti ti-book" aria-hidden="true"></i>
          <select name="filtro_disciplina" id="filtro_disciplina" aria-label="Filtrar por disciplina">
            <option value="">Todas as disciplinas</option>
            <?php foreach ($listaDisciplinasFiltro as $discItem):
                $idDisc = (int) $discItem['id'];
                $codDisc = trim((string) ($discItem['codigo'] ?? ''));
                $nomeDisc = trim((string) ($discItem['nome'] ?? ''));
                $rotuloDisc = ($codDisc !== '' ? ($codDisc . ' - ') : '') . ($nomeDisc !== '' ? $nomeDisc : ('Disciplina #' . $idDisc));
            ?>
              <option value="<?= $idDisc ?>" <?= $idDisc === $filtroDisciplina ? 'selected' : '' ?>>
                <?= e($rotuloDisc) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="dias-select-campo">
          <i class="ti ti-door" aria-hidden="true"></i>
          <select name="filtro_sala" id="filtro_sala" aria-label="Filtrar por sala">
            <option value="">Todas as salas</option>
            <?php foreach ($listaSalasFiltro as $salaItem):
                $idSala = (int) $salaItem['id'];
                $gstpSala = trim((string) ($salaItem['gstp'] ?? ''));
                $serieSala = trim((string) ($salaItem['serie_descricao'] ?? ''));
                $rotuloSala = ($gstpSala !== '' ? $gstpSala : ('Sala #' . $idSala)) . ($serieSala !== '' ? (' · ' . $serieSala) : '');
            ?>
              <option value="<?= $idSala ?>" <?= $idSala === $filtroSala ? 'selected' : '' ?>>
                <?= e($rotuloSala) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="dias-select-campo">
          <i class="ti ti-clock-hour-4" aria-hidden="true"></i>
          <select name="filtro_turno" id="filtro_turno" aria-label="Filtrar por turno">
            <option value="">Todos os turnos</option>
            <?php foreach ($turnosDisponiveis as $turnoFiltroOp): ?>
              <option value="<?= e($turnoFiltroOp) ?>" <?= $turnoFiltroOp === $filtroTurno ? 'selected' : '' ?>>
                <?= e($turnoFiltroOp) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <?php if ($mostrarBotaoLimpar): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/conSabados">Limpar</a>
        <?php endif; ?>
      </form>
    </div>
  </div>

  <div id="areaResultadosDias">
    <?php $renderizarGradeDias(); ?>
  </div>
</section>

<script src="<?= e(assetDias('scripts/conSabados.js')) ?>"></script>