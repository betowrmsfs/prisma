<?php
/**
 * PRISMA - Gerenciamento de Células
 * Caminho: /prisma/paginas/diario/celulas.php (blank.php?pagina=diario/celulas)
 * Estilos: /prisma/estilos/celulas.css
 * Scripts: /prisma/scripts/celulas.js
 * Tabela: celulas (id, descricao)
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

if (!function_exists('assetCelulas')) {
    function assetCelulas(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_celula'])) {
    $acao = trim((string) ($_POST['acao_celula'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Célula inválida para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM celulas WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Célula não encontrada.');
            }

            $_SESSION['flash_celulas'] = [
                'tipo'   => 'excluido',
                'titulo' => 'Excluído!',
                'texto'  => 'Célula excluída com sucesso!'
            ];
        } else {
            $descricao = trim((string) ($_POST['descricao'] ?? ''));

            if ($descricao === '' || mb_strlen($descricao, 'UTF-8') > 150) {
                throw new RuntimeException('Informe a descrição da célula (até 150 caracteres).');
            }

            $pdo->beginTransaction();

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM celulas WHERE id = :id LIMIT 1");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Célula não encontrada.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE celulas
                        SET descricao = :descricao
                      WHERE id = :id"
                );
                $stmt->execute([
                    ':descricao' => $descricao,
                    ':id'        => $id
                ]);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Célula alterada com sucesso!';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO celulas (descricao)
                     VALUES (:descricao)"
                );
                $stmt->execute([
                    ':descricao' => $descricao
                ]);
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Célula inserida com sucesso!';
            }

            $pdo->commit();

            $_SESSION['flash_celulas'] = [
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
            if ($erro->getCode() === '23000' && strpos($mensagemErro, '1451') !== false) {$mensagemErro = 'Não é possível excluir esta célula pois ela está vinculada a outros registros.';
            } elseif (strpos($mensagemErro, '1062') !== false) {$mensagemErro = 'Já existe uma célula cadastrada com esta descrição.';
            }
        }
        $_SESSION['flash_celulas'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $mensagemErro
        ];
    }

    // Mantém busca e página atual ao recarregar via PRG (Post/Redirect/Get)
    $queryRedirect = ['pagina' => 'diario/celulas'];
    if (!empty($_GET['busca'])) {
        $queryRedirect['busca'] = trim((string)$_GET['busca']);
    }
    if (!empty($_GET['p']) && (int)$_GET['p'] > 1) {
        $queryRedirect['p'] = (int)$_GET['p'];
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
   CONSULTA, FILTRO E PAGINAÇÃO (4 CARDS POR LINHA, 2 LINHAS = 8 CARDS POR PÁGINA)
   Busca: ID exato OR parte da descrição.
   ========================================================================== */
$por_pagina   = 8;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));

$whereClauses = [];$params       = [];

if ($busca !== '') {
    if (ctype_digit($busca)) {$whereClauses[] = "(id = :busca_id OR descricao LIKE :busca_desc)";
        $params[':busca_id']   = (int)$busca;
        $params[':busca_desc'] = '%' . addcslashes($busca, '%_\\') . '%';
    } else {
        $whereClauses[] = "descricao LIKE :busca_desc";
        $params[':busca_desc'] = '%' . addcslashes($busca, '%_\\') . '%';
    }
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal =$pdo->prepare("SELECT COUNT(*) FROM celulas" . $whereSql);
$stmtTotal->execute($params);
$total_registros = (int)$stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);$offset        = ($pagina_atual - 1) *$por_pagina;

$stmtCel =$pdo->prepare(
    "SELECT id, descricao
       FROM celulas" . $whereSql . "
      ORDER BY descricao ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave =>$valor) {
    if ($chave === ':busca_id') {$stmtCel->bindValue($chave,$valor, PDO::PARAM_INT);
    } else {
        $stmtCel->bindValue($chave,$valor, PDO::PARAM_STR);
    }
}
$stmtCel->bindValue(':limit', $por_pagina, PDO::PARAM_INT);$stmtCel->bindValue(':offset', $offset, PDO::PARAM_INT);$stmtCel->execute();
$listaCelulas =$stmtCel->fetchAll(PDO::FETCH_ASSOC);

$inicioItem = $total_registros > 0 ?$offset + 1 : 0;
$fimItem    = min($offset + $por_pagina,$total_registros);

/* Monta o link de paginação mantendo busca */
$linkPagina = function (int $p) use ($busca): string {
    $query = ['pagina' => 'diario/celulas', 'p' =>$p];
    if ($busca !== '') {
        $query['busca'] =$busca;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);$janelaFim    = min($total_paginas,$pagina_atual + 2);

/* Renderiza apenas a grade e a paginação para atualização AJAX sem piscar */
$renderizarGradeCelulas = function () use (
    $listaCelulas,$busca,
    $total_registros,$inicioItem,
    $fimItem,$pagina_atual,
    $total_paginas,$linkPagina,
    $janelaInicio,$janelaFim
): void {
    if (empty($listaCelulas)): ?>
      <div class="alunos-vazio">
        <?= $busca !== ''
            ? 'Nenhuma célula encontrada para o filtro informado.'
            : 'Nenhuma célula cadastrada.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid cel-grid" id="gridCelulas">
        <?php foreach ($listaCelulas as$cel):
            $idCel   = (int)$cel['id'];
            $descCel = (string)$cel['descricao'];
        ?>
          <article class="aluno-card cel-card">
            <!-- Topo: Registro à esquerda e Ícone + Célula à direita -->
            <div class="cel-card-topo">
              <span class="cel-id-badge">Registro: <?= $idCel ?></span>
              <span class="cel-tag">
                <i class="ti ti-layout-grid" aria-hidden="true"></i>
                Célula
              </span>
            </div>

            <!-- Corpo: descrição em negrito e centralizada -->
            <div class="cel-corpo">
              <p class="cel-descricao"><strong><?= e($descCel) ?></strong></p>
            </div>

            <!-- Base: alterar e excluir -->
            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações da célula">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idCel ?>"
                      data-descricao="<?= e($descCel) ?>"
                      title="Alterar célula" aria-label="Alterar célula">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idCel ?>"
                      data-descricao="<?= e($descCel) ?>"
                      title="Excluir célula" aria-label="Excluir célula">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de células">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> células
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
              <a href="<?= e($linkPagina(max(1,$pagina_atual - 1))) ?>" title="Página anterior">
                <i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior
              </a>
            </li>

            <?php for ($i = $janelaInicio; $i <= $janelaFim; $i++): ?>
              <li class="<?= $i ===$pagina_atual ? 'active' : '' ?>">
                <a href="<?= e($linkPagina($i)) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>

            <li class="<?= $pagina_atual >=$total_paginas ? 'disabled' : '' ?>">
              <a href="<?= e($linkPagina(min($total_paginas,$pagina_atual + 1))) ?>" title="Próxima página">
                Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i>
              </a>
            </li>
            <li class="<?= $pagina_atual >=$total_paginas ? 'disabled' : '' ?>">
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
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) &&$_GET['ajax'] === '1') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    ob_start();
    $renderizarGradeCelulas();$htmlGrade = (string) ob_get_clean();

    echo json_encode([
        'sucesso'         => true,
        'html'            => $htmlGrade,
        'total_registros' => $total_registros,
        'pagina_atual'    => $pagina_atual,
        'total_paginas'   => $total_paginas,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$flash =$_SESSION['flash_celulas'] ?? null;
unset($_SESSION['flash_celulas']);
?>

<link rel="stylesheet" href="<?= e(assetCelulas('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetCelulas('estilos/celulas.css')) ?>">

<?php if ($flash): ?>
<div id="flashCelulaData"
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
  <span class="atual">celulas</span>
</nav>

<section class="card alunos-card">
  <!-- Título, busca e botão Novo na mesma linha horizontal -->
  <div class="cel-toolbar">
    <div class="cel-toolbar-titulo">
      <div class="card-title">Células</div>
      <div class="card-note">Cadastro das células do sistema</div>
    </div>

    <div class="cel-toolbar-controles">
      <form method="get" action="blank.php" class="cel-busca-form" id="formFiltroCelulas" role="search">
        <input type="hidden" name="pagina" value="diario/celulas">

        <label class="cel-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaCelula" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar por registro ou descrição..." aria-label="Buscar célula por registro ou descrição">
        </label>

        <?php if ($busca !== ''): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/celulas">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovaCelula">
        <i class="ti ti-plus" aria-hidden="true"></i>Nova célula
      </button>
    </div>
  </div>

  <div id="areaResultadosCelulas">
    <?php $renderizarGradeCelulas(); ?>
  </div>
</section>

<!-- Formulário oculto para exclusão -->
<form method="post" id="formExcluirCelula" hidden>
  <input type="hidden" name="acao_celula" value="excluir">
  <input type="hidden" name="id" id="campoExcluirCelulaId" value="0">
</form>

<!-- Modal de inserção / alteração de célula -->
<div class="aluno-overlay" id="modalCelula" role="dialog" aria-modal="true" aria-labelledby="modalCelulaTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formCelula" novalidate>
      <input type="hidden" name="acao_celula" id="campoAcaoCelula" value="inserir">
      <input type="hidden" name="id" id="campoIdCelula" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-layout-grid" aria-hidden="true"></i>
          <span id="modalCelulaTitulo">Nova célula</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-campo">
          <label for="campoDescricaoCelula">Descrição *</label>
          <input type="text" class="aluno-input" id="campoDescricaoCelula" name="descricao"
                 maxlength="150" placeholder="Ex: Célula de Tecnologia">
          <span class="cel-ajuda">O ID é gerado automaticamente.</span>
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarCelula">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetCelulas('scripts/celulas.js')) ?>"></script>