<?php
/**
 * PRISMA - Abertura de Ocorrência Jurídica (tabela juridico_ocorrencias)
 * Local: /prisma/paginas/ocorrencias/abertura.php
 * Campos: id, envolvido, aluno, tipo, celula, gravidade, dtaFato, localFato, status, relatoFatos, registrado_por, created_at, updated_at
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('America/Cuiaba');

$ehPost = ($_SERVER['REQUEST_METHOD'] === 'POST');
$ehAjax = $ehPost || isset($_GET['buscar_aluno']) || (isset($_GET['acao']) && $_GET['acao'] === 'sair');

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $caminhosConexao = [
        __DIR__ . '/../../includes/conexao.php',
        __DIR__ . '/../../../config.php',
        __DIR__ . '/../../../conexao.php',
        __DIR__ . '/../includes/conexao.php',
        __DIR__ . '/includes/conexao.php',
    ];
    foreach ($caminhosConexao as $arqConexao) {
        if (is_file($arqConexao)) {
            require_once $arqConexao;
            if (isset($pdo) && ($pdo instanceof PDO)) {
                break;
            }
        }
    }
}

if (isset($pdo) && ($pdo instanceof PDO)) {
    try {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("SET NAMES utf8mb4");
    } catch (Throwable $e) {
    }
}

if (!function_exists('e')) {
    function e($valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('asset')) {
    function asset(string $caminho): string
    {
        return htmlspecialchars($caminho, ENT_QUOTES, 'UTF-8');
    }
}

function primeiroEUltimoNomeJur($nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim((string) $nome)), 'strlen'));
    if (empty($partes)) {
        return 'Usuário';
    }
    return count($partes) === 1 ? $partes[0] : $partes[0] . ' ' . end($partes);
}

function obterSessaoUsuarioJuridico(): array
{
    $id = (int) (
        $_SESSION['juridico_id']
        ?? $_SESSION['usuario_id']
        ?? $_SESSION['id_usuario']
        ?? $_SESSION['user_id']
        ?? $_SESSION['id']
        ?? 0
    );

    $nome = trim((string) (
        $_SESSION['juridico_user']
        ?? $_SESSION['usuario_nome']
        ?? $_SESSION['nome_usuario']
        ?? $_SESSION['nome']
        ?? ''
    ));

    $email = trim((string) (
        $_SESSION['juridico_email']
        ?? $_SESSION['usuario_email']
        ?? $_SESSION['email']
        ?? ''
    ));

    $funcao = trim((string) (
        $_SESSION['juridico_funcao']
        ?? $_SESSION['usuario_funcao']
        ?? $_SESSION['cargo']
        ?? $_SESSION['perfil']
        ?? $_SESSION['funcao']
        ?? 'Equipe Jurídica'
    ));

    $autenticado = ($id > 0 || $email !== '' || $nome !== '');

    return [
        'autenticado' => $autenticado,
        'id'          => $id,
        'nome'        => $nome !== '' ? $nome : 'Usuário Jurídico',
        'email'       => $email,
        'funcao'      => $funcao !== '' ? $funcao : 'Equipe Jurídica',
    ];
}

$sessao = obterSessaoUsuarioJuridico();

if (!$sessao['autenticado']) {
    if ($ehAjax) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'   => 'error',
            'sucesso'  => false,
            'message'  => 'Sessão expirada ou não identificada. Faça login novamente.',
            'mensagem' => 'Sessão expirada ou não identificada. Faça login novamente.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!defined('DENTRO_DO_SISTEMA')) {
        header('Location: /prisma/login.php');
        exit;
    }
}

$nomeUsuario   = primeiroEUltimoNomeJur($sessao['nome']);
$STATUS_PADRAO = 'ABERTURA';

function buscarCelulaAlunoJur(?PDO $pdo, int $idAluno): ?array
{
    if (!($pdo instanceof PDO) || $idAluno <= 0) {
        return null;
    }

    $colsCelulaSala = ['celula', 'CELULA', 'id_celula', 'ID_CELULA'];
    $colsDescCel    = ['descricao', 'DESCRICAO', 'nome', 'NOME'];
    $ultimoErro     = null;

    foreach ($colsCelulaSala as $colCel) {
        foreach ($colsDescCel as $colDesc) {
            try {
                $stmt = $pdo->prepare(
                    "SELECT c.id, c.`{$colDesc}` AS descricao, x.ano
                       FROM alunos_sala x
                       INNER JOIN salas s   ON s.id = x.Sala
                       INNER JOIN celulas c ON c.id = s.`{$colCel}`
                      WHERE x.Aluno = :aluno_id
                      ORDER BY x.ano DESC, x.id DESC
                      LIMIT 1"
                );
                $stmt->execute([':aluno_id' => $idAluno]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    return $row;
                }
            } catch (Throwable $e) {
                $ultimoErro = $e;
            }
        }
    }

    if ($ultimoErro !== null) {
        throw $ultimoErro;
    }

    return null;
}

function resolverIdUsuarioJuridico(?PDO $pdo, array $sessao): int
{
    if ($sessao['id'] > 0) {
        return $sessao['id'];
    }
    if (!($pdo instanceof PDO)) {
        return 0;
    }

    if ($sessao['email'] !== '') {
        foreach (['juridico_usuarios', 'usuarios'] as $tabela) {
            try {
                $stmt = $pdo->prepare("SELECT id FROM `{$tabela}` WHERE email = :email LIMIT 1");
                $stmt->execute([':email' => $sessao['email']]);
                $uid = (int) $stmt->fetchColumn();
                if ($uid > 0) {
                    $_SESSION['juridico_id'] = $uid;
                    $_SESSION['usuario_id']  = $uid;
                    return $uid;
                }
            } catch (Throwable $e) {
            }
        }
    }

    return 0;
}

function normalizarEnvolvido(?string $valor): string
{
    $v = mb_strtolower(trim((string) $valor), 'UTF-8');
    if (in_array($v, ['funcionario', 'funcionário'], true)) {
        return 'Funcionário';
    }
    return 'Aluno';
}

/* ---------- Busca Ajax de Aluno (código exato ou parte do nome) ---------- */
if (isset($_GET['buscar_aluno'])) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    $termo = mb_strtoupper(trim((string) $_GET['buscar_aluno']), 'UTF-8');
    if (mb_strlen($termo, 'UTF-8') < 2) {
        echo '[]';
        exit;
    }

    if (!($pdo instanceof PDO)) {
        http_response_code(500);
        echo json_encode(['erro' => 'conexao', 'detalhe' => 'Conexão indisponível.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $escaped = addcslashes($termo, '%_\\');
    try {
        $stmt = $pdo->prepare(
            "SELECT id, codigo, nome
               FROM alunos
              WHERE UPPER(TRIM(codigo)) = :codigo OR UPPER(nome) LIKE :nome
              ORDER BY nome ASC
              LIMIT 15"
        );
        $stmt->execute([
            ':codigo' => $termo,
            ':nome'   => '%' . $escaped . '%',
        ]);
        $alunos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($alunos as &$al) {
            $al['celula_erro'] = null;
            $al['celula_id']   = null;
            $al['celula']      = null;
            try {
                $cel = buscarCelulaAlunoJur($pdo, (int) $al['id']);
                if ($cel) {
                    $al['celula_id'] = (int) $cel['id'];
                    $al['celula']    = mb_strtoupper((string) $cel['descricao'], 'UTF-8');
                }
            } catch (Throwable $e) {
                $al['celula_erro'] = $e->getMessage();
            }
        }
        unset($al);

        echo json_encode($alunos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['erro' => 'busca', 'detalhe' => $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

/* ---------- Gravação Ajax na tabela juridico_ocorrencias ---------- */
if ($ehPost) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    $flagsJson = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    $responder = function (bool $ok, string $mensagem, array $extra = []) use ($flagsJson): void {
        echo json_encode(array_merge([
            'status'   => $ok ? 'success' : 'error',
            'sucesso'  => $ok,
            'message'  => $mensagem,
            'mensagem' => $mensagem,
        ], $extra), $flagsJson);
        exit;
    };

    if (!($pdo instanceof PDO)) {
        $responder(false, 'Não foi possível conectar ao banco de dados.');
    }

    $envolvido = normalizarEnvolvido($_POST['envolvido'] ?? ($_POST['tipo_envolvido'] ?? 'Aluno'));
    $alunoId   = (int) ($_POST['aluno'] ?? 0);
    $tipoId    = ($_POST['tipo'] ?? '') !== '' ? (int) $_POST['tipo'] : null;
    $celulaId  = ($_POST['celula'] ?? '') !== '' ? (int) $_POST['celula'] : null;
    $gravidade = trim((string) ($_POST['gravidade'] ?? 'Média'));
    $dtaBruta  = trim((string) ($_POST['dtaFato'] ?? ''));
    $localFato = mb_strtoupper(trim((string) ($_POST['localFato'] ?? '')), 'UTF-8');
    $relato    = mb_strtoupper(trim((string) ($_POST['relatoFatos'] ?? '')), 'UTF-8');

    if ($alunoId <= 0) {
        $responder(false, 'Pesquise e selecione um aluno na lista.');
    }
    if (!in_array($gravidade, ['Baixa', 'Média', 'Alta', 'Crítica'], true)) {
        $responder(false, 'Selecione uma gravidade válida.');
    }

    $dtaNormalizada = str_replace('T', ' ', $dtaBruta);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $dtaNormalizada)) {
        $dtaNormalizada .= ':00';
    }
    $ts = $dtaNormalizada !== '' ? strtotime($dtaNormalizada) : false;
    if ($dtaNormalizada === '' || $ts === false) {
        $responder(false, 'Informe uma data e hora válida para o fato.');
    }
    if ($ts > time() + 60) {
        $responder(false, 'A data do fato não pode estar no futuro.');
    }
    if ($relato === '') {
        $responder(false, 'Preencha o relato dos fatos.');
    }
    if (mb_strlen($localFato, 'UTF-8') > 255) {
        $responder(false, 'O local do fato deve ter no máximo 255 caracteres.');
    }

    $registradoPor = resolverIdUsuarioJuridico($pdo, $sessao);
    if ($registradoPor <= 0) {
        $responder(false, 'Não foi possível identificar o usuário logado na sessão.');
    }

    try {
        $stmtAluno = $pdo->prepare('SELECT id FROM alunos WHERE id = :id LIMIT 1');
        $stmtAluno->execute([':id' =>$alunoId]);
        if (!$stmtAluno->fetchColumn()) {$responder(false, 'Aluno não encontrado na base de dados.');
        }

        if ($celulaId === null) {
            try {
                $cel = buscarCelulaAlunoJur($pdo,$alunoId);
                if ($cel && isset($cel['id'])) {
                    $celulaId = (int)$cel['id'];
                }
            } catch (Throwable $eCel) {
            }
        }
    } catch (Throwable $e) {$responder(false, 'Erro ao validar os dados do aluno.');
    }

    $agoraSql   = date('Y-m-d H:i:s');$dtaFatoSql = date('Y-m-d H:i:s', $ts);$localSql   = $localFato !== '' ?$localFato : null;

    try {
        $stmtIns =$pdo->prepare(
            "INSERT INTO juridico_ocorrencias
                (envolvido, aluno, tipo, celula, gravidade, dtaFato, localFato, status, relatoFatos, registrado_por, created_at, updated_at)
             VALUES
                (:envolvido, :aluno, :tipo, :celula, :gravidade, :dtaFato, :localFato, :status, :relatoFatos, :registrado_por, :created_at, :updated_at)"
        );
        $stmtIns->execute([
            ':envolvido'      => $envolvido,
            ':aluno'          => $alunoId,
            ':tipo'           => $tipoId,
            ':celula'         => $celulaId,
            ':gravidade'      => $gravidade,
            ':dtaFato'        => $dtaFatoSql,
            ':localFato'      => $localSql,
            ':status'         => $STATUS_PADRAO,
            ':relatoFatos'    => $relato,
            ':registrado_por' => $registradoPor,
            ':created_at'     => $agoraSql,
            ':updated_at'     => $agoraSql,
        ]);

        $novoId = (int) $pdo->lastInsertId();$responder(true, 'Ocorrência jurídica #' . $novoId . ' registrada com sucesso!', [
            'id'        => $novoId,
            'envolvido' => $envolvido,
        ]);
    } catch (Throwable $e) {
        $responder(false, 'Erro ao gravar na tabela juridico_ocorrencias: ' .$e->getMessage());
    }
}

$tipos = [];
$celulas = [];$avisoListas = '';

if ($pdo instanceof PDO) {
    try {
        $tipos =$pdo->query("SELECT id, DESCRICAO AS descricao FROM tipos ORDER BY DESCRICAO ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        try {
            $tipos =$pdo->query("SELECT id, descricao FROM tipos ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e2) {$avisoListas = 'Não foi possível carregar a lista de tipos.';
        }
    }

    try {
        $celulas =$pdo->query("SELECT id, descricao FROM celulas ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        try {
            $celulas =$pdo->query("SELECT id, DESCRICAO AS descricao FROM celulas ORDER BY DESCRICAO ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e2) {$avisoListas = ($avisoListas ? $avisoListas . ' ' : '') . 'Não foi possível carregar a lista de células.';
        }
    }
} else {
    $avisoListas = 'Conexão com o banco de dados não encontrada.';
}

$agoraInput       = date('Y-m-d\TH:i:s');
$endpointAbertura = '/prisma/paginas/ocorrencias/abertura.php';$urlCssAbr        = '/prisma/estilos/abertura.css';
$urlJsAbr         = '/prisma/scripts/abertura.js';$raizSite         = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');$verCssAbr        = @filemtime($raizSite .$urlCssAbr) ?: 1;
$verJsAbr         = @filemtime($raizSite .$urlJsAbr) ?: 1;
$embutidoEmLayout = defined('DENTRO_DO_SISTEMA');
?>
<?php if (!$embutidoEmLayout): ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Abertura de Ocorrência Jurídica — PRISMA</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="jur-abertura-standalone">
<?php endif; ?>

<link rel="stylesheet" href="<?= htmlspecialchars($urlCssAbr . '?v=' .$verCssAbr, ENT_QUOTES, 'UTF-8') ?>">

<div class="jur-swoosh" aria-hidden="true"></div>

<div class="jur-wrap" id="jurAberturaRoot">
    <nav class="jur-path-bar" aria-label="Caminho da tela">
        <a href="/prisma/blank.php?pagina=dashboard">Início</a>
        <span class="jur-path-sep">/</span>
        <span>ocorrencias</span>
        <span class="jur-path-sep">/</span>
        <span>abertura</span>
    </nav>

    <div class="jur-grid-main">
        <div class="jur-form-col">
            <div class="jur-card">
                <div class="jur-card-header">
                    <span><i class="fa fa-gavel"></i> Dados da Ocorrência Jurídica</span>
                    <span>Status inicial: <?= e($STATUS_PADRAO) ?></span>
                </div>

                <div class="jur-card-body">
                    <?php if ($avisoListas !== ''): ?>
                        <div class="jur-aviso"><i class="fa fa-exclamation-triangle"></i> <?= e($avisoListas) ?></div>
                    <?php endif; ?>

                    <form id="form-ocorrencia" novalidate>
                        <div class="jur-topo-bloco">
                            <aside class="jur-foto-inline" aria-label="Foto do aluno">
                                <div class="jur-foto-frame">
                                    <div class="foto" id="foto-box">
                                        <i class="fa fa-user-circle-o"></i>
                                        <img id="foto-aluno" alt="Foto do aluno selecionado">
                                    </div>
                                </div>
                                <div class="jur-foto-legenda" id="foto-legenda">Selecione um aluno para visualizar a foto.</div>
                            </aside>

                            <div class="jur-topo-campos">
                                <div class="jur-linha-busca">
                                    <div class="jur-tipo-switch-wrap">
                                        <label class="lbl">Tipo</label>
                                        <div class="jur-tipo-switch" role="group" aria-label="Tipo de envolvido">
                                            <label>
                                                <input type="radio" name="envolvido" value="Aluno" checked>
                                                <span class="box"><i class="fa fa-graduation-cap"></i>Aluno</span>
                                            </label>
                                            <label>
                                                <input type="radio" name="envolvido" value="Funcionário">
                                                <span class="box"><i class="fa fa-briefcase"></i>Funcionário</span>
                                            </label>
                                        </div>
                                    </div>

                                    <div class="jur-busca-wrap">
                                        <label class="lbl" id="lbl-busca-pessoa" for="busca-aluno">ALUNO / FUNCIONÁRIO (código ou parte do nome)</label>
                                        <div class="search" id="search">
                                            <div class="field">
                                                <span class="ico"><i class="fa fa-graduation-cap" id="ico-busca-pessoa"></i></span>
                                                <input type="text" id="busca-aluno" placeholder="Digite o código ou parte do nome" autocomplete="off">
                                                <button type="button" class="clear" id="limpar-aluno" aria-label="Limpar aluno" title="Limpar aluno">
                                                    <i class="fa fa-eraser"></i>
                                                </button>
                                            </div>
                                            <input type="hidden" id="aluno" name="aluno">
                                            <div class="results" id="resultados" role="listbox"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="cols">
                                    <div>
                                        <label class="lbl" for="tipo">Tipo de ocorrência</label>
                                        <div class="field">
                                            <span class="ico"><i class="fa fa-tag"></i></span>
                                            <select id="tipo" name="tipo">
                                                <option value="">SELECIONE O TIPO</option>
                                                <?php foreach ($tipos as$t): ?>
                                                    <option value="<?= (int) $t['id'] ?>"><?= e(mb_strtoupper((string) $t['descricao'], 'UTF-8')) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="lbl" id="lbl-celula" for="celula">Célula</label>
                                        <div class="field ro">
                                            <span class="ico"><i class="fa fa-sitemap"></i></span>
                                            <select id="celula" name="celula" disabled>
                                                <option value="">PREENCHIDA AO ESCOLHER O ALUNO</option>
                                                <?php foreach ($celulas as$c): ?>
                                                    <option value="<?= (int) $c['id'] ?>"><?= e(mb_strtoupper((string) $c['descricao'], 'UTF-8')) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="lbl" for="dtaFato">Data e hora do fato</label>
                                        <div class="field ro">
                                            <span class="ico"><i class="fa fa-calendar"></i></span>
                                            <input type="datetime-local" id="dtaFato" name="dtaFato" step="1" value="<?= e($agoraInput) ?>" readonly tabindex="-1" required>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="lbl" for="localFato">Local do fato</label>
                                        <div class="field">
                                            <span class="ico"><i class="fa fa-map-marker"></i></span>
                                            <input type="text" id="localFato" name="localFato" maxlength="255" placeholder="EX.: PÁTIO, SALA 12, QUADRA">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="cols">
                            <div class="full">
                                <label class="lbl">Gravidade</label>
                                <div class="sev">
                                    <label><input type="radio" name="gravidade" value="Baixa"><span class="box"><i class="fa fa-info-circle"></i>Baixa</span></label>
                                    <label><input type="radio" name="gravidade" value="Média" checked><span class="box"><i class="fa fa-exclamation-circle"></i>Média</span></label>
                                    <label><input type="radio" name="gravidade" value="Alta"><span class="box"><i class="fa fa-warning"></i>Alta</span></label>
                                    <label><input type="radio" name="gravidade" value="Crítica"><span class="box"><i class="fa fa-shield"></i>Crítica</span></label>
                                </div>
                            </div>

                            <div>
                                <label class="lbl" for="status">Status do processo</label>
                                <div class="field ro">
                                    <span class="ico"><i class="fa fa-clock-o"></i></span>
                                    <select id="status" disabled>
                                        <option value="ABERTURA" selected>ABERTURA</option>
                                        <option value="EM ANDAMENTO">EM ANDAMENTO</option>
                                        <option value="AGUARDANDO PARECER JURÍDICO">AGUARDANDO PARECER JURÍDICO</option>
                                        <option value="ENCERRADA">ENCERRADA</option>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label class="lbl">Registrado por</label>
                                <div class="field ro">
                                    <span class="ico"><i class="fa fa-user"></i></span>
                                    <input type="text" value="<?= e(mb_strtoupper($nomeUsuario, 'UTF-8')) ?>" readonly tabindex="-1">
                                </div>
                            </div>

                            <div class="full">
                                <label class="lbl" for="relatoFatos">Relato dos fatos</label>
                                <div class="field">
                                    <span class="ico"><i class="fa fa-file-text-o"></i></span>
                                    <textarea id="relatoFatos" name="relatoFatos" placeholder="Descreva com clareza o que aconteceu, quem estava presente e quais providências foram tomadas." required></textarea>
                                </div>
                            </div>
                        </div>

                        <div class="actions">
                            <button type="button" class="btn-prisma btn-prisma-light" id="btn-reiniciar-form">
                                <i class="fa fa-times"></i> Limpar
                            </button>
                            <button type="submit" id="submit-btn" class="btn-prisma btn-prisma-primary">
                                <i class="fa fa-save"></i> <span id="submit-btn-txt">Registrar Ocorrência</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
window.JUR_ABERTURA_CFG = <?= json_encode([
    'endpointAbertura' => $endpointAbertura,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= htmlspecialchars($urlJsAbr . '?v=' .$verJsAbr, ENT_QUOTES, 'UTF-8') ?>"></script>

<?php if (!$embutidoEmLayout): ?>
</body>
</html>
<?php endif; ?>
