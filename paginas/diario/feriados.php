<?php
/**
 * PRISMA - Gerenciamento de Feriados
 * Caminho: /prisma/paginas/diario/feriados.php (blank.php?pagina=diario/feriados)
 * Estilos: /prisma/estilos/feriados.css
 * Scripts: /prisma/scripts/feriados.js
 * Tabela: feriados (id, dia, mes, ano, descricao, tipo)
 *   - ano em branco (NULL) = feriado que se repete todos os anos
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

if (!function_exists('assetFeriados')) {
    function assetFeriados(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

/* Tipos de feriado aceitos (dropdown e validação) */
if (!defined('FER_TIPOS')) {
    define('FER_TIPOS', ['Municipal', 'Estadual', 'Nacional', 'Recesso Escolar']);
}

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_feriado'])) {
    $acao = trim((string) ($_POST['acao_feriado'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Feriado inválido para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM feriados WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Feriado não encontrado.');
            }

            $_SESSION['flash_feriados'] = [
                'tipo'   => 'toast',
                'titulo' => 'Excluído!',
                'texto'  => 'Feriado excluído com sucesso!'
            ];
        } else {
            $dia       = (int) ($_POST['dia'] ?? 0);
            $mes       = (int) ($_POST['mes'] ?? 0);
            $anoRaw    = trim((string) ($_POST['ano'] ?? ''));
            $ano       = $anoRaw === '' ? null : (int) $anoRaw;
            $descricao = trim((string) ($_POST['descricao'] ?? ''));
            $tipo      = trim((string) ($_POST['tipo'] ?? ''));

            if ($dia < 1 || $dia > 31 || $mes < 1 || $mes > 12) {
                throw new RuntimeException('Informe um dia (1 a 31) e um mês (1 a 12) válidos.');
            }
            if ($ano !== null && ($ano < 1900 || $ano > 2100)) {
                throw new RuntimeException('O ano deve estar entre 1900 e 2100, ou ficar em branco para repetir todos os anos.');
            }
            if (!checkdate($mes, $dia, $ano ?? 2000)) {
                throw new RuntimeException('A data informada não existe no calendário.');
            }
            if ($descricao === '' || mb_strlen($descricao, 'UTF-8') > 150) {
                throw new RuntimeException('Informe a descrição do feriado (até 150 caracteres).');
            }
            if (!in_array($tipo, FER_TIPOS, true)) {
                throw new RuntimeException('Selecione um tipo de feriado válido.');
            }

            $pdo->beginTransaction();

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM feriados WHERE id = :id LIMIT 1");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Feriado não encontrado.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE feriados
                        SET dia = :dia, mes = :mes, ano = :ano, descricao = :descricao, tipo = :tipo
                      WHERE id = :id"
                );
                $stmt->execute([
                    ':dia'       => $dia,
                    ':mes'       => $mes,
                    ':ano'       => $ano,
                    ':descricao' => $descricao,
                    ':tipo'      => $tipo,
                    ':id'        => $id
                ]);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Feriado alterado com sucesso!';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO feriados (dia, mes, ano, descricao, tipo)
                     VALUES (:dia, :mes, :ano, :descricao, :tipo)"
                );
                $stmt->execute([
                    ':dia'       => $dia,
                    ':mes'       => $mes,
                    ':ano'       => $ano,
                    ':descricao' => $descricao,
                    ':tipo'      => $tipo
                ]);
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Feriado inserido com sucesso!';
            }

            $pdo->commit();

            $_SESSION['flash_feriados'] = [
                'tipo'   => 'toast',
                'titulo' => $tituloMsg,
                'texto'  => $textoMsg
            ];
        }
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash_feriados'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $erro->getMessage()
        ];
    }

    // Mantém busca, tipo e página atual ao recarregar via PRG (Post/Redirect/Get)
    $queryRedirect = ['pagina' => 'diario/feriados'];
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
   CONSULTA, FILTROS E PAGINAÇÃO (4 CARDS POR LINHA, 2 LINHAS = 8 CARDS POR PÁGINA)
   Busca: parte da descrição. Filtro de tipo: dropdown (igualdade).
   ========================================================================== */
$por_pagina   = 8;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));
$tipoFiltro   = trim((string) ($_GET['tipo'] ?? ''));
if ($tipoFiltro !== '' && !in_array($tipoFiltro, FER_TIPOS, true)) {
    $tipoFiltro = '';
}

$whereClauses = [];
$params       = [];

if ($busca !== '') {
    $whereClauses[] = "descricao LIKE :busca";
    $params[':busca'] = '%' . addcslashes($busca, '%_\\') . '%';
}

if ($tipoFiltro !== '') {
    $whereClauses[] = "tipo = :tipo";
    $params[':tipo'] = $tipoFiltro;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM feriados" . $whereSql);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtFer = $pdo->prepare(
    "SELECT id, dia, mes, ano, descricao, tipo
       FROM feriados" . $whereSql . "
      ORDER BY mes ASC, dia ASC, descricao ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    $stmtFer->bindValue($chave, $valor);
}
$stmtFer->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtFer->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtFer->execute();
$listaFeriados = $stmtFer->fetchAll(PDO::FETCH_ASSOC);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

/* Monta o link de paginação mantendo busca e tipo */
$linkPagina = function (int $p) use ($busca, $tipoFiltro): string {
    $query = ['pagina' => 'diario/feriados', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    if ($tipoFiltro !== '') {
        $query['tipo'] = $tipoFiltro;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/* Renderiza apenas a grade e a paginação para atualização AJAX sem piscar */
$renderizarGradeFeriados = function () use (
    $listaFeriados,
    $busca,
    $tipoFiltro,
    $total_registros,
    $inicioItem,
    $fimItem,$pagina_atual,
    $total_paginas,$linkPagina,
    $janelaInicio,$janelaFim
): void {
    if (empty($listaFeriados)): ?>
      <div class="alunos-vazio">
        <?= ($busca !== '' ||$tipoFiltro !== '')
            ? 'Nenhum feriado encontrado para o filtro informado.'
            : 'Nenhum feriado cadastrado.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid fer-grid" id="gridFeriados">
        <?php foreach ($listaFeriados as $fer):$idFer     = (int) $fer['id'];$diaFer    = (int) $fer['dia'];$mesFer    = (int) $fer['mes'];$anoFer    = $fer['ano'] !== null ? (int) $fer['ano'] : null;
            $descFer   = (string) $fer['descricao'];$tipoFer   = (string) $fer['tipo'];$dataTexto = str_pad((string) $diaFer, 2, '0', STR_PAD_LEFT) . '/' . str_pad((string) $mesFer, 2, '0', STR_PAD_LEFT)
                       . ($anoFer !== null ? '/' . $anoFer : ' (todo ano)');
        ?>
          <article class="aluno-card fer-card">
            <div class="fer-card-topo">
              <span class="fer-id-badge">Registro: <?= $idFer ?></span>
              <span class="fer-tag">
                <i class="ti ti-calendar-event" aria-hidden="true"></i>
                Feriado
              </span>
            </div>

            <div class="fer-corpo">
              <p class="fer-descricao"><strong><?= e($descFer) ?></strong></p>
              <p class="fer-detalhes">Data: <?= e($dataTexto) ?></p>
              <p class="fer-detalhes">Tipo: <?= e($tipoFer) ?></p>
            </div>

            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações do feriado">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idFer ?>"
                      data-dia="<?= $diaFer ?>"
                      data-mes="<?= $mesFer ?>"
                      data-ano="<?= $anoFer !== null ? $anoFer : '' ?>"
                      data-descricao="<?= e($descFer) ?>"
                      data-tipo="<?= e($tipoFer) ?>"
                      title="Alterar feriado" aria-label="Alterar feriado">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idFer ?>"
                      data-descricao="<?= e($descFer) ?>"
                      title="Excluir feriado" aria-label="Excluir feriado">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de feriados">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> feriados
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
    if (ob_get_level() > 0) {
        ob_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    ob_start();
    $renderizarGradeFeriados();$htmlGrade = (string) ob_get_clean();

    echo json_encode([
        'sucesso'         => true,
        'html'            => $htmlGrade,
        'total_registros' => $total_registros,
        'pagina_atual'    => $pagina_atual,
        'total_paginas'   => $total_paginas,
    ], JSON_UNESCAPED_UNICODE);
    return;
}

$flash =$_SESSION['flash_feriados'] ?? null;
unset($_SESSION['flash_feriados']);
?>

<link rel="stylesheet" href="<?= e(assetFeriados('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetFeriados('estilos/feriados.css')) ?>">

<?php if ($flash): ?>
<div id="flashFeriadoData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">feriados</span>
</nav>

<section class="card alunos-card">
  <div class="fer-toolbar">
    <div class="fer-toolbar-titulo">
      <div class="card-title">Feriados</div>
      <div class="card-note">Cadastro de feriados e dias sem aula do calendário escolar</div>
    </div>

    <div class="fer-toolbar-controles">
      <form method="get" action="blank.php" class="fer-busca-form" id="formFiltroFeriados" role="search">
        <input type="hidden" name="pagina" value="diario/feriados">

        <label class="fer-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaFeriado" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar pela descrição..." aria-label="Buscar feriado pela descrição">
        </label>

        <label class="fer-select-campo">
          <i class="ti ti-category" aria-hidden="true"></i>
          <select name="tipo" id="selectTipoFeriado" aria-label="Filtrar feriados por tipo">
            <option value="">Todos os tipos</option>
            <?php foreach (FER_TIPOS as $tipoOpcao): ?>
              <option value="<?= e($tipoOpcao) ?>" <?= $tipoOpcao ===$tipoFiltro ? 'selected' : '' ?>>
                <?= e($tipoOpcao) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <?php if ($busca !== '' ||$tipoFiltro !== ''): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/feriados">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovoFeriado">
        <i class="ti ti-plus" aria-hidden="true"></i>Novo feriado
      </button>
    </div>
  </div>

  <div id="areaResultadosFeriados">
    <?php $renderizarGradeFeriados(); ?>
  </div>
</section>

<form method="post" id="formExcluirFeriado" hidden>
  <input type="hidden" name="acao_feriado" value="excluir">
  <input type="hidden" name="id" id="campoExcluirFeriadoId" value="0">
</form>

<div class="aluno-overlay" id="modalFeriado" role="dialog" aria-modal="true" aria-labelledby="modalFeriadoTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formFeriado" novalidate>
      <input type="hidden" name="acao_feriado" id="campoAcaoFeriado" value="inserir">
      <input type="hidden" name="id" id="campoIdFeriado" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-calendar-event" aria-hidden="true"></i>
          <span id="modalFeriadoTitulo">Novo feriado</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="fer-linha-data">
          <div class="aluno-campo">
            <label for="campoDiaFeriado">Dia *</label>
            <input type="number" class="aluno-input" id="campoDiaFeriado" name="dia"
                   min="1" max="31" placeholder="Ex: 25">
          </div>

          <div class="aluno-campo">
            <label for="campoMesFeriado">Mês *</label>
            <input type="number" class="aluno-input" id="campoMesFeriado" name="mes"
                   min="1" max="12" placeholder="Ex: 12">
          </div>

          <div class="aluno-campo">
            <label for="campoAnoFeriado">Ano</label>
            <input type="number" class="aluno-input" id="campoAnoFeriado" name="ano"
                   min="1900" max="2100" placeholder="Ex: 2026">
          </div>
        </div>

        <div class="aluno-campo">
          <label for="campoDescricaoFeriado">Descrição *</label>
          <input type="text" class="aluno-input" id="campoDescricaoFeriado" name="descricao"
                 maxlength="150" placeholder="Ex: Natal">
        </div>

        <div class="aluno-campo">
          <label for="selectTipoFormFeriado">Tipo *</label>
          <select class="aluno-input" id="selectTipoFormFeriado" name="tipo">
            <option value="">Selecione...</option>
            <?php foreach (FER_TIPOS as $tipoOpcao): ?>
              <option value="<?= e($tipoOpcao) ?>"><?= e($tipoOpcao) ?></option>
            <?php endforeach; ?>
          </select>
          <span class="fer-ajuda">Deixe o ano em branco para um feriado que se repete todos os anos. O ID é gerado automaticamente.</span>
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarFeriado">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetFeriados('scripts/feriados.js')) ?>"></script>