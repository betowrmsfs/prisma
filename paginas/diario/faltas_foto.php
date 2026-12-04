<?php
/**
 * PRISMA - Lançamento de Faltas com Fotos (Controle de Frequência por Sala, Turno, Data e Alunos)
 * Caminho: /prisma/paginas/diario/faltas_foto.php (blank.php?pagina=diario/faltas_foto)
 * Estilos: /prisma/estilos/faltas_foto.css
 * Scripts: /prisma/scripts/faltas_foto.js
 * Fotos: /prisma/uploads/alunos
 */

// Validação de segurança
if (!defined('DENTRO_DO_DEMAS') && !defined('DENTRO_DO_SISTEMA')) {
    // header("Location: ../../blank.php?pagina=diario/faltas_foto");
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

if (!isset($pdo)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetFaltasFoto')) {
    function assetFaltasFoto(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('faltasFotoEmitirJson')) {
    function faltasFotoEmitirJson(array $dados): void {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
        }
        echo '<!--HP_JSON_INI-->'
            . json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)
            . '<!--HP_JSON_FIM-->';
        exit;
    }
}

if (!function_exists('faltasFotoExtrairDataPura')) {
    /** Extrai apenas a data yyyy-mm-dd caso venha combinada com a aula (ex.: "2ª aula - 2026-08-12"). */
    function faltasFotoExtrairDataPura(string $valor): string {
        if (strpos($valor, ' - ') !== false) {
            $partes = explode(' - ', $valor);
            return trim(end($partes));
        }
        return $valor;
    }
}

if (!function_exists('faltasFotoIdUsuarioLogado')) {
    /** Id do usuário logado, lido da sessão (aceita as chaves mais comuns). */
    function faltasFotoIdUsuarioLogado(): int {
        foreach (['id', 'usuario_id', 'id_usuario', 'user_id', 'usuario_logado_id', 'uid'] as $chave) {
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

if (!function_exists('faltasFotoUsuarioEhProfessor')) {
    /** Professor = usuarios.cargo -> funcoes.id, com funcoes.cargo contendo "professor". */
    function faltasFotoUsuarioEhProfessor(PDO $pdo, int $usuarioId): bool {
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
            error_log('faltas_foto: falha ao identificar usuário logado - ' . $erro->getMessage());
            return false;
        }
    }
}

if (!function_exists('faltasFotoListarProfessores')) {
    /** Todos os usuários cujo cargo (tabela funcoes) é professor. */
    function faltasFotoListarProfessores(PDO $pdo): array {
        try {
            return $pdo->query(
                "SELECT u.id, u.nome
                   FROM usuarios u
             INNER JOIN funcoes f ON f.id = u.cargo
                  WHERE LOWER(f.cargo) LIKE '%professor%'
                  ORDER BY u.nome ASC, u.id ASC"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $erro) {
            error_log('faltas_foto: falha ao listar professores - ' . $erro->getMessage());
            return [];
        }
    }
}

if (!function_exists('faltasFotoBuscarDiasAula')) {
    /**
     * Busca dias e aulas em horario_professor a partir de sala_id (= sala_disc_prof.id).
     */
    function faltasFotoBuscarDiasAula(PDO $pdo, int $salaDiscProfId, string $turno = ''): array {
        if ($salaDiscProfId <= 0) {
            return [];
        }

        try {
            if ($turno !== '') {
                $stmtTurno = $pdo->prepare(
                    "SELECT DISTINCT dia, aula, turno
                       FROM horario_professor
                      WHERE sala_id = :sala_disc_prof_id
                        AND LOWER(TRIM(turno)) = LOWER(TRIM(:turno))
                   ORDER BY dia ASC, aula ASC"
                );
                $stmtTurno->execute([
                    ':sala_disc_prof_id' => $salaDiscProfId,
                    ':turno'             => $turno
                ]);
                $linhasTurno = $stmtTurno->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($linhasTurno)) {
                    return $linhasTurno;
                }
            }

            $stmt = $pdo->prepare(
                "SELECT DISTINCT dia, aula, turno
                   FROM horario_professor
                  WHERE sala_id = :sala_disc_prof_id
               ORDER BY dia ASC, aula ASC"
            );
            $stmt->execute([':sala_disc_prof_id' => $salaDiscProfId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $erro) {
            error_log('faltas_foto: falha ao consultar horario_professor - ' . $erro->getMessage());
            return [];
        }
    }
}

if (!function_exists('faltasFotoBuscarAlunosPorSala')) {
    /**
     * Localiza a sala na tabela salas (via sala_disc_prof.Sala -> salas.id)
     * e retorna os alunos vinculados em alunos_sala com codigo e nome.
     */
    function faltasFotoBuscarAlunosPorSala(PDO $pdo, int $salaRealId, int $anoLetivo = 0): array {
        if ($salaRealId <= 0) {
            return [];
        }

        try {
            if ($anoLetivo > 0) {
                $stmtAno = $pdo->prepare(
                    "SELECT DISTINCT a.id, a.codigo, a.nome
                       FROM alunos_sala als
                 INNER JOIN salas s ON s.id = als.Sala
                 INNER JOIN alunos a ON a.id = als.Aluno
                      WHERE s.id = :sala_id
                        AND als.Ano = :ano
                   ORDER BY a.nome ASC, a.id ASC"
                );
                $stmtAno->execute([
                    ':sala_id' => $salaRealId,
                    ':ano'     => $anoLetivo
                ]);
                $linhasAno = $stmtAno->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($linhasAno)) {
                    return $linhasAno;
                }
            }

            $stmt = $pdo->prepare(
                "SELECT DISTINCT a.id, a.codigo, a.nome
                   FROM alunos_sala als
             INNER JOIN salas s ON s.id = als.Sala
             INNER JOIN alunos a ON a.id = als.Aluno
                  WHERE s.id = :sala_id
               ORDER BY a.nome ASC, a.id ASC"
            );
            $stmt->execute([':sala_id' => $salaRealId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $erro) {
            error_log('faltas_foto: falha ao consultar alunos_sala - ' . $erro->getMessage());
            return [];
        }
    }
}

if (!function_exists('faltasFotoResolverUrlAluno')) {
    /**
     * Busca a foto do aluno em /prisma/uploads/alunos/<codigo>.jpg
     * usando a coluna `codigo` da tabela `alunos` (com fallback para `id`).
     */
    function faltasFotoResolverUrlAluno(int $alunoId, string $codigoAluno): string {
        $codigoLimpo = trim($codigoAluno);
        $nomeBase    = $codigoLimpo !== '' ? $codigoLimpo : (string) $alunoId;

        $candidatos = [$nomeBase];
        if ($codigoLimpo !== '' && $alunoId > 0 && (string) $alunoId !== $codigoLimpo) {
            $candidatos[] = (string) $alunoId;
        }

        $extensoes = ['jpg', 'JPG', 'jpeg', 'JPEG', 'png', 'PNG'];
        $pastasFisicas = array_values(array_unique(array_filter([
            realpath(__DIR__ . '/../../uploads/alunos') ?: (__DIR__ . '/../../uploads/alunos'),
            !empty($_SERVER['DOCUMENT_ROOT'])
                ? rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/\\') . '/prisma/uploads/alunos'
                : '',
            'C:\\xampp\\htdocs\\prisma\\uploads\\alunos',
        ])));

        foreach ($candidatos as $base) {
            foreach ($extensoes as $ext) {
                $nomeArquivo = $base . '.' . $ext;
                foreach ($pastasFisicas as $pasta) {
                    if (is_file($pasta . DIRECTORY_SEPARATOR . $nomeArquivo)) {
                        return '/prisma/uploads/alunos/' . rawurlencode($nomeArquivo);
                    }
                }
            }
        }

        return '/prisma/uploads/alunos/' . rawurlencode($nomeBase . '.jpg');
    }
}

$professor_logado_id = faltasFotoIdUsuarioLogado();
$logado_eh_professor = faltasFotoUsuarioEhProfessor($pdo, $professor_logado_id);
$professores_lista   = $logado_eh_professor ? [] : faltasFotoListarProfessores($pdo);
$ids_professores     = array_map('intval', array_column($professores_lista, 'id'));

$filtro_professor = $logado_eh_professor
    ? $professor_logado_id
    : max(0, (int) ($_GET['filtro_professor'] ?? $_POST['filtro_professor'] ?? 0));

if (!$logado_eh_professor && $filtro_professor > 0 && !in_array($filtro_professor, $ids_professores, true)) {
    $filtro_professor = 0;
}

/* Professor cujos dados estão sendo vistos/gravados (0 = nenhum selecionado ainda, só para quem não é professor) */
$professor_alvo_id = $filtro_professor;

$turnosDisponiveis = ['Matutino', 'Vespertino', 'Noturno', 'Integral'];

// Filtros principais recebidos via Querystring (ou POST nas ações assíncronas)
$filtro_celula     = intval($_GET['filtro_celula'] ?? $_POST['filtro_celula'] ?? 0);
$filtro_serie      = intval($_GET['filtro_serie'] ?? $_POST['filtro_serie'] ?? 0);
$filtro_periodo    = intval($_GET['filtro_periodo'] ?? $_POST['filtro_periodo'] ?? 0);
$filtro_disciplina = intval($_GET['filtro_disciplina'] ?? $_POST['filtro_disciplina'] ?? 0);
$filtro_sala_id    = intval($_GET['filtro_sala_id'] ?? $_POST['filtro_sala_id'] ?? 0);
$filtro_turno      = trim((string) ($_GET['filtro_turno'] ?? $_POST['filtro_turno'] ?? ''));
$filtro_data_aula  = (string) ($_GET['filtro_data_aula'] ?? $_POST['filtro_data_aula'] ?? '');

$filtro_data_pura = faltasFotoExtrairDataPura($filtro_data_aula);

// =========================================================================
// PROCESSAMENTO (POST): EXCLUSÃO INDIVIDUAL E SALVAMENTO DE FALTAS
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['acao_excluir_falta']) || isset($_POST['acao_salvar_faltas']))) {
    $ehAjax = (isset($_POST['ajax']) && $_POST['ajax'] === '1')
        || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

    $resposta = ['sucesso' => false, 'tipo' => 'erro', 'titulo' => 'Erro!', 'mensagem' => 'Operação inválida.'];

    try {
        $sala_disc_selecionada = intval($_POST['filtro_sala_id'] ?? 0);
        $data_selecionada      = faltasFotoExtrairDataPura((string) ($_POST['filtro_data_aula'] ?? ''));

        if ($professor_logado_id <= 0) {
            throw new RuntimeException('Sessão do usuário não identificada.');
        }

        if ($professor_alvo_id <= 0) {
            throw new RuntimeException('Selecione o professor nos filtros antes de lançar ou excluir faltas.');
        }

        // ---------------------- EXCLUSÃO DE FALTA INDIVIDUAL ----------------------
        if (isset($_POST['acao_excluir_falta'])) {
            $aluno_excluir_id = intval($_POST['excluir_aluno_id'] ?? 0);

            if ($sala_disc_selecionada <= 0 || $aluno_excluir_id <= 0 || $data_selecionada === '') {
                throw new RuntimeException('Dados insuficientes para excluir a falta.');
            }

            // Valida o vínculo em sala_disc_prof e o id real da sala na tabela salas
            $stmt_sala = $pdo->prepare(
                "SELECT sdp.id AS sala_disc_id, sdp.Sala AS sala_real_id, sdp.periodo, sdp.disciplina
                   FROM sala_disc_prof sdp
             INNER JOIN salas s ON s.id = sdp.Sala
                  WHERE sdp.id = :sdp_id
                    AND sdp.professor = :prof_id"
            );
            $stmt_sala->execute([
                ':sdp_id'  => $sala_disc_selecionada,
                ':prof_id' => $professor_alvo_id
            ]);
            $vinculo_sala = $stmt_sala->fetch(PDO::FETCH_ASSOC);

            if (!$vinculo_sala) {
                throw new RuntimeException('Sala vinculada não encontrada para este professor.');
            }

            // fk_faltas_sala referencia sala_disc_prof(id)
            $sala_fk_faltas  = (int) $vinculo_sala['sala_disc_id'];
            $periodo_real    = $filtro_periodo > 0 ? $filtro_periodo : (int) $vinculo_sala['periodo'];
            $disciplina_real = $filtro_disciplina > 0 ? $filtro_disciplina : (int) $vinculo_sala['disciplina'];

            $stmt_del_ind = $pdo->prepare(
                "DELETE FROM faltas
                  WHERE Professor = :prof
                    AND Sala = :sala
                    AND Dia = :dia
                    AND Periodo = :periodo
                    AND Disciplina = :disciplina
                    AND Aluno = :aluno"
            );
            $stmt_del_ind->execute([
                ':prof'       => $professor_alvo_id,
                ':sala'       => $sala_fk_faltas,
                ':dia'        => $data_selecionada,
                ':periodo'    => $periodo_real,
                ':disciplina' => $disciplina_real,
                ':aluno'      => $aluno_excluir_id
            ]);

            $resposta = [
                'sucesso'  => true,
                'tipo'     => 'toast',
                'titulo'   => 'Falta Excluída!',
                'mensagem' => 'A falta do aluno foi excluída com sucesso.'
            ];
        }

        // ---------------------- SALVAMENTO DE FALTAS ----------------------
        elseif (isset($_POST['acao_salvar_faltas'])) {
            $faltas_informadas = (array) ($_POST['faltas_alunos'] ?? []);

            if ($sala_disc_selecionada <= 0 || $data_selecionada === '') {
                throw new RuntimeException('Selecione a sala e o dia da aula antes de salvar.');
            }

            $pdo->beginTransaction();

            // Valida o vínculo em sala_disc_prof e o id real da sala na tabela salas
            $stmt_sala = $pdo->prepare(
                "SELECT sdp.id AS sala_disc_id, sdp.Sala AS sala_real_id, sdp.periodo, sdp.disciplina
                   FROM sala_disc_prof sdp
             INNER JOIN salas s ON s.id = sdp.Sala
                  WHERE sdp.id = :sdp_id
                    AND sdp.professor = :prof_id"
            );
            $stmt_sala->execute([
                ':sdp_id'  => $sala_disc_selecionada,
                ':prof_id' => $professor_alvo_id
            ]);
            $vinculo_sala = $stmt_sala->fetch(PDO::FETCH_ASSOC);

            if (!$vinculo_sala) {
                throw new RuntimeException('Sala vinculada não encontrada para este professor.');
            }

            // fk_faltas_sala referencia sala_disc_prof(id); alunos_sala referencia salas(id)
            $sala_fk_faltas  = (int) $vinculo_sala['sala_disc_id'];
            $sala_real_id    = (int) $vinculo_sala['sala_real_id'];
            $periodo_real    = $filtro_periodo > 0 ? $filtro_periodo : (int) $vinculo_sala['periodo'];
            $disciplina_real = $filtro_disciplina > 0 ? $filtro_disciplina : (int) $vinculo_sala['disciplina'];

            $stmt_alunos_sala = $pdo->prepare(
                "SELECT als.Aluno
                   FROM alunos_sala als
             INNER JOIN salas s ON s.id = als.Sala
                  WHERE s.id = :sala_id"
            );
            $stmt_alunos_sala->execute([':sala_id' => $sala_real_id]);
            $alunos_da_sala = $stmt_alunos_sala->fetchAll(PDO::FETCH_COLUMN);

            // Mantém faltas já existentes e insere apenas as novas marcadas
            $stmt_chk_existente = $pdo->prepare(
                "SELECT COUNT(*)
                   FROM faltas
                  WHERE Professor = :prof
                    AND Sala = :sala
                    AND Dia = :dia
                    AND Periodo = :periodo
                    AND Disciplina = :disciplina
                    AND Aluno = :aluno"
            );

            $stmt_insert = $pdo->prepare(
                "INSERT INTO faltas (Professor, Sala, Dia, Periodo, Disciplina, Aluno)
                 VALUES (:prof, :sala, :dia, :periodo, :disciplina, :aluno)"
            );

            foreach ($alunos_da_sala as $aluno_id) {
                if (isset($faltas_informadas[$aluno_id])) {
                    $stmt_chk_existente->execute([
                        ':prof'       => $professor_alvo_id,
                        ':sala'       => $sala_fk_faltas,
                        ':dia'        => $data_selecionada,
                        ':periodo'    => $periodo_real,
                        ':disciplina' => $disciplina_real,
                        ':aluno'      => $aluno_id
                    ]);

                    if ($stmt_chk_existente->fetchColumn() == 0) {
                        $stmt_insert->execute([
                            ':prof'       => $professor_alvo_id,
                            ':sala'       => $sala_fk_faltas,
                            ':dia'        => $data_selecionada,
                            ':periodo'    => $periodo_real,
                            ':disciplina' => $disciplina_real,
                            ':aluno'      => $aluno_id
                        ]);
                    }
                }
            }

            $pdo->commit();

            $data_msg_fmt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_selecionada)
                ? date('d/m/Y', strtotime($data_selecionada))
                : $data_selecionada;

            $resposta = [
                'sucesso'  => true,
                'tipo'     => 'toast',
                'titulo'   => 'Faltas salvas',
                'mensagem' => 'Faltas salvas com sucesso para o dia ' . $data_msg_fmt . '!'
            ];
        }
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $resposta = [
            'sucesso'  => false,
            'tipo'     => 'erro',
            'titulo'   => 'Erro!',
            'mensagem' => $erro->getMessage()
        ];
    }

    if ($ehAjax) {
        faltasFotoEmitirJson($resposta);
    }

    // Fallback sem AJAX: mensagem na sessão e redirecionamento
    $_SESSION['flash_faltas_foto'] = [
        'tipo'   => $resposta['tipo'],
        'titulo' => $resposta['titulo'],
        'texto'  => $resposta['mensagem']
    ];

    $queryRedirect = ['pagina' => 'diario/faltas_foto'];
    if (!$logado_eh_professor && $filtro_professor > 0) $queryRedirect['filtro_professor'] = $filtro_professor;
    if ($filtro_celula > 0)                             $queryRedirect['filtro_celula']     = $filtro_celula;
    if ($filtro_serie > 0)                              $queryRedirect['filtro_serie']      = $filtro_serie;
    if ($filtro_periodo > 0)                            $queryRedirect['filtro_periodo']    = $filtro_periodo;
    if ($filtro_disciplina > 0)                         $queryRedirect['filtro_disciplina'] = $filtro_disciplina;
    if ($filtro_sala_id > 0)                            $queryRedirect['filtro_sala_id']    = $filtro_sala_id;
    if ($filtro_turno !== '')                           $queryRedirect['filtro_turno']      = $filtro_turno;
    if ($filtro_data_aula !== '')                         $queryRedirect['filtro_data_aula']  = $filtro_data_aula;
    $urlDestino = 'blank.php?' . http_build_query($queryRedirect);

    if (!headers_sent()) {
        header('Location: ' . $urlDestino);
        exit;
    }

    echo '<script>window.location.replace(' . json_encode($urlDestino, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ');</script>';
    return;
}

// =========================================================================
// CONSULTA EM CASCATA DOS FILTROS, DIAS DE AULA E ALUNOS
// =========================================================================
$celulas_lista     = [];
$series_lista      = [];
$periodos_lista    = [];
$disciplinas_lista = [];
$salas_dropdown    = [];
$dias_aula_lista   = [];
$alunos_lista      = [];

$filtros_completos = false;

if ($professor_logado_id > 0) {

    $celulas_lista = $pdo->query("SELECT id, descricao FROM celulas ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);

    if ($filtro_celula > 0) {
        $stmt_ser = $pdo->prepare("SELECT id, descricao FROM series WHERE celula = :celula_id ORDER BY descricao ASC");
        $stmt_ser->execute([':celula_id' => $filtro_celula]);
        $series_lista = $stmt_ser->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_serie      = 0;
        $filtro_periodo    = 0;
        $filtro_disciplina = 0;
        $filtro_sala_id    = 0;
        $filtro_turno      = '';
        $filtro_data_aula  = '';
        $filtro_data_pura  = '';
    }

    if ($filtro_celula > 0 && $filtro_serie > 0) {
        $periodos_lista = $pdo->query("SELECT id, descricao, sigla, ano, dtainicio, dtafim FROM periodos ORDER BY ano DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_periodo    = 0;
        $filtro_disciplina = 0;
        $filtro_sala_id    = 0;
        $filtro_turno      = '';
        $filtro_data_aula  = '';
        $filtro_data_pura  = '';
    }

    if ($filtro_celula > 0 && $filtro_serie > 0 && $filtro_periodo > 0) {
        $sql_disc = "SELECT DISTINCT d.id, d.nome
                       FROM sala_disc_prof sdp
                 INNER JOIN disciplinas d ON sdp.disciplina = d.id
                 INNER JOIN salas s ON sdp.Sala = s.id
                      WHERE sdp.periodo = :periodo_id
                        AND s.celula = :celula_id
                        AND s.serie = :serie_id";
        $params_disc = [
            ':periodo_id' => $filtro_periodo,
            ':celula_id'  => $filtro_celula,
            ':serie_id'   => $filtro_serie
        ];

        if ($professor_alvo_id > 0) {
            $sql_disc .= " AND sdp.professor = :prof_id";
            $params_disc[':prof_id'] = $professor_alvo_id;
        }

        $sql_disc .= " ORDER BY d.nome ASC";
        $stmt_disc = $pdo->prepare($sql_disc);
        $stmt_disc->execute($params_disc);
        $disciplinas_lista = $stmt_disc->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $filtro_disciplina = 0;
        $filtro_sala_id    = 0;
        $filtro_turno      = '';
        $filtro_data_aula  = '';
        $filtro_data_pura  = '';
    }

    if ($filtro_celula > 0 && $filtro_serie > 0 && $filtro_periodo > 0 && $filtro_disciplina > 0 && $professor_alvo_id > 0) {
        $filtros_completos = true;

        $sql_salas = "SELECT sdp.id as sala_disc_id, s.id as sala_id, s.gstp, s.turno as sala_turno,
                             d.nome as disc_nome, p.sigla as per_sigla
                        FROM sala_disc_prof sdp
                  INNER JOIN salas s ON sdp.Sala = s.id
                  INNER JOIN disciplinas d ON sdp.disciplina = d.id
                  INNER JOIN periodos p ON sdp.periodo = p.id
                       WHERE sdp.professor = :prof_id
                         AND sdp.periodo = :p_per
                         AND sdp.disciplina = :p_disc
                         AND s.celula = :p_cel
                         AND s.serie = :p_ser
                    ORDER BY s.gstp ASC";

        $stmt_sd = $pdo->prepare($sql_salas);
        $stmt_sd->execute([
            ':prof_id' => $professor_alvo_id,
            ':p_per'   => $filtro_periodo,
            ':p_disc'  => $filtro_disciplina,
            ':p_cel'   => $filtro_celula,
            ':p_ser'   => $filtro_serie
        ]);
        $salas_dropdown = $stmt_sd->fetchAll(PDO::FETCH_ASSOC);

        if ($filtro_sala_id > 0) {
            $stmt_detalhes_sala = $pdo->prepare(
                "SELECT sdp.id as sala_disc_id, sdp.professor, sdp.disciplina, sdp.periodo,
                        sdp.Sala as sala_fk, s.id as sala_id_tabela, s.gstp, s.turno as sala_turno,
                        d.nome as disciplina_nome, p.descricao as periodo_descricao,
                        p.ano as periodo_ano, p.dtainicio, p.dtafim
                   FROM sala_disc_prof sdp
             INNER JOIN salas s ON sdp.Sala = s.id
             INNER JOIN disciplinas d ON sdp.disciplina = d.id
             INNER JOIN periodos p ON sdp.periodo = p.id
                  WHERE sdp.id = :sdp_id
                    AND sdp.professor = :prof_id"
            );
            $stmt_detalhes_sala->execute([
                ':sdp_id'  => $filtro_sala_id,
                ':prof_id' => $professor_alvo_id
            ]);
            $dados_vinculo = $stmt_detalhes_sala->fetch(PDO::FETCH_ASSOC);

            if ($dados_vinculo) {
                $sala_disc_prof_id = (int) $dados_vinculo['sala_disc_id'];
                $param_sala_fk     = (int) $dados_vinculo['sala_fk'];
                $turno_sala_tabela = trim((string) ($dados_vinculo['sala_turno'] ?? ''));
                $ano_periodo       = (int) ($dados_vinculo['periodo_ano'] ?? 0);

                if ($filtro_turno === '' && $turno_sala_tabela !== '') {
                    $filtro_turno = $turno_sala_tabela;
                }

                // 1) Dias/aulas em horario_professor por sala_id (= sala_disc_prof.id)
                $dias_aula_lista = faltasFotoBuscarDiasAula($pdo, $sala_disc_prof_id, $filtro_turno);

                // 2) Alunos em alunos_sala via salas.id (= sala_disc_prof.Sala)
                $alunos_brutos = faltasFotoBuscarAlunosPorSala($pdo, $param_sala_fk, $ano_periodo);

                // 3) Faltas já gravadas na data selecionada (faltas.Sala = sala_disc_prof.id)
                $faltas_marcadas_ids = [];
                if (!empty($filtro_data_pura)) {
                    $stmt_faltas_cadastradas = $pdo->prepare(
                        "SELECT Aluno
                           FROM faltas
                          WHERE Professor = :prof
                            AND Sala = :sala
                            AND Dia = :dia
                            AND Periodo = :periodo
                            AND Disciplina = :disciplina"
                    );
                    $stmt_faltas_cadastradas->execute([
                        ':prof'       => $professor_alvo_id,
                        ':sala'       => $sala_disc_prof_id,
                        ':dia'        => $filtro_data_pura,
                        ':periodo'    => $filtro_periodo,
                        ':disciplina' => $filtro_disciplina
                    ]);
                    $faltas_marcadas_ids = array_map('intval', $stmt_faltas_cadastradas->fetchAll(PDO::FETCH_COLUMN));
                }

                foreach ($alunos_brutos as $aluno) {
                    $alunoId = (int) $aluno['id'];
                    $codigoRaw = trim((string) ($aluno['codigo'] ?? ''));
                    $aluno['falta_registrada'] = in_array($alunoId, $faltas_marcadas_ids, true) ? 1 : 0;
                    $aluno['foto_url'] = faltasFotoResolverUrlAluno($alunoId, $codigoRaw);
                    $alunos_lista[] = $aluno;
                }
            } else {
                $filtro_sala_id   = 0;
                $filtro_data_aula = '';
                $filtro_data_pura = '';
            }
        }
    }
}

$temFiltroAtivo = (
    (!$logado_eh_professor && $filtro_professor > 0)
    || $filtro_celula > 0
    || $filtro_serie > 0
    || $filtro_periodo > 0
    || $filtro_disciplina > 0
    || $filtro_sala_id > 0
    || $filtro_data_aula !== ''
);

/* Rótulo amigável da aula/data selecionada */
$rotuloDataAula = '';
if ($filtro_data_aula !== '') {
    $aulaParte = '';
    if (strpos($filtro_data_aula, ' - ') !== false) {
        $aulaParte = trim((string) strstr($filtro_data_aula, ' - ', true));
    }
    $dataParte = preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtro_data_pura)
        ? date('d/m/Y', strtotime($filtro_data_pura))
        : $filtro_data_pura;
    $rotuloDataAula = ($aulaParte !== '' ? $aulaParte . ' - ' : '') . $dataParte;
}

$totalAlunos = count($alunos_lista);
$totalFaltasRegistradas = 0;
foreach ($alunos_lista as $alRes) {
    if ((int) $alRes['falta_registrada'] === 1) {
        $totalFaltasRegistradas++;
    }
}

/* Renderiza toda a área da página (filtros + cards de alunos). Reutilizada pela resposta AJAX. */
$renderizarFaltasFoto = function () use (
    $professor_logado_id,
    $logado_eh_professor,
    $professores_lista,
    $filtro_professor,
    $professor_alvo_id,
    $turnosDisponiveis,
    $celulas_lista,
    $series_lista,
    $periodos_lista,
    $disciplinas_lista,
    $salas_dropdown,
    $dias_aula_lista,
    $alunos_lista,
    $filtros_completos,
    $filtro_celula,
    $filtro_serie,
    $filtro_periodo,
    $filtro_disciplina,
    $filtro_sala_id,
    $filtro_turno,
    $filtro_data_aula,
    $filtro_data_pura,
    $temFiltroAtivo,
    $rotuloDataAula,
    $totalAlunos,
    $totalFaltasRegistradas
): void {
    $pronto = ($filtros_completos && $filtro_sala_id > 0 && $filtro_data_aula !== '' && !empty($alunos_lista));
    $gridClasse = $logado_eh_professor ? 'fal-filtros-grid' : 'fal-filtros-grid fal-filtros-grid-com-prof';
?>
  <div class="fal-toolbar">
    <div class="fal-toolbar-titulo">
      <div>
        <div class="card-title">Lançamento de Faltas (Fotos)</div>
        <div class="card-note">Controle de frequência por sala, turno, data e alunos</div>
      </div>

      <?php if ($temFiltroAtivo): ?>
        <a class="btn-ghost alunos-limpar"
           href="blank.php?pagina=diario/faltas_foto"
           aria-label="Limpar filtros de faltas com foto">
          <i class="ti ti-eraser" aria-hidden="true"></i>Limpar
        </a>
      <?php endif; ?>
    </div>

    <?php if ($professor_logado_id <= 0): ?>
      <div class="alunos-vazio">Sessão do usuário não identificada. Faça login novamente para lançar faltas.</div>
    <?php else: ?>

    <div class="<?= $gridClasse ?>">
      <?php if (!$logado_eh_professor): ?>
        <div class="fal-campo">
          <span class="fal-campo-rotulo">Professor</span>
          <label class="fal-select-campo">
            <i class="ti ti-user" aria-hidden="true"></i>
            <select id="filtro_professor"
                    name="filtro_professor"
                    data-etapa="professor"
                    aria-label="Filtrar por professor">
              <option value="0">-- Selecione o Professor --</option>
              <?php foreach ($professores_lista as $profOp):
                  $profOpId = (int) $profOp['id'];
              ?>
                <option value="<?= $profOpId ?>"
                        <?= ($filtro_professor === $profOpId) ? 'selected' : '' ?>>
                  <?= e(trim((string) $profOp['nome'])) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>
      <?php endif; ?>

      <div class="fal-campo">
        <span class="fal-campo-rotulo"><?= $logado_eh_professor ? '1. Célula' : 'Célula' ?></span>
        <label class="fal-select-campo">
          <i class="ti ti-layout-grid" aria-hidden="true"></i>
          <select id="filtro_celula"
                  name="filtro_celula"
                  data-etapa="celula"
                  aria-label="Filtrar por célula">
            <option value="0">-- Selecione a Célula --</option>
            <?php foreach ($celulas_lista as $cel): ?>
              <option value="<?= (int) $cel['id'] ?>"
                      <?= ($filtro_celula == $cel['id']) ? 'selected' : '' ?>>
                <?= e($cel['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>

      <div class="fal-campo">
        <span class="fal-campo-rotulo"><?= $logado_eh_professor ? '2. Série' : 'Série' ?></span>
        <label class="fal-select-campo <?= ($filtro_celula <= 0) ? 'is-disabled' : '' ?>">
          <i class="ti ti-school" aria-hidden="true"></i>
          <select id="filtro_serie"
                  name="filtro_serie"
                  data-etapa="serie"
                  <?= ($filtro_celula <= 0) ? 'disabled' : '' ?>
                  aria-label="Filtrar por série">
            <option value="0"><?= ($filtro_celula <= 0) ? '-- Aguardando Célula --' : '-- Selecione a Série --' ?></option>
            <?php foreach ($series_lista as $ser): ?>
              <option value="<?= (int) $ser['id'] ?>"
                      <?= ($filtro_serie == $ser['id']) ? 'selected' : '' ?>>
                <?= e($ser['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>

      <div class="fal-campo">
        <span class="fal-campo-rotulo"><?= $logado_eh_professor ? '3. Período' : 'Período' ?></span>
        <label class="fal-select-campo <?= ($filtro_serie <= 0) ? 'is-disabled' : '' ?>">
          <i class="ti ti-calendar-event" aria-hidden="true"></i>
          <select id="filtro_periodo"
                  name="filtro_periodo"
                  data-etapa="periodo"
                  <?= ($filtro_serie <= 0) ? 'disabled' : '' ?>
                  aria-label="Filtrar por período">
            <option value="0"><?= ($filtro_serie <= 0) ? '-- Aguardando Série --' : '-- Selecione o Período --' ?></option>
            <?php foreach ($periodos_lista as $per): ?>
              <option value="<?= (int) $per['id'] ?>"
                      <?= ($filtro_periodo == $per['id']) ? 'selected' : '' ?>>
                <?= e($per['sigla'] . ' - ' . $per['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>

      <div class="fal-campo">
        <span class="fal-campo-rotulo"><?= $logado_eh_professor ? '4. Disciplina' : 'Disciplina' ?></span>
        <label class="fal-select-campo <?= ($filtro_periodo <= 0) ? 'is-disabled' : '' ?>">
          <i class="ti ti-book-2" aria-hidden="true"></i>
          <select id="filtro_disciplina"
                  name="filtro_disciplina"
                  data-etapa="disciplina"
                  <?= ($filtro_periodo <= 0) ? 'disabled' : '' ?>
                  aria-label="Filtrar por disciplina">
            <option value="0"><?= ($filtro_periodo <= 0) ? '-- Aguardando Período --' : '-- Selecione a Disciplina --' ?></option>
            <?php foreach ($disciplinas_lista as $disc): ?>
              <option value="<?= (int) $disc['id'] ?>"
                      <?= ($filtro_disciplina == $disc['id']) ? 'selected' : '' ?>>
                <?= e($disc['nome']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
    </div>

    <div class="fal-sala-bar">
      <div class="fal-campo fal-campo-sala">
        <span class="fal-campo-rotulo">
          <i class="ti ti-building" aria-hidden="true"></i>
          <?= $logado_eh_professor ? '5. Sala Específica' : 'Sala Específica' ?>
        </span>
        <label class="fal-select-campo <?= (!$filtros_completos) ? 'is-disabled' : '' ?>">
          <i class="ti ti-door" aria-hidden="true"></i>
          <select id="filtro_sala_id"
                  name="filtro_sala_id"
                  data-etapa="sala"
                  <?= (!$filtros_completos) ? 'disabled' : '' ?>
                  aria-label="Selecione a sala específica">
            <?php if (!$filtros_completos): ?>
              <option value="0">
                <?= (!$logado_eh_professor && $professor_alvo_id <= 0)
                    ? '-- Selecione o Professor e os filtros --'
                    : '-- Conclua os filtros acima --' ?>
              </option>
            <?php else: ?>
              <option value="0">-- Escolha uma Sala --</option>
              <?php foreach ($salas_dropdown as $sd): ?>
                <option value="<?= (int) $sd['sala_disc_id'] ?>"
                        <?= ($filtro_sala_id == $sd['sala_disc_id']) ? 'selected' : '' ?>>
                  Sala (GSTP): <?= e($sd['gstp']) ?> — Turno: [<?= e($sd['sala_turno']) ?>] — <?= e($sd['disc_nome']) ?> (<?= e($sd['per_sigla']) ?>)
                </option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
        </label>
      </div>

      <div class="fal-campo">
        <span class="fal-campo-rotulo">
          <i class="ti ti-clock-hour-4" aria-hidden="true"></i>
          <?= $logado_eh_professor ? '6. Turno' : 'Turno' ?>
        </span>
        <label class="fal-select-campo <?= ($filtro_sala_id <= 0) ? 'is-disabled' : '' ?>">
          <i class="ti ti-sun" aria-hidden="true"></i>
          <select id="filtro_turno"
                  name="filtro_turno"
                  data-etapa="turno"
                  <?= ($filtro_sala_id <= 0) ? 'disabled' : '' ?>
                  aria-label="Selecione o turno">
            <?php if ($filtro_sala_id <= 0): ?>
              <option value="">-- Selecione uma sala primeiro --</option>
            <?php else: ?>
              <?php foreach ($turnosDisponiveis as $turnoOp): ?>
                <option value="<?= e($turnoOp) ?>"
                        <?= ($filtro_turno === $turnoOp) ? 'selected' : '' ?>>
                  <?= e($turnoOp) ?>
                </option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
        </label>
      </div>

      <div class="fal-campo">
        <span class="fal-campo-rotulo">
          <i class="ti ti-calendar" aria-hidden="true"></i>
          <?= $logado_eh_professor ? '7. Aula e Dia da Aula' : 'Aula e Dia da Aula' ?>
        </span>
        <label class="fal-select-campo <?= ($filtro_sala_id <= 0) ? 'is-disabled' : '' ?>">
          <i class="ti ti-calendar-time" aria-hidden="true"></i>
          <select id="filtro_data_aula"
                  name="filtro_data_aula"
                  data-etapa="data"
                  <?= ($filtro_sala_id <= 0) ? 'disabled' : '' ?>
                  aria-label="Selecione a aula e o dia">
            <?php if ($filtro_sala_id <= 0): ?>
              <option value="">-- Selecione uma sala primeiro --</option>
            <?php else: ?>
              <option value="">-- Escolha a Aula / Dia --</option>
              <?php foreach ($dias_aula_lista as $dia_item):
                  $data_original = (string) $dia_item['dia'];
                  $aula_nome     = (string) ($dia_item['aula'] ?? '');

                  $data_formatada = $data_original;
                  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_original)) {
                      $data_formatada = date('d/m/Y', strtotime($data_original));
                  }

                  $valor_option = trim($aula_nome) !== '' ? trim($aula_nome) . ' - ' . $data_original : $data_original;
                  $texto_option = trim($aula_nome) !== '' ? trim($aula_nome) . ' - ' . $data_formatada : $data_formatada;
              ?>
                <option value="<?= e($valor_option) ?>"
                        <?= ($filtro_data_aula == $valor_option || $filtro_data_pura == $data_original) ? 'selected' : '' ?>>
                  <?= e($texto_option) ?>
                </option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
        </label>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <form id="formFaltasFoto" method="post" action="blank.php?pagina=diario/faltas_foto" novalidate>
    <input type="hidden" name="acao_salvar_faltas" value="1">
    <input type="hidden" name="filtro_professor" value="<?= (int) $filtro_professor ?>">
    <input type="hidden" name="filtro_sala_id" value="<?= (int) $filtro_sala_id ?>">
    <input type="hidden" name="filtro_periodo" value="<?= (int) $filtro_periodo ?>">
    <input type="hidden" name="filtro_disciplina" value="<?= (int) $filtro_disciplina ?>">
    <input type="hidden" name="filtro_turno" value="<?= e($filtro_turno) ?>">
    <input type="hidden" id="input_data_aula_hidden" name="filtro_data_aula" value="<?= e($filtro_data_pura) ?>">

    <article class="fal-painel">
      <div class="fal-painel-topo">
        <h3 class="fal-painel-titulo">
          <i class="ti ti-users" aria-hidden="true"></i>
          Alunos da Sala Selecionada<?= $rotuloDataAula !== '' ? ' — ' . e($rotuloDataAula) : '' ?>
        </h3>
        <?php if ($pronto): ?>
          <span class="fal-painel-badges">
            <span class="fal-painel-badge"><?= (int) $totalAlunos ?> alunos</span>
            <span class="fal-painel-badge fal-painel-badge-falta"><?= (int) $totalFaltasRegistradas ?> faltas</span>
          </span>
        <?php endif; ?>
      </div>

      <div class="fal-painel-corpo">
        <?php if (!$logado_eh_professor && $professor_alvo_id <= 0): ?>
          <div class="fal-estado-vazio">
            <i class="ti ti-user-search" aria-hidden="true"></i>
            <span>Selecione o Professor para carregar as disciplinas e salas vinculadas.</span>
          </div>
        <?php elseif (!$filtros_completos): ?>
          <div class="fal-estado-vazio">
            <i class="ti ti-filter" aria-hidden="true"></i>
            <span>Conclua os filtros principais para habilitar a listagem.</span>
          </div>
        <?php elseif ($filtro_sala_id <= 0): ?>
          <div class="fal-estado-vazio">
            <i class="ti ti-arrow-up" aria-hidden="true"></i>
            <span>Selecione uma sala para exibir os dias de aula e alunos.</span>
          </div>
        <?php elseif ($filtro_data_aula === ''): ?>
          <div class="fal-estado-vazio">
            <i class="ti ti-calendar-search" aria-hidden="true"></i>
            <span>Selecione o dia da aula para exibir a lista de alunos e habilitar o lançamento de faltas.</span>
          </div>
        <?php elseif (empty($alunos_lista)): ?>
          <div class="fal-estado-vazio">
            <i class="ti ti-users-minus" aria-hidden="true"></i>
            <span>Nenhum aluno encontrado para esta sala.</span>
          </div>
        <?php else: ?>
          <div class="alunos-grid-flex">
            <?php foreach ($alunos_lista as $aluno):
                $alunoId      = (int) $aluno['id'];
                $codigoRaw    = trim((string) ($aluno['codigo'] ?? ''));
                $codigoExibir = $codigoRaw !== '' ? $codigoRaw : (string) $alunoId;
                $ja_tem_falta = ((int) $aluno['falta_registrada'] === 1);
                $fotoUrl      = (string) ($aluno['foto_url'] ?? faltasFotoResolverUrlAluno($alunoId, $codigoRaw));
            ?>
              <div class="aluno-card-item<?= $ja_tem_falta ? ' is-falta' : '' ?>" title="<?= e($aluno['nome']) ?>">
                <div class="aluno-card-header">
                  <div class="aluno-card-cod">Cód: <?= e($codigoExibir) ?></div>
                  <span class="aluno-card-nm<?= $ja_tem_falta ? ' aluno-falta-registrada' : '' ?>"><?= e($aluno['nome']) ?></span>
                </div>

                <label class="aluno-card-body" for="falta_foto_<?= $alunoId ?>">
                  <div class="aluno-card-img-wrapper">
                    <img src="<?= e($fotoUrl) ?>"
                         alt="Foto de <?= e($aluno['nome']) ?>"
                         class="aluno-card-img<?= $ja_tem_falta ? ' esmaecida' : '' ?>"
                         onerror="this.style.display='none'; if(this.nextElementSibling){this.nextElementSibling.style.display='flex';}">
                    <div class="aluno-card-sem-foto" style="display:none;">
                      <i class="ti ti-user" aria-hidden="true"></i>
                      <span>Sem foto</span>
                    </div>
                  </div>
                </label>

                <div class="aluno-card-footer">
                  <div class="celula-acao-falta">
                    <label class="aluno-card-chk" for="falta_foto_<?= $alunoId ?>">
                      <input type="checkbox"
                             id="falta_foto_<?= $alunoId ?>"
                             name="faltas_alunos[<?= $alunoId ?>]"
                             value="1"
                             <?= $ja_tem_falta ? 'checked disabled' : '' ?>
                             title="<?= $ja_tem_falta ? 'Falta já registrada' : 'Marcar falta' ?>">
                      <span><?= $ja_tem_falta ? 'Falta' : 'Marcar' ?></span>
                    </label>

                    <?php if ($ja_tem_falta): ?>
                      <button type="button"
                              class="btn-excluir-falta"
                              data-acao="excluir-falta"
                              data-aluno-id="<?= $alunoId ?>"
                              data-aluno-nome="<?= e($aluno['nome']) ?>"
                              title="Excluir falta registrada"
                              aria-label="Excluir falta de <?= e($aluno['nome']) ?>">
                        <i class="ti ti-trash" aria-hidden="true"></i>
                      </button>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </article>

    <div class="fal-rodape-acoes">
      <?php if ($pronto): ?>
        <button type="submit"
                class="btn-primary"
                id="btnSalvarFaltas"
                aria-label="Salvar faltas lançadas">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Salvar Faltas
        </button>
      <?php else: ?>
        <button type="button"
                class="btn-primary is-desabilitado"
                id="btnSalvarFaltas"
                data-acao="aviso-incompleto"
                aria-disabled="true"
                aria-label="Salvar faltas lançadas">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Salvar Faltas
        </button>
      <?php endif; ?>
    </div>
  </form>
<?php };

/* Resposta AJAX (GET): área completa atualizada em JSON */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    ob_start();
    $renderizarFaltasFoto();
    $htmlFaltasFoto = (string) ob_get_clean();

    faltasFotoEmitirJson([
        'sucesso' => true,
        'html'    => $htmlFaltasFoto,
        'filtros' => [
            'filtro_professor'  => $filtro_professor,
            'filtro_celula'     => $filtro_celula,
            'filtro_serie'      => $filtro_serie,
            'filtro_periodo'    => $filtro_periodo,
            'filtro_disciplina' => $filtro_disciplina,
            'filtro_sala_id'    => $filtro_sala_id,
            'filtro_turno'      => $filtro_turno,
            'filtro_data_aula'  => $filtro_data_aula,
        ],
    ]);
}

$flash = $_SESSION['flash_faltas_foto'] ?? null;
unset($_SESSION['flash_faltas_foto']);
?>

<link rel="stylesheet" href="<?= e(assetFaltasFoto('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetFaltasFoto('estilos/faltas_foto.css')) ?>">

<?php if ($flash): ?>
<div id="flashFaltasFotoData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Faltas (Fotos)</span>
</nav>

<section class="card alunos-card">
  <div id="areaFaltasFoto">
    <?php $renderizarFaltasFoto(); ?>
  </div>
</section>

<script src="<?= e(assetFaltasFoto('scripts/faltas_foto.js')) ?>"></script>