<?php
/**
 * PRISMA - Frente do Diário (Conteúdos Ministrados + Carga Horária) em PDF A4 Paisagem
 * Caminho: /prisma/paginas/diario/frente.php (blank.php?pagina=diario/frente)
 * Assets:  /prisma/estilos/frente.css  |  /prisma/scripts/frente.js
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

if (!function_exists('assetFrente')) {
    function assetFrente(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('frAssetVersionado')) {
    /**
     * URL do asset com ?v=timestamp do arquivo (evita cache antigo após alterações).
     * Os arquivos ficam em /prisma/estilos e /prisma/scripts (dois níveis acima de /prisma/paginas/diario).
     */
    function frAssetVersionado(string $caminhoRelativo): string {
        $url   = assetFrente($caminhoRelativo);
        $fs    = __DIR__ . '/../../' . ltrim($caminhoRelativo, '/');
        $mtime = is_file($fs) ? (int) @filemtime($fs) : 0;
        if ($mtime > 0) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . 'v=' . $mtime;
        }
        return $url;
    }
}

if (!function_exists('frIdUsuarioLogado')) {
    function frIdUsuarioLogado(): int {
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

if (!function_exists('frColunasFuncao')) {
    /** Colunas de texto da tabela funcoes (para detectar "professor" independentemente do nome da coluna). */
    function frColunasFuncao(PDO $pdo): array {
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
        }
        return $colunas;
    }
}

if (!function_exists('frCarregarFrente')) {
    /**
     * Carrega cabeçalho, carga horária e conteúdos ministrados de UM vínculo sala/disciplina/professor.
     * $sdpId   = sala_disc_prof.id  (é o valor gravado em ministrados.sala)
     * $salaFk  = salas.id           (sala_disc_prof.sala)
     */
    function frCarregarFrente(PDO $pdo, int $profId, int $sdpId, int $periodoId, int $disciplinaId): ?array {
        $st = $pdo->prepare("
            SELECT sdp.id AS sala_disc_id,
                   sdp.professor,
                   sdp.disciplina,
                   sdp.periodo,
                   sdp.ano AS sdp_ano,
                   sdp.sala AS sala_fk,
                   s.id AS sala_id_tabela,
                   s.gstp,
                   s.turno,
                   s.serie AS serie_id_tabela,
                   d.nome AS disciplina_nome,
                   p.descricao AS periodo_descricao,
                   p.sigla AS periodo_sigla,
                   p.ano AS periodo_ano,
                   p.dtainicio,
                   p.dtafim,
                   ser.descricao AS serie_descricao,
                   cel.descricao AS celula_descricao,
                   u.nome AS usuario_nome_db,
                   COALESCE(f.cargo, '') AS usuario_cargo_db
              FROM sala_disc_prof sdp
        INNER JOIN salas s ON sdp.sala = s.id
        INNER JOIN series ser ON s.serie = ser.id
        INNER JOIN celulas cel ON cel.id = COALESCE(NULLIF(s.celula, 0), ser.celula)
        INNER JOIN disciplinas d ON sdp.disciplina = d.id
        INNER JOIN periodos p ON sdp.periodo = p.id
         LEFT JOIN usuarios u ON u.id = sdp.professor
         LEFT JOIN funcoes f ON f.id = u.cargo
             WHERE sdp.id = :sdp
               AND sdp.professor = :prof
             LIMIT 1
        ");
        $st->execute([':sdp' => $sdpId, ':prof' => $profId]);
        $d = $st->fetch(PDO::FETCH_ASSOC);
        if (!$d) {
            return null;
        }

        $anoRef    = !empty($d['sdp_ano']) ? (int) $d['sdp_ano'] : (int) ($d['periodo_ano'] ?? date('Y'));
        $serieRef  = (int) $d['serie_id_tabela'];
        $salaFk    = (int) $d['sala_fk'];
        $turnoSala = (string) ($d['turno'] ?? '');

        // Carga horária prevista (carga_horaria por disciplina + série + ano [+ período])
        $st = $pdo->prepare("
            SELECT COALESCE(SUM(horas), 0)
              FROM carga_horaria
             WHERE disciplina = :disc
               AND serie = :ser
               AND (ano = :ano OR :ano = 0)
               AND (periodo = :per OR periodo IS NULL OR periodo = 0)
        ");
        $st->execute([':disc' => $disciplinaId, ':ser' => $serieRef, ':ano' => $anoRef, ':per' => $periodoId]);
        $cargaPrevista = (float) ($st->fetchColumn() ?: 0);

        if ($cargaPrevista <= 0) {
            $st = $pdo->prepare("
                SELECT COALESCE(SUM(horas), 0)
                  FROM carga_horaria
                 WHERE disciplina = :disc
                   AND serie = :ser
                   AND (ano = :ano OR :ano = 0)
            ");
            $st->execute([':disc' => $disciplinaId, ':ser' => $serieRef, ':ano' => $anoRef]);
            $cargaPrevista = (float) ($st->fetchColumn() ?: 0);
        }

        // Conteúdos ministrados (ministrados.sala guarda sala_disc_prof.id)
        $st = $pdo->prepare("
            SELECT m.id,
                   m.dia,
                   m.conteudo,
                   hp.aula AS hp_aula,
                   hp.turno AS hp_turno,
                   hp.situacao AS hp_situacao
              FROM ministrados m
         LEFT JOIN horario_professor hp
                ON hp.dia = m.dia
               AND (hp.sala_id = m.sala OR hp.sala_id = :sala_fk)
               AND (:turno = '' OR hp.turno = :turno)
             WHERE m.sala = :sala
               AND m.professor = :prof
               AND m.periodo = :per
               AND m.disciplina = :disc
          GROUP BY m.id, m.dia, m.conteudo, hp.aula, hp.turno, hp.situacao
          ORDER BY m.dia ASC, hp.aula ASC, m.id ASC
        ");
        $st->execute([
            ':sala'    => $sdpId,
            ':sala_fk' => $salaFk,
            ':turno'   => $turnoSala,
            ':prof'    => $profId,
            ':per'     => $periodoId,
            ':disc'    => $disciplinaId
        ]);
        $conteudos = $st->fetchAll(PDO::FETCH_ASSOC);

        $totalAulas   = count($conteudos);
        $totalMinutos = $totalAulas * 50;

        return [
            'sala_id'        => $sdpId,
            'sala_fk'        => $salaFk,
            'cab'            => $d,
            'nome_db'        => trim((string) ($d['usuario_nome_db'] ?? '')),
            'cargo_db'       => trim((string) ($d['usuario_cargo_db'] ?? '')),
            'dt_inicio'      => !empty($d['dtainicio']) ? date('d/m/Y', strtotime($d['dtainicio'])) : '--/--/----',
            'dt_fim'         => !empty($d['dtafim'])    ? date('d/m/Y', strtotime($d['dtafim']))    : '--/--/----',
            'carga_prevista' => $cargaPrevista,
            'conteudos'      => $conteudos,
            'total_aulas'    => $totalAulas,
            'total_minutos'  => $totalMinutos,
            'total_horas'    => intdiv($totalMinutos, 60),
            'minutos_rest'   => $totalMinutos % 60,
        ];
    }
}

$usuario_logado_id = frIdUsuarioLogado();

$filtro_usuario    = max(0, (int) ($_GET['filtro_usuario'] ?? 0));
$filtro_celula     = max(0, (int) ($_GET['filtro_celula'] ?? 0));
$filtro_serie      = max(0, (int) ($_GET['filtro_serie'] ?? 0));
$filtro_periodo    = max(0, (int) ($_GET['filtro_periodo'] ?? 0));
$filtro_disciplina = max(0, (int) ($_GET['filtro_disciplina'] ?? 0));
$filtro_sala_id    = max(0, (int) ($_GET['filtro_sala_id'] ?? 0));

/* =========================================================================
   VERIFICA USUÁRIO LOGADO (PROFESSOR TRAVA NO PRÓPRIO USUÁRIO; OUTROS ESCOLHEM)
   ========================================================================= */
$usuarios_lista    = [];
$usuario_eh_prof   = false;
$dados_usuario_log = null;

if ($usuario_logado_id > 0) {
    $colunasFuncao = frColunasFuncao($pdo);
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
   CONSULTA EM CASCATA DOS FILTROS (sempre limitada ao professor selecionado)
   ========================================================================= */
$celulas_lista     = [];
$series_lista      = [];
$periodos_lista    = [];
$disciplinas_lista = [];
$salas_dropdown    = [];
$frente            = null;
$filtros_completos = false;

if ($usuario_logado_id > 0) {
    if ($filtro_usuario > 0) {
        $stmt_cel = $pdo->prepare("
            SELECT DISTINCT c.id, c.descricao
              FROM celulas c
        INNER JOIN series ser ON ser.celula = c.id
        INNER JOIN salas s ON s.serie = ser.id
        INNER JOIN sala_disc_prof sdp ON sdp.sala = s.id
             WHERE sdp.professor = :prof_id
          ORDER BY c.descricao ASC
        ");
        $stmt_cel->execute([':prof_id' => $filtro_usuario]);
        $celulas_lista = $stmt_cel->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_celula = $filtro_serie = $filtro_periodo = $filtro_disciplina = $filtro_sala_id = 0;
    }

    if ($filtro_usuario > 0 && $filtro_celula > 0) {
        $stmt_ser = $pdo->prepare("
            SELECT DISTINCT se.id, se.descricao
              FROM series se
        INNER JOIN salas s ON s.serie = se.id
        INNER JOIN sala_disc_prof sdp ON sdp.sala = s.id
             WHERE sdp.professor = :prof_id
               AND se.celula = :celula_id
          ORDER BY se.descricao ASC
        ");
        $stmt_ser->execute([
            ':prof_id'   => $filtro_usuario,
            ':celula_id' => $filtro_celula
        ]);
        $series_lista = $stmt_ser->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_serie = $filtro_periodo = $filtro_disciplina = $filtro_sala_id = 0;
    }

    if ($filtro_usuario > 0 && $filtro_celula > 0 && $filtro_serie > 0) {
        $stmt_per = $pdo->prepare("
            SELECT DISTINCT p.id, p.descricao, p.sigla, p.ano, p.dtainicio, p.dtafim
              FROM periodos p
        INNER JOIN sala_disc_prof sdp ON sdp.periodo = p.id
        INNER JOIN salas s ON s.id = sdp.sala
        INNER JOIN series se ON se.id = s.serie
             WHERE sdp.professor = :prof_id
               AND se.celula = :celula_id
               AND s.serie = :serie_id
          ORDER BY p.ano DESC, p.id DESC
        ");
        $stmt_per->execute([
            ':prof_id'   => $filtro_usuario,
            ':celula_id' => $filtro_celula,
            ':serie_id'  => $filtro_serie
        ]);
        $periodos_lista = $stmt_per->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_periodo = $filtro_disciplina = $filtro_sala_id = 0;
    }

    if ($filtro_usuario > 0 && $filtro_celula > 0 && $filtro_serie > 0 && $filtro_periodo > 0) {
        $stmt_disc = $pdo->prepare("
            SELECT DISTINCT d.id, d.nome
              FROM sala_disc_prof sdp
        INNER JOIN disciplinas d ON sdp.disciplina = d.id
        INNER JOIN salas s ON s.id = sdp.sala
        INNER JOIN series se ON se.id = s.serie
             WHERE sdp.professor = :prof_id
               AND sdp.periodo = :periodo_id
               AND se.celula = :celula_id
               AND s.serie = :serie_id
          ORDER BY d.nome ASC
        ");
        $stmt_disc->execute([
            ':prof_id'    => $filtro_usuario,
            ':periodo_id' => $filtro_periodo,
            ':celula_id'  => $filtro_celula,
            ':serie_id'   => $filtro_serie
        ]);
        $disciplinas_lista = $stmt_disc->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_disciplina = $filtro_sala_id = 0;
    }

    if ($filtro_usuario > 0 && $filtro_celula > 0 && $filtro_serie > 0 && $filtro_periodo > 0 && $filtro_disciplina > 0) {
        $filtros_completos = true;

        // Salas do vínculo: sala_disc_prof.sala -> salas.id (o valor da lista é sala_disc_prof.id)
        $stmt_sd = $pdo->prepare("
            SELECT sdp.id AS sala_disc_id,
                   sdp.sala AS sala_fk,
                   s.gstp,
                   s.turno AS sala_turno,
                   d.nome AS disc_nome,
                   p.sigla AS per_sigla
              FROM sala_disc_prof sdp
        INNER JOIN salas s ON sdp.sala = s.id
        INNER JOIN series ser ON s.serie = ser.id
        INNER JOIN disciplinas d ON sdp.disciplina = d.id
        INNER JOIN periodos p ON sdp.periodo = p.id
             WHERE sdp.professor = :prof_id
               AND sdp.periodo = :p_per
               AND sdp.disciplina = :p_disc
               AND ser.celula = :p_cel
               AND s.serie = :p_ser
          ORDER BY s.gstp ASC, sdp.id ASC
        ");
        $stmt_sd->execute([
            ':prof_id' => $filtro_usuario,
            ':p_per'   => $filtro_periodo,
            ':p_disc'  => $filtro_disciplina,
            ':p_cel'   => $filtro_celula,
            ':p_ser'   => $filtro_serie
        ]);
        $salas_dropdown = $stmt_sd->fetchAll(PDO::FETCH_ASSOC);

        $idsValidos = array_map(fn($s) => (int) $s['sala_disc_id'], $salas_dropdown);
        if ($filtro_sala_id > 0 && !in_array($filtro_sala_id, $idsValidos, true)) {
            $filtro_sala_id = 0;
        }

        if ($filtro_sala_id > 0) {
            $frente = frCarregarFrente($pdo, $filtro_usuario, $filtro_sala_id, $filtro_periodo, $filtro_disciplina);
            if (!$frente) {
                $filtro_sala_id = 0;
            }
        }
    } else {
        $filtro_sala_id = 0;
    }
}

// Nome e cargo do professor selecionado para a assinatura no PDF
$professor_nome_assinatura  = '';
$professor_cargo_assinatura = 'Professor(a)';

if ($frente) {
    $professor_nome_assinatura = $frente['nome_db'];
    if ($frente['cargo_db'] !== '') {
        $professor_cargo_assinatura = $frente['cargo_db'];
    }
}
if ($professor_nome_assinatura === '' && $filtro_usuario > 0) {
    foreach ($usuarios_lista as $uItem) {
        if ((int) $uItem['id'] === $filtro_usuario) {
            $professor_nome_assinatura = (string) $uItem['nome'];
            break;
        }
    }
}

/* =========================================================================
   RENDERIZADOR DA ÁREA DE RESULTADOS (USADO NO LOAD INICIAL E NO AJAX)
   ========================================================================= */
$renderizarAreaFrente = function () use (
    $filtro_usuario,
    $filtros_completos,
    $filtro_sala_id,
    $frente,
    $professor_nome_assinatura,
    $professor_cargo_assinatura
): void {
    $temConteudo = ($frente && !empty($frente['conteudos']));
    $nomeArquivo = '';
    if ($frente) {
        $slug = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $frente['cab']['gstp']), '-');
        $nomeArquivo = 'frente_diario_' . ($slug !== '' ? $slug . '_' : '') . date('Y-m-d') . '.pdf';
    }
?>
  <div class="fr-painel">
    <div class="fr-painel-topo">
      <h3 class="fr-painel-titulo">
        <i class="ti ti-notebook" aria-hidden="true"></i>
        Frente do Diário — Registros Ministrados (Ordem Crescente de Dias)
        <?php if ($frente): ?>
          <span class="fr-painel-badge"><?= (int) $frente['total_aulas'] ?> <?= (int) $frente['total_aulas'] === 1 ? 'aula' : 'aulas' ?></span>
        <?php endif; ?>
      </h3>

      <?php if ($temConteudo): ?>
        <div class="fr-pdf-acoes">
          <button type="button" id="btnVisualizarFrente" class="fr-btn-ver">
            <i class="ti ti-eye" aria-hidden="true"></i>
            Visualizar PDF
          </button>
          <button type="button" id="btnGerarFrente" class="fr-btn-pdf">
            <i class="ti ti-download" aria-hidden="true"></i>
            Baixar PDF (A4 Paisagem)
          </button>
        </div>
      <?php endif; ?>
    </div>

    <div class="fr-painel-corpo">
      <?php if ($filtro_usuario <= 0): ?>
        <div class="alunos-vazio">
          Selecione o usuário (professor) e conclua os filtros para carregar a sala do diário.
        </div>
      <?php elseif (!$filtros_completos): ?>
        <div class="alunos-vazio">
          Conclua Célula, Série, Período e Disciplina para habilitar a seleção da sala.
        </div>
      <?php elseif ($filtro_sala_id <= 0 || !$frente): ?>
        <div class="alunos-vazio">
          Selecione uma sala no passo 6 para listar os dias e conteúdos ministrados.
        </div>
      <?php else:
          $cab = $frente['cab'];
      ?>
        <div class="fr-sala-banner">
          <div>
            <span class="fr-sala-banner-tag">FRENTE DO DIÁRIO</span>
            <h4>Sala (GSTP): <?= e($cab['gstp']) ?> — Turno: <?= e($cab['turno']) ?> — <?= e($cab['disciplina_nome']) ?></h4>
          </div>
          <div class="fr-sala-banner-per">
            <?= e($cab['celula_descricao']) ?> · <?= e($cab['serie_descricao']) ?> · <?= e($cab['periodo_descricao']) ?>
          </div>
        </div>

        <div class="fr-resumo-grid">
          <div class="fr-resumo-item">
            <span class="fr-resumo-lbl">Célula / Série</span>
            <span class="fr-resumo-val"><?= e($cab['celula_descricao']) ?> — <?= e($cab['serie_descricao']) ?></span>
          </div>
          <div class="fr-resumo-item">
            <span class="fr-resumo-lbl">Período Letivo</span>
            <span class="fr-resumo-val"><?= e($cab['periodo_descricao']) ?> (<?= $frente['dt_inicio'] ?> a <?= $frente['dt_fim'] ?>)</span>
          </div>
          <div class="fr-resumo-item">
            <span class="fr-resumo-lbl">Carga Horária Anual (Prevista)</span>
            <span class="fr-resumo-val"><?= e(number_format($frente['carga_prevista'], 0, ',', '.')) ?> hora(s)</span>
          </div>
          <div class="fr-resumo-item is-destaque">
            <span class="fr-resumo-lbl">Carga Horária Ministrada</span>
            <span class="fr-resumo-val"><?= $frente['total_horas'] ?>h <?= str_pad((string) $frente['minutos_rest'], 2, '0', STR_PAD_LEFT) ?>min (<?= $frente['total_aulas'] ?> aulas)</span>
          </div>
        </div>

        <div class="fr-secao-titulo">
          <i class="ti ti-list-details" aria-hidden="true"></i> Conteúdos Ministrados
        </div>

        <?php if (!$temConteudo): ?>
          <div class="fr-aviso-vazio">Nenhum conteúdo ministrado encontrado para esta sala, disciplina e período.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="fr-tabela">
              <thead>
                <tr>
                  <th style="width: 56px; text-align: center;">#</th>
                  <th style="width: 120px; text-align: center;">Dia</th>
                  <th style="width: 115px; text-align: center;">Aula / Horário</th>
                  <th>Conteúdo Ministrado</th>
                </tr>
              </thead>
              <tbody>
                <?php $contador = 1; foreach ($frente['conteudos'] as $cm):
                    $dataTela = !empty($cm['dia']) ? date('d/m/Y', strtotime($cm['dia'])) : '--/--/----';
                    $aulaInfo = !empty($cm['hp_aula']) ? 'Aula ' . e($cm['hp_aula']) : '50 min';
                ?>
                  <tr>
                    <td style="text-align: center; font-weight: 700; color: #64748b;"><?= $contador++ ?></td>
                    <td style="text-align: center;"><span class="fr-badge-azul"><?= $dataTela ?></span></td>
                    <td style="text-align: center;"><span class="fr-badge-escuro"><?= $aulaInfo ?></span></td>
                    <td><?= nl2br(e($cm['conteudo'])) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <!-- =====================================================================
               MOLDE OCULTO PARA GERAÇÃO DO PDF (A4 PAISAGEM)
               ===================================================================== -->
          <div id="moldes-impressao-fr" style="display: none;">
            <div id="molde-pdf-frente" class="pdf-folha-a4-paisagem" data-arquivo="<?= e($nomeArquivo) ?>">
              <div class="pdf-cabecalho">
                <div class="pdf-cabecalho-titulo">
                  <span>REGISTRO DE CONTEÚDOS MINISTRADOS — FRENTE DO DIÁRIO</span>
                  <span>Emitido em: <?= date('d/m/Y') ?></span>
                </div>
                <div class="pdf-cabecalho-grid">
                  <span><strong>Célula/Série:</strong> <?= e($cab['celula_descricao']) ?> - <?= e($cab['serie_descricao']) ?></span>
                  <span><strong>Sala (GSTP):</strong> <?= e($cab['gstp']) ?></span>
                  <span><strong>Turno:</strong> <?= e($cab['turno']) ?></span>
                  <span><strong>Disciplina:</strong> <?= e($cab['disciplina_nome']) ?></span>
                  <span><strong>Período:</strong> <?= e($cab['periodo_descricao']) ?> (<?= $frente['dt_inicio'] ?> a <?= $frente['dt_fim'] ?>)</span>
                </div>
              </div>

              <div class="pdf-duas-colunas">
                <?php foreach ($frente['conteudos'] as $cm):
                    $dataPdf  = !empty($cm['dia']) ? date('d/m/Y', strtotime($cm['dia'])) : '--/--/----';
                    $textoPdf = trim((string) preg_replace('/\s+/', ' ', (string) $cm['conteudo']));
                ?>
                  <div class="pdf-item-registro">
                    <span class="pdf-item-data"><?= $dataPdf ?></span>
                    <span class="pdf-item-conteudo"><?= e($textoPdf) ?></span>
                  </div>
                <?php endforeach; ?>
              </div>

              <div class="pdf-rodape-final">
                <div class="pdf-bloco-assinatura">
                  <div class="pdf-linha-assinatura"></div>
                  <div class="pdf-nome-professor"><?= e($professor_nome_assinatura !== '' ? $professor_nome_assinatura : '____________________________________') ?></div>
                  <div class="pdf-cargo-professor"><?= e($professor_cargo_assinatura) ?> — Assinatura</div>
                </div>
                <div class="pdf-bloco-totais-direita">
                  <div class="pdf-total-linha"><span><strong>Carga Horária Anual (Prevista):</strong></span><span><strong><?= e(number_format($frente['carga_prevista'], 0, ',', '.')) ?> hora(s)</strong></span></div>
                  <div class="pdf-total-linha"><span><strong>Total de Horas de Aulas Dadas:</strong></span><span><strong><?= $frente['total_horas'] ?>h <?= str_pad((string) $frente['minutos_rest'], 2, '0', STR_PAD_LEFT) ?>min (<?= $frente['total_aulas'] ?> aula(s))</strong></span></div>
                </div>
              </div>
            </div>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
<?php
};

/* =========================================================================
   RESPOSTA AJAX SEM PISCAR (JSON)
   ========================================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }

    ob_start();
    $renderizarAreaFrente();
    $htmlArea = (string) ob_get_clean();

    $opcoesCascata = [
        'usuarios'    => array_map(fn($u) => ['id' => (int) $u['id'], 'label' => (string) $u['nome']], $usuarios_lista),
        'celulas'     => array_map(fn($c) => ['id' => (int) $c['id'], 'label' => (string) $c['descricao']], $celulas_lista),
        'series'      => array_map(fn($s) => ['id' => (int) $s['id'], 'label' => (string) $s['descricao']], $series_lista),
        'periodos'    => array_map(fn($p) => ['id' => (int) $p['id'], 'label' => (string) ($p['sigla'] . ' - ' . $p['descricao'])], $periodos_lista),
        'disciplinas' => array_map(fn($d) => ['id' => (int) $d['id'], 'label' => (string) $d['nome']], $disciplinas_lista),
        'salas'       => array_map(fn($sd) => [
            'id'    => (int) $sd['sala_disc_id'],
            'label' => 'Sala (GSTP): ' . $sd['gstp'] . ' — Turno: ' . $sd['sala_turno'] . ' — ' . $sd['disc_nome'] . ' (' . $sd['per_sigla'] . ')'
        ], $salas_dropdown),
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
            'filtro_sala_id'    => $filtro_sala_id,
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$tem_algum_filtro = (
    (!$usuario_eh_prof && $filtro_usuario > 0) ||
    $filtro_celula > 0 ||
    $filtro_serie > 0 ||
    $filtro_periodo > 0 ||
    $filtro_disciplina > 0 ||
    $filtro_sala_id > 0
);
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<link rel="stylesheet" href="<?= e(assetFrente('estilos/alunos.css')) ?>">

<link rel="stylesheet" href="<?= e(frAssetVersionado('estilos/frente.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Frente do Diário</span>
</nav>

<section class="card alunos-card">
  <div class="fr-toolbar">
    <div class="fr-toolbar-titulo">
      <div class="card-title">Frente do Diário</div>
      <div class="card-note">Listagem cronológica de dias, conteúdos ministrados e carga horária em PDF (A4 paisagem)</div>
    </div>

    <div class="fr-filtros-linha" id="frFiltrosLinha">
      <label class="fr-select-campo <?= ($usuario_eh_prof) ? 'is-locked' : '' ?>">
        <i class="ti ti-user-check" aria-hidden="true"></i>
        <select id="filtro_usuario"
                class="<?= ($usuario_eh_prof) ? 'select-locked' : '' ?>"
                <?= ($usuario_eh_prof) ? 'disabled' : '' ?>
                aria-label="Usuário (Professor)">
          <?php if (!$usuario_eh_prof): ?>
            <option value="">-- Usuário (Professor) --</option>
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

      <label class="fr-select-campo <?= ($filtro_usuario <= 0) ? 'is-disabled' : '' ?>">
        <i class="ti ti-layout-grid" aria-hidden="true"></i>
        <select id="filtro_celula"
                class="<?= ($filtro_usuario <= 0) ? 'select-disabled' : '' ?>"
                <?= ($filtro_usuario <= 0) ? 'disabled' : '' ?>
                aria-label="Célula">
          <option value=""><?= ($filtro_usuario <= 0) ? '-- Aguardando Usuário --' : '-- Célula --' ?></option>
          <?php foreach ($celulas_lista as $cel):
              $celId = (int) $cel['id'];
          ?>
            <option value="<?= $celId ?>" <?= ($filtro_celula === $celId) ? 'selected' : '' ?>>
              <?= e($cel['descricao']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="fr-select-campo <?= ($filtro_celula <= 0) ? 'is-disabled' : '' ?>">
        <i class="ti ti-school" aria-hidden="true"></i>
        <select id="filtro_serie"
                class="<?= ($filtro_celula <= 0) ? 'select-disabled' : '' ?>"
                <?= ($filtro_celula <= 0) ? 'disabled' : '' ?>
                aria-label="Série">
          <option value=""><?= ($filtro_celula <= 0) ? '-- Aguardando Célula --' : '-- Série --' ?></option>
          <?php foreach ($series_lista as $ser):
              $serId = (int) $ser['id'];
          ?>
            <option value="<?= $serId ?>" <?= ($filtro_serie === $serId) ? 'selected' : '' ?>>
              <?= e($ser['descricao']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="fr-select-campo <?= ($filtro_serie <= 0) ? 'is-disabled' : '' ?>">
        <i class="ti ti-calendar-event" aria-hidden="true"></i>
        <select id="filtro_periodo"
                class="<?= ($filtro_serie <= 0) ? 'select-disabled' : '' ?>"
                <?= ($filtro_serie <= 0) ? 'disabled' : '' ?>
                aria-label="Período">
          <option value=""><?= ($filtro_serie <= 0) ? '-- Aguardando Série --' : '-- Período --' ?></option>
          <?php foreach ($periodos_lista as $per):
              $perId = (int) $per['id'];
          ?>
            <option value="<?= $perId ?>" <?= ($filtro_periodo === $perId) ? 'selected' : '' ?>>
              <?= e($per['sigla'] . ' - ' . $per['descricao']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="fr-select-campo <?= ($filtro_periodo <= 0) ? 'is-disabled' : '' ?>">
        <i class="ti ti-book-2" aria-hidden="true"></i>
        <select id="filtro_disciplina"
                class="<?= ($filtro_periodo <= 0) ? 'select-disabled' : '' ?>"
                <?= ($filtro_periodo <= 0) ? 'disabled' : '' ?>
                aria-label="Disciplina">
          <option value=""><?= ($filtro_periodo <= 0) ? '-- Aguardando Período --' : '-- Disciplina --' ?></option>
          <?php foreach ($disciplinas_lista as $disc):
              $discId = (int) $disc['id'];
          ?>
            <option value="<?= $discId ?>" <?= ($filtro_disciplina === $discId) ? 'selected' : '' ?>>
              <?= e($disc['nome']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <a class="btn-ghost fr-btn-limpar<?= $tem_algum_filtro ? '' : ' is-oculto' ?>"
         id="btnLimparFiltrosFr"
         href="blank.php?pagina=diario/frente"
         <?= $tem_algum_filtro ? '' : 'aria-hidden="true" tabindex="-1"' ?>>Limpar</a>
    </div>
  </div>

  <!-- Passo 6: Seleção da sala (sala_disc_prof.id -> salas.id) -->
  <div class="fr-salas-box">
    <div class="fr-salas-box-topo">
      <span class="fr-salas-box-titulo">
        <i class="ti ti-building" aria-hidden="true"></i>
        6. Selecione a sala (com base no turno) para exibir os registros ministrados
      </span>
    </div>
    <div class="fr-sala-linha">
      <label class="fr-select-campo <?= (!$filtros_completos) ? 'is-disabled' : '' ?>">
        <i class="ti ti-door" aria-hidden="true"></i>
        <select id="filtro_sala_id"
                class="<?= (!$filtros_completos) ? 'select-disabled' : '' ?>"
                <?= (!$filtros_completos) ? 'disabled' : '' ?>
                aria-label="Sala">
          <?php if (!$filtros_completos): ?>
            <option value="">-- Conclua os filtros acima para listar as salas --</option>
          <?php else: ?>
            <option value="">-- Escolha uma sala --</option>
            <?php foreach ($salas_dropdown as $sd):
                $sid = (int) $sd['sala_disc_id'];
            ?>
              <option value="<?= $sid ?>" <?= ($filtro_sala_id === $sid) ? 'selected' : '' ?>>
                Sala (GSTP): <?= e($sd['gstp']) ?> — Turno: <?= e($sd['sala_turno']) ?> — <?= e($sd['disc_nome']) ?> (<?= e($sd['per_sigla']) ?>)
              </option>
            <?php endforeach; ?>
          <?php endif; ?>
        </select>
      </label>
    </div>
  </div>

  <div id="areaResultadosFrente">
    <?php $renderizarAreaFrente(); ?>
  </div>
</section>

<script src="<?= e(frAssetVersionado('scripts/frente.js')) ?>"></script>