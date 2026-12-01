<?php
/**
 * PRISMA - Gerenciamento de Tipos de Documentos - agora com github integrado
 * Caminho: /prisma/paginas/secretaria/tipo_documentos.php (blank.php?pagina=secretaria/tipo_documentos)
 * Estilos: /prisma/estilos/tipo_documentos.css
 * Scripts: /prisma/scripts/tipo_documentos.js
 * Tabela: tipo_documentos (id, descricao)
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

if (!function_exists('assetTipoDocumento')) {
    function assetTipoDocumento(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_tipo_documento'])) {
    $acao = trim((string) ($_POST['acao_tipo_documento'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Tipo de documento inválido para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM tipo_documentos WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Tipo de documento não encontrado.');
            }

            $_SESSION['flash_tipo_documentos'] = [
                'tipo'   => 'toast',
                'titulo' => 'Excluído!',
                'texto'  => 'Tipo de documento excluído com sucesso!'
            ];
        } else {
            $descricao = trim((string) ($_POST['descricao'] ?? ''));

            if ($descricao === '' || mb_strlen($descricao, 'UTF-8') > 150) {
                throw new RuntimeException('Informe a descrição do tipo de documento (até 150 caracteres).');
            }

            $pdo->beginTransaction();

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM tipo_documentos WHERE id = :id LIMIT 1");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Tipo de documento não encontrado.');
                }

                $stmt = $pdo->prepare("UPDATE tipo_documentos SET descricao = :descricao WHERE id = :id");
                $stmt->execute([
                    ':descricao' => $descricao,
                    ':id'        => $id
                ]);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Tipo de documento alterado com sucesso!';
            } else {
                $stmt = $pdo->prepare("INSERT INTO tipo_documentos (descricao) VALUES (:descricao)");
                $stmt->execute([
                    ':descricao' => $descricao
                ]);
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Tipo de documento inserido com sucesso!';
            }

            $pdo->commit();

            $_SESSION['flash_tipo_documentos'] = [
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
            $mensagemErro = 'Não é possível excluir este tipo de documento pois ele está vinculado a documentos enviados.';
        }
        $_SESSION['flash_tipo_documentos'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $mensagemErro
        ];
    }

    // Mantém busca e página atual ao recarregar via PRG (Post/Redirect/Get) sem piscar a tela
    $queryRedirect = ['pagina' => 'secretaria/tipo_documentos'];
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
    $whereClauses[] = "descricao LIKE :busca_desc";
    $params[':busca_desc'] = $termo;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM tipo_documentos" . $whereSql);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtTipos = $pdo->prepare(
    "SELECT id, descricao
       FROM tipo_documentos" . $whereSql . "
      ORDER BY descricao ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    $stmtTipos->bindValue($chave, $valor);
}
$stmtTipos->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtTipos->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtTipos->execute();
$listaTiposDocumento = $stmtTipos->fetchAll(PDO::FETCH_ASSOC);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

$linkPagina = function (int $p) use ($busca): string {
    $query = ['pagina' => 'secretaria/tipo_documentos', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/* Renderiza apenas a grade e a paginação para atualização AJAX sem piscar */
$renderizarGradeTipoDocumentos = function () use (
    $listaTiposDocumento,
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
    if (empty($listaTiposDocumento)): ?>
      <div class="alunos-vazio">
        <?= $busca !== ''
            ? 'Nenhum tipo de documento encontrado para o filtro informado.'
            : 'Nenhum tipo de documento cadastrado.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid" id="gridTipoDocumentos">
        <?php foreach ($listaTiposDocumento as $doc):
            $idDoc   = (int) $doc['id'];
            $descDoc = (string) $doc['descricao'];
        ?>
          <article class="aluno-card">
            <!-- Topo: Registro: número à esquerda e Ícone + Tipo de Documento à direita -->
            <div class="tipodoc-card-topo">
              <span class="tipodoc-id-badge">Registro: <?= $idDoc ?></span>
              <span class="tipodoc-tag">
                <i class="ti ti-file-certificate" aria-hidden="true"></i>
                Tipo de Documento
              </span>
            </div>

            <!-- Corpo: somente a descrição retornada da tabela, em negrito e centralizada -->
            <p class="tipodoc-descricao-texto">
              <strong><?= e($descDoc) ?></strong>
            </p>

            <!-- Base: alterar e excluir -->
            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações do tipo de documento">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idDoc ?>"
                      data-descricao="<?= e($descDoc) ?>"
                      title="Alterar tipo de documento" aria-label="Alterar tipo de documento">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idDoc ?>"
                      data-descricao="<?= e($descDoc) ?>"
                      title="Excluir tipo de documento" aria-label="Excluir tipo de documento">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de tipos de documentos">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> tipos de documentos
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
    $renderizarGradeTipoDocumentos();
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

$flash = $_SESSION['flash_tipo_documentos'] ?? null;
unset($_SESSION['flash_tipo_documentos']);
?>

<link rel="stylesheet" href="<?= e(assetTipoDocumento('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetTipoDocumento('estilos/tipo_documentos.css')) ?>">

<?php if ($flash): ?>
<div id="flashTipoDocumentoData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<!-- Caminho (Breadcrumb) -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">secretaria</span>
  <span class="sep">/</span>
  <span class="atual">tipo_documentos</span>
</nav>

<section class="card alunos-card">
  <!-- Título, Pesquisa, Botão Filtrar e Novo Tipo na mesma linha horizontal -->
  <div class="tipodoc-toolbar">
    <div class="tipodoc-toolbar-titulo">
      <div class="card-title">Tipos de Documentos</div>
      <div class="card-note">Cadastro de categorias para documentos da secretaria</div>
    </div>

    <div class="tipodoc-toolbar-controles">
      <form method="get" action="blank.php" class="tipodoc-busca-form" id="formFiltroTipoDocumentos" role="search">
        <input type="hidden" name="pagina" value="secretaria/tipo_documentos">

        <label class="tipodoc-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaTipoDocumento" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar por descrição..." aria-label="Buscar tipo de documento por descrição">
        </label>

        <button type="submit" class="btn-primary">
          <i class="ti ti-filter" aria-hidden="true"></i>Filtrar
        </button>

        <?php if ($busca !== ''): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=secretaria/tipo_documentos">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovoTipoDocumento">
        <i class="ti ti-plus" aria-hidden="true"></i>Novo tipo
      </button>
    </div>
  </div>

  <div id="areaResultadosTipoDocumentos">
    <?php $renderizarGradeTipoDocumentos(); ?>
  </div>
</section>

<!-- Formulário oculto para exclusão -->
<form method="post" id="formExcluirTipoDocumento" hidden>
  <input type="hidden" name="acao_tipo_documento" value="excluir">
  <input type="hidden" name="id" id="campoExcluirTipoDocumentoId" value="0">
</form>

<!-- Modal de inserção / alteração de tipo de documento -->
<div class="aluno-overlay" id="modalTipoDocumento" role="dialog" aria-modal="true" aria-labelledby="modalTipoDocumentoTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formTipoDocumento" novalidate>
      <input type="hidden" name="acao_tipo_documento" id="campoAcaoTipoDocumento" value="inserir">
      <input type="hidden" name="id" id="campoIdTipoDocumento" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-file-certificate" id="modalTipoDocumentoIcone" aria-hidden="true"></i>
          <span id="modalTipoDocumentoTitulo">Novo tipo de documento</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-campo">
          <label for="campoDescricaoTipoDocumento">Descrição *</label>
          <input type="text" class="aluno-input" id="campoDescricaoTipoDocumento" name="descricao"
                 maxlength="150" placeholder="Ex: Certidão de Nascimento, RG, Histórico Escolar">
          <span class="tipodoc-ajuda">Informe a descrição do tipo de documento (até 150 caracteres). O ID é gerado automaticamente.</span>
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarTipoDocumento">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetTipoDocumento('scripts/tipo_documentos.js')) ?>"></script>