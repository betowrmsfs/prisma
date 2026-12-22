<?php
/**
 * PRISMA - Página Gerenciamento de Documentos
 * Local: /prisma/administracao/documentos.php (incluída pelo template.php)
 */

ob_start();

if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: ../blank.php?pagina=administracao/documentos");
    exit();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($pdo)) {
    if (file_exists(__DIR__ . '/../includes/conexao.php')) {
        require_once __DIR__ . '/../includes/conexao.php';
    } elseif (file_exists(__DIR__ . '/../../includes/conexao.php')) {
        require_once __DIR__ . '/../../includes/conexao.php';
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

// Função auxiliar para exibir apenas o primeiro e o último nome no cabeçalho do card
function primeiroEUltimoNomeCabecalho($nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim((string) $nome)), 'strlen'));
    if (empty($partes)) {
        return '';
    }
    return (count($partes) === 1) ? $partes[0] : $partes[0] . ' ' . end($partes);
}

// Função auxiliar para obter as iniciais (primeira e última palavra) no mesmo padrão de alunos.php
function iniciaisAlunoDoc(string $nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim($nome)), 'strlen'));
    if (empty($partes)) {
        return '?';
    }
    $primeira = mb_substr($partes[0], 0, 1, 'UTF-8');
    $ultima   = count($partes) > 1 ? mb_substr(end($partes), 0, 1, 'UTF-8') : '';
    return mb_strtoupper($primeira . $ultima, 'UTF-8');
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
            $stmt_path = $pdo->prepare("SELECT localizacao FROM documentos WHERE id = :id");
            $stmt_path->execute([':id' => $id_excluir]);
            $doc_arq = $stmt_path->fetch(PDO::FETCH_ASSOC);

            if ($doc_arq && !empty($doc_arq['localizacao'])) {
                $caminho_fisico = $_SERVER['DOCUMENT_ROOT'] . $doc_arq['localizacao'];
                if (file_exists($caminho_fisico)) {
                    @unlink($caminho_fisico);
                }
            }

            $stmt = $pdo->prepare("DELETE FROM documentos WHERE id = :id");
            $stmt->execute([':id' => $id_excluir]);

            echo json_encode(['sucesso' => true, 'mensagem' => 'Documento excluído com sucesso!'], $flags_json);
        } catch (Throwable $e) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'Erro ao excluir: ' . $e->getMessage()], $flags_json);
        }
    } else {
        echo json_encode(['sucesso' => false, 'mensagem' => 'Erro de conexão com o banco de dados.'], $flags_json);
    }
    exit();
}

$filtro_busca = trim($_GET['filtro_busca'] ?? '');

$documento_lista = [];
$total_registros = 0;
$total_paginas   = 1;
$pagina_atual    = isset($_GET['p']) ? max(1, intval($_GET['p'])) : 1;
$por_pagina      = 6;

$aviso_pesquisa = null;
$alunos_lista   = [];

// Variáveis para as totalizações
$total_alunos_existentes     = 0;
$total_alunos_com_documentos = 0;

$tipos_documentos = [
    'Avaliação Médica',
    'Carteira de Vacinação',
    'Certidão de Nascimento',
    'CPF',
    'Declarações',
    'Histórico Escolar',
    'RG',
    'Título de Eleitor'
];

if (isset($pdo)) {
    try {
        $stmt_aluno = $pdo->query("SELECT id, nome, codigo FROM alunos ORDER BY nome ASC");
        $alunos_lista = $stmt_aluno->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}

    // 1. Total de alunos existentes (ativos)
    try {
        $stmt_tot_existentes = $pdo->query("SELECT COUNT(id) FROM alunos WHERE UPPER(TRIM(situacao)) = 'ATIVO' OR situacao = '1'");
        $total_alunos_existentes = intval($stmt_tot_existentes->fetchColumn());
    } catch (Exception $e) {}

    // 2. Total de alunos distintos com documentação iniciada
    try {
        $stmt_tot_com_doc = $pdo->query("SELECT COUNT(DISTINCT alunoId) FROM documentos");
        $total_alunos_com_documentos = intval($stmt_tot_com_doc->fetchColumn());
    } catch (Exception $e) {}

    $where_clauses = [];
    $params = [];

    $sql_base = "FROM alunos 
                 INNER JOIN documentos ON alunos.id = documentos.alunoId";

    if (!empty($filtro_busca)) {
        $where_clauses[] = "(alunos.nome LIKE :filtro_nome OR alunos.codigo LIKE :filtro_codigo)";
        $params[':filtro_nome']   = '%' . $filtro_busca . '%';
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
    $total_registros = (int) $stmt_total->fetchColumn();
    $total_paginas   = max(1, (int) ceil($total_registros / $por_pagina));

    if (!empty($filtro_busca) && $total_registros === 0) {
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
            $stmt_com_doc = $pdo->query("SELECT DISTINCT alunoId FROM documentos WHERE alunoId IN ($ids_encontrados)");
            $ids_com_doc = array_map('intval', $stmt_com_doc->fetchAll(PDO::FETCH_COLUMN));

            $nomes_sem_doc = [];
            foreach ($alunos_encontrados as $al) {
                if (!in_array((int) $al['id'], $ids_com_doc, true)) {
                    $nomes_sem_doc[] = ['codigo' => $al['codigo'], 'nome' => $al['nome']];
                }
            }

            if (!empty($nomes_sem_doc)) {
                $aviso_pesquisa = [
                    'tipo'   => 'sem_documento',
                    'alunos' => array_slice($nomes_sem_doc, 0, 5),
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
                                documentos.id as documento_id, documentos.tipo, documentos.localizacao
                         FROM alunos 
                         INNER JOIN documentos ON alunos.id = documentos.alunoId
                         WHERE alunos.id IN ($in_ids)
                         ORDER BY alunos.nome ASC, documentos.tipo ASC";

        $stmt_detalhes = $pdo->query($sql_detalhes);
        $registros_brutos = $stmt_detalhes->fetchAll(PDO::FETCH_ASSOC);

        foreach ($registros_brutos as $row) {
            $a_id = $row['aluno_id'];
            if (!isset($documento_lista[$a_id])) {
                $documento_lista[$a_id] = [
                    'codigo'     => $row['codigo'],
                    'nome'       => $row['aluno_nome'],
                    'situacao'   => $row['aluno_situacao'] ?? 'ATIVO',
                    'documentos' => []
                ];
            }
            $documento_lista[$a_id]['documentos'][] = [
                'documento_id' => $row['documento_id'],
                'tipo'         => $row['tipo'],
                'localizacao'  => $row['localizacao']
            ];
        }
    }
}

// Cálculo da porcentagem com até 4 casas decimais e formatação brasileira
$porcentagem_bruta = ($total_alunos_existentes > 0) ? (($total_alunos_com_documentos / $total_alunos_existentes) * 100) : 0;
$porcentagem_formatada = rtrim(rtrim(number_format($porcentagem_bruta, 4, ',', '.'), '0'), ',') . '%';

$url_css_doc = '/prisma/estilos/documentos.css';
$url_js_doc  = '/prisma/scripts/documentos.js';
$raiz_site   = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$versao_css_doc = @filemtime($raiz_site . $url_css_doc) ?: 1;
$versao_js_doc  = @filemtime($raiz_site . $url_js_doc) ?: 1;

if (ob_get_length()) {
    ob_end_clean();
}
?>

<!-- Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

<!-- Estilos da página de Documentos (padrão PRISMA) -->
<link rel="stylesheet" href="<?= asset($url_css_doc . '?v=' . $versao_css_doc) ?>">

<!-- Cabeçalho da Página (padrão PRISMA) -->
<section class="greeting doc-greeting">
  <div>
    <h2>Gerenciamento de Documentos</h2>
    <p>Alunos com documentos digitalizados e cadastrados no sistema.</p>
  </div>
  <nav class="doc-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Administração</span>
    <span>/</span>
    <strong>Documentos</strong>
  </nav>
</section>

<?php
// Cards de totalização (mesmo design dos cards de totalização de Usuários)
$base_alunos = max(0, (int) $total_alunos_existentes);
$pct_alunos_com_doc = $base_alunos > 0 ? (int) min(100, round(($total_registros / $base_alunos) * 100)) : 0;
$pct_cobertura      = (int) min(100, round($porcentagem_bruta));
$cards_totais_documentos = [
    [
        'numero'  => number_format($total_registros, 0, ',', '.'),
        'percent' => $pct_alunos_com_doc,
        'detalhe' => 'com documentação iniciada: ' . number_format($total_alunos_com_documentos, 0, ',', '.'),
        'nome'    => 'Alunos com Documentos',
        'id'      => 'contadorRegistros',
    ],
    [
        'numero'  => $porcentagem_formatada,
        'percent' => $pct_cobertura,
        'detalhe' => 'de ' . number_format($total_alunos_existentes, 0, ',', '.') . ' alunos ativos',
        'nome'    => 'Cobertura Documental',
        'id'      => '',
    ],
    [
        'numero'  => (string) count($tipos_documentos),
        'percent' => 100,
        'detalhe' => 'categorias aceitas para arquivo',
        'nome'    => 'Tipos de Documento',
        'id'      => '',
    ],
];
?>
<!-- Cards de totalização (resumo) -->
<section class="totais-area-wrapper doc-totais">
  <div class="totais-area-titulo">
    <i class="fa fa-bar-chart"></i> Resumo da Documentação dos Alunos
  </div>

  <div class="totais-linha">
    <?php foreach ($cards_totais_documentos as $card): ?>
      <div class="totais-col">
        <div class="totais-area-card">
          <div class="totais-area-topo">
            <div class="totais-area-numero"<?= $card['id'] !== '' ? ' id="' . e($card['id']) . '"' : '' ?>><?= e($card['numero']) ?></div>
            <div class="totais-area-meio">
              <div class="totais-area-barra">
                <span style="width: <?= (int) $card['percent'] ?>%;"></span>
              </div>
              <div class="totais-area-pct"><?= e($card['detalhe']) ?></div>
            </div>
          </div>
          <div class="totais-area-nome"><?= e($card['nome']) ?></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- Card de Pesquisa / Filtro -->
<section class="card doc-filter-card">
  <form method="GET" action="blank.php" class="doc-filter-form">
    <input type="hidden" name="pagina" value="administracao/documentos">

    <div class="doc-filter-field">
      <label for="filtro_busca">Pesquisar por Nome ou Código do Aluno</label>
      <div class="doc-input-icon">
        <i class="fa fa-search"></i>
        <input type="text" id="filtro_busca" name="filtro_busca" value="<?= e($filtro_busca) ?>" placeholder="Digite o nome ou código do aluno...">
      </div>
    </div>

    <div class="doc-filter-actions">
      <button type="submit" class="btn-prisma btn-prisma-primary">
        <i class="fa fa-filter"></i> Filtrar
      </button>
      <?php if (!empty($filtro_busca)): ?>
        <a href="blank.php?pagina=administracao/documentos" class="btn-prisma btn-prisma-ghost" title="Limpar Filtros">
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
      <div class="card-title">Alunos com documentos cadastrados</div>
      <div class="card-note">
        Exibindo <?= count($documento_lista) ?> de <?= number_format($total_registros, 0, ',', '.') ?> aluno(s) encontrado(s)
      </div>
    </div>

    <button type="button" class="btn-prisma btn-prisma-primary" onclick="abrirModalNovo()">
      <i class="fa fa-plus"></i> Novo Registro
    </button>
  </div>

  <?php if (empty($documento_lista)): ?>
    <div class="doc-empty-state">
      <i class="fa fa-folder-open-o"></i>
      <p>Nenhum aluno com documento cadastrado encontrado.</p>
      <span>Clique em <strong>Novo Registro</strong> para anexar um documento a um aluno.</span>
    </div>
  <?php else: ?>
    <div class="row-alunos">
      <?php foreach ($documento_lista as $aluno_id => $aluno): ?>
        <?php
            $codigo_aluno   = trim((string) ($aluno['codigo'] ?? ''));
            $nome_aluno     = (string) ($aluno['nome'] ?? '');
            $situacao_aluno = strtoupper(trim($aluno['situacao'] ?? 'ATIVO'));
            $is_ativo       = ($situacao_aluno === 'ATIVO' || $situacao_aluno == '1');

            $url_foto_aluno = '';
            if ($codigo_aluno !== '' && $raiz_site !== '' && !preg_match('/[\/\\\\]|\.\./', $codigo_aluno)) {
                $candidatos_relativos = [
                    '/prisma/uploads/alunos/' . $codigo_aluno . '.jpg',
                    '/prisma/uploads/alunos/' . strtolower($codigo_aluno) . '.jpg',
                    '/prisma/uploads/alunos/' . strtoupper($codigo_aluno) . '.jpg',
                ];

                foreach ($candidatos_relativos as $rel) {
                    $caminho_fisico_foto = $raiz_site . $rel;
                    if (is_file($caminho_fisico_foto)) {
                        $url_foto_aluno = $rel . '?v=' . filemtime($caminho_fisico_foto);
                        break;
                    }
                }
            }

            $qtd_documentos = count($aluno['documentos']);
        ?>
        <article class="aluno-card <?= (!$is_ativo) ? 'inativo' : '' ?>">
          <div class="aluno-card-header" title="<?= e($nome_aluno) ?>">
            <span class="aluno-card-nome"><?= e(primeiroEUltimoNomeCabecalho($nome_aluno)) ?></span>
            <?php if ($codigo_aluno !== ''): ?>
              <span class="aluno-card-codigo">#<?= e($codigo_aluno) ?></span>
            <?php endif; ?>
          </div>

          <div class="aluno-card-body">
            <!-- Moldura de foto no mesmo formato e tamanho (143px) da página alunos -->
            <div class="doc-aluno-foto-wrap">
              <div class="doc-aluno-foto">
                <?php if ($url_foto_aluno !== ''): ?>
                  <img src="<?= e($url_foto_aluno) ?>" alt="Foto de <?= e($nome_aluno) ?>" loading="lazy">
                <?php else: ?>
                  <span class="doc-aluno-iniciais" aria-hidden="true"><?= e(iniciaisAlunoDoc($nome_aluno)) ?></span>
                <?php endif; ?>
              </div>
            </div>

            <div class="filiacao-familiares">
              <div class="filiacao-familiares-titulo">
                <i class="fa fa-file-text-o"></i> Documentos (<?= $qtd_documentos ?>)
              </div>

              <?php foreach ($aluno['documentos'] as $doc): ?>
                <?php
                    $caminho_fisico_doc = $raiz_site . $doc['localizacao'];
                    $tamanho_mb         = 0;
                    $extensao_arq       = strtolower(pathinfo($doc['localizacao'], PATHINFO_EXTENSION));
                    if (is_file($caminho_fisico_doc)) {
                        $tamanho_bytes = filesize($caminho_fisico_doc);
                        $tamanho_mb    = round($tamanho_bytes / (1024 * 1024), 2);
                    }
                ?>
                <div class="filiacao-item">
                  <span class="filiacao-item-tipo">
                    <i class="fa fa-tag"></i> <?= e($doc['tipo']) ?>
                  </span>
                  <div class="filiacao-item-linha">
                    <span class="filiacao-item-nome" title="Visualizar documento">
                      <a href="<?= e($doc['localizacao']) ?>" target="_blank" rel="noopener noreferrer"
                         onclick="abrirModalVisualizar(
                                <?= e(json_encode($doc['localizacao'])) ?>,
                                <?= e(json_encode($doc['tipo'])) ?>
                              ); return false;">
                        <i class="fa fa-external-link"></i> visualizar (<?= $tamanho_mb ?> MB, <?= e($extensao_arq) ?>)
                      </a>
                    </span>

                    <div class="filiacao-item-acoes">
                      <button type="button" class="btn-icon-acao visualizar" title="Visualizar Documento" aria-label="Visualizar Documento"
                              onclick="abrirModalVisualizar(
                                <?= e(json_encode($doc['localizacao'])) ?>,
                                <?= e(json_encode($doc['tipo'])) ?>
                              );">
                        <i class="fa fa-eye"></i>
                      </button>

                      <button type="button" class="btn-icon-acao editar" title="Alterar Documento" aria-label="Alterar Documento"
                              onclick="abrirModalEditar(
                                <?= intval($doc['documento_id']) ?>,
                                <?= e(json_encode($doc['tipo'])) ?>
                              );">
                        <i class="fa fa-pencil"></i>
                      </button>

                      <button type="button" class="btn-icon-acao excluir" title="Excluir Documento" aria-label="Excluir Documento"
                              onclick="confirmarExclusao(
                                <?= intval($doc['documento_id']) ?>,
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
        $query_params['pagina'] = 'administracao/documentos';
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

<!-- Modal de Cadastro / Alteração de Documento -->
<div id="modalDocumento" class="modal-overlay" style="display: none;">
  <div class="modal-box">
    <form method="POST" action="/prisma/paginas/administracao/salvar_documentos.php" id="formSalvarDocumento" enctype="multipart/form-data">
      <input type="hidden" name="acao" id="acaoModal" value="inserir">
      <input type="hidden" name="id" id="id_documento" value="">

      <div class="modal-header-custom">
        <h4 id="tituloModal"><i class="fa fa-file-text-o"></i> Novo Registro de Documento</h4>
        <button type="button" class="modal-close-btn" onclick="fecharModal()" aria-label="Fechar modal">×</button>
      </div>

      <div class="modal-body-custom">
        <!-- Campo Aluno (Visível e obrigatório apenas na Inclusão) -->
        <div class="doc-form-group" id="grupo_aluno">
          <label for="modal_aluno_id">Aluno</label>
          <select class="select2-pesquisa" id="modal_aluno_id" name="alunoId">
            <option value="">Selecione ou pesquise o aluno...</option>
            <?php foreach ($alunos_lista as $aluno): ?>
              <option value="<?= (int) $aluno['id'] ?>"><?= e($aluno['codigo'] . ' - ' . $aluno['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="doc-form-group">
          <label for="modal_tipo">Tipo de Documento</label>
          <div class="doc-input-icon">
            <i class="fa fa-tag"></i>
            <select id="modal_tipo" name="tipo" required>
              <option value="">Selecione o tipo...</option>
              <?php foreach ($tipos_documentos as $tipo_doc): ?>
                <option value="<?= e($tipo_doc) ?>"><?= e($tipo_doc) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="doc-form-group" style="margin-bottom: 0;">
          <label for="modal_arquivo">Arquivo do Documento</label>
          <div class="doc-file-wrap">
            <input type="file" id="modal_arquivo" name="arquivo">
          </div>
          <small class="doc-help-text">
            Envie o arquivo digitalizado (PDF, imagem, etc.). Na edição, preencha apenas se desejar substituir o arquivo anterior.
          </small>
        </div>
      </div>

      <div class="modal-footer-custom">
        <button type="button" class="btn-prisma btn-prisma-ghost" onclick="fecharModal()">Cancelar</button>
        <button type="submit" class="btn-prisma btn-prisma-primary" id="btnSalvarModal">
          <i class="fa fa-save"></i> Cadastrar Documento
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal de Visualização do Documento -->
<div id="modalVisualizar" class="modal-overlay" style="display: none;">
  <div class="modal-box modal-box-visualizar">
    <div class="modal-header-custom">
      <h4><i class="fa fa-eye"></i> <span id="tituloVisualizar">Documento</span></h4>
      <button type="button" class="modal-close-btn" onclick="fecharModalVisualizar()" aria-label="Fechar modal">×</button>
    </div>

    <div class="modal-body-custom">
      <div class="doc-visualizador" id="conteudoVisualizar"></div>
    </div>

    <div class="modal-footer-custom">
      <a id="linkNovaAba" class="btn-prisma btn-prisma-ghost" href="#" target="_blank" rel="noopener noreferrer">
        <i class="fa fa-external-link"></i> Abrir em nova aba
      </a>
      <button type="button" class="btn-prisma btn-prisma-primary" onclick="fecharModalVisualizar()">Fechar</button>
    </div>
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
window.avisoPesquisa = <?= json_encode($aviso_pesquisa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<!-- Script de gerenciamento da página -->
<script src="<?= asset($url_js_doc . '?v=' . $versao_js_doc) ?>"></script>