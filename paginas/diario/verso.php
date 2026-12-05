<?php
/**
 * PRISMA - Verso do Diário (Boletim: Notas, Frequência por Aula e Total de Faltas) em PDF A4 Paisagem
 * Caminho: /prisma/paginas/diario/verso.php (blank.php?pagina=diario/verso)
 * Assets:  /prisma/estilos/verso.css  |  /prisma/scripts/verso.js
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

if (!function_exists('assetVerso')) {
    function assetVerso(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('vsAssetVersionado')) {
    /**
     * URL do asset com ?v=timestamp do arquivo (evita cache antigo após alterações).
     * Os arquivos ficam em /prisma/estilos e /prisma/scripts (dois níveis acima de /prisma/paginas/diario).
     */
    function vsAssetVersionado(string $caminhoRelativo): string {
        $url   = assetVerso($caminhoRelativo);
        $fs    = __DIR__ . '/../../' . ltrim($caminhoRelativo, '/');
        $mtime = is_file($fs) ? (int) @filemtime($fs) : 0;
        if ($mtime > 0) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . 'v=' . $mtime;
        }
        return $url;
    }
}

if (!function_exists('vsIdUsuarioLogado')) {
    function vsIdUsuarioLogado(): int {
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

if (!function_exists('vsColunasFuncao')) {
    /** Colunas de texto da tabela funcoes (para detectar "professor" independentemente do nome da coluna). */
    function vsColunasFuncao(PDO $pdo): array {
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

if (!function_exists('vsMarcasFaltaPorAula')) {
    /**
     * Marca quais aulas tiveram falta, consumindo o saldo de faltas por dia (2+ aulas no mesmo dia).
     */
    function vsMarcasFaltaPorAula(array $aulas, array $faltasDia): array {
        $saldo  = $faltasDia;
        $marcas = [];
        foreach ($aulas as $a) {
            $chave = !empty($a['dia']) ? date('Y-m-d', strtotime($a['dia'])) : '';
            $falta = false;
            if ($chave !== '' && !empty($saldo[$chave]) && $saldo[$chave] > 0) {
                $falta = true;
                $saldo[$chave]--;
            }
            $marcas[] = $falta;
        }
        return $marcas;
    }
}

if (!function_exists('vsCarregarVerso')) {
    /**
     * Carrega cabeçalho, aulas agendadas, faltas e boletim de UM vínculo sala/disciplina/professor.
     * $sdpId  = sala_disc_prof.id  (valor gravado em notas.sala e faltas.sala)
     * $salaFk = salas.id           (sala_disc_prof.sala; usado em alunos_sala.Sala)
     */
    function vsCarregarVerso(PDO $pdo, int $profId, int $sdpId, int $periodoId, int $disciplinaId): ?array {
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
                   cel.descricao AS celula_descricao
              FROM sala_disc_prof sdp
        INNER JOIN salas s ON sdp.sala = s.id
        INNER JOIN series ser ON s.serie = ser.id
        INNER JOIN celulas cel ON cel.id = COALESCE(NULLIF(s.celula, 0), ser.celula)
        INNER JOIN disciplinas d ON sdp.disciplina = d.id
        INNER JOIN periodos p ON sdp.periodo = p.id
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
        $salaFk    = (int) $d['sala_fk'];
        $turnoSala = (string) ($d['turno'] ?? '');

        // Aulas agendadas (sem feriados, máx. 48): horario_professor.sala_id pode guardar sala_disc_prof.id ou salas.id
        $st = $pdo->prepare("
            SELECT id, sala_id, aula, turno, dia, situacao
              FROM horario_professor
             WHERE (sala_id = :sdp OR (sala_id = :sala_fk AND (:turno = '' OR turno = :turno)))
               AND (situacao IS NULL OR UPPER(TRIM(situacao)) NOT IN ('FERIADO', 'FERIADOS'))
          ORDER BY dia ASC, aula ASC, id ASC
             LIMIT 48
        ");
        $st->execute([
            ':sdp'     => $sdpId,
            ':sala_fk' => $salaFk,
            ':turno'   => $turnoSala
        ]);
        $aulas = $st->fetchAll(PDO::FETCH_ASSOC);

        // Faltas por aluno e dia (faltas.sala guarda sala_disc_prof.id)
        $st = $pdo->prepare("
            SELECT aluno, dia, COUNT(id) AS qtd_faltas_dia
              FROM faltas
             WHERE sala = :sala
               AND professor = :prof
               AND periodo = :per
               AND disciplina = :disc
          GROUP BY aluno, dia
        ");
        $st->execute([
            ':sala' => $sdpId,
            ':prof' => $profId,
            ':per'  => $periodoId,
            ':disc' => $disciplinaId
        ]);
        $faltasPorAlunoDia = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $fd) {
            $faltasPorAlunoDia[(int) $fd['aluno']][date('Y-m-d', strtotime($fd['dia']))] = (int) $fd['qtd_faltas_dia'];
        }

        // Alunos da turma (alunos_sala.Sala = salas.id) + notas (notas.sala = sala_disc_prof.id) + faltas
        $st = $pdo->prepare("
            SELECT a.id AS aluno_id,
                   a.codigo AS aluno_codigo,
                   a.nome AS aluno_nome,
                   n.nota AS aluno_nota,
                   COALESCE(f_tot.total_faltas, 0) AS total_faltas
              FROM alunos a
         LEFT JOIN (
                SELECT aluno, MAX(nota) AS nota
                  FROM notas
                 WHERE sala = :sala_notas
                   AND (ano = :ano_notas OR :ano_notas = 0)
              GROUP BY aluno
         ) n ON n.aluno = a.id
         LEFT JOIN (
                SELECT aluno, COUNT(id) AS total_faltas
                  FROM faltas
                 WHERE sala = :sala_faltas
                   AND professor = :prof_faltas
                   AND periodo = :per_faltas
                   AND disciplina = :disc_faltas
              GROUP BY aluno
         ) f_tot ON f_tot.aluno = a.id
             WHERE a.id IN (
                SELECT DISTINCT Aluno FROM alunos_sala WHERE Sala = :sala_fk_als AND (Ano = :ano_als OR :ano_als = 0)
                UNION
                SELECT DISTINCT aluno FROM notas WHERE sala = :sala_sub1
                UNION
                SELECT DISTINCT aluno FROM faltas WHERE sala = :sala_sub2 AND periodo = :per_sub2 AND disciplina = :disc_sub2
             )
          ORDER BY a.nome ASC, a.id ASC
        ");
        $st->execute([
            ':sala_notas'  => $sdpId,
            ':ano_notas'   => $anoRef,
            ':sala_faltas' => $sdpId,
            ':prof_faltas' => $profId,
            ':per_faltas'  => $periodoId,
            ':disc_faltas' => $disciplinaId,
            ':sala_fk_als' => $salaFk,
            ':ano_als'     => $anoRef,
            ':sala_sub1'   => $sdpId,
            ':sala_sub2'   => $sdpId,
            ':per_sub2'    => $periodoId,
            ':disc_sub2'   => $disciplinaId
        ]);
        $boletim = $st->fetchAll(PDO::FETCH_ASSOC);

        return [
            'sala_id'   => $sdpId,
            'sala_fk'   => $salaFk,
            'cab'       => $d,
            'dt_inicio' => !empty($d['dtainicio']) ? date('d/m/Y', strtotime($d['dtainicio'])) : '--/--/----',
            'dt_fim'    => !empty($d['dtafim'])    ? date('d/m/Y', strtotime($d['dtafim']))    : '--/--/----',
            'aulas'     => $aulas,
            'faltas'    => $faltasPorAlunoDia,
            'boletim'   => $boletim,
        ];
    }
}

$usuario_logado_id = vsIdUsuarioLogado();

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
    $colunasFuncao = vsColunasFuncao($pdo);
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
$verso             = null;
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
            $verso = vsCarregarVerso($pdo, $filtro_usuario, $filtro_sala_id, $filtro_periodo, $filtro_disciplina);
            if (!$verso) {
                $filtro_sala_id = 0;
            }
        }
    } else {
        $filtro_sala_id = 0;
    }
}

/* =========================================================================
   RENDERIZADOR DA ÁREA DE RESULTADOS (USADO NO LOAD INICIAL E NO AJAX)
   ========================================================================= */
$renderizarAreaVerso = function () use (
    $filtro_usuario,
    $filtros_completos,
    $filtro_sala_id,
    $verso
): void {
    $temAlunos   = ($verso && !empty($verso['boletim']));
    $nomeArquivo = '';
    if ($verso) {
        $slug = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $verso['cab']['gstp']), '-');
        $nomeArquivo = 'verso_diario_' . ($slug !== '' ? $slug . '_' : '') . date('Y-m-d') . '.pdf';
    }
?>
  <div class="vs-painel">
    <div class="vs-painel-topo">
      <h3 class="vs-painel-titulo">
        <i class="ti ti-table" aria-hidden="true"></i>
        Verso do Diário — Boletim (Notas, Frequência por Aula e Total de Faltas)
        <?php if ($verso): ?>
          <span class="vs-painel-badge"><?= count($verso['boletim']) ?> <?= count($verso['boletim']) === 1 ? 'aluno' : 'alunos' ?> · <?= count($verso['aulas']) ?> aula(s)</span>
        <?php endif; ?>
      </h3>

      <?php if ($temAlunos): ?>
        <div class="vs-pdf-acoes">
          <button type="button" id="btnVisualizarVerso" class="vs-btn-ver">
            <i class="ti ti-eye" aria-hidden="true"></i>
            Visualizar PDF
          </button>
          <button type="button" id="btnGerarVerso" class="vs-btn-pdf">
            <i class="ti ti-download" aria-hidden="true"></i>
            Baixar PDF (A4 Paisagem)
          </button>
        </div>
      <?php endif; ?>
    </div>

    <div class="vs-painel-corpo">
      <?php if ($filtro_usuario <= 0): ?>
        <div class="alunos-vazio">
          Selecione o usuário (professor) e conclua os filtros para carregar o boletim da sala.
        </div>
      <?php elseif (!$filtros_completos): ?>
        <div class="alunos-vazio">
          Conclua Célula, Série, Período e Disciplina para habilitar a seleção da sala.
        </div>
      <?php elseif ($filtro_sala_id <= 0 || !$verso): ?>
        <div class="alunos-vazio">
          Selecione uma sala no passo 6 para exibir o boletim com notas e faltas dos alunos.
        </div>
      <?php else:
          $cab = $verso['cab'];
      ?>
        <div class="vs-sala-banner">
          <div>
            <span class="vs-sala-banner-tag">VERSO DO DIÁRIO</span>
            <h4>Sala (GSTP): <?= e($cab['gstp']) ?> — Turno: <?= e($cab['turno']) ?> — <?= e($cab['disciplina_nome']) ?></h4>
          </div>
          <div class="vs-sala-banner-per">
            <?= e($cab['celula_descricao']) ?> · <?= e($cab['serie_descricao']) ?> · <?= e($cab['periodo_descricao']) ?>
          </div>
        </div>

        <div class="vs-resumo-grid">
          <div class="vs-resumo-item">
            <span class="vs-resumo-lbl">Célula / Série</span>
            <span class="vs-resumo-val"><?= e($cab['celula_descricao']) ?> — <?= e($cab['serie_descricao']) ?></span>
          </div>
          <div class="vs-resumo-item">
            <span class="vs-resumo-lbl">Período Letivo</span>
            <span class="vs-resumo-val"><?= e($cab['periodo_descricao']) ?> (<?= $verso['dt_inicio'] ?> a <?= $verso['dt_fim'] ?>)</span>
          </div>
          <div class="vs-resumo-item">
            <span class="vs-resumo-lbl">Aulas Agendadas</span>
            <span class="vs-resumo-val"><?= count($verso['aulas']) ?> aula(s)</span>
          </div>
          <div class="vs-resumo-item is-destaque">
            <span class="vs-resumo-lbl">Alunos no Boletim</span>
            <span class="vs-resumo-val"><?= count($verso['boletim']) ?> aluno(s)</span>
          </div>
        </div>

        <div class="vs-secao-titulo">
          <i class="ti ti-table" aria-hidden="true"></i> Boletim — Notas, Frequência e Faltas
        </div>

        <?php if (!$temAlunos): ?>
          <div class="vs-aviso-vazio">Nenhum aluno ou registro de nota/falta encontrado para esta sala, disciplina e período.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="vs-tabela">
              <thead>
                <tr>
                  <th style="width: 90px; text-align: center;">Código</th>
                  <th style="min-width: 210px;">Nome do Aluno</th>
                  <th style="width: 80px; text-align: center;">Nota</th>
                  <?php foreach ($verso['aulas'] as $au): ?>
                    <th style="text-align: center; font-size: 11px; padding: 6px 4px;"
                        title="<?= !empty($au['dia']) ? e(date('d/m/Y', strtotime($au['dia']))) : '' ?>">
                      <?= !empty($au['dia']) ? date('d/m', strtotime($au['dia'])) : '--' ?><br>
                      <span style="font-weight: 400; color: #cbd5e1;"><?= e($au['aula']) ?>ª</span>
                    </th>
                  <?php endforeach; ?>
                  <th style="width: 100px; text-align: center;">Total Faltas</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($verso['boletim'] as $al):
                    $idAl    = (int) $al['aluno_id'];
                    $codRaw  = trim((string) ($al['aluno_codigo'] ?? ''));
                    $codExb  = $codRaw !== '' ? $codRaw : (string) $idAl;
                    $temNota = ($al['aluno_nota'] !== null && $al['aluno_nota'] !== '');
                    $marcas  = vsMarcasFaltaPorAula($verso['aulas'], $verso['faltas'][$idAl] ?? []);
                ?>
                  <tr>
                    <td style="text-align: center;"><span class="vs-badge-escuro"><?= e($codExb) ?></span></td>
                    <td style="font-weight: 600; color: #1e293b;"><?= e($al['aluno_nome']) ?></td>
                    <td style="text-align: center;">
                      <?= $temNota ? '<span class="vs-badge-nota">' . number_format((float) $al['aluno_nota'], 1, ',', '.') . '</span>' : '<span style="color:#94a3b8;">-</span>' ?>
                    </td>
                    <?php foreach ($marcas as $falta): ?>
                      <td style="text-align: center; padding: 6px 3px;">
                        <span class="vs-freq-box<?= $falta ? ' is-falta' : '' ?>"><?= $falta ? 'F' : '' ?></span>
                      </td>
                    <?php endforeach; ?>
                    <td style="text-align: center;"><span class="vs-badge-faltas"><?= (int) $al['total_faltas'] ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <!-- =====================================================================
               MOLDE OCULTO PARA GERAÇÃO DO PDF DO VERSO (A4 PAISAGEM — ATÉ 48 DIAS)
               ===================================================================== -->
          <div id="moldes-impressao-vs" style="display: none;">
            <div id="molde-pdf-verso" class="pdf-folha-a4-paisagem-verso"
                 data-total-dias="<?= count($verso['aulas']) ?>"
                 data-arquivo="<?= e($nomeArquivo) ?>">
              <div class="pdf-cabecalho">
                <div class="pdf-cabecalho-titulo">
                  <span>BOLETIM ESCOLAR — VERSO DO DIÁRIO (NOTAS, FREQUÊNCIA E TOTAL FALTAS)</span>
                  <span>Emitido em: <?= date('d/m/Y') ?></span>
                </div>
                <div class="pdf-cabecalho-grid">
                  <span><strong>Célula/Série:</strong> <?= e($cab['celula_descricao']) ?> - <?= e($cab['serie_descricao']) ?></span>
                  <span><strong>Sala (GSTP):</strong> <?= e($cab['gstp']) ?></span>
                  <span><strong>Turno:</strong> <?= e($cab['turno']) ?></span>
                  <span><strong>Disciplina:</strong> <?= e($cab['disciplina_nome']) ?></span>
                  <span><strong>Período:</strong> <?= e($cab['periodo_descricao']) ?> (<?= $verso['dt_inicio'] ?> a <?= $verso['dt_fim'] ?>)</span>
                </div>
              </div>

              <div class="pdf-verso-tabela-48dias">
                <div class="pdf-verso-cabecalho-coluna">
                  <span class="pdf-col-cod">CÓDIGO</span>
                  <span class="pdf-col-nome">NOME DO ALUNO</span>
                  <span class="pdf-col-nota">NOTA</span>
                  <?php if (!empty($verso['aulas'])): ?>
                    <span class="pdf-col-dias-grupo">
                      <?php foreach ($verso['aulas'] as $au): ?>
                        <span class="pdf-col-dia-head"><?= !empty($au['dia']) ? date('d', strtotime($au['dia'])) : '--' ?></span>
                      <?php endforeach; ?>
                    </span>
                  <?php endif; ?>
                  <span class="pdf-col-faltas">TOTAL FALTAS</span>
                </div>

                <?php foreach ($verso['boletim'] as $al):
                    $idPdf   = (int) $al['aluno_id'];
                    $codRaw  = trim((string) ($al['aluno_codigo'] ?? ''));
                    $codPdf  = $codRaw !== '' ? $codRaw : (string) $idPdf;
                    $temNota = ($al['aluno_nota'] !== null && $al['aluno_nota'] !== '');
                    $notaPdf = $temNota ? number_format((float) $al['aluno_nota'], 1, ',', '.') : '-';
                    $marcas  = vsMarcasFaltaPorAula($verso['aulas'], $verso['faltas'][$idPdf] ?? []);
                ?>
                  <div class="pdf-verso-linha-aluno">
                    <span class="pdf-col-cod"><?= e($codPdf) ?></span>
                    <span class="pdf-col-nome"><?= e($al['aluno_nome']) ?></span>
                    <span class="pdf-col-nota"><?= $notaPdf ?></span>
                    <?php if (!empty($verso['aulas'])): ?>
                      <span class="pdf-col-dias-grupo">
                        <?php foreach ($marcas as $falta): ?>
                          <span class="pdf-checkbox-freq <?= $falta ? 'marcado-f' : '' ?>"><?= $falta ? 'F' : '' ?></span>
                        <?php endforeach; ?>
                      </span>
                    <?php endif; ?>
                    <span class="pdf-col-faltas"><?= (int) $al['total_faltas'] ?></span>
                  </div>
                <?php endforeach; ?>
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
    $renderizarAreaVerso();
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
<link rel="stylesheet" href="<?= e(assetVerso('estilos/alunos.css')) ?>">

<link rel="stylesheet" href="<?= e(vsAssetVersionado('estilos/verso.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Verso do Diário</span>
</nav>

<section class="card alunos-card">
  <div class="vs-toolbar">
    <div class="vs-toolbar-titulo">
      <div class="card-title">Verso do Diário</div>
      <div class="card-note">Boletim escolar: alunos, notas, frequência por aula e total de faltas em PDF (A4 paisagem)</div>
    </div>

    <div class="vs-filtros-linha" id="vsFiltrosLinha">
      <label class="vs-select-campo <?= ($usuario_eh_prof) ? 'is-locked' : '' ?>">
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

      <label class="vs-select-campo <?= ($filtro_usuario <= 0) ? 'is-disabled' : '' ?>">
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

      <label class="vs-select-campo <?= ($filtro_celula <= 0) ? 'is-disabled' : '' ?>">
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

      <label class="vs-select-campo <?= ($filtro_serie <= 0) ? 'is-disabled' : '' ?>">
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

      <label class="vs-select-campo <?= ($filtro_periodo <= 0) ? 'is-disabled' : '' ?>">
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

      <a class="btn-ghost vs-btn-limpar<?= $tem_algum_filtro ? '' : ' is-oculto' ?>"
         id="btnLimparFiltrosVs"
         href="blank.php?pagina=diario/verso"
         <?= $tem_algum_filtro ? '' : 'aria-hidden="true" tabindex="-1"' ?>>Limpar</a>
    </div>
  </div>

  <!-- Passo 6: Seleção da sala (sala_disc_prof.id -> salas.id) -->
  <div class="vs-salas-box">
    <div class="vs-salas-box-topo">
      <span class="vs-salas-box-titulo">
        <i class="ti ti-building" aria-hidden="true"></i>
        6. Selecione a sala (com base no turno) para exibir o boletim dos alunos
      </span>
    </div>
    <div class="vs-sala-linha">
      <label class="vs-select-campo <?= (!$filtros_completos) ? 'is-disabled' : '' ?>">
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

  <div id="areaResultadosVerso">
    <?php $renderizarAreaVerso(); ?>
  </div>
</section>

<script src="<?= e(vsAssetVersionado('scripts/verso.js')) ?>"></script>