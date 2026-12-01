<?php
/**
 * PRISMA - Gerenciamento de Locais de Armazenamento
 * Caminho: /prisma/paginas/secretaria/local_armazenamento.php (blank.php?pagina=secretaria/local_armazenamento)
 * Estilos: /prisma/estilos/local_armazenamento.css
 * Scripts: /prisma/scripts/local_armazenamento.js
 * Tabela: local_armazenamento (id, armario, gaveta)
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

if (!function_exists('assetLocalArmazenamento')) {
    function assetLocalArmazenamento(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_local_armazenamento'])) {
    $acao = trim((string) ($_POST['acao_local_armazenamento'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Local de armazenamento inválido para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM local_armazenamento WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Local de armazenamento não encontrado.');
            }

            $_SESSION['flash_local_armazenamento'] = [
                'tipo'   => 'toast',
                'titulo' => 'Excluído!',
                'texto'  => 'Local de armazenamento excluído com sucesso!'
            ];
        } else {
            $armario = trim((string) ($_POST['armario'] ?? ''));
            $gaveta  = trim((string) ($_POST['gaveta'] ?? ''));

            if ($armario === '' || mb_strlen($armario, 'UTF-8') > 30) {
                throw new RuntimeException('Informe o armário (até 30 caracteres).');
            }
            if ($gaveta === '' || mb_strlen($gaveta, 'UTF-8') > 20) {
                throw new RuntimeException('Informe a gaveta (até 20 caracteres).');
            }

            $pdo->beginTransaction();

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM local_armazenamento WHERE id = :id LIMIT 1");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Local de armazenamento não encontrado.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE local_armazenamento
                        SET armario = :armario, gaveta = :gaveta
                      WHERE id = :id"
                );
                $stmt->execute([
                    ':armario' => $armario,
                    ':gaveta'  => $gaveta,
                    ':id'      => $id
                ]);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Local de armazenamento alterado com sucesso!';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO local_armazenamento (armario, gaveta)
                     VALUES (:armario, :gaveta)"
                );
                $stmt->execute([
                    ':armario' => $armario,
                    ':gaveta'  => $gaveta
                ]);
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Local de armazenamento inserido com sucesso!';
            }

            $pdo->commit();

            $_SESSION['flash_local_armazenamento'] = [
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
        if ($erro instanceof PDOException && ($erro->getCode() === '23000' || strpos($mensagemErro, '1451') !== false)) {
            $mensagemErro = 'Não é possível excluir este local de armazenamento pois ele está vinculado a documentos enviados.';
        }
        $_SESSION['flash_local_armazenamento'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $mensagemErro
        ];
    }

    // Mantém busca e página atual ao recarregar via PRG (Post/Redirect/Get) sem piscar a tela
    $queryRedirect = ['pagina' => 'secretaria/local_armazenamento'];
    if (!empty($_GET['busca'])) {
        $queryRedirect['busca'] = trim((string) $_GET['busca']);
    }
    if (!empty($_GET['p']) && (int) $_GET['p'] > 1) {
        $queryRedirect['p'] = (int) $_GET['p'];
    }
    echo '<script>window.location.replace("blank.php?' . http_build_query($queryRedirect) . '");</script>';
    return;
}

/* ==========================================================================
   CONSULTA, FILTROS E PAGINAÇÃO (2 LINHAS = 4 CARDS POR LINHA / 8 POR PÁGINA)
   ========================================================================== */
$por_pagina   = 8;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));

$whereClauses = [];
$params       = [];

if ($busca !== '') {
    $termo = '%' . addcslashes($busca, '%_\\') . '%';
    $whereClauses[] = "(armario LIKE :busca_arm OR gaveta LIKE :busca_gav)";
    $params[':busca_arm'] = $termo;
    $params[':busca_gav'] = $termo;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM local_armazenamento" . $whereSql);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtLocais = $pdo->prepare(
    "SELECT id, armario, gaveta
       FROM local_armazenamento" . $whereSql . "
      ORDER BY armario ASC, gaveta ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    $stmtLocais->bindValue($chave, $valor);
}
$stmtLocais->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtLocais->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtLocais->execute();
$listaLocaisArmazenamento = $stmtLocais->fetchAll(PDO::FETCH_ASSOC);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

$linkPagina = function (int $p) use ($busca): string {
    $query = ['pagina' => 'secretaria/local_armazenamento', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/* Renderiza apenas a grade e a paginação para atualização AJAX sem piscar */
$renderizarGradeLocalArmazenamento = function () use (
    $listaLocaisArmazenamento,
    $busca,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPagina,
    $janelaInicio,
    $janelaFim
): void {
    if (empty($listaLocaisArmazenamento)): ?>
      <div class="alunos-vazio">
        <?= $busca !== ''
            ? 'Nenhum local de armazenamento encontrado para o filtro informado.'
            : 'Nenhum local de armazenamento cadastrado.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid" id="gridLocalArmazenamento">
        <?php foreach ($listaLocaisArmazenamento as $loc):
            $idLoc  = (int) $loc['id'];
            $armLoc = (string) $loc['armario'];
            $gavLoc = (string) $loc['gaveta'];
        ?>
          <article class="aluno-card">
            <div class="locarm-card-topo">
              <span class="locarm-id-badge">Registro: <?= $idLoc ?></span>
              <span class="locarm-tag">
                <i class="ti ti-archive" aria-hidden="true"></i>
                Armários e Prateleiras
              </span>
            </div>

            <p class="locarm-detalhes">
              <strong><?= e($armLoc) ?></strong><br>
              <strong><?= e($gavLoc) ?></strong>
            </p>

            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações do local de armazenamento">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idLoc ?>"
                      data-armario="<?= e($armLoc) ?>"
                      data-gaveta="<?= e($gavLoc) ?>"
                      title="Alterar local de armazenamento" aria-label="Alterar local de armazenamento">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idLoc ?>"
                      data-armario="<?= e($armLoc) ?>"
                      data-gaveta="<?= e($gavLoc) ?>"
                      title="Excluir local de armazenamento" aria-label="Excluir local de armazenamento">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de locais de armazenamento">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> locais de armazenamento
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
    if (ob_get_level() > 0) {
        ob_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    ob_start();
    $renderizarGradeLocalArmazenamento();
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

$flash = $_SESSION['flash_local_armazenamento'] ?? null;
unset($_SESSION['flash_local_armazenamento']);
?>

<link rel="stylesheet" href="<?= e(assetLocalArmazenamento('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetLocalArmazenamento('estilos/local_armazenamento.css')) ?>">

<?php if ($flash): ?>
<div id="flashLocalArmazenamentoData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">secretaria</span>
  <span class="sep">/</span>
  <span class="atual">local_armazenamento</span>
</nav>

<section class="card alunos-card">
  <div class="locarm-toolbar">
    <div class="locarm-toolbar-titulo">
      <div class="card-title">Locais de Armazenamento</div>
      <div class="card-note">Cadastro de armários e gavetas para arquivamento físico</div>
    </div>

    <div class="locarm-toolbar-controles">
      <form method="get" action="blank.php" class="locarm-busca-form" id="formFiltroLocalArmazenamento" role="search">
        <input type="hidden" name="pagina" value="secretaria/local_armazenamento">

        <label class="locarm-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaLocalArmazenamento" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar por armário ou gaveta..." aria-label="Buscar local por armário ou gaveta">
        </label>

        <button type="submit" class="btn-primary">
          <i class="ti ti-filter" aria-hidden="true"></i>Filtrar
        </button>

        <?php if ($busca !== ''): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=secretaria/local_armazenamento">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovoLocalArmazenamento">
        <i class="ti ti-plus" aria-hidden="true"></i>Novo local
      </button>
    </div>
  </div>

  <div id="areaResultadosLocalArmazenamento">
    <?php $renderizarGradeLocalArmazenamento(); ?>
  </div>
</section>

<form method="post" id="formExcluirLocalArmazenamento" hidden>
  <input type="hidden" name="acao_local_armazenamento" value="excluir">
  <input type="hidden" name="id" id="campoExcluirLocalArmazenamentoId" value="0">
</form>

<div class="aluno-overlay" id="modalLocalArmazenamento" role="dialog" aria-modal="true" aria-labelledby="modalLocalArmazenamentoTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formLocalArmazenamento" novalidate>
      <input type="hidden" name="acao_local_armazenamento" id="campoAcaoLocalArmazenamento" value="inserir">
      <input type="hidden" name="id" id="campoIdLocalArmazenamento" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-archive" id="modalLocalArmazenamentoIcone" aria-hidden="true"></i>
          <span id="modalLocalArmazenamentoTitulo">Novo local de armazenamento</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-linha">
          <div class="aluno-campo" style="flex: 2;">
            <label for="campoArmarioLocalArmazenamento">Armário *</label>
            <input type="text" class="aluno-input" id="campoArmarioLocalArmazenamento" name="armario"
                   maxlength="30" placeholder="Ex: Armário A, Arquivo 01">
          </div>
          <div class="aluno-campo">
            <label for="campoGavetaLocalArmazenamento">Gaveta *</label>
            <input type="text" class="aluno-input" id="campoGavetaLocalArmazenamento" name="gaveta"
                   maxlength="20" placeholder="Ex: 01, Gaveta B">
          </div>
        </div>
        <span class="locarm-ajuda">Armário até 30 caracteres e gaveta até 20 caracteres. O ID é gerado automaticamente.</span>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarLocalArmazenamento">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetLocalArmazenamento('scripts/local_armazenamento.js')) ?>"></script>