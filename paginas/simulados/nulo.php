<?php
/**
 * PRISMA - Preencher Campos Vazios (Simulados)
 * Caminho: /prisma/paginas/simulados/nulo.php (blank.php?pagina=simulados/nulo)
 * Estilos: /prisma/estilos/nulo.css
 * Scripts: /prisma/scripts/nulo.js
 * Tabelas: respostas (RA, prova, Q1..Q100), periodos, celulas, series, concursos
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

if (!function_exists('assetNulo')) {
    function assetNulo(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

/* Condições SQL para as colunas Q1 até Q100 */
$condicoes = [];
$atribuicoes = [];
for ($i = 1; $i <= 100; $i++) {
    $vazio = "(`Q{$i}` IS NULL OR TRIM(`Q{$i}`) = '')";
    $condicoes[]   = $vazio;
    $atribuicoes[] = "`Q{$i}` = IF({$vazio}, 0, `Q{$i}`)";
}
$temVazio = '(' . implode(' OR ', $condicoes) . ')';

/* ==========================================================================
   PREENCHIMENTO (POST): a prova inteira ou somente um RA
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_nulo'])) {
    $provaPost = (int) ($_POST['prova_id'] ?? 0);
    $raPost    = trim((string) ($_POST['ra'] ?? ''));
    $seriePost = max(0, (int) ($_POST['serie_id'] ?? 0));

    try {
        if ($provaPost <= 0) {
            throw new RuntimeException('Selecione a prova correspondente.');
        }
        if ($_POST['acao_nulo'] === 'aluno' && $raPost === '') {
            throw new RuntimeException('RA não informado.');
        }

        $sql = "UPDATE respostas SET " . implode(', ', $atribuicoes)
             . " WHERE prova = :prova AND " . $temVazio;
        $dados = [':prova' => $provaPost];
        if ($seriePost > 0) {
            $sql .= " AND serie = :serie";
            $dados[':serie'] = $seriePost;
        }
        if ($_POST['acao_nulo'] === 'aluno') {
            $sql .= " AND RA = :ra";
            $dados[':ra'] = $raPost;
        }

        $stmtUp = $pdo->prepare($sql);
        $stmtUp->execute($dados);
        $total = $stmtUp->rowCount();

        $_SESSION['flash_nulo'] = $total > 0
            ? ['tipo' => 'toast', 'titulo' => 'Sucesso!', 'texto' => "Atualização concluída. Registros processados: {$total}."]
            : ['tipo' => 'aviso', 'titulo' => 'Atenção!', 'texto' => 'Nenhum campo em branco ou nulo foi encontrado.'];
    } catch (Throwable $erro) {
        $_SESSION['flash_nulo'] = ['tipo' => 'erro', 'titulo' => 'Erro!', 'texto' => $erro->getMessage()];
    }

    // Mantém filtros e página ao recarregar (Post/Redirect/Get)
    $queryRedirect = ['pagina' => 'simulados/nulo'];
    foreach (['periodo', 'celula', 'serie', 'prova', 'busca', 'p'] as $chave) {
        if (!empty($_GET[$chave])) {
            $queryRedirect[$chave] = (string) $_GET[$chave];
        }
    }
    echo '<script>window.location.replace(' . json_encode('blank.php?' . http_build_query($queryRedirect)) . ');</script>';
    return;
}

/* ==========================================================================
   FILTROS EM CASCATA
   ========================================================================== */
$periodo = max(0, (int) ($_GET['periodo'] ?? 0));
$celula  = max(0, (int) ($_GET['celula'] ?? 0));
$serie   = max(0, (int) ($_GET['serie'] ?? 0));
$prova   = max(0, (int) ($_GET['prova'] ?? 0));
$busca   = trim((string) ($_GET['busca'] ?? ''));
$ajax    = (string) ($_GET['ajax'] ?? '');

$buscarCelulas = function () use ($pdo, $periodo): array {
    if ($periodo <= 0) return [];
    $st = $pdo->prepare(
        "SELECT DISTINCT c.id, c.descricao FROM celulas c
          INNER JOIN concursos co ON co.celula = c.id
          WHERE co.periodo = :periodo ORDER BY c.descricao ASC"
    );
    $st->execute([':periodo' => $periodo]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
};

$buscarSeries = function () use ($pdo, $celula): array {
    if ($celula <= 0) return [];
    $st = $pdo->prepare(
        "SELECT id, descricao FROM series
          WHERE celula = :celula ORDER BY descricao ASC"
    );
    $st->execute([':celula' => $celula]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
};

$buscarProvas = function () use ($pdo, $periodo, $celula): array {
    if ($periodo <= 0 || $celula <= 0) return [];
    $st = $pdo->prepare(
        "SELECT id, descricao FROM concursos
          WHERE periodo = :periodo AND celula = :celula ORDER BY descricao ASC"
    );
    $st->execute([':periodo' => $periodo, ':celula' => $celula]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
};

if ($ajax === 'celulas' || $ajax === 'series' || $ajax === 'provas') {
    if (ob_get_level() > 0) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    try {
        $opcoesAjax = $ajax === 'celulas'
            ? $buscarCelulas()
            : ($ajax === 'series' ? $buscarSeries() : $buscarProvas());
        echo json_encode($opcoesAjax, JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['erro' => 'Erro ao carregar opções.'], JSON_UNESCAPED_UNICODE);
    }
    return;
}

/* ==========================================================================
   CONSULTA E PAGINAÇÃO (8 CARDS POR PÁGINA)
   ========================================================================== */
$por_pagina      = 8;
$pagina_atual    = max(1, (int) ($_GET['p'] ?? 1));
$total_registros = 0;
$total_prova     = 0;
$total_paginas   = 1;
$offset          = 0;
$lista           = [];

if ($prova > 0) {
    $where  = " WHERE prova = :prova AND " . $temVazio;
    $params = [':prova' => $prova];
    if ($serie > 0) {
        $where .= " AND serie = :serie";
        $params[':serie'] = $serie;
    }

    $st = $pdo->prepare("SELECT COUNT(*) FROM respostas" . $where);
    $st->execute($params);
    $total_prova = (int) $st->fetchColumn();

    if ($busca !== '') {
        $where .= " AND RA LIKE :ra";
        $params[':ra'] = '%' . addcslashes($busca, '%_\\') . '%';
    }

    $st = $pdo->prepare("SELECT COUNT(*) FROM respostas" . $where);
    $st->execute($params);
    $total_registros = (int) $st->fetchColumn();

    $total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
    $pagina_atual  = min($pagina_atual, $total_paginas);
    $offset        = ($pagina_atual - 1) * $por_pagina;

    $st = $pdo->prepare("SELECT * FROM respostas" . $where . " ORDER BY RA ASC LIMIT :limit OFFSET :offset");
    foreach ($params as $chave => $valor) {
        $st->bindValue($chave, $valor);
    }
    $st->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
    $st->bindValue(':offset', $offset, PDO::PARAM_INT);
    $st->execute();
    $lista = $st->fetchAll(PDO::FETCH_ASSOC);
}

$linkPagina = function (int $p) use ($periodo, $celula, $serie, $prova, $busca): string {
    return 'blank.php?' . http_build_query(array_filter([
        'pagina' => 'simulados/nulo', 'periodo' => $periodo, 'celula' => $celula, 'serie' => $serie,
        'prova' => $prova, 'busca' => $busca, 'p' => $p,
    ], function ($v) { return $v !== '' && $v !== 0; }));
};

$renderizarGrade = function () use (
    $lista, $prova, $busca, $total_registros, $total_prova,
    $offset, $por_pagina, $pagina_atual, $total_paginas, $linkPagina
): void { ?>
    <div id="nuloResumo" data-total="<?= $total_prova ?>" hidden></div>

    <?php if (empty($lista)): ?>
      <div class="alunos-vazio">
        <?php if ($prova <= 0): ?>
          Selecione o período, a célula e a prova para listar os registros com campos vazios.
        <?php elseif ($busca !== ''): ?>
          Nenhum registro pendente encontrado para o RA informado.
        <?php else: ?>
          Nenhum campo em branco ou nulo nesta prova.
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid nulo-grid">
        <?php foreach ($lista as $linha):
            $ra = (string) $linha['RA'];
            $vazias = [];
            for ($i = 1; $i <= 100; $i++) {
                if (trim((string) ($linha["Q{$i}"] ?? '')) === '') {
                    $vazias[] = $i;
                }
            }
        ?>
          <article class="aluno-card nulo-card">
            <div class="nulo-card-topo">
              <span class="nulo-id-badge">Prova: <?= $prova ?></span>
              <span class="nulo-tag"><i class="ti ti-file-text" aria-hidden="true"></i>Respostas</span>
            </div>
            <div class="nulo-corpo">
              <p class="nulo-nome"><strong>RA <?= e($ra) ?></strong></p>
              <p class="nulo-detalhes">Questões vazias: <?= count($vazias) ?></p>
            </div>
            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações do registro">
              <button type="button" class="aluno-acao-btn" data-acao="ver"
                      data-ra="<?= e($ra) ?>" data-vazias="<?= implode(',', $vazias) ?>"
                      title="Ver questões vazias" aria-label="Ver questões vazias">
                <i class="ti ti-eye" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn" data-acao="preencher" data-ra="<?= e($ra) ?>"
                      title="Preencher este registro" aria-label="Preencher este registro">
                <i class="ti ti-bolt" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de registros">
        <span>
          Mostrando <?= $offset + 1 ?> a <?= min($offset + $por_pagina, $total_registros) ?> de <?= $total_registros ?> registros
          · Página <strong><?= $pagina_atual ?></strong> de <strong><?= $total_paginas ?></strong>
        </span>
        <?php if ($total_paginas > 1):
            $anterior = max(1, $pagina_atual - 1);
            $proxima  = min($total_paginas, $pagina_atual + 1);
            $primeiraOff = $pagina_atual <= 1 ? 'disabled' : '';
            $ultimaOff   = $pagina_atual >= $total_paginas ? 'disabled' : '';
        ?>
          <ul>
            <li class="<?= $primeiraOff ?>"><a href="<?= e($linkPagina(1)) ?>" title="Primeira página"><i class="ti ti-chevrons-left" aria-hidden="true"></i></a></li>
            <li class="<?= $primeiraOff ?>"><a href="<?= e($linkPagina($anterior)) ?>" title="Página anterior"><i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior</a></li>
            <?php for ($i = max(1, $pagina_atual - 2); $i <= min($total_paginas, $pagina_atual + 2); $i++): ?>
              <li class="<?= $i === $pagina_atual ? 'active' : '' ?>"><a href="<?= e($linkPagina($i)) ?>"><?= $i ?></a></li>
            <?php endfor; ?>
            <li class="<?= $ultimaOff ?>"><a href="<?= e($linkPagina($proxima)) ?>" title="Próxima página">Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i></a></li>
            <li class="<?= $ultimaOff ?>"><a href="<?= e($linkPagina($total_paginas)) ?>" title="Última página"><i class="ti ti-chevrons-right" aria-hidden="true"></i></a></li>
          </ul>
        <?php endif; ?>
      </nav>
    <?php endif;
};

if ($ajax === '1') {
    if (ob_get_level() > 0) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    try {
        ob_start();
        $renderizarGrade();
        echo json_encode(['sucesso' => true, 'html' => (string) ob_get_clean()], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        if (ob_get_level() > 0) ob_end_clean();
        http_response_code(500);
        echo json_encode(['sucesso' => false, 'erro' => 'Erro ao carregar resultados.'], JSON_UNESCAPED_UNICODE);
    }
    return;
}

$listaPeriodos = $pdo->query("SELECT id, descricao FROM periodos ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);

$filtros = [
    ['selectPeriodo', 'periodo', 'ti-calendar', 'Selecione o período', $listaPeriodos, $periodo],
    ['selectCelula', 'celula', 'ti-stack-2', 'Selecione a célula', $buscarCelulas(), $celula],
    ['selectSerie', 'serie', 'ti-school', 'Todas as séries', $buscarSeries(), $serie],
    ['selectProva', 'prova', 'ti-file-text', 'Selecione a prova', $buscarProvas(), $prova],
];

$flash = $_SESSION['flash_nulo'] ?? null;
unset($_SESSION['flash_nulo']);
?>

<link rel="stylesheet" href="<?= e(assetNulo('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetNulo('estilos/nulo.css')) ?>">

<?php if ($flash): ?>
<div id="flashNuloData" hidden
     data-tipo="<?= e($flash['tipo']) ?>"
     data-titulo="<?= e($flash['titulo']) ?>"
     data-texto="<?= e($flash['texto']) ?>"></div>
<?php endif; ?>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">nulo</span>
</nav>

<section class="card alunos-card">
  <div class="nulo-toolbar">
    <div class="nulo-toolbar-titulo">
      <div class="card-title">Preencher Campos Vazios</div>
      <div class="card-note">Substitui respostas nulas ou vazias (Q1 a Q100) por 0</div>
    </div>

    <div class="nulo-toolbar-controles">
      <form method="get" action="blank.php" class="nulo-busca-form" id="formFiltroNulo" role="search">
        <input type="hidden" name="pagina" value="simulados/nulo">

        <?php foreach ($filtros as [$idSelect, $nomeSelect, $icone, $rotulo, $opcoes, $atual]): ?>
          <label class="nulo-select-campo">
            <i class="ti <?= $icone ?>" aria-hidden="true"></i>
            <select name="<?= $nomeSelect ?>" id="<?= $idSelect ?>" aria-label="<?= $rotulo ?>"
                    data-rotulo="<?= $rotulo ?>" <?= empty($opcoes) ? 'disabled' : '' ?>>
              <option value=""><?= $rotulo ?></option>
              <?php foreach ($opcoes as $op): ?>
                <option value="<?= (int) $op['id'] ?>" <?= (int) $op['id'] === $atual ? 'selected' : '' ?>><?= e($op['descricao']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php endforeach; ?>

        <label class="nulo-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaNulo" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar por RA..." aria-label="Buscar por RA">
        </label>

        <a class="btn-ghost alunos-limpar" href="blank.php?pagina=simulados/nulo">Limpar</a>
      </form>

      <button type="button" class="btn-primary" id="btnPreencherTodos">
        <i class="ti ti-bolt" aria-hidden="true"></i>Preencher vazios
      </button>
    </div>
  </div>

  <div id="areaResultadosNulo">
    <?php $renderizarGrade(); ?>
  </div>
</section>

<form method="post" id="formPreencherNulo" hidden>
  <input type="hidden" name="acao_nulo" id="campoAcaoNulo" value="">
  <input type="hidden" name="prova_id" id="campoProvaNulo" value="">
  <input type="hidden" name="ra" id="campoRaNulo" value="">
  <input type="hidden" name="serie_id" id="campoSerieNulo" value="">
</form>

<div class="aluno-overlay" id="modalNulo" role="dialog" aria-modal="true" aria-labelledby="modalNuloTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <div class="aluno-head">
      <h3><i class="ti ti-file-text" aria-hidden="true"></i><span id="modalNuloTitulo">Questões vazias</span></h3>
      <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
        <i class="ti ti-x" aria-hidden="true"></i>
      </button>
    </div>
    <div class="aluno-body">
      <div class="nulo-vazias" id="listaVazias"></div>
    </div>
    <div class="aluno-foot">
      <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
      <button type="button" class="btn-primary" id="btnPreencherAluno">
        <i class="ti ti-bolt" aria-hidden="true"></i>Preencher com 0
      </button>
    </div>
  </div>
</div>

<script src="<?= e(assetNulo('scripts/nulo.js')) ?>"></script>