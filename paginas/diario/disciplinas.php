<?php
/**
 * PRISMA - Gerenciamento de Disciplinas
 * Caminho: /prisma/paginas/diario/disciplinas.php (blank.php?pagina=diario/disciplinas)
 * Estilos: /prisma/estilos/disciplinas.css
 * Scripts: /prisma/scripts/disciplinas.js
 * Tabela: disciplinas (id, codigo, nome, area)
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

if (!function_exists('assetDisciplinas')) {
    function assetDisciplinas(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_disciplina'])) {
    $acao = trim((string) ($_POST['acao_disciplina'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Disciplina inválida para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM disciplinas WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Disciplina não encontrada.');
            }

            $_SESSION['flash_disciplinas'] = [
                'tipo'   => 'excluido',
                'titulo' => 'Excluído!',
                'texto'  => 'Disciplina excluída com sucesso!'
            ];
        } else {
            $codigo = trim((string) ($_POST['codigo'] ?? ''));
            $nome   = trim((string) ($_POST['nome'] ?? ''));
            $area   = trim((string) ($_POST['area'] ?? ''));

            if ($codigo === '' || mb_strlen($codigo, 'UTF-8') > 20) {
                throw new RuntimeException('Informe o código da disciplina (até 20 caracteres).');
            }
            if ($nome === '' || mb_strlen($nome, 'UTF-8') > 150) {
                throw new RuntimeException('Informe o nome da disciplina (até 150 caracteres).');
            }
            if ($area === '' || mb_strlen($area, 'UTF-8') > 100) {
                throw new RuntimeException('Informe a área da disciplina (até 100 caracteres).');
            }

            $pdo->beginTransaction();

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM disciplinas WHERE id = :id LIMIT 1");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Disciplina não encontrada.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE disciplinas
                        SET codigo = :codigo, nome = :nome, area = :area
                      WHERE id = :id"
                );
                $stmt->execute([
                    ':codigo' => $codigo,
                    ':nome'   => $nome,
                    ':area'   => $area,
                    ':id'     => $id
                ]);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Disciplina alterada com sucesso!';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO disciplinas (codigo, nome, area)
                     VALUES (:codigo, :nome, :area)"
                );
                $stmt->execute([
                    ':codigo' => $codigo,
                    ':nome'   => $nome,
                    ':area'   => $area
                ]);
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Disciplina inserida com sucesso!';
            }

            $pdo->commit();

            $_SESSION['flash_disciplinas'] = [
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
                $mensagemErro = 'Não é possível excluir esta disciplina pois ela está vinculada a outros registros.';
            } elseif (strpos($mensagemErro, '1062') !== false) {
                $mensagemErro = 'Já existe uma disciplina cadastrada com este código.';
            }
        }
        $_SESSION['flash_disciplinas'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $mensagemErro
        ];
    }

    // Mantém busca, área e página atual ao recarregar via PRG (Post/Redirect/Get)
    $queryRedirect = ['pagina' => 'diario/disciplinas'];
    if (!empty($_GET['busca'])) {
        $queryRedirect['busca'] = trim((string) $_GET['busca']);
    }
    if (!empty($_GET['area'])) {
        $queryRedirect['area'] = trim((string) $_GET['area']);
    }
    if (!empty($_GET['p']) && (int) $_GET['p'] > 1) {
        $queryRedirect['p'] = (int) $_GET['p'];
    }
    echo '<script>window.location.replace("blank.php?' . http_build_query($queryRedirect) . '");</script>';
    return;
}

/* ==========================================================================
   CONSULTA, FILTROS E PAGINAÇÃO (4 CARDS POR LINHA, 2 LINHAS = 8 CARDS POR PÁGINA)
   Busca: código exato OR parte do nome. Filtro de área: dropdown (igualdade).
   ========================================================================== */
$por_pagina   = 8;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));
$areaFiltro   = trim((string) ($_GET['area'] ?? ''));

$whereClauses = [];
$params       = [];

if ($busca !== '') {
    $whereClauses[] = "(codigo = :busca_cod_exato OR nome LIKE :busca_nome)";
    $params[':busca_cod_exato'] = $busca;
    $params[':busca_nome']      = '%' . addcslashes($busca, '%_\\') . '%';
}

if ($areaFiltro !== '') {
    $whereClauses[] = "area = :area_filtro";
    $params[':area_filtro'] = $areaFiltro;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM disciplinas" . $whereSql);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtDisc = $pdo->prepare(
    "SELECT id, codigo, nome, area
       FROM disciplinas" . $whereSql . "
      ORDER BY nome ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    $stmtDisc->bindValue($chave, $valor);
}
$stmtDisc->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtDisc->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtDisc->execute();
$listaDisciplinas = $stmtDisc->fetchAll(PDO::FETCH_ASSOC);

/* Áreas cadastradas para o dropdown de filtro */
$listaAreas = $pdo->query(
    "SELECT DISTINCT area FROM disciplinas WHERE area IS NOT NULL AND area <> '' ORDER BY area ASC"
)->fetchAll(PDO::FETCH_COLUMN);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

/* Monta o link de paginação mantendo busca e área */
$linkPagina = function (int $p) use ($busca, $areaFiltro): string {
    $query = ['pagina' => 'diario/disciplinas', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    if ($areaFiltro !== '') {
        $query['area'] = $areaFiltro;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/* Renderiza apenas a grade e a paginação para atualização AJAX sem piscar */
$renderizarGradeDisciplinas = function () use (
    $listaDisciplinas,
    $busca,
    $areaFiltro,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPagina,
    $janelaInicio,
    $janelaFim
): void {
    if (empty($listaDisciplinas)): ?>
      <div class="alunos-vazio">
        <?= ($busca !== '' || $areaFiltro !== '')
            ? 'Nenhuma disciplina encontrada para o filtro informado.'
            : 'Nenhuma disciplina cadastrada.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid disc-grid" id="gridDisciplinas">
        <?php foreach ($listaDisciplinas as $disc):
            $idDisc     = (int) $disc['id'];
            $codigoDisc = (string) $disc['codigo'];
            $nomeDisc   = (string) $disc['nome'];
            $areaDisc   = (string) $disc['area'];
        ?>
          <article class="aluno-card disc-card">
            <!-- Topo: Registro à esquerda e Ícone + Disciplina à direita -->
            <div class="disc-card-topo">
              <span class="disc-id-badge">Registro: <?= $idDisc ?></span>
              <span class="disc-tag">
                <i class="ti ti-book" aria-hidden="true"></i>
                Disciplina
              </span>
            </div>

            <!-- Corpo: nome em negrito e centralizado; código e área em linhas separadas -->
            <div class="disc-corpo">
              <p class="disc-nome"><strong><?= e($nomeDisc) ?></strong></p>
              <p class="disc-detalhes">Código: <?= e($codigoDisc) ?></p>
              <p class="disc-detalhes">Área: <?= e($areaDisc) ?></p>
            </div>

            <!-- Base: alterar e excluir -->
            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações da disciplina">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idDisc ?>"
                      data-codigo="<?= e($codigoDisc) ?>"
                      data-nome="<?= e($nomeDisc) ?>"
                      data-area="<?= e($areaDisc) ?>"
                      title="Alterar disciplina" aria-label="Alterar disciplina">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idDisc ?>"
                      data-nome="<?= e($nomeDisc) ?>"
                      title="Excluir disciplina" aria-label="Excluir disciplina">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de disciplinas">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> disciplinas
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
    $renderizarGradeDisciplinas();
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

$flash = $_SESSION['flash_disciplinas'] ?? null;
unset($_SESSION['flash_disciplinas']);
?>

<link rel="stylesheet" href="<?= e(assetDisciplinas('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetDisciplinas('estilos/disciplinas.css')) ?>">

<?php if ($flash): ?>
<div id="flashDisciplinaData"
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
  <span class="atual">disciplinas</span>
</nav>

<section class="card alunos-card">
  <!-- Título, busca, filtro de área e botão Novo na mesma linha horizontal -->
  <div class="disc-toolbar">
    <div class="disc-toolbar-titulo">
      <div class="card-title">Disciplinas</div>
      <div class="card-note">Cadastro das disciplinas do diário de classe</div>
    </div>

    <div class="disc-toolbar-controles">
      <form method="get" action="blank.php" class="disc-busca-form" id="formFiltroDisciplinas" role="search">
        <input type="hidden" name="pagina" value="diario/disciplinas">

        <label class="disc-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaDisciplina" name="busca" value="<?= e($busca) ?>"
                 placeholder="Código exato ou parte do nome..." aria-label="Buscar disciplina por código ou parte do nome">
        </label>

        <label class="disc-select-campo">
          <i class="ti ti-category" aria-hidden="true"></i>
          <select name="area" id="selectAreaDisciplina" aria-label="Filtrar disciplinas por área">
            <option value="">Todas as áreas</option>
            <?php foreach ($listaAreas as $areaOpcao): ?>
              <option value="<?= e($areaOpcao) ?>" <?= $areaOpcao === $areaFiltro ? 'selected' : '' ?>>
                <?= e($areaOpcao) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <?php if ($busca !== '' || $areaFiltro !== ''): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/disciplinas">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovaDisciplina">
        <i class="ti ti-plus" aria-hidden="true"></i>Nova disciplina
      </button>
    </div>
  </div>

  <div id="areaResultadosDisciplinas">
    <?php $renderizarGradeDisciplinas(); ?>
  </div>
</section>

<!-- Formulário oculto para exclusão -->
<form method="post" id="formExcluirDisciplina" hidden>
  <input type="hidden" name="acao_disciplina" value="excluir">
  <input type="hidden" name="id" id="campoExcluirDisciplinaId" value="0">
</form>

<!-- Modal de inserção / alteração de disciplina -->
<div class="aluno-overlay" id="modalDisciplina" role="dialog" aria-modal="true" aria-labelledby="modalDisciplinaTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formDisciplina" novalidate>
      <input type="hidden" name="acao_disciplina" id="campoAcaoDisciplina" value="inserir">
      <input type="hidden" name="id" id="campoIdDisciplina" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-book" aria-hidden="true"></i>
          <span id="modalDisciplinaTitulo">Nova disciplina</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-campo">
          <label for="campoCodigoDisciplina">Código *</label>
          <input type="text" class="aluno-input" id="campoCodigoDisciplina" name="codigo"
                 maxlength="20" placeholder="Ex: MAT101">
        </div>

        <div class="aluno-campo">
          <label for="campoNomeDisciplina">Nome *</label>
          <input type="text" class="aluno-input" id="campoNomeDisciplina" name="nome"
                 maxlength="150" placeholder="Ex: Matemática Básica">
        </div>

        <div class="aluno-campo">
          <label for="campoAreaDisciplina">Área *</label>
          <input type="text" class="aluno-input" id="campoAreaDisciplina" name="area"
                 maxlength="100" placeholder="Ex: Ciências Exatas">
          <span class="disc-ajuda">O ID é gerado automaticamente.</span>
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarDisciplina">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetDisciplinas('scripts/disciplinas.js')) ?>"></script>