<?php
/**
 * PRISMA - Gerenciamento de Conteúdos Ministrados (Atribuição de Aulas)
 * Caminho: /prisma/paginas/diario/ministrados.php (blank.php?pagina=diario/ministrados)
 * Estilos: /prisma/estilos/ministrados.css
 * Scripts: /prisma/scripts/ministrados.js
 * Tabelas: dias (id, sala, periodo, disciplina, dia, aula, ano), horario_professor (id, sala_id, aula, turno, dia, situacao), sala_disc_prof, ministrados, previstos, feriados (id, dia, mes, ano, descricao, tipo)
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

if (!function_exists('assetMinistrados')) {
    function assetMinistrados(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('ministradosMapaFeriadosPorDatas')) {
    /**
     * Consulta a tabela `feriados` (dia, mes, ano, descricao) e devolve
     * ['Y-m-d' => 'Descrição do feriado'] para as datas informadas.
     */
    function ministradosMapaFeriadosPorDatas(PDO $pdo, array $datasIso): array {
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
            error_log('ministrados: falha ao consultar tabela feriados - ' . $erro->getMessage());
            return [];
        }
    }
}

if (!function_exists('ministradosDataEhFeriado')) {
    /** Verifica diretamente na tabela `feriados` se uma data (Y-m-d) é feriado. */
    function ministradosDataEhFeriado(PDO $pdo, string $dataIso): ?string {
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
            error_log('ministrados: falha ao verificar feriado da data - ' . $erro->getMessage());
            return null;
        }
    }
}

if (!function_exists('ministradosIdUsuarioLogado')) {
    function ministradosIdUsuarioLogado(): int {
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

if (!function_exists('ministradosUsuarioEhProfessor')) {
    function ministradosUsuarioEhProfessor(PDO $pdo, int $usuarioId): bool {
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
            error_log('ministrados: falha ao verificar cargo do usuário - ' . $erro->getMessage());
            return false;
        }
    }
}

if (!function_exists('ministradosListarProfessores')) {
    function ministradosListarProfessores(PDO $pdo): array {
        try {
            return $pdo->query(
                "SELECT u.id, u.nome
                   FROM usuarios u
             INNER JOIN funcoes f ON f.id = u.cargo
                  WHERE LOWER(f.cargo) LIKE '%professor%'
                  ORDER BY u.nome ASC, u.id ASC"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $erro) {
            error_log('ministrados: falha ao listar professores - ' . $erro->getMessage());
            return [];
        }
    }
}

$usuario_logado_id   = ministradosIdUsuarioLogado();
$professor_logado_id = $usuario_logado_id;
$ano_padrao          = (int) date('Y');

$logado_eh_professor = ministradosUsuarioEhProfessor($pdo, $usuario_logado_id);
$professores_lista   = $logado_eh_professor ? [] : ministradosListarProfessores($pdo);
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

/* ==========================================================================
   PROCESSAMENTO DE EXCLUSÃO E SALVAMENTO DO VÍNCULO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['acao_excluir_ministrado']) || isset($_POST['acao_salvar_vinculo']))) {
    $reabrir_modal = false;

    try {
        if ($usuario_logado_id <= 0) {
            throw new RuntimeException('Sessão do usuário não identificada.');
        }

        if (isset($_POST['acao_excluir_ministrado'])) {
            $ministrado_excluir_id = (int) ($_POST['ministrado_id'] ?? 0);
            $sala_post = (int) ($_POST['filtro_sala_id'] ?? $filtro_sala_id);
            if ($sala_post > 0) {
                $filtro_sala_id = $sala_post;
            }

            if ($ministrado_excluir_id <= 0) {
                throw new RuntimeException('Registro inválido para exclusão.');
            }

            if ($professor_alvo_id > 0) {
                $stmtVal = $pdo->prepare("SELECT id FROM ministrados WHERE id = :id AND professor = :prof LIMIT 1");
                $stmtVal->execute([
                    ':id'   => $ministrado_excluir_id,
                    ':prof' => $professor_alvo_id
                ]);
            } else {
                $stmtVal = $pdo->prepare("SELECT id FROM ministrados WHERE id = :id LIMIT 1");
                $stmtVal->execute([':id' => $ministrado_excluir_id]);
            }

            if (!$stmtVal->fetch()) {
                throw new RuntimeException('Registro não encontrado ou você não possui permissão para excluí-lo.');
            }

            if ($professor_alvo_id > 0) {
                $stmtDel = $pdo->prepare("DELETE FROM ministrados WHERE id = :id AND professor = :prof");
                $stmtDel->execute([
                    ':id'   => $ministrado_excluir_id,
                    ':prof' => $professor_alvo_id
                ]);
            } else {
                $stmtDel = $pdo->prepare("DELETE FROM ministrados WHERE id = :id");
                $stmtDel->execute([':id' => $ministrado_excluir_id]);
            }

            $reabrir_modal = true;
            $_SESSION['flash_ministrados'] = [
                'tipo'          => 'excluido',
                'titulo'        => 'Excluído!',
                'texto'         => 'Conteúdo ministrado excluído com sucesso!',
                'reabrir_modal' => true
            ];
        } elseif (isset($_POST['acao_salvar_vinculo'])) {
            $sala_selecionada     = (int) ($_POST['filtro_sala_id'] ?? $filtro_sala_id);
            $dias_enviados_ids    = array_map('intval', (array) ($_POST['dias_todos_ids'] ?? []));
            $dias_marcados        = array_map('intval', (array) ($_POST['dias_checkbox'] ?? []));
            $associacoes_conteudo = (array) ($_POST['conteudo_qtd'] ?? []);

            if ($sala_selecionada > 0) {
                $filtro_sala_id = $sala_selecionada;
            }

            $dias_escolhidos = [];
            foreach ($dias_enviados_ids as $id_dia) {
                if (in_array($id_dia, $dias_marcados, true) && !in_array($id_dia, $dias_escolhidos, true)) {
                    $dias_escolhidos[] = $id_dia;
                }
            }

            $numeros_informados = [];
            foreach ($associacoes_conteudo as $previsto_id => $qtd) {
                $num = (int) $qtd;
                if ($num > 0) {
                    $numeros_informados[(int) $previsto_id] = $num;
                }
            }

            if ($sala_selecionada <= 0) {
                throw new RuntimeException('Selecione a sala antes de salvar.');
            }
            if (empty($dias_escolhidos)) {
                throw new RuntimeException('Marque ao menos uma data na lista da esquerda.');
            }
            if (empty($numeros_informados)) {
                throw new RuntimeException('Informe um número maior que 0 em ao menos um conteúdo.');
            }

            if ($professor_alvo_id > 0) {
                $stmt_dados_post = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano, sdp.sala AS sala_fk
                    FROM sala_disc_prof sdp
                    WHERE sdp.id = :sdp_id AND sdp.professor = :prof
                    LIMIT 1
                ");
                $stmt_dados_post->execute([
                    ':sdp_id' => $sala_selecionada,
                    ':prof'   => $professor_alvo_id
                ]);
            } else {
                $stmt_dados_post = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano, sdp.sala AS sala_fk
                    FROM sala_disc_prof sdp
                    WHERE sdp.id = :sdp_id
                    LIMIT 1
                ");
                $stmt_dados_post->execute([':sdp_id' => $sala_selecionada]);
            }
            $res_dados_post = $stmt_dados_post->fetch(PDO::FETCH_ASSOC);

            if (!$res_dados_post) {
                throw new RuntimeException('Vínculo da sala selecionada não encontrado.');
            }

            $post_professor  = (int) $res_dados_post['professor'];
            $post_disciplina = (int) $res_dados_post['disciplina'];
            $post_periodo    = (int) $res_dados_post['periodo'];
            $post_sala_real  = (int) $res_dados_post['sala_fk'];
            $post_sala_fk    = $sala_selecionada;

            if ($professor_alvo_id > 0) {
                $stmt_cp = $pdo->prepare("SELECT Conteudo FROM previstos WHERE id = :id AND Professor = :prof LIMIT 1");
            } else {
                $stmt_cp = $pdo->prepare("SELECT Conteudo FROM previstos WHERE id = :id LIMIT 1");
            }

            $grupos_por_numero = [];
            foreach ($numeros_informados as $previsto_id => $num) {
                if ($professor_alvo_id > 0) {
                    $stmt_cp->execute([
                        ':id'   => $previsto_id,
                        ':prof' => $professor_alvo_id
                    ]);
                } else {
                    $stmt_cp->execute([':id' => $previsto_id]);
                }
                $prev_data = $stmt_cp->fetch(PDO::FETCH_ASSOC);
                if ($prev_data) {
                    $grupos_por_numero[$num][] = $prev_data['Conteudo'];
                }
            }
            ksort($grupos_por_numero, SORT_NUMERIC);
            $blocos_para_gravar = [];
            foreach ($grupos_por_numero as $textos_array) {
                $blocos_para_gravar[] = implode(' / ', $textos_array);
            }

            if (count($blocos_para_gravar) !== count($dias_escolhidos)) {
                throw new RuntimeException(
                    'Você marcou ' . count($dias_escolhidos) . ' data(s), mas informou ' . count($blocos_para_gravar) .
                    ' número(s) distinto(s) de conteúdo. Os dois valores precisam ser iguais.'
                );
            }

            $stmt_dia_tab = $pdo->prepare("SELECT id, dia, aula FROM dias WHERE id = :id AND sala = :sala_id LIMIT 1");
            $stmt_hp_tab  = $pdo->prepare("SELECT id, dia, aula, situacao FROM horario_professor WHERE id = :id AND sala_id = :sdp_id LIMIT 1");
            $stmt_chk     = $pdo->prepare("SELECT COUNT(*) FROM ministrados WHERE sala = :sala AND dia = :dia AND professor = :prof AND disciplina = :disc AND periodo = :per");

            $dias_validados = [];
            foreach ($dias_escolhidos as $dia_id) {
                $stmt_dia_tab->execute([
                    ':id'      => $dia_id,
                    ':sala_id' => $post_sala_real
                ]);
                $hp_data = $stmt_dia_tab->fetch(PDO::FETCH_ASSOC);

                if (!$hp_data) {
                    $stmt_hp_tab->execute([
                        ':id'     => $dia_id,
                        ':sdp_id' => $post_sala_fk
                    ]);
                    $hp_data = $stmt_hp_tab->fetch(PDO::FETCH_ASSOC);
                }

                if (!$hp_data) {
                    throw new RuntimeException('Uma das datas marcadas não pertence à sala selecionada.');
                }

                $sit           = (string) ($hp_data['situacao'] ?? '');
                $data_original = (string) ($hp_data['dia'] ?? '');
                $data_fmt      = ($data_original !== '' && $data_original !== '0000-00-00') ? date('d/m', strtotime($data_original)) : '--/--';
                $data_iso      = ($data_original !== '' && $data_original !== '0000-00-00') ? date('Y-m-d', strtotime($data_original)) : '';

                $descFeriadoTab = $data_iso !== '' ? ministradosDataEhFeriado($pdo, $data_iso) : null;
                if ($descFeriadoTab !== null) {
                    throw new RuntimeException("A data {$data_fmt} é feriado ({$descFeriadoTab}) e não pode ser utilizada.");
                }

                if (stripos($sit, 'feriado') !== false || stripos($sit, 'recesso') !== false) {
                    throw new RuntimeException("A data {$data_fmt} é feriado/recesso e não pode receber conteúdo.");
                }
                if ($data_original !== '') {
                    $stmt_chk->execute([                        ':sala' => $post_sala_fk,                        ':dia'  => $data_original,                        ':prof' => $post_professor,                        ':disc' => $post_disciplina,                        ':per'  => $post_periodo                    ]);
                    if ((int) $stmt_chk->fetchColumn() > 0) {
                        throw new RuntimeException("A data {$data_fmt} já possui conteúdo lançado.");
                    }
                }
                $dias_validados[] = [                    'dia'  => $data_original,                    'aula' => (string) ($hp_data['aula'] ?? ''),
                    'fmt'  => $data_fmt
                ];
            }

            $pdo->beginTransaction();
            $stmt_ins = $pdo->prepare(
                "INSERT INTO ministrados (conteudo, professor, sala, periodo, disciplina, dia)
                 VALUES (:conteudo, :professor, :sala, :periodo, :disciplina, :dia)"
            );

            $total_inseridos = 0;
            foreach ($dias_validados as $i => $d) {
                $texto_final = "{$d['fmt']} | Aula: {$d['aula']} | " . $blocos_para_gravar[$i];
                $stmt_ins->execute([                    ':conteudo'   => $texto_final,                    ':professor'  => $post_professor,                    ':sala'       => $post_sala_fk,                    ':periodo'    => $post_periodo,                    ':disciplina' => $post_disciplina,                    ':dia'        => $d['dia'] !== '' ? $d['dia'] : null
                ]);
                $total_inseridos++;
            }
            $pdo->commit();

            $_SESSION['flash_ministrados'] = [                'tipo'   => 'toast',                'titulo' => 'Atribuição salva',                'texto'  => "{$total_inseridos} registro(s) gravado(s) com sucesso!"            ];
        }
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash_ministrados'] = [            'tipo'          => 'erro',            'titulo'        => 'Erro!',            'texto'         => $erro->getMessage(),            'reabrir_modal' => $reabrir_modal        ];
    }

    $queryRedirect = ['pagina' => 'diario/ministrados'];
    if (!$logado_eh_professor && $filtro_professor > 0) $queryRedirect['filtro_professor'] = $filtro_professor;
    if ($filtro_ano > 0)        $queryRedirect['filtro_ano']        = $filtro_ano;
    if ($filtro_celula > 0)     $queryRedirect['filtro_celula']     = $filtro_celula;
    if ($filtro_serie > 0)      $queryRedirect['filtro_serie']      = $filtro_serie;
    if ($filtro_periodo > 0)    $queryRedirect['filtro_periodo']    = $filtro_periodo;
    if ($filtro_disciplina > 0) $queryRedirect['filtro_disciplina'] = $filtro_disciplina;
    if ($filtro_sala_id > 0)    $queryRedirect['filtro_sala_id']    = $filtro_sala_id;
    $urlDestino = 'blank.php?' . http_build_query($queryRedirect);

    if (!headers_sent()) {
        header('Location: ' . $urlDestino);
        exit;
    }

    echo '<script>window.location.replace(' . json_encode($urlDestino, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ');</script>';
    return;
}

/* ==========================================================================
   CONSULTA EM CASCATA DOS FILTROS E DADOS DOS PAINÉIS
   ========================================================================== */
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
    }

    if ($filtro_serie > 0 && $filtro_periodo > 0 && $filtro_disciplina > 0) {
        $filtros_completos = true;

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
                $param_ano       = (int) ($dados_vinculo['sdp_ano'] ?? $dados_vinculo['periodo_ano'] ?? ($filtro_ano > 0 ? $filtro_ano : $ano_padrao));
                $param_turno     = trim((string) ($dados_vinculo['turno'] ?? ''));
                $param_dta_ini   = trim((string) ($dados_vinculo['dtainicio'] ?? ''));
                $param_dta_fim   = trim((string) ($dados_vinculo['dtafim'] ?? ''));
                $param_sala_disc = $filtro_sala_id;
                $param_prof_lanc = $professor_alvo_id > 0 ? $professor_alvo_id : (int) ($dados_vinculo['professor'] ?? 0);

                /* 1) Tabela `dias`: sala + periodo + disciplina + ano */
                $stmt_d1 = $pdo->prepare("
                    SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' AS turno, '' AS situacao
                    FROM dias d
                    WHERE d.sala = :sala_id
                      AND d.periodo = :per_id
                      AND d.disciplina = :disc_id
                      AND d.ano = :ano_id
                    ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
                ");
                $stmt_d1->execute([
                    ':sala_id' => $param_sala_fk,
                    ':per_id'  => $param_periodo,
                    ':disc_id' => $param_disc,
                    ':ano_id'  => $param_ano
                ]);
                $dias_lista = $stmt_d1->fetchAll(PDO::FETCH_ASSOC);

                /* 2) Tabela `dias`: sala + periodo + ano */
                if (empty($dias_lista)) {
                    $stmt_d2 = $pdo->prepare("
                        SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' AS turno, '' AS situacao
                        FROM dias d
                        WHERE d.sala = :sala_id
                          AND d.periodo = :per_id
                          AND d.ano = :ano_id
                        ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
                    ");
                    $stmt_d2->execute([
                        ':sala_id' => $param_sala_fk,
                        ':per_id'  => $param_periodo,
                        ':ano_id'  => $param_ano
                    ]);
                    $dias_lista = $stmt_d2->fetchAll(PDO::FETCH_ASSOC);
                }

                /* 3) Tabela `dias`: sala + periodo (qualquer ano) */
                if (empty($dias_lista)) {
                    $stmt_d3 = $pdo->prepare("
                        SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' AS turno, '' AS situacao
                        FROM dias d
                        WHERE d.sala = :sala_id
                          AND d.periodo = :per_id
                        ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
                    ");
                    $stmt_d3->execute([
                        ':sala_id' => $param_sala_fk,
                        ':per_id'  => $param_periodo
                    ]);
                    $dias_lista = $stmt_d3->fetchAll(PDO::FETCH_ASSOC);
                }

                /* 4) Tabela `dias`: sala + ano */
                if (empty($dias_lista)) {
                    $stmt_d4 = $pdo->prepare("
                        SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' AS turno, '' AS situacao
                        FROM dias d
                        WHERE d.sala = :sala_id
                          AND d.ano = :ano_id
                        ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
                    ");
                    $stmt_d4->execute([
                        ':sala_id' => $param_sala_fk,
                        ':ano_id'  => $param_ano
                    ]);
                    $dias_lista = $stmt_d4->fetchAll(PDO::FETCH_ASSOC);
                }

                /* 5) Tabela `dias`: apenas pela sala */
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

                /* 6) Tabela `horario_professor` (sala_id -> sala_disc_prof.id): filtra pelo período quando houver datas válidas */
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
                $feriados_datas_map = ministradosMapaFeriadosPorDatas($pdo, $datasParaFeriado);

                $stmt_lanc = $pdo->prepare("
                    SELECT DISTINCT dia
                    FROM ministrados
                    WHERE sala = :sala
                      AND professor = :prof
                      AND disciplina = :disc
                      AND periodo = :per
                      AND dia IS NOT NULL
                ");
                $stmt_lanc->execute([
                    ':sala' => $param_sala_disc,
                    ':prof' => $param_prof_lanc,
                    ':disc' => $filtro_disciplina,
                    ':per'  => $filtro_periodo
                ]);
                $dias_ja_lancados_brutos = $stmt_lanc->fetchAll(PDO::FETCH_COLUMN);
                $dias_ja_lancados = [];
                foreach ($dias_ja_lancados_brutos as $data_banco) {
                    if (!empty($data_banco)) {
                        $dias_ja_lancados[] = date('Y-m-d', strtotime($data_banco));
                    }
                }

                $stmt_min_modal = $pdo->prepare("
                    SELECT id, dia, conteudo
                    FROM ministrados
                    WHERE professor = :prof
                      AND sala = :sala
                      AND disciplina = :disc
                      AND periodo = :per
                    ORDER BY dia DESC, id DESC
                ");
                $stmt_min_modal->execute([
                    ':prof' => $param_prof_lanc,
                    ':sala' => $param_sala_disc,
                    ':disc' => $filtro_disciplina,
                    ':per'  => $filtro_periodo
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

$paramsForm = ['pagina' => 'diario/ministrados'];
if (!$logado_eh_professor && $filtro_professor > 0) $paramsForm['filtro_professor'] = $filtro_professor;
if ($filtro_ano > 0)        $paramsForm['filtro_ano']        = $filtro_ano;
if ($filtro_celula > 0)     $paramsForm['filtro_celula']     = $filtro_celula;
if ($filtro_serie > 0)      $paramsForm['filtro_serie']      = $filtro_serie;
if ($filtro_periodo > 0)    $paramsForm['filtro_periodo']    = $filtro_periodo;
if ($filtro_disciplina > 0) $paramsForm['filtro_disciplina'] = $filtro_disciplina;
if ($filtro_sala_id > 0)    $paramsForm['filtro_sala_id']    = $filtro_sala_id;
$actionFormAtribuicao = 'blank.php?' . http_build_query($paramsForm);

$renderizarPaineisMinistrados = function () use (
    $actionFormAtribuicao,
    $filtro_sala_id,
    $filtros_completos,
    $dias_lista,
    $dias_ja_lancados,
    $feriados_datas_map,
    $previstos_lista,
    $detalhes_cabecalho_modal
): void {
    $turnoSala = (string) ($detalhes_cabecalho_modal['turno'] ?? '');
?>
  <form id="formAtribuicao" method="post" action="<?= e($actionFormAtribuicao) ?>" novalidate>
    <input type="hidden" name="acao_salvar_vinculo" value="1">
    <input type="hidden" name="filtro_sala_id" value="<?= (int) $filtro_sala_id ?>">

    <div class="min-paineis-grid">
      <article class="min-painel-box">
        <div class="min-painel-topo">
          <h3 class="min-painel-titulo">
            <i class="ti ti-calendar-time" aria-hidden="true"></i>
            Dias / Horários da Sala
          </h3>
          <span class="min-painel-badge"><?= count($dias_lista) ?> horários</span>
        </div>

        <div class="min-painel-corpo">
          <?php if (!$filtros_completos): ?>
            <div class="min-estado-vazio">
              <i class="ti ti-info-circle" aria-hidden="true"></i>
              <span>Selecione Série, Período e Disciplina para habilitar os horários e conteúdos previstos.</span>
            </div>
          <?php elseif ($filtro_sala_id <= 0): ?>
            <div class="min-estado-vazio">
              <i class="ti ti-arrow-up" aria-hidden="true"></i>
              <span>Selecione uma sala acima para exibir os dias de aula correspondentes.</span>
            </div>
          <?php elseif (empty($dias_lista)): ?>
            <div class="min-estado-vazio">
              <i class="ti ti-calendar-off" aria-hidden="true"></i>
              <span>Nenhum registro de horário encontrado para esta sala e período.</span>
            </div>
          <?php else: ?>
            <div class="min-marcar-todos">
              <input type="checkbox" id="selecionar_todos_dias">
              <label for="selecionar_todos_dias">Marcar/Desmarcar Disponíveis</label>
            </div>

            <?php foreach ($dias_lista as $hp):
                $hpId = (int) $hp['id'];
                $data_atual = (string) ($hp['dia'] ?? '');
                $data_comparacao = ($data_atual !== '' && $data_atual !== '0000-00-00') ? date('Y-m-d', strtotime($data_atual)) : '';
                $situacaoLinha = (string) ($hp['situacao'] ?? '');
                $turnoLinha = trim((string) ($hp['turno'] ?? '')) !== '' ? trim((string) ($hp['turno']) ) : $turnoSala;

                $descFeriado       = ($data_comparacao !== '' && isset($feriados_datas_map[$data_comparacao])) ? $feriados_datas_map[$data_comparacao] : '';
                $is_feriado_tabela = ($descFeriado !== '');
                $ja_tem_lancamento  = ($data_comparacao !== '' && in_array($data_comparacao, $dias_ja_lancados, true));
                $is_feriado_recesso = ($is_feriado_tabela || stripos($situacaoLinha, 'feriado') !== false || stripos($situacaoLinha, 'recesso') !== false);
                $bloqueado          = ($ja_tem_lancamento || $is_feriado_recesso);
                $itemClasses        = 'min-item-checklist'
                    . ($is_feriado_tabela ? ' is-feriado' : '')
                    . ($ja_tem_lancamento ? ' ja-lancado' : '')
                    . ($bloqueado ? ' is-bloqueado' : '');
            ?>
              <input type="hidden" name="dias_todos_ids[]" value="<?= $hpId ?>">

              <div class="<?= $itemClasses ?>">
                <input type="checkbox" name="dias_checkbox[]" value="<?= $hpId ?>" class="chk-dia" id="hp_<?= $hpId ?>" <?= $bloqueado ? 'disabled' : '' ?>>
                <label for="hp_<?= $hpId ?>" style="cursor: <?= $bloqueado ? 'not-allowed' : 'pointer' ?>;">
                  <strong><?= $data_comparacao !== '' ? date('d/m/Y', strtotime($data_comparacao)) : '--/--/----' ?></strong>
                  <span class="min-aula-pill">Aula: <?= e($hp['aula']) ?></span>
                  <?php if ($turnoLinha !== ''): ?>
                    <span class="min-turno-txt">(Turno: <?= e($turnoLinha) ?>)</span>
                  <?php endif; ?>

                  <?php if ($is_feriado_tabela): ?>
                    <span class="min-status-feriado">[Feriado: <?= e($descFeriado) ?>]</span>
                  <?php elseif ($ja_tem_lancamento): ?>
                    <span class="min-status-aviso">[Já lançado]</span>
                  <?php elseif ($is_feriado_recesso): ?>
                    <span class="min-status-aviso">[<?= e($situacaoLinha) ?>]</span>
                  <?php elseif ($situacaoLinha !== ''): ?>
                    <span class="min-status-muted">[<?= e($situacaoLinha) ?>]</span>
                  <?php endif; ?>
                </label>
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

        <div class="min-painel-corpo">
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
            <div class="min-instrucao-topo">
              Informe o número/ordem ao lado de cada conteúdo desejado (insira <strong>0</strong> para ignorar):
            </div>

            <?php foreach ($previstos_lista as $pr):
                $prId = (int) $pr['id'];
            ?>
              <div class="min-item-conteudo">
                <div class="min-item-conteudo-texto">
                  <?= nl2br(e($pr['Conteudo'])) ?>
                </div>
                <div>
                  <input type="number" name="conteudo_qtd[<?= $prId ?>]" class="min-input-qtd" value="0" min="0" placeholder="0" aria-label="Ordem do conteúdo #<?= $prId ?>">
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </article>
    </div>

    <div class="min-rodape-acoes">
      <?php if ($filtros_completos && $filtro_sala_id > 0 && !empty($dias_lista) && !empty($previstos_lista)): ?>
        <button type="submit" class="btn-primary" id="btnSalvarAtribuicao">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Salvar Atribuição nos Ministrados
        </button>
      <?php else: ?>
        <button type="button" class="btn-primary is-desabilitado" id="btnSalvarAtribuicao" data-acao="aviso-incompleto" aria-disabled="true">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Salvar Atribuição nos Ministrados
        </button>
      <?php endif; ?>
    </div>
  </form>
<?php };

$renderizarCorpoModalMinistrados = function () use (
    $detalhes_cabecalho_modal,
    $conteudos_ministrados_lista,
    $logado_eh_professor
): void { ?>
  <?php if (!empty($detalhes_cabecalho_modal)):
      $dt_inicio_fmt = !empty($detalhes_cabecalho_modal['dtainicio']) ? date('d/m/Y', strtotime($detalhes_cabecalho_modal['dtainicio'])) : '--/--/----';
      $dt_fim_fmt    = !empty($detalhes_cabecalho_modal['dtafim']) ? date('d/m/Y', strtotime($detalhes_cabecalho_modal['dtafim'])) : '--/--/----';
  ?>
    <div class="min-modal-info-box">
      <div class="min-modal-info-item">
        <i class="ti ti-building" aria-hidden="true"></i>
        <span><strong>Sala (GSTP):</strong> <?= e($detalhes_cabecalho_modal['gstp']) ?></span>
      </div>
      <div class="min-modal-info-item">
        <i class="ti ti-book-2" aria-hidden="true"></i>
        <span><strong>Disciplina:</strong> <?= e($detalhes_cabecalho_modal['disciplina_nome']) ?></span>
      </div>
      <div class="min-modal-info-item">
        <i class="ti ti-clock" aria-hidden="true"></i>
        <span><strong>Turno:</strong> <?= e($detalhes_cabecalho_modal['turno']) ?></span>
      </div>
      <div class="min-modal-info-item">
        <i class="ti ti-calendar-check" aria-hidden="true"></i>
        <span><strong>Período:</strong> <?= e($detalhes_cabecalho_modal['periodo_descricao']) ?> (<?= $dt_inicio_fmt ?> até <?= $dt_fim_fmt ?>)</span>
      </div>
      <?php if (!$logado_eh_professor && !empty($detalhes_cabecalho_modal['professor_nome'])): ?>
        <div class="min-modal-info-item">
          <i class="ti ti-user" aria-hidden="true"></i>
          <span><strong>Professor:</strong> <?= e($detalhes_cabecalho_modal['professor_nome']) ?></span>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if (empty($conteudos_ministrados_lista)): ?>
    <div class="alunos-vazio">
      Nenhum conteúdo lançado para esta sala, disciplina e período até o momento.
    </div>
  <?php else:
      $total_aulas       = count($conteudos_ministrados_lista);
      $total_minutos     = $total_aulas * 50;
      $total_horas       = (int) floor($total_minutos / 60);
      $minutos_restantes = $total_minutos % 60;
  ?>
    <div class="min-modal-resumo-horas">
      <span>
        <i class="ti ti-clock-hour-4" aria-hidden="true"></i>
        Total de Aulas Ministradas: <strong><?= $total_aulas ?></strong> (<?= $total_minutos ?> minutos)
      </span>
      <span class="min-horas-badge">
        <?= $total_horas ?> horas e <?= $minutos_restantes ?> minutos
      </span>
    </div>

    <ul class="min-lista-lancados">
      <?php foreach ($conteudos_ministrados_lista as $cm):
          $data_ministrada = !empty($cm['dia']) ? date('d/m/Y', strtotime($cm['dia'])) : '--/--/----';
          $id_ministrado   = (int) $cm['id'];
      ?>
        <li class="min-lancado-item">
          <span class="min-lancado-data"><?= $data_ministrada ?></span>
          <div class="min-lancado-texto">
            <?= nl2br(e($cm['conteudo'])) ?>
          </div>
          <button type="button"
                  class="min-btn-excluir-item"
                  data-acao="excluir-ministrado"
                  data-id="<?= $id_ministrado ?>"
                  data-data="<?= e($data_ministrada) ?>"
                  title="Excluir este conteúdo ministrado"
                  aria-label="Excluir conteúdo do dia <?= e($data_ministrada) ?>">
            <i class="ti ti-trash" aria-hidden="true"></i>
          </button>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif;
};

/* Resposta AJAX: painéis, modal e opções atualizadas da cascata em JSON */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }

    ob_start();
    $renderizarPaineisMinistrados();
    $htmlPaineis = (string) ob_get_clean();

    ob_start();
    $renderizarCorpoModalMinistrados();
    $htmlModal = (string) ob_get_clean();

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
        'html'       => $htmlPaineis,
        'html_modal' => $htmlModal,
        'opcoes'     => $opcoesCascata,
        'filtros'    => [
            'filtro_professor'  => $logado_eh_professor ? 0 : $filtro_professor,
            'filtro_ano'        => $filtro_ano,
            'filtro_celula'     => $filtro_celula,
            'filtro_serie'      => $filtro_serie,
            'filtro_periodo'    => $filtro_periodo,
            'filtro_disciplina' => $filtro_disciplina,
            'filtro_sala_id'    => $filtro_sala_id,
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$flash = $_SESSION['flash_ministrados'] ?? null;
unset($_SESSION['flash_ministrados']);
?>

<link rel="stylesheet" href="<?= e(assetMinistrados('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetMinistrados('estilos/ministrados.css')) ?>">

<?php if ($flash): ?>
<div id="flashMinistradoData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"
     data-reabrir-modal="<?= !empty($flash['reabrir_modal']) ? '1' : '0' ?>"></div>
<?php endif; ?>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">ministrados</span>
</nav>

<section class="card alunos-card">
  <div class="min-toolbar<?= $logado_eh_professor ? '' : ' min-toolbar-com-prof' ?>">
    <div class="min-toolbar-titulo">
      <div class="card-title">Atribuição de Aulas</div>
      <div class="card-note" id="subtituloAnoMinistrado">Vínculo de horários e conteúdos por sala · Ano <?= (int) $filtro_ano ?></div>
    </div>

    <div class="min-toolbar-controles">
      <form method="get" action="blank.php" class="min-busca-form" id="formFiltroMinistrados">
        <input type="hidden" name="pagina" value="diario/ministrados">

        <div class="min-filtros-linha min-filtros-linha-superior">
          <?php if (!$logado_eh_professor): ?>
          <label class="min-select-campo min-select-prof">
            <i class="ti ti-user" aria-hidden="true"></i>
            <select name="filtro_professor" id="selectProfessorMinistrado" aria-label="Filtrar por professor">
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

          <label class="min-select-campo min-select-ano">
            <i class="ti ti-calendar" aria-hidden="true"></i>
            <select name="filtro_ano" id="selectAnoMinistrado" data-ano-padrao="<?= $ano_padrao ?>" aria-label="Filtrar por ano">
              <?php foreach ($anos_lista as $anoItem):
                  $anoInt = (int) $anoItem;
              ?>
                <option value="<?= $anoInt ?>" <?= $anoInt === $filtro_ano ? 'selected' : '' ?>>
                  <?= $anoInt ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="min-select-campo min-select-celula">
            <i class="ti ti-layout-grid" aria-hidden="true"></i>
            <select name="filtro_celula" id="selectCelulaMinistrado" aria-label="Filtrar por célula">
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

        <div class="min-filtros-linha min-filtros-linha-inferior">
          <label class="min-select-campo">
            <i class="ti ti-school" aria-hidden="true"></i>
            <select name="filtro_serie" id="selectSerieMinistrado" aria-label="Filtrar por série">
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

          <label class="min-select-campo">
            <i class="ti ti-calendar-event" aria-hidden="true"></i>
            <select name="filtro_periodo" id="selectPeriodoMinistrado" aria-label="Filtrar por período">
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

          <label class="min-select-campo">
            <i class="ti ti-book-2" aria-hidden="true"></i>
            <select name="filtro_disciplina" id="selectDisciplinaMinistrado" aria-label="Filtrar por disciplina">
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
            <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/ministrados">Limpar</a>
          <?php endif; ?>

          <button type="button"
                  class="btn-primary <?= $filtro_sala_id <= 0 ? 'is-desabilitado' : '' ?>"
                  id="btnVerConteudosLancados"
                  aria-disabled="<?= $filtro_sala_id <= 0 ? 'true' : 'false' ?>">
            <i class="ti ti-list-details" aria-hidden="true"></i>Ver Conteúdos Lançados
          </button>
        </div>
      </form>
    </div>
  </div>

  <div class="min-sala-bar">
    <span class="min-sala-label">
      <i class="ti ti-building" aria-hidden="true"></i>
      Sala Específica (Turno):
    </span>

    <label class="min-select-campo min-sala-select-wrap <?= !$filtros_completos ? 'is-disabled' : '' ?>">
      <i class="ti ti-door" aria-hidden="true"></i>
      <select name="filtro_sala_id" id="selectSalaMinistrado" <?= !$filtros_completos ? 'disabled' : '' ?> aria-label="Selecione a sala específica">
        <?php if (!$filtros_completos): ?>
          <option value="">-- Selecione Série, Período e Disciplina para carregar as salas --</option>
        <?php else: ?>
          <option value="">-- Escolha uma Sala para carregar os horários --</option>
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

  <div id="areaResultadosMinistrados">
    <?php $renderizarPaineisMinistrados(); ?>
  </div>
</section>

<form method="post" id="formExcluirMinistrado" action="<?= e($actionFormAtribuicao) ?>" hidden>
  <input type="hidden" name="acao_excluir_ministrado" value="1">
  <input type="hidden" name="filtro_sala_id" id="campoExcluirMinistradoSala" value="<?= (int) $filtro_sala_id ?>">
  <input type="hidden" name="ministrado_id" id="campoExcluirMinistradoId" value="0">
</form>

<div class="aluno-overlay" id="modalConteudosMinistrados" role="dialog" aria-modal="true" aria-labelledby="modalMinistradosTitulo" hidden>
  <div class="aluno-dialog min-modal-dialog" tabindex="-1">
    <div class="aluno-head">
      <h3>
        <i class="ti ti-list-details" aria-hidden="true"></i>
        <span id="modalMinistradosTitulo">Conteúdos Ministrados Lançados</span>
      </h3>
      <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
        <i class="ti ti-x" aria-hidden="true"></i>
      </button>
    </div>

    <div class="aluno-body" id="areaModalConteudosMinistrados">
      <?php $renderizarCorpoModalMinistrados(); ?>
    </div>

    <div class="aluno-foot">
      <button type="button" class="btn-ghost" data-fechar>Fechar</button>
    </div>
  </div>
</div>

<script src="<?= e(assetMinistrados('scripts/ministrados.js')) ?>"></script>