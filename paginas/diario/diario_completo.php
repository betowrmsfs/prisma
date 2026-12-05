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

if (!function_exists('dcAssetVersionado')) {
    /**
     * Retorna a URL do asset com ?v=timestamp do arquivo (evita cache antigo após alterações).
     * Os arquivos ficam em /prisma/estilos e /prisma/scripts (dois níveis acima de /prisma/paginas/diario).
     */
    function dcAssetVersionado(string $caminhoRelativo): string {
        $url  = assetDiarioCompleto($caminhoRelativo);
        $fs   = __DIR__ . '/../../' . ltrim($caminhoRelativo, '/');
        $mtime = is_file($fs) ? (int) @filemtime($fs) : 0;
        if ($mtime > 0) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . 'v=' . $mtime;
        }
        return $url;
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
        <div class="dc-pdf-acoes">
          <button type="button" id="btnVisualizarDiarioCompleto" class="dc-btn-ver">
            <i class="ti ti-eye" aria-hidden="true"></i>
            Visualizar PDF
          </button>
          <button type="button" id="btnGerarDiarioCompleto" class="dc-btn-pdf">
            <i class="ti ti-download" aria-hidden="true"></i>
            Baixar PDF (<?= $total_salas ?> sala(s) · <?= $total_paginas ?> página(s))
          </button>
        </div>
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

<link rel="stylesheet" href="<?= e(dcAssetVersionado('estilos/diario_completo.css')) ?>">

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
                aria-label=" Usuário (Professor)">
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

      <label class="dc-select-campo <?= ($filtro_usuario <= 0) ? 'is-disabled' : '' ?>">
        <i class="ti ti-layout-grid" aria-hidden="true"></i>
        <select id="filtro_celula"
                class="<?= ($filtro_usuario <= 0) ? 'select-disabled' : '' ?>"
                <?= ($filtro_usuario <= 0) ? 'disabled' : '' ?>
                aria-label="2. Célula">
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

      <label class="dc-select-campo <?= ($filtro_celula <= 0) ? 'is-disabled' : '' ?>">
        <i class="ti ti-school" aria-hidden="true"></i>
        <select id="filtro_serie"
                class="<?= ($filtro_celula <= 0) ? 'select-disabled' : '' ?>"
                <?= ($filtro_celula <= 0) ? 'disabled' : '' ?>
                aria-label="3. Série">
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

      <label class="dc-select-campo <?= ($filtro_serie <= 0) ? 'is-disabled' : '' ?>">
        <i class="ti ti-calendar-event" aria-hidden="true"></i>
        <select id="filtro_periodo"
                class="<?= ($filtro_serie <= 0) ? 'select-disabled' : '' ?>"
                <?= ($filtro_serie <= 0) ? 'disabled' : '' ?>
                aria-label="4. Período">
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

      <label class="dc-select-campo <?= ($filtro_periodo <= 0) ? 'is-disabled' : '' ?>">
        <i class="ti ti-book-2" aria-hidden="true"></i>
        <select id="filtro_disciplina"
                class="<?= ($filtro_periodo <= 0) ? 'select-disabled' : '' ?>"
                <?= ($filtro_periodo <= 0) ? 'disabled' : '' ?>
                aria-label="5. Disciplina">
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

      <a class="btn-ghost dc-btn-limpar<?= $tem_algum_filtro ? '' : ' is-oculto' ?>"
         id="btnLimparFiltrosDc"
         href="blank.php?pagina=diario/diario_completo"
         <?= $tem_algum_filtro ? '' : 'aria-hidden="true" tabindex="-1"' ?>>Limpar</a>
    </div>
  </div>

  <div id="areaResultadosDiarioCompleto">
    <?php $renderizarAreaDiarioCompleto(); ?>
  </div>
</section>

<script src="<?= e(dcAssetVersionado('scripts/diario_completo.js')) ?>"></script>