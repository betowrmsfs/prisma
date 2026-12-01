<?php
/**
 * PRISMA - Página Gerenciamento de Responsáveis
 * Local: /prisma/administracao/responsaveis.php (incluída pelo template.php)
 */

if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: ../blank.php?pagina=administracao/responsaveis");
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

    // Remove a foto do diretório, exceto as imagens padrão do sistema
    if (!function_exists('excluirFotoArquivoResponsavel')) {
        function excluirFotoArquivoResponsavel($caminho_web)
        {
            $prefixo = '/prisma/uploads/responsaveis/';
            $imagens_padrao = ['imgSemMasculino.jpg', 'imgSemFeminino.jpg'];

            if (empty($caminho_web) || strpos($caminho_web, $prefixo) !== 0) {
                return;
            }
            $nome_arquivo = basename($caminho_web);
            if ($nome_arquivo === '' || in_array($nome_arquivo, $imagens_padrao, true)) {
                return;
            }
            $arquivo = __DIR__ . '/../uploads/responsaveis/' . $nome_arquivo;
            if (!is_file($arquivo) && is_file(__DIR__ . '/../../uploads/responsaveis/' . $nome_arquivo)) {
                $arquivo = __DIR__ . '/../../uploads/responsaveis/' . $nome_arquivo;
            }
            if (is_file($arquivo)) {
                @unlink($arquivo);
            }
        }
    }

    if (isset($pdo)) {
        try {
            $stmt_foto = $pdo->prepare("SELECT foto FROM responsaveis WHERE id = :id");
            $stmt_foto->execute([':id' => $id_excluir]);
            $foto_excluir = $stmt_foto->fetchColumn();

            $pdo->prepare("DELETE FROM responsaveis WHERE id = :id")->execute([':id' => $id_excluir]);

            excluirFotoArquivoResponsavel($foto_excluir);

            echo json_encode(['sucesso' => true, 'mensagem' => 'Responsável excluído com sucesso!']);
        } catch (Exception $e) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'Não foi possível excluir o responsável.']);
        }
    } else {
        echo json_encode(['sucesso' => false, 'mensagem' => 'Erro de conexão.']);
    }
    exit();
}

// Função auxiliar para exibir apenas o primeiro e o último nome no cabeçalho do card
function abreviarNomeParaCabecalho($nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim((string) $nome)), 'strlen'));
    if (empty($partes)) {
        return '';
    }
    $resultado = (count($partes) === 1) ? $partes[0] : $partes[0] . ' ' . end($partes);
    return mb_strtoupper($resultado, 'UTF-8');
}

// Função auxiliar para identificar gênero pelo nome e retornar o caminho correto da imagem padrão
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

$responsaveis_lista = [];
$totais_filiacao = [];
$linhas_totais_filiacao = [];
$total_geral_filiacao = 0;
$total_registros = 0;
$total_paginas = 1;
$pagina_atual = isset($_GET['p']) ? max(1, intval($_GET['p'])) : 1;
$por_pagina = 10;

if (isset($pdo)) {
    // 1. Totalização fixa por tipo na tabela filiacao (agrupada por tipo)
    try {
        $sql_totais_filiacao = "
            SELECT COALESCE(NULLIF(tipo, ''), 'Não informado') AS tipo_parentesco,
                   COUNT(*) AS total
            FROM filiacao
            WHERE tipo IS NOT NULL AND tipo != ''
            GROUP BY tipo
            ORDER BY tipo_parentesco ASC
        ";
        $stmt_totais_filiacao = $pdo->query($sql_totais_filiacao);
        $totais_filiacao = $stmt_totais_filiacao->fetchAll(PDO::FETCH_ASSOC);
        $total_geral_filiacao = array_sum(array_column($totais_filiacao, 'total'));

        // Distribuição dinâmica equilibrada (máximo de 5 por linha, sem órfãos desnecessários)
        $max_por_linha = 5;
        $total_itens_filiacao = count($totais_filiacao);
        if ($total_itens_filiacao > 0) {
            $num_linhas = (int) ceil($total_itens_filiacao / $max_por_linha);
            $base       = intdiv($total_itens_filiacao, $num_linhas);
            $sobra      = $total_itens_filiacao % $num_linhas;
            $posicao    = 0;
            for ($l = 0; $l < $num_linhas; $l++) {
                $tamanho = $base + ($l < $sobra ? 1 : 0);
                $linhas_totais_filiacao[] = array_slice($totais_filiacao, $posicao, $tamanho);
                $posicao += $tamanho;
            }
        }
    } catch (Exception $e) {
        $totais_filiacao = [];
    }

    // 2. Listagem principal com paginação e filtro por nome
    $where_clauses = [];
    $params = [];

    if (!empty($filtro_nome)) {
        $where_clauses[] = "responsaveis.nome LIKE :filtro_nome";
        $params[':filtro_nome'] = '%' . $filtro_nome . '%';
    }

    $sql_where = "";
    if (!empty($where_clauses)) {
        $sql_where = " WHERE " . implode(" AND ", $where_clauses);
    }

    $sql_total = "SELECT COUNT(*) FROM responsaveis" . $sql_where;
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

    $sql_busca = "SELECT r.id, r.nome, r.email, r.telefone, r.foto,
                         e.id AS endereco_id, e.rua, e.numero, e.bairro, e.cidade, e.estado, e.complemento, e.cep 
                  FROM responsaveis r
                  LEFT JOIN enderecos e ON r.id = e.responsavelId
                  " . $sql_where . " 
                  ORDER BY r.nome ASC 
                  LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql_busca);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $responsaveis_lista = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Aviso da pesquisa sem resultados
$aviso_pesquisa = null;
if (!empty($filtro_nome) && $total_registros === 0) {
    $aviso_pesquisa = ['tipo' => 'nao_encontrado'];
}

$raiz_site = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$url_css_resp = '/prisma/estilos/responsaveis.css';
$url_js_resp  = '/prisma/scripts/responsaveis.js';
$versao_css_responsaveis = @filemtime($raiz_site . $url_css_resp) ?: 1;
$versao_js_responsaveis  = @filemtime($raiz_site . $url_js_resp) ?: 1;
?>

<!-- Estilos da página de Responsáveis (padrão PRISMA) -->
<link rel="stylesheet" href="<?= asset($url_css_resp . '?v=' . $versao_css_responsaveis) ?>">

<!-- Cabeçalho da Página (padrão PRISMA) -->
<section class="greeting resp-greeting">
  <div>
    <h2>Gerenciamento de Responsáveis</h2>
    <p>Relação de responsáveis e vínculos cadastrados no sistema.</p>
  </div>
  <nav class="resp-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Administração</span>
    <span>/</span>
    <strong>Responsáveis</strong>
  </nav>
</section>

<!-- Card de Pesquisa / Filtro -->
<section class="card resp-filter-card">
  <form method="GET" action="blank.php" class="resp-filter-form" role="search">
    <input type="hidden" name="pagina" value="administracao/responsaveis">

    <div class="resp-filter-field">
      <label for="filtro_nome">Pesquisar por Nome</label>
      <div class="resp-input-icon">
        <i class="fa fa-search"></i>
        <input type="text" id="filtro_nome" name="filtro_nome" value="<?= e($filtro_nome) ?>" placeholder="Digite qualquer parte do nome...">
      </div>
    </div>

    <div class="resp-filter-actions">
      <button type="submit" class="btn-prisma btn-prisma-primary">
        <i class="fa fa-filter"></i> Filtrar
      </button>
      <?php if (!empty($filtro_nome)): ?>
        <a href="blank.php?pagina=administracao/responsaveis" class="btn-prisma btn-prisma-ghost" title="Limpar Filtros">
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
      <div class="card-title">Lista de Responsáveis</div>
      <div class="card-note">
        Total: <span id="contadorRegistros"><?= number_format($total_registros, 0, ',', '.') ?></span> registro(s)
      </div>
    </div>

    <button type="button" class="btn-prisma btn-prisma-primary" onclick="abrirModalNovo();">
      <i class="fa fa-user-plus"></i> Novo Responsável
    </button>
  </div>

  <!-- Cards de Totalização por Tipo de Filiação (carregados fixos no início, sem afetar filtros) -->
  <?php if (!empty($linhas_totais_filiacao)): ?>
    <div class="totais-area-wrapper">
      <div class="totais-area-titulo">
        <i class="fa fa-bar-chart"></i> Vínculos por Tipo de Filiação
        <span>(total geral: <strong><?= (int) $total_geral_filiacao ?></strong>)</span>
      </div>

      <?php foreach ($linhas_totais_filiacao as $linha): ?>
        <div class="totais-linha">
          <?php foreach ($linha as $t): ?>
            <?php
                $tipo_parentesco = $t['tipo_parentesco'];
                $qtd_parentesco  = (int) $t['total'];
                $percentual      = $total_geral_filiacao > 0
                    ? round(($qtd_parentesco / $total_geral_filiacao) * 100)
                    : 0;
            ?>
            <div class="totais-col">
              <div class="totais-area-card">
                <div class="totais-area-topo">
                  <div class="totais-area-numero"><?= $qtd_parentesco ?></div>
                  <div class="totais-area-meio">
                    <div class="totais-area-barra">
                      <span style="width: <?= $percentual ?>%;"></span>
                    </div>
                    <div class="totais-area-pct"><?= $percentual ?>% do total</div>
                  </div>
                </div>
                <div class="totais-area-nome"><?= e($tipo_parentesco) ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if (empty($responsaveis_lista)): ?>
    <div class="resp-empty-state">
      <i class="fa fa-info-circle"></i>
      <p>Nenhum responsável encontrado com os critérios informados.</p>
    </div>
  <?php else: ?>
    <div class="row-responsaveis">
      <?php foreach ($responsaveis_lista as $r): ?>
        <?php
            $id_resp = intval($r['id']);
            $nome_resp = (string) ($r['nome'] ?? '');
            $nome_cabecalho = abreviarNomeParaCabecalho($nome_resp);
            $email_resp = (string) ($r['email'] ?? '');
            $telefone_resp = (string) ($r['telefone'] ?? '');
            $foto_cadastrada = trim((string) ($r['foto'] ?? ''));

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
                'id'          => $r['endereco_id'] ?? null,
                'rua'         => $r['rua'] ?? '',
                'numero'      => $r['numero'] ?? '',
                'bairro'      => $r['bairro'] ?? '',
                'cidade'      => $r['cidade'] ?? '',
                'estado'      => $r['estado'] ?? '',
                'complemento' => $r['complemento'] ?? '',
                'cep'         => $r['cep'] ?? ''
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

            <?php if ($telefone_resp !== ''): ?>
              <div class="resp-contato-item">
                <i class="fa fa-phone"></i> <?= e($telefone_resp) ?>
              </div>
            <?php endif; ?>

            <?php if ($email_resp !== ''): ?>
              <div class="resp-contato-item resp-contato-email" title="<?= e($email_resp) ?>">
                <i class="fa fa-envelope-o"></i> <?= e($email_resp) ?>
              </div>
            <?php endif; ?>

            <div class="responsavel-card-acoes">
              <!-- Botão Verificar Endereço -->
              <button type="button" class="btn-icon-acao endereco" title="Ver Endereço" aria-label="Ver Endereço"
                      onclick="verificarEndereco(
                          <?= e(json_encode($nome_resp)) ?>,
                          <?= e(json_encode($endereco_dados)) ?>
                      )">
                <i class="fa fa-map-marker"></i>
              </button>

              <!-- Botão Alterar -->
              <button type="button" class="btn-icon-acao editar" title="Alterar Responsável" aria-label="Alterar Responsável"
                      onclick="abrirModalEditar(
                          <?= $id_resp ?>,
                          <?= e(json_encode($nome_resp)) ?>,
                          <?= e(json_encode($email_resp)) ?>,
                          <?= e(json_encode($telefone_resp)) ?>,
                          <?= e(json_encode($r['foto'] ?? '')) ?>
                      );">
                <i class="fa fa-pencil"></i>
              </button>

              <!-- Botão Excluir -->
              <button type="button" class="btn-icon-acao excluir" title="Excluir Responsável" aria-label="Excluir Responsável"
                      onclick="confirmarExclusao(<?= $id_resp ?>, <?= e(json_encode($nome_resp)) ?>)">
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
        $query_params['pagina'] = 'administracao/responsaveis';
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

<!-- Modal de Inserção / Alteração de Responsável -->
<div id="modalNovoResponsavel" class="modal-overlay" style="display: none;">
  <div class="modal-box">
    <form method="POST" action="paginas/administracao/salvar_responsavel.php" id="formSalvarResponsavel" enctype="multipart/form-data">
      <input type="hidden" name="acao" id="acaoModal" value="inserir">
      <input type="hidden" name="id" id="id_responsavel" value="">
      <input type="hidden" name="foto_atual" id="foto_atual" value="">

      <div class="modal-header-custom">
        <h4 id="tituloModal"><i class="fa fa-user-plus"></i> Novo Responsável</h4>
        <button type="button" class="modal-close-btn" onclick="fecharModalNovo()" aria-label="Fechar modal">×</button>
      </div>

      <div class="modal-body-custom">
        <!-- Linha 1: Nome Completo -->
        <div class="resp-form-group">
          <label for="modal_nome">Nome</label>
          <div class="resp-input-icon">
            <i class="fa fa-user"></i>
            <input type="text" id="modal_nome" name="nome" maxlength="200" required placeholder="Ex: João da Silva">
          </div>
        </div>

        <!-- Linha 2: Telefone e E-mail -->
        <div class="resp-form-row">
          <div class="resp-form-group resp-col-half">
            <label for="modal_telefone">Celular</label>
            <div class="resp-input-icon">
              <i class="fa fa-phone"></i>
              <input type="text" id="modal_telefone" name="telefone" maxlength="16" placeholder="Ex: (65) 9 9999-9999">
            </div>
          </div>

          <div class="resp-form-group resp-col-half">
            <label for="modal_email">E-mail</label>
            <div class="resp-input-icon">
              <i class="fa fa-envelope-o"></i>
              <input type="email" id="modal_email" name="email" maxlength="200" placeholder="Ex: joao@email.com">
            </div>
          </div>
        </div>

        <!-- Linha 3: Foto (Arquivo ou URL) -->
        <div class="resp-form-group" style="margin-bottom: 0;">
          <label for="modal_foto_arquivo">Foto (Arquivo ou URL)</label>
          <div class="resp-file-wrap">
            <input type="file" id="modal_foto_arquivo" name="foto_arquivo" accept="image/*">
          </div>
          <input type="text" class="resp-url-input" id="modal_foto_url" name="foto_url" placeholder="Ou informe a URL da foto...">
        </div>
      </div>

      <div class="modal-footer-custom">
        <button type="button" class="btn-prisma btn-prisma-ghost" onclick="fecharModalNovo()">Cancelar</button>
        <button type="submit" class="btn-prisma btn-prisma-primary">
          <i class="fa fa-save"></i> Gravar Responsável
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
</script>

<!-- Importação do arquivo de Script JavaScript -->
<script src="<?= asset($url_js_resp . '?v=' . $versao_js_responsaveis) ?>"></script>