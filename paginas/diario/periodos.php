<?php
/**
 * PRISMA - Gerenciamento de Períodos
 * Caminho: /prisma/paginas/diario/periodos.php (blank.php?pagina=diario/periodos)
 * Estilos: /prisma/estilos/periodos.css
 * Scripts: /prisma/scripts/periodos.js
 * Tabela: periodos (id, sigla, descricao, dtainicio, dtafim, ano)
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

if (!function_exists('assetPeriodos')) {
    function assetPeriodos(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('formatarDataPeriodoBr')) {
    function formatarDataPeriodoBr(?string $dataIso): string {
        $dataIso = trim((string) $dataIso);
        if ($dataIso === '' || $dataIso === '0000-00-00') {
            return '-';
        }
        $dt = DateTime::createFromFormat('Y-m-d', substr($dataIso, 0, 10));
        return $dt ? $dt->format('d/m/Y') : $dataIso;
    }
}

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_periodo'])) {
    $acao = trim((string) ($_POST['acao_periodo'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Período inválido para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM periodos WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Período não encontrado.');
            }

            $_SESSION['flash_periodos'] = [
                'tipo'   => 'excluido',
                'titulo' => 'Excluído!',
                'texto'  => 'Período excluído com sucesso!'
            ];
        } else {
            $sigla     = trim((string) ($_POST['sigla'] ?? ''));
            $descricao = trim((string) ($_POST['descricao'] ?? ''));
            $dtainicio = trim((string) ($_POST['dtainicio'] ?? ''));
            $dtafim    = trim((string) ($_POST['dtafim'] ?? ''));
            $ano       = (int) ($_POST['ano'] ?? 0);

            if ($sigla === '' || mb_strlen($sigla, 'UTF-8') > 20) {
                throw new RuntimeException('Informe a sigla do período (até 20 caracteres).');
            }

            if ($descricao === '' || mb_strlen($descricao, 'UTF-8') > 100) {
                throw new RuntimeException('Informe a descrição do período (até 100 caracteres).');
            }

            $objInicio = DateTime::createFromFormat('Y-m-d', $dtainicio);
            if (!$objInicio || $objInicio->format('Y-m-d') !== $dtainicio) {
                throw new RuntimeException('Informe uma data de início válida.');
            }

            $objFim = DateTime::createFromFormat('Y-m-d', $dtafim);
            if (!$objFim || $objFim->format('Y-m-d') !== $dtafim) {
                throw new RuntimeException('Informe uma data de fim válida.');
            }

            if ($dtafim < $dtainicio) {
                throw new RuntimeException('A data de fim não pode ser anterior à data de início.');
            }

            if ($ano < 1900 || $ano > 2999) {
                throw new RuntimeException('Informe um ano letivo válido.');
            }

            $pdo->beginTransaction();

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM periodos WHERE id = :id LIMIT 1");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Período não encontrado.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE periodos
                        SET sigla = :sigla,
                            descricao = :descricao,
                            dtainicio = :dtainicio,
                            dtafim = :dtafim,
                            ano = :ano
                      WHERE id = :id"
                );
                $stmt->execute([
                    ':sigla'     => $sigla,
                    ':descricao' => $descricao,
                    ':dtainicio' => $dtainicio,
                    ':dtafim'    => $dtafim,
                    ':ano'       => $ano,
                    ':id'        => $id
                ]);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Período alterado com sucesso!';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO periodos (sigla, descricao, dtainicio, dtafim, ano)
                     VALUES (:sigla, :descricao, :dtainicio, :dtafim, :ano)"
                );
                $stmt->execute([
                    ':sigla'     => $sigla,
                    ':descricao' => $descricao,
                    ':dtainicio' => $dtainicio,
                    ':dtafim'    => $dtafim,
                    ':ano'       => $ano
                ]);
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Período inserido com sucesso!';
            }

            $pdo->commit();

            $_SESSION['flash_periodos'] = [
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
                $mensagemErro = 'Não é possível excluir este período pois ele está vinculado a outros registros.';
            } elseif (strpos($mensagemErro, '1062') !== false) {
                $mensagemErro = 'Já existe um período cadastrado com esta sigla para este ano.';
            }
        }
        $_SESSION['flash_periodos'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $mensagemErro
        ];
    }

    // Mantém busca, ano e página atual ao recarregar via PRG (Post/Redirect/Get)
    $queryRedirect = ['pagina' => 'diario/periodos'];
    if (!empty($_GET['busca'])) {
        $queryRedirect['busca'] = trim((string) $_GET['busca']);
    }
    if (!empty($_GET['ano']) && (int) $_GET['ano'] > 0) {
        $queryRedirect['ano'] = (int) $_GET['ano'];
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
   Busca: sigla ou descrição (ou ID exato se numérico).
   Filtro de ano: dropdown (igualdade).
   ========================================================================== */
$por_pagina   = 8;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));
$anoFiltro    = (int) ($_GET['ano'] ?? 0);

$whereClauses = [];
$params       = [];

if ($busca !== '') {
    $likeTerm = '%' . addcslashes($busca, '%_\\') . '%';
    if (ctype_digit($busca)) {
        $whereClauses[] = "(p.id = :busca_id OR p.sigla LIKE :busca_sigla OR p.descricao LIKE :busca_desc)";
        $params[':busca_id']    = (int) $busca;
        $params[':busca_sigla'] = $likeTerm;
        $params[':busca_desc']  = $likeTerm;
    } else {
        $whereClauses[] = "(p.sigla LIKE :busca_sigla OR p.descricao LIKE :busca_desc)";
        $params[':busca_sigla'] = $likeTerm;
        $params[':busca_desc']  = $likeTerm;
    }
}

if ($anoFiltro > 0) {
    $whereClauses[] = "p.ano = :ano_filtro";
    $params[':ano_filtro'] = $anoFiltro;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare(
    "SELECT COUNT(*)
       FROM periodos p" . $whereSql
);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtPeriodos = $pdo->prepare(
    "SELECT p.id,
            p.sigla,
            p.descricao,
            p.dtainicio,
            p.dtafim,
            p.ano
       FROM periodos p" . $whereSql . "
      ORDER BY p.ano DESC, p.dtainicio ASC, p.id ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    if ($chave === ':busca_id' || $chave === ':ano_filtro') {
        $stmtPeriodos->bindValue($chave, (int) $valor, PDO::PARAM_INT);
    } else {
        $stmtPeriodos->bindValue($chave, $valor, PDO::PARAM_STR);
    }
}
$stmtPeriodos->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtPeriodos->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtPeriodos->execute();
$listaPeriodos = $stmtPeriodos->fetchAll(PDO::FETCH_ASSOC);

/* Anos distintos cadastrados para o dropdown de filtro */
$listaAnos = $pdo->query(
    "SELECT DISTINCT ano
       FROM periodos
      WHERE ano IS NOT NULL AND ano > 0
      ORDER BY ano DESC"
)->fetchAll(PDO::FETCH_COLUMN);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

/* Monta o link de paginação mantendo busca e ano */
$linkPagina = function (int $p) use ($busca, $anoFiltro): string {
    $query = ['pagina' => 'diario/periodos', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    if ($anoFiltro > 0) {
        $query['ano'] = $anoFiltro;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/* Renderiza apenas a grade e a paginação para atualização AJAX sem piscar */
$renderizarGradePeriodos = function () use (
    $listaPeriodos,
    $busca,
    $anoFiltro,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPagina,
    $janelaInicio,
    $janelaFim
): void {
    if (empty($listaPeriodos)): ?>
      <div class="alunos-vazio">
        <?= ($busca !== '' || $anoFiltro > 0)
            ? 'Nenhum período encontrado para o filtro informado.'
            : 'Nenhum período cadastrado.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid per-grid" id="gridPeriodos">
        <?php foreach ($listaPeriodos as $periodo):
            $idPeriodo   = (int) $periodo['id'];
            $siglaPer    = (string) $periodo['sigla'];
            $descPer     = (string) $periodo['descricao'];
            $dtaIniIso   = substr((string) $periodo['dtainicio'], 0, 10);
            $dtaFimIso   = substr((string) $periodo['dtafim'], 0, 10);
            $dtaIniBr    = formatarDataPeriodoBr($dtaIniIso);
            $dtaFimBr    = formatarDataPeriodoBr($dtaFimIso);
            $anoPer      = (int) $periodo['ano'];
        ?>
          <article class="aluno-card per-card">
            <div class="per-card-topo">
              <span class="per-id-badge">Registro: <?= $idPeriodo ?></span>
              <span class="per-tag">
                <i class="ti ti-calendar-event" aria-hidden="true"></i>
                Período
              </span>
            </div>

            <div class="per-corpo">
              <p class="per-sigla"><strong><?= e($siglaPer) ?></strong></p>
              <p class="per-detalhes"><?= e($descPer) ?></p>
              <p class="per-detalhes">Início: <?= e($dtaIniBr) ?> · Fim: <?= e($dtaFimBr) ?></p>
              <p class="per-detalhes">Ano: <?= $anoPer ?></p>
            </div>

            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações do período">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idPeriodo ?>"
                      data-sigla="<?= e($siglaPer) ?>"
                      data-descricao="<?= e($descPer) ?>"
                      data-dtainicio="<?= e($dtaIniIso) ?>"
                      data-dtafim="<?= e($dtaFimIso) ?>"
                      data-ano="<?= $anoPer ?>"
                      title="Alterar período" aria-label="Alterar período">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idPeriodo ?>"
                      data-sigla="<?= e($siglaPer) ?>"
                      data-descricao="<?= e($descPer) ?>"
                      title="Excluir período" aria-label="Excluir período">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de períodos">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> períodos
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
    $renderizarGradePeriodos();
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

$flash = $_SESSION['flash_periodos'] ?? null;
unset($_SESSION['flash_periodos']);
?>

<link rel="stylesheet" href="<?= e(assetPeriodos('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetPeriodos('estilos/periodos.css')) ?>">

<?php if ($flash): ?>
<div id="flashPeriodoData"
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
  <span class="atual">periodos</span>
</nav>

<section class="card alunos-card">
  <!-- Título, busca, filtro dropdown de ano e botão Novo na mesma linha -->
  <div class="per-toolbar">
    <div class="per-toolbar-titulo">
      <div class="card-title">Períodos</div>
      <div class="card-note">Cadastro dos períodos letivos por ano</div>
    </div>

    <div class="per-toolbar-controles">
      <form method="get" action="blank.php" class="per-busca-form" id="formFiltroPeriodos" role="search">
        <input type="hidden" name="pagina" value="diario/periodos">

        <label class="per-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaPeriodo" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar por sigla ou descrição..." aria-label="Buscar período por sigla ou descrição">
        </label>

        <label class="per-select-campo">
          <i class="ti ti-calendar" aria-hidden="true"></i>
          <select name="ano" id="selectAnoPeriodo" aria-label="Filtrar períodos por ano">
            <option value="">Todos os anos</option>
            <?php foreach ($listaAnos as $anoOpcao):
                $anoInt = (int) $anoOpcao;
            ?>
              <option value="<?= $anoInt ?>" <?= $anoInt === $anoFiltro ? 'selected' : '' ?>>
                <?= $anoInt ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <?php if ($busca !== '' || $anoFiltro > 0): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/periodos">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovoPeriodo">
        <i class="ti ti-plus" aria-hidden="true"></i>Novo período
      </button>
    </div>
  </div>

  <div id="areaResultadosPeriodos">
    <?php $renderizarGradePeriodos(); ?>
  </div>
</section>

<!-- Formulário oculto para exclusão -->
<form method="post" id="formExcluirPeriodo" hidden>
  <input type="hidden" name="acao_periodo" value="excluir">
  <input type="hidden" name="id" id="campoExcluirPeriodoId" value="0">
</form>

<!-- Modal de inserção / alteração de período -->
<div class="aluno-overlay" id="modalPeriodo" role="dialog" aria-modal="true" aria-labelledby="modalPeriodoTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formPeriodo" novalidate>
      <input type="hidden" name="acao_periodo" id="campoAcaoPeriodo" value="inserir">
      <input type="hidden" name="id" id="campoIdPeriodo" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-calendar-event" aria-hidden="true"></i>
          <span id="modalPeriodoTitulo">Novo período</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-campo">
          <label for="campoSiglaPeriodo">Sigla *</label>
          <input type="text" class="aluno-input" id="campoSiglaPeriodo" name="sigla"
                 maxlength="20" placeholder="Ex: 1º BIM">
        </div>

        <div class="aluno-campo">
          <label for="campoDescricaoPeriodo">Descrição *</label>
          <input type="text" class="aluno-input" id="campoDescricaoPeriodo" name="descricao"
                 maxlength="100" placeholder="Ex: 1º Bimestre">
        </div>

        <div class="per-linha-dupla">
          <div class="aluno-campo">
            <label for="campoDtaInicioPeriodo">Data de início *</label>
            <input type="date" class="aluno-input" id="campoDtaInicioPeriodo" name="dtainicio">
          </div>

          <div class="aluno-campo">
            <label for="campoDtaFimPeriodo">Data de fim *</label>
            <input type="date" class="aluno-input" id="campoDtaFimPeriodo" name="dtafim">
          </div>
        </div>

        <div class="aluno-campo">
          <label for="campoAnoPeriodo">Ano *</label>
          <input type="number" class="aluno-input" id="campoAnoPeriodo" name="ano"
                 min="1900" max="2999" step="1" placeholder="Ex: 2026">
          <span class="per-ajuda">O ID é gerado automaticamente.</span>
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarPeriodo">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetPeriodos('scripts/periodos.js')) ?>"></script>