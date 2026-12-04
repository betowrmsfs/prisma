<?php
/**
 * PRISMA - Diário Completo (Frente + Verso em PDF Único)
 * Caminho: /prisma/paginas/diario/diario_completo.php (blank.php?pagina=diario/diario_completo)
 * Ordem do PDF: Frente sala 1 | Verso sala 1 | Frente sala 2 | Verso sala 2 | ...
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

if (!function_exists('assetDiarioCompleto')) {
    function assetDiarioCompleto(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('dcIdUsuarioLogado')) {
    function dcIdUsuarioLogado(): int {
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

if (!function_exists('dcColunasFuncao')) {
    function dcColunasFuncao(PDO $pdo): array {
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

if (!function_exists('dcMarcasFaltaPorAula')) {
    /**
     * Marca quais aulas tiveram falta, consumindo o saldo de faltas por dia (2+ aulas no mesmo dia).
     */
    function dcMarcasFaltaPorAula(array $aulas, array $faltasDia): array {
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

if (!function_exists('dcCarregarDiarioSala')) {
    /**
     * Carrega cabeçalho, carga horária, conteúdos (Frente), aulas, faltas e boletim (Verso).
     * $sdpId corresponde a sala_disc_prof.id; $salaFk corresponde a salas.id.
     */
    function dcCarregarDiarioSala(PDO $pdo, int $profId, int $sdpId, int $periodoId, int $disciplinaId): ?array {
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

        // Carga horária prevista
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

        // FRENTE: conteúdos ministrados (ministrados.sala guarda sala_disc_prof.id)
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

        // VERSO: aulas agendadas (sem feriados, máx. 48)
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

        // VERSO: faltas por aluno e dia (faltas.sala guarda sala_disc_prof.id)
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

        // VERSO: alunos da turma (alunos_sala.Sala = salas.id) + notas (notas.sala = sala_disc_prof.id) + faltas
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
            'aulas'          => $aulas,
            'faltas'         => $faltasPorAlunoDia,
            'boletim'        => $boletim,
            'total_aulas'    => $totalAulas,
            'total_minutos'  => $totalMinutos,
            'total_horas'    => intdiv($totalMinutos, 60),
            'minutos_rest'   => $totalMinutos % 60,
        ];
    }
}

$usuario_logado_id = dcIdUsuarioLogado();

$filtro_usuario    = max(0, (int) ($_GET['filtro_usuario'] ?? 0));
$filtro_celula     = max(0, (int) ($_GET['filtro_celula'] ?? 0));
$filtro_serie      = max(0, (int) ($_GET['filtro_serie'] ?? 0));
$filtro_periodo    = max(0, (int) ($_GET['filtro_periodo'] ?? 0));
$filtro_disciplina = max(0, (int) ($_GET['filtro_disciplina'] ?? 0));

$filtro_salas = array_values(array_unique(array_filter(
    array_map('intval', explode(',', (string) ($_GET['filtro_salas'] ?? '')))
)));

/* =========================================================================
   VERIFICA USUÁRIO LOGADO (PROFESSOR TRAVA NO PRÓPRIO USUÁRIO; OUTROS ESCOLHEM)
   ========================================================================= */
$usuarios_lista    = [];
$usuario_eh_prof   = false;
$dados_usuario_log = null;

if ($usuario_logado_id > 0) {
    $colunasFuncao = dcColunasFuncao($pdo);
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
   CONSULTA EM CASCATA DOS FILTROS E DIÁRIOS DAS SALAS SELECIONADAS
   ========================================================================= */
$celulas_lista     = [];
$series_lista      = [];
$periodos_lista    = [];
$disciplinas_lista = [];
$salas_dropdown    = [];
$diarios           = [];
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
        $filtro_celula = $filtro_serie = $filtro_periodo = $filtro_disciplina = 0;
        $filtro_salas  = [];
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
        $filtro_serie = $filtro_periodo = $filtro_disciplina = 0;
        $filtro_salas = [];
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
        $filtro_periodo = $filtro_disciplina = 0;
        $filtro_salas   = [];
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
        $filtro_disciplina = 0;
        $filtro_salas      = [];
    }

    if ($filtro_usuario > 0 && $filtro_celula > 0 && $filtro_serie > 0 && $filtro_periodo > 0 && $filtro_disciplina > 0) {
        $filtros_completos = true;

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

        $idsValidos   = array_map(fn($s) => (int) $s['sala_disc_id'], $salas_dropdown);
        $selecionadas = array_values(array_intersect($filtro_salas, $idsValidos));
        $filtro_salas = $selecionadas;

        foreach ($salas_dropdown as $sd) {
            $sid = (int) $sd['sala_disc_id'];
            if (!in_array($sid, $selecionadas, true)) {
                continue;
            }
            $dados = dcCarregarDiarioSala($pdo, $filtro_usuario, $sid, $filtro_periodo, $filtro_disciplina);
            if ($dados) {
                $diarios[] = $dados;
            }
        }
    }
}

// Nome e cargo do professor selecionado para assinatura no PDF
$professor_nome_assinatura  = '';
$professor_cargo_assinatura = 'Professor(a)';

if (!empty($diarios)) {
    $professor_nome_assinatura = $diarios[0]['nome_db'];
    if ($diarios[0]['cargo_db'] !== '') {
        $professor_cargo_assinatura = $diarios[0]['cargo_db'];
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

$total_salas   = count($diarios);
$total_paginas = $total_salas * 2;

/* =========================================================================
   RENDERIZADOR DA ÁREA DE RESULTADOS (USADO NO LOAD INICIAL E NO AJAX)
   ========================================================================= */
$renderizarAreaDiarioCompleto = function () use (
    $filtro_usuario,
    $filtros_completos,
    $salas_dropdown,
    $filtro_salas,
    $diarios,
    $total_salas,
    $total_paginas,
    $professor_nome_assinatura,
    $professor_cargo_assinatura
): void {
?>
  <!-- Bloco 5: Seleção múltipla de salas -->
  <div class="dc-salas-box">
    <div class="dc-salas-box-topo">
      <span class="dc-salas-box-titulo">
        <i class="ti ti-building" aria-hidden="true"></i>
        5. Selecione uma ou mais salas para compor o Diário Completo
      </span>
      <?php if ($filtros_completos && !empty($salas_dropdown)): ?>
        <label class="dc-marcar-todas">
          <input type="checkbox" id="dc_marcar_todas"
                 <?= (count($filtro_salas) > 0 && count($filtro_salas) === count($salas_dropdown)) ? 'checked' : '' ?>>
          Marcar todas (<?= count($salas_dropdown) ?>)
        </label>
      <?php endif; ?>
    </div>

    <?php if ($filtro_usuario <= 0): ?>
      <div class="dc-salas-lista is-disabled">
        -- Selecione o usuário (professor) para iniciar os filtros --
      </div>
    <?php elseif (!$filtros_completos): ?>
      <div class="dc-salas-lista is-disabled">
        -- Conclua Célula, Série, Período e Disciplina para listar as salas --
      </div>
    <?php elseif (empty($salas_dropdown)): ?>
      <div class="dc-salas-lista">
        Nenhuma sala vinculada encontrada para os filtros selecionados.
      </div>
    <?php else: ?>
      <div class="dc-salas-grid">
        <?php foreach ($salas_dropdown as $sd):
            $sid     = (int) $sd['sala_disc_id'];
            $checked = in_array($sid, $filtro_salas, true);
        ?>
          <label class="dc-sala-check-card<?= $checked ? ' is-checked' : '' ?>">
            <input type="checkbox" name="sala_check" value="<?= $sid ?>" <?= $checked ? 'checked' : '' ?>>
            <div class="dc-sala-check-info">
              <span class="dc-sala-check-nome">Sala (GSTP): <?= e($sd['gstp']) ?></span>
              <span class="dc-sala-check-meta">Turno: <?= e($sd['sala_turno']) ?> · <?= e($sd['disc_nome']) ?> (<?= e($sd['per_sigla']) ?>)</span>
            </div>
          </label>
        <?php endforeach; ?>
      </div>

      <div class="dc-salas-acoes">
        <button type="button" class="dc-btn-primario" id="btnCarregarSalasDc">
          <i class="ti ti-check" aria-hidden="true"></i> Carregar Salas Selecionadas
        </button>
      </div>
    <?php endif; ?>
  </div>

  <!-- Painel de Visualização e Impressão -->
  <div class="dc-painel">
    <div class="dc-painel-topo">
      <h3 class="dc-painel-titulo">
        <i class="ti ti-notebook" aria-hidden="true"></i>
        Visualização do Diário Completo (Frente + Verso)
        <?php if ($total_salas > 0): ?>
          <span class="dc-painel-badge"><?= $total_salas ?> <?= $total_salas === 1 ? 'sala' : 'salas' ?> · <?= $total_paginas ?> págs.</span>
        <?php endif; ?>
      </h3>

      <?php if ($total_salas > 0): ?>
        <button type="button" id="btnGerarDiarioCompleto" class="dc-btn-pdf">
          <i class="ti ti-file-type-pdf" aria-hidden="true"></i>
          Gerar PDF (<?= $total_salas ?> sala(s) · <?= $total_paginas ?> página(s))
        </button>
      <?php endif; ?>
    </div>

    <div class="dc-painel-corpo">
      <?php if ($filtro_usuario <= 0): ?>
        <div class="alunos-vazio">
          Selecione o usuário (professor) e conclua os filtros para carregar as salas do diário.
        </div>
      <?php elseif (!$filtros_completos): ?>
        <div class="alunos-vazio">
          Conclua Célula, Série, Período e Disciplina para habilitar a seleção das salas.
        </div>
      <?php elseif (empty($diarios)): ?>
        <div class="alunos-vazio">
          Marque uma ou mais salas acima e clique em <strong>"Carregar Salas Selecionadas"</strong> para visualizar e gerar o PDF.
        </div>
      <?php else: ?>

        <?php foreach ($diarios as $idxSala => $dd): $cab = $dd['cab']; ?>
          <div class="dc-sala-bloco<?= $idxSala > 0 ? ' dc-sala-bloco-sep' : '' ?>">
            <div class="dc-sala-banner">
              <div>
                <span class="dc-sala-banner-tag">SALA <?= $idxSala + 1 ?> DE <?= $total_salas ?></span>
                <h4>Sala (GSTP): <?= e($cab['gstp']) ?> — Turno: <?= e($cab['turno']) ?> — <?= e($cab['disciplina_nome']) ?></h4>
              </div>
              <div class="dc-sala-banner-per">
                <?= e($cab['celula_descricao']) ?> · <?= e($cab['serie_descricao']) ?> · <?= e($cab['periodo_descricao']) ?>
              </div>
            </div>

            <div class="dc-resumo-grid">
              <div class="dc-resumo-item">
                <span class="dc-resumo-lbl">Célula / Série</span>
                <span class="dc-resumo-val"><?= e($cab['celula_descricao']) ?> — <?= e($cab['serie_descricao']) ?></span>
              </div>
              <div class="dc-resumo-item">
                <span class="dc-resumo-lbl">Período Letivo</span>
                <span class="dc-resumo-val"><?= e($cab['periodo_descricao']) ?> (<?= $dd['dt_inicio'] ?> a <?= $dd['dt_fim'] ?>)</span>
              </div>
              <div class="dc-resumo-item">
                <span class="dc-resumo-lbl">Carga Horária Prevista</span>
                <span class="dc-resumo-val"><?= e(number_format($dd['carga_prevista'], 0, ',', '.')) ?> hora(s)</span>
              </div>
              <div class="dc-resumo-item is-destaque">
                <span class="dc-resumo-lbl">Carga Horária Ministrada</span>
                <span class="dc-resumo-val"><?= $dd['total_horas'] ?>h <?= str_pad((string) $dd['minutos_rest'], 2, '0', STR_PAD_LEFT) ?>min (<?= $dd['total_aulas'] ?> aulas)</span>
              </div>
            </div>

            <!-- FRENTE NA TELA -->
            <div class="dc-secao-titulo">
              <i class="ti ti-list-details" aria-hidden="true"></i> Frente do Diário — Conteúdos Ministrados
            </div>

            <?php if (empty($dd['conteudos'])): ?>
              <div class="dc-aviso-vazio">Nenhum conteúdo ministrado registrado para esta sala.</div>
            <?php else: ?>
              <div class="table-responsive">
                <table class="dc-tabela">
                  <thead>
                    <tr>
                      <th style="width: 56px; text-align: center;">#</th>
                      <th style="width: 120px; text-align: center;">Dia</th>
                      <th style="width: 115px; text-align: center;">Aula / Horário</th>
                      <th>Conteúdo Ministrado</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php $contador = 1; foreach ($dd['conteudos'] as $cm):
                        $dataTela = !empty($cm['dia']) ? date('d/m/Y', strtotime($cm['dia'])) : '--/--/----';
                        $aulaInfo = !empty($cm['hp_aula']) ? 'Aula ' . e($cm['hp_aula']) : '50 min';
                    ?>
                      <tr>
                        <td style="text-align: center; font-weight: 700; color: #64748b;"><?= $contador++ ?></td>
                        <td style="text-align: center;"><span class="dc-badge-azul"><?= $dataTela ?></span></td>
                        <td style="text-align: center;"><span class="dc-badge-escuro"><?= $aulaInfo ?></span></td>
                        <td><?= nl2br(e($cm['conteudo'])) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>

            <!-- VERSO NA TELA -->
            <div class="dc-secao-titulo" style="margin-top: 18px;">
              <i class="ti ti-table" aria-hidden="true"></i> Verso do Diário — Boletim (Notas, Frequência e Faltas)
            </div>

            <?php if (empty($dd['boletim'])): ?>
              <div class="dc-aviso-vazio">Nenhum aluno ou registro encontrado para o boletim desta sala.</div>
            <?php else: ?>
              <div class="table-responsive">
                <table class="dc-tabela">
                  <thead>
                    <tr>
                      <th style="width: 90px; text-align: center;">Código</th>
                      <th style="min-width: 210px;">Nome do Aluno</th>
                      <th style="width: 80px; text-align: center;">Nota</th>
                      <?php foreach ($dd['aulas'] as $au): ?>
                        <th style="text-align: center; font-size: 11px; padding: 6px 4px;">
                          <?= !empty($au['dia']) ? date('d/m', strtotime($au['dia'])) : '--' ?><br>
                          <span style="font-weight: 400; color: #cbd5e1;"><?= e($au['aula']) ?>ª</span>
                        </th>
                      <?php endforeach; ?>
                      <th style="width: 100px; text-align: center;">Total Faltas</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($dd['boletim'] as $al):
                        $idAl    = (int) $al['aluno_id'];
                        $codRaw  = trim((string) ($al['aluno_codigo'] ?? ''));
                        $codExb  = $codRaw !== '' ? $codRaw : (string) $idAl;
                        $temNota = ($al['aluno_nota'] !== null && $al['aluno_nota'] !== '');
                        $marcas  = dcMarcasFaltaPorAula($dd['aulas'], $dd['faltas'][$idAl] ?? []);
                    ?>
                      <tr>
                        <td style="text-align: center;"><span class="dc-badge-escuro"><?= e($codExb) ?></span></td>
                        <td style="font-weight: 600; color: #1e293b;"><?= e($al['aluno_nome']) ?></td>
                        <td style="text-align: center;">
                          <?= $temNota ? '<span class="dc-badge-nota">' . number_format((float) $al['aluno_nota'], 1, ',', '.') . '</span>' : '<span style="color:#94a3b8;">-</span>' ?>
                        </td>
                        <?php foreach ($marcas as $falta): ?>
                          <td style="text-align: center; padding: 6px 3px;">
                            <span class="dc-freq-box<?= $falta ? ' is-falta' : '' ?>"><?= $falta ? 'F' : '' ?></span>
                          </td>
                        <?php endforeach; ?>
                        <td style="text-align: center;"><span class="dc-badge-faltas"><?= (int) $al['total_faltas'] ?></span></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>

        <!-- =====================================================================
             MOLDES OCULTOS PARA GERAÇÃO DO PDF (A4 PAISAGEM)
             Ordem: Frente sala 1 | Verso sala 1 | Frente sala 2 | Verso sala 2 ...
             ===================================================================== -->
        <div id="moldes-impressao-dc" style="display: none;">
          <?php foreach ($diarios as $dd):
              $cab         = $dd['cab'];
              $dataEmissao = date('d/m/Y');
          ?>
            <!-- FRENTE DA SALA -->
            <div class="pagina-diario" data-tipo="frente">
              <div class="pdf-folha-a4-paisagem">
                <div class="pdf-cabecalho">
                  <div class="pdf-cabecalho-titulo">
                    <span>REGISTRO DE CONTEÚDOS MINISTRADOS — FRENTE DO DIÁRIO</span>
                    <span>Emitido em: <?= $dataEmissao ?></span>
                  </div>
                  <div class="pdf-cabecalho-grid">
                    <span><strong>Célula/Série:</strong> <?= e($cab['celula_descricao']) ?> - <?= e($cab['serie_descricao']) ?></span>
                    <span><strong>Sala (GSTP):</strong> <?= e($cab['gstp']) ?></span>
                    <span><strong>Turno:</strong> <?= e($cab['turno']) ?></span>
                    <span><strong>Disciplina:</strong> <?= e($cab['disciplina_nome']) ?></span>
                    <span><strong>Período:</strong> <?= e($cab['periodo_descricao']) ?> (<?= $dd['dt_inicio'] ?> a <?= $dd['dt_fim'] ?>)</span>
                  </div>
                </div>

                <div class="pdf-duas-colunas">
                  <?php foreach ($dd['conteudos'] as $cm):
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
                    <div class="pdf-total-linha"><span><strong>Carga Horária Anual (Prevista):</strong></span><span><strong><?= e(number_format($dd['carga_prevista'], 0, ',', '.')) ?> hora(s)</strong></span></div>
                    <div class="pdf-total-linha"><span><strong>Total de Horas de Aulas Dadas:</strong></span><span><strong><?= $dd['total_horas'] ?>h <?= str_pad((string) $dd['minutos_rest'], 2, '0', STR_PAD_LEFT) ?>min (<?= $dd['total_aulas'] ?> aula(s))</strong></span></div>
                  </div>
                </div>
              </div>
            </div>

            <!-- VERSO DA SALA -->
            <div class="pagina-diario" data-tipo="verso">
              <div class="pdf-folha-a4-paisagem-verso" data-total-dias="<?= count($dd['aulas']) ?>">
                <div class="pdf-cabecalho">
                  <div class="pdf-cabecalho-titulo">
                    <span>BOLETIM ESCOLAR — VERSO DO DIÁRIO (NOTAS, FREQUÊNCIA E TOTAL FALTAS)</span>
                    <span>Emitido em: <?= $dataEmissao ?></span>
                  </div>
                  <div class="pdf-cabecalho-grid">
                    <span><strong>Célula/Série:</strong> <?= e($cab['celula_descricao']) ?> - <?= e($cab['serie_descricao']) ?></span>
                    <span><strong>Sala (GSTP):</strong> <?= e($cab['gstp']) ?></span>
                    <span><strong>Turno:</strong> <?= e($cab['turno']) ?></span>
                    <span><strong>Disciplina:</strong> <?= e($cab['disciplina_nome']) ?></span>
                    <span><strong>Período:</strong> <?= e($cab['periodo_descricao']) ?> (<?= $dd['dt_inicio'] ?> a <?= $dd['dt_fim'] ?>)</span>
                  </div>
                </div>

                <div class="pdf-verso-tabela-48dias">
                  <div class="pdf-verso-cabecalho-coluna">
                    <span class="pdf-col-cod">CÓDIGO</span>
                    <span class="pdf-col-nome">NOME DO ALUNO</span>
                    <span class="pdf-col-nota">NOTA</span>
                    <?php if (!empty($dd['aulas'])): ?>
                      <span class="pdf-col-dias-grupo">
                        <?php foreach ($dd['aulas'] as $au): ?>
                          <span class="pdf-col-dia-head"><?= !empty($au['dia']) ? date('d', strtotime($au['dia'])) : '--' ?></span>
                        <?php endforeach; ?>
                      </span>
                    <?php endif; ?>
                    <span class="pdf-col-faltas">TOTAL FALTAS</span>
                  </div>

                  <?php foreach ($dd['boletim'] as $al):
                      $idPdf   = (int) $al['aluno_id'];
                      $codRaw  = trim((string) ($al['aluno_codigo'] ?? ''));
                      $codPdf  = $codRaw !== '' ? $codRaw : (string) $idPdf;
                      $temNota = ($al['aluno_nota'] !== null && $al['aluno_nota'] !== '');
                      $notaPdf = $temNota ? number_format((float) $al['aluno_nota'], 1, ',', '.') : '-';
                      $marcas  = dcMarcasFaltaPorAula($dd['aulas'], $dd['faltas'][$idPdf] ?? []);
                  ?>
                    <div class="pdf-verso-linha-aluno">
                      <span class="pdf-col-cod"><?= e($codPdf) ?></span>
                      <span class="pdf-col-nome"><?= e($al['aluno_nome']) ?></span>
                      <span class="pdf-col-nota"><?= $notaPdf ?></span>
                      <?php if (!empty($dd['aulas'])): ?>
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
          <?php endforeach; ?>
        </div>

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
    $renderizarAreaDiarioCompleto();
    $htmlArea = (string) ob_get_clean();

    $opcoesCascata = [
        'usuarios' => array_map(fn($u) => ['id' => (int) $u['id'], 'label' => (string) $u['nome']], $usuarios_lista),
        'celulas'  => array_map(fn($c) => ['id' => (int) $c['id'], 'label' => (string) $c['descricao']], $celulas_lista),
        'series'   => array_map(fn($s) => ['id' => (int) $s['id'], 'label' => (string) $s['descricao']], $series_lista),
        'periodos' => array_map(fn($p) => ['id' => (int) $p['id'], 'label' => (string) ($p['sigla'] . ' - ' . $p['descricao'])], $periodos_lista),
        'disciplinas' => array_map(fn($d) => ['id' => (int) $d['id'], 'label' => (string) $d['nome']], $disciplinas_lista),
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
            'filtro_salas'      => implode(',', $filtro_salas),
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
    !empty($filtro_salas)
);
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<link rel="stylesheet" href="<?= e(assetDiarioCompleto('estilos/alunos.css')) ?>">

<style>
/* ========================================================================== */
/* PRISMA - Estilos do Diário Completo (Paleta Azul Institucional)            */
/* ========================================================================== */

.prisma-caminho-bar {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  padding: 11px 18px;
  margin-bottom: 16px;
  border-radius: 10px;
  background: var(--bg-700, #132c4e);
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14));
  font-size: 13px;
  font-weight: 500;
}

.prisma-caminho-bar a {
  color: var(--text-100, #f1f5f9);
  font-weight: 600;
  text-decoration: none;
  transition: opacity 0.15s ease;
}

.prisma-caminho-bar a:hover {
  opacity: 0.85;
  text-decoration: underline;
}

.prisma-caminho-bar .sep { color: var(--text-500, #94a3b8); }
.prisma-caminho-bar .item { color: var(--text-200, #e2e8f0); }
.prisma-caminho-bar .atual { color: var(--text-100, #f1f5f9); font-weight: 600; }

/* Barra superior e filtros em cascata */
.dc-toolbar {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 14px;
  margin-bottom: 14px;
}

.dc-toolbar-titulo {
  width: 100%;
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
}

.dc-filtros-linha {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  width: 100%;
}

.dc-select-campo {
  height: 38px;
  box-sizing: border-box;
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 0 10px;
  min-width: 170px;
  flex: 1 1 0;
  border-radius: 8px;
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.16));
  background: var(--bg-800, #0f2440);
  color: var(--text-500, #94a3b8);
  margin: 0;
}

.dc-select-campo i { flex: 0 0 auto; font-size: 14px; }

.dc-select-campo:focus-within {
  border-color: #64748b;
  box-shadow: 0 0 0 3px rgba(51, 68, 95, 0.25);
}

.dc-select-campo.is-disabled { opacity: 0.58; cursor: not-allowed; }
.dc-select-campo.is-locked { opacity: 0.92; border-color: rgba(148, 163, 184, 0.35); }

.dc-select-campo select {
  flex: 1;
  min-width: 0;
  width: 100%;
  height: 100%;
  border: none;
  background: transparent;
  color: var(--text-100, #f1f5f9);
  font-family: inherit;
  font-size: 12.5px;
  text-overflow: ellipsis;
  outline: none;
  cursor: pointer;
}

.dc-select-campo select:disabled { cursor: not-allowed; }
.dc-select-campo select option { background: var(--bg-700, #132c4e); color: var(--text-100, #f1f5f9); }

.dc-btn-limpar {
  height: 38px;
  padding: 0 16px;
  box-sizing: border-box;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  font-family: inherit;
  font-size: 12.5px;
  font-weight: 500;
  border-radius: 8px;
  cursor: pointer;
  text-decoration: none;
  white-space: nowrap;
  flex: 0 0 auto;
}

/* Seleção múltipla de salas */
.dc-salas-box {
  margin-top: 12px;
  padding: 14px 16px;
  border-radius: 10px;
  background: var(--bg-800, #0f2440);
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.16));
}

.dc-salas-box-topo {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 10px;
  margin-bottom: 10px;
}

.dc-salas-box-titulo {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 13px;
  font-weight: 600;
  color: var(--text-100, #f1f5f9);
}

.dc-marcar-todas {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 12.5px;
  font-weight: 600;
  color: var(--text-200, #e2e8f0);
  cursor: pointer;
  margin: 0;
}

.dc-salas-lista {
  padding: 12px 14px;
  border-radius: 8px;
  background: rgba(19, 44, 78, 0.65);
  border: 1px dashed rgba(148, 163, 184, 0.35);
  color: var(--text-500, #94a3b8);
  font-size: 12.5px;
}

.dc-salas-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
  max-height: 230px;
  overflow-y: auto;
  padding-right: 4px;
}

.dc-sala-check-card {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 10px 12px;
  border-radius: 8px;
  background: var(--bg-700, #132c4e);
  border: 1px solid rgba(148, 163, 184, 0.28);
  cursor: pointer;
  margin: 0;
  transition: border-color 0.15s ease, background-color 0.15s ease;
}

.dc-sala-check-card:hover {
  border-color: #60a5fa;
}

.dc-sala-check-card.is-checked {
  background: rgba(37, 99, 235, 0.24);
  border-color: #60a5fa;
}

.dc-sala-check-card input[type="checkbox"] {
  margin-top: 2px;
  accent-color: #3b82f6;
  cursor: pointer;
}

.dc-sala-check-info {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

.dc-sala-check-nome {
  font-size: 12.5px;
  font-weight: 700;
  color: var(--text-100, #f1f5f9);
}

.dc-sala-check-meta {
  font-size: 11.5px;
  color: var(--text-200, #e2e8f0);
}

.dc-salas-acoes {
  display: flex;
  justify-content: flex-end;
  margin-top: 12px;
}

.dc-btn-primario {
  height: 36px;
  padding: 0 18px;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  border-radius: 8px;
  border: 1px solid #1d4ed8;
  background: #2563eb;
  color: #ffffff;
  font-family: inherit;
  font-size: 12.5px;
  font-weight: 600;
  cursor: pointer;
  transition: background-color 0.15s ease, transform 0.15s ease;
}

.dc-btn-primario:hover {
  background: #1d4ed8;
  transform: translateY(-1px);
}

/* Painel principal */
.dc-painel {
  margin-top: 14px;
  background: #ffffff;
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  overflow: hidden;
  box-shadow: 0 6px 18px rgba(15, 23, 42, 0.12);
}

.dc-painel-topo {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 10px;
  padding: 11px 16px;
  background: #33445f;
  border-bottom: 1px solid #1e293b;
  color: #ffffff;
}

.dc-painel-titulo {
  display: inline-flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  margin: 0;
  font-size: 13.5px;
  font-weight: 600;
  color: #ffffff;
}

.dc-painel-badge {
  display: inline-flex;
  align-items: center;
  padding: 2px 10px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 600;
  background: rgba(255, 255, 255, 0.16);
  color: #ffffff;
  border: 0.5px solid rgba(255, 255, 255, 0.3);
}

.dc-btn-pdf {
  height: 34px;
  padding: 0 16px;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  border-radius: 8px;
  border: 1px solid #991b1b;
  background: #dc2626;
  color: #ffffff;
  font-family: inherit;
  font-size: 12.5px;
  font-weight: 600;
  cursor: pointer;
  transition: background-color 0.15s ease, transform 0.15s ease;
}

.dc-btn-pdf:hover {
  background: #b91c1c;
  transform: translateY(-1px);
}

.dc-painel-corpo {
  padding: 16px;
  background: #f8fafc;
}

/* Blocos de cada sala carregada */
.dc-sala-bloco-sep {
  margin-top: 28px;
  padding-top: 24px;
  border-top: 2px dashed #cbd5e1;
}

.dc-sala-banner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 10px;
  padding: 12px 16px;
  border-radius: 8px;
  background: #132c4e;
  color: #ffffff;
  margin-bottom: 12px;
}

.dc-sala-banner-tag {
  display: inline-block;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.5px;
  padding: 2px 8px;
  border-radius: 4px;
  background: rgba(255, 255, 255, 0.16);
  color: #e2e8f0;
  margin-bottom: 4px;
}

.dc-sala-banner h4 {
  margin: 0;
  font-size: 14.5px;
  font-weight: 700;
  color: #ffffff;
}

.dc-sala-banner-per {
  font-size: 12px;
  color: #cbd5e1;
  font-weight: 500;
}

.dc-resumo-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 10px;
  margin-bottom: 16px;
}

.dc-resumo-item {
  display: flex;
  flex-direction: column;
  gap: 3px;
  padding: 10px 12px;
  border-radius: 8px;
  background: #ffffff;
  border: 1px solid #cbd5e1;
  border-left: 4px solid #33445f;
}

.dc-resumo-item.is-destaque {
  border-left-color: #2563eb;
  background: #eff6ff;
}

.dc-resumo-lbl {
  font-size: 10.5px;
  font-weight: 700;
  text-transform: uppercase;
  color: #64748b;
}

.dc-resumo-val {
  font-size: 13px;
  font-weight: 700;
  color: #1e293b;
}

.dc-secao-titulo {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: 13.5px;
  font-weight: 700;
  color: #132c4e;
  padding-bottom: 6px;
  margin-bottom: 10px;
  border-bottom: 2px solid #33445f;
}

.dc-aviso-vazio {
  padding: 14px;
  border-radius: 8px;
  background: #ffffff;
  border: 1px dashed #cbd5e1;
  color: #64748b;
  font-size: 12.5px;
  margin-bottom: 14px;
}

.dc-tabela {
  width: 100%;
  border-collapse: collapse;
  font-size: 12.5px;
  background: #ffffff;
  margin-bottom: 12px;
}

.dc-tabela thead th {
  background: #33445f;
  color: #ffffff;
  font-weight: 600;
  padding: 8px 10px;
  border: 1px solid #1e293b;
  text-align: left;
}

.dc-tabela tbody td {
  padding: 7px 10px;
  border: 1px solid #e2e8f0;
  color: #334155;
  vertical-align: middle;
}

.dc-tabela tbody tr:nth-child(even) { background: #f8fafc; }

.dc-badge-azul {
  display: inline-block;
  padding: 3px 8px;
  border-radius: 5px;
  background: #132c4e;
  color: #ffffff;
  font-size: 11.5px;
  font-weight: 600;
  white-space: nowrap;
}

.dc-badge-escuro {
  display: inline-block;
  padding: 3px 8px;
  border-radius: 5px;
  background: #33445f;
  color: #ffffff;
  font-size: 11px;
  font-weight: 600;
  white-space: nowrap;
}

.dc-badge-nota {
  display: inline-block;
  min-width: 48px;
  padding: 3px 8px;
  border-radius: 5px;
  background: #132c4e;
  color: #ffffff;
  font-size: 12px;
  font-weight: 700;
}

.dc-badge-faltas {
  display: inline-block;
  min-width: 40px;
  padding: 3px 8px;
  border-radius: 5px;
  background: #edf0f4;
  border: 1px solid #cbd5e1;
  color: #1e293b;
  font-size: 12px;
  font-weight: 700;
}

.dc-freq-box {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 20px;
  height: 20px;
  border: 1.5px solid #94a3b8;
  border-radius: 3px;
  background: #ffffff;
  font-size: 11px;
  font-weight: 800;
  color: #dc2626;
}

.dc-freq-box.is-falta {
  background: #fee2e2;
  border-color: #dc2626;
}

/* Atualização silenciosa sem piscar */
#areaResultadosDiarioCompleto.is-atualizando {
  opacity: 0.65;
  transition: opacity 0.14s ease;
  pointer-events: none;
}

/* Modal SweetAlert2 padronizado PRISMA */
.swal-fil-container {
  background: rgba(0, 0, 0, 0.92) !important;
  backdrop-filter: blur(3px);
  z-index: 100000 !important;
}

@keyframes swalFilEntrada {
  from { opacity: 0; transform: translateY(-26px) scale(0.94); }
  to   { opacity: 1; transform: translateY(0) scale(1); }
}

.swal-fil-entrada { animation: swalFilEntrada 0.35s cubic-bezier(0.16, 1, 0.3, 1) !important; }

.swal-fil-popup {
  width: auto !important;
  min-width: 420px;
  max-width: 96vw !important;
  padding: 1.4em 2em 1.7em 2em !important;
  border-radius: 8px !important;
  border: 1px solid #94a3b8;
  border-top: 8px solid #33445f;
  background-color: #ffffff;
  box-shadow: 0 34px 80px rgba(0, 0, 0, 0.85), 0 14px 28px rgba(0, 0, 0, 0.6);
}

.swal-fil-titulo {
  font-size: 20px !important;
  font-weight: 700 !important;
  color: #1f2937 !important;
  padding: 0 !important;
  margin-top: 4px;
}

.swal-fil-html {
  margin: 10px 0 0 0 !important;
  padding: 0 !important;
  text-align: left !important;
  font-size: 14px;
  color: #374151;
}

.swal-fil-acoes { margin-top: 20px !important; gap: 10px; }

.swal-fil-btn {
  background-color: #33445f !important;
  color: #ffffff !important;
  border: 1px solid #1e293b !important;
  border-radius: 6px !important;
  font-weight: 600 !important;
  font-size: 13.5px !important;
  padding: 8px 20px !important;
  cursor: pointer;
  text-decoration: none;
}

.swal-fil-btn:hover { background-color: #132c4e !important; }

/* ========================================================================== */
/* TEMPLATE PDF - A4 PAISAGEM (margens: topo 3mm, laterais 8mm, base 5mm)     */
/* ========================================================================== */
.pdf-folha-a4-paisagem { width: 281mm; height: 198mm; box-sizing: border-box; margin: 0; background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif; display: flex; flex-direction: column; justify-content: space-between; }
.pdf-folha-a4-paisagem-verso { width: 281mm; min-height: 201mm; box-sizing: border-box; margin: 0; background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif; display: flex; flex-direction: column; justify-content: flex-start; }
.pdf-cabecalho { border: 1px solid #1e293b; background-color: #f8fafc; padding: 3px 7px; margin: 0 0 4px 0; font-size: 7.2pt; line-height: 1.2; flex-shrink: 0; }
.pdf-cabecalho-titulo { font-size: 8.5pt; font-weight: 700; text-transform: uppercase; color: #0f172a; border-bottom: 1px solid #cbd5e1; padding-bottom: 2px; margin-bottom: 2px; display: flex; justify-content: space-between; }
.pdf-cabecalho-grid { display: flex; flex-wrap: wrap; gap: 2px 12px; }

.pdf-duas-colunas { column-count: 2; column-gap: 5mm; column-rule: 1px dashed #94a3b8; column-fill: auto; height: 158mm; font-size: 6.4pt; line-height: 1.14; text-align: left; }
.pdf-item-registro { display: flex; align-items: flex-start; border-bottom: 1px solid #e2e8f0; padding: 1.4px 0; break-inside: avoid; page-break-inside: avoid; }
.pdf-item-data { font-weight: 700; color: #0f172a; min-width: 41px; max-width: 41px; flex-shrink: 0; font-size: 6.3pt; }
.pdf-item-conteudo { flex: 1; color: #1e293b; word-wrap: break-word; }
.pdf-rodape-final { height: 22mm; flex-shrink: 0; padding-top: 4px; border-top: 1px solid #1e293b; display: flex; justify-content: space-between; align-items: flex-end; }
.pdf-bloco-assinatura { width: 48%; text-align: center; padding-bottom: 1px; }
.pdf-linha-assinatura { border-top: 1px solid #0f172a; width: 85%; margin: 0 auto 3px auto; }
.pdf-nome-professor { font-size: 7.5pt; font-weight: 700; text-transform: uppercase; color: #0f172a; }
.pdf-cargo-professor { font-size: 6.5pt; color: #475569; }
.pdf-bloco-totais-direita { width: 47%; border: 1px solid #1e293b; background-color: #f8fafc; padding: 4px 8px; font-size: 7.4pt; color: #0f172a; }
.pdf-total-linha { display: flex; justify-content: space-between; padding: 1.5px 0; }
.pdf-total-linha + .pdf-total-linha { border-top: 1px dashed #94a3b8; margin-top: 2px; padding-top: 2px; }

.pdf-verso-tabela-48dias { width: 100%; font-size: 6.8pt; line-height: 1.15; text-align: left; }
.pdf-verso-cabecalho-coluna { display: flex; align-items: center; background-color: #33445f; color: #fff; font-weight: 700; font-size: 6.2pt; padding: 2.5px 4px; border: 1px solid #1e293b; break-inside: avoid; page-break-inside: avoid; }
.pdf-verso-linha-aluno { display: flex; align-items: center; border-bottom: 0.8px solid #cbd5e1; border-left: 0.8px solid #e2e8f0; border-right: 0.8px solid #e2e8f0; padding: 2px 4px; break-inside: avoid; page-break-inside: avoid; }
.pdf-verso-linha-aluno:nth-child(even) { background-color: #f8fafc; }
.pdf-col-cod { width: 44px; min-width: 44px; font-weight: 700; text-align: center; font-size: 6.4pt; }
.pdf-col-nome { flex: 1; min-width: 145px; padding: 0 5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-size: 6.8pt; }
.pdf-col-nota { width: 32px; min-width: 32px; text-align: center; font-weight: 700; font-size: 6.6pt; }
.pdf-col-dias-grupo { display: flex; align-items: center; gap: 1.5px; padding: 0 3px; flex-shrink: 0; }
.pdf-col-dia-head { width: 13.5px; min-width: 13.5px; text-align: center; font-size: 5.8pt; font-weight: 700; line-height: 1; }
.pdf-checkbox-freq { display: inline-flex; align-items: center; justify-content: center; width: 13.5px; height: 13.5px; min-width: 13.5px; border: 0.8px solid #475569; border-radius: 1.5px; background: #fff; font-size: 7pt; font-weight: 800; line-height: 1; color: transparent; box-sizing: border-box; }
.pdf-checkbox-freq.marcado-f { border-color: #b91c1c; background-color: #fee2e2; color: #b91c1c; }
.pdf-col-faltas { width: 46px; min-width: 46px; text-align: center; font-weight: 700; font-size: 6.4pt; }

@media (max-width: 1024px) {
  .dc-salas-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .dc-resumo-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media (max-width: 640px) {
  .dc-salas-grid, .dc-resumo-grid { grid-template-columns: 1fr; }
  .swal-fil-popup { min-width: 0; width: 92vw !important; }
}
</style>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Diário Completo</span>
</nav>

<section class="card alunos-card">
  <div class="dc-toolbar">
    <div class="dc-toolbar-titulo">
      <div class="card-title">Diário Completo</div>
      <div class="card-note">Frente (Conteúdos Ministrados) + Verso (Boletim e Frequência) em PDF único</div>
    </div>

    <div class="dc-filtros-linha" id="dcFiltrosLinha">
      <label class="dc-select-campo <?= ($usuario_eh_prof) ? 'is-locked' : '' ?>">
        <i class="ti ti-user-check" aria-hidden="true"></i>
        <select id="filtro_usuario"
                class="<?= ($usuario_eh_prof) ? 'select-locked' : '' ?>"
                <?= ($usuario_eh_prof) ? 'disabled' : '' ?>
                aria-label="1. Usuário (Professor)">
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

      <label class="dc-select-campo <?= ($filtro_usuario <= 0) ? 'is-disabled' : '' ?>">
        <i class="ti ti-layout-grid" aria-hidden="true"></i>
        <select id="filtro_celula"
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

      <label class="dc-select-campo <?= ($filtro_celula <= 0) ? 'is-disabled' : '' ?>">
        <i class="ti ti-school" aria-hidden="true"></i>
        <select id="filtro_serie"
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

      <label class="dc-select-campo <?= ($filtro_serie <= 0) ? 'is-disabled' : '' ?>">
        <i class="ti ti-calendar-event" aria-hidden="true"></i>
        <select id="filtro_periodo"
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

      <label class="dc-select-campo <?= ($filtro_periodo <= 0) ? 'is-disabled' : '' ?>">
        <i class="ti ti-book-2" aria-hidden="true"></i>
        <select id="filtro_disciplina"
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

      <?php if ($tem_algum_filtro): ?>
        <a class="btn-ghost dc-btn-limpar" id="btnLimparFiltrosDc" href="blank.php?pagina=diario/diario_completo">Limpar</a>
      <?php endif; ?>
    </div>
  </div>

  <div id="areaResultadosDiarioCompleto">
    <?php $renderizarAreaDiarioCompleto(); ?>
  </div>
</section>

<script>
(function () {
  'use strict';

  var selectUsuario   = document.getElementById('filtro_usuario');
  var selectCelula    = document.getElementById('filtro_celula');
  var selectSerie     = document.getElementById('filtro_serie');
  var selectPeriodo   = document.getElementById('filtro_periodo');
  var selectDisc      = document.getElementById('filtro_disciplina');
  var areaResultados  = document.getElementById('areaResultadosDiarioCompleto');
  var filtrosLinha    = document.getElementById('dcFiltrosLinha');
  var reqAtual        = null;

  var LARGURA_PAGINA_MM = 281;

  window.escaparHtml = function (texto) {
    var div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
  };

  /* Toast padrão PRISMA */
  var ToastPrisma = typeof Swal !== 'undefined' ? Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 2600,
    timerProgressBar: true,
    background: '#132c4e',
    color: '#f1f5f9',
    didOpen: function (toast) {
      toast.addEventListener('mouseenter', Swal.stopTimer);
      toast.addEventListener('mouseleave', Swal.resumeTimer);
    }
  }) : null;

  window.notificarToast = function (icon, title) {
    if (ToastPrisma) {
      ToastPrisma.fire({ icon: icon || 'info', title: title || '' });
    }
  };

  /* Modal SweetAlert2 padrão PRISMA */
  var BASE_SWAL = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    showClass: { popup: 'swal-fil-entrada' },
    customClass: {
      container: 'swal-fil-container',
      popup: 'swal-fil-popup',
      title: 'swal-fil-titulo',
      htmlContainer: 'swal-fil-html',
      actions: 'swal-fil-acoes',
      confirmButton: 'swal-fil-btn'
    }
  };

  window.alertaPadrao = function (opcoes) {
    if (typeof Swal === 'undefined') {
      window.alert((opcoes && opcoes.mensagem) || 'Aviso');
      return Promise.resolve();
    }
    var config = Object.assign({}, BASE_SWAL, opcoes || {});
    if (config.mensagem !== undefined) {
      config.html = '<p style="text-align: left; margin: 0;">' + window.escaparHtml(String(config.mensagem)) + '</p>';
      delete config.mensagem;
    }
    return Swal.fire(config);
  };

  function isUsuarioBloqueado() {
    return !!(selectUsuario && selectUsuario.classList.contains('select-locked'));
  }

  function lerFiltros() {
    return {
      filtro_usuario:    selectUsuario ? String(selectUsuario.value || '').trim() : '',
      filtro_celula:     selectCelula  ? String(selectCelula.value || '').trim()  : '',
      filtro_serie:      selectSerie   ? String(selectSerie.value || '').trim()   : '',
      filtro_periodo:    selectPeriodo ? String(selectPeriodo.value || '').trim() : '',
      filtro_disciplina: selectDisc    ? String(selectDisc.value || '').trim()    : ''
    };
  }

  function setSelectHabilitado(selectEl, habilitado) {
    if (!selectEl) return;
    selectEl.disabled = !habilitado;
    selectEl.classList.toggle('select-disabled', !habilitado);
    var wrap = selectEl.closest('.dc-select-campo');
    if (wrap) {
      wrap.classList.toggle('is-disabled', !habilitado);
    }
  }

  function atualizarEstadoControles(f) {
    var dados  = f || lerFiltros();
    var usrOk  = parseInt(dados.filtro_usuario || '0', 10) > 0;
    var celOk  = usrOk && parseInt(dados.filtro_celula || '0', 10) > 0;
    var serOk  = celOk && parseInt(dados.filtro_serie || '0', 10) > 0;
    var perOk  = serOk && parseInt(dados.filtro_periodo || '0', 10) > 0;

    if (selectUsuario) {
      var travado = isUsuarioBloqueado();
      selectUsuario.disabled = travado;
      var wrapUsr = selectUsuario.closest('.dc-select-campo');
      if (wrapUsr) wrapUsr.classList.toggle('is-locked', travado);
    }

    setSelectHabilitado(selectCelula, usrOk);
    setSelectHabilitado(selectSerie, celOk);
    setSelectHabilitado(selectPeriodo, serOk);
    setSelectHabilitado(selectDisc, perOk);
  }

  function sincronizarOptions(selectEl, opcoes, valorAtual, textoPlaceholder, manterSemVazio) {
    if (!selectEl) return;
    var primeiroTexto = textoPlaceholder || (selectEl.options.length > 0 ? selectEl.options[0].textContent : '-- Selecione --');
    selectEl.innerHTML = '';

    if (!manterSemVazio) {
      var optVazio = document.createElement('option');
      optVazio.value = '';
      optVazio.textContent = primeiroTexto;
      selectEl.appendChild(optVazio);
    }

    var encontrado = false;
    (opcoes || []).forEach(function (item) {
      var opt = document.createElement('option');
      opt.value = String(item.id);
      opt.textContent = String(item.label);
      if (valorAtual !== '' && String(item.id) === String(valorAtual)) {
        opt.selected = true;
        encontrado = true;
      }
      selectEl.appendChild(opt);
    });

    if (!encontrado) {
      if (manterSemVazio && selectEl.options.length > 0) {
        selectEl.selectedIndex = 0;
      } else {
        selectEl.value = '';
      }
    }
  }

  function atualizarBotaoLimpar(f, salasStr) {
    if (!filtrosLinha) return;
    var btnLimpar = document.getElementById('btnLimparFiltrosDc');
    var temFiltro = !!(
      (!isUsuarioBloqueado() && f.filtro_usuario) ||
      f.filtro_celula ||
      f.filtro_serie ||
      f.filtro_periodo ||
      f.filtro_disciplina ||
      (salasStr && salasStr !== '')
    );

    if (temFiltro && !btnLimpar) {
      var link = document.createElement('a');
      link.id = 'btnLimparFiltrosDc';
      link.className = 'btn-ghost dc-btn-limpar';
      link.href = 'blank.php?pagina=diario/diario_completo';
      link.textContent = 'Limpar';
      filtrosLinha.appendChild(link);
    } else if (!temFiltro && btnLimpar) {
      btnLimpar.remove();
    }
  }

  function construirUrlDiario(opcoes) {
    var opts  = opcoes || {};
    var atual = lerFiltros();

    var f = {
      filtro_usuario:    opts.filtro_usuario    !== undefined ? String(opts.filtro_usuario).trim()    : atual.filtro_usuario,
      filtro_celula:     opts.filtro_celula     !== undefined ? String(opts.filtro_celula).trim()     : atual.filtro_celula,
      filtro_serie:      opts.filtro_serie      !== undefined ? String(opts.filtro_serie).trim()      : atual.filtro_serie,
      filtro_periodo:    opts.filtro_periodo    !== undefined ? String(opts.filtro_periodo).trim()    : atual.filtro_periodo,
      filtro_disciplina: opts.filtro_disciplina !== undefined ? String(opts.filtro_disciplina).trim() : atual.filtro_disciplina,
      filtro_salas:      opts.filtro_salas      !== undefined ? String(opts.filtro_salas).trim()      : ''
    };

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'diario/diario_completo');
    if (f.filtro_usuario)    paramsVisiveis.set('filtro_usuario', f.filtro_usuario);
    if (f.filtro_celula)     paramsVisiveis.set('filtro_celula', f.filtro_celula);
    if (f.filtro_serie)      paramsVisiveis.set('filtro_serie', f.filtro_serie);
    if (f.filtro_periodo)    paramsVisiveis.set('filtro_periodo', f.filtro_periodo);
    if (f.filtro_disciplina) paramsVisiveis.set('filtro_disciplina', f.filtro_disciplina);
    if (f.filtro_salas)      paramsVisiveis.set('filtro_salas', f.filtro_salas);

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax:    'blank.php?' + paramsAjax.toString(),
      filtros:    f
    };
  }

  function carregarSemPiscar(opcoes, onConcluido) {
    if (!areaResultados) return;
    var urls = construirUrlDiario(opcoes);
    var f    = urls.filtros;

    atualizarBotaoLimpar(f, f.filtro_salas);
    atualizarEstadoControles(f);

    if (typeof window.fetch !== 'function') {
      window.location.href = urls.urlVisivel;
      return;
    }

    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');

    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState(null, '', urls.urlVisivel);
    }

    fetch(urls.urlAjax, {
      method: 'GET',
      credentials: 'same-origin',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      signal: controller ? controller.signal : undefined
    })
      .then(function (resp) {
        if (!resp.ok) throw new Error('HTTP ' + resp.status);
        return resp.json();
      })
      .then(function (data) {
        if (!data || data.sucesso !== true || typeof data.html !== 'string') {
          window.location.href = urls.urlVisivel;
          return;
        }

        areaResultados.innerHTML = data.html;

        var efetivos = data.filtros ? Object.assign({}, f, {
          filtro_usuario:    String(data.filtros.filtro_usuario || ''),
          filtro_celula:     String(data.filtros.filtro_celula || ''),
          filtro_serie:      String(data.filtros.filtro_serie || ''),
          filtro_periodo:    String(data.filtros.filtro_periodo || ''),
          filtro_disciplina: String(data.filtros.filtro_disciplina || ''),
          filtro_salas:      String(data.filtros.filtro_salas || '')
        }) : f;

        if (data.opcoes) {
          if (selectUsuario && Array.isArray(data.opcoes.usuarios)) {
            sincronizarOptions(selectUsuario, data.opcoes.usuarios, efetivos.filtro_usuario, '-- 1. Usuário (Professor) --', isUsuarioBloqueado());
          }
          var usrOk = parseInt(efetivos.filtro_usuario || '0', 10) > 0;
          var celOk = usrOk && parseInt(efetivos.filtro_celula || '0', 10) > 0;
          var serOk = celOk && parseInt(efetivos.filtro_serie || '0', 10) > 0;
          var perOk = serOk && parseInt(efetivos.filtro_periodo || '0', 10) > 0;

          sincronizarOptions(selectCelula, data.opcoes.celulas, efetivos.filtro_celula, usrOk ? '-- 2. Célula --' : '-- Aguardando Usuário --');
          sincronizarOptions(selectSerie, data.opcoes.series, efetivos.filtro_serie, celOk ? '-- 3. Série --' : '-- Aguardando Célula --');
          sincronizarOptions(selectPeriodo, data.opcoes.periodos, efetivos.filtro_periodo, serOk ? '-- 4. Período --' : '-- Aguardando Série --');
          sincronizarOptions(selectDisc, data.opcoes.disciplinas, efetivos.filtro_disciplina, perOk ? '-- 5. Disciplina --' : '-- Aguardando Período --');
        }

        atualizarBotaoLimpar(efetivos, efetivos.filtro_salas);
        atualizarEstadoControles(efetivos);

        if (typeof onConcluido === 'function') {
          onConcluido(efetivos);
        }
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        window.location.href = urls.urlVisivel;
      })
      .finally(function () {
        if (reqAtual === controller) {
          reqAtual = null;
          areaResultados.classList.remove('is-atualizando');
        }
      });
  }

  /* Eventos da cascata */
  if (selectUsuario) {
    selectUsuario.addEventListener('change', function () {
      if (selectCelula)  selectCelula.value  = '';
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      carregarSemPiscar({
        filtro_usuario: selectUsuario.value,
        filtro_celula: '', filtro_serie: '', filtro_periodo: '', filtro_disciplina: '', filtro_salas: ''
      });
    });
  }

  if (selectCelula) {
    selectCelula.addEventListener('change', function () {
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      carregarSemPiscar({
        filtro_celula: selectCelula.value,
        filtro_serie: '', filtro_periodo: '', filtro_disciplina: '', filtro_salas: ''
      });
    });
  }

  if (selectSerie) {
    selectSerie.addEventListener('change', function () {
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      carregarSemPiscar({
        filtro_serie: selectSerie.value,
        filtro_periodo: '', filtro_disciplina: '', filtro_salas: ''
      });
    });
  }

  if (selectPeriodo) {
    selectPeriodo.addEventListener('change', function () {
      if (selectDisc) selectDisc.value = '';
      carregarSemPiscar({
        filtro_periodo: selectPeriodo.value,
        filtro_disciplina: '', filtro_salas: ''
      });
    });
  }

  if (selectDisc) {
    selectDisc.addEventListener('change', function () {
      carregarSemPiscar({
        filtro_disciplina: selectDisc.value,
        filtro_salas: ''
      });
    });
  }

  /* Delegação de eventos na área dinâmica (Limpar, Checkboxes, Carregar Salas e Gerar PDF) */
  document.addEventListener('click', function (ev) {
    var btnLimpar = ev.target.closest('#btnLimparFiltrosDc');
    if (btnLimpar) {
      ev.preventDefault();
      var usuarioReset = isUsuarioBloqueado() && selectUsuario ? selectUsuario.value : '';
      if (selectUsuario && !isUsuarioBloqueado()) selectUsuario.value = '';
      if (selectCelula)  selectCelula.value  = '';
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      carregarSemPiscar({
        filtro_usuario: usuarioReset,
        filtro_celula: '', filtro_serie: '', filtro_periodo: '', filtro_disciplina: '', filtro_salas: ''
      }, function () {
        window.notificarToast('info', 'Filtros redefinidos.');
      });
      return;
    }

    var btnCarregar = ev.target.closest('#btnCarregarSalasDc');
    if (btnCarregar) {
      var ids = Array.from(document.querySelectorAll('input[name="sala_check"]:checked')).map(function (c) { return c.value; });
      if (!ids.length) {
        window.alertaPadrao({
          icon: 'warning',
          title: 'Atenção',
          mensagem: 'Marque ao menos uma sala para carregar o Diário Completo.'
        });
        return;
      }
      carregarSemPiscar({ filtro_salas: ids.join(',') }, function () {
        window.notificarToast('success', ids.length + (ids.length === 1 ? ' sala carregada!' : ' salas carregadas!'));
      });
      return;
    }

    var btnPdf = ev.target.closest('#btnGerarDiarioCompleto');
    if (btnPdf) {
      gerarDiarioCompletoPdf();
    }
  });

  document.addEventListener('change', function (ev) {
    if (ev.target && ev.target.id === 'dc_marcar_todas') {
      var marcar = ev.target.checked;
      document.querySelectorAll('input[name="sala_check"]').forEach(function (c) {
        c.checked = marcar;
        var card = c.closest('.dc-sala-check-card');
        if (card) card.classList.toggle('is-checked', marcar);
      });
      return;
    }

    if (ev.target && ev.target.name === 'sala_check') {
      var cardAtual = ev.target.closest('.dc-sala-check-card');
      if (cardAtual) cardAtual.classList.toggle('is-checked', ev.target.checked);

      var todos = Array.from(document.querySelectorAll('input[name="sala_check"]'));
      var chkTodas = document.getElementById('dc_marcar_todas');
      if (chkTodas && todos.length > 0) {
        chkTodas.checked = todos.every(function (c) { return c.checked; });
      }
    }
  });

  /* Ajuste fino para versos com 35 a 48 dias */
  function ajustarVersoParaMuitosDias(elemento) {
    var folha = elemento.querySelector('.pdf-folha-a4-paisagem-verso');
    if (!folha) return;
    var totalDias = parseInt(folha.getAttribute('data-total-dias') || '0', 10);
    if (totalDias <= 34) return;

    elemento.querySelectorAll('.pdf-col-dia-head').forEach(function (el) {
      el.style.width = '11.5px'; el.style.minWidth = '11.5px'; el.style.fontSize = '5.2pt';
    });
    elemento.querySelectorAll('.pdf-checkbox-freq').forEach(function (el) {
      el.style.width = '11.5px'; el.style.height = '11.5px';
      el.style.minWidth = '11.5px'; el.style.fontSize = '6.2pt';
    });
    elemento.querySelectorAll('.pdf-col-dias-grupo').forEach(function (el) {
      el.style.gap = '1px';
    });
  }

  /* Geração de PDF único (Frente + Verso de cada sala selecionada) */
  async function gerarDiarioCompletoPdf() {
    var origem = Array.from(document.querySelectorAll('#moldes-impressao-dc .pagina-diario'));
    if (!origem.length) {
      window.alertaPadrao({
        icon: 'warning',
        title: 'Nada para imprimir',
        mensagem: 'Carregue ao menos uma sala antes de gerar o PDF.'
      });
      return;
    }

    if (typeof html2pdf === 'undefined') {
      window.alertaPadrao({
        icon: 'error',
        title: 'Biblioteca indisponível',
        mensagem: 'A biblioteca de geração de PDF não foi carregada. Verifique sua conexão.'
      });
      return;
    }

    var totalPaginas = origem.length;

    Swal.fire({
      title: 'Gerando Diário Completo...',
      text: 'Processando página 1 de ' + totalPaginas,
      allowOutsideClick: false,
      customClass: { container: 'swal-fil-container', popup: 'swal-fil-popup', title: 'swal-fil-titulo' },
      didOpen: function () { Swal.showLoading(); }
    });

    var opcoes = {
      margin:      [3, 8, 5, 8],
      image:       { type: 'jpeg', quality: 0.98 },
      html2canvas: { scale: 2, useCORS: true, letterRendering: true, scrollY: 0, scrollX: 0 },
      jsPDF:       { unit: 'mm', format: 'a4', orientation: 'landscape' }
    };

    var captura = document.createElement('div');
    captura.style.position   = 'fixed';
    captura.style.top        = '0';
    captura.style.left       = '0';
    captura.style.width      = '281mm';
    captura.style.background = '#ffffff';
    captura.style.zIndex     = '-9999';
    captura.style.opacity    = '1';
    document.body.appendChild(captura);

    var pdf = null;

    try {
      for (var i = 0; i < totalPaginas; i++) {
        Swal.update({ text: 'Processando página ' + (i + 1) + ' de ' + totalPaginas });

        var clone = origem[i].cloneNode(true);
        clone.removeAttribute('id');
        ajustarVersoParaMuitosDias(clone);

        captura.innerHTML = '';
        captura.appendChild(clone);

        if (i === 0) {
          pdf = await html2pdf().set(opcoes).from(clone).toPdf().get('pdf');
        } else {
          var canvas   = await html2pdf().set(opcoes).from(clone).toCanvas().get('canvas');
          var alturaMm = canvas.height * LARGURA_PAGINA_MM / canvas.width;
          pdf.addPage('a4', 'landscape');
          pdf.addImage(canvas.toDataURL('image/jpeg', 0.98), 'JPEG', 8, 3, LARGURA_PAGINA_MM, alturaMm);
        }
      }

      var url = URL.createObjectURL(pdf.output('blob'));
      Swal.close();
      window.notificarToast('success', 'PDF gerado com ' + totalPaginas + ' página(s)!');

      Swal.fire({
        title: 'Diário Completo — ' + totalPaginas + ' página(s)',
        html:
          '<div style="width: 88vw; height: 70vh;">' +
          '<iframe src="' + url + '" style="width: 100%; height: 100%; border: 1px solid #cbd5e1; border-radius: 6px;"></iframe>' +
          '</div>' +
          '<div style="margin-top: 14px; text-align: left;">' +
          '<a href="' + url + '" download="diario_completo.pdf" class="swal-fil-btn" style="display:inline-flex; align-items:center; gap:6px;">Baixar diario_completo.pdf</a>' +
          '</div>',
        width: '92vw',
        showConfirmButton: true,
        confirmButtonText: 'Fechar Visualização',
        buttonsStyling: false,
        customClass: {
          container: 'swal-fil-container',
          popup: 'swal-fil-popup',
          title: 'swal-fil-titulo',
          confirmButton: 'swal-fil-btn'
        }
      });
    } catch (err) {
      console.error('Erro ao gerar Diário Completo:', err);
      Swal.close();
      window.alertaPadrao({
        icon: 'error',
        title: 'Erro ao gerar PDF',
        mensagem: 'Não foi possível gerar o PDF. Verifique o console (F12) para mais detalhes.'
      });
    } finally {
      if (document.body.contains(captura)) {
        document.body.removeChild(captura);
      }
    }
  }

  atualizarEstadoControles(lerFiltros());
})();
</script>