<?php
/**
 * PRISMA - Exportação de Alunos da Sala (Excel)
 * Caminho: /prisma/paginas/diario/exportar.php (blank.php?pagina=diario/exportar)
 * Arquivo único contendo PHP, HTML, CSS e JavaScript no padrão PRISMA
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

$pagina_atual = 'diario/exportar';

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetExportar')) {
    function assetExportar(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('exportarIdUsuarioLogado')) {
    function exportarIdUsuarioLogado(): int {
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

if (!function_exists('exportarColunasFuncao')) {
    function exportarColunasFuncao(PDO $pdo): array {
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

$usuario_logado_id = exportarIdUsuarioLogado();
$swal_alerta       = '';

$filtro_usuario    = max(0, (int) ($_GET['filtro_usuario'] ?? 0));
$filtro_celula     = max(0, (int) ($_GET['filtro_celula'] ?? 0));
$filtro_serie      = max(0, (int) ($_GET['filtro_serie'] ?? 0));
$filtro_periodo    = max(0, (int) ($_GET['filtro_periodo'] ?? 0));
$filtro_disciplina = max(0, (int) ($_GET['filtro_disciplina'] ?? 0));
$filtro_sala_id    = max(0, (int) ($_GET['filtro_sala_id'] ?? 0)); // sala_disc_prof.id

/* =========================================================================
   CARREGA DADOS DO USUÁRIO LOGADO E VERIFICA CARGO (usuarios.cargo -> funcoes.id)
   ========================================================================= */
$usuarios_lista    = [];
$usuario_eh_prof   = false;
$dados_usuario_log = null;

if ($usuario_logado_id > 0) {
    $colunasFuncao = exportarColunasFuncao($pdo);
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
   CONSULTA EM CASCATA DOS FILTROS, ALUNOS DA SALA E NOTAS EXISTENTES
   ========================================================================= */
$celulas_lista      = [];
$series_lista       = [];
$periodos_lista     = [];
$disciplinas_lista  = [];
$salas_dropdown     = [];
$alunos_lista       = [];
$detalhes_cabecalho = [];
$filtros_completos  = false;
$total_com_notas    = 0;

if ($usuario_logado_id > 0) {
    // 1. Células do professor selecionado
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

    // 2. Séries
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

    // 3. Períodos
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

    // 4. Disciplinas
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

    // 5. Salas Específicas, Alunos da Sala e Notas (tabela notas via sala_disc_prof)
    if ($filtro_usuario > 0 && $filtro_celula > 0 && $filtro_serie > 0 && $filtro_periodo > 0 && $filtro_disciplina > 0) {
        $filtros_completos = true;

        $sql_salas = "SELECT sdp.id AS sala_disc_id,
                             sdp.sala AS sala_fk,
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

        if ($filtro_sala_id > 0) {
            // Valida o vínculo completo em sala_disc_prof garantindo todos os parâmetros selecionados
            $stmt_detalhes_sala = $pdo->prepare("
                SELECT sdp.id AS sala_disc_id,
                       sdp.professor,
                       sdp.disciplina,
                       sdp.periodo,
                       sdp.ano AS sdp_ano,
                       sdp.sala AS sala_fk,
                       s.id AS sala_id_tabela,
                       s.gstp,
                       s.turno,
                       d.nome AS disciplina_nome,
                       p.descricao AS periodo_descricao,
                       p.sigla AS periodo_sigla,
                       p.ano AS periodo_ano,
                       p.dtainicio,
                       p.dtafim,
                       ser.descricao AS serie_descricao,
                       cel.descricao AS celula_descricao,
                       u.nome AS professor_nome
                  FROM sala_disc_prof sdp
            INNER JOIN salas s ON s.id = sdp.sala
            INNER JOIN series ser ON ser.id = s.serie
            INNER JOIN celulas cel ON cel.id = s.celula
            INNER JOIN disciplinas d ON d.id = sdp.disciplina
            INNER JOIN periodos p ON p.id = sdp.periodo
             LEFT JOIN usuarios u ON u.id = sdp.professor
                 WHERE sdp.id = :sdp_id
                   AND sdp.professor = :prof_id
                   AND sdp.periodo = :per_id
                   AND sdp.disciplina = :disc_id
                   AND s.celula = :cel_id
                   AND s.serie = :ser_id
                 LIMIT 1
            ");
            $stmt_detalhes_sala->execute([
                ':sdp_id'  => $filtro_sala_id,
                ':prof_id' => $filtro_usuario,
                ':per_id'  => $filtro_periodo,
                ':disc_id' => $filtro_disciplina,
                ':cel_id'  => $filtro_celula,
                ':ser_id'  => $filtro_serie
            ]);
            $dados_vinculo = $stmt_detalhes_sala->fetch(PDO::FETCH_ASSOC);

            if ($dados_vinculo) {
                $detalhes_cabecalho = $dados_vinculo;
                $sala_disc_prof_id  = (int) $dados_vinculo['sala_disc_id'];
                $sala_id_tabela     = (int) ($dados_vinculo['sala_id_tabela'] ?? 0);
                $ano_referencia     = (int) ($dados_vinculo['sdp_ano'] ?: ($dados_vinculo['periodo_ano'] ?: date('Y')));

                try {
                    $stmt_alunos = $pdo->prepare("
                        SELECT DISTINCT a.id, a.codigo, a.nome
                          FROM alunos_sala as_rel
                    INNER JOIN alunos a ON as_rel.Aluno = a.id
                         WHERE as_rel.Sala = :sala_id
                           AND (as_rel.Ano = :ano_ref OR as_rel.Ano IS NULL)
                      ORDER BY a.nome ASC, a.id ASC
                    ");
                    $stmt_alunos->execute([
                        ':sala_id' => $sala_id_tabela,
                        ':ano_ref' => $ano_referencia
                    ]);
                    $alunos_lista = $stmt_alunos->fetchAll(PDO::FETCH_ASSOC);
                } catch (Throwable $e_alunos) {
                    $alunos_lista = [];
                }

                if (empty($alunos_lista)) {
                    try {
                        $stmt_alunos_fb = $pdo->prepare("
                            SELECT DISTINCT a.id, a.codigo, a.nome
                              FROM alunos_sala as_rel
                        INNER JOIN alunos a ON as_rel.Aluno = a.id
                             WHERE as_rel.Sala = :sala_id
                          ORDER BY a.nome ASC, a.id ASC
                        ");
                        $stmt_alunos_fb->execute([':sala_id' => $sala_id_tabela]);
                        $alunos_lista = $stmt_alunos_fb->fetchAll(PDO::FETCH_ASSOC);
                    } catch (Throwable $e_fb) {
                        $swal_alerta = "alertaPadrao({ icon: 'error', title: 'Erro na Consulta', mensagem: 'Não foi possível carregar os alunos através da tabela alunos_sala.' });";
                    }
                }

                // Busca notas existentes na tabela notas vinculadas ao sala_disc_prof.id e ano
                if (!empty($alunos_lista)) {
                    $mapa_notas = [];
                    try {
                        $stmt_notas = $pdo->prepare("
                            SELECT n.aluno, n.nota
                              FROM notas n
                        INNER JOIN sala_disc_prof sdp ON sdp.id = n.sala
                        INNER JOIN salas s ON s.id = sdp.sala
                             WHERE n.sala = :sdp_id
                               AND sdp.professor = :prof_id
                               AND sdp.periodo = :per_id
                               AND sdp.disciplina = :disc_id
                               AND s.celula = :cel_id
                               AND s.serie = :ser_id
                               AND (n.ano = :ano_ref OR n.ano IS NULL)
                          ORDER BY n.id ASC
                        ");
                        $stmt_notas->execute([
                            ':sdp_id'  => $sala_disc_prof_id,
                            ':prof_id' => $filtro_usuario,
                            ':per_id'  => $filtro_periodo,
                            ':disc_id' => $filtro_disciplina,
                            ':cel_id'  => $filtro_celula,
                            ':ser_id'  => $filtro_serie,
                            ':ano_ref' => $ano_referencia
                        ]);

                        foreach ($stmt_notas->fetchAll(PDO::FETCH_ASSOC) as $row_nota) {
                            $aluno_nota_id = (int) ($row_nota['aluno'] ?? 0);
                            if ($aluno_nota_id > 0 && $row_nota['nota'] !== null && $row_nota['nota'] !== '') {
                                $mapa_notas[$aluno_nota_id] = (float) $row_nota['nota'];
                            }
                        }
                    } catch (Throwable $e_notas) {
                        // Caso haja erro ao consultar notas, mantém a coluna de média vazia sem interromper a listagem
                    }

                    foreach ($alunos_lista as &$al_item) {
                        $al_id = (int) ($al_item['id'] ?? 0);
                        if (isset($mapa_notas[$al_id])) {
                            $al_item['media'] = $mapa_notas[$al_id];
                            $total_com_notas++;
                        } else {
                            $al_item['media'] = null;
                        }
                    }
                    unset($al_item);
                }
            } else {
                $filtro_sala_id = 0;
            }
        }
    } else {
        $filtro_sala_id = 0;
    }
}

$total_alunos_sala = count($alunos_lista);

$nome_arquivo_excel = 'alunos_sala.xlsx';
if (!empty($detalhes_cabecalho)) {
    $gstp_limpo = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) ($detalhes_cabecalho['gstp'] ?? 'sala'));
    $disc_ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', (string) ($detalhes_cabecalho['disciplina_nome'] ?? 'disciplina'));
    $disc_limpa = preg_replace('/[^a-zA-Z0-9_-]/', '_', $disc_ascii !== false ? $disc_ascii : 'disciplina');
    $nome_arquivo_excel = strtolower("alunos_{$gstp_limpo}_{$disc_limpa}.xlsx");
}

$url_atual_exportar = 'blank.php?pagina=' . $pagina_atual
    . '&filtro_usuario=' . $filtro_usuario
    . '&filtro_celula=' . $filtro_celula
    . '&filtro_serie=' . $filtro_serie
    . '&filtro_periodo=' . $filtro_periodo
    . '&filtro_disciplina=' . $filtro_disciplina
    . '&filtro_sala_id=' . $filtro_sala_id;

$renderizarAreaExportar = function () use (
    $filtro_usuario,
    $filtros_completos,
    $filtro_sala_id,
    $alunos_lista,
    $detalhes_cabecalho,
    $total_alunos_sala,
    $total_com_notas,
    $nome_arquivo_excel
): void {
?>
  <div class="exportar-painel"
       id="painelDadosExportar"
       data-alunos="<?= e(json_encode($alunos_lista, JSON_UNESCAPED_UNICODE)) ?>"
       data-arquivo="<?= e($nome_arquivo_excel) ?>">

    <div class="exportar-painel-topo">
      <h3 class="exportar-painel-titulo">
        <i class="ti ti-file-spreadsheet" aria-hidden="true"></i>
        Pré-visualização da Planilha (ALUNO, RA, NOME, MÉDIA)
        <?php if (!empty($detalhes_cabecalho['gstp'])): ?>
          — Sala <?= e($detalhes_cabecalho['gstp']) ?> [<?= e($detalhes_cabecalho['turno'] ?? '') ?>] · <?= e($detalhes_cabecalho['disciplina_nome'] ?? '') ?>
        <?php endif; ?>
      </h3>

      <div class="exportar-painel-topo-acoes">
        <?php if ($filtros_completos && $filtro_sala_id > 0 && $total_alunos_sala > 0): ?>
          <span class="exportar-painel-badge"><?= $total_alunos_sala ?> <?= $total_alunos_sala === 1 ? 'aluno' : 'alunos' ?> · <?= $total_com_notas ?> com nota</span>
          <button type="button" onclick="gerarExcelAlunos()" class="exportar-btn-excel">
            <i class="ti ti-download" aria-hidden="true"></i> Gerar Excel (.xlsx)
          </button>
        <?php endif; ?>
      </div>
    </div>

    <div class="exportar-painel-corpo">
      <?php if ($filtro_usuario <= 0): ?>
        <div class="alunos-vazio">
          Selecione o professor e conclua os filtros acima para habilitar a sala e a pré-visualização da planilha.
        </div>
      <?php elseif (!$filtros_completos): ?>
        <div class="alunos-vazio">
          Conclua Célula, Série, Período e Disciplina para habilitar a seleção da sala específica.
        </div>
      <?php elseif ($filtro_sala_id <= 0): ?>
        <div class="alunos-vazio">
          Selecione uma sala específica no passo 6 para exibir os alunos matriculados e gerar o arquivo Excel.
        </div>
      <?php else: ?>

        <?php if (!empty($detalhes_cabecalho)):
            $dt_inicio_fmt = !empty($detalhes_cabecalho['dtainicio']) ? date('d/m/Y', strtotime($detalhes_cabecalho['dtainicio'])) : '--/--/----';
            $dt_fim_fmt    = !empty($detalhes_cabecalho['dtafim']) ? date('d/m/Y', strtotime($detalhes_cabecalho['dtafim'])) : '--/--/----';
        ?>
          <div class="exportar-resumo-box">
            <div class="exportar-resumo-item">
              <i class="ti ti-user-check" aria-hidden="true"></i>
              <span><strong>Professor(a):</strong> <?= e($detalhes_cabecalho['professor_nome'] ?? '') ?></span>
            </div>
            <div class="exportar-resumo-item">
              <i class="ti ti-layout-grid" aria-hidden="true"></i>
              <span><strong>Célula / Série:</strong> <?= e($detalhes_cabecalho['celula_descricao'] ?? '') ?> — <?= e($detalhes_cabecalho['serie_descricao'] ?? '') ?></span>
            </div>
            <div class="exportar-resumo-item">
              <i class="ti ti-door" aria-hidden="true"></i>
              <span><strong>Sala (GSTP) / Turno:</strong> <?= e($detalhes_cabecalho['gstp'] ?? '') ?> [<?= e($detalhes_cabecalho['turno'] ?? '') ?>]</span>
            </div>
            <div class="exportar-resumo-item">
              <i class="ti ti-book-2" aria-hidden="true"></i>
              <span><strong>Disciplina:</strong> <?= e($detalhes_cabecalho['disciplina_nome'] ?? '') ?></span>
            </div>
            <div class="exportar-resumo-item">
              <i class="ti ti-calendar-event" aria-hidden="true"></i>
              <span><strong>Período:</strong> <?= e($detalhes_cabecalho['periodo_descricao'] ?? '') ?> (<?= $dt_inicio_fmt ?> até <?= $dt_fim_fmt ?>)</span>
            </div>
            <div class="exportar-resumo-item">
              <i class="ti ti-users" aria-hidden="true"></i>
              <span><strong>Alunos / Notas:</strong> <?= $total_alunos_sala ?> aluno(s) · <?= $total_com_notas ?> nota(s) localizada(s)</span>
            </div>
          </div>
        <?php endif; ?>

        <?php if (empty($alunos_lista)): ?>
          <div class="alunos-vazio">
            Nenhum aluno encontrado na tabela <strong>alunos_sala</strong> para a sala selecionada.
          </div>
        <?php else: ?>
          <div class="exportar-tabela-wrap">
            <table class="exportar-tabela" id="tabela-exportar-alunos">
              <thead>
                <tr>
                  <th style="width: 110px; text-align: center;">ALUNO</th>
                  <th style="width: 160px; text-align: center;">RA</th>
                  <th>NOME</th>
                  <th style="width: 120px; text-align: center;">MÉDIA</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($alunos_lista as $al):
                    $alunoId  = (int) ($al['id'] ?? 0);
                    $codRaw   = trim((string) ($al['codigo'] ?? ''));
                    $nomeAlu  = (string) ($al['nome'] ?? '');
                    $temMedia = isset($al['media']) && $al['media'] !== null && $al['media'] !== '';
                    $mediaFmt = $temMedia ? number_format((float) $al['media'], 2, ',', '.') : '';
                ?>
                  <tr>
                    <td style="text-align: center;">
                      <span class="exportar-badge-id"><?= $alunoId ?></span>
                    </td>
                    <td style="text-align: center;">
                      <span class="exportar-badge-ra"><?= e($codRaw !== '' ? $codRaw : '—') ?></span>
                    </td>
                    <td class="exportar-td-nome"><?= e($nomeAlu) ?></td>
                    <td style="text-align: center;">
                      <?php if ($temMedia): ?>
                        <span class="exportar-badge-nota"><?= e($mediaFmt) ?></span>
                      <?php else: ?>
                        <span style="color: #94a3b8;">—</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

      <?php endif; ?>
    </div>

    <div class="exportar-acoes-barra">
      <div class="exportar-acoes-info">
        <i class="ti ti-info-circle" aria-hidden="true"></i>
        <span>A planilha exportada contém <strong>ALUNO</strong> (ID), <strong>RA</strong>, <strong>NOME</strong> e <strong>MÉDIA</strong> preenchida automaticamente quando já lançada na tabela de notas.</span>
      </div>

      <div>
        <?php if ($filtros_completos && $filtro_sala_id > 0 && !empty($alunos_lista)): ?>
          <button type="button" onclick="gerarExcelAlunos()" class="exportar-btn-salvar">
            <i class="ti ti-file-spreadsheet" aria-hidden="true"></i> Baixar Planilha Excel (.xlsx)
          </button>
        <?php else: ?>
          <button type="button"
                  class="exportar-btn-salvar is-desabilitado"
                  onclick="alertaPadrao({ icon: 'info', title: 'Atenção', mensagem: 'Selecione a sala específica para gerar e baixar a planilha Excel.' });">
            <i class="ti ti-file-spreadsheet" aria-hidden="true"></i> Baixar Planilha Excel (.xlsx)
          </button>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php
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
    $renderizarAreaExportar();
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
        }, $salas_dropdown)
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
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<link rel="stylesheet" href="<?= e(assetExportar('estilos/alunos.css')) ?>">

<style id="estilos-prisma-exportar">
/* ========================================================================== */
/* PRISMA - Estilos da Rotina de Exportação de Alunos (Excel)                 */
/* ========================================================================== */

/* Barra de caminho (breadcrumb) padrão PRISMA */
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

.prisma-caminho-bar .sep {
  color: var(--text-500, #94a3b8);
}

.prisma-caminho-bar .item {
  color: var(--text-200, #e2e8f0);
}

.prisma-caminho-bar .atual {
  color: var(--text-100, #f1f5f9);
  font-weight: 600;
}

/* Barra superior e filtros em cascata (2 linhas de 3 colunas) */
.exportar-toolbar {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 14px;
  margin-bottom: 14px;
}

.exportar-toolbar-titulo {
  width: 100%;
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
}

.exportar-filtros-form {
  width: 100%;
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 10px;
  margin: 0;
  min-width: 0;
}

.exportar-filtros-linha {
  display: flex;
  align-items: center;
  flex-wrap: nowrap;
  gap: 8px;
  width: 100%;
  min-width: 0;
}

.exportar-select-campo {
  height: 38px;
  box-sizing: border-box;
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 0 10px;
  min-width: 0;
  flex: 1 1 0;
  border-radius: 8px;
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.16));
  background: var(--bg-800, #0f2440);
  color: var(--text-500, #94a3b8);
  margin: 0;
}

.exportar-select-campo i {
  flex: 0 0 auto;
  font-size: 14px;
}

.exportar-select-campo:focus-within {
  border-color: #64748b;
  box-shadow: 0 0 0 3px rgba(51, 68, 95, 0.25);
}

.exportar-select-campo.is-disabled {
  opacity: 0.58;
  cursor: not-allowed;
}

.exportar-select-campo.is-locked {
  opacity: 0.9;
  border-color: rgba(148, 163, 184, 0.35);
}

.exportar-select-campo select {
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

.exportar-select-campo select:disabled {
  cursor: not-allowed;
}

.exportar-select-campo select option {
  background: var(--bg-700, #132c4e);
  color: var(--text-100, #f1f5f9);
}

.exportar-filtros-form .alunos-limpar {
  height: 38px;
  padding: 0 16px;
  box-sizing: border-box;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  margin: 0;
  font-family: inherit;
  font-size: 12.5px;
  font-weight: 500;
  line-height: 1;
  border-radius: 8px;
  cursor: pointer;
  text-decoration: none;
  white-space: nowrap;
  flex: 0 0 auto;
}

.select-disabled,
.select-locked {
  background-color: var(--bg-800, #0f2440) !important;
  cursor: not-allowed;
}

/* Painel principal da pré-visualização */
.exportar-painel {
  margin-top: 6px;
  background: #ffffff;
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  overflow: hidden;
  box-shadow: 0 6px 18px rgba(15, 23, 42, 0.12);
}

.exportar-painel-topo {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 10px;
  padding: 11px 16px;
  background: #33445f;
  border-bottom: 1px solid #222d32;
  color: #ffffff;
}

.exportar-painel-titulo {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: 13.5px;
  font-weight: 600;
  color: #ffffff;
}

.exportar-painel-topo-acoes {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.exportar-painel-badge {
  display: inline-flex;
  align-items: center;
  padding: 2px 10px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 600;
  background: rgba(255, 255, 255, 0.14);
  color: #ffffff;
  border: 0.5px solid rgba(255, 255, 255, 0.28);
  white-space: nowrap;
}

.exportar-btn-excel {
  height: 30px;
  padding: 0 13px;
  box-sizing: border-box;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border-radius: 6px;
  border: 1px solid #15803d;
  background: #16a34a;
  color: #ffffff;
  font-family: inherit;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: background-color 0.15s ease, transform 0.15s ease;
}

.exportar-btn-excel:hover {
  background: #15803d;
  transform: translateY(-1px);
}

.exportar-painel-corpo {
  padding: 16px;
  background: #f8fafc;
}

/* Resumo do vínculo da sala selecionada */
.exportar-resumo-box {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px 14px;
  padding: 12px 14px;
  margin-bottom: 14px;
  border-radius: 8px;
  background: #edf0f4;
  border: 1px solid #cbd5e1;
  font-size: 12.5px;
  color: #1e293b;
}

.exportar-resumo-item {
  display: flex;
  align-items: center;
  gap: 7px;
  min-width: 0;
}

.exportar-resumo-item i {
  flex: 0 0 auto;
  font-size: 15px;
  color: #33445f;
}

.exportar-resumo-item span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* Tabela de pré-visualização no padrão PRISMA */
.exportar-tabela-wrap {
  width: 100%;
  overflow-x: auto;
  border-radius: 8px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
}

.exportar-tabela {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}

.exportar-tabela thead th {
  background: #33445f;
  color: #ffffff;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.3px;
  padding: 10px 12px;
  border-bottom: 1px solid #222d32;
  text-align: left;
  white-space: nowrap;
}

.exportar-tabela tbody td {
  padding: 9px 12px;
  border-bottom: 1px solid #e2e8f0;
  color: #1e293b;
  vertical-align: middle;
}

.exportar-tabela tbody tr:nth-child(even) {
  background: #f8fafc;
}

.exportar-tabela tbody tr:hover {
  background: #edf0f4;
}

.exportar-tabela tbody tr:last-child td {
  border-bottom: none;
}

.exportar-badge-id {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 42px;
  padding: 2px 8px;
  border-radius: 5px;
  background: #132c4e;
  color: #ffffff;
  font-size: 11.5px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.exportar-badge-ra {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 2px 9px;
  border-radius: 5px;
  background: #edf0f4;
  border: 1px solid #cbd5e1;
  color: #33445f;
  font-size: 12px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.exportar-badge-nota {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 54px;
  padding: 2px 9px;
  border-radius: 5px;
  background: #dcfce7;
  border: 1px solid #86efac;
  color: #166534;
  font-size: 12px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.exportar-td-nome {
  font-weight: 600;
  color: #1e293b;
}

/* Barra inferior de ações */
.exportar-acoes-barra {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
  padding: 12px 16px;
  background: #edf0f4;
  border-top: 1px solid #cbd5e1;
}

.exportar-acoes-info {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 12px;
  color: #33445f;
}

.exportar-btn-salvar {
  height: 36px;
  padding: 0 20px;
  box-sizing: border-box;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  border-radius: 8px;
  border: 1px solid #222d32;
  background: #33445f;
  color: #ffffff;
  font-family: inherit;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: background-color 0.15s ease, transform 0.15s ease;
}

.exportar-btn-salvar:hover:not(.is-desabilitado) {
  background: #263548;
  transform: translateY(-1px);
}

.exportar-btn-salvar.is-desabilitado {
  opacity: 0.6;
}

/* Atualização silenciosa sem piscar */
#areaResultadosExportar.is-atualizando {
  opacity: 0.68;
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

.swal-fil-entrada {
  animation: swalFilEntrada 0.35s cubic-bezier(0.16, 1, 0.3, 1) !important;
}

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

.swal-fil-acoes {
  margin-top: 20px !important;
  gap: 10px;
}

.swal-fil-btn {
  background-color: #33445f !important;
  color: #ffffff !important;
  border: 1px solid #222d32 !important;
  border-radius: 6px !important;
  font-weight: 600 !important;
  font-size: 13.5px !important;
  padding: 8px 20px !important;
  cursor: pointer;
}

.swal-fil-btn:hover {
  background-color: #263548 !important;
}

.swal-fil-btn-cancelar {
  background-color: #edf0f4 !important;
  color: #1f2937 !important;
  border: 1px solid #cbd5e1 !important;
}

.swal-fil-btn-cancelar:hover {
  background-color: #e2e8f0 !important;
}

/* Responsividade */
@media (max-width: 1150px) {
  .exportar-filtros-linha {
    flex-wrap: wrap;
    width: 100%;
  }
  .exportar-select-campo {
    flex: 1 1 200px;
  }
  .exportar-resumo-box {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 640px) {
  .exportar-resumo-box {
    grid-template-columns: 1fr;
  }
  .swal-fil-popup {
    min-width: 0;
    width: 92vw !important;
  }
}
</style>

<script>
  window.swalAlertaScriptExportar = <?= json_encode(!empty($swal_alerta) ? $swal_alerta : '', JSON_UNESCAPED_UNICODE) ?>;
</script>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Exportar alunos da sala</span>
</nav>

<section class="card alunos-card">
  <div class="exportar-toolbar">
    <div class="exportar-toolbar-titulo">
      <div class="card-title">Exportação de Alunos da Sala</div>
      <div class="card-note">Geração de planilha Excel (ALUNO, RA, NOME e MÉDIA)</div>
    </div>

    <form id="formExportarAlunos" method="GET" action="blank.php" class="exportar-filtros-form">
      <!-- Linha 1: 1. Professor | 2. Célula | 3. Série -->
      <div class="exportar-filtros-linha exportar-filtros-linha-superior">
        <label class="exportar-select-campo <?= ($usuario_eh_prof) ? 'is-locked' : '' ?>">
          <i class="ti ti-user-check" aria-hidden="true"></i>
          <select name="filtro_usuario"
                  id="filtro_usuario"
                  class="<?= ($usuario_eh_prof) ? 'select-locked' : '' ?>"
                  <?= ($usuario_eh_prof) ? 'disabled' : '' ?>
                  aria-label="1. Professor">
            <?php if (!$usuario_eh_prof): ?>
              <option value="">-- 1. Professor --</option>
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

        <label class="exportar-select-campo <?= ($filtro_usuario <= 0) ? 'is-disabled' : '' ?>">
          <i class="ti ti-layout-grid" aria-hidden="true"></i>
          <select name="filtro_celula"
                  id="filtro_celula"
                  class="<?= ($filtro_usuario <= 0) ? 'select-disabled' : '' ?>"
                  <?= ($filtro_usuario <= 0) ? 'disabled' : '' ?>
                  aria-label="2. Célula">
            <option value=""><?= ($filtro_usuario <= 0) ? '-- Aguardando Professor --' : '-- 2. Célula --' ?></option>
            <?php foreach ($celulas_lista as $cel):
                $celId = (int) $cel['id'];
            ?>
              <option value="<?= $celId ?>" <?= ($filtro_celula === $celId) ? 'selected' : '' ?>>
                <?= e($cel['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="exportar-select-campo <?= ($filtro_celula <= 0) ? 'is-disabled' : '' ?>">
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
      </div>

      <!-- Linha 2: 4. Período | 5. Disciplina | 6. Sala + Limpar -->
      <div class="exportar-filtros-linha exportar-filtros-linha-inferior">
        <label class="exportar-select-campo <?= ($filtro_serie <= 0) ? 'is-disabled' : '' ?>">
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

        <label class="exportar-select-campo <?= ($filtro_periodo <= 0) ? 'is-disabled' : '' ?>">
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

        <label class="exportar-select-campo <?= (!$filtros_completos) ? 'is-disabled' : '' ?>">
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

        <?php if ((!$usuario_eh_prof && $filtro_usuario > 0) || $filtro_celula > 0 || $filtro_serie > 0 || $filtro_periodo > 0 || $filtro_disciplina > 0 || $filtro_sala_id > 0): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=<?= e($pagina_atual) ?>">Limpar</a>
        <?php endif; ?>
      </div>

      <div id="areaResultadosExportar">
        <?php $renderizarAreaExportar(); ?>
      </div>
    </form>
  </div>
</section>

<script>
(function () {
  'use strict';

  var PAGINA_ATUAL   = <?= json_encode($pagina_atual) ?>;
  var formExportar   = document.getElementById('formExportarAlunos');
  var selectUsuario  = document.getElementById('filtro_usuario');
  var selectCelula   = document.getElementById('filtro_celula');
  var selectSerie    = document.getElementById('filtro_serie');
  var selectPeriodo  = document.getElementById('filtro_periodo');
  var selectDisc     = document.getElementById('filtro_disciplina');
  var selectSala     = document.getElementById('filtro_sala_id');
  var areaResultados = document.getElementById('areaResultadosExportar');

  var reqAtual = null;

  window.escaparHtml = function (texto) {
    var div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
  };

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
      confirmButton: 'swal-fil-btn',
      cancelButton: 'swal-fil-btn swal-fil-btn-cancelar'
    }
  };

  window.alertaPadrao = function (opcoes) {
    if (typeof Swal === 'undefined') {
      window.alert((opcoes && opcoes.mensagem) || 'Aviso');
      return Promise.resolve();
    }
    var config = Object.assign({}, BASE_SWAL, opcoes || {});
    if (config.mensagem !== undefined) {
      config.html = '<p class="swal-fil-intro" style="text-align: left; margin: 0;">' + window.escaparHtml(String(config.mensagem)) + '</p>';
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
      filtro_disciplina: selectDisc    ? String(selectDisc.value || '').trim()    : '',
      filtro_sala_id:    selectSala    ? String(selectSala.value || '').trim()    : ''
    };
  }

  function filtrosCompletosParaSala(f) {
    var dados = f || lerFiltros();
    return (
      parseInt(dados.filtro_usuario || '0', 10) > 0 &&
      parseInt(dados.filtro_celula || '0', 10) > 0 &&
      parseInt(dados.filtro_serie || '0', 10) > 0 &&
      parseInt(dados.filtro_periodo || '0', 10) > 0 &&
      parseInt(dados.filtro_disciplina || '0', 10) > 0
    );
  }

  function setSelectHabilitado(selectEl, habilitado) {
    if (!selectEl) return;
    selectEl.disabled = !habilitado;
    selectEl.classList.toggle('select-disabled', !habilitado);
    var wrap = selectEl.closest('.exportar-select-campo');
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
    var discOk = filtrosCompletosParaSala(dados);

    if (selectUsuario) {
      var travado = isUsuarioBloqueado();
      selectUsuario.disabled = travado;
      var wrapUsr = selectUsuario.closest('.exportar-select-campo');
      if (wrapUsr) {
        wrapUsr.classList.toggle('is-locked', travado);
      }
    }

    setSelectHabilitado(selectCelula, usrOk);
    setSelectHabilitado(selectSerie, celOk);
    setSelectHabilitado(selectPeriodo, serOk);
    setSelectHabilitado(selectDisc, perOk);
    setSelectHabilitado(selectSala, discOk);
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

  function construirUrlExportar(opcoes) {
    var opts  = opcoes || {};
    var atual = lerFiltros();

    var f = {
      filtro_usuario:    opts.filtro_usuario    !== undefined ? String(opts.filtro_usuario).trim()    : atual.filtro_usuario,
      filtro_celula:     opts.filtro_celula     !== undefined ? String(opts.filtro_celula).trim()     : atual.filtro_celula,
      filtro_serie:      opts.filtro_serie      !== undefined ? String(opts.filtro_serie).trim()      : atual.filtro_serie,
      filtro_periodo:    opts.filtro_periodo    !== undefined ? String(opts.filtro_periodo).trim()    : atual.filtro_periodo,
      filtro_disciplina: opts.filtro_disciplina !== undefined ? String(opts.filtro_disciplina).trim() : atual.filtro_disciplina,
      filtro_sala_id:    opts.filtro_sala_id    !== undefined ? String(opts.filtro_sala_id).trim()    : atual.filtro_sala_id
    };

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', PAGINA_ATUAL);
    if (f.filtro_usuario)    paramsVisiveis.set('filtro_usuario', f.filtro_usuario);
    if (f.filtro_celula)     paramsVisiveis.set('filtro_celula', f.filtro_celula);
    if (f.filtro_serie)      paramsVisiveis.set('filtro_serie', f.filtro_serie);
    if (f.filtro_periodo)    paramsVisiveis.set('filtro_periodo', f.filtro_periodo);
    if (f.filtro_disciplina) paramsVisiveis.set('filtro_disciplina', f.filtro_disciplina);
    if (f.filtro_sala_id)    paramsVisiveis.set('filtro_sala_id', f.filtro_sala_id);

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax:    'blank.php?' + paramsAjax.toString(),
      filtros:    f
    };
  }

  function atualizarBotaoLimpar(f) {
    if (!formExportar) return;
    var btnLimpar = formExportar.querySelector('.alunos-limpar');
    var temFiltro = !!(
      (!isUsuarioBloqueado() && f.filtro_usuario) ||
      f.filtro_celula ||
      f.filtro_serie ||
      f.filtro_periodo ||
      f.filtro_disciplina ||
      f.filtro_sala_id
    );

    if (temFiltro && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=' + encodeURIComponent(PAGINA_ATUAL);
      link.textContent = 'Limpar';
      var linhaInferior = formExportar.querySelector('.exportar-filtros-linha-inferior') || formExportar;
      linhaInferior.appendChild(link);
    } else if (!temFiltro && btnLimpar) {
      btnLimpar.remove();
    }
  }

  function carregarResultadosSemPiscar(opcoes) {
    if (!areaResultados) return;
    var urls = construirUrlExportar(opcoes);
    var f    = urls.filtros;

    atualizarBotaoLimpar(f);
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
        if (!resp.ok) throw new Error('Falha na consulta: HTTP ' + resp.status);
        return resp.text();
      })
      .then(function (rawText) {
        var data = null;
        try {
          data = JSON.parse(rawText);
        } catch (parseErr) {
          throw new Error('Resposta AJAX inválida');
        }

        if (!data || data.sucesso !== true || typeof data.html !== 'string') {
          window.location.href = urls.urlVisivel;
          return;
        }

        areaResultados.innerHTML = data.html;

        var filtrosEfetivos = data.filtros ? Object.assign({}, f, {
          filtro_usuario:    data.filtros.filtro_usuario    !== undefined ? String(data.filtros.filtro_usuario || '')    : f.filtro_usuario,
          filtro_celula:     data.filtros.filtro_celula     !== undefined ? String(data.filtros.filtro_celula || '')     : f.filtro_celula,
          filtro_serie:      data.filtros.filtro_serie      !== undefined ? String(data.filtros.filtro_serie || '')      : f.filtro_serie,
          filtro_periodo:    data.filtros.filtro_periodo    !== undefined ? String(data.filtros.filtro_periodo || '')    : f.filtro_periodo,
          filtro_disciplina: data.filtros.filtro_disciplina !== undefined ? String(data.filtros.filtro_disciplina || '') : f.filtro_disciplina,
          filtro_sala_id:    data.filtros.filtro_sala_id    !== undefined ? String(data.filtros.filtro_sala_id || '')    : f.filtro_sala_id
        }) : f;

        if (data.opcoes) {
          if (selectUsuario && Array.isArray(data.opcoes.usuarios)) {
            sincronizarOptions(
              selectUsuario,
              data.opcoes.usuarios,
              filtrosEfetivos.filtro_usuario,
              '-- 1. Professor --',
              isUsuarioBloqueado()
            );
          }

          var usrOk  = parseInt(filtrosEfetivos.filtro_usuario || '0', 10) > 0;
          var celOk  = usrOk && parseInt(filtrosEfetivos.filtro_celula || '0', 10) > 0;
          var serOk  = celOk && parseInt(filtrosEfetivos.filtro_serie || '0', 10) > 0;
          var perOk  = serOk && parseInt(filtrosEfetivos.filtro_periodo || '0', 10) > 0;
          var discOk = filtrosCompletosParaSala(filtrosEfetivos);

          sincronizarOptions(
            selectCelula,
            data.opcoes.celulas,
            filtrosEfetivos.filtro_celula,
            usrOk ? '-- 2. Célula --' : '-- Aguardando Professor --'
          );
          sincronizarOptions(
            selectSerie,
            data.opcoes.series,
            filtrosEfetivos.filtro_serie,
            celOk ? '-- 3. Série --' : '-- Aguardando Célula --'
          );
          sincronizarOptions(
            selectPeriodo,
            data.opcoes.periodos,
            filtrosEfetivos.filtro_periodo,
            serOk ? '-- 4. Período --' : '-- Aguardando Série --'
          );
          sincronizarOptions(
            selectDisc,
            data.opcoes.disciplinas,
            filtrosEfetivos.filtro_disciplina,
            perOk ? '-- 5. Disciplina --' : '-- Aguardando Período --'
          );
          sincronizarOptions(
            selectSala,
            data.opcoes.salas,
            filtrosEfetivos.filtro_sala_id,
            discOk ? '-- 6. Escolha a Sala --' : '-- 6. Sala Específica --'
          );
        }

        atualizarEstadoControles(filtrosEfetivos);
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

  window.gerarExcelAlunos = function () {
    var painel = document.getElementById('painelDadosExportar');
    var dadosAlunos = [];
    var nomeArquivo = 'alunos_sala.xlsx';

    if (painel) {
      try {
        dadosAlunos = JSON.parse(painel.getAttribute('data-alunos') || '[]');
      } catch (e) {
        dadosAlunos = [];
      }
      nomeArquivo = painel.getAttribute('data-arquivo') || nomeArquivo;
    }

    if (!Array.isArray(dadosAlunos) || dadosAlunos.length === 0) {
      window.alertaPadrao({
        icon: 'warning',
        title: 'Sem Dados',
        mensagem: 'Não há alunos listados para exportar para o Excel.'
      });
      return;
    }

    if (typeof XLSX === 'undefined') {
      window.alertaPadrao({
        icon: 'error',
        title: 'Biblioteca Indisponível',
        mensagem: 'A biblioteca de geração de planilhas Excel não foi carregada. Recarregue a página.'
      });
      return;
    }

    try {
      var linhasPlanilha = [
        ['ALUNO', 'RA', 'NOME', 'MÉDIA']
      ];

      dadosAlunos.forEach(function (aluno) {
        var valorMedia = '';
        if (aluno.media !== null && aluno.media !== undefined && aluno.media !== '' && !isNaN(Number(aluno.media))) {
          valorMedia = Number(aluno.media);
        }

        linhasPlanilha.push([
          Number(aluno.id),
          String(aluno.codigo !== null && aluno.codigo !== undefined ? aluno.codigo : ''),
          String(aluno.nome !== null && aluno.nome !== undefined ? aluno.nome : ''),
          valorMedia
        ]);
      });

      var wb = XLSX.utils.book_new();
      var ws = XLSX.utils.aoa_to_sheet(linhasPlanilha);

      ws['!cols'] = [
        { wch: 12 }, // ALUNO
        { wch: 18 }, // RA
        { wch: 48 }, // NOME
        { wch: 14 }  // MÉDIA
      ];

      // Aplica formato numérico com duas casas decimais na coluna MÉDIA quando preenchida
      for (var r = 1; r < linhasPlanilha.length; r++) {
        var cellRef = XLSX.utils.encode_cell({ r: r, c: 3 });
        if (ws[cellRef] && typeof ws[cellRef].v === 'number') {
          ws[cellRef].z = '0.00';
        }
      }

      XLSX.utils.book_append_sheet(wb, ws, 'Alunos');
      XLSX.writeFile(wb, nomeArquivo);

      window.alertaPadrao({
        icon: 'success',
        title: 'Sucesso!',
        mensagem: 'Planilha "' + nomeArquivo + '" gerada e baixada com sucesso!',
        timer: 2500,
        showConfirmButton: false
      });
    } catch (erro) {
      console.error('Erro ao gerar Excel:', erro);
      window.alertaPadrao({
        icon: 'error',
        title: 'Erro ao Gerar Excel',
        mensagem: 'Ocorreu um erro ao tentar gerar a planilha Excel. Tente novamente.'
      });
    }
  };

  if (formExportar) {
    formExportar.addEventListener('submit', function (ev) {
      ev.preventDefault();
      window.gerarExcelAlunos();
    });

    formExportar.addEventListener('click', function (ev) {
      var linkLimpar = ev.target.closest('.alunos-limpar');
      if (!linkLimpar) return;
      ev.preventDefault();
      var usuarioReset = isUsuarioBloqueado() && selectUsuario ? selectUsuario.value : '';
      if (selectUsuario && !isUsuarioBloqueado()) selectUsuario.value = '';
      if (selectCelula)  selectCelula.value  = '';
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      carregarResultadosSemPiscar({
        filtro_usuario: usuarioReset,
        filtro_celula: '',
        filtro_serie: '',
        filtro_periodo: '',
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectUsuario) {
    selectUsuario.addEventListener('change', function () {
      if (selectCelula)  selectCelula.value  = '';
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      carregarResultadosSemPiscar({
        filtro_usuario: selectUsuario.value,
        filtro_celula: '',
        filtro_serie: '',
        filtro_periodo: '',
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectCelula) {
    selectCelula.addEventListener('change', function () {
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      carregarResultadosSemPiscar({
        filtro_celula: selectCelula.value,
        filtro_serie: '',
        filtro_periodo: '',
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectSerie) {
    selectSerie.addEventListener('change', function () {
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      carregarResultadosSemPiscar({
        filtro_serie: selectSerie.value,
        filtro_periodo: '',
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectPeriodo) {
    selectPeriodo.addEventListener('change', function () {
      if (selectDisc) selectDisc.value = '';
      if (selectSala) selectSala.value = '';
      carregarResultadosSemPiscar({
        filtro_periodo: selectPeriodo.value,
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectDisc) {
    selectDisc.addEventListener('change', function () {
      if (selectSala) selectSala.value = '';
      carregarResultadosSemPiscar({
        filtro_disciplina: selectDisc.value,
        filtro_sala_id: ''
      });
    });
  }

  if (selectSala) {
    selectSala.addEventListener('change', function () {
      carregarResultadosSemPiscar({
        filtro_sala_id: selectSala.value
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    if (window.swalAlertaScriptExportar) {
      var scriptStr = window.swalAlertaScriptExportar;
      window.swalAlertaScriptExportar = '';
      try {
        (0, eval)(scriptStr);
      } catch (e) {
        console.error('Erro ao exibir alerta inicial:', e);
      }
    }
  });

  atualizarEstadoControles(lerFiltros());
})();
</script>