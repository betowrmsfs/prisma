<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('America/Cuiaba');

$ehPost = ($_SERVER['REQUEST_METHOD'] === 'POST');
$ehAjax = isset($_GET['ajax']) && $_GET['ajax'] === '1';
$embutidoNoBlank = defined('DENTRO_DO_SISTEMA');

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $caminhosConexao = [
        __DIR__ . '/../../includes/conexao.php',
        __DIR__ . '/../../../config.php',
        __DIR__ . '/../../../conexao.php',
        __DIR__ . '/../includes/conexao.php',
        __DIR__ . '/includes/conexao.php',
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

if (!function_exists('enviarCabecalhoSeg')) {
    function enviarCabecalhoSeg(string $cabecalho): void
    {
        if (!headers_sent()) {
            header($cabecalho);
        }
    }
}

function obterSessaoUsuarioJuridicoTl(): array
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

$sessao = obterSessaoUsuarioJuridicoTl();

if (!$sessao['autenticado']) {
    if ($ehPost || $ehAjax) {
        enviarCabecalhoSeg('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode([
            'status'   => 'error',
            'sucesso'  => false,
            'mensagem' => 'Sessão expirada ou não identificada. Faça login novamente.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!$embutidoNoBlank) {
        enviarCabecalhoSeg('Location: /prisma/login.php');
        exit;
    }
}

$FONTES = [
    'andamento'   => ['tabela' => 'juridico_andamentos',   'autor' => 'digitador', 'rotulo' => 'Andamento',   'plural' => 'Andamentos',   'icone' => 'fa-list-check'],
    'comunicacao' => ['tabela' => 'juridico_comunicacoes', 'autor' => 'digitador', 'rotulo' => 'Comunicação', 'plural' => 'Comunicações', 'icone' => 'fa-envelope'],
    'envolvido'   => ['tabela' => 'juridico_envolvidos',   'autor' => 'digitador', 'rotulo' => 'Envolvido',   'plural' => 'Envolvidos',   'icone' => 'fa-user'],
    'anexo'       => ['tabela' => 'juridico_anexos',       'autor' => 'usuario',   'rotulo' => 'Anexo',       'plural' => 'Anexos',       'icone' => 'fa-paperclip'],
];

$PALAVRAS_ENCERRADO = ['ENCERRAD', 'FINALIZAD', 'CONCLU', 'ARQUIVAD', 'RESOLVID', 'FECHAD', 'CANCELAD', 'BAIXAD'];
$PALAVRAS_PARECER_JURIDICO = ['AGUARDANDO PARECER JURIDICO', 'PARECER JURIDICO'];
$VISUALIZAVEIS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'txt', 'mp3', 'mp4'];
$URL_ANEXO = '/prisma/paginas/ocorrencias/anexo.php';
$DIRETORIOS_ANEXOS = [
    __DIR__,
    dirname(__DIR__, 2),
    dirname(__DIR__, 3),
];
$SITUACOES = ['andamento', 'parecer_juridico', 'encerrada', 'todas'];

if (!defined('TL_COLS_DATA')) {
    define('TL_COLS_DATA', ['created_at', 'data_hora', 'datahora', 'dataHora', 'data', 'dta', 'criado_em', 'dt_registro', 'dtaRegistro']);
    define('TL_COLS_TEXTO', ['relato', 'descricao', 'comentario', 'texto', 'mensagem', 'conteudo', 'andamento', 'despacho', 'observacao', 'observacoes', 'resumo']);
    define('TL_COLS_OCULTAS', ['id', 'ocorrencia', 'digitador', 'usuario', 'registrado_por', 'caminho', 'created_at', 'updated_at', 'senha', 'password', 'token']);
}

if (!function_exists('obterColunasTabelaTl')) {
    function obterColunasTabelaTl(?PDO $pdo, string $tabela): array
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
}

if (!function_exists('tabelaExisteTl')) {
    function tabelaExisteTl(?PDO $pdo, string $tabela): bool
    {
        static $cache = [];
        if (array_key_exists($tabela, $cache)) {
            return $cache[$tabela];
        }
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
            return $cache[$tabela] = (bool) $stmt->fetchColumn();
        } catch (Throwable $e) {
            try {
                $pdo->query("SELECT 1 FROM `{$tabela}` LIMIT 0");
                return $cache[$tabela] = true;
            } catch (Throwable $e2) {
                return $cache[$tabela] = false;
            }
        }
    }
}

if (!function_exists('mapaNomesUsuariosTl')) {
    function mapaNomesUsuariosTl(?PDO $pdo): array
    {
        $mapa = [];
        if (!($pdo instanceof PDO)) {
            return $mapa;
        }
        foreach (['juridico_usuarios', 'usuarios'] as $tabUsr) {
            $colsUsr = obterColunasTabelaTl($pdo, $tabUsr);
            if (empty($colsUsr)) {
                continue;
            }
            $colNomeUsr = null;
            foreach (['nome', 'NOME', 'name', 'usuario', 'USUARIO', 'login', 'email'] as $cNome) {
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
}

if (!function_exists('semAcentoUpTl')) {
    function semAcentoUpTl(string $s): string
    {
        return strtr(mb_strtoupper($s, 'UTF-8'), [
            'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
            'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ç' => 'C',
        ]);
    }
}

if (!function_exists('ehEncerradaTl')) {
    function ehEncerradaTl(string $status, array $palavras): bool
    {
        $s = semAcentoUpTl($status);
        foreach ($palavras as $p) {
            if ($s !== '' && strpos($s, $p) !== false) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('ehParecerJuridicoTl')) {
    function ehParecerJuridicoTl(string $status, array $palavras = []): bool
    {
        $s = semAcentoUpTl($status);
        if ($s === '') {
            return false;
        }
        $lista = !empty($palavras) ? $palavras : ['AGUARDANDO PARECER JURIDICO', 'PARECER JURIDICO'];
        foreach ($lista as $p) {
            $pn = semAcentoUpTl((string) $p);
            if ($pn !== '' && strpos($s, $pn) !== false) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('formatarDataHoraCompletaTl')) {
    function formatarDataHoraCompletaTl($valor): string
    {
        $ts = strtotime((string) $valor);
        return $ts ? date('d/m/Y H:i:s', $ts) : '';
    }
}

if (!function_exists('fotoAlunoJurTl')) {
    function fotoAlunoJurTl($codigo, $sexo): array
    {
        $dirFs  = __DIR__ . '/../../uploads/alunos/';
        $dirUrl = '/prisma/uploads/alunos/';

        $sx     = strtoupper(trim((string) $sexo));
        $padrao = ($sx === 'F' || $sx === 'FEMININO') ? 'imgSemFeminino.jpg' : 'imgSemMasculino.jpg';

        $cod = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $codigo);
        $arq = ($cod !== '' && is_file($dirFs . $cod . '.jpg')) ? $cod . '.jpg' : $padrao;

        return [$dirUrl . $arq, $dirUrl . $padrao];
    }
}

if (!function_exists('fmtBytesTl')) {
    function fmtBytesTl(int $b): string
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
}

if (!function_exists('valorCampoTl')) {
    function valorCampoTl($v): string
    {
        if ($v === null || is_array($v)) {
            return '';
        }
        $v = trim((string) $v);
        if ($v === '' || strpos($v, '0000-00-00') === 0) {
            return '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return date('d/m/Y', strtotime($v));
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $v)) {
            return date('d/m/Y H:i:s', strtotime($v));
        }
        return $v;
    }
}

if (!function_exists('rotuloCampoTl')) {
    function rotuloCampoTl(string $c): string
    {
        static $mapa = [
            'status_atual' => 'Status', 'status_anterior' => 'Status anterior', 'dtaFato' => 'Data do fato',
            'destinatario' => 'Destinatário', 'destinatarios' => 'Destinatários', 'detalhe' => 'Detalhes', 'detalhes' => 'Detalhes', 'comentario' => 'Comentário', 'descricao' => 'Descrição', 'observacao' => 'Observação',
            'observacoes' => 'Observações', 'comunicacao' => 'Comunicação', 'responsavel' => 'Responsável',
            'conteudo' => 'Conteúdo', 'relato' => 'Relato', 'texto' => 'Texto', 'mensagem' => 'Mensagem',
            'andamento' => 'Andamento', 'despacho' => 'Despacho', 'resumo' => 'Resumo', 'assunto' => 'Assunto',
            'tipo' => 'Tipo', 'meio' => 'Meio', 'canal' => 'Canal', 'forma' => 'Forma', 'parentesco' => 'Parentesco',
            'local' => 'Local', 'categoria' => 'Categoria', 'prazo' => 'Prazo', 'nome' => 'Nome', 'gravidade' => 'Gravidade',
        ];
        if (isset($mapa[$c])) {
            return $mapa[$c];
        }
        $c = preg_replace('/^dta(?=[A-Z_])/', 'data ', $c);
        $c = preg_replace('/([a-z])([A-Z])/', '$1 $2', $c);
        $c = mb_strtolower(trim(str_replace('_', ' ', $c)), 'UTF-8');
        return mb_strtoupper(mb_substr($c, 0, 1), 'UTF-8') . mb_substr($c, 1);
    }
}

if (!function_exists('dataDaLinhaTl')) {
    function dataDaLinhaTl(array $r): string
    {
        foreach (TL_COLS_DATA as $c) {
            if (!empty($r[$c]) && strpos((string) $r[$c], '0000-00-00') !== 0 && strtotime((string) $r[$c])) {
                return (string) $r[$c];
            }
        }
        return '';
    }
}

if (!function_exists('textoPrincipalTl')) {
    function textoPrincipalTl(array $r, array $ignorar = []): array
    {
        foreach (TL_COLS_TEXTO as $c) {
            if (in_array($c, $ignorar, true)) {
                continue;
            }
            if (isset($r[$c]) && trim((string) $r[$c]) !== '') {
                return [$c, trim((string) $r[$c])];
            }
        }
        return ['', ''];
    }
}

if (!function_exists('demaisCamposTl')) {
    function demaisCamposTl(array $r, array $excluir): array
    {
        $curtos = $longos = [];
        foreach ($r as $c => $v) {
            if (in_array($c, TL_COLS_OCULTAS, true) || in_array($c, $excluir, true)) {
                continue;
            }
            $val = valorCampoTl($v);
            if ($val === '') {
                continue;
            }
            if (mb_strlen($val) > 90 || strpos($val, "\n") !== false) {
                $longos[] = [rotuloCampoTl($c), $val];
            } else {
                $curtos[] = [rotuloCampoTl($c), $val];
            }
        }
        return [$curtos, $longos];
    }
}

if (!function_exists('pluralTl')) {
    function pluralTl(int $n, string $um, string $varios): string
    {
        return $n . ' ' . ($n === 1 ? $um : $varios);
    }
}

if (!function_exists('formatarDuracaoSegundosTl')) {
    function formatarDuracaoSegundosTl(int $segundos): string
    {
        $segundos = max(0, $segundos);
        $dias = intdiv($segundos, 86400);
        $horas = intdiv($segundos % 86400, 3600);
        $minutos = intdiv($segundos % 3600, 60);

        $partes = [];
        if ($dias > 0) {
            $partes[] = pluralTl($dias, 'dia', 'dias');
        }
        if ($horas > 0) {
            $partes[] = pluralTl($horas, 'hora', 'horas');
        }
        if ($minutos > 0 || !$partes) {
            $partes[] = pluralTl($minutos, 'minuto', 'minutos');
        }

        return implode(', ', $partes);
    }
}

if (!function_exists('iniciaisDeTl')) {
    function iniciaisDeTl(string $n): string
    {
        $p = preg_split('/\s+/', trim($n), -1, PREG_SPLIT_NO_EMPTY);
        if (!$p || preg_match('/^(USUÁRIO|NÃO)/u', $p[0])) {
            return '?';
        }
        return mb_strtoupper(mb_substr($p[0], 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : ''), 'UTF-8');
    }
}

if (!function_exists('iconeArquivoTl')) {
    function iconeArquivoTl(string $ext): string
    {
        $mapa = [
            'pdf' => 'fa-file-pdf', 'jpg' => 'fa-file-image', 'jpeg' => 'fa-file-image', 'png' => 'fa-file-image', 'webp' => 'fa-file-image', 'gif' => 'fa-file-image',
            'mp3' => 'fa-file-audio', 'wav' => 'fa-file-audio', 'ogg' => 'fa-file-audio', 'mp4' => 'fa-file-video', 'mov' => 'fa-file-video',
            'doc' => 'fa-file-word', 'docx' => 'fa-file-word', 'xls' => 'fa-file-excel', 'xlsx' => 'fa-file-excel', 'csv' => 'fa-file-csv',
            'txt' => 'fa-file-lines', 'zip' => 'fa-file-zipper', 'rar' => 'fa-file-zipper',
        ];
        return $mapa[$ext] ?? 'fa-file';
    }
}

if (!function_exists('localizarArquivoAnexoTl')) {
    function localizarArquivoAnexoTl(string $caminho, array $dirs): string
    {
        $caminho = trim($caminho);
        if ($caminho === '') {
            return '';
        }
        if (is_file($caminho)) {
            return $caminho;
        }
        foreach ($dirs as $d) {
            $f = rtrim($d, '/\\') . '/' . ltrim($caminho, '/\\');
            if (is_file($f)) {
                return $f;
            }
        }
        return '';
    }
}

if (!function_exists('consultarProcessosTl')) {
    function consultarProcessosTl(?PDO $pdo, array $FONTES, array $PALAVRAS, string $situacao, string $termo, array $palavrasParecer = []): array
    {
        if (!($pdo instanceof PDO)) {
            throw new RuntimeException('Conexão com o banco de dados indisponível.');
        }

        $sel = ['o.id', 'o.dtaFato', 'o.gravidade', 'o.status AS status', 'a.codigo', 'a.nome', 'a.sexo'];

        foreach ($FONTES as $tipo => $f) {
            $sel[] = tabelaExisteTl($pdo, $f['tabela'])
                ? "(SELECT COUNT(*) FROM `{$f['tabela']}` c_{$tipo} WHERE c_{$tipo}.ocorrencia = o.id) AS qtd_{$tipo}"
                : "0 AS qtd_{$tipo}";
        }

        $sql = "SELECT " . implode(', ', $sel) . "
                  FROM juridico_ocorrencias o
                  LEFT JOIN alunos a ON a.id = o.aluno
                 ORDER BY o.dtaFato DESC, o.id DESC";

        $linhas = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        $contagens = ['andamento' => 0, 'parecer_juridico' => 0, 'encerrada' => 0, 'todas' => 0];
        $termoBusca = semAcentoUpTl(trim($termo));
        $registros  = [];

        foreach ($linhas as $l) {
            $status    = mb_strtoupper(trim((string) ($l['status'] ?? '')), 'UTF-8');
            $encerrada = ehEncerradaTl($status, $PALAVRAS);
            $parecerJur = !$encerrada && ehParecerJuridicoTl($status, $palavrasParecer);

            if ($encerrada) {
                $contagens['encerrada']++;
            } else {
                $contagens['andamento']++;
                if ($parecerJur) {
                    $contagens['parecer_juridico']++;
                }
            }
            $contagens['todas']++;

            $dataFmt = formatarDataHoraCompletaTl($l['dtaFato'] ?? '');
            $codigo  = mb_strtoupper(trim((string) ($l['codigo'] ?? '')), 'UTF-8');
            $nome    = mb_strtoupper(trim((string) ($l['nome'] ?? '')), 'UTF-8');
            $grav    = mb_strtoupper(trim((string) ($l['gravidade'] ?? '')), 'UTF-8');

            if ($situacao === 'encerrada' && !$encerrada) {
                continue;
            }
            if ($situacao === 'andamento' && $encerrada) {
                continue;
            }
            if ($situacao === 'parecer_juridico' && !$parecerJur) {
                continue;
            }
            if ($termoBusca !== '' && strpos(semAcentoUpTl($dataFmt . ' ' . $codigo . ' ' . $nome . ' ' . $grav . ' ' . $status), $termoBusca) === false) {
                continue;
            }

            $qtd = [];
            foreach ($FONTES as $tipo => $f) {
                $qtd[$tipo] = (int) ($l['qtd_' . $tipo] ?? 0);
            }

            [$fotoUrl, $fotoPad] = fotoAlunoJurTl(trim((string) ($l['codigo'] ?? '')), $l['sexo'] ?? '');
            $registros[] = [
                'id'               => (int) ($l['id'] ?? 0),
                'data'             => $dataFmt !== '' ? $dataFmt : '—',
                'codigo'           => $codigo,
                'nome'             => $nome,
                'gravidade'        => $grav,
                'status'           => $status,
                'encerrada'        => $encerrada,
                'parecer_juridico' => $parecerJur,
                'qtd'              => $qtd,
                'foto'             => $fotoUrl,
                'fotoPad'          => $fotoPad,
            ];
        }

        return ['registros' => $registros, 'contagens' => $contagens];
    }
}

if (!function_exists('montarRelatorioTl')) {
    function montarRelatorioTl(PDO $pdo, int $id, array $cfg, array $sessao): array
    {
        $FONTES   = $cfg['fontes'];
        $PALAVRAS = $cfg['palavras'];
        $VISUAL   = $cfg['visualizaveis'];
        $up       = fn($v) => mb_strtoupper(trim((string) $v), 'UTF-8');

        $q = $pdo->prepare(
            "SELECT o.*, a.codigo AS aluno_codigo, a.nome AS aluno_nome
               FROM juridico_ocorrencias o
               LEFT JOIN alunos a ON a.id = o.aluno
              WHERE o.id = :id"
        );
        $q->execute([':id' => $id]);
        $oc = $q->fetch(PDO::FETCH_ASSOC);
        if (!$oc) {
            throw new RuntimeException('Processo não encontrado.');
        }

        $linhas = [];
        foreach ($FONTES as $tipo => $f) {
            $linhas[$tipo] = [];
            if (!tabelaExisteTl($pdo, $f['tabela'])) {
                continue;
            }
            $s = $pdo->prepare("SELECT * FROM `{$f['tabela']}` WHERE ocorrencia = :id ORDER BY id");
            $s->execute([':id' => $id]);
            $linhas[$tipo] = $s->fetchAll(PDO::FETCH_ASSOC);
        }

        $mapaNomes = mapaNomesUsuariosTl($pdo);
        $autor = function ($raw) use ($mapaNomes, $sessao, $up) {
            $raw = trim((string) $raw);
            if ($raw === '' || $raw === '0') {
                return 'NÃO INFORMADO';
            }
            if (ctype_digit($raw)) {
                $uid = (int) $raw;
                if (!empty($mapaNomes[$uid])) {
                    return $mapaNomes[$uid];
                }
                if ($uid === (int) $sessao['id']) {
                    return $up($sessao['nome']);
                }
                return 'USUÁRIO #' . $uid;
            }
            return $up($raw);
        };

        $quando = function (string $dt) {
            $ts = $dt !== '' ? strtotime($dt) : false;
            return $ts
                ? ['ts' => $ts, 'data' => date('d/m/Y', $ts), 'hora' => date('H:i:s', $ts)]
                : ['ts' => 0, 'data' => '', 'hora' => ''];
        };

        $itens = [];
        foreach ($FONTES as $tipo => $f) {
            $itens[$tipo] = [];
            foreach ($linhas[$tipo] as $r) {
                $excluir = [$f['autor']];
                $titulo  = '';
                $arquivo = null;

                if ($tipo === 'andamento') {
                    $titulo    = trim((string) ($r['status_atual'] ?? ''));
                    $excluir[] = 'status_atual';
                } elseif ($tipo === 'comunicacao') {
                    foreach (['assunto', 'tipo', 'meio', 'canal', 'forma'] as $c) {
                        if (!empty($r[$c])) {
                            $titulo    = trim((string) $r[$c]);
                            $excluir[] = $c;
                            break;
                        }
                    }
                } elseif ($tipo === 'envolvido') {
                    $titulo    = trim((string) ($r['nome'] ?? ''));
                    $excluir[] = 'nome';
                } elseif ($tipo === 'anexo') {
                    $titulo    = trim((string) ($r['nome'] ?? ''));
                    $excluir[] = 'nome';
                    $fisico    = localizarArquivoAnexoTl((string) ($r['caminho'] ?? ''), $cfg['diretorios']);
                    $existe    = $fisico !== '';
                    $ext       = strtolower(pathinfo((string) (($r['caminho'] ?? '') ?: ($r['nome'] ?? '')), PATHINFO_EXTENSION));
                    $arquivo   = [
                        'existe'  => $existe,
                        'ext'     => $ext,
                        'icone'   => iconeArquivoTl($ext),
                        'tamanho' => $existe ? fmtBytesTl((int) filesize($fisico)) : '',
                        'baixar'  => $existe ? $cfg['url_anexo'] . '?arquivo=' . (int) $r['id'] : '',
                        'ver'     => ($existe && in_array($ext, $VISUAL, true)) ? $cfg['url_anexo'] . '?arquivo=' . (int) $r['id'] . '&ver=1' : '',
                    ];
                }

                if ($tipo === 'andamento' && !empty($r['comentario']) && trim((string) $r['comentario']) !== '') {
                    $tc = 'comentario';
                    $txt = trim((string) $r['comentario']);
                } else {
                    [$tc, $txt] = textoPrincipalTl($r);
                }
                if ($tc) {
                    $excluir[] = $tc;
                }
                [$curtos, $longos] = demaisCamposTl($r, $excluir);

                $statusItem = $tipo === 'andamento' ? trim((string) ($r['status_atual'] ?? '')) : '';
                $nomeAutor  = $autor($r[$f['autor']] ?? 0);

                $itens[$tipo][] = $quando(dataDaLinhaTl($r)) + [
                    'tipo'     => $tipo,
                    'id'       => (int) ($r['id'] ?? 0),
                    'titulo'   => $titulo !== '' ? $titulo : $f['rotulo'] . ' registrado',
                    'status'   => $statusItem,
                    'fim'      => ($statusItem !== '' && ehEncerradaTl($statusItem, $PALAVRAS)),
                    'autor'    => $nomeAutor,
                    'iniciais' => iniciaisDeTl($up($titulo)),
                    'textoRot' => $tc ? rotuloCampoTl($tc) : '',
                    'texto'    => $txt,
                    'campos'   => $curtos,
                    'longos'   => $longos,
                    'arquivo'  => $arquivo,
                ];
            }
            usort($itens[$tipo], fn($a, $b) => [$a['ts'] ? 0 : 1, $a['ts'], $a['id']] <=> [$b['ts'] ? 0 : 1, $b['ts'], $b['id']]);
        }

        $pesoTipo = ['envolvido' => 1, 'comunicacao' => 2, 'andamento' => 3, 'anexo' => 4];
        $todosOrdem = [];
        foreach ($itens as $tipo => $lista) {
            foreach ($lista as $idx => $it) {
                $todosOrdem[] = ['tipo' => $tipo, 'idx' => $idx, 'ts' => $it['ts'], 'id' => $it['id']];
            }
        }
        usort($todosOrdem, fn($a, $b) => [$a['ts'] ? 0 : 1, $a['ts'], $pesoTipo[$a['tipo']] ?? 9, $a['id']]
                                     <=> [$b['ts'] ? 0 : 1, $b['ts'], $pesoTipo[$b['tipo']] ?? 9, $b['id']]);
        $ordem = array_map(fn($o) => [$o['tipo'], $o['idx']], $todosOrdem);

        $status = trim((string) ($oc['status'] ?? ''));
        $encerrada = ehEncerradaTl($status, $PALAVRAS);

        $enc = null;
        if ($encerrada) {
            foreach ($itens['andamento'] as $a) {
                if ($a['status'] !== '' && ehEncerradaTl($a['status'], $PALAVRAS)) {
                    $enc = $a;
                }
            }
        }
        $ultimoAnd = $itens['andamento'] ? $itens['andamento'][count($itens['andamento']) - 1] : null;

        $dtRegistro = dataDaLinhaTl($oc) ?: (string) ($oc['dtaFato'] ?? '');
        [$tcOc, $txtOc] = textoPrincipalTl($oc);
        [$curtosOc, $longosOc] = demaisCamposTl($oc, ['aluno', 'aluno_codigo', 'aluno_nome', 'gravidade', 'status', 'dtaFato', $tcOc]);

        $tsFato = !empty($oc['dtaFato']) ? (int) strtotime((string) $oc['dtaFato']) : 0;
        $tsReg  = $dtRegistro !== '' ? (int) strtotime($dtRegistro) : 0;
        $todos  = array_filter([$tsReg]);
        foreach ($itens as $lista) {
            foreach ($lista as $i) {
                if ($i['ts']) {
                    $todos[] = $i['ts'];
                }
            }
        }
        $inicio = $tsReg ?: $tsFato;

        $tsFechamento = ($enc && !empty($enc['ts'])) ? (int) $enc['ts'] : 0;
        if ($encerrada && !$tsFechamento) {
            foreach (['data_fechamento', 'data_hora_fechamento', 'fechado_em', 'encerrado_em', 'dt_fechamento', 'updated_at'] as $campoFechamento) {
                if (!empty($oc[$campoFechamento])) {
                    $tentativa = strtotime((string) $oc[$campoFechamento]);
                    if ($tentativa !== false) {
                        $tsFechamento = (int) $tentativa;
                        break;
                    }
                }
            }
        }

        $fim = $encerrada ? $tsFechamento : time();
        $duracaoSegundos = ($inicio && $fim) ? max(0, $fim - $inicio) : null;
        $dias = $duracaoSegundos === null ? null : (int) floor($duracaoSegundos / 86400);
        $tempoTxt = $duracaoSegundos === null
            ? 'Não calculado'
            : formatarDuracaoSegundosTl($duracaoSegundos);

        $contagem = [];
        foreach ($FONTES as $tipo => $f) {
            $contagem[$tipo] = count($itens[$tipo]);
        }

        $perIni  = $todos ? date('d/m/Y', min($todos)) : '';
        $perFim  = $todos ? date('d/m/Y', max($todos)) : '';
        $periodoTxt = $perIni === '' ? 'Sem datas registradas' : ($perIni === $perFim ? $perIni : $perIni . ' a ' . $perFim);
        $diasTxt = $dias === null ? 'Não calculado' : pluralTl($dias, 'dia', 'dias');

        $alunoNome   = $up($oc['aluno_nome'] ?? '');
        $alunoCodigo = (string) ($oc['aluno_codigo'] ?? '');
        $statusUp    = $up($status);
        $dataEnc     = ($enc && $enc['data']) ? $enc['data'] . ' às ' . $enc['hora'] : '';
        $autorEnc    = $enc['autor'] ?? '';

        $fechamento = 'Este relatório reúne a abertura da ocorrência registrada sob o protocolo nº ' . (int) $oc['id']
            . ($alunoNome !== '' ? ', referente ao(à) aluno(a) ' . $alunoNome . ($alunoCodigo !== '' ? ' (código ' . $alunoCodigo . ')' : '') : '')
            . ', com ' . pluralTl($contagem['envolvido'], 'envolvido', 'envolvidos')
            . ', ' . pluralTl($contagem['comunicacao'], 'comunicação', 'comunicações')
            . ', ' . pluralTl($contagem['andamento'], 'andamento', 'andamentos')
            . ' e ' . pluralTl($contagem['anexo'], 'anexo', 'anexos')
            . ($perIni !== '' ? ', registrados ' . ($perIni === $perFim ? 'em ' . $perIni : 'no período de ' . $perIni . ' a ' . $perFim) : '')
            . '.';
        if ($encerrada) {
            $fechamento .= ' A ocorrência foi encerrada' . ($dataEnc !== '' ? ' em ' . $dataEnc : '')
                . ($autorEnc !== '' ? ' por ' . $autorEnc : '') . ', com o status ' . $statusUp
                . ($tempoTxt !== 'Não calculado' ? ', após ' . $tempoTxt . ' de tramitação' : '') . '.';
        } else {
            $fechamento .= ' Até a emissão deste relatório, a ocorrência permanece em andamento, com o status '
                . ($statusUp !== '' ? $statusUp : 'NÃO INFORMADO')
                . ($tempoTxt !== 'Não calculado' ? ', há ' . $tempoTxt . ' em tramitação' : '') . '.';
        }

        return [
            'oc' => [
                'id'             => (int) $oc['id'],
                'codigo'         => $alunoCodigo,
                'aluno'          => $alunoNome,
                'gravidade'      => (string) ($oc['gravidade'] ?? ''),
                'dataFato'       => valorCampoTl($oc['dtaFato'] ?? ''),
                'statusAbertura' => $up($oc['status'] ?? ''),
                'status'         => $statusUp,
                'encerrada'      => $encerrada,
                'situacao'       => $encerrada ? 'ENCERRADA' : 'EM ANDAMENTO',
                'registradoPor'  => $autor($oc['registrado_por'] ?? 0),
                'registradoEm'   => valorCampoTl($oc['created_at'] ?? ''),
                'textoRot'       => $tcOc ? rotuloCampoTl($tcOc) : '',
                'texto'          => $txtOc,
                'campos'         => $curtosOc,
                'longos'         => $longosOc,
            ],
            'itens'    => $itens,
            'ordem'    => $ordem,
            'contagem' => $contagem,
            'total'    => 1 + array_sum($contagem),
            'periodo'  => ['inicio' => $perIni, 'fim' => $perFim, 'txt' => $periodoTxt],
            'conclusao' => [
                'encerrada'  => $encerrada,
                'status'     => $statusUp,
                'data'       => $dataEnc,
                'autor'      => $autorEnc,
                'textoRot'   => $enc['textoRot'] ?? '',
                'texto'      => $enc['texto'] ?? '',
                'longos'     => $enc['longos'] ?? [],
                'dias'       => $dias,
                'diasTxt'    => $diasTxt,
                'tempoTxt'   => $tempoTxt,
                'ultimo'     => $ultimoAnd,
                'fechamento' => $fechamento,
            ],
            'emitido'  => date('d/m/Y H:i:s'),
            'emitente' => $up($sessao['nome']),
        ];
    }
}

$configRelatorio = [
    'fontes'        => $FONTES,
    'palavras'      => $PALAVRAS_ENCERRADO,
    'visualizaveis' => $VISUALIZAVEIS,
    'url_anexo'     => $URL_ANEXO,
    'diretorios'    => $DIRETORIOS_ANEXOS,
];

$flagsJson = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

if ($ehPost) {
    enviarCabecalhoSeg('Content-Type: application/json; charset=utf-8');
    http_response_code(405);
    echo json_encode([
        'status'   => 'error',
        'sucesso'  => false,
        'mensagem' => 'Esta tela é somente para consulta.',
    ], $flagsJson);
    exit;
}

$filtroTexto     = trim((string) ($_GET['q'] ?? ''));
$situacaoInicial = in_array($_GET['situacao'] ?? '', $SITUACOES, true) ? $_GET['situacao'] : 'andamento';

if ($ehAjax) {
    enviarCabecalhoSeg('Content-Type: application/json; charset=utf-8');
    enviarCabecalhoSeg('Cache-Control: no-store');

    if (isset($_GET['relatorio']) && $_GET['relatorio'] === '1') {
        $idOcorr = (int) ($_GET['ocorrencia'] ?? 0);
        if ($idOcorr <= 0) {
            http_response_code(400);
            echo json_encode([
                'status'   => 'error',
                'sucesso'  => false,
                'mensagem' => 'Processo inválido para consulta da linha do tempo.',
            ], $flagsJson);
            exit;
        }

        try {
            $rel = montarRelatorioTl($pdo, $idOcorr, $configRelatorio, $sessao);
            echo json_encode([
                'status'    => 'success',
                'sucesso'   => true,
                'relatorio' => $rel,
            ], $flagsJson);
        } catch (RuntimeException $e) {
            http_response_code(404);
            echo json_encode([
                'status'   => 'error',
                'sucesso'  => false,
                'mensagem' => $e->getMessage(),
            ], $flagsJson);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'status'   => 'error',
                'sucesso'  => false,
                'mensagem' => 'Erro ao montar o relatório: ' . $e->getMessage(),
            ], $flagsJson);
        }
        exit;
    }

    $situacaoReq = in_array($_GET['situacao'] ?? '', $SITUACOES, true) ? $_GET['situacao'] : 'andamento';

    try {
        $lista = consultarProcessosTl($pdo, $FONTES, $PALAVRAS_ENCERRADO, $situacaoReq, $filtroTexto, $PALAVRAS_PARECER_JURIDICO);
        echo json_encode([
            'status'    => 'success',
            'sucesso'   => true,
            'total'     => count($lista['registros']),
            'registros' => $lista['registros'],
            'contagens' => $lista['contagens'],
        ], $flagsJson);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'status'   => 'error',
            'sucesso'  => false,
            'mensagem' => 'Erro ao consultar ocorrências: ' . $e->getMessage(),
        ], $flagsJson);
    }
    exit;
}

$dadosIniciais = [
    'registros' => [],
    'contagens' => ['andamento' => 0, 'parecer_juridico' => 0, 'encerrada' => 0, 'todas' => 0],
];
$erroConsulta  = '';

try {
    $dadosIniciais = consultarProcessosTl($pdo, $FONTES, $PALAVRAS_ENCERRADO, $situacaoInicial, $filtroTexto, $PALAVRAS_PARECER_JURIDICO);
} catch (Throwable $e) {
    $erroConsulta = 'Erro ao carregar ocorrências jurídicas: ' . $e->getMessage();
}

$fontesJs = [];
foreach ($FONTES as $tipo => $f) {
    $fontesJs[] = ['tipo' => $tipo, 'rotulo' => $f['rotulo'], 'plural' => $f['plural'], 'icone' => $f['icone']];
}

$endpointTimeline = '/prisma/paginas/ocorrencias/timeline.php';
$raizDocTl  = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$cssOcoTl   = '/prisma/estilos/ocorrencias.css';
$cssConsTl  = '/prisma/estilos/consultas.css';
$cssTimeTl  = '/prisma/estilos/timeline.css';
$jsTimeTl   = '/prisma/scripts/timeline.js';

$verOcoTl   = @filemtime($raizDocTl . $cssOcoTl) ?: 1;
$verConsTl  = @filemtime($raizDocTl . $cssConsTl) ?: 1;
$verTimeTl  = @filemtime($raizDocTl . $cssTimeTl) ?: 1;
$verJsTime  = @filemtime($raizDocTl . $jsTimeTl) ?: 1;

if (!$embutidoNoBlank) {
    enviarCabecalhoSeg('Cache-Control: no-store');
}

$flagsScript = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>

<?php if (!$embutidoNoBlank): ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Linha do Tempo das Ocorrências Jurídicas — PRISMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
<?php endif; ?>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="stylesheet" href="<?= e($cssOcoTl . '?v=' . $verOcoTl) ?>">
    <link rel="stylesheet" href="<?= e($cssConsTl . '?v=' . $verConsTl) ?>">
    <link rel="stylesheet" href="<?= e($cssTimeTl . '?v=' . $verTimeTl) ?>">
    <script>
        if (!window.Swal) {
            var s1 = document.createElement('script');
            s1.src = 'https://cdn.jsdelivr.net/npm/sweetalert2@11';
            document.head.appendChild(s1);
        }
        if (!window.html2pdf) {
            var s2 = document.createElement('script');
            s2.src = 'https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js';
            document.head.appendChild(s2);
        }
    </script>
    <style id="css-rel">
        .rel { --navy: #12355f; --navy-2: #1d4b82; --swoosh: #4d77b0; --ice: #eaf1fb; --sky: #d1eaf9; --line: #d3deee; --muted: #5d6f8c; }
        .rel, .rel * { box-sizing: border-box; }
        .rel { width: 190mm; font-family: 'Plus Jakarta Sans', system-ui, sans-serif; font-size: 11px; line-height: 1.5; color: var(--navy); background: #fff; }
        .rel p, .rel h1, .rel h2, .rel h3, .rel table { margin: 0; }
        .rel .cab { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; padding-bottom: 12px; border-bottom: 3px solid var(--navy); }
        .rel .cab .marca { display: flex; align-items: center; gap: 10px; }
        .rel .cab .marca .mk { width: 40px; height: 40px; border-radius: 10px; background: var(--navy); color: #fff; display: grid; place-items: center; font-size: 17px; }
        .rel .cab .marca b { display: block; font-size: 16px; font-weight: 800; }
        .rel .cab .marca span.sb { display: block; font-size: 11px; font-weight: 600; color: var(--muted); }
        .rel .cab .meta { text-align: right; font-size: 10px; color: var(--muted); }
        .rel .cab .meta b { display: block; font-size: 15px; color: var(--navy); font-weight: 800; }
        .rel .capa { display: flex; align-items: center; justify-content: space-between; gap: 14px; margin: 16px 0 12px; padding: 16px 18px; border-radius: 12px; color: #fff; background: linear-gradient(135deg, var(--navy-2), var(--navy)); }
        .rel .capa small { display: block; font-size: 9px; font-weight: 800; letter-spacing: .12em; color: #c9d8ef; }
        .rel .capa h1 { font-size: 18px; font-weight: 800; line-height: 1.25; margin: 2px 0 4px; text-transform: uppercase; word-break: break-word; }
        .rel .capa .sub { font-size: 10.5px; font-weight: 600; color: #dbe6f6; }
        .rel .capa .dir { text-align: right; flex: none; }
        .rel .capa .dir span.lb { display: block; font-size: 8.5px; font-weight: 800; letter-spacing: .08em; color: #c9d8ef; }
        .rel .capa .dir b { display: block; font-size: 12px; font-weight: 800; text-transform: uppercase; margin-bottom: 6px; max-width: 220px; }
        .rel .sit { display: inline-block; padding: 4px 12px; border-radius: 999px; font-size: 9.5px; font-weight: 800; letter-spacing: .05em; }
        .rel .sit.and { background: var(--sky); color: var(--navy); }
        .rel .sit.enc { background: #dcefe3; color: #1d6b3c; }
        .rel .resumo { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; }
        .rel .resumo > div { display: flex; align-items: center; gap: 8px; padding: 8px 10px; border-radius: 10px; border: 1px solid var(--line); }
        .rel .resumo i { width: 28px; height: 28px; flex: none; display: grid; place-items: center; border-radius: 8px; background: var(--ice); color: var(--navy-2); font-size: 11px; }
        .rel .resumo b { display: block; font-size: 15px; font-weight: 800; line-height: 1.1; }
        .rel .resumo span { display: block; font-size: 8px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--muted); }
        .rel .sumario { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; }
        .rel .sumario a { display: inline-flex; align-items: center; gap: 6px; padding: 5px 11px; border-radius: 999px; border: 1px solid var(--line); background: #fff; color: var(--navy); text-decoration: none; font-size: 10.5px; font-weight: 700; cursor: pointer; transition: background .2s, border-color .2s; }
        .rel .sumario a:hover { background: var(--ice); border-color: var(--navy-2); }
        .rel .sumario a b { display: inline-grid; place-items: center; width: 18px; height: 18px; border-radius: 6px; background: var(--navy); color: #fff; font-size: 9.5px; }
        .rel .sec { margin-top: 24px; --c: var(--navy); --f: var(--ice); }
        .rel .s-abertura    { --c: #12355f; --f: #eaf1fb; }
        .rel .s-envolvido   { --c: #6d4fc2; --f: #e7e1fa; }
        .rel .s-comunicacao { --c: #0f766e; --f: #d5f2ee; }
        .rel .s-andamento   { --c: #1d4b82; --f: #d1eaf9; }
        .rel .s-anexo       { --c: #b07a0c; --f: #fdecc8; }
        .rel .s-conclusao   { --c: #1d6b3c; --f: #dcefe3; }
        .rel .s-conclusao.aberta { --c: #1d4b82; --f: #d1eaf9; }
        .rel .sec-h { display: flex; align-items: center; gap: 10px; padding-bottom: 8px; margin-bottom: 12px; border-bottom: 2px solid var(--c); }
        .rel .sec-h .num { width: 30px; height: 30px; flex: none; border-radius: 9px; background: var(--c); color: #fff; display: grid; place-items: center; font-weight: 800; font-size: 13px; }
        .rel .sec-h h2 { font-size: 13.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; color: var(--c); }
        .rel .sec-h small { display: block; font-size: 9.5px; font-weight: 600; color: var(--muted); }
        .rel .sec-h .cont { margin-left: auto; padding: 3px 10px; border-radius: 999px; background: var(--f); color: var(--c); font-size: 9px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; white-space: nowrap; }
        .rel .vazio { padding: 14px; border-radius: 10px; border: 1px dashed var(--line); text-align: center; color: var(--muted); font-size: 10.5px; font-weight: 600; }
        .rel .dados { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px 14px; padding: 12px 14px; border-radius: 10px; background: var(--f); border: 1px solid var(--line); }
        .rel .dados div span { display: block; font-size: 8.5px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }
        .rel .dados div b { font-size: 11px; font-weight: 700; text-transform: uppercase; word-break: break-word; }
        .rel .dados .l2 { grid-column: span 2; }
        .rel .grav { display: inline-flex; align-items: center; gap: 4px; padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 700; border: 1px solid transparent; }
        .rel .g-baixa   { background: #fff; color: var(--navy-2); border-color: var(--line); }
        .rel .g-media   { background: var(--sky); color: var(--navy); border-color: #a9cdea; }
        .rel .g-alta    { background: #fdecc8; color: #8a5a00; border-color: #f2cf86; }
        .rel .g-critica { background: #fbd5d5; color: #9b1c1c; border-color: #f0a3a3; }
        .rel .item { border: 1px solid var(--line); border-left: 4px solid var(--c); border-radius: 10px; padding: 12px 14px; margin-bottom: 10px; background: #fff; }
        .rel .item:last-child { margin-bottom: 0; }
        .rel .item-h { display: flex; align-items: center; gap: 10px; }
        .rel .item-h .av { width: 34px; height: 34px; flex: none; border-radius: 50%; display: grid; place-items: center; background: var(--c); color: #fff; font-size: 11px; font-weight: 800; }
        .rel .item-h .ic { width: 34px; height: 34px; flex: none; border-radius: 10px; display: grid; place-items: center; background: var(--f); color: var(--c); font-size: 13px; }
        .rel .item-h .t { flex: 1; min-width: 0; }
        .rel .item-h h3 { font-size: 12px; font-weight: 800; text-transform: uppercase; word-break: break-word; }
        .rel .item-h .sub { font-size: 9.5px; font-weight: 600; color: var(--muted); }
        .rel .tag { padding: 2px 9px; border-radius: 999px; background: var(--f); color: var(--c); font-size: 8.5px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; white-space: nowrap; }
        .rel .kv { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 7px 14px; margin-top: 10px; padding: 9px 11px; border-radius: 8px; background: #f6f9fd; border: 1px solid var(--ice); }
        .rel .kv span { display: block; font-size: 8.5px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }
        .rel .kv b { font-size: 10.5px; font-weight: 700; text-transform: uppercase; word-break: break-word; }
        .rel .comunicacao-kv { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .rel .comunicacao-detalhes-titulo span, .rel .status-anterior-rel > span { display: block; font-size: 8.5px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }
        .rel .comunicacao-detalhes { grid-column: 1 / -1; margin-top: 8px; padding: 8px 11px; border: 1px solid var(--ice); border-radius: 8px; background: #fff; }
        .rel .comunicacao-detalhes .txt { margin-top: 0; }
        .rel .status-anterior-rel { display: block; width: 100%; margin-top: 10px; padding: 9px 11px; border: 1px solid var(--ice); border-radius: 8px; background: #f6f9fd; overflow-x: auto; }
        .rel .status-anterior-rel b { display: block; margin-top: 3px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; white-space: nowrap; word-break: normal; }
        .rel .txt-rot { margin-top: 10px; font-size: 8.5px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }
        .rel .txt { margin-top: 3px; padding: 8px 12px; border-left: 3px solid var(--c); border-radius: 0 8px 8px 0; background: #fbfcfe; font-size: 11px; line-height: 1.6; white-space: pre-wrap; word-break: break-word; }
        .rel .aut { margin-top: 9px; font-size: 9.5px; color: var(--muted); }
        .rel .aut b { color: var(--navy); }
        .rel .and { display: grid; grid-template-columns: 74px 14px minmax(0, 1fr); gap: 0 10px; position: relative; padding-bottom: 12px; }
        .rel .and:last-child { padding-bottom: 0; }
        .rel .and::before { content: ''; position: absolute; left: 90px; top: 16px; bottom: 0; width: 2px; background: var(--line); }
        .rel .and:last-child::before { display: none; }
        .rel .and .qd { text-align: right; padding-top: 1px; }
        .rel .and .qd b { display: block; font-size: 10.5px; font-weight: 800; }
        .rel .and .qd span { display: block; font-size: 9.5px; font-weight: 600; color: var(--muted); }
        .rel .and .pt { width: 14px; height: 14px; margin-top: 3px; border-radius: 50%; background: #fff; border: 3px solid var(--c); position: relative; z-index: 1; }
        .rel .and.fim .pt { background: #1d6b3c; border-color: #a7d7b8; }
        .rel .and .item { margin-bottom: 0; }
        .rel .qd-m { display: none; }
        .rel .tab { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 10.5px; }
        .rel .tab th { text-align: left; padding: 7px 9px; background: var(--c); color: #fff; font-size: 8.5px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; white-space: nowrap; }
        .rel .tab th:first-child { border-radius: 8px 0 0 8px; }
        .rel .tab th:last-child { border-radius: 0 8px 8px 0; }
        .rel .tab td { padding: 8px 9px; border-bottom: 1px solid var(--ice); vertical-align: top; }
        .rel .tab td.n { font-weight: 800; white-space: nowrap; }
        .rel .tab td.nw { white-space: nowrap; }
        .rel .arq { display: flex; gap: 8px; align-items: flex-start; }
        .rel .arq i { width: 26px; height: 26px; flex: none; display: grid; place-items: center; border-radius: 7px; background: var(--f); color: var(--c); font-size: 12px; }
        .rel .arq b { display: block; font-weight: 700; word-break: break-word; }
        .rel .arq small { display: block; margin-top: 2px; font-size: 9.5px; color: var(--muted); white-space: pre-wrap; word-break: break-word; }
        .rel .arq .falta { display: inline-block; margin-top: 3px; padding: 1px 7px; border-radius: 999px; background: #fbd5d5; color: #9b1c1c; font-size: 8.5px; font-weight: 800; text-transform: uppercase; }
        .rel .ext { display: inline-block; padding: 1px 7px; border-radius: 6px; background: var(--f); color: var(--c); font-size: 9px; font-weight: 800; text-transform: uppercase; }
        .rel .acoes-arq { display: flex; gap: 5px; justify-content: flex-end; }
        .rel .acoes-arq a { display: inline-flex; align-items: center; gap: 4px; padding: 4px 9px; border-radius: 7px; font-size: 9.5px; font-weight: 800; text-decoration: none; white-space: nowrap; }
        .rel .acoes-arq a.ver { background: var(--sky); color: var(--navy); }
        .rel .acoes-arq a.bx { background: var(--navy); color: #fff; }
        .rel .conc { border: 2px solid var(--c); border-radius: 12px; overflow: hidden; }
        .rel .conc-h { display: flex; align-items: center; gap: 10px; padding: 10px 14px; background: var(--c); color: #fff; }
        .rel .conc-h i { font-size: 16px; }
        .rel .conc-h b { display: block; font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: .03em; }
        .rel .conc-h span { display: block; font-size: 9.5px; font-weight: 600; opacity: .85; }
        .rel .conc-b { padding: 12px 14px 14px; }
        .rel .conc-b .kv { margin-top: 0; background: var(--f); border-color: transparent; }
        .rel .fech { margin-top: 12px; padding: 10px 12px; border-radius: 8px; background: #f6f9fd; border: 1px solid var(--ice); font-size: 11px; line-height: 1.65; text-align: justify; }
        .rel .assin { display: grid; grid-template-columns: minmax(260px, 1fr); gap: 36px; margin-top: 42px; padding: 0 18px; }
        .rel .assin .bloco { border-top: 2px solid var(--navy); padding-top: 8px; text-align: left; }
        .rel .assin .bloco > b { display: block; font-size: 10.5px; font-weight: 800; text-transform: uppercase; color: var(--navy); }
        .rel .assin .campo { display: flex; align-items: flex-end; gap: 8px; margin-top: 14px; font-size: 9.5px; font-weight: 600; color: var(--muted); }
        .rel .assin .campo i { flex: 1; display: block; height: 14px; border-bottom: 1px solid var(--navy); }
        .rel .rod { margin-top: 22px; padding-top: 8px; border-top: 1px solid var(--line); font-size: 9px; color: var(--muted); text-align: center; }
        @media (max-width: 760px) {
            .jur-modal-body .rel .cab, .jur-modal-body .rel .capa { flex-direction: column; align-items: flex-start; }
            .jur-modal-body .rel .cab .meta, .jur-modal-body .rel .capa .dir { text-align: left; }
            .jur-modal-body .rel .resumo { grid-template-columns: 1fr 1fr; }
            .jur-modal-body .rel .dados, .jur-modal-body .rel .kv { grid-template-columns: 1fr 1fr; }
            .jur-modal-body .rel .and { grid-template-columns: 14px minmax(0, 1fr); }
            .jur-modal-body .rel .and::before { left: 6px; }
            .jur-modal-body .rel .and .qd { display: none; }
            .jur-modal-body .rel .qd-m { display: inline; }
            .jur-modal-body .rel .assin { grid-template-columns: minmax(0, 1fr); padding: 0; }
        }
    </style>

    <div id="prisma-timeline-modulo">
        <div class="jur-swoosh" aria-hidden="true"></div>

        <div class="jur-wrap">
            <nav class="jur-path-bar" aria-label="Caminho da tela">
                <a href="/prisma/blank.php?pagina=dashboard" data-spa-nav="1">Início</a>
                <span class="jur-path-sep">/</span>
                <span class="jur-path-item"><i class="fa fa-gavel"></i> ocorrencias</span>
                <span class="jur-path-sep">/</span>
                <span class="jur-path-item"><i class="fa fa-clock-o"></i> timeline</span>
            </nav>

            <div class="jur-card" id="card-resultado">
                <div class="jur-card-header">
                    <span><i class="fa fa-gavel"></i> Linha do Tempo das Ocorrências Jurídicas</span>
                    <span class="jur-counter-badge" id="total-badge">
                        <i class="fa fa-th-large"></i>
                        <span id="total-txt"><?= count($dadosIniciais['registros']) ?> registro(s)</span>
                    </span>
                </div>

                <div class="jur-card-body">
                    <?php if ($erroConsulta !== ''): ?>
                        <div class="jur-aviso"><i class="fa fa-exclamation-triangle"></i> <?= e($erroConsulta) ?></div>
                    <?php endif; ?>

                    <form id="form-filtros" class="filtros-grid filtros-timeline" action="/prisma/blank.php" method="get">
                        <input type="hidden" name="pagina" value="ocorrencias/timeline">

                        <div>
                            <label class="lbl">Situação</label>
                            <div class="jur-seg" id="seg-situacao" role="tablist">
                                <button type="button" data-sit="andamento" role="tab">
                                    <i class="fa-solid fa-hourglass-half"></i> Em andamento <span class="n" id="n-andamento"><?= (int) $dadosIniciais['contagens']['andamento'] ?></span>
                                </button>
                                <button type="button" data-sit="parecer_juridico" role="tab">
                                    <i class="fa-solid fa-scale-balanced"></i> Aguardando parecer jurídico <span class="n" id="n-parecer_juridico"><?= (int) $dadosIniciais['contagens']['parecer_juridico'] ?></span>
                                </button>
                                <button type="button" data-sit="encerrada" role="tab">
                                    <i class="fa-solid fa-circle-check"></i> Encerradas <span class="n" id="n-encerrada"><?= (int) $dadosIniciais['contagens']['encerrada'] ?></span>
                                </button>
                                <button type="button" data-sit="todas" role="tab">
                                    <i class="fa-solid fa-layer-group"></i> Todas <span class="n" id="n-todas"><?= (int) $dadosIniciais['contagens']['todas'] ?></span>
                                </button>
                            </div>
                        </div>

                        <div class="filtros-linha-busca">
                            <div>
                                <label class="lbl" for="filtro-texto">Filtrar processos (código, nome, data, gravidade ou status)</label>
                                <div class="field">
                                    <span class="ico"><i class="fa fa-search"></i></span>
                                    <input type="text" id="filtro-texto" name="q" value="<?= e($filtroTexto) ?>"
                                           placeholder="DIGITE O CÓDIGO, NOME, DATA, GRAVIDADE OU STATUS" autocomplete="off">
                                </div>
                            </div>
                            <div class="filtros-acoes">
                                <button type="submit" class="btn-prisma btn-prisma-primary"><i class="fa fa-search"></i> Pesquisar</button>
                                <button type="button" class="btn-prisma btn-prisma-light" id="btn-limpar"><i class="fa fa-eraser"></i> Limpar</button>
                            </div>
                        </div>
                    </form>

                    <span id="card-note" hidden></span>
                    <div id="pq-lista"></div>
                    <div id="paginacao"></div>
                </div>
            </div>
        </div>

        <div class="jur-modal-backdrop" id="modal-timeline" role="dialog" aria-modal="true" aria-labelledby="modal-timeline-titulo" aria-hidden="true">
            <div class="jur-modal-box timeline-box">
                <div class="jur-modal-header">
                    <h2 id="modal-timeline-titulo"><i class="fa-solid fa-timeline"></i> Linha do Tempo da Ocorrência</h2>
                    <button type="button" class="jur-modal-close" id="btn-fechar-timeline" aria-label="Fechar linha do tempo">
                        <i class="fa-solid fa-xmark"></i>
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
                            <span>Gravidade</span>
                            <b id="tl-res-gravidade">—</b>
                        </div>
                        <div class="jur-resumo-item">
                            <span>Data e hora do fato</span>
                            <b id="tl-res-fato">—</b>
                        </div>
                        <div class="jur-resumo-item">
                            <span>Status Vigente</span>
                            <b id="tl-res-status">—</b>
                        </div>
                        <div class="jur-resumo-item">
                            <span>Situação</span>
                            <b id="tl-res-situacao">—</b>
                        </div>
                        <div class="jur-resumo-item span-full">
                            <span>Nome Completo do Aluno</span>
                            <b id="tl-res-nome">—</b>
                        </div>
                    </div>

                    <div class="tl-cabecalho-barra">
                        <div class="tl-cabecalho-titulo">
                            <i class="fa-solid fa-clock-rotate-left"></i> Histórico Completo da Ocorrência
                        </div>
                        <span class="tl-qtd-pill" id="tl-qtd-pill">0 registro(s)</span>
                    </div>

                    <div class="tl-barra-controles">
                        <div class="jur-seg" id="seg-visao" role="tablist">
                            <button type="button" data-visao="timeline" class="ativo" role="tab"><i class="fa-solid fa-timeline"></i> Timeline</button>
                            <button type="button" data-visao="relatorio" role="tab"><i class="fa-solid fa-file-lines"></i> Relatório completo</button>
                        </div>
                        <div class="jur-seg" id="seg-filtro-tipo" role="tablist"></div>
                    </div>

                    <div id="tl-conteudo"></div>

                    <div class="modal-acoes">
                        <button type="button" class="btn-prisma btn-prisma-light" id="btn-imprimir-modal">
                            <i class="fa-solid fa-print"></i> Imprimir
                        </button>
                        <button type="button" class="btn-prisma btn-prisma-primary" id="btn-pdf-modal">
                            <i class="fa-solid fa-file-pdf"></i> PDF
                        </button>
                        <button type="button" class="btn-prisma btn-prisma-light" id="btn-fechar-timeline-rodape">
                            <i class="fa-solid fa-xmark"></i> Fechar
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        window.PRISMA_TIMELINE_CONFIG = {
            endpointTimeline: <?= json_encode($endpointTimeline, $flagsScript) ?>,
            fontes: <?= json_encode($fontesJs, $flagsScript) ?>,
            dadosIniciais: <?= json_encode($dadosIniciais, $flagsScript) ?>,
            situacaoInicial: <?= json_encode($situacaoInicial, $flagsScript) ?>,
            embutidoNoBlank: <?= json_encode($embutidoNoBlank, $flagsScript) ?>,
            rotulosAcoes: {
                statusAcompanhamento: 'Situação',
                timeline: 'Timeline',
                pdf: 'PDF'
            }
        };
        if (typeof window.initPrismaTimeline === 'function') {
            window.initPrismaTimeline();
        }
    </script>
    <script src="<?= e($jsTimeTl . '?v=' . $verJsTime) ?>"></script>

<?php if (!$embutidoNoBlank): ?>
</body>
</html>
<?php endif; ?>