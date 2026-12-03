<?php
/**
 * PRISMA - Dias do Professor por Sala, Período e Disciplina
 * Caminho: /prisma/paginas/diario/dias.php (blank.php?pagina=diario/dias)
 * Estilos: /prisma/estilos/dias.css
 * Scripts: /prisma/scripts/dias.js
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

$aulasDisponiveis = [
    1 => '1ª Aula',
    2 => '2ª Aula',
    3 => '3ª Aula',
    4 => '4ª Aula',
    5 => '5ª Aula',
    6 => '6ª Aula',
];
$turnosDisponiveis    = ['Matutino', 'Vespertino', 'Noturno', 'Integral'];
$situacoesDisponiveis = ['Ativo', 'Inativo'];
$diasSemanaAbrev      = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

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
   PROCESSAMENTO DE INSERÇÃO E EXCLUSÃO NA TABELA `horario_professor` (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_dias'])) {
    $acao   = trim((string) ($_POST['acao_dias'] ?? ''));
    $ehAjax = (isset($_POST['ajax']) && $_POST['ajax'] === '1')
        || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

    try {
        if ($acao === 'excluir') {
            $idExcluir = (int) ($_POST['id'] ?? 0);
            if ($idExcluir <= 0) {
                throw new RuntimeException('Registro de horário inválido para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM horario_professor WHERE id = :id");
            $stmtDel->execute([':id' => $idExcluir]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Registro de horário não encontrado.');
            }

            if ($ehAjax) {
                hpEmitirJsonDias([
                    'sucesso'  => true,
                    'tipo'     => 'toast',
                    'titulo'   => 'Excluído!',
                    'mensagem' => 'Horário excluído com sucesso!'
                ]);
            }

            $_SESSION['flash_dias'] = [
                'tipo'   => 'toast',
                'titulo' => 'Excluído!',
                'texto'  => 'Horário excluído com sucesso!'
            ];
        } elseif ($acao === 'inserir') {
            $vinculoId = (int) ($_POST['vinculo'] ?? 0);
            $diaData   = trim((string) ($_POST['dia'] ?? ''));
            $aulaNum   = (int) ($_POST['aula'] ?? 0);
            $turno     = trim((string) ($_POST['turno'] ?? ''));
            $situacao  = trim((string) ($_POST['situacao'] ?? ''));

            if ($vinculoId <= 0) {
                throw new RuntimeException('Vínculo de sala, período e disciplina inválido.');
            }

            $dtValidacao = DateTime::createFromFormat('Y-m-d', $diaData);
            if (!$dtValidacao || $dtValidacao->format('Y-m-d') !== $diaData) {
                throw new RuntimeException('Informe uma data válida.');
            }
            if (!isset($aulasDisponiveis[$aulaNum])) {
                throw new RuntimeException('Selecione a aula.');
            }
            if (!in_array($turno, $turnosDisponiveis, true)) {
                throw new RuntimeException('Selecione o turno.');
            }
            if (!in_array($situacao, $situacoesDisponiveis, true)) {
                throw new RuntimeException('Selecione a situação.');
            }
            $aulaTexto = $aulasDisponiveis[$aulaNum];

            $stmtV = $pdo->prepare(
                "SELECT sdp.id, pe.dtainicio, pe.dtafim
                   FROM sala_disc_prof sdp
              LEFT JOIN periodos pe ON pe.id = sdp.periodo
                  WHERE sdp.id = :id LIMIT 1"
            );
            $stmtV->execute([':id' => $vinculoId]);
            $vinc = $stmtV->fetch(PDO::FETCH_ASSOC);
            if (!$vinc) {
                throw new RuntimeException('A sala/disciplina selecionada não existe.');
            }

            $perIni = substr((string) ($vinc['dtainicio'] ?? ''), 0, 10);
            $perFim = substr((string) ($vinc['dtafim'] ?? ''), 0, 10);
            if ($perIni !== '' && $perFim !== '' && ($diaData < $perIni || $diaData > $perFim)) {
                $iniBr = DateTime::createFromFormat('Y-m-d', $perIni);
                $fimBr = DateTime::createFromFormat('Y-m-d', $perFim);
                throw new RuntimeException(
                    'A data está fora do período letivo'
                    . ($iniBr && $fimBr ? ' (' . $iniBr->format('d/m/Y') . ' a ' . $fimBr->format('d/m/Y') . ')' : '') . '.'
                );
            }

            $anoDia = (int) $dtValidacao->format('Y');
            $feriadosAno = $mapaFeriados($anoDia, $anoDia);
            if (isset($feriadosAno[$diaData])) {
                throw new RuntimeException('A data ' . $dtValidacao->format('d/m/Y') . ' é feriado (' . $feriadosAno[$diaData] . ').');
            }

            $pdo->beginTransaction();

            $stmtDup = $pdo->prepare(
                "SELECT id FROM horario_professor
                  WHERE sala_id = :sala_id AND aula = :aula AND turno = :turno AND dia = :dia
                  LIMIT 1"
            );
            $stmtDup->execute([
                ':sala_id' => $vinculoId,
                ':aula'    => $aulaTexto,
                ':turno'   => $turno,
                ':dia'     => $diaData,
            ]);
            if ($stmtDup->fetchColumn()) {
                throw new RuntimeException('DUPLICIDADE_DIA');
            }

            $stmtIns = $pdo->prepare(
                "INSERT INTO horario_professor (sala_id, aula, turno, dia, situacao)
                 VALUES (:sala_id, :aula, :turno, :dia, :situacao)"
            );
            $stmtIns->execute([
                ':sala_id'  => $vinculoId,
                ':aula'     => $aulaTexto,
                ':turno'    => $turno,
                ':dia'      => $diaData,
                ':situacao' => $situacao,
            ]);

            $pdo->commit();

            $msgSucesso = $dtValidacao->format('d/m/Y') . ' · ' . $aulaTexto . ' gravada com sucesso!';

            if ($ehAjax) {
                hpEmitirJsonDias([
                    'sucesso'  => true,
                    'tipo'     => 'toast',
                    'titulo'   => 'Dia cadastrado',
                    'mensagem' => $msgSucesso
                ]);
            }

            $_SESSION['flash_dias'] = [
                'tipo'   => 'toast',
                'titulo' => 'Dia cadastrado',
                'texto'  => $msgSucesso
            ];
        } else {
            throw new RuntimeException('Operação inválida.');
        }
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($erro->getMessage() === 'DUPLICIDADE_DIA') {
            if ($ehAjax) {
                hpEmitirJsonDias([
                    'sucesso'  => false,
                    'tipo'     => 'aviso',
                    'titulo'   => 'Data já cadastrada!',
                    'mensagem' => 'Já existe este lançamento para esta sala, data, aula e turno.'
                ]);
            }
            $_SESSION['flash_dias'] = [
                'tipo'   => 'aviso',
                'titulo' => 'Data já cadastrada!',
                'texto'  => 'Já existe este lançamento para esta sala, data, aula e turno.'
            ];
        } else {
            $msgErro = $erro->getMessage();
            if ($erro instanceof PDOException) {
                if ($erro->getCode() === '23000' && strpos($msgErro, '1451') !== false) {
                    $msgErro = 'Não é possível excluir este horário pois ele está vinculado a outros lançamentos.';
                } elseif ($erro->getCode() === '23000' && strpos($msgErro, '1452') !== false) {
                    $msgErro = 'A sala/disciplina informada não é válida.';
                } elseif (strpos($msgErro, '1062') !== false) {
                    $msgErro = 'Já existe um horário cadastrado com esta combinação.';
                }
            }
            if ($ehAjax) {
                hpEmitirJsonDias([
                    'sucesso'  => false,
                    'tipo'     => 'erro',
                    'titulo'   => 'Erro!',
                    'mensagem' => $msgErro
                ]);
            }
            $_SESSION['flash_dias'] = [
                'tipo'   => 'erro',
                'titulo' => 'Erro!',
                'texto'  => $msgErro
            ];
        }
    }

    $queryRedirect = ['pagina' => 'diario/dias'];
    if (isset($_GET['filtro_ano'])) {
        $anoGetPost = trim((string) $_GET['filtro_ano']);
        if ($anoGetPost === '' || (int) $anoGetPost > 0) {
            $queryRedirect['filtro_ano'] = $anoGetPost;
        }
    }
    foreach (['filtro_professor', 'filtro_periodo', 'filtro_disciplina', 'filtro_sala'] as $chaveFiltro) {
        if (!empty($_GET[$chaveFiltro]) && (int) $_GET[$chaveFiltro] > 0) {
            $queryRedirect[$chaveFiltro] = (int) $_GET[$chaveFiltro];
        }
    }
    if (!empty($_GET['filtro_turno']) && in_array(trim((string) $_GET['filtro_turno']), $turnosDisponiveis, true)) {
        $queryRedirect['filtro_turno'] = trim((string) $_GET['filtro_turno']);
    }
    if (!empty($_GET['p']) && (int) $_GET['p'] > 1) {
        $queryRedirect['p'] = (int) $_GET['p'];
    }
    $urlDestino = 'blank.php?' . http_build_query($queryRedirect);

    if (!headers_sent()) {
        header('Location: ' . $urlDestino);
        exit;
    }

    echo '<script>window.location.replace(' . json_encode($urlDestino, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ');</script>';
    return;
}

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

    $sqlDias = "SELECT id, sala_id, aula, turno, dia, situacao
                  FROM horario_professor
                 WHERE sala_id IN ($marcadores)";
    $paramsDias = $idsVinculos;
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
    $vid        = (int) $vinc['vinculo_id'];
    $salaTurno  = trim((string) ($vinc['sala_turno'] ?? ''));
    $turnoModal = $filtroTurno !== '' ? $filtroTurno : $salaTurno;

    $cardsDias[] = [
        'vinculo_id'        => $vid,
        'sala'              => (int) $vinc['sala'],
        'periodo'           => (int) $vinc['periodo'],
        'disciplina'        => (int) $vinc['disciplina'],
        'professor_nome'    => trim((string) ($vinc['professor_nome'] ?? '')),
        'sala_gstp'         => trim((string) ($vinc['sala_gstp'] ?? '')),
        'serie_descricao'   => trim((string) ($vinc['serie_descricao'] ?? '')),
        'sala_turno'        => $salaTurno,
        'turno_modal'       => $turnoModal,
        'periodo_sigla'     => trim((string) ($vinc['periodo_sigla'] ?? '')),
        'periodo_descricao' => trim((string) ($vinc['periodo_descricao'] ?? '')),
        'periodo_inicio'    => substr((string) ($vinc['periodo_inicio'] ?? ''), 0, 10),
        'periodo_fim'       => substr((string) ($vinc['periodo_fim'] ?? ''), 0, 10),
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
    $filtroTurno
): string {
    $query = ['pagina' => 'diario/dias', 'p' => $p];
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
    $feriadosExibidos,
    $diasSemanaAbrev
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
            $vinculoId    = (int) $card['vinculo_id'];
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

            $descricaoModal = $profNome . ' · '
                . ($card['sala_gstp'] !== '' ? $card['sala_gstp'] : ('Sala #' . $salaId))
                . ' · ' . $discTitulo
                . ' (' . $periodoTitulo . ')';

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

            <div class="dias-lista-label">
              <i class="ti ti-calendar" aria-hidden="true"></i>
              Aulas lançadas<?= $filtroTurno !== '' ? (' (' . e($filtroTurno) . ')') : '' ?>:
            </div>

            <div class="dias-lista-container">
              <?php if (!empty($card['dias'])): ?>
                <?php foreach ($card['dias'] as $dRow):
                    $idDiaRow  = (int) $dRow['id'];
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
                    $subInfo  = implode(' · ', $subPartes);
                    $labelExc = $dataFmt . ($aulaRow !== '' ? (' · ' . $aulaRow) : '') . ' - ' . $discTitulo;
                    $classeLinha = trim(($ehFerRow ? 'is-feriado ' : '') . ($ehInativo ? 'is-inativo' : ''));
                ?>
                  <div class="dias-item-linha <?= e($classeLinha) ?>">
                    <div>
                      <span class="dias-item-data"><?= e(($diaSem !== '' ? $diaSem . ', ' : '') . $dataFmt) ?></span>
                      <?php if ($aulaRow !== ''): ?>
                        <span class="dias-item-badge"><?= e($aulaRow) ?></span>
                      <?php endif; ?>
                      <div class="dias-item-sub"><?= e($subInfo) ?></div>
                    </div>
                    <button type="button"
                            class="dias-btn-excluir-item"
                            data-acao="excluir_dia"
                            data-id="<?= $idDiaRow ?>"
                            data-descricao="<?= e($labelExc) ?>"
                            title="Excluir esta aula"
                            aria-label="Excluir aula de <?= e($dataFmt) ?>">
                      <i class="ti ti-trash" aria-hidden="true"></i>
                    </button>
                  </div>
                <?php endforeach; ?>
              <?php else: ?>
                <div class="dias-vazio-lista">
                  <?= $filtroTurno !== ''
                      ? ('Nenhuma aula no turno ' . e($filtroTurno) . ' para este vínculo.')
                      : 'Nenhuma aula cadastrada para este professor nesta disciplina e período.' ?>
                </div>
              <?php endif; ?>
            </div>

            <div class="dias-card-rodape">
              <div class="dias-contadores">
                <div>Aulas: <strong><?= $totalAulas ?></strong> · Dias: <strong><?= $totalDias ?></strong></div>
                <div>Feriados: <strong><?= $totalFeriados ?></strong></div>
              </div>
              <button type="button"
                      class="dias-btn-inserir"
                      data-acao="inserir_dia"
                      data-vinculo="<?= $vinculoId ?>"
                      data-turno="<?= e($card['turno_modal']) ?>"
                      data-inicio="<?= e($card['periodo_inicio']) ?>"
                      data-fim="<?= e($card['periodo_fim']) ?>"
                      data-descricao="<?= e($descricaoModal) ?>">
                <i class="ti ti-calendar-plus" aria-hidden="true"></i>Inserir dia
              </button>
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

    hpEmitirJsonDias([
        'sucesso'         => true,
        'html'            => $htmlGrade,
        'total_registros' => $total_registros,
        'pagina_atual'    => $pagina_atual,
        'total_paginas'   => $total_paginas,
    ]);
}

$flash = $_SESSION['flash_dias'] ?? null;
unset($_SESSION['flash_dias']);
$mostrarBotaoLimpar = $temFiltroAtivo;
?>

<link rel="stylesheet" href="<?= e(assetDias('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetDias('estilos/dias.css')) ?>">

<?php if ($flash): ?>
<div id="flashDiasData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Dias</span>
</nav>

<section class="card alunos-card">
  <div class="dias-toolbar">
    <div class="dias-toolbar-titulo">
      <div class="card-title">Dias</div>
      <div class="card-note">Aulas do professor por sala, período e disciplina</div>
    </div>

    <div class="dias-toolbar-controles">
      <form method="get" action="blank.php" class="dias-filtro-form" id="formFiltrosDias" data-ano-padrao="<?= $anoAtual ?>">
        <input type="hidden" name="pagina" value="diario/dias">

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
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/dias">Limpar</a>
        <?php endif; ?>
      </form>
    </div>
  </div>

  <div id="areaResultadosDias">
    <?php $renderizarGradeDias(); ?>
  </div>
</section>

<div class="aluno-overlay" id="modalDiaEspecifico" data-endpoint="blank.php?pagina=diario/dias" role="dialog" aria-modal="true" aria-labelledby="modalDiaEspecificoTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formInserirDiaEspecifico" novalidate>
      <input type="hidden" name="acao_dias" value="inserir">
      <input type="hidden" id="card_vinculo" name="vinculo" value="">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-calendar-plus" aria-hidden="true"></i>
          <span id="modalDiaEspecificoTitulo">Inserir dia</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="dias-disciplina-box" style="margin-bottom: 12px;">
          <strong id="info_sala_disciplina"></strong>
        </div>

        <div class="aluno-campo">
          <label for="card_dia">Data *</label>
          <input class="aluno-input" type="date" id="card_dia" name="dia" required>
        </div>

        <div class="aluno-campo">
          <label for="card_aula">Aula *</label>
          <select class="aluno-input dias-modal-select" id="card_aula" name="aula" required>
            <option value="">-- Selecione a aula --</option>
            <?php foreach ($aulasDisponiveis as $numAula => $rotuloAula): ?>
              <option value="<?= $numAula ?>"><?= e($rotuloAula) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="aluno-campo">
          <label for="card_turno">Turno *</label>
          <select class="aluno-input dias-modal-select" id="card_turno" name="turno" required>
            <option value="">-- Selecione o turno --</option>
            <?php foreach ($turnosDisponiveis as $turnoOp): ?>
              <option value="<?= e($turnoOp) ?>"><?= e($turnoOp) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="aluno-campo">
          <label for="card_situacao">Situação *</label>
          <select class="aluno-input dias-modal-select" id="card_situacao" name="situacao" required>
            <?php foreach ($situacoesDisponiveis as $sitOp): ?>
              <option value="<?= e($sitOp) ?>"><?= e($sitOp) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarDiaEspecifico">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetDias('scripts/dias.js')) ?>"></script>