<?php
/**
 * PRISMA - Excluir Intervalo de Dias (horario_professor + ministrados)
 * Caminho: /prisma/paginas/diario/excluirIntervalo.php (blank.php?pagina=diario/excluirIntervalo)
 * Estilos: /prisma/estilos/excluirIntervalo.css
 * Scripts: /prisma/scripts/excluirIntervalo.js
 *
 * Fluxo:
 *  1) O usuário escolhe os parâmetros (ano, professor, período, disciplina, sala, turno)
 *     e a data inicial no calendário. Somente os dias >= data são exibidos.
 *  2) Ao clicar em "Excluir dados" o JS pede uma prévia (contagem) e abre a confirmação.
 *  3) Confirmado, o servidor exclui PRIMEIRO os registros de `ministrados`
 *     (professor + sala + período + disciplina + dia >= data) e DEPOIS os de
 *     `horario_professor` (sala_id = sala_disc_prof.id + turno + dia >= data),
 *     tudo dentro de uma única transação.
 */

if (!isset($pdo)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ==========================================================================
   CAMINHO BASE DA PÁGINA (corrige a duplicação /prisma/prisma/ na URL)
   ========================================================================== */
$caminhoRequisicao = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
if ($caminhoRequisicao === '') {
    $caminhoRequisicao = '/prisma/blank.php';
}
$baseBlank = (string) preg_replace('#(/prisma)(?:/prisma)+(?=/)#', '$1', $caminhoRequisicao);

if ($baseBlank !== $caminhoRequisicao
    && $_SERVER['REQUEST_METHOD'] === 'GET'
    && !isset($_GET['ajax'])) {
    $queryOriginal = (string) ($_SERVER['QUERY_STRING'] ?? '');
    $urlCorrigida  = $baseBlank . ($queryOriginal !== '' ? '?' . $queryOriginal : '');
    if (!headers_sent()) {
        header('Location: ' . $urlCorrigida);
        exit;
    }
    echo '<script>window.location.replace(' . json_encode($urlCorrigida, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ');</script>';
    return;
}

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetExcluirIntervalo')) {
    /**
     * Caminho fixo dos arquivos estáticos (não depende da função asset(), evitando /prisma/prisma/):
     *   estilos/excluirIntervalo.css -> /prisma/estilos/excluirIntervalo.css
     *   scripts/excluirIntervalo.js  -> /prisma/scripts/excluirIntervalo.js
     */
    function assetExcluirIntervalo(string $caminhoRelativo): string {
        $caminho = '/prisma/' . ltrim($caminhoRelativo, '/');
        return (string) preg_replace('#(/prisma)(?:/prisma)+(?=/)#', '$1', $caminho);
    }
}

if (!function_exists('excEmitirJson')) {
    function excEmitirJson(array $dados): void {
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

if (!function_exists('excIdUsuarioLogado')) {
    /** Id do usuário logado, lido da sessão (aceita as chaves mais comuns). */
    function excIdUsuarioLogado(): int {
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

if (!function_exists('excUsuarioEhProfessor')) {
    /** O usuário é professor? (usuarios.cargo -> funcoes.id, com funcoes.cargo contendo "professor") */
    function excUsuarioEhProfessor(PDO $pdo, int $usuarioId): bool {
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
            error_log('excluirIntervalo: falha ao identificar usuário logado - ' . $erro->getMessage());
            return false;
        }
    }
}

if (!function_exists('excVincularParametros')) {
    /** Faz o bind dos parâmetros nomeados respeitando o tipo (int ou string). */
    function excVincularParametros(PDOStatement $stmt, array $parametros): void {
        foreach ($parametros as $chave => $valor) {
            $stmt->bindValue($chave, $valor, is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}

$professorLogadoId = excIdUsuarioLogado();
$anoAtual          = (int) date('Y');

$turnosDisponiveis = ['Matutino', 'Vespertino', 'Noturno', 'Integral'];
$diasSemanaAbrev   = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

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
   FILTROS (GET na consulta / POST na exclusão — mesmos nomes de campos)
   ========================================================================== */
$entrada = ($_SERVER['REQUEST_METHOD'] === 'POST') ? $_POST : $_GET;

$filtroPeriodo    = max(0, (int) ($entrada['filtro_periodo'] ?? 0));
$filtroDisciplina = max(0, (int) ($entrada['filtro_disciplina'] ?? 0));
$filtroSala       = max(0, (int) ($entrada['filtro_sala'] ?? 0));

$turnoGet    = trim((string) ($entrada['filtro_turno'] ?? ''));
$filtroTurno = in_array($turnoGet, $turnosDisponiveis, true) ? $turnoGet : '';

/* Usuário logado é professor: atua somente nas suas salas e não pesquisa outros professores */
$bloqueadoProfessor = excUsuarioEhProfessor($pdo, $professorLogadoId);
$filtroProfessor    = $bloqueadoProfessor ? $professorLogadoId : max(0, (int) ($entrada['filtro_professor'] ?? 0));

if (!array_key_exists('filtro_ano', $entrada)) {
    $filtroAno = $anoAtual;
} else {
    $filtroAnoRaw = trim((string) $entrada['filtro_ano']);
    $filtroAno    = ($filtroAnoRaw === '') ? 0 : (int) $filtroAnoRaw;
}

/* Data inicial (calendário): somente dias >= esta data */
$dataGet     = trim((string) ($entrada['filtro_data'] ?? ''));
$filtroData  = '';
if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dataGet, $partesData)
    && checkdate((int) $partesData[2], (int) $partesData[3], (int) $partesData[1])) {
    $filtroData = $dataGet;
}
$dataFiltroObj = $filtroData !== '' ? DateTime::createFromFormat('Y-m-d', $filtroData) : false;
$dataFiltroFmt = $dataFiltroObj ? $dataFiltroObj->format('d/m/Y') : '';

/**
 * Monta as condições sobre `sala_disc_prof sdp` (professor, ano, período, disciplina, sala).
 * Com $exigirHorario = true, exige que o vínculo tenha ao menos uma linha em
 * `horario_professor` que atenda a data e/ou turno (usado na listagem e na contagem).
 * Retorna [ array de condições, array de parâmetros ].
 */
$montarFiltroVinculos = function (bool $exigirHorario) use (
    $filtroProfessor,
    $filtroAno,
    $filtroPeriodo,
    $filtroDisciplina,
    $filtroSala,
    $filtroTurno,
    $filtroData
): array {
    $cond = [];
    $par  = [];

    if ($filtroProfessor > 0) {
        $cond[] = 'sdp.professor = :f_professor';
        $par[':f_professor'] = $filtroProfessor;
    }
    if ($filtroAno > 0) {
        $cond[] = 'sdp.ano = :f_ano';
        $par[':f_ano'] = $filtroAno;
    }
    if ($filtroPeriodo > 0) {
        $cond[] = 'sdp.periodo = :f_periodo';
        $par[':f_periodo'] = $filtroPeriodo;
    }
    if ($filtroDisciplina > 0) {
        $cond[] = 'sdp.disciplina = :f_disciplina';
        $par[':f_disciplina'] = $filtroDisciplina;
    }
    if ($filtroSala > 0) {
        $cond[] = 'sdp.sala = :f_sala';
        $par[':f_sala'] = $filtroSala;
    }
    if ($exigirHorario && ($filtroData !== '' || $filtroTurno !== '')) {
        $sub = 'EXISTS (SELECT 1 FROM horario_professor hpx WHERE hpx.sala_id = sdp.id';
        if ($filtroData !== '') {
            $sub .= ' AND hpx.dia >= :f_data';
            $par[':f_data'] = $filtroData;
        }
        if ($filtroTurno !== '') {
            $sub .= ' AND hpx.turno = :f_turno';
            $par[':f_turno'] = $filtroTurno;
        }
        $sub .= ')';
        $cond[] = $sub;
    }

    return [$cond, $par];
};

/* ==========================================================================
   EXCLUSÃO DO INTERVALO (POST) — ministrados primeiro, depois horario_professor
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (trim((string) ($_POST['acao_excluir_intervalo'] ?? '')) !== '1') {
            throw new RuntimeException('Operação inválida.');
        }
        if ($professorLogadoId <= 0) {
            throw new RuntimeException('Não foi possível identificar o usuário logado.');
        }
        if ($filtroData === '') {
            throw new RuntimeException('Selecione no calendário a data inicial do intervalo a excluir.');
        }

        [$condDel, $parDel] = $montarFiltroVinculos(false);
        $baseDel = $condDel ? (implode(' AND ', $condDel) . ' AND ') : '';

        $pdo->beginTransaction();

        /* 1) ministrados: Professor + Sala (sala_disc_prof.id) + Período + Disciplina + dia >= data */
        $sqlMin = "DELETE m
                     FROM ministrados m
               INNER JOIN sala_disc_prof sdp
                       ON sdp.id         = m.sala
                      AND sdp.professor  = m.professor
                      AND sdp.periodo    = m.periodo
                      AND sdp.disciplina = m.disciplina
                    WHERE {$baseDel} m.dia >= :m_data";
        $parMin = $parDel;
        $parMin[':m_data'] = $filtroData;
        $stmtMin = $pdo->prepare($sqlMin);
        excVincularParametros($stmtMin, $parMin);
        $stmtMin->execute();
        $totalMinistrados = $stmtMin->rowCount();

        /* 2) horario_professor: sala_id (sala_disc_prof.id) + turno + dia >= data */
        $sqlHp = "DELETE hp
                    FROM horario_professor hp
              INNER JOIN sala_disc_prof sdp ON sdp.id = hp.sala_id
                   WHERE {$baseDel} hp.dia >= :h_data";
        $parHp = $parDel;
        $parHp[':h_data'] = $filtroData;
        if ($filtroTurno !== '') {
            $sqlHp .= ' AND hp.turno = :h_turno';
            $parHp[':h_turno'] = $filtroTurno;
        }
        $stmtHp = $pdo->prepare($sqlHp);
        excVincularParametros($stmtHp, $parHp);
        $stmtHp->execute();
        $totalHorarios = $stmtHp->rowCount();

        if ($totalMinistrados === 0 && $totalHorarios === 0) {
            $pdo->rollBack();
            throw new RuntimeException('Nenhum registro encontrado para os parâmetros informados.');
        }

        $pdo->commit();

        excEmitirJson([
            'sucesso'           => true,
            'titulo'            => 'Dados excluídos!',
            'mensagem'          => $totalHorarios . ' horário(s) e ' . $totalMinistrados . ' conteúdo(s) ministrado(s) excluído(s) a partir de ' . $dataFiltroFmt . '.',
            'total_horarios'    => $totalHorarios,
            'total_ministrados' => $totalMinistrados,
        ]);
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $msgErro = $erro->getMessage();
        if ($erro instanceof PDOException) {
            error_log('excluirIntervalo: falha na exclusão - ' . $msgErro);
            if (strpos($msgErro, '1451') !== false) {
                $msgErro = 'Não é possível excluir: existem lançamentos vinculados a estes horários.';
            } else {
                $msgErro = 'Não foi possível concluir a exclusão. Nenhum dado foi alterado.';
            }
        }
        excEmitirJson([
            'sucesso'  => false,
            'tipo'     => 'erro',
            'titulo'   => 'Erro!',
            'mensagem' => $msgErro,
        ]);
    }
}

/* ==========================================================================
   PRÉVIA DA EXCLUSÃO (GET ajax=previa) — contagens para a confirmação
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === 'previa') {
    try {
        if ($filtroData === '') {
            throw new RuntimeException('Selecione no calendário a data inicial do intervalo a excluir.');
        }

        [$condPrev, $parPrev] = $montarFiltroVinculos(false);
        $basePrev = $condPrev ? (implode(' AND ', $condPrev) . ' AND ') : '';

        $sqlPrevHp = "SELECT COUNT(*) AS total, COUNT(DISTINCT hp.sala_id) AS vinculos
                        FROM horario_professor hp
                  INNER JOIN sala_disc_prof sdp ON sdp.id = hp.sala_id
                       WHERE {$basePrev} hp.dia >= :h_data";
        $parPrevHp = $parPrev;
        $parPrevHp[':h_data'] = $filtroData;
        if ($filtroTurno !== '') {
            $sqlPrevHp .= ' AND hp.turno = :h_turno';
            $parPrevHp[':h_turno'] = $filtroTurno;
        }
        $stmtPrevHp = $pdo->prepare($sqlPrevHp);
        excVincularParametros($stmtPrevHp, $parPrevHp);
        $stmtPrevHp->execute();
        $linhaHp = $stmtPrevHp->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'vinculos' => 0];

        $sqlPrevMin = "SELECT COUNT(*)
                         FROM ministrados m
                   INNER JOIN sala_disc_prof sdp
                           ON sdp.id         = m.sala
                          AND sdp.professor  = m.professor
                          AND sdp.periodo    = m.periodo
                          AND sdp.disciplina = m.disciplina
                        WHERE {$basePrev} m.dia >= :m_data";
        $parPrevMin = $parPrev;
        $parPrevMin[':m_data'] = $filtroData;
        $stmtPrevMin = $pdo->prepare($sqlPrevMin);
        excVincularParametros($stmtPrevMin, $parPrevMin);
        $stmtPrevMin->execute();

        excEmitirJson([
            'sucesso'           => true,
            'total_horarios'    => (int) $linhaHp['total'],
            'total_vinculos'    => (int) $linhaHp['vinculos'],
            'total_ministrados' => (int) $stmtPrevMin->fetchColumn(),
        ]);
    } catch (Throwable $erro) {
        if ($erro instanceof PDOException) {
            error_log('excluirIntervalo: falha na prévia - ' . $erro->getMessage());
        }
        excEmitirJson([
            'sucesso'  => false,
            'tipo'     => 'erro',
            'titulo'   => 'Erro!',
            'mensagem' => ($erro instanceof PDOException) ? 'Não foi possível calcular a prévia da exclusão.' : $erro->getMessage(),
        ]);
    }
}

/* ==========================================================================
   CONSULTA E PAGINAÇÃO (4 CARDS POR LINHA, 8 CARDS POR PÁGINA)
   ========================================================================== */
$por_pagina   = 8;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));

[$condLista, $parLista] = $montarFiltroVinculos(true);
$whereSql = $condLista ? ' WHERE ' . implode(' AND ', $condLista) : '';

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM sala_disc_prof sdp" . $whereSql);
excVincularParametros($stmtTotal, $parLista);
$stmtTotal->execute();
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
excVincularParametros($stmtVinculos, $parLista);
$stmtVinculos->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtVinculos->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtVinculos->execute();
$listaVinculos = $stmtVinculos->fetchAll(PDO::FETCH_ASSOC);

/* Aulas de horario_professor dos vínculos exibidos (somente dia >= data e turno, quando informados) */
$diasPorVinculo = [];
$anoMinDias     = null;
$anoMaxDias     = null;
if (!empty($listaVinculos)) {
    $idsVinculos = array_map(function ($v) {
        return (int) $v['vinculo_id'];
    }, $listaVinculos);
    $marcadores = implode(',', array_fill(0, count($idsVinculos), '?'));

    $sqlDias = "SELECT id, sala_id, aula, turno, dia, situacao
                  FROM horario_professor
                 WHERE sala_id IN ($marcadores)";
    $paramsDias = $idsVinculos;
    if ($filtroData !== '') {
        $sqlDias .= " AND dia >= ?";
        $paramsDias[] = $filtroData;
    }
    if ($filtroTurno !== '') {
        $sqlDias .= " AND turno = ?";
        $paramsDias[] = $filtroTurno;
    }
    $sqlDias .= " ORDER BY dia ASC, aula ASC, id ASC";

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

$cardsDias = [];
foreach ($listaVinculos as $vinc) {
    $vid = (int) $vinc['vinculo_id'];

    $cardsDias[] = [
        'vinculo_id'        => $vid,
        'sala'              => (int) $vinc['sala'],
        'periodo'           => (int) $vinc['periodo'],
        'disciplina'        => (int) $vinc['disciplina'],
        'professor_nome'    => trim((string) ($vinc['professor_nome'] ?? '')),
        'sala_gstp'         => trim((string) ($vinc['sala_gstp'] ?? '')),
        'serie_descricao'   => trim((string) ($vinc['serie_descricao'] ?? '')),
        'sala_turno'        => trim((string) ($vinc['sala_turno'] ?? '')),
        'periodo_sigla'     => trim((string) ($vinc['periodo_sigla'] ?? '')),
        'periodo_descricao' => trim((string) ($vinc['periodo_descricao'] ?? '')),
        'disciplina_codigo' => trim((string) ($vinc['disciplina_codigo'] ?? '')),
        'disciplina_nome'   => trim((string) ($vinc['disciplina_nome'] ?? '')),
        'disciplina_area'   => trim((string) ($vinc['disciplina_area'] ?? '')),
        'dias'              => $diasPorVinculo[$vid] ?? [],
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
    $filtroTurno,
    $filtroData,
    $baseBlank
): string {
    $query = ['pagina' => 'diario/excluirIntervalo', 'p' => $p];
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
    if ($filtroData !== '') {
        $query['filtro_data'] = $filtroData;
    }
    return $baseBlank . '?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

$temFiltroAtivo = ($filtroPeriodo > 0 || $filtroDisciplina > 0 || $filtroSala > 0 || $filtroTurno !== '' || $filtroData !== ''
    || ($filtroProfessor > 0 && !$bloqueadoProfessor)
    || ($filtroAno > 0 && $filtroAno !== $anoAtual));

$renderizarGradeDias = function () use (
    $cardsDias,
    $filtroTurno,
    $filtroData,
    $dataFiltroFmt,
    $temFiltroAtivo,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPagina,
    $janelaInicio,
    $janelaFim,
    $feriadosExibidos,
    $diasSemanaAbrev
): void {
    if (empty($cardsDias)): ?>
      <div class="alunos-vazio">
        <?= $temFiltroAtivo
            ? 'Nenhuma sala com dias encontrada para os parâmetros informados.'
            : 'Nenhum vínculo de professor, sala, período e disciplina encontrado.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid exc-grid" id="gridExc">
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

            $totalAulas    = count($card['dias']);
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

            $complementoLabel = [];
            if ($dataFiltroFmt !== '') {
                $complementoLabel[] = 'a partir de ' . $dataFiltroFmt;
            }
            if ($filtroTurno !== '') {
                $complementoLabel[] = $filtroTurno;
            }
        ?>
          <article class="aluno-card exc-card">
            <div class="exc-card-topo">
              <span class="exc-sala-titulo" title="<?= e($salaRotulo) ?>"><?= e($salaRotulo) ?></span>
              <span class="exc-periodo-tag" title="<?= e($periodoTitulo) ?>"><?= e($periodoRotulo) ?></span>
            </div>

            <div class="exc-disciplina-box">
              <strong><?= e($discTitulo) ?></strong>
              <span class="exc-disciplina-sub">Professor: <?= e($profNome) ?></span>
              <?php if ($card['disciplina_area'] !== ''): ?>
                <span class="exc-disciplina-sub">Área: <?= e($card['disciplina_area']) ?></span>
              <?php endif; ?>
            </div>

            <div class="exc-lista-label">
              <i class="ti ti-calendar" aria-hidden="true"></i>
              Aulas lançadas<?= !empty($complementoLabel) ? (' (' . e(implode(' · ', $complementoLabel)) . ')') : '' ?>:
            </div>

            <div class="exc-lista-container">
              <?php if (!empty($card['dias'])): ?>
                <?php foreach ($card['dias'] as $dRow):
                    $isoDiaRow = substr((string) ($dRow['dia'] ?? ''), 0, 10);
                    $dtObjRow  = DateTime::createFromFormat('Y-m-d', $isoDiaRow);
                    $dataFmt   = $dtObjRow ? $dtObjRow->format('d/m/Y') : $isoDiaRow;
                    $diaSem    = $dtObjRow ? $diasSemanaAbrev[(int) $dtObjRow->format('w')] : '';

                    $aulaRow   = trim((string) ($dRow['aula'] ?? ''));
                    $turnoRow  = trim((string) ($dRow['turno'] ?? ''));
                    $sitRow    = trim((string) ($dRow['situacao'] ?? ''));
                    $ehFerRow  = isset($feriadosExibidos[$isoDiaRow]);
                    $ehInativo = strcasecmp($sitRow, 'Inativo') === 0;

                    $subPartes = [];
                    if ($turnoRow !== '') {
                        $subPartes[] = $turnoRow;
                    }
                    if ($sitRow !== '') {
                        $subPartes[] = $sitRow;
                    }
                    if ($ehFerRow) {
                        $subPartes[] = 'Feriado: ' . $feriadosExibidos[$isoDiaRow];
                    }
                    $subInfo     = implode(' · ', $subPartes);
                    $classeLinha = trim(($ehFerRow ? 'is-feriado ' : '') . ($ehInativo ? 'is-inativo' : ''));
                ?>
                  <div class="exc-item-linha <?= e($classeLinha) ?>">
                    <div>
                      <span class="exc-item-data"><?= e(($diaSem !== '' ? $diaSem . ', ' : '') . $dataFmt) ?></span>
                      <?php if ($aulaRow !== ''): ?>
                        <span class="exc-item-badge"><?= e($aulaRow) ?></span>
                      <?php endif; ?>
                      <div class="exc-item-sub"><?= e($subInfo) ?></div>
                    </div>
                  </div>
                <?php endforeach; ?>
              <?php else: ?>
                <div class="exc-vazio-lista">
                  Nenhuma aula encontrada para este vínculo com os parâmetros informados.
                </div>
              <?php endif; ?>
            </div>

            <div class="exc-card-rodape">
              <div class="exc-contadores">
                <div>Aulas: <strong><?= $totalAulas ?></strong> · Dias: <strong><?= $totalDias ?></strong></div>
                <div>Feriados: <strong><?= $totalFeriados ?></strong></div>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de dias">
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

    excEmitirJson([
        'sucesso'         => true,
        'html'            => $htmlGrade,
        'total_registros' => $total_registros,
        'pagina_atual'    => $pagina_atual,
        'total_paginas'   => $total_paginas,
    ]);
}

$rotaExcluirIntervalo = $baseBlank . '?pagina=diario/excluirIntervalo';
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="stylesheet" href="<?= e(assetExcluirIntervalo('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetExcluirIntervalo('estilos/excluirIntervalo.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="<?= e($baseBlank) ?>?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Excluir intervalo</span>
</nav>

<section class="card alunos-card">
  <div class="exc-toolbar">
    <div class="exc-toolbar-topo" id="excToolbarTopo">
      <div class="exc-toolbar-titulo">
        <div class="card-title">Excluir Intervalo de Dias</div>
        <div class="card-note">Escolha os parâmetros e a data inicial: somente os dias a partir dela são listados e excluídos</div>
      </div>

      <?php if ($temFiltroAtivo): ?>
        <a class="btn-ghost alunos-limpar" href="<?= e($rotaExcluirIntervalo) ?>">
          <i class="ti ti-eraser" aria-hidden="true"></i>Limpar
        </a>
      <?php endif; ?>
    </div>

    <div class="exc-toolbar-controles">
      <form method="get" action="<?= e($baseBlank) ?>" class="exc-filtro-form" id="formFiltrosExc"
            data-ano-padrao="<?= $anoAtual ?>"
            data-endpoint="<?= e($rotaExcluirIntervalo) ?>">
        <input type="hidden" name="pagina" value="diario/excluirIntervalo">

        <!-- Linha 1 de parâmetros -->
        <label class="exc-campo">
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
        <label class="exc-campo">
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

        <label class="exc-campo">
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

        <label class="exc-campo">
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

        <!-- Linha 2 de parâmetros: sala, turno, data inicial e botão Excluir dados -->
        <label class="exc-campo">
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

        <label class="exc-campo">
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

        <label class="exc-campo exc-campo-data" for="filtro_data">
          <i class="ti ti-calendar-due" aria-hidden="true"></i>
          <span class="exc-campo-rotulo">A partir de</span>
          <input type="date" name="filtro_data" id="filtro_data" value="<?= e($filtroData) ?>" aria-label="Exibir e excluir dias a partir da data">
        </label>

        <button type="button" class="exc-btn-excluir" id="btnExcluirDados" title="Excluir os dias exibidos a partir da data escolhida">
          <i class="ti ti-trash" aria-hidden="true"></i>
          <span>Excluir dados</span>
        </button>
      </form>
    </div>
  </div>

  <div id="areaResultadosExc">
    <?php $renderizarGradeDias(); ?>
  </div>
</section>

<script src="<?= e(assetExcluirIntervalo('scripts/excluirIntervalo.js')) ?>?v=<?= time() ?>"></script>