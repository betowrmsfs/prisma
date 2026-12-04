<?php
/**
 * PRISMA - Mudar Professor em sala_disc_prof
 * Caminho: /prisma/paginas/diario/mudarProfessor.php (blank.php?pagina=diario/mudarProfessor)
 * Estilos: /prisma/estilos/mudarProfessor.css
 * Scripts: /prisma/scripts/mudarProfessor.js
 *
 * Fluxo:
 *  1) O usuário escolhe os parâmetros (ano, professor, período, disciplina, sala).
 *  2) Após escolher todos os parâmetros, é exibida a lista completa de professores
 *     em ordem alfabética com código e nome, e um radio button na frente de cada um.
 *  3) Ao confirmar, o servidor atualiza APENAS a coluna `professor` na tabela
 *     `sala_disc_prof` para os registros que atendem a todos os parâmetros
 *     (sem apagar nenhum registro).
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

if (!function_exists('assetMudarProfessor')) {
    function assetMudarProfessor(string $caminhoRelativo): string {
        $caminho = '/prisma/' . ltrim($caminhoRelativo, '/');
        return (string) preg_replace('#(/prisma)(?:/prisma)+(?=/)#', '$1', $caminho);
    }
}

if (!function_exists('mdpEmitirJson')) {
    function mdpEmitirJson(array $dados): void {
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

if (!function_exists('mdpIdUsuarioLogado')) {
    function mdpIdUsuarioLogado(): int {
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

if (!function_exists('mdpUsuarioEhProfessor')) {
    function mdpUsuarioEhProfessor(PDO $pdo, int $usuarioId): bool {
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
            error_log('mudarProfessor: falha ao identificar usuário logado - ' . $erro->getMessage());
            return false;
        }
    }
}

if (!function_exists('mdpVincularParametros')) {
    function mdpVincularParametros(PDOStatement $stmt, array $parametros): void {
        foreach ($parametros as $chave => $valor) {
            $stmt->bindValue($chave, $valor, is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}

$usuarioLogadoId    = mdpIdUsuarioLogado();
$anoAtual          = (int) date('Y');
$bloqueadoProfessor = mdpUsuarioEhProfessor($pdo, $usuarioLogadoId);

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

$todosParametrosPreenchidos = (
    $filtroAno > 0
    && $filtroProfessor > 0
    && $filtroPeriodo > 0
    && $filtroDisciplina > 0
    && $filtroSala > 0
);

/**
 * Monta condições e parâmetros para os registros de `sala_disc_prof sdp`
 * que atendem a todos os parâmetros escolhidos.
 */
$montarFiltroSalaDiscProf = function () use (
    $filtroAno,
    $filtroProfessor,
    $filtroPeriodo,
    $filtroDisciplina,
    $filtroSala
): array {
    $cond = [
        'sdp.ano = :f_ano',
        'sdp.professor = :f_professor',
        'sdp.periodo = :f_periodo',
        'sdp.disciplina = :f_disciplina',
        'sdp.sala = :f_sala',
    ];
    $par = [
        ':f_ano'        => $filtroAno,
        ':f_professor'  => $filtroProfessor,
        ':f_periodo'    => $filtroPeriodo,
        ':f_disciplina' => $filtroDisciplina,
        ':f_sala'       => $filtroSala,
    ];
    return [$cond, $par];
};

/* ==========================================================================
   ATUALIZAÇÃO DA COLUNA `professor` EM `sala_disc_prof` (POST) — SEM APAGAR
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (trim((string) ($_POST['acao_mudar_professor'] ?? '')) !== '1') {
            throw new RuntimeException('Operação inválida.');
        }
        if ($usuarioLogadoId <= 0) {
            throw new RuntimeException('Não foi possível identificar o usuário logado.');
        }
        if (!$todosParametrosPreenchidos) {
            throw new RuntimeException('Escolha todos os parâmetros (ano, professor, período, disciplina e sala).');
        }

        $novoProfessorId = max(0, (int) ($_POST['novo_professor'] ?? 0));
        if ($novoProfessorId <= 0) {
            throw new RuntimeException('Selecione na lista o professor que assumirá o vínculo.');
        }

        /* Confirma que o professor escolhido existe */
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

        [$condUpd, $parUpd] = $montarFiltroSalaDiscProf();
        $whereUpd = ' WHERE ' . implode(' AND ', $condUpd);

        $pdo->beginTransaction();

        $sqlUpd = "UPDATE sala_disc_prof sdp
                      SET sdp.professor = :novo_professor"
                  . $whereUpd;
        $parUpd[':novo_professor'] = $novoProfessorId;

        $stmtUpd = $pdo->prepare($sqlUpd);
        mdpVincularParametros($stmtUpd, $parUpd);
        $stmtUpd->execute();
        $totalAtualizados = $stmtUpd->rowCount();

        if ($totalAtualizados === 0) {
            $pdo->rollBack();
            throw new RuntimeException('Nenhum registro encontrado em sala_disc_prof para os parâmetros informados.');
        }

        $pdo->commit();

        $nomeNovoProf = trim((string) ($dadosNovoProf['nome'] ?? ('#' . $novoProfessorId)));

        mdpEmitirJson([
            'sucesso'           => true,
            'titulo'            => 'Professor alterado!',
            'mensagem'          => $totalAtualizados . ' registro(s) atualizado(s) em sala_disc_prof para ' . $nomeNovoProf . '.',
            'total_atualizados' => $totalAtualizados,
            'novo_professor'    => $novoProfessorId,
        ]);
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $msgErro = $erro->getMessage();
        if ($erro instanceof PDOException) {
            error_log('mudarProfessor: falha ao atualizar sala_disc_prof - ' . $msgErro);
            $msgErro = 'Não foi possível atualizar o professor. Nenhum dado foi alterado.';
        }
        mdpEmitirJson([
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
$totalVinculosCorrespondentes = 0;

if ($todosParametrosPreenchidos) {
    [$condCnt, $parCnt] = $montarFiltroSalaDiscProf();
    $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM sala_disc_prof sdp WHERE " . implode(' AND ', $condCnt));
    mdpVincularParametros($stmtCnt, $parCnt);
    $stmtCnt->execute();
    $totalVinculosCorrespondentes = (int) $stmtCnt->fetchColumn();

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
   OPÇÕES DOS PARÂMETROS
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
    $listaProfessoresFiltro = $pdo->query(
        "SELECT DISTINCT u.id, u.nome
           FROM usuarios u
     INNER JOIN funcoes f ON f.id = u.cargo
     INNER JOIN sala_disc_prof sdp ON sdp.professor = u.id
          WHERE LOWER(f.cargo) LIKE '%professor%'
          ORDER BY u.nome ASC, u.id ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
}

$condProfLogadoFiltro = $bloqueadoProfessor ? ' WHERE sdp.professor = ' . (int) $usuarioLogadoId : '';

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

$temFiltroAtivo = (
    $filtroPeriodo > 0
    || $filtroDisciplina > 0
    || $filtroSala > 0
    || ($filtroProfessor > 0 && !$bloqueadoProfessor)
    || ($filtroAno > 0 && $filtroAno !== $anoAtual)
);

$renderizarListaProfessores = function () use (
    $todosParametrosPreenchidos,
    $professoresAlfabeticos,
    $totalVinculosCorrespondentes,
    $filtroProfessor
): void {
    if (!$todosParametrosPreenchidos): ?>
      <div class="alunos-vazio">
        Escolha todos os parâmetros (ano, professor, período, disciplina e sala) para exibir a lista de professores e realizar a alteração.
      </div>
    <?php elseif ($totalVinculosCorrespondentes === 0): ?>
      <div class="alunos-vazio">
        Nenhum registro encontrado em <strong>sala_disc_prof</strong> para os parâmetros informados.
      </div>
    <?php elseif (empty($professoresAlfabeticos)): ?>
      <div class="alunos-vazio">
        Nenhum professor encontrado na base de dados.
      </div>
    <?php else: ?>
      <div class="mdp-seletor-prof" id="painelSeletorProfessor">
        <div class="mdp-seletor-topo">
          <div class="mdp-seletor-titulo">
            <i class="ti ti-users" aria-hidden="true"></i>
            <span>Selecione o novo professor (ordem alfabética)</span>
          </div>
          <div class="mdp-seletor-meta">
            <strong><?= $totalVinculosCorrespondentes ?></strong> registro(s) em <strong>sala_disc_prof</strong> serão atualizados
          </div>
        </div>

        <div class="mdp-seletor-corpo">
          <div class="mdp-busca-prof-box">
            <i class="ti ti-search" aria-hidden="true"></i>
            <input type="search"
                   id="buscaProfessorNovo"
                   placeholder="Filtrar lista de professores por código ou nome..."
                   aria-label="Filtrar lista de professores por código ou nome">
          </div>

          <div class="mdp-lista-professores" id="listaProfessoresRadio" role="radiogroup" aria-label="Professores em ordem alfabética">
            <?php foreach ($professoresAlfabeticos as $prof):
                $idProf   = (int) $prof['id'];
                $nomeProf = trim((string) ($prof['nome'] ?? ''));
                $jaAtual  = ($idProf === $filtroProfessor);
                $textoBusca = mb_strtolower($idProf . ' ' . $nomeProf, 'UTF-8');
            ?>
              <label class="mdp-radio-item" data-busca="<?= e($textoBusca) ?>">
                <input type="radio"
                       name="novo_professor"
                       value="<?= $idProf ?>"
                       <?= $jaAtual ? 'disabled' : '' ?>>
                <span class="mdp-prof-codigo">#<?= $idProf ?></span>
                <span class="mdp-prof-nome" title="<?= e($nomeProf . ($jaAtual ? ' (Professor atual)' : '')) ?>">
                  <?= e($nomeProf) ?><?= $jaAtual ? ' (atual)' : '' ?>
                </span>
              </label>
            <?php endforeach; ?>
          </div>

          <div class="mdp-seletor-rodape">
            <span>Total de professores listados: <strong><?= count($professoresAlfabeticos) ?></strong></span>
            <span>Apenas a coluna <strong>professor</strong> de <strong>sala_disc_prof</strong> será alterada</span>
          </div>
        </div>
      </div>
    <?php endif;
};

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    ob_start();
    $renderizarListaProfessores();
    $htmlLista = (string) ob_get_clean();

    mdpEmitirJson([
        'sucesso'                        => true,
        'html'                           => $htmlLista,
        'todos_parametros_preenchidos' => $todosParametrosPreenchidos,
        'total_vinculos'                 => $totalVinculosCorrespondentes,
    ]);
}

$rotaMudarProfessor = $baseBlank . '?pagina=diario/mudarProfessor';
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="stylesheet" href="<?= e(assetMudarProfessor('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetMudarProfessor('estilos/mudarProfessor.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="<?= e($baseBlank) ?>?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Mudar professor</span>
</nav>

<section class="card alunos-card">
  <div class="mdp-toolbar">
    <div class="mdp-toolbar-topo" id="mdpToolbarTopo">
      <div class="mdp-toolbar-titulo">
        <div class="card-title">Mudar Professor em sala_disc_prof</div>
        <div class="card-note">Escolha todos os parâmetros para listar os professores em ordem alfabética e alterar apenas a coluna professor</div>
      </div>

      <?php if ($temFiltroAtivo): ?>
        <a class="btn-ghost alunos-limpar" href="<?= e($rotaMudarProfessor) ?>">
          <i class="ti ti-eraser" aria-hidden="true"></i>Limpar
        </a>
      <?php endif; ?>
    </div>

    <div class="mdp-toolbar-controles">
      <form method="get" action="<?= e($baseBlank) ?>" class="mdp-filtro-form" id="formFiltrosMdp"
            data-ano-padrao="<?= $anoAtual ?>"
            data-endpoint="<?= e($rotaMudarProfessor) ?>">
        <input type="hidden" name="pagina" value="diario/mudarProfessor">

        <label class="mdp-campo">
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
        <label class="mdp-campo">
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

        <label class="mdp-campo">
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

        <label class="mdp-campo">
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

        <label class="mdp-campo">
          <i class="ti ti-door" aria-hidden="true"></i>
          <select name="filtro_sala" id="filtro_sala" aria-label="Escolher sala">
            <option value="">Escolha a sala</option>
            <?php foreach ($listaSalasFiltro as $salaItem):
                $idSala     = (int) $salaItem['id'];
                $gstpSala   = trim((string) ($salaItem['gstp'] ?? ''));
                $serieSala  = trim((string) ($salaItem['serie_descricao'] ?? ''));
                $rotuloSala = ($gstpSala !== '' ? $gstpSala : ('Sala #' . $idSala)) . ($serieSala !== '' ? (' · ' . $serieSala) : '');
            ?>
              <option value="<?= $idSala ?>" <?= $idSala === $filtroSala ? 'selected' : '' ?>>
                <?= e($rotuloSala) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <button type="button" class="mdp-btn-alterar" id="btnAlterarProfessor" disabled title="Escolha todos os parâmetros e selecione um professor na lista">
          <i class="ti ti-user-check" aria-hidden="true"></i>
          <span>Alterar professor</span>
        </button>
      </form>
    </div>
  </div>

  <div id="areaResultadosMdp">
    <?php $renderizarListaProfessores(); ?>
  </div>
</section>

<script src="<?= e(assetMudarProfessor('scripts/mudarProfessor.js')) ?>?v=<?= time() ?>"></script>