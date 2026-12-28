<?php
/**
 * PRISMA - Anexos de Ocorrências Jurídicas (tabela juridico_anexos)
 * Local: /prisma/paginas/ocorrencias/anexo.php
 * Estilos: /prisma/estilos/anexos.css
 * Scripts: /prisma/scripts/anexos.js
 * Arquivos gravados em: /prisma/uploads/juridico
 * Colunas juridico_anexos: id, ocorrencia, caminho, nome, usuario, descricao, created_at
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('America/Cuiaba');

define('ANX_RAIZ', dirname(__DIR__, 2));                       // /prisma
define('ANX_PASTA_FISICA', ANX_RAIZ . '/uploads/juridico');    // pasta física dos anexos
define('ANX_PASTA_REL', 'uploads/juridico');                   // caminho relativo gravado na coluna "caminho"
define('ANX_ENDPOINT', '/prisma/paginas/ocorrencias/anexos.php');
define('ANX_TAM_MAX', 20 * 1024 * 1024);                       // 20 MB por arquivo

const ANX_EXTENSOES = [
    'pdf'  => ['application/pdf'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
    'webp' => ['image/webp'],
    'doc'  => ['application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-office', 'application/CDFV2', 'application/octet-stream'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
    'odt'  => ['application/vnd.oasis.opendocument.text', 'application/zip', 'application/octet-stream'],
    'xls'  => ['application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-office', 'application/CDFV2', 'application/octet-stream'],
    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
    'txt'  => ['text/plain'],
    'mp3'  => ['audio/mpeg', 'audio/mp3'],
    'mp4'  => ['video/mp4'],
];
// Extensões que podem ser abertas no navegador (as demais só baixam)
const ANX_VISUALIZAVEIS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'txt', 'mp3', 'mp4'];

$ehPost    = ($_SERVER['REQUEST_METHOD'] === 'POST');
$ehAjax    = isset($_GET['ajax']) && $_GET['ajax'] === '1';
$ehArquivo = isset($_GET['arquivo']);

if (!$ehPost && !$ehAjax && !$ehArquivo && !headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

$TAB_ANEXOS     = 'juridico_anexos';
$TAB_ANDAMENTOS = 'juridico_andamentos';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $caminhosConexao = [
        __DIR__ . '/../../includes/conexao.php',
        __DIR__ . '/../../conexao.php',
        __DIR__ . '/../../config.php',
        __DIR__ . '/../../../config.php',
        __DIR__ . '/../../../conexao.php',
        __DIR__ . '/../config.php',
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

    return [
        'autenticado' => ($id > 0 || $email !== '' || $nome !== ''),
        'id'          => $id,
        'nome'        => $nome !== '' ? $nome : 'Usuário Jurídico',
        'email'       => $email,
    ];
}

$sessao = obterSessaoUsuarioJuridico();

if (!$sessao['autenticado']) {
    if ($ehPost || $ehAjax) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode([
            'status'   => 'error',
            'sucesso'  => false,
            'mensagem' => 'Sessão expirada ou não identificada. Faça login novamente.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!defined('DENTRO_DO_SISTEMA')) {
        header('Location: /prisma/login.php');
        exit;
    }
}

/* ---------- Funções auxiliares ---------- */

function formatarDataHoraBr(?string $valor): string
{
    $valor = trim((string) $valor);
    if ($valor === '' || $valor === '0000-00-00 00:00:00') {
        return '—';
    }
    $ts = strtotime($valor);
    return $ts !== false ? date('d/m/Y H:i', $ts) : $valor;
}

function obterColunasTabela(?PDO $pdo, string $tabela): array
{
    if (!($pdo instanceof PDO)) {
        return [];
    }
    try {
        return $pdo->query("SHOW COLUMNS FROM `{$tabela}`")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function tabelaExiste(?PDO $pdo, string $tabela): bool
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

function detectarColunaDescricaoTipo(?PDO $pdo): string
{
    $cols = obterColunasTabela($pdo, 'tipos');
    foreach (['DESCRICAO', 'descricao', 'nome', 'NOME'] as $candidata) {
        if (in_array($candidata, $cols, true)) {
            return $candidata;
        }
    }
    return 'DESCRICAO';
}

function detectarColunaSexoAluno(?PDO $pdo): ?string
{
    $cols = obterColunasTabela($pdo, 'alunos');
    foreach (['sexo', 'SEXO', 'genero', 'GENERO'] as $candidata) {
        if (in_array($candidata, $cols, true)) {
            return $candidata;
        }
    }
    return null;
}

function resolverFotoAlunoJuridico(string $codigo, string $sexo, string $raizSite): string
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

function resolverIdDigitador(?PDO $pdo, array $sessao): int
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

function mapaNomesUsuarios(?PDO $pdo): array
{
    $mapa = [];
    if (!($pdo instanceof PDO)) {
        return $mapa;
    }
    foreach (['juridico_usuarios', 'usuarios'] as $tabUsr) {
        $colsUsr = obterColunasTabela($pdo, $tabUsr);
        if (empty($colsUsr)) {
            continue;
        }
        $colNomeUsr = null;
        foreach (['nome', 'NOME', 'usuario', 'USUARIO', 'login', 'email'] as $cNome) {
            if (in_array($cNome, $colsUsr, true)) {
                $colNomeUsr = $cNome;
                break;
            }
        }
        if ($colNomeUsr === null) {
            continue;
        }
        try {
            $rows = $pdo->query("SELECT id, `{$colNomeUsr}` AS nome_exibicao FROM `{$tabUsr}`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $uid = (int) ($r['id'] ?? 0);
                $nm  = trim((string) ($r['nome_exibicao'] ?? ''));
                if ($uid > 0 && $nm !== '' && !isset($mapa[$uid])) {
                    $mapa[$uid] = mb_strtoupper($nm, 'UTF-8');
                }
            }
        } catch (Throwable $e) {
        }
    }
    return $mapa;
}

function iniBytes($v): int
{
    $v = trim((string) $v);
    if ($v === '') {
        return 0;
    }
    $mult = ['g' => 1073741824, 'm' => 1048576, 'k' => 1024][strtolower(substr($v, -1))] ?? 1;
    return (int) ((float) $v * $mult);
}

function fmtBytes(int $b): string
{
    if ($b < 1024) {
        return $b . ' B';
    }
    $v = (float) $b;
    $u = ['KB', 'MB', 'GB'];
    $i = -1;
    do {
        $v /= 1024;
        $i++;
    } while ($v >= 1024 && $i < 2);
    return number_format($v, $v < 10 ? 1 : 0, ',', '.') . ' ' . $u[$i];
}

// Nome original limpo e limitado a 100 caracteres (tamanho da coluna "nome"), preservando a extensão
function nomeOriginal(string $n): string
{
    $n = basename(str_replace('\\', '/', $n));
    if (function_exists('mb_scrub')) {
        $n = mb_scrub($n, 'UTF-8');
    } else {
        $n = @iconv('UTF-8', 'UTF-8//IGNORE', $n) ?: $n;
    }
    $n = trim(preg_replace('/[\x00-\x1F\x7F]+/u', '', $n));
    if ($n === '') {
        $n = 'arquivo';
    }
    if (mb_strlen($n, 'UTF-8') <= 100) {
        return $n;
    }
    $ext  = pathinfo($n, PATHINFO_EXTENSION);
    $base = pathinfo($n, PATHINFO_FILENAME);
    $lim  = 100 - ($ext !== '' ? mb_strlen($ext, 'UTF-8') + 1 : 0);
    return mb_substr($base, 0, max(1, $lim), 'UTF-8') . ($ext !== '' ? '.' . $ext : '');
}

// Cria a pasta de anexos e bloqueia o acesso direto pelo navegador
function pastaAnexosPronta(string $dir): bool
{
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return false;
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess',
            "# Acesso direto bloqueado: os anexos são entregues somente pelo anexo.php\n" .
            "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n" .
            "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
    if (!is_file($dir . '/index.html')) {
        @file_put_contents($dir . '/index.html', '');
    }
    return is_writable($dir);
}

function consultarOcorrenciasParaAnexos(?PDO $pdo, string $tabAnd, string $tabAnexos, string $termoAluno, string $statusFiltro): array
{
    if (!($pdo instanceof PDO)) {
        throw new RuntimeException('Conexão com o banco de dados indisponível.');
    }

    $colTipoDesc  = detectarColunaDescricaoTipo($pdo);
    $colSexoAluno = detectarColunaSexoAluno($pdo);
    $temAnd       = tabelaExiste($pdo, $tabAnd);
    $temAnx       = tabelaExiste($pdo, $tabAnexos);
    $raizSite     = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $mapaNomes    = mapaNomesUsuarios($pdo);

    $colStatus = $temAnd
        ? "COALESCE(NULLIF(an.status_atual, ''), o.status)"
        : "o.status";

    $joinAnd = $temAnd
        ? "LEFT JOIN `{$tabAnd}` an
                  ON an.id = (SELECT MAX(x.id) FROM `{$tabAnd}` x WHERE x.ocorrencia = o.id)"
        : '';

    $qtdSql = $temAnx
        ? "(SELECT COUNT(*) FROM `{$tabAnexos}` cm WHERE cm.ocorrencia = o.id)"
        : "0";

    $ultDataSql = $temAnx
        ? "(SELECT MAX(cm2.created_at) FROM `{$tabAnexos}` cm2 WHERE cm2.ocorrencia = o.id)"
        : "o.created_at";

    $ultUsrSql = $temAnx
        ? "COALESCE((SELECT CAST(cm3.usuario AS CHAR) FROM `{$tabAnexos}` cm3 WHERE cm3.ocorrencia = o.id ORDER BY cm3.id DESC LIMIT 1), '')"
        : "''";

    $selectSexo = $colSexoAluno ? "COALESCE(a.`{$colSexoAluno}`, '') AS aluno_sexo" : "'' AS aluno_sexo";

    $where  = [];
    $params = [];

    $termoLimpo = mb_strtoupper(trim($termoAluno), 'UTF-8');
    if ($termoLimpo !== '') {
        $escaped = addcslashes($termoLimpo, '%_\\');
        $where[] = '(UPPER(TRIM(a.codigo)) = :codigo OR UPPER(a.nome) LIKE :nome)';
        $params[':codigo'] = $termoLimpo;
        $params[':nome']   = '%' . $escaped . '%';
    }

    $statusLimpo = mb_strtoupper(trim($statusFiltro), 'UTF-8');
    if ($statusLimpo !== '') {
        $where[] = "UPPER(TRIM({$colStatus})) = :status";
        $params[':status'] = $statusLimpo;
    }

    $sql = "SELECT
                o.id,
                a.codigo AS aluno_codigo,
                a.nome   AS aluno_nome,
                {$selectSexo},
                COALESCE(t.`{$colTipoDesc}`, 'NÃO INFORMADO') AS tipo_descricao,
                o.gravidade,
                {$colStatus} AS status,
                o.created_at,
                COALESCE({$ultDataSql}, o.created_at) AS ultima_modificacao,
                {$ultUsrSql} AS ultimo_usuario_raw,
                {$qtdSql} AS qtd_anexos
            FROM juridico_ocorrencias o
            INNER JOIN alunos a ON a.id = o.aluno
            LEFT JOIN tipos t   ON t.id = o.tipo
            {$joinAnd}";

    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY o.created_at DESC, o.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($linhas as &$item) {
        $item['id']             = (int) ($item['id'] ?? 0);
        $item['aluno_codigo']   = mb_strtoupper(trim((string) ($item['aluno_codigo'] ?? '')), 'UTF-8');
        $item['aluno_nome']     = mb_strtoupper(trim((string) ($item['aluno_nome'] ?? '')), 'UTF-8');
        $item['aluno_sexo']     = strtoupper(trim((string) ($item['aluno_sexo'] ?? '')));
        $item['tipo_descricao'] = mb_strtoupper(trim((string) ($item['tipo_descricao'] ?? 'NÃO INFORMADO')), 'UTF-8');
        $item['gravidade']      = mb_strtoupper(trim((string) ($item['gravidade'] ?? '')), 'UTF-8');
        $item['status']         = mb_strtoupper(trim((string) ($item['status'] ?? '')), 'UTF-8');
        $item['qtd_anexos']     = (int) ($item['qtd_anexos'] ?? 0);
        $item['created_at_fmt'] = formatarDataHoraBr($item['created_at'] ?? null);
        $item['ultima_modificacao_fmt'] = formatarDataHoraBr($item['ultima_modificacao'] ?? null);

        $usrRaw = trim((string) ($item['ultimo_usuario_raw'] ?? ''));
        if ($usrRaw === '') {
            $item['ultimo_usuario'] = '—';
        } elseif (ctype_digit($usrRaw)) {
            $uid = (int) $usrRaw;
            $item['ultimo_usuario'] = $mapaNomes[$uid] ?? ('USUÁRIO #' . $uid);
        } else {
            $item['ultimo_usuario'] = mb_strtoupper($usrRaw, 'UTF-8');
        }
        unset($item['ultimo_usuario_raw']);

        $item['foto_url'] = resolverFotoAlunoJuridico($item['aluno_codigo'], $item['aluno_sexo'], $raizSite);
    }
    unset($item);

    return $linhas;
}

function consultarHistoricoAnexos(?PDO $pdo, string $tabAnexos, string $tabAnd, int $ocorrenciaId): array
{
    if (!($pdo instanceof PDO)) {
        throw new RuntimeException('Conexão com o banco de dados indisponível.');
    }

    $colTipoDesc = detectarColunaDescricaoTipo($pdo);

    $stmtOcorr = $pdo->prepare(
        "SELECT
            o.id,
            a.codigo AS aluno_codigo,
            a.nome   AS aluno_nome,
            COALESCE(t.`{$colTipoDesc}`, 'NÃO INFORMADO') AS tipo_descricao,
            o.gravidade,
            o.status AS status_inicial,
            o.created_at
         FROM juridico_ocorrencias o
         INNER JOIN alunos a ON a.id = o.aluno
         LEFT JOIN tipos t   ON t.id = o.tipo
         WHERE o.id = :id
         LIMIT 1"
    );
    $stmtOcorr->execute([':id' => $ocorrenciaId]);
    $ocorr = $stmtOcorr->fetch(PDO::FETCH_ASSOC);

    if (!$ocorr) {
        throw new RuntimeException('Processo não encontrado.');
    }

    $statusVigente = trim((string) ($ocorr['status_inicial'] ?? ''));
    if (tabelaExiste($pdo, $tabAnd)) {
        try {
            $q = $pdo->prepare(
                "SELECT status_atual FROM `{$tabAnd}`
                  WHERE ocorrencia = :id
                  ORDER BY id DESC LIMIT 1"
            );
            $q->execute([':id' => $ocorrenciaId]);
            $ultimo = $q->fetchColumn();
            if ($ultimo !== false && $ultimo !== null && trim((string) $ultimo) !== '') {
                $statusVigente = trim((string) $ultimo);
            }
        } catch (Throwable $e) {
        }
    }

    $anexos     = [];
    $bytesTotal = 0;

    if (tabelaExiste($pdo, $tabAnexos)) {
        $stmtAx = $pdo->prepare(
            "SELECT id, caminho, nome, usuario, descricao, created_at
               FROM `{$tabAnexos}`
              WHERE ocorrencia = :id
              ORDER BY created_at ASC, id ASC"
        );
        $stmtAx->execute([':id' => $ocorrenciaId]);
        $rows = $stmtAx->fetchAll(PDO::FETCH_ASSOC);

        $mapaNomes = mapaNomesUsuarios($pdo);

        foreach ($rows as $idx => $row) {
            $id         = (int) ($row['id'] ?? 0);
            $fisico     = ANX_RAIZ . '/' . $row['caminho'];
            $existe     = is_file($fisico);
            $bytes      = $existe ? (int) filesize($fisico) : 0;
            $bytesTotal += $bytes;
            $ext        = strtolower(pathinfo((string) $row['caminho'], PATHINFO_EXTENSION));
            $usuario    = (int) ($row['usuario'] ?? 0);
            $autor      = $usuario > 0 ? ($mapaNomes[$usuario] ?? ('USUÁRIO #' . $usuario)) : 'NÃO INFORMADO';

            $anexos[] = [
                'id'             => $id,
                'sequencia'      => $idx + 1,
                'nome'           => mb_strtoupper(trim((string) $row['nome']), 'UTF-8'),
                'descricao'      => trim((string) ($row['descricao'] ?? '')),
                'autor'          => $autor,
                'ext'            => $ext,
                'tamanho'        => $existe ? fmtBytes($bytes) : '',
                'existe'         => $existe,
                'created_at_fmt' => formatarDataHoraBr($row['created_at'] ?? null),
                'baixar'         => $existe ? ANX_ENDPOINT . '?arquivo=' . $id : '',
                'ver'            => $existe && in_array($ext, ANX_VISUALIZAVEIS, true) ? ANX_ENDPOINT . '?arquivo=' . $id . '&ver=1' : '',
            ];
        }
    }

    return [
        'ocorrencia' => [
            'id'             => (int) $ocorr['id'],
            'aluno_codigo'   => mb_strtoupper(trim((string) ($ocorr['aluno_codigo'] ?? '')), 'UTF-8'),
            'aluno_nome'     => mb_strtoupper(trim((string) ($ocorr['aluno_nome'] ?? '')), 'UTF-8'),
            'tipo_descricao' => mb_strtoupper(trim((string) ($ocorr['tipo_descricao'] ?? 'NÃO INFORMADO')), 'UTF-8'),
            'gravidade'      => mb_strtoupper(trim((string) ($ocorr['gravidade'] ?? '')), 'UTF-8'),
            'status_vigente' => mb_strtoupper($statusVigente, 'UTF-8'),
            'created_at_fmt' => formatarDataHoraBr($ocorr['created_at'] ?? null),
        ],
        'anexos' => $anexos,
        'resumo' => [
            'total'   => count($anexos),
            'tamanho' => fmtBytes($bytesTotal),
        ],
    ];
}

/* ---------- Limite de upload (menor valor entre o sistema e o PHP) ---------- */
$LIMITE = min(array_filter([ANX_TAM_MAX, iniBytes(ini_get('upload_max_filesize')), iniBytes(ini_get('post_max_size'))]));

/* ---------- Entrega do arquivo (baixar ou abrir no navegador) ---------- */
if ($ehArquivo) {
    $idArq = (int) $_GET['arquivo'];
    $ver   = !empty($_GET['ver']);

    $falha = function (int $cod, string $msg): void {
        http_response_code($cod);
        header('Content-Type: text/plain; charset=utf-8');
        echo $msg;
        exit;
    };

    if (!($pdo instanceof PDO)) {
        $falha(500, 'Conexão com o banco de dados indisponível.');
    }
    if ($idArq <= 0) {
        $falha(400, 'Anexo inválido.');
    }

    try {
        $q = $pdo->prepare("SELECT caminho, nome FROM `{$TAB_ANEXOS}` WHERE id = :id LIMIT 1");
        $q->execute([':id' => $idArq]);
        $anx = $q->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $falha(500, 'Erro ao consultar o anexo.');
    }
    if (!$anx) {
        $falha(404, 'Anexo não encontrado.');
    }

    $base = realpath(ANX_PASTA_FISICA);
    $arq  = realpath(ANX_RAIZ . '/' . $anx['caminho']);
    if (!$base || !$arq || strpos($arq, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($arq)) {
        $falha(404, 'O arquivo deste anexo não foi encontrado no servidor.');
    }

    session_write_close();
    $mime   = (new finfo(FILEINFO_MIME_TYPE))->file($arq) ?: 'application/octet-stream';
    $ext    = strtolower(pathinfo($arq, PATHINFO_EXTENSION));
    $inline = $ver && in_array($ext, ANX_VISUALIZAVEIS, true);
    $ascii  = preg_replace('/[^\x20-\x7E]|["\\\\]/', '_', $anx['nome']);

    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($arq));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($anx['nome']));
    readfile($arq);
    exit;
}

/* ---------- Gravação do anexo (Ajax, FormData) ---------- */
if ($ehPost) {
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

    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $responder(false, 'O arquivo excede o limite de envio do servidor (' . fmtBytes($LIMITE) . ').');
    }

    $ocorrenciaId = (int) ($_POST['ocorrencia'] ?? 0);
    $descricao    = mb_strtoupper(trim((string) ($_POST['descricao'] ?? '')), 'UTF-8');
    $arq          = $_FILES['arquivo'] ?? null;

    if ($ocorrenciaId <= 0) {
        $responder(false, 'Selecione um processo na listagem.');
    }
    if (mb_strlen($descricao, 'UTF-8') > 255) {
        $responder(false, 'A descrição deve ter no máximo 255 caracteres.');
    }
    if (!$arq || is_array($arq['name'])) {
        $responder(false, 'Selecione um arquivo para anexar.');
    }

    $errosUpload = [
        UPLOAD_ERR_INI_SIZE   => 'O arquivo excede o limite do servidor (' . fmtBytes($LIMITE) . ').',
        UPLOAD_ERR_FORM_SIZE  => 'O arquivo excede o limite permitido (' . fmtBytes($LIMITE) . ').',
        UPLOAD_ERR_PARTIAL    => 'O envio foi interrompido antes de terminar. Tente novamente.',
        UPLOAD_ERR_NO_FILE    => 'Selecione um arquivo para anexar.',
        UPLOAD_ERR_NO_TMP_DIR => 'O servidor está sem pasta temporária para uploads.',
        UPLOAD_ERR_CANT_WRITE => 'O servidor não conseguiu gravar o arquivo temporário.',
        UPLOAD_ERR_EXTENSION  => 'O envio foi bloqueado por uma extensão do PHP.',
    ];
    if ($arq['error'] !== UPLOAD_ERR_OK) {
        $responder(false, $errosUpload[$arq['error']] ?? 'Falha no envio do arquivo.');
    }
    if (!is_uploaded_file($arq['tmp_name'])) {
        $responder(false, 'Arquivo de envio inválido.');
    }

    $tamanho = (int) $arq['size'];
    if ($tamanho <= 0) {
        $responder(false, 'O arquivo selecionado está vazio.');
    }
    if ($tamanho > $LIMITE) {
        $responder(false, 'O arquivo tem ' . fmtBytes($tamanho) . '; o limite é ' . fmtBytes($LIMITE) . '.');
    }

    $original = nomeOriginal($arq['name']);
    $ext      = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    if (!isset(ANX_EXTENSOES[$ext])) {
        $responder(false, 'Tipo de arquivo não permitido. Envie: ' . strtoupper(implode(', ', array_keys(ANX_EXTENSOES))) . '.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($arq['tmp_name']) ?: '';
    if (!in_array($mime, ANX_EXTENSOES[$ext], true)) {
        $responder(false, 'O conteúdo do arquivo não corresponde à extensão .' . $ext . '.');
    }

    if (!tabelaExiste($pdo, $TAB_ANEXOS)) {
        $responder(false, 'A tabela juridico_anexos não foi encontrada no banco de dados.');
    }

    $digitadorId = resolverIdDigitador($pdo, $sessao);
    if ($digitadorId <= 0) {
        $responder(false, 'Não foi possível identificar o usuário digitador na sessão.');
    }

    try {
        $q = $pdo->prepare('SELECT 1 FROM juridico_ocorrencias WHERE id = :id LIMIT 1');
        $q->execute([':id' => $ocorrenciaId]);
        if (!$q->fetchColumn()) {
            $responder(false, 'Processo não encontrado. Atualize a listagem.');
        }
    } catch (Throwable $e) {
        $responder(false, 'Erro ao consultar o processo.');
    }

    if (!pastaAnexosPronta(ANX_PASTA_FISICA)) {
        $responder(false, 'Não foi possível preparar a pasta de anexos no servidor. Verifique a permissão de escrita em /prisma/uploads/juridico.');
    }

    $arquivoNovo = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $destino     = ANX_PASTA_FISICA . '/' . $arquivoNovo;
    $caminho     = ANX_PASTA_REL . '/' . $arquivoNovo;

    if (!move_uploaded_file($arq['tmp_name'], $destino)) {
        $responder(false, 'Não foi possível gravar o arquivo no servidor.');
    }
    @chmod($destino, 0644);

    $agoraSql = date('Y-m-d H:i:s');

    try {
        $stmtIns = $pdo->prepare(
            "INSERT INTO `{$TAB_ANEXOS}`
                (ocorrencia, caminho, nome, usuario, descricao, created_at)
             VALUES
                (:ocorrencia, :caminho, :nome, :usuario, :descricao, :created_at)"
        );
        $stmtIns->execute([
            ':ocorrencia' => $ocorrenciaId,
            ':caminho'    => $caminho,
            ':nome'       => $original,
            ':usuario'    => $digitadorId,
            ':descricao'  => $descricao !== '' ? $descricao : null,
            ':created_at' => $agoraSql,
        ]);

        $novoId = (int) $pdo->lastInsertId();

        $c = $pdo->prepare("SELECT COUNT(*) FROM `{$TAB_ANEXOS}` WHERE ocorrencia = :id");
        $c->execute([':id' => $ocorrenciaId]);
        $total = (int) $c->fetchColumn();

        $responder(true, 'Anexo #' . $novoId . ' registrado com sucesso!', [
            'id'             => $novoId,
            'ocorrencia_id'  => $ocorrenciaId,
            'nome'           => $original,
            'total'          => $total,
            'created_at'     => $agoraSql,
            'created_at_fmt' => formatarDataHoraBr($agoraSql),
        ]);
    } catch (PDOException $e) {
        @unlink($destino);
        if ($e->getCode() === '23000') {
            $responder(false, 'O banco recusou o registro (chave estrangeira). Confira se o usuário logado (ID ' . $digitadorId . ') existe na tabela referenciada pela coluna "usuario".');
        }
        $responder(false, 'Erro ao gravar o anexo na tabela juridico_anexos: ' . $e->getMessage());
    }
}

/* ---------- Resposta JSON: listagem filtrada ou histórico de anexos ---------- */
$filtroAluno       = trim((string) ($_GET['aluno'] ?? ''));
$filtroStatus      = trim((string) ($_GET['status'] ?? ''));
$paginaAtual       = max(1, (int) ($_GET['pagina_num'] ?? $_GET['p'] ?? 1));
$porPagina         = 2;
$STATUS_PERMITIDOS = ['ABERTURA / INVESTIGAÇÃO', 'ACOMPANHAMENTO DA SITUAÇÃO', 'EM ANDAMENTO', 'ENCERRADA'];

if ($filtroStatus !== '' && !in_array(mb_strtoupper($filtroStatus, 'UTF-8'), $STATUS_PERMITIDOS, true)) {
    $filtroStatus = '';
}

if ($ehAjax) {
    header('Content-Type: application/json; charset=utf-8');
    $flagsJson = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    if (isset($_GET['historico']) && $_GET['historico'] === '1') {
        $idOcorr = (int) ($_GET['ocorrencia'] ?? 0);
        if ($idOcorr <= 0) {
            http_response_code(400);
            echo json_encode([
                'status'   => 'error',
                'sucesso'  => false,
                'mensagem' => 'Processo inválido para consulta dos anexos.',
            ], $flagsJson);
            exit;
        }

        try {
            $dadosHist = consultarHistoricoAnexos($pdo, $TAB_ANEXOS, $TAB_ANDAMENTOS, $idOcorr);
            echo json_encode(array_merge([
                'status'  => 'success',
                'sucesso' => true,
            ], $dadosHist), $flagsJson);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'status'   => 'error',
                'sucesso'  => false,
                'mensagem' => 'Erro ao carregar os anexos: ' . $e->getMessage(),
            ], $flagsJson);
        }
        exit;
    }

    try {
        $registros = consultarOcorrenciasParaAnexos($pdo, $TAB_ANDAMENTOS, $TAB_ANEXOS, $filtroAluno, $filtroStatus);
        $totalAnexosGeral = array_sum(array_map(static fn($r) => (int) ($r['qtd_anexos'] ?? 0), $registros));
        echo json_encode([
            'status'       => 'success',
            'sucesso'      => true,
            'total'        => count($registros),
            'total_anexos' => $totalAnexosGeral,
            'registros'    => $registros,
        ], $flagsJson);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'status'   => 'error',
            'sucesso'  => false,
            'mensagem' => 'Erro ao consultar ocorrências para anexos: ' . $e->getMessage(),
        ], $flagsJson);
    }
    exit;
}

/* ---------- Carga inicial da página ---------- */
$registrosIniciais = [];
$erroConsulta      = '';

try {
    $registrosIniciais = consultarOcorrenciasParaAnexos($pdo, $TAB_ANDAMENTOS, $TAB_ANEXOS, $filtroAluno, $filtroStatus);
} catch (Throwable $e) {
    $erroConsulta = 'Erro ao carregar ocorrências jurídicas: ' . $e->getMessage();
}

$totalRegistrosInicial = count($registrosIniciais);
$totalAnexosInicial    = array_sum(array_map(static fn($r) => (int) ($r['qtd_anexos'] ?? 0), $registrosIniciais));
$totalPaginasInicial   = max(1, (int) ceil($totalRegistrosInicial / $porPagina));
if ($paginaAtual > $totalPaginasInicial) {
    $paginaAtual = $totalPaginasInicial;
}
$offsetInicial    = ($paginaAtual - 1) * $porPagina;
$cardsPaginaAtual = array_slice($registrosIniciais, $offsetInicial, $porPagina);

$nomeDigitadorExibicao = mb_strtoupper($sessao['nome'], 'UTF-8');
$usuarioImpressao      = mb_strtoupper($sessao['nome'], 'UTF-8');
$extensoesLista        = array_keys(ANX_EXTENSOES);
$dentroDoSistema       = defined('DENTRO_DO_SISTEMA');

$cssPath = ANX_RAIZ . '/estilos/anexos.css';
$jsPath  = ANX_RAIZ . '/scripts/anexos.js';
$cssVer  = is_file($cssPath) ? (string) filemtime($cssPath) : '1';
$jsVer   = is_file($jsPath)  ? (string) filemtime($jsPath)  : '1';

$configJs = [
    'endpoint'            => ANX_ENDPOINT,
    'usuarioImp'          => $usuarioImpressao,
    'extensoesPermitidas' => $extensoesLista,
    'limiteBytes'         => (int) $LIMITE,
    'limiteTxt'           => fmtBytes($LIMITE),
    'porPagina'           => (int) $porPagina,
    'paginaAtual'         => (int) $paginaAtual,
    'registrosIniciais'   => $registrosIniciais,
];
?>
<?php if (!$dentroDoSistema): ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Anexos das Ocorrências Jurídicas — PRISMA</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/prisma/estilos/anexos.css?v=<?= e($cssVer) ?>">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<?php else: ?>
    <!-- Oculta suavemente até a folha de estilo ser aplicada para evitar piscada (FOUC) -->
    <style id="jur-anexos-fouc-guard">#jurAnexosRoot{opacity:0;}</style>
    <link
        rel="stylesheet"
        href="/prisma/estilos/anexos.css?v=<?= e($cssVer) ?>"
        onload="var g=document.getElementById('jur-anexos-fouc-guard');if(g)g.remove();"
        onerror="var g=document.getElementById('jur-anexos-fouc-guard');if(g)g.remove();"
    >
    <noscript><style>#jurAnexosRoot{opacity:1 !important;}</style></noscript>
<?php endif; ?>

    <div class="jur-wrap" id="jurAnexosRoot">
        <nav class="jur-path-bar" aria-label="Caminho da tela">
            <a href="/prisma/blank.php?pagina=dashboard" data-spa-nav="1">Início</a>
            <span class="jur-path-sep">/</span>
            <span class="jur-path-item"><i class="fa fa-gavel"></i> ocorrencias</span>
            <span class="jur-path-sep">/</span>
            <span class="jur-path-item"><i class="fa fa-paperclip"></i> anexo</span>
        </nav>

        <div class="jur-card">
            <div class="jur-card-header">
                <span><i class="fa fa-paperclip"></i> Anexos das Ocorrências Jurídicas</span>
                <div class="jur-header-totais">
                    <span class="jur-counter-badge" id="total-anexos-badge">
                        <i class="fa fa-files-o"></i>
                        <span id="total-anexos-txt"><?= $totalAnexosInicial ?> anexo(s)</span>
                    </span>
                    <span class="jur-counter-badge" id="total-badge">
                        <i class="fa fa-th-large"></i>
                        <span id="total-txt"><?= $totalRegistrosInicial ?> registro(s)</span>
                    </span>
                </div>
            </div>

            <div class="jur-card-body">
                <?php if ($erroConsulta !== ''): ?>
                    <div class="jur-aviso"><i class="fa fa-exclamation-triangle"></i> <?= e($erroConsulta) ?></div>
                <?php endif; ?>

                <form id="form-filtros" class="filtros-grid" action="/prisma/blank.php" method="get">
                    <input type="hidden" name="pagina" value="ocorrencias/anexo">

                    <div>
                        <label class="lbl" for="filtro-aluno">Aluno (código ou parte do nome)</label>
                        <div class="field">
                            <span class="ico"><i class="fa fa-graduation-cap"></i></span>
                            <input
                                type="text"
                                id="filtro-aluno"
                                name="aluno"
                                value="<?= e($filtroAluno) ?>"
                                placeholder="DIGITE O CÓDIGO OU PARTE DO NOME DO ALUNO"
                                autocomplete="off"
                            >
                        </div>
                    </div>

                    <div>
                        <label class="lbl" for="filtro-status">Status da ocorrência</label>
                        <div class="field">
                            <span class="ico"><i class="fa fa-filter"></i></span>
                            <select id="filtro-status" name="status">
                                <option value="">TODOS OS STATUS</option>
                                <?php foreach ($STATUS_PERMITIDOS as $st): ?>
                                    <option value="<?= e($st) ?>" <?= mb_strtoupper($filtroStatus, 'UTF-8') === $st ? 'selected' : '' ?>>
                                        <?= e($st) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="filtros-acoes">
                        <button type="button" class="btn-prisma btn-prisma-light" id="btn-limpar-filtros">
                            <i class="fa fa-eraser"></i> Limpar
                        </button>
                    </div>
                </form>

                <div id="grid-ocorrencias">
                    <?php if (empty($cardsPaginaAtual)): ?>
                        <div class="estado-vazio">
                            <i class="fa fa-folder-open-o"></i>
                            Nenhuma ocorrência jurídica encontrada para os filtros informados.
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
                                    } elseif ($stUpper === 'ENCERRADA') {
                                        $clsSt = 'st-encerrada';
                                    } elseif ($stUpper === 'ACOMPANHAMENTO DA SITUAÇÃO') {
                                        $clsSt = 'st-acompanhamento';
                                    }

                                    $grUpper = mb_strtoupper($reg['gravidade'], 'UTF-8');
                                    $clsGr = 'gr-media';
                                    if ($grUpper === 'BAIXA') {
                                        $clsGr = 'gr-baixa';
                                    } elseif ($grUpper === 'ALTA') {
                                        $clsGr = 'gr-alta';
                                    } elseif ($grUpper === 'CRÍTICA' || $grUpper === 'CRITICA') {
                                        $clsGr = 'gr-critica';
                                    }

                                    $sxPadrao = ($reg['aluno_sexo'] === 'F' || $reg['aluno_sexo'] === 'FEMININO' || $reg['aluno_sexo'] === 'FEM')
                                        ? '/prisma/uploads/alunos/imgSemFeminino.jpg'
                                        : '/prisma/uploads/alunos/imgSemMasculino.jpg';
                                ?>
                                <article
                                    class="jur-ocorrencia-card"
                                    data-id="<?= (int) $reg['id'] ?>"
                                    data-codigo="<?= e($reg['aluno_codigo']) ?>"
                                    data-nome="<?= e($reg['aluno_nome']) ?>"
                                    data-tipo="<?= e($reg['tipo_descricao']) ?>"
                                    data-gravidade="<?= e($reg['gravidade']) ?>"
                                    data-status="<?= e($reg['status']) ?>"
                                    data-criado="<?= e($reg['created_at_fmt']) ?>"
                                    data-anexos="<?= (int) $reg['qtd_anexos'] ?>"
                                >
                                    <header class="jur-oc-card-header" title="<?= e($reg['tipo_descricao']) ?>">
                                        <div class="jur-oc-tipo-header">
                                            <i class="fa fa-tag"></i>
                                            <span><?= e($reg['tipo_descricao']) ?></span>
                                        </div>
                                        <span class="badge-pill <?= $clsGr ?>" title="Gravidade">
                                            <i class="fa fa-exclamation-circle"></i>
                                            <?= e($grUpper !== '' ? $grUpper : 'NÃO INFORMADA') ?>
                                        </span>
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
                                                <span class="jur-oc-nome-destaque"><?= e($reg['aluno_nome']) ?></span>
                                            </div>
                                        </div>

                                        <div class="jur-oc-badges">
                                            <span class="badge-pill <?= $clsSt ?>" title="Status">
                                                <i class="fa fa-info-circle"></i>
                                                <?= e($reg['status'] !== '' ? $reg['status'] : 'NÃO INFORMADO') ?>
                                            </span>

                                            <div class="jur-oc-acoes-card">
                                                <span class="qtd-pill <?= $reg['qtd_anexos'] > 0 ? 'tem' : '' ?>" title="Quantidade de anexos">
                                                    <?= (int) $reg['qtd_anexos'] ?>
                                                </span>
                                                <button
                                                    type="button"
                                                    class="btn-icone-acao btn-icone-visualizar btn-visualizar-anexos"
                                                    data-tooltip="Visualizar anexos"
                                                    aria-label="Visualizar anexos"
                                                >
                                                    <i class="fa fa-clock-o" aria-hidden="true"></i>
                                                </button>
                                                <button
                                                    type="button"
                                                    class="btn-icone-acao btn-icone-imprimir-card btn-imprimir-card"
                                                    data-tooltip="Imprimir relatório (PDF)"
                                                    aria-label="Imprimir relatório (PDF)"
                                                >
                                                    <i class="fa fa-print" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </div>

                                        <div class="jur-oc-datas">
                                            <div class="jur-oc-data-linha">
                                                <span class="jur-oc-data-lbl"><i class="fa fa-calendar-plus-o"></i> Criação:</span>
                                                <span class="jur-oc-data-val"><?= e($reg['created_at_fmt']) ?></span>
                                            </div>
                                            <div class="jur-oc-data-linha">
                                                <span class="jur-oc-data-lbl"><i class="fa fa-clock-o"></i> Último anexo:</span>
                                                <span class="jur-oc-data-val"><?= e($reg['ultima_modificacao_fmt']) ?></span>
                                            </div>
                                            <div class="jur-oc-data-linha">
                                                <span class="jur-oc-data-lbl"><i class="fa fa-user-o"></i> Último usuário:</span>
                                                <span class="jur-oc-usuario-val"><?= e($reg['ultimo_usuario']) ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="paginacao-ocorrencias">
                    <?php if ($totalRegistrosInicial > 0): ?>
                        <?php
                            $inicioExibido = $offsetInicial + 1;
                            $fimExibido    = min($totalRegistrosInicial, $offsetInicial + count($cardsPaginaAtual));
                        ?>
                        <div class="paginacao-container">
                            <div class="paginacao-info">
                                Exibindo <strong><?= $inicioExibido ?>–<?= $fimExibido ?></strong> de <strong><?= $totalRegistrosInicial ?></strong> ocorrência(s) · Página <strong><?= $paginaAtual ?></strong> de <strong><?= $totalPaginasInicial ?></strong>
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

    <!-- Modal Popup: Novo Anexo -->
    <div class="jur-modal-backdrop" id="modal-anexo" role="dialog" aria-modal="true" aria-labelledby="modal-anexo-titulo" aria-hidden="true">
        <div class="jur-modal-box">
            <div class="jur-modal-header">
                <h2 id="modal-anexo-titulo"><i class="fa fa-paperclip"></i> Novo Anexo</h2>
                <button type="button" class="jur-modal-close" id="btn-fechar-modal" aria-label="Fechar modal">
                    <i class="fa fa-times"></i>
                </button>
            </div>

            <div class="jur-modal-body">
                <div class="jur-resumo-ocorrencia">
                    <div class="jur-resumo-item">
                        <span>Protocolo / ID</span>
                        <b id="res-id">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Código do Aluno</span>
                        <b id="res-codigo">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Gravidade / Tipo</span>
                        <b id="res-grav-tipo">—</b>
                    </div>
                    <div class="jur-resumo-item span-full">
                        <span>Nome Completo do Aluno</span>
                        <b id="res-nome">—</b>
                    </div>
                </div>

                <form id="form-anexo" novalidate>
                    <input type="hidden" id="ocorrencia-id" name="ocorrencia">

                    <div class="modal-cols">
                        <div class="full">
                            <label class="lbl">Arquivo *</label>
                            <div id="anexo-drop" class="drop" role="button" tabindex="0" aria-label="Selecionar arquivo">
                                <i class="fa fa-cloud-arrow-up"></i>
                                <span class="drop-tit">Clique aqui ou arraste o arquivo para esta área</span>
                                <span class="drop-sub">
                                    <?= e(implode(', ', array_map('strtoupper', $extensoesLista))) ?> · até <?= e(fmtBytes($LIMITE)) ?>
                                </span>
                            </div>
                            <input type="file" id="anexo-arquivo" class="input-oculto" accept="<?= e('.' . implode(',.', $extensoesLista)) ?>" tabindex="-1">

                            <div class="arq-sel" id="anexo-sel" hidden>
                                <span class="arq-ico" id="arq-ico"><i class="fa-solid fa-file"></i></span>
                                <div class="arq-info">
                                    <div class="arq-nome" id="arq-nome">—</div>
                                    <div class="arq-tam" id="arq-tam">—</div>
                                </div>
                                <button type="button" class="arq-tirar" id="arq-tirar" title="Remover arquivo" aria-label="Remover arquivo">
                                    <i class="fa fa-times"></i>
                                </button>
                            </div>

                            <div class="prog" id="anexo-prog" hidden>
                                <span id="anexo-prog-bar"></span>
                            </div>
                        </div>

                        <div class="full">
                            <label class="lbl" for="descricao-anexo">Descrição do anexo</label>
                            <div class="field">
                                <span class="ico"><i class="fa fa-align-left"></i></span>
                                <textarea
                                    id="descricao-anexo"
                                    name="descricao"
                                    maxlength="255"
                                    placeholder="EX.: CÓPIA DO BOLETIM DE OCORRÊNCIA REGISTRADO NA DELEGACIA."
                                ></textarea>
                            </div>
                            <div class="contador"><span id="descricao-contador">0</span>/255</div>
                        </div>

                        <div>
                            <label class="lbl" for="digitador-nome">Digitador</label>
                            <div class="field ro">
                                <span class="ico"><i class="fa fa-user-pen"></i></span>
                                <input type="text" id="digitador-nome" value="<?= e($nomeDigitadorExibicao) ?>" readonly tabindex="-1">
                            </div>
                        </div>

                        <div>
                            <label class="lbl" for="data-digitacao">Data e hora do envio</label>
                            <div class="field ro">
                                <span class="ico"><i class="fa fa-calendar-days"></i></span>
                                <input type="text" id="data-digitacao" readonly tabindex="-1">
                            </div>
                        </div>
                    </div>

                    <div class="modal-acoes">
                        <button type="button" class="btn-prisma btn-prisma-light" id="btn-cancelar-modal">
                            <i class="fa fa-times"></i> Cancelar
                        </button>
                        <button type="submit" id="btn-salvar-anexo" class="btn-prisma btn-prisma-primary">
                            <i class="fa fa-save"></i> <span id="btn-salvar-txt">Gravar Anexo</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Popup: Linha do Tempo dos Anexos -->
    <div class="jur-modal-backdrop" id="modal-timeline" role="dialog" aria-modal="true" aria-labelledby="modal-timeline-titulo" aria-hidden="true">
        <div class="jur-modal-box timeline-box">
            <div class="jur-modal-header">
                <h2 id="modal-timeline-titulo"><i class="fa fa-paperclip"></i> Anexos — Linha do Tempo</h2>
                <button type="button" class="jur-modal-close" id="btn-fechar-timeline" aria-label="Fechar linha do tempo">
                    <i class="fa fa-times"></i>
                </button>
            </div>

            <div class="jur-modal-body">
                <div class="jur-resumo-ocorrencia">
                    <div class="jur-resumo-item">
                        <span>Protocolo / ID</span>
                        <b id="tl-res-id">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Código do Aluno</span>
                        <b id="tl-res-codigo">—</b>
                    </div>
                    <div class="jur-resumo-item">
                        <span>Status Vigente</span>
                        <b id="tl-res-status">—</b>
                    </div>
                    <div class="jur-resumo-item span-full">
                        <span>Nome Completo do Aluno</span>
                        <b id="tl-res-nome">—</b>
                    </div>
                </div>

                <div class="tl-cabecalho-barra">
                    <div class="tl-cabecalho-titulo">
                        <i class="fa fa-desktop"></i> Histórico Cronológico dos Anexos
                    </div>
                    <span class="tl-qtd-pill" id="tl-qtd-pill">0 anexo(s)</span>
                </div>

                <div id="tl-conteudo"></div>

                <div class="modal-acoes">
                    <button type="button" class="btn-prisma btn-prisma-light" id="btn-imprimir-historico">
                        <i class="fa fa-print"></i> Imprimir relatório
                    </button>
                    <button type="button" class="btn-prisma btn-prisma-primary" id="btn-novo-da-timeline">
                        <i class="fa fa-paperclip"></i> Novo anexo
                    </button>
                    <button type="button" class="btn-prisma btn-prisma-light" id="btn-fechar-timeline-rodape">
                        <i class="fa fa-times"></i> Fechar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script type="application/json" id="jur-anexos-config"><?= json_encode($configJs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG) ?></script>
    <script src="/prisma/scripts/anexos.js?v=<?= e($jsVer) ?>"></script>

<?php if (!$dentroDoSistema): ?>
</body>
</html>
<?php endif; ?>