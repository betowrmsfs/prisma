<?php
/**
 * PRISMA - Listar Documentos Armazenados
 * Caminho: /prisma/paginas/secretaria/listar_documentos_armazenados.php
 *          (blank.php?pagina=secretaria/listar_documentos_armazenados)
 * Estilos: /prisma/estilos/listar_documentos_armazenados.css
 * Scripts: /prisma/scripts/listar_documentos_armazenados.js
 * Tabelas: upload_documentos (id, alunoId, documentoId, localizacaoId, pasta, usuarioId, dtaUpload, nomeArquivo),
 *          alunos (id, codigo, nome, sexo), tipo_documentos (id, descricao), local_armazenamento (id, armario, gaveta)
 * Visualização de arquivos: endpoint acao=arquivo de consultar_documentos.php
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

if (!function_exists('lstAsset')) {
    function lstAsset(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

/** Alunos exibidos por página */
if (!defined('LDOC_POR_PAGINA')) {
    define('LDOC_POR_PAGINA', 10);
}

/** Monta um link desta página com os parâmetros informados */
if (!function_exists('ldocUrl')) {
    function ldocUrl(array $params = []): string {
        return 'blank.php?' . http_build_query(array_merge(
            ['pagina' => 'secretaria/listar_documentos_armazenados'],
            $params
        ));
    }
}

/** Link direto para visualizar um arquivo sem passar pelo template.php */
if (!function_exists('ldocUrlArquivo')) {
    function ldocUrlArquivo(int $id): string {
        return '/prisma/paginas/secretaria/consultar_documentos.php?' . http_build_query([
            'ajax' => '1',
            'acao' => 'arquivo',
            'modo' => 'ver',
            'id'   => $id
        ]);
    }
}

/** Busca descrições pelos ids e devolve [id => linha]. O SQL deve conter {IN}. */
if (!function_exists('ldocBuscarPorIds')) {
    function ldocBuscarPorIds(PDO $pdo, string $sql, array $ids): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $stmt   = $pdo->prepare(str_replace('{IN}', $marcas, $sql));
        $stmt->execute($ids);

        $mapa = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
            $mapa[(int) $linha['id']] = $linha;
        }
        return $mapa;
    }
}

/**
 * Condições do filtro de documentos (tipo e/ou local).
 * Retorna [trecho SQL, parâmetros] usando apenas ? (posicionais).
 */
if (!function_exists('ldocFiltroDocs')) {
    function ldocFiltroDocs(string $alias, int $docId, int $locId): array {
        $condicoes = [];
        $params    = [];

        if ($docId > 0) {
            $condicoes[] = $alias . '.documentoId = ?';
            $params[]    = $docId;
        }
        if ($locId > 0) {
            $condicoes[] = $alias . '.localizacaoId = ?';
            $params[]    = $locId;
        }

        $sql = $condicoes ? ' AND ' . implode(' AND ', $condicoes) : '';
        return [$sql, $params];
    }
}

/**
 * Condição de pesquisa de aluno (código parcial ou palavras do nome, em qualquer ordem).
 * Retorna [trecho SQL, parâmetros] usando apenas ? (posicionais).
 */
if (!function_exists('ldocFiltroAlunos')) {
    function ldocFiltroAlunos(string $q): array {
        $partes   = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY);
        $params   = ['%' . addcslashes($q, '%_\\') . '%'];
        $nomes    = [];

        foreach ($partes as $parte) {
            $nomes[]  = 'a.nome LIKE ?';
            $params[] = '%' . addcslashes($parte, '%_\\') . '%';
        }

        $sql = '(CAST(a.codigo AS CHAR) LIKE ? OR (' . implode(' AND ', $nomes) . '))';
        return [$sql, $params];
    }
}

/**
 * Carrega a página de alunos e seus documentos conforme os filtros.
 * Os filtros de tipo e local valem também para os documentos exibidos e para as quantidades.
 */
if (!function_exists('ldocCarregarAlunos')) {
    function ldocCarregarAlunos(PDO $pdo, string $q, int $docId, int $locId, int $paginaSolicitada): array {
        [$fDoc, $pDoc] = ldocFiltroDocs('ud', $docId, $locId);

        // Alunos que possuem ao menos um documento compatível com os filtros
        $condicoes = ['EXISTS (SELECT 1 FROM upload_documentos ud WHERE ud.alunoId = a.id' . $fDoc . ')'];
        $params    = $pDoc;

        if ($q !== '') {
            [$sqlQ, $pQ] = ldocFiltroAlunos($q);
            $condicoes[] = $sqlQ;
            $params      = array_merge($params, $pQ);
        }

        $where = ' WHERE ' . implode(' AND ', $condicoes);

        // Total de alunos
        $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM alunos a" . $where);
        $stmtTotal->execute($params);
        $totalAlunos = (int) $stmtTotal->fetchColumn();

        $totalPaginas = max(1, (int) ceil($totalAlunos / LDOC_POR_PAGINA));
        $pagina       = min($paginaSolicitada, $totalPaginas);
        $offset       = ($pagina - 1) * LDOC_POR_PAGINA;

        // Alunos da página
        $stmtAlunos = $pdo->prepare(
            "SELECT a.id, a.codigo, a.nome
               FROM alunos a" . $where . "
              ORDER BY a.nome ASC
              LIMIT ? OFFSET ?"
        );
        $indice = 1;
        foreach ($params as $valor) {
            $stmtAlunos->bindValue($indice++, $valor);
        }
        $stmtAlunos->bindValue($indice++, LDOC_POR_PAGINA, PDO::PARAM_INT);
        $stmtAlunos->bindValue($indice, $offset, PDO::PARAM_INT);
        $stmtAlunos->execute();
        $alunos = $stmtAlunos->fetchAll(PDO::FETCH_ASSOC);

        $idsAlunos  = array_map('intval', array_column($alunos, 'id'));
        $documentos = [];

        // Documentos dos alunos da página, já filtrados e em ordem alfabética
        if ($idsAlunos) {
            $marcas   = implode(',', array_fill(0, count($idsAlunos), '?'));
            $stmtDocs = $pdo->prepare(
                "SELECT ud.id, ud.alunoId, ud.documentoId, ud.localizacaoId, ud.pasta, ud.dtaUpload, ud.nomeArquivo
                   FROM upload_documentos ud
                   LEFT JOIN tipo_documentos td ON td.id = ud.documentoId
                  WHERE ud.alunoId IN ($marcas)" . $fDoc . "
                  ORDER BY ud.alunoId ASC, td.descricao ASC, ud.nomeArquivo ASC, ud.id DESC"
            );
            $stmtDocs->execute(array_merge($idsAlunos, $pDoc));
            $linhasDocs = $stmtDocs->fetchAll(PDO::FETCH_ASSOC);

            $mapaDocumentos = ldocBuscarPorIds(
                $pdo,
                "SELECT id, descricao FROM tipo_documentos WHERE id IN ({IN})",
                array_column($linhasDocs, 'documentoId')
            );
            $mapaLocais = ldocBuscarPorIds(
                $pdo,
                "SELECT id, armario, gaveta FROM local_armazenamento WHERE id IN ({IN})",
                array_column($linhasDocs, 'localizacaoId')
            );

            foreach ($linhasDocs as $linha) {
                $doc = $mapaDocumentos[(int) $linha['documentoId']] ?? null;
                $loc = $mapaLocais[(int) $linha['localizacaoId']] ?? null;

                $documentos[(int) $linha['alunoId']][] = [
                    'id'          => (int) $linha['id'],
                    'documento'   => $doc ? (string) $doc['descricao'] : 'Documento não identificado',
                    'local'       => $loc ? trim((string) $loc['armario']) . ' · Gaveta ' . trim((string) $loc['gaveta']) : '-',
                    'pasta'       => (string) ($linha['pasta'] ?? ''),
                    'dataUpload'  => !empty($linha['dtaUpload']) ? date('d/m/Y H:i', strtotime($linha['dtaUpload'])) : '-',
                    'nomeArquivo' => (string) ($linha['nomeArquivo'] ?? '')
                ];
            }
        }

        $listaAlunos = [];
        foreach ($alunos as $aluno) {
            $idAluno       = (int) $aluno['id'];
            $docsAluno     = $documentos[$idAluno] ?? [];
            $listaAlunos[] = [
                'id'         => $idAluno,
                'codigo'     => (string) $aluno['codigo'],
                'nome'       => (string) $aluno['nome'],
                'total'      => count($docsAluno),
                'documentos' => $docsAluno
            ];
        }

        // Total de documentos (com os filtros) de todos os alunos encontrados
        $stmtResumo = $pdo->prepare(
            "SELECT COUNT(*) FROM upload_documentos ud
              WHERE ud.alunoId IN (SELECT a.id FROM alunos a" . $where . ")" . $fDoc
        );
        $stmtResumo->execute(array_merge($params, $pDoc));
        $totalDocumentos = (int) $stmtResumo->fetchColumn();

        return [
            'alunos'          => $listaAlunos,
            'totalAlunos'     => $totalAlunos,
            'totalDocumentos' => $totalDocumentos,
            'pagina'          => $pagina,
            'totalPaginas'    => $totalPaginas
        ];
    }
}

/* ==========================================================================
   Parâmetros da tela
   ========================================================================== */
$mostrarTodos = (($_GET['modo'] ?? '') === 'todos');
$q            = trim((string) ($_GET['q'] ?? ''));
$docId        = (int) ($_GET['documentoId'] ?? 0);
$locId        = (int) ($_GET['localizacaoId'] ?? 0);
$paginaSolicitada = max(1, (int) ($_GET['p'] ?? 1));

// A listagem só aparece quando o usuário pede "Mostrar todos" ou informa algum filtro
$temFiltro = ($q !== '' || $docId > 0 || $locId > 0);
$carregar  = ($mostrarTodos || $temFiltro);

$resultado    = null;
$erroListagem = '';

if ($carregar) {
    try {
        $resultado = ldocCarregarAlunos($pdo, $q, $docId, $locId, $paginaSolicitada);
    } catch (Throwable $erro) {
        $erroListagem = 'Não foi possível listar os documentos: ' . $erro->getMessage();
    }
}

/* Dados dos filtros (dropdowns) */
$listaDocumentos = $pdo->query("SELECT id, descricao FROM tipo_documentos ORDER BY descricao ASC")
                       ->fetchAll(PDO::FETCH_ASSOC);
$listaLocais     = $pdo->query("SELECT id, armario, gaveta FROM local_armazenamento ORDER BY armario ASC, gaveta ASC")
                       ->fetchAll(PDO::FETCH_ASSOC);

/* Parâmetros mantidos nos links de paginação */
$paramsBase = [];
if ($mostrarTodos) {
    $paramsBase['modo'] = 'todos';
}
if ($q !== '') {
    $paramsBase['q'] = $q;
}
if ($docId > 0) {
    $paramsBase['documentoId'] = $docId;
}
if ($locId > 0) {
    $paramsBase['localizacaoId'] = $locId;
}
?>

<link rel="stylesheet" href="<?= e(lstAsset('estilos/listar_documentos_armazenados.css')) ?>">

<!-- Caminho (Breadcrumb) -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">secretaria</span>
  <span class="sep">/</span>
  <span class="atual">listar_documentos_armazenados</span>
</nav>

<section class="card ldoc-principal">
  <div id="ldocArea">

    <div class="ldoc-cabecalho">
      <div class="card-title">Listar Documentos Armazenados</div>
      <div class="card-note">Pesquise por aluno, tipo de documento ou local, ou mostre todos os alunos</div>
    </div>

    <form id="ldocForm" class="ldoc-filtros" method="get" action="blank.php">
      <input type="hidden" name="pagina" value="secretaria/listar_documentos_armazenados">

      <label class="ldoc-campo ldoc-campo-busca">
        <span class="ldoc-rotulo">Aluno (código ou nome)</span>
        <span class="ldoc-busca">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="ldocCampoBusca" name="q" value="<?= e($q) ?>" autocomplete="off"
                 placeholder="Digite o código ou parte do nome...">
        </span>
      </label>

      <label class="ldoc-campo">
        <span class="ldoc-rotulo">Tipo de documento</span>
        <select name="documentoId" id="ldocSelectDocumento" class="ldoc-select">
          <option value="">Todos os tipos</option>
          <?php foreach ($listaDocumentos as $doc): ?>
            <option value="<?= (int) $doc['id'] ?>"<?= $docId === (int) $doc['id'] ? ' selected' : '' ?>>
              <?= e($doc['descricao']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="ldoc-campo">
        <span class="ldoc-rotulo">Local de armazenamento</span>
        <select name="localizacaoId" id="ldocSelectLocal" class="ldoc-select">
          <option value="">Todos os locais</option>
          <?php foreach ($listaLocais as $loc): ?>
            <option value="<?= (int) $loc['id'] ?>"<?= $locId === (int) $loc['id'] ? ' selected' : '' ?>>
              <?= e($loc['armario']) ?> · Gaveta <?= e($loc['gaveta']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <div class="ldoc-acoes-form">
        <button type="submit" class="ldoc-btn ldoc-btn-primario">
          <i class="ti ti-search" aria-hidden="true"></i>Pesquisar
        </button>
        <button type="submit" name="modo" value="todos" class="ldoc-btn ldoc-btn-secundario" id="ldocBtnTodos">
          <i class="ti ti-list" aria-hidden="true"></i>Mostrar todos
        </button>
        <button type="button" class="ldoc-btn ldoc-btn-ghost" id="ldocBtnLimpar">Limpar</button>
      </div>
    </form>

    <div id="ldocResultados">

      <?php if (!$carregar): ?>
        <div class="ldoc-estado">
          <i class="ti ti-filter" aria-hidden="true"></i>
          Informe um aluno, um tipo ou um local e clique em Pesquisar, ou clique em "Mostrar todos".
        </div>

      <?php elseif ($erroListagem !== ''): ?>
        <div class="ldoc-estado erro">
          <i class="ti ti-alert-circle" aria-hidden="true"></i>
          <?= e($erroListagem) ?>
        </div>

      <?php else: ?>
        <div class="ldoc-resumo">
          <strong><?= (int) $resultado['totalAlunos'] ?></strong>
          <?= $resultado['totalAlunos'] === 1 ? 'aluno' : 'alunos' ?>
          · <strong><?= (int) $resultado['totalDocumentos'] ?></strong>
          <?= $resultado['totalDocumentos'] === 1 ? 'documento' : 'documentos' ?>
        </div>

        <?php if (empty($resultado['alunos'])): ?>
          <div class="ldoc-estado">
            <i class="ti ti-folder-off" aria-hidden="true"></i>
            Nenhum aluno encontrado com os filtros informados.
          </div>
        <?php else: ?>
          <ul class="ldoc-lista">
            <?php foreach ($resultado['alunos'] as $aluno):
                $qtd = (int) $aluno['total'];
            ?>
              <li class="ldoc-aluno">
                <div class="ldoc-aluno-cab">
                  <span class="ldoc-codigo"><?= e($aluno['codigo']) ?></span>
                  <span class="ldoc-nome"><?= e($aluno['nome']) ?></span>
                  <span class="ldoc-qtd"><?= $qtd ?> <?= $qtd === 1 ? 'documento' : 'documentos' ?></span>
                </div>

                <ul class="ldoc-docs">
                  <?php foreach ($aluno['documentos'] as $doc): ?>
                    <li class="ldoc-doc">
                      <div class="ldoc-doc-info">
                        <strong><?= e($doc['documento']) ?></strong>
                        <span><?= e($doc['local']) ?> · Pasta: <?= e($doc['pasta'] !== '' ? $doc['pasta'] : '-') ?> · <?= e($doc['dataUpload']) ?></span>
                        <em><?= e($doc['nomeArquivo'] !== '' ? $doc['nomeArquivo'] : '-') ?></em>
                      </div>
                      <a class="ldoc-ver" href="<?= e(ldocUrlArquivo($doc['id'])) ?>" target="_blank" rel="noopener"
                         title="Visualizar documento" aria-label="Visualizar documento">
                        <i class="ti ti-eye" aria-hidden="true"></i>
                      </a>
                    </li>
                  <?php endforeach; ?>
                </ul>
              </li>
            <?php endforeach; ?>
          </ul>

          <?php
          $pagina      = (int) $resultado['pagina'];
          $totalPags   = (int) $resultado['totalPaginas'];
          $totalAlunos = (int) $resultado['totalAlunos'];
          $inicio      = ($pagina - 1) * LDOC_POR_PAGINA + 1;
          $fim         = min($pagina * LDOC_POR_PAGINA, $totalAlunos);
          $janelaIni   = max(1, $pagina - 2);
          $janelaFim   = min($totalPags, $pagina + 2);
          ?>
          <div class="ldoc-paginacao">
            <nav class="paginacao-alunos" aria-label="Paginação de alunos">
              <span>Mostrando <?= $inicio ?> a <?= $fim ?> de <?= $totalAlunos ?> alunos
                · Página <strong><?= $pagina ?></strong> de <strong><?= $totalPags ?></strong></span>

              <?php if ($totalPags > 1): ?>
                <ul>
                  <li class="<?= $pagina <= 1 ? 'disabled' : '' ?>">
                    <?php if ($pagina <= 1): ?>
                      <span><i class="ti ti-chevrons-left" aria-hidden="true"></i></span>
                    <?php else: ?>
                      <a href="<?= e(ldocUrl($paramsBase + ['p' => 1])) ?>" data-ldoc-link title="Primeira página"><i class="ti ti-chevrons-left" aria-hidden="true"></i></a>
                    <?php endif; ?>
                  </li>
                  <li class="<?= $pagina <= 1 ? 'disabled' : '' ?>">
                    <?php if ($pagina <= 1): ?>
                      <span><i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior</span>
                    <?php else: ?>
                      <a href="<?= e(ldocUrl($paramsBase + ['p' => $pagina - 1])) ?>" data-ldoc-link title="Página anterior"><i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior</a>
                    <?php endif; ?>
                  </li>

                  <?php for ($i = $janelaIni; $i <= $janelaFim; $i++): ?>
                    <li class="<?= $i === $pagina ? 'active' : '' ?>">
                      <?php if ($i === $pagina): ?>
                        <span><?= $i ?></span>
                      <?php else: ?>
                        <a href="<?= e(ldocUrl($paramsBase + ['p' => $i])) ?>" data-ldoc-link><?= $i ?></a>
                      <?php endif; ?>
                    </li>
                  <?php endfor; ?>

                  <li class="<?= $pagina >= $totalPags ? 'disabled' : '' ?>">
                    <?php if ($pagina >= $totalPags): ?>
                      <span>Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i></span>
                    <?php else: ?>
                      <a href="<?= e(ldocUrl($paramsBase + ['p' => $pagina + 1])) ?>" data-ldoc-link title="Próxima página">Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                    <?php endif; ?>
                  </li>
                  <li class="<?= $pagina >= $totalPags ? 'disabled' : '' ?>">
                    <?php if ($pagina >= $totalPags): ?>
                      <span><i class="ti ti-chevrons-right" aria-hidden="true"></i></span>
                    <?php else: ?>
                      <a href="<?= e(ldocUrl($paramsBase + ['p' => $totalPags])) ?>" data-ldoc-link title="Última página"><i class="ti ti-chevrons-right" aria-hidden="true"></i></a>
                    <?php endif; ?>
                  </li>
                </ul>
              <?php endif; ?>
            </nav>
          </div>
        <?php endif; ?>
      <?php endif; ?>

    </div>
  </div>
                    </section>

<script src="<?= e(lstAsset('scripts/listar_documentos_armazenados.js')) ?>"></script>