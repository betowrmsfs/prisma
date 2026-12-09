<?php
/**
 * PRISMA - Lançamento de Notas (Atribuição Fixa / Acréscimo em Lote)
 * Caminho: /prisma/paginas/diario/notas_fixa.php (blank.php?pagina=diario/notas_fixa)
 * Estilos: /prisma/estilos/notas_fixa.css
 * Scripts: /prisma/scripts/notas_fixa.js
 * Fotos: /prisma/uploads/alunos/<codigo>.jpg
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
    function e($valor) {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetNotasFixa')) {
    function assetNotasFixa($caminhoRelativo) {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim((string) $caminhoRelativo, '/');
    }
}

if (!function_exists('notasFixaIdUsuarioLogado')) {
    function notasFixaIdUsuarioLogado() {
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

if (!function_exists('notasFixaResolverUrlAluno')) {
    /**
     * Resolve a foto do aluno em /prisma/uploads/alunos/<codigo>.jpg
     * a partir do campo `codigo` da tabela `alunos` (com fallback para `id`).
     */
    function notasFixaResolverUrlAluno($alunoId, $codigoAluno) {
        $alunoId     = (int) $alunoId;
        $codigoLimpo = trim((string) $codigoAluno);
        $nomeBase    = $codigoLimpo !== '' ? $codigoLimpo : (string) $alunoId;

        $candidatos = [$nomeBase];
        if ($codigoLimpo !== '' && $alunoId > 0 && (string) $alunoId !== $codigoLimpo) {
            $candidatos[] = (string) $alunoId;
        }

        $extensoes = ['jpg', 'JPG', 'jpeg', 'JPEG', 'png', 'PNG', 'webp', 'WEBP'];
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

if (!function_exists('notasFixaNormalizarDecimal')) {
    function notasFixaNormalizarDecimal($valor) {
        $limpo = str_replace(',', '.', trim((string) $valor));
        if ($limpo === '' || !is_numeric($limpo)) {
            return null;
        }
        return number_format((float) $limpo, 2, '.', '');
    }
}

if (!function_exists('notasFixaColunasFuncao')) {
    /**
     * Retorna os nomes de colunas de texto da tabela `funcoes` sem gerar erro 1054.
     */
    function notasFixaColunasFuncao(PDO $pdo) {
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
            // Ignora caso a tabela não exista ou não permita DESCRIBE
        }
        return $colunas;
    }
}

$usuario_logado_id = notasFixaIdUsuarioLogado();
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
    $colunasFuncao = notasFixaColunasFuncao($pdo);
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
   PROCESSAMENTO: LIMPEZA EM MASSA DE NOTAS DA SELEÇÃO (sala = sala_disc_prof.id)
   ========================================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_limpar_notas'])) {
    $sdp_id_limpar = max(0, (int) ($_POST['filtro_sala_id'] ?? 0));
    $ano_limpar    = max(0, (int) ($_POST['filtro_ano'] ?? $ano_padrao));
    if ($ano_limpar <= 0) {
        $ano_limpar = $ano_padrao;
    }

    if ($sdp_id_limpar > 0 && $usuario_logado_id > 0) {
        try {
            $stmt_del = $pdo->prepare("
                DELETE FROM notas
                 WHERE sala = :sala_sdp_id
                   AND ano = :ano
            ");
            $stmt_del->execute([
                ':sala_sdp_id' => $sdp_id_limpar,
                ':ano'         => $ano_limpar
            ]);

            $swal_json = json_encode(
                [
                    'toast'    => true,
                    'icon'     => 'success',
                    'title'    => 'Notas Removidas!',
                    'mensagem' => 'Todas as notas da seleção atual foram excluídas com sucesso.',
                    'timer'    => 2600
                ],
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
            );
            $swal_alerta = 'alertaPadrao(' . $swal_json . ');';
        } catch (Throwable $e) {
            error_log('notas_fixa: falha ao limpar notas - ' . $e->getMessage());
            $swal_json = json_encode(
                ['icon' => 'error', 'title' => 'Erro ao limpar notas', 'mensagem' => $e->getMessage()],
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
            );
            $swal_alerta = 'alertaPadrao(' . $swal_json . ');';
        }
    }
}

/* =========================================================================
   PROCESSAMENTO: SALVAMENTO E ATRIBUIÇÃO EM MASSA (FIXA / ACRÉSCIMO)
   ========================================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_salvar_notas'])) {
    $sdp_id_selecionada = max(0, (int) ($_POST['filtro_sala_id'] ?? 0));
    $ano_selecionado    = max(0, (int) ($_POST['filtro_ano'] ?? $ano_padrao));
    if ($ano_selecionado <= 0) {
        $ano_selecionado = $ano_padrao;
    }

    $alunos_selecionados = $_POST['alunos_chk'] ?? [];
    $nota_atribuir_input = trim((string) ($_POST['nota_atribuir_lote'] ?? ''));
    $nota_acrescer_input = trim((string) ($_POST['nota_acrescer_lote'] ?? ''));

    $fixaNormalizada = notasFixaNormalizarDecimal($nota_atribuir_input);
    $acrNormalizada  = notasFixaNormalizarDecimal($nota_acrescer_input);

    $temFixaValida = ($fixaNormalizada !== null);
    $temAcrValida  = ($acrNormalizada !== null);

    $notaExcedente = null;
    if ($temFixaValida && (float) $fixaNormalizada > 10.0) {
        $notaExcedente = $nota_atribuir_input;
    }

    if ($notaExcedente !== null) {
        $swal_json = json_encode(
            [
                'icon'     => 'warning',
                'title'    => 'Nota Inválida!',
                'mensagem' => 'Não é permitido atribuir nota maior que 10 (informado: ' . $notaExcedente . '). Nenhuma nota foi gravada.'
            ],
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        );
        $swal_alerta = 'alertaPadrao(' . $swal_json . ');';
    } elseif ($sdp_id_selecionada > 0 && $usuario_logado_id > 0) {
        if (empty($alunos_selecionados)) {
            $swal_json = json_encode(
                [
                    'toast'    => true,
                    'icon'     => 'warning',
                    'title'    => 'Nenhum aluno selecionado',
                    'mensagem' => 'Marque ao menos um aluno para aplicar a nota em lote.',
                    'timer'    => 2800
                ],
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
            );
            $swal_alerta = 'alertaPadrao(' . $swal_json . ');';
        } elseif (!$temFixaValida && !$temAcrValida) {
            $swal_json = json_encode(
                [
                    'toast'    => true,
                    'icon'     => 'info',
                    'title'    => 'Informe um valor',
                    'mensagem' => 'Preencha "Atribuir Nota" ou "Acrescer Nota" antes de gravar.',
                    'timer'    => 2800
                ],
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
            );
            $swal_alerta = 'alertaPadrao(' . $swal_json . ');';
        } else {
            try {
                $pdo->beginTransaction();

                $stmt_busca_atu = $pdo->prepare("
                    SELECT aluno, nota
                      FROM notas
                     WHERE sala = :sala_sdp_id
                       AND ano = :ano
                ");
                $stmt_busca_atu->execute([
                    ':sala_sdp_id' => $sdp_id_selecionada,
                    ':ano'         => $ano_selecionado
                ]);
                $mapa_notas_atu = [];
                while ($row = $stmt_busca_atu->fetch(PDO::FETCH_ASSOC)) {
                    $mapa_notas_atu[(int) $row['aluno']] = $row['nota'];
                }

                $stmt_buscar = $pdo->prepare("
                    SELECT id
                      FROM notas
                     WHERE sala = :sala_sdp_id
                       AND aluno = :aluno_id
                       AND ano = :ano
                     ORDER BY id DESC
                     LIMIT 1
                ");

                $stmt_atualizar = $pdo->prepare("
                    UPDATE notas
                       SET nota = :nota,
                           data_atualizacao = CURRENT_TIMESTAMP
                     WHERE id = :id
                ");

                $stmt_inserir = $pdo->prepare("
                    INSERT INTO notas (sala, aluno, nota, ano, data_atualizacao)
                    VALUES (:sala_sdp_id, :aluno_id, :nota, :ano, CURRENT_TIMESTAMP)
                ");

                $idsUnicos = [];
                foreach ($alunos_selecionados as $aid) {
                    $aidInt = (int) $aid;
                    if ($aidInt > 0) {
                        $idsUnicos[$aidInt] = $aidInt;
                    }
                }

                foreach ($idsUnicos as $aluno_id) {
                    if ($temFixaValida) {
                        $notaCalculada = (float) $fixaNormalizada;
                    } else {
                        $atualNorm = isset($mapa_notas_atu[$aluno_id]) ? notasFixaNormalizarDecimal($mapa_notas_atu[$aluno_id]) : null;
                        $atualAluno = ($atualNorm !== null) ? (float) $atualNorm : 0.0;
                        $notaCalculada = $atualAluno + (float) $acrNormalizada;
                    }

                    if ($notaCalculada > 10.0) {
                        $notaCalculada = 10.0;
                    } elseif ($notaCalculada < 0.0) {
                        $notaCalculada = 0.0;
                    }

                    $notaDecimal = notasFixaNormalizarDecimal($notaCalculada);
                    if ($notaDecimal === null) {
                        continue;
                    }

                    $stmt_buscar->execute([
                        ':sala_sdp_id' => $sdp_id_selecionada,
                        ':aluno_id'    => $aluno_id,
                        ':ano'         => $ano_selecionado
                    ]);
                    $idExistente = $stmt_buscar->fetchColumn();

                    if ($idExistente !== false) {
                        $stmt_atualizar->execute([
                            ':nota' => $notaDecimal,
                            ':id'   => (int) $idExistente
                        ]);
                    } else {
                        $stmt_inserir->execute([
                            ':sala_sdp_id' => $sdp_id_selecionada,
                            ':aluno_id'    => $aluno_id,
                            ':nota'        => $notaDecimal,
                            ':ano'         => $ano_selecionado
                        ]);
                    }
                }

                $pdo->commit();
                $swal_json = json_encode(
                    [
                        'toast'    => true,
                        'icon'     => 'success',
                        'title'    => 'Sucesso!',
                        'mensagem' => 'Notas aplicadas e atualizadas com sucesso!',
                        'timer'    => 2600
                    ],
                    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
                );
                $swal_alerta = 'alertaPadrao(' . $swal_json . ');';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('notas_fixa: falha ao salvar notas - ' . $e->getMessage());
                $swal_json = json_encode(
                    ['icon' => 'error', 'title' => 'Erro ao salvar', 'mensagem' => $e->getMessage()],
                    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
                );
                $swal_alerta = 'alertaPadrao(' . $swal_json . ');';
            }
        }
    }
}

/* =========================================================================
   CONSULTA EM CASCATA DOS FILTROS E ALUNOS DA SALA (VIA sala_disc_prof)
   ========================================================================= */
$celulas_lista     = [];
$series_lista      = [];
$periodos_lista    = [];
$disciplinas_lista = [];
$salas_dropdown    = [];
$anos_lista        = [];
$alunos_lista      = [];
$detalhes_sala     = [];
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
                 LIMIT 1
            ");
            $stmt_detalhes_sala->execute([':sdp_id' => $filtro_sala_id]);
            $dados_vinculo = $stmt_detalhes_sala->fetch(PDO::FETCH_ASSOC);

            if ($dados_vinculo) {
                $detalhes_sala = $dados_vinculo;
                $param_sala_fk = (int) ($dados_vinculo['sala_fk'] ?? 0);

                $stmt_alunos_ano = $pdo->prepare("
                    SELECT DISTINCT a.id, a.codigo, a.nome
                      FROM alunos a
                INNER JOIN alunos_sala als ON a.id = als.Aluno
                     WHERE als.Sala = :sala_fk
                       AND als.Ano = :ano
                  ORDER BY a.nome ASC, a.id ASC
                ");
                $stmt_alunos_ano->execute([
                    ':sala_fk' => $param_sala_fk,
                    ':ano'     => $filtro_ano
                ]);
                $alunos_brutos = $stmt_alunos_ano->fetchAll(PDO::FETCH_ASSOC);

                if (empty($alunos_brutos)) {
                    $stmt_alunos_sala = $pdo->prepare("
                        SELECT DISTINCT a.id, a.codigo, a.nome
                          FROM alunos a
                    INNER JOIN alunos_sala als ON a.id = als.Aluno
                         WHERE als.Sala = :sala_fk
                      ORDER BY a.nome ASC, a.id ASC
                    ");
                    $stmt_alunos_sala->execute([':sala_fk' => $param_sala_fk]);
                    $alunos_brutos = $stmt_alunos_sala->fetchAll(PDO::FETCH_ASSOC);
                }

                $notas_cadastradas = [];
                $stmt_notas_cadastradas = $pdo->prepare("
                    SELECT aluno, nota
                      FROM notas
                     WHERE sala = :sala_sdp_id
                       AND ano = :ano
                ");
                $stmt_notas_cadastradas->execute([
                    ':sala_sdp_id' => $filtro_sala_id,
                    ':ano'         => $filtro_ano
                ]);
                while ($row_nota = $stmt_notas_cadastradas->fetch(PDO::FETCH_ASSOC)) {
                    $alunoIdNota = (int) ($row_nota['aluno'] ?? 0);
                    if ($alunoIdNota > 0 && $row_nota['nota'] !== null && $row_nota['nota'] !== '') {
                        $notas_cadastradas[$alunoIdNota] = (string) $row_nota['nota'];
                    }
                }

                foreach ($alunos_brutos as $aluno) {
                    $alunoId = (int) ($aluno['id'] ?? 0);
                    $codRaw  = trim((string) ($aluno['codigo'] ?? ''));
                    $aluno['nota_registrada'] = $notas_cadastradas[$alunoId] ?? '';
                    $aluno['foto_url']        = notasFixaResolverUrlAluno($alunoId, $codRaw);
                    $alunos_lista[]           = $aluno;
                }
            } else {
                $filtro_sala_id = 0;
            }
        }
    }
}

$url_atual_notas_fixa = 'blank.php?pagina=diario/notas_fixa'
    . '&filtro_usuario=' . $filtro_usuario
    . '&filtro_celula=' . $filtro_celula
    . '&filtro_serie=' . $filtro_serie
    . '&filtro_periodo=' . $filtro_periodo
    . '&filtro_disciplina=' . $filtro_disciplina
    . '&filtro_ano=' . $filtro_ano
    . '&filtro_sala_id=' . $filtro_sala_id;

$renderizarAreaNotasFixa = function () use (
    $filtro_usuario,
    $filtros_completos,
    $filtro_sala_id,
    $filtro_ano,
    $alunos_lista,
    $detalhes_sala
) {
    $qtdAlunos = count($alunos_lista);
?>
  <?php if ($filtro_sala_id > 0 && !empty($alunos_lista)): ?>
    <div class="notas-lote-painel">
      <div class="notas-lote-acoes">
        <button type="button" class="notas-btn-secundario" id="btnMarcarTodos" onclick="marcarTodosAlunos(true)">
          <i class="ti ti-checkbox" aria-hidden="true"></i> Marcar Todos
        </button>
        <button type="button" class="notas-btn-secundario" id="btnDesmarcarTodos" onclick="marcarTodosAlunos(false)">
          <i class="ti ti-square" aria-hidden="true"></i> Desmarcar Todos
        </button>
      </div>

      <div class="notas-lote-divisor" aria-hidden="true"></div>

      <div class="notas-lote-campo">
        <label for="nota_atribuir_lote">Atribuir Nota:</label>
        <input type="text"
               name="nota_atribuir_lote"
               id="nota_atribuir_lote"
               class="notas-input-lote"
               placeholder="Ex: 8.5"
               autocomplete="off">
      </div>

      <div class="notas-lote-campo">
        <label for="nota_acrescer_lote">Acrescer Nota:</label>
        <input type="text"
               name="nota_acrescer_lote"
               id="nota_acrescer_lote"
               class="notas-input-lote"
               placeholder="Ex: 1.0"
               autocomplete="off">
      </div>

      <span id="contadorSelecionados" class="notas-lote-contador">0 aluno(s) selecionado(s)</span>
    </div>
  <?php endif; ?>

  <div class="notas-painel">
    <div class="notas-painel-topo">
      <h3 class="notas-painel-titulo">
        <i class="ti ti-users" aria-hidden="true"></i>
        Alunos da Sala Selecionada<?= ($filtro_sala_id > 0) ? ' · Ano ' . (int) $filtro_ano : '' ?>
        <?php if (!empty($detalhes_sala['gstp'])): ?>
          — Sala <?= e($detalhes_sala['gstp']) ?> [<?= e($detalhes_sala['sala_turno'] ?? '') ?>] · <?= e($detalhes_sala['disciplina_nome'] ?? '') ?>
        <?php endif; ?>
      </h3>
      <?php if ($filtro_sala_id > 0 && $qtdAlunos > 0): ?>
        <span class="notas-painel-badge"><?= $qtdAlunos ?> <?= $qtdAlunos === 1 ? 'aluno' : 'alunos' ?></span>
      <?php endif; ?>
    </div>

    <div class="notas-painel-corpo">
      <?php if ($filtro_usuario <= 0): ?>
        <div class="alunos-vazio">
          Selecione o usuário (professor) e conclua os filtros para habilitar a sala e a listagem de alunos.
        </div>
      <?php elseif (!$filtros_completos): ?>
        <div class="alunos-vazio">
          Conclua Célula, Série, Período e Disciplina para habilitar a seleção da sala e a listagem de alunos.
        </div>
      <?php elseif ($filtro_sala_id <= 0): ?>
        <div class="alunos-vazio">
          Selecione uma sala específica para exibir os alunos e aplicar notas em lote.
        </div>
      <?php elseif (empty($alunos_lista)): ?>
        <div class="alunos-vazio">
          Nenhum aluno encontrado para esta sala.
        </div>
      <?php else: ?>
        <div class="notas-alunos-grid">
          <?php foreach ($alunos_lista as $aluno):
              $alunoId = (int) ($aluno['id'] ?? 0);
              $codRaw  = trim((string) ($aluno['codigo'] ?? ''));
              $codExb  = $codRaw !== '' ? $codRaw : (string) $alunoId;
              $nomeAlu = (string) ($aluno['nome'] ?? '');
              $notaVal = (string) ($aluno['nota_registrada'] ?? '');
              $semNota = ($notaVal === '');
              $fotoUrl = (string) ($aluno['foto_url'] ?? notasFixaResolverUrlAluno($alunoId, $codRaw));
          ?>
            <div class="notas-aluno-card<?= $semNota ? ' is-sem-nota' : '' ?>" title="<?= e($nomeAlu) ?>">
              <div class="notas-aluno-topo">
                <div class="notas-aluno-foto-box" aria-hidden="true">
                  <img src="<?= e($fotoUrl) ?>"
                       alt="Foto de <?= e($nomeAlu) ?>"
                       class="notas-aluno-foto"
                       onerror="this.style.display='none'; if(this.nextElementSibling){this.nextElementSibling.style.display='flex';}">
                  <span class="notas-aluno-sem-foto" style="display:none;">
                    <i class="ti ti-user" aria-hidden="true"></i>
                  </span>
                </div>
                <div class="notas-aluno-dados">
                  <span class="notas-aluno-cod">Cód: <?= e($codExb) ?></span>
                  <span class="notas-aluno-nome"><?= e($nomeAlu) ?></span>
                </div>
              </div>

              <div class="notas-aluno-rodape">
                <?php if (!$semNota): ?>
                  <span class="notas-aluno-badge-nota">Nota: <strong><?= e($notaVal) ?></strong></span>
                <?php else: ?>
                  <span class="notas-aluno-sem-nota">Sem nota</span>
                <?php endif; ?>

                <label class="notas-aluno-check-label" for="chk_aluno_<?= $alunoId ?>">
                  <input type="checkbox"
                         id="chk_aluno_<?= $alunoId ?>"
                         name="alunos_chk[]"
                         value="<?= $alunoId ?>"
                         class="chk-aluno-individual"
                         onchange="atualizarContadorSelecionados()">
                  <span>Selecionar</span>
                </label>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="notas-acoes-barra">
      <div>
        <?php if ($filtro_sala_id > 0 && !empty($alunos_lista)): ?>
          <button type="button" class="notas-btn-limpar-massa" onclick="confirmarLimparNotas()">
            <i class="ti ti-trash" aria-hidden="true"></i> Limpar Notas da Seleção
          </button>
        <?php endif; ?>
      </div>

      <div>
        <?php if ($filtro_sala_id > 0 && !empty($alunos_lista)): ?>
          <button type="submit" class="notas-btn-salvar">
            <i class="ti ti-device-floppy" aria-hidden="true"></i> Gravar Notas
          </button>
        <?php else: ?>
          <button type="button"
                  class="notas-btn-salvar is-desabilitado"
                  onclick="alertaPadrao({ icon: 'info', title: 'Atenção', mensagem: 'Selecione a sala específica para prosseguir.' });">
            <i class="ti ti-device-floppy" aria-hidden="true"></i> Gravar Notas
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
    $renderizarAreaNotasFixa();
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
<link rel="stylesheet" href="<?= e(assetNotasFixa('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetNotasFixa('estilos/notas_fixa.css')) ?>">

<script>
  window.swalAlertaScriptNotasFixa = <?= json_encode(!empty($swal_alerta) ? $swal_alerta : '', JSON_UNESCAPED_UNICODE) ?>;
</script>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Lançamento de notas (Atribuição Fixa)</span>
</nav>

<section class="card alunos-card">
  <div class="notas-toolbar">
    <div class="notas-toolbar-titulo">
      <div class="card-title">Lançamento de Notas (Atribuição Fixa)</div>
      <div class="card-note" id="subtituloAnoNotasFixa">Atribuição e acréscimo em lote por aluno · Ano <?= (int) $filtro_ano ?></div>
    </div>

    <form id="formNotasFixa" method="POST" action="<?= e($url_atual_notas_fixa) ?>" class="notas-filtros-form">
      <input type="hidden" name="acao_salvar_notas" value="1">
      <input type="hidden" name="filtro_sala_id" id="hidden_filtro_sala_id" value="<?= (int) $filtro_sala_id ?>">
      <input type="hidden" name="filtro_ano" id="hidden_filtro_ano" value="<?= (int) $filtro_ano ?>">

      <div class="notas-filtros-linha notas-filtros-linha-superior">
        <label class="notas-select-campo <?= ($usuario_eh_prof) ? 'is-locked' : '' ?>">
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

        <label class="notas-select-campo <?= ($filtro_usuario <= 0) ? 'is-disabled' : '' ?>">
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

        <label class="notas-select-campo <?= ($filtro_celula <= 0) ? 'is-disabled' : '' ?>">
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

        <label class="notas-select-campo <?= ($filtro_serie <= 0) ? 'is-disabled' : '' ?>">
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

      <div class="notas-filtros-linha notas-filtros-linha-inferior">
        <label class="notas-select-campo <?= ($filtro_periodo <= 0) ? 'is-disabled' : '' ?>">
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

        <label class="notas-select-campo notas-select-ano <?= (!$filtros_completos) ? 'is-disabled' : '' ?>">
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

        <label class="notas-select-campo notas-select-sala <?= (!$filtros_completos) ? 'is-disabled' : '' ?>">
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
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/notas_fixa">Limpar</a>
        <?php endif; ?>
      </div>

      <div id="areaResultadosNotasFixa">
        <?php $renderizarAreaNotasFixa(); ?>
      </div>
    </form>
  </div>
</section>

<form id="formLimparNotas" method="POST" action="<?= e($url_atual_notas_fixa) ?>" style="display: none;">
  <input type="hidden" name="acao_limpar_notas" value="1">
  <input type="hidden" name="filtro_sala_id" id="limpar_filtro_sala_id" value="<?= (int) $filtro_sala_id ?>">
  <input type="hidden" name="filtro_ano" id="limpar_filtro_ano" value="<?= (int) $filtro_ano ?>">
</form>

<script src="<?= e(assetNotasFixa('scripts/notas_fixa.js')) ?>"></script>