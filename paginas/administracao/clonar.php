<?php
/**
 * PRISMA - Copiar Permissões de Acesso
 * Cópia hierárquica de permissões entre usuários, alinhada ao padrão visual de correlacao.php / filiacao.php
 */

ob_start();

if (!defined('DENTRO_DO_SISTEMA')) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!isset($_SESSION['usuario_nome']) && !isset($_SESSION['usuario_email'])) {
        header("Location: ../index.php");
        exit();
    }
}

if (!function_exists('e')) {
    function e($valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

// Conexão / configuração (suporta o ambiente PRISMA e o caminho legado)
if (file_exists(__DIR__ . '/../../includes/conexao.php')) {
    require_once __DIR__ . '/../../includes/conexao.php';
} elseif (file_exists(__DIR__ . '/../config.php')) {
    require_once __DIR__ . '/../config.php';
}

$feedback = ['status' => '', 'message' => ''];
$toast_sucesso_data = null;
$usuario_origem_id  = isset($_GET['usuario_origem_id']) ? (int) $_GET['usuario_origem_id'] : 0;
$usuario_destino_id = isset($_GET['usuario_destino_id']) ? (int) $_GET['usuario_destino_id'] : 0;

// Detectar nomes de colunas/tabelas compatíveis (PRISMA em minúsculas ou legado em maiúsculas)
$col_id_usr      = 'id';
$col_nome_usr    = 'nome';
$tbl_usuarios    = 'usuarios';
$tbl_menus       = 'menus';
$col_id_menu     = 'id';
$col_pai_menu    = 'parent_id';
$col_tit_menu    = 'titulo';
$col_ico_menu    = 'icone';
$col_ord_menu    = 'ordem';
$tbl_permissoes  = 'usuario_menu';
$col_perm_usr    = 'usuario_id';
$col_perm_menu   = 'menu_id';

if (isset($pdo)) {
    try {
        $cols_usr = $pdo->query("SHOW COLUMNS FROM usuarios")->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('ID', $cols_usr, true))   { $col_id_usr = 'ID'; }
        if (in_array('NOME', $cols_usr, true)) { $col_nome_usr = 'NOME'; }
    } catch (Throwable $e) {
        try {
            $pdo->query("SELECT 1 FROM USUARIOS LIMIT 1");
            $tbl_usuarios = 'USUARIOS';
            $col_id_usr   = 'ID';
            $col_nome_usr = 'NOME';
        } catch (Throwable $e2) {}
    }

    try {
        $cols_menu = $pdo->query("SHOW COLUMNS FROM menus")->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('ID', $cols_menu, true))     { $col_id_menu  = 'ID'; }
        if (in_array('ID_PAI', $cols_menu, true)) { $col_pai_menu = 'ID_PAI'; }
        if (in_array('TITULO', $cols_menu, true)) { $col_tit_menu = 'TITULO'; }
        if (in_array('ICONE', $cols_menu, true))  { $col_ico_menu = 'ICONE'; }
        if (in_array('ORDEM', $cols_menu, true))  { $col_ord_menu = 'ORDEM'; }
    } catch (Throwable $e) {
        try {
            $pdo->query("SELECT 1 FROM MENUS LIMIT 1");
            $tbl_menus    = 'MENUS';
            $col_id_menu  = 'ID';
            $col_pai_menu = 'ID_PAI';
            $col_tit_menu = 'TITULO';
            $col_ico_menu = 'ICONE';
            $col_ord_menu = 'ORDEM';
        } catch (Throwable $e2) {}
    }

    try {
        $cols_perm = $pdo->query("SHOW COLUMNS FROM usuario_menu")->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('ID_USUARIO', $cols_perm, true)) { $col_perm_usr  = 'ID_USUARIO'; }
        if (in_array('ID_MENU', $cols_perm, true))    { $col_perm_menu = 'ID_MENU'; }
    } catch (Throwable $e) {
        try {
            $pdo->query("SELECT 1 FROM PERMISSOES_MENU LIMIT 1");
            $tbl_permissoes = 'PERMISSOES_MENU';
            $col_perm_usr   = 'ID_USUARIO';
            $col_perm_menu  = 'ID_MENU';
        } catch (Throwable $e2) {}
    }
}

// 2. PROCESSAMENTO DO FORMULÁRIO (Copiar e Salvar Permissões)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_copiar'])) {
    $origem_post        = (int) ($_POST['id_usuario_origem'] ?? 0);
    $destino_post       = (int) ($_POST['id_usuario_destino'] ?? 0);
    $menus_selecionados = isset($_POST['menus']) && is_array($_POST['menus']) ? array_map('intval', $_POST['menus']) : [];

    if ($destino_post > 0) {
        if ($origem_post === $destino_post) {
            $feedback = ['status' => 'error', 'message' => 'O usuário de origem e de destino não podem ser o mesmo.'];
            $usuario_origem_id  = $origem_post;
            $usuario_destino_id = $destino_post;
        } elseif (!isset($pdo)) {
            $feedback = ['status' => 'error', 'message' => 'Erro de conexão com o banco de dados.'];
        } else {
            try {
                $pdo->beginTransaction();

                // Limpa as permissões antigas do usuário de destino para evitar duplicidade
                $stmtClear = $pdo->prepare("DELETE FROM {$tbl_permissoes} WHERE {$col_perm_usr} = ?");
                $stmtClear->execute([$destino_post]);

                // Se não vieram menus marcados manualmente no POST, busca direto no banco as permissões do Usuário Origem
                if (empty($menus_selecionados) && $origem_post > 0) {
                    $stmtGetOrigem = $pdo->prepare("SELECT {$col_perm_menu} FROM {$tbl_permissoes} WHERE {$col_perm_usr} = ?");
                    $stmtGetOrigem->execute([$origem_post]);
                    $menus_selecionados = array_map('intval', $stmtGetOrigem->fetchAll(PDO::FETCH_COLUMN, 0));
                }

                // Insere as permissões da origem no usuário destino
                if (!empty($menus_selecionados)) {
                    $sqlInsert = "INSERT INTO {$tbl_permissoes} ({$col_perm_usr}, {$col_perm_menu}) VALUES (?, ?)";
                    $stmtInsert = $pdo->prepare($sqlInsert);
                    foreach ($menus_selecionados as $id_menu) {
                        $stmtInsert->execute([$destino_post, (int) $id_menu]);
                    }
                }

                $pdo->commit();

                $usuario_origem_id  = $origem_post;
                $usuario_destino_id = $destino_post;
                $feedback = [
                    'status'  => 'success',
                    'message' => 'As permissões foram copiadas e gravadas com sucesso (' . count($menus_selecionados) . ' item(ns) aplicado(s))!'
                ];
                $toast_sucesso_data = [
                    'titulo' => 'Permissões copiadas',
                    'texto'  => count($menus_selecionados) . ' permissão(ões) aplicada(s) ao usuário de destino.'
                ];
            } catch (PDOException $e) {
                $pdo->rollBack();
                $feedback = ['status' => 'error', 'message' => 'Falha ao gravar permissões copiadas: ' . $e->getMessage()];
                $usuario_origem_id  = $origem_post;
                $usuario_destino_id = $destino_post;
            }
        }
    } else {
        $feedback = ['status' => 'error', 'message' => 'Selecione um usuário de destino válido.'];
        $usuario_origem_id  = $origem_post;
        $usuario_destino_id = $destino_post;
    }
}

// 3. CAPTURA DE USUÁRIOS PARA OS FILTROS
$usuarios_sistema = [];
if (isset($pdo)) {
    try {
        $stmtUsers = $pdo->query("SELECT {$col_id_usr} AS id, {$col_nome_usr} AS nome FROM {$tbl_usuarios} ORDER BY {$col_nome_usr} ASC");
        $usuarios_sistema = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $feedback = ['status' => 'error', 'message' => 'Erro ao carregar lista de usuários: ' . $e->getMessage()];
    }
}

// 4. CAPTURA DOS MENUS EM FORMATO RECURSIVO E PERMISSÕES DA ORIGEM
$menus_hierarquicos = [];
$permissoes_atuais  = [];
$total_menus_base   = 0;

if (isset($pdo)) {
    try {
        $stmtTodos = $pdo->query(
            "SELECT {$col_id_menu} AS id, {$col_pai_menu} AS parent_id, {$col_tit_menu} AS titulo,
                    {$col_ico_menu} AS icone, {$col_ord_menu} AS ordem
             FROM {$tbl_menus}
             ORDER BY {$col_ord_menu} ASC, {$col_id_menu} ASC"
        );
        $todos_menus = $stmtTodos->fetchAll(PDO::FETCH_ASSOC);
        $total_menus_base = count($todos_menus);

        if (!function_exists('montarArvoreMenusCopia')) {
            function montarArvoreMenusCopia(array &$elementos, $parentId = null)
            {
                $branch = [];
                foreach ($elementos as $elemento) {
                    $paiId  = $elemento['parent_id'] !== null && $elemento['parent_id'] !== '' ? (int) $elemento['parent_id'] : null;
                    $alvoId = $parentId !== null ? (int) $parentId : null;

                    if ($paiId === $alvoId) {
                        $children = montarArvoreMenusCopia($elementos, $elemento['id']);
                        $elemento['submenus'] = $children ?: [];
                        $branch[] = $elemento;
                    }
                }
                return $branch;
            }
        }

        $menus_hierarquicos = montarArvoreMenusCopia($todos_menus, null);

        if ($usuario_origem_id > 0) {
            $stmtPerms = $pdo->prepare("SELECT {$col_perm_menu} FROM {$tbl_permissoes} WHERE {$col_perm_usr} = ?");
            $stmtPerms->execute([$usuario_origem_id]);
            $permissoes_atuais = array_map('intval', $stmtPerms->fetchAll(PDO::FETCH_COLUMN, 0));
        }
    } catch (PDOException $e) {
        $feedback = ['status' => 'error', 'message' => 'Falha ao processar mapas de rotas: ' . $e->getMessage()];
    }
}

// Função recursiva para renderizar submenus no padrão visual PRISMA
if (!function_exists('renderizarSubmenusPermissoesCopia')) {
    function renderizarSubmenusPermissoesCopia($submenus, $permissoes_atuais, $nivel = 1)
    {
        $paddingLeft = $nivel * 18;

        foreach ($submenus as $sub) {
            $id_sub      = (int) $sub['id'];
            $sub_marcado = in_array($id_sub, $permissoes_atuais, true) ? 'checked' : '';
            $icone_sub   = !empty($sub['icone']) ? $sub['icone'] : 'fa fa-angle-right';
            $titulo_sub  = $sub['titulo'] ?? '';

            echo '<div class="cop-sub-node bloco-filho-recursivo" data-id="' . $id_sub . '" style="margin-left: ' . $paddingLeft . 'px;">';
            echo '<label class="cop-check-label">';
            echo '<input type="checkbox" name="menus[]" value="' . $id_sub . '" ' . $sub_marcado . ' class="checkbox-permissao">';
            echo '<span class="cop-item-icone"><i class="' . e($icone_sub) . '"></i></span>';
            echo '<span class="cop-item-titulo">' . e($titulo_sub) . '</span>';
            echo '</label>';

            if (!empty($sub['submenus'])) {
                renderizarSubmenusPermissoesCopia($sub['submenus'], $permissoes_atuais, $nivel + 1);
            }
            echo '</div>';
        }
    }
}

// Função recursiva para renderizar os níveis internos dentro do <select> de filtro de módulo
if (!function_exists('renderizarOpcoesDropdownCopia')) {
    function renderizarOpcoesDropdownCopia($menus, $nivel = 0)
    {
        foreach ($menus as $menu) {
            $prefixo = $nivel > 0 ? str_repeat('  — ', $nivel) : '';
            echo '<option value="' . (int) $menu['id'] . '">' . e($prefixo . ($menu['titulo'] ?? '')) . '</option>';
            if (!empty($menu['submenus'])) {
                renderizarOpcoesDropdownCopia($menu['submenus'], $nivel + 1);
            }
        }
    }
}

if (ob_get_length()) {
    ob_end_clean();
}
?>

<!-- Estilos CSS embutidos no padrão PRISMA (paleta azul escuro) -->
<style>
:root {
  --prisma-navy: #33445f;
  --prisma-navy-dark: #222d32;
  --prisma-navy-deep: #0f172a;
  --prisma-slate: #3b4d6a;
  --prisma-glow: #5a7ca9;
  --prisma-blue: #5B8BC4;
  --prisma-gold: #D4A94F;
  --prisma-surface: #edf0f4;
  --prisma-border: #e2e8f0;
  --prisma-text: #1e293b;
  --prisma-muted: #64748b;
  --cor-sidebar: #222d32;
  --prisma-backdrop-light: rgba(241, 245, 249, 0.72);
}

/* Cabeçalho da página */
.cop-greeting {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.cop-breadcrumb {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12.5px;
  color: var(--prisma-muted);
}

.cop-breadcrumb a {
  color: var(--prisma-navy);
  text-decoration: none;
  font-weight: 500;
}

.cop-breadcrumb a:hover {
  text-decoration: underline;
}

.cop-breadcrumb strong {
  color: var(--prisma-text);
  font-weight: 600;
}

.cop-kpis {
  margin-bottom: 18px;
}

/* Botões padrão PRISMA */
.btn-prisma {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  height: 36px;
  padding: 0 14px;
  border-radius: 8px;
  font-size: 13px;
  font-weight: 600;
  border: 1px solid transparent;
  cursor: pointer;
  text-decoration: none;
  transition: all 0.18s ease;
  white-space: nowrap;
}

.btn-prisma-sm {
  height: 30px;
  padding: 0 11px;
  font-size: 12px;
  border-radius: 7px;
}

.btn-prisma-lg {
  height: 40px;
  padding: 0 18px;
  font-size: 13.5px;
}

.btn-prisma-primary {
  background: var(--prisma-navy);
  color: #ffffff;
  border-color: var(--prisma-navy);
}

.btn-prisma-primary:hover {
  background: var(--prisma-slate);
  border-color: var(--prisma-slate);
  box-shadow: 0 4px 12px rgba(51, 68, 95, 0.22);
}

.btn-prisma-ghost {
  background: #ffffff;
  color: var(--prisma-text);
  border-color: var(--prisma-border);
}

.btn-prisma-ghost:hover {
  background: var(--prisma-surface);
  border-color: #cbd5e1;
}

/* Cards de seleção Origem e Destino */
.cop-section-card {
  margin-bottom: 18px;
}

.cop-users-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}

@media (max-width: 860px) {
  .cop-users-grid {
    grid-template-columns: 1fr;
  }
}

.cop-user-box {
  background: var(--prisma-surface);
  border: 1px solid #dce3ec;
  border-radius: 10px;
  padding: 14px;
}

.cop-user-box-head {
  font-size: 12px;
  font-weight: 700;
  color: var(--prisma-navy);
  text-transform: uppercase;
  letter-spacing: 0.03em;
  margin-bottom: 12px;
  display: flex;
  align-items: center;
  gap: 6px;
}

.cop-field {
  margin-bottom: 12px;
}

.cop-field:last-child {
  margin-bottom: 0;
}

.cop-field label {
  display: block;
  font-size: 12px;
  font-weight: 600;
  color: var(--prisma-text);
  margin-bottom: 5px;
}

.cop-input-icon {
  position: relative;
  display: flex;
  align-items: center;
}

.cop-input-icon > i {
  position: absolute;
  left: 12px;
  color: var(--prisma-muted);
  font-size: 13px;
  pointer-events: none;
  z-index: 2;
}

.cop-input-icon input,
.cop-input-icon select {
  width: 100%;
  height: 36px;
  padding: 0 12px 0 34px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  font-size: 13px;
  color: var(--prisma-text);
  background: #ffffff;
  outline: none;
  transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.cop-input-icon input:focus,
.cop-input-icon select:focus {
  border-color: var(--prisma-glow);
  box-shadow: 0 0 0 3px rgba(90, 124, 169, 0.18);
}

.cop-toolbar-card {
  margin-bottom: 14px;
}

.cop-toolbar-controls {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}

.cop-select-filtro {
  height: 34px;
  padding: 0 12px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  font-size: 12.5px;
  color: var(--prisma-text);
  background: #ffffff;
  outline: none;
}

.cop-select-filtro:focus {
  border-color: var(--prisma-glow);
  box-shadow: 0 0 0 3px rgba(90, 124, 169, 0.18);
}

/* Blocos de Módulos e Submenus */
.cop-modulos-list {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.bloco-menu-modulo {
  background: var(--prisma-surface);
  border: 1px solid #dce3ec;
  border-radius: 10px;
  overflow: hidden;
}

.header-modulo-pai {
  background: var(--prisma-navy);
  color: #ffffff;
  padding: 10px 14px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.header-modulo-pai label {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  margin: 0;
  cursor: pointer;
  color: #ffffff;
  font-size: 13px;
  font-weight: 600;
}

.header-modulo-pai input[type="checkbox"] {
  width: 16px;
  height: 16px;
  cursor: pointer;
  accent-color: var(--prisma-gold);
  margin: 0;
}

.cop-badge-raiz {
  font-size: 10.5px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--prisma-gold);
  background: rgba(255, 255, 255, 0.12);
  padding: 2px 8px;
  border-radius: 999px;
}

.container-submenus {
  padding: 12px 14px;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.cop-sub-node {
  display: flex;
  flex-direction: column;
  gap: 6px;
  border-left: 2px solid #cbd5e1;
  padding-left: 10px;
}

.cop-check-label {
  display: flex;
  align-items: center;
  gap: 10px;
  background: #ffffff;
  border: 1px solid #dce3ec;
  border-radius: 8px;
  padding: 8px 12px;
  margin: 0;
  cursor: pointer;
  transition: background 0.15s ease, border-color 0.15s ease;
}

.cop-check-label:hover {
  background: #f8fafc;
  border-color: #cbd5e1;
}

.cop-check-label input[type="checkbox"] {
  width: 15px;
  height: 15px;
  cursor: pointer;
  accent-color: var(--prisma-navy);
  margin: 0;
  flex-shrink: 0;
}

.cop-item-icone {
  width: 24px;
  height: 24px;
  border-radius: 6px;
  background: var(--prisma-surface);
  color: var(--prisma-navy);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 12px;
  flex-shrink: 0;
}

.cop-item-titulo {
  font-size: 12.5px;
  font-weight: 600;
  color: var(--prisma-text);
}

.cop-empty-state {
  text-align: center;
  padding: 38px 20px;
  color: var(--prisma-muted);
  background: var(--prisma-surface);
  border: 1px dashed #cbd5e1;
  border-radius: 10px;
}

.cop-empty-state i {
  font-size: 32px;
  color: var(--prisma-navy);
  margin-bottom: 10px;
  display: block;
}

.cop-empty-state p {
  margin: 0 0 4px;
  font-size: 14px;
  font-weight: 600;
  color: var(--prisma-text);
}

.cop-empty-state span {
  font-size: 12.5px;
}

.cop-footer-actions {
  margin-top: 18px;
  padding-top: 14px;
  border-top: 1px solid var(--prisma-border);
  display: flex;
  justify-content: flex-end;
}

/* SweetAlert2 em azul escuro com fundo esbranquicado */
.swal2-container.swal-cop-container {
  background: var(--prisma-backdrop-light) !important;
  backdrop-filter: blur(4px);
  -webkit-backdrop-filter: blur(4px);
}

@keyframes swalCopEntrada {
  from { opacity: 0; transform: translateY(-20px) scale(0.95); }
  to   { opacity: 1; transform: translateY(0) scale(1); }
}

.swal-cop-entrada {
  animation: swalCopEntrada 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;
}

.swal-cop-popup {
  background: var(--bg-700, #132c4e) !important;
  color: var(--text-100, #f1f5f9) !important;
  border-radius: 12px !important;
  padding: 22px 24px !important;
  max-width: 480px !important;
  font-family: inherit !important;
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14)) !important;
  box-shadow: 0 30px 70px rgba(15, 23, 42, 0.35), 0 0 0 6px rgba(255, 255, 255, 0.6) !important;
}

.swal-cop-titulo {
  font-size: 17px !important;
  font-weight: 600 !important;
  color: var(--text-100, #f1f5f9) !important;
  margin-bottom: 6px !important;
}

.swal-cop-html {
  font-size: 13.5px !important;
  color: var(--text-200, #e2e8f0) !important;
  margin: 8px 0 0 !important;
}

.swal-cop-intro {
  margin: 0;
  line-height: 1.45;
  color: var(--text-200, #e2e8f0);
}

.swal-cop-acoes {
  gap: 8px !important;
  margin-top: 16px !important;
}

.swal-cop-btn {
  height: 36px;
  padding: 0 16px;
  border-radius: 8px;
  font-size: 13px;
  font-weight: 600;
  border: 1px solid var(--gold, #d4a94f);
  background: var(--gold, #d4a94f);
  color: #1e293b;
  cursor: pointer;
  transition: background 0.15s ease, border-color 0.15s ease;
}

.swal-cop-btn:hover {
  background: #c4973f;
  border-color: #c4973f;
}

.swal2-cancel.swal-cop-btn {
  background: transparent;
  color: var(--text-200, #e2e8f0);
  border-color: var(--line-strong, rgba(255, 255, 255, 0.18));
}

.swal2-cancel.swal-cop-btn:hover {
  background: rgba(255, 255, 255, 0.08);
  color: var(--text-100, #f1f5f9);
}
</style>

<!-- Cabeçalho da Página (padrão PRISMA) -->
<section class="greeting cop-greeting">
  <div>
    <h2>Copiar Permissões de Acesso</h2>
    <p>Selecione o usuário de origem (modelo) e o usuário de destino (receptor) para replicar permissões.</p>
  </div>
  <nav class="cop-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Administração</span>
    <span>/</span>
    <strong>Copiar Permissões</strong>
  </nav>
</section>

<!-- KPIs Resumo -->
<section class="kpis cop-kpis">
  <div class="card">
    <div class="kpi-label">Usuários no Sistema</div>
    <div class="kpi-value"><?= number_format(count($usuarios_sistema), 0, ',', '.') ?></div>
    <div class="kpi-sub">Disponíveis para origem e destino</div>
  </div>

  <div class="card">
    <div class="kpi-label">Permissões da Origem</div>
    <div class="kpi-value" id="contadorPermissoesOrigem"><?= number_format(count($permissoes_atuais), 0, ',', '.') ?></div>
    <div class="kpi-sub"><?= $usuario_origem_id > 0 ? 'Usuário Origem #' . $usuario_origem_id : 'Nenhuma origem selecionada' ?></div>
  </div>

  <div class="card">
    <div class="kpi-label">Menus na Estrutura</div>
    <div class="kpi-value"><?= number_format((int) $total_menus_base, 0, ',', '.') ?></div>
    <div class="kpi-sub">Módulos e submenus cadastrados</div>
  </div>
</section>

<!-- SEÇÃO DE SELEÇÃO DE ORIGEM E DESTINO -->
<section class="card cop-section-card">
  <div class="card-head">
    <div>
      <div class="card-title">Copiar Perfil de Permissões Entre Usuários</div>
      <div class="card-note">
        Escolha o usuário de <strong>Origem</strong> para carregar a árvore e o usuário de <strong>Destino</strong> para aplicar as permissões.
      </div>
    </div>
  </div>

  <div class="cop-users-grid">
    <!-- ORIGEM -->
    <div class="cop-user-box">
      <div class="cop-user-box-head">
        <i class="fa fa-user-check"></i> 1. Usuário Origem (Modelo)
      </div>

      <div class="cop-field">
        <label for="buscar_origem_input">Pesquisar Origem por Nome</label>
        <div class="cop-input-icon">
          <i class="fa fa-search"></i>
          <input type="text" id="buscar_origem_input" placeholder="Digite para filtrar a origem..." onkeyup="filtrarUsuariosOrigem()">
        </div>
      </div>

      <div class="cop-field">
        <label for="select_usuario_origem">Selecione o Usuário Origem</label>
        <div class="cop-input-icon">
          <i class="fa fa-user"></i>
          <select id="select_usuario_origem" onchange="atualizarSelecaoOrigem(this.value)">
            <option value="0">-- Escolha a Origem --</option>
            <?php foreach ($usuarios_sistema as $userItem): ?>
              <option value="<?= (int) $userItem['id'] ?>" <?= ($usuario_origem_id === (int) $userItem['id']) ? 'selected' : '' ?>>
                <?= e($userItem['nome']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>

    <!-- DESTINO -->
    <div class="cop-user-box">
      <div class="cop-user-box-head">
        <i class="fa fa-user-plus"></i> 2. Usuário Destino (Receptor)
      </div>

      <div class="cop-field">
        <label for="buscar_destino_input">Pesquisar Destino por Nome</label>
        <div class="cop-input-icon">
          <i class="fa fa-search"></i>
          <input type="text" id="buscar_destino_input" placeholder="Digite para filtrar o destino..." onkeyup="filtrarUsuariosDestino()">
        </div>
      </div>

      <div class="cop-field">
        <label for="select_usuario_destino">Selecione o Usuário Destino</label>
        <div class="cop-input-icon">
          <i class="fa fa-user-o"></i>
          <select id="select_usuario_destino" onchange="atualizarDestinoId(this.value)">
            <option value="0">-- Escolha o Destino --</option>
            <?php foreach ($usuarios_sistema as $userItem): ?>
              <option value="<?= (int) $userItem['id'] ?>" <?= ($usuario_destino_id === (int) $userItem['id']) ? 'selected' : '' ?>>
                <?= e($userItem['nome']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>
  </div>
</section>

<?php if ($usuario_origem_id > 0): ?>
  <form method="POST" id="formCopiarPermissoes">
    <input type="hidden" name="action_copiar" value="1">
    <input type="hidden" name="id_usuario_origem" value="<?= (int) $usuario_origem_id ?>">
    <input type="hidden" name="id_usuario_destino" id="input_hidden_destino" value="<?= (int) $usuario_destino_id ?>">

    <section class="card cop-toolbar-card">
      <div class="card-head" style="margin-bottom: 0;">
        <div>
          <div class="card-title">Permissões Carregadas da Origem (Árvore de Módulos)</div>
          <div class="card-note">
            Os itens marcados refletem o perfil da origem. Ajuste conforme necessário antes de efetivar a cópia.
          </div>
        </div>

        <div class="cop-toolbar-controls">
          <select id="filtro_modulo_raiz" class="cop-select-filtro" onchange="filtrarBlocosPorMenuRaiz(this.value)">
            <option value="todos">-- Mostrar Todos os Módulos --</option>
            <?php renderizarOpcoesDropdownCopia($menus_hierarquicos); ?>
          </select>

          <button type="button" onclick="marcarTodos(true)" class="btn-prisma btn-prisma-ghost btn-prisma-sm">
            <i class="fa fa-check-square-o"></i> Marcar Todos
          </button>
          <button type="button" onclick="marcarTodos(false)" class="btn-prisma btn-prisma-ghost btn-prisma-sm">
            <i class="fa fa-square-o"></i> Desmarcar Todos
          </button>
        </div>
      </div>
    </section>

    <section class="card">
      <div class="cop-modulos-list">
        <?php if (!empty($menus_hierarquicos)): ?>
          <?php foreach ($menus_hierarquicos as $pai): ?>
            <?php
              $id_pai       = (int) $pai['id'];
              $pai_marcado  = in_array($id_pai, $permissoes_atuais, true) ? 'checked' : '';
              $icone_pai    = !empty($pai['icone']) ? $pai['icone'] : 'fa fa-folder';
              $titulo_pai   = $pai['titulo'] ?? '';
            ?>
            <div class="bloco-menu-modulo" data-pai-id="<?= $id_pai ?>" data-id="<?= $id_pai ?>">
              <div class="header-modulo-pai">
                <label>
                  <input type="checkbox" name="menus[]" value="<?= $id_pai ?>" <?= $pai_marcado ?> class="checkbox-permissao">
                  <i class="<?= e($icone_pai) ?>"></i>
                  <span><?= e($titulo_pai) ?></span>
                </label>
                <span class="cop-badge-raiz">Módulo Raiz</span>
              </div>

              <div class="container-submenus">
                <?php if (!empty($pai['submenus'])): ?>
                  <?php renderizarSubmenusPermissoesCopia($pai['submenus'], $permissoes_atuais); ?>
                <?php else: ?>
                  <span style="font-size: 12px; color: var(--prisma-muted); font-style: italic;">
                    Nenhum submenu acoplado a este módulo.
                  </span>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="cop-empty-state">
            <i class="fa fa-sitemap"></i>
            <p>Nenhum módulo ou rota encontrado</p>
            <span>Não há menus cadastrados na estrutura do sistema.</span>
          </div>
        <?php endif; ?>
      </div>

      <div class="cop-footer-actions">
        <button type="button" onclick="confirmarEnvioCopia()" class="btn-prisma btn-prisma-primary btn-prisma-lg">
          <i class="fa fa-share-square"></i> Efetivar Cópia de Permissões
        </button>
      </div>
    </section>
  </form>
<?php else: ?>
  <section class="card">
    <div class="cop-empty-state">
      <i class="fa fa-users"></i>
      <p>Aguardando Seleção do Usuário Origem</p>
      <span>Selecione primeiro um usuário de origem modelo acima para carregar o seu perfil e habilitar a matriz de cópia.</span>
    </div>
  </section>
<?php endif; ?>

<!-- Garante SweetAlert2 caso o template ainda não o tenha carregado -->
<script>
if (typeof window.Swal === 'undefined') {
    document.write('<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"><\/script>');
}
</script>

<script>
const listaUsuariosGlobal = <?= json_encode($usuarios_sistema, JSON_UNESCAPED_UNICODE) ?>;
const usuarioOrigemSelecionadoId = <?= (int) $usuario_origem_id ?>;
const usuarioDestinoSelecionadoId = <?= (int) $usuario_destino_id ?>;

const FUNDO_ESBRANQUICADO_COP = 'rgba(241, 245, 249, 0.72)';
const TEMPO_TOAST_COP = 2200;

const ALERTA_COP_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_ESBRANQUICADO_COP,
    showClass: { popup: 'swal-cop-entrada' },
    customClass: {
        container: 'swal-cop-container',
        popup: 'swal-cop-popup',
        title: 'swal-cop-titulo',
        htmlContainer: 'swal-cop-html',
        actions: 'swal-cop-acoes',
        confirmButton: 'swal-cop-btn',
        cancelButton: 'swal-cop-btn'
    }
};

function escaparHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
}

function alertaCop(opcoes) {
    const config = Object.assign({}, ALERTA_COP_BASE, opcoes);
    if (config.mensagem !== undefined) {
        config.html = '<p class="swal-cop-intro">' + escaparHtml(String(config.mensagem)) + '</p>';
        delete config.mensagem;
    }
    return Swal.fire(config);
}

function garantirEstiloToastCop() {
    if (document.getElementById('cop-toast-estilo')) return;

    const estilo = document.createElement('style');
    estilo.id = 'cop-toast-estilo';
    estilo.textContent = [
        '.cop-toast-area {',
        '  position: fixed; top: 22px; right: 22px; z-index: 2000;',
        '  pointer-events: none;',
        '}',
        '.cop-toast {',
        '  position: relative; overflow: hidden;',
        '  width: 320px; max-width: calc(100vw - 44px);',
        '  display: flex; align-items: center; gap: 14px;',
        '  padding: 14px 16px 18px 18px;',
        '  border-radius: 14px;',
        '  background: var(--bg-700, #132c4e);',
        '  color: var(--text-100, #f1f5f9);',
        '  border: 0.5px solid var(--line-strong, rgba(255,255,255,0.12));',
        '  border-left: 4px solid var(--gold, #d4a94f);',
        '  box-shadow: 0 18px 40px rgba(15, 23, 42, 0.32), 0 0 0 1px rgba(212,169,79,0.12);',
        '  pointer-events: auto; cursor: pointer;',
        '  animation: cop-toast-entrada 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;',
        '}',
        '.cop-toast.is-saindo {',
        '  animation: cop-toast-saida 0.35s ease-in both;',
        '}',
        '.cop-toast-icone {',
        '  position: relative; flex-shrink: 0;',
        '  width: 42px; height: 42px; border-radius: 50%;',
        '  display: flex; align-items: center; justify-content: center;',
        '  background: linear-gradient(135deg, #34d399, #059669);',
        '  color: #ffffff; font-size: 20px;',
        '  box-shadow: 0 6px 16px rgba(16,185,129,0.35);',
        '  animation: cop-toast-icone 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.15s both;',
        '}',
        '.cop-toast-icone::after {',
        '  content: ""; position: absolute; inset: -6px; border-radius: 50%;',
        '  border: 2px solid rgba(16,185,129,0.45);',
        '  animation: cop-toast-pulso 1.8s ease-out 0.6s infinite;',
        '}',
        '.cop-toast-corpo { min-width: 0; display: flex; flex-direction: column; gap: 2px; }',
        '.cop-toast-titulo {',
        '  font-size: 14px; font-weight: 600; letter-spacing: 0.01em;',
        '  color: var(--gold, #d4a94f);',
        '}',
        '.cop-toast-texto { font-size: 13px; color: var(--text-200, #e2e8f0); line-height: 1.35; }',
        '.cop-toast-barra {',
        '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
        '  background: rgba(212,169,79,0.15);',
        '}',
        '.cop-toast-progresso {',
        '  height: 100%; width: 100%; transform-origin: left center;',
        '  background: linear-gradient(90deg, var(--gold, #d4a94f), #f5d98a);',
        '  animation: cop-toast-progresso linear both;',
        '}',
        '@keyframes cop-toast-entrada {',
        '  0%   { opacity: 0; transform: translateX(48px) scale(0.94); }',
        '  60%  { opacity: 1; transform: translateX(-6px) scale(1.01); }',
        '  100% { opacity: 1; transform: translateX(0) scale(1); }',
        '}',
        '@keyframes cop-toast-saida {',
        '  to { opacity: 0; transform: translateX(48px) scale(0.96); }',
        '}',
        '@keyframes cop-toast-icone {',
        '  0%   { transform: scale(0) rotate(-40deg); }',
        '  100% { transform: scale(1) rotate(0deg); }',
        '}',
        '@keyframes cop-toast-pulso {',
        '  0%   { transform: scale(0.9); opacity: 0.9; }',
        '  100% { transform: scale(1.7); opacity: 0; }',
        '}',
        '@keyframes cop-toast-progresso {',
        '  from { transform: scaleX(1); }',
        '  to   { transform: scaleX(0); }',
        '}'
    ].join('\n');

    document.head.appendChild(estilo);
}

function areaToastCop() {
    let area = document.getElementById('cop-toast-area');
    if (!area) {
        area = document.createElement('div');
        area.id = 'cop-toast-area';
        area.className = 'cop-toast-area';
        document.body.appendChild(area);
    }
    return area;
}

function mostrarToastCop(titulo, texto) {
    garantirEstiloToastCop();

    const toast = document.createElement('div');
    toast.className = 'cop-toast';
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');

    const icone = document.createElement('div');
    icone.className = 'cop-toast-icone';
    const i = document.createElement('i');
    i.className = 'fa fa-check';
    i.setAttribute('aria-hidden', 'true');
    icone.appendChild(i);

    const corpo = document.createElement('div');
    corpo.className = 'cop-toast-corpo';
    const tituloEl = document.createElement('span');
    tituloEl.className = 'cop-toast-titulo';
    tituloEl.textContent = titulo;
    const textoEl = document.createElement('span');
    textoEl.className = 'cop-toast-texto';
    textoEl.textContent = texto;
    corpo.appendChild(tituloEl);
    corpo.appendChild(textoEl);

    const barra = document.createElement('div');
    barra.className = 'cop-toast-barra';
    const progresso = document.createElement('div');
    progresso.className = 'cop-toast-progresso';
    progresso.style.animationDuration = TEMPO_TOAST_COP + 'ms';
    barra.appendChild(progresso);

    toast.appendChild(icone);
    toast.appendChild(corpo);
    toast.appendChild(barra);
    areaToastCop().appendChild(toast);

    let encerrado = false;

    function sair() {
        if (encerrado) return;
        encerrado = true;
        clearTimeout(temporizador);
        toast.classList.add('is-saindo');
        setTimeout(function () {
            if (toast.parentNode) toast.parentNode.removeChild(toast);
        }, 350);
    }

    const temporizador = setTimeout(sair, TEMPO_TOAST_COP);
    toast.addEventListener('click', sair);
}

document.addEventListener("DOMContentLoaded", function () {
    <?php if (!empty($toast_sucesso_data)): ?>
    mostrarToastCop(
        <?= json_encode($toast_sucesso_data['titulo'], JSON_UNESCAPED_UNICODE) ?>,
        <?= json_encode($toast_sucesso_data['texto'], JSON_UNESCAPED_UNICODE) ?>
    );
    <?php endif; ?>

    <?php if (!empty($feedback['status'])): ?>
    alertaCop({
        icon: <?= json_encode($feedback['status'] === 'success' ? 'success' : 'error', JSON_UNESCAPED_UNICODE) ?>,
        title: <?= json_encode($feedback['status'] === 'success' ? 'Sucesso!' : 'Atenção', JSON_UNESCAPED_UNICODE) ?>,
        mensagem: <?= json_encode($feedback['message'], JSON_UNESCAPED_UNICODE) ?>,
        confirmButtonText: 'Entendi'
    });
    <?php endif; ?>
});

function filtrarUsuariosOrigem() {
    const input = document.getElementById('buscar_origem_input');
    const filtro = (input.value || '').toLowerCase().trim();
    const select = document.getElementById('select_usuario_origem');

    select.innerHTML = '';
    const optDefault = document.createElement('option');
    optDefault.value = '0';
    optDefault.textContent = '-- Escolha a Origem --';
    select.appendChild(optDefault);

    const usuariosFiltrados = listaUsuariosGlobal.filter(user => String(user.nome || '').toLowerCase().includes(filtro));

    usuariosFiltrados.forEach(user => {
        const opt = document.createElement('option');
        opt.value = user.id;
        opt.textContent = user.nome;
        if (parseInt(user.id, 10) === usuarioOrigemSelecionadoId) {
            opt.selected = true;
        }
        select.appendChild(opt);
    });
}

function filtrarUsuariosDestino() {
    const input = document.getElementById('buscar_destino_input');
    const filtro = (input.value || '').toLowerCase().trim();
    const select = document.getElementById('select_usuario_destino');

    select.innerHTML = '';
    const optDefault = document.createElement('option');
    optDefault.value = '0';
    optDefault.textContent = '-- Escolha o Destino --';
    select.appendChild(optDefault);

    const usuariosFiltrados = listaUsuariosGlobal.filter(user => String(user.nome || '').toLowerCase().includes(filtro));

    usuariosFiltrados.forEach(user => {
        const opt = document.createElement('option');
        opt.value = user.id;
        opt.textContent = user.nome;
        if (parseInt(user.id, 10) === usuarioDestinoSelecionadoId) {
            opt.selected = true;
        }
        select.appendChild(opt);
    });
}

function atualizarSelecaoOrigem(idOrigem) {
    const destinoAtual = document.getElementById('select_usuario_destino').value;
    const urlParams = new URLSearchParams(window.location.search);
    if (!urlParams.get('pagina') && !urlParams.get('pg')) {
        urlParams.set('pagina', 'administracao/copiar_permissoes');
    }
    urlParams.set('usuario_origem_id', idOrigem);
    urlParams.set('usuario_destino_id', destinoAtual);
    window.location.href = 'blank.php?' + urlParams.toString();
}

function atualizarDestinoId(idDestino) {
    const inputHidden = document.getElementById('input_hidden_destino');
    if (inputHidden) {
        inputHidden.value = idDestino;
    }
}

function confirmarEnvioCopia() {
    const destinoId = document.getElementById('select_usuario_destino').value;
    if (!destinoId || parseInt(destinoId, 10) === 0) {
        alertaCop({
            icon: 'warning',
            title: 'Campo Obrigatório',
            mensagem: 'Por favor, selecione um usuário de destino válido antes de efetivar a cópia.',
            confirmButtonText: 'Entendi'
        });
        return;
    }
    if (parseInt(destinoId, 10) === parseInt(usuarioOrigemSelecionadoId, 10)) {
        alertaCop({
            icon: 'error',
            title: 'Operação Inválida',
            mensagem: 'O usuário de origem e de destino não podem ser os mesmos.',
            confirmButtonText: 'Entendi'
        });
        return;
    }

    alertaCop({
        title: 'Confirmar Cópia?',
        icon: 'question',
        mensagem: 'Tem certeza que deseja copiar e sobrescrever as permissões selecionadas para o usuário de destino?',
        showCancelButton: true,
        reverseButtons: true,
        focusCancel: true,
        confirmButtonText: 'Sim, copiar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            const inputHidden = document.getElementById('input_hidden_destino');
            if (inputHidden) {
                inputHidden.value = destinoId;
            }
            document.getElementById('formCopiarPermissoes').submit();
        }
    });
}

function filtrarBlocosPorMenuRaiz(idSelecionado) {
    const blocosPrincipais = document.querySelectorAll('.bloco-menu-modulo');

    if (idSelecionado === 'todos') {
        blocosPrincipais.forEach(bloco => {
            bloco.style.display = 'block';
            const headerPai = bloco.querySelector('.header-modulo-pai');
            if (headerPai) headerPai.style.display = 'flex';
            bloco.querySelectorAll('.bloco-filho-recursivo').forEach(f => f.style.display = 'flex');
        });
        return;
    }

    blocosPrincipais.forEach(bloco => {
        const idBlocoPai = bloco.getAttribute('data-id');

        if (idBlocoPai === idSelecionado) {
            bloco.style.display = 'block';
            const headerPai = bloco.querySelector('.header-modulo-pai');
            if (headerPai) headerPai.style.display = 'flex';
            bloco.querySelectorAll('.bloco-filho-recursivo').forEach(f => f.style.display = 'flex');
        } else {
            const subAlvo = bloco.querySelector(`.bloco-filho-recursivo[data-id="${idSelecionado}"]`);

            if (subAlvo) {
                bloco.style.display = 'block';
                const headerPai = bloco.querySelector('.header-modulo-pai');
                if (headerPai) headerPai.style.display = 'none';

                bloco.querySelectorAll('.bloco-filho-recursivo').forEach(filho => {
                    if (filho === subAlvo || subAlvo.contains(filho)) {
                        filho.style.display = 'flex';
                    } else {
                        filho.style.display = 'none';
                    }
                });
            } else {
                bloco.style.display = 'none';
            }
        }
    });
}

function marcarTodos(status) {
    const checkboxes = document.querySelectorAll('.checkbox-permissao');
    checkboxes.forEach(cb => {
        const blocoPai = cb.closest('.bloco-menu-modulo');
        const filhoOculto = cb.closest('.bloco-filho-recursivo') && window.getComputedStyle(cb.closest('.bloco-filho-recursivo')).display === 'none';
        if ((!blocoPai || window.getComputedStyle(blocoPai).display !== 'none') && !filhoOculto) {
            cb.checked = status;
        }
    });
}
</script>