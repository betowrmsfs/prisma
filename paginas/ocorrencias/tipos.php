<?php
/**
 * PRISMA - Ocorrências: Tipos de Ocorrências
 * Padrão visual e comportamento de alunos.php / alunos.css / recursos.php / acoes.php
 * Local: /prisma/paginas/ocorrencias/tipos.php  (blank.php?pagina=ocorrencias/tipos)
 * Tabela: tipos (ID, DESCRICAO)
 * Imagens: /prisma/uploads/ocorrencias/tipos/{ID}.{bmp|jpg|jpeg|webp|png}
 * Incluído pelo template.php: $pdo e e() já estão disponíveis.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Conexão com o banco de dados quando acessado diretamente ou via inclusão
if (!isset($pdo) && file_exists(__DIR__ . '/../../includes/conexao.php')) {
    require_once __DIR__ . '/../../includes/conexao.php';
}

if (!function_exists('e')) {
    function e($valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

$pagina_base = 'ocorrencias/tipos';

$raiz             = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$pastaRelativaImg = 'uploads/ocorrencias/tipos/';
$diretoriosImg    = array_values(array_unique(array_filter([
    $raiz !== '' ? $raiz . '/prisma/' . $pastaRelativaImg : '',
    str_replace('\\', '/', dirname(__DIR__, 2)) . '/' . $pastaRelativaImg,
])));
$diretorioUploads = $diretoriosImg[0] ?? (str_replace('\\', '/', dirname(__DIR__, 2)) . '/' . $pastaRelativaImg);

$extensoesPermitidas = ['bmp', 'jpg', 'jpeg', 'webp', 'png'];
$mimeParaExt = [
    'image/bmp'      => 'bmp',
    'image/x-ms-bmp' => 'bmp',
    'image/jpeg'     => 'jpg',
    'image/pjpeg'    => 'jpg',
    'image/webp'     => 'webp',
    'image/png'      => 'png',
];

/**
 * Localiza o arquivo de imagem do tipo em /prisma/uploads/ocorrencias/tipos/{ID}.{ext}.
 * Retorna ['caminho' => string_fisica, 'url' => string_relativa] ou null.
 */
function localizarImagemTipo(int $idTipo, array $diretorios, string $pastaRelativa, array $extensoes): ?array
{
    if ($idTipo <= 0) {
        return null;
    }

    foreach ($diretorios as $dir) {
        if ($dir === '' || !is_dir($dir)) {
            continue;
        }
        foreach ($extensoes as $ext) {
            foreach ([$ext, strtoupper($ext)] as $variacao) {
                $nomeArq  = $idTipo . '.' . $variacao;
                $fullPath = rtrim($dir, '/') . '/' . $nomeArq;
                if (is_file($fullPath)) {
                    return [
                        'caminho' => $fullPath,
                        'url'     => $pastaRelativa . rawurlencode($nomeArq) . '?v=' . filemtime($fullPath),
                    ];
                }
            }
        }
    }

    return null;
}

/**
 * Remove eventuais imagens antigas associadas ao ID do tipo.
 */
function removerImagensTipo(int $idTipo, array $diretorios, array $extensoes): void
{
    if ($idTipo <= 0) {
        return;
    }

    foreach ($diretorios as $dir) {
        if ($dir === '' || !is_dir($dir)) {
            continue;
        }
        foreach ($extensoes as $ext) {
            foreach ([$ext, strtoupper($ext)] as $variacao) {
                $fullPath = rtrim($dir, '/') . '/' . $idTipo . '.' . $variacao;
                if (is_file($fullPath)) {
                    @unlink($fullPath);
                }
            }
        }
    }
}

/* ==========================================================
   Requisições AJAX (inclusão, alteração e exclusão)
   Respondem sempre em JSON puro: {sucesso, mensagem}
   ========================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }

    $flags_json = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
    $responder  = function (bool $sucesso, string $mensagem) use ($flags_json) {
        echo json_encode(['sucesso' => $sucesso, 'mensagem' => $mensagem], $flags_json);
        exit();
    };

    if (!isset($pdo)) {
        $responder(false, 'Não foi possível conectar ao banco de dados.');
    }

    $action    = (string) ($_POST['action'] ?? '');
    $id        = (int) ($_POST['id'] ?? 0);
    $descricao = trim((string) ($_POST['descricao'] ?? ''));

    try {
        if ($action === 'cadastrar') {
            if ($descricao === '') {
                $responder(false, 'Informe a descrição do tipo.');
            }

            $arquivo   = $_FILES['imagem'] ?? null;
            $temImagem = is_array($arquivo) && ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            $extSalvar = '';

            if ($temImagem) {
                if (($arquivo['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'] ?? '')) {
                    $responder(false, 'Não foi possível receber o arquivo de imagem enviado.');
                }
                if (($arquivo['size'] ?? 0) > 5 * 1024 * 1024) {
                    $responder(false, 'A imagem deve ter no máximo 5 MB.');
                }
                $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
                $mime  = $finfo ? (string) finfo_file($finfo, $arquivo['tmp_name']) : '';
                if ($finfo) {
                    finfo_close($finfo);
                }
                $extUpload  = strtolower((string) pathinfo((string) ($arquivo['name'] ?? ''), PATHINFO_EXTENSION));
                $extPorMime = $mimeParaExt[$mime] ?? '';

                if (@getimagesize($arquivo['tmp_name']) === false || $extPorMime === '' || !in_array($extPorMime, $extensoesPermitidas, true)) {
                    $responder(false, 'Envie uma imagem válida nos formatos BMP, JPG, JPEG, WEBP ou PNG.');
                }
                if ($extUpload !== '' && in_array($extUpload, $extensoesPermitidas, true)) {
                    $extSalvar = $extUpload;
                } else {
                    $extSalvar = $extPorMime;
                }
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO tipos (DESCRICAO) VALUES (:descricao)");
            $stmt->execute([':descricao' => $descricao]);
            $idTipo = (int) $pdo->lastInsertId();

            if ($temImagem && $idTipo > 0) {
                if (!is_dir($diretorioUploads) && !mkdir($diretorioUploads, 0755, true) && !is_dir($diretorioUploads)) {
                    $pdo->rollBack();
                    $responder(false, 'Não foi possível criar o diretório de imagens.');
                }
                removerImagensTipo($idTipo, $diretoriosImg, $extensoesPermitidas);
                $destino = rtrim($diretorioUploads, '/') . '/' . $idTipo . '.' . $extSalvar;
                if (!move_uploaded_file($arquivo['tmp_name'], $destino)) {
                    $pdo->rollBack();
                    $responder(false, 'Não foi possível gravar a imagem do tipo.');
                }
                @chmod($destino, 0644);
            }

            $pdo->commit();
            $responder(true, 'Tipo cadastrado com sucesso!');
        }

        if ($action === 'editar') {
            if ($id <= 0) {
                $responder(false, 'Registro não identificado.');
            }
            if ($descricao === '') {
                $responder(false, 'Informe a descrição do tipo.');
            }

            $check = $pdo->prepare("SELECT ID FROM tipos WHERE ID = :id LIMIT 1");
            $check->execute([':id' => $id]);
            if (!$check->fetchColumn()) {
                $responder(false, 'Tipo não encontrado.');
            }

            $arquivo   = $_FILES['imagem'] ?? null;
            $temImagem = is_array($arquivo) && ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            $extSalvar = '';

            if ($temImagem) {
                if (($arquivo['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'] ?? '')) {
                    $responder(false, 'Não foi possível receber o arquivo de imagem enviado.');
                }
                if (($arquivo['size'] ?? 0) > 5 * 1024 * 1024) {
                    $responder(false, 'A imagem deve ter no máximo 5 MB.');
                }
                $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
                $mime  = $finfo ? (string) finfo_file($finfo, $arquivo['tmp_name']) : '';
                if ($finfo) {
                    finfo_close($finfo);
                }
                $extUpload  = strtolower((string) pathinfo((string) ($arquivo['name'] ?? ''), PATHINFO_EXTENSION));
                $extPorMime = $mimeParaExt[$mime] ?? '';

                if (@getimagesize($arquivo['tmp_name']) === false || $extPorMime === '' || !in_array($extPorMime, $extensoesPermitidas, true)) {
                    $responder(false, 'Envie uma imagem válida nos formatos BMP, JPG, JPEG, WEBP ou PNG.');
                }
                if ($extUpload !== '' && in_array($extUpload, $extensoesPermitidas, true)) {
                    $extSalvar = $extUpload;
                } else {
                    $extSalvar = $extPorMime;
                }
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE tipos SET DESCRICAO = :descricao WHERE ID = :id");
            $stmt->execute([':descricao' => $descricao, ':id' => $id]);

            if ($temImagem) {
                if (!is_dir($diretorioUploads) && !mkdir($diretorioUploads, 0755, true) && !is_dir($diretorioUploads)) {
                    $pdo->rollBack();
                    $responder(false, 'Não foi possível criar o diretório de imagens.');
                }
                removerImagensTipo($id, $diretoriosImg, $extensoesPermitidas);
                $destino = rtrim($diretorioUploads, '/') . '/' . $id . '.' . $extSalvar;
                if (!move_uploaded_file($arquivo['tmp_name'], $destino)) {
                    $pdo->rollBack();
                    $responder(false, 'Não foi possível gravar a imagem do tipo.');
                }
                @chmod($destino, 0644);
            }

            $pdo->commit();
            $responder(true, 'Tipo atualizado com sucesso!');
        }

        if ($action === 'excluir') {
            if ($id <= 0) {
                $responder(false, 'Registro não identificado.');
            }
            $stmt = $pdo->prepare("DELETE FROM tipos WHERE ID = :id");
            $stmt->execute([':id' => $id]);
            removerImagensTipo($id, $diretoriosImg, $extensoesPermitidas);
            $responder(true, 'Tipo excluído com sucesso!');
        }

        $responder(false, 'Operação inválida.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $responder(false, 'Erro ao processar a solicitação: ' . $e->getMessage());
    }
}

// Validação de segurança para visualização da página
if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: ../../blank.php?pagina=ocorrencias/tipos");
    exit();
}

if (!isset($pdo)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

/* ==========================================================
   Listagem em cards, busca e paginação (3 por linha / 6 por página)
   ========================================================== */
$por_pagina   = 6;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));

$where  = '';
$params = [];
if ($busca !== '') {
    $termo            = '%' . addcslashes($busca, '%_\\') . '%';
    $where            = " WHERE DESCRICAO LIKE :busca";
    $params[':busca'] = $termo;
}

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM tipos" . $where);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtLista = $pdo->prepare(
    "SELECT ID AS id, DESCRICAO AS descricao
       FROM tipos" . $where . "
      ORDER BY DESCRICAO ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    $stmtLista->bindValue($chave, $valor);
}
$stmtLista->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtLista->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtLista->execute();
$lista = $stmtLista->fetchAll(PDO::FETCH_ASSOC);

$inicioItem   = $total_registros > 0 ? $offset + 1 : 0;
$fimItem      = min($offset + $por_pagina, $total_registros);
$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/** Endereço da listagem para uma página, mantendo a busca ativa */
$linkPagina = function (int $p) use ($pagina_base, $busca): string {
    $query = ['pagina' => $pagina_base, 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    return 'blank.php?' . http_build_query($query);
};

$urlEndpointTipo = 'paginas/ocorrencias/tipos.php';

$prismaBaseFs  = str_replace('\\', '/', dirname(__DIR__, 2));
$versaoCssAlu  = @filemtime($prismaBaseFs . '/estilos/alunos.css') ?: 1;
$versaoCssTipo = @filemtime($prismaBaseFs . '/estilos/tipos.css') ?: 1;
$versaoJsTipo  = @filemtime($prismaBaseFs . '/scripts/tipos.js') ?: 1;
?>

<link rel="stylesheet" href="<?= e('estilos/alunos.css?v=' . $versaoCssAlu) ?>">
<link rel="stylesheet" href="<?= e('estilos/tipos.css?v=' . $versaoCssTipo) ?>">

<section class="card oc-card alunos-card">
  <div class="card-head">
    <div>
      <div class="card-title">Tipos de Ocorrências</div>
      <div class="card-note">Relação de tipos cadastrados</div>
    </div>
    <button type="button" class="btn-primary" id="btnNovoOc">
      <i class="ti ti-plus" aria-hidden="true"></i>Novo tipo
    </button>
  </div>

  <form method="get" action="blank.php" class="oc-busca" role="search">
    <input type="hidden" name="pagina" value="<?= e($pagina_base) ?>">
    <label class="oc-busca-campo">
      <i class="ti ti-search" aria-hidden="true"></i>
      <input type="text" name="busca" value="<?= e($busca) ?>"
             placeholder="Buscar por descrição" aria-label="Buscar tipo por descrição">
    </label>
    <button type="submit" class="btn-primary">Pesquisar</button>
    <?php if ($busca !== ''): ?>
      <a class="btn-ghost oc-limpar" href="blank.php?pagina=<?= e($pagina_base) ?>">Limpar</a>
    <?php endif; ?>
  </form>

  <?php if (empty($lista)): ?>
    <div class="alunos-vazio">
      <?= $busca !== '' ? 'Nenhum tipo encontrado para "' . e($busca) . '".' : 'Nenhum tipo cadastrado.' ?>
    </div>
  <?php else: ?>
    <div class="alunos-grid" id="gridTipos">
      <?php foreach ($lista as $item):
          $idItem    = (int) $item['id'];
          $descricao = (string) $item['descricao'];
          $imgInfo   = localizarImagemTipo($idItem, $diretoriosImg, $pastaRelativaImg, $extensoesPermitidas);
          $temImagem = $imgInfo !== null;
          $urlImagem = $temImagem ? $imgInfo['url'] : '';
      ?>
        <article class="aluno-card">
         <div class="oc-card-topo">
            <span class="oc-id-badge">Registro: <?= $idItem ?></span>
            <span class="oc-tipo-tag">Tipos possiveis para a Ocorrência</span>
          </div>

          <div class="oc-foto">
            <?php if ($temImagem): ?>
              <img src="<?= e($urlImagem) ?>" alt="Imagem de <?= e($descricao) ?>">
            <?php else: ?>
              <div class="oc-sem-foto" aria-hidden="true">
                <i class="ti ti-tag"></i>
              </div>
            <?php endif; ?>
          </div>

          <h4 class="aluno-card-nome" title="<?= e($descricao) ?>"><?= e($descricao) ?></h4>

          <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações do registro">
            <button type="button" class="aluno-acao-btn" data-acao="alterar"
                    data-id="<?= $idItem ?>"
                    data-descricao="<?= e($descricao) ?>"
                    data-imagem="<?= e($urlImagem) ?>"
                    title="Alterar tipo" aria-label="Alterar tipo">
              <i class="ti ti-pencil" aria-hidden="true"></i>
            </button>
            <button type="button" class="aluno-acao-btn excluir" data-acao="excluir"
                    data-id="<?= $idItem ?>"
                    data-descricao="<?= e($descricao) ?>"
                    title="Excluir tipo" aria-label="Excluir tipo">
              <i class="ti ti-trash" aria-hidden="true"></i>
            </button>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($total_registros > 0): ?>
    <nav class="oc-paginacao" aria-label="Paginação de tipos">
      <span>
        Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> registros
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
  <?php endif; ?>
</section>

<!-- Modal de inserção / alteração de tipo -->
<div class="oc-overlay" id="modalOc" data-endpoint="<?= e($urlEndpointTipo) ?>" role="dialog" aria-modal="true" aria-labelledby="modalOcTitulo" hidden>
  <div class="oc-dialog" tabindex="-1">
    <form id="formOc" enctype="multipart/form-data" novalidate>
      <input type="hidden" name="action" id="campoAcaoOc" value="cadastrar">
      <input type="hidden" name="id" id="campoIdOc" value="0">

      <div class="oc-head">
        <h3>
          <i class="ti ti-tag" aria-hidden="true"></i>
          <span id="modalOcTitulo">Novo tipo</span>
        </h3>
        <button type="button" class="oc-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="oc-body">
        <div class="oc-campo">
          <label for="campoDescricaoOc">Descrição *</label>
          <input type="text" class="oc-input" id="campoDescricaoOc" name="descricao"
                 maxlength="255" placeholder="Ex: Indisciplina em sala de aula">
        </div>

        <div class="oc-campo">
          <label for="campoImagemOc">Imagem (BMP, JPG, JPEG, WEBP ou PNG - máx. 5 MB)</label>
          <input type="file" class="oc-file-input" id="campoImagemOc" name="imagem"
                 accept=".bmp,.jpg,.jpeg,.webp,.png,image/bmp,image/jpeg,image/webp,image/png">
          <span class="oc-ajuda">Será gravada como {ID}.{extensão} em /prisma/uploads/ocorrencias/tipos. Ao alterar, deixe em branco para manter a atual.</span>

          <div class="oc-preview-box" id="boxPreviewOc">
            <img id="imgPreviewOc" src="" alt="Imagem do tipo">
            <span id="txtPreviewOc">Imagem atual cadastrada</span>
          </div>
        </div>
      </div>

      <div class="oc-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarOc">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e('scripts/tipos.js?v=' . $versaoJsTipo) ?>"></script>
