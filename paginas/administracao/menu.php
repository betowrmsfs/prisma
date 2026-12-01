<?php
/**
 * PRISMA - Página Gerenciamento de Menus
 * Estrutura hierárquica multinível alinhada ao padrão visual de correlacao.php / filiacao.php
 * Local: /prisma/paginas/administracao/menu.php
 */

// Inicia o buffer de saída para evitar que qualquer saída acidental corrompa o JSON das requisições AJAX
ob_start();

// Validação de segurança
if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: ../../blank.php?pagina=administracao/menu");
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

// Processamento de exclusão via AJAX
if (isset($_GET['acao']) && $_GET['acao'] === 'excluir' && isset($_GET['id'])) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }

    $id_excluir = intval($_GET['id']);
    $flags_json = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    if (isset($pdo)) {
        try {
            $stmt_chk = $pdo->prepare("SELECT COUNT(*) FROM menus WHERE parent_id = :id");
            $stmt_chk->execute([':id' => $id_excluir]);
            $qtd_filhos = intval($stmt_chk->fetchColumn());

            if ($qtd_filhos > 0) {
                echo json_encode([
                    'sucesso'  => false,
                    'mensagem' => 'Não é possível excluir este menu pois existem submenus vinculados a ele.'
                ], $flags_json);
                exit();
            }

            $stmt = $pdo->prepare("DELETE FROM menus WHERE id = :id");
            $stmt->execute([':id' => $id_excluir]);

            echo json_encode(['sucesso' => true, 'mensagem' => 'Menu excluído com sucesso!'], $flags_json);
        } catch (Throwable $e) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'Erro ao excluir: ' . $e->getMessage()], $flags_json);
        }
    } else {
        echo json_encode(['sucesso' => false, 'mensagem' => 'Erro de conexão com o banco de dados.'], $flags_json);
    }
    exit();
}

// Processamento de Inserção ou Alteração via POST (AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao'])) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }

    $flags_json = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
    $responder = function (bool $sucesso, string $mensagem) use ($flags_json) {
        echo json_encode(['sucesso' => $sucesso, 'mensagem' => $mensagem], $flags_json);
        exit();
    };

    if (!isset($pdo)) {
        $responder(false, 'Erro de conexão com o banco de dados.');
    }

    $acao      = trim($_POST['acao'] ?? '');
    $id        = intval($_POST['id'] ?? 0);
    $parent_id = !empty($_POST['parent_id']) ? intval($_POST['parent_id']) : null;
    $titulo    = trim($_POST['titulo'] ?? '');
    $link      = trim($_POST['link'] ?? '');
    $icone     = trim($_POST['icone'] ?? 'fa fa-angle-right');
    $ordem     = intval($_POST['ordem'] ?? 0);
    $ativo     = intval($_POST['ativo'] ?? 1);

    if ($titulo === '') {
        $responder(false, 'Informe o título do menu.');
    }

    if ($icone === '') {
        $icone = 'fa fa-angle-right';
    }

    try {
        if ($acao === 'inserir') {
            $sql = "INSERT INTO menus (parent_id, titulo, link, icone, ordem, ativo) VALUES (:parent_id, :titulo, :link, :icone, :ordem, :ativo)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':parent_id' => $parent_id,
                ':titulo'    => $titulo,
                ':link'      => $link,
                ':icone'     => $icone,
                ':ordem'     => $ordem,
                ':ativo'     => $ativo
            ]);

            $responder(true, 'Novo menu cadastrado com sucesso!');

        } elseif ($acao === 'alterar') {
            if ($id <= 0) {
                $responder(false, 'ID de menu inválido para alteração.');
            }

            if ($parent_id !== null && $parent_id === $id) {
                $responder(false, 'Um menu não pode ser parente de si mesmo.');
            }

            $sql = "UPDATE menus SET parent_id = :parent_id, titulo = :titulo, link = :link, icone = :icone, ordem = :ordem, ativo = :ativo WHERE id = :id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':parent_id' => $parent_id,
                ':titulo'    => $titulo,
                ':link'      => $link,
                ':icone'     => $icone,
                ':ordem'     => $ordem,
                ':ativo'     => $ativo,
                ':id'        => $id
            ]);

            $responder(true, 'Menu alterado com sucesso!');

        } else {
            $responder(false, 'Ação desconhecida.');
        }
    } catch (Throwable $e) {
        $responder(false, 'Erro ao salvar no banco de dados: ' . $e->getMessage());
    }
}

// Parâmetros de Filtro
$filtro_titulo = trim($_GET['filtro_titulo'] ?? '');
$filtro_ativo  = isset($_GET['filtro_ativo']) && $_GET['filtro_ativo'] !== '' ? intval($_GET['filtro_ativo']) : '';

$total_registros      = 0;
$total_menus_geral    = 0;
$total_menus_ativos   = 0;
$total_menus_inativos = 0;
$menus_arvore         = [];
$menus_pais           = [];

if (isset($pdo)) {
    // Busca todos os registros da tabela para garantir a recursividade completa em memória
    $sql_todos = "SELECT m.id, m.parent_id, m.titulo, m.link, m.icone, m.ordem, m.ativo, 
                         p.titulo AS titulo_parente 
                  FROM menus m 
                  LEFT JOIN menus p ON m.parent_id = p.id 
                  ORDER BY m.ordem ASC, m.titulo ASC";
    $stmt_todos = $pdo->query($sql_todos);
    $todos_menus = $stmt_todos->fetchAll(PDO::FETCH_ASSOC);

    $total_menus_geral = count($todos_menus);
    foreach ($todos_menus as $item_kpi) {
        if (intval($item_kpi['ativo']) === 1) {
            $total_menus_ativos++;
        } else {
            $total_menus_inativos++;
        }
    }

    // Mapear filhos por ID do pai para facilitar a navegação em árvore
    $mapa_filhos = [];
    $mapa_menus  = [];
    foreach ($todos_menus as $m) {
        $mid = intval($m['id']);
        $mapa_menus[$mid] = $m;
        $pid = !empty($m['parent_id']) ? intval($m['parent_id']) : 0;
        $mapa_filhos[$pid][] = $m;
    }

    // Função recursiva para coletar todos os IDs descendentes a partir de um ID de menu (com proteção de ciclo)
    $coletar_descendentes = function ($id_alvo, $mapa_filhos, &$coletados) use (&$coletar_descendentes) {
        $id_alvo = intval($id_alvo);
        if (isset($mapa_filhos[$id_alvo])) {
            foreach ($mapa_filhos[$id_alvo] as $filho) {
                $fid = intval($filho['id']);
                if (!in_array($fid, $coletados, true)) {
                    $coletados[] = $fid;
                    $coletar_descendentes($fid, $mapa_filhos, $coletados);
                }
            }
        }
    };

    // Função recursiva para subir até encontrar a raiz (topo absoluto) de um menu (com proteção de ciclo)
    $encontrar_raiz = function ($id_alvo, $mapa_menus, array $visitados = []) use (&$encontrar_raiz) {
        $id_alvo = intval($id_alvo);
        if (in_array($id_alvo, $visitados, true)) {
            return $id_alvo;
        }
        $visitados[] = $id_alvo;

        $atual = $mapa_menus[$id_alvo] ?? null;
        if ($atual && !empty($atual['parent_id'])) {
            $pid = intval($atual['parent_id']);
            if ($pid !== $id_alvo && isset($mapa_menus[$pid]) && !in_array($pid, $visitados, true)) {
                return $encontrar_raiz($pid, $mapa_menus, $visitados);
            }
        }
        return $id_alvo;
    };

    $ids_para_exibir = [];

    if (!empty($filtro_titulo) || $filtro_ativo !== '') {
        // Filtrar quais menus atendem diretamente aos critérios
        foreach ($todos_menus as $m) {
            $atende_titulo = true;
            $atende_ativo  = true;

            if (!empty($filtro_titulo)) {
                if (stripos($m['titulo'], $filtro_titulo) === false) {
                    $atende_titulo = false;
                }
            }

            if ($filtro_ativo !== '') {
                if (intval($m['ativo']) !== $filtro_ativo) {
                    $atende_ativo = false;
                }
            }

            if ($atende_titulo && $atende_ativo) {
                $id_atual = intval($m['id']);

                // 1. Encontrar a raiz suprema deste menu encontrado para garantir a exibição da árvore de cima para baixo
                $raiz_id = $encontrar_raiz($id_atual, $mapa_menus);
                if (!in_array($raiz_id, $ids_para_exibir, true)) {
                    $ids_para_exibir[] = $raiz_id;
                }

                // 2. Coletar absolutamente TODOS os submenus internos descendentes (multinível)
                $coletar_descendentes($id_atual, $mapa_filhos, $ids_para_exibir);

                // 3. Garantir que o próprio item encontrado e seus ascendentes diretos até a raiz entrem na lista
                $temp_id = $id_atual;
                $ciclo_asc = [];
                while (!in_array($temp_id, $ids_para_exibir, true) && !in_array($temp_id, $ciclo_asc, true)) {
                    $ciclo_asc[] = $temp_id;
                    $ids_para_exibir[] = $temp_id;
                    $p_id = $mapa_menus[$temp_id]['parent_id'] ?? null;
                    if (empty($p_id) || intval($p_id) === $temp_id) {
                        break;
                    }
                    $temp_id = intval($p_id);
                }
            }
        }

        // Montar a listagem restrita aos IDs selecionados pela regra de abrangência total
        $menus_planos = [];
        foreach ($todos_menus as $m) {
            if (in_array(intval($m['id']), $ids_para_exibir, true)) {
                $menus_planos[] = $m;
            }
        }
    } else {
        // Sem filtros, exibe todos os menus do sistema
        $menus_planos = $todos_menus;
    }

    $total_registros = count($menus_planos);

    // Organizar a estrutura final em Árvore Multinível para exibição visual
    $menus_arvore = [];
    $ids_planos_int = array_map('intval', array_column($menus_planos, 'id'));

    foreach ($menus_planos as $m) {
        $id        = intval($m['id']);
        $parent_id = !empty($m['parent_id']) ? intval($m['parent_id']) : null;

        // É raiz se não tem parent_id, se o parent_id não está nos planos, ou se aponta para si mesmo (auto-referência)
        if ($parent_id === null || $parent_id === $id || !in_array($parent_id, $ids_planos_int, true)) {
            $menus_arvore[$id]             = $m;
            $menus_arvore[$id]['submenus'] = [];
        }
    }

    // Função recursiva para popular submenus em profundidade ilimitada (com proteção contra ciclos)
    $construir_ramificacao = function (&$no_pai, $mapa_filhos_completo, $menus_planos_ids, array $caminho_ancestrais = []) use (&$construir_ramificacao) {
        $pid = intval($no_pai['id']);
        $caminho_ancestrais[] = $pid;

        if (isset($mapa_filhos_completo[$pid])) {
            foreach ($mapa_filhos_completo[$pid] as $filho) {
                $fid = intval($filho['id']);
                // Evita ciclo se o filho já estiver na cadeia de ancestrais deste ramo
                if (in_array($fid, $menus_planos_ids, true) && !in_array($fid, $caminho_ancestrais, true)) {
                    $filho['submenus'] = [];
                    $construir_ramificacao($filho, $mapa_filhos_completo, $menus_planos_ids, $caminho_ancestrais);
                    $no_pai['submenus'][] = $filho;
                }
            }
        }
    };

    foreach ($menus_arvore as $id_raiz => &$raiz_node) {
        $construir_ramificacao($raiz_node, $mapa_filhos, $ids_planos_int, []);
    }
    unset($raiz_node);

    // Busca todos os menus para preencher o select do modal de cadastro
    $stmt_pais_modal = $pdo->query("SELECT id, titulo FROM menus ORDER BY titulo ASC");
    $menus_pais = $stmt_pais_modal->fetchAll(PDO::FETCH_ASSOC);
}

// Função auxiliar recursiva em HTML para renderizar submenus aninhados independentemente da profundidade
function renderizar_filhos_recursivo($lista_submenus, array $visitados = [])
{
    if (empty($lista_submenus)) {
        return;
    }
    echo '<ul class="tree-submenus-list">';
    foreach ($lista_submenus as $filho) {
        $id_filho      = intval($filho['id']);
        if (in_array($id_filho, $visitados, true)) {
            continue;
        }
        $novo_visitados = $visitados;
        $novo_visitados[] = $id_filho;

        $parente_filho = $filho['parent_id'];
        $titulo_filho  = $filho['titulo'] ?? '';
        $link_filho    = $filho['link'] ?? '';
        $icone_filho   = $filho['icone'] ?? 'fa fa-angle-right';
        $ordem_filho   = intval($filho['ordem']);
        $ativo_filho   = intval($filho['ativo']);
        $netos         = $filho['submenus'] ?? [];

        echo '<li>';
        echo '<div class="tree-node-filho">';
        echo '<div class="tree-node-info">';
        echo '<span class="tree-node-icon-box filho"><i class="' . e($icone_filho) . '"></i></span>';
        echo '<span class="tree-node-titulo">' . e($titulo_filho) . '</span>';
        echo '<span class="tree-node-meta">[Link: ' . e($link_filho ?: '#') . ']</span>';
        echo '<span class="tree-node-meta">(Ordem: ' . $ordem_filho . ')</span>';
        if ($ativo_filho === 1) {
            echo '<span class="badge-status-menu ativo">Ativo</span>';
        } else {
            echo '<span class="badge-status-menu inativo">Inativo</span>';
        }
        echo '</div>';
        echo '<div class="tree-node-acoes">';
        echo '<button type="button" class="btn-icon-acao editar" title="Alterar Submenu" aria-label="Alterar Submenu" onclick="abrirModalEditar('
            . $id_filho . ', '
            . (!empty($parente_filho) ? intval($parente_filho) : 'null') . ', '
            . e(json_encode($titulo_filho)) . ', '
            . e(json_encode($link_filho)) . ', '
            . e(json_encode($icone_filho)) . ', '
            . $ordem_filho . ', '
            . $ativo_filho
            . ');"><i class="fa fa-pencil"></i></button>';
        echo '<button type="button" class="btn-icon-acao excluir" title="Excluir Submenu" aria-label="Excluir Submenu" onclick="confirmarExclusao('
            . $id_filho . ', '
            . e(json_encode($titulo_filho))
            . ');"><i class="fa fa-trash-o"></i></button>';
        echo '</div>';
        echo '</div>';

        // Chamada recursiva caso existam mais níveis abaixo deste submenu
        if (!empty($netos)) {
            renderizar_filhos_recursivo($netos, $novo_visitados);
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
.menu-greeting {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.menu-breadcrumb {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12.5px;
  color: var(--prisma-muted);
}

.menu-breadcrumb a {
  color: var(--prisma-navy);
  text-decoration: none;
  font-weight: 500;
}

.menu-breadcrumb a:hover {
  text-decoration: underline;
}

.menu-breadcrumb strong {
  color: var(--prisma-text);
  font-weight: 600;
}

.menu-kpis {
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

/* Filtro de pesquisa */
.menu-filter-card {
  margin-bottom: 18px;
}

.menu-filter-form {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 12px;
}

.menu-filter-field {
  flex: 1;
  min-width: 240px;
}

.menu-filter-field.status-field {
  flex: 0 1 210px;
  min-width: 180px;
}

.menu-filter-field label {
  display: block;
  font-size: 12.5px;
  font-weight: 600;
  color: #374151;
  margin-bottom: 6px;
}

.menu-input-icon {
  position: relative;
  display: flex;
  align-items: center;
}

.menu-input-icon > i {
  position: absolute;
  left: 12px;
  color: var(--prisma-muted);
  font-size: 13px;
  pointer-events: none;
  z-index: 2;
}

.menu-input-icon input,
.menu-input-icon select {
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

.menu-input-icon input:focus,
.menu-input-icon select:focus {
  border-color: var(--prisma-glow);
  box-shadow: 0 0 0 3px rgba(90, 124, 169, 0.18);
}

.menu-filter-actions {
  display: flex;
  gap: 8px;
}

/* Estado vazio */
.menu-empty-state {
  text-align: center;
  padding: 40px 20px;
  color: var(--prisma-muted);
}

.menu-empty-state i {
  font-size: 34px;
  color: var(--prisma-navy);
  margin-bottom: 10px;
  display: block;
}

.menu-empty-state p {
  margin: 0 0 4px;
  font-size: 14px;
  font-weight: 600;
  color: var(--prisma-text);
}

.menu-empty-state span {
  font-size: 12.5px;
}

/* Estrutura da Árvore de Menus */
.tree-container {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 6px;
}

.tree-node-pai {
  background: var(--prisma-navy);
  color: #ffffff;
  border: 1px solid var(--prisma-navy);
  border-radius: 10px;
  padding: 11px 14px;
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.tree-node-pai:hover {
  transform: translateY(-1px);
  box-shadow: 0 6px 14px rgba(15, 23, 42, 0.12);
}

.tree-node-pai .tree-node-titulo {
  color: #ffffff;
  font-size: 13.5px;
  font-weight: 600;
}

.tree-node-pai .tree-node-meta {
  color: rgba(255, 255, 255, 0.78);
  font-size: 11.5px;
  font-weight: 500;
}

.tree-node-icon-box {
  width: 28px;
  height: 28px;
  border-radius: 7px;
  background: rgba(255, 255, 255, 0.14);
  color: var(--prisma-gold);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 14px;
  flex-shrink: 0;
}

.tree-node-icon-box.filho {
  width: 24px;
  height: 24px;
  border-radius: 6px;
  background: var(--prisma-surface);
  color: var(--prisma-navy);
  border: 1px solid var(--prisma-border);
  font-size: 12px;
}

.tree-submenus-list {
  list-style: none;
  padding-left: 26px;
  margin: -2px 0 8px 14px;
  border-left: 2px solid #cbd5e1;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.tree-node-filho {
  background: var(--prisma-surface);
  border: 1px solid #dce3ec;
  border-radius: 8px;
  padding: 9px 12px;
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  font-size: 13px;
  transition: background-color 0.15s ease, border-color 0.15s ease;
}

.tree-node-filho:hover {
  background: #e5eaf1;
  border-color: #cbd5e1;
}

.tree-node-info {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  min-width: 0;
}

.tree-node-titulo {
  font-weight: 600;
  color: var(--prisma-text);
}

.tree-node-meta {
  font-size: 11.5px;
  color: var(--prisma-muted);
}

.badge-status-menu {
  font-size: 11px;
  font-weight: 600;
  padding: 2px 8px;
  border-radius: 999px;
}

.badge-status-menu.ativo {
  background: #dcfce7;
  color: #166534;
  border: 1px solid #bbf7d0;
}

.badge-status-menu.inativo {
  background: #fee2e2;
  color: #991b1b;
  border: 1px solid #fecaca;
}

.tree-node-acoes {
  display: flex;
  align-items: center;
  gap: 5px;
  flex-shrink: 0;
}

.btn-icon-acao {
  width: 28px;
  height: 28px;
  border-radius: 6px;
  border: 1px solid var(--prisma-border);
  background: #ffffff;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  font-size: 12px;
  transition: all 0.15s ease;
}

.btn-icon-acao.editar {
  color: var(--prisma-navy);
}

.btn-icon-acao.editar:hover {
  background: #e2e8f0;
  border-color: #cbd5e1;
  color: var(--prisma-text);
}

.btn-icon-acao.excluir {
  color: #dc2626;
}

.btn-icon-acao.excluir:hover {
  background: #fee2e2;
  border-color: #fca5a5;
}

/* Modal Padrão PRISMA em azul escuro com fundo esbranquicado */
.modal-overlay {
  position: fixed;
  inset: 0;
  background: var(--prisma-backdrop-light);
  backdrop-filter: blur(4px);
  -webkit-backdrop-filter: blur(4px);
  z-index: 1050;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16px;
  animation: modalFundoEsbranquicado 0.15s ease-out;
}

.modal-box {
  background: var(--bg-700, #132c4e);
  color: var(--text-100, #f1f5f9);
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14));
  border-radius: 12px;
  width: 100%;
  max-width: 540px;
  box-shadow: 0 30px 70px rgba(15, 23, 42, 0.35), 0 0 0 6px rgba(255, 255, 255, 0.6);
  overflow: hidden;
  animation: modalEntrada 0.18s ease-out;
}

@keyframes modalFundoEsbranquicado {
  from { opacity: 0; }
  to { opacity: 1; }
}

@keyframes modalEntrada {
  from { opacity: 0; transform: translateY(8px) scale(0.98); }
  to { opacity: 1; transform: translateY(0) scale(1); }
}

.modal-header-custom {
  background: var(--bg-600, #1a3861);
  color: var(--text-100, #f1f5f9);
  padding: 14px 18px;
  border-bottom: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14));
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.modal-header-custom h4 {
  margin: 0;
  font-size: 15px;
  font-weight: 500;
  color: var(--text-100, #f1f5f9);
  display: flex;
  align-items: center;
  gap: 8px;
}

.modal-header-custom h4 i {
  color: var(--gold, #d4a94f);
  font-size: 17px;
}

.modal-close-btn {
  width: 30px;
  height: 30px;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 8px;
  background: transparent;
  border: 0.5px solid transparent;
  color: var(--text-400, #cbd5e1);
  font-size: 22px;
  line-height: 1;
  cursor: pointer;
  padding: 0;
  transition: color 0.15s ease, border-color 0.15s ease, background 0.15s ease;
}

.modal-close-btn:hover {
  color: var(--text-100, #f1f5f9);
  border-color: var(--line-strong, rgba(255, 255, 255, 0.14));
  background: rgba(255, 255, 255, 0.06);
}

.modal-body-custom {
  padding: 18px;
  max-height: 75vh;
  overflow-y: auto;
}

.menu-form-group {
  margin-bottom: 14px;
}

.menu-form-group label {
  display: block;
  font-size: 12px;
  font-weight: 500;
  color: var(--text-400, #cbd5e1);
  margin-bottom: 6px;
}

.menu-form-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

@media (max-width: 480px) {
  .menu-form-row {
    grid-template-columns: 1fr;
  }
}

#modalNovoMenu .menu-input-icon {
  position: relative;
}

#modalNovoMenu .menu-input-icon > i {
  position: absolute !important;
  left: 12px !important;
  top: 50% !important;
  transform: translateY(-50%);
  z-index: 3;
  pointer-events: none;
  color: var(--gold, #d4a94f) !important;
  font-size: 13px;
}

#modalNovoMenu input[type="text"],
#modalNovoMenu input[type="number"],
#modalNovoMenu select {
  width: 100%;
  height: 36px;
  color: var(--text-100, #f1f5f9) !important;
  background-color: var(--bg-800, #0d213c) !important;
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14)) !important;
  border-radius: 8px;
  padding-left: 36px !important;
  padding-right: 12px !important;
  font-size: 13px;
  box-sizing: border-box;
  position: relative;
  z-index: 1;
}

#modalNovoMenu input::placeholder {
  color: var(--text-600, #64748b) !important;
}

#modalNovoMenu input:focus,
#modalNovoMenu select:focus {
  outline: none;
  border-color: var(--gold, #d4a94f) !important;
  box-shadow: 0 0 0 3px rgba(212, 169, 79, 0.18);
}

#modalNovoMenu select option {
  color: var(--text-100, #f1f5f9) !important;
  background-color: var(--bg-800, #0d213c) !important;
}

.menu-icone-atalhos {
  margin-top: 6px;
  font-size: 11.5px;
  color: var(--text-500, #94a3b8);
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.menu-icone-atalhos a {
  color: var(--gold, #d4a94f);
  text-decoration: none;
  background: var(--bg-800, #0d213c);
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14));
  padding: 2px 8px;
  border-radius: 5px;
  transition: background 0.15s ease;
}

.menu-icone-atalhos a:hover {
  background: var(--bg-600, #1a3861);
  text-decoration: underline;
}

.modal-footer-custom {
  padding: 12px 18px;
  background: var(--bg-800, #0d213c);
  border-top: 0.5px solid var(--line, rgba(255, 255, 255, 0.08));
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

.modal-footer-custom .btn-prisma-ghost {
  background: transparent;
  color: var(--text-200, #e2e8f0);
  border-color: var(--line-strong, rgba(255, 255, 255, 0.16));
}

.modal-footer-custom .btn-prisma-ghost:hover {
  background: rgba(255, 255, 255, 0.08);
  color: var(--text-100, #f1f5f9);
  border-color: rgba(255, 255, 255, 0.28);
}

.modal-footer-custom .btn-prisma-primary {
  background: var(--gold, #d4a94f);
  color: #1e293b;
  border-color: var(--gold, #d4a94f);
}

.modal-footer-custom .btn-prisma-primary:hover {
  background: #c4973f;
  border-color: #c4973f;
  box-shadow: 0 4px 12px rgba(212, 169, 79, 0.28);
}

/* SweetAlert2 em azul escuro com fundo esbranquicado (padrão Correlação / Filiação) */
.swal2-container.swal-menu-container {
  background: var(--prisma-backdrop-light) !important;
  backdrop-filter: blur(4px);
  -webkit-backdrop-filter: blur(4px);
}

@keyframes swalMenuEntrada {
  from { opacity: 0; transform: translateY(-20px) scale(0.95); }
  to   { opacity: 1; transform: translateY(0) scale(1); }
}

.swal-menu-entrada {
  animation: swalMenuEntrada 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;
}

.swal-menu-popup {
  background: var(--bg-700, #132c4e) !important;
  color: var(--text-100, #f1f5f9) !important;
  border-radius: 12px !important;
  padding: 22px 24px !important;
  max-width: 480px !important;
  font-family: inherit !important;
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14)) !important;
  box-shadow: 0 30px 70px rgba(15, 23, 42, 0.35), 0 0 0 6px rgba(255, 255, 255, 0.6) !important;
}

.swal-menu-titulo {
  font-size: 17px !important;
  font-weight: 600 !important;
  color: var(--text-100, #f1f5f9) !important;
  margin-bottom: 6px !important;
}

.swal-menu-html {
  font-size: 13.5px !important;
  color: var(--text-200, #e2e8f0) !important;
  margin: 8px 0 0 !important;
}

.swal-menu-intro {
  margin: 0;
  line-height: 1.45;
  color: var(--text-200, #e2e8f0);
}

.swal-menu-acoes {
  gap: 8px !important;
  margin-top: 16px !important;
}

.swal-menu-btn {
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

.swal-menu-btn:hover {
  background: #c4973f;
  border-color: #c4973f;
}

.swal2-cancel.swal-menu-btn {
  background: transparent;
  color: var(--text-200, #e2e8f0);
  border-color: var(--line-strong, rgba(255, 255, 255, 0.18));
}

.swal2-cancel.swal-menu-btn:hover {
  background: rgba(255, 255, 255, 0.08);
  color: var(--text-100, #f1f5f9);
}

@media (prefers-reduced-motion: reduce) {
  .modal-overlay,
  .modal-box,
  .tree-node-pai,
  .tree-node-filho {
    animation: none;
    transition: none;
  }
}
</style>

<!-- Cabeçalho da Página (padrão PRISMA) -->
<section class="greeting menu-greeting">
  <div>
    <h2>Gerenciamento de Menus</h2>
    <p>Estrutura hierárquica dos menus e submenus do sistema.</p>
  </div>
  <nav class="menu-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Administração</span>
    <span>/</span>
    <strong>Menus</strong>
  </nav>
</section>

<!-- KPIs Resumo -->
<section class="kpis menu-kpis">
  <div class="card">
    <div class="kpi-label">Registros na Árvore</div>
    <div class="kpi-value" id="contadorRegistros"><?= number_format((int) $total_registros, 0, ',', '.') ?></div>
    <div class="kpi-sub">Total cadastrado no sistema: <?= number_format($total_menus_geral, 0, ',', '.') ?></div>
  </div>

  <div class="card">
    <div class="kpi-label">Menus Ativos</div>
    <div class="kpi-value"><?= number_format($total_menus_ativos, 0, ',', '.') ?></div>
    <div class="kpi-sub">Itens habilitados na navegação</div>
  </div>

  <div class="card">
    <div class="kpi-label">Menus Inativos</div>
    <div class="kpi-value"><?= number_format($total_menus_inativos, 0, ',', '.') ?></div>
    <div class="kpi-sub">Itens ocultos ou desativados</div>
  </div>
</section>

<!-- Card de Pesquisa / Filtro -->
<section class="card menu-filter-card">
  <form method="GET" action="blank.php" class="menu-filter-form">
    <input type="hidden" name="pagina" value="administracao/menu">

    <div class="menu-filter-field">
      <label for="filtro_titulo">Pesquisar por Título</label>
      <div class="menu-input-icon">
        <i class="fa fa-search"></i>
        <input type="text" id="filtro_titulo" name="filtro_titulo" value="<?= e($filtro_titulo) ?>" placeholder="Digite o título do menu ou submenu...">
      </div>
    </div>

    <div class="menu-filter-field status-field">
      <label for="filtro_ativo">Filtrar por Status</label>
      <div class="menu-input-icon">
        <i class="fa fa-check-circle"></i>
        <select id="filtro_ativo" name="filtro_ativo">
          <option value="">Todos</option>
          <option value="1" <?= ($filtro_ativo === 1) ? 'selected' : '' ?>>Ativo</option>
          <option value="0" <?= ($filtro_ativo === 0) ? 'selected' : '' ?>>Inativo</option>
        </select>
      </div>
    </div>

    <div class="menu-filter-actions">
      <button type="submit" class="btn-prisma btn-prisma-primary">
        <i class="fa fa-filter"></i> Filtrar
      </button>
      <?php if (!empty($filtro_titulo) || $filtro_ativo !== ''): ?>
        <a href="blank.php?pagina=administracao/menu" class="btn-prisma btn-prisma-ghost" title="Limpar Filtros">
          <i class="fa fa-times"></i> Limpar
        </a>
      <?php endif; ?>
    </div>
  </form>
</section>

<!-- Card Principal de Listagem -->
<section class="card">
  <div class="card-head">
    <div>
      <div class="card-title">Árvore de Menus</div>
      <div class="card-note">
        Exibindo <?= number_format((int) $total_registros, 0, ',', '.') ?> registro(s) na estrutura hierárquica
      </div>
    </div>

    <button type="button" class="btn-prisma btn-prisma-primary" onclick="abrirModalNovo()">
      <i class="fa fa-plus"></i> Novo Menu
    </button>
  </div>

  <?php if (empty($menus_arvore)): ?>
    <div class="menu-empty-state">
      <i class="fa fa-sitemap"></i>
      <p>Nenhum menu encontrado com os critérios informados.</p>
      <span>Clique em <strong>Novo Menu</strong> para cadastrar um item na estrutura de navegação.</span>
    </div>
  <?php else: ?>
    <div class="tree-container">
      <?php
      foreach ($menus_arvore as $pai):
          $id_pai     = intval($pai['id']);
          $titulo_pai = $pai['titulo'] ?? '';
          $link_pai   = $pai['link'] ?? '';
          $icone_pai  = $pai['icone'] ?? 'fa fa-angle-right';
          $ordem_pai  = intval($pai['ordem']);
          $ativo_pai  = intval($pai['ativo']);
          $submenus   = $pai['submenus'] ?? [];
      ?>
        <!-- Menu Pai -->
        <div class="tree-node-pai">
          <div class="tree-node-info">
            <span class="tree-node-icon-box"><i class="<?= e($icone_pai) ?>"></i></span>
            <span class="tree-node-titulo"><?= e($titulo_pai) ?></span>
            <span class="tree-node-meta">[Link: <?= e($link_pai ?: '#') ?>]</span>
            <span class="tree-node-meta">(Ordem: <?= $ordem_pai ?>)</span>
            <?php if ($ativo_pai === 1): ?>
              <span class="badge-status-menu ativo">Ativo</span>
            <?php else: ?>
              <span class="badge-status-menu inativo">Inativo</span>
            <?php endif; ?>
          </div>

          <div class="tree-node-acoes">
            <button type="button" class="btn-icon-acao editar" title="Alterar Menu" aria-label="Alterar Menu"
                    onclick="abrirModalEditar(
                      <?= $id_pai ?>,
                      null,
                      <?= e(json_encode($titulo_pai)) ?>,
                      <?= e(json_encode($link_pai)) ?>,
                      <?= e(json_encode($icone_pai)) ?>,
                      <?= $ordem_pai ?>,
                      <?= $ativo_pai ?>
                    );">
              <i class="fa fa-pencil"></i>
            </button>
            <button type="button" class="btn-icon-acao excluir" title="Excluir Menu" aria-label="Excluir Menu"
                    onclick="confirmarExclusao(<?= $id_pai ?>, <?= e(json_encode($titulo_pai)) ?>);">
              <i class="fa fa-trash-o"></i>
            </button>
          </div>
        </div>

        <!-- Submenus e sub-níveis estruturados -->
        <?php if (!empty($submenus)): ?>
          <?php renderizar_filhos_recursivo($submenus, [$id_pai]); ?>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<!-- Modal de Inserção / Alteração de Menu -->
<div id="modalNovoMenu" class="modal-overlay" style="display: none;">
  <div class="modal-box">
    <form method="POST" action="blank.php?pagina=administracao/menu" id="formSalvarMenu">
      <input type="hidden" name="acao" id="acaoModal" value="inserir">
      <input type="hidden" name="id" id="id_menu" value="">

      <div class="modal-header-custom">
        <h4 id="tituloModal"><i class="fa fa-plus-circle"></i> Novo Menu</h4>
        <button type="button" class="modal-close-btn" onclick="fecharModalNovo()" aria-label="Fechar modal">×</button>
      </div>

      <div class="modal-body-custom">
        <div class="menu-form-group">
          <label for="modal_parent_id">Menu Parente (Superior)</label>
          <div class="menu-input-icon">
            <i class="fa fa-sitemap"></i>
            <select id="modal_parent_id" name="parent_id">
              <option value="">Nenhum (Menu Principal)</option>
              <?php foreach ($menus_pais as $mp): ?>
                <option value="<?= (int) $mp['id'] ?>"><?= e($mp['titulo']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="menu-form-group">
          <label for="modal_titulo">Título</label>
          <div class="menu-input-icon">
            <i class="fa fa-font"></i>
            <input type="text" id="modal_titulo" name="titulo" maxlength="150" required placeholder="Ex: Relatórios">
          </div>
        </div>

        <div class="menu-form-group">
          <label for="modal_link">Link</label>
          <div class="menu-input-icon">
            <i class="fa fa-link"></i>
            <input type="text" id="modal_link" name="link" maxlength="255" placeholder="Ex: blank.php?pagina=relatorios/geral">
          </div>
        </div>

        <div class="menu-form-group">
          <label for="modal_icone">Ícone</label>
          <div class="menu-input-icon">
            <i id="previewIcone" class="fa fa-angle-right"></i>
            <input type="text" id="modal_icone" name="icone" maxlength="100" value="fa fa-angle-right" required placeholder="Ex: fa fa-angle-right">
          </div>
          <div class="menu-icone-atalhos">
            <span>Padrões rápidos:</span>
            <a href="javascript:void(0);" onclick="setIcone('fa fa-angle-right')">fa fa-angle-right</a>
            <a href="javascript:void(0);" onclick="setIcone('fa fa-hand-o-right')">fa fa-hand-o-right</a>
          </div>
        </div>

        <div class="menu-form-row">
          <div class="menu-form-group" style="margin-bottom: 0;">
            <label for="modal_ordem">Ordem</label>
            <div class="menu-input-icon">
              <i class="fa fa-sort-numeric-asc"></i>
              <input type="number" id="modal_ordem" name="ordem" value="0" placeholder="0">
            </div>
          </div>

          <div class="menu-form-group" style="margin-bottom: 0;">
            <label for="modal_ativo">Status</label>
            <div class="menu-input-icon">
              <i class="fa fa-check-circle"></i>
              <select id="modal_ativo" name="ativo">
                <option value="1">Ativo (1)</option>
                <option value="0">Inativo (0)</option>
              </select>
            </div>
          </div>
        </div>
      </div>

      <div class="modal-footer-custom">
        <button type="button" class="btn-prisma btn-prisma-ghost" onclick="fecharModalNovo()">Cancelar</button>
        <button type="submit" class="btn-prisma btn-prisma-primary" id="btnSalvarModal">
          <i class="fa fa-save"></i> Gravar Menu
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Garante SweetAlert2 caso o template ainda não o tenha carregado -->
<script>
if (typeof window.Swal === 'undefined') {
    document.write('<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"><\/script>');
}
</script>

<!-- Scripts JavaScript embutidos no padrão PRISMA (Toast + SweetAlert2 + AJAX) -->
<script>
const FUNDO_ESBRANQUICADO_MENU = 'rgba(241, 245, 249, 0.72)';
const TEMPO_TOAST_MENU = 2200;

function escaparHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
}

const ALERTA_MENU_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_ESBRANQUICADO_MENU,
    showClass: { popup: 'swal-menu-entrada' },
    customClass: {
        container: 'swal-menu-container',
        popup: 'swal-menu-popup',
        title: 'swal-menu-titulo',
        htmlContainer: 'swal-menu-html',
        actions: 'swal-menu-acoes',
        confirmButton: 'swal-menu-btn',
        cancelButton: 'swal-menu-btn'
    }
};

function alertaMenu(opcoes) {
    const config = Object.assign({}, ALERTA_MENU_BASE, opcoes);
    if (config.mensagem !== undefined) {
        config.html = '<p class="swal-menu-intro">' + escaparHtml(String(config.mensagem)) + '</p>';
        delete config.mensagem;
    }
    return Swal.fire(config);
}

function garantirEstiloToastMenu() {
    if (document.getElementById('menu-toast-estilo')) return;

    const estilo = document.createElement('style');
    estilo.id = 'menu-toast-estilo';
    estilo.textContent = [
        '.menu-toast-area {',
        '  position: fixed; top: 22px; right: 22px; z-index: 2000;',
        '  pointer-events: none;',
        '}',
        '.menu-toast {',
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
        '  animation: menu-toast-entrada 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;',
        '}',
        '.menu-toast.is-saindo {',
        '  animation: menu-toast-saida 0.35s ease-in both;',
        '}',
        '.menu-toast-icone {',
        '  position: relative; flex-shrink: 0;',
        '  width: 42px; height: 42px; border-radius: 50%;',
        '  display: flex; align-items: center; justify-content: center;',
        '  background: linear-gradient(135deg, #34d399, #059669);',
        '  color: #ffffff; font-size: 20px;',
        '  box-shadow: 0 6px 16px rgba(16,185,129,0.35);',
        '  animation: menu-toast-icone 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.15s both;',
        '}',
        '.menu-toast-icone::after {',
        '  content: ""; position: absolute; inset: -6px; border-radius: 50%;',
        '  border: 2px solid rgba(16,185,129,0.45);',
        '  animation: menu-toast-pulso 1.8s ease-out 0.6s infinite;',
        '}',
        '.menu-toast-corpo { min-width: 0; display: flex; flex-direction: column; gap: 2px; }',
        '.menu-toast-titulo {',
        '  font-size: 14px; font-weight: 600; letter-spacing: 0.01em;',
        '  color: var(--gold, #d4a94f);',
        '}',
        '.menu-toast-texto { font-size: 13px; color: var(--text-200, #e2e8f0); line-height: 1.35; }',
        '.menu-toast-barra {',
        '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
        '  background: rgba(212,169,79,0.15);',
        '}',
        '.menu-toast-progresso {',
        '  height: 100%; width: 100%; transform-origin: left center;',
        '  background: linear-gradient(90deg, var(--gold, #d4a94f), #f5d98a);',
        '  animation: menu-toast-progresso linear both;',
        '}',
        '@keyframes menu-toast-entrada {',
        '  0%   { opacity: 0; transform: translateX(48px) scale(0.94); }',
        '  60%  { opacity: 1; transform: translateX(-6px) scale(1.01); }',
        '  100% { opacity: 1; transform: translateX(0) scale(1); }',
        '}',
        '@keyframes menu-toast-saida {',
        '  to { opacity: 0; transform: translateX(48px) scale(0.96); }',
        '}',
        '@keyframes menu-toast-icone {',
        '  0%   { transform: scale(0) rotate(-40deg); }',
        '  100% { transform: scale(1) rotate(0deg); }',
        '}',
        '@keyframes menu-toast-pulso {',
        '  0%   { transform: scale(0.9); opacity: 0.9; }',
        '  100% { transform: scale(1.7); opacity: 0; }',
        '}',
        '@keyframes menu-toast-progresso {',
        '  from { transform: scaleX(1); }',
        '  to   { transform: scaleX(0); }',
        '}',
        '@media (prefers-reduced-motion: reduce) {',
        '  .menu-toast, .menu-toast.is-saindo, .menu-toast-icone, .menu-toast-icone::after,',
        '  .menu-toast-progresso { animation: none !important; }',
        '}'
    ].join('\n');

    document.head.appendChild(estilo);
}

function areaToastMenu() {
    let area = document.getElementById('menu-toast-area');
    if (!area) {
        area = document.createElement('div');
        area.id = 'menu-toast-area';
        area.className = 'menu-toast-area';
        document.body.appendChild(area);
    }
    return area;
}

function mostrarToastMenu(titulo, texto) {
    garantirEstiloToastMenu();

    return new Promise(function (resolve) {
        const toast = document.createElement('div');
        toast.className = 'menu-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        const icone = document.createElement('div');
        icone.className = 'menu-toast-icone';
        const i = document.createElement('i');
        i.className = 'fa fa-check';
        i.setAttribute('aria-hidden', 'true');
        icone.appendChild(i);

        const corpo = document.createElement('div');
        corpo.className = 'menu-toast-corpo';
        const tituloEl = document.createElement('span');
        tituloEl.className = 'menu-toast-titulo';
        tituloEl.textContent = titulo;
        const textoEl = document.createElement('span');
        textoEl.className = 'menu-toast-texto';
        textoEl.textContent = texto;
        corpo.appendChild(tituloEl);
        corpo.appendChild(textoEl);

        const barra = document.createElement('div');
        barra.className = 'menu-toast-barra';
        const progresso = document.createElement('div');
        progresso.className = 'menu-toast-progresso';
        progresso.style.animationDuration = TEMPO_TOAST_MENU + 'ms';
        barra.appendChild(progresso);

        toast.appendChild(icone);
        toast.appendChild(corpo);
        toast.appendChild(barra);
        areaToastMenu().appendChild(toast);

        let encerrado = false;

        function sair() {
            if (encerrado) return;
            encerrado = true;
            clearTimeout(temporizador);
            toast.classList.add('is-saindo');
            setTimeout(function () {
                if (toast.parentNode) toast.parentNode.removeChild(toast);
                resolve();
            }, 350);
        }

        const temporizador = setTimeout(sair, TEMPO_TOAST_MENU);
        toast.addEventListener('click', sair);
    });
}

function interpretarRespostaJson(texto) {
    try {
        return JSON.parse(texto);
    } catch (e) {}

    const inicio = texto.lastIndexOf('{"sucesso"');
    if (inicio !== -1) {
        const fim = texto.lastIndexOf('}');
        if (fim > inicio) {
            try {
                return JSON.parse(texto.substring(inicio, fim + 1));
            } catch (e) {}
        }
    }
    return null;
}

function obterElementoFormularioMenu(seletorOuId) {
    const form = document.getElementById('formSalvarMenu');
    if (form) {
        const porNome = form.querySelector('[name="' + seletorOuId + '"]');
        if (porNome) return porNome;
        const porIdNoForm = form.querySelector('#' + seletorOuId);
        if (porIdNoForm) return porIdNoForm;
    }
    return document.getElementById(seletorOuId);
}

function abrirModalNovo() {
    const campoAcao = obterElementoFormularioMenu('acao');
    const campoId   = obterElementoFormularioMenu('id');
    const campoParent = obterElementoFormularioMenu('parent_id');
    const campoTitulo = obterElementoFormularioMenu('titulo');
    const campoLink   = obterElementoFormularioMenu('link');
    const campoIcone  = obterElementoFormularioMenu('icone');
    const campoOrdem  = obterElementoFormularioMenu('ordem');
    const campoAtivo  = obterElementoFormularioMenu('ativo');

    if (campoAcao) campoAcao.value = 'inserir';
    if (campoId) campoId.value = '';
    if (campoParent) campoParent.value = '';
    if (campoTitulo) campoTitulo.value = '';
    if (campoLink) campoLink.value = '';
    if (campoIcone) campoIcone.value = 'fa fa-angle-right';
    if (campoOrdem) campoOrdem.value = '0';
    if (campoAtivo) campoAtivo.value = '1';

    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-plus-circle"></i> Novo Menu';
    document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Cadastrar Menu';
    atualizarPreviewIcone('fa fa-angle-right');

    document.getElementById('modalNovoMenu').style.display = 'flex';
}

function abrirModalEditar(id, parenteId, titulo, link, icone, ordem, ativo) {
    const idNumerico = parseInt(id, 10);
    if (Number.isNaN(idNumerico) || idNumerico <= 0) {
        alertaMenu({
            icon: 'error',
            title: 'Atenção',
            mensagem: 'ID de menu inválido para alteração.'
        });
        return;
    }

    const campoAcao   = obterElementoFormularioMenu('acao');
    const campoId     = obterElementoFormularioMenu('id');
    const campoParent = obterElementoFormularioMenu('parent_id');
    const campoTitulo = obterElementoFormularioMenu('titulo');
    const campoLink   = obterElementoFormularioMenu('link');
    const campoIcone  = obterElementoFormularioMenu('icone');
    const campoOrdem  = obterElementoFormularioMenu('ordem');
    const campoAtivo  = obterElementoFormularioMenu('ativo');

    if (campoAcao) campoAcao.value = 'alterar';
    if (campoId) campoId.value = String(idNumerico);
    if (campoParent) campoParent.value = (parenteId !== null && parenteId !== '' && parenteId !== undefined) ? String(parenteId) : '';
    if (campoTitulo) campoTitulo.value = titulo ?? '';
    if (campoLink) campoLink.value = link ?? '';
    if (campoIcone) campoIcone.value = icone ?? 'fa fa-angle-right';
    if (campoOrdem) campoOrdem.value = (ordem !== null && ordem !== undefined) ? String(ordem) : '0';
    if (campoAtivo) campoAtivo.value = (ativo !== null && ativo !== undefined) ? String(ativo) : '1';

    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-pencil-square-o"></i> Alterar Menu';
    document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Salvar Alterações';
    atualizarPreviewIcone(icone);

    document.getElementById('modalNovoMenu').style.display = 'flex';
}

function fecharModalNovo() {
    document.getElementById('modalNovoMenu').style.display = 'none';
}

function setIcone(valor) {
    const campoIcone = obterElementoFormularioMenu('icone');
    if (campoIcone) campoIcone.value = valor;
    atualizarPreviewIcone(valor);
}

function atualizarPreviewIcone(classeIcone) {
    const preview = document.getElementById('previewIcone');
    if (preview) {
        preview.className = classeIcone ? classeIcone : 'fa fa-angle-right';
    }
}

document.addEventListener("DOMContentLoaded", function () {
    const campoIcone = obterElementoFormularioMenu('icone');
    if (campoIcone) {
        campoIcone.addEventListener('input', function () {
            atualizarPreviewIcone(this.value);
        });
    }

    const formSalvar = document.getElementById("formSalvarMenu");
    if (formSalvar) {
        formSalvar.onsubmit = function (e) {
            e.preventDefault();

            const campoAcao   = obterElementoFormularioMenu('acao');
            const campoId     = obterElementoFormularioMenu('id');
            const campoParent = obterElementoFormularioMenu('parent_id');

            const acaoAtual = campoAcao ? campoAcao.value : 'inserir';
            const idAtual   = campoId ? campoId.value : '';
            const parentId  = campoParent ? campoParent.value : '';

            const idNum = parseInt(idAtual, 10);
            if (acaoAtual === 'alterar' && (Number.isNaN(idNum) || idNum <= 0)) {
                alertaMenu({
                    icon: 'error',
                    title: 'Atenção',
                    mensagem: 'ID de menu inválido para alteração.'
                });
                return false;
            }

            if (acaoAtual === 'alterar' && parentId !== '' && parseInt(parentId, 10) === idNum) {
                alertaMenu({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Um menu não pode ser parente de si mesmo.'
                });
                return false;
            }

            const formData = new FormData(formSalvar);
            formData.set('acao', acaoAtual);
            if (acaoAtual === 'alterar') {
                formData.set('id', String(idNum));
            }

            const btnSubmit = document.getElementById('btnSalvarModal');
            const textoBotaoOriginal = acaoAtual === 'inserir'
                ? '<i class="fa fa-save"></i> Cadastrar Menu'
                : '<i class="fa fa-save"></i> Salvar Alterações';

            if (btnSubmit) {
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Salvando...';
            }

            fetch(formSalvar.action, {
                method: 'POST',
                body: formData
            })
            .then(response => response.text().then(texto => {
                const j = interpretarRespostaJson(texto);
                if (!j) {
                    throw new Error(texto);
                }
                return j;
            }))
            .then(data => {
                if (data.sucesso) {
                    fecharModalNovo();
                    const tituloToast = acaoAtual === 'alterar' ? 'Alteração salva' : 'Cadastro realizado';
                    const textoToast  = data.mensagem || (acaoAtual === 'alterar' ? 'Menu alterado com sucesso!' : 'Novo menu cadastrado com sucesso!');
                    mostrarToastMenu(tituloToast, textoToast).then(() => {
                        window.location.reload();
                    });
                } else {
                    alertaMenu({
                        icon: 'error',
                        title: 'Atenção',
                        mensagem: data.mensagem
                    });
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.innerHTML = textoBotaoOriginal;
                    }
                }
            })
            .catch(() => {
                alertaMenu({
                    icon: 'error',
                    title: 'Erro Crítico',
                    mensagem: 'Ocorreu um erro ao enviar os dados.'
                });
                if (btnSubmit) {
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = textoBotaoOriginal;
                }
            });

            return false;
        };
    }
});

// Fechar modal ao clicar fora do conteúdo
window.addEventListener('click', function (event) {
    const modal = document.getElementById('modalNovoMenu');
    if (event.target === modal) {
        fecharModalNovo();
    }
});
</script>