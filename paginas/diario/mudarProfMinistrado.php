<?php
/**
 * PRISMA - Mudar Professor em ministrados (a partir da data escolhida)
 * Caminho: /prisma/paginas/diario/mudarProfMinistrado.php (blank.php?pagina=diario/mudarProfMinistrado)
 * Estilos: /prisma/estilos/mudarProfMinistrado.css
 * Scripts: /prisma/scripts/mudarProfMinistrado.js
 *
 * Observação de modelagem:
 *  - `ministrados.sala` referencia `sala_disc_prof.id` (sdp.id = m.sala).
 *  - `ministrados` possui `sala`, `professor`, `periodo` e `dia`.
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

if (!function_exists('assetMudarProfMinistrado')) {
    function assetMudarProfMinistrado(string $caminhoRelativo): string {
        $caminho = '/prisma/' . ltrim($caminhoRelativo, '/');
        return (string) preg_replace('#(/prisma)(?:/prisma)+(?=/)#', '$1', $caminho);
    }
}

if (!function_exists('mpmEmitirJson')) {
    function mpmEmitirJson(array $dados): void {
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

if (!function_exists('mpmIdUsuarioLogado')) {
    function mpmIdUsuarioLogado(): int {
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

if (!function_exists('mpmUsuarioEhProfessor')) {
    function mpmUsuarioEhProfessor(PDO $pdo, int $usuarioId): bool {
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
            error_log('mudarProfMinistrado: falha ao identificar usuário logado - ' . $erro->getMessage());
            return false;
        }
    }
}

if (!function_exists('mpmVincularParametros')) {
    function mpmVincularParametros(PDOStatement $stmt, array $parametros): void {
        foreach ($parametros as $chave => $valor) {
            $stmt->bindValue($chave, $valor, is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}

$usuarioLogadoId         = mpmIdUsuarioLogado();
$anoAtual               = (int) date('Y');
$bloqueadoProfessor      = mpmUsuarioEhProfessor($pdo, $usuarioLogadoId);
$rotaMudarProfMinistrado = $baseBlank . '?pagina=diario/mudarProfMinistrado';

/* ==========================================================================
   PARÂMETROS (GET na consulta / POST na atualização)
   ========================================================================== */
$entrada = ($_SERVER['REQUEST_METHOD'] === 'POST') ? $_POST : $_GET;

$filtroPeriodo    = max(0, (int) ($entrada['filtro_periodo'] ?? 0));
$filtroDisciplina = max(0, (int) ($entrada['filtro_disciplina'] ?? 0));
$filtroSala       = max(0, (int) ($entrada['filtro_sala'] ?? 0));
$filtroProfessor  = $bloqueadoProfessor ? $usuarioLogadoId : max(0, (int) ($entrada['filtro_professor'] ?? 0));

if (!array_key_exists('filtro_ano', $entrada)) {
    $filtroAno = $anoAtual;
} else {
    $filtroAnoRaw = trim((string) $entrada['filtro_ano']);
    $filtroAno    = ($filtroAnoRaw === '') ? 0 : (int) $filtroAnoRaw;
}

/* Data inicial: verificada diretamente em `ministrados.dia` (m.dia >= :f_data) */
$dataGet    = trim((string) ($entrada['filtro_data'] ?? ''));
$filtroData = '';
if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dataGet, $partesData)
    && checkdate((int) $partesData[2], (int) $partesData[3], (int) $partesData[1])) {
    $filtroData = $dataGet;
}
$dataFiltroObj = $filtroData !== '' ? DateTime::createFromFormat('Y-m-d', $filtroData) : false;
$dataFiltroFmt = $dataFiltroObj ? $dataFiltroObj->format('d/m/Y') : '';

$todosParametrosPreenchidos = (
    $filtroAno > 0
    && $filtroProfessor > 0
    && $filtroPeriodo > 0
    && $filtroDisciplina > 0
    && $filtroSala > 0
    && $filtroData !== ''
);

/**
 * Monta condições e parâmetros para os registros de `ministrados m`
 * onde `m.sala` aponta para `sala_disc_prof.id` (`sdp.id = m.sala`)
 * e `m.dia >= :f_data` atende aos parâmetros escolhidos.
 */
$montarFiltroMinistrados = function () use (
    $filtroAno,
    $filtroProfessor,
    $filtroPeriodo,
    $filtroDisciplina,
    $filtroSala,
    $filtroData
): array {
    $cond = [
        'm.professor = :f_professor',
        'm.periodo   = :f_periodo',
        'm.sala      = :f_sala',
        'm.dia      >= :f_data',
    ];
    $par = [
        ':f_professor' => $filtroProfessor,
        ':f_periodo'   => $filtroPeriodo,
        ':f_sala'      => $filtroSala,
        ':f_data'      => $filtroData,
    ];

    if ($filtroDisciplina > 0) {
        $cond[] = 'sdp.disciplina = :f_disciplina';
        $par[':f_disciplina'] = $filtroDisciplina;
    }

    if ($filtroAno > 0) {
        $cond[] = 'sdp.ano = :f_ano';
        $par[':f_ano'] = $filtroAno;
    }

    return [$cond, $par];
};

/* ==========================================================================
   ATUALIZAÇÃO DA COLUNA `professor` EM `ministrados` (POST) — SEM APAGAR
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (trim((string) ($_POST['acao_mudar_prof_ministrado'] ?? '')) !== '1') {
            throw new RuntimeException('Operação inválida.');
        }
        if ($usuarioLogadoId <= 0) {
            throw new RuntimeException('Não foi possível identificar o usuário logado.');
        }
        if (!$todosParametrosPreenchidos) {
            throw new RuntimeException('Escolha todos os parâmetros (ano, professor, período, disciplina, sala e data).');
        }

        $novoProfessorId = max(0, (int) ($_POST['novo_professor'] ?? 0));
        if ($novoProfessorId <= 0) {
            throw new RuntimeException('Selecione na lista o novo professor.');
        }

        $stmtProf = $pdo->prepare(
            "SELECT u.id, u.nome
               FROM usuarios u
          LEFT JOIN funcoes f ON f.id = u.cargo
              WHERE u.id = :id
              LIMIT 1"
        );
        $stmtProf->execute([':id' => $novoProfessorId]);
        $dadosNovoProf = $stmtProf->fetch(PDO::FETCH_ASSOC);
        if (!$dadosNovoProf) {
            throw new RuntimeException('O professor selecionado não foi encontrado.');
        }

        if ($novoProfessorId === $filtroProfessor) {
            throw new RuntimeException('O professor selecionado já é o professor atual para os parâmetros informados.');
        }

        [$condUpd, $parUpd] = $montarFiltroMinistrados();
        $whereUpd = ' WHERE ' . implode(' AND ', $condUpd);

        $pdo->beginTransaction();

        $sqlUpd = "UPDATE ministrados m
               INNER JOIN sala_disc_prof sdp ON sdp.id = m.sala
                      SET m.professor = :novo_professor"
                  . $whereUpd;
        $parUpd[':novo_professor'] = $novoProfessorId;

        $stmtUpd = $pdo->prepare($sqlUpd);
        mpmVincularParametros($stmtUpd, $parUpd);
        $stmtUpd->execute();
        $totalAtualizados = $stmtUpd->rowCount();

        if ($totalAtualizados === 0) {
            $pdo->rollBack();
            throw new RuntimeException('Nenhum registro encontrado em ministrados com dia >= ' . $dataFiltroFmt . ' para os parâmetros informados.');
        }

        $pdo->commit();

        $nomeNovoProf = trim((string) ($dadosNovoProf['nome'] ?? ('#' . $novoProfessorId)));

        mpmEmitirJson([
            'sucesso'           => true,
            'titulo'            => 'Professor alterado!',
            'mensagem'          => $totalAtualizados . ' registro(s) em ministrados (dia >= ' . $dataFiltroFmt . ') atualizado(s) para ' . $nomeNovoProf . '.',
            'total_atualizados' => $totalAtualizados,
            'novo_professor'    => $novoProfessorId,
        ]);
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $msgErro = $erro->getMessage();
        if ($erro instanceof PDOException) {
            error_log('mudarProfMinistrado: falha ao atualizar ministrados - ' . $msgErro);
            $msgErro = 'Não foi possível atualizar o professor em ministrados. Nenhum dado foi alterado.';
        }
        mpmEmitirJson([
            'sucesso'  => false,
            'tipo'     => 'erro',
            'titulo'   => 'Erro!',
            'mensagem' => $msgErro,
        ]);
    }
}

/* ==========================================================================
   LISTA DE PROFESSORES EM ORDEM ALFABÉTICA (EXIBIDA APÓS OS PARÂMETROS)
   ========================================================================== */
$professoresAlfabeticos = [];
$totalMinistradosCorrespondentes = 0;

if ($todosParametrosPreenchidos) {
    [$condCnt, $parCnt] = $montarFiltroMinistrados();
    $stmtCnt = $pdo->prepare(
        "SELECT COUNT(*)
           FROM ministrados m
     INNER JOIN sala_disc_prof sdp ON sdp.id = m.sala
          WHERE " . implode(' AND ', $condCnt)
    );
    mpmVincularParametros($stmtCnt, $parCnt);
    $stmtCnt->execute();
    $totalMinistradosCorrespondentes = (int) $stmtCnt->fetchColumn();

    /* Todos os professores existentes em ordem alfabética (código = u.id, nome = u.nome) */
    $professoresAlfabeticos = $pdo->query(
        "SELECT u.id, u.nome
           FROM usuarios u
     INNER JOIN funcoes f ON f.id = u.cargo
          WHERE LOWER(f.cargo) LIKE '%professor%'
          ORDER BY u.nome ASC, u.id ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
}

/* ==========================================================================
   OPÇÕES DOS PARÂMETROS (buscando em `ministrados` via `sdp.id = m.sala` quando há data)
   ========================================================================== */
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
    $sqlProfs = "SELECT DISTINCT u.id, u.nome
                   FROM usuarios u
             INNER JOIN funcoes f ON f.id = u.cargo
             INNER JOIN ministrados m ON m.professor = u.id
             INNER JOIN sala_disc_prof sdp ON sdp.id = m.sala
                  WHERE LOWER(f.cargo) LIKE '%professor%'";
    $parProfs = [];
    if ($filtroAno > 0) {
        $sqlProfs .= " AND sdp.ano = :p_ano";
        $parProfs[':p_ano'] = $filtroAno;
    }
    if ($filtroData !== '') {
        $sqlProfs .= " AND m.dia >= :p_data";
        $parProfs[':p_data'] = $filtroData;
    }
    $sqlProfs .= " ORDER BY u.nome ASC, u.id ASC";

    $stmtProfs = $pdo->prepare($sqlProfs);
    mpmVincularParametros($stmtProfs, $parProfs);
    $stmtProfs->execute();
    $listaProfessoresFiltro = $stmtProfs->fetchAll(PDO::FETCH_ASSOC);
}

/* Base em `ministrados m` ligada a `sala_disc_prof sdp` (`sdp.id = m.sala`) */
$condBaseMin = [];
$parBaseMin  = [];
if ($filtroProfessor > 0) {
    $condBaseMin[] = 'm.professor = :b_professor';
    $parBaseMin[':b_professor'] = $filtroProfessor;
}
if ($filtroAno > 0) {
    $condBaseMin[] = 'sdp.ano = :b_ano';
    $parBaseMin[':b_ano'] = $filtroAno;
}
if ($filtroData !== '') {
    $condBaseMin[] = 'm.dia >= :b_data';
    $parBaseMin[':b_data'] = $filtroData;
}
$whereBaseMin = $condBaseMin ? (' WHERE ' . implode(' AND ', $condBaseMin)) : '';

$stmtPeriodos = $pdo->prepare(
    "SELECT DISTINCT pe.id, pe.sigla, pe.descricao
       FROM periodos pe
 INNER JOIN ministrados m ON m.periodo = pe.id
 INNER JOIN sala_disc_prof sdp ON sdp.id = m.sala"
    . $whereBaseMin . "
      ORDER BY pe.id DESC"
);
mpmVincularParametros($stmtPeriodos, $parBaseMin);
$stmtPeriodos->execute();
$listaPeriodosFiltro = $stmtPeriodos->fetchAll(PDO::FETCH_ASSOC);

$condDiscMin = $condBaseMin;
$parDiscMin  = $parBaseMin;
if ($filtroPeriodo > 0) {
    $condDiscMin[] = 'm.periodo = :b_periodo';
    $parDiscMin[':b_periodo'] = $filtroPeriodo;
}
$whereDiscMin = $condDiscMin ? (' WHERE ' . implode(' AND ', $condDiscMin)) : '';

$stmtDisciplinas = $pdo->prepare(
    "SELECT DISTINCT di.ID AS id, di.codigo, di.nome
       FROM disciplinas di
 INNER JOIN sala_disc_prof sdp ON sdp.disciplina = di.ID
 INNER JOIN ministrados m ON m.sala = sdp.id"
    . $whereDiscMin . "
      ORDER BY di.nome ASC, di.codigo ASC"
);
mpmVincularParametros($stmtDisciplinas, $parDiscMin);
$stmtDisciplinas->execute();
$listaDisciplinasFiltro = $stmtDisciplinas->fetchAll(PDO::FETCH_ASSOC);

$condSalaMin = $condDiscMin;
$parSalaMin  = $parDiscMin;
if ($filtroDisciplina > 0) {
    $condSalaMin[] = 'sdp.disciplina = :b_disciplina';
    $parSalaMin[':b_disciplina'] = $filtroDisciplina;
}
$whereSalaMin = $condSalaMin ? (' WHERE ' . implode(' AND ', $condSalaMin)) : '';

/* Cada opção do select representa o id do vínculo em sala_disc_prof (`sdp.id = m.sala`) */
$stmtSalas = $pdo->prepare(
    "SELECT DISTINCT sdp.id, sa.gstp, se.descricao AS serie_descricao
       FROM ministrados m
 INNER JOIN sala_disc_prof sdp ON sdp.id = m.sala
  LEFT JOIN salas sa ON sa.id = sdp.sala
  LEFT JOIN series se ON se.id = sa.serie"
    . $whereSalaMin . "
      ORDER BY sa.gstp ASC, sdp.id ASC"
);
mpmVincularParametros($stmtSalas, $parSalaMin);
$stmtSalas->execute();
$listaSalasFiltro = $stmtSalas->fetchAll(PDO::FETCH_ASSOC);

$temFiltroAtivo = (
    $filtroPeriodo > 0
    || $filtroDisciplina > 0
    || $filtroSala > 0
    || $filtroData !== ''
    || ($filtroProfessor > 0 && !$bloqueadoProfessor)
    || ($filtroAno > 0 && $filtroAno !== $anoAtual)
);

$renderizarControlesForm = function () use (
    $baseBlank,
    $rotaMudarProfMinistrado,
    $anoAtual,
    $filtroAno,
    $listaAnosFiltro,
    $bloqueadoProfessor,
    $listaProfessoresFiltro,
    $filtroProfessor,
    $listaPeriodosFiltro,
    $filtroPeriodo,
    $listaDisciplinasFiltro,
    $filtroDisciplina,
    $listaSalasFiltro,
    $filtroSala,
    $filtroData
): void {
    ?>
    <form method="get" action="<?= e($baseBlank) ?>" class="mpm-filtro-form" id="formFiltrosMpm"
          data-ano-padrao="<?= $anoAtual ?>"
          data-endpoint="<?= e($rotaMudarProfMinistrado) ?>">
      <input type="hidden" name="pagina" value="diario/mudarProfMinistrado">

      <label class="mpm-campo">
        <i class="ti ti-calendar-event" aria-hidden="true"></i>
        <select name="filtro_ano" id="filtro_ano" aria-label="Escolher ano">
          <option value="">Escolha o ano</option>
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
      <label class="mpm-campo">
        <i class="ti ti-user" aria-hidden="true"></i>
        <select name="filtro_professor" id="filtro_professor" aria-label="Escolher professor atual">
          <option value="">Escolha o professor atual</option>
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

      <label class="mpm-campo">
        <i class="ti ti-calendar-stats" aria-hidden="true"></i>
        <select name="filtro_periodo" id="filtro_periodo" aria-label="Escolher período">
          <option value="">Escolha o período</option>
          <?php foreach ($listaPeriodosFiltro as $perItem):
              $idPer     = (int) $perItem['id'];
              $sigPer    = trim((string) ($perItem['sigla'] ?? ''));
              $descPer   = trim((string) ($perItem['descricao'] ?? ''));
              $rotuloPer = $sigPer !== '' && $descPer !== '' ? ($sigPer . ' - ' . $descPer) : ($descPer !== '' ? $descPer : ($sigPer !== '' ? $sigPer : ('Período #' . $idPer)));
          ?>
            <option value="<?= $idPer ?>" <?= $idPer === $filtroPeriodo ? 'selected' : '' ?>>
              <?= e($rotuloPer) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="mpm-campo">
        <i class="ti ti-book" aria-hidden="true"></i>
        <select name="filtro_disciplina" id="filtro_disciplina" aria-label="Escolher disciplina">
          <option value="">Escolha a disciplina</option>
          <?php foreach ($listaDisciplinasFiltro as $discItem):
              $idDisc     = (int) $discItem['id'];
              $codDisc    = trim((string) ($discItem['codigo'] ?? ''));
              $nomeDisc   = trim((string) ($discItem['nome'] ?? ''));
              $rotuloDisc = ($codDisc !== '' ? ($codDisc . ' - ') : '') . ($nomeDisc !== '' ? $nomeDisc : ('Disciplina #' . $idDisc));
          ?>
            <option value="<?= $idDisc ?>" <?= $idDisc === $filtroDisciplina ? 'selected' : '' ?>>
              <?= e($rotuloDisc) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="mpm-campo">
        <i class="ti ti-door" aria-hidden="true"></i>
        <select name="filtro_sala" id="filtro_sala" aria-label="Escolher sala">
          <option value="">Escolha a sala</option>
          <?php foreach ($listaSalasFiltro as $salaItem):
              $idSala     = (int) $salaItem['id'];
              $gstpSala   = trim((string) ($salaItem['gstp'] ?? ''));
              $serieSala  = trim((string) ($salaItem['serie_descricao'] ?? ''));
              $rotuloSala = ($gstpSala !== '' ? $gstpSala : ('Vínculo #' . $idSala)) . ($serieSala !== '' ? (' · ' . $serieSala) : '');
          ?>
            <option value="<?= $idSala ?>" <?= $idSala === $filtroSala ? 'selected' : '' ?>>
              <?= e($rotuloSala) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="mpm-campo mpm-campo-data" for="filtro_data">
        <i class="ti ti-calendar-due" aria-hidden="true"></i>
        <span class="mpm-campo-rotulo">A partir de</span>
        <input type="date" name="filtro_data" id="filtro_data" value="<?= e($filtroData) ?>" aria-label="Alterar registros de ministrados a partir da data">
      </label>

      <button type="button" class="mpm-btn-alterar" id="btnAlterarProfessorMin" disabled title="Escolha todos os parâmetros, a data e selecione um professor na lista">
        <i class="ti ti-user-check" aria-hidden="true"></i>
        <span>Alterar professor</span>
      </button>
    </form>
    <?php
};

$renderizarListaProfessores = function () use (
    $todosParametrosPreenchidos,
    $professoresAlfabeticos,
    $totalMinistradosCorrespondentes,
    $filtroProfessor,
    $dataFiltroFmt
): void {
    if (!$todosParametrosPreenchidos): ?>
      <div class="alunos-vazio">
        Escolha todos os parâmetros (ano, professor, período, disciplina, sala e data) para listar os professores em ordem alfabética e alterar os registros de <strong>ministrados</strong>.
      </div>
    <?php elseif ($totalMinistradosCorrespondentes === 0): ?>
      <div class="alunos-vazio">
        Nenhum registro encontrado em <strong>ministrados</strong> com <strong>dia &ge; <?= e($dataFiltroFmt) ?></strong> para os parâmetros informados.
      </div>
    <?php elseif (empty($professoresAlfabeticos)): ?>
      <div class="alunos-vazio">
        Nenhum professor encontrado na base de dados.
      </div>
    <?php else: ?>
      <div class="mpm-seletor-prof" id="painelSeletorProfessorMin">
        <div class="mpm-seletor-topo">
          <div class="mpm-seletor-titulo">
            <i class="ti ti-users" aria-hidden="true"></i>
            <span>Selecione o novo professor (ordem alfabética)</span>
          </div>
          <div class="mpm-seletor-meta">
            <strong><?= $totalMinistradosCorrespondentes ?></strong> registro(s) em <strong>ministrados</strong> (dia &ge; <strong><?= e($dataFiltroFmt) ?></strong>) serão atualizados
          </div>
        </div>

        <div class="mpm-seletor-corpo">
          <div class="mpm-busca-prof-box">
            <i class="ti ti-search" aria-hidden="true"></i>
            <input type="search"
                   id="buscaProfessorNovo"
                   placeholder="Filtrar lista de professores por código ou nome..."
                   aria-label="Filtrar lista de professores por código ou nome">
          </div>

          <div class="mpm-lista-professores" id="listaProfessoresRadio" role="radiogroup" aria-label="Professores em ordem alfabética">
            <?php foreach ($professoresAlfabeticos as $prof):
                $idProf     = (int) $prof['id'];
                $nomeProf   = trim((string) ($prof['nome'] ?? ''));
                $jaAtual    = ($idProf === $filtroProfessor);
                $textoBusca = mb_strtolower($idProf . ' ' . $nomeProf, 'UTF-8');
            ?>
              <label class="mpm-radio-item" data-busca="<?= e($textoBusca) ?>">
                <input type="radio"
                       name="novo_professor"
                       value="<?= $idProf ?>"
                       <?= $jaAtual ? 'disabled' : '' ?>>
                <span class="mpm-prof-codigo">#<?= $idProf ?></span>
                <span class="mpm-prof-nome" title="<?= e($nomeProf . ($jaAtual ? ' (Professor atual)' : '')) ?>">
                  <?= e($nomeProf) ?><?= $jaAtual ? ' (atual)' : '' ?>
                </span>
              </label>
            <?php endforeach; ?>
          </div>

          <div class="mpm-seletor-rodape">
            <span>Total de professores listados: <strong><?= count($professoresAlfabeticos) ?></strong></span>
            <span>Apenas a coluna <strong>professor</strong> de <strong>ministrados</strong> (dia &ge; <?= e($dataFiltroFmt) ?>) será alterada</span>
          </div>
        </div>
      </div>
    <?php endif;
};

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    ob_start();
    $renderizarControlesForm();
    $htmlControles = (string) ob_get_clean();

    ob_start();
    $renderizarListaProfessores();
    $htmlLista = (string) ob_get_clean();

    mpmEmitirJson([
        'sucesso'                        => true,
        'html_controles'                 => $htmlControles,
        'html'                           => $htmlLista,
        'todos_parametros_preenchidos' => $todosParametrosPreenchidos,
        'total_ministrados'              => $totalMinistradosCorrespondentes,
    ]);
}
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="stylesheet" href="<?= e(assetMudarProfMinistrado('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetMudarProfMinistrado('estilos/mudarProfMinistrado.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="<?= e($baseBlank) ?>?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Mudar professor (ministrados)</span>
</nav>

<section class="card alunos-card">
  <div class="mpm-toolbar">
    <div class="mpm-toolbar-topo" id="mpmToolbarTopo">
      <div class="mpm-toolbar-titulo">
        <div class="card-title">Mudar Professor em ministrados</div>
        <div class="card-note">Escolha os parâmetros e a data inicial: registros buscados em ministrados.dia &ge; data via sala_disc_prof.id</div>
      </div>

      <?php if ($temFiltroAtivo): ?>
        <a class="btn-ghost alunos-limpar" href="<?= e($rotaMudarProfMinistrado) ?>">
          <i class="ti ti-eraser" aria-hidden="true"></i>Limpar
        </a>
      <?php endif; ?>
    </div>

    <div class="mpm-toolbar-controles" id="areaControlesMpm">
      <?php $renderizarControlesForm(); ?>
    </div>
  </div>

  <div id="areaResultadosMpm">
    <?php $renderizarListaProfessores(); ?>
  </div>
</section>

<script src="<?= e(assetMudarProfMinistrado('scripts/mudarProfMinistrado.js')) ?>?v=<?= time() ?>"></script>