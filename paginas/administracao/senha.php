<?php
/**
 * PRISMA - Alteração de Senha de Usuários
 * Listagem paginada (10 por página) com paginação via AJAX (sem "piscar"),
 * filtrável por código, nome, e-mail ou cargo, exibindo código, nome, dica e ação em modal.
 * Local: /prisma/paginas/administracao/senha.php
 */

ob_start();

// Validação de segurança
if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: ../../blank.php?pagina=administracao/senha");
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

// Detectar coluna descritiva da tabela `funcoes` (caso use `nome`, `descricao`, `cargo` ou `titulo`)
$col_funcao_label = 'nome';
$tabela_funcoes_existe = false;

if (isset($pdo)) {
    try {
        $cols_funcoes = $pdo->query("SHOW COLUMNS FROM funcoes")->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($cols_funcoes)) {
            $tabela_funcoes_existe = true;
            if (in_array('nome', $cols_funcoes, true)) {
                $col_funcao_label = 'nome';
            } elseif (in_array('descricao', $cols_funcoes, true)) {
                $col_funcao_label = 'descricao';
            } elseif (in_array('cargo', $cols_funcoes, true)) {
                $col_funcao_label = 'cargo';
            } elseif (in_array('titulo', $cols_funcoes, true)) {
                $col_funcao_label = 'titulo';
            }
        }
    } catch (Throwable $e) {
        $tabela_funcoes_existe = false;
    }
}

// Processamento de alteração de senha via POST (AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao']) && $_POST['acao'] === 'alterar_senha') {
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

    $usuario_id      = intval($_POST['usuario_id'] ?? 0);
    $nova_senha      = (string) ($_POST['nova_senha'] ?? '');
    $confirma_senha  = (string) ($_POST['confirma_senha'] ?? '');
    $dica_atualizada = isset($_POST['dica']) ? trim((string) $_POST['dica']) : null;

    if ($usuario_id <= 0) {
        $responder(false, 'Usuário selecionado inválido.');
    }

    if (strlen($nova_senha) < 4) {
        $responder(false, 'Informe uma nova senha com pelo menos 4 caracteres.');
    }

    if ($nova_senha !== $confirma_senha) {
        $responder(false, 'A confirmação da senha não confere com a nova senha.');
    }

    try {
        $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);

        if ($dica_atualizada !== null) {
            $sql = "UPDATE usuarios SET senha = :senha, dica = :dica WHERE id = :id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':senha' => $senha_hash,
                ':dica'  => $dica_atualizada !== '' ? $dica_atualizada : null,
                ':id'    => $usuario_id
            ]);
        } else {
            $sql = "UPDATE usuarios SET senha = :senha WHERE id = :id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':senha' => $senha_hash,
                ':id'    => $usuario_id
            ]);
        }

        if ($stmt->rowCount() === 0) {
            $stmt_chk = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE id = :id");
            $stmt_chk->execute([':id' => $usuario_id]);
            if (intval($stmt_chk->fetchColumn()) === 0) {
                $responder(false, 'Usuário não encontrado no banco de dados.');
            }
        }

        $responder(true, 'Senha do usuário alterada com sucesso!');
    } catch (Throwable $e) {
        $responder(false, 'Erro ao atualizar a senha: ' . $e->getMessage());
    }
}

// Parâmetros de Filtro e Paginação (10 registros por página)
$filtro_codigo = trim($_GET['filtro_codigo'] ?? '');
$filtro_nome   = trim($_GET['filtro_nome'] ?? '');
$filtro_email  = trim($_GET['filtro_email'] ?? '');
$filtro_cargo  = isset($_GET['filtro_cargo']) && $_GET['filtro_cargo'] !== '' ? intval($_GET['filtro_cargo']) : 0;

$por_pagina   = 10;
$pagina_atual = isset($_GET['p']) ? max(1, intval($_GET['p'])) : 1;

$usuarios_listagem    = [];
$lista_cargos         = [];
$total_usuarios_base  = 0;
$total_usuarios_filtr = 0;
$total_paginas        = 1;
$total_com_dica       = 0;
$inicio_registro      = 0;
$fim_registro         = 0;

if (isset($pdo)) {
    try {
        $total_usuarios_base = intval($pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn());
    } catch (Throwable $e) {}

    if ($tabela_funcoes_existe) {
        try {
            $stmt_cargos = $pdo->query("SELECT id, {$col_funcao_label} AS descricao FROM funcoes ORDER BY {$col_funcao_label} ASC");
            $lista_cargos = $stmt_cargos->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {}
    }

    $where  = [];
    $params = [];

    if ($filtro_codigo !== '') {
        $where[] = "u.codigo LIKE :codigo";
        $params[':codigo'] = '%' . $filtro_codigo . '%';
    }

    if ($filtro_nome !== '') {
        $where[] = "u.nome LIKE :nome";
        $params[':nome'] = '%' . $filtro_nome . '%';
    }

    if ($filtro_email !== '') {
        $where[] = "u.email LIKE :email";
        $params[':email'] = '%' . $filtro_email . '%';
    }

    if ($filtro_cargo > 0) {
        $where[] = "u.cargo = :cargo";
        $params[':cargo'] = $filtro_cargo;
    }

    $sql_where = !empty($where) ? (" WHERE " . implode(" AND ", $where)) : "";

    $sql_count = "SELECT COUNT(*) AS total_filtr,
                         SUM(CASE WHEN TRIM(COALESCE(u.dica, '')) <> '' THEN 1 ELSE 0 END) AS total_dica
                  FROM usuarios u" . $sql_where;
    $stmt_count = $pdo->prepare($sql_count);
    $stmt_count->execute($params);
    $res_count = $stmt_count->fetch(PDO::FETCH_ASSOC);

    $total_usuarios_filtr = intval($res_count['total_filtr'] ?? 0);
    $total_com_dica       = intval($res_count['total_dica'] ?? 0);

    $total_paginas = max(1, (int) ceil($total_usuarios_filtr / $por_pagina));
    if ($pagina_atual > $total_paginas) {
        $pagina_atual = $total_paginas;
    }

    $offset = ($pagina_atual - 1) * $por_pagina;

    if ($total_usuarios_filtr > 0) {
        $inicio_registro = $offset + 1;
        $fim_registro    = min($offset + $por_pagina, $total_usuarios_filtr);
    }

    $sql = "SELECT u.id, u.codigo, u.nome, u.email, u.cargo, u.dica";
    if ($tabela_funcoes_existe) {
        $sql .= ", f.{$col_funcao_label} AS cargo_nome";
    } else {
        $sql .= ", NULL AS cargo_nome";
    }
    $sql .= " FROM usuarios u";
    if ($tabela_funcoes_existe) {
        $sql .= " LEFT JOIN funcoes f ON u.cargo = f.id";
    }
    $sql .= $sql_where;
    $sql .= " ORDER BY u.nome ASC, u.id ASC";
    $sql .= " LIMIT :limit OFFSET :offset";

    $stmt_usr = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt_usr->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt_usr->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
    $stmt_usr->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt_usr->execute();
    $usuarios_listagem = $stmt_usr->fetchAll(PDO::FETCH_ASSOC);
}

$tem_filtro_ativo = ($filtro_codigo !== '' || $filtro_nome !== '' || $filtro_email !== '' || $filtro_cargo > 0);

function urlPaginaSenha(int $numPagina, string $codigo, string $nome, string $email, int $cargo): string
{
    $query = [
        'pagina' => 'administracao/senha',
        'p'      => $numPagina
    ];
    if ($codigo !== '') {
        $query['filtro_codigo'] = $codigo;
    }
    if ($nome !== '') {
        $query['filtro_nome'] = $nome;
    }
    if ($email !== '') {
        $query['filtro_email'] = $email;
    }
    if ($cargo > 0) {
        $query['filtro_cargo'] = $cargo;
    }
    return 'blank.php?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

// Endpoint AJAX para retornar apenas o bloco da listagem + paginação + KPI da página atual (sem recarregar a página inteira)
if (isset($_GET['ajax_paginacao']) && $_GET['ajax_paginacao'] === '1') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }

    ob_start();
    if (empty($usuarios_listagem)): ?>
        <div class="sen-empty-state">
          <i class="fa fa-users"></i>
          <p>Nenhum usuário encontrado com os filtros informados.</p>
          <span>Ajuste os critérios de pesquisa ou limpe os filtros para visualizar todos os usuários.</span>
        </div>
    <?php else: ?>
        <div class="sen-table-wrap">
          <table class="sen-table">
            <thead>
              <tr>
                <th>Código</th>
                <th>Nome</th>
                <th>Dica</th>
                <th class="col-acao">Alterar</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($usuarios_listagem as $usr):
                  $id_usr     = intval($usr['id']);
                  $codigo_usr = (string) ($usr['codigo'] ?? '');
                  $nome_usr   = (string) ($usr['nome'] ?? '');
                  $dica_usr   = (string) ($usr['dica'] ?? '');
              ?>
                <tr>
                  <td>
                    <span class="sen-codigo-pill"><?= e($codigo_usr !== '' ? $codigo_usr : '-') ?></span>
                  </td>
                  <td>
                    <span class="sen-nome-texto"><?= e($nome_usr) ?></span>
                  </td>
                  <td>
                    <span class="sen-dica-texto"><?= e($dica_usr !== '' ? $dica_usr : 'Sem dica cadastrada') ?></span>
                  </td>
                  <td class="sen-col-acao">
                    <button type="button"
                            class="btn-icon-senha"
                            title="Alterar Senha"
                            aria-label="Alterar Senha de <?= e($nome_usr) ?>"
                            onclick="abrirModalSenha(
                              <?= $id_usr ?>,
                              <?= e(json_encode($codigo_usr, JSON_UNESCAPED_UNICODE)) ?>,
                              <?= e(json_encode($nome_usr, JSON_UNESCAPED_UNICODE)) ?>,
                              <?= e(json_encode($dica_usr, JSON_UNESCAPED_UNICODE)) ?>
                            );">
                      <i class="fa fa-key"></i>
                    </button>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php if ($total_paginas > 1):
            $janela = 2;
            $pag_inicio = max(1, $pagina_atual - $janela);
            $pag_fim    = min($total_paginas, $pagina_atual + $janela);
        ?>
          <div class="sen-pagination-bar">
            <div class="sen-pagination-info">
              Mostrando <strong><?= $inicio_registro ?></strong> a <strong><?= $fim_registro ?></strong> de <strong><?= number_format((int) $total_usuarios_filtr, 0, ',', '.') ?></strong> usuários · Página <strong><?= $pagina_atual ?></strong> de <strong><?= $total_paginas ?></strong>
            </div>

            <nav class="sen-pagination-list" aria-label="Paginação de usuários">
              <a href="<?= $pagina_atual > 1 ? e(urlPaginaSenha(1, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) : 'javascript:void(0)' ?>"
                 data-page="1"
                 class="sen-page-link <?= $pagina_atual <= 1 ? 'is-disabled' : '' ?>"
                 title="Primeira página"
                 aria-label="Primeira página">
                <i class="fa fa-angle-double-left"></i>
              </a>

              <a href="<?= $pagina_atual > 1 ? e(urlPaginaSenha($pagina_atual - 1, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) : 'javascript:void(0)' ?>"
                 data-page="<?= max(1, $pagina_atual - 1) ?>"
                 class="sen-page-link <?= $pagina_atual <= 1 ? 'is-disabled' : '' ?>"
                 title="Página anterior"
                 aria-label="Página anterior">
                <i class="fa fa-angle-left"></i> Anterior
              </a>

              <?php if ($pag_inicio > 1): ?>
                <a href="<?= e(urlPaginaSenha(1, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) ?>" data-page="1" class="sen-page-link">1</a>
                <?php if ($pag_inicio > 2): ?>
                  <span class="sen-page-link is-disabled">...</span>
                <?php endif; ?>
              <?php endif; ?>

              <?php for ($i = $pag_inicio; $i <= $pag_fim; $i++): ?>
                <a href="<?= e(urlPaginaSenha($i, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) ?>"
                   data-page="<?= $i ?>"
                   class="sen-page-link <?= $i === $pagina_atual ? 'is-active' : '' ?>"
                   <?= $i === $pagina_atual ? 'aria-current="page"' : '' ?>>
                  <?= $i ?>
                </a>
              <?php endfor; ?>

              <?php if ($pag_fim < $total_paginas): ?>
                <?php if ($pag_fim < $total_paginas - 1): ?>
                  <span class="sen-page-link is-disabled">...</span>
                <?php endif; ?>
                <a href="<?= e(urlPaginaSenha($total_paginas, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) ?>" data-page="<?= $total_paginas ?>" class="sen-page-link"><?= $total_paginas ?></a>
              <?php endif; ?>

              <a href="<?= $pagina_atual < $total_paginas ? e(urlPaginaSenha($pagina_atual + 1, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) : 'javascript:void(0)' ?>"
                 data-page="<?= min($total_paginas, $pagina_atual + 1) ?>"
                 class="sen-page-link <?= $pagina_atual >= $total_paginas ? 'is-disabled' : '' ?>"
                 title="Próxima página"
                 aria-label="Próxima página">
                Próxima <i class="fa fa-angle-right"></i>
              </a>

              <a href="<?= $pagina_atual < $total_paginas ? e(urlPaginaSenha($total_paginas, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) : 'javascript:void(0)' ?>"
                 data-page="<?= $total_paginas ?>"
                 class="sen-page-link <?= $pagina_atual >= $total_paginas ? 'is-disabled' : '' ?>"
                 title="Última página"
                 aria-label="Última página">
                <i class="fa fa-angle-double-right"></i>
              </a>
            </nav>
          </div>
        <?php endif; ?>
    <?php endif;
    $html_listagem = ob_get_clean();

    $nota_subtitulo = $total_usuarios_filtr > 0
        ? "Mostrando {$inicio_registro} a {$fim_registro} de " . number_format((int) $total_usuarios_filtr, 0, ',', '.') . " usuários · Página {$pagina_atual} de {$total_paginas}"
        : "Nenhum usuário encontrado";

    echo json_encode([
        'sucesso'       => true,
        'html'          => $html_listagem,
        'kpi_pagina'    => "{$pagina_atual} / {$total_paginas}",
        'nota_subtitulo'=> $nota_subtitulo,
        'pagina_atual'  => $pagina_atual
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit();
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
.sen-greeting {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.sen-breadcrumb {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12.5px;
  color: var(--prisma-muted);
}

.sen-breadcrumb a {
  color: var(--prisma-navy);
  text-decoration: none;
  font-weight: 500;
}

.sen-breadcrumb a:hover {
  text-decoration: underline;
}

.sen-breadcrumb strong {
  color: var(--prisma-text);
  font-weight: 600;
}

.sen-kpis {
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

/* Card de Filtros */
.sen-filter-card {
  margin-bottom: 18px;
}

.sen-filter-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
}

@media (max-width: 1024px) {
  .sen-filter-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 600px) {
  .sen-filter-grid {
    grid-template-columns: 1fr;
  }
}

.sen-filter-field label {
  display: block;
  font-size: 12px;
  font-weight: 600;
  color: #374151;
  margin-bottom: 6px;
}

.sen-input-icon {
  position: relative;
  display: flex;
  align-items: center;
}

.sen-input-icon > i {
  position: absolute;
  left: 12px;
  color: var(--prisma-muted);
  font-size: 13px;
  pointer-events: none;
  z-index: 2;
}

.sen-input-icon input,
.sen-input-icon select {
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

.sen-input-icon input:focus,
.sen-input-icon select:focus {
  border-color: var(--prisma-glow);
  box-shadow: 0 0 0 3px rgba(90, 124, 169, 0.18);
}

.sen-filter-actions {
  margin-top: 14px;
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  flex-wrap: wrap;
}

/* Container dinâmico sem efeito de piscar */
#senListagemDinamica {
  transition: opacity 0.12s ease;
}

#senListagemDinamica.is-carregando {
  opacity: 0.65;
  pointer-events: none;
}

/* Tabela de Usuários (Código, Nome, Dica, Ação) */
.sen-table-wrap {
  width: 100%;
  overflow-x: auto;
  border: 1px solid var(--prisma-border);
  border-radius: 10px;
  background: #ffffff;
}

.sen-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
  text-align: left;
}

.sen-table thead th {
  background: var(--prisma-navy);
  color: #ffffff;
  font-weight: 600;
  font-size: 12px;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  padding: 11px 14px;
  border-bottom: 1px solid var(--prisma-navy);
  white-space: nowrap;
}

.sen-table thead th.col-acao {
  text-align: center;
  width: 90px;
}

.sen-table tbody tr {
  border-bottom: 1px solid var(--prisma-border);
  transition: background-color 0.15s ease;
}

.sen-table tbody tr:last-child {
  border-bottom: none;
}

.sen-table tbody tr:nth-child(even) {
  background: var(--prisma-surface);
}

.sen-table tbody tr:hover {
  background: #e3e8f0;
}

.sen-table tbody td {
  padding: 10px 14px;
  color: var(--prisma-text);
  vertical-align: middle;
}

.sen-codigo-pill {
  display: inline-block;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 12px;
  font-weight: 600;
  color: var(--prisma-navy);
  background: #e2e8f0;
  padding: 2px 8px;
  border-radius: 6px;
}

.sen-nome-texto {
  font-weight: 600;
  color: var(--prisma-text);
}

.sen-dica-texto {
  color: var(--prisma-muted);
  font-size: 12.5px;
}

.sen-col-acao {
  text-align: center;
  white-space: nowrap;
}

.btn-icon-senha {
  width: 32px;
  height: 32px;
  border-radius: 7px;
  border: 1px solid var(--prisma-border);
  background: #ffffff;
  color: var(--prisma-navy);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  font-size: 13px;
  transition: all 0.15s ease;
}

.btn-icon-senha:hover {
  background: var(--prisma-navy);
  border-color: var(--prisma-navy);
  color: #ffffff;
  box-shadow: 0 3px 10px rgba(51, 68, 95, 0.22);
}

/* Paginação no padrão azul PRISMA */
.sen-pagination-bar {
  margin-top: 14px;
  padding-top: 12px;
  border-top: 1px solid var(--prisma-border);
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.sen-pagination-info {
  font-size: 12.5px;
  color: var(--prisma-muted);
}

.sen-pagination-info strong {
  color: inherit;
  font-weight: 600;
}

.sen-pagination-list {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  flex-wrap: wrap;
}

.sen-page-link {
  min-width: 32px;
  height: 32px;
  padding: 0 10px;
  border-radius: 7px;
  border: 1px solid var(--prisma-border);
  background: #ffffff;
  color: var(--prisma-navy);
  font-size: 12.5px;
  font-weight: 600;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.sen-page-link:hover:not(.is-disabled):not(.is-active) {
  background: var(--prisma-surface);
  border-color: var(--prisma-glow);
  color: var(--prisma-slate);
}

.sen-page-link.is-active {
  background: var(--prisma-navy);
  border-color: var(--prisma-navy);
  color: #ffffff;
  box-shadow: 0 3px 8px rgba(51, 68, 95, 0.22);
}

.sen-page-link.is-disabled {
  background: var(--prisma-surface);
  border-color: var(--prisma-border);
  color: #94a3b8;
  pointer-events: none;
  cursor: default;
}

.sen-empty-state {
  text-align: center;
  padding: 40px 20px;
  color: var(--prisma-muted);
}

.sen-empty-state i {
  font-size: 34px;
  color: var(--prisma-navy);
  margin-bottom: 10px;
  display: block;
}

.sen-empty-state p {
  margin: 0 0 4px;
  font-size: 14px;
  font-weight: 600;
  color: var(--prisma-text);
}

.sen-empty-state span {
  font-size: 12.5px;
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
}

.modal-box {
  background: var(--bg-700, #132c4e);
  color: var(--text-100, #f1f5f9);
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14));
  border-radius: 12px;
  width: 100%;
  max-width: 480px;
  box-shadow: 0 30px 70px rgba(15, 23, 42, 0.35), 0 0 0 6px rgba(255, 255, 255, 0.6);
  overflow: hidden;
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
  font-size: 16px;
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

.sen-usuario-resumo {
  background: var(--bg-800, #0d213c);
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.12));
  border-radius: 8px;
  padding: 10px 12px;
  margin-bottom: 14px;
  font-size: 12.5px;
  color: var(--text-200, #e2e8f0);
  display: flex;
  flex-direction: column;
  gap: 3px;
}

.sen-usuario-resumo strong {
  color: var(--gold, #d4a94f);
}

.sen-form-group {
  margin-bottom: 14px;
}

.sen-form-group:last-child {
  margin-bottom: 0;
}

.sen-form-group label {
  display: block;
  font-size: 12px;
  font-weight: 500;
  color: var(--text-400, #cbd5e1);
  margin-bottom: 6px;
}

#modalAlterarSenha .sen-modal-input {
  position: relative;
  display: flex;
  align-items: center;
}

#modalAlterarSenha .sen-modal-input > i {
  position: absolute !important;
  left: 12px !important;
  top: 50% !important;
  transform: translateY(-50%);
  z-index: 3;
  pointer-events: none;
  color: var(--gold, #d4a94f) !important;
  font-size: 13px;
}

#modalAlterarSenha input[type="text"],
#modalAlterarSenha input[type="password"] {
  width: 100%;
  height: 36px;
  color: var(--text-100, #f1f5f9) !important;
  background-color: var(--bg-800, #0d213c) !important;
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14)) !important;
  border-radius: 8px;
  padding-left: 36px !important;
  padding-right: 38px !important;
  font-size: 13px;
  box-sizing: border-box;
  position: relative;
  z-index: 1;
}

#modalAlterarSenha input::placeholder {
  color: var(--text-600, #64748b) !important;
}

#modalAlterarSenha input:focus {
  outline: none;
  border-color: var(--gold, #d4a94f) !important;
  box-shadow: 0 0 0 3px rgba(212, 169, 79, 0.18);
}

.sen-toggle-eye {
  position: absolute;
  right: 8px;
  top: 50%;
  transform: translateY(-50%);
  z-index: 4;
  background: transparent;
  border: none;
  color: var(--text-400, #cbd5e1);
  cursor: pointer;
  padding: 4px 6px;
  font-size: 13px;
  border-radius: 6px;
}

.sen-toggle-eye:hover {
  color: var(--gold, #d4a94f);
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

/* SweetAlert2 em azul escuro com fundo esbranquicado */
.swal2-container.swal-sen-container {
  background: var(--prisma-backdrop-light) !important;
  backdrop-filter: blur(4px);
  -webkit-backdrop-filter: blur(4px);
}

.swal-sen-popup {
  background: var(--bg-700, #132c4e) !important;
  color: var(--text-100, #f1f5f9) !important;
  border-radius: 12px !important;
  padding: 22px 24px !important;
  max-width: 480px !important;
  font-family: inherit !important;
  border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14)) !important;
  box-shadow: 0 30px 70px rgba(15, 23, 42, 0.35), 0 0 0 6px rgba(255, 255, 255, 0.6) !important;
}

.swal-sen-titulo {
  font-size: 17px !important;
  font-weight: 600 !important;
  color: var(--text-100, #f1f5f9) !important;
  margin-bottom: 6px !important;
}

.swal-sen-html {
  font-size: 13.5px !important;
  color: var(--text-200, #e2e8f0) !important;
  margin: 8px 0 0 !important;
}

.swal-sen-intro {
  margin: 0;
  line-height: 1.45;
  color: var(--text-200, #e2e8f0);
}

.swal-sen-acoes {
  gap: 8px !important;
  margin-top: 16px !important;
}

.swal-sen-btn {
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

.swal-sen-btn:hover {
  background: #c4973f;
  border-color: #c4973f;
}
</style>

<!-- Cabeçalho da Página (padrão PRISMA) -->
<section class="greeting sen-greeting">
  <div>
    <h2>Alteração de Senhas</h2>
    <p>Localize usuários por código, nome, e-mail ou cargo e redefina a senha de acesso.</p>
  </div>
  <nav class="sen-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Administração</span>
    <span>/</span>
    <strong>Senhas</strong>
  </nav>
</section>

<!-- KPIs Resumo -->
<section class="kpis sen-kpis">
  <div class="card">
    <div class="kpi-label">Usuários Encontrados</div>
    <div class="kpi-value"><?= number_format((int) $total_usuarios_filtr, 0, ',', '.') ?></div>
    <div class="kpi-sub">Total cadastrado no sistema: <?= number_format((int) $total_usuarios_base, 0, ',', '.') ?></div>
  </div>

  <div class="card">
    <div class="kpi-label">Com Dica Cadastrada</div>
    <div class="kpi-value"><?= number_format((int) $total_com_dica, 0, ',', '.') ?></div>
    <div class="kpi-sub">Entre os usuários encontrados</div>
  </div>

  <div class="card">
    <div class="kpi-label">Página Atual</div>
    <div class="kpi-value" id="kpiPaginaAtual"><?= $pagina_atual ?> / <?= $total_paginas ?></div>
    <div class="kpi-sub">Exibindo até <?= $por_pagina ?> nomes por página</div>
  </div>
</section>

<!-- Card de Filtros -->
<section class="card sen-filter-card">
  <div class="card-head">
    <div>
      <div class="card-title">Filtros de Pesquisa</div>
      <div class="card-note">Pesquise por código, nome, e-mail ou cargo para atualizar a listagem.</div>
    </div>
  </div>

  <form method="GET" action="blank.php" id="formFiltroSenhas">
    <input type="hidden" name="pagina" value="administracao/senha">
    <input type="hidden" name="p" value="1">

    <div class="sen-filter-grid">
      <div class="sen-filter-field">
        <label for="filtro_codigo">Código</label>
        <div class="sen-input-icon">
          <i class="fa fa-id-badge"></i>
          <input type="text" id="filtro_codigo" name="filtro_codigo" value="<?= e($filtro_codigo) ?>" placeholder="Ex: USR001...">
        </div>
      </div>

      <div class="sen-filter-field">
        <label for="filtro_nome">Nome</label>
        <div class="sen-input-icon">
          <i class="fa fa-user"></i>
          <input type="text" id="filtro_nome" name="filtro_nome" value="<?= e($filtro_nome) ?>" placeholder="Digite o nome...">
        </div>
      </div>

      <div class="sen-filter-field">
        <label for="filtro_email">E-mail</label>
        <div class="sen-input-icon">
          <i class="fa fa-envelope"></i>
          <input type="text" id="filtro_email" name="filtro_email" value="<?= e($filtro_email) ?>" placeholder="Digite o e-mail...">
        </div>
      </div>

      <div class="sen-filter-field">
        <label for="filtro_cargo">Cargo</label>
        <div class="sen-input-icon">
          <i class="fa fa-briefcase"></i>
          <select id="filtro_cargo" name="filtro_cargo">
            <option value="">Todos os cargos</option>
            <?php foreach ($lista_cargos as $cargoItem): ?>
              <option value="<?= (int) $cargoItem['id'] ?>" <?= ($filtro_cargo === (int) $cargoItem['id']) ? 'selected' : '' ?>>
                <?= e($cargoItem['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>

    <div class="sen-filter-actions">
      <button type="submit" class="btn-prisma btn-prisma-primary">
        <i class="fa fa-search"></i> Filtrar Usuários
      </button>
      <?php if ($tem_filtro_ativo): ?>
        <a href="blank.php?pagina=administracao/senha" class="btn-prisma btn-prisma-ghost">
          <i class="fa fa-times"></i> Limpar Filtros
        </a>
      <?php endif; ?>
    </div>
  </form>
</section>

<!-- Card Principal de Listagem -->
<section class="card">
  <div class="card-head">
    <div>
      <div class="card-title">Listagem de Usuários</div>
      <div class="card-note" id="notaSubtituloListagem">
        <?php if ($total_usuarios_filtr > 0): ?>
          Mostrando <?= $inicio_registro ?> a <?= $fim_registro ?> de <?= number_format((int) $total_usuarios_filtr, 0, ',', '.') ?> usuários · Página <?= $pagina_atual ?> de <?= $total_paginas ?>
        <?php else: ?>
          Nenhum usuário encontrado
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div id="senListagemDinamica">
    <?php if (empty($usuarios_listagem)): ?>
      <div class="sen-empty-state">
        <i class="fa fa-users"></i>
        <p>Nenhum usuário encontrado com os filtros informados.</p>
        <span>Ajuste os critérios de pesquisa ou limpe os filtros para visualizar todos os usuários.</span>
      </div>
    <?php else: ?>
      <div class="sen-table-wrap">
        <table class="sen-table">
          <thead>
            <tr>
              <th>Código</th>
              <th>Nome</th>
              <th>Dica</th>
              <th class="col-acao">Alterar</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($usuarios_listagem as $usr):
                $id_usr     = intval($usr['id']);
                $codigo_usr = (string) ($usr['codigo'] ?? '');
                $nome_usr   = (string) ($usr['nome'] ?? '');
                $dica_usr   = (string) ($usr['dica'] ?? '');
            ?>
              <tr>
                <td>
                  <span class="sen-codigo-pill"><?= e($codigo_usr !== '' ? $codigo_usr : '-') ?></span>
                </td>
                <td>
                  <span class="sen-nome-texto"><?= e($nome_usr) ?></span>
                </td>
                <td>
                  <span class="sen-dica-texto"><?= e($dica_usr !== '' ? $dica_usr : 'Sem dica cadastrada') ?></span>
                </td>
                <td class="sen-col-acao">
                  <button type="button"
                          class="btn-icon-senha"
                          title="Alterar Senha"
                          aria-label="Alterar Senha de <?= e($nome_usr) ?>"
                          onclick="abrirModalSenha(
                            <?= $id_usr ?>,
                            <?= e(json_encode($codigo_usr, JSON_UNESCAPED_UNICODE)) ?>,
                            <?= e(json_encode($nome_usr, JSON_UNESCAPED_UNICODE)) ?>,
                            <?= e(json_encode($dica_usr, JSON_UNESCAPED_UNICODE)) ?>
                          );">
                    <i class="fa fa-key"></i>
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($total_paginas > 1):
          $janela = 2;
          $pag_inicio = max(1, $pagina_atual - $janela);
          $pag_fim    = min($total_paginas, $pagina_atual + $janela);
      ?>
        <div class="sen-pagination-bar">
          <div class="sen-pagination-info">
            Mostrando <strong><?= $inicio_registro ?></strong> a <strong><?= $fim_registro ?></strong> de <strong><?= number_format((int) $total_usuarios_filtr, 0, ',', '.') ?></strong> usuários · Página <strong><?= $pagina_atual ?></strong> de <strong><?= $total_paginas ?></strong>
          </div>

          <nav class="sen-pagination-list" aria-label="Paginação de usuários">
            <a href="<?= $pagina_atual > 1 ? e(urlPaginaSenha(1, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) : 'javascript:void(0)' ?>"
               data-page="1"
               class="sen-page-link <?= $pagina_atual <= 1 ? 'is-disabled' : '' ?>"
               title="Primeira página"
               aria-label="Primeira página">
              <i class="fa fa-angle-double-left"></i>
            </a>

            <a href="<?= $pagina_atual > 1 ? e(urlPaginaSenha($pagina_atual - 1, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) : 'javascript:void(0)' ?>"
               data-page="<?= max(1, $pagina_atual - 1) ?>"
               class="sen-page-link <?= $pagina_atual <= 1 ? 'is-disabled' : '' ?>"
               title="Página anterior"
               aria-label="Página anterior">
              <i class="fa fa-angle-left"></i> Anterior
            </a>

            <?php if ($pag_inicio > 1): ?>
              <a href="<?= e(urlPaginaSenha(1, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) ?>" data-page="1" class="sen-page-link">1</a>
              <?php if ($pag_inicio > 2): ?>
                <span class="sen-page-link is-disabled">...</span>
              <?php endif; ?>
            <?php endif; ?>

            <?php for ($i = $pag_inicio; $i <= $pag_fim; $i++): ?>
              <a href="<?= e(urlPaginaSenha($i, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) ?>"
                 data-page="<?= $i ?>"
                 class="sen-page-link <?= $i === $pagina_atual ? 'is-active' : '' ?>"
                 <?= $i === $pagina_atual ? 'aria-current="page"' : '' ?>>
                <?= $i ?>
              </a>
            <?php endfor; ?>

            <?php if ($pag_fim < $total_paginas): ?>
              <?php if ($pag_fim < $total_paginas - 1): ?>
                <span class="sen-page-link is-disabled">...</span>
              <?php endif; ?>
              <a href="<?= e(urlPaginaSenha($total_paginas, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) ?>" data-page="<?= $total_paginas ?>" class="sen-page-link"><?= $total_paginas ?></a>
            <?php endif; ?>

            <a href="<?= $pagina_atual < $total_paginas ? e(urlPaginaSenha($pagina_atual + 1, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) : 'javascript:void(0)' ?>"
               data-page="<?= min($total_paginas, $pagina_atual + 1) ?>"
               class="sen-page-link <?= $pagina_atual >= $total_paginas ? 'is-disabled' : '' ?>"
               title="Próxima página"
               aria-label="Próxima página">
              Próxima <i class="fa fa-angle-right"></i>
            </a>

            <a href="<?= $pagina_atual < $total_paginas ? e(urlPaginaSenha($total_paginas, $filtro_codigo, $filtro_nome, $filtro_email, $filtro_cargo)) : 'javascript:void(0)' ?>"
               data-page="<?= $total_paginas ?>"
               class="sen-page-link <?= $pagina_atual >= $total_paginas ? 'is-disabled' : '' ?>"
               title="Última página"
               aria-label="Última página">
              <i class="fa fa-angle-double-right"></i>
            </a>
          </nav>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<!-- Modal Popup de Alteração de Senha -->
<div id="modalAlterarSenha" class="modal-overlay" style="display: none;">
  <div class="modal-box">
    <form method="POST" action="blank.php?pagina=administracao/senha" id="formAlterarSenha">
      <input type="hidden" name="acao" value="alterar_senha">
      <input type="hidden" name="usuario_id" id="modal_usuario_id" value="">

      <div class="modal-header-custom">
        <h4><i class="fa fa-key"></i> Alterar Senha do Usuário</h4>
        <button type="button" class="modal-close-btn" onclick="fecharModalSenha()" aria-label="Fechar modal">×</button>
      </div>

      <div class="modal-body-custom">
        <div class="sen-usuario-resumo">
          <div>Código: <strong id="resumo_codigo">-</strong></div>
          <div>Usuário: <strong id="resumo_nome">-</strong></div>
        </div>

        <div class="sen-form-group">
          <label for="modal_nova_senha">Nova Senha</label>
          <div class="sen-modal-input">
            <i class="fa fa-lock"></i>
            <input type="password" id="modal_nova_senha" name="nova_senha" required minlength="4" autocomplete="new-password" placeholder="Digite a nova senha...">
            <button type="button" class="sen-toggle-eye" onclick="alternarVisibilidade('modal_nova_senha', this)" title="Mostrar/Ocultar senha">
              <i class="fa fa-eye"></i>
            </button>
          </div>
        </div>

        <div class="sen-form-group">
          <label for="modal_confirma_senha">Confirmar Nova Senha</label>
          <div class="sen-modal-input">
            <i class="fa fa-lock"></i>
            <input type="password" id="modal_confirma_senha" name="confirma_senha" required minlength="4" autocomplete="new-password" placeholder="Repita a nova senha...">
            <button type="button" class="sen-toggle-eye" onclick="alternarVisibilidade('modal_confirma_senha', this)" title="Mostrar/Ocultar senha">
              <i class="fa fa-eye"></i>
            </button>
          </div>
        </div>

        <div class="sen-form-group">
          <label for="modal_dica">Dica de Senha (Opcional)</label>
          <div class="sen-modal-input">
            <i class="fa fa-lightbulb-o"></i>
            <input type="text" id="modal_dica" name="dica" maxlength="255" placeholder="Ex: Nome do primeiro pet + ano...">
          </div>
        </div>
      </div>

      <div class="modal-footer-custom">
        <button type="button" class="btn-prisma btn-prisma-ghost" onclick="fecharModalSenha()">Cancelar</button>
        <button type="submit" class="btn-prisma btn-prisma-primary" id="btnSalvarSenha">
          <i class="fa fa-save"></i> Salvar Nova Senha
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

<script>
const FUNDO_ESBRANQUICADO_SEN = 'rgba(241, 245, 249, 0.72)';
const TEMPO_TOAST_SEN = 2200;
let paginaAtualSen = <?= (int) $pagina_atual ?>;
let controllerPaginacaoSen = null;

function escaparHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
}

const ALERTA_SEN_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_ESBRANQUICADO_SEN,
    customClass: {
        container: 'swal-sen-container',
        popup: 'swal-sen-popup',
        title: 'swal-sen-titulo',
        htmlContainer: 'swal-sen-html',
        actions: 'swal-sen-acoes',
        confirmButton: 'swal-sen-btn',
        cancelButton: 'swal-sen-btn'
    }
};

function alertaSen(opcoes) {
    const config = Object.assign({}, ALERTA_SEN_BASE, opcoes);
    if (config.mensagem !== undefined) {
        config.html = '<p class="swal-sen-intro">' + escaparHtml(String(config.mensagem)) + '</p>';
        delete config.mensagem;
    }
    return Swal.fire(config);
}

function garantirEstiloToastSen() {
    if (document.getElementById('sen-toast-estilo')) return;

    const estilo = document.createElement('style');
    estilo.id = 'sen-toast-estilo';
    estilo.textContent = [
        '.sen-toast-area {',
        '  position: fixed; top: 22px; right: 22px; z-index: 2000;',
        '  pointer-events: none;',
        '}',
        '.sen-toast {',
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
        '  animation: sen-toast-entrada 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;',
        '}',
        '.sen-toast.is-saindo {',
        '  animation: sen-toast-saida 0.35s ease-in both;',
        '}',
        '.sen-toast-icone {',
        '  position: relative; flex-shrink: 0;',
        '  width: 42px; height: 42px; border-radius: 50%;',
        '  display: flex; align-items: center; justify-content: center;',
        '  background: linear-gradient(135deg, #34d399, #059669);',
        '  color: #ffffff; font-size: 20px;',
        '  box-shadow: 0 6px 16px rgba(16,185,129,0.35);',
        '  animation: sen-toast-icone 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.15s both;',
        '}',
        '.sen-toast-icone::after {',
        '  content: ""; position: absolute; inset: -6px; border-radius: 50%;',
        '  border: 2px solid rgba(16,185,129,0.45);',
        '  animation: sen-toast-pulso 1.8s ease-out 0.6s infinite;',
        '}',
        '.sen-toast-corpo { min-width: 0; display: flex; flex-direction: column; gap: 2px; }',
        '.sen-toast-titulo {',
        '  font-size: 14px; font-weight: 600; letter-spacing: 0.01em;',
        '  color: var(--gold, #d4a94f);',
        '}',
        '.sen-toast-texto { font-size: 13px; color: var(--text-200, #e2e8f0); line-height: 1.35; }',
        '.sen-toast-barra {',
        '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
        '  background: rgba(212,169,79,0.15);',
        '}',
        '.sen-toast-progresso {',
        '  height: 100%; width: 100%; transform-origin: left center;',
        '  background: linear-gradient(90deg, var(--gold, #d4a94f), #f5d98a);',
        '  animation: sen-toast-progresso linear both;',
        '}',
        '@keyframes sen-toast-entrada {',
        '  0%   { opacity: 0; transform: translateX(48px) scale(0.94); }',
        '  60%  { opacity: 1; transform: translateX(-6px) scale(1.01); }',
        '  100% { opacity: 1; transform: translateX(0) scale(1); }',
        '}',
        '@keyframes sen-toast-saida {',
        '  to { opacity: 0; transform: translateX(48px) scale(0.96); }',
        '}',
        '@keyframes sen-toast-icone {',
        '  0%   { transform: scale(0) rotate(-40deg); }',
        '  100% { transform: scale(1) rotate(0deg); }',
        '}',
        '@keyframes sen-toast-pulso {',
        '  0%   { transform: scale(0.9); opacity: 0.9; }',
        '  100% { transform: scale(1.7); opacity: 0; }',
        '}',
        '@keyframes sen-toast-progresso {',
        '  from { transform: scaleX(1); }',
        '  to   { transform: scaleX(0); }',
        '}'
    ].join('\n');

    document.head.appendChild(estilo);
}

function areaToastSen() {
    let area = document.getElementById('sen-toast-area');
    if (!area) {
        area = document.createElement('div');
        area.id = 'sen-toast-area';
        area.className = 'sen-toast-area';
        document.body.appendChild(area);
    }
    return area;
}

function mostrarToastSen(titulo, texto) {
    garantirEstiloToastSen();

    return new Promise(function (resolve) {
        const toast = document.createElement('div');
        toast.className = 'sen-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        const icone = document.createElement('div');
        icone.className = 'sen-toast-icone';
        const i = document.createElement('i');
        i.className = 'fa fa-check';
        i.setAttribute('aria-hidden', 'true');
        icone.appendChild(i);

        const corpo = document.createElement('div');
        corpo.className = 'sen-toast-corpo';
        const tituloEl = document.createElement('span');
        tituloEl.className = 'sen-toast-titulo';
        tituloEl.textContent = titulo;
        const textoEl = document.createElement('span');
        textoEl.className = 'sen-toast-texto';
        textoEl.textContent = texto;
        corpo.appendChild(tituloEl);
        corpo.appendChild(textoEl);

        const barra = document.createElement('div');
        barra.className = 'sen-toast-barra';
        const progresso = document.createElement('div');
        progresso.className = 'sen-toast-progresso';
        progresso.style.animationDuration = TEMPO_TOAST_SEN + 'ms';
        barra.appendChild(progresso);

        toast.appendChild(icone);
        toast.appendChild(corpo);
        toast.appendChild(barra);
        areaToastSen().appendChild(toast);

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

        const temporizador = setTimeout(sair, TEMPO_TOAST_SEN);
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

function montarUrlPaginacao(numPagina, ajaxMode) {
    const params = new URLSearchParams();
    params.set('pagina', 'administracao/senha');
    params.set('p', String(numPagina));

    const codigo = (document.getElementById('filtro_codigo')?.value || '').trim();
    const nome   = (document.getElementById('filtro_nome')?.value || '').trim();
    const email  = (document.getElementById('filtro_email')?.value || '').trim();
    const cargo  = (document.getElementById('filtro_cargo')?.value || '').trim();

    if (codigo !== '') params.set('filtro_codigo', codigo);
    if (nome !== '')   params.set('filtro_nome', nome);
    if (email !== '')  params.set('filtro_email', email);
    if (cargo !== '')  params.set('filtro_cargo', cargo);
    if (ajaxMode)      params.set('ajax_paginacao', '1');

    return 'blank.php?' + params.toString();
}

function carregarPaginaSemPiscar(numPagina, atualizarHistorico = true) {
    const alvo = Math.max(1, parseInt(numPagina, 10) || 1);
    const container = document.getElementById('senListagemDinamica');
    if (!container) return;

    if (controllerPaginacaoSen) {
        controllerPaginacaoSen.abort();
    }
    controllerPaginacaoSen = new AbortController();

    container.classList.add('is-carregando');

    fetch(montarUrlPaginacao(alvo, true), {
        method: 'GET',
        cache: 'no-store',
        credentials: 'same-origin',
        signal: controllerPaginacaoSen.signal
    })
    .then(resp => resp.text())
    .then(texto => {
        const data = interpretarRespostaJson(texto);
        if (!data || !data.sucesso) {
            window.location.href = montarUrlPaginacao(alvo, false);
            return;
        }

        container.innerHTML = data.html;
        paginaAtualSen = parseInt(data.pagina_atual, 10) || alvo;

        const kpiEl = document.getElementById('kpiPaginaAtual');
        if (kpiEl && data.kpi_pagina) {
            kpiEl.textContent = data.kpi_pagina;
        }

        const notaEl = document.getElementById('notaSubtituloListagem');
        if (notaEl && data.nota_subtitulo) {
            notaEl.textContent = data.nota_subtitulo;
        }

        if (atualizarHistorico && window.history && typeof window.history.pushState === 'function') {
            window.history.pushState({ paginaSen: paginaAtualSen }, '', montarUrlPaginacao(paginaAtualSen, false));
        }
    })
    .catch(err => {
        if (err && err.name === 'AbortError') return;
        window.location.href = montarUrlPaginacao(alvo, false);
    })
    .finally(() => {
        container.classList.remove('is-carregando');
    });
}

function abrirModalSenha(id, codigo, nome, dica) {
    document.getElementById('modal_usuario_id').value = id;
    document.getElementById('resumo_codigo').textContent = codigo || '-';
    document.getElementById('resumo_nome').textContent = nome || '-';

    const inputNova = document.getElementById('modal_nova_senha');
    const inputConf = document.getElementById('modal_confirma_senha');
    inputNova.type = 'password';
    inputConf.type = 'password';
    inputNova.value = '';
    inputConf.value = '';
    document.getElementById('modal_dica').value = dica || '';

    document.querySelectorAll('#modalAlterarSenha .sen-toggle-eye i').forEach(ic => {
        ic.className = 'fa fa-eye';
    });

    document.getElementById('modalAlterarSenha').style.display = 'flex';
    setTimeout(() => inputNova.focus(), 60);
}

function fecharModalSenha() {
    document.getElementById('modalAlterarSenha').style.display = 'none';
}

function alternarVisibilidade(inputId, btn) {
    const campo = document.getElementById(inputId);
    const icone = btn ? btn.querySelector('i') : null;
    if (!campo) return;

    if (campo.type === 'password') {
        campo.type = 'text';
        if (icone) icone.className = 'fa fa-eye-slash';
    } else {
        campo.type = 'password';
        if (icone) icone.className = 'fa fa-eye';
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const container = document.getElementById('senListagemDinamica');
    if (container) {
        container.addEventListener('click', function (e) {
            const link = e.target.closest('a.sen-page-link');
            if (!link) return;
            if (link.classList.contains('is-disabled') || link.classList.contains('is-active')) {
                e.preventDefault();
                return;
            }
            const pageNum = link.getAttribute('data-page');
            if (pageNum) {
                e.preventDefault();
                carregarPaginaSemPiscar(parseInt(pageNum, 10), true);
            }
        });
    }

    window.addEventListener('popstate', function () {
        const params = new URLSearchParams(window.location.search);
        const pHist = parseInt(params.get('p') || '1', 10) || 1;
        carregarPaginaSemPiscar(pHist, false);
    });

    const formSenha = document.getElementById('formAlterarSenha');
    if (formSenha) {
        formSenha.onsubmit = function (e) {
            e.preventDefault();

            const novaSenha = document.getElementById('modal_nova_senha').value;
            const confirmaSenha = document.getElementById('modal_confirma_senha').value;

            if (novaSenha.length < 4) {
                alertaSen({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Informe uma nova senha com pelo menos 4 caracteres.'
                });
                return false;
            }

            if (novaSenha !== confirmaSenha) {
                alertaSen({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'A confirmação da senha não confere com a nova senha.'
                });
                return false;
            }

            const formData = new FormData(formSenha);
            const btnSubmit = document.getElementById('btnSalvarSenha');
            const textoOriginal = '<i class="fa fa-save"></i> Salvar Nova Senha';

            if (btnSubmit) {
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Salvando...';
            }

            fetch(formSenha.action, {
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
                    fecharModalSenha();
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.innerHTML = textoOriginal;
                    }
                    mostrarToastSen('Senha atualizada', data.mensagem || 'Senha do usuário alterada com sucesso!').then(() => {
                        carregarPaginaSemPiscar(paginaAtualSen, false);
                    });
                } else {
                    alertaSen({
                        icon: 'error',
                        title: 'Atenção',
                        mensagem: data.mensagem
                    });
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.innerHTML = textoOriginal;
                    }
                }
            })
            .catch(() => {
                alertaSen({
                    icon: 'error',
                    title: 'Erro Crítico',
                    mensagem: 'Ocorreu um erro ao enviar os dados.'
                });
                if (btnSubmit) {
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = textoOriginal;
                }
            });

            return false;
        };
    }
});

window.addEventListener('click', function (event) {
    const modal = document.getElementById('modalAlterarSenha');
    if (event.target === modal) {
        fecharModalSenha();
    }
});
</script>