<?php
/**
 * PRISMA - Consulta de Faltas Lançadas (somente visualização)
 * Caminho: /prisma/paginas/diario/conFaltas.php (blank.php?pagina=diario/conFaltas)
 * Estilos: /prisma/estilos/conFaltas.css
 * Scripts: /prisma/scripts/conFaltas.js
 * Fotos: /prisma/uploads/alunos/<codigo>.jpg
 * Tabelas: sala_disc_prof, salas, series, celulas, periodos, disciplinas, usuarios, funcoes, faltas, alunos, horario_professor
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

if (!function_exists('assetConFaltas')) {
    function assetConFaltas(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('conFaltasIdUsuarioLogado')) {
    function conFaltasIdUsuarioLogado(): int {
        foreach (['id', 'usuario_id', 'id_usuario', 'user_id', 'usuario_logado_id', 'uid', 'prof_id', 'professor_id'] as $chave) {
            if (isset($_SESSION[$chave]) && is_numeric($_SESSION[$chave]) && (int) $_SESSION[$chave] > 0) {
                return (int) $_SESSION[$chave];
            }
        }
        foreach (['usuario', 'user', 'usuario_logado', 'login'] as $chave) {
            if (isset($_SESSION[$chave]) && is_array($_SESSION[$chave])) {
                foreach (['id', 'usuario_id', 'id_usuario'] as $sub) {
                    if (isset($_SESSION[$chave][$sub]) && is_numeric($_SESSION[$chave][$sub]) && (int)$_SESSION[$chave][$sub] > 0) {
                        return (int) $_SESSION[$chave][$sub];
                    }
                }
            }
        }
        return 0;
    }
}

if (!function_exists('conFaltasUsuarioEhProfessor')) {
    function conFaltasUsuarioEhProfessor(PDO $pdo, int$usuarioId): bool {
        if ($usuarioId <= 0) {
            return false;
        }
        try {
            $stmt =$pdo->prepare(
                "SELECT f.cargo
                   FROM usuarios u
              LEFT JOIN funcoes f ON f.id = u.cargo
                  WHERE u.id = :id
                  LIMIT 1"
            );
            $stmt->execute([':id' =>$usuarioId]);
            $cargo = (string) ($stmt->fetchColumn() ?: '');
            return $cargo !== '' && stripos($cargo, 'professor') !== false;
        } catch (Throwable $erro) {
            error_log('conFaltas: falha ao verificar cargo do usuário - ' . $erro->getMessage());
            return false;
        }
    }
}

if (!function_exists('conFaltasListarProfessores')) {
    function conFaltasListarProfessores(PDO $pdo): array {
        try {
            return $pdo->query(
                "SELECT u.id, u.nome
                   FROM usuarios u
             INNER JOIN funcoes f ON f.id = u.cargo
                  WHERE LOWER(f.cargo) LIKE '%professor%'
                  ORDER BY u.nome ASC, u.id ASC"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $erro) {
            error_log('conFaltas: falha ao listar professores - ' . $erro->getMessage());
            return [];
        }
    }
}

if (!function_exists('conFaltasResolverUrlAluno')) {
    /**
     * Resolve a foto do aluno em /prisma/uploads/alunos/<codigo>.jpg
     * a partir do campo `codigo` da tabela `alunos` (com fallback para `id`).
     */
    function conFaltasResolverUrlAluno(int $alunoId, string$codigoAluno): string {
        $codigoLimpo = trim($codigoAluno);
        $nomeBase    =$codigoLimpo !== '' ? $codigoLimpo : (string)$alunoId;

        $candidatos = [$nomeBase];
        if ($codigoLimpo !== '' &&$alunoId > 0 && (string) $alunoId !==$codigoLimpo) {
            $candidatos[] = (string)$alunoId;
        }

        $extensoes = ['jpg', 'JPG', 'jpeg', 'JPEG', 'png', 'PNG', 'webp', 'WEBP'];$pastasFisicas = array_values(array_unique(array_filter([
            realpath(__DIR__ . '/../../uploads/alunos') ?: (__DIR__ . '/../../uploads/alunos'),
            !empty($_SERVER['DOCUMENT_ROOT'])
                ? rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/\\') . '/prisma/uploads/alunos'
                : '',
            'C:\\xampp\\htdocs\\prisma\\uploads\\alunos',
        ])));

        foreach ($candidatos as$base) {
            foreach ($extensoes as $ext) {$nomeArquivo = $base . '.' .$ext;
                foreach ($pastasFisicas as$pasta) {
                    if (is_file($pasta . DIRECTORY_SEPARATOR . $nomeArquivo)) {
                        return '/prisma/uploads/alunos/' . rawurlencode($nomeArquivo);
                    }
                }
            }
        }

        return '/prisma/uploads/alunos/' . rawurlencode($nomeBase . '.jpg');
    }
}

if (!function_exists('conFaltasNormalizarChaveData')) {
    function conFaltasNormalizarChaveData(string $valor): string {
        $limpo = trim($valor);
        if ($limpo === '') {
            return '';
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $limpo,$m)) {
            return $m[1];
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $limpo,$m)) {
            return $m[3] . '-' . $m[2] . '-' .$m[1];
        }
        $ts = strtotime($limpo);
        return $ts !== false ? date('Y-m-d', $ts) :$limpo;
    }
}

if (!function_exists('conFaltasBuscarMapaAulas')) {
    /**
     * Recupera as aulas de horario_professor (id, sala_id, aula, turno, dia)
     * indexadas por data normalizada (Y-m-d), considerando sala_disc_prof.id e salas.id.
     */
    function conFaltasBuscarMapaAulas(PDO $pdo, int $salaDiscProfId, int $salaFisicaId = 0, string $turnoSala = ''): array {
        $mapaPorData = [];
        $idsSalas = array_values(array_unique(array_filter([$salaDiscProfId, $salaFisicaId], function ($v) {
            return (int) $v > 0;
        })));

        if (empty($idsSalas)) {
            return $mapaPorData;
        }

        try {
            $placeholders = [];
            $params = [];
            foreach ($idsSalas as $idx => $idSala) {
                $ph = ':sala_' . $idx;
                $placeholders[] = $ph;
                $params[$ph] = (int) $idSala;
            }

            $sql = "SELECT id, sala_id, aula, turno, dia
                      FROM horario_professor
                     WHERE sala_id IN (" . implode(', ', $placeholders) . ")
                  ORDER BY dia DESC, id ASC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $turnoAlvo = mb_strtolower(trim($turnoSala), 'UTF-8');

            foreach ($linhas as $row) {
                $chaveDia = conFaltasNormalizarChaveData((string) ($row['dia'] ?? ''));
                if ($chaveDia === '') {
                    continue;
                }

                $aulaTxt  = trim((string) ($row['aula'] ?? ''));
                $turnoRow = trim((string) ($row['turno'] ?? ''));
                if ($aulaTxt === '') {
                    continue;
                }

                if (!isset($mapaPorData[$chaveDia])) {
                    $mapaPorData[$chaveDia] = [
                        'aulas'      => [],
                        'aulasTurno' => [],
                        'linhas'     => []
                    ];
                }

                if (!in_array($aulaTxt, $mapaPorData[$chaveDia]['aulas'], true)) {
                    $mapaPorData[$chaveDia]['aulas'][] = $aulaTxt;
                }

                if ($turnoAlvo !== '' && mb_strtolower($turnoRow, 'UTF-8') === $turnoAlvo) {
                    if (!in_array($aulaTxt, $mapaPorData[$chaveDia]['aulasTurno'], true)) {
                        $mapaPorData[$chaveDia]['aulasTurno'][] = $aulaTxt;
                    }
                }

                $mapaPorData[$chaveDia]['linhas'][] = [
                    'id'    => (int) ($row['id'] ?? 0),
                    'aula'  => $aulaTxt,
                    'turno' => $turnoRow
                ];
            }
        } catch (Throwable $erro) {
            error_log('conFaltas: falha ao buscar horario_professor - ' . $erro->getMessage());
        }

        return $mapaPorData;
    }
}

if (!function_exists('conFaltasMontarUrlPagina')) {
    function conFaltasMontarUrlPagina(array $filtros, int $numPagina): string {
        $params = ['pagina' => 'diario/conFaltas'];
        if (!empty($filtros['filtro_professor']) && (int) $filtros['filtro_professor'] > 0) {
            $params['filtro_professor'] = (int) $filtros['filtro_professor'];
        }
        if (!empty($filtros['filtro_ano']) && (int) $filtros['filtro_ano'] > 0) {
            $params['filtro_ano'] = (int) $filtros['filtro_ano'];
        }
        if (!empty($filtros['filtro_celula']) && (int) $filtros['filtro_celula'] > 0) {
            $params['filtro_celula'] = (int) $filtros['filtro_celula'];
        }
        if (!empty($filtros['filtro_serie']) && (int) $filtros['filtro_serie'] > 0) {
            $params['filtro_serie'] = (int) $filtros['filtro_serie'];
        }
        if (!empty($filtros['filtro_periodo']) && (int) $filtros['filtro_periodo'] > 0) {
            $params['filtro_periodo'] = (int) $filtros['filtro_periodo'];
        }
        if (!empty($filtros['filtro_disciplina']) && (int) $filtros['filtro_disciplina'] > 0) {
            $params['filtro_disciplina'] = (int) $filtros['filtro_disciplina'];
        }
        if (!empty($filtros['filtro_sala_id']) && (int) $filtros['filtro_sala_id'] > 0) {
            $params['filtro_sala_id'] = (int) $filtros['filtro_sala_id'];
        }
        if ($numPagina > 1) {
            $params['pagina_falta'] = $numPagina;
        }
        return 'blank.php?' . http_build_query($params);
    }
}

$usuario_logado_id   = conFaltasIdUsuarioLogado();
$professor_logado_id = $usuario_logado_id;
$ano_padrao          = (int) date('Y');
$por_pagina          = 10;

$logado_eh_professor = conFaltasUsuarioEhProfessor($pdo, $usuario_logado_id);
$professores_lista   = $logado_eh_professor ? [] : conFaltasListarProfessores($pdo);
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
$pagina_falta      = max(1, (int) ($_GET['pagina_falta'] ?? 1));

/* ==========================================================================
   CONSULTA EM CASCATA DOS FILTROS E DAS FALTAS LANÇADAS
   ========================================================================== */
$anos_lista               = [];
$celulas_lista            = [];
$series_lista             = [];
$periodos_lista           = [];
$disciplinas_lista        = [];
$salas_dropdown           = [];
$faltas_lancadas_lista    = [];
$detalhes_cabecalho_modal = [];
$filtros_completos        = false;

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
                 INNER JOIN salas s ON sdp.Sala = s.id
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
                      INNER JOIN salas s ON sdp.Sala = s.id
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
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano AS sdp_ano, sdp.Sala AS sala_fk,
                           s.id AS sala_id_tabela, s.gstp, s.turno,
                           d.nome AS disciplina_nome,
                           p.descricao AS periodo_descricao, p.dtainicio, p.dtafim, p.ano AS periodo_ano,
                           u.nome AS professor_nome
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.Sala = s.id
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
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano AS sdp_ano, sdp.Sala AS sala_fk,
                           s.id AS sala_id_tabela, s.gstp, s.turno,
                           d.nome AS disciplina_nome,
                           p.descricao AS periodo_descricao, p.dtainicio, p.dtafim, p.ano AS periodo_ano,
                           u.nome AS professor_nome
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.Sala = s.id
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
                $param_sala_disc    = (int) $filtro_sala_id;
                $param_sala_real    = (int) ($dados_vinculo['sala_fk'] ?? 0);
                $turno_sala_vinculo = trim((string) ($dados_vinculo['turno'] ?? ''));
                $param_prof_lanc    = $professor_alvo_id > 0 ? $professor_alvo_id : (int) ($dados_vinculo['professor'] ?? 0);

                $mapaAulasPorData = conFaltasBuscarMapaAulas($pdo, $param_sala_disc, $param_sala_real, $turno_sala_vinculo);

                /* Busca na tabela faltas (Sala referencia sala_disc_prof.id) + dados do aluno */
                $sql_faltas = "
                    SELECT f.id,
                           f.Professor,
                           f.Sala,
                           f.Dia,
                           f.Periodo,
                           f.Disciplina,
                           f.Aluno,
                           a.codigo,
                           a.nome AS aluno_nome
                    FROM faltas f
                    INNER JOIN alunos a ON a.id = f.Aluno
                    WHERE f.Sala = :sala
                      AND f.Disciplina = :disc
                      AND f.Periodo = :per";
                $params_faltas = [
                    ':sala' => $param_sala_disc,
                    ':disc' => $filtro_disciplina,
                    ':per'  => $filtro_periodo
                ];
                if ($param_prof_lanc > 0) {
                    $sql_faltas .= " AND f.Professor = :prof";
                    $params_faltas[':prof'] = $param_prof_lanc;
                }
                $sql_faltas .= " ORDER BY f.Dia DESC, a.nome ASC, f.id DESC";

                $stmt_fal = $pdo->prepare($sql_faltas);
                $stmt_fal->execute($params_faltas);
                $faltas_brutas = $stmt_fal->fetchAll(PDO::FETCH_ASSOC);

                /* Contador por dia+aluno para distribuir aulas quando houver mais de uma falta no mesmo dia */
                $ocorrenciasDiaAluno = [];

                foreach ($faltas_brutas as $fl) {
                    $chaveDia = conFaltasNormalizarChaveData((string) ($fl['Dia'] ?? ''));
                    $alunoId  = (int) ($fl['Aluno'] ?? 0);
                    $codRaw   = trim((string) ($fl['codigo'] ?? ''));
                    $chaveIdx = $chaveDia . '_' . $alunoId;
                    $posIdx   = $ocorrenciasDiaAluno[$chaveIdx] ?? 0;
                    $ocorrenciasDiaAluno[$chaveIdx] = $posIdx + 1;

                    $aulaDescricao = '';
                    if ($chaveDia !== '' && isset($mapaAulasPorData[$chaveDia])) {
                        $infoDia    = $mapaAulasPorData[$chaveDia];
                        $listaAulas = !empty($infoDia['aulasTurno']) ? $infoDia['aulasTurno'] : $infoDia['aulas'];
                        if (!empty($listaAulas)) {
                            $aulaDescricao = $listaAulas[$posIdx] ?? implode(', ', $listaAulas);
                        }
                    }

                    $fl['aula_descricao'] = $aulaDescricao;
                    $fl['foto_url']       = conFaltasResolverUrlAluno($alunoId, $codRaw);
                    $faltas_lancadas_lista[] = $fl;
                }
            } else {
                $filtro_sala_id = 0;
            }
        }
    } else {
        $filtro_sala_id = 0;
    }
}

$total_faltas_geral = count($faltas_lancadas_lista);
$total_paginas      = $total_faltas_geral > 0 ? (int) ceil($total_faltas_geral / $por_pagina) : 1;
if ($pagina_falta > $total_paginas) {
    $pagina_falta = $total_paginas;
}
$offset_paginacao   = ($pagina_falta - 1) * $por_pagina;
$faltas_pagina_lista = $total_faltas_geral > 0
    ? array_slice($faltas_lancadas_lista, $offset_paginacao, $por_pagina)
    : [];

$filtrosEstadoAtual = [
    'filtro_professor'  => $logado_eh_professor ? 0 : $filtro_professor,
    'filtro_ano'        => $filtro_ano,
    'filtro_celula'     => $filtro_celula,
    'filtro_serie'      => $filtro_serie,
    'filtro_periodo'    => $filtro_periodo,
    'filtro_disciplina' => $filtro_disciplina,
    'filtro_sala_id'    => $filtro_sala_id,
];

$mesesExtenso = [1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril', 5 => 'Maio', 6 => 'Junho',
                 7 => 'Julho', 8 => 'Agosto', 9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro'];
$mesesAbrev   = [1 => 'jan', 2 => 'fev', 3 => 'mar', 4 => 'abr', 5 => 'mai', 6 => 'jun',
                 7 => 'jul', 8 => 'ago', 9 => 'set', 10 => 'out', 11 => 'nov', 12 => 'dez'];
$diasSemana   = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];

/* Listagem somente leitura com paginação de 10 registros por página */
$renderizarListaFaltas = function () use (
    $detalhes_cabecalho_modal,
    $faltas_lancadas_lista,
    $faltas_pagina_lista,
    $total_faltas_geral,
    $total_paginas,
    $pagina_falta,
    $por_pagina,
    $offset_paginacao,
    $filtrosEstadoAtual,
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
  <div class="fal-con-info-box">
    <div class="fal-con-info-item">
      <i class="ti ti-building" aria-hidden="true"></i>
      <span><strong>Sala (GSTP):</strong> <?= e($detalhes_cabecalho_modal['gstp']) ?></span>
    </div>
    <div class="fal-con-info-item">
      <i class="ti ti-book-2" aria-hidden="true"></i>
      <span><strong>Disciplina:</strong> <?= e($detalhes_cabecalho_modal['disciplina_nome']) ?></span>
    </div>
    <div class="fal-con-info-item">
      <i class="ti ti-clock" aria-hidden="true"></i>
      <span><strong>Turno:</strong> <?= e($detalhes_cabecalho_modal['turno']) ?></span>
    </div>
    <div class="fal-con-info-item">
      <i class="ti ti-calendar-check" aria-hidden="true"></i>
      <span><strong>Período:</strong> <?= e($detalhes_cabecalho_modal['periodo_descricao']) ?> (<?= $dt_inicio_fmt ?> até <?= $dt_fim_fmt ?>)</span>
    </div>
    <?php if (!$logado_eh_professor && !empty($detalhes_cabecalho_modal['professor_nome'])): ?>
      <div class="fal-con-info-item">
        <i class="ti ti-user" aria-hidden="true"></i>
        <span><strong>Professor:</strong> <?= e($detalhes_cabecalho_modal['professor_nome']) ?></span>
      </div>
    <?php endif; ?>
  </div>

  <?php if (empty($faltas_lancadas_lista)): ?>
    <div class="alunos-vazio">
      Nenhuma falta lançada para esta sala, disciplina e período até o momento.
    </div>
  <?php else:
      $inicioExibido = $offset_paginacao + 1;
      $fimExibido    = min($total_faltas_geral, $offset_paginacao + count($faltas_pagina_lista));

      /* Agrupa os 10 registros da página atual por mês e depois por dia */
      $gruposMes = [];
      foreach ($faltas_pagina_lista as $fl) {
          $diaRaw    = (string) ($fl['Dia'] ?? '');
          $chaveNorm = conFaltasNormalizarChaveData($diaRaw);
          $tsDia     = $chaveNorm !== '' ? strtotime($chaveNorm) : false;
          $chaveMes  = $tsDia !== false ? date('Y-m', $tsDia) : 'sem-data';
          $chaveDia  = $chaveNorm !== '' ? $chaveNorm : ($diaRaw !== '' ? $diaRaw : 'sem-dia');

          if (!isset($gruposMes[$chaveMes])) {
              $gruposMes[$chaveMes] = [
                  'rotulo' => $tsDia !== false
                      ? ($mesesExtenso[(int) date('n', $tsDia)] . ' de ' . date('Y', $tsDia))
                      : 'Sem data informada',
                  'total'  => 0,
                  'dias'   => []
              ];
          }

          if (!isset($gruposMes[$chaveMes]['dias'][$chaveDia])) {
              $gruposMes[$chaveMes]['dias'][$chaveDia] = [
                  'ts'     => $tsDia,
                  'diaRaw' => $diaRaw,
                  'aulas'  => [],
                  'alunos' => []
              ];
          }

          $aulaItem = trim((string) ($fl['aula_descricao'] ?? ''));
          if ($aulaItem !== '' && !in_array($aulaItem, $gruposMes[$chaveMes]['dias'][$chaveDia]['aulas'], true)) {
              $gruposMes[$chaveMes]['dias'][$chaveDia]['aulas'][] = $aulaItem;
          }

          $gruposMes[$chaveMes]['total']++;
          $gruposMes[$chaveMes]['dias'][$chaveDia]['alunos'][] = $fl;
      }

      /* Monta sequência de páginas com reticências */
      $itensPaginacao = [];
      if ($total_paginas <= 7) {
          for ($p = 1; $p <= $total_paginas; $p++) {
              $itensPaginacao[] = $p;
          }
      } else {
          $itensPaginacao[] = 1;
          $inicioJanela = max(2, $pagina_falta - 1);
          $fimJanela    = min($total_paginas - 1, $pagina_falta + 1);
          if ($inicioJanela > 2) {
              $itensPaginacao[] = '...';
          }
          for ($p = $inicioJanela; $p <= $fimJanela; $p++) {
              $itensPaginacao[] = $p;
          }
          if ($fimJanela < $total_paginas - 1) {
              $itensPaginacao[] = '...';
          }
          $itensPaginacao[] = $total_paginas;
      }
  ?>
    <div class="fal-con-resumo-box">
      <span>
        <i class="ti ti-user-x" aria-hidden="true"></i>
        Mostrando <strong><?= $inicioExibido ?></strong> a <strong><?= $fimExibido ?></strong> de <strong><?= $total_faltas_geral ?></strong> <?= $total_faltas_geral === 1 ? 'falta' : 'faltas' ?>
      </span>
      <div class="fal-con-resumo-badges">
        <span class="fal-con-resumo-badge fal-con-resumo-badge-suave"><?= $por_pagina ?> por página</span>
        <span class="fal-con-resumo-badge">Página <?= $pagina_falta ?> de <?= $total_paginas ?></span>
      </div>
    </div>

    <div class="fal-con-lista">
      <?php foreach ($gruposMes as $grupo): ?>
        <section class="fal-con-grupo">
          <header class="fal-con-grupo-topo">
            <h3 class="fal-con-grupo-titulo">
              <i class="ti ti-calendar-month" aria-hidden="true"></i>
              <?= e($grupo['rotulo']) ?>
            </h3>
            <span class="fal-con-grupo-contador"><?= (int) $grupo['total'] ?> <?= (int) $grupo['total'] === 1 ? 'registro' : 'registros' ?></span>
          </header>

          <?php foreach ($grupo['dias'] as $diaGrupo):
              $tsDia     = $diaGrupo['ts'];
              $qtdDia    = count($diaGrupo['alunos']);
              $dataFmt   = $tsDia !== false ? date('d/m/Y', $tsDia) : ($diaGrupo['diaRaw'] !== '' ? $diaGrupo['diaRaw'] : '--/--/----');
              $diaSemFmt = $tsDia !== false ? $diasSemana[(int) date('w', $tsDia)] : '';
              $aulasDia  = $diaGrupo['aulas'] ?? [];
          ?>
            <div class="fal-con-dia-bloco">
              <div class="fal-con-dia-cabecalho">
                <div class="fal-con-dia-esq">
                  <div class="fal-con-data-badge" aria-hidden="true">
                    <?php if ($tsDia !== false): ?>
                      <span class="fal-con-cd-dia"><?= date('d', $tsDia) ?></span>
                      <span class="fal-con-cd-mes"><?= e($mesesAbrev[(int) date('n', $tsDia)]) ?></span>
                    <?php else: ?>
                      <span class="fal-con-cd-dia">--</span>
                      <span class="fal-con-cd-mes">---</span>
                    <?php endif; ?>
                  </div>

                  <div class="fal-con-dia-texto">
                    <div class="fal-con-dia-titulo-linha">
                      <span class="fal-con-dia-titulo">
                        Dia: <?= e($dataFmt) ?><?= $diaSemFmt !== '' ? ' (' . e($diaSemFmt) . ')' : '' ?>
                      </span>
                      <?php foreach ($aulasDia as $aulaRotulo): ?>
                        <span class="fal-con-aula-pill">Aula: <?= e($aulaRotulo) ?></span>
                      <?php endforeach; ?>
                    </div>
                    <span class="fal-con-dia-sub">
                      <?= $qtdDia ?> <?= $qtdDia === 1 ? 'registro nesta data e página' : 'registros nesta data e página' ?>
                    </span>
                  </div>
                </div>

                <span class="fal-con-dia-qtd"><?= $qtdDia ?> <?= $qtdDia === 1 ? 'falta' : 'faltas' ?></span>
              </div>

              <ul class="fal-con-alunos-lista">
                <?php foreach ($diaGrupo['alunos'] as $fl):
                    $alunoId = (int) ($fl['Aluno'] ?? 0);
                    $codRaw  = trim((string) ($fl['codigo'] ?? ''));
                    $codExb  = $codRaw !== '' ? $codRaw : (string) $alunoId;
                    $nomeAlu = (string) ($fl['aluno_nome'] ?? '');
                    $aulaAlu = trim((string) ($fl['aula_descricao'] ?? ''));
                    $fotoUrl = (string) ($fl['foto_url'] ?? conFaltasResolverUrlAluno($alunoId, $codRaw));
                ?>
                  <li class="fal-con-aluno-item">
                    <div class="fal-con-aluno-foto-box" aria-hidden="true">
                      <img src="<?= e($fotoUrl) ?>"
                           alt="Foto de <?= e($nomeAlu) ?>"
                           class="fal-con-aluno-foto"
                           onerror="this.style.display='none'; if(this.nextElementSibling){this.nextElementSibling.style.display='flex';}">
                      <span class="fal-con-aluno-sem-foto" style="display:none;">
                        <i class="ti ti-user" aria-hidden="true"></i>
                      </span>
                    </div>
                    <span class="fal-con-aluno-cod" title="Código do aluno">Cód: <?= e($codExb) ?></span>
                    <span class="fal-con-aluno-nome"><?= e($nomeAlu) ?></span>
                    <span class="fal-con-aluno-aula">Aula: <?= e($aulaAlu !== '' ? $aulaAlu : 'Não informada') ?></span>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endforeach; ?>
        </section>
      <?php endforeach; ?>
    </div>

    <?php if ($total_paginas > 1):
        $pagAnterior = max(1, $pagina_falta - 1);
        $pagProxima  = min($total_paginas, $pagina_falta + 1);
    ?>
      <nav class="fal-con-paginacao" aria-label="Paginação de faltas lançadas">
        <span class="fal-con-paginacao-info">
          Mostrando <strong><?= $inicioExibido ?></strong> a <strong><?= $fimExibido ?></strong> de <strong><?= $total_faltas_geral ?></strong> <?= $total_faltas_geral === 1 ? 'falta' : 'faltas' ?> · Página <strong><?= $pagina_falta ?></strong> de <strong><?= $total_paginas ?></strong>
        </span>

        <div class="fal-con-paginacao-botoes">
          <a class="fal-con-page-btn<?= $pagina_falta <= 1 ? ' is-disabled' : '' ?>"
             href="<?= e(conFaltasMontarUrlPagina($filtrosEstadoAtual, 1)) ?>"
             data-pagina-falta="1"
             aria-label="Primeira página">
            «
          </a>

          <a class="fal-con-page-btn<?= $pagina_falta <= 1 ? ' is-disabled' : '' ?>"
             href="<?= e(conFaltasMontarUrlPagina($filtrosEstadoAtual, $pagAnterior)) ?>"
             data-pagina-falta="<?= $pagAnterior ?>"
             aria-label="Página anterior">
            ‹ Anterior
          </a>

          <?php foreach ($itensPaginacao as $itemPag): ?>
            <?php if ($itemPag === '...'): ?>
              <span class="fal-con-page-reticencias">...</span>
            <?php else:
                $numPag = (int) $itemPag;
                $ehAtual = ($numPag === $pagina_falta);
            ?>
              <a class="fal-con-page-btn<?= $ehAtual ? ' is-ativa' : '' ?>"
                 href="<?= e(conFaltasMontarUrlPagina($filtrosEstadoAtual, $numPag)) ?>"
                 data-pagina-falta="<?= $numPag ?>"
                 <?= $ehAtual ? 'aria-current="page"' : '' ?>>
                <?= $numPag ?>
              </a>
            <?php endif; ?>
          <?php endforeach; ?>

          <a class="fal-con-page-btn<?= $pagina_falta >= $total_paginas ? ' is-disabled' : '' ?>"
             href="<?= e(conFaltasMontarUrlPagina($filtrosEstadoAtual, $pagProxima)) ?>"
             data-pagina-falta="<?= $pagProxima ?>"
             aria-label="Próxima página">
            Próxima ›
          </a>

          <a class="fal-con-page-btn<?= $pagina_falta >= $total_paginas ? ' is-disabled' : '' ?>"
             href="<?= e(conFaltasMontarUrlPagina($filtrosEstadoAtual, $total_paginas)) ?>"
             data-pagina-falta="<?= $total_paginas ?>"
             aria-label="Última página">
            »
          </a>
        </div>
      </nav>
    <?php endif; ?>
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
    $renderizarListaFaltas();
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
            'pagina_falta'      => $pagina_falta,
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
?>

<link rel="stylesheet" href="<?= e(assetConFaltas('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetConFaltas('estilos/conFaltas.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Consulta de faltas</span>
</nav>

<section class="card alunos-card">
  <div class="fal-con-toolbar<?= $logado_eh_professor ? '' : ' fal-con-toolbar-com-prof' ?>">
    <div class="fal-con-toolbar-titulo">
      <div class="card-title">Consulta de Faltas Lançadas</div>
      <div class="card-note" id="subtituloAnoFaltas">Faltas lançadas por sala · Ano <?= (int) $filtro_ano ?></div>
    </div>

    <div class="fal-con-toolbar-controles">
      <form method="get" action="blank.php" class="fal-con-busca-form" id="formFiltroFaltas">
        <input type="hidden" name="pagina" value="diario/conFaltas">

        <div class="fal-con-filtros-linha fal-con-filtros-linha-superior">
          <?php if (!$logado_eh_professor): ?>
          <label class="fal-con-select-campo fal-con-select-prof">
            <i class="ti ti-user" aria-hidden="true"></i>
            <select name="filtro_professor" id="selectProfessorFalta" aria-label="Filtrar por professor">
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

          <label class="fal-con-select-campo fal-con-select-ano">
            <i class="ti ti-calendar" aria-hidden="true"></i>
            <select name="filtro_ano" id="selectAnoFalta" data-ano-padrao="<?= $ano_padrao ?>" aria-label="Filtrar por ano">
              <?php foreach ($anos_lista as $anoItem):
                  $anoInt = (int) $anoItem;
              ?>
                <option value="<?= $anoInt ?>" <?= $anoInt === $filtro_ano ? 'selected' : '' ?>>
                  <?= $anoInt ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="fal-con-select-campo fal-con-select-celula">
            <i class="ti ti-layout-grid" aria-hidden="true"></i>
            <select name="filtro_celula" id="selectCelulaFalta" aria-label="Filtrar por célula">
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

        <div class="fal-con-filtros-linha fal-con-filtros-linha-inferior">
          <label class="fal-con-select-campo">
            <i class="ti ti-school" aria-hidden="true"></i>
            <select name="filtro_serie" id="selectSerieFalta" aria-label="Filtrar por série">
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

          <label class="fal-con-select-campo">
            <i class="ti ti-calendar-event" aria-hidden="true"></i>
            <select name="filtro_periodo" id="selectPeriodoFalta" aria-label="Filtrar por período">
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

          <label class="fal-con-select-campo">
            <i class="ti ti-book-2" aria-hidden="true"></i>
            <select name="filtro_disciplina" id="selectDisciplinaFalta" aria-label="Filtrar por disciplina">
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
            <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/conFaltas">Limpar</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>

  <div class="fal-con-sala-bar">
    <span class="fal-con-sala-label">
      <i class="ti ti-building" aria-hidden="true"></i>
      Sala Específica (Turno):
    </span>

    <label class="fal-con-select-campo fal-con-sala-select-wrap <?= !$filtros_completos ? 'is-disabled' : '' ?>">
      <i class="ti ti-door" aria-hidden="true"></i>
      <select name="filtro_sala_id" id="selectSalaFalta" <?= !$filtros_completos ? 'disabled' : '' ?> aria-label="Selecione a sala específica">
        <?php if (!$filtros_completos): ?>
          <option value="">-- Selecione Série, Período e Disciplina para carregar as salas --</option>
        <?php else: ?>
          <option value="">-- Escolha uma Sala para consultar as faltas --</option>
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

  <div id="areaResultadosFaltas" data-pagina-atual="<?= (int) $pagina_falta ?>">
    <?php $renderizarListaFaltas(); ?>
  </div>
</section>

<script src="<?= e(assetConFaltas('scripts/conFaltas.js')) ?>"></script>