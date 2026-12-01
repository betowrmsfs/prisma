<?php
/**
 * PRISMA - Página Gerenciamento de Endereços
 * Local: /prisma/administracao/endereco.php (incluída pelo template.php)
 */

if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: ../blank.php?pagina=administracao/endereco");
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

// Processamento de exclusão via AJAX
if (isset($_GET['acao']) && $_GET['acao'] === 'excluir' && isset($_GET['id'])) {
    $id_excluir = intval($_GET['id']);
    header('Content-Type: application/json; charset=utf-8');
    if (isset($pdo)) {
        try {
            $pdo->prepare("DELETE FROM enderecos WHERE id = :id")->execute([':id' => $id_excluir]);
            echo json_encode(['sucesso' => true, 'mensagem' => 'Endereço excluído com sucesso!']);
        } catch (Exception $e) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'Não foi possível excluir o endereço.']);
        }
    } else {
        echo json_encode(['sucesso' => false, 'mensagem' => 'Erro de conexão.']);
    }
    exit();
}

// Função auxiliar para exibir apenas o primeiro e o último nome no cabeçalho do card
function primeiroEUltimoNomeCabecalho($nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim((string) $nome)), 'strlen'));
    if (empty($partes)) {
        return '';
    }
    $resultado = (count($partes) === 1) ? $partes[0] : $partes[0] . ' ' . end($partes);
    return mb_strtoupper($resultado, 'UTF-8');
}

// Função auxiliar para identificar gênero pelo nome e retornar a imagem padrão do responsável
function obterCaminhoImagemPadraoPorNome($nome): string
{
    $nome_limpo = trim(mb_strtolower((string) $nome, 'UTF-8'));
    if (empty($nome_limpo)) {
        return '/prisma/uploads/responsaveis/imgSemMasculino.jpg';
    }

    $partes = explode(' ', $nome_limpo);
    $primeiro_nome = $partes[0];

    $excecoes_masculinas = ['lucas', 'nicolas', 'elias', 'esdras', 'messias', 'barnabe', 'joshua', 'matthias'];
    if (in_array($primeiro_nome, $excecoes_masculinas, true)) {
        return '/prisma/uploads/responsaveis/imgSemMasculino.jpg';
    }

    $excecoes_femininas = ['beatriz', 'raquel', 'carmen', 'karen', 'ester', 'thais', 'iris'];
    if (in_array($primeiro_nome, $excecoes_femininas, true)) {
        return '/prisma/uploads/responsaveis/imgSemFeminino.jpg';
    }

    $ultima_letra = mb_substr($primeiro_nome, -1, 1, 'UTF-8');
    if ($ultima_letra === 'a' || $ultima_letra === 'e' || $ultima_letra === 'i') {
        return '/prisma/uploads/responsaveis/imgSemFeminino.jpg';
    }

    return '/prisma/uploads/responsaveis/imgSemMasculino.jpg';
}

// Parâmetros de Filtro e Paginação
$filtro_nome = trim($_GET['filtro_nome'] ?? '');

$enderecos_lista = [];
$responsaveis_select = [];
$responsaveis_com_endereco = [];
$responsaveis_sem_endereco = [];
$enderecos_por_responsavel_map = [];
$total_registros = 0;
$total_paginas = 1;
$pagina_atual = isset($_GET['p']) ? max(1, intval($_GET['p'])) : 1;
$por_pagina = 10;

if (isset($pdo)) {
    // Buscar lista de todos os responsáveis para preencher o select do Modal Novo/Editar
    $stmt_resp = $pdo->query("SELECT id, nome FROM responsaveis ORDER BY nome ASC");
    $responsaveis_select = $stmt_resp->fetchAll(PDO::FETCH_ASSOC);

    // Buscar responsáveis QUE POSSUEM endereço cadastrado (Origem do Clone) + dados do endereço
    $sql_com_end = "SELECT r.id, r.nome, e.id AS endereco_id, e.cep, e.rua, e.numero, e.bairro, e.cidade, e.estado, e.complemento
                    FROM responsaveis r
                    INNER JOIN enderecos e ON e.responsavelId = r.id
                    ORDER BY r.nome ASC, e.id DESC";
    $stmt_com = $pdo->query($sql_com_end);
    $rows_com = $stmt_com->fetchAll(PDO::FETCH_ASSOC);

    $ids_com_endereco = [];
    foreach ($rows_com as $rc) {
        $rid = intval($rc['id']);
        if (!isset($enderecos_por_responsavel_map[$rid])) {
            $responsaveis_com_endereco[] = [
                'id'   => $rid,
                'nome' => $rc['nome']
            ];
            $enderecos_por_responsavel_map[$rid] = [
                'endereco_id' => $rc['endereco_id'],
                'cep'         => $rc['cep'] ?? '',
                'rua'         => $rc['rua'] ?? '',
                'numero'      => $rc['numero'] ?? '',
                'bairro'      => $rc['bairro'] ?? '',
                'cidade'      => $rc['cidade'] ?? '',
                'estado'      => $rc['estado'] ?? '',
                'complemento' => $rc['complemento'] ?? ''
            ];
            $ids_com_endereco[] = $rid;
        }
    }

    // Buscar responsáveis QUE NÃO POSSUEM endereço cadastrado (Destino do Clone)
    $sql_sem_end = "SELECT r.id, r.nome
                    FROM responsaveis r
                    WHERE r.id NOT IN (SELECT DISTINCT responsavelId FROM enderecos WHERE responsavelId IS NOT NULL)
                    ORDER BY r.nome ASC";
    $stmt_sem = $pdo->query($sql_sem_end);
    $responsaveis_sem_endereco = $stmt_sem->fetchAll(PDO::FETCH_ASSOC);

    $where_clauses = [];
    $params = [];

    if (!empty($filtro_nome)) {
        $where_clauses[] = "(responsaveis.nome LIKE :filtro_nome OR enderecos.cidade LIKE :filtro_cidade OR enderecos.rua LIKE :filtro_rua)";
        $params[':filtro_nome'] = '%' . $filtro_nome . '%';
        $params[':filtro_cidade'] = '%' . $filtro_nome . '%';
        $params[':filtro_rua'] = '%' . $filtro_nome . '%';
    }

    $sql_where = "";
    if (!empty($where_clauses)) {
        $sql_where = " WHERE " . implode(" AND ", $where_clauses);
    }

    $sql_total = "SELECT COUNT(*) FROM enderecos INNER JOIN responsaveis ON enderecos.responsavelId = responsaveis.id" . $sql_where;
    $stmt_total = $pdo->prepare($sql_total);
    foreach ($params as $key => $val) {
        $stmt_total->bindValue($key, $val);
    }
    $stmt_total->execute();
    $total_registros = (int) $stmt_total->fetchColumn();
    $total_paginas = max(1, (int) ceil($total_registros / $por_pagina));

    if ($pagina_atual > $total_paginas) {
        $pagina_atual = $total_paginas;
    }

    $offset = ($pagina_atual - 1) * $por_pagina;

    $sql_busca = "SELECT enderecos.id, enderecos.cep, enderecos.responsavelId, enderecos.rua, enderecos.numero, 
                         enderecos.bairro, enderecos.cidade, enderecos.estado, enderecos.complemento,
                         responsaveis.nome AS responsavel_nome, responsaveis.telefone AS responsavel_telefone, 
                         responsaveis.email AS responsavel_email, responsaveis.foto AS responsavel_foto
                  FROM enderecos 
                  INNER JOIN responsaveis ON enderecos.responsavelId = responsaveis.id
                  " . $sql_where . " 
                  ORDER BY responsaveis.nome ASC 
                  LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql_busca);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $enderecos_lista = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Aviso da pesquisa sem resultados
$aviso_pesquisa = null;
if (!empty($filtro_nome) && $total_registros === 0) {
    $aviso_pesquisa = ['tipo' => 'nao_encontrado'];
}

$raiz_site = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$url_css_end = '/prisma/estilos/endereco.css';
$url_js_end  = '/prisma/scripts/endereco.js';
$versao_css_endereco = @filemtime($raiz_site . $url_css_end) ?: 1;
$versao_js_endereco  = @filemtime($raiz_site . $url_js_end) ?: 1;
?>

<!-- Importação do Select2 (caso não esteja carregado globalmente) para pesquisa nos dropdowns -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

<!-- Estilos da página de Endereços (padrão PRISMA) -->
<link rel="stylesheet" href="<?= asset($url_css_end . '?v=' . $versao_css_endereco) ?>">

<!-- Cabeçalho da Página (padrão PRISMA) -->
<section class="greeting end-greeting">
  <div>
    <h2>Gerenciamento de Endereços</h2>
    <p>Relação de endereços e clonagem de vínculos cadastrados no sistema.</p>
  </div>
  <nav class="end-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Administração</span>
    <span>/</span>
    <strong>Endereços</strong>
  </nav>
</section>

<!-- Card de Pesquisa / Filtro -->
<section class="card end-filter-card">
  <form method="GET" action="blank.php" class="end-filter-form" role="search">
    <input type="hidden" name="pagina" value="administracao/endereco">

    <div class="end-filter-field">
      <label for="filtro_nome">Pesquisar por Responsável, Rua ou Cidade</label>
      <div class="end-input-icon">
        <i class="fa fa-search"></i>
        <input type="text" id="filtro_nome" name="filtro_nome" value="<?= e($filtro_nome) ?>" placeholder="Digite sua pesquisa...">
      </div>
    </div>

    <div class="end-filter-actions">
      <button type="submit" class="btn-prisma btn-prisma-primary">
        <i class="fa fa-filter"></i> Filtrar
      </button>
      <?php if (!empty($filtro_nome)): ?>
        <a href="blank.php?pagina=administracao/endereco" class="btn-prisma btn-prisma-ghost" title="Limpar Filtros">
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
      <div class="card-title">Lista de Endereços</div>
      <div class="card-note">
        Total: <span id="contadorRegistros"><?= number_format($total_registros, 0, ',', '.') ?></span> registro(s)
      </div>
    </div>

    <div class="end-head-actions">
      <button type="button" class="btn-prisma btn-prisma-primary" onclick="abrirModalNovo();">
        <i class="fa fa-map-marker"></i> Novo Endereço
      </button>
      <button type="button" class="btn-prisma btn-prisma-ghost" onclick="abrirModalClonar();">
        <i class="fa fa-clone"></i> Clonar endereço
      </button>
    </div>
  </div>

  <?php if (empty($enderecos_lista)): ?>
    <div class="end-empty-state">
      <i class="fa fa-info-circle"></i>
      <p>Nenhum endereço encontrado com os critérios informados.</p>
    </div>
  <?php else: ?>
    <div class="row-responsaveis">
      <?php foreach ($enderecos_lista as $item): ?>
        <?php
            $id_end = intval($item['id']);
            $resp_id = intval($item['responsavelId']);
            $nome_resp = (string) ($item['responsavel_nome'] ?? '');
            $nome_cabecalho = primeiroEUltimoNomeCabecalho($nome_resp);
            $cep_end = (string) ($item['cep'] ?? '');
            $rua_end = (string) ($item['rua'] ?? '');
            $numero_end = (string) ($item['numero'] ?? '');
            $bairro_end = (string) ($item['bairro'] ?? '');
            $cidade_end = (string) ($item['cidade'] ?? '');
            $estado_end = (string) ($item['estado'] ?? '');
            $complemento_end = (string) ($item['complemento'] ?? '');

            $foto_cadastrada = trim((string) ($item['responsavel_foto'] ?? ''));
            $caminho_foto_final = '';
            $tem_foto_valida = false;

            if ($foto_cadastrada !== '') {
                if (filter_var($foto_cadastrada, FILTER_VALIDATE_URL)) {
                    $caminho_foto_final = $foto_cadastrada;
                    $tem_foto_valida = true;
                } elseif ($raiz_site !== '' && is_file($raiz_site . '/' . ltrim($foto_cadastrada, '/'))) {
                    $caminho_foto_final = '/' . ltrim($foto_cadastrada, '/');
                    $tem_foto_valida = true;
                }
            }

            if (!$tem_foto_valida) {
                $caminho_foto_padrao = obterCaminhoImagemPadraoPorNome($nome_resp);
                if ($raiz_site !== '' && is_file($raiz_site . $caminho_foto_padrao)) {
                    $caminho_foto_final = $caminho_foto_padrao;
                    $tem_foto_valida = true;
                }
            }

            $endereco_dados = [
                'id'            => $id_end,
                'responsavelId' => $resp_id,
                'cep'           => $cep_end,
                'rua'           => $rua_end,
                'numero'        => $numero_end,
                'bairro'        => $bairro_end,
                'cidade'        => $cidade_end,
                'estado'        => $estado_end,
                'complemento'   => $complemento_end
            ];
        ?>
        <article class="responsavel-card">
          <div class="responsavel-card-header" title="<?= e($nome_resp) ?>">
            <span><?= e($nome_cabecalho) ?></span>
          </div>

          <div class="responsavel-card-body">
            <div class="responsavel-foto-wrap">
              <div class="responsavel-foto-container">
                <?php if ($tem_foto_valida): ?>
                  <img src="<?= e($caminho_foto_final) ?>" alt="Foto de <?= e($nome_resp) ?>" loading="lazy">
                <?php else: ?>
                  <i class="fa fa-user-circle-o"></i>
                <?php endif; ?>
              </div>
            </div>

            <div class="end-info-item" title="Rua e Número">
              <i class="fa fa-road"></i> <?= e($rua_end) ?><?= $numero_end !== '' ? ', ' . e($numero_end) : '' ?>
            </div>

            <div class="end-info-item end-info-cidade" title="Cidade/Estado">
              <i class="fa fa-map-marker"></i> <?= e($cidade_end) ?><?= $estado_end !== '' ? ' - ' . e($estado_end) : '' ?>
            </div>

            <div class="responsavel-card-acoes">
              <!-- Botão Visualizar Detalhes -->
              <button type="button" class="btn-icon-acao visualizar" title="Ver Endereço Completo" aria-label="Ver Endereço Completo"
                      onclick="verificarEndereco(
                          <?= e(json_encode($nome_resp)) ?>,
                          <?= e(json_encode($endereco_dados)) ?>
                      )">
                <i class="fa fa-eye"></i>
              </button>

              <!-- Botão Alterar -->
              <button type="button" class="btn-icon-acao editar" title="Alterar Endereço" aria-label="Alterar Endereço"
                      onclick="abrirModalEditar(
                          <?= $id_end ?>,
                          <?= $resp_id ?>,
                          <?= e(json_encode($cep_end)) ?>,
                          <?= e(json_encode($rua_end)) ?>,
                          <?= e(json_encode($numero_end)) ?>,
                          <?= e(json_encode($bairro_end)) ?>,
                          <?= e(json_encode($cidade_end)) ?>,
                          <?= e(json_encode($estado_end)) ?>,
                          <?= e(json_encode($complemento_end)) ?>
                      );">
                <i class="fa fa-pencil"></i>
              </button>

              <!-- Botão Excluir -->
              <button type="button" class="btn-icon-acao excluir" title="Excluir Endereço" aria-label="Excluir Endereço"
                      onclick="confirmarExclusao(<?= $id_end ?>, <?= e(json_encode($nome_resp)) ?>)">
                <i class="fa fa-trash-o"></i>
              </button>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($total_paginas > 1): ?>
    <?php
        $query_params = [];
        if (!empty($filtro_nome)) $query_params['filtro_nome'] = $filtro_nome;
        $query_params['pagina'] = 'administracao/endereco';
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

<!-- Modal de Inserção / Alteração de Endereço -->
<div id="modalNovoEndereco" class="modal-overlay" style="display: none;">
  <div class="modal-box">
    <form method="POST" action="paginas/administracao/salvar_endereco.php" id="formSalvarEndereco">
      <input type="hidden" name="acao" id="acaoModal" value="inserir">
      <input type="hidden" name="id" id="id_endereco" value="">

      <div class="modal-header-custom">
        <h4 id="tituloModal"><i class="fa fa-map-marker"></i> Novo Endereço</h4>
        <button type="button" class="modal-close-btn" onclick="fecharModalNovo()" aria-label="Fechar modal">×</button>
      </div>

      <div class="modal-body-custom">
        <!-- Responsável -->
        <div class="end-form-group">
          <label for="modal_responsavelId">Responsável</label>
          <div class="end-input-icon">
            <i class="fa fa-user"></i>
            <select id="modal_responsavelId" name="responsavelId" required>
              <option value="">Selecione o responsável...</option>
              <?php foreach ($responsaveis_select as $resp): ?>
                <option value="<?= (int) $resp['id'] ?>"><?= e($resp['nome']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <!-- CEP e Rua -->
        <div class="end-form-row">
          <div class="end-form-group end-col-cep">
            <label for="modal_cep">CEP</label>
            <div class="end-input-icon">
              <i class="fa fa-envelope-o"></i>
              <input type="text" id="modal_cep" name="cep" maxlength="10" placeholder="Ex: 78000-000">
            </div>
          </div>

          <div class="end-form-group end-col-rua">
            <label for="modal_rua">Rua</label>
            <div class="end-input-icon">
              <i class="fa fa-road"></i>
              <input type="text" id="modal_rua" name="rua" maxlength="150" required placeholder="Ex: Av. Principal">
            </div>
          </div>
        </div>

        <!-- Número e Bairro -->
        <div class="end-form-row">
          <div class="end-form-group end-col-num">
            <label for="modal_numero">Número</label>
            <div class="end-input-icon">
              <i class="fa fa-home"></i>
              <input type="text" id="modal_numero" name="numero" maxlength="20" placeholder="Ex: 123">
            </div>
          </div>

          <div class="end-form-group end-col-bairro">
            <label for="modal_bairro">Bairro</label>
            <div class="end-input-icon">
              <i class="fa fa-building-o"></i>
              <input type="text" id="modal_bairro" name="bairro" maxlength="100" placeholder="Ex: Centro">
            </div>
          </div>
        </div>

        <!-- Cidade e Estado -->
        <div class="end-form-row">
          <div class="end-form-group end-col-cidade">
            <label for="modal_cidade">Cidade</label>
            <div class="end-input-icon">
              <i class="fa fa-map-marker"></i>
              <input type="text" id="modal_cidade" name="cidade" maxlength="100" placeholder="Ex: Cuiabá">
            </div>
          </div>

          <div class="end-form-group end-col-uf">
            <label for="modal_estado">Estado (UF)</label>
            <div class="end-input-icon">
              <i class="fa fa-flag"></i>
              <input type="text" id="modal_estado" name="estado" maxlength="2" placeholder="Ex: MT">
            </div>
          </div>
        </div>

        <!-- Complemento -->
        <div class="end-form-group" style="margin-bottom: 0;">
          <label for="modal_complemento">Complemento</label>
          <div class="end-input-icon">
            <i class="fa fa-info-circle"></i>
            <input type="text" id="modal_complemento" name="complemento" maxlength="200" placeholder="Ex: Bloco A, Apto 101">
          </div>
        </div>
      </div>

      <div class="modal-footer-custom">
        <button type="button" class="btn-prisma btn-prisma-ghost" onclick="fecharModalNovo()">Cancelar</button>
        <button type="submit" class="btn-prisma btn-prisma-primary">
          <i class="fa fa-save"></i> Gravar Endereço
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal de Clonar Endereço -->
<div id="modalClonarEndereco" class="modal-overlay" style="display: none;">
  <div class="modal-box modal-box-clone">
    <form method="POST" action="paginas/administracao/salvar_endereco.php" id="formClonarEndereco">
      <input type="hidden" name="acao" value="clonar">

      <div class="modal-header-custom">
        <h4><i class="fa fa-clone"></i> Clonar Endereço</h4>
        <button type="button" class="modal-close-btn" onclick="fecharModalClonar()" aria-label="Fechar modal">×</button>
      </div>

      <div class="modal-body-custom">
        <!-- Dropdown Origem (Responsáveis COM endereço) -->
        <div class="end-form-group">
          <label for="clone_origem_id">Origem (Responsável que possui endereço)</label>
          <div class="end-input-icon end-select2-wrap">
            <i class="fa fa-user-circle"></i>
            <select class="select2-clonar" id="clone_origem_id" name="origem_responsavelId" required onchange="exibirDadosEnderecoOrigem(this.value)">
              <option value="">Pesquise ou selecione o responsável de origem...</option>
              <?php foreach ($responsaveis_com_endereco as $rc): ?>
                <option value="<?= (int) $rc['id'] ?>"><?= e($rc['nome']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <!-- Box de Pré-visualização dos dados do endereço de Origem -->
        <div id="previewEnderecoOrigem" class="preview-endereco-box" style="display: none;">
          <div class="preview-endereco-titulo">
            <i class="fa fa-map-pin"></i> Dados do Endereço de Origem a Serem Clonados
          </div>
          <div class="preview-endereco-grid">
            <div><span>CEP:</span> <em id="prev_cep">-</em></div>
            <div><span>UF:</span> <em id="prev_estado">-</em></div>
            <div class="preview-span-2"><span>Rua:</span> <em id="prev_rua">-</em></div>
            <div><span>Número:</span> <em id="prev_numero">-</em></div>
            <div><span>Bairro:</span> <em id="prev_bairro">-</em></div>
            <div class="preview-span-2"><span>Cidade:</span> <em id="prev_cidade">-</em></div>
            <div class="preview-span-2"><span>Complemento:</span> <em id="prev_complemento">-</em></div>
          </div>
        </div>

        <!-- Dropdown Destino (Responsáveis SEM endereço) -->
        <div class="end-form-group" style="margin-bottom: 0;">
          <label for="clone_destino_id">Destino (Responsável que receberá o endereço)</label>
          <div class="end-input-icon end-select2-wrap">
            <i class="fa fa-user-plus"></i>
            <select class="select2-clonar" id="clone_destino_id" name="destino_responsavelId" required>
              <option value="">Pesquise ou selecione o responsável de destino...</option>
              <?php foreach ($responsaveis_sem_endereco as $rs): ?>
                <option value="<?= (int) $rs['id'] ?>"><?= e($rs['nome']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>

      <div class="modal-footer-custom">
        <button type="button" class="btn-prisma btn-prisma-ghost" onclick="fecharModalClonar()">Cancelar</button>
        <button type="submit" class="btn-prisma btn-prisma-primary">
          <i class="fa fa-save"></i> Gravar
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

<!-- Dados vindos do PHP para o script da página -->
<script>
window.avisoPesquisa = <?= json_encode($aviso_pesquisa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
window.enderecosOrigemMap = <?= json_encode($enderecos_por_responsavel_map, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<!-- Importação do Select2 JS (caso não esteja carregado globalmente) -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<!-- Importação do arquivo de Script JavaScript -->
<script src="<?= asset($url_js_end . '?v=' . $versao_js_endereco) ?>"></script>