<?php
// Validação de segurança
if (!defined('DENTRO_DO_DEMAS') && !defined('DENTRO_DO_SISTEMA')) {
    // header("Location: ../../blank.php?pagina=diario/ministrados_over");
    // exit();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Conexão com o banco de dados
if (!isset($pdo)) {
    if (file_exists(__DIR__ . '/../../includes/conexao.php')) {
        require_once __DIR__ . '/../../includes/conexao.php';
    } elseif (file_exists('includes/conexao.php')) {
        require_once 'includes/conexao.php';
    }
}

if (!function_exists('eMin')) {
    function eMin($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetMinOver')) {
    function assetMinOver(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

$rota_pagina_atual = 'blank.php?pagina=diario/ministrados_over';
$professor_logado_id = intval($_SESSION['id'] ?? $_SESSION['usuario_id'] ?? $_SESSION['prof_id'] ?? $_SESSION['professor_id'] ?? 0);

$swal_config = null;
$swal_redirecionar_url = '';

// Filtros GET principais recebidos via Querystring
$filtro_celula     = intval($_GET['filtro_celula'] ?? 0);
$filtro_serie      = intval($_GET['filtro_serie'] ?? 0);
$filtro_periodo    = intval($_GET['filtro_periodo'] ?? 0);
$filtro_disciplina = intval($_GET['filtro_disciplina'] ?? 0);
$filtro_sala_id    = intval($_GET['filtro_sala_id'] ?? 0);

// Processamento de exclusão de um conteúdo ministrado específico
if (isset($_GET['acao_excluir_ministrado']) && $_GET['acao_excluir_ministrado'] == '1' && isset($_GET['id_excluir_min']) && isset($pdo)) {
    $id_excluir_min = intval($_GET['id_excluir_min']);
    try {
        $stmt_val_min = $pdo->prepare("SELECT id FROM ministrados WHERE id = :id AND professor = :prof_id");
        $stmt_val_min->execute([':id' => $id_excluir_min, ':prof_id' => $professor_logado_id]);
        if ($stmt_val_min->fetch()) {
            $stmt_del_min = $pdo->prepare("DELETE FROM ministrados WHERE id = :id AND professor = :prof_id");
            $stmt_del_min->execute([':id' => $id_excluir_min, ':prof_id' => $professor_logado_id]);

            $swal_redirecionar_url = "{$rota_pagina_atual}&filtro_celula={$filtro_celula}&filtro_serie={$filtro_serie}&filtro_periodo={$filtro_periodo}&filtro_disciplina={$filtro_disciplina}&filtro_sala_id={$filtro_sala_id}&abrir_modal=1";

            $swal_config = [
                'icon'              => 'success',
                'title'             => 'Excluído!',
                'mensagem'          => 'Conteúdo ministrado removido com sucesso!',
                'timer'             => 1500,
                'showConfirmButton' => false
            ];
        } else {
            throw new Exception("Você não tem permissão para excluir este registro ou ele não existe.");
        }
    } catch (Exception $e) {
        $swal_config = [
            'icon'     => 'error',
            'title'    => 'Erro!',
            'mensagem' => 'Erro ao excluir o registro: ' . $e->getMessage()
        ];
    }
}

// Processamento do salvamento do vínculo via Drag and Drop (Múltiplos conteúdos por dia)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_salvar_vinculo']) && isset($pdo)) {
    $sala_selecionada = intval($_POST['filtro_sala_id'] ?? 0);
    $associacoes_drag = $_POST['associacao_dia_conteudo'] ?? [];

    if ($sala_selecionada > 0 && $filtro_periodo > 0 && $filtro_disciplina > 0 && !empty($associacoes_drag) && $professor_logado_id > 0) {
        try {
            $pdo->beginTransaction();

            $stmt_dados_post = $pdo->prepare("
                SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.sala as sala_fk, s.turno
                FROM sala_disc_prof sdp
                INNER JOIN salas s ON sdp.sala = s.id
                WHERE sdp.id = :sdp_id AND sdp.professor = :prof_id
            ");
            $stmt_dados_post->execute([':sdp_id' => $sala_selecionada, ':prof_id' => $professor_logado_id]);
            $res_dados_post = $stmt_dados_post->fetch(PDO::FETCH_ASSOC);

            if (!$res_dados_post) {
                throw new Exception("Vínculo da sala selecionada não encontrado.");
            }

            $post_professor  = $res_dados_post['professor'];
            $post_disciplina = $res_dados_post['disciplina'];
            $post_periodo    = $res_dados_post['periodo'];
            $post_sala_fk    = $sala_selecionada;

            $stmt_ins = $pdo->prepare("INSERT INTO ministrados (conteudo, professor, sala, periodo, disciplina, dia) VALUES (:conteudo, :professor, :sala, :periodo, :disciplina, :dia)");

            $total_inseridos = 0;

            foreach ($associacoes_drag as $horario_id => $previstos_ids_array) {
                $horario_id = intval($horario_id);
                if ($horario_id <= 0 || empty($previstos_ids_array)) {
                    continue;
                }

                $textos_conteudos = [];
                foreach ($previstos_ids_array as $prev_id) {
                    $prev_id = intval($prev_id);
                    if ($prev_id > 0) {
                        $stmt_cp = $pdo->prepare("SELECT Conteudo FROM previstos WHERE id = :id AND Professor = :prof");
                        $stmt_cp->execute([':id' => $prev_id, ':prof' => $professor_logado_id]);
                        $prev_data = $stmt_cp->fetch(PDO::FETCH_ASSOC);
                        if ($prev_data) {
                            $textos_conteudos[] = $prev_data['Conteudo'];
                        }
                    }
                }

                if (empty($textos_conteudos)) {
                    continue;
                }

                $texto_unido_blocos = implode(' / ', $textos_conteudos);

                $stmt_hp = $pdo->prepare("SELECT dia, aula, turno FROM horario_professor WHERE id = :id");
                $stmt_hp->execute([':id' => $horario_id]);
                $hp_data = $stmt_hp->fetch(PDO::FETCH_ASSOC);

                $data_original = $hp_data['dia'] ?? '';
                $data_formatada = !empty($data_original) ? date('d/m', strtotime($data_original)) : '';
                $aula_txt = $hp_data['aula'] ?? '';

                $texto_final = "{$data_formatada} | Aula: {$aula_txt} | " . $texto_unido_blocos;

                $stmt_ins->execute([
                    ':conteudo'   => $texto_final,
                    ':professor'  => $post_professor,
                    ':sala'       => $post_sala_fk,
                    ':periodo'    => $post_periodo,
                    ':disciplina' => $post_disciplina,
                    ':dia'        => !empty($data_original) ? $data_original : null
                ]);

                $total_inseridos++;
            }

            $pdo->commit();

            $swal_redirecionar_url = "{$rota_pagina_atual}&filtro_celula={$filtro_celula}&filtro_serie={$filtro_serie}&filtro_periodo={$filtro_periodo}&filtro_disciplina={$filtro_disciplina}&filtro_sala_id={$filtro_sala_id}";
            $swal_config = [
                'icon'              => 'success',
                'title'             => 'Sucesso!',
                'mensagem'          => "{$total_inseridos} registros gravados com sucesso!",
                'timer'             => 2000,
                'showConfirmButton' => false
            ];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $swal_config = [
                'icon'     => 'error',
                'title'    => 'Erro!',
                'mensagem' => 'Erro ao gravar os dados: ' . $e->getMessage()
            ];
        }
    } else {
        $swal_config = [
            'icon'     => 'warning',
            'title'    => 'Atenção!',
            'mensagem' => 'Selecione a sala e arraste ao menos um conteúdo para uma data.'
        ];
    }
}

$celulas_lista = [];
$series_lista = [];
$periodos_lista = [];
$disciplinas_lista = [];
$salas_dropdown = [];
$dias_lista = [];
$previstos_lista = [];
$dias_ja_lancados = [];
$conteudos_ministrados_lista = [];
$detalhes_cabecalho_modal = [];

$filtros_completos = false;

if (isset($pdo) && $professor_logado_id > 0) {
    $celulas_lista = $pdo->query("SELECT id, descricao FROM celulas ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);

    if ($filtro_celula > 0) {
        $stmt_ser = $pdo->prepare("SELECT id, descricao FROM series WHERE celula = :celula_id ORDER BY descricao ASC");
        $stmt_ser->execute([':celula_id' => $filtro_celula]);
        $series_lista = $stmt_ser->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_serie = 0;
        $filtro_periodo = 0;
        $filtro_disciplina = 0;
        $filtro_sala_id = 0;
    }

    if ($filtro_celula > 0 && $filtro_serie > 0) {
        $periodos_lista = $pdo->query("SELECT id, descricao, sigla, ano, dtainicio, dtafim FROM periodos ORDER BY ano DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_periodo = 0;
        $filtro_disciplina = 0;
        $filtro_sala_id = 0;
    }

    if ($filtro_celula > 0 && $filtro_serie > 0 && $filtro_periodo > 0) {
        $sql_disc = "SELECT DISTINCT d.id, d.nome
                     FROM sala_disc_prof sdp
                     INNER JOIN disciplinas d ON sdp.disciplina = d.id
                     INNER JOIN salas s ON sdp.sala = s.id
                     WHERE sdp.professor = :prof_id
                       AND sdp.periodo = :periodo_id
                       AND s.celula = :celula_id
                       AND s.serie = :serie_id
                     ORDER BY d.nome ASC";
        $stmt_disc = $pdo->prepare($sql_disc);
        $stmt_disc->execute([
            ':prof_id'    => $professor_logado_id,
            ':periodo_id' => $filtro_periodo,
            ':celula_id'  => $filtro_celula,
            ':serie_id'   => $filtro_serie
        ]);
        $disciplinas_lista = $stmt_disc->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_disciplina = 0;
        $filtro_sala_id = 0;
    }

    if ($filtro_celula > 0 && $filtro_serie > 0 && $filtro_periodo > 0 && $filtro_disciplina > 0) {
        $filtros_completos = true;

        $sql_salas = "SELECT sdp.id as sala_disc_id, s.id as sala_id_tabela, s.gstp, s.turno as sala_turno, d.nome as disc_nome, p.sigla as per_sigla
                      FROM sala_disc_prof sdp
                      INNER JOIN salas s ON sdp.sala = s.id
                      INNER JOIN disciplinas d ON sdp.disciplina = d.id
                      INNER JOIN periodos p ON sdp.periodo = p.id
                      WHERE sdp.professor = :prof_id
                        AND sdp.periodo = :p_per
                        AND sdp.disciplina = :p_disc
                        AND s.celula = :p_cel
                        AND s.serie = :p_ser";

        $stmt_sd = $pdo->prepare($sql_salas);
        $stmt_sd->execute([
            ':prof_id' => $professor_logado_id,
            ':p_per'   => $filtro_periodo,
            ':p_disc'  => $filtro_disciplina,
            ':p_cel'   => $filtro_celula,
            ':p_ser'   => $filtro_serie
        ]);
        $salas_dropdown = $stmt_sd->fetchAll(PDO::FETCH_ASSOC);

        $sql_prev = "SELECT pr.id, pr.Conteudo
                     FROM previstos pr
                     WHERE pr.Professor = :prof_id
                       AND pr.Periodo = :per_id
                       AND pr.Disciplina = :disc_id
                       AND pr.Serie = :ser_id";
        $stmt_pr = $pdo->prepare($sql_prev);
        $stmt_pr->execute([
            ':prof_id' => $professor_logado_id,
            ':per_id'  => $filtro_periodo,
            ':disc_id' => $filtro_disciplina,
            ':ser_id'  => $filtro_serie
        ]);
        $previstos_lista = $stmt_pr->fetchAll(PDO::FETCH_ASSOC);

        if ($filtro_sala_id > 0) {
            $stmt_detalhes_sala = $pdo->prepare("
                SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.sala as sala_fk, s.id as sala_id_tabela, s.gstp, s.turno, d.nome as disciplina_nome, p.descricao as periodo_descricao, p.dtainicio, p.dtafim
                FROM sala_disc_prof sdp
                INNER JOIN salas s ON sdp.sala = s.id
                INNER JOIN disciplinas d ON sdp.disciplina = d.id
                INNER JOIN periodos p ON sdp.periodo = p.id
                WHERE sdp.id = :sdp_id AND sdp.professor = :prof_id
            ");
            $stmt_detalhes_sala->execute([':sdp_id' => $filtro_sala_id, ':prof_id' => $professor_logado_id]);
            $dados_vinculo = $stmt_detalhes_sala->fetch(PDO::FETCH_ASSOC);

            if ($dados_vinculo) {
                $detalhes_cabecalho_modal = $dados_vinculo;
                $param_sala_fk    = $dados_vinculo['sala_fk'];
                $param_turno      = $dados_vinculo['turno'];
                $param_sala_disc  = $filtro_sala_id;

                $sql_hp = "SELECT hp.id, hp.sala_id, hp.aula, hp.turno, hp.dia, hp.situacao
                           FROM horario_professor hp
                           WHERE hp.sala_id = :sala_id";

                $params_hp = [':sala_id' => $param_sala_fk];

                if (!empty($param_turno)) {
                    $sql_hp .= " AND hp.turno = :turno_sala";
                    $params_hp[':turno_sala'] = $param_turno;
                }

                $sql_hp .= " ORDER BY hp.dia ASC, hp.aula ASC";

                $stmt_dias = $pdo->prepare($sql_hp);
                $stmt_dias->execute($params_hp);
                $dias_lista = $stmt_dias->fetchAll(PDO::FETCH_ASSOC);

                $stmt_lanc = $pdo->prepare("
                    SELECT DISTINCT dia
                    FROM ministrados
                    WHERE sala = :sala
                      AND professor = :prof
                      AND periodo = :per
                      AND disciplina = :disc
                      AND dia IS NOT NULL
                ");
                $stmt_lanc->execute([
                    ':sala' => $param_sala_disc,
                    ':prof' => $professor_logado_id,
                    ':per'  => $filtro_periodo,
                    ':disc' => $filtro_disciplina
                ]);

                $dias_ja_lancados_brutos = $stmt_lanc->fetchAll(PDO::FETCH_COLUMN);
                foreach ($dias_ja_lancados_brutos as $data_banco) {
                    if (!empty($data_banco)) {
                        $dias_ja_lancados[] = date('Y-m-d', strtotime($data_banco));
                    }
                }

                $stmt_min_modal = $pdo->prepare("
                    SELECT id, dia, conteudo
                    FROM ministrados
                    WHERE sala = :sala
                      AND professor = :prof
                      AND periodo = :per
                      AND disciplina = :disc
                    ORDER BY dia DESC, id DESC
                ");
                $stmt_min_modal->execute([
                    ':sala'  => $param_sala_disc,
                    ':prof'  => $professor_logado_id,
                    ':per'   => $filtro_periodo,
                    ':disc'  => $filtro_disciplina
                ]);
                $conteudos_ministrados_lista = $stmt_min_modal->fetchAll(PDO::FETCH_ASSOC);
            }
        }
    }
}

$urlFormOver = "{$rota_pagina_atual}&filtro_celula={$filtro_celula}&filtro_serie={$filtro_serie}&filtro_periodo={$filtro_periodo}&filtro_disciplina={$filtro_disciplina}&filtro_sala_id={$filtro_sala_id}";
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="stylesheet" href="<?= eMin(assetMinOver('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= eMin(assetMinOver('estilos/ministrados_over.css')) ?>">

<div id="ministrados-page-config"
     data-swal-config="<?= $swal_config !== null ? eMin(json_encode($swal_config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) : '' ?>"
     data-swal-redirect="<?= eMin($swal_redirecionar_url) ?>"></div>

<div id="loading-overlay">
  <div class="spinner-filtro"></div>
</div>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">ministrados_over</span>
</nav>

<form id="formAtribuicao" method="POST" action="<?= eMin($urlFormOver) ?>">
  <input type="hidden" name="acao_salvar_vinculo" value="1">
  <input type="hidden" name="filtro_sala_id" value="<?= (int) $filtro_sala_id ?>">

  <section class="card alunos-card">
    <div class="min-toolbar">
      <div class="min-toolbar-titulo">
        <div class="card-title">Atribuição de Aulas (Múltiplos por Data)</div>
        <div class="card-note">Vínculo de horários e conteúdos por sala</div>
      </div>

      <div class="min-toolbar-controles">
        <div class="min-busca-form">
          <label class="min-select-campo">
            <i class="ti ti-layout-grid" aria-hidden="true"></i>
            <select name="filtro_celula" id="filtro_celula" aria-label="1. Célula" onchange="aplicarFiltro('celula')">
              <option value="0">-- 1. Célula --</option>
              <?php foreach ($celulas_lista as $cel): ?>
                <option value="<?= (int) $cel['id'] ?>" <?= ($filtro_celula == $cel['id']) ? 'selected' : '' ?>><?= eMin($cel['descricao']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="min-select-campo <?= ($filtro_celula <= 0) ? 'is-disabled' : '' ?>">
            <i class="ti ti-school" aria-hidden="true"></i>
            <select name="filtro_serie" id="filtro_serie" aria-label="2. Série" <?= ($filtro_celula <= 0) ? 'disabled' : '' ?> onchange="aplicarFiltro('serie')">
              <option value="0">-- 2. Série --</option>
              <?php foreach ($series_lista as $ser): ?>
                <option value="<?= (int) $ser['id'] ?>" <?= ($filtro_serie == $ser['id']) ? 'selected' : '' ?>><?= eMin($ser['descricao']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="min-select-campo <?= ($filtro_serie <= 0) ? 'is-disabled' : '' ?>">
            <i class="ti ti-calendar-event" aria-hidden="true"></i>
            <select name="filtro_periodo" id="filtro_periodo" aria-label="3. Período" <?= ($filtro_serie <= 0) ? 'disabled' : '' ?> onchange="aplicarFiltro('periodo')">
              <option value="0">-- 3. Período --</option>
              <?php foreach ($periodos_lista as $per): ?>
                <option value="<?= (int) $per['id'] ?>" <?= ($filtro_periodo == $per['id']) ? 'selected' : '' ?>><?= eMin($per['sigla'] . ' - ' . $per['descricao']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="min-select-campo <?= ($filtro_periodo <= 0) ? 'is-disabled' : '' ?>">
            <i class="ti ti-book-2" aria-hidden="true"></i>
            <select name="filtro_disciplina" id="filtro_disciplina" aria-label="4. Disciplina" <?= ($filtro_periodo <= 0) ? 'disabled' : '' ?> onchange="aplicarFiltro('disciplina')">
              <option value="0">-- 4. Disciplina --</option>
              <?php foreach ($disciplinas_lista as $disc): ?>
                <option value="<?= (int) $disc['id'] ?>" <?= ($filtro_disciplina == $disc['id']) ? 'selected' : '' ?>><?= eMin($disc['nome']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>

          <a href="<?= eMin($rota_pagina_atual) ?>" class="btn-ghost alunos-limpar">
            <i class="ti ti-eraser" aria-hidden="true"></i>Limpar
          </a>
        </div>
      </div>
    </div>

    <div class="min-sala-bar">
      <span class="min-sala-label">
        <i class="ti ti-building" aria-hidden="true"></i>
        5. Sala Específica (Turno):
      </span>

      <label class="min-select-campo min-sala-select-wrap <?= (!$filtros_completos) ? 'is-disabled' : '' ?>">
        <i class="ti ti-door" aria-hidden="true"></i>
        <select name="select_sala_id" id="filtro_sala_id" aria-label="5. Sala Específica" <?= (!$filtros_completos) ? 'disabled' : '' ?> onchange="aplicarFiltroSala(this.value)">
          <option value="0">-- 5. Sala Específica --</option>
          <?php if ($filtros_completos): ?>
            <?php foreach ($salas_dropdown as $sd): ?>
              <option value="<?= (int) $sd['sala_disc_id'] ?>" <?= ($filtro_sala_id == $sd['sala_disc_id']) ? 'selected' : '' ?>>
                Sala (GSTP): <?= eMin($sd['gstp']) ?> — Turno: [<?= eMin($sd['sala_turno']) ?>] — <?= eMin($sd['disc_nome']) ?> (<?= eMin($sd['per_sigla']) ?>)
              </option>
            <?php endforeach; ?>
          <?php endif; ?>
        </select>
      </label>

      <?php if ($filtro_sala_id > 0): ?>
        <button type="button" class="btn-primary" id="btnVerConteudosLancados" onclick="abrirModalConteudos()">
          <i class="ti ti-list-details" aria-hidden="true"></i>Ver Conteúdos Lançados
        </button>
      <?php else: ?>
        <button type="button" class="btn-primary" id="btnVerConteudosLancados" style="opacity: 0.6;" onclick="alertaPadrao({ icon: 'info', title: 'Atenção', mensagem: 'Selecione uma sala válida para visualizar os conteúdos lançados.' });">
          <i class="ti ti-list-details" aria-hidden="true"></i>Ver Conteúdos Lançados
        </button>
      <?php endif; ?>
    </div>

    <div class="min-paineis-grid">
      <article class="min-painel-box">
        <div class="min-painel-topo">
          <h3 class="min-painel-titulo">
            <i class="ti ti-calendar-time" aria-hidden="true"></i>
            Datas / Horários da Sala
          </h3>
          <span class="min-painel-badge"><?= count($dias_lista) ?> horários</span>
        </div>

        <div class="min-painel-corpo" id="painel-datas">
          <?php if (!$filtros_completos): ?>
            <div class="min-estado-vazio">
              <i class="ti ti-info-circle" aria-hidden="true"></i>
              <span>Selecione Célula, Série, Período e Disciplina para habilitar a listagem.</span>
            </div>
          <?php elseif ($filtro_sala_id <= 0): ?>
            <div class="min-estado-vazio">
              <i class="ti ti-arrow-up" aria-hidden="true"></i>
              <span>Selecione uma sala no passo 5 para exibir os dias de aula correspondentes.</span>
            </div>
          <?php elseif (empty($dias_lista)): ?>
            <div class="min-estado-vazio">
              <i class="ti ti-calendar-off" aria-hidden="true"></i>
              <span>Nenhum registro de horário encontrado para esta sala e turno.</span>
            </div>
          <?php else: ?>
            <?php foreach ($dias_lista as $hp):
              $data_atual = $hp['dia'] ?? '';
              $data_formatada_comparacao = !empty($data_atual) ? date('Y-m-d', strtotime($data_atual)) : '';

              $ja_tem_lancamento = (!empty($data_formatada_comparacao) && in_array($data_formatada_comparacao, $dias_ja_lancados));
              $is_feriado_recesso = (stripos($hp['situacao'] ?? '', 'feriado') !== false || stripos($hp['situacao'] ?? '', 'recesso') !== false);
              $bloqueado = ($ja_tem_lancamento || $is_feriado_recesso);
            ?>
              <div class="card-data <?= $bloqueado ? 'ja-lancado' : 'drop-zone' ?>"
                   data-horario-id="<?= (int) $hp['id'] ?>"
                   <?php if (!$bloqueado): ?>
                     ondragover="permitirDrop(event)"
                     ondragenter="entrarDrop(event)"
                     ondragleave="sairDrop(event)"
                     ondrop="soltarConteudo(event, this)"
                   <?php endif; ?>>
                <div class="card-data-topo">
                  <div>
                    <strong><?= !empty($data_atual) ? date('d/m/Y', strtotime($data_atual)) : '--/--/----' ?></strong>
                    <span class="min-aula-pill">Aula: <?= eMin($hp['aula']) ?></span>
                    <span class="min-turno-txt">(Turno: <?= eMin($hp['turno']) ?>)</span>
                  </div>
                  <div>
                    <?php if ($ja_tem_lancamento): ?>
                      <span class="min-status-aviso">[Já lançado]</span>
                    <?php elseif ($is_feriado_recesso): ?>
                      <span class="min-status-aviso">[<?= eMin($hp['situacao']) ?>]</span>
                    <?php elseif (!empty($hp['situacao'])): ?>
                      <span class="min-status-muted">[<?= eMin($hp['situacao']) ?>]</span>
                    <?php else: ?>
                      <span class="min-soltar-dica"><i class="ti ti-arrow-left" aria-hidden="true"></i> Solte aqui</span>
                    <?php endif; ?>
                  </div>
                </div>
                <div class="container-vinculo-slot"></div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </article>

      <article class="min-painel-box">
        <div class="min-painel-topo">
          <h3 class="min-painel-titulo">
            <i class="ti ti-book" aria-hidden="true"></i>
            Conteúdos Previstos
          </h3>
          <span class="min-painel-badge"><?= count($previstos_lista) ?> previstos</span>
        </div>

        <div class="min-painel-corpo" id="painel-conteudos">
          <?php if (!$filtros_completos): ?>
            <div class="min-estado-vazio">
              <i class="ti ti-filter" aria-hidden="true"></i>
              <span>Selecione Célula, Série, Período e Disciplina para listar os conteúdos previstos.</span>
            </div>
          <?php elseif (empty($previstos_lista)): ?>
            <div class="min-estado-vazio">
              <i class="ti ti-book-off" aria-hidden="true"></i>
              <span>Nenhum conteúdo previsto encontrado para esta combinação.</span>
            </div>
          <?php else: ?>
            <?php foreach ($previstos_lista as $pr): ?>
              <div class="card-conteudo"
                   draggable="true"
                   ondragstart="iniciarArraste(event)"
                   data-previsto-id="<?= (int) $pr['id'] ?>"
                   data-conteudo-texto="<?= eMin($pr['Conteudo']) ?>">
                <i class="ti ti-grip-vertical" aria-hidden="true" style="color: #94a3b8; margin-right: 6px;"></i>
                <?= nl2br(eMin($pr['Conteudo'])) ?>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </article>
    </div>

    <div class="min-rodape-acoes">
      <?php if ($filtros_completos && $filtro_sala_id > 0 && !empty($dias_lista) && !empty($previstos_lista)): ?>
        <button type="submit" class="btn-primary" id="btnSalvarAtribuicaoOver">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Salvar Atribuição nos Ministrados
        </button>
      <?php else: ?>
        <button type="button" class="btn-primary" id="btnSalvarAtribuicaoOver" style="opacity: 0.6;" onclick="alertaPadrao({ icon: 'info', title: 'Atenção', mensagem: 'Conclua a seleção de todos os filtros e escolha uma sala para prosseguir.' });">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Salvar Atribuição nos Ministrados
        </button>
      <?php endif; ?>
    </div>
  </section>
</form>

<div id="modalConteudosMinistrados" class="aluno-overlay" role="dialog" aria-modal="true" aria-labelledby="modalMinistradosTitulo" hidden style="display: none;">
  <div class="aluno-dialog min-modal-dialog" tabindex="-1">
    <div class="aluno-head">
      <h3>
        <i class="ti ti-list-details" aria-hidden="true"></i>
        <span id="modalMinistradosTitulo">Conteúdos Ministrados Lançados</span>
      </h3>
      <button type="button" class="aluno-fechar" data-fechar-modal aria-label="Fechar">
        <i class="ti ti-x" aria-hidden="true"></i>
      </button>
    </div>

    <div class="aluno-body">
      <?php if (!empty($detalhes_cabecalho_modal)):
        $dt_inicio_fmt = !empty($detalhes_cabecalho_modal['dtainicio']) ? date('d/m/Y', strtotime($detalhes_cabecalho_modal['dtainicio'])) : '--/--/----';
        $dt_fim_fmt   = !empty($detalhes_cabecalho_modal['dtafim']) ? date('d/m/Y', strtotime($detalhes_cabecalho_modal['dtafim'])) : '--/--/----';
      ?>
        <div class="min-modal-info-box">
          <div class="min-modal-info-item">
            <i class="ti ti-building" aria-hidden="true"></i>
            <span><strong>Sala (GSTP):</strong> <?= eMin($detalhes_cabecalho_modal['gstp']) ?></span>
          </div>
          <div class="min-modal-info-item">
            <i class="ti ti-book-2" aria-hidden="true"></i>
            <span><strong>Disciplina:</strong> <?= eMin($detalhes_cabecalho_modal['disciplina_nome']) ?></span>
          </div>
          <div class="min-modal-info-item">
            <i class="ti ti-clock" aria-hidden="true"></i>
            <span><strong>Turno:</strong> <?= eMin($detalhes_cabecalho_modal['turno']) ?></span>
          </div>
          <div class="min-modal-info-item">
            <i class="ti ti-calendar-check" aria-hidden="true"></i>
            <span><strong>Período:</strong> <?= eMin($detalhes_cabecalho_modal['periodo_descricao']) ?> (<?= $dt_inicio_fmt ?> até <?= $dt_fim_fmt ?>)</span>
          </div>
        </div>
      <?php endif; ?>

      <?php if (empty($conteudos_ministrados_lista)): ?>
        <div class="alunos-vazio">Nenhum conteúdo lançado por você para esta sala, disciplina e período até o momento.</div>
      <?php else:
        $total_aulas = count($conteudos_ministrados_lista);
        $total_minutos = $total_aulas * 50;
        $total_horas = (int) floor($total_minutos / 60);
        $minutos_restantes = $total_minutos % 60;
      ?>
        <div class="min-modal-resumo-horas">
          <span><i class="ti ti-clock-hour-4" aria-hidden="true"></i> Total de Aulas Ministradas: <strong><?= $total_aulas ?></strong> (<?= $total_minutos ?> minutos)</span>
          <span class="min-horas-badge"><?= $total_horas ?> horas e <?= $minutos_restantes ?> minutos</span>
        </div>

        <ul class="min-lista-lancados">
          <?php foreach ($conteudos_ministrados_lista as $cm):
            $data_ministrada = !empty($cm['dia']) ? date('d/m/Y', strtotime($cm['dia'])) : '--/--/----';
          ?>
            <li class="min-lancado-item">
              <span class="min-lancado-data"><?= $data_ministrada ?></span>
              <div class="min-lancado-texto"><?= nl2br(eMin($cm['conteudo'])) ?></div>
              <button type="button" class="btn-excluir-ministrado" onclick="confirmarExclusaoMinistrado(<?= (int) $cm['id'] ?>)" title="Excluir este conteúdo lançado">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>

    <div class="aluno-foot">
      <button type="button" class="btn-ghost" data-fechar-modal>Fechar</button>
    </div>
  </div>
</div>

<script src="<?= eMin(assetMinOver('scripts/ministrados_over.js')) ?>?v=<?= time() ?>"></script>