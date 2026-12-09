<?php
/**
 * PRISMA - Consulta de Conteúdos Ministrados Lançados (somente visualização)
 * Caminho: /prisma/paginas/diario/conMinistrados.php (blank.php?pagina=diario/conMinistrados)
 * Estilos: /prisma/estilos/conMinistrados.css
 * Scripts: /prisma/scripts/conMinistrados.js
 * Tabelas: sala_disc_prof, salas, series, celulas, periodos, disciplinas, usuarios, funcoes, ministrados
 */

if (!isset($pdo)) {
    if (file_exists(__DIR__ . '/../../includes/conexao.php')) {
        require_once __DIR__ . '/../../includes/conexao.php';
    } elseif (file_exists('includes/conexao.php')) {
        require_once 'includes/conexao.php';
    }
}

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

if (!function_exists('assetConMinistrados')) {
    function assetConMinistrados(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('conMinistradosIdUsuarioLogado')) {
    function conMinistradosIdUsuarioLogado(): int {
        foreach (['id', 'usuario_id', 'id_usuario', 'user_id', 'usuario_logado_id', 'uid', 'prof_id', 'professor_id'] as $chave) {
            if (isset($_SESSION[$chave]) && is_numeric($_SESSION[$chave]) && (int) $_SESSION[$chave] > 0) {
                return (int) $_SESSION[$chave];
            }
        }
        foreach (['usuario', 'user', 'usuario_logado', 'login'] as $chave) {
            if (isset($_SESSION[$chave]) && is_array($_SESSION[$chave])) {
                foreach (['id', 'usuario_id', 'id_usuario'] as $sub) {
                    if (isset($_SESSION[$chave][$sub]) && is_numeric($_SESSION[$chave][$sub]) && (int) $_SESSION[$chave][$sub] > 0) {
                        return (int) $_SESSION[$chave][$sub];
                    }
                }
            }
        }
        return 0;
    }
}

if (!function_exists('conMinistradosUsuarioEhProfessor')) {
    function conMinistradosUsuarioEhProfessor(PDO $pdo, int $usuarioId): bool {
        if ($usuarioId <= 0) {
            return false;
        }
        try {
            $stmt = $pdo->prepare(
                "SELECT f.cargo
                   FROM usuarios u
              LEFT JOIN funcoes f ON f.id = u.cargo
                  WHERE u.id = :id
                  LIMIT 1"
            );
            $stmt->execute([':id' => $usuarioId]);
            $cargo = (string) ($stmt->fetchColumn() ?: '');
            return $cargo !== '' && stripos($cargo, 'professor') !== false;
        } catch (Throwable $erro) {
            error_log('conMinistrados: falha ao verificar cargo do usuário - ' . $erro->getMessage());
            return false;
        }
    }
}

if (!function_exists('conMinistradosListarProfessores')) {
    function conMinistradosListarProfessores(PDO $pdo): array {
        try {
            return $pdo->query(
                "SELECT u.id, u.nome
                   FROM usuarios u
             INNER JOIN funcoes f ON f.id = u.cargo
                  WHERE LOWER(f.cargo) LIKE '%professor%'
                  ORDER BY u.nome ASC, u.id ASC"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $erro) {
            error_log('conMinistrados: falha ao listar professores - ' . $erro->getMessage());
            return [];
        }
    }
}

$usuario_logado_id   = conMinistradosIdUsuarioLogado();
$professor_logado_id = $usuario_logado_id;
$ano_padrao          = (int) date('Y');

$logado_eh_professor = conMinistradosUsuarioEhProfessor($pdo, $usuario_logado_id);
$professores_lista   = $logado_eh_professor ? [] : conMinistradosListarProfessores($pdo);
$ids_professores     = array_map('intval', array_column($professores_lista, 'id'));

$filtro_professor = $logado_eh_professor
    ? $usuario_logado_id
    : max(0, (int) ($_GET['filtro_professor'] ?? 0));

if (!$logado_eh_professor && $filtro_professor > 0 && !in_array($filtro_professor, $ids_professores, true)) {
    $filtro_professor = 0;
}

$professor_alvo_id = $logado_eh_professor ? $usuario_logado_id : $filtro_professor;

$filtro_ano = max(0, (int) ($_GET['filtro_ano'] ?? $ano_padrao));
if ($filtro_ano <= 0) {
    $filtro_ano = $ano_padrao;
}
$filtro_celula     = max(0, (int) ($_GET['filtro_celula'] ?? 0));
$filtro_serie      = max(0, (int) ($_GET['filtro_serie'] ?? 0));
$filtro_periodo    = max(0, (int) ($_GET['filtro_periodo'] ?? 0));
$filtro_disciplina = max(0, (int) ($_GET['filtro_disciplina'] ?? 0));
$filtro_sala_id    = max(0, (int) ($_GET['filtro_sala_id'] ?? 0));

/* ==========================================================================
   CONSULTA EM CASCATA DOS FILTROS E DOS CONTEÚDOS LANÇADOS
   ========================================================================== */
$anos_lista                  = [];
$celulas_lista               = [];
$series_lista                = [];
$periodos_lista              = [];
$disciplinas_lista           = [];
$salas_dropdown              = [];
$conteudos_ministrados_lista = [];
$detalhes_cabecalho_modal    = [];
$filtros_completos           = false;

if ($usuario_logado_id > 0) {
    $anosMap = [$ano_padrao => $ano_padrao, $filtro_ano => $filtro_ano];
    foreach (['dias', 'sala_disc_prof', 'periodos'] as $tabAno) {
        try {
            $stmtAnos = $pdo->query("SELECT DISTINCT ano FROM {$tabAno} WHERE ano IS NOT NULL AND ano > 0 ORDER BY ano DESC");
            foreach ($stmtAnos->fetchAll(PDO::FETCH_COLUMN) as $aItem) {
                $aInt = (int) $aItem;
                if ($aInt > 0) $anosMap[$aInt] = $aInt;
            }
        } catch (Throwable $e) {
            /* mantém anos padrão */
        }
    }
    krsort($anosMap);
    $anos_lista = array_values($anosMap);

    $celulas_lista = $pdo->query("SELECT id, descricao FROM celulas ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);

    if ($filtro_celula > 0) {
        $stmt_ser = $pdo->prepare("SELECT id, descricao FROM series WHERE celula = :celula_id ORDER BY descricao ASC");
        $stmt_ser->execute([':celula_id' => $filtro_celula]);
        $series_lista = $stmt_ser->fetchAll(PDO::FETCH_ASSOC);
    }
    if (empty($series_lista)) {
        $series_lista = $pdo->query("SELECT id, descricao FROM series ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    $stmt_per = $pdo->prepare(
        "SELECT id, descricao, sigla, ano, dtainicio, dtafim
         FROM periodos
         WHERE ano = :ano_filtro
         ORDER BY ano DESC, id DESC"
    );
    $stmt_per->execute([':ano_filtro' => $filtro_ano]);
    $periodos_lista = $stmt_per->fetchAll(PDO::FETCH_ASSOC);

    if (empty($periodos_lista)) {
        if ($professor_alvo_id > 0) {
            $stmt_per_prof = $pdo->prepare(
                "SELECT DISTINCT p.id, p.descricao, p.sigla, p.ano, p.dtainicio, p.dtafim
                 FROM periodos p
                 INNER JOIN sala_disc_prof sdp ON sdp.periodo = p.id
                 WHERE sdp.professor = :prof_id
                 ORDER BY p.ano DESC, p.id DESC"
            );
            $stmt_per_prof->execute([':prof_id' => $professor_alvo_id]);
            $periodos_lista = $stmt_per_prof->fetchAll(PDO::FETCH_ASSOC);
        }
    }
    if (empty($periodos_lista)) {
        $periodos_lista = $pdo->query("SELECT id, descricao, sigla, ano, dtainicio, dtafim FROM periodos ORDER BY ano DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
    }

    $sql_disc = "SELECT DISTINCT d.id, d.nome
                 FROM sala_disc_prof sdp
                 INNER JOIN disciplinas d ON sdp.disciplina = d.id
                 INNER JOIN salas s ON sdp.sala = s.id
                 WHERE 1=1";
    $params_disc = [];
    if ($filtro_periodo > 0) {
        $sql_disc .= " AND sdp.periodo = :periodo_id";
        $params_disc[':periodo_id'] = $filtro_periodo;
    }
    if ($filtro_celula > 0) {
        $sql_disc .= " AND s.celula = :celula_id";
        $params_disc[':celula_id'] = $filtro_celula;
    }
    if ($filtro_serie > 0) {
        $sql_disc .= " AND s.serie = :serie_id";
        $params_disc[':serie_id'] = $filtro_serie;
    }
    if ($professor_alvo_id > 0) {
        $sql_disc .= " AND sdp.professor = :prof_id";
        $params_disc[':prof_id'] = $professor_alvo_id;
    }
    $sql_disc .= " ORDER BY d.nome ASC";
    $stmt_disc = $pdo->prepare($sql_disc);
    $stmt_disc->execute($params_disc);
    $disciplinas_lista = $stmt_disc->fetchAll(PDO::FETCH_ASSOC);

    if (empty($disciplinas_lista)) {
        $disciplinas_lista = $pdo->query("SELECT id, nome FROM disciplinas ORDER BY nome ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($filtro_serie > 0 && $filtro_periodo > 0 && $filtro_disciplina > 0) {
        $filtros_completos = true;

        $sql_salas = "SELECT sdp.id AS sala_disc_id, sdp.professor AS sdp_professor, sdp.ano AS sdp_ano,
                             s.id AS sala_id_tabela, s.gstp, s.turno AS sala_turno,
                             d.nome AS disc_nome, p.sigla AS per_sigla, u.nome AS prof_nome
                      FROM sala_disc_prof sdp
                      INNER JOIN salas s ON sdp.sala = s.id
                      INNER JOIN disciplinas d ON sdp.disciplina = d.id
                      INNER JOIN periodos p ON sdp.periodo = p.id
                      LEFT JOIN usuarios u ON u.id = sdp.professor
                      WHERE sdp.periodo = :p_per
                        AND sdp.disciplina = :p_disc
                        AND s.serie = :p_ser";
        $params_salas = [
            ':p_per'  => $filtro_periodo,
            ':p_disc' => $filtro_disciplina,
            ':p_ser'  => $filtro_serie
        ];
        if ($filtro_celula > 0) {
            $sql_salas .= " AND s.celula = :p_cel";
            $params_salas[':p_cel'] = $filtro_celula;
        }
        if ($professor_alvo_id > 0) {
            $sql_salas .= " AND sdp.professor = :prof_id";
            $params_salas[':prof_id'] = $professor_alvo_id;
        }
        $sql_salas .= " ORDER BY s.gstp ASC, u.nome ASC";
        $stmt_sd = $pdo->prepare($sql_salas);
        $stmt_sd->execute($params_salas);
        $salas_dropdown = $stmt_sd->fetchAll(PDO::FETCH_ASSOC);

        if ($filtro_sala_id > 0) {
            if ($professor_alvo_id > 0) {
                $stmt_detalhes_sala = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano AS sdp_ano, sdp.sala AS sala_fk,
                           s.id AS sala_id_tabela, s.gstp, s.turno,
                           d.nome AS disciplina_nome,
                           p.descricao AS periodo_descricao, p.dtainicio, p.dtafim, p.ano AS periodo_ano,
                           u.nome AS professor_nome
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.sala = s.id
                    INNER JOIN disciplinas d ON sdp.disciplina = d.id
                    INNER JOIN periodos p ON sdp.periodo = p.id
                    LEFT JOIN usuarios u ON u.id = sdp.professor
                    WHERE sdp.id = :sdp_id
                      AND sdp.professor = :prof_id
                    LIMIT 1
                ");
                $stmt_detalhes_sala->execute([
                    ':sdp_id'  => $filtro_sala_id,
                    ':prof_id' => $professor_alvo_id
                ]);
            } else {
                $stmt_detalhes_sala = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano AS sdp_ano, sdp.sala AS sala_fk,
                           s.id AS sala_id_tabela, s.gstp, s.turno,
                           d.nome AS disciplina_nome,
                           p.descricao AS periodo_descricao, p.dtainicio, p.dtafim, p.ano AS periodo_ano,
                           u.nome AS professor_nome
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.sala = s.id
                    INNER JOIN disciplinas d ON sdp.disciplina = d.id
                    INNER JOIN periodos p ON sdp.periodo = p.id
                    LEFT JOIN usuarios u ON u.id = sdp.professor
                    WHERE sdp.id = :sdp_id
                    LIMIT 1
                ");
                $stmt_detalhes_sala->execute([':sdp_id' => $filtro_sala_id]);
            }
            $dados_vinculo = $stmt_detalhes_sala->fetch(PDO::FETCH_ASSOC);

            if ($dados_vinculo) {
                $detalhes_cabecalho_modal = $dados_vinculo;
                $param_sala_disc = $filtro_sala_id;
                $param_prof_lanc = $professor_alvo_id > 0 ? $professor_alvo_id : (int) ($dados_vinculo['professor'] ?? 0);

                /* Mesma busca do botão "Ver Conteúdos Lançados": ordem decrescente de data */
                $stmt_min_modal = $pdo->prepare("
                    SELECT id, dia, conteudo
                    FROM ministrados
                    WHERE professor = :prof
                      AND sala = :sala
                      AND disciplina = :disc
                      AND periodo = :per
                    ORDER BY dia DESC, id DESC
                ");
                $stmt_min_modal->execute([
                    ':prof' => $param_prof_lanc,
                    ':sala' => $param_sala_disc,
                    ':disc' => $filtro_disciplina,
                    ':per'  => $filtro_periodo
                ]);
                $conteudos_ministrados_lista = $stmt_min_modal->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $filtro_sala_id = 0;
            }
        }
    } else {
        $filtro_sala_id = 0;
    }
}

$mesesExtenso = [1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril', 5 => 'Maio', 6 => 'Junho',
                 7 => 'Julho', 8 => 'Agosto', 9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro'];
$mesesAbrev   = [1 => 'jan', 2 => 'fev', 3 => 'mar', 4 => 'abr', 5 => 'mai', 6 => 'jun',
                 7 => 'jul', 8 => 'ago', 9 => 'set', 10 => 'out', 11 => 'nov', 12 => 'dez'];
$diasSemana   = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];

/* Listagem somente leitura: nada é exibido enquanto não houver sala selecionada */
$renderizarListaMinistrados = function () use (
    $detalhes_cabecalho_modal,
    $conteudos_ministrados_lista,
    $logado_eh_professor,
    $filtros_completos,
    $filtro_sala_id,
    $mesesExtenso,
    $mesesAbrev,
    $diasSemana
): void {
    if (!$filtros_completos || $filtro_sala_id <= 0 || empty($detalhes_cabecalho_modal)) {
        return;
    }

    $dt_inicio_fmt = !empty($detalhes_cabecalho_modal['dtainicio']) ? date('d/m/Y', strtotime($detalhes_cabecalho_modal['dtainicio'])) : '--/--/----';
    $dt_fim_fmt    = !empty($detalhes_cabecalho_modal['dtafim']) ? date('d/m/Y', strtotime($detalhes_cabecalho_modal['dtafim'])) : '--/--/----';
?>
  <div class="min-modal-info-box">
    <div class="min-modal-info-item">
      <i class="ti ti-building" aria-hidden="true"></i>
      <span><strong>Sala (GSTP):</strong> <?= e($detalhes_cabecalho_modal['gstp']) ?></span>
    </div>
    <div class="min-modal-info-item">
      <i class="ti ti-book-2" aria-hidden="true"></i>
      <span><strong>Disciplina:</strong> <?= e($detalhes_cabecalho_modal['disciplina_nome']) ?></span>
    </div>
    <div class="min-modal-info-item">
      <i class="ti ti-clock" aria-hidden="true"></i>
      <span><strong>Turno:</strong> <?= e($detalhes_cabecalho_modal['turno']) ?></span>
    </div>
    <div class="min-modal-info-item">
      <i class="ti ti-calendar-check" aria-hidden="true"></i>
      <span><strong>Período:</strong> <?= e($detalhes_cabecalho_modal['periodo_descricao']) ?> (<?= $dt_inicio_fmt ?> até <?= $dt_fim_fmt ?>)</span>
    </div>
    <?php if (!$logado_eh_professor && !empty($detalhes_cabecalho_modal['professor_nome'])): ?>
      <div class="min-modal-info-item">
        <i class="ti ti-user" aria-hidden="true"></i>
        <span><strong>Professor:</strong> <?= e($detalhes_cabecalho_modal['professor_nome']) ?></span>
      </div>
    <?php endif; ?>
  </div>

  <?php if (empty($conteudos_ministrados_lista)): ?>
    <div class="alunos-vazio">
      Nenhum conteúdo lançado para esta sala, disciplina e período até o momento.
    </div>
  <?php else:
      $total_aulas       = count($conteudos_ministrados_lista);
      $total_minutos     = $total_aulas * 50;
      $total_horas       = (int) floor($total_minutos / 60);
      $minutos_restantes = $total_minutos % 60;

      /* Agrupa por mês (mantendo a ordem decrescente da consulta) */
      $grupos = [];
      foreach ($conteudos_ministrados_lista as $cm) {
          $tsDia = !empty($cm['dia']) ? strtotime((string) $cm['dia']) : false;
          $chave = $tsDia !== false ? date('Y-m', $tsDia) : 'sem-data';
          if (!isset($grupos[$chave])) {
              $grupos[$chave] = [
                  'rotulo' => $tsDia !== false
                      ? ($mesesExtenso[(int) date('n', $tsDia)] . ' de ' . date('Y', $tsDia))
                      : 'Sem data informada',
                  'itens'  => []
              ];
          }
          $grupos[$chave]['itens'][] = ['registro' => $cm, 'ts' => $tsDia];
      }
  ?>
    <div class="min-modal-resumo-horas">
      <span>
        <i class="ti ti-clock-hour-4" aria-hidden="true"></i>
        Total de Aulas Ministradas: <strong><?= $total_aulas ?></strong> (<?= $total_minutos ?> minutos)
      </span>
      <span class="min-horas-badge">
        <?= $total_horas ?> horas e <?= $minutos_restantes ?> minutos
      </span>
    </div>

    <div class="min-lista-consulta">
      <?php foreach ($grupos as $grupo): ?>
        <section class="min-mes-grupo">
          <header class="min-mes-topo">
            <h3 class="min-mes-titulo">
              <i class="ti ti-calendar-month" aria-hidden="true"></i>
              <?= e($grupo['rotulo']) ?>
            </h3>
            <span class="min-mes-contador"><?= count($grupo['itens']) ?> <?= count($grupo['itens']) === 1 ? 'aula' : 'aulas' ?></span>
          </header>

          <ol class="min-conteudo-lista">
            <?php foreach ($grupo['itens'] as $item):
                $cm    = $item['registro'];
                $tsDia = $item['ts'];

                $textoBruto = trim((string) ($cm['conteudo'] ?? ''));
                $aulaTxt    = '';
                $textoLimpo = $textoBruto;
                if (preg_match('/^\s*\d{1,2}\/\d{1,2}\s*\|\s*Aula:\s*([^|]*?)\s*\|\s*(.*)$/su', $textoBruto, $mConteudo)) {
                    $aulaTxt    = trim($mConteudo[1]);
                    $textoLimpo = trim($mConteudo[2]);
                }
            ?>
              <li class="min-conteudo-item">
                <div class="min-conteudo-data" aria-hidden="true">
                  <?php if ($tsDia !== false): ?>
                    <span class="min-cd-dia"><?= date('d', $tsDia) ?></span>
                    <span class="min-cd-mes"><?= e($mesesAbrev[(int) date('n', $tsDia)]) ?></span>
                  <?php else: ?>
                    <span class="min-cd-dia">--</span>
                    <span class="min-cd-mes">---</span>
                  <?php endif; ?>
                </div>

                <div class="min-conteudo-corpo">
                  <div class="min-conteudo-meta">
                    <?php if ($tsDia !== false): ?>
                      <span class="min-conteudo-dataextenso">
                        <?= e($diasSemana[(int) date('w', $tsDia)]) ?>, <?= date('d/m/Y', $tsDia) ?>
                      </span>
                    <?php else: ?>
                      <span class="min-conteudo-dataextenso">--/--/----</span>
                    <?php endif; ?>
                    <?php if ($aulaTxt !== ''): ?>
                      <span class="min-aula-pill">Aula: <?= e($aulaTxt) ?></span>
                    <?php endif; ?>
                  </div>
                  <div class="min-conteudo-texto"><?= nl2br(e($textoLimpo)) ?></div>
                </div>
              </li>
            <?php endforeach; ?>
          </ol>
        </section>
      <?php endforeach; ?>
    </div>
  <?php endif;
};

/* Resposta AJAX: listagem e opções atualizadas da cascata em JSON */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }

    ob_start();
    $renderizarListaMinistrados();
    $htmlLista = (string) ob_get_clean();

    $opcoesCascata = [
        'series' => array_map(function ($s) {
            return ['id' => (int) $s['id'], 'label' => (string) $s['descricao']];
        }, $series_lista),
        'periodos' => array_map(function ($p) {
            return ['id' => (int) $p['id'], 'label' => (string) ($p['sigla'] . ' - ' . $p['descricao'])];
        }, $periodos_lista),
        'disciplinas' => array_map(function ($d) {
            return ['id' => (int) $d['id'], 'label' => (string) $d['nome']];
        }, $disciplinas_lista),
        'salas' => array_map(function ($sd) use ($logado_eh_professor) {
            $profSuffix = (!$logado_eh_professor && !empty($sd['prof_nome'])) ? ' — Prof.: ' . trim((string) $sd['prof_nome']) : '';
            return [
                'id'    => (int) $sd['sala_disc_id'],
                'label' => 'Sala (GSTP): ' . $sd['gstp'] . ' — Turno: [' . $sd['sala_turno'] . '] — ' . $sd['disc_nome'] . ' (' . $sd['per_sigla'] . ')' . $profSuffix
            ];
        }, $salas_dropdown)
    ];

    echo json_encode([
        'sucesso'    => true,
        'html'       => $htmlLista,
        'opcoes'     => $opcoesCascata,
        'filtros'    => [
            'filtro_professor'  => $logado_eh_professor ? 0 : $filtro_professor,
            'filtro_ano'        => $filtro_ano,
            'filtro_celula'     => $filtro_celula,
            'filtro_serie'      => $filtro_serie,
            'filtro_periodo'    => $filtro_periodo,
            'filtro_disciplina' => $filtro_disciplina,
            'filtro_sala_id'    => $filtro_sala_id,
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
?>

<link rel="stylesheet" href="<?= e(assetConMinistrados('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetConMinistrados('estilos/conMinistrados.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Consulta de ministrados</span>
</nav>

<section class="card alunos-card">
  <div class="min-toolbar<?= $logado_eh_professor ? '' : ' min-toolbar-com-prof' ?>">
    <div class="min-toolbar-titulo">
      <div class="card-title">Consulta de Conteúdos Ministrados</div>
      <div class="card-note" id="subtituloAnoMinistrado">Conteúdos lançados por sala · Ano <?= (int) $filtro_ano ?></div>
    </div>

    <div class="min-toolbar-controles">
      <form method="get" action="blank.php" class="min-busca-form" id="formFiltroMinistrados">
        <input type="hidden" name="pagina" value="diario/conMinistrados">

        <div class="min-filtros-linha min-filtros-linha-superior">
          <?php if (!$logado_eh_professor): ?>
          <label class="min-select-campo min-select-prof">
            <i class="ti ti-user" aria-hidden="true"></i>
            <select name="filtro_professor" id="selectProfessorMinistrado" aria-label="Filtrar por professor">
              <option value="">-- Todos os Professores --</option>
              <?php foreach ($professores_lista as $profOp):
                  $profOpId = (int) $profOp['id'];
              ?>
                <option value="<?= $profOpId ?>" <?= $profOpId === $filtro_professor ? 'selected' : '' ?>>
                  <?= e(trim((string) $profOp['nome'])) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php endif; ?>

          <label class="min-select-campo min-select-ano">
            <i class="ti ti-calendar" aria-hidden="true"></i>
            <select name="filtro_ano" id="selectAnoMinistrado" data-ano-padrao="<?= $ano_padrao ?>" aria-label="Filtrar por ano">
              <?php foreach ($anos_lista as $anoItem):
                  $anoInt = (int) $anoItem;
              ?>
                <option value="<?= $anoInt ?>" <?= $anoInt === $filtro_ano ? 'selected' : '' ?>>
                  <?= $anoInt ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="min-select-campo min-select-celula">
            <i class="ti ti-layout-grid" aria-hidden="true"></i>
            <select name="filtro_celula" id="selectCelulaMinistrado" aria-label="Filtrar por célula">
              <option value="">-- Célula --</option>
              <?php foreach ($celulas_lista as $cel):
                  $celId = (int) $cel['id'];
              ?>
                <option value="<?= $celId ?>" <?= $celId === $filtro_celula ? 'selected' : '' ?>>
                  <?= e($cel['descricao']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>

        <div class="min-filtros-linha min-filtros-linha-inferior">
          <label class="min-select-campo">
            <i class="ti ti-school" aria-hidden="true"></i>
            <select name="filtro_serie" id="selectSerieMinistrado" aria-label="Filtrar por série">
              <option value="">-- Série --</option>
              <?php foreach ($series_lista as $ser):
                  $serId = (int) $ser['id'];
              ?>
                <option value="<?= $serId ?>" <?= $serId === $filtro_serie ? 'selected' : '' ?>>
                  <?= e($ser['descricao']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="min-select-campo">
            <i class="ti ti-calendar-event" aria-hidden="true"></i>
            <select name="filtro_periodo" id="selectPeriodoMinistrado" aria-label="Filtrar por período">
              <option value="">-- Período --</option>
              <?php foreach ($periodos_lista as $per):
                  $perId = (int) $per['id'];
              ?>
                <option value="<?= $perId ?>" <?= $perId === $filtro_periodo ? 'selected' : '' ?>>
                  <?= e($per['sigla'] . ' - ' . $per['descricao']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="min-select-campo">
            <i class="ti ti-book-2" aria-hidden="true"></i>
            <select name="filtro_disciplina" id="selectDisciplinaMinistrado" aria-label="Filtrar por disciplina">
              <option value="">-- Disciplina --</option>
              <?php foreach ($disciplinas_lista as $disc):
                  $discId = (int) $disc['id'];
              ?>
                <option value="<?= $discId ?>" <?= $discId === $filtro_disciplina ? 'selected' : '' ?>>
                  <?= e($disc['nome']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <?php if ($filtro_ano !== $ano_padrao || $filtro_celula > 0 || $filtro_serie > 0 || $filtro_periodo > 0 || $filtro_disciplina > 0 || $filtro_sala_id > 0 || (!$logado_eh_professor && $filtro_professor > 0)): ?>
            <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/conMinistrados">Limpar</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>

  <div class="min-sala-bar">
    <span class="min-sala-label">
      <i class="ti ti-building" aria-hidden="true"></i>
      Sala Específica (Turno):
    </span>

    <label class="min-select-campo min-sala-select-wrap <?= !$filtros_completos ? 'is-disabled' : '' ?>">
      <i class="ti ti-door" aria-hidden="true"></i>
      <select name="filtro_sala_id" id="selectSalaMinistrado" <?= !$filtros_completos ? 'disabled' : '' ?> aria-label="Selecione a sala específica">
        <?php if (!$filtros_completos): ?>
          <option value="">-- Selecione Série, Período e Disciplina para carregar as salas --</option>
        <?php else: ?>
          <option value="">-- Escolha uma Sala para consultar os conteúdos --</option>
          <?php foreach ($salas_dropdown as $sd):
              $sdId = (int) $sd['sala_disc_id'];
              $profSuffix = (!$logado_eh_professor && !empty($sd['prof_nome'])) ? ' — Prof.: ' . trim((string) $sd['prof_nome']) : '';
          ?>
            <option value="<?= $sdId ?>" <?= $sdId === $filtro_sala_id ? 'selected' : '' ?>>
              Sala (GSTP): <?= e($sd['gstp']) ?> — Turno: [<?= e($sd['sala_turno']) ?>] — <?= e($sd['disc_nome']) ?> (<?= e($sd['per_sigla']) ?>)<?= e($profSuffix) ?>
            </option>
          <?php endforeach; ?>
        <?php endif; ?>
      </select>
    </label>
  </div>

  <div id="areaResultadosMinistrados">
    <?php $renderizarListaMinistrados(); ?>
  </div>
</section>

<script src="<?= e(assetConMinistrados('scripts/conMinistrados.js')) ?>"></script>