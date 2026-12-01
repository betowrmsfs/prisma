<?php
/**
 * PRISMA - Gerenciamento de Carga Horária
 * Caminho: /prisma/paginas/diario/carga_horaria.php (blank.php?pagina=diario/carga_horaria)
 * Estilos: /prisma/estilos/carga_horaria.css
 * Scripts: /prisma/scripts/carga_horaria.js
 * Tabela: carga_horaria (id, periodo -> periodos.id, disciplina -> disciplinas.id, serie -> series.id, ano, horas)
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

if (!function_exists('assetCargaHoraria')) {
    function assetCargaHoraria(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('formatarHorasCargaHoraria')) {
    function formatarHorasCargaHoraria($valor): string {
        $num = (float) $valor;
        if (fmod($num, 1.0) === 0.0) {
            return (string) (int) $num . 'h';
        }
        return rtrim(rtrim(number_format($num, 2, ',', '.'), '0'), ',') . 'h';
    }
}

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_carga_horaria'])) {
    $acao = trim((string) ($_POST['acao_carga_horaria'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Carga horária inválida para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM carga_horaria WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Registro de carga horária não encontrado.');
            }

            $_SESSION['flash_carga_horaria'] = [
                'tipo'   => 'excluido',
                'titulo' => 'Excluído!',
                'texto'  => 'Carga horária excluída com sucesso!'
            ];
        } else {
            $periodoId    = (int) ($_POST['periodo'] ?? 0);
            $disciplinaId = (int) ($_POST['disciplina'] ?? 0);
            $serieId      = (int) ($_POST['serie'] ?? 0);
            $ano          = (int) ($_POST['ano'] ?? 0);
            $horasRaw     = str_replace(',', '.', trim((string) ($_POST['horas'] ?? '')));

            if ($periodoId <= 0) {
                throw new RuntimeException('Selecione um período válido.');
            }

            if ($disciplinaId <= 0) {
                throw new RuntimeException('Selecione uma disciplina válida.');
            }

            if ($serieId <= 0) {
                throw new RuntimeException('Selecione uma série válida.');
            }

            if ($ano < 1900 || $ano > 2999) {
                throw new RuntimeException('Informe um ano letivo válido.');
            }

            if ($horasRaw === '' || !is_numeric($horasRaw) || (float) $horasRaw <= 0 || (float) $horasRaw > 9999.99) {
                throw new RuntimeException('Informe uma carga horária válida maior que zero.');
            }
            $horas = round((float) $horasRaw, 2);

            $checkPeriodo = $pdo->prepare("SELECT id FROM periodos WHERE id = :id LIMIT 1");
            $checkPeriodo->execute([':id' => $periodoId]);
            if (!$checkPeriodo->fetchColumn()) {
                throw new RuntimeException('O período selecionado não existe.');
            }

            $checkDisciplina = $pdo->prepare("SELECT id FROM disciplinas WHERE id = :id LIMIT 1");
            $checkDisciplina->execute([':id' => $disciplinaId]);
            if (!$checkDisciplina->fetchColumn()) {
                throw new RuntimeException('A disciplina selecionada não existe.');
            }

            $checkSerie = $pdo->prepare("SELECT id FROM series WHERE id = :id LIMIT 1");
            $checkSerie->execute([':id' => $serieId]);
            if (!$checkSerie->fetchColumn()) {
                throw new RuntimeException('A série selecionada não existe.');
            }

            $pdo->beginTransaction();

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM carga_horaria WHERE id = :id LIMIT 1");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Registro de carga horária não encontrado.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE carga_horaria
                        SET periodo = :periodo,
                            disciplina = :disciplina,
                            serie = :serie,
                            ano = :ano,
                            horas = :horas
                      WHERE id = :id"
                );
                $stmt->execute([
                    ':periodo'    => $periodoId,
                    ':disciplina' => $disciplinaId,
                    ':serie'      => $serieId,
                    ':ano'        => $ano,
                    ':horas'      => $horas,
                    ':id'         => $id
                ]);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Carga horária alterada com sucesso!';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO carga_horaria (periodo, disciplina, serie, ano, horas)
                     VALUES (:periodo, :disciplina, :serie, :ano, :horas)"
                );
                $stmt->execute([
                    ':periodo'    => $periodoId,
                    ':disciplina' => $disciplinaId,
                    ':serie'      => $serieId,
                    ':ano'        => $ano,
                    ':horas'      => $horas
                ]);
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Carga horária inserida com sucesso!';
            }

            $pdo->commit();

            $_SESSION['flash_carga_horaria'] = [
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
                $mensagemErro = 'Não é possível excluir esta carga horária pois ela está vinculada a outros registros.';
            } elseif ($erro->getCode() === '23000' && strpos($mensagemErro, '1452') !== false) {
                $mensagemErro = 'O período, disciplina ou série informado não é válido ou não existe.';
            } elseif (strpos($mensagemErro, '1062') !== false) {
                $mensagemErro = 'Já existe uma carga horária cadastrada para este período, disciplina, série e ano.';
            }
        }
        $_SESSION['flash_carga_horaria'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $mensagemErro
        ];
    }

    // Mantém busca, período, ano e página atual ao recarregar via PRG (Post/Redirect/Get)
    $queryRedirect = ['pagina' => 'diario/carga_horaria'];
    if (!empty($_GET['busca'])) {
        $queryRedirect['busca'] = trim((string) $_GET['busca']);
    }
    if (!empty($_GET['periodo']) && (int) $_GET['periodo'] > 0) {
        $queryRedirect['periodo'] = (int) $_GET['periodo'];
    }
    if (!empty($_GET['ano']) && (int) $_GET['ano'] > 0) {
        $queryRedirect['ano'] = (int) $_GET['ano'];
    }
    if (!empty($_GET['p']) && (int) $_GET['p'] > 1) {
        $queryRedirect['p'] = (int) $_GET['p'];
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
   CONSULTA, FILTROS E PAGINAÇÃO (4 CARDS POR LINHA, 2 LINHAS = 8 CARDS POR PÁGINA)
   Busca: disciplina (nome/código), série ou período (ou ID exato se numérico).
   Filtros dropdown: período e ano (igualdade).
   ========================================================================== */
$por_pagina    = 8;
$pagina_atual  = max(1, (int) ($_GET['p'] ?? 1));
$busca         = trim((string) ($_GET['busca'] ?? ''));
$periodoFiltro = (int) ($_GET['periodo'] ?? 0);
$anoFiltro     = (int) ($_GET['ano'] ?? 0);

$whereClauses = [];
$params       = [];

if ($busca !== '') {
    $likeTerm = '%' . addcslashes($busca, '%_\\') . '%';
    if (ctype_digit($busca)) {
        $whereClauses[] = "(ch.id = :busca_id OR d.nome LIKE :busca_disc_nome OR d.codigo LIKE :busca_disc_cod OR se.descricao LIKE :busca_serie OR pe.descricao LIKE :busca_per OR pe.sigla LIKE :busca_sigla)";
        $params[':busca_id']        = (int) $busca;
        $params[':busca_disc_nome'] = $likeTerm;
        $params[':busca_disc_cod']  = $likeTerm;
        $params[':busca_serie']     = $likeTerm;
        $params[':busca_per']       = $likeTerm;
        $params[':busca_sigla']     = $likeTerm;
    } else {
        $whereClauses[] = "(d.nome LIKE :busca_disc_nome OR d.codigo LIKE :busca_disc_cod OR se.descricao LIKE :busca_serie OR pe.descricao LIKE :busca_per OR pe.sigla LIKE :busca_sigla)";
        $params[':busca_disc_nome'] = $likeTerm;
        $params[':busca_disc_cod']  = $likeTerm;
        $params[':busca_serie']     = $likeTerm;
        $params[':busca_per']       = $likeTerm;
        $params[':busca_sigla']     = $likeTerm;
    }
}

if ($periodoFiltro > 0) {
    $whereClauses[] = "ch.periodo = :periodo_filtro";
    $params[':periodo_filtro'] = $periodoFiltro;
}

if ($anoFiltro > 0) {
    $whereClauses[] = "ch.ano = :ano_filtro";
    $params[':ano_filtro'] = $anoFiltro;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare(
    "SELECT COUNT(*)
       FROM carga_horaria ch
  LEFT JOIN periodos pe    ON pe.id = ch.periodo
  LEFT JOIN disciplinas d  ON d.id = ch.disciplina
  LEFT JOIN series se      ON se.id = ch.serie" . $whereSql
);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtCargaHoraria = $pdo->prepare(
    "SELECT ch.id,
            ch.periodo,
            ch.disciplina,
            ch.serie,
            ch.ano,
            ch.horas,
            pe.sigla     AS periodo_sigla,
            pe.descricao AS periodo_descricao,
            d.codigo     AS disciplina_codigo,
            d.nome       AS disciplina_nome,
            d.area       AS disciplina_area,
            se.descricao AS serie_descricao
       FROM carga_horaria ch
  LEFT JOIN periodos pe    ON pe.id = ch.periodo
  LEFT JOIN disciplinas d  ON d.id = ch.disciplina
  LEFT JOIN series se      ON se.id = ch.serie" . $whereSql . "
      ORDER BY ch.ano DESC, se.descricao ASC, d.nome ASC, ch.id ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    if ($chave === ':busca_id' || $chave === ':periodo_filtro' || $chave === ':ano_filtro') {
        $stmtCargaHoraria->bindValue($chave, (int) $valor, PDO::PARAM_INT);
    } else {
        $stmtCargaHoraria->bindValue($chave, $valor, PDO::PARAM_STR);
    }
}
$stmtCargaHoraria->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtCargaHoraria->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtCargaHoraria->execute();
$listaCargaHoraria = $stmtCargaHoraria->fetchAll(PDO::FETCH_ASSOC);

/* Períodos cadastrados para o filtro dropdown e para o select do modal */
$listaPeriodos = $pdo->query(
    "SELECT id, sigla, descricao, ano
       FROM periodos
      ORDER BY ano DESC, dtainicio ASC, id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

/* Anos distintos cadastrados para o dropdown de filtro */
$listaAnos = $pdo->query(
    "SELECT DISTINCT ano
       FROM carga_horaria
      WHERE ano IS NOT NULL AND ano > 0
      ORDER BY ano DESC"
)->fetchAll(PDO::FETCH_COLUMN);

/* Disciplinas e séries cadastrados para os selects do modal */
$listaDisciplinas = $pdo->query(
    "SELECT id, codigo, nome, area
       FROM disciplinas
      ORDER BY nome ASC, id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$listaSeries = $pdo->query(
    "SELECT id, descricao
       FROM series
      ORDER BY descricao ASC, id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

/* Monta o link de paginação mantendo busca, período e ano */
$linkPagina = function (int $p) use ($busca, $periodoFiltro, $anoFiltro): string {
    $query = ['pagina' => 'diario/carga_horaria', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    if ($periodoFiltro > 0) {
        $query['periodo'] = $periodoFiltro;
    }
    if ($anoFiltro > 0) {
        $query['ano'] = $anoFiltro;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/* Renderiza apenas a grade e a paginação para atualização AJAX sem piscar */
$renderizarGradeCargaHoraria = function () use (
    $listaCargaHoraria,
    $busca,
    $periodoFiltro,
    $anoFiltro,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPagina,
    $janelaInicio,
    $janelaFim
): void {
    if (empty($listaCargaHoraria)): ?>
      <div class="alunos-vazio">
        <?= ($busca !== '' || $periodoFiltro > 0 || $anoFiltro > 0)
            ? 'Nenhuma carga horária encontrada para o filtro informado.'
            : 'Nenhuma carga horária cadastrada.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid ch-grid" id="gridCargaHoraria">
        <?php foreach ($listaCargaHoraria as $item):
            $idItem          = (int) $item['id'];
            $periodoId       = (int) $item['periodo'];
            $disciplinaId    = (int) $item['disciplina'];
            $serieId         = (int) $item['serie'];
            $anoItem         = (int) $item['ano'];
            $horasRaw        = (string) $item['horas'];
            $horasFormatada  = formatarHorasCargaHoraria($horasRaw);

            $siglaPer        = trim((string) ($item['periodo_sigla'] ?? ''));
            $descPer         = trim((string) ($item['periodo_descricao'] ?? ''));
            $periodoLabel    = $siglaPer !== '' && $descPer !== ''
                ? ($siglaPer . ' - ' . $descPer)
                : ($descPer !== '' ? $descPer : ($siglaPer !== '' ? $siglaPer : ('Período #' . $periodoId)));

            $codDisc         = trim((string) ($item['disciplina_codigo'] ?? ''));
            $nomeDisc        = trim((string) ($item['disciplina_nome'] ?? ''));
            $disciplinaLabel = $nomeDisc !== ''
                ? ($codDisc !== '' ? ($codDisc . ' - ' . $nomeDisc) : $nomeDisc)
                : ('Disciplina #' . $disciplinaId);
            $disciplinaTitulo = $nomeDisc !== '' ? $nomeDisc : ('Disciplina #' . $disciplinaId);

            $serieLabel      = (string) ($item['serie_descricao'] ?? ('Série #' . $serieId));
            $resumoExclusao  = $disciplinaTitulo . ' (' . $serieLabel . ' · ' . $anoItem . ')';
        ?>
          <article class="aluno-card ch-card">
            <div class="ch-card-topo">
              <span class="ch-id-badge">Registro: <?= $idItem ?></span>
              <span class="ch-tag">
                <i class="ti ti-clock-hour-4" aria-hidden="true"></i>
                <?= e($horasFormatada) ?>
              </span>
            </div>

            <div class="ch-corpo">
              <p class="ch-disciplina"><strong><?= e($disciplinaLabel) ?></strong></p>
              <p class="ch-detalhes">Série: <?= e($serieLabel) ?></p>
              <p class="ch-detalhes">Período: <?= e($periodoLabel) ?></p>
              <p class="ch-detalhes">Ano: <?= $anoItem ?> · Horas: <?= e($horasFormatada) ?></p>
            </div>

            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações da carga horária">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idItem ?>"
                      data-periodo="<?= $periodoId ?>"
                      data-disciplina="<?= $disciplinaId ?>"
                      data-serie="<?= $serieId ?>"
                      data-ano="<?= $anoItem ?>"
                      data-horas="<?= e($horasRaw) ?>"
                      title="Alterar carga horária" aria-label="Alterar carga horária">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idItem ?>"
                      data-descricao="<?= e($resumoExclusao) ?>"
                      title="Excluir carga horária" aria-label="Excluir carga horária">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de cargas horárias">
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
    <?php endif;
};

/* Resposta AJAX: somente o HTML da grade e da paginação, em JSON */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    ob_start();
    $renderizarGradeCargaHoraria();
    $htmlGrade = (string) ob_get_clean();

    echo json_encode([
        'sucesso'         => true,
        'html'            => $htmlGrade,
        'total_registros' => $total_registros,
        'pagina_atual'    => $pagina_atual,
        'total_paginas'   => $total_paginas,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$flash = $_SESSION['flash_carga_horaria'] ?? null;
unset($_SESSION['flash_carga_horaria']);
?>

<link rel="stylesheet" href="<?= e(assetCargaHoraria('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetCargaHoraria('estilos/carga_horaria.css')) ?>">

<?php if ($flash): ?>
<div id="flashCargaHorariaData"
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
  <span class="atual">carga_horaria</span>
</nav>

<section class="card alunos-card">
  <!-- Título, busca, filtros dropdown de período e ano e botão Novo na mesma linha -->
  <div class="ch-toolbar">
    <div class="ch-toolbar-titulo">
      <div class="card-title">Carga Horária</div>
      <div class="card-note">Cadastro da carga horária por período, disciplina, série e ano</div>
    </div>

    <div class="ch-toolbar-controles">
      <form method="get" action="blank.php" class="ch-busca-form" id="formFiltroCargaHoraria" role="search">
        <input type="hidden" name="pagina" value="diario/carga_horaria">

        <label class="ch-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaCargaHoraria" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar por disciplina, série ou período..." aria-label="Buscar carga horária por disciplina, série ou período">
        </label>

        <label class="ch-select-campo">
          <i class="ti ti-calendar-event" aria-hidden="true"></i>
          <select name="periodo" id="selectPeriodoFiltroCargaHoraria" aria-label="Filtrar cargas horárias por período">
            <option value="">Todos os períodos</option>
            <?php foreach ($listaPeriodos as $perFiltro):
                $idPerFiltro = (int) $perFiltro['id'];
                $siglaPerF   = trim((string) ($perFiltro['sigla'] ?? ''));
                $descPerF    = trim((string) ($perFiltro['descricao'] ?? ''));
                $anoPerF     = (int) ($perFiltro['ano'] ?? 0);
                $rotuloPerF  = ($siglaPerF !== '' ? $siglaPerF . ' - ' : '') . $descPerF . ($anoPerF > 0 ? ' (' . $anoPerF . ')' : '');
            ?>
              <option value="<?= $idPerFiltro ?>" <?= $idPerFiltro === $periodoFiltro ? 'selected' : '' ?>>
                <?= e($rotuloPerF) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="ch-select-campo ch-select-ano">
          <i class="ti ti-calendar" aria-hidden="true"></i>
          <select name="ano" id="selectAnoCargaHoraria" aria-label="Filtrar cargas horárias por ano">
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

        <?php if ($busca !== '' || $periodoFiltro > 0 || $anoFiltro > 0): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/carga_horaria">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovaCargaHoraria">
        <i class="ti ti-plus" aria-hidden="true"></i>Nova carga horária
      </button>
    </div>
  </div>

  <div id="areaResultadosCargaHoraria">
    <?php $renderizarGradeCargaHoraria(); ?>
  </div>
</section>

<!-- Formulário oculto para exclusão -->
<form method="post" id="formExcluirCargaHoraria" hidden>
  <input type="hidden" name="acao_carga_horaria" value="excluir">
  <input type="hidden" name="id" id="campoExcluirCargaHorariaId" value="0">
</form>

<!-- Modal de inserção / alteração de carga horária -->
<div class="aluno-overlay" id="modalCargaHoraria" role="dialog" aria-modal="true" aria-labelledby="modalCargaHorariaTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formCargaHoraria" novalidate>
      <input type="hidden" name="acao_carga_horaria" id="campoAcaoCargaHoraria" value="inserir">
      <input type="hidden" name="id" id="campoIdCargaHoraria" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-clock-hour-4" aria-hidden="true"></i>
          <span id="modalCargaHorariaTitulo">Nova carga horária</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-campo">
          <label for="selectPeriodoCargaHoraria">Período *</label>
          <select class="aluno-input" id="selectPeriodoCargaHoraria" name="periodo">
            <option value="">Selecione um período...</option>
            <?php foreach ($listaPeriodos as $perOpcao):
                $idPerOpcao = (int) $perOpcao['id'];
                $siglaPerOp = trim((string) ($perOpcao['sigla'] ?? ''));
                $descPerOp  = trim((string) ($perOpcao['descricao'] ?? ''));
                $anoPerOp   = (int) ($perOpcao['ano'] ?? 0);
                $rotuloPer  = ($siglaPerOp !== '' ? $siglaPerOp . ' - ' : '') . $descPerOp . ($anoPerOp > 0 ? ' (' . $anoPerOp . ')' : '');
            ?>
              <option value="<?= $idPerOpcao ?>" data-ano="<?= $anoPerOp > 0 ? $anoPerOp : '' ?>">
                <?= e($rotuloPer) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="aluno-campo">
          <label for="selectDisciplinaCargaHoraria">Disciplina *</label>
          <select class="aluno-input" id="selectDisciplinaCargaHoraria" name="disciplina">
            <option value="">Selecione uma disciplina...</option>
            <?php foreach ($listaDisciplinas as $discOpcao):
                $idDiscOpcao = (int) $discOpcao['id'];
                $codDiscOp   = trim((string) ($discOpcao['codigo'] ?? ''));
                $nomeDiscOp  = trim((string) ($discOpcao['nome'] ?? ''));
                $rotuloDisc  = $codDiscOp !== '' ? ($codDiscOp . ' - ' . $nomeDiscOp) : $nomeDiscOp;
            ?>
              <option value="<?= $idDiscOpcao ?>">
                <?= e($rotuloDisc) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="aluno-campo">
          <label for="selectSerieCargaHoraria">Série *</label>
          <select class="aluno-input" id="selectSerieCargaHoraria" name="serie">
            <option value="">Selecione uma série...</option>
            <?php foreach ($listaSeries as $serieOpcao):
                $idSerieOpcao = (int) $serieOpcao['id'];
            ?>
              <option value="<?= $idSerieOpcao ?>">
                <?= e((string) $serieOpcao['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="ch-linha-dupla">
          <div class="aluno-campo">
            <label for="campoAnoCargaHoraria">Ano *</label>
            <input type="number" class="aluno-input" id="campoAnoCargaHoraria" name="ano"
                   min="1900" max="2999" step="1" placeholder="Ex: 2026">
          </div>

          <div class="aluno-campo">
            <label for="campoHorasCargaHoraria">Horas *</label>
            <input type="number" class="aluno-input" id="campoHorasCargaHoraria" name="horas"
                   min="0.5" max="9999.99" step="any" placeholder="Ex: 80">
          </div>
        </div>

        <span class="ch-ajuda">O ID é gerado automaticamente.</span>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarCargaHoraria">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetCargaHoraria('scripts/carga_horaria.js')) ?>"></script>