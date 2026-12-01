<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('America/Cuiaba');

define('ENC_ENDPOINT', '/prisma/paginas/ocorrencias/encerramento.php');
define('ENC_CSS_URL', '/prisma/estilos/encerramento.css');
define('ENC_JS_URL', '/prisma/scripts/encerramento.js');

$ehPost = ($_SERVER['REQUEST_METHOD'] === 'POST');
$ehAjax = isset($_GET['ajax']) && $_GET['ajax'] === '1';

if (!$ehPost && !$ehAjax && !headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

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

$pdo = (isset($pdo) && ($pdo instanceof PDO)) ? $pdo : null;

if ($pdo instanceof PDO) {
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

$TAB_ANDAMENTOS     = 'juridico_andamentos';
$STATUS_ENCERRADO   = 'ENCERRADA';
$FUNCOES_PERMITIDAS = ['DIRETOR'];
$GRAVIDADES         = ['Baixa', 'Média', 'Alta', 'Crítica'];
$PALAVRAS_ENCERRADO = ['ENCERRAD', 'FINALIZAD', 'CONCLU', 'ARQUIVAD', 'RESOLVID', 'FECHAD', 'CANCELAD', 'BAIXAD'];

function encSessaoValor(array $chaves)
{
    foreach ($chaves as $chave) {
        if (isset($_SESSION[$chave]) && !is_array($_SESSION[$chave]) && trim((string) $_SESSION[$chave]) !== '') {
            return $_SESSION[$chave];
        }
    }
    return null;
}

function encSessaoUsuario(): array
{
    $id      = (int) (encSessaoValor(['usuario_id', 'juridico_id']) ?? 0);
    $nome    = trim((string) (encSessaoValor(['usuario_nome', 'juridico_user']) ?? ''));
    $email   = trim((string) (encSessaoValor(['usuario_email', 'juridico_email']) ?? ''));
    $funcao  = trim((string) (encSessaoValor(['usuario_cargo', 'juridico_funcao']) ?? ''));
    $cargoId = (int) (encSessaoValor(['usuario_cargo_id']) ?? 0);

    return [
        'autenticado' => ($id > 0 || $email !== '' || $nome !== ''),
        'id'          => $id,
        'nome'        => $nome !== '' ? $nome : 'Usuário Jurídico',
        'email'       => $email,
        'funcao'      => $funcao,
        'cargo_id'    => $cargoId,
    ];
}

function encResponderJson(array $dados, int $http = 200): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($http);
    }
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function encSemAcentoUp(string $s): string
{
    return strtr(mb_strtoupper(trim($s), 'UTF-8'), [
        'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
        'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ç' => 'C',
    ]);
}

function encNormalizarFuncao(string $s): string
{
    return trim((string) preg_replace('/\s+/u', ' ', encSemAcentoUp($s)));
}

function encFuncaoPermitida(string $funcao, array $permitidas): bool
{
    $atual = encNormalizarFuncao($funcao);
    if ($atual === '') {
        return false;
    }
    foreach ($permitidas as $p) {
        if ($atual === encNormalizarFuncao($p)) {
            return true;
        }
    }
    return false;
}

function encEhEncerrada(?string $status, array $palavras): bool
{
    $s = encSemAcentoUp((string) $status);
    if ($s === '') {
        return false;
    }
    foreach ($palavras as $p) {
        if (strpos($s, $p) !== false) {
            return true;
        }
    }
    return false;
}

function encFormatarDataHora(?string $valor): string
{
    $valor = trim((string) $valor);
    if ($valor === '' || $valor === '0000-00-00 00:00:00' || $valor === '0000-00-00') {
        return '—';
    }
    $ts = strtotime($valor);
    return $ts !== false ? date('d/m/Y H:i', $ts) : $valor;
}

function encColunas(?PDO $pdo, string $tabela): array
{
    static $cache = [];
    if (!($pdo instanceof PDO)) {
        return [];
    }
    if (array_key_exists($tabela, $cache)) {
        return $cache[$tabela];
    }
    try {
        $cache[$tabela] = $pdo->query("SHOW COLUMNS FROM `{$tabela}`")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) {
        $cache[$tabela] = [];
    }
    return $cache[$tabela];
}

function encPrimeiraColuna(array $cols, array $candidatas): ?string
{
    foreach ($candidatas as $cand) {
        foreach ($cols as $col) {
            if (strcasecmp((string) $col, $cand) === 0) {
                return (string) $col;
            }
        }
    }
    return null;
}

function encColunaModificacao(?PDO $pdo): ?string
{
    $cols = encColunas($pdo, 'juridico_ocorrencias');
    if (in_array('updated_at', $cols, true)) {
        return 'updated_at';
    }
    if (in_array('update_at', $cols, true)) {
        return 'update_at';
    }
    return null;
}

function encColunaDescricaoTipo(?PDO $pdo): ?string
{
    $cols = encColunas($pdo, 'tipos');
    foreach (['DESCRICAO', 'descricao', 'nome', 'NOME'] as $candidata) {
        if (in_array($candidata, $cols, true)) {
            return $candidata;
        }
    }
    return null;
}

function encColunaSexoAluno(?PDO $pdo): ?string
{
    $cols = encColunas($pdo, 'alunos');
    foreach (['sexo', 'SEXO', 'genero', 'GENERO'] as $candidata) {
        if (in_array($candidata, $cols, true)) {
            return $candidata;
        }
    }
    return null;
}

function encVersaoArquivo(string $urlPublica, string $caminhoRelativoFs): int
{
    $raizSite = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    if ($raizSite !== '' && is_file($raizSite . $urlPublica)) {
        return @filemtime($raizSite . $urlPublica) ?: 1;
    }
    $fsLocal = __DIR__ . $caminhoRelativoFs;
    if (is_file($fsLocal)) {
        return @filemtime($fsLocal) ?: 1;
    }
    return 1;
}

function encFotoAluno(string $codigo, string $sexo, string $raizSite): string
{
    $sx = strtoupper(trim($sexo));
    $arqPadrao = ($sx === 'F' || $sx === 'FEMININO' || $sx === 'FEM')
        ? 'imgSemFeminino.jpg'
        : 'imgSemMasculino.jpg';

    $urlPadrao = '/prisma/uploads/alunos/' . $arqPadrao;
    if ($raizSite !== '' && is_file($raizSite . $urlPadrao)) {
        $urlPadrao .= '?v=' . (@filemtime($raizSite . $urlPadrao) ?: 1);
    }

    $codigoLimpo = trim($codigo);
    if ($codigoLimpo === '' || preg_match('/[\/\\\\]|\.\./', $codigoLimpo)) {
        return $urlPadrao;
    }

    $candidatos = array_unique([
        $codigoLimpo,
        strtolower($codigoLimpo),
        strtoupper($codigoLimpo),
    ]);

    if ($raizSite !== '') {
        foreach ($candidatos as $cod) {
            $rel = '/prisma/uploads/alunos/' . $cod . '.jpg';
            if (is_file($raizSite . $rel)) {
                $ver = @filemtime($raizSite . $rel) ?: 1;
                return $rel . '?v=' . $ver;
            }
        }
    }

    return $urlPadrao;
}

function encTabelaExiste(?PDO $pdo, string $tabela): bool
{
    if (!($pdo instanceof PDO)) {
        return false;
    }
    try {
        $stmt = $pdo->prepare(
            "SELECT 1 FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tab
              LIMIT 1"
        );
        $stmt->execute([':tab' => $tabela]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        try {
            $pdo->query("SELECT 1 FROM `{$tabela}` LIMIT 1");
            return true;
        } catch (Throwable $e2) {
            return false;
        }
    }
}

function encResolverIdDigitador(?PDO $pdo, array $sessao): int
{
    if ($sessao['id'] > 0) {
        return $sessao['id'];
    }
    if (!($pdo instanceof PDO) || $sessao['email'] === '') {
        return 0;
    }
    try {
        $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => $sessao['email']]);
        $uid = (int) $stmt->fetchColumn();
        if ($uid > 0) {
            $_SESSION['usuario_id'] = $uid;
            return $uid;
        }
    } catch (Throwable $e) {
    }
    return 0;
}

function encResolverFuncao(?PDO $pdo, array $sessao): string
{
    if ($pdo instanceof PDO) {
        $buscas = [];
        if ($sessao['id'] > 0) {
            $buscas[] = ['u.id = :valor', $sessao['id']];
        }
        if ($sessao['email'] !== '') {
            $buscas[] = ['u.email = :valor', $sessao['email']];
        }

        foreach ($buscas as [$condicao, $valor]) {
            try {
                $stmt = $pdo->prepare(
                    "SELECT f.cargo
                       FROM usuarios u
                       INNER JOIN funcoes f ON f.id = u.cargo
                      WHERE {$condicao}
                      LIMIT 1"
                );
                $stmt->execute([':valor' => $valor]);
                $nome = trim((string) $stmt->fetchColumn());
                if ($nome !== '') {
                    return $nome;
                }
            } catch (Throwable $e) {
            }
        }
    }

    if ($sessao['funcao'] !== '' && !ctype_digit($sessao['funcao'])) {
        return $sessao['funcao'];
    }

    if ($pdo instanceof PDO && $sessao['cargo_id'] > 0) {
        try {
            $stmt = $pdo->prepare("SELECT cargo FROM funcoes WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $sessao['cargo_id']]);
            return trim((string) $stmt->fetchColumn());
        } catch (Throwable $e) {
        }
    }

    return '';
}

function encMapaUsuarios(?PDO $pdo): array
{
    $mapaNomes = [];
    if (!($pdo instanceof PDO)) {
        return $mapaNomes;
    }
    $colsUsr = encColunas($pdo, 'usuarios');
    $colNome = encPrimeiraColuna($colsUsr, ['nome', 'email']);
    if (empty($colsUsr) || $colNome === null) {
        return $mapaNomes;
    }
    try {
        $rowsUsr = $pdo->query("SELECT id, `{$colNome}` AS nome_exibicao FROM `usuarios`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rowsUsr as $ru) {
            $uid = (int) ($ru['id'] ?? 0);
            $nm  = trim((string) ($ru['nome_exibicao'] ?? ''));
            if ($uid > 0 && $nm !== '') {
                $mapaNomes[$uid] = mb_strtoupper($nm, 'UTF-8');
            }
        }
    } catch (Throwable $e) {
    }
    return $mapaNomes;
}

function encNomeDigitador($digRaw, array $mapaNomes): string
{
    $digRaw = trim((string) $digRaw);
    if ($digRaw === '') {
        return '—';
    }
    if (ctype_digit($digRaw)) {
        $uid = (int) $digRaw;
        return $mapaNomes[$uid] ?? ('USUÁRIO #' . $uid);
    }
    return mb_strtoupper($digRaw, 'UTF-8');
}

$sessao          = encSessaoUsuario();
$dentroDoSistema = defined('DENTRO_DO_SISTEMA');

if (!$sessao['autenticado']) {
    if ($ehPost || $ehAjax) {
        encResponderJson([
            'status'   => 'error',
            'sucesso'  => false,
            'message'  => 'Sessão expirada ou não identificada. Faça login novamente.',
            'mensagem' => 'Sessão expirada ou não identificada. Faça login novamente.',
        ], 401);
    }
    if (!$dentroDoSistema) {
        header('Location: /prisma/login.php');
        exit;
    }
}

$funcaoUsuario = encResolverFuncao($pdo, $sessao);

if (!encFuncaoPermitida($funcaoUsuario, $FUNCOES_PERMITIDAS)) {
    $msgNegado = 'Acesso negado. Somente a função DIRETOR pode encerrar ocorrências.';
    if ($ehPost || $ehAjax) {
        encResponderJson([
            'status'   => 'error',
            'sucesso'  => false,
            'message'  => $msgNegado,
            'mensagem' => $msgNegado,
        ], 403);
    }

    if (!headers_sent()) {
        http_response_code(403);
    }
    $segundosNegado = 5;
    $urlRetorno     = '/prisma/blank.php?pagina=dashboard';
    $funcaoExibida  = $funcaoUsuario !== '' ? mb_strtoupper($funcaoUsuario, 'UTF-8') : 'NÃO INFORMADA';
    ?>
<?php if (!$dentroDoSistema): ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acesso negado — PRISMA</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
<?php endif; ?>
    <style>
        #jurEncNegadoRoot {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            color: #1e293b;
            max-width: 1440px;
            margin: 0 auto;
            padding: 18px clamp(16px, 3vw, 32px) 28px;
        }
        #jurEncNegadoRoot * { box-sizing: border-box; }
        #jurEncNegadoRoot .jur-path-bar {
            display: flex; align-items: center; gap: 8px; margin-bottom: 14px; padding: 9px 14px; border-radius: 10px;
            background: rgba(19, 44, 78, 0.88); border: 1px solid rgba(255, 255, 255, 0.14); color: #e2e8f0; font-size: 12.5px; font-weight: 600;
        }
        #jurEncNegadoRoot .jur-path-bar a { color: #D4A94F; text-decoration: none; font-weight: 700; }
        #jurEncNegadoRoot .jur-path-sep { color: #94a3b8; }
        #jurEncNegadoRoot .negado-box {
            max-width: 520px; margin: 40px auto; background: #edf0f4; border: 2px solid #D4A94F; border-radius: 14px; overflow: hidden;
            box-shadow: 0 28px 64px rgba(13, 33, 60, 0.30), 0 0 0 6px rgba(212, 169, 79, 0.22);
        }
        #jurEncNegadoRoot .negado-header {
            background: linear-gradient(135deg, #132c4e 0%, #33445f 100%); color: #fff; padding: 13px 18px; border-bottom: 2px solid #D4A94F;
            font-size: 14px; font-weight: 800; display: flex; align-items: center; gap: 8px;
        }
        #jurEncNegadoRoot .negado-header i { color: #D4A94F; }
        #jurEncNegadoRoot .negado-body { padding: 26px 22px; text-align: center; }
        #jurEncNegadoRoot .negado-ico {
            width: 72px; height: 72px; margin: 0 auto 14px; border-radius: 50%; display: grid; place-items: center; font-size: 30px;
            color: #D4A94F; background: #132c4e; box-shadow: 0 0 0 6px rgba(212, 169, 79, 0.25);
        }
        #jurEncNegadoRoot h1 { font-size: 19px; font-weight: 800; color: #132c4e; margin: 0; }
        #jurEncNegadoRoot p { margin: 10px 0 0; font-size: 13px; color: #475569; line-height: 1.55; }
        #jurEncNegadoRoot p b { color: #132c4e; }
        #jurEncNegadoRoot .barra { margin: 18px 0 6px; height: 6px; border-radius: 999px; background: #dce3ec; overflow: hidden; }
        #jurEncNegadoRoot .barra span { display: block; height: 100%; width: 100%; background: linear-gradient(90deg, #D4A94F, #132c4e); animation: jurEncEsvaziar <?= (int) $segundosNegado ?>s linear forwards; }
        @keyframes jurEncEsvaziar { to { width: 0; } }
        #jurEncNegadoRoot .seg { font-size: 11.5px; font-weight: 700; color: #64748b; }
        #jurEncNegadoRoot .btn-voltar {
            display: inline-flex; align-items: center; gap: 7px; margin-top: 16px; height: 36px; padding: 0 16px; border-radius: 8px;
            background: #D4A94F; color: #1e293b; border: 1px solid #D4A94F; font-size: 12.5px; font-weight: 700; text-decoration: none;
        }
        #jurEncNegadoRoot .btn-voltar:hover { background: #c4973f; border-color: #c4973f; }
    </style>
    <div id="jurEncNegadoRoot">
        <nav class="jur-path-bar" aria-label="Caminho da tela">
            <a href="/prisma/blank.php?pagina=dashboard">Início</a>
            <span class="jur-path-sep">/</span>
            <span>ocorrencias</span>
            <span class="jur-path-sep">/</span>
            <span>encerramento</span>
        </nav>
        <div class="negado-box" role="alert">
            <div class="negado-header"><i class="fa fa-shield"></i> Área restrita</div>
            <div class="negado-body">
                <div class="negado-ico"><i class="fa fa-lock"></i></div>
                <h1>Acesso negado</h1>
                <p>O encerramento de ocorrências é exclusivo da função <b>DIRETOR</b>.<br>Sua função atual: <b><?= e($funcaoExibida) ?></b>.</p>
                <div class="barra"><span></span></div>
                <div class="seg">Retornando ao início em <b id="jur-enc-seg"><?= (int) $segundosNegado ?></b> segundo(s)...</div>
                <a class="btn-voltar" href="<?= e($urlRetorno) ?>"><i class="fa fa-arrow-left"></i> Voltar agora</a>
            </div>
        </div>
    </div>
    <script>
        (function () {
            var s = <?= (int) $segundosNegado ?>;
            var alvo = document.getElementById('jur-enc-seg');
            if (window.__jurEncNegadoTimer) clearInterval(window.__jurEncNegadoTimer);
            window.__jurEncNegadoTimer = setInterval(function () {
                if (!document.getElementById('jurEncNegadoRoot')) { clearInterval(window.__jurEncNegadoTimer); return; }
                s--;
                if (s <= 0) {
                    clearInterval(window.__jurEncNegadoTimer);
                    window.location.replace(<?= json_encode($urlRetorno, JSON_UNESCAPED_SLASHES) ?>);
                    return;
                }
                if (alvo) alvo.textContent = s;
            }, 1000);
        })();
    </script>
<?php if (!$dentroDoSistema): ?>
</body>
</html>
<?php endif; ?>
<?php
    return;
}

function encConsultarOcorrenciasAbertas(
    ?PDO $pdo,
    string $tabAndamentos,
    string $termoAluno,
    string $termoSituacao,
    string $gravidade,
    array $palavras
): array {
    if (!($pdo instanceof PDO)) {
        throw new RuntimeException('Conexão com o banco de dados indisponível.');
    }

    $colMod        = encColunaModificacao($pdo);
    $colTipoDesc   = encColunaDescricaoTipo($pdo);
    $colSexoAluno  = encColunaSexoAluno($pdo);
    $temAndamentos = encTabelaExiste($pdo, $tabAndamentos);
    $raizSite      = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $mapaNomes     = encMapaUsuarios($pdo);

    $where  = [];
    $params = [];

    $termoLimpo = mb_strtoupper(trim($termoAluno), 'UTF-8');
    if ($termoLimpo !== '') {
        $escaped = addcslashes($termoLimpo, '%_\\');
        $where[] = '(UPPER(TRIM(a.codigo)) LIKE :codigo OR UPPER(a.nome) LIKE :nome OR CAST(o.id AS CHAR) = :protocolo)';
        $params[':codigo']    = '%' . $escaped . '%';
        $params[':nome']      = '%' . $escaped . '%';
        $params[':protocolo'] = $termoLimpo;
    }

    if ($gravidade !== '') {
        $where[] = 'o.gravidade = :gravidade';
        $params[':gravidade'] = $gravidade;
    }

    $selectSexo = $colSexoAluno ? "COALESCE(a.`{$colSexoAluno}`, '') AS aluno_sexo" : "'' AS aluno_sexo";
    $selectMod  = $colMod ? "o.`{$colMod}`" : 'NULL';
    $selectTipo = $colTipoDesc ? "COALESCE(t.`{$colTipoDesc}`, 'NÃO INFORMADO')" : "'NÃO INFORMADO'";
    $joinTipo   = $colTipoDesc ? 'LEFT JOIN tipos t ON t.id = o.tipo' : '';

    if ($temAndamentos) {
        $sql = "SELECT
                    o.id,
                    o.dtaFato,
                    o.created_at,
                    {$selectMod} AS ultima_modificacao,
                    o.gravidade,
                    o.status AS status_ocorrencia,
                    COALESCE(NULLIF(an.status_atual, ''), o.status) AS status,
                    COALESCE(a.codigo, '') AS aluno_codigo,
                    COALESCE(a.nome, '')   AS aluno_nome,
                    {$selectSexo},
                    {$selectTipo} AS tipo_descricao,
                    (SELECT x3.digitador FROM `{$tabAndamentos}` x3 WHERE x3.ocorrencia = o.id ORDER BY x3.id DESC LIMIT 1) AS ultimo_digitador_raw,
                    (SELECT COUNT(*) FROM `{$tabAndamentos}` x2 WHERE x2.ocorrencia = o.id) AS qtd_andamentos
                FROM juridico_ocorrencias o
                LEFT JOIN alunos a ON a.id = o.aluno
                {$joinTipo}
                LEFT JOIN `{$tabAndamentos}` an
                       ON an.id = (
                           SELECT MAX(x.id)
                             FROM `{$tabAndamentos}` x
                            WHERE x.ocorrencia = o.id AND COALESCE(x.status_atual, '') <> ''
                       )";
    } else {
        $sql = "SELECT
                    o.id,
                    o.dtaFato,
                    o.created_at,
                    {$selectMod} AS ultima_modificacao,
                    o.gravidade,
                    o.status AS status_ocorrencia,
                    o.status,
                    COALESCE(a.codigo, '') AS aluno_codigo,
                    COALESCE(a.nome, '')   AS aluno_nome,
                    {$selectSexo},
                    {$selectTipo} AS tipo_descricao,
                    '' AS ultimo_digitador_raw,
                    0 AS qtd_andamentos
                FROM juridico_ocorrencias o
                LEFT JOIN alunos a ON a.id = o.aluno
                {$joinTipo}";
    }

    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY o.dtaFato DESC, o.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $sitFiltroNorm = encSemAcentoUp($termoSituacao);
    $abertas = [];

    foreach ($linhas as $item) {
        if (encEhEncerrada($item['status'] ?? '', $palavras) || encEhEncerrada($item['status_ocorrencia'] ?? '', $palavras)) {
            continue;
        }

        $statusItem = mb_strtoupper(trim((string) ($item['status'] ?? '')), 'UTF-8');
        $tipoItem   = mb_strtoupper(trim((string) ($item['tipo_descricao'] ?? 'NÃO INFORMADO')), 'UTF-8');

        if ($sitFiltroNorm !== '') {
            $stNorm   = encSemAcentoUp($statusItem);
            $tipoNorm = encSemAcentoUp($tipoItem);
            if (strpos($stNorm, $sitFiltroNorm) === false && strpos($tipoNorm, $sitFiltroNorm) === false) {
                continue;
            }
        }

        $codigo = mb_strtoupper(trim((string) ($item['aluno_codigo'] ?? '')), 'UTF-8');
        $sexo   = strtoupper(trim((string) ($item['aluno_sexo'] ?? '')));

        $abertas[] = [
            'id'                     => (int) ($item['id'] ?? 0),
            'aluno_codigo'           => $codigo,
            'aluno_nome'             => mb_strtoupper(trim((string) ($item['aluno_nome'] ?? '')), 'UTF-8'),
            'aluno_sexo'             => $sexo,
            'tipo_descricao'         => $tipoItem,
            'gravidade'              => trim((string) ($item['gravidade'] ?? '')),
            'status'                 => $statusItem,
            'qtd_andamentos'         => (int) ($item['qtd_andamentos'] ?? 0),
            'data_fato_fmt'          => encFormatarDataHora($item['dtaFato'] ?? null),
            'created_at_fmt'         => encFormatarDataHora($item['created_at'] ?? null),
            'ultima_modificacao_fmt' => encFormatarDataHora($item['ultima_modificacao'] ?? null),
            'ultimo_usuario'         => encNomeDigitador($item['ultimo_digitador_raw'] ?? '', $mapaNomes),
            'foto_url'               => encFotoAluno($codigo, $sexo, $raizSite),
        ];
    }

    return $abertas;
}

function encConsultarHistorico(?PDO $pdo, string $tabAndamentos, int $ocorrenciaId): array
{
    if (!($pdo instanceof PDO)) {
        throw new RuntimeException('Conexão com o banco de dados indisponível.');
    }

    $colTipoDesc = encColunaDescricaoTipo($pdo);
    $colsOcorr   = encColunas($pdo, 'juridico_ocorrencias');

    $campoRelatoSql = "''";
    foreach (['relato', 'descricao', 'observacao', 'observacoes', 'detalhes', 'fato'] as $cand) {
        if (in_array($cand, $colsOcorr, true)) {
            $campoRelatoSql = "COALESCE(o.`{$cand}`, '')";
            break;
        }
    }

    $selectTipo = $colTipoDesc ? "COALESCE(t.`{$colTipoDesc}`, 'NÃO INFORMADO')" : "'NÃO INFORMADO'";
    $joinTipo   = $colTipoDesc ? 'LEFT JOIN tipos t ON t.id = o.tipo' : '';

    $stmtOcorr = $pdo->prepare(
        "SELECT
            o.id,
            COALESCE(a.codigo, '') AS aluno_codigo,
            COALESCE(a.nome, '')   AS aluno_nome,
            {$selectTipo} AS tipo_descricao,
            o.gravidade,
            o.status AS status_inicial,
            o.created_at,
            {$campoRelatoSql} AS relato_abertura
         FROM juridico_ocorrencias o
         LEFT JOIN alunos a ON a.id = o.aluno
         {$joinTipo}
         WHERE o.id = :id
         LIMIT 1"
    );
    $stmtOcorr->execute([':id' => $ocorrenciaId]);
    $ocorr = $stmtOcorr->fetch(PDO::FETCH_ASSOC);

    if (!$ocorr) {
        throw new RuntimeException('Ocorrência não encontrada.');
    }

    $mapaNomes  = encMapaUsuarios($pdo);
    $andamentos = [];

    if (encTabelaExiste($pdo, $tabAndamentos)) {
        $stmtAnd = $pdo->prepare(
            "SELECT id, ocorrencia, status_anterior, status_atual, comentario, digitador, created_at
               FROM `{$tabAndamentos}`
              WHERE ocorrencia = :id
              ORDER BY created_at ASC, id ASC"
        );
        $stmtAnd->execute([':id' => $ocorrenciaId]);

        foreach ($stmtAnd->fetchAll(PDO::FETCH_ASSOC) as $idx => $row) {
            $digNome = encNomeDigitador($row['digitador'] ?? '', $mapaNomes);
            $andamentos[] = [
                'id'              => (int) ($row['id'] ?? 0),
                'sequencia'       => $idx + 1,
                'status_anterior' => mb_strtoupper(trim((string) ($row['status_anterior'] ?? '')), 'UTF-8'),
                'status_atual'    => mb_strtoupper(trim((string) ($row['status_atual'] ?? '')), 'UTF-8'),
                'comentario'      => trim((string) ($row['comentario'] ?? '')),
                'digitador'       => $digNome === '—' ? 'NÃO INFORMADO' : $digNome,
                'created_at_fmt'  => encFormatarDataHora($row['created_at'] ?? null),
            ];
        }
    }

    $statusVigente = mb_strtoupper(trim((string) ($ocorr['status_inicial'] ?? '')), 'UTF-8');
    for ($i = count($andamentos) - 1; $i >= 0; $i--) {
        if ($andamentos[$i]['status_atual'] !== '') {
            $statusVigente = $andamentos[$i]['status_atual'];
            break;
        }
    }

    return [
        'ocorrencia' => [
            'id'              => (int) $ocorr['id'],
            'aluno_codigo'    => mb_strtoupper(trim((string) ($ocorr['aluno_codigo'] ?? '')), 'UTF-8'),
            'aluno_nome'      => mb_strtoupper(trim((string) ($ocorr['aluno_nome'] ?? '')), 'UTF-8'),
            'tipo_descricao'  => mb_strtoupper(trim((string) ($ocorr['tipo_descricao'] ?? 'NÃO INFORMADO')), 'UTF-8'),
            'gravidade'       => mb_strtoupper(trim((string) ($ocorr['gravidade'] ?? '')), 'UTF-8'),
            'status_inicial'  => mb_strtoupper(trim((string) ($ocorr['status_inicial'] ?? '')), 'UTF-8'),
            'status_vigente'  => $statusVigente,
            'created_at_fmt'  => encFormatarDataHora($ocorr['created_at'] ?? null),
            'relato_abertura' => trim((string) ($ocorr['relato_abertura'] ?? '')),
        ],
        'andamentos' => $andamentos,
    ];
}

if ($ehPost) {
    $responder = function (bool $ok, string $mensagem, array $extra = [], int $http = 200): void {
        encResponderJson(array_merge([
            'status'   => $ok ? 'success' : 'error',
            'sucesso'  => $ok,
            'message'  => $mensagem,
            'mensagem' => $mensagem,
        ], $extra), $http);
    };

    if (!($pdo instanceof PDO)) {
        $responder(false, 'Não foi possível conectar ao banco de dados.');
    }

    $ocorrenciaId = (int) ($_POST['ocorrencia'] ?? 0);
    $relato       = mb_strtoupper(trim((string) ($_POST['relato'] ?? '')), 'UTF-8');

    if ($ocorrenciaId <= 0) {
        $responder(false, 'Selecione uma ocorrência na listagem.');
    }
    if ($relato === '') {
        $responder(false, 'Digite o relato do encerramento.');
    }

    $digitadorId = encResolverIdDigitador($pdo, $sessao);
    if ($digitadorId <= 0) {
        $responder(false, 'Não foi possível identificar o usuário logado.');
    }

    if (!encTabelaExiste($pdo, $TAB_ANDAMENTOS)) {
        $responder(false, 'A tabela juridico_andamentos não foi encontrada no banco de dados.');
    }

    $colMod = encColunaModificacao($pdo);

    try {
        $pdo->beginTransaction();

        $q = $pdo->prepare('SELECT status FROM juridico_ocorrencias WHERE id = :id FOR UPDATE');
        $q->execute([':id' => $ocorrenciaId]);
        $statusOcorrencia = $q->fetchColumn();
        if ($statusOcorrencia === false) {
            $pdo->rollBack();
            $responder(false, 'Ocorrência não encontrada. Atualize a listagem.');
        }

        $q = $pdo->prepare(
            "SELECT status_atual FROM `{$TAB_ANDAMENTOS}`
              WHERE ocorrencia = :id AND COALESCE(status_atual, '') <> ''
              ORDER BY id DESC LIMIT 1"
        );
        $q->execute([':id' => $ocorrenciaId]);
        $ultimo = $q->fetchColumn();
        $statusAnterior = ($ultimo !== false && $ultimo !== null && trim((string) $ultimo) !== '')
            ? trim((string) $ultimo)
            : trim((string) $statusOcorrencia);

        if (encEhEncerrada($statusAnterior, $PALAVRAS_ENCERRADO) || encEhEncerrada((string) $statusOcorrencia, $PALAVRAS_ENCERRADO)) {
            $pdo->rollBack();
            $responder(false, 'Esta ocorrência já está encerrada. Atualize a listagem.');
        }

        $agoraSql = date('Y-m-d H:i:s');

        if ($colMod !== null) {
            $st = $pdo->prepare("UPDATE juridico_ocorrencias SET status = :status, `{$colMod}` = :modificado WHERE id = :id");
            $st->execute([':status' => $STATUS_ENCERRADO, ':modificado' => $agoraSql, ':id' => $ocorrenciaId]);
        } else {
            $st = $pdo->prepare('UPDATE juridico_ocorrencias SET status = :status WHERE id = :id');
            $st->execute([':status' => $STATUS_ENCERRADO, ':id' => $ocorrenciaId]);
        }

        $st = $pdo->prepare(
            "INSERT INTO `{$TAB_ANDAMENTOS}`
                (ocorrencia, status_anterior, status_atual, comentario, digitador, created_at)
             VALUES
                (:ocorrencia, :status_anterior, :status_atual, :comentario, :digitador, :created_at)"
        );
        $st->execute([
            ':ocorrencia'      => $ocorrenciaId,
            ':status_anterior' => $statusAnterior !== '' ? mb_substr($statusAnterior, 0, 100, 'UTF-8') : null,
            ':status_atual'    => $STATUS_ENCERRADO,
            ':comentario'      => $relato,
            ':digitador'       => $digitadorId,
            ':created_at'      => $agoraSql,
        ]);
        $novoId = (int) $pdo->lastInsertId();

        $pdo->commit();

        $responder(true, 'Ocorrência #' . $ocorrenciaId . ' encerrada com sucesso!', [
            'id'              => $novoId,
            'ocorrencia_id'   => $ocorrenciaId,
            'status_anterior' => mb_strtoupper($statusAnterior, 'UTF-8'),
            'status_atual'    => $STATUS_ENCERRADO,
            'created_at'      => $agoraSql,
            'created_at_fmt'  => encFormatarDataHora($agoraSql),
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[PRISMA Encerramento] ' . $e->getMessage());
        $responder(false, 'Erro ao gravar o encerramento no banco de dados. Nenhuma alteração foi feita.');
    }
}

$filtroAluno     = trim((string) ($_GET['aluno'] ?? ''));
$filtroSituacao  = trim((string) ($_GET['situacao'] ?? $_GET['status'] ?? ''));
$filtroGravidade = trim((string) ($_GET['gravidade'] ?? ''));
$paginaAtual     = max(1, (int) ($_GET['pagina_num'] ?? $_GET['p'] ?? 1));
$porPagina       = 2;

if ($filtroGravidade !== '' && !in_array($filtroGravidade, $GRAVIDADES, true)) {
    $filtroGravidade = '';
}

if ($ehAjax) {
    if (isset($_GET['historico']) && $_GET['historico'] === '1') {
        $idOcorr = (int) ($_GET['ocorrencia'] ?? 0);
        if ($idOcorr <= 0) {
            encResponderJson([
                'status'   => 'error',
                'sucesso'  => false,
                'mensagem' => 'Ocorrência inválida para consulta da linha do tempo.',
            ], 400);
        }
        try {
            encResponderJson(array_merge([
                'status'  => 'success',
                'sucesso' => true,
            ], encConsultarHistorico($pdo, $TAB_ANDAMENTOS, $idOcorr)));
        } catch (Throwable $e) {
            error_log('[PRISMA Encerramento] ' . $e->getMessage());
            encResponderJson([
                'status'   => 'error',
                'sucesso'  => false,
                'mensagem' => 'Erro ao carregar a linha do tempo da ocorrência.',
            ], 500);
        }
    }

    try {
        $registros = encConsultarOcorrenciasAbertas($pdo, $TAB_ANDAMENTOS, $filtroAluno, $filtroSituacao, $filtroGravidade, $PALAVRAS_ENCERRADO);
        encResponderJson([
            'status'           => 'success',
            'sucesso'          => true,
            'total'            => count($registros),
            'total_andamentos' => array_sum(array_column($registros, 'qtd_andamentos')),
            'registros'        => $registros,
        ]);
    } catch (Throwable $e) {
        error_log('[PRISMA Encerramento] ' . $e->getMessage());
        encResponderJson([
            'status'   => 'error',
            'sucesso'  => false,
            'mensagem' => 'Erro ao consultar as ocorrências em aberto.',
        ], 500);
    }
}

$registrosIniciais = [];
$erroConsulta      = '';

try {
    $registrosIniciais = encConsultarOcorrenciasAbertas($pdo, $TAB_ANDAMENTOS, $filtroAluno, $filtroSituacao, $filtroGravidade, $PALAVRAS_ENCERRADO);
} catch (Throwable $e) {
    error_log('[PRISMA Encerramento] ' . $e->getMessage());
    $erroConsulta = 'Não foi possível carregar a lista de ocorrências em aberto.';
}

$totalRegistrosInicial  = count($registrosIniciais);
$totalAndamentosInicial = array_sum(array_column($registrosIniciais, 'qtd_andamentos'));
$totalPaginasInicial    = max(1, (int) ceil($totalRegistrosInicial / $porPagina));
if ($paginaAtual > $totalPaginasInicial) {
    $paginaAtual = $totalPaginasInicial;
}
$offsetInicial    = ($paginaAtual - 1) * $porPagina;
$cardsPaginaAtual = array_slice($registrosIniciais, $offsetInicial, $porPagina);

$nomeDigitadorExibicao = mb_strtoupper($sessao['nome'], 'UTF-8');
$renderToken           = bin2hex(random_bytes(4));
$verCss                = encVersaoArquivo(ENC_CSS_URL, '/../../estilos/encerramento.css');
$verJs                 = encVersaoArquivo(ENC_JS_URL, '/../../scripts/encerramento.js');
$cssHref               = ENC_CSS_URL . '?v=' . $verCss;
$jsSrc                 = ENC_JS_URL . '?v=' . $verJs;

$configJson = json_encode([
    'renderToken'       => $renderToken,
    'endpoint'          => ENC_ENDPOINT,
    'statusEncerrado'   => $STATUS_ENCERRADO,
    'porPagina'         => $porPagina,
    'paginaAtual'       => $paginaAtual,
    'registrosIniciais' => $registrosIniciais,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG);
?>
<?php if (!$dentroDoSistema): ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Encerramento de Ocorrências Jurídicas — PRISMA</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<?php endif; ?>

    <link rel="stylesheet" href="<?= e($cssHref) ?>">

    <script type="application/json" id="jur-encerramento-config"><?= $configJson ?></script>

    <div class="jur-wrap" id="jurEncerramentoRoot" data-render="<?= e($renderToken) ?>" data-build="v4-delegacao-document">
        <nav class="jur-path-bar" aria-label="Caminho da tela">
            <a href="/prisma/blank.php?pagina=dashboard">Início</a>
            <span class="jur-path-sep">/</span>
            <span>ocorrencias</span>
            <span class="jur-path-sep">/</span>
            <span>encerramento</span>
        </nav>

        <div class="jur-card">
            <div class="jur-card-header">
                <span><i class="fa fa-lock"></i> Encerramento de Ocorrências Jurídicas</span>
                <div class="jur-header-totais">
                    <span class="jur-counter-badge" id="enc-total-andamentos-badge">
                        <i class="fa fa-history"></i>
                        <span id="enc-total-andamentos-txt"><?= (int) $totalAndamentosInicial ?> andamento(s)</span>
                    </span>
                    <span class="jur-counter-badge" id="enc-total-badge">
                        <i class="fa fa-folder-open"></i>
                        <span id="enc-total-txt"><?= (int) $totalRegistrosInicial ?> em aberto</span>
                    </span>
                </div>
            </div>

            <div class="jur-card-body">
                <?php if ($erroConsulta !== ''): ?>
                    <div class="jur-aviso"><i class="fa fa-exclamation-triangle"></i> <?= e($erroConsulta) ?></div>
                <?php endif; ?>

                <div class="jur-info-acesso">
                    <i class="fa fa-shield"></i>
                    <span>Área exclusiva da função <b>DIRETOR</b>. Somente as ocorrências ainda não encerradas são listadas.</span>
                </div>

                <form id="enc-form-filtros" class="filtros-grid" action="/prisma/blank.php" method="get">
                    <input type="hidden" name="pagina" value="ocorrencias/encerramento">

                    <div>
                        <label class="lbl" for="enc-filtro-aluno">Aluno (código ou nome)</label>
                        <div class="field">
                            <span class="ico"><i class="fa fa-graduation-cap"></i></span>
                            <input
                                type="text"
                                id="enc-filtro-aluno"
                                name="aluno"
                                value="<?= e($filtroAluno) ?>"
                                placeholder="CÓDIGO OU NOME DO ALUNO"
                                autocomplete="off"
                            >
                        </div>
                    </div>

                    <div>
                        <label class="lbl" for="enc-filtro-situacao">Situação / status</label>
                        <div class="field">
                            <span class="ico"><i class="fa fa-info-circle"></i></span>
                            <input
                                type="text"
                                id="enc-filtro-situacao"
                                name="situacao"
                                value="<?= e($filtroSituacao) ?>"
                                placeholder="EX.: EM ANDAMENTO, ABERTURA"
                                autocomplete="off"
                            >
                        </div>
                    </div>

                    <div>
                        <label class="lbl" for="enc-filtro-gravidade">Gravidade</label>
                        <div class="field">
                            <span class="ico"><i class="fa fa-filter"></i></span>
                            <select id="enc-filtro-gravidade" name="gravidade">
                                <option value="">TODAS AS GRAVIDADES</option>
                                <?php foreach ($GRAVIDADES as $gr): ?>
                                    <option value="<?= e($gr) ?>" <?= $filtroGravidade === $gr ? 'selected' : '' ?>>
                                        <?= e(mb_strtoupper($gr, 'UTF-8')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="filtros-acoes">
                        <button type="button" class="btn-prisma btn-prisma-light" id="enc-btn-limpar-filtros">
                            <i class="fa fa-eraser"></i> Limpar
                        </button>
                    </div>
                </form>

                <div id="enc-grid-ocorrencias">
                    <?php if (empty($cardsPaginaAtual)): ?>
                        <div class="estado-vazio">
                            <i class="fa fa-folder-open-o"></i>
                            <?= ($filtroAluno !== '' || $filtroSituacao !== '' || $filtroGravidade !== '')
                                ? 'Nenhuma ocorrência em aberto corresponde aos filtros informados.'
                                : 'Nenhuma ocorrência em aberto para encerrar.' ?>
                        </div>
                    <?php else: ?>
                        <div class="jur-cards-grid">
                            <?php foreach ($cardsPaginaAtual as $reg): ?>
                                <?php
                                    $stUpper = mb_strtoupper($reg['status'], 'UTF-8');
                                    $clsSt = 'st-outro';
                                    if ($stUpper === 'ABERTURA / INVESTIGAÇÃO') {
                                        $clsSt = 'st-abertura';
                                    } elseif ($stUpper === 'EM ANDAMENTO') {
                                        $clsSt = 'st-andamento';
                                    } elseif ($stUpper === 'ACOMPANHAMENTO DA SITUAÇÃO') {
                                        $clsSt = 'st-acompanhamento';
                                    } elseif (encEhEncerrada($stUpper, $PALAVRAS_ENCERRADO)) {
                                        $clsSt = 'st-encerrada';
                                    }

                                    $grSemAc = encSemAcentoUp($reg['gravidade']);
                                    $clsGr = 'gr-media';
                                    if ($grSemAc === 'BAIXA') {
                                        $clsGr = 'gr-baixa';
                                    } elseif ($grSemAc === 'ALTA') {
                                        $clsGr = 'gr-alta';
                                    } elseif ($grSemAc === 'CRITICA') {
                                        $clsGr = 'gr-critica';
                                    }

                                    $sxPadrao = ($reg['aluno_sexo'] === 'F' || $reg['aluno_sexo'] === 'FEMININO' || $reg['aluno_sexo'] === 'FEM')
                                        ? '/prisma/uploads/alunos/imgSemFeminino.jpg'
                                        : '/prisma/uploads/alunos/imgSemMasculino.jpg';
                                    $gravExib = $grSemAc !== '' ? $grSemAc : 'NÃO INFORMADA';
                                    $stExib   = $stUpper !== '' ? $stUpper : 'NÃO INFORMADO';
                                ?>
                                <article class="jur-ocorrencia-card" data-id="<?= (int) $reg['id'] ?>">
                                    <header class="jur-oc-card-header" title="<?= e($reg['tipo_descricao']) ?>">
                                        <div class="jur-oc-tipo-header"><i class="fa fa-tag"></i> <span><?= e($reg['tipo_descricao']) ?></span></div>
                                        <span class="badge-pill <?= $clsGr ?>" title="Gravidade"><i class="fa fa-exclamation-circle"></i> <?= e($gravExib) ?></span>
                                    </header>
                                    <div class="jur-oc-card-body">
                                        <div class="jur-oc-topo-foto">
                                            <div class="jur-foto-moldura">
                                                <img
                                                    src="<?= e($reg['foto_url']) ?>"
                                                    alt="Foto de <?= e($reg['aluno_nome']) ?>"
                                                    loading="lazy"
                                                    onerror="this.onerror=null;this.src='<?= e($sxPadrao) ?>';"
                                                >
                                            </div>
                                            <div class="jur-oc-resumo-aluno">
                                                <span class="jur-oc-rotulo-mini">Código do Aluno</span>
                                                <span class="jur-oc-codigo-destaque"><?= e($reg['aluno_codigo'] !== '' ? $reg['aluno_codigo'] : '—') ?></span>
                                                <span class="jur-oc-rotulo-mini" style="margin-top:4px;">Aluno</span>
                                                <span class="jur-oc-nome-destaque"><?= e($reg['aluno_nome'] !== '' ? $reg['aluno_nome'] : '—') ?></span>
                                                <span class="jur-oc-protocolo"><i class="fa fa-hashtag"></i> PROTOCOLO <?= (int) $reg['id'] ?></span>
                                            </div>
                                        </div>
                                        <div class="jur-oc-badges">
                                            <span class="badge-pill <?= $clsSt ?>" title="Situação / Status atual"><i class="fa fa-info-circle"></i> <?= e($stExib) ?></span>
                                            <div class="jur-oc-acoes-card">
                                                <span class="qtd-pill <?= (int) $reg['qtd_andamentos'] > 0 ? 'tem' : '' ?>" title="Quantidade de andamentos"><?= (int) $reg['qtd_andamentos'] ?></span>
                                                <button type="button" class="btn-icone-acao btn-icone-visualizar btn-enc-timeline" data-tooltip="Visualizar andamentos" aria-label="Visualizar andamentos"><i class="fa fa-history" aria-hidden="true"></i></button>
                                                <button type="button" class="btn-icone-acao btn-icone-encerrar btn-enc-encerrar" data-tooltip="Encerrar ocorrência" aria-label="Encerrar ocorrência"><i class="fa fa-lock" aria-hidden="true"></i> Encerrar</button>
                                            </div>
                                        </div>
                                        <div class="jur-oc-datas">
                                            <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-calendar"></i> Data do fato:</span><span class="jur-oc-data-val"><?= e($reg['data_fato_fmt']) ?></span></div>
                                            <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-calendar-plus-o"></i> Criação:</span><span class="jur-oc-data-val"><?= e($reg['created_at_fmt']) ?></span></div>
                                            <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-clock-o"></i> Modificação:</span><span class="jur-oc-data-val"><?= e($reg['ultima_modificacao_fmt']) ?></span></div>
                                            <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-user-o"></i> Último usuário:</span><span class="jur-oc-usuario-val"><?= e($reg['ultimo_usuario']) ?></span></div>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="enc-paginacao-ocorrencias">
                    <?php if ($totalRegistrosInicial > 0): ?>
                        <?php
                            $inicioExibido = $offsetInicial + 1;
                            $fimExibido    = min($totalRegistrosInicial, $offsetInicial + count($cardsPaginaAtual));
                        ?>
                        <div class="paginacao-container">
                            <div class="paginacao-info">
                                Exibindo <strong><?= $inicioExibido ?>–<?= $fimExibido ?></strong> de <strong><?= $totalRegistrosInicial ?></strong> ocorrência(s) em aberto · Página <strong><?= $paginaAtual ?></strong> de <strong><?= $totalPaginasInicial ?></strong>
                            </div>
                            <?php if ($totalPaginasInicial > 1): ?>
                                <ul class="pagination-azul">
                                    <li class="<?= $paginaAtual <= 1 ? 'disabled' : '' ?>">
                                        <button type="button" data-pagina="<?= max(1, $paginaAtual - 1) ?>" <?= $paginaAtual <= 1 ? 'disabled' : '' ?>>
                                            <i class="fa fa-chevron-left"></i> Anterior
                                        </button>
                                    </li>
                                    <?php for ($p = 1; $p <= $totalPaginasInicial; $p++): ?>
                                        <li class="<?= $p === $paginaAtual ? 'active' : '' ?>">
                                            <button type="button" data-pagina="<?= $p ?>"><?= $p ?></button>
                                        </li>
                                    <?php endfor; ?>
                                    <li class="<?= $paginaAtual >= $totalPaginasInicial ? 'disabled' : '' ?>">
                                        <button type="button" data-pagina="<?= min($totalPaginasInicial, $paginaAtual + 1) ?>" <?= $paginaAtual >= $totalPaginasInicial ? 'disabled' : '' ?>>
                                            Próxima <i class="fa fa-chevron-right"></i>
                                        </button>
                                    </li>
                                </ul>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="jur-modal-backdrop" id="modal-encerramento" data-render="<?= e($renderToken) ?>" role="dialog" aria-modal="true" aria-labelledby="modal-encerramento-titulo" aria-hidden="true">
        <div class="jur-modal-box">
            <div class="jur-modal-header">
                <h2 id="modal-encerramento-titulo"><i class="fa fa-lock"></i> Encerrar Ocorrência Jurídica</h2>
                <button type="button" class="jur-modal-close" data-enc-fechar aria-label="Fechar modal">
                    <i class="fa fa-times"></i>
                </button>
            </div>

            <div class="jur-modal-body">
                <div class="jur-resumo-ocorrencia">
                    <div class="jur-resumo-item">
                        <span>Protocolo / ID</span>
                        <b data-enc="res-id">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Código do Aluno</span>
                        <b data-enc="res-codigo">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Data e hora do fato</span>
                        <b data-enc="res-fato">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Gravidade / Tipo</span>
                        <b data-enc="res-grav-tipo">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Andamentos lançados</span>
                        <b data-enc="res-qtd">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Último usuário</span>
                        <b data-enc="res-usuario">—</b>
                    </div>
                    <div class="jur-resumo-item span-full">
                        <span>Nome Completo do Aluno</span>
                        <b data-enc="res-nome">—</b>
                    </div>
                </div>

                <form data-enc="form" novalidate>
                    <input type="hidden" name="ocorrencia" data-enc="ocorrencia-id">

                    <div class="modal-cols">
                        <div>
                            <label class="lbl">Status anterior</label>
                            <div class="field ro">
                                <span class="ico"><i class="fa fa-history"></i></span>
                                <input type="text" data-enc="status-anterior" readonly tabindex="-1">
                            </div>
                        </div>

                        <div>
                            <label class="lbl">Novo status</label>
                            <div class="field ro destaque">
                                <span class="ico"><i class="fa fa-flag-checkered"></i></span>
                                <select disabled>
                                    <option selected><?= e($STATUS_ENCERRADO) ?></option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="lbl">Responsável pelo encerramento</label>
                            <div class="field ro">
                                <span class="ico"><i class="fa fa-user"></i></span>
                                <input type="text" value="<?= e($nomeDigitadorExibicao) ?>" readonly tabindex="-1">
                            </div>
                        </div>

                        <div>
                            <label class="lbl">Data e hora do encerramento</label>
                            <div class="field ro">
                                <span class="ico"><i class="fa fa-clock-o"></i></span>
                                <input type="text" data-enc="data-encerramento" readonly tabindex="-1">
                            </div>
                        </div>

                        <div class="full">
                            <label class="lbl" for="enc-relato">Relato do encerramento</label>
                            <div class="field">
                                <span class="ico"><i class="fa fa-commenting-o"></i></span>
                                <textarea id="enc-relato" name="relato" data-enc="relato" placeholder="DESCREVA COMO A OCORRÊNCIA FOI RESOLVIDA, AS PROVIDÊNCIAS TOMADAS E O MOTIVO DO ENCERRAMENTO." required></textarea>
                            </div>
                        </div>

                        <div class="full">
                            <div class="jur-alerta-definitivo">
                                <i class="fa fa-exclamation-triangle"></i>
                                <span>Ao confirmar, a ocorrência passa para o status <b><?= e($STATUS_ENCERRADO) ?></b>, o relato é gravado como andamento e o registro sai desta listagem.</span>
                            </div>
                        </div>
                    </div>

                    <div class="modal-acoes">
                        <button type="button" class="btn-prisma btn-prisma-light" data-enc-fechar>
                            <i class="fa fa-times"></i> Cancelar
                        </button>
                        <button type="submit" class="btn-prisma btn-prisma-primary" data-enc="btn-salvar">
                            <i class="fa fa-lock" data-enc="btn-salvar-ico"></i> <span data-enc="btn-salvar-txt">Encerrar Ocorrência</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="jur-modal-backdrop" id="modal-timeline-encerramento" data-render="<?= e($renderToken) ?>" role="dialog" aria-modal="true" aria-labelledby="modal-timeline-enc-titulo" aria-hidden="true">
        <div class="jur-modal-box timeline-box">
            <div class="jur-modal-header">
                <h2 id="modal-timeline-enc-titulo"><i class="fa fa-clock-o"></i> Linha do Tempo — Abertura e Andamentos</h2>
                <button type="button" class="jur-modal-close" data-tl-fechar aria-label="Fechar linha do tempo">
                    <i class="fa fa-times"></i>
                </button>
            </div>

            <div class="jur-modal-body">
                <div class="jur-resumo-ocorrencia">
                    <div class="jur-resumo-item">
                        <span>Protocolo / ID</span>
                        <b data-tl="res-id">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Código do Aluno</span>
                        <b data-tl="res-codigo">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Status Vigente</span>
                        <b data-tl="res-status">—</b>
                    </div>
                    <div class="jur-resumo-item span-full">
                        <span>Nome Completo do Aluno</span>
                        <b data-tl="res-nome">—</b>
                    </div>
                </div>

                <div class="tl-cabecalho-barra">
                    <div class="tl-cabecalho-titulo">
                        <i class="fa fa-clock-o"></i> Histórico Cronológico da Ocorrência
                    </div>
                    <span class="tl-qtd-pill" data-tl="qtd">0 andamento(s)</span>
                </div>

                <div data-tl="conteudo"></div>

                <div class="modal-acoes">
                    <button type="button" class="btn-prisma btn-prisma-primary" data-tl="btn-encerrar">
                        <i class="fa fa-lock"></i> Encerrar ocorrência
                    </button>
                    <button type="button" class="btn-prisma btn-prisma-light" data-tl-fechar>
                        <i class="fa fa-times"></i> Fechar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= e($jsSrc) ?>"></script>
    <script>
        if (typeof window.__jurEncerramentoInit === 'function') {
            window.__jurEncerramentoInit();
        }
    </script>

<?php if (!$dentroDoSistema): ?>
</body>
</html>
<?php endif; ?>