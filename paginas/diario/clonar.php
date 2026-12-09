<?php
// Validação de segurança
if (!defined('DENTRO_DO_DEMAIS') && !defined('DENTRO_DO_SISTEMA')) {
    // header("Location: ../../blank.php?pagina=diario/clonar");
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

if (!function_exists('eClonar')) {
    function eClonar($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetClonar')) {
    function assetClonar(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('clonarMapaFeriadosPorDatas')) {
    /**
     * Consulta a tabela `feriados` (dia, mes, ano, descricao) e devolve
     * ['Y-m-d' => 'Descrição do feriado'] para as datas informadas.
     */
    function clonarMapaFeriadosPorDatas(PDO $pdo, array $datasIso): array {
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
            error_log('clonar: falha ao consultar tabela feriados - ' . $erro->getMessage());
            return [];
        }
    }
}

if (!function_exists('clonarDataEhFeriado')) {
    /** Verifica diretamente na tabela `feriados` se uma data (Y-m-d) é feriado. */
    function clonarDataEhFeriado(PDO $pdo, string $dataIso): ?string {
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
            error_log('clonar: falha ao verificar feriado da data - ' . $erro->getMessage());
            return null;
        }
    }
}

if (!function_exists('clonarIdUsuarioLogado')) {
    function clonarIdUsuarioLogado(): int {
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

if (!function_exists('clonarUsuarioEhProfessor')) {
    function clonarUsuarioEhProfessor(PDO $pdo, int $usuarioId): bool {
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
            error_log('clonar: falha ao verificar cargo do usuário - ' . $erro->getMessage());
            return false;
        }
    }
}

if (!function_exists('clonarListarProfessores')) {
    function clonarListarProfessores(PDO $pdo): array {
        try {
            return $pdo->query(
                "SELECT u.id, u.nome
                   FROM usuarios u
             INNER JOIN funcoes f ON f.id = u.cargo
                  WHERE LOWER(f.cargo) LIKE '%professor%'
                  ORDER BY u.nome ASC, u.id ASC"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $erro) {
            error_log('clonar: falha ao listar professores - ' . $erro->getMessage());
            return [];
        }
    }
}

if (!function_exists('clonarBuscarDiasDestino')) {
    /**
     * Busca os dias disponíveis da sala de destino seguindo a mesma prioridade
     * de `ministrados_over`: `dias` -> `horario_professor` (sala_id = sdp_id, intervalo período).
     */
    function clonarBuscarDiasDestino(PDO $pdo, array $dadosDest, int $salaDestSdpId, int $filtroPeriodo, int $filtroAno): array {
        $destSalaFk = (int) ($dadosDest['sala_fk'] ?? 0);
        $destPerId  = (int) ($dadosDest['periodo'] ?? $filtroPeriodo);
        $destDiscId = (int) ($dadosDest['disciplina'] ?? 0);
        $destAnoId  = (int) ($dadosDest['sdp_ano'] ?? $dadosDest['periodo_ano'] ?? $filtroAno);
        $destTurno  = trim((string) ($dadosDest['turno'] ?? ''));
        $dtaIni     = trim((string) ($dadosDest['dtainicio'] ?? ''));
        $dtaFim     = trim((string) ($dadosDest['dtafim'] ?? ''));

        $stmt_d1 = $pdo->prepare("
            SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' as turno, '' as situacao
            FROM dias d
            WHERE d.sala = :sala_id AND d.periodo = :per_id AND d.disciplina = :disc_id AND d.ano = :ano_id
            ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
        ");
        $stmt_d1->execute([
            ':sala_id' => $destSalaFk,
            ':per_id'  => $destPerId,
            ':disc_id' => $destDiscId,
            ':ano_id'  => $destAnoId
        ]);
        $lista = $stmt_d1->fetchAll(PDO::FETCH_ASSOC);

        if (empty($lista)) {
            $stmt_d2 = $pdo->prepare("
                SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' as turno, '' as situacao
                FROM dias d
                WHERE d.sala = :sala_id AND d.periodo = :per_id AND d.ano = :ano_id
                ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
            ");
            $stmt_d2->execute([':sala_id' => $destSalaFk, ':per_id' => $destPerId, ':ano_id' => $destAnoId]);
            $lista = $stmt_d2->fetchAll(PDO::FETCH_ASSOC);
        }

        if (empty($lista)) {
            $stmt_d3 = $pdo->prepare("
                SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' as turno, '' as situacao
                FROM dias d
                WHERE d.sala = :sala_id AND d.periodo = :per_id
                ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
            ");
            $stmt_d3->execute([':sala_id' => $destSalaFk, ':per_id' => $destPerId]);
            $lista = $stmt_d3->fetchAll(PDO::FETCH_ASSOC);
        }

        if (empty($lista)) {
            $stmt_d4 = $pdo->prepare("
                SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' as turno, '' as situacao
                FROM dias d
                WHERE d.sala = :sala_id AND d.ano = :ano_id
                ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
            ");
            $stmt_d4->execute([':sala_id' => $destSalaFk, ':ano_id' => $destAnoId]);
            $lista = $stmt_d4->fetchAll(PDO::FETCH_ASSOC);
        }

        if (empty($lista)) {
            $stmt_d5 = $pdo->prepare("
                SELECT d.id, d.sala, d.periodo, d.disciplina, d.dia, d.aula, d.ano, '' as turno, '' as situacao
                FROM dias d
                WHERE d.sala = :sala_id
                ORDER BY d.dia ASC, CAST(d.aula AS UNSIGNED) ASC, d.aula ASC, d.id ASC
            ");
            $stmt_d5->execute([':sala_id' => $destSalaFk]);
            $lista = $stmt_d5->fetchAll(PDO::FETCH_ASSOC);
        }

        if (empty($lista)) {
            $sql_hp = "SELECT hp.id, hp.sala_id as sala, :per_id as periodo, :disc_id as disciplina, hp.dia, hp.aula, :ano_id as ano, hp.turno, hp.situacao
                       FROM horario_professor hp
                       WHERE hp.sala_id = :sdp_id";
            $params_hp = [
                ':sdp_id'  => $salaDestSdpId,
                ':per_id'  => $destPerId,
                ':disc_id' => $destDiscId,
                ':ano_id'  => $destAnoId
            ];
            if ($dtaIni !== '' && $dtaIni !== '0000-00-00' && $dtaFim !== '' && $dtaFim !== '0000-00-00') {
                $sql_hp .= " AND hp.dia BETWEEN :dta_ini AND :dta_fim";
                $params_hp[':dta_ini'] = substr($dtaIni, 0, 10);
                $params_hp[':dta_fim'] = substr($dtaFim, 0, 10);
            }
            $sql_hp .= " ORDER BY hp.dia ASC, CAST(hp.aula AS UNSIGNED) ASC, hp.aula ASC, hp.id ASC";
            $stmt_hp = $pdo->prepare($sql_hp);
            $stmt_hp->execute($params_hp);
            $lista = $stmt_hp->fetchAll(PDO::FETCH_ASSOC);

            if (empty($lista) && $destTurno !== '') {
                $stmt_hp_turno = $pdo->prepare("
                    SELECT hp.id, hp.sala_id as sala, :per_id as periodo, :disc_id as disciplina, hp.dia, hp.aula, :ano_id as ano, hp.turno, hp.situacao
                    FROM horario_professor hp
                    WHERE hp.sala_id = :sdp_id
                      AND LOWER(TRIM(hp.turno)) = LOWER(:turno_sala)
                    ORDER BY hp.dia ASC, CAST(hp.aula AS UNSIGNED) ASC, hp.aula ASC, hp.id ASC
                ");
                $stmt_hp_turno->execute([
                    ':sdp_id'     => $salaDestSdpId,
                    ':per_id'     => $destPerId,
                    ':disc_id'    => $destDiscId,
                    ':ano_id'     => $destAnoId,
                    ':turno_sala' => $destTurno
                ]);
                $lista = $stmt_hp_turno->fetchAll(PDO::FETCH_ASSOC);
            }

            if (empty($lista)) {
                $stmt_hp_all = $pdo->prepare("
                    SELECT hp.id, hp.sala_id as sala, :per_id as periodo, :disc_id as disciplina, hp.dia, hp.aula, :ano_id as ano, hp.turno, hp.situacao
                    FROM horario_professor hp
                    WHERE hp.sala_id = :sdp_id
                    ORDER BY hp.dia ASC, CAST(hp.aula AS UNSIGNED) ASC, hp.aula ASC, hp.id ASC
                ");
                $stmt_hp_all->execute([
                    ':sdp_id'  => $salaDestSdpId,
                    ':per_id'  => $destPerId,
                    ':disc_id' => $destDiscId,
                    ':ano_id'  => $destAnoId
                ]);
                $lista = $stmt_hp_all->fetchAll(PDO::FETCH_ASSOC);
            }
        }

        return $lista;
    }
}

$rota_clonar_atual   = 'blank.php?pagina=diario/clonar';
$usuario_logado_id   = clonarIdUsuarioLogado();
$professor_logado_id = $usuario_logado_id;
$ano_padrao          = (int) date('Y');
$logado_eh_professor = isset($pdo) ? clonarUsuarioEhProfessor($pdo, $usuario_logado_id) : false;
$professores_lista   = (isset($pdo) && !$logado_eh_professor) ? clonarListarProfessores($pdo) : [];
$ids_professores     = array_map('intval', array_column($professores_lista, 'id'));

$filtro_professor = $logado_eh_professor
    ? $usuario_logado_id
    : max(0, (int) ($_GET['filtro_professor'] ?? $_POST['filtro_professor'] ?? 0));

if (!$logado_eh_professor && $filtro_professor > 0 && !in_array($filtro_professor, $ids_professores, true)) {
    $filtro_professor = 0;
}

$professor_alvo_id = $logado_eh_professor ? $usuario_logado_id : $filtro_professor;
$professor_acao_id = $professor_alvo_id > 0 ? $professor_alvo_id : $usuario_logado_id;

$swal_config           = null;
$swal_redirecionar_url = $rota_clonar_atual;

$filtro_ano = max(0, (int) ($_GET['filtro_ano'] ?? $_POST['filtro_ano'] ?? $ano_padrao));
if ($filtro_ano <= 0) {
    $filtro_ano = $ano_padrao;
}
$filtro_celula     = intval($_GET['filtro_celula'] ?? $_POST['filtro_celula'] ?? 0);
$filtro_serie      = intval($_GET['filtro_serie'] ?? $_POST['filtro_serie'] ?? 0);
$filtro_periodo    = intval($_GET['filtro_periodo'] ?? $_POST['filtro_periodo'] ?? 0);
$filtro_disciplina = intval($_GET['filtro_disciplina'] ?? $_POST['filtro_disciplina'] ?? 0);
$filtro_sala_id    = intval($_GET['filtro_sala_id'] ?? $_POST['filtro_sala_id'] ?? 0);
$filtro_sala_dest  = intval($_GET['filtro_sala_dest'] ?? $_POST['filtro_sala_dest'] ?? 0);

// =========================================================================
// PROCESSAMENTO: CLONAGEM AUTOMÁTICA SEQUENCIAL (PULANDO FERIADOS)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_clonagem_automatica']) && isset($pdo)) {
    $sala_origem_id  = intval($_POST['filtro_sala_id'] ?? 0);
    $sala_destino_id = intval($_POST['sala_destino_id_auto'] ?? 0);

    if ($sala_origem_id <= 0 || $sala_destino_id <= 0 || $usuario_logado_id <= 0 || ($logado_eh_professor && $professor_acao_id <= 0)) {
        $swal_config = [
            'icon'     => 'warning',
            'title'    => 'Atenção!',
            'mensagem' => 'Selecione a sala de origem e a sala de destino para a clonagem automática.'
        ];
    } elseif ($sala_origem_id === $sala_destino_id) {
        $swal_config = [
            'icon'     => 'warning',
            'title'    => 'Atenção!',
            'mensagem' => 'A sala de destino deve ser diferente da sala de origem.'
        ];
    } else {
        try {
            if ($logado_eh_professor) {
                $stmt_vinc_dest = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano as sdp_ano, sdp.sala as sala_fk,
                           s.turno, p.dtainicio, p.dtafim, p.ano as periodo_ano
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.sala = s.id
                    LEFT JOIN periodos p ON p.id = sdp.periodo
                    WHERE sdp.id = :sdp_id AND sdp.professor = :prof
                    LIMIT 1
                ");
                $stmt_vinc_dest->execute([':sdp_id' => $sala_destino_id, ':prof' => $professor_acao_id]);
            } else {
                $stmt_vinc_dest = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano as sdp_ano, sdp.sala as sala_fk,
                           s.turno, p.dtainicio, p.dtafim, p.ano as periodo_ano
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.sala = s.id
                    LEFT JOIN periodos p ON p.id = sdp.periodo
                    WHERE sdp.id = :sdp_id
                    LIMIT 1
                ");
                $stmt_vinc_dest->execute([':sdp_id' => $sala_destino_id]);
            }
            $res_dest = $stmt_vinc_dest->fetch(PDO::FETCH_ASSOC);

            if (!$res_dest) {
                throw new Exception("Vínculo da sala de destino não encontrado ou não pertence ao professor.");
            }

            $dest_professor  = (int) $res_dest['professor'];
            $dest_disciplina = (int) $res_dest['disciplina'];
            $dest_periodo    = (int) $res_dest['periodo'];

            if ($logado_eh_professor) {
                $stmt_origem = $pdo->prepare("
                    SELECT id, conteudo, dia
                    FROM ministrados
                    WHERE sala = :sala AND professor = :prof
                    ORDER BY dia ASC, id ASC
                ");
                $stmt_origem->execute([':sala' => $sala_origem_id, ':prof' => $professor_acao_id]);
            } else {
                $stmt_origem = $pdo->prepare("
                    SELECT id, conteudo, dia
                    FROM ministrados
                    WHERE sala = :sala
                    ORDER BY dia ASC, id ASC
                ");
                $stmt_origem->execute([':sala' => $sala_origem_id]);
            }
            $lista_origem = $stmt_origem->fetchAll(PDO::FETCH_ASSOC);

            if (empty($lista_origem)) {
                throw new Exception("A sala de origem não possui conteúdos ministrados para clonar.");
            }

            $todos_dias_dest = clonarBuscarDiasDestino($pdo, $res_dest, $sala_destino_id, $dest_periodo, $filtro_ano);
            $datasDestIso    = array_map(static fn(array $r): string => (string) ($r['dia'] ?? ''), $todos_dias_dest);
            $mapaFeriados    = clonarMapaFeriadosPorDatas($pdo, $datasDestIso);

            $stmt_chk_lanc = $pdo->prepare("
                SELECT COUNT(*)
                FROM ministrados
                WHERE sala = :sala AND dia = :dia AND professor = :prof AND disciplina = :disc AND periodo = :per
            ");
            $dias_disponiveis = [];

            foreach ($todos_dias_dest as $hp) {
                $sit = (string) ($hp['situacao'] ?? '');
                $data_orig_dia = (string) ($hp['dia'] ?? '');
                $data_iso = ($data_orig_dia !== '' && $data_orig_dia !== '0000-00-00') ? date('Y-m-d', strtotime($data_orig_dia)) : '';

                if ($data_iso !== '' && isset($mapaFeriados[$data_iso])) {
                    continue;
                }
                if (stripos($sit, 'feriado') !== false || stripos($sit, 'recesso') !== false) {
                    continue;
                }
                if ($data_orig_dia !== '' && $data_orig_dia !== '0000-00-00') {
                    $stmt_chk_lanc->execute([
                        ':sala' => $sala_destino_id,
                        ':dia'  => $data_orig_dia,
                        ':prof' => $dest_professor,
                        ':disc' => $dest_disciplina,
                        ':per'  => $dest_periodo
                    ]);
                    if ((int) $stmt_chk_lanc->fetchColumn() > 0) {
                        continue;
                    }
                }

                $dias_disponiveis[] = $hp;
            }

            if (empty($dias_disponiveis)) {
                throw new Exception("Não há dias disponíveis para clonar. Todos os horários da sala de destino já possuem conteúdos aplicados ou são feriados/recessos.");
            }

            $total_origem = count($lista_origem);
            $total_dias   = count($dias_disponiveis);
            $limite_copia = min($total_origem, $total_dias);

            $pdo->beginTransaction();
            $stmt_ins = $pdo->prepare("INSERT INTO ministrados (conteudo, professor, sala, periodo, disciplina, dia) VALUES (:conteudo, :professor, :sala, :periodo, :disciplina, :dia)");

            $inseridos = 0;
            for ($i = 0; $i < $limite_copia; $i++) {
                $orig          = $lista_origem[$i];
                $dest_dia_info = $dias_disponiveis[$i];

                $data_dest_val = (string) ($dest_dia_info['dia'] ?? '');
                $data_fmt = ($data_dest_val !== '' && $data_dest_val !== '0000-00-00') ? date('d/m', strtotime($data_dest_val)) : '--/--';

                $texto_final = "{$data_fmt} | Aula: {$dest_dia_info['aula']} | " . $orig['conteudo'];

                $stmt_ins->execute([
                    ':conteudo'   => $texto_final,
                    ':professor'  => $dest_professor,
                    ':sala'       => $sala_destino_id,
                    ':periodo'    => $dest_periodo,
                    ':disciplina' => $dest_disciplina,
                    ':dia'        => ($data_dest_val !== '' && $data_dest_val !== '0000-00-00') ? $data_dest_val : null
                ]);
                $inseridos++;
            }
            $pdo->commit();

            $aviso_extra = "";
            if ($total_origem > $total_dias) {
                $aviso_extra = " (Aviso: havia mais conteúdos na origem do que dias disponíveis no destino).";
            } elseif ($total_dias > $total_origem) {
                $aviso_extra = " (Aviso: havia mais dias disponíveis do que conteúdos de origem).";
            }

            $swal_config = [
                'toast'    => true,
                'icon'     => 'success',
                'title'    => 'Clonagem Automática Concluída!',
                'mensagem' => "{$inseridos} conteúdo(s) clonado(s) com sucesso!" . $aviso_extra,
                'timer'    => 2600
            ];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $swal_config = [
                'icon'     => 'error',
                'title'    => 'Atenção!',
                'mensagem' => $e->getMessage()
            ];
        }
    }
}

// =========================================================================
// PROCESSAMENTO: SALVAMENTO DA CLONAGEM MAPEADA (MANUAL)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_executar_clonagem']) && isset($pdo)) {
    $sala_origem_id       = intval($_POST['filtro_sala_id'] ?? 0);
    $sala_destino_id      = intval($_POST['filtro_sala_dest'] ?? 0);
    $dias_enviados_ids    = array_map('intval', (array) ($_POST['dias_todos_ids'] ?? []));
    $dias_marcados        = array_map('intval', (array) ($_POST['dias_checkbox'] ?? []));
    $associacoes_conteudo = (array) ($_POST['conteudo_qtd'] ?? []);

    $dias_escolhidos = [];
    foreach ($dias_enviados_ids as $id_dia) {
        if (in_array($id_dia, $dias_marcados, true) && !in_array($id_dia, $dias_escolhidos, true)) {
            $dias_escolhidos[] = $id_dia;
        }
    }

    $numeros_informados = [];
    foreach ($associacoes_conteudo as $min_id => $qtd) {
        $num = intval($qtd);
        if ($num > 0) {
            $numeros_informados[intval($min_id)] = $num;
        }
    }

    if ($sala_origem_id <= 0 || $sala_destino_id <= 0 || $usuario_logado_id <= 0 || ($logado_eh_professor && $professor_acao_id <= 0)) {
        $swal_config = [
            'icon'     => 'warning',
            'title'    => 'Atenção!',
            'mensagem' => 'Selecione a sala de origem e a sala de destino antes de clonar.'
        ];
    } elseif ($sala_origem_id === $sala_destino_id) {
        $swal_config = [
            'icon'     => 'warning',
            'title'    => 'Atenção!',
            'mensagem' => 'A sala de destino deve ser diferente da sala de origem.'
        ];
    } elseif (empty($dias_escolhidos)) {
        $swal_config = [
            'icon'     => 'warning',
            'title'    => 'Atenção!',
            'mensagem' => 'Marque ao menos uma data de destino na lista da direita.'
        ];
    } elseif (empty($numeros_informados)) {
        $swal_config = [
            'icon'     => 'warning',
            'title'    => 'Atenção!',
            'mensagem' => 'Informe um número maior que 0 em ao menos um conteúdo da origem.'
        ];
    } else {
        try {
            if ($logado_eh_professor) {
                $stmt_vinc_dest = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.sala as sala_fk
                    FROM sala_disc_prof sdp
                    WHERE sdp.id = :sdp_id AND sdp.professor = :prof
                    LIMIT 1
                ");
                $stmt_vinc_dest->execute([':sdp_id' => $sala_destino_id, ':prof' => $professor_acao_id]);
            } else {
                $stmt_vinc_dest = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.sala as sala_fk
                    FROM sala_disc_prof sdp
                    WHERE sdp.id = :sdp_id
                    LIMIT 1
                ");
                $stmt_vinc_dest->execute([':sdp_id' => $sala_destino_id]);
            }
            $res_dest = $stmt_vinc_dest->fetch(PDO::FETCH_ASSOC);

            if (!$res_dest) {
                throw new Exception("Vínculo da sala de destino não encontrado ou não pertence ao professor.");
            }

            $dest_professor  = (int) $res_dest['professor'];
            $dest_disciplina = (int) $res_dest['disciplina'];
            $dest_periodo    = (int) $res_dest['periodo'];
            $dest_sala_real  = (int) $res_dest['sala_fk'];

            if ($logado_eh_professor) {
                $stmt_busca_origem = $pdo->prepare("SELECT id, conteudo FROM ministrados WHERE id = :id AND sala = :sala_origem AND professor = :prof LIMIT 1");
            } else {
                $stmt_busca_origem = $pdo->prepare("SELECT id, conteudo FROM ministrados WHERE id = :id AND sala = :sala_origem LIMIT 1");
            }

            $grupos_por_numero = [];
            foreach ($numeros_informados as $min_id => $num) {
                if ($logado_eh_professor) {
                    $stmt_busca_origem->execute([':id' => $min_id, ':sala_origem' => $sala_origem_id, ':prof' => $professor_acao_id]);
                } else {
                    $stmt_busca_origem->execute([':id' => $min_id, ':sala_origem' => $sala_origem_id]);
                }
                $orig_data = $stmt_busca_origem->fetch(PDO::FETCH_ASSOC);
                if ($orig_data) {
                    $grupos_por_numero[$num][] = $orig_data['conteudo'];
                }
            }
            ksort($grupos_por_numero, SORT_NUMERIC);

            $blocos_para_gravar = [];
            foreach ($grupos_por_numero as $numero => $textos_array) {
                $blocos_para_gravar[] = implode(' / ', $textos_array);
            }

            if (count($blocos_para_gravar) !== count($dias_escolhidos)) {
                throw new Exception(
                    "Você marcou " . count($dias_escolhidos) . " data(s) no destino, mas informou " . count($blocos_para_gravar) .
                    " número(s) distinto(s) de conteúdo na origem. Os dois valores precisam ser iguais."
                );
            }

            $stmt_dia_tab = $pdo->prepare("SELECT dia, aula, '' as situacao FROM dias WHERE id = :id AND sala = :sala_id LIMIT 1");
            $stmt_hp_tab  = $pdo->prepare("SELECT dia, aula, situacao FROM horario_professor WHERE id = :id AND sala_id = :sdp_id LIMIT 1");
            $stmt_chk     = $pdo->prepare("
                SELECT COUNT(*)
                FROM ministrados
                WHERE sala = :sala AND dia = :dia AND professor = :prof AND disciplina = :disc AND periodo = :per
            ");

            $dias_validados = [];
            foreach ($dias_escolhidos as $horario_id) {
                $stmt_dia_tab->execute([':id' => $horario_id, ':sala_id' => $dest_sala_real]);
                $hp_data = $stmt_dia_tab->fetch(PDO::FETCH_ASSOC);
                if (!$hp_data) {
                    $stmt_hp_tab->execute([':id' => $horario_id, ':sdp_id' => $sala_destino_id]);
                    $hp_data = $stmt_hp_tab->fetch(PDO::FETCH_ASSOC);
                }
                if (!$hp_data) {
                    throw new Exception("Uma das datas marcadas não pertence à sala de destino.");
                }

                $sit = (string) ($hp_data['situacao'] ?? '');
                $data_original = (string) ($hp_data['dia'] ?? '');
                $data_fmt = ($data_original !== '' && $data_original !== '0000-00-00') ? date('d/m', strtotime($data_original)) : '--/--';
                $data_iso = ($data_original !== '' && $data_original !== '0000-00-00') ? date('Y-m-d', strtotime($data_original)) : '';

                $descFeriadoTab = $data_iso !== '' ? clonarDataEhFeriado($pdo, $data_iso) : null;
                if ($descFeriadoTab !== null) {
                    throw new Exception("A data de destino {$data_fmt} é feriado ({$descFeriadoTab}) e não pode receber conteúdo.");
                }
                if (stripos($sit, 'feriado') !== false || stripos($sit, 'recesso') !== false) {
                    throw new Exception("A data de destino {$data_fmt} é feriado/recesso e não pode receber conteúdo.");
                }
                if ($data_original !== '' && $data_original !== '0000-00-00') {
                    $stmt_chk->execute([
                        ':sala' => $sala_destino_id,
                        ':dia'  => $data_original,
                        ':prof' => $dest_professor,
                        ':disc' => $dest_disciplina,
                        ':per'  => $dest_periodo
                    ]);
                    if ((int) $stmt_chk->fetchColumn() > 0) {
                        throw new Exception("A data de destino {$data_fmt} já possui conteúdo lançado.");
                    }
                }
                $dias_validados[] = [
                    'dia'  => ($data_original !== '' && $data_original !== '0000-00-00') ? $data_original : null,
                    'aula' => $hp_data['aula'] ?? '',
                    'fmt'  => $data_fmt
                ];
            }

            $pdo->beginTransaction();
            $stmt_ins = $pdo->prepare("INSERT INTO ministrados (conteudo, professor, sala, periodo, disciplina, dia) VALUES (:conteudo, :professor, :sala, :periodo, :disciplina, :dia)");

            $total_inseridos = 0;
            foreach ($dias_validados as $i => $d) {
                $texto_final = "{$d['fmt']} | Aula: {$d['aula']} | " . $blocos_para_gravar[$i];
                $stmt_ins->execute([
                    ':conteudo'   => $texto_final,
                    ':professor'  => $dest_professor,
                    ':sala'       => $sala_destino_id,
                    ':periodo'    => $dest_periodo,
                    ':disciplina' => $dest_disciplina,
                    ':dia'        => $d['dia']
                ]);
                $total_inseridos++;
            }
            $pdo->commit();

            $swal_config = [
                'toast'    => true,
                'icon'     => 'success',
                'title'    => 'Sucesso!',
                'mensagem' => "{$total_inseridos} conteúdo(s) clonado(s) e mapeado(s) com sucesso!",
                'timer'    => 2200
            ];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $swal_config = [
                'icon'     => 'error',
                'title'    => 'Atenção!',
                'mensagem' => $e->getMessage()
            ];
        }
    }
}

$anos_lista                  = [];
$celulas_lista               = [];
$series_lista                = [];
$periodos_lista              = [];
$disciplinas_lista           = [];
$salas_dropdown              = [];
$salas_minhas_dropdown       = [];
$conteudos_origem_lista      = [];
$dias_destino_lista          = [];
$dias_ja_lancados_dest     = [];
$feriados_dest_map           = [];
$conteudos_ministrados_lista = [];
$detalhes_cabecalho_modal    = [];

$filtros_completos = false;

if (isset($pdo) && $usuario_logado_id > 0) {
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
    } else {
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
    if ($logado_eh_professor) {
        $sql_disc .= " AND sdp.professor = :prof_id";
        $params_disc[':prof_id'] = $usuario_logado_id;
    } elseif ($professor_alvo_id > 0) {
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

        $sql_salas = "SELECT sdp.id as sala_disc_id, sdp.professor as sdp_professor, sdp.ano as sdp_ano,
                             s.id as sala_id_tabela, s.gstp, s.turno as sala_turno,
                             d.nome as disc_nome, p.sigla as per_sigla, u.nome as professor_nome
                      FROM sala_disc_prof sdp
                      INNER JOIN salas s ON sdp.sala = s.id
                      INNER JOIN disciplinas d ON sdp.disciplina = d.id
                      INNER JOIN periodos p ON sdp.periodo = p.id
                      LEFT JOIN usuarios u ON sdp.professor = u.id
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
        if ($logado_eh_professor) {
            $sql_salas .= " AND sdp.professor = :prof_id";
            $params_salas[':prof_id'] = $usuario_logado_id;
        } elseif ($professor_alvo_id > 0) {
            $sql_salas .= " AND sdp.professor = :prof_id";
            $params_salas[':prof_id'] = $professor_alvo_id;
        }
        $sql_salas .= " ORDER BY s.gstp ASC, u.nome ASC";

        $stmt_sd = $pdo->prepare($sql_salas);
        $stmt_sd->execute($params_salas);
        $salas_dropdown = $stmt_sd->fetchAll(PDO::FETCH_ASSOC);

        $sql_minhas_salas = "SELECT sdp.id as sala_disc_id, sdp.professor as sdp_professor,
                                    s.gstp, s.turno as sala_turno, d.nome as disc_nome, p.sigla as per_sigla, u.nome as prof_nome
                             FROM sala_disc_prof sdp
                             INNER JOIN salas s ON sdp.sala = s.id
                             INNER JOIN disciplinas d ON sdp.disciplina = d.id
                             INNER JOIN periodos p ON sdp.periodo = p.id
                             LEFT JOIN usuarios u ON u.id = sdp.professor
                             WHERE sdp.periodo = :p_per
                               AND sdp.disciplina = :p_disc
                               AND s.serie = :p_ser";
        $params_ms = [
            ':p_per'  => $filtro_periodo,
            ':p_disc' => $filtro_disciplina,
            ':p_ser'  => $filtro_serie
        ];
        if ($filtro_celula > 0) {
            $sql_minhas_salas .= " AND s.celula = :p_cel";
            $params_ms[':p_cel'] = $filtro_celula;
        }
        if ($logado_eh_professor) {
            $sql_minhas_salas .= " AND sdp.professor = :prof_id";
            $params_ms[':prof_id'] = $usuario_logado_id;
        } elseif ($professor_alvo_id > 0) {
            $sql_minhas_salas .= " AND sdp.professor = :prof_id";
            $params_ms[':prof_id'] = $professor_alvo_id;
        }
        $sql_minhas_salas .= " ORDER BY s.gstp ASC, u.nome ASC";
        $stmt_ms = $pdo->prepare($sql_minhas_salas);
        $stmt_ms->execute($params_ms);
        $salas_minhas_dropdown = $stmt_ms->fetchAll(PDO::FETCH_ASSOC);

        if ($filtro_sala_id > 0) {
            if ($logado_eh_professor) {
                $stmt_detalhes_sala = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano as sdp_ano, sdp.sala as sala_fk,
                           s.id as sala_id_tabela, s.gstp, s.turno,
                           d.nome as disciplina_nome,
                           p.descricao as periodo_descricao, p.dtainicio, p.dtafim, p.ano as periodo_ano,
                           u.nome as professor_nome
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.sala = s.id
                    INNER JOIN disciplinas d ON sdp.disciplina = d.id
                    INNER JOIN periodos p ON sdp.periodo = p.id
                    LEFT JOIN usuarios u ON sdp.professor = u.id
                    WHERE sdp.id = :sdp_id AND sdp.professor = :prof_id
                    LIMIT 1
                ");
                $stmt_detalhes_sala->execute([':sdp_id' => $filtro_sala_id, ':prof_id' => $usuario_logado_id]);
            } else {
                $stmt_detalhes_sala = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano as sdp_ano, sdp.sala as sala_fk,
                           s.id as sala_id_tabela, s.gstp, s.turno,
                           d.nome as disciplina_nome,
                           p.descricao as periodo_descricao, p.dtainicio, p.dtafim, p.ano as periodo_ano,
                           u.nome as professor_nome
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.sala = s.id
                    INNER JOIN disciplinas d ON sdp.disciplina = d.id
                    INNER JOIN periodos p ON sdp.periodo = p.id
                    LEFT JOIN usuarios u ON sdp.professor = u.id
                    WHERE sdp.id = :sdp_id
                    LIMIT 1
                ");
                $stmt_detalhes_sala->execute([':sdp_id' => $filtro_sala_id]);
            }
            $dados_vinculo = $stmt_detalhes_sala->fetch(PDO::FETCH_ASSOC);

            if ($dados_vinculo) {
                $detalhes_cabecalho_modal = $dados_vinculo;

                $sql_orig_min = "
                    SELECT id, dia, conteudo
                    FROM ministrados
                    WHERE sala = :sala
                      AND periodo = :per
                      AND disciplina = :disc
                ";
                $params_orig_min = [
                    ':sala' => $filtro_sala_id,
                    ':per'  => $filtro_periodo,
                    ':disc' => $filtro_disciplina
                ];
                if ($logado_eh_professor) {
                    $sql_orig_min .= " AND professor = :prof_id";
                    $params_orig_min[':prof_id'] = $usuario_logado_id;
                } elseif ($professor_alvo_id > 0) {
                    $sql_orig_min .= " AND professor = :prof_id";
                    $params_orig_min[':prof_id'] = $professor_alvo_id;
                }
                $sql_orig_min .= " ORDER BY dia ASC, id ASC";
                $stmt_origem_min = $pdo->prepare($sql_orig_min);
                $stmt_origem_min->execute($params_orig_min);
                $conteudos_origem_lista = $stmt_origem_min->fetchAll(PDO::FETCH_ASSOC);

                $sql_modal = "SELECT m.dia, m.conteudo, u.nome as professor_nome
                              FROM ministrados m
                              INNER JOIN sala_disc_prof sdp_m ON m.sala = sdp_m.id
                              INNER JOIN salas s_m ON sdp_m.sala = s_m.id
                              LEFT JOIN usuarios u ON m.professor = u.id
                              WHERE m.periodo = :per
                                AND m.disciplina = :disc
                                AND s_m.serie = :serie_id";
                $params_modal = [
                    ':per'      => $filtro_periodo,
                    ':disc'     => $filtro_disciplina,
                    ':serie_id' => $filtro_serie
                ];
                if ($logado_eh_professor) {
                    $sql_modal .= " AND m.professor = :prof_id";
                    $params_modal[':prof_id'] = $usuario_logado_id;
                } elseif ($professor_alvo_id > 0) {
                    $sql_modal .= " AND m.professor = :prof_id";
                    $params_modal[':prof_id'] = $professor_alvo_id;
                }
                $sql_modal .= " ORDER BY m.dia DESC, m.id DESC";
                $stmt_min_modal = $pdo->prepare($sql_modal);
                $stmt_min_modal->execute($params_modal);
                $conteudos_ministrados_lista = $stmt_min_modal->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $filtro_sala_id = 0;
            }
        }

        if ($filtro_sala_dest > 0) {
            if ($logado_eh_professor) {
                $stmt_det_dest = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano as sdp_ano, sdp.sala as sala_fk,
                           s.turno, p.dtainicio, p.dtafim, p.ano as periodo_ano
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.sala = s.id
                    LEFT JOIN periodos p ON p.id = sdp.periodo
                    WHERE sdp.id = :sdp_id AND sdp.professor = :prof_id
                    LIMIT 1
                ");
                $stmt_det_dest->execute([':sdp_id' => $filtro_sala_dest, ':prof_id' => $usuario_logado_id]);
            } else {
                $stmt_det_dest = $pdo->prepare("
                    SELECT sdp.professor, sdp.disciplina, sdp.periodo, sdp.ano as sdp_ano, sdp.sala as sala_fk,
                           s.turno, p.dtainicio, p.dtafim, p.ano as periodo_ano
                    FROM sala_disc_prof sdp
                    INNER JOIN salas s ON sdp.sala = s.id
                    LEFT JOIN periodos p ON p.id = sdp.periodo
                    WHERE sdp.id = :sdp_id
                    LIMIT 1
                ");
                $stmt_det_dest->execute([':sdp_id' => $filtro_sala_dest]);
            }
            $dados_dest = $stmt_det_dest->fetch(PDO::FETCH_ASSOC);

            if ($dados_dest) {
                $dias_destino_lista = clonarBuscarDiasDestino($pdo, $dados_dest, $filtro_sala_dest, $filtro_periodo, $filtro_ano);
                $datasDestIso       = array_map(static fn(array $r): string => (string) ($r['dia'] ?? ''), $dias_destino_lista);
                $feriados_dest_map  = clonarMapaFeriadosPorDatas($pdo, $datasDestIso);

                $stmt_lanc_dest = $pdo->prepare("SELECT DISTINCT dia FROM ministrados WHERE sala = :sala AND dia IS NOT NULL");
                $stmt_lanc_dest->execute([':sala' => $filtro_sala_dest]);
                $dias_lanc_brutos = $stmt_lanc_dest->fetchAll(PDO::FETCH_COLUMN);
                foreach ($dias_lanc_brutos as $db) {
                    if (!empty($db)) {
                        $dias_ja_lancados_dest[] = date('Y-m-d', strtotime($db));
                    }
                }

                $tem_disp_manual = false;
                foreach ($dias_destino_lista as $hp_m) {
                    $sit_m = (string) ($hp_m['situacao'] ?? '');
                    $dia_m = (string) ($hp_m['dia'] ?? '');
                    $dt_cmp_m = ($dia_m !== '' && $dia_m !== '0000-00-00') ? date('Y-m-d', strtotime($dia_m)) : '';
                    $eh_fer_tab = ($dt_cmp_m !== '' && isset($feriados_dest_map[$dt_cmp_m]));
                    $is_feriado_rec_m = ($eh_fer_tab || stripos($sit_m, 'feriado') !== false || stripos($sit_m, 'recesso') !== false);
                    if ($is_feriado_rec_m) continue;

                    $ja_lanc_m = ($dt_cmp_m !== '' && in_array($dt_cmp_m, $dias_ja_lancados_dest, true));
                    if (!$ja_lanc_m) {
                        $tem_disp_manual = true;
                        break;
                    }
                }

                if (!$tem_disp_manual) {
                    $swal_config = [
                        'icon'     => 'warning',
                        'title'    => 'Atenção!',
                        'mensagem' => 'Não há dias disponíveis para clonar. Todos os horários da sala de destino já possuem conteúdos aplicados ou são feriados/recessos.'
                    ];
                    $filtro_sala_dest = 0;
                }
            } else {
                $filtro_sala_dest = 0;
            }
        }
    } else {
        $filtro_sala_id   = 0;
        $filtro_sala_dest = 0;
    }
}

$urlFormClonar = "{$rota_clonar_atual}&filtro_professor={$filtro_professor}&filtro_ano={$filtro_ano}&filtro_celula={$filtro_celula}&filtro_serie={$filtro_serie}&filtro_periodo={$filtro_periodo}&filtro_disciplina={$filtro_disciplina}&filtro_sala_id={$filtro_sala_id}&filtro_sala_dest={$filtro_sala_dest}";
$urlFormAuto   = "{$rota_clonar_atual}&filtro_professor={$filtro_professor}&filtro_ano={$filtro_ano}&filtro_celula={$filtro_celula}&filtro_serie={$filtro_serie}&filtro_periodo={$filtro_periodo}&filtro_disciplina={$filtro_disciplina}&filtro_sala_id={$filtro_sala_id}";

// Nome do professor atualmente filtrado (preenche o campo de busca do dropdown de professores)
$nome_professor_selecionado = '';
if (!$logado_eh_professor && $filtro_professor > 0) {
    foreach ($professores_lista as $profSel) {
        if ((int) $profSel['id'] === (int) $filtro_professor) {
            $nome_professor_selecionado = trim((string) $profSel['nome']);
            break;
        }
    }
}
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="stylesheet" href="<?= eClonar(assetClonar('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= eClonar(assetClonar('estilos/clonar.css')) ?>">

<div id="clonar-page-config"
     data-swal-config="<?= $swal_config !== null ? eClonar(json_encode($swal_config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) : '' ?>"
     data-swal-redirect="<?= eClonar($swal_redirecionar_url) ?>"></div>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">clonar</span>
</nav>

<form id="formClonagem" method="POST" action="<?= eClonar($urlFormClonar) ?>">
  <input type="hidden" name="acao_executar_clonagem" value="1">
  <input type="hidden" name="filtro_sala_id" value="<?= (int) $filtro_sala_id ?>">
  <input type="hidden" name="filtro_sala_dest" value="<?= (int) $filtro_sala_dest ?>">

  <section class="card alunos-card">
    <!-- Título do formulário -->
    <div class="min-toolbar">
      <div class="min-toolbar-titulo">
        <div class="card-title">Clonagem de Conteúdos</div>
        <div class="card-note">Cópia e mapeamento de conteúdos entre salas · Ano <?= (int) $filtro_ano ?></div>
      </div>
    </div>

    <div class="min-filtros-linhas">
      <!-- Linha 1: Professor, Ano e Célula -->
      <div class="min-filtro-linha min-filtro-linha-1">
        <?php if (!$logado_eh_professor): ?>
        <div class="min-select-campo min-prof-combo" id="comboProfessor">
          <i class="ti ti-user" aria-hidden="true"></i>
          <input type="hidden" name="filtro_professor" id="filtro_professor" value="<?= (int) $filtro_professor ?>">
          <input type="text"
                 id="filtro_professor_busca"
                 class="min-prof-busca"
                 value="<?= eClonar($nome_professor_selecionado) ?>"
                 placeholder="Buscar professor..."
                 title="Digite parte do nome para pesquisar o professor"
                 autocomplete="off"
                 spellcheck="false"
                 role="combobox"
                 aria-label="Professor"
                 aria-autocomplete="list"
                 aria-expanded="false"
                 aria-controls="lista_professores">
          <button type="button" class="min-prof-limpar" aria-label="Limpar professor" title="Limpar professor" <?= ((int) $filtro_professor > 0) ? '' : 'hidden' ?>>
            <i class="ti ti-x" aria-hidden="true"></i>
          </button>
          <i class="ti ti-chevron-down min-prof-seta" aria-hidden="true"></i>

          <ul class="min-prof-lista" id="lista_professores" role="listbox" aria-label="Professores" hidden>
            <li class="min-prof-opcao<?= ((int) $filtro_professor === 0) ? ' is-selecionada' : '' ?>" role="option" data-id="0" data-nome="">-- Todos os Professores --</li>
            <?php foreach ($professores_lista as $profOp):
              $nomeProfOp = trim((string) $profOp['nome']);
            ?>
              <li class="min-prof-opcao<?= ((int) $filtro_professor === (int) $profOp['id']) ? ' is-selecionada' : '' ?>" role="option" data-id="<?= (int) $profOp['id'] ?>" data-nome="<?= eClonar($nomeProfOp) ?>"><?= eClonar($nomeProfOp) ?></li>
            <?php endforeach; ?>
            <li class="min-prof-vazio" hidden>Nenhum professor encontrado.</li>
          </ul>
        </div>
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
              <option value="<?= (int) $cel['id'] ?>" <?= ($filtro_celula == $cel['id']) ? 'selected' : '' ?>><?= eClonar($cel['descricao']) ?></option>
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
              <option value="<?= (int) $ser['id'] ?>" <?= ($filtro_serie == $ser['id']) ? 'selected' : '' ?>><?= eClonar($ser['descricao']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="min-select-campo">
          <i class="ti ti-calendar-event" aria-hidden="true"></i>
          <select name="filtro_periodo" id="filtro_periodo" aria-label="3. Período" onchange="aplicarFiltro('periodo')">
            <option value="0">-- Período --</option>
            <?php foreach ($periodos_lista as $per): ?>
              <option value="<?= (int) $per['id'] ?>" <?= ($filtro_periodo == $per['id']) ? 'selected' : '' ?>><?= eClonar($per['sigla'] . ' - ' . $per['descricao']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="min-select-campo">
          <i class="ti ti-book-2" aria-hidden="true"></i>
          <select name="filtro_disciplina" id="filtro_disciplina" aria-label="4. Disciplina" onchange="aplicarFiltro('disciplina')">
            <option value="0">-- Disciplina --</option>
            <?php foreach ($disciplinas_lista as $disc): ?>
              <option value="<?= (int) $disc['id'] ?>" <?= ($filtro_disciplina == $disc['id']) ? 'selected' : '' ?>><?= eClonar($disc['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <a href="<?= eClonar($rota_clonar_atual) ?>" class="btn-ghost alunos-limpar">
          <i class="ti ti-eraser" aria-hidden="true"></i>Limpar
        </a>
      </div>

      <!-- Linha 3: Salas encontradas e Botões de ação -->
      <div class="min-filtro-linha min-filtro-linha-3 min-sala-bar">
        <span class="min-sala-label">
          <i class="ti ti-building" aria-hidden="true"></i>
          5. Sala de Origem:
        </span>

        <label class="min-select-campo min-sala-select-wrap <?= (!$filtros_completos) ? 'is-disabled' : '' ?>">
          <i class="ti ti-door" aria-hidden="true"></i>
          <select id="filtro_sala_id" aria-label="5. Sala de Origem" <?= (!$filtros_completos) ? 'disabled' : '' ?> onchange="aplicarFiltroSala(this.value)">
            <option value="0">-- Sala de Origem --</option>
            <?php if ($filtros_completos): ?>
              <?php foreach ($salas_dropdown as $sd): ?>
                <?php
                  $nome_prof_exibicao = !empty($sd['professor_nome']) ? $sd['professor_nome'] : 'Professor não vinculado';
                  $texto_opcao = "Sala (GSTP): {$sd['gstp']} — Turno: [{$sd['sala_turno']}] — {$sd['disc_nome']} ({$sd['per_sigla']}) — Prof: {$nome_prof_exibicao}";
                ?>
                <option value="<?= (int) $sd['sala_disc_id'] ?>" <?= ($filtro_sala_id == $sd['sala_disc_id']) ? 'selected' : '' ?>>
                  <?= eClonar($texto_opcao) ?>
                </option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
        </label>

        <?php if ($filtro_sala_id > 0): ?>
          <button type="button" class="btn-ghost clonar-btn-acao" onclick="abrirModalConteudos()">
            <i class="ti ti-list-details" aria-hidden="true"></i>Ver Conteúdos Lançados
          </button>
          <button type="button" class="btn-primary clonar-btn-acao" onclick="perguntarTipoClonagem()">
            <i class="ti ti-copy" aria-hidden="true"></i>Clonar conteúdo
          </button>
        <?php else: ?>
          <button type="button" class="btn-ghost clonar-btn-acao" style="opacity: 0.6;" onclick="alertaPadrao({ icon: 'info', title: 'Atenção', mensagem: 'Selecione uma sala de origem válida.' });">
            <i class="ti ti-list-details" aria-hidden="true"></i>Ver Conteúdos Lançados
          </button>
          <button type="button" class="btn-primary clonar-btn-acao" style="opacity: 0.6;" onclick="alertaPadrao({ icon: 'info', title: 'Atenção', mensagem: 'Selecione uma sala de origem válida para clonar.' });">
            <i class="ti ti-copy" aria-hidden="true"></i>Clonar conteúdo
          </button>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($filtro_sala_id > 0 && $filtro_sala_dest > 0): ?>
      <div class="clonar-grid-manual">
        <article class="min-painel-box">
          <div class="min-painel-topo">
            <h3 class="min-painel-titulo">
              <i class="ti ti-book" aria-hidden="true"></i>
              1. Conteúdos da Origem (Informe a ordem)
            </h3>
            <span class="min-painel-badge"><?= count($conteudos_origem_lista) ?> conteúdos</span>
          </div>

          <div class="min-painel-corpo">
            <?php if (empty($conteudos_origem_lista)): ?>
              <div class="min-estado-vazio">
                <i class="ti ti-book-off" aria-hidden="true"></i>
                <span>Nenhum conteúdo lançado na sala de origem.</span>
              </div>
            <?php else: ?>
              <div class="clonar-instrucao">
                <span>Atribua números sequenciais (1, 2, 3...) para os conteúdos que deseja copiar:</span>
              </div>
              <?php foreach ($conteudos_origem_lista as $co):
                $data_orig = (!empty($co['dia']) && $co['dia'] !== '0000-00-00') ? date('d/m', strtotime($co['dia'])) : '--/--';
              ?>
                <div class="item-conteudo-qtd">
                  <div style="flex: 1; color: #334155;">
                    <span class="clonar-data-pill"><?= eClonar($data_orig) ?></span>
                    <?= nl2br(eClonar($co['conteudo'])) ?>
                  </div>
                  <div>
                    <input type="number" name="conteudo_qtd[<?= (int) $co['id'] ?>]" class="input-qtd-custom" value="0" min="0" placeholder="0" aria-label="Ordem do conteúdo">
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </article>

        <article class="min-painel-box">
          <div class="min-painel-topo">
            <h3 class="min-painel-titulo">
              <i class="ti ti-calendar-time" aria-hidden="true"></i>
              2. Marque as Datas no Destino
            </h3>
            <span class="min-painel-badge"><?= count($dias_destino_lista) ?> horários</span>
          </div>

          <div class="min-painel-corpo">
            <?php if (empty($dias_destino_lista)): ?>
              <div class="min-estado-vazio">
                <i class="ti ti-calendar-off" aria-hidden="true"></i>
                <span>Nenhum horário encontrado para a sala de destino selecionada.</span>
              </div>
            <?php else: ?>
              <div class="clonar-instrucao">
                <label style="margin: 0; display: inline-flex; align-items: center; gap: 6px; cursor: pointer;">
                  <input type="checkbox" id="selecionar_todos_dias" onclick="toggleTodosDias(this)">
                  <strong>Marcar/Desmarcar Disponíveis</strong>
                </label>
              </div>
              <?php foreach ($dias_destino_lista as $hp):
                $data_atual = (string) ($hp['dia'] ?? '');
                $data_formatada_comparacao = ($data_atual !== '' && $data_atual !== '0000-00-00') ? date('Y-m-d', strtotime($data_atual)) : '';

                $descFeriado = ($data_formatada_comparacao !== '' && isset($feriados_dest_map[$data_formatada_comparacao])) ? $feriados_dest_map[$data_formatada_comparacao] : '';
                $is_feriado_tabela = ($descFeriado !== '');
                $ja_tem_lancamento = (!empty($data_formatada_comparacao) && in_array($data_formatada_comparacao, $dias_ja_lancados_dest, true));
                $is_feriado_recesso = ($is_feriado_tabela || stripos((string) ($hp['situacao'] ?? ''), 'feriado') !== false || stripos((string) ($hp['situacao'] ?? ''), 'recesso') !== false);

                $bloqueado   = ($ja_tem_lancamento || $is_feriado_recesso);
                $desabilitar = $bloqueado ? 'disabled' : '';
                $itemClasses = 'item-checklist' . ($is_feriado_tabela ? ' is-feriado' : ($ja_tem_lancamento ? ' ja-lancado' : ''));
              ?>
                <input type="hidden" name="dias_todos_ids[]" value="<?= (int) $hp['id'] ?>">

                <div class="<?= $itemClasses ?>">
                  <input type="checkbox" name="dias_checkbox[]" value="<?= (int) $hp['id'] ?>" class="chk-dia" id="hp_<?= (int) $hp['id'] ?>" <?= $desabilitar ?>>
                  <label for="hp_<?= (int) $hp['id'] ?>" style="cursor: <?= $bloqueado ? 'not-allowed' : 'pointer' ?>;">
                    <strong><?= ($data_atual !== '' && $data_atual !== '0000-00-00') ? date('d/m', strtotime($data_atual)) : '--/--' ?></strong>
                    <span class="clonar-data-pill">Aula: <?= eClonar($hp['aula']) ?></span>

                    <?php if ($is_feriado_tabela): ?>
                      <span class="min-status-feriado">[Feriado: <?= eClonar($descFeriado) ?>]</span>
                    <?php elseif ($ja_tem_lancamento): ?>
                      <span class="min-status-aviso">[Já lançado]</span>
                    <?php elseif ($is_feriado_recesso): ?>
                      <span class="min-status-aviso">[<?= eClonar($hp['situacao']) ?>]</span>
                    <?php endif; ?>
                  </label>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </article>
      </div>

      <div class="min-rodape-acoes">
        <button type="submit" class="btn-primary" id="btnSalvarClonagemManual">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar Clonagem Mapeada nas Datas Selecionadas
        </button>
      </div>
    <?php else: ?>
      <div class="clonar-vazio-box">
        <i class="ti ti-arrows-exchange" aria-hidden="true"></i>
        <p style="margin: 0;">Selecione a sala de origem e clique em <strong>"Clonar conteúdo"</strong> para escolher o modo de clonagem (Automática ou Escolha Manual).</p>
      </div>
    <?php endif; ?>
  </section>
</form>

<form id="formClonagemAutomatica" method="POST" action="<?= eClonar($urlFormAuto) ?>">
  <input type="hidden" name="acao_clonagem_automatica" value="1">
  <input type="hidden" name="filtro_sala_id" value="<?= (int) $filtro_sala_id ?>">
  <input type="hidden" name="sala_destino_id_auto" id="input_sala_destino_id_auto" value="">
</form>

<!-- Modal de Visualização de Conteúdos Lançados -->
<div id="modalConteudosMinistrados" class="aluno-overlay" role="dialog" aria-modal="true" aria-labelledby="modalClonarListaTitulo" hidden style="display: none;">
  <div class="aluno-dialog clonar-modal-dialog" tabindex="-1">
    <div class="aluno-head">
      <h3>
        <i class="ti ti-list-details" aria-hidden="true"></i>
        <span id="modalClonarListaTitulo">Conteúdos Ministrados Lançados</span>
      </h3>
      <button type="button" class="aluno-fechar" data-fechar-modal aria-label="Fechar">
        <i class="ti ti-x" aria-hidden="true"></i>
      </button>
    </div>

    <div class="aluno-body">
      <?php if (!empty($detalhes_cabecalho_modal)):
        $dt_inicio_fmt = (!empty($detalhes_cabecalho_modal['dtainicio']) && $detalhes_cabecalho_modal['dtainicio'] !== '0000-00-00') ? date('d/m/Y', strtotime($detalhes_cabecalho_modal['dtainicio'])) : '--/--/----';
        $dt_fim_fmt    = (!empty($detalhes_cabecalho_modal['dtafim']) && $detalhes_cabecalho_modal['dtafim'] !== '0000-00-00') ? date('d/m/Y', strtotime($detalhes_cabecalho_modal['dtafim'])) : '--/--/----';
      ?>
        <div class="min-modal-info-box">
          <div class="min-modal-info-item">
            <i class="ti ti-building" aria-hidden="true"></i>
            <span><strong>Sala (GSTP):</strong> <?= eClonar($detalhes_cabecalho_modal['gstp']) ?></span>
          </div>
          <div class="min-modal-info-item">
            <i class="ti ti-book-2" aria-hidden="true"></i>
            <span><strong>Disciplina:</strong> <?= eClonar($detalhes_cabecalho_modal['disciplina_nome']) ?></span>
          </div>
          <div class="min-modal-info-item">
            <i class="ti ti-user" aria-hidden="true"></i>
            <span><strong>Professor:</strong> <?= eClonar($detalhes_cabecalho_modal['professor_nome'] ?? '') ?></span>
          </div>
          <div class="min-modal-info-item">
            <i class="ti ti-clock" aria-hidden="true"></i>
            <span><strong>Turno:</strong> <?= eClonar($detalhes_cabecalho_modal['turno']) ?></span>
          </div>
          <div class="min-modal-info-item full-col">
            <i class="ti ti-calendar-check" aria-hidden="true"></i>
            <span><strong>Período:</strong> <?= eClonar($detalhes_cabecalho_modal['periodo_descricao']) ?> (<?= $dt_inicio_fmt ?> até <?= $dt_fim_fmt ?>)</span>
          </div>
        </div>
      <?php endif; ?>

      <?php if (empty($conteudos_ministrados_lista)): ?>
        <div class="alunos-vazio">Nenhum conteúdo lançado para este recorte até o momento.</div>
      <?php else: ?>
        <ul class="min-lista-lancados">
          <?php foreach ($conteudos_ministrados_lista as $cm):
            $data_ministrada = (!empty($cm['dia']) && $cm['dia'] !== '0000-00-00') ? date('d/m/Y', strtotime($cm['dia'])) : '--/--/----';
          ?>
            <li class="min-lancado-item">
              <span class="min-lancado-data"><?= $data_ministrada ?></span>
              <div class="min-lancado-texto"><?= nl2br(eClonar($cm['conteudo'])) ?></div>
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

<!-- Modal PopUp de Inserção / Seleção de Sala (Modo Manual) -->
<div id="modalClonarConteudo" class="aluno-overlay" role="dialog" aria-modal="true" aria-labelledby="modalClonarManualTitulo" hidden style="display: none;">
  <div class="aluno-dialog clonar-modal-dialog-sm" tabindex="-1">
    <div class="aluno-head">
      <h3>
        <i class="ti ti-copy" aria-hidden="true"></i>
        <span id="modalClonarManualTitulo">Selecionar Sala de Destino (Modo Manual)</span>
      </h3>
      <button type="button" class="aluno-fechar" data-fechar-modal aria-label="Fechar">
        <i class="ti ti-x" aria-hidden="true"></i>
      </button>
    </div>

    <div class="aluno-body">
      <div class="clonar-modal-campo">
        <label for="modal_sala_destino_id" class="clonar-modal-label">Escolha a sala de destino para o mapeamento:</label>
        <div class="clonar-modal-select-wrap">
          <i class="ti ti-building" aria-hidden="true"></i>
          <select id="modal_sala_destino_id" class="clonar-modal-select">
            <option value="0">-- Escolha uma sala de destino --</option>
            <?php foreach ($salas_minhas_dropdown as $ms):
              $profMs = (!$logado_eh_professor && !empty($ms['prof_nome'])) ? ' — Prof.: ' . trim((string) $ms['prof_nome']) : '';
            ?>
              <option value="<?= (int) $ms['sala_disc_id'] ?>" <?= ($filtro_sala_dest == $ms['sala_disc_id']) ? 'selected' : '' ?>>
                Sala (GSTP): <?= eClonar($ms['gstp']) ?> — Turno: [<?= eClonar($ms['sala_turno']) ?>] (<?= eClonar($ms['per_sigla']) ?>)<?= eClonar($profMs) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <p class="clonar-modal-dica">
          <i class="ti ti-info-circle" aria-hidden="true"></i>
          <span>O calendário de dias da sala escolhida aparecerá na tela para você mapear os conteúdos.</span>
        </p>
      </div>
    </div>

    <div class="aluno-foot">
      <button type="button" class="btn-ghost" data-fechar-modal>Cancelar</button>
      <button type="button" class="btn-primary" onclick="confirmarSalaDestino()">
        <i class="ti ti-check" aria-hidden="true"></i>Carregar Calendário de Destino
      </button>
    </div>
  </div>
</div>

<!-- Modal PopUp de Inserção / Seleção de Sala (Modo Automático) -->
<div id="modalClonarAutomatico" class="aluno-overlay" role="dialog" aria-modal="true" aria-labelledby="modalClonarAutoTitulo" hidden style="display: none;">
  <div class="aluno-dialog clonar-modal-dialog-sm" tabindex="-1">
    <div class="aluno-head">
      <h3>
        <i class="ti ti-wand" aria-hidden="true"></i>
        <span id="modalClonarAutoTitulo">Clonagem Automática (Sequencial)</span>
      </h3>
      <button type="button" class="aluno-fechar" data-fechar-modal aria-label="Fechar">
        <i class="ti ti-x" aria-hidden="true"></i>
      </button>
    </div>

    <div class="aluno-body">
      <div class="clonar-modal-campo">
        <label for="modal_sala_destino_id_auto" class="clonar-modal-label">Escolha a sala de destino:</label>
        <div class="clonar-modal-select-wrap">
          <i class="ti ti-building" aria-hidden="true"></i>
          <select id="modal_sala_destino_id_auto" class="clonar-modal-select">
            <option value="0">-- Escolha uma sala de destino --</option>
            <?php foreach ($salas_minhas_dropdown as $ms):
              $profMs = (!$logado_eh_professor && !empty($ms['prof_nome'])) ? ' — Prof.: ' . trim((string) $ms['prof_nome']) : '';
            ?>
              <option value="<?= (int) $ms['sala_disc_id'] ?>">
                Sala (GSTP): <?= eClonar($ms['gstp']) ?> — Turno: [<?= eClonar($ms['sala_turno']) ?>] (<?= eClonar($ms['per_sigla']) ?>)<?= eClonar($profMs) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <p class="clonar-modal-dica">
          <i class="ti ti-info-circle" aria-hidden="true"></i>
          <span>Os conteúdos da origem serão aplicados em sequência nos primeiros dias disponíveis do destino, pulando feriados.</span>
        </p>
      </div>
    </div>

    <div class="aluno-foot">
      <button type="button" class="btn-ghost" data-fechar-modal>Cancelar</button>
      <button type="button" class="btn-primary" onclick="executarClonagemAutomaticaDireta()">
        <i class="ti ti-player-play" aria-hidden="true"></i>Executar Clonagem Automática
      </button>    </div>
  </div>
</div>

<script src="<?= eClonar(assetClonar('scripts/clonar.js')) ?>?v=<?= time() ?>"></script>
