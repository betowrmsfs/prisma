<?php
/**
 * PRISMA - Gerenciamento de Concursos
 * Caminho: /prisma/paginas/simulados/concursos.php (blank.php?pagina=simulados/concursos)
 * Estilos: /prisma/estilos/concursos.css
 * Scripts: /prisma/scripts/concursos.js
 * Tabela: concursos (id, periodo, celula, descricao, observacao, ano)
 * Chaves estrangeiras: fk_concursos_periodos -> periodos(id), fk_concursos_celulas -> celulas(id)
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

if (!function_exists('assetConcursos')) {
    function assetConcursos(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

/* ==========================================================================
   HELPERS PARA DESCOBRIR COLUNAS DE TABELAS AUXILIARES (periodos / celulas)
   ========================================================================== */
$buscarOpcoesTabelaAuxiliar = function (string $tabela) use ($pdo): array {
    $permitidas = ['periodos', 'celulas'];
    if (!in_array($tabela, $permitidas, true)) {
        return [];
    }

    try {
        $colsStmt = $pdo->query("SHOW COLUMNS FROM `{$tabela}`");
        $colunas  = $colsStmt ? $colsStmt->fetchAll(PDO::FETCH_COLUMN) : [];
        if (empty($colunas)) {
            return [];
        }

        $candidatasRotulo = ['descricao', 'nome', 'titulo', 'sigla', 'codigo', 'periodo', 'celula'];
        $colunaRotulo = null;
        foreach ($candidatasRotulo as $cand) {
            if (in_array($cand, $colunas, true)) {
                $colunaRotulo = $cand;
                break;
            }
        }

        if ($colunaRotulo !== null) {
            $sql = "SELECT id, `{$colunaRotulo}` AS rotulo FROM `{$tabela}` ORDER BY `{$colunaRotulo}` ASC, id ASC";
        } else {
            $sql = "SELECT id, CONCAT('Registro #', id) AS rotulo FROM `{$tabela}` ORDER BY id ASC";
        }

        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $mapa = [];
        foreach ($rows as $row) {
            $idItem = (int) $row['id'];
            $rotulo = trim((string) ($row['rotulo'] ?? ''));
            $mapa[$idItem] = $rotulo !== '' ? $rotulo : ('#' . $idItem);
        }
        return $mapa;
    } catch (Throwable $e) {
        return [];
    }
};

$mapaPeriodos = $buscarOpcoesTabelaAuxiliar('periodos');
$mapaCelulas  = $buscarOpcoesTabelaAuxiliar('celulas');

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_concurso'])) {
    $acao = trim((string) ($_POST['acao_concurso'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Concurso inválido para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM concursos WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Concurso não encontrado.');
            }

            $_SESSION['flash_concursos'] = [
                'tipo'   => 'toast',
                'titulo' => 'Excluído!',
                'texto'  => 'Concurso excluído com sucesso!'
            ];
        } else {
            $descricao  = trim((string) ($_POST['descricao'] ?? ''));
            $ano        = (int) ($_POST['ano'] ?? 0);
            $periodo    = (int) ($_POST['periodo'] ?? 0);
            $celula     = (int) ($_POST['celula'] ?? 0);
            $observacao = trim((string) ($_POST['observacao'] ?? ''));

            if ($descricao === '' || mb_strlen($descricao, 'UTF-8') > 255) {
                throw new RuntimeException('Informe a descrição do concurso (até 255 caracteres).');
            }
            if ($ano < 1900 || $ano > 2100) {
                throw new RuntimeException('Informe um ano válido (entre 1900 e 2100).');
            }
            if ($periodo <= 0) {
                throw new RuntimeException('Selecione um período válido.');
            }
            if ($celula <= 0) {
                throw new RuntimeException('Selecione uma célula válida.');
            }
            if (mb_strlen($observacao, 'UTF-8') > 150) {
                throw new RuntimeException('A observação deve ter no máximo 150 caracteres.');
            }

            $pdo->beginTransaction();

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM concursos WHERE id = :id LIMIT 1");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Concurso não encontrado.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE concursos
                        SET periodo = :periodo,
                            celula = :celula,
                            descricao = :descricao,
                            observacao = :observacao,
                            ano = :ano
                      WHERE id = :id"
                );
                $stmt->execute([
                    ':periodo'    => $periodo,
                    ':celula'     => $celula,
                    ':descricao'  => $descricao,
                    ':observacao' => $observacao,
                    ':ano'        => $ano,
                    ':id'         => $id
                ]);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Concurso alterado com sucesso!';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO concursos (periodo, celula, descricao, observacao, ano)
                     VALUES (:periodo, :celula, :descricao, :observacao, :ano)"
                );
                $stmt->execute([
                    ':periodo'    => $periodo,
                    ':celula'     => $celula,
                    ':descricao'  => $descricao,
                    ':observacao' => $observacao,
                    ':ano'        => $ano
                ]);
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Concurso inserido com sucesso!';
            }

            $pdo->commit();

            $_SESSION['flash_concursos'] = [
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
                $mensagemErro = 'Não é possível excluir este concurso pois ele está vinculado a outros registros.';
            } elseif ($erro->getCode() === '23000' && strpos($mensagemErro, '1452') !== false) {
                $mensagemErro = 'Período ou célula informados não existem nas tabelas relacionadas.';
            } elseif (strpos($mensagemErro, '1062') !== false) {
                $mensagemErro = 'Já existe um concurso cadastrado com estes dados.';
            }
        }
        $_SESSION['flash_concursos'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $mensagemErro
        ];
    }

    $queryRedirect = ['pagina' => 'simulados/concursos'];
    if (!empty($_GET['busca'])) {
        $queryRedirect['busca'] = trim((string) $_GET['busca']);
    }
    if (!empty($_GET['ano'])) {
        $queryRedirect['ano'] = (int) $_GET['ano'];
    }
    if (!empty($_GET['periodo'])) {
        $queryRedirect['periodo'] = (int) $_GET['periodo'];
    }
    if (!empty($_GET['celula'])) {
        $queryRedirect['celula'] = (int) $_GET['celula'];
    }
    if (!empty($_GET['p']) && (int) $_GET['p'] > 1) {
        $queryRedirect['p'] = (int) $_GET['p'];
    }
    echo '<script>window.location.replace("blank.php?' . http_build_query($queryRedirect) . '");</script>';
    return;
}

/* ==========================================================================
   CONSULTA, FILTROS E PAGINAÇÃO (4 CARDS POR LINHA, 2 LINHAS = 8 CARDS)
   ========================================================================== */
$por_pagina     = 8;
$pagina_atual   = max(1, (int) ($_GET['p'] ?? 1));
$busca          = trim((string) ($_GET['busca'] ?? ''));
$anoFiltro      = (int) ($_GET['ano'] ?? 0);
$periodoFiltro  = (int) ($_GET['periodo'] ?? 0);
$celulaFiltro   = (int) ($_GET['celula'] ?? 0);
$temFiltroAtivo = ($busca !== '' || $anoFiltro > 0 || $periodoFiltro > 0 || $celulaFiltro > 0);

$whereClauses = [];
$params       = [];

if ($busca !== '') {
    $like = '%' . addcslashes($busca, '%_\\') . '%';
    $whereClauses[] = "(descricao LIKE :busca_desc OR observacao LIKE :busca_obs OR CAST(ano AS CHAR) = :busca_ano)";
    $params[':busca_desc'] = $like;
    $params[':busca_obs']  = $like;
    $params[':busca_ano']  = $busca;
}

if ($anoFiltro > 0) {
    $whereClauses[] = "ano = :ano_filtro";
    $params[':ano_filtro'] = $anoFiltro;
}

if ($periodoFiltro > 0) {
    $whereClauses[] = "periodo = :periodo_filtro";
    $params[':periodo_filtro'] = $periodoFiltro;
}

if ($celulaFiltro > 0) {
    $whereClauses[] = "celula = :celula_filtro";
    $params[':celula_filtro'] = $celulaFiltro;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM concursos" . $whereSql);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtConc = $pdo->prepare(
    "SELECT id, periodo, celula, descricao, observacao, ano
       FROM concursos" . $whereSql . "
      ORDER BY ano DESC, id DESC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    $stmtConc->bindValue($chave, $valor);
}
$stmtConc->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtConc->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtConc->execute();
$listaConcursos = $stmtConc->fetchAll(PDO::FETCH_ASSOC);

/* Anos cadastrados para o filtro */
$listaAnos = $pdo->query(
    "SELECT DISTINCT ano FROM concursos WHERE ano IS NOT NULL AND ano > 0 ORDER BY ano DESC"
)->fetchAll(PDO::FETCH_COLUMN);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

$linkPagina = function (int $p) use ($busca, $anoFiltro, $periodoFiltro, $celulaFiltro): string {
    $query = ['pagina' => 'simulados/concursos', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    if ($anoFiltro > 0) {
        $query['ano'] = $anoFiltro;
    }
    if ($periodoFiltro > 0) {
        $query['periodo'] = $periodoFiltro;
    }
    if ($celulaFiltro > 0) {
        $query['celula'] = $celulaFiltro;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/* Renderiza grade e paginação (usado tanto no load inicial quanto via AJAX) */
$renderizarGradeConcursos = function () use (
    $listaConcursos,
    $mapaPeriodos,
    $mapaCelulas,
    $temFiltroAtivo,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPagina,
    $janelaInicio,
    $janelaFim
): void {
    if (empty($listaConcursos)): ?>
      <div class="alunos-vazio">
        <?= $temFiltroAtivo
            ? 'Nenhum concurso encontrado para o filtro informado.'
            : 'Nenhum concurso cadastrado.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid conc-grid" id="gridConcursos">
        <?php foreach ($listaConcursos as $conc):
            $idConc      = (int) $conc['id'];
            $periodoId   = (int) $conc['periodo'];
            $celulaId    = (int) $conc['celula'];
            $descConc    = (string) $conc['descricao'];
            $obsConc     = (string) ($conc['observacao'] ?? '');
            $anoConc     = (int) $conc['ano'];

            $rotuloPeriodo = $mapaPeriodos[$periodoId] ?? ('Período #' . $periodoId);
            $rotuloCelula  = $mapaCelulas[$celulaId]   ?? ('Célula #' . $celulaId);
        ?>
          <article class="aluno-card conc-card">
            <!-- Topo: Registro à esquerda e Badge dourado Ano à direita -->
            <div class="conc-card-topo">
              <span class="conc-id-badge">Registro: <?= $idConc ?></span>
              <span class="conc-tag">
                <i class="ti ti-award" aria-hidden="true"></i>
                Ano <?= $anoConc ?>
              </span>
            </div>

            <!-- Corpo: descrição em destaque; período, célula e observação em linhas separadas -->
            <div class="conc-corpo">
              <p class="conc-titulo"><strong><?= e($descConc) ?></strong></p>
              <p class="conc-detalhes">Período: <?= e($rotuloPeriodo) ?></p>
              <p class="conc-detalhes">Célula: <?= e($rotuloCelula) ?></p>
              <?php if ($obsConc !== ''): ?>
                <p class="conc-obs"><?= e($obsConc) ?></p>
              <?php endif; ?>
            </div>

            <!-- Base: alterar e excluir -->
            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações do concurso">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idConc ?>"
                      data-descricao="<?= e($descConc) ?>"
                      data-ano="<?= $anoConc ?>"
                      data-periodo="<?= $periodoId ?>"
                      data-celula="<?= $celulaId ?>"
                      data-observacao="<?= e($obsConc) ?>"
                      title="Alterar concurso" aria-label="Alterar concurso">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idConc ?>"
                      data-descricao="<?= e($descConc) ?>"
                      title="Excluir concurso" aria-label="Excluir concurso">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de concursos">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> concursos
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
    if (ob_get_level() > 0) {
        ob_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    ob_start();
    $renderizarGradeConcursos();
    $htmlGrade = (string) ob_get_clean();

    echo json_encode([
        'sucesso'         => true,
        'html'            => $htmlGrade,
        'total_registros' => $total_registros,
        'pagina_atual'    => $pagina_atual,
        'total_paginas'   => $total_paginas,
    ], JSON_UNESCAPED_UNICODE);
    return;
}

$flash = $_SESSION['flash_concursos'] ?? null;
unset($_SESSION['flash_concursos']);
?>

<link rel="stylesheet" href="<?= e(assetConcursos('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetConcursos('estilos/concursos.css')) ?>">

<?php if ($flash): ?>
<div id="flashConcursoData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<!-- Caminho (Breadcrumb) -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">concursos</span>
</nav>

<section class="card alunos-card">
  <!-- Título, filtros e botão Novo na mesma linha horizontal -->
  <div class="conc-toolbar">
    <div class="conc-toolbar-titulo">
      <div class="card-title">Concursos</div>
      <div class="card-note">Cadastro de concursos, anos, períodos e células</div>
    </div>

    <div class="conc-toolbar-controles">
      <form method="get" action="blank.php" class="conc-busca-form" id="formFiltroConcursos" role="search">
        <input type="hidden" name="pagina" value="simulados/concursos">

        <label class="conc-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaConcurso" name="busca" value="<?= e($busca) ?>"
                 placeholder="Descrição, observação ou ano..." aria-label="Buscar concurso">
        </label>

        <label class="conc-select-campo">
          <i class="ti ti-calendar" aria-hidden="true"></i>
          <select name="ano" id="selectAnoConcurso" aria-label="Filtrar concursos por ano">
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

        <label class="conc-select-campo">
          <i class="ti ti-clock-hour-4" aria-hidden="true"></i>
          <select name="periodo" id="selectPeriodoConcurso" aria-label="Filtrar concursos por período">
            <option value="">Todos os períodos</option>
            <?php foreach ($mapaPeriodos as $idP => $rotP): ?>
              <option value="<?= $idP ?>" <?= $idP === $periodoFiltro ? 'selected' : '' ?>>
                <?= e($rotP) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="conc-select-campo">
          <i class="ti ti-layout-grid" aria-hidden="true"></i>
          <select name="celula" id="selectCelulaConcurso" aria-label="Filtrar concursos por célula">
            <option value="">Todas as células</option>
            <?php foreach ($mapaCelulas as $idC => $rotC): ?>
              <option value="<?= $idC ?>" <?= $idC === $celulaFiltro ? 'selected' : '' ?>>
                <?= e($rotC) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <?php if ($temFiltroAtivo): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=simulados/concursos">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovoConcurso">
        <i class="ti ti-plus" aria-hidden="true"></i>Novo concurso
      </button>
    </div>
  </div>

  <div id="areaResultadosConcursos">
    <?php $renderizarGradeConcursos(); ?>
  </div>
</section>

<!-- Formulário oculto para exclusão -->
<form method="post" id="formExcluirConcurso" hidden>
  <input type="hidden" name="acao_concurso" value="excluir">
  <input type="hidden" name="id" id="campoExcluirConcursoId" value="0">
</form>

<!-- Modal de inserção / alteração de concurso -->
<div class="aluno-overlay" id="modalConcurso" role="dialog" aria-modal="true" aria-labelledby="modalConcursoTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formConcurso" novalidate>
      <input type="hidden" name="acao_concurso" id="campoAcaoConcurso" value="inserir">
      <input type="hidden" name="id" id="campoIdConcurso" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-award" aria-hidden="true"></i>
          <span id="modalConcursoTitulo">Novo concurso</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-campo">
          <label for="campoDescricaoConcurso">Descrição *</label>
          <input type="text" class="aluno-input" id="campoDescricaoConcurso" name="descricao"
                 maxlength="255" placeholder="Ex: Simulado Avaliação Diagnóstica 2026">
        </div>

        <div class="aluno-campo">
          <label for="campoAnoConcurso">Ano *</label>
          <input type="number" class="aluno-input" id="campoAnoConcurso" name="ano"
                 min="1900" max="2100" value="<?= (int) date('Y') ?>">
        </div>

        <div class="aluno-campo">
          <label for="campoPeriodoConcurso">Período *</label>
          <select class="aluno-input" id="campoPeriodoConcurso" name="periodo">
            <option value="">Selecione o período...</option>
            <?php foreach ($mapaPeriodos as $idP => $rotP): ?>
              <option value="<?= $idP ?>"><?= e($rotP) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="aluno-campo">
          <label for="campoCelulaConcurso">Célula *</label>
          <select class="aluno-input" id="campoCelulaConcurso" name="celula">
            <option value="">Selecione a célula...</option>
            <?php foreach ($mapaCelulas as $idC => $rotC): ?>
              <option value="<?= $idC ?>"><?= e($rotC) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="aluno-campo">
          <label for="campoObservacaoConcurso">Observação</label>
          <input type="text" class="aluno-input" id="campoObservacaoConcurso" name="observacao"
                 maxlength="150" placeholder="Ex: Aplicação turno matutino (até 150 caracteres)">
          <span class="conc-ajuda">O ID é gerado automaticamente.</span>
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarConcurso">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetConcursos('scripts/concursos.js')) ?>"></script>