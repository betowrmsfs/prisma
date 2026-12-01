<?php
/**
 * PRISMA - Gerenciamento de Salas
 * Caminho: /prisma/paginas/diario/salas.php (blank.php?pagina=diario/salas)
 * Estilos: /prisma/estilos/salas.css
 * Scripts: /prisma/scripts/salas.js
 * Tabela: salas (id, gstp, turno, serie -> series.id, celula -> celulas.id)
 * Incluído pelo template.php: $pdo, e() e asset() já estão disponíveis.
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

if (!function_exists('assetSalas')) {
    function assetSalas(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

$turnosDisponiveis = [
    'Matutino',
    'Vespertino',
    'Noturno',
    'Integral'
];

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_sala'])) {
    $acao = trim((string) ($_POST['acao_sala'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Sala inválida para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM salas WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Sala não encontrada.');
            }

            $_SESSION['flash_salas'] = [
                'tipo'   => 'excluido',
                'titulo' => 'Excluído!',
                'texto'  => 'Sala excluída com sucesso!'
            ];
        } else {
            $gstp     = trim((string) ($_POST['gstp'] ?? ''));
            $turno    = trim((string) ($_POST['turno'] ?? ''));
            $serieId  = (int) ($_POST['serie'] ?? 0);
            $celulaId = (int) ($_POST['celula'] ?? 0);

            if ($gstp === '' || mb_strlen($gstp, 'UTF-8') > 50) {
                throw new RuntimeException('Informe o código GSTP da sala (até 50 caracteres).');
            }

            if ($turno === '' || mb_strlen($turno, 'UTF-8') > 30) {
                throw new RuntimeException('Selecione o turno da sala.');
            }

            if ($serieId <= 0) {
                throw new RuntimeException('Selecione uma série válida.');
            }

            if ($celulaId <= 0) {
                throw new RuntimeException('Selecione uma célula válida.');
            }

            $checkSerie = $pdo->prepare("SELECT id FROM series WHERE id = :serie_id LIMIT 1");
            $checkSerie->execute([':serie_id' => $serieId]);
            if (!$checkSerie->fetchColumn()) {
                throw new RuntimeException('A série selecionada não existe.');
            }

            $checkCelula = $pdo->prepare("SELECT id FROM celulas WHERE id = :celula_id LIMIT 1");
            $checkCelula->execute([':celula_id' => $celulaId]);
            if (!$checkCelula->fetchColumn()) {
                throw new RuntimeException('A célula selecionada não existe.');
            }

            $pdo->beginTransaction();

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM salas WHERE id = :id LIMIT 1");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Sala não encontrada.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE salas
                        SET gstp = :gstp, turno = :turno, serie = :serie, celula = :celula
                      WHERE id = :id"
                );
                $stmt->execute([
                    ':gstp'   => $gstp,
                    ':turno'  => $turno,
                    ':serie'  => $serieId,
                    ':celula' => $celulaId,
                    ':id'     => $id
                ]);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Sala alterada com sucesso!';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO salas (gstp, turno, serie, celula)
                     VALUES (:gstp, :turno, :serie, :celula)"
                );
                $stmt->execute([
                    ':gstp'   => $gstp,
                    ':turno'  => $turno,
                    ':serie'  => $serieId,
                    ':celula' => $celulaId
                ]);
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Sala inserida com sucesso!';
            }

            $pdo->commit();

            $_SESSION['flash_salas'] = [
                'tipo'   => 'toast',
                'titulo' => $tituloMsg,
                'texto'  => $textoMsg
            ];
        }
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $mensagemErro = $erro->getMessage();
        if ($erro instanceof PDOException) {
            if ($erro->getCode() === '23000' && strpos($mensagemErro, '1451') !== false) {
                $mensagemErro = 'Não é possível excluir esta sala pois ela está vinculada a outros registros.';
            } elseif ($erro->getCode() === '23000' && strpos($mensagemErro, '1452') !== false) {
                $mensagemErro = 'A série ou célula informada não é válida ou não existe.';
            } elseif (strpos($mensagemErro, '1062') !== false) {
                $mensagemErro = 'Já existe uma sala cadastrada com este código GSTP.';
            }
        }
        $_SESSION['flash_salas'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $mensagemErro
        ];
    }

    // Mantém busca, célula e página atual ao recarregar via PRG (Post/Redirect/Get)
    $queryRedirect = ['pagina' => 'diario/salas'];
    if (!empty($_GET['busca'])) {
        $queryRedirect['busca'] = trim((string) $_GET['busca']);
    }
    if (!empty($_GET['celula']) && (int) $_GET['celula'] > 0) {
        $queryRedirect['celula'] = (int) $_GET['celula'];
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
   CONSULTA, FILTROS E PAGINAÇÃO (4 CARDS POR LINHA, 2 LINHAS = 8 CARDS POR PÁGINA)
   Busca: gstp, turno ou descrição da série (ou ID exato se numérico).
   Filtro de célula: dropdown (igualdade).
   ========================================================================== */
$por_pagina   = 8;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));
$celulaFiltro = (int) ($_GET['celula'] ?? 0);

$whereClauses = [];
$params       = [];

if ($busca !== '') {
    $likeTerm = '%' . addcslashes($busca, '%_\\') . '%';
    if (ctype_digit($busca)) {
        $whereClauses[] = "(sa.id = :busca_id OR sa.gstp LIKE :busca_gstp OR sa.turno LIKE :busca_turno OR se.descricao LIKE :busca_serie)";
        $params[':busca_id']    = (int) $busca;
        $params[':busca_gstp']  = $likeTerm;
        $params[':busca_turno'] = $likeTerm;
        $params[':busca_serie'] = $likeTerm;
    } else {
        $whereClauses[] = "(sa.gstp LIKE :busca_gstp OR sa.turno LIKE :busca_turno OR se.descricao LIKE :busca_serie)";
        $params[':busca_gstp']  = $likeTerm;
        $params[':busca_turno'] = $likeTerm;
        $params[':busca_serie'] = $likeTerm;
    }
}

if ($celulaFiltro > 0) {
    $whereClauses[] = "sa.celula = :celula_filtro";
    $params[':celula_filtro'] = $celulaFiltro;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare(
    "SELECT COUNT(*)
       FROM salas sa
  LEFT JOIN series se ON se.id = sa.serie" . $whereSql
);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtSalas = $pdo->prepare(
    "SELECT sa.id,
            sa.gstp,
            sa.turno,
            sa.serie,
            sa.celula,
            se.descricao AS serie_descricao,
            c.descricao  AS celula_descricao
       FROM salas sa
  LEFT JOIN series se  ON se.id = sa.serie
  LEFT JOIN celulas c  ON c.id = sa.celula" . $whereSql . "
      ORDER BY sa.gstp ASC, sa.id ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    if ($chave === ':busca_id' || $chave === ':celula_filtro') {
        $stmtSalas->bindValue($chave, (int) $valor, PDO::PARAM_INT);
    } else {
        $stmtSalas->bindValue($chave, $valor, PDO::PARAM_STR);
    }
}
$stmtSalas->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtSalas->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtSalas->execute();
$listaSalas = $stmtSalas->fetchAll(PDO::FETCH_ASSOC);

/* Células cadastradas para o dropdown de filtro e para o modal */
$listaCelulas = $pdo->query(
    "SELECT id, descricao
       FROM celulas
      ORDER BY descricao ASC, id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

/* Séries cadastradas para o dropdown do modal */
$listaSeries = $pdo->query(
    "SELECT id, descricao, celula
       FROM series
      ORDER BY descricao ASC, id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

/* Monta o link de paginação mantendo busca e célula */
$linkPagina = function (int $p) use ($busca, $celulaFiltro): string {
    $query = ['pagina' => 'diario/salas', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    if ($celulaFiltro > 0) {
        $query['celula'] = $celulaFiltro;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/* Renderiza apenas a grade e a paginação para atualização AJAX sem piscar */
$renderizarGradeSalas = function () use (
    $listaSalas,
    $busca,
    $celulaFiltro,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPagina,
    $janelaInicio,
    $janelaFim
): void {
    if (empty($listaSalas)): ?>
      <div class="alunos-vazio">
        <?= ($busca !== '' || $celulaFiltro > 0)
            ? 'Nenhuma sala encontrada para o filtro informado.'
            : 'Nenhuma sala cadastrada.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid sal-grid" id="gridSalas">
        <?php foreach ($listaSalas as $sala):
            $idSala      = (int) $sala['id'];
            $gstpSala    = (string) $sala['gstp'];
            $turnoSala   = (string) $sala['turno'];
            $serieId     = (int) $sala['serie'];
            $celulaId    = (int) $sala['celula'];
            $serieLabel  = (string) ($sala['serie_descricao'] ?? ('Série #' . $serieId));
            $celulaLabel = (string) ($sala['celula_descricao'] ?? ('Célula #' . $celulaId));
        ?>
          <article class="aluno-card sal-card">
            <div class="sal-card-topo">
              <span class="sal-id-badge">Registro: <?= $idSala ?></span>
              <span class="sal-tag">
                <i class="ti ti-door" aria-hidden="true"></i>
                Sala
              </span>
            </div>

            <div class="sal-corpo">
              <p class="sal-gstp"><strong><?= e($gstpSala) ?></strong></p>
              <p class="sal-detalhes">Turno: <?= e($turnoSala) ?></p>
              <p class="sal-detalhes">Série: <?= e($serieLabel) ?></p>
              <p class="sal-detalhes">Célula: <?= e($celulaLabel) ?></p>
            </div>

            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações da sala">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idSala ?>"
                      data-gstp="<?= e($gstpSala) ?>"
                      data-turno="<?= e($turnoSala) ?>"
                      data-serie="<?= $serieId ?>"
                      data-celula="<?= $celulaId ?>"
                      title="Alterar sala" aria-label="Alterar sala">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idSala ?>"
                      data-gstp="<?= e($gstpSala) ?>"
                      title="Excluir sala" aria-label="Excluir sala">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de salas">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> salas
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

/* Resposta AJAX: somente o HTML da grade e da paginação, em JSON */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    ob_start();
    $renderizarGradeSalas();
    $htmlGrade = (string) ob_get_clean();

    echo json_encode([
        'sucesso'         => true,
        'html'            => $htmlGrade,
        'total_registros' => $total_registros,
        'pagina_atual'    => $pagina_atual,
        'total_paginas'   => $total_paginas,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$flash = $_SESSION['flash_salas'] ?? null;
unset($_SESSION['flash_salas']);
?>

<link rel="stylesheet" href="<?= e(assetSalas('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetSalas('estilos/salas.css')) ?>">

<?php if ($flash): ?>
<div id="flashSalaData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<!-- Caminho (Breadcrumb) -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">salas</span>
</nav>

<section class="card alunos-card">
  <!-- Título, busca, filtro dropdown de célula e botão Novo na mesma linha -->
  <div class="sal-toolbar">
    <div class="sal-toolbar-titulo">
      <div class="card-title">Salas</div>
      <div class="card-note">Cadastro das salas vinculadas às séries e células</div>
    </div>

    <div class="sal-toolbar-controles">
      <form method="get" action="blank.php" class="sal-busca-form" id="formFiltroSalas" role="search">
        <input type="hidden" name="pagina" value="diario/salas">

        <label class="sal-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaSala" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar por GSTP, turno ou série..." aria-label="Buscar sala por GSTP, turno ou série">
        </label>

        <label class="sal-select-campo">
          <i class="ti ti-layout-grid" aria-hidden="true"></i>
          <select name="celula" id="selectCelulaSala" aria-label="Filtrar salas por célula">
            <option value="">Todas as células</option>
            <?php foreach ($listaCelulas as $celOpcao):
                $idCelOpcao = (int) $celOpcao['id'];
            ?>
              <option value="<?= $idCelOpcao ?>" <?= $idCelOpcao === $celulaFiltro ? 'selected' : '' ?>>
                <?= e((string) $celOpcao['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <?php if ($busca !== '' || $celulaFiltro > 0): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/salas">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovaSala">
        <i class="ti ti-plus" aria-hidden="true"></i>Nova sala
      </button>
    </div>
  </div>

  <div id="areaResultadosSalas">
    <?php $renderizarGradeSalas(); ?>
  </div>
</section>

<!-- Formulário oculto para exclusão -->
<form method="post" id="formExcluirSala" hidden>
  <input type="hidden" name="acao_sala" value="excluir">
  <input type="hidden" name="id" id="campoExcluirSalaId" value="0">
</form>

<!-- Modal de inserção / alteração de sala -->
<div class="aluno-overlay" id="modalSala" role="dialog" aria-modal="true" aria-labelledby="modalSalaTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formSala" novalidate>
      <input type="hidden" name="acao_sala" id="campoAcaoSala" value="inserir">
      <input type="hidden" name="id" id="campoIdSala" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-door" aria-hidden="true"></i>
          <span id="modalSalaTitulo">Nova sala</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-campo">
          <label for="campoGstpSala">GSTP *</label>
          <input type="text" class="aluno-input" id="campoGstpSala" name="gstp"
                 maxlength="50" placeholder="Ex: GSTP-01">
        </div>

        <div class="aluno-campo">
          <label for="selectTurnoFormSala">Turno *</label>
          <select class="aluno-input" id="selectTurnoFormSala" name="turno">
            <option value="">Selecione um turno...</option>
            <?php foreach ($turnosDisponiveis as $turnoOpcao): ?>
              <option value="<?= e($turnoOpcao) ?>"><?= e($turnoOpcao) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="aluno-campo">
          <label for="selectSerieFormSala">Série *</label>
          <select class="aluno-input" id="selectSerieFormSala" name="serie">
            <option value="">Selecione uma série...</option>
            <?php foreach ($listaSeries as $serieForm):
                $idSerieForm = (int) $serieForm['id'];
            ?>
              <option value="<?= $idSerieForm ?>" data-celula="<?= (int) $serieForm['celula'] ?>">
                <?= e((string) $serieForm['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="aluno-campo">
          <label for="selectCelulaFormSala">Célula *</label>
          <select class="aluno-input" id="selectCelulaFormSala" name="celula">
            <option value="">Selecione uma célula...</option>
            <?php foreach ($listaCelulas as $celForm):
                $idCelForm = (int) $celForm['id'];
            ?>
              <option value="<?= $idCelForm ?>"><?= e((string) $celForm['descricao']) ?></option>
            <?php endforeach; ?>
          </select>
          <span class="sal-ajuda">O ID é gerado automaticamente.</span>
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarSala">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetSalas('scripts/salas.js')) ?>"></script>
