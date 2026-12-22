<?php
/**
 * PRISMA - Gerenciamento de Aulas
 * Caminho: /prisma/paginas/agendamentos/aulas.php (blank.php?pagina=agendamentos/aulas)
 * Estilos: /prisma/estilos/aulas.css
 * Scripts: /prisma/scripts/aulas.js
 * Tabela: aulas (id, turno, nome, inicio, termino, ordem)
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

if (!function_exists('assetAula')) {
    function assetAula(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

$turnosAula = ['Matutino', 'Vespertino', 'Noturno'];
$ordensAula = [1, 2, 3, 4, 5, 6, 7];

/**
 * Normaliza horário para HH:MM:SS e valida o formato.
 */
if (!function_exists('normalizarHorarioAula')) {
    function normalizarHorarioAula(string $valor): ?string {
        $valor = trim($valor);
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:([0-5]\d))?$/', $valor)) {
            return null;
        }
        return strlen($valor) === 5 ? $valor . ':00' : $valor;
    }
}

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_aula'])) {
    $acao = trim((string) ($_POST['acao_aula'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Aula inválida para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM aulas WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            $_SESSION['flash_aulas'] = [
                'tipo'   => 'excluido',
                'titulo' => 'Excluído!',
                'texto'  => 'Aula excluída com sucesso!'
            ];
        } else {
            $turno   = trim((string) ($_POST['turno'] ?? ''));
            $nome    = trim((string) ($_POST['nome'] ?? ''));
            $ordem   = (int) ($_POST['ordem'] ?? 0);
            $inicio  = normalizarHorarioAula((string) ($_POST['inicio'] ?? ''));
            $termino = normalizarHorarioAula((string) ($_POST['termino'] ?? ''));

            if (!in_array($turno, $turnosAula, true)) {
                throw new RuntimeException('Selecione um turno válido (Matutino, Vespertino ou Noturno).');
            }
            if ($nome === '' || mb_strlen($nome, 'UTF-8') > 20) {
                throw new RuntimeException('Informe o nome da aula (até 20 caracteres).');
            }
            if ($inicio === null) {
                throw new RuntimeException('Informe uma hora de início válida.');
            }
            if ($termino === null) {
                throw new RuntimeException('Informe uma hora de término válida.');
            }
            if ($termino <= $inicio) {
                throw new RuntimeException('A hora de término deve ser posterior à hora de início.');
            }
            if (!in_array($ordem, $ordensAula, true)) {
                throw new RuntimeException('Selecione uma ordem válida (de 1 a 7).');
            }

            $pdo->beginTransaction();

            // Impede ordem repetida dentro do mesmo turno
            $checkOrdem = $pdo->prepare(
                "SELECT id FROM aulas WHERE turno = :turno AND ordem = :ordem AND id <> :id LIMIT 1"
            );
            $checkOrdem->execute([':turno' => $turno, ':ordem' => $ordem, ':id' => $id]);
            if ($checkOrdem->fetchColumn()) {
                throw new RuntimeException("A ordem {$ordem} já está cadastrada para o turno {$turno}.");
            }

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM aulas WHERE id = :id LIMIT 1");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Aula não encontrada.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE aulas
                        SET turno = :turno, nome = :nome, inicio = :inicio, termino = :termino, ordem = :ordem
                      WHERE id = :id"
                );
                $stmt->execute([
                    ':turno'   => $turno,
                    ':nome'    => $nome,
                    ':inicio'  => $inicio,
                    ':termino' => $termino,
                    ':ordem'   => $ordem,
                    ':id'      => $id
                ]);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Aula alterada com sucesso!';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO aulas (turno, nome, inicio, termino, ordem)
                     VALUES (:turno, :nome, :inicio, :termino, :ordem)"
                );
                $stmt->execute([
                    ':turno'   => $turno,
                    ':nome'    => $nome,
                    ':inicio'  => $inicio,
                    ':termino' => $termino,
                    ':ordem'   => $ordem
                ]);
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Aula inserida com sucesso!';
            }

            $pdo->commit();

            $_SESSION['flash_aulas'] = [
                'tipo'   => 'toast',
                'titulo' => $tituloMsg,
                'texto'  => $textoMsg
            ];
        }
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash_aulas'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $erro->getMessage()
        ];
    }

    // Mantém filtros e página atual ao recarregar via PRG (Post/Redirect/Get) sem piscar a tela
    $queryRedirect = ['pagina' => 'agendamentos/aulas'];
    if (!empty($_GET['busca'])) {
        $queryRedirect['busca'] = trim((string) $_GET['busca']);
    }
    if (!empty($_GET['turno'])) {
        $queryRedirect['turno'] = trim((string) $_GET['turno']);
    }
    if (!empty($_GET['p']) && (int) $_GET['p'] > 1) {
        $queryRedirect['p'] = (int) $_GET['p'];
    }
    echo '<script>window.location.replace("blank.php?' . http_build_query($queryRedirect) . '");</script>';
    return;
}

/* ==========================================================================
   CONSULTA, FILTROS E PAGINAÇÃO (2 LINHAS x 4 CARDS = 8 POR PÁGINA)
   ========================================================================== */
$por_pagina   = 8;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));
$filtroTurno  = trim((string) ($_GET['turno'] ?? ''));

$whereClauses = [];
$params       = [];

if ($busca !== '') {
    $termo = '%' . addcslashes($busca, '%_\\') . '%';
    $whereClauses[] = "nome LIKE :busca_nome";
    $params[':busca_nome'] = $termo;
}

if ($filtroTurno !== '' && in_array($filtroTurno, $turnosAula, true)) {
    $whereClauses[] = "turno = :turno";
    $params[':turno'] = $filtroTurno;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM aulas" . $whereSql);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtAulas = $pdo->prepare(
    "SELECT id, turno, nome, inicio, termino, ordem
       FROM aulas" . $whereSql . "
      ORDER BY FIELD(turno, 'Matutino', 'Vespertino', 'Noturno') ASC, ordem ASC, inicio ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    $stmtAulas->bindValue($chave, $valor);
}
$stmtAulas->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtAulas->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtAulas->execute();
$listaAulas = $stmtAulas->fetchAll(PDO::FETCH_ASSOC);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

$linkPagina = function (int $p) use ($busca, $filtroTurno): string {
    $query = ['pagina' => 'agendamentos/aulas', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    if ($filtroTurno !== '') {
        $query['turno'] = $filtroTurno;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/* Ordens já cadastradas por turno (usado para desabilitar opções no modal) */
$ordensOcupadasPorTurno = [];
$stmtOcupadas = $pdo->query("SELECT id, turno, ordem FROM aulas");
foreach ($stmtOcupadas->fetchAll(PDO::FETCH_ASSOC) as $linhaOcupada) {
    $ordensOcupadasPorTurno[$linhaOcupada['turno']][] = [
        'id'    => (int) $linhaOcupada['id'],
        'ordem' => (int) $linhaOcupada['ordem']
    ];
}

/* Renderiza apenas a grade e a paginação para atualização AJAX sem piscar */
$renderizarGradeAulas = function () use (
    $listaAulas,
    $busca,
    $filtroTurno,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPagina,
    $janelaInicio,
    $janelaFim
): void {
    if (empty($listaAulas)): ?>
      <div class="alunos-vazio">
        <?= ($busca !== '' || $filtroTurno !== '')
            ? 'Nenhuma aula encontrada para os filtros informados.'
            : 'Nenhuma aula cadastrada.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid" id="gridAulas">
        <?php foreach ($listaAulas as $aula):
            $idAula       = (int) $aula['id'];
            $turnoAula    = (string) $aula['turno'];
            $turnoLower   = mb_strtolower($turnoAula, 'UTF-8');
            $iconeTurno   = $turnoLower === 'matutino' ? 'ti-sun' : ($turnoLower === 'vespertino' ? 'ti-sunset-2' : 'ti-moon');
            $inicioCurto  = substr((string) $aula['inicio'], 0, 5);
            $terminoCurto = substr((string) $aula['termino'], 0, 5);
        ?>
          <article class="aluno-card">
            <!-- Topo: Ordem e Turno da aula -->
            <div class="aula-card-topo">
              <span class="aula-ordem-badge">Aula <?= (int) $aula['ordem'] ?></span>
              <span class="aula-turno-tag">
                <i class="ti <?= e($iconeTurno) ?>" aria-hidden="true"></i>
                <?= e($turnoAula) ?>
              </span>
            </div>

            <!-- Faixa de horário -->
            <div class="aula-horario">
              <div class="aula-horario-interno" aria-hidden="true">
                <i class="ti ti-clock aula-horario-icone"></i>
                <span class="aula-horario-faixa"><?= e($inicioCurto) ?> – <?= e($terminoCurto) ?></span>
                <span class="aula-horario-rotulo">Início e término</span>
              </div>
            </div>

            <h4 class="aluno-card-nome" title="<?= e($aula['nome']) ?>"><?= e($aula['nome']) ?></h4>

            <p class="aula-detalhe">
              Início às <?= e($inicioCurto) ?> · Término às <?= e($terminoCurto) ?>
            </p>

            <!-- Base: alterar e excluir (idêntico a Alunos) -->
            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações da aula">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idAula ?>"
                      data-nome="<?= e($aula['nome']) ?>"
                      data-turno="<?= e($aula['turno']) ?>"
                      data-ordem="<?= (int) $aula['ordem'] ?>"
                      data-inicio="<?= e($inicioCurto) ?>"
                      data-termino="<?= e($terminoCurto) ?>"
                      title="Alterar aula" aria-label="Alterar aula">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idAula ?>"
                      data-nome="<?= e($aula['nome']) ?>"
                      title="Excluir aula" aria-label="Excluir aula">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de aulas">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> aulas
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
    $renderizarGradeAulas();
    $htmlGrade = (string) ob_get_clean();

    echo json_encode([
        'sucesso'         => true,
        'html'            => $htmlGrade,
        'ordens'          => (object) $ordensOcupadasPorTurno,
        'total_registros' => $total_registros,
        'pagina_atual'    => $pagina_atual,
        'total_paginas'   => $total_paginas,
    ], JSON_UNESCAPED_UNICODE);
    return;
}

$flash = $_SESSION['flash_aulas'] ?? null;
unset($_SESSION['flash_aulas']);
?>

<link rel="stylesheet" href="<?= e(assetAula('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetAula('estilos/aulas.css')) ?>">

<?php if ($flash): ?>
<div id="flashAulaData"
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
  <span class="atual">aulas</span>
</nav>

<section class="card alunos-card">
  <!-- Título, Pesquisa, Filtro, Botão Filtrar e Botão Nova Aula na mesma linha horizontal -->
  <div class="aulas-toolbar">
    <div class="aulas-toolbar-titulo">
      <div class="card-title">Aulas</div>
      <div class="card-note">Grade de horários por turno</div>
    </div>

    <div class="aulas-toolbar-controles">
      <form method="get" action="blank.php" class="aulas-busca-form" id="formFiltroAulas" role="search">
        <input type="hidden" name="pagina" value="agendamentos/aulas">

        <label class="aulas-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaAula" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar aula..." aria-label="Buscar aula pelo nome">
        </label>

        <select name="turno" id="filtroTurnoAula" class="aula-filtro-select" aria-label="Filtrar por turno">
          <option value="">Todos os turnos</option>
          <?php foreach ($turnosAula as $t): ?>
            <option value="<?= e($t) ?>" <?= $filtroTurno === $t ? 'selected' : '' ?>><?= e($t) ?></option>
          <?php endforeach; ?>
        </select>

        <button type="submit" class="btn-primary">
          <i class="ti ti-filter" aria-hidden="true"></i>Filtrar
        </button>

        <?php if ($busca !== '' || $filtroTurno !== ''): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=agendamentos/aulas">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovaAula">
        <i class="ti ti-plus" aria-hidden="true"></i>Nova aula
      </button>
    </div>
  </div>

  <div id="areaResultadosAulas"
       data-ordens="<?= e(json_encode((object) $ordensOcupadasPorTurno, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">
    <?php $renderizarGradeAulas(); ?>
  </div>
</section>

<!-- Formulário oculto para exclusão -->
<form method="post" id="formExcluirAula" hidden>
  <input type="hidden" name="acao_aula" value="excluir">
  <input type="hidden" name="id" id="campoExcluirAulaId" value="0">
</form>

<!-- Modal de inserção / alteração de aula (mesmo padrão visual de Alunos) -->
<div class="aluno-overlay" id="modalAula" role="dialog" aria-modal="true" aria-labelledby="modalAulaTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formAula" novalidate>
      <input type="hidden" name="acao_aula" id="campoAcaoAula" value="inserir">
      <input type="hidden" name="id" id="campoIdAula" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-clock" id="modalAulaIcone" aria-hidden="true"></i>
          <span id="modalAulaTitulo">Nova aula</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-campo">
          <label for="campoNomeAula">Nome *</label>
          <input type="text" class="aluno-input" id="campoNomeAula" name="nome" maxlength="20" placeholder="Ex: 1ª Aula">
        </div>

        <div class="aluno-campo">
          <span class="aula-rotulo" id="rotuloTurnoAula">Turno *</span>
          <div class="aula-opcoes" role="radiogroup" aria-labelledby="rotuloTurnoAula">
            <?php
              $iconesTurnoModal = ['Matutino' => 'ti-sun', 'Vespertino' => 'ti-sunset-2', 'Noturno' => 'ti-moon'];
              foreach ($turnosAula as $t):
            ?>
              <label class="aula-opcao">
                <input type="radio" name="turno" value="<?= e($t) ?>">
                <span><i class="ti <?= e($iconesTurnoModal[$t]) ?>" aria-hidden="true"></i><?= e($t) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="aluno-campo">
          <span class="aula-rotulo" id="rotuloOrdemAula">Ordem *</span>
          <div class="aula-opcoes" role="radiogroup" aria-labelledby="rotuloOrdemAula">
            <?php foreach ($ordensAula as $o): ?>
              <label class="aula-opcao">
                <input type="radio" name="ordem" value="<?= $o ?>">
                <span><?= $o ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="aula-linha-horarios">
          <div class="aluno-campo">
            <label for="campoInicioAula">Hora de início *</label>
            <input type="time" class="aluno-input" id="campoInicioAula" name="inicio">
          </div>
          <div class="aluno-campo">
            <label for="campoTerminoAula">Hora de término *</label>
            <input type="time" class="aluno-input" id="campoTerminoAula" name="termino">
          </div>
        </div>

        <span class="aula-hint">O término deve ser posterior ao início.</span>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarAula">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetAula('scripts/aulas.js')) ?>"></script>