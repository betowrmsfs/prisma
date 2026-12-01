<?php
/**
 * PRISMA - Página Permissões de Acesso
 * Vinculação hierárquica de menus aos usuários, alinhada ao padrão visual de correlacao.php / filiacao.php
 * Local: /prisma/paginas/administracao/permissoes.php
 */

// Inicia o buffer de saída para evitar qualquer saída acidental antes de renderizar
ob_start();

// Validação de segurança
if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: ../../blank.php?pagina=administracao/permissoes");
    exit();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Conexão com o banco de dados
if (file_exists(__DIR__ . '/../../includes/conexao.php')) {
    require_once __DIR__ . '/../../includes/conexao.php';
}

if (!function_exists('e')) {
    function e($valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

$sweet_alert_data = null;
$toast_sucesso_data = null;

// Processamento do formulário para salvar as permissões
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao']) && $_POST['acao'] === 'salvar_permissoes') {
    $usuario_id = intval($_POST['usuario_id'] ?? 0);
    $menus_selecionados = array_map('intval', $_POST['menus'] ?? []);

    if ($usuario_id > 0 && isset($pdo)) {
        try {
            $pdo->beginTransaction();

            // 1. Buscar permissões atuais do usuário antes da alteração
            $stmt_atuais = $pdo->prepare("SELECT menu_id FROM usuario_menu WHERE usuario_id = :usuario_id");
            $stmt_atuais->execute([':usuario_id' => $usuario_id]);
            $permissoes_atuais = array_map('intval', $stmt_atuais->fetchAll(PDO::FETCH_COLUMN));

            // 2. Calcular diferenças
            $itens_adicionados_array = array_diff($menus_selecionados, $permissoes_atuais);
            $itens_retirados_array = array_diff($permissoes_atuais, $menus_selecionados);

            $qtd_adicionados = count($itens_adicionados_array);
            $qtd_retirados = count($itens_retirados_array);

            // 3. Remover todas as permissões atuais do usuário para recriar com a nova seleção
            $stmt_delete = $pdo->prepare("DELETE FROM usuario_menu WHERE usuario_id = :usuario_id");
            $stmt_delete->execute([':usuario_id' => $usuario_id]);

            // 4. Insere as novas permissões selecionadas
            if (!empty($menus_selecionados)) {
                $stmt_insert = $pdo->prepare("INSERT INTO usuario_menu (usuario_id, menu_id) VALUES (:usuario_id, :menu_id)");
                foreach ($menus_selecionados as $menu_id) {
                    $stmt_insert->execute([
                        ':usuario_id' => $usuario_id,
                        ':menu_id'    => $menu_id
                    ]);
                }
            }

            $pdo->commit();

            // Montagem da mensagem detalhada com HTML seguro
            $linhas_detalhe = [];
            if ($qtd_adicionados > 0) {
                $linhas_detalhe[] = '<li>Itens acrescentados: <strong>' . $qtd_adicionados . '</strong></li>';
            }
            if ($qtd_retirados > 0) {
                $linhas_detalhe[] = '<li>Itens retirados: <strong>' . $qtd_retirados . '</strong></li>';
            }

            if (empty($linhas_detalhe)) {
                $html_detalhado = '<p class="swal-perm-intro">Permissões do usuário atualizadas com sucesso!</p>'
                    . '<p class="swal-perm-sub">Nenhuma alteração realizada nos itens.</p>';
                $texto_toast = 'Permissões atualizadas (sem alterações nos itens).';
            } else {
                $html_detalhado = '<p class="swal-perm-intro">Permissões do usuário atualizadas com sucesso!</p>'
                    . '<ul class="swal-perm-lista">' . implode('', $linhas_detalhe) . '</ul>';
                $resumo_partes = [];
                if ($qtd_adicionados > 0) $resumo_partes[] = "+{$qtd_adicionados} item(ns)";
                if ($qtd_retirados > 0)   $resumo_partes[] = "-{$qtd_retirados} item(ns)";
                $texto_toast = 'Permissões atualizadas (' . implode(', ', $resumo_partes) . ').';
            }

            $toast_sucesso_data = [
                'titulo' => 'Permissões salvas',
                'texto'  => $texto_toast
            ];

            $sweet_alert_data = [
                'icon'  => 'success',
                'title' => 'Sucesso!',
                'html'  => $html_detalhado
            ];
        } catch (PDOException $e) {
            $pdo->rollBack();
            $sweet_alert_data = [
                'icon'    => 'error',
                'title'   => 'Erro!',
                'mensagem' => 'Erro ao atualizar permissões: ' . $e->getMessage()
            ];
        }
    } else {
        $sweet_alert_data = [
            'icon'     => 'warning',
            'title'    => 'Atenção',
            'mensagem' => 'Por favor, selecione um usuário válido.'
        ];
    }
}

// Parâmetros de Filtro e Seleção
$filtro_usuario_texto   = trim($_GET['filtro_usuario_texto'] ?? '');
$usuario_selecionado_id = isset($_POST['usuario_id']) ? intval($_POST['usuario_id']) : (isset($_GET['usuario_id']) ? intval($_GET['usuario_id']) : 0);
$filtro_menu_texto      = trim($_GET['filtro_menu_texto'] ?? '');
$permissoes_atuais      = [];
$lista_usuarios         = [];
$menus_arvore           = [];
$total_menus_sistema    = 0;
$total_menus_exibidos   = 0;
$total_usuarios_base    = 0;

if (isset($pdo)) {
    // Total geral de usuários para KPI
    try {
        $total_usuarios_base = intval($pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn());
    } catch (Exception $e) {}

    // 1. Filtragem de Usuários por digitação (nome ou parte)
    $sql_usr = "SELECT id, nome FROM usuarios";
    $params_usr = [];
    if (!empty($filtro_usuario_texto)) {
        $sql_usr .= " WHERE nome LIKE :filtro_nome";
        $params_usr[':filtro_nome'] = '%' . $filtro_usuario_texto . '%';
    }
    $sql_usr .= " ORDER BY nome ASC";
    $stmt_usuarios = $pdo->prepare($sql_usr);
    $stmt_usuarios->execute($params_usr);
    $lista_usuarios = $stmt_usuarios->fetchAll(PDO::FETCH_ASSOC);

    // 2. Buscar permissões atuais se um usuário estiver selecionado
    if ($usuario_selecionado_id > 0) {
        $stmt_perm = $pdo->prepare("SELECT menu_id FROM usuario_menu WHERE usuario_id = :usuario_id");
        $stmt_perm->execute([':usuario_id' => $usuario_selecionado_id]);
        $permissoes_atuais = array_map('intval', $stmt_perm->fetchAll(PDO::FETCH_COLUMN));
    }

    // 3. Buscar todos os menus do sistema (usando parent_id)
    $sql_todos = "SELECT m.id, m.parent_id, m.titulo, m.link, m.icone, m.ordem, m.ativo
                  FROM menus m
                  ORDER BY m.ordem ASC, m.titulo ASC";
    $stmt_todos = $pdo->query($sql_todos);
    $todos_menus = $stmt_todos->fetchAll(PDO::FETCH_ASSOC);
    $total_menus_sistema = count($todos_menus);

    // Mapear filhos por ID do pai e indexar menus
    $mapa_filhos = [];
    $mapa_menus  = [];
    foreach ($todos_menus as $m) {
        $mapa_menus[$m['id']] = $m;
        $pid = $m['parent_id'] ? intval($m['parent_id']) : 0;
        $mapa_filhos[$pid][] = $m;
    }

    // Função recursiva para coletar descendentes
    $coletar_descendentes = function ($id_alvo, $mapa_filhos, &$coletados) use (&$coletar_descendentes) {
        if (isset($mapa_filhos[$id_alvo])) {
            foreach ($mapa_filhos[$id_alvo] as $filho) {
                $fid = intval($filho['id']);
                if (!in_array($fid, $coletados)) {
                    $coletados[] = $fid;
                    $coletar_descendentes($fid, $mapa_filhos, $coletados);
                }
            }
        }
    };

    // Função recursiva para encontrar raiz
    $encontrar_raiz = function ($id_alvo, $mapa_menus) use (&$encontrar_raiz) {
        $atual = $mapa_menus[$id_alvo] ?? null;
        if ($atual && !empty($atual['parent_id']) && isset($mapa_menus[$atual['parent_id']])) {
            return $encontrar_raiz($atual['parent_id'], $mapa_menus);
        }
        return $id_alvo;
    };

    $ids_para_exibir = [];

    if (!empty($filtro_menu_texto)) {
        // Filtragem por nome de item de menu (trazendo a árvore completa do item encontrado)
        foreach ($todos_menus as $m) {
            if (stripos($m['titulo'], $filtro_menu_texto) !== false) {
                $id_atual = intval($m['id']);

                // Raiz suprema
                $raiz_id = $encontrar_raiz($id_atual, $mapa_menus);
                if (!in_array($raiz_id, $ids_para_exibir)) {
                    $ids_para_exibir[] = $raiz_id;
                }

                // Descendentes internos completos
                $coletar_descendentes($id_atual, $mapa_filhos, $ids_para_exibir);

                // Ascendentes diretos
                $temp_id = $id_atual;
                while (!in_array($temp_id, $ids_para_exibir)) {
                    $ids_para_exibir[] = $temp_id;
                    $p_id = $mapa_menus[$temp_id]['parent_id'] ?? null;
                    if (empty($p_id)) {
                        break;
                    }
                    $temp_id = intval($p_id);
                }
            }
        }

        $menus_planos = [];
        foreach ($todos_menus as $m) {
            if (in_array(intval($m['id']), $ids_para_exibir)) {
                $menus_planos[] = $m;
            }
        }
    } else {
        // Sem filtro de menu, exibe todos
        $menus_planos = $todos_menus;
    }

    $total_menus_exibidos = count($menus_planos);

    // Organizar estrutura em Árvore Multinível
    $menus_arvore = [];
    $filhos_map   = [];
    foreach ($menus_planos as $m) {
        $id        = $m['id'];
        $parent_id = $m['parent_id'];

        if (empty($parent_id) || !in_array(intval($parent_id), array_column($menus_planos, 'id'))) {
            $menus_arvore[$id]             = $m;
            $menus_arvore[$id]['submenus'] = [];
        } else {
            $filhos_map[$parent_id][] = $m;
        }
    }

    $construir_ramificacao = function (&$no_pai, $mapa_filhos_completo, $menus_planos_ids) use (&$construir_ramificacao) {
        $pid = $no_pai['id'];
        if (isset($mapa_filhos_completo[$pid])) {
            foreach ($mapa_filhos_completo[$pid] as $filho) {
                if (in_array(intval($filho['id']), $menus_planos_ids)) {
                    $filho['submenus'] = [];
                    $construir_ramificacao($filho, $mapa_filhos_completo, $menus_planos_ids);
                    $no_pai['submenus'][] = $filho;
                }
            }
        }
    };

    $ids_planos_array = array_column($menus_planos, 'id');
    foreach ($menus_arvore as $id_raiz => &$raiz_node) {
        $construir_ramificacao($raiz_node, $mapa_filhos, $ids_planos_array);
    }
    unset($raiz_node);
}

// Função recursiva para renderizar checkboxes de submenus no padrão visual PRISMA
function renderizar_checkboxes_full_recursivo($lista, $permissoes_atuais)
{
    if (empty($lista)) {
        return;
    }
    echo '<ul>';
    foreach ($lista as $item) {
        $id       = intval($item['id']);
        $titulo   = $item['titulo'] ?? '';
        $icone    = !empty($item['icone']) ? $item['icone'] : 'fa fa-angle-right';
        $ativo    = intval($item['ativo'] ?? 1);
        $submenus = $item['submenus'] ?? [];
        $checked  = in_array($id, $permissoes_atuais, true) ? 'checked' : '';

        echo '<li>';
        echo '<div class="tree-checkbox-item-full">';
        echo '<label class="tree-checkbox-label-full">';
        echo '<input type="checkbox" name="menus[]" value="' . $id . '" class="check-menu" ' . $checked . '>';
        echo '<span class="perm-item-icone"><i class="' . e($icone) . '"></i></span>';
        echo '<span class="perm-item-titulo">' . e($titulo) . '</span>';
        if ($ativo === 0) {
            echo '<span class="status-badge status-inativo">Inativo</span>';
        }
        echo '</label>';
        echo '</div>';

        if (!empty($submenus)) {
            renderizar_checkboxes_full_recursivo($submenus, $permissoes_atuais);
        }
        echo '</li>';
    }
    echo '</ul>';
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
.perm-greeting {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.perm-breadcrumb {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12.5px;
  color: var(--prisma-muted);
}

.perm-breadcrumb a {
  color: var(--prisma-navy);
  text-decoration: none;
  font-weight: 500;
}

.perm-breadcrumb a:hover {
  text-decoration: underline;
}

.perm-breadcrumb strong {
  color: var(--prisma-text);
  font-weight: 600;
}

.perm-kpis {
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

.btn-prisma-primary:disabled {
  opacity: 0.65;
  cursor: not-allowed;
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

/* Painel superior de Seleção e Filtro */
.perm-filter-card {
  margin-bottom: 18px;
}

.perm-filter-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 18px;
}

@media (max-width: 900px) {
  .perm-filter-grid {
    grid-template-columns: 1fr;
  }
}

.perm-field-group {
  margin-bottom: 12px;
}

.perm-field-group:last-child {
  margin-bottom: 0;
}

.perm-field-group label {
  display: block;
  font-size: 12.5px;
  font-weight: 600;
  color: var(--prisma-text);
  margin-bottom: 6px;
}

.perm-input-row {
  display: flex;
  gap: 8px;
  align-items: stretch;
}

.perm-input-icon {
  position: relative;
  display: flex;
  align-items: center;
  flex: 1;
}

.perm-input-icon > i {
  position: absolute;
  left: 12px;
  color: var(--prisma-muted);
  font-size: 13px;
  pointer-events: none;
  z-index: 2;
}

.perm-input-icon input,
.perm-input-icon select {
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

.perm-input-icon input:focus,
.perm-input-icon select:focus {
  border-color: var(--prisma-glow);
  box-shadow: 0 0 0 3px rgba(90, 124, 169, 0.18);
}

.perm-help-text {
  margin: 6px 0 0;
  font-size: 12px;
  color: var(--prisma-muted);
  line-height: 1.4;
}

.perm-filter-clear {
  margin-top: 8px;
}

/* Estado vazio / aviso inicial */
.perm-empty-state {
  text-align: center;
  padding: 36px 20px;
  color: var(--prisma-muted);
  background: var(--prisma-surface);
  border: 1px solid var(--prisma-border);
  border-radius: 10px;
}

.perm-empty-state i {
  font-size: 32px;
  color: var(--prisma-navy);
  margin-bottom: 10px;
  display: block;
}

.perm-empty-state p {
  margin: 0 0 4px;
  font-size: 14px;
  font-weight: 600;
  color: var(--prisma-text);
}

.perm-empty-state span {
  font-size: 12.5px;
}

/* Árvore de Permissões no padrão PRISMA */
.permissoes-container-full {
  background: transparent;
  padding: 4px 0 2px;
}

.tree-checkbox-list-full {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.tree-checkbox-list-full ul {
  list-style: none;
  padding-left: 26px;
  margin: 8px 0 4px 12px;
  border-left: 2px solid #cbd5e1;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.tree-root-box {
  background: var(--prisma-navy);
  border: 1px solid var(--prisma-navy);
  border-radius: 10px;
  padding: 8px 12px;
  transition: box-shadow 0.15s ease;
}

.tree-root-box:hover {
  box-shadow: 0 6px 14px rgba(15, 23, 42, 0.1);
}

.tree-root-box .tree-checkbox-label-full {
  background: transparent;
  border: none;
  color: #ffffff;
  padding: 4px 6px;
}

.tree-root-box .tree-checkbox-label-full:hover {
  background: rgba(255, 255, 255, 0.08);
}

.tree-root-box .perm-item-icone {
  background: rgba(255, 255, 255, 0.15);
  color: var(--prisma-gold);
  border-color: transparent;
}

.tree-root-box .perm-item-titulo {
  color: #ffffff;
  font-size: 13.5px;
  font-weight: 600;
}

.tree-checkbox-item-full {
  display: flex;
  align-items: center;
}

.tree-checkbox-label-full {
  display: inline-flex;
  align-items: center;
  cursor: pointer;
  font-weight: 500;
  color: var(--prisma-text);
  margin: 0;
  padding: 8px 12px;
  border-radius: 8px;
  transition: background 0.15s ease, border-color 0.15s ease;
  background: var(--prisma-surface);
  border: 1px solid #dce3ec;
  width: 100%;
  gap: 10px;
}

.tree-checkbox-label-full:hover {
  background: #e4e9f0;
  border-color: #cbd5e1;
}

.tree-checkbox-label-full input[type="checkbox"] {
  width: 16px;
  height: 16px;
  cursor: pointer;
  accent-color: var(--prisma-navy);
  flex-shrink: 0;
  margin: 0;
}

.perm-item-icone {
  width: 24px;
  height: 24px;
  border-radius: 6px;
  background: #ffffff;
  color: var(--prisma-navy);
  border: 1px solid var(--prisma-border);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 12px;
  flex-shrink: 0;
}

.perm-item-titulo {
  font-weight: 600;
  color: var(--prisma-text);
  font-size: 13px;
  flex: 1;
}

.status-badge {
  font-size: 11px;
  padding: 2px 8px;
  border-radius: 999px;
  font-weight: 600;
  flex-shrink: 0;
}

.status-inativo {
  background: #fee2e2;
  color: #991b1b;
  border: 1px solid #fecaca;
}

.perm-card-actions {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
}

.perm-footer-actions {
  margin-top: 18px;
  padding-top: 14px;
  border-top: 1px solid var(--prisma-border);
  display: flex;
  justify-content: flex-end;
}

/* SweetAlert2 em azul escuro com fundo esbranquicado (padrão Correlação / Filiação) */
.swal2-container.swal-perm-container {
  background: var(--prisma-backdrop-light) !important;
  backdrop-filter: blur(4px);
  -webkit-backdrop-filter: blur(4px);
}

@keyframes swalPermEntrada {
  from { opacity: 0; transform: translateY(-20px) scale(0.95); }
  to   { opacity: 1; transform: translateY(0) scale(1); }
}

.swal-perm-entrada {
  animation: swalPermEntrada 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;
}

.swal-perm-popup {
  background: var(--bg-700, #132c4e) !important;
  color: var(--text-100, #f1f5f9) !important;
  border-radius: 12px !important;
  padding: 22px 24px !important;
  max-width: 480px !important;
  font-family: inherit !important;
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14)) !important;
  box-shadow: 0 30px 70px rgba(15, 23, 42, 0.35), 0 0 0 6px rgba(255, 255, 255, 0.6) !important;
}

.swal-perm-titulo {
  font-size: 17px !important;
  font-weight: 600 !important;
  color: var(--text-100, #f1f5f9) !important;
  margin-bottom: 6px !important;
}

.swal-perm-html {
  font-size: 13.5px !important;
  color: var(--text-200, #e2e8f0) !important;
  margin: 8px 0 0 !important;
}

.swal-perm-intro {
  margin: 0 0 8px;
  line-height: 1.45;
  color: var(--text-100, #f1f5f9);
}

.swal-perm-sub {
  margin: 0;
  font-size: 12.5px;
  color: var(--text-400, #cbd5e1);
}

.swal-perm-lista {
  list-style: none;
  margin: 8px 0 0;
  padding: 8px 12px;
  background: var(--bg-800, #0d213c);
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.12));
  border-radius: 8px;
  text-align: left;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.swal-perm-lista li strong {
  color: var(--gold, #d4a94f);
}

.swal-perm-acoes {
  gap: 8px !important;
  margin-top: 16px !important;
}

.swal-perm-btn {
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

.swal-perm-btn:hover {
  background: #c4973f;
  border-color: #c4973f;
}

@media (prefers-reduced-motion: reduce) {
  .tree-root-box,
  .tree-checkbox-label-full {
    transition: none;
  }
}
</style>

<!-- Cabeçalho da Página (padrão PRISMA) -->
<section class="greeting perm-greeting">
  <div>
    <h2>Permissões de Acesso</h2>
    <p>Vincular menus e submenus aos usuários do sistema.</p>
  </div>
  <nav class="perm-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Administração</span>
    <span>/</span>
    <strong>Permissões</strong>
  </nav>
</section>

<!-- KPIs Resumo -->
<section class="kpis perm-kpis">
  <div class="card">
    <div class="kpi-label">Menus Exibidos</div>
    <div class="kpi-value" id="contadorMenusExibidos"><?= number_format((int) $total_menus_exibidos, 0, ',', '.') ?></div>
    <div class="kpi-sub">Total de menus no sistema: <?= number_format((int) $total_menus_sistema, 0, ',', '.') ?></div>
  </div>

  <div class="card">
    <div class="kpi-label">Permissões Ativas do Usuário</div>
    <div class="kpi-value" id="contadorPermissoesAtuais"><?= number_format(count($permissoes_atuais), 0, ',', '.') ?></div>
    <div class="kpi-sub"><?= $usuario_selecionado_id > 0 ? 'Usuário selecionado (ID #' . (int) $usuario_selecionado_id . ')' : 'Nenhum usuário selecionado' ?></div>
  </div>

  <div class="card">
    <div class="kpi-label">Usuários Cadastrados</div>
    <div class="kpi-value"><?= number_format((int) $total_usuarios_base, 0, ',', '.') ?></div>
    <div class="kpi-sub">Exibindo <?= count($lista_usuarios) ?> na lista atual</div>
  </div>
</section>

<!-- Formulário de Filtro Superior -->
<form method="GET" action="blank.php" id="formFiltroTopo">
  <input type="hidden" name="pagina" value="administracao/permissoes">
  <input type="hidden" name="usuario_id" id="hidden_usuario_id" value="<?= (int) $usuario_selecionado_id ?>">
</form>

<!-- Bloco Superior: Seleção de Usuário e Filtro de Menu -->
<section class="card perm-filter-card">
  <div class="card-head">
    <div>
      <div class="card-title">Parâmetros de Seleção e Filtro</div>
      <div class="card-note">Localize o usuário e filtre opcionalmente a árvore de menus.</div>
    </div>
  </div>

  <div class="perm-filter-grid">
    <!-- Coluna 1: Filtro e Seleção de Usuário -->
    <div>
      <div class="perm-field-group">
        <label for="filtro_usuario_texto">1. Filtrar Usuário por Nome (Digite para buscar)</label>
        <div class="perm-input-row">
          <div class="perm-input-icon">
            <i class="fa fa-search"></i>
            <input type="text" id="filtro_usuario_texto" name="filtro_usuario_texto" form="formFiltroTopo"
                   value="<?= e($filtro_usuario_texto) ?>" placeholder="Digite parte do nome do usuário...">
          </div>
          <button type="submit" form="formFiltroTopo" class="btn-prisma btn-prisma-ghost">
            <i class="fa fa-refresh"></i> Filtrar Nomes
          </button>
        </div>
      </div>

      <div class="perm-field-group">
        <label for="usuario_id_select">2. Selecionar Usuário Correspondente</label>
        <div class="perm-input-icon">
          <i class="fa fa-user"></i>
          <select id="usuario_id_select" name="usuario_id_select" onchange="selecionarUsuario(this.value);" required>
            <option value="">-- Selecione o usuário na lista --</option>
            <?php foreach ($lista_usuarios as $usr): ?>
              <option value="<?= (int) $usr['id'] ?>" <?= ($usuario_selecionado_id === (int) $usr['id']) ? 'selected' : '' ?>>
                <?= e($usr['nome']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>

    <!-- Coluna 2: Filtro de Menus por Nome -->
    <div>
      <div class="perm-field-group">
        <label for="filtro_menu_texto">3. Filtrar Itens de Menu (Opcional)</label>
        <div class="perm-input-row">
          <div class="perm-input-icon">
            <i class="fa fa-sitemap"></i>
            <input type="text" id="filtro_menu_texto" name="filtro_menu_texto" form="formFiltroTopo"
                   value="<?= e($filtro_menu_texto) ?>" placeholder="Digite o nome do menu/submenu...">
          </div>
          <button type="submit" form="formFiltroTopo" class="btn-prisma btn-prisma-primary">
            <i class="fa fa-search"></i> Buscar Menus
          </button>
        </div>
        <p class="perm-help-text">
          Deixe em branco para exibir a árvore completa de menus. Se preenchido, trará os menus correspondentes com toda a ramificação interna.
        </p>
        <?php if (!empty($filtro_menu_texto) || !empty($filtro_usuario_texto)): ?>
          <div class="perm-filter-clear">
            <a href="blank.php?pagina=administracao/permissoes<?= $usuario_selecionado_id > 0 ? '&usuario_id=' . (int) $usuario_selecionado_id : '' ?>"
               class="btn-prisma btn-prisma-ghost btn-prisma-sm">
              <i class="fa fa-times"></i> Limpar Filtros
            </a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<!-- Bloco Inferior: Árvore de Menus Ocupando Toda a Extensão Horizontal -->
<form method="POST" action="blank.php?pagina=administracao/permissoes" id="formPermissoes">
  <input type="hidden" name="acao" value="salvar_permissoes">
  <input type="hidden" name="usuario_id" value="<?= (int) $usuario_selecionado_id ?>">

  <section class="card">
    <div class="card-head">
      <div>
        <div class="card-title">Árvore Completa de Permissões de Menu</div>
        <div class="card-note">
          Marcar um menu superior habilita seus submenus; marcar um submenu ativa automaticamente seus níveis superiores.
        </div>
      </div>

      <?php if ($usuario_selecionado_id > 0): ?>
        <div class="perm-card-actions">
          <button type="button" class="btn-prisma btn-prisma-ghost btn-prisma-sm" onclick="marcarTodos(true)">
            <i class="fa fa-check-square-o"></i> Marcar Todos
          </button>
          <button type="button" class="btn-prisma btn-prisma-ghost btn-prisma-sm" onclick="marcarTodos(false)">
            <i class="fa fa-square-o"></i> Desmarcar Todos
          </button>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($usuario_selecionado_id === 0): ?>
      <div class="perm-empty-state">
        <i class="fa fa-lock"></i>
        <p>Nenhum usuário selecionado</p>
        <span>Selecione um usuário no painel acima para habilitar e gerenciar suas permissões de acesso aos menus.</span>
      </div>
    <?php else: ?>
      <div class="permissoes-container-full">
        <?php if (empty($menus_arvore)): ?>
          <div class="perm-empty-state">
            <i class="fa fa-info-circle"></i>
            <p>Nenhum item de menu encontrado</p>
            <span>Nenhum item de menu corresponde ao filtro informado.</span>
          </div>
        <?php else: ?>
          <ul class="tree-checkbox-list-full">
            <?php foreach ($menus_arvore as $raiz):
                $id_raiz     = intval($raiz['id']);
                $titulo_raiz = $raiz['titulo'] ?? '';
                $icone_raiz  = !empty($raiz['icone']) ? $raiz['icone'] : 'fa fa-folder';
                $ativo_raiz  = intval($raiz['ativo'] ?? 1);
                $submenus    = $raiz['submenus'] ?? [];
                $checked     = in_array($id_raiz, $permissoes_atuais, true) ? 'checked' : '';
            ?>
              <li>
                <div class="tree-root-box">
                  <div class="tree-checkbox-item-full">
                    <label class="tree-checkbox-label-full">
                      <input type="checkbox" name="menus[]" value="<?= $id_raiz ?>" class="check-menu check-raiz" <?= $checked ?>>
                      <span class="perm-item-icone"><i class="<?= e($icone_raiz) ?>"></i></span>
                      <span class="perm-item-titulo"><?= e($titulo_raiz) ?></span>
                      <?php if ($ativo_raiz === 0): ?>
                        <span class="status-badge status-inativo">Inativo</span>
                      <?php endif; ?>
                    </label>
                  </div>
                </div>
                <?php if (!empty($submenus)): ?>
                  <?php renderizar_checkboxes_full_recursivo($submenus, $permissoes_atuais); ?>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>

      <div class="perm-footer-actions">
        <button type="submit" class="btn-prisma btn-prisma-primary btn-prisma-lg" id="btnGravarPermissoes">
          <i class="fa fa-save"></i> Gravar Permissões
        </button>
      </div>
    <?php endif; ?>
  </section>
</form>

<!-- Garante SweetAlert2 caso o template ainda não o tenha carregado -->
<script>
if (typeof window.Swal === 'undefined') {
    document.write('<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"><\/script>');
}
</script>

<!-- Scripts da página no padrão PRISMA (SweetAlert2 + Toast de Sucesso + Cascata de Checkboxes) -->
<script>
const FUNDO_ESBRANQUICADO_PERM = 'rgba(241, 245, 249, 0.72)';
const TEMPO_TOAST_PERM = 2200;

const ALERTA_PERM_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_ESBRANQUICADO_PERM,
    showClass: { popup: 'swal-perm-entrada' },
    customClass: {
        container: 'swal-perm-container',
        popup: 'swal-perm-popup',
        title: 'swal-perm-titulo',
        htmlContainer: 'swal-perm-html',
        actions: 'swal-perm-acoes',
        confirmButton: 'swal-perm-btn',
        cancelButton: 'swal-perm-btn'
    }
};

function garantirEstiloToastPerm() {
    if (document.getElementById('perm-toast-estilo')) return;

    const estilo = document.createElement('style');
    estilo.id = 'perm-toast-estilo';
    estilo.textContent = [
        '.perm-toast-area {',
        '  position: fixed; top: 22px; right: 22px; z-index: 2000;',
        '  pointer-events: none;',
        '}',
        '.perm-toast {',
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
        '  animation: perm-toast-entrada 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;',
        '}',
        '.perm-toast.is-saindo {',
        '  animation: perm-toast-saida 0.35s ease-in both;',
        '}',
        '.perm-toast-icone {',
        '  position: relative; flex-shrink: 0;',
        '  width: 42px; height: 42px; border-radius: 50%;',
        '  display: flex; align-items: center; justify-content: center;',
        '  background: linear-gradient(135deg, #34d399, #059669);',
        '  color: #ffffff; font-size: 20px;',
        '  box-shadow: 0 6px 16px rgba(16,185,129,0.35);',
        '  animation: perm-toast-icone 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.15s both;',
        '}',
        '.perm-toast-icone::after {',
        '  content: ""; position: absolute; inset: -6px; border-radius: 50%;',
        '  border: 2px solid rgba(16,185,129,0.45);',
        '  animation: perm-toast-pulso 1.8s ease-out 0.6s infinite;',
        '}',
        '.perm-toast-corpo { min-width: 0; display: flex; flex-direction: column; gap: 2px; }',
        '.perm-toast-titulo {',
        '  font-size: 14px; font-weight: 600; letter-spacing: 0.01em;',
        '  color: var(--gold, #d4a94f);',
        '}',
        '.perm-toast-texto { font-size: 13px; color: var(--text-200, #e2e8f0); line-height: 1.35; }',
        '.perm-toast-barra {',
        '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
        '  background: rgba(212,169,79,0.15);',
        '}',
        '.perm-toast-progresso {',
        '  height: 100%; width: 100%; transform-origin: left center;',
        '  background: linear-gradient(90deg, var(--gold, #d4a94f), #f5d98a);',
        '  animation: perm-toast-progresso linear both;',
        '}',
        '@keyframes perm-toast-entrada {',
        '  0%   { opacity: 0; transform: translateX(48px) scale(0.94); }',
        '  60%  { opacity: 1; transform: translateX(-6px) scale(1.01); }',
        '  100% { opacity: 1; transform: translateX(0) scale(1); }',
        '}',
        '@keyframes perm-toast-saida {',
        '  to { opacity: 0; transform: translateX(48px) scale(0.96); }',
        '}',
        '@keyframes perm-toast-icone {',
        '  0%   { transform: scale(0) rotate(-40deg); }',
        '  100% { transform: scale(1) rotate(0deg); }',
        '}',
        '@keyframes perm-toast-pulso {',
        '  0%   { transform: scale(0.9); opacity: 0.9; }',
        '  100% { transform: scale(1.7); opacity: 0; }',
        '}',
        '@keyframes perm-toast-progresso {',
        '  from { transform: scaleX(1); }',
        '  to   { transform: scaleX(0); }',
        '}',
        '@media (prefers-reduced-motion: reduce) {',
        '  .perm-toast, .perm-toast.is-saindo, .perm-toast-icone, .perm-toast-icone::after,',
        '  .perm-toast-progresso { animation: none !important; }',
        '}'
    ].join('\n');

    document.head.appendChild(estilo);
}

function areaToastPerm() {
    let area = document.getElementById('perm-toast-area');
    if (!area) {
        area = document.createElement('div');
        area.id = 'perm-toast-area';
        area.className = 'perm-toast-area';
        document.body.appendChild(area);
    }
    return area;
}

function mostrarToastPerm(titulo, texto) {
    garantirEstiloToastPerm();

    const toast = document.createElement('div');
    toast.className = 'perm-toast';
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');

    const icone = document.createElement('div');
    icone.className = 'perm-toast-icone';
    const i = document.createElement('i');
    i.className = 'fa fa-check';
    i.setAttribute('aria-hidden', 'true');
    icone.appendChild(i);

    const corpo = document.createElement('div');
    corpo.className = 'perm-toast-corpo';
    const tituloEl = document.createElement('span');
    tituloEl.className = 'perm-toast-titulo';
    tituloEl.textContent = titulo;
    const textoEl = document.createElement('span');
    textoEl.className = 'perm-toast-texto';
    textoEl.textContent = texto;
    corpo.appendChild(tituloEl);
    corpo.appendChild(textoEl);

    const barra = document.createElement('div');
    barra.className = 'perm-toast-barra';
    const progresso = document.createElement('div');
    progresso.className = 'perm-toast-progresso';
    progresso.style.animationDuration = TEMPO_TOAST_PERM + 'ms';
    barra.appendChild(progresso);

    toast.appendChild(icone);
    toast.appendChild(corpo);
    toast.appendChild(barra);
    areaToastPerm().appendChild(toast);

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

    const temporizador = setTimeout(sair, TEMPO_TOAST_PERM);
    toast.addEventListener('click', sair);
}

function selecionarUsuario(usuario_id) {
    if (usuario_id !== '') {
        const urlParams = new URLSearchParams(window.location.search);
        urlParams.set('pagina', 'administracao/permissoes');
        urlParams.set('usuario_id', usuario_id);
        window.location.href = 'blank.php?' + urlParams.toString();
    }
}

function atualizarContadorMarcados() {
    const elContador = document.getElementById('contadorPermissoesAtuais');
    if (!elContador) return;
    const marcadas = document.querySelectorAll('.check-menu:checked').length;
    elContador.textContent = marcadas.toLocaleString('pt-BR');
}

function marcarTodos(estado) {
    const checkboxes = document.querySelectorAll('.check-menu');
    checkboxes.forEach(function (chk) {
        chk.checked = estado;
    });
    atualizarContadorMarcados();
}

document.addEventListener('DOMContentLoaded', function () {
    <?php if (!empty($toast_sucesso_data)): ?>
    mostrarToastPerm(
        <?= json_encode($toast_sucesso_data['titulo'], JSON_UNESCAPED_UNICODE) ?>,
        <?= json_encode($toast_sucesso_data['texto'], JSON_UNESCAPED_UNICODE) ?>
    );
    <?php endif; ?>

    <?php if (!empty($sweet_alert_data)): ?>
    Swal.fire(Object.assign({}, ALERTA_PERM_BASE, {
        icon: <?= json_encode($sweet_alert_data['icon'], JSON_UNESCAPED_UNICODE) ?>,
        title: <?= json_encode($sweet_alert_data['title'], JSON_UNESCAPED_UNICODE) ?>,
        <?php if (!empty($sweet_alert_data['html'])): ?>
        html: <?= json_encode($sweet_alert_data['html'], JSON_UNESCAPED_UNICODE) ?>,
        <?php else: ?>
        text: <?= json_encode($sweet_alert_data['mensagem'] ?? '', JSON_UNESCAPED_UNICODE) ?>,
        <?php endif; ?>
        confirmButtonText: 'Entendi'
    }));
    <?php endif; ?>

    const checkboxes = document.querySelectorAll('.check-menu');
    checkboxes.forEach(function (chk) {
        chk.addEventListener('change', function () {
            const isChecked = this.checked;
            const container = this.closest('li') || this.closest('.tree-root-box');

            if (container) {
                const childCheckboxes = container.querySelectorAll('ul .check-menu');
                childCheckboxes.forEach(function (childChk) {
                    childChk.checked = isChecked;
                });
            }

            if (isChecked) {
                let parentLi = this.closest('li');
                if (parentLi) {
                    let parentUl = parentLi.parentElement;
                    while (parentUl && !parentUl.classList.contains('tree-checkbox-list-full')) {
                        const pLi = parentUl.closest('li');
                        if (pLi) {
                            const parentChk = pLi.querySelector('.tree-checkbox-item-full .check-menu');
                            if (parentChk) {
                                parentChk.checked = true;
                            }
                        }
                        parentUl = pLi ? pLi.parentElement : null;
                    }
                }
            }

            atualizarContadorMarcados();
        });
    });
});
</script>