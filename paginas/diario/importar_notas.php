<?php
/**
 * PRISMA - Importação de Notas (TXT)
 * Caminho: /prisma/paginas/diario/importar_notas.php (blank.php?pagina=diario/importar_notas)
 * Estilos: /prisma/estilos/importar_notas.css
 * Scripts: /prisma/scripts/importar_notas.js
 * Tabelas: usuarios, funcoes, sala_disc_prof, salas, series, celulas, periodos, disciplinas, alunos, alunos_sala, notas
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

if (!function_exists('assetImportarNotas')) {
    function assetImportarNotas(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('importarNotasIdUsuarioLogado')) {
    function importarNotasIdUsuarioLogado(): int {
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

if (!function_exists('importarNotasColunasFuncao')) {
    function importarNotasColunasFuncao(PDO $pdo): array {
        $colunas = [];
        try {
            $stmt = $pdo->query("DESCRIBE funcoes");
            if ($stmt) {
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    $campo = (string) ($col['Field'] ?? '');
                    $tipo  = strtolower((string) ($col['Type'] ?? ''));
                    if ($campo !== '' && strtolower($campo) !== 'id' && (strpos($tipo, 'char') !== false || strpos($tipo, 'text') !== false)) {
                        $colunas[] = $campo;
                    }
                }
            }
        } catch (Throwable $e) {
            // Ignora caso a tabela não exista
        }
        return $colunas;
    }
}

$usuario_logado_id = importarNotasIdUsuarioLogado();
$ano_padrao        = (int) date('Y');
$swal_alerta       = '';

$filtro_usuario    = max(0, (int) ($_GET['filtro_usuario'] ?? 0));
$filtro_celula     = max(0, (int) ($_GET['filtro_celula'] ?? 0));
$filtro_serie      = max(0, (int) ($_GET['filtro_serie'] ?? 0));
$filtro_periodo    = max(0, (int) ($_GET['filtro_periodo'] ?? 0));
$filtro_disciplina = max(0, (int) ($_GET['filtro_disciplina'] ?? 0));
$filtro_ano        = max(0, (int) ($_GET['filtro_ano'] ?? $ano_padrao));
$filtro_sala_id    = max(0, (int) ($_GET['filtro_sala_id'] ?? 0)); // sala_disc_prof.id
if ($filtro_ano <= 0) {
    $filtro_ano = $ano_padrao;
}

/* =========================================================================
   CARREGA DADOS DO USUÁRIO LOGADO E VERIFICA CARGO (funcoes.id)
   ========================================================================= */
$usuarios_lista    = [];
$usuario_eh_prof   = false;
$dados_usuario_log = null;

if ($usuario_logado_id > 0) {
    $colunasFuncao = importarNotasColunasFuncao($pdo);
    $exprFuncao    = 'NULL';
    if (!empty($colunasFuncao)) {
        $partes = array_map(function ($c) {
            return 'COALESCE(CAST(f.`' . str_replace('`', '', $c) . '` AS CHAR), \'\')';
        }, $colunasFuncao);
        $exprFuncao = 'TRIM(CONCAT_WS(\' \', ' . implode(', ', $partes) . '))';
    }

    $stmt_usr = $pdo->prepare("
        SELECT u.id,
               u.nome,
               u.cargo AS cargo_id,
               {$exprFuncao} AS funcao_texto
          FROM usuarios u
     LEFT JOIN funcoes f ON f.id = u.cargo
         WHERE u.id = :uid
         LIMIT 1
    ");
    $stmt_usr->execute([':uid' => $usuario_logado_id]);
    $dados_usuario_log = $stmt_usr->fetch(PDO::FETCH_ASSOC);

    if ($dados_usuario_log) {
        $descFuncao = mb_strtolower(trim((string) ($dados_usuario_log['funcao_texto'] ?? '')), 'UTF-8');
        $usuario_eh_prof = ($descFuncao !== '' && mb_strpos($descFuncao, 'professor') !== false);

        if ($usuario_eh_prof) {
            $usuarios_lista = [[
                'id'   => (int) $dados_usuario_log['id'],
                'nome' => (string) $dados_usuario_log['nome']
            ]];
            $filtro_usuario = (int) $dados_usuario_log['id'];
        } else {
            $condProf = "u.id IN (SELECT DISTINCT professor FROM sala_disc_prof WHERE professor IS NOT NULL AND professor > 0)";
            if (!empty($colunasFuncao)) {
                $likes = array_map(function ($c) {
                    return "LOWER(COALESCE(f.`" . str_replace('`', '', $c) . "`, '')) LIKE '%professor%'";
                }, $colunasFuncao);
                $condProf .= " OR (" . implode(' OR ', $likes) . ")";
            }

            $stmt_profs = $pdo->query("
                SELECT DISTINCT u.id, u.nome
                  FROM usuarios u
             LEFT JOIN funcoes f ON f.id = u.cargo
                 WHERE {$condProf}
              ORDER BY u.nome ASC, u.id ASC
            ");
            $usuarios_lista = $stmt_profs ? $stmt_profs->fetchAll(PDO::FETCH_ASSOC) : [];
        }
    }
}

/* =========================================================================
   CONSULTA EM CASCATA DOS FILTROS E RESUMO DA SALA (VIA sala_disc_prof)
   ========================================================================= */
$celulas_lista     = [];
$series_lista      = [];
$periodos_lista    = [];
$disciplinas_lista = [];
$salas_dropdown    = [];
$anos_lista        = [];
$detalhes_sala     = [];
$total_alunos_sala = 0;
$total_com_nota    = 0;
$filtros_completos = false;

if ($usuario_logado_id > 0) {
    if ($filtro_usuario > 0) {
        $sql_cel = "SELECT DISTINCT c.id, c.descricao
                      FROM celulas c
                INNER JOIN salas s ON s.celula = c.id
                INNER JOIN sala_disc_prof sdp ON sdp.sala = s.id
                     WHERE sdp.professor = :prof_id
                  ORDER BY c.descricao ASC";
        $stmt_cel = $pdo->prepare($sql_cel);
        $stmt_cel->execute([':prof_id' => $filtro_usuario]);
        $celulas_lista = $stmt_cel->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_celula     = 0;
        $filtro_serie      = 0;
        $filtro_periodo    = 0;
        $filtro_disciplina = 0;
        $filtro_sala_id    = 0;
    }

    if ($filtro_usuario > 0 && $filtro_celula > 0) {
        $sql_ser = "SELECT DISTINCT se.id, se.descricao
                      FROM series se
                INNER JOIN salas s ON s.serie = se.id
                INNER JOIN sala_disc_prof sdp ON sdp.sala = s.id
                     WHERE sdp.professor = :prof_id
                       AND s.celula = :celula_id
                  ORDER BY se.descricao ASC";
        $stmt_ser = $pdo->prepare($sql_ser);
        $stmt_ser->execute([
            ':prof_id'   => $filtro_usuario,
            ':celula_id' => $filtro_celula
        ]);
        $series_lista = $stmt_ser->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_serie      = 0;
        $filtro_periodo    = 0;
        $filtro_disciplina = 0;
        $filtro_sala_id    = 0;
    }

    if ($filtro_usuario > 0 && $filtro_celula > 0 && $filtro_serie > 0) {
        $sql_per = "SELECT DISTINCT p.id, p.descricao, p.sigla, p.ano, p.dtainicio, p.dtafim
                      FROM periodos p
                INNER JOIN sala_disc_prof sdp ON sdp.periodo = p.id
                INNER JOIN salas s ON s.id = sdp.sala
                     WHERE sdp.professor = :prof_id
                       AND s.celula = :celula_id
                       AND s.serie = :serie_id
                  ORDER BY p.ano DESC, p.id DESC";
        $stmt_per = $pdo->prepare($sql_per);
        $stmt_per->execute([
            ':prof_id'   => $filtro_usuario,
            ':celula_id' => $filtro_celula,
            ':serie_id'  => $filtro_serie
        ]);
        $periodos_lista = $stmt_per->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_periodo    = 0;
        $filtro_disciplina = 0;
        $filtro_sala_id    = 0;
    }

    if ($filtro_usuario > 0 && $filtro_celula > 0 && $filtro_serie > 0 && $filtro_periodo > 0) {
        $sql_disc = "SELECT DISTINCT d.id, d.nome
                       FROM sala_disc_prof sdp
                 INNER JOIN disciplinas d ON sdp.disciplina = d.id
                 INNER JOIN salas s ON s.id = sdp.sala
                      WHERE sdp.professor = :prof_id
                        AND sdp.periodo = :periodo_id
                        AND s.celula = :celula_id
                        AND s.serie = :serie_id
                   ORDER BY d.nome ASC";
        $stmt_disc = $pdo->prepare($sql_disc);
        $stmt_disc->execute([
            ':prof_id'    => $filtro_usuario,
            ':periodo_id' => $filtro_periodo,
            ':celula_id'  => $filtro_celula,
            ':serie_id'   => $filtro_serie
        ]);
        $disciplinas_lista = $stmt_disc->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_disciplina = 0;
        $filtro_sala_id    = 0;
    }

    if ($filtro_usuario > 0 && $filtro_celula > 0 && $filtro_serie > 0 && $filtro_periodo > 0 && $filtro_disciplina > 0) {
        $filtros_completos = true;

        $sql_salas = "SELECT sdp.id AS sala_disc_id,
                             sdp.sala AS sala_fk,
                             sdp.periodo,
                             sdp.disciplina,
                             sdp.ano AS sdp_ano,
                             sdp.professor,
                             s.gstp,
                             s.turno AS sala_turno,
                             d.nome AS disc_nome,
                             p.sigla AS per_sigla
                        FROM sala_disc_prof sdp
                  INNER JOIN salas s ON s.id = sdp.sala
                  INNER JOIN disciplinas d ON d.id = sdp.disciplina
                  INNER JOIN periodos p ON p.id = sdp.periodo
                       WHERE sdp.professor = :prof_id
                         AND sdp.periodo = :p_per
                         AND sdp.disciplina = :p_disc
                         AND s.celula = :p_cel
                         AND s.serie = :p_ser
                    ORDER BY s.gstp ASC, sdp.id ASC";

        $stmt_sd = $pdo->prepare($sql_salas);
        $stmt_sd->execute([
            ':prof_id' => $filtro_usuario,
            ':p_per'   => $filtro_periodo,
            ':p_disc'  => $filtro_disciplina,
            ':p_cel'   => $filtro_celula,
            ':p_ser'   => $filtro_serie
        ]);
        $salas_dropdown = $stmt_sd->fetchAll(PDO::FETCH_ASSOC);

        $anosMap = [$ano_padrao => $ano_padrao, $filtro_ano => $filtro_ano];
        for ($a = $ano_padrao; $a >= $ano_padrao - 4; $a--) {
            $anosMap[$a] = $a;
        }
        foreach ($salas_dropdown as $sdRow) {
            $aSdp = (int) ($sdRow['sdp_ano'] ?? 0);
            if ($aSdp > 0) {
                $anosMap[$aSdp] = $aSdp;
            }
        }
        krsort($anosMap);
        $anos_lista = array_values($anosMap);

        if ($filtro_sala_id > 0) {
            $stmt_detalhes_sala = $pdo->prepare("
                SELECT sdp.id AS sala_disc_id,
                       sdp.professor,
                       sdp.disciplina,
                       sdp.periodo,
                       sdp.ano AS sdp_ano,
                       sdp.sala AS sala_fk,
                       s.id AS sala_id_tabela,
                       s.gstp,
                       s.turno AS sala_turno,
                       d.nome AS disciplina_nome,
                       p.descricao AS periodo_descricao,
                       p.sigla AS periodo_sigla
                  FROM sala_disc_prof sdp
            INNER JOIN salas s ON s.id = sdp.sala
            INNER JOIN disciplinas d ON d.id = sdp.disciplina
            INNER JOIN periodos p ON p.id = sdp.periodo
                 WHERE sdp.id = :sdp_id
                   AND sdp.professor = :prof_id
                 LIMIT 1
            ");
            $stmt_detalhes_sala->execute([
                ':sdp_id'  => $filtro_sala_id,
                ':prof_id' => $filtro_usuario
            ]);
            $dados_vinculo = $stmt_detalhes_sala->fetch(PDO::FETCH_ASSOC);

            if ($dados_vinculo) {
                $detalhes_sala = $dados_vinculo;
                $param_sala_fk = (int) ($dados_vinculo['sala_fk'] ?? 0);

                $stmt_alunos_ano = $pdo->prepare("
                    SELECT DISTINCT a.id
                      FROM alunos a
                INNER JOIN alunos_sala als ON a.id = als.Aluno
                     WHERE als.Sala = :sala_fk
                       AND als.Ano = :ano
                ");
                $stmt_alunos_ano->execute([
                    ':sala_fk' => $param_sala_fk,
                    ':ano'     => $filtro_ano
                ]);
                $ids_alunos = $stmt_alunos_ano->fetchAll(PDO::FETCH_COLUMN);

                if (empty($ids_alunos)) {
                    $stmt_alunos_sala = $pdo->prepare("
                        SELECT DISTINCT a.id
                          FROM alunos a
                    INNER JOIN alunos_sala als ON a.id = als.Aluno
                         WHERE als.Sala = :sala_fk
                    ");
                    $stmt_alunos_sala->execute([':sala_fk' => $param_sala_fk]);
                    $ids_alunos = $stmt_alunos_sala->fetchAll(PDO::FETCH_COLUMN);
                }

                $total_alunos_sala = count($ids_alunos);

                $stmt_notas_exist = $pdo->prepare("
                    SELECT COUNT(DISTINCT aluno)
                      FROM notas
                     WHERE sala = :sala_sdp_id
                       AND ano = :ano
                       AND nota IS NOT NULL
                ");
                $stmt_notas_exist->execute([
                    ':sala_sdp_id' => $filtro_sala_id,
                    ':ano'         => $filtro_ano
                ]);
                $total_com_nota = (int) $stmt_notas_exist->fetchColumn();
            } else {
                $filtro_sala_id = 0;
            }
        }
    }
}

$url_atual_importar = 'blank.php?pagina=diario/importar_notas'
    . '&filtro_usuario=' . $filtro_usuario
    . '&filtro_celula=' . $filtro_celula
    . '&filtro_serie=' . $filtro_serie
    . '&filtro_periodo=' . $filtro_periodo
    . '&filtro_disciplina=' . $filtro_disciplina
    . '&filtro_ano=' . $filtro_ano
    . '&filtro_sala_id=' . $filtro_sala_id;

$renderizarAreaImportar = function () use (
    $filtro_usuario,
    $filtro_celula,
    $filtro_serie,
    $filtro_periodo,
    $filtro_disciplina,
    $filtros_completos,
    $filtro_sala_id,
    $filtro_ano,
    $detalhes_sala,
    $total_alunos_sala,
    $total_com_nota
): void {
    $urlVerNotas = 'blank.php?pagina=diario/notas'
        . '&filtro_usuario=' . $filtro_usuario
        . '&filtro_celula=' . $filtro_celula
        . '&filtro_serie=' . $filtro_serie
        . '&filtro_periodo=' . $filtro_periodo
        . '&filtro_disciplina=' . $filtro_disciplina
        . '&filtro_ano=' . $filtro_ano
        . '&filtro_sala_id=' . $filtro_sala_id;
?>
  <div class="importar-painel">
    <div class="importar-painel-topo">
      <h3 class="importar-painel-titulo">
        <i class="ti ti-file-text" aria-hidden="true"></i>
        Central de Importação de Notas (TXT)<?= ($filtro_sala_id > 0) ? ' · Ano ' . (int) $filtro_ano : '' ?>
        <?php if (!empty($detalhes_sala['gstp'])): ?>
          — Sala <?= e($detalhes_sala['gstp']) ?> [<?= e($detalhes_sala['sala_turno'] ?? '') ?>] · <?= e($detalhes_sala['disciplina_nome'] ?? '') ?>
        <?php endif; ?>
      </h3>
      <?php if ($filtro_sala_id > 0 && $total_alunos_sala > 0): ?>
        <span class="importar-painel-badge"><?= $total_alunos_sala ?> <?= $total_alunos_sala === 1 ? 'aluno na sala' : 'alunos na sala' ?></span>
      <?php endif; ?>
    </div>

    <div class="importar-painel-corpo">
      <?php if ($filtro_usuario <= 0): ?>
        <div class="alunos-vazio">
          Selecione o usuário (professor) e conclua os filtros para habilitar a sala e a importação de notas.
        </div>
      <?php elseif (!$filtros_completos): ?>
        <div class="alunos-vazio">
          Conclua Célula, Série, Período e Disciplina para habilitar a seleção da sala e a importação de notas.
        </div>
      <?php elseif ($filtro_sala_id <= 0): ?>
        <div class="alunos-vazio">
          Selecione uma sala específica no filtro acima para prosseguir com a importação do arquivo TXT.
        </div>
      <?php elseif ($total_alunos_sala <= 0): ?>
        <div class="alunos-vazio">
          Nenhum aluno vinculado a esta sala na tabela <b>alunos_sala</b> para o ano <?= (int) $filtro_ano ?>.
        </div>
      <?php else: ?>
        <div class="importar-box-central">
          <div class="importar-box-icone">
            <i class="ti ti-cloud-upload" aria-hidden="true"></i>
          </div>
          <h4 class="importar-box-titulo">Parâmetros Prontos para Importação</h4>
          <p class="importar-box-desc">
            A sala selecionada possui <b><?= $total_alunos_sala ?></b> aluno(s) vinculados. Envie um arquivo <b>.txt</b> separado por tabulação (TAB) contendo as colunas obrigatórias na primeira linha:
          </p>
          <div class="importar-layout-tags">
            <span class="importar-tag-col"><i class="ti ti-id" aria-hidden="true"></i> ALUNO (ID do aluno)</span>
            <span class="importar-tag-col is-opcional"><i class="ti ti-user" aria-hidden="true"></i> NOME (Opcional)</span>
            <span class="importar-tag-col"><i class="ti ti-number" aria-hidden="true"></i> MÉDIA (Nota 0 a 10)</span>
          </div>
          <button type="button" class="importar-btn-abrir" onclick="abrirModalImportacao()">
            <i class="ti ti-folder-open" aria-hidden="true"></i> Selecionar Arquivo e Importar
          </button>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($filtro_sala_id > 0 && $total_alunos_sala > 0): ?>
      <div class="importar-acoes-barra">
        <div class="importar-resumo-status">
          <span class="importar-badge-com-nota">
            <i class="ti ti-check" aria-hidden="true"></i> <?= $total_com_nota ?> com nota lançada
          </span>
          <span class="importar-badge-sem-nota">
            <i class="ti ti-clock" aria-hidden="true"></i> <?= max(0, $total_alunos_sala - $total_com_nota) ?> pendentes
          </span>
        </div>

        <div>
          <a href="<?= e($urlVerNotas) ?>" class="importar-link-notas">
            <i class="ti ti-list-check" aria-hidden="true"></i> Conferir Lançamento de Notas
          </a>
        </div>
      </div>
    <?php endif; ?>
  </div>
<?php
};

/* Resposta AJAX: painel e opções atualizadas da cascata em JSON */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }

    ob_start();
    $renderizarAreaImportar();
    $htmlArea = (string) ob_get_clean();

    $opcoesCascata = [
        'usuarios' => array_map(function ($u) {
            return ['id' => (int) $u['id'], 'label' => (string) $u['nome']];
        }, $usuarios_lista),
        'celulas' => array_map(function ($c) {
            return ['id' => (int) $c['id'], 'label' => (string) $c['descricao']];
        }, $celulas_lista),
        'series' => array_map(function ($s) {
            return ['id' => (int) $s['id'], 'label' => (string) $s['descricao']];
        }, $series_lista),
        'periodos' => array_map(function ($p) {
            return ['id' => (int) $p['id'], 'label' => (string) ($p['sigla'] . ' - ' . $p['descricao'])];
        }, $periodos_lista),
        'disciplinas' => array_map(function ($d) {
            return ['id' => (int) $d['id'], 'label' => (string) $d['nome']];
        }, $disciplinas_lista),
        'salas' => array_map(function ($sd) {
            return [
                'id'    => (int) $sd['sala_disc_id'],
                'label' => 'Sala: ' . $sd['gstp'] . ' [' . $sd['sala_turno'] . ']'
            ];
        }, $salas_dropdown),
        'anos' => array_map(function ($a) {
            return ['id' => (int) $a, 'label' => (string) $a];
        }, $anos_lista)
    ];

    echo json_encode([
        'sucesso' => true,
        'html'    => $htmlArea,
        'opcoes'  => $opcoesCascata,
        'filtros' => [
            'filtro_usuario'    => $filtro_usuario,
            'filtro_celula'     => $filtro_celula,
            'filtro_serie'      => $filtro_serie,
            'filtro_periodo'    => $filtro_periodo,
            'filtro_disciplina' => $filtro_disciplina,
            'filtro_ano'        => $filtro_ano,
            'filtro_sala_id'    => $filtro_sala_id,
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="stylesheet" href="<?= e(assetImportarNotas('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetImportarNotas('estilos/importar_notas.css')) ?>">

<script>
  window.swalAlertaScriptImport = <?= json_encode(!empty($swal_alerta) ? $swal_alerta : '', JSON_UNESCAPED_UNICODE) ?>;
</script>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Importação de notas</span>
</nav>

<section class="card alunos-card">
  <div class="importar-toolbar">
    <div class="importar-toolbar-titulo">
      <div class="card-title">Importação de Notas (TXT)</div>
      <div class="card-note" id="subtituloAnoImportar">Importação em lote por sala, disciplina e aluno · Ano <?= (int) $filtro_ano ?></div>
    </div>

    <form id="formImportarNotas" method="POST" action="<?= e($url_atual_importar) ?>" class="importar-filtros-form">
      <div class="importar-filtros-linha importar-filtros-linha-superior">
        <label class="importar-select-campo <?= ($usuario_eh_prof) ? 'is-locked' : '' ?>">
          <i class="ti ti-user-check" aria-hidden="true"></i>
          <select name="filtro_usuario"
                  id="filtro_usuario"
                  class="<?= ($usuario_eh_prof) ? 'select-locked' : '' ?>"
                  <?= ($usuario_eh_prof) ? 'disabled' : '' ?>
                  aria-label="1. Usuário">
            <?php if (!$usuario_eh_prof): ?>
              <option value="">-- 1. Usuário (Professor) --</option>
            <?php endif; ?>
            <?php foreach ($usuarios_lista as $usr):
                $usrId = (int) $usr['id'];
            ?>
              <option value="<?= $usrId ?>" <?= ($filtro_usuario === $usrId) ? 'selected' : '' ?>>
                <?= e($usr['nome']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="importar-select-campo <?= ($filtro_usuario <= 0) ? 'is-disabled' : '' ?>">
          <i class="ti ti-layout-grid" aria-hidden="true"></i>
          <select name="filtro_celula"
                  id="filtro_celula"
                  class="<?= ($filtro_usuario <= 0) ? 'select-disabled' : '' ?>"
                  <?= ($filtro_usuario <= 0) ? 'disabled' : '' ?>
                  aria-label="2. Célula">
            <option value=""><?= ($filtro_usuario <= 0) ? '-- Aguardando Usuário --' : '-- 2. Célula --' ?></option>
            <?php foreach ($celulas_lista as $cel):
                $celId = (int) $cel['id'];
            ?>
              <option value="<?= $celId ?>" <?= ($filtro_celula === $celId) ? 'selected' : '' ?>>
                <?= e($cel['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="importar-select-campo <?= ($filtro_celula <= 0) ? 'is-disabled' : '' ?>">
          <i class="ti ti-school" aria-hidden="true"></i>
          <select name="filtro_serie"
                  id="filtro_serie"
                  class="<?= ($filtro_celula <= 0) ? 'select-disabled' : '' ?>"
                  <?= ($filtro_celula <= 0) ? 'disabled' : '' ?>
                  aria-label="3. Série">
            <option value=""><?= ($filtro_celula <= 0) ? '-- Aguardando Célula --' : '-- 3. Série --' ?></option>
            <?php foreach ($series_lista as $ser):
                $serId = (int) $ser['id'];
            ?>
              <option value="<?= $serId ?>" <?= ($filtro_serie === $serId) ? 'selected' : '' ?>>
                <?= e($ser['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="importar-select-campo <?= ($filtro_serie <= 0) ? 'is-disabled' : '' ?>">
          <i class="ti ti-calendar-event" aria-hidden="true"></i>
          <select name="filtro_periodo"
                  id="filtro_periodo"
                  class="<?= ($filtro_serie <= 0) ? 'select-disabled' : '' ?>"
                  <?= ($filtro_serie <= 0) ? 'disabled' : '' ?>
                  aria-label="4. Período">
            <option value=""><?= ($filtro_serie <= 0) ? '-- Aguardando Série --' : '-- 4. Período --' ?></option>
            <?php foreach ($periodos_lista as $per):
                $perId = (int) $per['id'];
            ?>
              <option value="<?= $perId ?>" <?= ($filtro_periodo === $perId) ? 'selected' : '' ?>>
                <?= e($per['sigla'] . ' - ' . $per['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>

      <div class="importar-filtros-linha importar-filtros-linha-inferior">
        <label class="importar-select-campo <?= ($filtro_periodo <= 0) ? 'is-disabled' : '' ?>">
          <i class="ti ti-book-2" aria-hidden="true"></i>
          <select name="filtro_disciplina"
                  id="filtro_disciplina"
                  class="<?= ($filtro_periodo <= 0) ? 'select-disabled' : '' ?>"
                  <?= ($filtro_periodo <= 0) ? 'disabled' : '' ?>
                  aria-label="5. Disciplina">
            <option value=""><?= ($filtro_periodo <= 0) ? '-- Aguardando Período --' : '-- 5. Disciplina --' ?></option>
            <?php foreach ($disciplinas_lista as $disc):
                $discId = (int) $disc['id'];
            ?>
              <option value="<?= $discId ?>" <?= ($filtro_disciplina === $discId) ? 'selected' : '' ?>>
                <?= e($disc['nome']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="importar-select-campo importar-select-ano <?= (!$filtros_completos) ? 'is-disabled' : '' ?>">
          <i class="ti ti-calendar" aria-hidden="true"></i>
          <select name="select_ano_visivel"
                  id="filtro_ano"
                  data-ano-padrao="<?= $ano_padrao ?>"
                  class="<?= (!$filtros_completos) ? 'select-disabled' : '' ?>"
                  <?= (!$filtros_completos) ? 'disabled' : '' ?>
                  aria-label="Ano">
            <?php if (!$filtros_completos): ?>
              <option value=""><?= $ano_padrao ?></option>
            <?php else: ?>
              <?php foreach ($anos_lista as $ano_item):
                  $anoInt = (int) $ano_item;
              ?>
                <option value="<?= $anoInt ?>" <?= ($filtro_ano === $anoInt) ? 'selected' : '' ?>>
                  <?= $anoInt ?>
                </option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
        </label>

        <label class="importar-select-campo importar-select-sala <?= (!$filtros_completos) ? 'is-disabled' : '' ?>">
          <i class="ti ti-door" aria-hidden="true"></i>
          <select name="select_sala_id"
                  id="filtro_sala_id"
                  class="<?= (!$filtros_completos) ? 'select-disabled' : '' ?>"
                  <?= (!$filtros_completos) ? 'disabled' : '' ?>
                  aria-label="6. Sala Específica">
            <?php if (!$filtros_completos): ?>
              <option value="">-- 6. Sala Específica --</option>
            <?php else: ?>
              <option value="">-- 6. Escolha a Sala --</option>
              <?php foreach ($salas_dropdown as $sd):
                  $sdId = (int) $sd['sala_disc_id'];
              ?>
                <option value="<?= $sdId ?>" <?= ($filtro_sala_id === $sdId) ? 'selected' : '' ?>>
                  Sala: <?= e($sd['gstp']) ?> [<?= e($sd['sala_turno']) ?>]
                </option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
        </label>

        <?php if ($filtro_usuario > 0 || $filtro_celula > 0 || $filtro_serie > 0 || $filtro_periodo > 0 || $filtro_disciplina > 0 || $filtro_sala_id > 0 || $filtro_ano !== $ano_padrao): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/importar_notas">Limpar</a>
        <?php endif; ?>
      </div>

      <div id="areaResultadosImportar">
        <?php $renderizarAreaImportar(); ?>
      </div>
    </form>
  </div>
</section>

<script src="<?= e(assetImportarNotas('scripts/importar_notas.js')) ?>"></script>