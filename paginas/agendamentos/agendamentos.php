<?php
/**
 * PRISMA - Agendamentos
 * Caminho: /prisma/paginas/agendamentos/agendamentos.php (blank.php?pagina=agendamentos/agendamentos)
 * Tabelas: agendamentos (id, usuarioId, recursoId, aulaId, dta, programa, link, observacao),
 *          usuarios (id, codigo, nome), recursos (id, nome, tipo), aulas (id, turno, ordem, inicio, termino)
 * O turno não é gravado em agendamentos: ele vem da aula (aulas.turno).
 * Novo agendamento: até 5 dias por envio, cada dia com turno e aulas próprias.
 * Todos os dias/aulas são gravados de uma vez, com o mesmo recurso, programa, link e observação.
 * Exclusão: confirmação em SweetAlert informando o dia, a aula e o horário (padrão de Alunos).
 * Sucesso (inclusão, alteração e exclusão) é exibido em toast; erros em popup.
 * Filtro de data: começa com o dia atual; campo vazio = todas as datas.
 * Foto do usuário: /prisma/uploads/usuarios/{codigo}.{png|bmp|jpeg|jpg|webp}
 * Regra: alterar e excluir só são permitidos para o próprio usuário logado.
 * Sessão: $_SESSION['usuario_id']
 * Incluído pelo template.php: $pdo, e() e asset() já estão disponíveis.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isAjaxAgd = isset($_GET['ajax']) && $_GET['ajax'] === '1';

/* Caso seja chamada direta via AJAX (sem passar pelo template.php), carrega conexão e helpers */
if (!isset($pdo) && $isAjaxAgd) {
    $possiveisConexoes = [
        dirname(__DIR__, 2) . '/config/conexao.php',
        dirname(__DIR__, 2) . '/config/database.php',
        dirname(__DIR__, 2) . '/includes/conexao.php',
        dirname(__DIR__, 2) . '/conexao.php',
    ];
    foreach ($possiveisConexoes as $arqConexao) {
        if (is_file($arqConexao)) {
            require_once $arqConexao;
            break;
        }
    }
}

if (!isset($pdo)) {
    if ($isAjaxAgd) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'ok'     => false,
            'titulo' => 'Erro!',
            'texto'  => 'Não foi possível conectar ao banco de dados.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('asset')) {
    function asset(string $caminho): string {
        return ltrim($caminho, '/');
    }
}

$turnosAgd   = ['Matutino', 'Vespertino', 'Noturno'];
$linkPadrao  = 'Sem link específico';
$iconesTurno = ['Matutino' => 'ti-sun', 'Vespertino' => 'ti-sunset-2', 'Noturno' => 'ti-moon'];
$hojeIso     = date('Y-m-d');
$maxDiasAgd  = 5;

if (!function_exists('dataBrAgendamento')) {
    function dataBrAgendamento(string $ymd): string {
        $d = DateTime::createFromFormat('Y-m-d', $ymd);
        return $d ? $d->format('d/m/Y') : $ymd;
    }
}

if (!function_exists('dataValidaAgendamento')) {
    function dataValidaAgendamento(string $data): bool {
        $obj = DateTime::createFromFormat('Y-m-d', $data);
        return (bool) $obj && $obj->format('Y-m-d') === $data;
    }
}

if (!function_exists('pluralAgd')) {
    function pluralAgd(int $n, string $um, string $varios): string {
        return $n . ' ' . ($n === 1 ? $um : $varios);
    }
}

/**
 * Identifica se o primeiro nome é feminino ou masculino.
 * Regra: nomes terminados em "a" são considerados femininos, exceto
 * alguns nomes masculinos comuns que terminam em "a".
 */
if (!function_exists('generoPorNome')) {
    function generoPorNome(string $nomeCompleto): string {
        $partes       = preg_split('/\s+/', trim($nomeCompleto));
        $primeiro     = mb_strtolower($partes[0] ?? '', 'UTF-8');
        $excecoesMasc = ['luca', 'lucca', 'joshua', 'elias', 'josé', 'jose', 'matheus', 'thomas', 'nicolas', 'jonas'];

        if ($primeiro === '') {
            return 'masculino';
        }
        if (in_array($primeiro, $excecoesMasc, true)) {
            return 'masculino';
        }
        return mb_substr($primeiro, -1, null, 'UTF-8') === 'a' ? 'feminino' : 'masculino';
    }
}

/**
 * Recupera dados do usuário logado na sessão (id, codigo e nome).
 */
if (!function_exists('usuarioSessaoAgendamento')) {
    function usuarioSessaoAgendamento(PDO $pdo): array {
        $idSessao = (int) (
            $_SESSION['usuario_id']
            ?? $_SESSION['usuarioId']
            ?? $_SESSION['id_usuario']
            ?? $_SESSION['user_id']
            ?? $_SESSION['usuario']['id']
            ?? $_SESSION['id']
            ?? 0
        );

        if ($idSessao <= 0) {
            return [
                'id'     => 0,
                'codigo' => '',
                'nome'   => trim((string) ($_SESSION['usuario_nome'] ?? 'Usuário')),
            ];
        }

        $stmt = $pdo->prepare("SELECT id, codigo, nome FROM usuarios WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $idSessao]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'id'     => (int) ($row['id'] ?? $idSessao),
            'codigo' => trim((string) ($row['codigo'] ?? '')),
            'nome'   => trim((string) ($row['nome'] ?? ($_SESSION['usuario_nome'] ?? 'Usuário'))),
        ];
    }
}

/**
 * Retorna a URL da foto do usuário pelo código (/prisma/uploads/usuarios/{codigo}.{ext}).
 * Extensões permitidas: png, bmp, jpeg, jpg, webp.
 * Se não existir, retorna a imagem padrão conforme o gênero estimado pelo nome.
 */
if (!function_exists('fotoUsuarioPorCodigo')) {
    function fotoUsuarioPorCodigo(string $codigoUsuario, string $nome, string $raiz): string {
        $codigoLimpo = preg_replace('/[^a-zA-Z0-9._-]/', '', trim($codigoUsuario));
        $extensoes   = ['png', 'bmp', 'jpeg', 'jpg', 'webp'];

        if ($codigoLimpo !== '') {
            $pastaRelativa = 'uploads/usuarios/';
            $pastasFisicas = array_unique(array_filter([
                $raiz !== '' ? $raiz . '/prisma/' . $pastaRelativa : '',
                str_replace('\\', '/', dirname(__DIR__, 2)) . '/' . $pastaRelativa,
            ]));

            foreach ($pastasFisicas as $pastaAbsoluta) {
                if (!is_dir($pastaAbsoluta)) {
                    continue;
                }
                foreach ($extensoes as $ext) {
                    foreach ([$ext, strtoupper($ext)] as $extVariacao) {
                        $nomeArquivo = $codigoLimpo . '.' . $extVariacao;
                        $caminhoFull = $pastaAbsoluta . $nomeArquivo;

                        if (is_file($caminhoFull)) {
                            return $pastaRelativa . rawurlencode($nomeArquivo) . '?v=' . filemtime($caminhoFull);
                        }
                    }
                }
            }
        }

        return asset(generoPorNome($nome) === 'feminino'
            ? 'imagens/imgSemFeminino.jpg'
            : 'imagens/imgSemMasculino.jpg');
    }
}

/**
 * Consulta ocupações atuais e futuras: [data => [ ['id' => agendamento, 'aula_id' => aula], ... ]]
 */
if (!function_exists('carregarOcupacoesAgendamento')) {
    function carregarOcupacoesAgendamento(PDO $pdo): array {
        $ocupacoes = [];
        $stmtOcup  = $pdo->query(
            "SELECT id, aulaId, DATE_FORMAT(dta, '%Y-%m-%d') AS data
               FROM agendamentos
              WHERE dta >= CURDATE()"
        );
        foreach ($stmtOcup->fetchAll(PDO::FETCH_ASSOC) as $linhaOcup) {
            $ocupacoes[$linhaOcup['data']][] = [
                'id'      => (int) $linhaOcup['id'],
                'aula_id' => (int) $linhaOcup['aulaId']
            ];
        }
        return $ocupacoes;
    }
}

/**
 * Monta e renderiza a grade de cards e a paginação (usado tanto no load inicial quanto via AJAX).
 */
if (!function_exists('consultarERenderizarAgendamentos')) {
    function consultarERenderizarAgendamentos(PDO $pdo, array $ctx): array {
        $turnosAgd     = $ctx['turnosAgd'];
        $iconesTurno   = $ctx['iconesTurno'];
        $hojeIso       = $ctx['hojeIso'];
        $usuarioId     = $ctx['usuarioId'];
        $codigoUsuario = $ctx['codigoUsuario'];
        $nomeUsuario   = $ctx['nomeUsuario'];
        $raiz          = $ctx['raiz'];

        $busca        = trim((string) ($_GET['busca'] ?? ''));
        $filtroTurno  = trim((string) ($_GET['turno'] ?? ''));
        $pagina_atual = max(1, (int) ($_GET['p'] ?? 1));

        if (array_key_exists('data', $_GET)) {
            $dataFiltro = trim((string) $_GET['data']);
            if ($dataFiltro !== '' && !dataValidaAgendamento($dataFiltro)) {
                $dataFiltro = $hojeIso;
            }
        } else {
            $dataFiltro = $hojeIso;
        }

        $por_pagina   = 8;
        $whereClauses = [];
        $params       = [];

        if ($busca !== '') {
            $termo = '%' . addcslashes($busca, '%_\\') . '%';
            $whereClauses[] = "(r.nome LIKE :busca_recurso OR g.programa LIKE :busca_programa)";
            $params[':busca_recurso']  = $termo;
            $params[':busca_programa'] = $termo;
        }

        if ($dataFiltro !== '') {
            $whereClauses[] = "g.dta = :dta";
            $params[':dta'] = $dataFiltro;
        }

        if ($filtroTurno !== '' && in_array($filtroTurno, $turnosAgd, true)) {
            $whereClauses[] = "a.turno = :turno";
            $params[':turno'] = $filtroTurno;
        }

        $whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

        $fromSql = " FROM agendamentos g
                       JOIN recursos r ON r.id = g.recursoId
                       JOIN aulas a ON a.id = g.aulaId
                       LEFT JOIN usuarios u ON u.id = g.usuarioId";

        $stmtTotal = $pdo->prepare("SELECT COUNT(*)" . $fromSql . $whereSql);
        $stmtTotal->execute($params);
        $total_registros = (int) $stmtTotal->fetchColumn();

        $total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
        $pagina_atual  = min($pagina_atual, $total_paginas);
        $offset        = ($pagina_atual - 1) * $por_pagina;

        $stmtLista = $pdo->prepare(
            "SELECT g.id, g.usuarioId, g.recursoId, g.aulaId, g.dta, g.programa, g.link, g.observacao,
                    r.nome AS recurso_nome, r.tipo AS recurso_tipo,
                    a.turno, a.ordem, a.inicio, a.termino,
                    u.codigo AS usuario_codigo,
                    u.nome AS usuario_nome"
            . $fromSql . $whereSql . "
              ORDER BY g.dta DESC,
                       FIELD(a.turno, 'Matutino', 'Vespertino', 'Noturno') ASC,
                       a.ordem ASC
              LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $chave => $valor) {
            $stmtLista->bindValue($chave, $valor);
        }
        $stmtLista->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
        $stmtLista->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmtLista->execute();
        $listaAgendamentos = $stmtLista->fetchAll(PDO::FETCH_ASSOC);

        $inicioItem = $total_registros > 0 ? $offset + 1 : 0;
        $fimItem    = min($offset + $por_pagina, $total_registros);

        $linkPagina = function (int $p) use ($busca, $filtroTurno, $dataFiltro): string {
            $query = ['pagina' => 'agendamentos/agendamentos', 'p' => $p, 'data' => $dataFiltro];
            if ($busca !== '') {
                $query['busca'] = $busca;
            }
            if ($filtroTurno !== '') {
                $query['turno'] = $filtroTurno;
            }
            return 'blank.php?' . http_build_query($query);
        };

        $janelaInicio   = max(1, $pagina_atual - 2);
        $janelaFim      = min($total_paginas, $pagina_atual + 2);
        $temFiltroAtivo = $busca !== '' || $filtroTurno !== '' || $dataFiltro !== $hojeIso;

        ob_start();
        ?>
        <?php if (empty($listaAgendamentos)): ?>
          <div class="alunos-vazio">
            <?= $temFiltroAtivo
                ? 'Nenhum agendamento encontrado para os filtros informados.'
                : 'Nenhum agendamento cadastrado para hoje.' ?>
          </div>
        <?php else: ?>
          <div class="alunos-grid" id="gridAgendamentos">
            <?php foreach ($listaAgendamentos as $ag):
                $idAg          = (int) $ag['id'];
                $souDono       = (int) $ag['usuarioId'] === $usuarioId;
                $iconeTurno    = $iconesTurno[$ag['turno']] ?? 'ti-clock';
                $inicioCurto   = substr((string) $ag['inicio'], 0, 5);
                $terminoCurto  = substr((string) $ag['termino'], 0, 5);
                $linkAg        = (string) $ag['link'];
                $linkEhUrl     = (bool) preg_match('#^https?://#i', $linkAg);
                $obsAg         = trim((string) $ag['observacao']);
                $diaAg         = dataBrAgendamento((string) $ag['dta']);
                $horarioAg     = 'Aula ' . (int) $ag['ordem'] . ' (' . $inicioCurto . ' – ' . $terminoCurto . ')';
                $nomeAgendou   = trim((string) ($ag['usuario_nome'] ?? '')) !== ''
                    ? (string) $ag['usuario_nome']
                    : ($souDono ? $nomeUsuario : 'Usuário');
                $codigoAgendou = trim((string) ($ag['usuario_codigo'] ?? '')) !== ''
                    ? (string) $ag['usuario_codigo']
                    : ($souDono ? $codigoUsuario : '');
                $srcFotoAg     = fotoUsuarioPorCodigo($codigoAgendou, $nomeAgendou, $raiz);
            ?>
              <article class="aluno-card">
                <div class="agd-card-topo">
                  <span class="agd-data-badge"><?= e($diaAg) ?></span>
                  <span class="agd-tag">
                    <i class="ti <?= e($iconeTurno) ?>" aria-hidden="true"></i>
                    <?= e($ag['turno']) ?>
                  </span>
                </div>

                <div class="agd-avatar-bloco">
                  <img class="agd-avatar" src="<?= e($srcFotoAg) ?>" alt="Foto de <?= e($nomeAgendou) ?>">
                  <div class="agd-topo-meta">
                    <span class="agd-aula-info">Aula <?= (int) $ag['ordem'] ?> · <?= e($inicioCurto) ?> – <?= e($terminoCurto) ?></span>
                    <h4 class="aluno-card-nome" title="<?= e($ag['recurso_nome']) ?>"><?= e($ag['recurso_nome']) ?></h4>
                    <div class="agd-por" title="<?= e($nomeAgendou) ?>"><?= e($nomeAgendou) ?></div>
                  </div>
                </div>

                <ul class="agd-detalhes">
                  <li><strong>Programa:</strong> <?= e($ag['programa']) ?></li>
                  <li>
                    <strong>Link:</strong>
                    <?php if ($linkEhUrl): ?>
                      <a href="<?= e($linkAg) ?>" target="_blank" rel="noopener noreferrer"><?= e($linkAg) ?></a>
                    <?php else: ?>
                      <?= e($linkAg) ?>
                    <?php endif; ?>
                  </li>
                  <li class="agd-obs"><strong>Obs.:</strong> <?= $obsAg !== '' ? e($obsAg) : 'Sem observação.' ?></li>
                </ul>

                <?php if ($souDono): ?>
                  <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações do agendamento">
                    <button type="button" class="aluno-acao-btn"
                            data-acao="alterar"
                            data-id="<?= $idAg ?>"
                            data-recurso="<?= (int) $ag['recursoId'] ?>"
                            data-turno="<?= e($ag['turno']) ?>"
                            data-data="<?= e((string) $ag['dta']) ?>"
                            data-aula="<?= (int) $ag['aulaId'] ?>"
                            data-programa="<?= e($ag['programa']) ?>"
                            data-link="<?= e($linkAg) ?>"
                            data-observacao="<?= e($obsAg) ?>"
                            title="Alterar agendamento" aria-label="Alterar agendamento">
                      <i class="ti ti-pencil" aria-hidden="true"></i>
                    </button>
                    <button type="button" class="aluno-acao-btn excluir"
                            data-acao="excluir"
                            data-id="<?= $idAg ?>"
                            data-nome="<?= e($ag['recurso_nome']) ?>"
                            data-dia="<?= e($diaAg) ?>"
                            data-horario="<?= e($horarioAg) ?>"
                            title="Excluir agendamento" aria-label="Excluir agendamento">
                      <i class="ti ti-trash" aria-hidden="true"></i>
                    </button>
                  </div>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($total_registros > 0): ?>
          <nav class="paginacao-alunos" aria-label="Paginação de agendamentos">
            <span>
              Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> agendamentos
              · Página <strong><?= $pagina_atual ?></strong> de <strong><?= $total_paginas ?></strong>
            </span>

            <?php if ($total_paginas > 1): ?>
              <ul>
                <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
                  <a href="<?= e($linkPagina(1)) ?>" data-pagina="1" title="Primeira página" aria-label="Primeira página">
                    <i class="ti ti-chevrons-left" aria-hidden="true"></i>
                  </a>
                </li>
                <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
                  <a href="<?= e($linkPagina(max(1, $pagina_atual - 1))) ?>" data-pagina="<?= max(1, $pagina_atual - 1) ?>" title="Página anterior">
                    <i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior
                  </a>
                </li>

                <?php for ($i = $janelaInicio; $i <= $janelaFim; $i++): ?>
                  <li class="<?= $i === $pagina_atual ? 'active' : '' ?>">
                    <a href="<?= e($linkPagina($i)) ?>" data-pagina="<?= $i ?>"><?= $i ?></a>
                  </li>
                <?php endfor; ?>

                <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
                  <a href="<?= e($linkPagina(min($total_paginas, $pagina_atual + 1))) ?>" data-pagina="<?= min($total_paginas, $pagina_atual + 1) ?>" title="Próxima página">
                    Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i>
                  </a>
                </li>
                <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
                  <a href="<?= e($linkPagina($total_paginas)) ?>" data-pagina="<?= $total_paginas ?>" title="Última página" aria-label="Última página">
                    <i class="ti ti-chevrons-right" aria-hidden="true"></i>
                  </a>
                </li>
              </ul>
            <?php endif; ?>
          </nav>
        <?php endif; ?>
        <?php
        $html = ob_get_clean();

        return [
            'html'           => $html,
            'busca'          => $busca,
            'filtroTurno'    => $filtroTurno,
            'dataFiltro'     => $dataFiltro,
            'paginaAtual'    => $pagina_atual,
            'temFiltroAtivo' => $temFiltroAtivo,
        ];
    }
}

$raiz          = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$sessaoUsuario = usuarioSessaoAgendamento($pdo);

/* ==========================================================================
   USUÁRIO LOGADO (codigo, nome e foto)
   ========================================================================== */
$usuarioId      = (int) $sessaoUsuario['id'];
$codigoUsuario  = (string) $sessaoUsuario['codigo'];
$nomeUsuario    = (string) ($sessaoUsuario['nome'] !== '' ? $sessaoUsuario['nome'] : 'Usuário');
$srcFotoUsuario = fotoUsuarioPorCodigo($codigoUsuario, $nomeUsuario, $raiz);

$contextoRender = [
    'turnosAgd'     => $turnosAgd,
    'iconesTurno'   => $iconesTurno,
    'hojeIso'       => $hojeIso,
    'usuarioId'     => $usuarioId,
    'codigoUsuario' => $codigoUsuario,
    'nomeUsuario'   => $nomeUsuario,
    'raiz'          => $raiz,
];

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_agendamento'])) {
    $acao      = trim((string) ($_POST['acao_agendamento'] ?? ''));
    $id        = (int) ($_POST['id'] ?? 0);
    $sucessoOp = false;
    $tituloMsg = '';
    $textoMsg  = '';

    try {
        if ($usuarioId <= 0) {
            throw new RuntimeException('Sessão expirada. Faça login novamente.');
        }

        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Agendamento inválido para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM agendamentos WHERE id = :id AND usuarioId = :usuario");
            $stmtDel->execute([':id' => $id, ':usuario' => $usuarioId]);
            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Agendamento não encontrado ou não pertence a você.');
            }

            $sucessoOp = true;
            $tituloMsg = 'Excluído!';
            $textoMsg  = 'Agendamento excluído com sucesso!';
        } else {
            $recursoId  = (int) ($_POST['recurso_id'] ?? 0);
            $programa   = trim((string) ($_POST['programa'] ?? ''));
            $link       = trim((string) ($_POST['link'] ?? ''));
            $observacao = trim((string) ($_POST['observacao'] ?? ''));

            if ($link === '') {
                $link = $linkPadrao;
            }

            if ($recursoId <= 0) {
                throw new RuntimeException('Selecione o recurso.');
            }
            $stmtRec = $pdo->prepare("SELECT id FROM recursos WHERE id = :id LIMIT 1");
            $stmtRec->execute([':id' => $recursoId]);
            if (!$stmtRec->fetchColumn()) {
                throw new RuntimeException('Recurso inválido.');
            }

            if ($programa === '' || mb_strlen($programa, 'UTF-8') > 150) {
                throw new RuntimeException('Informe o programa (até 150 caracteres).');
            }
            if (mb_strlen($link, 'UTF-8') > 255) {
                throw new RuntimeException('O link deve ter no máximo 255 caracteres.');
            }
            if (mb_strlen($observacao, 'UTF-8') > 1000) {
                throw new RuntimeException('A observação deve ter no máximo 1000 caracteres.');
            }

            $listaDias = [];

            if ($id > 0) {
                $turno = trim((string) ($_POST['turno'] ?? ''));
                $data  = trim((string) ($_POST['data'] ?? ''));

                $aulasEdicao = [];
                foreach ((array) ($_POST['aula_id'] ?? []) as $valorAula) {
                    $valorAula = (int) $valorAula;
                    if ($valorAula > 0 && !in_array($valorAula, $aulasEdicao, true)) {
                        $aulasEdicao[] = $valorAula;
                    }
                }

                if (!in_array($turno, $turnosAgd, true)) {
                    throw new RuntimeException('Selecione um turno válido.');
                }
                if (!dataValidaAgendamento($data)) {
                    throw new RuntimeException('Informe uma data válida.');
                }
                if ($data < $hojeIso) {
                    throw new RuntimeException('Não é possível agendar em datas passadas.');
                }
                if (count($aulasEdicao) !== 1) {
                    throw new RuntimeException('Na alteração, selecione apenas uma aula.');
                }

                $listaDias[] = ['data' => $data, 'turno' => $turno, 'aulas' => $aulasEdicao];
            } else {
                $decodificado = json_decode((string) ($_POST['dias_json'] ?? ''), true);
                if (!is_array($decodificado) || count($decodificado) === 0) {
                    throw new RuntimeException('Adicione pelo menos um dia com aulas à lista.');
                }
                if (count($decodificado) > $maxDiasAgd) {
                    throw new RuntimeException('Você pode agendar no máximo ' . $maxDiasAgd . ' dias por vez.');
                }

                $datasUsadas = [];
                foreach ($decodificado as $item) {
                    if (!is_array($item)) {
                        throw new RuntimeException('Dados de dias inválidos.');
                    }

                    $dData  = trim((string) ($item['data'] ?? ''));
                    $dTurno = trim((string) ($item['turno'] ?? ''));

                    $dAulas = [];
                    foreach ((array) ($item['aulas'] ?? []) as $valorAula) {
                        $valorAula = (int) $valorAula;
                        if ($valorAula > 0 && !in_array($valorAula, $dAulas, true)) {
                            $dAulas[] = $valorAula;
                        }
                    }

                    if (!dataValidaAgendamento($dData)) {
                        throw new RuntimeException('Informe uma data válida em cada dia.');
                    }
                    if ($dData < $hojeIso) {
                        throw new RuntimeException('Não é possível agendar em datas passadas.');
                    }
                    if (in_array($dData, $datasUsadas, true)) {
                        throw new RuntimeException('Há dias repetidos na lista. Remova a repetição e tente novamente.');
                    }
                    if (!in_array($dTurno, $turnosAgd, true)) {
                        throw new RuntimeException('Selecione um turno válido em cada dia.');
                    }
                    if (count($dAulas) === 0) {
                        throw new RuntimeException('Cada dia precisa ter pelo menos uma aula.');
                    }

                    $datasUsadas[] = $dData;
                    $listaDias[]   = ['data' => $dData, 'turno' => $dTurno, 'aulas' => $dAulas];
                }
            }

            $stmtAula = $pdo->prepare("SELECT id, turno FROM aulas WHERE id = :id LIMIT 1");
            foreach ($listaDias as $dia) {
                foreach ($dia['aulas'] as $aulaVerificar) {
                    $stmtAula->execute([':id' => $aulaVerificar]);
                    $aulaEncontrada = $stmtAula->fetch(PDO::FETCH_ASSOC);
                    if (!$aulaEncontrada || $aulaEncontrada['turno'] !== $dia['turno']) {
                        throw new RuntimeException('Uma das aulas selecionadas não pertence ao turno escolhido.');
                    }
                }
            }

            $pdo->beginTransaction();

            $checkConflito = $pdo->prepare(
                "SELECT id FROM agendamentos
                  WHERE dta = :dta AND aulaId = :aula AND id <> :id LIMIT 1"
            );
            foreach ($listaDias as $dia) {
                foreach ($dia['aulas'] as $aulaVerificar) {
                    $checkConflito->execute([':dta' => $dia['data'], ':aula' => $aulaVerificar, ':id' => $id]);
                    if ($checkConflito->fetchColumn()) {
                        throw new RuntimeException(
                            'Uma das aulas selecionadas já está agendada para ' . dataBrAgendamento($dia['data'])
                            . '. Nenhum agendamento foi gravado.'
                        );
                    }
                }
            }

            if ($id > 0) {
                $checkDono = $pdo->prepare("SELECT id FROM agendamentos WHERE id = :id AND usuarioId = :usuario LIMIT 1");
                $checkDono->execute([':id' => $id, ':usuario' => $usuarioId]);
                if (!$checkDono->fetchColumn()) {
                    throw new RuntimeException('Agendamento não encontrado ou não pertence a você.');
                }

                $dia = $listaDias[0];
                $stmt = $pdo->prepare(
                    "UPDATE agendamentos
                        SET recursoId = :recurso, dta = :dta, aulaId = :aula,
                            programa = :programa, link = :link, observacao = :observacao
                      WHERE id = :id AND usuarioId = :usuario"
                );
                $stmt->execute([
                    ':recurso'    => $recursoId,
                    ':dta'        => $dia['data'],
                    ':aula'       => $dia['aulas'][0],
                    ':programa'   => $programa,
                    ':link'       => $link,
                    ':observacao' => $observacao,
                    ':id'         => $id,
                    ':usuario'    => $usuarioId
                ]);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Agendamento alterado com sucesso!';
            } else {
                $stmtInsert = $pdo->prepare(
                    "INSERT INTO agendamentos
                        (usuarioId, recursoId, aulaId, dta, programa, link, observacao)
                     VALUES
                        (:usuario, :recurso, :aula, :dta, :programa, :link, :observacao)"
                );

                $totalDias  = 0;
                $totalAulas = 0;
                foreach ($listaDias as $dia) {
                    $totalDias++;
                    foreach ($dia['aulas'] as $aulaGravar) {
                        $stmtInsert->execute([
                            ':usuario'    => $usuarioId,
                            ':recurso'    => $recursoId,
                            ':aula'       => $aulaGravar,
                            ':dta'        => $dia['data'],
                            ':programa'   => $programa,
                            ':link'       => $link,
                            ':observacao' => $observacao
                        ]);
                        $totalAulas++;
                    }
                }

                $tituloMsg = 'Cadastro concluído';
                $textoMsg  = 'Cadastrado um total de '
                    . pluralAgd($totalDias, 'dia', 'dias') . ' e '
                    . pluralAgd($totalAulas, 'aula', 'aulas') . '!';
            }

            $pdo->commit();
            $sucessoOp = true;
        }
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $sucessoOp = false;
        $tituloMsg = 'Erro!';
        $textoMsg  = $erro->getMessage();
    }

    /* Resposta JSON sem piscar quando enviado via AJAX */
    if ($isAjaxAgd) {
        header('Content-Type: application/json; charset=UTF-8');
        if ($sucessoOp) {
            $dadosLista = consultarERenderizarAgendamentos($pdo, $contextoRender);
            echo json_encode([
                'ok'             => true,
                'titulo'         => $tituloMsg,
                'texto'          => $textoMsg,
                'html'           => $dadosLista['html'],
                'paginaAtual'    => $dadosLista['paginaAtual'],
                'temFiltroAtivo' => $dadosLista['temFiltroAtivo'],
                'ocupacoes'      => carregarOcupacoesAgendamento($pdo),
            ], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode([
                'ok'     => false,
                'titulo' => $tituloMsg,
                'texto'  => $textoMsg,
            ], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    /* Fallback tradicional PRG (Post/Redirect/Get) */
    $_SESSION['flash_agendamentos'] = [
        'tipo'   => $sucessoOp ? 'toast' : 'erro',
        'titulo' => $tituloMsg,
        'texto'  => $textoMsg
    ];

    $queryRedirect = ['pagina' => 'agendamentos/agendamentos'];
    if (!empty($_GET['busca'])) {
        $queryRedirect['busca'] = trim((string) $_GET['busca']);
    }
    if (!empty($_GET['turno'])) {
        $queryRedirect['turno'] = trim((string) $_GET['turno']);
    }
    if (array_key_exists('data', $_GET)) {
        $queryRedirect['data'] = trim((string) $_GET['data']);
    }
    if (!empty($_GET['p']) && (int) $_GET['p'] > 1) {
        $queryRedirect['p'] = (int) $_GET['p'];
    }
    echo '<script>window.location.replace("blank.php?' . http_build_query($queryRedirect) . '");</script>';
    return;
}

/* ==========================================================================
   RESPOSTA AJAX PARA FILTROS, LIMPEZA E PAGINAÇÃO SEM REFRESH
   ========================================================================== */
if ($isAjaxAgd) {
    $dadosLista = consultarERenderizarAgendamentos($pdo, $contextoRender);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'ok'             => true,
        'html'           => $dadosLista['html'],
        'paginaAtual'    => $dadosLista['paginaAtual'],
        'temFiltroAtivo' => $dadosLista['temFiltroAtivo'],
        'ocupacoes'      => carregarOcupacoesAgendamento($pdo),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ==========================================================================
   CARREGAMENTO INICIAL DA PÁGINA
   ========================================================================== */
$dadosIniciais  = consultarERenderizarAgendamentos($pdo, $contextoRender);
$busca          = $dadosIniciais['busca'];
$filtroTurno    = $dadosIniciais['filtroTurno'];
$dataFiltro     = $dadosIniciais['dataFiltro'];
$pagina_atual   = $dadosIniciais['paginaAtual'];
$temFiltroAtivo = $dadosIniciais['temFiltroAtivo'];

/* ==========================================================================
   DADOS PARA O MODAL (recursos, aulas e ocupações atuais e futuras)
   ========================================================================== */
$listaRecursos = $pdo->query("SELECT id, nome, tipo FROM recursos ORDER BY nome ASC")
                     ->fetchAll(PDO::FETCH_ASSOC);

$aulasBanco = $pdo->query(
    "SELECT id, turno, ordem, inicio, termino FROM aulas
      ORDER BY FIELD(turno, 'Matutino', 'Vespertino', 'Noturno') ASC, ordem ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$aulasJs = array_map(static function (array $a): array {
    return [
        'id'      => (int) $a['id'],
        'turno'   => (string) $a['turno'],
        'ordem'   => (int) $a['ordem'],
        'inicio'  => substr((string) $a['inicio'], 0, 5),
        'termino' => substr((string) $a['termino'], 0, 5)
    ];
}, $aulasBanco);

$ocupacoesJs = carregarOcupacoesAgendamento($pdo);

$configJs = [
    'linkPadrao'   => $linkPadrao,
    'hoje'         => $hojeIso,
    'maxDias'      => $maxDiasAgd,
    'paginaAtual'  => $pagina_atual,
    'endpointAjax' => 'paginas/agendamentos/agendamentos.php',
    'aulas'        => $aulasJs,
    'ocupacoes'    => $ocupacoesJs,
];

$flash = $_SESSION['flash_agendamentos'] ?? null;
unset($_SESSION['flash_agendamentos']);
?>

<link rel="stylesheet" href="<?= asset('estilos/alunos.css') ?>">
<link rel="stylesheet" href="<?= asset('estilos/agendamentos.css') ?>">

<?php if ($flash): ?>
<div id="flashAgendamentoData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<script id="configAgendamentosData" type="application/json"><?= json_encode($configJs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

<!-- Caminho (Breadcrumb) -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">agendamentos</span>
  <span class="sep">/</span>
  <span class="atual">agendamentos</span>
</nav>

<section class="card alunos-card">
  <!-- Título à esquerda; Pesquisa, Data, Turno, Filtrar, Limpar e Novo na mesma linha horizontal -->
  <div class="agd-toolbar">
    <div class="agd-toolbar-titulo">
      <div class="card-title">Agendamentos</div>
      <div class="card-note">Reserve recursos por aula e data</div>
      <div class="agd-usuario">
        <img src="<?= e($srcFotoUsuario) ?>" alt="Foto de <?= e($nomeUsuario) ?>">
        <span><?= e($nomeUsuario) ?></span>
      </div>
    </div>

    <div class="agd-toolbar-controles">
      <form method="get" action="blank.php" class="agd-busca-form" id="formFiltrosAgendamento" role="search">
        <input type="hidden" name="pagina" value="agendamentos/agendamentos">

        <label class="agd-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" name="busca" id="filtroBuscaAgendamento" value="<?= e($busca) ?>"
                 placeholder="Buscar recurso ou programa..." aria-label="Buscar por recurso ou programa">
        </label>

        <label class="agd-data-campo">
          <i class="ti ti-calendar" aria-hidden="true"></i>
          <input type="date" name="data" id="filtroDataAgendamento" value="<?= e($dataFiltro) ?>" aria-label="Filtrar por data">
        </label>

        <select name="turno" id="filtroTurnoAgendamento" class="agd-filtro-select" aria-label="Filtrar por turno">
          <option value="">Todos os turnos</option>
          <?php foreach ($turnosAgd as $t): ?>
            <option value="<?= e($t) ?>" <?= $filtroTurno === $t ? 'selected' : '' ?>><?= e($t) ?></option>
          <?php endforeach; ?>
        </select>

        <button type="submit" class="btn-primary">
          <i class="ti ti-filter" aria-hidden="true"></i>Filtrar
        </button>

        <a class="btn-ghost alunos-limpar" id="btnLimparFiltrosAgendamento"
           href="blank.php?pagina=agendamentos/agendamentos"
           <?= !$temFiltroAtivo ? 'hidden' : '' ?>>Limpar</a>
      </form>

      <button type="button" class="btn-primary" id="btnNovoAgendamento">
        <i class="ti ti-calendar-plus" aria-hidden="true"></i>Novo agendamento
      </button>
    </div>
  </div>

  <!-- Container dinâmico atualizado sem refresh -->
  <div id="containerListagemAgendamentos">
    <?= $dadosIniciais['html'] ?>
  </div>
</section>

<!-- Formulário oculto para exclusão (fallback) -->
<form method="post" id="formExcluirAgendamento" hidden>
  <input type="hidden" name="acao_agendamento" value="excluir">
  <input type="hidden" name="id" id="campoExcluirAgendamentoId" value="0">
</form>

<!-- Modal de inserção / alteração de agendamento (mesmo padrão visual de Alunos) -->
<div class="aluno-overlay" id="modalAgendamento" role="dialog" aria-modal="true" aria-labelledby="modalAgendamentoTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formAgendamento" novalidate>
      <input type="hidden" name="acao_agendamento" id="campoAcaoAgendamento" value="inserir">
      <input type="hidden" name="id" id="campoIdAgendamento" value="0">
      <input type="hidden" name="dias_json" id="campoDiasJson" value="">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-calendar-event" aria-hidden="true"></i>
          <span id="modalAgendamentoTitulo">Novo agendamento</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-campo">
          <label for="campoRecursoAgendamento">Recurso *</label>
          <select class="aluno-input" id="campoRecursoAgendamento" name="recurso_id">
            <option value="">Selecione...</option>
            <?php foreach ($listaRecursos as $rec): ?>
              <option value="<?= (int) $rec['id'] ?>"><?= e($rec['nome']) ?> (<?= e($rec['tipo']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="aluno-campo">
          <label for="campoDataAgendamento">Data *</label>
          <input type="date" class="aluno-input" id="campoDataAgendamento" name="data" min="<?= e($hojeIso) ?>">
        </div>

        <div class="aluno-campo">
          <span class="agd-rotulo" id="rotuloTurnoAgendamento">Turno *</span>
          <div class="agd-turnos" role="radiogroup" aria-labelledby="rotuloTurnoAgendamento">
            <?php foreach ($turnosAgd as $t): ?>
              <label class="agd-opcao">
                <input type="radio" name="turno" value="<?= e($t) ?>">
                <span><i class="ti <?= e($iconesTurno[$t]) ?>" aria-hidden="true"></i><?= e($t) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="aluno-campo">
          <span class="agd-rotulo" id="rotuloAulaAgendamento">Aulas disponíveis * <small>(marque uma ou mais)</small></span>
          <div class="agd-opcoes" id="grupoAulasAgendamento" role="group" aria-labelledby="rotuloAulaAgendamento">
            <span class="agd-vazio-aulas">Selecione a data e o turno para ver as aulas disponíveis.</span>
          </div>
        </div>

        <!-- Inclusão: adiciona o dia escolhido à lista antes de gravar -->
        <div class="agd-acoes-dia" id="blocoAdicionarDia">
          <button type="button" class="btn-primary agd-btn-add" id="btnAdicionarDia" disabled>
            <i class="ti ti-plus" aria-hidden="true"></i>Adicionar dia
          </button>
          <span class="agd-contador" id="contadorDias"></span>
        </div>

        <!-- Inclusão: lista de dias e aulas que serão gravados -->
        <div class="agd-bloco-dias" id="blocoListaDias">
          <span class="agd-rotulo">Dias e aulas a cadastrar</span>
          <div class="agd-lista-dias" id="listaDiasAgendamento"></div>
        </div>

        <div class="aluno-campo">
          <label for="campoProgramaAgendamento">Programa *</label>
          <input type="text" class="aluno-input" id="campoProgramaAgendamento" name="programa" maxlength="150" placeholder="Ex: Aula prática de Excel">
        </div>

        <div class="aluno-campo">
          <label for="campoLinkAgendamento">Link</label>
          <input type="text" class="aluno-input" id="campoLinkAgendamento" name="link" maxlength="255" value="<?= e($linkPadrao) ?>">
          <span class="agd-ajuda">Deixe como está caso não haja link específico. O mesmo link será usado em todos os dias e aulas.</span>
        </div>

        <div class="aluno-campo">
          <label for="campoObservacaoAgendamento">Observação</label>
          <textarea class="agd-textarea" id="campoObservacaoAgendamento" name="observacao" maxlength="1000" placeholder="Informe detalhes adicionais..."></textarea>
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarAgendamento">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= asset('scripts/agendamentos.js') ?>"></script>
