<?php
/**
 * PRISMA - Template principal (modelo de todas as páginas do sistema)
 * Local: /prisma/template.php  (acessado via blank.php?pagina=...)
 * Estilos: estilos/dash.css, estilos/template.css
 * Menu em árvore e modal de avisos: CSS e JavaScript embutidos neste arquivo
 * (template.css, dash.js e avisos.js deixam de ser necessários para o menu e o sininho)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!defined('DENTRO_DO_SISTEMA')) {
    define('DENTRO_DO_SISTEMA', true);
}

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit();
}

require_once __DIR__ . '/includes/conexao.php';

$uid = (int) $_SESSION['usuario_id'];

/**
 * Menu: o usuário vê os itens liberados em usuario_menu (regra do sidebar.php).
 * true  = ao liberar um item, todos os submenus abaixo dele também aparecem,
 *         sem precisar liberar cada filho em usuario_menu.
 * false = cada submenu precisa estar liberado em usuario_menu (padrão do sidebar.php).
 */
const MENU_HERDAR_FILHOS = false;

/** Escapa valores para HTML */
function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/** Endereço de um asset com versão (evita o navegador usar CSS/JS antigo em cache) */
function asset(string $caminho): string
{
    $arquivo = __DIR__ . '/' . $caminho;
    $versao  = is_file($arquivo) ? filemtime($arquivo) : 0;
    return e($caminho . '?v=' . $versao);
}

/** Retorna cláusula SQL extra para ignorar avisos inativos quando existir a coluna `status` */
function prismaFiltroStatusAvisos(PDO $pdo): string
{
    try {
        $colStatus = $pdo->query("SHOW COLUMNS FROM avisos LIKE 'status'")->fetch();
        if ($colStatus) {
            return " AND (a.status IS NULL OR LOWER(TRIM(CAST(a.status AS CHAR))) NOT IN ('inativo','inativa','cancelado','excluido','excluído','0'))";
        }
    } catch (Throwable $ex) {
        // Ignora se não for possível inspecionar a coluna
    }
    return '';
}

/** Conta avisos não lidos pelo usuário no banco */
function prismaContarAvisosNaoLidos(PDO $pdo, int $uid): int
{
    if ($uid <= 0) {
        return 0;
    }
    $filtroStatus = prismaFiltroStatusAvisos($pdo);
    $sql = "SELECT COUNT(a.id)
              FROM avisos a
             WHERE NOT EXISTS (
                   SELECT 1
                     FROM avisos_leitura al
                    WHERE al.aviso_id = a.id
                      AND al.usuario_id = :uid
                      AND COALESCE(al.lido, 0) <> 0
             )" . $filtroStatus;
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':uid' => $uid]);
    return max(0, (int) $stmt->fetchColumn());
}

/**
 * Grava em `avisos_leitura` (aviso_id, usuario_id, lido, data_leitura)
 * todos os avisos não lidos do usuário atual.
 */
function prismaMarcarTodosAvisosLidos(PDO $pdo, int $uid): void
{
    if ($uid <= 0) {
        return;
    }
    $filtroStatus = prismaFiltroStatusAvisos($pdo);

    $sqlNaoLidos = "SELECT a.id
                      FROM avisos a
                     WHERE NOT EXISTS (
                           SELECT 1
                             FROM avisos_leitura al
                            WHERE al.aviso_id = a.id
                              AND al.usuario_id = :uid
                              AND COALESCE(al.lido, 0) <> 0
                     )" . $filtroStatus;
    $stmtLista = $pdo->prepare($sqlNaoLidos);
    $stmtLista->execute([':uid' => $uid]);
    $idsNaoLidos = $stmtLista->fetchAll(PDO::FETCH_COLUMN);

    if (empty($idsNaoLidos)) {
        return;
    }

    $stmtCheck = $pdo->prepare(
        "SELECT 1
           FROM avisos_leitura
          WHERE aviso_id = :aviso_id
            AND usuario_id = :usuario_id
          LIMIT 1"
    );
    $stmtUpd = $pdo->prepare(
        "UPDATE avisos_leitura
            SET lido = 1,
                data_leitura = NOW()
          WHERE aviso_id = :aviso_id
            AND usuario_id = :usuario_id"
    );
    $stmtIns = $pdo->prepare(
        "INSERT INTO avisos_leitura (aviso_id, usuario_id, lido, data_leitura)
         VALUES (:aviso_id, :usuario_id, 1, NOW())"
    );

    foreach ($idsNaoLidos as $avisoId) {
        $aid = (int) $avisoId;
        if ($aid <= 0) {
            continue;
        }
        $stmtCheck->execute([':aviso_id' => $aid, ':usuario_id' => $uid]);
        if ($stmtCheck->fetchColumn()) {
            $stmtUpd->execute([':aviso_id' => $aid, ':usuario_id' => $uid]);
        } else {
            $stmtIns->execute([':aviso_id' => $aid, ':usuario_id' => $uid]);
        }
    }
}

function prismaResponderJson(array $payload): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit();
}

/* ==========================================================
 * AJAX: avisos (sininho e modal de notificações)
 * ========================================================== */
$acoesAvisos = ['marcar_lidos', 'editar_aviso', 'excluir_aviso'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao']) && in_array($_POST['acao'], $acoesAvisos, true)) {
    $acao    = $_POST['acao'];
    $avisoId = (int) ($_POST['aviso_id'] ?? 0);

    try {
        if ($acao === 'marcar_lidos') {
            prismaMarcarTodosAvisosLidos($pdo, $uid);
            $restantes = prismaContarAvisosNaoLidos($pdo, $uid);

            prismaResponderJson([
                'status'      => 'sucesso',
                'count_notif' => $restantes
            ]);
        }

        // Editar e excluir: somente o autor do aviso
        $check = $pdo->prepare("SELECT id FROM avisos WHERE id = :id AND usuario_id = :uid LIMIT 1");
        $check->execute([':id' => $avisoId, ':uid' => $uid]);

        if (!$check->fetch()) {
            prismaResponderJson(['status' => 'erro', 'mensagem' => 'Permissão negada ou aviso não encontrado.']);
        }

        if ($acao === 'editar_aviso') {
            $titulo   = trim($_POST['titulo'] ?? '');
            $mensagem = trim($_POST['mensagem'] ?? '');

            if ($titulo === '') {
                prismaResponderJson(['status' => 'erro', 'mensagem' => 'Informe o título do aviso.']);
            }

            $pdo->prepare("UPDATE avisos SET titulo = :titulo, mensagem = :mensagem WHERE id = :id")
                ->execute([':titulo' => $titulo, ':mensagem' => $mensagem, ':id' => $avisoId]);

            prismaResponderJson(['status' => 'sucesso', 'titulo' => $titulo, 'mensagem' => $mensagem]);
        } else {
            $pdo->prepare("DELETE FROM avisos_leitura WHERE aviso_id = :id")->execute([':id' => $avisoId]);
            $pdo->prepare("DELETE FROM avisos WHERE id = :id")->execute([':id' => $avisoId]);

            prismaResponderJson(['status' => 'sucesso', 'count_notif' => prismaContarAvisosNaoLidos($pdo, $uid)]);
        }
    } catch (Throwable $ex) {
        error_log('PRISMA avisos (' . $acao . '): ' . $ex->getMessage());
        prismaResponderJson(['status' => 'erro', 'mensagem' => 'Não foi possível concluir a operação: ' . $ex->getMessage()]);
    }
}

/* ==========================================================
 * Dados do usuário (topo e rodapé do menu)
 * ========================================================== */
$usuario = [];
try {
    $stmtUser = $pdo->prepare(
        "SELECT u.nome, u.email, u.foto, f.cargo AS nome_cargo
           FROM usuarios u
           LEFT JOIN funcoes f ON f.id = u.cargo
          WHERE u.id = :id
          LIMIT 1"
    );
    $stmtUser->execute([':id' => $uid]);
    $usuario = $stmtUser->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $ex) {
    error_log('PRISMA usuário: ' . $ex->getMessage());
}

$nomeUsuario  = $usuario['nome']       ?? ($_SESSION['usuario_nome']  ?? 'Usuário');
$emailUsuario = $usuario['email']      ?? ($_SESSION['usuario_email'] ?? '');
$cargoUsuario = $usuario['nome_cargo'] ?? 'Sem cargo informado';
$fotoUsuario  = !empty($usuario['foto'])
    ? $usuario['foto']
    : ($_SESSION['usuario_foto'] ?? 'dist/img/user2-160x160.jpg');

$primeiroNome = explode(' ', trim($nomeUsuario))[0];
$hora         = (int) date('G');
$saudacao     = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');

/* ==========================================================
 * Roteamento das páginas
 * ========================================================== */
$pagina = isset($_GET['pagina']) ? trim($_GET['pagina']) : 'dashboard';

if (strpos($pagina, '..') !== false) {
    die('Acesso inválido');
}

if ($pagina === 'dashboard') {
    $arquivo_pagina = __DIR__ . '/dash.php';
} else {
    $caminho_exato = __DIR__ . '/paginas/' . $pagina . '.php';
    $caminho_raiz  = __DIR__ . '/paginas/' . basename($pagina) . '.php';

    if (file_exists($caminho_exato)) {
        $arquivo_pagina = $caminho_exato;
    } elseif (file_exists($caminho_raiz)) {
        $arquivo_pagina = $caminho_raiz;
    } else {
        $arquivo_pagina = null;
    }
}

$tituloPagina = $pagina === 'dashboard' ? 'Visão geral' : ucfirst(basename($pagina));

/* ==========================================================
 * Menu lateral: tabelas menus + usuario_menu
 * ========================================================== */
$todosMenus = [];
$permitidos = [];
$erroMenu   = '';

try {
    $todosMenus = $pdo->query(
        "SELECT id, parent_id, titulo, link, icone, ordem
           FROM menus
          WHERE ativo = 1
          ORDER BY ordem ASC, id ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $stmtPerm = $pdo->prepare("SELECT DISTINCT menu_id FROM usuario_menu WHERE usuario_id = :uid");
    $stmtPerm->execute([':uid' => $uid]);
    $permitidos = array_map('intval', $stmtPerm->fetchAll(PDO::FETCH_COLUMN));
} catch (Throwable $ex) {
    $erroMenu = $ex->getMessage();
    error_log('PRISMA menu: ' . $erroMenu);
}

function montarArvore(array $itens, array $permitidos, $paiId = null, int $nivel = 0, bool $paiLiberado = false): array
{
    $arvore = [];
    if ($nivel > 8) {
        return $arvore;
    }

    foreach ($itens as $item) {
        $pai    = $item['parent_id'];
        $ehRaiz = ($pai === null || $pai === '' || (int) $pai === 0);

        $pertence = ($paiId === null)
            ? $ehRaiz
            : (!$ehRaiz && (int) $pai === (int) $paiId);

        if (!$pertence) {
            continue;
        }

        $liberado = in_array((int) $item['id'], $permitidos, true)
                 || (MENU_HERDAR_FILHOS && $paiLiberado);

        $item['filhos'] = montarArvore($itens, $permitidos, $item['id'], $nivel + 1, $liberado);

        if ($liberado || !empty($item['filhos'])) {
            $arvore[] = $item;
        }
    }
    return $arvore;
}

function linkEhDaPagina(string $link, string $paginaAtual): bool
{
    if ($link === '' || $link === '#' || $paginaAtual === '') {
        return false;
    }
    $consulta = parse_url($link, PHP_URL_QUERY);
    if (!$consulta) {
        return false;
    }
    parse_str($consulta, $params);
    return isset($params['pagina']) && $params['pagina'] === $paginaAtual;
}

function ramoTemAtivo(array $item, string $paginaAtual): bool
{
    foreach ($item['filhos'] ?? [] as $filho) {
        if (!empty($filho['filhos'])) {
            if (ramoTemAtivo($filho, $paginaAtual)) {
                return true;
            }
        } elseif (linkEhDaPagina((string) ($filho['link'] ?? ''), $paginaAtual)) {
            return true;
        }
    }
    return false;
}

function iconePorTitulo(string $titulo, string $padrao): string
{
    $t = strtr(mb_strtolower(trim($titulo), 'UTF-8'), [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e',
        'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
    ]);

    $mapa = [
        'dashboard'  => 'fa fa-tachometer',
        'inicio'     => 'fa fa-home',
        'pesso'      => 'fa fa-users',
        'aluno'      => 'fa fa-child',
        'professor'  => 'fa fa-user-circle-o',
        'pedagog'    => 'fa fa-graduation-cap',
        'diario'     => 'fa fa-book',
        'ocorrenc'   => 'fa fa-exclamation-triangle',
        'diverso'    => 'fa fa-th-large',
        'administra' => 'fa fa-cogs',
        'configura'  => 'fa fa-cog',
        'relatorio'  => 'fa fa-bar-chart',
        'financ'     => 'fa fa-money',
        'cadastro'   => 'fa fa-pencil-square-o',
        'usuario'    => 'fa fa-user',
        'logout'     => 'fa fa-sign-out',
    ];

    foreach ($mapa as $trecho => $classe) {
        if (strpos($t, $trecho) !== false) {
            return $classe;
        }
    }
    return $t === 'sair' ? 'fa fa-sign-out' : $padrao;
}

function classeIcone($icone, string $titulo, string $padrao): string
{
    $icone = trim((string) $icone);
    if ($icone === '') {
        return iconePorTitulo($titulo, $padrao);
    }
    if (preg_match('/^fa-/', $icone)) {
        return 'fa ' . $icone;
    }
    if (preg_match('/^ti-/', $icone)) {
        return 'ti ' . $icone;
    }
    if (preg_match('/^[a-z0-9-]+$/i', $icone)) {
        return 'fa fa-' . $icone;
    }
    return $icone;
}

function renderizarMenu(array $arvore, string $paginaAtual, int $nivel = 0): string
{
    $html = '';

    foreach ($arvore as $item) {
        $titulo = e($item['titulo'] ?? '');
        $label  = e(mb_strtolower((string) ($item['titulo'] ?? ''), 'UTF-8'));
        $temFilhos = !empty($item['filhos']);

        $iconeHtml = '';
        if ($nivel === 0) {
            $padrao    = $temFilhos ? 'fa fa-folder-o' : 'fa fa-circle-o';
            $iconeHtml = '<i class="' . e(classeIcone($item['icone'] ?? '', (string) ($item['titulo'] ?? ''), $padrao)) . ' menu-ico" aria-hidden="true"></i>';
        }

        if ($temFilhos) {
            $aberto = ramoTemAtivo($item, $paginaAtual) ? ' open' : '';

            $html .= '<details class="menu-branch"' . $aberto . '>';
            $html .= '<summary class="menu-item menu-parent" data-label="' . $label . '">';
            $html .= $iconeHtml . '<span>' . $titulo . '</span>';
            $html .= '<i class="fa fa-angle-left menu-arrow" aria-hidden="true"></i>';
            $html .= '</summary>';
            $html .= '<div class="menu-sub">' . renderizarMenu($item['filhos'], $paginaAtual, $nivel + 1) . '</div>';
            $html .= '</details>';
        } else {
            $link  = !empty($item['link']) ? $item['link'] : '#';
            $ativo = linkEhDaPagina($link, $paginaAtual) ? ' is-active' : '';

            $html .= '<a href="' . e($link) . '" class="menu-item' . $ativo . '" data-label="' . $label . '">';
            $html .= $iconeHtml . '<span>' . $titulo . '</span>';
            $html .= '</a>';
        }
    }

    return $html;
}

$arvoreMenu = montarArvore($todosMenus, $permitidos);

function idsNaArvore(array $arvore): array
{
    $ids = [];
    foreach ($arvore as $item) {
        $ids[] = (int) $item['id'];
        $ids   = array_merge($ids, idsNaArvore($item['filhos'] ?? []));
    }
    return $ids;
}

/* ==========================================================
 * Avisos (sininho): não lidos pelo usuário
 * ========================================================== */
$count_notif = 0;
$avisos      = [];

try {
    $filtroStatus = prismaFiltroStatusAvisos($pdo);
    $count_notif  = prismaContarAvisosNaoLidos($pdo, $uid);

    $stmtAvisos = $pdo->prepare(
        "SELECT a.id, a.titulo, a.mensagem, a.data_criacao, a.usuario_id, u.nome AS autor_nome
           FROM avisos a
           LEFT JOIN usuarios u ON u.id = a.usuario_id
          WHERE NOT EXISTS (
                SELECT 1
                  FROM avisos_leitura al
                 WHERE al.aviso_id = a.id
                   AND al.usuario_id = :uid
                   AND COALESCE(al.lido, 0) <> 0
          )" . $filtroStatus . "
          ORDER BY a.data_criacao DESC
          LIMIT 10"
    );
    $stmtAvisos->execute([':uid' => $uid]);
    $avisos = $stmtAvisos->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $ex) {
    error_log('PRISMA avisos: ' . $ex->getMessage());
}

$avisosHtml = '';

foreach ($avisos as $aviso) {
    $id       = (int) $aviso['id'];
    $autor    = e(!empty($aviso['autor_nome']) ? $aviso['autor_nome'] : 'Sistema');
    $data     = !empty($aviso['data_criacao']) ? date('d/m/Y H:i', strtotime($aviso['data_criacao'])) : '';
    $souAutor = (int) $aviso['usuario_id'] === $uid;

    $avisosHtml .= '<li class="aviso-item" data-id="' . $id . '">';
    $avisosHtml .= '<div class="aviso-linha">';

    $avisosHtml .= '<div class="aviso-conteudo">';
    $avisosHtml .= '<a href="ver_aviso.php?id=' . $id . '" class="aviso-link">';
    $avisosHtml .= '<i class="ti ti-mail aviso-icone" aria-hidden="true"></i>';
    $avisosHtml .= '<div class="aviso-texto">';
    $avisosHtml .= '<b class="aviso-titulo-text">' . e($aviso['titulo']) . '</b>';
    $avisosHtml .= '<p class="aviso-mensagem-text">' . e($aviso['mensagem']) . '</p>';
    $avisosHtml .= '<small><i class="ti ti-user" aria-hidden="true"></i> ' . $autor
                 . '<span class="aviso-sep">·</span><i class="ti ti-clock" aria-hidden="true"></i> ' . $data . '</small>';
    $avisosHtml .= '</div></a></div>';

    if ($souAutor) {
        $avisosHtml .= '<div class="aviso-form">';
        $avisosHtml .= '<input type="text" class="aviso-input aviso-edit-titulo" value="' . e($aviso['titulo']) . '" aria-label="Título do aviso">';
        $avisosHtml .= '<textarea class="aviso-input aviso-edit-mensagem" rows="3" aria-label="Mensagem do aviso">' . e($aviso['mensagem']) . '</textarea>';
        $avisosHtml .= '<div class="aviso-form-botoes">';
        $avisosHtml .= '<button type="button" class="btn-primary" data-aviso-acao="salvar"><i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar</button>';
        $avisosHtml .= '<button type="button" class="btn-ghost" data-aviso-acao="cancelar">Cancelar</button>';
        $avisosHtml .= '</div></div>';

        $avisosHtml .= '<div class="aviso-acoes">';
        $avisosHtml .= '<button type="button" class="aviso-acao-btn" data-aviso-acao="editar" title="Editar aviso" aria-label="Editar aviso"><i class="ti ti-pencil" aria-hidden="true"></i></button>';
        $avisosHtml .= '<button type="button" class="aviso-acao-btn" data-aviso-acao="excluir" title="Excluir aviso" aria-label="Excluir aviso"><i class="ti ti-trash" aria-hidden="true"></i></button>';
        $avisosHtml .= '</div>';
    }

    $avisosHtml .= '</div></li>';
}

if ($avisosHtml === '') {
    $avisosHtml = '<li class="aviso-vazio"><i class="ti ti-circle-check" aria-hidden="true"></i>Nenhum aviso novo disponível</li>';
}

/* ==========================================================
 * Requisições AJAX das páginas: respondem somente com a própria
 * página (sem menu, topo, sininho e rodapé). Não afeta o dashboard
 * nem as chamadas de avisos, que já foram tratadas acima.
 * ========================================================== */
if (isset($_GET['ajax']) && $_GET['ajax'] === '1' && $pagina !== 'dashboard' && $arquivo_pagina !== null) {
    include $arquivo_pagina;
    exit();
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($tituloPagina) ?> | PRISMA</title>

  <link rel="stylesheet" href="bower_components/bootstrap/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="bower_components/font-awesome/css/font-awesome.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.19.0/dist/tabler-icons.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  <link rel="stylesheet" href="<?= asset('estilos/dash.css') ?>">
  <link rel="stylesheet" href="<?= asset('estilos/template.css') ?>">

  <style>
.sidebar a, .topbar a, .bottombar a { text-decoration: none; }
.logo, .logo:hover, .logo:focus { color: var(--text-200); text-decoration: none; }
.menu-item, .menu-item:hover, .menu-item:focus { text-decoration: none; }
a.btn-primary, a.btn-primary:hover, a.btn-primary:focus { color: var(--bg-900); text-decoration: none; }
.card-link, .card-link:hover, .card-link:focus { color: var(--gold); }
.greeting h2, .greeting p { margin-bottom: 0; }
.greeting h2 { margin-top: 0; }
.badge { min-width: 0; font-weight: 500; line-height: normal; }
.menu-search { font-weight: 400; max-width: none; }
.sidebar ul, .avisos-lista { margin: 0; padding: 0; list-style: none; }

.menu-item { width: 100%; }
.menu-ico { width: 18px; text-align: center; flex-shrink: 0; }
.menu-item span { min-width: 0; overflow: hidden; text-overflow: ellipsis; }

.menu-branch { display: block; }
.menu-branch.is-hidden { display: none; }

summary.menu-parent {
  list-style: none;
  cursor: pointer;
  border-left: 2px solid transparent;
  user-select: none;
}
summary.menu-parent::-webkit-details-marker { display: none; }
summary.menu-parent::marker { content: ''; }

.menu-arrow {
  margin-left: auto;
  font-size: 15px !important;
  color: var(--text-600);
  transition: transform 0.2s;
}

.menu-branch[open] > .menu-parent { background: var(--bg-700); color: var(--text-100); }
.menu-branch[open] > .menu-parent .menu-arrow { transform: rotate(-90deg); }
.menu-branch:has(.menu-item.is-active) > .menu-parent > .menu-ico { color: var(--gold); }

.menu-sub {
  display: flex;
  flex-direction: column;
  gap: 2px;
  margin: 2px 0 4px 18px;
  padding-left: 8px;
  border-left: 0.5px solid var(--line-strong);
}

.menu-sub .menu-item { font-size: 12.5px; padding: 6px 10px; }

.avatar { overflow: hidden; }
.avatar img { width: 100%; height: 100%; object-fit: cover; display: block; }

.user-chip { display: flex; align-items: center; gap: 8px; }
.user-chip img {
  width: 32px;
  height: 32px;
  border-radius: 50%;
  object-fit: cover;
  border: 0.5px solid var(--line-strong);
}
.user-chip strong { display: block; font-size: 12px; font-weight: 500; color: var(--text-200); line-height: 1.25; }
.user-chip span   { display: block; font-size: 11px; color: var(--text-500); line-height: 1.25; }
.user-chip small  { display: block; font-size: 10px; color: var(--text-600); line-height: 1.25; }

.icon-btn i { font-size: 18px; }

.notification-badge {
  position: absolute;
  top: -5px;
  right: -5px;
  min-width: 16px;
  height: 16px;
  padding: 0 4px;
  border-radius: 8px;
  background: var(--gold);
  color: var(--bg-900);
  font-size: 10px;
  font-weight: 600;
  line-height: 16px;
  text-align: center;
  pointer-events: none;
}

.icon-btn.vibrating i { animation: sino-vibrar 0.3s linear infinite; }

@keyframes sino-vibrar {
  0%   { transform: rotate(0deg); }
  25%  { transform: rotate(15deg); }
  50%  { transform: rotate(0deg); }
  75%  { transform: rotate(-15deg); }
  100% { transform: rotate(0deg); }
}

.btn-ghost {
  height: 34px;
  padding: 0 14px;
  border-radius: 8px;
  border: 0.5px solid var(--line-strong);
  background: transparent;
  color: var(--text-300);
  font-family: inherit;
  font-size: 13px;
  cursor: pointer;
}
.btn-ghost:hover { color: var(--text-100); border-color: var(--text-600); background: var(--bg-600); }

.aviso-overlay {
  position: fixed;
  inset: 0;
  z-index: 1040;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16px;
  background: rgba(8, 20, 38, 0.78);
  animation: aviso-fundo 0.15s ease-out;
}
.aviso-overlay[hidden] { display: none; }

.aviso-dialog {
  width: 100%;
  max-width: 600px;
  max-height: calc(100vh - 32px);
  display: flex;
  flex-direction: column;
  background: var(--bg-700);
  border: 0.5px solid var(--line-strong);
  border-radius: 12px;
  box-shadow: 0 24px 60px rgba(0, 0, 0, 0.5);
  overflow: hidden;
  outline: none;
  animation: aviso-entrada 0.18s ease-out;
}

@keyframes aviso-fundo   { from { opacity: 0; } to { opacity: 1; } }
@keyframes aviso-entrada { from { opacity: 0; transform: translateY(8px) scale(0.98); } to { opacity: 1; transform: none; } }

body.aviso-aberto { overflow: hidden; }

.aviso-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 14px 16px;
  background: var(--bg-600);
  border-bottom: 0.5px solid var(--line-strong);
}

.aviso-head h3 {
  margin: 0;
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 15px;
  font-weight: 500;
  color: var(--text-100);
}
.aviso-head h3 i { color: var(--gold); font-size: 18px; }

.aviso-fechar {
  width: 30px;
  height: 30px;
  border-radius: 8px;
  border: 0.5px solid transparent;
  background: transparent;
  color: var(--text-500);
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
}
.aviso-fechar:hover { color: var(--text-100); border-color: var(--line-strong); }

.aviso-body {
  flex: 1;
  overflow-y: auto;
  scrollbar-width: thin;
  scrollbar-color: var(--line-strong) transparent;
}

.aviso-foot {
  display: flex;
  justify-content: flex-end;
  padding: 12px 16px;
  border-top: 0.5px solid var(--line);
  background: var(--bg-800);
}

.aviso-item { padding: 14px 16px; border-bottom: 0.5px solid var(--line); }
.aviso-item:last-child { border-bottom: none; }
.aviso-item:hover { background: rgba(19, 44, 78, 0.45); }

.aviso-linha { display: flex; align-items: flex-start; flex-wrap: wrap; gap: 10px; }

.aviso-conteudo { flex: 1; min-width: 200px; }

.aviso-link, .aviso-link:hover, .aviso-link:focus {
  display: flex;
  gap: 12px;
  color: inherit;
  text-decoration: none;
}

.aviso-icone { font-size: 20px; color: var(--gold); margin-top: 1px; }

.aviso-texto { flex: 1; min-width: 0; word-break: break-word; }
.aviso-texto b { display: block; font-size: 14px; font-weight: 500; color: var(--text-100); }
.aviso-texto p { margin: 3px 0 6px; font-size: 12.5px; line-height: 1.45; color: var(--text-400); }
.aviso-texto small { display: flex; align-items: center; flex-wrap: wrap; gap: 4px; font-size: 11px; color: var(--text-600); }
.aviso-sep { margin: 0 4px; }

.aviso-acoes { display: flex; gap: 4px; align-items: center; }

.aviso-acao-btn {
  width: 28px;
  height: 28px;
  border-radius: 7px;
  border: 0.5px solid transparent;
  background: transparent;
  color: var(--text-500);
  font-size: 16px;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
}
.aviso-acao-btn:hover { color: var(--gold); border-color: var(--line-strong); background: var(--bg-600); }

.aviso-form { display: none; width: 100%; flex-direction: column; gap: 8px; }
.aviso-item.is-editing .aviso-form { display: flex; }
.aviso-item.is-editing .aviso-conteudo,
.aviso-item.is-editing .aviso-acoes { display: none; }

.aviso-input {
  width: 100%;
  padding: 8px 10px;
  border-radius: 8px;
  border: 0.5px solid var(--line-strong);
  background: var(--bg-800);
  color: var(--text-100);
  font-family: inherit;
  font-size: 13px;
  resize: vertical;
}
.aviso-input:focus { outline: none; border-color: var(--gold); box-shadow: 0 0 0 3px rgba(212, 169, 79, 0.18); }
.aviso-edit-titulo { font-weight: 500; }

.aviso-form-botoes { display: flex; gap: 8px; }

.aviso-vazio {
  padding: 32px 16px;
  text-align: center;
  font-size: 13px;
  color: var(--text-500);
}
.aviso-vazio i { display: block; margin-bottom: 6px; font-size: 28px; color: var(--gold); }

@media (max-width: 960px) {
  .user-chip div { display: none; }
}

@media (max-width: 560px) {
  .aviso-overlay { padding: 8px; }
  .aviso-dialog { max-height: calc(100vh - 16px); }
  header.topbar { flex-wrap: wrap; }
}

@media (prefers-reduced-motion: reduce) {
  .aviso-overlay, .aviso-dialog, .icon-btn.vibrating i { animation: none; }
}
  </style>
</head>
<body>
<div class="app">

  <aside class="sidebar">
    <a class="logo" href="blank.php?pagina=dashboard">
      <span class="logo-mark"><i class="ti ti-layers-intersect" aria-hidden="true"></i></span>
      PRISMA
    </a>

    <label class="menu-search">
      <i class="ti ti-search" aria-hidden="true"></i>
      <input type="text" id="menuFilter" placeholder="Filtrar menu…" aria-label="Filtrar menu">
    </label>

    <nav class="menu-scroll" id="menu">
      <div class="menu-group">Navegação principal</div>
      <?= renderizarMenu($arvoreMenu, $pagina) ?>
      <?php if ($erroMenu !== ''): ?>
        <div class="menu-group">Não foi possível carregar o menu.</div>
      <?php elseif (empty($arvoreMenu)): ?>
        <div class="menu-group">Nenhum menu liberado para este usuário.</div>
      <?php endif; ?>
    </nav>

    <div class="user-box">
      <span class="avatar"><img src="<?= e($fotoUsuario) ?>" alt=""></span>
      <div>
        <strong><?= e($nomeUsuario) ?></strong>
        <span><?= e($cargoUsuario) ?></span>
      </div>
    </div>
  </aside>

  <div class="main">

    <header class="topbar">
      <div>
        <div class="crumb">Início / <?= e($tituloPagina) ?></div>
        <div class="page-title"><?= e($tituloPagina) ?></div>
      </div>

      <div class="top-actions">
        <button class="icon-btn<?= $count_notif > 0 ? ' vibrating' : '' ?>" type="button" id="bell-link"
                aria-label="Notificações" aria-haspopup="dialog" aria-controls="modalAvisos">
          <i class="ti ti-bell" aria-hidden="true"></i>
          <?php if ($count_notif > 0): ?>
            <span id="bell-badge" class="notification-badge"><?= $count_notif ?></span>
          <?php endif; ?>
        </button>

        <div class="user-chip">
          <img src="<?= e($fotoUsuario) ?>" alt="">
          <div>
            <strong><?= e($nomeUsuario) ?></strong>
            <span><?= e($emailUsuario) ?></span>
            <small><?= e($cargoUsuario) ?></small>
          </div>
        </div>

        <a class="btn-primary" href="logout.php">
          <i class="ti ti-logout" aria-hidden="true"></i>Sair
        </a>
      </div>
    </header>

    <main class="content">
      <?php if (($_GET['debug_menu'] ?? '') === '1'):
          $naArvore = idsNaArvore($arvoreMenu);
          $raizes   = 0;
          foreach ($todosMenus as $m) {
              if ($m['parent_id'] === null || $m['parent_id'] === '' || (int) $m['parent_id'] === 0) { $raizes++; }
          }
      ?>
        <section class="card">
          <div class="card-head">
            <div class="card-title">Diagnóstico do menu</div>
            <div class="card-note">remova ?debug_menu=1 da URL para ocultar</div>
          </div>
          <p class="muted" style="margin-bottom:8px">
            Usuário <?= (int) $uid ?> ·
            menus ativos: <b><?= count($todosMenus) ?></b> ·
            raízes: <b><?= $raizes ?></b> ·
            submenus: <b><?= count($todosMenus) - $raizes ?></b> ·
            liberados em usuario_menu: <b><?= count($permitidos) ?></b> ·
            exibidos no menu: <b><?= count($naArvore) ?></b>
            <?php if ($erroMenu !== ''): ?><br><span style="color:#f87171">Erro na consulta: <?= e($erroMenu) ?></span><?php endif; ?>
          </p>
          <div class="table-wrap">
            <table>
              <thead><tr><th>id</th><th>parent_id</th><th>Título</th><th>Link</th><th>Liberado</th><th>No menu</th></tr></thead>
              <tbody>
              <?php foreach ($todosMenus as $m): ?>
                <tr>
                  <td><?= e($m['id']) ?></td>
                  <td><?= e($m['parent_id'] ?? 'NULL') ?></td>
                  <td><?= e($m['titulo']) ?></td>
                  <td class="muted"><?= e($m['link']) ?></td>
                  <td><?= in_array((int) $m['id'], $permitidos, true) ? 'sim' : 'não' ?></td>
                  <td><?= in_array((int) $m['id'], $naArvore, true) ? 'sim' : 'não' ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>
      <?php endif; ?>

      <?php
      if ($arquivo_pagina !== null) {
          include $arquivo_pagina;
      } elseif (file_exists(__DIR__ . '/paginas/404.php')) {
          include __DIR__ . '/paginas/404.php';
      } else {
          echo '<div class="card"><h2 class="card-title">Página não encontrada</h2>'
             . '<p class="muted">O sistema não conseguiu localizar o arquivo: ' . e($pagina) . '</p></div>';
      }
      ?>
    </main>

    <footer class="bottombar">
      <span>© 2026 PRISMA · Todos os direitos reservados</span>
      <nav>
        <a href="#" style="color:inherit; text-decoration:none;">Ajuda</a>
        <a href="#" style="color:inherit; text-decoration:none;">Privacidade</a>
        <span>v1.2.0</span>
      </nav>
    </footer>

  </div>
</div>

<div class="aviso-overlay" id="modalAvisos" role="dialog" aria-modal="true" aria-labelledby="labelAvisos" hidden>
  <div class="aviso-dialog" tabindex="-1">
    <div class="aviso-head">
      <h3 id="labelAvisos"><i class="ti ti-bell" aria-hidden="true"></i>Notificações</h3>
      <button type="button" class="aviso-fechar" data-fechar aria-label="Fechar"><i class="ti ti-x" aria-hidden="true"></i></button>
    </div>
    <div class="aviso-body">
      <ul id="lista-avisos-ul" class="avisos-lista"><?= $avisosHtml ?></ul>
    </div>
    <div class="aviso-foot">
      <button type="button" class="btn-ghost" data-fechar>Fechar</button>
    </div>
  </div>
</div>

<script src="bower_components/jquery/dist/jquery.min.js"></script>
<script src="bower_components/bootstrap/dist/js/bootstrap.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
(function () {
  'use strict';

  var menu   = document.getElementById('menu');
  var filtro = document.getElementById('menuFilter');

  if (menu) {
    menu.addEventListener('toggle', function (ev) {
      var d = ev.target;
      if (!d.classList || !d.classList.contains('menu-branch') || !d.open) return;
      if (filtro && filtro.value.trim()) return;
      var irmaos = d.parentElement.children;
      for (var i = 0; i < irmaos.length; i++) {
        if (irmaos[i] !== d && irmaos[i].classList.contains('menu-branch')) irmaos[i].open = false;
      }
    }, true);

    menu.addEventListener('click', function (ev) {
      var folha = ev.target.closest('a.menu-item');
      if (!folha) return;
      var ativos = menu.querySelectorAll('.menu-item.is-active');
      for (var i = 0; i < ativos.length; i++) ativos[i].classList.remove('is-active');
      folha.classList.add('is-active');
    });

    if (filtro) {
      filtro.addEventListener('input', function () {
        var termo = filtro.value.trim().toLowerCase();

        menu.querySelectorAll('a.menu-item').forEach(function (a) {
          a.classList.toggle('is-hidden', (a.dataset.label || '').indexOf(termo) === -1);
        });

        Array.prototype.slice.call(menu.querySelectorAll('.menu-branch')).reverse().forEach(function (ramo) {
          var pai = ramo.querySelector(':scope > .menu-parent');
          var sub = ramo.querySelector(':scope > .menu-sub');
          var temVisivel = Array.prototype.some.call(sub.children, function (el) {
            return !el.classList.contains('is-hidden');
          });
          var mostra = !termo || (pai.dataset.label || '').indexOf(termo) !== -1 || temVisivel;
          ramo.classList.toggle('is-hidden', !mostra);
          if (termo && mostra) ramo.open = true;
        });
      });
    }
  }

  var overlay = document.getElementById('modalAvisos');
  var sino    = document.getElementById('bell-link');
  if (!overlay || !sino) return;

  var dialogo      = overlay.querySelector('.aviso-dialog');
  var lista        = document.getElementById('lista-avisos-ul');
  var focoAnterior = null;

  function postar(dados) {
    var params = new URLSearchParams(dados);
    return fetch('blank.php', {
      method: 'POST',
      credentials: 'same-origin',
      keepalive: true,
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
      },
      body: params.toString()
    }).then(function (r) {
      return r.text().then(function (txt) {
        try {
          return JSON.parse(txt);
        } catch (e) {
          return { status: 'erro', mensagem: txt };
        }
      });
    });
  }

  function mensagem(icone, titulo, texto) {
    if (window.Swal) {
      Swal.fire({ icon: icone, title: titulo, text: texto || '',
                  timer: icone === 'success' ? 1500 : undefined,
                  showConfirmButton: icone !== 'success', confirmButtonColor: '#33445f' });
    } else {
      window.alert(titulo + (texto ? '\n' + texto : ''));
    }
  }

  function mostrarVazio() {
    if (lista.querySelector('.aviso-item') || lista.querySelector('.aviso-vazio')) return;
    var li = document.createElement('li');
    li.className = 'aviso-vazio';
    li.innerHTML = '<i class="ti ti-circle-check" aria-hidden="true"></i>Nenhum aviso novo disponível';
    lista.appendChild(li);
  }

  function sincronizarContador(novoTotal) {
    var total = Math.max(0, parseInt(novoTotal, 10) || 0);
    var badge = document.getElementById('bell-badge');
    if (total <= 0) {
      if (badge) badge.remove();
      sino.classList.remove('vibrating');
    } else {
      if (!badge) {
        badge = document.createElement('span');
        badge.id = 'bell-badge';
        badge.className = 'notification-badge';
        sino.appendChild(badge);
      }
      badge.textContent = String(total);
    }
    document.dispatchEvent(new CustomEvent('notificacoes:atualizadas', {
      detail: { count: total }
    }));
  }

  function aberto() { return !overlay.hidden; }

  function abrir() {
    if (aberto()) return;
    focoAnterior = document.activeElement;
    overlay.hidden = false;
    document.body.classList.add('aviso-aberto');
    sino.setAttribute('aria-expanded', 'true');
    dialogo.focus();

    var tinhaNaoLidos = !!document.getElementById('bell-badge') || sino.classList.contains('vibrating');
    sino.classList.remove('vibrating');
    sincronizarContador(0);

    if (tinhaNaoLidos) {
      postar({ acao: 'marcar_lidos' })
        .then(function (r) {
          var restante = (r && typeof r.count_notif !== 'undefined') ? r.count_notif : 0;
          sincronizarContador(restante);
        })
        .catch(function () {
          sincronizarContador(0);
        });
    }
  }

  function fechar() {
    if (!aberto()) return;
    overlay.hidden = true;
    document.body.classList.remove('aviso-aberto');
    sino.setAttribute('aria-expanded', 'false');
    if (focoAnterior && typeof focoAnterior.focus === 'function') focoAnterior.focus();
  }

  sino.addEventListener('click', function (ev) { ev.preventDefault(); abrir(); });
  sino.addEventListener('mouseenter', function () { sino.classList.remove('vibrating'); });

  overlay.addEventListener('mousedown', function (ev) {
    if (ev.target === overlay || ev.target.closest('[data-fechar]')) fechar();
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && aberto() && !document.querySelector('.swal2-container')) fechar();
  });

  function salvar(item) {
    var campoTitulo   = item.querySelector('.aviso-edit-titulo');
    var campoMensagem = item.querySelector('.aviso-edit-mensagem');
    var titulo        = campoTitulo.value.trim();

    if (!titulo) { mensagem('warning', 'Informe o título do aviso.'); campoTitulo.focus(); return; }

    postar({ acao: 'editar_aviso', aviso_id: item.dataset.id, titulo: titulo, mensagem: campoMensagem.value })
      .then(function (r) {
        if (r.status === 'sucesso') {
          item.querySelector('.aviso-titulo-text').textContent   = r.titulo;
          item.querySelector('.aviso-mensagem-text').textContent = r.mensagem;
          campoTitulo.value   = r.titulo;
          campoMensagem.value = r.mensagem;
          item.classList.remove('is-editing');
          mensagem('success', 'Atualizado!', 'O aviso foi alterado com sucesso.');
        } else {
          mensagem('error', 'Erro!', r.mensagem || 'Não foi possível alterar o aviso.');
        }
      })
      .catch(function () { mensagem('error', 'Erro!', 'Ocorreu um erro na requisição.'); });
  }

  function excluir(item) {
    function executar() {
      postar({ acao: 'excluir_aviso', aviso_id: item.dataset.id })
        .then(function (r) {
          if (r.status === 'sucesso') {
            item.remove();
            mostrarVazio();
            if (typeof r.count_notif !== 'undefined') {
              sincronizarContador(r.count_notif);
            }
            mensagem('success', 'Excluído!', 'O aviso foi removido com sucesso.');
          } else {
            mensagem('error', 'Erro!', r.mensagem || 'Não foi possível excluir o aviso.');
          }
        })
        .catch(function () { mensagem('error', 'Erro!', 'Ocorreu um erro na requisição.'); });
    }

    if (window.Swal) {
      Swal.fire({
        title: 'Tem certeza?', text: 'Esta ação excluirá o aviso permanentemente!', icon: 'warning',
        showCancelButton: true, confirmButtonColor: '#33445f', cancelButtonColor: '#d33',
        confirmButtonText: 'Sim, excluir!', cancelButtonText: 'Cancelar'
      }).then(function (res) { if (res.isConfirmed) executar(); });
    } else if (window.confirm('Esta ação excluirá o aviso permanentemente. Continuar?')) {
      executar();
    }
  }

  lista.addEventListener('click', function (ev) {
    var botao = ev.target.closest('[data-aviso-acao]');
    if (!botao) return;
    var item = botao.closest('.aviso-item');
    if (!item) return;

    switch (botao.dataset.avisoAcao) {
      case 'editar':
        item.classList.add('is-editing');
        var campo = item.querySelector('.aviso-edit-titulo'); if (campo) campo.focus();
        break;
      case 'cancelar': item.classList.remove('is-editing'); break;
      case 'salvar':   salvar(item);  break;
      case 'excluir':  excluir(item); break;
    }
  });
})();
</script>
</body>
</html>