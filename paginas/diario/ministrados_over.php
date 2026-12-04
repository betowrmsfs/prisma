<?php
/**
 * PRISMA - Atribuição de Aulas por Arrastar e Soltar (ministrados_over)
 * Caminho: /prisma/paginas/diario/ministrados_over.php (blank.php?pagina=diario/ministrados_over)
 * Estilos: /prisma/estilos/alunos.css, /prisma/estilos/ministrados_over.css
 * Scripts: /prisma/scripts/ministrados_over.js
 */

if (!defined('DENTRO_DO_DEMAS') && !defined('DENTRO_DO_SISTEMA')) {
    // Mantido compatível com blank.php
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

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

if (!function_exists('ministradosOverMapaFeriadosPorDatas')) {
    /**
     * Consulta a tabela `feriados` (dia, mes, ano, descricao) e devolve
     * ['Y-m-d' => 'Descrição do feriado'] para as datas informadas.
     */
    function ministradosOverMapaFeriadosPorDatas(PDO $pdo, array $datasIso): array {
        $datasAlvo = [];
        $anosAlvo  = [];
        foreach ($datasIso as $d) {
            $iso = trim((string) $d);
            if ($iso !== '' && $iso !== '0000-00-00') {
                $ts = strtotime($iso);
                if ($ts !== false) {
                    $formatada = date('Y-m-d', $ts);
                    $datasAlvo[$formatada] = true;
                    $anosAlvo[(int) date('Y', $ts)] = true;
                }
            }
        }

        if (empty($datasAlvo) || empty($anosAlvo)) {
            return [];
        }

        try {
            $anosLista = array_keys($anosAlvo);
            $minAno = min($anosLista);
            $maxAno = max($anosLista);

            $stmt = $pdo->prepare(
                "SELECT dia, mes, ano, descricao
                   FROM feriados
                  WHERE ano BETWEEN :min_ano AND :max_ano"
            );
            $stmt->execute([
                ':min_ano' => $minAno,
                ':max_ano' => $maxAno
            ]);

            $mapa = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $dia = (int) ($f['dia'] ?? 0);
                $mes = (int) ($f['mes'] ?? 0);
                $ano = (int) ($f['ano'] ?? 0);
                if (!checkdate($mes, $dia, $ano)) {
                    continue;
                }
                $dataFeriado = sprintf('%04d-%02d-%02d', $ano, $mes, $dia);
                if (isset($datasAlvo[$dataFeriado])) {
                    $desc = trim((string) ($f['descricao'] ?? ''));
                    $mapa[$dataFeriado] = $desc !== '' ? $desc : 'Feriado';
                }
            }
            return $mapa;
        } catch (Throwable $erro) {
            error_log('ministrados_over: falha ao consultar tabela feriados - ' . $erro->getMessage());
            return [];
        }
    }
}

if (!function_exists('ministradosOverDataEhFeriado')) {
    /** Verifica diretamente na tabela `feriados` se uma data (Y-m-d) é feriado. */
    function ministradosOverDataEhFeriado(PDO $pdo, string $dataIso): ?string {
        $iso = trim($dataIso);
        if ($iso === '' || $iso === '0000-00-00') {
            return null;
        }
        $ts = strtotime($iso);
        if ($ts === false) {
            return null;
        }
        $dia = (int) date('j', $ts);
        $mes = (int) date('n', $ts);
        $ano = (int) date('Y', $ts);

        try {
            $stmt = $pdo->prepare(
                "SELECT descricao
                   FROM feriados
                  WHERE dia = :dia AND mes = :mes AND ano = :ano
                  LIMIT 1"
            );
            $stmt->execute([
                ':dia' => $dia,
                ':mes' => $mes,
                ':ano' => $ano
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }
            $desc = trim((string) ($row['descricao'] ?? ''));
            return $desc !== '' ? $desc : 'Feriado';
        } catch (Throwable $erro) {
            error_log('ministrados_over: falha ao verificar feriado da data - ' . $erro->getMessage());
            return null;
        }
    }
}

if (!function_exists('ministradosOverIdUsuarioLogado')) {
    function ministradosOverIdUsuarioLogado(): int {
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

if (!function_exists('ministradosOverUsuarioEhProfessor')) {
    function ministradosOverUsuarioEhProfessor(PDO $pdo, int $usuarioId): bool {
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
            error_log('ministrados_over: falha ao verificar cargo do usuário - ' . $erro->getMessage());
            return false;
        }
    }
}

if (!function_exists('ministradosOverListarProfessores')) {
    function ministradosOverListarProfessores(PDO $pdo): array {
        try {
            return $pdo->query(
                "SELECT u.id, u.nome
                   FROM usuarios u
             INNER JOIN funcoes f ON f.id = u.cargo
                  WHERE LOWER(f.cargo) LIKE '%professor%'
                  ORDER BY u.nome ASC, u.id ASC"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $erro) {
            error_log('ministrados_over: falha ao listar professores - ' . $erro->getMessage());
            return [];
        }
    }
}

$rota_pagina_atual   = 'blank.php?pagina=diario/ministrados_over';
$usuario_logado_id   = ministradosOverIdUsuarioLogado();
$ano_padrao          = (int) date('Y');
$logado_eh_professor = ministradosOverUsuarioEhProfessor($pdo, $usuario_logado_id);
$professores_lista   = $logado_eh_professor ? [] : ministradosOverListarProfessores($pdo);
$ids_professores     = array_map('intval', array_column($professores_lista, 'id'));

$filtro_professor = $logado_eh_professor
    ? $usuario_logado_id
    : max(0, (int) ($_GET['filtro_professor'] ?? $_POST['filtro_professor'] ?? 0));

if (!$logado_eh_professor && $filtro_professor > 0 && !in_array($filtro_professor, $ids_professores, true)) {
    $filtro_professor = 0;
}

$professor_alvo_id = $logado_eh_professor ? $usuario_logado_id : $filtro_professor;

$filtro_ano = max(0, (int) ($_GET['filtro_ano'] ?? $_POST['filtro_ano'] ?? $ano_padrao));
if ($filtro_ano <= 0) {
    $filtro_ano = $ano_padrao;
}
$filtro_celula     = max(0, (int) ($_GET['filtro_celula'] ?? $_POST['filtro_celula'] ?? 0));
$filtro_serie      = max(0, (int) ($_GET['filtro_serie'] ?? $_POST['filtro_serie'] ?? 0));
$filtro_periodo    = max(0, (int) ($_GET['filtro_periodo'] ?? $_POST['filtro_periodo'] ?? 0));
$filtro_disciplina = max(0, (int) ($_GET['filtro_disciplina'] ?? $_POST['filtro_disciplina'] ?? 0));
$filtro_sala_id    = max(0, (int) ($_GET['filtro_sala_id'] ?? $_POST['filtro_sala_id'] ?? 0));

$swal_config           = null;
$swal_redirecionar_url = '';

/* Exclusão de um conteúdo ministrado */
if (isset($_GET['acao_excluir_ministrado']) && $_GET['acao_excluir_ministrado'] === '1' && isset($_GET['id_excluir_min']) && $usuario_logado_id > 0) {
    $id_excluir_min = (int) $_GET['id_excluir_min'];
    try {
        if ($professor_alvo_id > 0) {
            $stmt_val_min = $pdo->prepare("SELECT id FROM ministrados WHERE id = :id AND professor = :prof_id LIMIT 1");
            $stmt_val_min->execute([':id' => $id_excluir_min, ':prof_id' => $professor_alvo_id]);
        } else {
            $stmt_val_min = $pdo->prepare("SELECT id FROM ministrados WHERE id = :id LIMIT 1");
            $stmt_val_min->execute([':id' => $id_excluir_min]);
        }

        if ($stmt_val_min->fetch()) {
            if ($professor_alvo_id > 0) {
                $stmt_del_min = $pdo->prepare("DELETE FROM ministrados WHERE id = :id AND professor = :prof_id");
                $stmt_del_min->execute([':id' => $id_excluir_min, ':prof_id' => $professor_alvo_id]);
            } else {
                $stmt_del_min = $pdo->prepare("DELETE FROM ministrados WHERE id = :id");
                $stmt_del_min->execute([':id' => $id_excluir_min]);
            }

            $swal_redirecionar_url = "{$rota_pagina_atual}&filtro_professor={$filtro_professor}&filtro_ano={$filtro_ano}&filtro_celula={$filtro_celula}&filtro_serie={$filtro_serie}&filtro_periodo={$filtro_periodo}&filtro_disciplina={$filtro_disciplina}&filtro_sala_id={$filtro_sala_id}&abrir_modal=1";
            $swal_config = [
                'icon'              => 'success',
                'title'             => 'Excluído!',
                'mensagem'          => 'Conteúdo ministrado removido com sucesso!',
                'timer'             => 1500,
                'showConfirmButton' => false
            ];
        } else {
            throw new RuntimeException("Você não tem permissão para excluir este registro ou ele não existe.");
        }
    } catch (Throwable $e) {
        $swal_config = [
            'icon'     => 'error',
            'title'    => 'Erro!',
            'mensagem' => 'Erro ao excluir o registro: ' . $e->getMessage()
        ];
    }
}

/* Salvamento do vínculo via Drag and Drop */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_salvar_vinculo']) && $usuario_logado_id > 0) {
    $sala_selecionada = (int) ($_POST['filtro_sala_id'] ?? 0);
    $associacoes_drag = (array) ($_POST['associacao_dia_conteudo'] ?? []);

    if ($sala_selecionada > 0 && $filtro_periodo > 0 && $filtro_disciplina > 0 && !empty($associacoes_drag)) {
        try {
            $pdo->beginTransaction();

            if ($professor_alvo_id > 0) {
                $stmt_dados_post = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.sala AS sala_fk, s.turno
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.sala = s.id
                    WHERE sdp.id = :sdp_id AND sdp.professor = :prof_id
                    LIMIT 1
                ");
                $stmt_dados_post->execute([':sdp_id' => $sala_selecionada, ':prof_id' => $professor_alvo_id]);
            } else {
                $stmt_dados_post = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.sala AS sala_fk, s.turno
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.sala = s.id
                    WHERE sdp.id = :sdp_id
                    LIMIT 1
                ");
                $stmt_dados_post->execute([':sdp_id' => $sala_selecionada]);
            }
            $res_dados_post = $stmt_dados_post->fetch(PDO::FETCH_ASSOC);

            if (!$res_dados_post) {
                throw new RuntimeException("Vínculo da sala selecionada não encontrado.");
            }

            $post_professor  = (int) $res_dados_post['professor'];
            $post_disciplina = (int) $res_dados_post['disciplina'];
            $post_periodo    = (int) $res_dados_post['periodo'];
            $post_sala_real  = (int) $res_dados_post['sala_fk'];
            $post_sala_fk    = $sala_selecionada;

            $stmt_cp_com_prof = $pdo->prepare("SELECT Conteudo FROM previstos WHERE id = :id AND Professor = :prof LIMIT 1");
            $stmt_cp_sem_prof = $pdo->prepare("SELECT Conteudo FROM previstos WHERE id = :id LIMIT 1");
            $stmt_dia_tab     = $pdo->prepare("SELECT dia, aula, '' AS situacao FROM dias WHERE id = :id AND sala = :sala_id LIMIT 1");
            $stmt_hp_tab      = $pdo->prepare("SELECT dia, aula, situacao FROM horario_professor WHERE id = :id AND sala_id = :sdp_id LIMIT 1");
            $stmt_chk         = $pdo->prepare("SELECT COUNT(*) FROM ministrados WHERE sala = :sala AND dia = :dia AND professor = :prof AND disciplina = :disc AND periodo = :per");
            $stmt_ins         = $pdo->prepare("INSERT INTO ministrados (conteudo, professor, sala, periodo, disciplina, dia) VALUES (:conteudo, :professor, :sala, :periodo, :disciplina, :dia)");

            $total_inseridos = 0;

            foreach ($associacoes_drag as $horario_id => $previstos_ids_array) {
                $horario_id = (int) $horario_id;
                if ($horario_id <= 0 || empty($previstos_ids_array) || !is_array($previstos_ids_array)) {
                    continue;
                }

                $textos_conteudos = [];
                foreach ($previstos_ids_array as $prev_id) {
                    $prev_id = (int) $prev_id;
                    if ($prev_id > 0) {
                        if ($professor_alvo_id > 0) {
                            $stmt_cp_com_prof->execute([':id' => $prev_id, ':prof' => $professor_alvo_id]);
                            $prev_data = $stmt_cp_com_prof->fetch(PDO::FETCH_ASSOC);
                        } else {
                            $stmt_cp_sem_prof->execute([':id' => $prev_id]);
                            $prev_data = $stmt_cp_sem_prof->fetch(PDO::FETCH_ASSOC);
                        }
                        if ($prev_data) {
                            $textos_conteudos[] = $prev_data['Conteudo'];
                        }
                    }
                }

                if (empty($textos_conteudos)) {
                    continue;
                }

                $texto_unido_blocos = implode(' / ', $textos_conteudos);

                $stmt_dia_tab->execute([':id' => $horario_id, ':sala_id' => $post_sala_real]);
                $hp_data = $stmt_dia_tab->fetch(PDO::FETCH_ASSOC);
                if (!$hp_data) {
                    $stmt_hp_tab->execute([':id' => $horario_id, ':sdp_id' => $post_sala_fk]);
                    $hp_data = $stmt_hp_tab->fetch(PDO::FETCH_ASSOC);
                }

                if (!$hp_data) {
                    throw new RuntimeException("Uma das datas associadas não pertence à sala selecionada.");
                }

                $sit            = (string) ($hp_data['situacao'] ?? '');
                $data_original  = (string) ($hp_data['dia'] ?? '');
                $data_formatada = ($data_original !== '' && $data_original !== '0000-00-00') ? date('d/m', strtotime($data_original)) : '';
                $data_iso       = ($data_original !== '' && $data_original !== '0000-00-00') ? date('Y-m-d', strtotime($data_original)) : '';

                $descFeriadoTab = $data_iso !== '' ? ministradosOverDataEhFeriado($pdo, $data_iso) : null;
                if ($descFeriadoTab !== null) {
                    throw new RuntimeException("A data {$data_formatada} é feriado ({$descFeriadoTab}) e não pode receber conteúdo.");
                }
                if (stripos($sit, 'feriado') !== false || stripos($sit, 'recesso') !== false) {
                    throw new RuntimeException("A data {$data_formatada} é feriado/recesso e não pode receber conteúdo.");
                }
                if ($data_original !== '') {
                    $stmt_chk->execute([
                        ':sala' => $post_sala_fk,
                        ':dia'  => $data_original,
                        ':prof' => $post_professor,
                        ':disc' => $post_disciplina,
                        ':per'  => $post_periodo
                    ]);
                    if ((int) $stmt_chk->fetchColumn() > 0) {
                        throw new RuntimeException("A data {$data_formatada} já possui conteúdo lançado.");
                    }
                }

                $aula_txt    = (string) ($hp_data['aula'] ?? '');
                $texto_final = "{$data_formatada} | Aula: {$aula_txt} | " . $texto_unido_blocos;

                $stmt_ins->execute([
                    ':conteudo'   => $texto_final,
                    ':professor'  => $post_professor,
                    ':sala'       => $post_sala_fk,
                    ':periodo'    => $post_periodo,
                    ':disciplina' => $post_disciplina,
                    ':dia'        => $data_original !== '' ? $data_original : null
                ]);

                $total_inseridos++;
            }

            if ($total_inseridos <= 0) {
                throw new RuntimeException("Selecione a sala e arraste ao menos um conteúdo para uma data válida.");
            }

            $pdo->commit();

            $swal_redirecionar_url = "{$rota_pagina_atual}&filtro_professor={$filtro_professor}&filtro_ano={$filtro_ano}&filtro_celula={$filtro_celula}&filtro_serie={$filtro_serie}&filtro_periodo={$filtro_periodo}&filtro_disciplina={$filtro_disciplina}&filtro_sala_id={$filtro_sala_id}";
            $swal_config = [
                'icon'              => 'success',
                'title'             => 'Sucesso!',
                'mensagem'          => "{$total_inseridos} registros gravados com sucesso!",
                'timer'             => 2000,
                'showConfirmButton' => false
            ];
        } catch (Throwable $e) {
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

/* Filtros e busca dos registros */
$anos_lista                  = [];
$celulas_lista               = [];
$series_lista                = [];
$periodos_lista              = [];
$disciplinas_lista           = [];
$salas_dropdown              = [];
$dias_lista                  = [];
$previstos_lista             = [];
$dias_ja_lancados            = [];
$feriados_datas_map          = [];
$conteudos_ministrados_lista = [];
$detalhes_cabecalho_modal    = [];
$filtros_completos           = false;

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

    $stmt_per = $pdo->prepare("SELECT id, descricao, sigla, ano, dtainicio, dtafim FROM periodos WHERE ano = :ano_filtro ORDER BY ano DESC, id DESC");
    $stmt_per->execute([':ano_filtro' => $filtro_ano]);
    $periodos_lista = $stmt_per->fetchAll(PDO::FETCH_ASSOC);
    if (empty($periodos_lista)) {
        $periodos_lista = $pdo->query("SELECT id, descricao, sigla, ano, dtainicio, dtafim FROM periodos ORDER BY ano DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
    }

    $sql_disc = "SELECT DISTINCT d.id, d.nome
                 FROM sala_disc_prof sdp
                 INNER JOIN disciplinas d ON sdp.disciplina = d.id
                 INNER JOIN salas s ON sdp.sala = s.id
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

        $sql_prev = "SELECT pr.id, pr.Conteudo
                     FROM previstos pr
                     WHERE pr.Periodo = :per_id
                       AND pr.Disciplina = :disc_id
                       AND pr.Serie = :ser_id";
        $params_prev = [
            ':per_id'  => $filtro_periodo,
            ':disc_id' => $filtro_disciplina,
            ':ser_id'  => $filtro_serie
        ];
        if ($professor_alvo_id > 0) {
            $sql_prev .= " AND pr.Professor = :prof_id";
            $params_prev[':prof_id'] = $professor_alvo_id;
        }
        $sql_prev .= " ORDER BY pr.id ASC";
        $stmt_pr = $pdo->prepare($sql_prev);
        $stmt_pr->execute($params_prev);
        $previstos_lista = $stmt_pr->fetchAll(PDO::FETCH_ASSOC);

        $sql_salas = "SELECT sdp.id AS sala_disc_id, sdp.professor AS sdp_professor, sdp.ano AS sdp_ano,
                             s.id AS sala_id_tabela, s.gstp, s.turno AS sala_turno,
                             d.nome AS disc_nome, p.sigla AS per_sigla, u.nome AS prof_nome
                      FROM sala_disc_prof sdp
                      INNER JOIN salas s ON sdp.sala = s.id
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
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano AS sdp_ano, sdp.sala AS sala_fk,
                           s.id AS sala_id_tabela, s.gstp, s.turno,
                           d.nome AS disciplina_nome,
                           p.descricao AS periodo_descricao, p.dtainicio, p.dtafim, p.ano AS periodo_ano,
                           u.nome AS professor_nome
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.sala = s.id
                    INNER JOIN disciplinas d ON sdp.disciplina = d.id
                    INNER JOIN periodos p ON sdp.periodo = p.id
                    LEFT JOIN usuarios u ON u.id = sdp.professor
                    WHERE sdp.id = :sdp_id AND sdp.professor = :prof_id
                    LIMIT 1
                ");
                $stmt_detalhes_sala->execute([':sdp_id' => $filtro_sala_id, ':prof_id' => $professor_alvo_id]);
            } else {
                $stmt_detalhes_sala = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano AS sdp_ano, sdp.sala AS sala_fk,
                           s.id AS sala_id_tabela, s.gstp, s.turno,
                           d.nome AS disciplina_nome,
                           p.descricao AS periodo_descricao, p.dtainicio, p.dtafim, p.ano AS periodo_ano,
                           u.nome AS professor_nome
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.sala = s.id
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
                $param_sala_fk   = (int) $dados_vinculo['sala_fk'];
                $param_periodo   = (int) ($dados_vinculo['periodo'] ?? $filtro_periodo);
                $param_disc      = (int) ($dados_vinculo['disciplina'] ?? $filtro_disciplina);
                $param_ano       = (int) ($dados_vinculo['sdp_ano'] ?? $dados_vinculo['periodo_ano'] ?? $filtro_ano);
                $param_turno     = trim((string) ($dados_vinculo['turno'] ?? ''));
                $param_dta_ini   = trim((string) ($dados_vinculo['dtainicio'] ?? ''));
                $param_dta_fim   = trim((string) ($dados_vinculo['dtafim'] ?? ''));
                $param_sala_disc = $filtro_sala_id;
                $param_prof_lanc = $professor_alvo_id > 0 ? $professor_alvo_id : (int) ($dados_vinculo['professor'] ?? 0);

                $stmt_d1 = $pdo->prepare("
                    SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' AS turno, '' AS situacao
                    FROM dias d
                    WHERE d.sala = :sala_id AND d.periodo = :per_id AND d.disciplina = :disc_id AND d.ano = :ano_id
                    ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
                ");
                $stmt_d1->execute([
                    ':sala_id' => $param_sala_fk,
                    ':per_id'  => $param_periodo,
                    ':disc_id' => $param_disc,
                    ':ano_id'  => $param_ano
                ]);
                $dias_lista = $stmt_d1->fetchAll(PDO::FETCH_ASSOC);

                if (empty($dias_lista)) {
                    $stmt_d2 = $pdo->prepare("
                        SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' AS turno, '' AS situacao
                        FROM dias d
                        WHERE d.sala = :sala_id AND d.periodo = :per_id AND d.ano = :ano_id
                        ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
                    ");
                    $stmt_d2->execute([':sala_id' => $param_sala_fk, ':per_id' => $param_periodo, ':ano_id' => $param_ano]);
                    $dias_lista = $stmt_d2->fetchAll(PDO::FETCH_ASSOC);
                }

                if (empty($dias_lista)) {
                    $stmt_d3 = $pdo->prepare("
                        SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' AS turno, '' AS situacao
                        FROM dias d
                        WHERE d.sala = :sala_id AND d.periodo = :per_id
                        ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
                    ");
                    $stmt_d3->execute([':sala_id' => $param_sala_fk, ':per_id' => $param_periodo]);
                    $dias_lista = $stmt_d3->fetchAll(PDO::FETCH_ASSOC);
                }

                if (empty($dias_lista)) {
                    $stmt_d4 = $pdo->prepare("
                        SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' AS turno, '' AS situacao
                        FROM dias d
                        WHERE d.sala = :sala_id AND d.ano = :ano_id
                        ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
                    ");
                    $stmt_d4->execute([':sala_id' => $param_sala_fk, ':ano_id' => $param_ano]);
                    $dias_lista = $stmt_d4->fetchAll(PDO::FETCH_ASSOC);
                }

                if (empty($dias_lista)) {
                    $stmt_d5 = $pdo->prepare("
                        SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' AS turno, '' AS situacao
                        FROM dias d
                        WHERE d.sala = :sala_id
                        ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
                    ");
                    $stmt_d5->execute([':sala_id' => $param_sala_fk]);
                    $dias_lista = $stmt_d5->fetchAll(PDO::FETCH_ASSOC);
                }

                if (empty($dias_lista)) {
                    $sql_hp = "SELECT hp.id, hp.sala_id, :per_id AS periodo, :disc_id AS disciplina, hp.dia, hp.aula, :ano_id AS ano, hp.turno, hp.situacao
                               FROM horario_professor hp
                               WHERE hp.sala_id = :sdp_id";
                    $params_hp = [
                        ':sdp_id'  => $param_sala_disc,
                        ':per_id'  => $param_periodo,
                        ':disc_id' => $param_disc,
                        ':ano_id'  => $param_ano
                    ];
                    if ($param_dta_ini !== '' && $param_dta_ini !== '0000-00-00' && $param_dta_fim !== '' && $param_dta_fim !== '0000-00-00') {
                        $sql_hp .= " AND hp.dia BETWEEN :dta_ini AND :dta_fim";
                        $params_hp[':dta_ini'] = substr($param_dta_ini, 0, 10);
                        $params_hp[':dta_fim'] = substr($param_dta_fim, 0, 10);
                    }
                    $sql_hp .= " ORDER BY hp.dia ASC, CAST(hp.aula AS UNSIGNED) ASC, hp.aula ASC, hp.id ASC";
                    $stmt_hp = $pdo->prepare($sql_hp);
                    $stmt_hp->execute($params_hp);
                    $dias_lista = $stmt_hp->fetchAll(PDO::FETCH_ASSOC);

                    if (empty($dias_lista) && $param_turno !== '') {
                        $stmt_hp_turno = $pdo->prepare("
                            SELECT hp.id, hp.sala_id, :per_id AS periodo, :disc_id AS disciplina, hp.dia, hp.aula, :ano_id AS ano, hp.turno, hp.situacao
                            FROM horario_professor hp
                            WHERE hp.sala_id = :sdp_id
                              AND LOWER(TRIM(hp.turno)) = LOWER(:turno_sala)
                            ORDER BY hp.dia ASC, CAST(hp.aula AS UNSIGNED) ASC, hp.aula ASC, hp.id ASC
                        ");
                        $stmt_hp_turno->execute([
                            ':sdp_id'     => $param_sala_disc,
                            ':per_id'     => $param_periodo,
                            ':disc_id'    => $param_disc,
                            ':ano_id'     => $param_ano,
                            ':turno_sala' => $param_turno
                        ]);
                        $dias_lista = $stmt_hp_turno->fetchAll(PDO::FETCH_ASSOC);
                    }

                    if (empty($dias_lista)) {
                        $stmt_hp_all = $pdo->prepare("
                            SELECT hp.id, hp.sala_id, :per_id AS periodo, :disc_id AS disciplina, hp.dia, hp.aula, :ano_id AS ano, hp.turno, hp.situacao
                            FROM horario_professor hp
                            WHERE hp.sala_id = :sdp_id
                            ORDER BY hp.dia ASC, CAST(hp.aula AS UNSIGNED) ASC, hp.aula ASC, hp.id ASC
                        ");
                        $stmt_hp_all->execute([
                            ':sdp_id'  => $param_sala_disc,
                            ':per_id'  => $param_periodo,
                            ':disc_id' => $param_disc,
                            ':ano_id'  => $param_ano
                        ]);
                        $dias_lista = $stmt_hp_all->fetchAll(PDO::FETCH_ASSOC);
                    }
                }

                $datasParaFeriado = array_map(static fn(array $r): string => (string) ($r['dia'] ?? ''), $dias_lista);
                $feriados_datas_map = ministradosOverMapaFeriadosPorDatas($pdo, $datasParaFeriado);

                $stmt_lanc = $pdo->prepare("
                    SELECT DISTINCT dia
                    FROM ministrados
                    WHERE sala = :sala AND professor = :prof AND periodo = :per AND disciplina = :disc AND dia IS NOT NULL
                ");
                $stmt_lanc->execute([
                    ':sala' => $param_sala_disc,
                    ':prof' => $param_prof_lanc,
                    ':per'  => $filtro_periodo,
                    ':disc' => $filtro_disciplina
                ]);
                foreach ($stmt_lanc->fetchAll(PDO::FETCH_COLUMN) as $data_banco) {
                    if (!empty($data_banco)) {
                        $dias_ja_lancados[] = date('Y-m-d', strtotime($data_banco));
                    }
                }

                $stmt_min_modal = $pdo->prepare("
                    SELECT id, dia, conteudo
                    FROM ministrados
                    WHERE sala = :sala AND professor = :prof AND periodo = :per AND disciplina = :disc
                    ORDER BY dia DESC, id DESC
                ");
                $stmt_min_modal->execute([
                    ':sala' => $param_sala_disc,
                    ':prof' => $param_prof_lanc,
                    ':per'  => $filtro_periodo,
                    ':disc' => $filtro_disciplina
                ]);
                $conteudos_ministrados_lista = $stmt_min_modal->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $filtro_sala_id = 0;
            }
        }
    } else {
        $filtro_sala_id = 0;
    }
}

$urlFormOver = "{$rota_pagina_atual}&filtro_professor={$filtro_professor}&filtro_ano={$filtro_ano}&filtro_celula={$filtro_celula}&filtro_serie={$filtro_serie}&filtro_periodo={$filtro_periodo}&filtro_disciplina={$filtro_disciplina}&filtro_sala_id={$filtro_sala_id}";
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
        <div class="card-note">Vínculo de horários e conteúdos por sala · Ano <?= (int) $filtro_ano ?></div>
      </div>
    </div>

    <div class="min-filtros-linhas">
      <!-- Linha 1: Professor, Ano e Célula -->
      <div class="min-filtro-linha min-filtro-linha-1">
        <?php if (!$logado_eh_professor): ?>
          <label class="min-select-campo">
            <i class="ti ti-user" aria-hidden="true"></i>
            <select name="filtro_professor" id="filtro_professor" aria-label="Professor" onchange="aplicarFiltro('professor')">
              <option value="0">-- Todos os Professores --</option>
              <?php foreach ($professores_lista as $profOp): ?>
                <option value="<?= (int) $profOp['id'] ?>" <?= ($filtro_professor == $profOp['id']) ? 'selected' : '' ?>><?= eMin(trim((string) $profOp['nome'])) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php endif; ?>

        <label class="min-select-campo">
          <i class="ti ti-calendar" aria-hidden="true"></i>
          <select name="filtro_ano" id="filtro_ano" aria-label="Ano" onchange="aplicarFiltro('ano')">
            <?php foreach ($anos_lista as $anoItem): ?>
              <option value="<?= (int) $anoItem ?>" <?= ((int) $anoItem === $filtro_ano) ? 'selected' : '' ?>><?= (int) $anoItem ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="min-select-campo">
          <i class="ti ti-layout-grid" aria-hidden="true"></i>
          <select name="filtro_celula" id="filtro_celula" aria-label="1. Célula" onchange="aplicarFiltro('celula')">
            <option value="0">-- Célula --</option>
            <?php foreach ($celulas_lista as $cel): ?>
              <option value="<?= (int) $cel['id'] ?>" <?= ($filtro_celula == $cel['id']) ? 'selected' : '' ?>><?= eMin($cel['descricao']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>

      <!-- Linha 2: Série, Período, Disciplina e Botão Limpar -->
      <div class="min-filtro-linha min-filtro-linha-2">
        <label class="min-select-campo">
          <i class="ti ti-school" aria-hidden="true"></i>
          <select name="filtro_serie" id="filtro_serie" aria-label="2. Série" onchange="aplicarFiltro('serie')">
            <option value="0">-- Série --</option>
            <?php foreach ($series_lista as $ser): ?>
              <option value="<?= (int) $ser['id'] ?>" <?= ($filtro_serie == $ser['id']) ? 'selected' : '' ?>><?= eMin($ser['descricao']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="min-select-campo">
          <i class="ti ti-calendar-event" aria-hidden="true"></i>
          <select name="filtro_periodo" id="filtro_periodo" aria-label="3. Período" onchange="aplicarFiltro('periodo')">
            <option value="0">-- Período --</option>
            <?php foreach ($periodos_lista as $per): ?>
              <option value="<?= (int) $per['id'] ?>" <?= ($filtro_periodo == $per['id']) ? 'selected' : '' ?>><?= eMin($per['sigla'] . ' - ' . $per['descricao']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="min-select-campo">
          <i class="ti ti-book-2" aria-hidden="true"></i>
          <select name="filtro_disciplina" id="filtro_disciplina" aria-label="4. Disciplina" onchange="aplicarFiltro('disciplina')">
            <option value="0">-- Disciplina --</option>
            <?php foreach ($disciplinas_lista as $disc): ?>
              <option value="<?= (int) $disc['id'] ?>" <?= ($filtro_disciplina == $disc['id']) ? 'selected' : '' ?>><?= eMin($disc['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <a href="<?= eMin($rota_pagina_atual) ?>" class="btn-ghost alunos-limpar">
          <i class="ti ti-eraser" aria-hidden="true"></i>Limpar
        </a>
      </div>

      <!-- Linha 3: Salas encontradas e Botão Ver Conteúdos Lançados -->
      <div class="min-filtro-linha min-filtro-linha-3 min-sala-bar">
        <span class="min-sala-label">
          <i class="ti ti-building" aria-hidden="true"></i>
          5. Sala Específica (Turno):
        </span>

        <label class="min-select-campo min-sala-select-wrap <?= (!$filtros_completos) ? 'is-disabled' : '' ?>">
          <i class="ti ti-door" aria-hidden="true"></i>
          <select name="select_sala_id" id="filtro_sala_id" aria-label="5. Sala Específica" <?= (!$filtros_completos) ? 'disabled' : '' ?> onchange="aplicarFiltroSala(this.value)">
            <option value="0">-- 5. Sala Específica --</option>
            <?php if ($filtros_completos): ?>
              <?php foreach ($salas_dropdown as $sd):
                $profSuffix = (!$logado_eh_professor && !empty($sd['prof_nome'])) ? ' — Prof.: ' . trim((string) $sd['prof_nome']) : '';
              ?>
                <option value="<?= (int) $sd['sala_disc_id'] ?>" <?= ($filtro_sala_id == $sd['sala_disc_id']) ? 'selected' : '' ?>>
                  Sala (GSTP): <?= eMin($sd['gstp']) ?> — Turno: [<?= eMin($sd['sala_turno']) ?>] — <?= eMin($sd['disc_nome']) ?> (<?= eMin($sd['per_sigla']) ?>)<?= eMin($profSuffix) ?>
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
              <span>Selecione Série, Período e Disciplina para habilitar a listagem.</span>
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
              $data_formatada_comparacao = (!empty($data_atual) && $data_atual !== '0000-00-00') ? date('Y-m-d', strtotime($data_atual)) : '';
              $turno_item = trim((string) ($hp['turno'] ?? '')) !== '' ? trim((string) $hp['turno']) : (string) ($detalhes_cabecalho_modal['turno'] ?? '');

              $descFeriado       = ($data_formatada_comparacao !== '' && isset($feriados_datas_map[$data_formatada_comparacao])) ? $feriados_datas_map[$data_formatada_comparacao] : '';
              $is_feriado_tabela = ($descFeriado !== '');
              $ja_tem_lancamento  = (!empty($data_formatada_comparacao) && in_array($data_formatada_comparacao, $dias_ja_lancados, true));
              $is_feriado_recesso = ($is_feriado_tabela || stripos($hp['situacao'] ?? '', 'feriado') !== false || stripos($hp['situacao'] ?? '', 'recesso') !== false);
              $bloqueado          = ($ja_tem_lancamento || $is_feriado_recesso);

              $cardClasses = 'card-data ' . ($bloqueado ? 'ja-lancado' : 'drop-zone') . ($is_feriado_tabela ? ' is-feriado' : '');
            ?>
              <div class="<?= $cardClasses ?>"
                   data-horario-id="<?= (int) $hp['id'] ?>"
                   data-bloqueado="<?= $bloqueado ? '1' : '0' ?>"
                   data-feriado="<?= $is_feriado_tabela ? '1' : '0' ?>"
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
                    <?php if ($turno_item !== ''): ?>
                      <span class="min-turno-txt">(Turno: <?= eMin($turno_item) ?>)</span>
                    <?php endif; ?>
                  </div>
                  <div>
                    <?php if ($is_feriado_tabela): ?>
                      <span class="min-status-feriado">[Feriado: <?= eMin($descFeriado) ?>]</span>
                    <?php elseif ($ja_tem_lancamento): ?>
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
              <span>Selecione Série, Período e Disciplina para listar os conteúdos previstos.</span>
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
        $dt_fim_fmt    = !empty($detalhes_cabecalho_modal['dtafim']) ? date('d/m/Y', strtotime($detalhes_cabecalho_modal['dtafim'])) : '--/--/----';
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
          <?php if (!$logado_eh_professor && !empty($detalhes_cabecalho_modal['professor_nome'])): ?>
            <div class="min-modal-info-item">
              <i class="ti ti-user" aria-hidden="true"></i>
              <span><strong>Professor:</strong> <?= eMin($detalhes_cabecalho_modal['professor_nome']) ?></span>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if (empty($conteudos_ministrados_lista)): ?>
        <div class="alunos-vazio">Nenhum conteúdo lançado para esta sala, disciplina e período até o momento.</div>
      <?php else:
        $total_aulas       = count($conteudos_ministrados_lista);
        $total_minutos     = $total_aulas * 50;
        $total_horas       = (int) floor($total_minutos / 60);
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