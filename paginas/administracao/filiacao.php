<?php
/**
 * PRISMA - Página Gerenciamento de Filiação
 * Lógica original de filiacao.php, com o layout padrão de documentos.php
 * Local: /prisma/administracao/filiacao.php
 */

// Inicia o buffer de saída para evitar que qualquer saída acidental corrompa o JSON das requisições AJAX
ob_start();

if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: ../../blank.php?pagina=administracao/filiacao");
    exit();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (file_exists(__DIR__ . '/../../includes/conexao.php')) {
    require_once __DIR__ . '/../../includes/conexao.php';
}

if (!function_exists('e')) {
    function e($valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

// Função auxiliar para exibir apenas o primeiro e o último nome no cabeçalho do card
function primeiroEUltimoNomeCabecalho($nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim((string) $nome)), 'strlen'));
    if (empty($partes)) {
        return '';
    }
    return (count($partes) === 1) ? $partes[0] : $partes[0] . ' ' . end($partes);
}

// Função auxiliar para obter as iniciais (primeira e última palavra) no mesmo padrão de documentos.php
function iniciaisAlunoFil(string $nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim($nome)), 'strlen'));
    if (empty($partes)) {
        return '?';
    }
    $primeira = mb_substr($partes[0], 0, 1, 'UTF-8');
    $ultima   = count($partes) > 1 ? mb_substr(end($partes), 0, 1, 'UTF-8') : '';
    return mb_strtoupper($primeira . $ultima, 'UTF-8');
}

// Processamento de exclusão na tabela filiacao via AJAX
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
            $stmt = $pdo->prepare("DELETE FROM filiacao WHERE id = :id");
            $stmt->execute([':id' => $id_excluir]);

            echo json_encode(['sucesso' => true, 'mensagem' => 'Registro de filiação excluído com sucesso!'], $flags_json);
        } catch (Throwable $e) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'Erro ao excluir: ' . $e->getMessage()], $flags_json);
        }
    } else {
        echo json_encode(['sucesso' => false, 'mensagem' => 'Erro de conexão com o banco de dados.'], $flags_json);
    }
    exit();
}

// Inclusão e alteração de filiação via AJAX (mesma rota da exclusão, banco prisma)
if (isset($_GET['acao']) && $_GET['acao'] === 'salvar') {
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
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $responder(false, 'Método de requisição inválido.');
    }

    $acao_post   = trim($_POST['acao'] ?? '');
    $id_post     = intval($_POST['id'] ?? 0);
    $aluno_post  = intval($_POST['alunoId'] ?? 0);
    $tipo_post   = trim($_POST['tipo'] ?? '');
    $rep_post    = intval($_POST['representanteId'] ?? 0);

    if ($tipo_post === '' || $rep_post <= 0) {
        $responder(false, 'Preencha todos os campos obrigatórios (Tipo e Responsável).');
    }

    try {
        if ($acao_post === 'inserir') {
            if ($aluno_post <= 0) {
                $responder(false, 'Selecione o aluno para o novo registro.');
            }
            $st = $pdo->prepare("INSERT INTO filiacao (alunoId, tipo, representanteId) VALUES (:alunoId, :tipo, :representanteId)");
            $st->execute([':alunoId' => $aluno_post, ':tipo' => $tipo_post, ':representanteId' => $rep_post]);
            $responder(true, 'Novo registro de filiação cadastrado com sucesso!');

        } elseif ($acao_post === 'alterar') {
            if ($id_post <= 0) {
                $responder(false, 'ID de filiação inválido para alteração.');
            }
            $st = $pdo->prepare("UPDATE filiacao SET tipo = :tipo, representanteId = :representanteId WHERE id = :id");
            $st->execute([':tipo' => $tipo_post, ':representanteId' => $rep_post, ':id' => $id_post]);
            $responder(true, 'Registro de filiação alterado com sucesso!');

        } else {
            $responder(false, 'Ação desconhecida.');
        }
    } catch (Throwable $e) {
        $responder(false, 'Erro ao salvar no banco de dados: ' . $e->getMessage());
    }
}

// Parâmetros de Filtro e Paginação (Apenas 6 cards por página)
$filtro_busca = trim($_GET['filtro_busca'] ?? '');

$filiacao_lista = [];
$total_registros = 0;
$total_paginas = 1;
$pagina_atual = isset($_GET['p']) ? max(1, intval($_GET['p'])) : 1;
$por_pagina = 6;

$aviso_pesquisa = null;
$responsaveis_lista = [];
$alunos_lista = [];
$filiacoes_existentes_map = [];

// Tipos de filiação aceitos (mesmos valores do select do modal)
$tipos_filiacao = [
    'Mãe',
    'Pai',
    'Tia',
    'Tio',
    'Avô',
    'Avó',
    'Sobrinho',
    'Sobrinha',
    'Madrasta',
    'Padrasto',
    'Responsável Legal',
    'Outro'
];

// Variáveis para as totalizações
$total_alunos_existentes = 0;
$total_alunos_com_filiacao = 0;

if (isset($pdo)) {
    try {
        $stmt_resp = $pdo->query("SELECT id, nome FROM responsaveis ORDER BY nome ASC");
        $responsaveis_lista = $stmt_resp->fetchAll(PDO::FETCH_ASSOC);

        $stmt_aluno = $pdo->query("SELECT id, nome, codigo FROM alunos ORDER BY nome ASC");
        $alunos_lista = $stmt_aluno->fetchAll(PDO::FETCH_ASSOC);

        $stmt_fil_map = $pdo->query("SELECT alunoId, representanteId FROM filiacao");
        while ($row_map = $stmt_fil_map->fetch(PDO::FETCH_ASSOC)) {
            $filiacoes_existentes_map[$row_map['alunoId']][] = $row_map['representanteId'];
        }

    } catch (Exception $e) {}

    // 1. Total de alunos existentes
    try {
        $stmt_tot_existentes = $pdo->query("SELECT COUNT(*) FROM alunos");
        $total_alunos_existentes = intval($stmt_tot_existentes->fetchColumn());
    } catch (Exception $e) {}

    // 2. Total de alunos distintos com filiação cadastrada
    try {
        $stmt_tot_com_fil = $pdo->query("SELECT COUNT(DISTINCT alunoId) FROM filiacao");
        $total_alunos_com_filiacao = intval($stmt_tot_com_fil->fetchColumn());
    } catch (Exception $e) {}

    $where_clauses = [];
    $params = [];

    $sql_base = "FROM alunos
                 INNER JOIN filiacao ON alunos.id = filiacao.alunoId
                 LEFT JOIN responsaveis ON filiacao.representanteId = responsaveis.id";

    if (!empty($filtro_busca)) {
        $where_clauses[] = "(alunos.nome LIKE :filtro_nome OR alunos.codigo LIKE :filtro_codigo)";
        $params[':filtro_nome'] = '%' . $filtro_busca . '%';
        $params[':filtro_codigo'] = '%' . $filtro_busca . '%';
    }

    $sql_where = "";
    if (!empty($where_clauses)) {
        $sql_where = " WHERE " . implode(" AND ", $where_clauses);
    }

    $sql_total = "SELECT COUNT(DISTINCT alunos.id) " . $sql_base . $sql_where;
    $stmt_total = $pdo->prepare($sql_total);
    foreach ($params as $key => $val) {
        $stmt_total->bindValue($key, $val);
    }
    $stmt_total->execute();
    $total_registros = $stmt_total->fetchColumn();
    $total_paginas = max(1, ceil($total_registros / $por_pagina));

    if (!empty($filtro_busca) && (int)$total_registros === 0) {
        $stmt_busca_alunos = $pdo->prepare(
            "SELECT id, codigo, nome FROM alunos
             WHERE nome LIKE :busca_nome OR codigo LIKE :busca_codigo
             ORDER BY nome ASC
             LIMIT 6"
        );
        $stmt_busca_alunos->bindValue(':busca_nome', '%' . $filtro_busca . '%');
        $stmt_busca_alunos->bindValue(':busca_codigo', '%' . $filtro_busca . '%');
        $stmt_busca_alunos->execute();
        $alunos_encontrados = $stmt_busca_alunos->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($alunos_encontrados)) {
            $ids_encontrados = implode(',', array_map('intval', array_column($alunos_encontrados, 'id')));
            $stmt_com_filiacao = $pdo->query("SELECT DISTINCT alunoId FROM filiacao WHERE alunoId IN ($ids_encontrados)");
            $ids_com_filiacao = array_map('intval', $stmt_com_filiacao->fetchAll(PDO::FETCH_COLUMN));

            $nomes_sem_filiacao = [];
            foreach ($alunos_encontrados as $al) {
                if (!in_array((int)$al['id'], $ids_com_filiacao, true)) {
                    $nomes_sem_filiacao[] = ['codigo' => $al['codigo'], 'nome' => $al['nome']];
                }
            }

            if (!empty($nomes_sem_filiacao)) {
                $aviso_pesquisa = [
                    'tipo'   => 'sem_filiacao',
                    'alunos' => array_slice($nomes_sem_filiacao, 0, 5),
                    'mais'   => count($alunos_encontrados) > 5
                ];
            }
        } else {
            $aviso_pesquisa = ['tipo' => 'nao_encontrado'];
        }
    }

    if ($pagina_atual > $total_paginas) {
        $pagina_atual = $total_paginas;
    }

    $offset = ($pagina_atual - 1) * $por_pagina;

    $sql_alunos_pag = "SELECT DISTINCT alunos.id, alunos.nome
                       " . $sql_base . "
                       " . $sql_where . "
                       ORDER BY alunos.nome ASC
                       LIMIT :limit OFFSET :offset";

    $stmt_pag = $pdo->prepare($sql_alunos_pag);
    foreach ($params as $key => $val) {
        $stmt_pag->bindValue($key, $val);
    }
    $stmt_pag->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
    $stmt_pag->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt_pag->execute();
    $ids_alunos_rows = $stmt_pag->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($ids_alunos_rows)) {
        $ids_alunos = array_column($ids_alunos_rows, 'id');
        $in_ids = implode(',', array_map('intval', $ids_alunos));

        $sql_detalhes = "SELECT alunos.id as aluno_id, alunos.codigo, alunos.nome as aluno_nome,
                                alunos.situacao as aluno_situacao,
                                filiacao.id as filiacao_id, filiacao.tipo, filiacao.representanteId,
                                responsaveis.nome as responsavel_nome
                         FROM alunos
                         INNER JOIN filiacao ON alunos.id = filiacao.alunoId
                         LEFT JOIN responsaveis ON filiacao.representanteId = responsaveis.id
                         WHERE alunos.id IN ($in_ids)
                         ORDER BY alunos.nome ASC, filiacao.tipo ASC";

        $stmt_detalhes = $pdo->query($sql_detalhes);
        $registros_brutos = $stmt_detalhes->fetchAll(PDO::FETCH_ASSOC);

        foreach ($registros_brutos as $row) {
            $a_id = $row['aluno_id'];
            if (!isset($filiacao_lista[$a_id])) {
                $filiacao_lista[$a_id] = [
                    'codigo' => $row['codigo'],
                    'nome' => $row['aluno_nome'],
                    'situacao' => $row['aluno_situacao'] ?? 'ATIVO',
                    'familiares' => []
                ];
            }
            $filiacao_lista[$a_id]['familiares'][] = [
                'filiacao_id' => $row['filiacao_id'],
                'tipo' => $row['tipo'],
                'representanteId' => $row['representanteId'],
                'responsavel_nome' => $row['responsavel_nome'] ?? 'Não vinculado'
            ];
        }
    }
}

// Cálculo da porcentagem com até 4 casas decimais e formatação brasileira
$porcentagem_bruta = ($total_alunos_existentes > 0) ? (($total_alunos_com_filiacao / $total_alunos_existentes) * 100) : 0;
$porcentagem_formatada = rtrim(rtrim(number_format($porcentagem_bruta, 4, ',', '.'), '0'), ',') . '%';

$url_css_filiacao = '/prisma/estilos/filiacao.css';
$url_js_filiacao  = '/prisma/scripts/filiacao.js';
$raiz_site = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
$versao_css_filiacao = @filemtime($raiz_site . $url_css_filiacao) ?: 1;
$versao_js_filiacao  = @filemtime($raiz_site . $url_js_filiacao) ?: 1;

if (ob_get_length()) {
    ob_end_clean();
}
?>

<!-- Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

<!-- Estilos da página de Filiação (padrão PRISMA) -->
<link rel="stylesheet" href="<?= e($url_css_filiacao . '?v=' . $versao_css_filiacao) ?>">

<!-- Cabeçalho da Página (padrão PRISMA) -->
<section class="greeting fil-greeting">
  <div>
    <h2>Gerenciamento de Filiação</h2>
    <p>Alunos com registros de filiação cadastrados no sistema.</p>
  </div>
  <nav class="fil-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Administração</span>
    <span>/</span>
    <strong>Filiação</strong>
  </nav>
</section>

<!-- KPIs Resumo -->
<section class="kpis fil-kpis">
  <div class="card">
    <div class="kpi-label">Alunos com Filiação</div>
    <div class="kpi-value" id="contadorRegistros"><?= number_format((int) $total_registros, 0, ',', '.') ?></div>
    <div class="kpi-sub">Total com filiação cadastrada: <?= number_format($total_alunos_com_filiacao, 0, ',', '.') ?></div>
  </div>

  <div class="card">
    <div class="kpi-label">Cobertura de Filiação</div>
    <div class="kpi-value"><?= e($porcentagem_formatada) ?></div>
    <div class="kpi-sub">Base de <?= number_format($total_alunos_existentes, 0, ',', '.') ?> alunos cadastrados</div>
  </div>

  <div class="card">
    <div class="kpi-label">Tipos de Filiação</div>
    <div class="kpi-value"><?= count($tipos_filiacao) ?></div>
    <div class="kpi-sub">Vínculos de parentesco disponíveis</div>
  </div>
</section>

<!-- Card de Pesquisa / Filtro -->
<section class="card fil-filter-card">
  <form method="GET" action="blank.php" class="fil-filter-form">
    <input type="hidden" name="pagina" value="administracao/filiacao">

    <div class="fil-filter-field">
      <label for="filtro_busca">Pesquisar por Nome ou Código do Aluno</label>
      <div class="fil-input-icon">
        <i class="fa fa-search"></i>
        <input type="text" id="filtro_busca" name="filtro_busca" value="<?= e($filtro_busca) ?>" placeholder="Digite o nome ou código do aluno...">
      </div>
    </div>

    <div class="fil-filter-actions">
      <button type="submit" class="btn-prisma btn-prisma-primary">
        <i class="fa fa-filter"></i> Filtrar
      </button>
      <?php if (!empty($filtro_busca)): ?>
        <a href="blank.php?pagina=administracao/filiacao" class="btn-prisma btn-prisma-ghost" title="Limpar Filtros">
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
      <div class="card-title">Alunos com familiares cadastrados</div>
      <div class="card-note">
        Exibindo <?= count($filiacao_lista) ?> de <?= number_format((int) $total_registros, 0, ',', '.') ?> aluno(s) encontrado(s)
      </div>
    </div>

    <button type="button" class="btn-prisma btn-prisma-primary" onclick="abrirModalNovo()">
      <i class="fa fa-plus"></i> Novo Registro
    </button>
  </div>

  <?php if (empty($filiacao_lista)): ?>
    <div class="fil-empty-state">
      <i class="fa fa-users"></i>
      <p>Nenhum aluno com registro de filiação encontrado.</p>
      <span>Clique em <strong>Novo Registro</strong> para vincular um responsável a um aluno.</span>
    </div>
  <?php else: ?>
    <div class="row-alunos">
      <?php foreach ($filiacao_lista as $aluno_id => $aluno): ?>
        <?php
            $codigo_aluno   = trim((string) ($aluno['codigo'] ?? ''));
            $nome_aluno     = (string) ($aluno['nome'] ?? '');
            $situacao_aluno = strtoupper(trim($aluno['situacao'] ?? 'ATIVO'));
            $is_ativo       = ($situacao_aluno === 'ATIVO' || $situacao_aluno == '1');

            $url_foto_aluno = '';
            if ($codigo_aluno !== '' && $raiz_site !== '' && !preg_match('/[\/\\\\\\\\]|\\.\\./', $codigo_aluno)) {
                $candidatos_relativos = [
                    '/prisma/uploads/alunos/' . $codigo_aluno . '.jpg',
                    '/prisma/uploads/alunos/' . strtolower($codigo_aluno) . '.jpg',
                    '/prisma/uploads/alunos/' . strtoupper($codigo_aluno) . '.jpg',
                ];
                foreach ($candidatos_relativos as $rel) {
                    if (is_file($raiz_site . $rel)) {
                        $url_foto_aluno = $rel . '?v=' . filemtime($raiz_site . $rel);
                        break;
                    }
                }
            }

            $qtd_familiares = count($aluno['familiares']);
        ?>
        <article class="aluno-card <?= (!$is_ativo) ? 'inativo' : '' ?>">
          <div class="aluno-card-header" title="<?= e($nome_aluno) ?>">
            <span class="aluno-card-nome"><?= e(primeiroEUltimoNomeCabecalho($nome_aluno)) ?></span>
            <?php if ($codigo_aluno !== ''): ?>
              <span class="aluno-card-codigo">#<?= e($codigo_aluno) ?></span>
            <?php endif; ?>
          </div>

          <div class="aluno-card-body">
            <div class="fil-aluno-foto-wrap">
              <div class="fil-aluno-foto">
                <?php if ($url_foto_aluno !== ''): ?>
                  <img src="<?= e($url_foto_aluno) ?>" alt="Foto de <?= e($nome_aluno) ?>" loading="lazy">
                <?php else: ?>
                  <span class="fil-aluno-iniciais" aria-hidden="true"><?= e(iniciaisAlunoFil($nome_aluno)) ?></span>
                <?php endif; ?>
              </div>
            </div>

            <div class="filiacao-familiares">
              <div class="filiacao-familiares-titulo">
                <i class="fa fa-users"></i> Familiares (<?= $qtd_familiares ?>)
              </div>

              <?php foreach ($aluno['familiares'] as $fam): ?>
                <div class="filiacao-item">
                  <span class="filiacao-item-tipo">
                    <i class="fa fa-tag"></i> <?= e($fam['tipo']) ?>
                  </span>
                  <div class="filiacao-item-linha">
                    <span class="filiacao-item-nome" title="<?= e($fam['responsavel_nome']) ?>"><?= e($fam['responsavel_nome']) ?></span>

                    <div class="filiacao-item-acoes">
                      <button type="button" class="btn-icon-acao editar" title="Alterar Filiação" aria-label="Alterar Filiação"
                              onclick="abrirModalEditar(
                                <?= intval($fam['filiacao_id']) ?>,
                                <?= e(json_encode($fam['tipo'])) ?>,
                                <?= intval($fam['representanteId']) ?>
                              );">
                        <i class="fa fa-pencil"></i>
                      </button>

                      <button type="button" class="btn-icon-acao excluir" title="Excluir Filiação" aria-label="Excluir Filiação"
                              onclick="confirmarExclusao(
                                <?= intval($fam['filiacao_id']) ?>,
                                <?= e(json_encode($aluno['nome'])) ?>
                              );">
                        <i class="fa fa-trash-o"></i>
                      </button>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($total_paginas > 1): ?>
    <?php
        $query_params = [];
        if (!empty($filtro_busca)) $query_params['filtro_busca'] = $filtro_busca;
        $query_params['pagina'] = 'administracao/filiacao';
    ?>
    <div class="paginacao-container">
      <div class="paginacao-info">
        Página <strong><?= $pagina_atual ?></strong> de <strong><?= $total_paginas ?></strong>
      </div>
      <ul class="pagination-custom">
        <?php $query_params['p'] = 1; ?>
        <li class="<?= ($pagina_atual <= 1) ? 'disabled' : '' ?>">
          <a href="<?= ($pagina_atual > 1) ? 'blank.php?' . http_build_query($query_params) : '#' ?>" title="Primeira Página">
            <i class="fa fa-angle-double-left"></i>
          </a>
        </li>
        <?php $query_params['p'] = $pagina_atual - 1; ?>
        <li class="<?= ($pagina_atual <= 1) ? 'disabled' : '' ?>">
          <a href="<?= ($pagina_atual > 1) ? 'blank.php?' . http_build_query($query_params) : '#' ?>" title="Página Anterior">
            <i class="fa fa-angle-left"></i> Anterior
          </a>
        </li>

        <?php
            $inicio_pag = max(1, $pagina_atual - 2);
            $fim_pag    = min($total_paginas, $pagina_atual + 2);
            for ($i = $inicio_pag; $i <= $fim_pag; $i++):
                $query_params['p'] = $i;
        ?>
          <li class="<?= ($i === $pagina_atual) ? 'active' : '' ?>">
            <a href="blank.php?<?= http_build_query($query_params) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>

        <?php $query_params['p'] = $pagina_atual + 1; ?>
        <li class="<?= ($pagina_atual >= $total_paginas) ? 'disabled' : '' ?>">
          <a href="<?= ($pagina_atual < $total_paginas) ? 'blank.php?' . http_build_query($query_params) : '#' ?>" title="Próxima Página">
            Próxima <i class="fa fa-angle-right"></i>
          </a>
        </li>
        <?php $query_params['p'] = $total_paginas; ?>
        <li class="<?= ($pagina_atual >= $total_paginas) ? 'disabled' : '' ?>">
          <a href="<?= ($pagina_atual < $total_paginas) ? 'blank.php?' . http_build_query($query_params) : '#' ?>" title="Última Página">
            <i class="fa fa-angle-double-right"></i>
          </a>
        </li>
      </ul>
    </div>
  <?php endif; ?>
</section>

<!-- Modal de Cadastro / Alteração de Filiação -->
<div id="modalFiliacao" class="modal-overlay" style="display: none;">
  <div class="modal-box">
    <form method="POST" action="blank.php?pagina=administracao/filiacao&amp;acao=salvar" id="formSalvarFiliacao">
      <input type="hidden" name="acao" id="acaoModal" value="alterar">
      <input type="hidden" name="id" id="id_filiacao" value="">

      <div class="modal-header-custom">
        <h4 id="tituloModal"><i class="fa fa-users"></i> Alterar Filiação</h4>
        <button type="button" class="modal-close-btn" onclick="fecharModal()" aria-label="Fechar modal">×</button>
      </div>

      <div class="modal-body-custom">
        <!-- Campo Aluno (Visível e obrigatório apenas na Inclusão) -->
        <div class="fil-form-group" id="grupo_aluno" style="display: none;">
          <label for="modal_aluno_id">Aluno</label>
          <select class="select2-pesquisa" id="modal_aluno_id" name="alunoId">
            <option value="">Selecione ou pesquise o aluno...</option>
            <?php foreach ($alunos_lista as $aluno): ?>
              <option value="<?= (int) $aluno['id'] ?>"><?= e($aluno['codigo'] . ' - ' . $aluno['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="fil-form-group">
          <label for="modal_tipo">Tipo de Filiação</label>
          <div class="fil-input-icon">
            <i class="fa fa-tag"></i>
            <select id="modal_tipo" name="tipo" required>
              <option value="">Selecione o tipo...</option>
              <?php foreach ($tipos_filiacao as $tipo_fil): ?>
                <option value="<?= e($tipo_fil) ?>"><?= e($tipo_fil) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="fil-form-group" style="margin-bottom: 0;">
          <label for="modal_representante_id">Responsável</label>
          <select class="select2-pesquisa" id="modal_representante_id" name="representanteId" required>
            <option value="">Selecione ou pesquise o responsável...</option>
            <?php foreach ($responsaveis_lista as $resp): ?>
              <option value="<?= (int) $resp['id'] ?>"><?= e($resp['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="modal-footer-custom">
        <button type="button" class="btn-prisma btn-prisma-ghost" onclick="fecharModal()">Cancelar</button>
        <button type="submit" class="btn-prisma btn-prisma-primary" id="btnSalvarModal">
          <i class="fa fa-save"></i> Salvar Alterações
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Garante jQuery e SweetAlert2 caso o template ainda não os tenha carregado -->
<script>
if (typeof window.jQuery === 'undefined') {
    document.write('<script src="https://code.jquery.com/jquery-3.7.1.min.js"><\/script>');
}
if (typeof window.Swal === 'undefined') {
    document.write('<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"><\/script>');
}
</script>

<!-- Select2 JS -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<!-- Dados vindos do PHP para o script da página -->
<script>
window.mapFiliacoesExistentes = <?= json_encode($filiacoes_existentes_map) ?>;
window.avisoPesquisa = <?= json_encode($aviso_pesquisa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<!-- Script de gerenciamento da página (arquivo externo) -->
<script src="<?= e($url_js_filiacao . '?v=' . $versao_js_filiacao) ?>"></script>