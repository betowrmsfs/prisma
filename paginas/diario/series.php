<?php
/**
 * PRISMA - Gerenciamento de Séries
 * Caminho: /prisma/paginas/diario/series.php (blank.php?pagina=diario/series)
 * Estilos: /prisma/estilos/series.css
 * Scripts: /prisma/scripts/series.js
 * Tabela: series (id, descricao, celula -> celulas.id)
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

if (!function_exists('assetSeries')) {
    function assetSeries(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_serie'])) {
    $acao = trim((string) ($_POST['acao_serie'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Série inválida para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM series WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Série não encontrada.');
            }

            $_SESSION['flash_series'] = [
                'tipo'   => 'excluido',
                'titulo' => 'Excluído!',
                'texto'  => 'Série excluída com sucesso!'
            ];
        } else {
            $descricao = trim((string) ($_POST['descricao'] ?? ''));
            $celulaId  = (int) ($_POST['celula'] ?? 0);

            if ($descricao === '' || mb_strlen($descricao, 'UTF-8') > 150) {
                throw new RuntimeException('Informe a descrição da série (até 150 caracteres).');
            }

            if ($celulaId <= 0) {
                throw new RuntimeException('Selecione uma célula válida.');
            }

            $checkCelula = $pdo->prepare("SELECT id FROM celulas WHERE id = :celula_id LIMIT 1");
            $checkCelula->execute([':celula_id' => $celulaId]);
            if (!$checkCelula->fetchColumn()) {
                throw new RuntimeException('A célula selecionada não existe.');
            }

            $pdo->beginTransaction();

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM series WHERE id = :id LIMIT 1");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Série não encontrada.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE series
                        SET descricao = :descricao, celula = :celula
                      WHERE id = :id"
                );
                $stmt->execute([
                    ':descricao' => $descricao,
                    ':celula'    => $celulaId,
                    ':id'        => $id
                ]);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Série alterada com sucesso!';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO series (descricao, celula)
                     VALUES (:descricao, :celula)"
                );
                $stmt->execute([
                    ':descricao' => $descricao,
                    ':celula'    => $celulaId
                ]);
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Série inserida com sucesso!';
            }

            $pdo->commit();

            $_SESSION['flash_series'] = [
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
                $mensagemErro = 'Não é possível excluir esta série pois ela está vinculada a outros registros.';
            } elseif ($erro->getCode() === '23000' && strpos($mensagemErro, '1452') !== false) {
                $mensagemErro = 'A célula informada não é válida ou não existe.';
            } elseif (strpos($mensagemErro, '1062') !== false) {
                $mensagemErro = 'Já existe uma série cadastrada com esta descrição.';
            }
        }
        $_SESSION['flash_series'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $mensagemErro
        ];
    }

    // Mantém busca, célula e página atual ao recarregar via PRG (Post/Redirect/Get)
    $queryRedirect = ['pagina' => 'diario/series'];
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
   Busca: parte da descrição (ou ID exato se numérico). Filtro de célula: dropdown.
   ========================================================================== */
$por_pagina   = 8;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));
$celulaFiltro = (int) ($_GET['celula'] ?? 0);

$whereClauses = [];
$params       = [];

if ($busca !== '') {
    if (ctype_digit($busca)) {
        $whereClauses[] = "(s.id = :busca_id OR s.descricao LIKE :busca_desc)";
        $params[':busca_id']   = (int) $busca;
        $params[':busca_desc'] = '%' . addcslashes($busca, '%_\\') . '%';
    } else {
        $whereClauses[] = "s.descricao LIKE :busca_desc";
        $params[':busca_desc'] = '%' . addcslashes($busca, '%_\\') . '%';
    }
}

if ($celulaFiltro > 0) {
    $whereClauses[] = "s.celula = :celula_filtro";
    $params[':celula_filtro'] = $celulaFiltro;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare(
    "SELECT COUNT(*)
       FROM series s" . $whereSql
);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtSeries = $pdo->prepare(
    "SELECT s.id,
            s.descricao,
            s.celula,
            c.descricao AS celula_descricao
       FROM series s
  LEFT JOIN celulas c ON c.id = s.celula" . $whereSql . "
      ORDER BY s.descricao ASC, s.id ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    if ($chave === ':busca_id' || $chave === ':celula_filtro') {
        $stmtSeries->bindValue($chave, (int) $valor, PDO::PARAM_INT);
    } else {
        $stmtSeries->bindValue($chave, $valor, PDO::PARAM_STR);
    }
}
$stmtSeries->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtSeries->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtSeries->execute();
$listaSeries = $stmtSeries->fetchAll(PDO::FETCH_ASSOC);

/* Células cadastradas para o dropdown de filtro e para o modal */
$listaCelulas = $pdo->query(
    "SELECT id, descricao
       FROM celulas
      ORDER BY descricao ASC, id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

/* Monta o link de paginação mantendo busca e célula */
$linkPagina = function (int $p) use ($busca, $celulaFiltro): string {
    $query = ['pagina' => 'diario/series', 'p' => $p];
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
$renderizarGradeSeries = function () use (
    $listaSeries,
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
    if (empty($listaSeries)): ?>
      <div class="alunos-vazio">
        <?= ($busca !== '' || $celulaFiltro > 0)
            ? 'Nenhuma série encontrada para o filtro informado.'
            : 'Nenhuma série cadastrada.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid ser-grid" id="gridSeries">
        <?php foreach ($listaSeries as $serie):
            $idSerie     = (int) $serie['id'];
            $descSerie   = (string) $serie['descricao'];
            $celulaId    = (int) $serie['celula'];
            $celulaLabel = (string) ($serie['celula_descricao'] ?? ('Célula #' . $celulaId));
        ?>
          <article class="aluno-card ser-card">
            <div class="ser-card-topo">
              <span class="ser-id-badge">Registro: <?= $idSerie ?></span>
              <span class="ser-tag">
                <i class="ti ti-layers" aria-hidden="true"></i>
                Série
              </span>
            </div>

            <div class="ser-corpo">
              <p class="ser-descricao"><strong><?= e($descSerie) ?></strong></p>
              <p class="ser-detalhes">Célula: <?= e($celulaLabel) ?></p>
            </div>

            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações da série">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idSerie ?>"
                      data-descricao="<?= e($descSerie) ?>"
                      data-celula="<?= $celulaId ?>"
                      title="Alterar série" aria-label="Alterar série">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idSerie ?>"
                      data-descricao="<?= e($descSerie) ?>"
                      title="Excluir série" aria-label="Excluir série">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de séries">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> séries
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
    $renderizarGradeSeries();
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

$flash = $_SESSION['flash_series'] ?? null;
unset($_SESSION['flash_series']);
?>

<link rel="stylesheet" href="<?= e(assetSeries('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetSeries('estilos/series.css')) ?>">

<?php if ($flash): ?>
<div id="flashSerieData"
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
  <span class="atual">series</span>
</nav>

<section class="card alunos-card">
  <!-- Título, busca por descrição, filtro dropdown de célula e botão Novo na mesma linha -->
  <div class="ser-toolbar">
    <div class="ser-toolbar-titulo">
      <div class="card-title">Séries</div>
      <div class="card-note">Cadastro das séries vinculadas às células</div>
    </div>

    <div class="ser-toolbar-controles">
      <form method="get" action="blank.php" class="ser-busca-form" id="formFiltroSeries" role="search">
        <input type="hidden" name="pagina" value="diario/series">

        <label class="ser-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaSerie" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar por descrição..." aria-label="Buscar série por descrição">
        </label>

        <label class="ser-select-campo">
          <i class="ti ti-layout-grid" aria-hidden="true"></i>
          <select name="celula" id="selectCelulaSerie" aria-label="Filtrar séries por célula">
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
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/series">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovaSerie">
        <i class="ti ti-plus" aria-hidden="true"></i>Nova série
      </button>
    </div>
  </div>

  <div id="areaResultadosSeries">
    <?php $renderizarGradeSeries(); ?>
  </div>
</section>

<!-- Formulário oculto para exclusão -->
<form method="post" id="formExcluirSerie" hidden>
  <input type="hidden" name="acao_serie" value="excluir">
  <input type="hidden" name="id" id="campoExcluirSerieId" value="0">
</form>

<!-- Modal de inserção / alteração de série -->
<div class="aluno-overlay" id="modalSerie" role="dialog" aria-modal="true" aria-labelledby="modalSerieTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formSerie" novalidate>
      <input type="hidden" name="acao_serie" id="campoAcaoSerie" value="inserir">
      <input type="hidden" name="id" id="campoIdSerie" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-layers" aria-hidden="true"></i>
          <span id="modalSerieTitulo">Nova série</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-campo">
          <label for="campoDescricaoSerie">Descrição *</label>
          <input type="text" class="aluno-input" id="campoDescricaoSerie" name="descricao"
                 maxlength="150" placeholder="Ex: 1º Ano do Ensino Médio">
        </div>

        <div class="aluno-campo">
          <label for="selectCelulaFormSerie">Célula *</label>
          <select class="aluno-input" id="selectCelulaFormSerie" name="celula">
            <option value="">Selecione uma célula...</option>
            <?php foreach ($listaCelulas as $celForm):
                $idCelForm = (int) $celForm['id'];
            ?>
              <option value="<?= $idCelForm ?>"><?= e((string) $celForm['descricao']) ?></option>
            <?php endforeach; ?>
          </select>
          <span class="ser-ajuda">O ID é gerado automaticamente.</span>
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarSerie">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetSeries('scripts/series.js')) ?>"></script>
