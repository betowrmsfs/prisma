<?php
/**
 * PRISMA - Gerenciamento de Horário do Professor
 * Caminho: /prisma/paginas/diario/horario_professor.php (blank.php?pagina=diario/horario_professor)
 * Estilos: /prisma/estilos/horario_professor.css
 * Scripts: /prisma/scripts/horario_professor.js
 * Tabela: horario_professor (id, sala_id -> sala_disc_prof.id, aula, turno, dia [DATE], situacao)
 * Tabela: sala_disc_prof (id, periodo -> periodos.id, sala -> salas.id, disciplina -> disciplinas.id, ano, professor -> usuarios.id)
 * Tabela: usuarios (id, nome, cargo -> funcoes.id, ...)
 * Tabela: funcoes (id, cargo)
 * Tabela: disciplinas (ID, codigo, nome, area)
 * Tabela: salas (id, gstp, turno, serie, ...)
 * Tabela: periodos (id, sigla, descricao, dtainicio, dtafim, ano)
 * Tabela: feriados (id, dia, mes, ano, descricao, tipo)
 * Incluído pelo template.php: $pdo, e() e asset() já estão disponíveis.
 */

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

if (!function_exists('assetHorarioProfessor')) {
    function assetHorarioProfessor(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!defined('HP_DIAS_SEMANA')) {
    define('HP_DIAS_SEMANA', [
        1 => 'Segunda-feira',
        2 => 'Terça-feira',
        3 => 'Quarta-feira',
        4 => 'Quinta-feira',
        5 => 'Sexta-feira',
    ]);
}

if (!defined('HP_AULAS')) {
    define('HP_AULAS', [
        1 => '1ª Aula',
        2 => '2ª Aula',
        3 => '3ª Aula',
        4 => '4ª Aula',
        5 => '5ª Aula',
        6 => '6ª Aula',
    ]);
}

if (!function_exists('normalizarDataIsoHorarioProfessor')) {
    function normalizarDataIsoHorarioProfessor(string $valor): string {
        $valor = trim($valor);
        if ($valor === '') {
            return '';
        }
        $iso = DateTime::createFromFormat('Y-m-d', substr($valor, 0, 10));
        if ($iso && $iso->format('Y-m-d') === substr($valor, 0, 10)) {
            return $iso->format('Y-m-d');
        }
        $br = DateTime::createFromFormat('d/m/Y', $valor);
        if ($br && $br->format('d/m/Y') === $valor) {
            return $br->format('Y-m-d');
        }
        return '';
    }
}

if (!function_exists('formatarDataBrHorarioProfessor')) {
    function formatarDataBrHorarioProfessor(?string $dataIso): string {
        $iso = normalizarDataIsoHorarioProfessor((string) $dataIso);
        if ($iso === '') {
            return '-';
        }
        $dt = DateTime::createFromFormat('Y-m-d', $iso);
        return $dt ? $dt->format('d/m/Y') : $iso;
    }
}

if (!function_exists('listarPeriodosHorarioProfessor')) {
    /** Lista os períodos letivos já normalizados (inicio/fim em Y-m-d). */
    function listarPeriodosHorarioProfessor(PDO $pdo): array {
        $stmt = $pdo->query(
            "SELECT id, sigla, descricao, dtainicio, dtafim, ano
               FROM periodos
              ORDER BY ano DESC, dtainicio DESC, id DESC"
        );
        $lista = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $inicio = normalizarDataIsoHorarioProfessor((string) $p['dtainicio']);
            $fim    = normalizarDataIsoHorarioProfessor((string) $p['dtafim']);
            if ($inicio === '' || $fim === '') {
                continue;
            }
            $lista[] = [
                'id'        => (int) $p['id'],
                'sigla'     => (string) $p['sigla'],
                'descricao' => (string) $p['descricao'],
                'ano'       => (int) $p['ano'],
                'inicio'    => $inicio,
                'fim'       => $fim,
            ];
        }
        return $lista;
    }
}

if (!function_exists('feriadosNoPeriodoHorarioProfessor')) {
    /** Retorna [ 'Y-m-d' => 'descrição do feriado' ] para o intervalo informado. */
    function feriadosNoPeriodoHorarioProfessor(PDO $pdo, string $inicio, string $fim): array {
        $anoInicio = (int) substr($inicio, 0, 4);
        $anoFim    = (int) substr($fim, 0, 4);

        $stmt = $pdo->prepare(
            "SELECT dia, mes, ano, descricao
               FROM feriados
              WHERE ano BETWEEN :ano_inicio AND :ano_fim"
        );
        $stmt->execute([':ano_inicio' => $anoInicio, ':ano_fim' => $anoFim]);

        $mapa = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $dia = (int) $f['dia'];
            $mes = (int) $f['mes'];
            $ano = (int) $f['ano'];
            if (!checkdate($mes, $dia, $ano)) {
                continue;
            }
            $data = sprintf('%04d-%02d-%02d', $ano, $mes, $dia);
            if ($data < $inicio || $data > $fim) {
                continue;
            }
            $mapa[$data] = (string) ($f['descricao'] ?? 'Feriado');
        }
        return $mapa;
    }
}

if (!function_exists('mapaFeriadosPorDatasHorarioProfessor')) {
    /** Retorna [ 'Y-m-d' => 'descrição do feriado' ] apenas para a lista de datas ISO informada. */
    function mapaFeriadosPorDatasHorarioProfessor(PDO $pdo, array $datasIso): array {
        $datasLimpa = [];
        foreach ($datasIso as $d) {
            $iso = normalizarDataIsoHorarioProfessor((string) $d);
            if ($iso !== '') {
                $datasLimpa[$iso] = true;
            }
        }
        if (empty($datasLimpa)) {
            return [];
        }

        $listaDatas = array_keys($datasLimpa);
        $anos = [];
        foreach ($listaDatas as $iso) {
            $anos[(int) substr($iso, 0, 4)] = true;
        }
        $anosLista = array_keys($anos);
        $minAno = min($anosLista);
        $maxAno = max($anosLista);

        $stmt = $pdo->prepare(
            "SELECT dia, mes, ano, descricao
               FROM feriados
              WHERE ano BETWEEN :min_ano AND :max_ano"
        );
        $stmt->execute([':min_ano' => $minAno, ':max_ano' => $maxAno]);

        $mapa = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $dia = (int) $f['dia'];
            $mes = (int) $f['mes'];
            $ano = (int) $f['ano'];
            if (!checkdate($mes, $dia, $ano)) {
                continue;
            }
            $data = sprintf('%04d-%02d-%02d', $ano, $mes, $dia);
            if (isset($datasLimpa[$data])) {
                $desc = trim((string) ($f['descricao'] ?? ''));
                $mapa[$data] = $desc !== '' ? $desc : 'Feriado';
            }
        }
        return $mapa;
    }
}

if (!function_exists('buscarSalaDiscProfHorarioProfessor')) {
    /**
     * Confere se o id de sala_disc_prof existe e devolve periodo e professor.
     * O valor gravado em horario_professor.sala_id é este id.
     */
    function buscarSalaDiscProfHorarioProfessor(PDO $pdo, int $sdpId): array {
        $stmt = $pdo->prepare("SELECT id, periodo, professor FROM sala_disc_prof WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $sdpId]);
        $linha = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$linha) {
            throw new RuntimeException('A sala/disciplina selecionada não existe.');
        }
        return [
            'id'        => (int) $linha['id'],
            'periodo'   => (int) $linha['periodo'],
            'professor' => (int) $linha['professor'],
        ];
    }
}

if (!function_exists('decodificarCombinacoesHorarioProfessor')) {
    /**
     * Recebe o JSON [{dia_semana:1..5, aula_numero:1..6}, ...] e devolve
     * [ 1 => ['1ª Aula', '3ª Aula'], 3 => ['2ª Aula'], ... ] (chave = dia da semana ISO).
     */
    function decodificarCombinacoesHorarioProfessor(string $json): array {
        $itens = json_decode($json, true);
        if (!is_array($itens) || count($itens) === 0) {
            throw new RuntimeException('Adicione ao menos uma combinação de aula e dia da semana.');
        }
        if (count($itens) > 60) {
            throw new RuntimeException('Quantidade de combinações acima do limite (60).');
        }

        $mapa = [];
        foreach ($itens as $item) {
            if (!is_array($item)) {
                throw new RuntimeException('Combinação de aula e dia da semana inválida.');
            }
            $dia = (int) ($item['dia_semana'] ?? 0);
            $num = (int) ($item['aula_numero'] ?? 0);
            if (!isset(HP_DIAS_SEMANA[$dia]) || !isset(HP_AULAS[$num])) {
                throw new RuntimeException('Combinação de aula e dia da semana inválida.');
            }
            if (!isset($mapa[$dia])) {
                $mapa[$dia] = [];
            }
            if (!in_array(HP_AULAS[$num], $mapa[$dia], true)) {
                $mapa[$dia][] = HP_AULAS[$num];
            }
        }
        return $mapa;
    }
}

if (!function_exists('gravarHorariosPeriodoHorarioProfessor')) {
    /**
     * Percorre todas as datas do período. Para cada data cujo dia da semana
     * tem aulas escolhidas, insere uma linha por aula (inclusive em feriados,
     * contabilizando-os para destaque visual no card), ignorando apenas duplicados.
     * Grava em horario_professor.sala_id o id de sala_disc_prof.
     */
    function gravarHorariosPeriodoHorarioProfessor(
        PDO $pdo,
        int $salaDiscProfId,
        string $turno,
        string $situacao,
        array $periodo,
        array $mapaDias
    ): array {
        $feriados = feriadosNoPeriodoHorarioProfessor($pdo, $periodo['inicio'], $periodo['fim']);

        $stmtExiste = $pdo->prepare(
            "SELECT 1 FROM horario_professor
              WHERE sala_id = :sala_id AND aula = :aula AND turno = :turno AND dia = :dia
              LIMIT 1"
        );
        $stmtInsere = $pdo->prepare(
            "INSERT INTO horario_professor (sala_id, aula, turno, dia, situacao)
             VALUES (:sala_id, :aula, :turno, :dia, :situacao)"
        );

        $resumo = ['inseridos' => 0, 'existentes' => 0, 'feriados' => 0];

        $cursor = new DateTime($periodo['inicio']);
        $fim    = new DateTime($periodo['fim']);

        while ($cursor <= $fim) {
            $dataIso   = $cursor->format('Y-m-d');
            $diaSemana = (int) $cursor->format('N'); // 1 = segunda ... 7 = domingo

            if (!empty($mapaDias[$diaSemana])) {
                $ehFeriadoData = isset($feriados[$dataIso]);
                foreach ($mapaDias[$diaSemana] as $aula) {
                    $stmtExiste->execute([
                        ':sala_id' => $salaDiscProfId,
                        ':aula'    => $aula,
                        ':turno'   => $turno,
                        ':dia'     => $dataIso,
                    ]);
                    if ($stmtExiste->fetchColumn()) {
                        $resumo['existentes']++;
                        continue;
                    }

                    $stmtInsere->execute([
                        ':sala_id'  => $salaDiscProfId,
                        ':aula'     => $aula,
                        ':turno'    => $turno,
                        ':dia'      => $dataIso,
                        ':situacao' => $situacao,
                    ]);
                    $resumo['inseridos']++;
                    if ($ehFeriadoData) {
                        $resumo['feriados']++;
                    }
                }
            }

            $cursor->modify('+1 day');
        }

        return $resumo;
    }
}

if (!function_exists('hpIdUsuarioLogadoHorarioProfessor')) {
    /** Id do usuário logado, lido da sessão (aceita as chaves mais comuns). */
    function hpIdUsuarioLogadoHorarioProfessor(): int {
        foreach (['usuario_id', 'id_usuario', 'user_id', 'usuario_logado_id', 'uid', 'id'] as $chave) {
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

if (!function_exists('hpProfessorLogadoHorarioProfessor')) {
    /**
     * Se o usuário logado é professor (usuarios.cargo -> funcoes.cargo contém "professor"),
     * devolve ['id' => ..., 'nome' => ...]. Caso contrário devolve null.
     */
    function hpProfessorLogadoHorarioProfessor(PDO $pdo): ?array {
        $idLogado = hpIdUsuarioLogadoHorarioProfessor();
        if ($idLogado <= 0) {
            return null;
        }
        try {
            $stmt = $pdo->prepare(
                "SELECT u.id, u.nome, f.cargo AS cargo_nome
                   FROM usuarios u
              LEFT JOIN funcoes f ON f.id = u.cargo
                  WHERE u.id = :id
                  LIMIT 1"
            );
            $stmt->execute([':id' => $idLogado]);
            $linha = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$linha) {
                return null;
            }
            $cargo = (string) ($linha['cargo_nome'] ?? '');
            if ($cargo === '' || stripos($cargo, 'professor') === false) {
                return null;
            }
            return ['id' => (int) $linha['id'], 'nome' => trim((string) $linha['nome'])];
        } catch (Throwable $erro) {
            error_log('horario_professor: falha ao identificar usuário logado - ' . $erro->getMessage());
            return null;
        }
    }
}

if (!function_exists('hpBuscarProfessoresHorarioProfessor')) {
    /**
     * 1) Procura em usuarios.nome pelo termo digitado.
     * 2) Pega o cargo (usuarios.cargo -> funcoes.id) e confere se é professor.
     * 3) Confere se o id do usuário existe em sala_disc_prof.professor.
     * Só entra na lista quem passa nos três passos. Os demais são contados
     * apenas para montar uma mensagem clara para o usuário.
     */
    function hpBuscarProfessoresHorarioProfessor(PDO $pdo, string $termo): array {
        $stmt = $pdo->prepare(
            "SELECT u.id,
                    u.nome,
                    f.cargo AS cargo_nome,
                    EXISTS (SELECT 1 FROM sala_disc_prof sdp WHERE sdp.professor = u.id) AS tem_vinculo
               FROM usuarios u
          LEFT JOIN funcoes f ON f.id = u.cargo
              WHERE u.nome LIKE :termo
              ORDER BY u.nome ASC
              LIMIT 200"
        );
        $stmt->execute([':termo' => '%' . addcslashes($termo, '%_\\') . '%']);

        $professores = [];
        $semVinculo  = 0;
        $outros      = 0;

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
            $cargo = (string) ($linha['cargo_nome'] ?? '');

            if ($cargo === '' || stripos($cargo, 'professor') === false) {
                $outros++;
                continue;
            }

            if ((int) $linha['tem_vinculo'] !== 1) {
                $semVinculo++;
                continue;
            }

            if (count($professores) < 15) {
                $professores[] = [
                    'id'   => (int) $linha['id'],
                    'nome' => (string) $linha['nome'],
                ];
            }
        }

        return [
            'itens'           => $professores,
            'sem_vinculo'     => $semVinculo,
            'nao_professores' => $outros,
        ];
    }
}

if (!function_exists('hpListarSalasDoProfessorHorarioProfessor')) {
    /**
     * Linhas de sala_disc_prof do professor.
     * Texto do dropdown: Nome do professor · Disciplina · Sala (gstp).
     * O valor de cada opção é o id de sala_disc_prof, gravado em horario_professor.sala_id.
     */
    function hpListarSalasDoProfessorHorarioProfessor(PDO $pdo, int $professorId): array {
        if ($professorId <= 0) {
            return [];
        }

        $stmt = $pdo->prepare(
            "SELECT sdp.id,
                    sdp.periodo,
                    u.nome        AS professor_nome,
                    d.nome        AS disciplina_nome,
                    sa.id         AS sala_id_real,
                    sa.gstp       AS sala_gstp,
                    sa.turno      AS sala_turno
               FROM sala_disc_prof sdp
         INNER JOIN usuarios u       ON u.id = sdp.professor
          LEFT JOIN disciplinas d    ON d.ID = sdp.disciplina
          LEFT JOIN salas sa         ON sa.id = sdp.sala
              WHERE sdp.professor = :professor
              ORDER BY sdp.ano DESC, sdp.id DESC"
        );
        $stmt->execute([':professor' => $professorId]);

        $lista = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
            $nomeProf = trim((string) ($linha['professor_nome'] ?? ''));
            $disc     = trim((string) ($linha['disciplina_nome'] ?? ''));
            $gstp     = trim((string) ($linha['sala_gstp'] ?? ''));

            if ($gstp === '') {
                $gstp = 'Sala #' . (int) ($linha['sala_id_real'] ?? 0);
            }
            if ($disc === '') {
                $disc = 'Sem disciplina';
            }

            $lista[] = [
                'id'         => (int) $linha['id'],
                'label'      => $nomeProf . ' · ' . $disc . ' · ' . $gstp,
                'periodo_id' => (int) $linha['periodo'],
                'turno'      => (string) ($linha['sala_turno'] ?? ''),
            ];
        }
        return $lista;
    }
}

if (!function_exists('hpResponderAjaxHorarioProfessor')) {
    /** Monta a resposta dos endpoints AJAX do modal (sempre um array para json_encode). */
    function hpResponderAjaxHorarioProfessor(PDO $pdo, ?array $professorLogado = null): array {
        try {
            if (isset($_GET['ajax_professores'])) {
                /* Professor logado não pesquisa: só enxerga as próprias salas */
                if ($professorLogado !== null) {
                    return [
                        'sucesso'  => true,
                        'itens'    => [],
                        'mensagem' => 'A pesquisa de professores não está disponível para o seu perfil.',
                    ];
                }

                $termo = trim((string) ($_GET['q'] ?? ''));

                if (strlen($termo) < 2) {
                    return [
                        'sucesso'  => true,
                        'itens'    => [],
                        'mensagem' => 'Digite pelo menos 2 letras do nome.',
                    ];
                }

                $resultado = hpBuscarProfessoresHorarioProfessor($pdo, $termo);

                $mensagem = '';
                if (empty($resultado['itens'])) {
                    if ($resultado['sem_vinculo'] > 0) {
                        $mensagem = 'Professor encontrado, mas sem sala/disciplina cadastrada em sala_disc_prof.';
                    } elseif ($resultado['nao_professores'] > 0) {
                        $mensagem = 'Usuário(s) encontrado(s) com este nome, mas nenhum tem cargo de professor.';
                    } else {
                        $mensagem = 'Nenhum usuário encontrado com este nome.';
                    }
                }

                return [
                    'sucesso'  => true,
                    'itens'    => $resultado['itens'],
                    'mensagem' => $mensagem,
                ];
            }

            $professorIdSalas = $professorLogado !== null
                ? (int) $professorLogado['id']
                : (int) ($_GET['professor_id'] ?? 0);
            $itens = hpListarSalasDoProfessorHorarioProfessor($pdo, $professorIdSalas);
            return [
                'sucesso'  => true,
                'itens'    => $itens,
                'mensagem' => empty($itens) ? 'Este professor não possui salas/disciplinas cadastradas.' : '',
            ];
        } catch (Throwable $erro) {
            return [
                'sucesso'  => false,
                'erro'     => 'Erro ao consultar o banco: ' . $erro->getMessage(),
                'itens'    => [],
                'mensagem' => '',
            ];
        }
    }
}

if (!function_exists('hpEmitirJsonHorarioProfessor')) {
    /**
     * Envia JSON entre marcadores. Mesmo que o template já tenha impresso
     * HTML antes desta página, o JS extrai somente o trecho entre os marcadores.
     */
    function hpEmitirJsonHorarioProfessor(array $dados): void {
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

/* ==========================================================================
   ENDPOINTS AJAX DO MODAL (pesquisa de professor e salas do professor)
   Ficam aqui, antes de qualquer HTML, para responder somente JSON.
   ========================================================================== */
/* Usuário logado é professor? (null = não é professor, pode pesquisar qualquer professor) */
$professorLogadoHP = hpProfessorLogadoHorarioProfessor($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'GET' && (isset($_GET['ajax_professores']) || isset($_GET['ajax_salas']))) {
    ini_set('display_errors', '0');
    hpEmitirJsonHorarioProfessor(hpResponderAjaxHorarioProfessor($pdo, $professorLogadoHP));
}

$turnosDisponiveis = [
    'Matutino',
    'Vespertino',
    'Noturno',
    'Integral'
];

$situacoesDisponiveis = [
    'Ativo',
    'Inativo'
];

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_horario_professor'])) {
    $acao = trim((string) ($_POST['acao_horario_professor'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Horário inválido para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM horario_professor WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Registro de horário não encontrado.');
            }

            $_SESSION['flash_horario_professor'] = [
                'tipo'   => 'excluido',
                'titulo' => 'Excluído!',
                'texto'  => 'Horário excluído com sucesso!'
            ];

        } elseif ($acao === 'inserir_periodo') {
            /* Inserção em lote: combinações (dia da semana + aula) aplicadas a todas
               as datas do período escolhido (inclusive feriados), ignorando duplicados. */
            $salaDiscProfId = (int) ($_POST['sala_id'] ?? 0);
            $turno          = trim((string) ($_POST['turno'] ?? ''));
            $situacao       = trim((string) ($_POST['situacao'] ?? ''));
            $periodoId      = (int) ($_POST['periodo_id'] ?? 0);

            if ($salaDiscProfId <= 0) {
                throw new RuntimeException('Selecione a sala do professor.');
            }

            if ($turno === '' || mb_strlen($turno, 'UTF-8') > 30) {
                throw new RuntimeException('Selecione o turno do horário.');
            }

            if ($situacao === '' || mb_strlen($situacao, 'UTF-8') > 30) {
                throw new RuntimeException('Selecione a situação do horário.');
            }

            if ($periodoId <= 0) {
                throw new RuntimeException('Selecione o período letivo.');
            }

            $sdp = buscarSalaDiscProfHorarioProfessor($pdo, $salaDiscProfId);
            if ($professorLogadoHP !== null && $sdp['professor'] !== $professorLogadoHP['id']) {
                throw new RuntimeException('Você só pode cadastrar horários para as suas próprias salas.');
            }
            if ($sdp['periodo'] !== $periodoId) {
                throw new RuntimeException('A sala/disciplina escolhida pertence a outro período letivo.');
            }

            $mapaDias = decodificarCombinacoesHorarioProfessor((string) ($_POST['combinacoes_json'] ?? ''));

            $periodoEscolhido = null;
            foreach (listarPeriodosHorarioProfessor($pdo) as $p) {
                if ($p['id'] === $periodoId) {
                    $periodoEscolhido = $p;
                    break;
                }
            }
            if ($periodoEscolhido === null) {
                throw new RuntimeException('O período selecionado não existe.');
            }
            if ($periodoEscolhido['inicio'] > $periodoEscolhido['fim']) {
                throw new RuntimeException('O período selecionado possui data de término anterior ao início.');
            }

            $pdo->beginTransaction();
            $resumo = gravarHorariosPeriodoHorarioProfessor(
                $pdo, $salaDiscProfId, $turno, $situacao, $periodoEscolhido, $mapaDias
            );

            if ($resumo['inseridos'] === 0) {
                throw new RuntimeException(
                    'Nenhum horário foi inserido: todas as datas já estavam cadastradas.'
                );
            }
            $pdo->commit();

            $partes = [$resumo['inseridos'] . ' horário(s) inserido(s).'];
            if ($resumo['feriados'] > 0) {
                $partes[] = $resumo['feriados'] . ' em data de feriado (destacada em vermelho).';
            }
            if ($resumo['existentes'] > 0) {
                $partes[] = $resumo['existentes'] . ' já existia(m) e foi(ram) ignorado(s).';
            }

            $_SESSION['flash_horario_professor'] = [
                'tipo'   => 'toast',
                'titulo' => 'Cadastro realizado',
                'texto'  => implode(' ', $partes)
            ];

        } else {
            $salaDiscProfId = (int) ($_POST['sala_id'] ?? 0);
            $aula           = trim((string) ($_POST['aula'] ?? ''));
            $turno          = trim((string) ($_POST['turno'] ?? ''));
            $dia            = normalizarDataIsoHorarioProfessor((string) ($_POST['dia'] ?? ''));
            $situacao       = trim((string) ($_POST['situacao'] ?? ''));

            if ($salaDiscProfId <= 0) {
                throw new RuntimeException('Selecione a sala do professor.');
            }

            if ($aula === '' || mb_strlen($aula, 'UTF-8') > 30) {
                throw new RuntimeException('Informe a aula (até 30 caracteres).');
            }

            if ($turno === '' || mb_strlen($turno, 'UTF-8') > 30) {
                throw new RuntimeException('Selecione o turno do horário.');
            }

            if ($dia === '') {
                throw new RuntimeException('Informe uma data válida para o dia do horário.');
            }

            if ($situacao === '' || mb_strlen($situacao, 'UTF-8') > 30) {
                throw new RuntimeException('Selecione a situação do horário.');
            }

            $sdp = buscarSalaDiscProfHorarioProfessor($pdo, $salaDiscProfId);
            if ($professorLogadoHP !== null && $sdp['professor'] !== $professorLogadoHP['id']) {
                throw new RuntimeException('Você só pode alterar horários das suas próprias salas.');
            }

            if ($id <= 0) {
                throw new RuntimeException('Use o cadastro por período para inserir novos horários.');
            }

            $pdo->beginTransaction();

            $check = $pdo->prepare("SELECT id FROM horario_professor WHERE id = :id LIMIT 1");
            $check->execute([':id' => $id]);
            if (!$check->fetchColumn()) {
                throw new RuntimeException('Registro de horário não encontrado.');
            }

            $stmt = $pdo->prepare(
                "UPDATE horario_professor
                    SET sala_id = :sala_id,
                        aula = :aula,
                        turno = :turno,
                        dia = :dia,
                        situacao = :situacao
                  WHERE id = :id"
            );
            $stmt->execute([
                ':sala_id'  => $salaDiscProfId,
                ':aula'     => $aula,
                ':turno'    => $turno,
                ':dia'      => $dia,
                ':situacao' => $situacao,
                ':id'       => $id
            ]);

            $pdo->commit();

            $_SESSION['flash_horario_professor'] = [
                'tipo'   => 'toast',
                'titulo' => 'Alteração salva',
                'texto'  => 'Horário alterado com sucesso!'
            ];
        }
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $mensagemErro = $erro->getMessage();
        if ($erro instanceof PDOException) {
            if ($erro->getCode() === '23000' && strpos($mensagemErro, '1451') !== false) {
                $mensagemErro = 'Não é possível excluir este horário pois ele está vinculado a outros registros.';
            } elseif ($erro->getCode() === '23000' && strpos($mensagemErro, '1452') !== false) {
                $mensagemErro = 'A sala/disciplina informada não é válida ou não existe.';
            } elseif (strpos($mensagemErro, '1062') !== false) {
                $mensagemErro = 'Já existe um horário cadastrado com esta combinação.';
            }
        }
        $_SESSION['flash_horario_professor'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $mensagemErro
        ];
    }

    // Mantém busca, turno, dia e página atual ao recarregar via PRG (Post/Redirect/Get)
    $queryRedirect = ['pagina' => 'diario/horario_professor'];
    if (!empty($_GET['busca'])) {
        $queryRedirect['busca'] = trim((string) $_GET['busca']);
    }
    if (!empty($_GET['turno'])) {
        $queryRedirect['turno'] = trim((string) $_GET['turno']);
    }
    $diaRedirect = normalizarDataIsoHorarioProfessor((string) ($_GET['dia'] ?? ''));
    if ($diaRedirect !== '') {
        $queryRedirect['dia'] = $diaRedirect;
    }
    if (!empty($_GET['p']) && (int) $_GET['p'] > 1) {
        $queryRedirect['p'] = (int) $_GET['p'];
    }
    $urlDestino = 'blank.php?' . http_build_query($queryRedirect);

    if (!headers_sent()) {
        header('Location: ' . $urlDestino);
        exit;
    }

    echo '<script>window.location.replace(' . json_encode($urlDestino, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ');</script>';
    return;
}

/* ==========================================================================
   CONSULTA, FILTROS E PAGINAÇÃO (4 CARDS POR LINHA, 2 LINHAS = 8 CARDS POR PÁGINA)
   Busca: sala, série, professor (nome parcial), aula, turno, dia ou situação.
   Filtros: turno (dropdown) e dia (data do calendário YYYY-MM-DD).
   ========================================================================== */
$por_pagina   = 8;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));
$turnoFiltro  = trim((string) ($_GET['turno'] ?? ''));
$diaFiltro    = normalizarDataIsoHorarioProfessor((string) ($_GET['dia'] ?? ''));

$fromHorario = "FROM horario_professor hp
           LEFT JOIN sala_disc_prof sdp ON sdp.id = hp.sala_id
           LEFT JOIN salas sa           ON sa.id = sdp.sala
           LEFT JOIN series se          ON se.id = sa.serie
           LEFT JOIN usuarios u         ON u.id = sdp.professor";

$whereClauses = [];
$params       = [];

if ($busca !== '') {
    $buscaNormalizadaData = normalizarDataIsoHorarioProfessor($busca);
    $termoData = $buscaNormalizadaData !== '' ? $buscaNormalizadaData : $busca;
    $likeTerm  = '%' . addcslashes($busca, '%_\\') . '%';
    $likeData  = '%' . addcslashes($termoData, '%_\\') . '%';

    $colunasBusca = "sa.gstp LIKE :busca_gstp
        OR se.descricao LIKE :busca_serie
        OR u.nome LIKE :busca_prof
        OR hp.aula LIKE :busca_aula
        OR hp.turno LIKE :busca_turno
        OR CAST(hp.dia AS CHAR) LIKE :busca_dia
        OR hp.situacao LIKE :busca_sit";

    if (ctype_digit($busca)) {
        $whereClauses[] = "(hp.id = :busca_id OR " . $colunasBusca . ")";
        $params[':busca_id'] = (int) $busca;
    } else {
        $whereClauses[] = "(" . $colunasBusca . ")";
    }

    foreach (['busca_gstp', 'busca_serie', 'busca_prof', 'busca_aula', 'busca_turno', 'busca_sit'] as $chave) {
        $params[':' . $chave] = $likeTerm;
    }
    $params[':busca_dia'] = $likeData;
}

if ($turnoFiltro !== '') {
    $whereClauses[] = "hp.turno = :turno_filtro";
    $params[':turno_filtro'] = $turnoFiltro;
}

if ($diaFiltro !== '') {
    $whereClauses[] = "hp.dia = :dia_filtro";
    $params[':dia_filtro'] = $diaFiltro;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare("SELECT COUNT(*) " . $fromHorario . $whereSql);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtHorarios = $pdo->prepare(
    "SELECT hp.id,
            hp.sala_id    AS sdp_id,
            hp.aula,
            hp.turno,
            hp.dia,
            hp.situacao,
            sdp.professor AS professor_id,
            sdp.periodo   AS periodo_id,
            u.nome        AS professor_nome,
            sa.gstp       AS sala_gstp,
            sa.turno      AS sala_turno,
            se.descricao  AS serie_descricao
     " . $fromHorario . $whereSql . "
      ORDER BY hp.dia DESC, hp.turno ASC, hp.aula ASC, hp.id ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    if ($chave === ':busca_id') {
        $stmtHorarios->bindValue($chave, (int) $valor, PDO::PARAM_INT);
    } else {
        $stmtHorarios->bindValue($chave, $valor, PDO::PARAM_STR);
    }
}
$stmtHorarios->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtHorarios->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtHorarios->execute();
$listaHorarios = $stmtHorarios->fetchAll(PDO::FETCH_ASSOC);

$datasExibidas = array_map(static fn(array $row): string => (string) ($row['dia'] ?? ''), $listaHorarios);
$feriadosExibidos = mapaFeriadosPorDatasHorarioProfessor($pdo, $datasExibidas);

/* Períodos letivos para o select do modal */
$listaPeriodos = listarPeriodosHorarioProfessor($pdo);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

/* Monta o link de paginação mantendo busca, turno e dia */
$linkPagina = function (int $p) use ($busca, $turnoFiltro, $diaFiltro): string {
    $query = ['pagina' => 'diario/horario_professor', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    if ($turnoFiltro !== '') {
        $query['turno'] = $turnoFiltro;
    }
    if ($diaFiltro !== '') {
        $query['dia'] = $diaFiltro;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/* Renderiza apenas a grade e a paginação para atualização AJAX sem piscar */
$renderizarGradeHorarioProfessor = function () use (
    $listaHorarios,
    $feriadosExibidos,
    $busca,
    $turnoFiltro,
    $diaFiltro,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPagina,
    $janelaInicio,
    $janelaFim
): void {
    if (empty($listaHorarios)): ?>
      <div class="alunos-vazio">
        <?= ($busca !== '' || $turnoFiltro !== '' || $diaFiltro !== '')
            ? 'Nenhum horário encontrado para o filtro informado.'
            : 'Nenhum horário cadastrado.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid hp-grid" id="gridHorarioProfessor">
        <?php foreach ($listaHorarios as $item):
            $idItem        = (int) $item['id'];
            $sdpId         = (int) $item['sdp_id'];
            $professorId   = (int) ($item['professor_id'] ?? 0);
            $professorNome = trim((string) ($item['professor_nome'] ?? ''));
            $aulaItem      = (string) $item['aula'];
            $turnoItem     = (string) $item['turno'];
            $diaIso        = normalizarDataIsoHorarioProfessor((string) ($item['dia'] ?? ''));
            $diaBr         = formatarDataBrHorarioProfessor($diaIso);
            $situacaoItem  = (string) $item['situacao'];

            $descFeriado   = ($diaIso !== '' && isset($feriadosExibidos[$diaIso])) ? $feriadosExibidos[$diaIso] : '';
            $ehFeriadoCard = $descFeriado !== '';

            $gstpSala       = trim((string) ($item['sala_gstp'] ?? ''));
            $serieSala      = trim((string) ($item['serie_descricao'] ?? ''));
            $salaLabel      = $gstpSala !== ''
                ? ($serieSala !== '' ? ($gstpSala . ' · ' . $serieSala) : $gstpSala)
                : ('Sala #' . $sdpId);
            $salaTitulo     = $gstpSala !== '' ? $gstpSala : ('Sala #' . $sdpId);
            $resumoExclusao = $salaTitulo . ' - Aula ' . $aulaItem . ' (' . $diaBr . ')';
        ?>
          <article class="aluno-card hp-card<?= $ehFeriadoCard ? ' hp-card-feriado' : '' ?>">
            <div class="hp-card-topo">
              <span class="hp-id-badge">Registro: <?= $idItem ?></span>
              <span class="hp-tag">
                <i class="ti ti-calendar-event" aria-hidden="true"></i>
                <?= e($diaBr) ?>
              </span>
            </div>

            <div class="hp-corpo">
              <?php if ($ehFeriadoCard): ?>
                <span class="hp-feriado-alerta">
                  <i class="ti ti-alert-triangle" aria-hidden="true"></i>
                  Feriado: <?= e($descFeriado) ?>
                </span>
              <?php endif; ?>
              <p class="hp-sala"><strong><?= e($salaLabel) ?></strong></p>
              <p class="hp-detalhes">Professor: <?= e($professorNome !== '' ? $professorNome : '-') ?></p>
              <p class="hp-detalhes">Aula: <?= e($aulaItem) ?> · Turno: <?= e($turnoItem) ?></p>
              <p class="hp-detalhes">Dia: <?= e($diaBr) ?></p>
              <p class="hp-detalhes">Situação: <?= e($situacaoItem) ?></p>
            </div>

            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações do horário">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idItem ?>"
                      data-sdp_id="<?= $sdpId ?>"
                      data-professor_id="<?= $professorId ?>"
                      data-professor_nome="<?= e($professorNome) ?>"
                      data-aula="<?= e($aulaItem) ?>"
                      data-turno="<?= e($turnoItem) ?>"
                      data-dia="<?= e($diaIso) ?>"
                      data-situacao="<?= e($situacaoItem) ?>"
                      title="Alterar horário" aria-label="Alterar horário">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idItem ?>"
                      data-descricao="<?= e($resumoExclusao) ?>"
                      title="Excluir horário" aria-label="Excluir horário">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de horários">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> registros
          · Página <strong><?= $pagina_atual ?></strong> de <strong><?= $total_paginas ?></strong>
        </span>

        <?php if ($total_paginas > 1): ?>
          <ul>
            <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
              <a href="<?= e($linkPagina(1)) ?>" title="Primeira página" aria-label="Primeira página">
                <i class="ti ti-chevrons-left" aria-hidden="true"></i>
              </a>
            </li>
            <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
              <a href="<?= e($linkPagina(max(1, $pagina_atual - 1))) ?>" title="Página anterior">
                <i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior
              </a>
            </li>

            <?php for ($i = $janelaInicio; $i <= $janelaFim; $i++): ?>
              <li class="<?= $i === $pagina_atual ? 'active' : '' ?>">
                <a href="<?= e($linkPagina($i)) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>

            <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
              <a href="<?= e($linkPagina(min($total_paginas, $pagina_atual + 1))) ?>" title="Próxima página">
                Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i>
              </a>
            </li>
            <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
              <a href="<?= e($linkPagina($total_paginas)) ?>" title="Última página" aria-label="Última página">
                <i class="ti ti-chevrons-right" aria-hidden="true"></i>
              </a>
            </li>
          </ul>
        <?php endif; ?>
      </nav>
    <?php endif;
};

/* Resposta AJAX da grade (busca/filtro/paginação sem recarregar a página) */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    ob_start();
    $renderizarGradeHorarioProfessor();
    $htmlGrade = (string) ob_get_clean();

    hpEmitirJsonHorarioProfessor([
        'sucesso'         => true,
        'html'            => $htmlGrade,
        'total_registros' => $total_registros,
        'pagina_atual'    => $pagina_atual,
        'total_paginas'   => $total_paginas,
    ]);
}

$flash = $_SESSION['flash_horario_professor'] ?? null;
unset($_SESSION['flash_horario_professor']);
?>

<link rel="stylesheet" href="<?= e(assetHorarioProfessor('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetHorarioProfessor('estilos/horario_professor.css')) ?>">
<style>
  .hp-bloco[hidden] { display: none !important; }
  .hp-builder { display: flex; flex-direction: column; gap: 10px; }
  .hp-builder-linha { display: grid; grid-template-columns: 1fr 1fr auto; gap: 10px; align-items: end; }
  .hp-combinacoes { display: flex; flex-wrap: wrap; gap: 8px; min-height: 32px; align-items: center; }
  .hp-chip { display: inline-flex; align-items: center; gap: 6px; padding: 4px 6px 4px 10px;
             border-radius: 999px; background: #e0f2fe; color: #0c4a6e; font-size: .85rem; }
  .hp-chip button { border: 0; background: transparent; cursor: pointer; color: inherit; font-size: 1rem; line-height: 1; }
  .hp-vazio { color: #64748b; font-size: .85rem; }
  .hp-prof-wrap { position: relative; }
  .hp-prof-lista { position: absolute; left: 0; right: 0; top: 100%; z-index: 5; margin-top: 4px;
                   background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; max-height: 220px;
                   overflow-y: auto; box-shadow: 0 8px 20px rgba(15, 23, 42, .12); }
  .hp-prof-lista[hidden] { display: none !important; }
  .hp-prof-item { display: block; width: 100%; text-align: left; padding: 8px 12px; border: 0;
                  background: transparent; cursor: pointer; font-size: .9rem; }
  .hp-prof-item:hover { background: #f1f5f9; }
  .hp-prof-vazio { padding: 8px 12px; color: #64748b; font-size: .85rem; }
  .hp-prof-erro { color: #b91c1c; }
  @media (max-width: 560px) { .hp-builder-linha { grid-template-columns: 1fr; } }
</style>

<?php if ($flash): ?>
<div id="flashHorarioProfessorData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<!-- Caminho (Breadcrumb) -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">horario_professor</span>
</nav>

<section class="card alunos-card">
  <div class="hp-toolbar">
    <div class="hp-toolbar-titulo">
      <div class="card-title">Horário do Professor</div>
      <div class="card-note">Cadastro de aulas por período letivo, turnos, dias da semana e situações por sala</div>
    </div>

    <div class="hp-toolbar-controles">
      <form method="get" action="blank.php" class="hp-busca-form" id="formFiltroHorarioProfessor" role="search">
        <input type="hidden" name="pagina" value="diario/horario_professor">

        <label class="hp-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaHorarioProfessor" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar por sala, professor, aula, data ou situação..." aria-label="Buscar horário por sala, professor, aula, data ou situação">
        </label>

        <label class="hp-select-campo">
          <i class="ti ti-sun-moon" aria-hidden="true"></i>
          <select name="turno" id="selectTurnoFiltroHorarioProfessor" aria-label="Filtrar horários por turno">
            <option value="">Todos os turnos</option>
            <?php foreach ($turnosDisponiveis as $turnoOp): ?>
              <option value="<?= e($turnoOp) ?>" <?= $turnoOp === $turnoFiltro ? 'selected' : '' ?>>
                <?= e($turnoOp) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="hp-data-campo">
          <i class="ti ti-calendar" aria-hidden="true"></i>
          <input type="date" name="dia" id="campoDiaFiltroHorarioProfessor" value="<?= e($diaFiltro) ?>"
                 aria-label="Filtrar horários por dia do calendário">
        </label>

        <?php if ($busca !== '' || $turnoFiltro !== '' || $diaFiltro !== ''): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/horario_professor">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovoHorarioProfessor">
        <i class="ti ti-plus" aria-hidden="true"></i>Novo horário
      </button>
    </div>
  </div>

  <div id="areaResultadosHorarioProfessor">
    <?php $renderizarGradeHorarioProfessor(); ?>
  </div>
</section>

<!-- Formulário oculto para exclusão -->
<form method="post" id="formExcluirHorarioProfessor" hidden>
  <input type="hidden" name="acao_horario_professor" value="excluir">
  <input type="hidden" name="id" id="campoExcluirHorarioProfessorId" value="0">
</form>

<!-- Modal de inserção em lote por período / alteração de horário -->
<div class="aluno-overlay" id="modalHorarioProfessor" role="dialog" aria-modal="true" aria-labelledby="modalHorarioProfessorTitulo" hidden
     <?php if ($professorLogadoHP !== null): ?>data-prof-fixo-id="<?= (int) $professorLogadoHP['id'] ?>" data-prof-fixo-nome="<?= e($professorLogadoHP['nome']) ?>"<?php endif; ?>>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formHorarioProfessor" novalidate>
      <input type="hidden" name="acao_horario_professor" id="campoAcaoHorarioProfessor" value="inserir_periodo">
      <input type="hidden" name="id" id="campoIdHorarioProfessor" value="0">
      <input type="hidden" name="combinacoes_json" id="campoCombinacoesJsonHorarioProfessor" value="[]">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-calendar-event" aria-hidden="true"></i>
          <span id="modalHorarioProfessorTitulo">Novo horário</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <!-- Pesquisa do professor (somente se o usuário logado NÃO for professor).
             Professor logado: campo travado com o próprio nome e salas já carregadas. -->
        <div class="aluno-campo hp-prof-wrap">
          <label for="campoBuscaProfessorHorarioProfessor">Professor *</label>
          <input type="text" class="aluno-input" id="campoBuscaProfessorHorarioProfessor"
                 placeholder="Digite pelo menos 2 letras do nome..." autocomplete="off"
                 <?php if ($professorLogadoHP !== null): ?>value="<?= e($professorLogadoHP['nome']) ?>" readonly<?php endif; ?>>
          <div class="hp-prof-lista" id="listaProfessoresHorarioProfessor" hidden></div>
        </div>

        <!-- Dropdown: Professor · Disciplina · Sala (valor = id de sala_disc_prof) -->
        <div class="aluno-campo">
          <label for="selectSalaHorarioProfessor">Sala / disciplina *</label>
          <select class="aluno-input" id="selectSalaHorarioProfessor" name="sala_id">
            <option value="">Pesquise e selecione um professor acima...</option>
          </select>
        </div>

        <div class="hp-linha-dupla">
          <div class="aluno-campo">
            <label for="selectTurnoHorarioProfessor">Turno *</label>
            <select class="aluno-input" id="selectTurnoHorarioProfessor" name="turno">
              <option value="">Selecione...</option>
              <?php foreach ($turnosDisponiveis as $turnoForm): ?>
                <option value="<?= e($turnoForm) ?>"><?= e($turnoForm) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="aluno-campo">
            <label for="selectSituacaoHorarioProfessor">Situação *</label>
            <select class="aluno-input" id="selectSituacaoHorarioProfessor" name="situacao">
              <?php foreach ($situacoesDisponiveis as $sitForm): ?>
                <option value="<?= e($sitForm) ?>"><?= e($sitForm) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <!-- Bloco: inserção em lote por período -->
        <div class="hp-bloco" id="blocoInserirHorarioProfessor">
          <div class="aluno-campo">
            <label for="selectPeriodoHorarioProfessor">Período letivo *</label>
            <select class="aluno-input" id="selectPeriodoHorarioProfessor" name="periodo_id">
              <option value="">Selecione o período...</option>
              <?php foreach ($listaPeriodos as $per): ?>
                <option value="<?= (int) $per['id'] ?>">
                  <?= e($per['sigla']) ?> - <?= e($per['descricao']) ?>
                  (<?= e(formatarDataBrHorarioProfessor($per['inicio'])) ?> a <?= e(formatarDataBrHorarioProfessor($per['fim'])) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="aluno-campo">
            <label>Aulas do horário *</label>
            <div class="hp-builder">
              <div class="hp-builder-linha">
                <div>
                  <label for="selectAulaNumHorarioProfessor">Aula</label>
                  <select class="aluno-input" id="selectAulaNumHorarioProfessor">
                    <option value="">Selecione...</option>
                    <?php foreach (HP_AULAS as $num => $rotulo): ?>
                      <option value="<?= $num ?>"><?= e($rotulo) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div>
                  <label for="selectDiaSemanaHorarioProfessor">Dia da semana</label>
                  <select class="aluno-input" id="selectDiaSemanaHorarioProfessor">
                    <option value="">Selecione...</option>
                    <?php foreach (HP_DIAS_SEMANA as $num => $rotulo): ?>
                      <option value="<?= $num ?>"><?= e($rotulo) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <button type="button" class="btn-ghost" id="btnAdicionarCombinacaoHorarioProfessor">
                  <i class="ti ti-plus" aria-hidden="true"></i>Adicionar
                </button>
              </div>
              <div class="hp-combinacoes" id="listaCombinacoesHorarioProfessor" aria-live="polite"></div>
            </div>
          </div>

          <span class="hp-ajuda">Datas de feriado do período também são gravadas e ficam destacadas em vermelho no card. Registros já existentes não são duplicados.</span>
        </div>

        <!-- Bloco: alteração de um horário existente -->
        <div class="hp-bloco" id="blocoAlterarHorarioProfessor" hidden>
          <div class="hp-linha-dupla">
            <div class="aluno-campo">
              <label for="campoAulaHorarioProfessor">Aula *</label>
              <input type="text" class="aluno-input" id="campoAulaHorarioProfessor" name="aula"
                     maxlength="30" placeholder="Ex: 1ª Aula">
            </div>

            <div class="aluno-campo">
              <label for="campoDiaHorarioProfessor">Dia *</label>
              <input type="date" class="aluno-input" id="campoDiaHorarioProfessor" name="dia">
            </div>
          </div>
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarHorarioProfessor">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetHorarioProfessor('scripts/horario_professor.js')) ?>"></script>