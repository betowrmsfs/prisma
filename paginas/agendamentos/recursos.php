<?php
/**
 * PRISMA - Gerenciamento de Recursos
 * Caminho: /prisma/paginas/agendamentos/recursos.php (blank.php?pagina=agendamentos/recursos)
 * Estilos: /prisma/estilos/recursos.css
 * Scripts: /prisma/scripts/recursos.js
 * Tabela: recursos (id, nome, descricao, tipo)
 * Imagens: /prisma/uploads/recursos/{id}.jpg
 * Incluído pelo template.php: $pdo, e() e asset() já estão disponíveis.
 */

if (!isset($pdo)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetRecurso')) {
    function assetRecurso(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

$tiposRecurso = ['Ambiente', 'Equipamento', 'Material'];

$raiz = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$diretorioUploads = $raiz . '/prisma/uploads/recursos';
$urlUploads = 'uploads/recursos/';

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_recurso'])) {
    $acao = trim((string) ($_POST['acao_recurso'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Recurso inválido para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM recursos WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            $imagemAntiga = $diretorioUploads . '/' . $id . '.jpg';
            if ($raiz !== '' && is_file($imagemAntiga)) {
                @unlink($imagemAntiga);
            }

            $_SESSION['flash_recursos'] = [
                'tipo'   => 'excluido',
                'titulo' => 'Excluído!',
                'texto'  => 'Recurso excluído com sucesso!'
            ];
        } else {
            $nome      = trim((string) ($_POST['nome'] ?? ''));
            $descricao = trim((string) ($_POST['descricao'] ?? ''));
            $tipo      = trim((string) ($_POST['tipo'] ?? ''));

            if ($nome === '' || mb_strlen($nome, 'UTF-8') > 150) {
                throw new RuntimeException('Informe o nome do recurso (até 150 caracteres).');
            }
            if (!in_array($tipo, $tiposRecurso, true)) {
                throw new RuntimeException('Selecione um tipo válido para o recurso.');
            }

            $arquivo   = $_FILES['imagem'] ?? null;
            $temImagem = is_array($arquivo) && ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

            if ($temImagem) {
                if (($arquivo['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'] ?? '')) {
                    throw new RuntimeException('Não foi possível receber o arquivo de imagem enviado.');
                }
                $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
                $mime  = $finfo ? finfo_file($finfo, $arquivo['tmp_name']) : '';
                if ($finfo) {
                    finfo_close($finfo);
                }
                if ($mime !== 'image/jpeg' || @getimagesize($arquivo['tmp_name']) === false) {
                    throw new RuntimeException('Envie uma imagem JPG/JPEG válida.');
                }
                if (($arquivo['size'] ?? 0) > 5 * 1024 * 1024) {
                    throw new RuntimeException('A imagem deve ter no máximo 5 MB.');
                }
            }

            $pdo->beginTransaction();

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM recursos WHERE id = :id LIMIT 1");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Recurso não encontrado.');
                }

                $stmt = $pdo->prepare("UPDATE recursos SET nome = :nome, descricao = :descricao, tipo = :tipo WHERE id = :id");
                $stmt->execute([
                    ':nome'      => $nome,
                    ':descricao' => $descricao,
                    ':tipo'      => $tipo,
                    ':id'        => $id
                ]);
                $idRecurso = $id;
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Recurso alterado com sucesso!';
            } else {
                $stmt = $pdo->prepare("INSERT INTO recursos (nome, descricao, tipo) VALUES (:nome, :descricao, :tipo)");
                $stmt->execute([
                    ':nome'      => $nome,
                    ':descricao' => $descricao,
                    ':tipo'      => $tipo
                ]);
                $idRecurso = (int) $pdo->lastInsertId();
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Recurso inserido com sucesso!';
            }

            if ($temImagem) {
                if (!is_dir($diretorioUploads) && !mkdir($diretorioUploads, 0755, true) && !is_dir($diretorioUploads)) {
                    throw new RuntimeException('Não foi possível criar o diretório de imagens.');
                }
                $destino = $diretorioUploads . '/' . $idRecurso . '.jpg';
                if (!move_uploaded_file($arquivo['tmp_name'], $destino)) {
                    throw new RuntimeException('Não foi possível gravar a imagem do recurso.');
                }
                @chmod($destino, 0644);
            }

            $pdo->commit();

            $_SESSION['flash_recursos'] = [
                'tipo'   => 'toast',
                'titulo' => $tituloMsg,
                'texto'  => $textoMsg
            ];
        }
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash_recursos'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $erro->getMessage()
        ];
    }

    // Mantém filtros e página atual ao recarregar via PRG (Post/Redirect/Get) sem piscar a tela
    $queryRedirect = ['pagina' => 'agendamentos/recursos'];
    if (!empty($_GET['busca'])) {
        $queryRedirect['busca'] = trim((string) $_GET['busca']);
    }
    if (!empty($_GET['tipo'])) {
        $queryRedirect['tipo'] = trim((string) $_GET['tipo']);
    }
    if (!empty($_GET['p']) && (int) $_GET['p'] > 1) {
        $queryRedirect['p'] = (int) $_GET['p'];
    }
    echo '<script>window.location.replace("blank.php?' . http_build_query($queryRedirect) . '");</script>';
    return;
}

/* ==========================================================================
   CONSULTA, FILTROS E PAGINAÇÃO (3 LINHAS x 3 CARDS = 9 POR PÁGINA)
   ========================================================================== */
$por_pagina   = 9;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));
$filtroTipo   = trim((string) ($_GET['tipo'] ?? ''));

$whereClauses = [];
$params       = [];

if ($busca !== '') {
    $termo = '%' . addcslashes($busca, '%_\\') . '%';
    $whereClauses[] = "(nome LIKE :busca_nome OR descricao LIKE :busca_desc)";
    $params[':busca_nome'] = $termo;
    $params[':busca_desc'] = $termo;
}

if ($filtroTipo !== '' && in_array($filtroTipo, $tiposRecurso, true)) {
    $whereClauses[] = "tipo = :tipo";
    $params[':tipo'] = $filtroTipo;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM recursos" . $whereSql);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtRecursos = $pdo->prepare(
    "SELECT id, nome, descricao, tipo
       FROM recursos" . $whereSql . "
      ORDER BY nome ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    $stmtRecursos->bindValue($chave, $valor);
}
$stmtRecursos->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtRecursos->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtRecursos->execute();
$listaRecursos = $stmtRecursos->fetchAll(PDO::FETCH_ASSOC);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

$linkPagina = function (int $p) use ($busca, $filtroTipo): string {
    $query = ['pagina' => 'agendamentos/recursos', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    if ($filtroTipo !== '') {
        $query['tipo'] = $filtroTipo;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/* Renderiza apenas a grade e a paginação para atualização AJAX sem piscar */
$renderizarGradeRecursos = function () use (
    $listaRecursos,
    $busca,
    $filtroTipo,
    $diretorioUploads,
    $raiz,
    $urlUploads,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPagina,
    $janelaInicio,
    $janelaFim
): void {
    if (empty($listaRecursos)): ?>
      <div class="alunos-vazio">
        <?= ($busca !== '' || $filtroTipo !== '')
            ? 'Nenhum recurso encontrado para os filtros informados.'
            : 'Nenhum recurso cadastrado.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid" id="gridRecursos">
        <?php foreach ($listaRecursos as $rec):
            $idRec     = (int) $rec['id'];
            $tipoRec   = (string) $rec['tipo'];
            $tipoLower = mb_strtolower($tipoRec, 'UTF-8');
            $iconeTi   = $tipoLower === 'ambiente' ? 'ti-building' : ($tipoLower === 'equipamento' ? 'ti-device-desktop' : 'ti-package');

            $arquivoImg = $diretorioUploads . '/' . $idRec . '.jpg';
            $temImagem  = $raiz !== '' && is_file($arquivoImg);
            $urlImagem  = $temImagem ? ($urlUploads . $idRec . '.jpg?v=' . filemtime($arquivoImg)) : '';
        ?>
          <article class="aluno-card">
            <!-- Topo: ID e Tipo do recurso -->
            <div class="recurso-card-topo">
              <span class="recurso-id-badge">#<?= $idRec ?></span>
              <span class="recurso-tipo-tag">
                <i class="ti <?= e($iconeTi) ?>" aria-hidden="true"></i>
                <?= e($tipoRec) ?>
              </span>
            </div>

            <!-- Imagem ou ícone padrão -->
            <div class="recurso-foto">
              <?php if ($temImagem): ?>
                <img src="<?= e($urlImagem) ?>" alt="Imagem de <?= e($rec['nome']) ?>" loading="lazy">
              <?php else: ?>
                <div class="recurso-sem-foto" aria-hidden="true">
                  <i class="ti <?= e($iconeTi) ?>"></i>
                </div>
              <?php endif; ?>
            </div>

            <h4 class="aluno-card-nome" title="<?= e($rec['nome']) ?>"><?= e($rec['nome']) ?></h4>

            <p class="recurso-descricao" title="<?= e($rec['descricao']) ?>">
              <?= trim((string) $rec['descricao']) !== '' ? e($rec['descricao']) : 'Sem descrição informada.' ?>
            </p>

            <!-- Base: alterar e excluir (idêntico a Alunos) -->
            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações do recurso">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idRec ?>"
                      data-nome="<?= e($rec['nome']) ?>"
                      data-tipo="<?= e($rec['tipo']) ?>"
                      data-descricao="<?= e($rec['descricao']) ?>"
                      data-imagem="<?= e($urlImagem) ?>"
                      title="Alterar recurso" aria-label="Alterar recurso">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idRec ?>"
                      data-nome="<?= e($rec['nome']) ?>"
                      title="Excluir recurso" aria-label="Excluir recurso">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de recursos">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> recursos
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
    $renderizarGradeRecursos();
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

$flash = $_SESSION['flash_recursos'] ?? null;
unset($_SESSION['flash_recursos']);
?>

<link rel="stylesheet" href="<?= e(assetRecurso('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetRecurso('estilos/recursos.css')) ?>">

<?php if ($flash): ?>
<div id="flashRecursoData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<!-- Caminho (Breadcrumb) no mesmo padrão da imagem -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">agendamentos</span>
  <span class="sep">/</span>
  <span class="atual">recursos</span>
</nav>

<section class="card alunos-card">
  <!-- Título, Pesquisa, Filtro, Botão Filtrar e Botão Novo Recurso na mesma linha horizontal -->
  <div class="recursos-toolbar">
    <div class="recursos-toolbar-titulo">
      <div class="card-title">Recursos</div>
      <div class="card-note">Ambientes, equipamentos e materiais</div>
    </div>

    <div class="recursos-toolbar-controles">
      <form method="get" action="blank.php" class="recursos-busca-form" id="formFiltroRecursos" role="search">
        <input type="hidden" name="pagina" value="agendamentos/recursos">

        <label class="recursos-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaRecurso" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar recurso..." aria-label="Buscar recurso por nome ou descrição">
        </label>

        <select name="tipo" id="filtroTipoRecurso" class="recurso-filtro-select" aria-label="Filtrar por tipo">
          <option value="">Todos os tipos</option>
          <?php foreach ($tiposRecurso as $t): ?>
            <option value="<?= e($t) ?>" <?= $filtroTipo === $t ? 'selected' : '' ?>><?= e($t) ?></option>
          <?php endforeach; ?>
        </select>

        <button type="submit" class="btn-primary">
          <i class="ti ti-filter" aria-hidden="true"></i>Filtrar
        </button>

        <?php if ($busca !== '' || $filtroTipo !== ''): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=agendamentos/recursos">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovoRecurso">
        <i class="ti ti-plus" aria-hidden="true"></i>Novo recurso
      </button>
    </div>
  </div>

  <div id="areaResultadosRecursos">
    <?php $renderizarGradeRecursos(); ?>
  </div>
</section>

<!-- Formulário oculto para exclusão -->
<form method="post" id="formExcluirRecurso" hidden>
  <input type="hidden" name="acao_recurso" value="excluir">
  <input type="hidden" name="id" id="campoExcluirId" value="0">
</form>

<!-- Modal de inserção / alteração de recurso (mesmo padrão visual de Alunos) -->
<div class="aluno-overlay" id="modalRecurso" role="dialog" aria-modal="true" aria-labelledby="modalRecursoTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" enctype="multipart/form-data" id="formRecurso" novalidate>
      <input type="hidden" name="acao_recurso" id="campoAcaoRecurso" value="inserir">
      <input type="hidden" name="id" id="campoIdRecurso" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-package" id="modalRecursoIcone" aria-hidden="true"></i>
          <span id="modalRecursoTitulo">Novo recurso</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-linha">
          <div class="aluno-campo" style="flex: 2;">
            <label for="campoNomeRecurso">Nome *</label>
            <input type="text" class="aluno-input" id="campoNomeRecurso" name="nome" maxlength="150" placeholder="Ex: Laboratório de Informática">
          </div>
          <div class="aluno-campo">
            <label for="campoTipoRecurso">Tipo *</label>
            <select class="aluno-input" id="campoTipoRecurso" name="tipo">
              <option value="">Selecione...</option>
              <?php foreach ($tiposRecurso as $t): ?>
                <option value="<?= e($t) ?>"><?= e($t) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="aluno-campo">
          <label for="campoDescricaoRecurso">Descrição</label>
          <textarea class="recurso-textarea" id="campoDescricaoRecurso" name="descricao" placeholder="Informe detalhes sobre o recurso..."></textarea>
        </div>

        <div class="aluno-campo">
          <label for="campoImagemRecurso">Imagem (JPG/JPEG - máx. 5 MB)</label>
          <input type="file" class="recurso-file-input" id="campoImagemRecurso" name="imagem" accept=".jpg,.jpeg,image/jpeg">
          <span class="recurso-ajuda">A imagem será salva como ID.jpg em /prisma/uploads/recursos. Ao alterar, deixe em branco para manter a atual.</span>

          <div class="recurso-preview-box" id="boxPreviewRecurso">
            <img id="imgPreviewRecurso" src="" alt="Imagem atual do recurso">
            <span id="txtPreviewRecurso">Imagem atual cadastrada</span>
          </div>
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarRecurso">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetRecurso('scripts/recursos.js')) ?>"></script>