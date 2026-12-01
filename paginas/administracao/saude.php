<?php
/**
 * PRISMA - Página Gerenciamento de Saúde (tabela saude)
 * Local: /prisma/paginas/administracao/saude.php (incluída pelo template.php)
 * Colunas: id, alunoId, alergia, qualAlergia, controlada, remedios, necessidades
 */

ob_start();

if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: /prisma/blank.php?pagina=administracao/saude");
    exit();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($pdo)) {
    $caminhosConexao = [
        __DIR__ . '/../../includes/conexao.php',
        __DIR__ . '/../includes/conexao.php',
        __DIR__ . '/includes/conexao.php',
    ];
    foreach ($caminhosConexao as $arqConexao) {
        if (is_file($arqConexao)) {
            require_once $arqConexao;
            break;
        }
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

function primeiroEUltimoNomeCabecalhoSau($nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim((string) $nome)), 'strlen'));
    if (empty($partes)) {
        return '';
    }
    return (count($partes) === 1) ? $partes[0] : $partes[0] . ' ' . end($partes);
}

function iniciaisAlunoSau(string $nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim($nome)), 'strlen'));
    if (empty($partes)) {
        return '?';
    }
    $primeira = mb_substr($partes[0], 0, 1, 'UTF-8');
    $ultima   = count($partes) > 1 ? mb_substr(end($partes), 0, 1, 'UTF-8') : '';
    return mb_strtoupper($primeira . $ultima, 'UTF-8');
}

function normalizarSimNaoSau(?string $valor): string
{
    $v = mb_strtolower(trim((string) $valor), 'UTF-8');
    if (in_array($v, ['sim', 's', '1', 'true'], true)) {
        return 'Sim';
    }
    return 'Não';
}

// Exclusão via AJAX
if (isset($_GET['acao']) && $_GET['acao'] === 'excluir' && isset($_GET['id'])) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }

    $id_excluir = (int) $_GET['id'];
    $flags_json = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    if ($id_excluir <= 0) {
        echo json_encode(['sucesso' => false, 'mensagem' => 'ID inválido para exclusão.'], $flags_json);
        exit();
    }

    if (isset($pdo)) {
        try {
            $stmt = $pdo->prepare("DELETE FROM saude WHERE id = :id");
            $stmt->execute([':id' => $id_excluir]);

            echo json_encode(['sucesso' => true, 'mensagem' => 'Registro de saúde excluído com sucesso!'], $flags_json);
        } catch (Throwable $e) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'Erro ao excluir: ' . $e->getMessage()], $flags_json);
        }
    } else {
        echo json_encode(['sucesso' => false, 'mensagem' => 'Erro de conexão com o banco de dados.'], $flags_json);
    }
    exit();
}

$filtro_busca      = trim((string) ($_GET['filtro_busca'] ?? ''));
$filtro_alergia    = trim((string) ($_GET['filtro_alergia'] ?? ''));
$filtro_controlada = trim((string) ($_GET['filtro_controlada'] ?? ''));

$saude_lista           = [];
$total_registros       = 0;
$total_paginas         = 1;
$pagina_atual          = isset($_GET['p']) ? max(1, (int) $_GET['p']) : 1;
$por_pagina            = 4;
$aviso_pesquisa        = null;
$alunos_lista          = [];
$total_alunos_ativos   = 0;
$total_com_alergia_sim = 0;
$total_controlada_sim  = 0;

if (isset($pdo)) {
    try {
        $stmt_aluno = $pdo->query("SELECT id, nome, codigo FROM alunos ORDER BY nome ASC");
        $alunos_lista = $stmt_aluno->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}

    try {
        $stmt_tot_alunos = $pdo->query("SELECT COUNT(id) FROM alunos WHERE UPPER(TRIM(situacao)) = 'ATIVO' OR situacao = '1'");
        $total_alunos_ativos = (int) $stmt_tot_alunos->fetchColumn();
    } catch (Exception $e) {}

    try {
        $stmt_alg = $pdo->query("SELECT COUNT(*) FROM saude WHERE LOWER(TRIM(alergia)) IN ('sim', 's', '1')");
        $total_com_alergia_sim = (int) $stmt_alg->fetchColumn();
    } catch (Exception $e) {}

    try {
        $stmt_ctr = $pdo->query("SELECT COUNT(*) FROM saude
                                 WHERE LOWER(TRIM(alergia)) IN ('sim', 's', '1')
                                   AND LOWER(TRIM(controlada)) IN ('sim', 's', '1')");
        $total_controlada_sim = (int) $stmt_ctr->fetchColumn();
    } catch (Exception $e) {}

    $where_clauses = [];
    $params        = [];

    $sql_base = "FROM saude
                 INNER JOIN alunos ON saude.alunoId = alunos.id";

    if ($filtro_busca !== '') {
        $where_clauses[] = "(alunos.nome LIKE :filtro_nome
                             OR alunos.codigo LIKE :filtro_codigo
                             OR saude.qualAlergia LIKE :filtro_alergia_texto
                             OR saude.remedios LIKE :filtro_remedios)";
        $params[':filtro_nome']          = '%' . $filtro_busca . '%';
        $params[':filtro_codigo']        = '%' . $filtro_busca . '%';
        $params[':filtro_alergia_texto'] = '%' . $filtro_busca . '%';
        $params[':filtro_remedios']      = '%' . $filtro_busca . '%';
    }

    if ($filtro_alergia !== '') {
        if (normalizarSimNaoSau($filtro_alergia) === 'Sim') {
            $where_clauses[] = "LOWER(TRIM(saude.alergia)) IN ('sim', 's', '1')";
        } else {
            $where_clauses[] = "LOWER(TRIM(saude.alergia)) IN ('nao', 'não', 'n', '0')";
        }
    }

    if ($filtro_controlada !== '') {
        if (normalizarSimNaoSau($filtro_controlada) === 'Sim') {
            $where_clauses[] = "LOWER(TRIM(saude.controlada)) IN ('sim', 's', '1')";
        } else {
            $where_clauses[] = "LOWER(TRIM(saude.controlada)) IN ('nao', 'não', 'n', '0')";
        }
    }

    $sql_where = !empty($where_clauses) ? " WHERE " . implode(" AND ", $where_clauses) : "";

    $stmt_total = $pdo->prepare("SELECT COUNT(*) " . $sql_base . $sql_where);
    foreach ($params as $key => $val) {
        $stmt_total->bindValue($key, $val);
    }
    $stmt_total->execute();
    $total_registros = (int) $stmt_total->fetchColumn();
    $total_paginas   = max(1, (int) ceil($total_registros / $por_pagina));

    if ($filtro_busca !== '' && $total_registros === 0) {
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
            $stmt_com_saude  = $pdo->query("SELECT DISTINCT alunoId FROM saude WHERE alunoId IN ($ids_encontrados)");
            $ids_com_saude   = array_map('intval', $stmt_com_saude->fetchAll(PDO::FETCH_COLUMN));

            $nomes_sem_saude = [];
            foreach ($alunos_encontrados as $al) {
                if (!in_array((int) $al['id'], $ids_com_saude, true)) {
                    $nomes_sem_saude[] = ['codigo' => $al['codigo'], 'nome' => $al['nome']];
                }
            }

            if (!empty($nomes_sem_saude)) {
                $aviso_pesquisa = [
                    'tipo'   => 'sem_registro',
                    'alunos' => array_slice($nomes_sem_saude, 0, 5),
                    'mais'   => count($alunos_encontrados) > 5,
                ];
            } else {
                $aviso_pesquisa = ['tipo' => 'nao_encontrado'];
            }
        } else {
            $aviso_pesquisa = ['tipo' => 'nao_encontrado'];
        }
    }

    if ($pagina_atual > $total_paginas) {
        $pagina_atual = $total_paginas;
    }

    $offset = ($pagina_atual - 1) * $por_pagina;

    $sql_lista = "SELECT saude.id, saude.alunoId, saude.alergia, saude.qualAlergia,
                         saude.controlada, saude.remedios, saude.necessidades,
                         alunos.codigo, alunos.nome AS aluno_nome, alunos.situacao AS aluno_situacao
                  " . $sql_base . "
                  " . $sql_where . "
                  ORDER BY alunos.nome ASC, saude.id DESC
                  LIMIT :limit OFFSET :offset";

    $stmt_lista = $pdo->prepare($sql_lista);
    foreach ($params as $key => $val) {
        $stmt_lista->bindValue($key, $val);
    }
    $stmt_lista->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
    $stmt_lista->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt_lista->execute();
    $saude_lista = $stmt_lista->fetchAll(PDO::FETCH_ASSOC);
}

$url_css_saude = '/prisma/estilos/saude.css';
$url_js_saude  = '/prisma/scripts/saude.js';
$raiz_site     = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$versao_css    = @filemtime($raiz_site . $url_css_saude) ?: 1;
$versao_js     = @filemtime($raiz_site . $url_js_saude) ?: 1;

// Caminhos reais de Bootstrap e Font Awesome, se existirem dentro de /prisma
$candidatos_bootstrap_css = [
    '/prisma/estilos/bootstrap.min.css',
    '/prisma/assets/bootstrap/css/bootstrap.min.css',
    '/prisma/vendor/bootstrap/css/bootstrap.min.css',
    '/prisma/plugins/bootstrap/css/bootstrap.min.css',
];
$url_bootstrap_css = '';
foreach ($candidatos_bootstrap_css as $rel) {
    if ($raiz_site !== '' && is_file($raiz_site . $rel)) {
        $url_bootstrap_css = $rel . '?v=' . (@filemtime($raiz_site . $rel) ?: 1);
        break;
    }
}

$candidatos_fa_css = [
    '/prisma/estilos/font-awesome.min.css',
    '/prisma/assets/font-awesome/css/font-awesome.min.css',
    '/prisma/vendor/font-awesome/css/font-awesome.min.css',
    '/prisma/plugins/font-awesome/css/font-awesome.min.css',
];
$url_fa_css = '';
foreach ($candidatos_fa_css as $rel) {
    if ($raiz_site !== '' && is_file($raiz_site . $rel)) {
        $url_fa_css = $rel . '?v=' . (@filemtime($raiz_site . $rel) ?: 1);
        break;
    }
}

if (ob_get_length()) {
    ob_end_clean();
}

// Cards de totalização
$base_alunos    = max(0, (int) $total_alunos_ativos);
$pct_cadastros  = $base_alunos > 0 ? (int) min(100, round(($total_registros / $base_alunos) * 100)) : 0;
$pct_alergia    = $total_registros > 0 ? (int) min(100, round(($total_com_alergia_sim / $total_registros) * 100)) : 0;
$pct_controlada = $total_com_alergia_sim > 0 ? (int) min(100, round(($total_controlada_sim / $total_com_alergia_sim) * 100)) : 0;

$cards_totais_saude = [
    [
        'numero'  => number_format($total_registros, 0, ',', '.'),
        'percent' => $pct_cadastros,
        'detalhe' => 'de ' . number_format($total_alunos_ativos, 0, ',', '.') . ' alunos ativos',
        'nome'    => 'Registros de Saúde',
        'id'      => 'contadorSaude',
    ],
    [
        'numero'  => number_format($total_com_alergia_sim, 0, ',', '.'),
        'percent' => $pct_alergia,
        'detalhe' => $pct_alergia . '% marcados com Alergia (Sim)',
        'nome'    => 'Possuem Alergia',
        'id'      => '',
    ],
    [
        'numero'  => number_format($total_controlada_sim, 0, ',', '.'),
        'percent' => $pct_controlada,
        'detalhe' => $pct_controlada . '% dos casos com alergia',
        'nome'    => 'Alergia Controlada (Sim)',
        'id'      => '',
    ],
];
?>

<?php if ($url_bootstrap_css !== ''): ?>
<link rel="stylesheet" href="<?= asset($url_bootstrap_css) ?>">
<?php endif; ?>

<?php if ($url_fa_css !== ''): ?>
<link rel="stylesheet" href="<?= asset($url_fa_css) ?>">
<?php else: ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" />
<?php endif; ?>

<!-- Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

<!-- Estilos da página Saúde (padrão PRISMA) -->
<link rel="stylesheet" href="<?= asset($url_css_saude . '?v=' . $versao_css) ?>">

<!-- Cabeçalho da Página -->
<section class="greeting sau-greeting">
  <div>
    <h2>Gerenciamento de Saúde</h2>
    <p>Alergias, medicamentos de uso contínuo e necessidades específicas dos alunos.</p>
  </div>
  <nav class="sau-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Administração</span>
    <span>/</span>
    <strong>Saúde</strong>
  </nav>
</section>

<!-- Cards de Totalização -->
<section class="totais-area-wrapper">
  <div class="totais-area-titulo">
    <i class="fa fa-bar-chart"></i> Resumo dos Dados de Saúde
  </div>

  <div class="totais-linha">
    <?php foreach ($cards_totais_saude as $card): ?>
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

<!-- Card de Pesquisa / Filtros -->
<section class="card sau-filter-card">
  <form method="GET" action="blank.php" class="sau-filter-form">
    <input type="hidden" name="pagina" value="administracao/saude">

    <div class="sau-filter-field">
      <label for="filtro_busca">Pesquisar por Nome, Código, Alergia ou Remédio</label>
      <div class="sau-input-icon">
        <i class="fa fa-search"></i>
        <input type="text" id="filtro_busca" name="filtro_busca" value="<?= e($filtro_busca) ?>" placeholder="Digite o nome, código, alergia ou remédio...">
      </div>
    </div>

    <div class="sau-filter-opt">
      <label for="filtro_alergia">Alergia</label>
      <div class="sau-input-icon">
        <i class="fa fa-exclamation-triangle"></i>
        <select id="filtro_alergia" name="filtro_alergia">
          <option value="">Todos</option>
          <option value="Sim" <?= ($filtro_alergia === 'Sim') ? 'selected' : '' ?>>Sim</option>
          <option value="Não" <?= ($filtro_alergia === 'Não' || $filtro_alergia === 'Nao') ? 'selected' : '' ?>>Não</option>
        </select>
      </div>
    </div>

    <div class="sau-filter-opt">
      <label for="filtro_controlada">Controlada</label>
      <div class="sau-input-icon">
        <i class="fa fa-check-circle"></i>
        <select id="filtro_controlada" name="filtro_controlada">
          <option value="">Todos</option>
          <option value="Sim" <?= ($filtro_controlada === 'Sim') ? 'selected' : '' ?>>Sim</option>
          <option value="Não" <?= ($filtro_controlada === 'Não' || $filtro_controlada === 'Nao') ? 'selected' : '' ?>>Não</option>
        </select>
      </div>
    </div>

    <div class="sau-filter-actions">
      <button type="submit" class="btn-prisma btn-prisma-primary">
        <i class="fa fa-filter"></i> Filtrar
      </button>
      <?php if ($filtro_busca !== '' || $filtro_alergia !== '' || $filtro_controlada !== ''): ?>
        <a href="blank.php?pagina=administracao/saude" class="btn-prisma btn-prisma-ghost" title="Limpar Filtros">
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
      <div class="card-title">Registros de saúde cadastrados</div>
      <div class="card-note">
        Exibindo <?= count($saude_lista) ?> de <?= number_format($total_registros, 0, ',', '.') ?> registro(s) encontrado(s)
      </div>
    </div>

    <button type="button" class="btn-prisma btn-prisma-primary" onclick="abrirModalNovo()">
      <i class="fa fa-plus"></i> Novo Registro
    </button>
  </div>

  <?php if (empty($saude_lista)): ?>
    <div class="sau-empty-state">
      <i class="fa fa-heartbeat"></i>
      <p>Nenhum registro de saúde encontrado.</p>
      <span>Clique em <strong>Novo Registro</strong> para cadastrar os dados de saúde de um aluno.</span>
    </div>
  <?php else: ?>
    <div class="sau-grade">
      <?php foreach ($saude_lista as $item): ?>
        <?php
            $id_saude        = (int) $item['id'];
            $aluno_id        = (int) $item['alunoId'];
            $codigo_aluno    = trim((string) ($item['codigo'] ?? ''));
            $nome_aluno      = (string) ($item['aluno_nome'] ?? '');
            $situacao_aluno  = strtoupper(trim((string) ($item['aluno_situacao'] ?? 'ATIVO')));
            $is_ativo        = ($situacao_aluno === 'ATIVO' || $situacao_aluno === '1');
            $alergia_val     = normalizarSimNaoSau($item['alergia'] ?? 'Não');
            $qual_alergia    = trim((string) ($item['qualAlergia'] ?? ''));
            $controlada_raw  = trim((string) ($item['controlada'] ?? ''));
            $controlada_val  = ($controlada_raw === '') ? '' : normalizarSimNaoSau($controlada_raw);
            $remedios_val    = trim((string) ($item['remedios'] ?? ''));
            $necessidades    = trim((string) ($item['necessidades'] ?? ''));

            $url_foto_aluno = '';
            if ($codigo_aluno !== '' && $raiz_site !== '' && !preg_match('/[\/\\\\]|\.\./', $codigo_aluno)) {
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
        ?>
        <article class="aluno-card <?= (!$is_ativo) ? 'inativo' : '' ?>">
          <div class="aluno-card-header" title="<?= e($nome_aluno) ?>">
            <span class="aluno-card-nome"><?= e(primeiroEUltimoNomeCabecalhoSau($nome_aluno)) ?></span>
            <?php if ($codigo_aluno !== ''): ?>
              <span class="aluno-card-codigo">#<?= e($codigo_aluno) ?></span>
            <?php endif; ?>
          </div>

          <!-- Foto e dados lado a lado -->
          <div class="aluno-card-body">
            <div class="sau-foto-wrap">
              <div class="sau-foto">
                <?php if ($url_foto_aluno !== ''): ?>
                  <img src="<?= e($url_foto_aluno) ?>" alt="Foto de <?= e($nome_aluno) ?>" loading="lazy">
                <?php else: ?>
                  <span class="sau-iniciais" aria-hidden="true"><?= e(iniciaisAlunoSau($nome_aluno)) ?></span>
                <?php endif; ?>
              </div>
            </div>

            <div class="sau-dados-bloco">
              <div class="sau-dados-titulo">
                <span><i class="fa fa-heartbeat"></i> Dados de Saúde</span>
              </div>

              <div class="sau-info-box">
                <div class="sau-info-linha">
                  <span class="sau-info-label"><i class="fa fa-exclamation-triangle"></i> Alergia:</span>
                  <span class="sau-info-valor">
                    <span class="<?= ($alergia_val === 'Sim') ? 'sau-badge-alerta' : 'sau-badge-nao' ?>"><?= e($alergia_val) ?></span>
                  </span>
                </div>

                <div class="sau-info-linha">
                  <span class="sau-info-label"><i class="fa fa-tag"></i> Qual:</span>
                  <span class="sau-info-valor"><?= $qual_alergia !== '' ? e($qual_alergia) : '-' ?></span>
                </div>

                <div class="sau-info-linha">
                  <span class="sau-info-label"><i class="fa fa-check-circle"></i> Controlada:</span>
                  <span class="sau-info-valor">
                    <?php if ($controlada_val === ''): ?>
                      -
                    <?php else: ?>
                      <span class="<?= ($controlada_val === 'Sim') ? 'sau-badge-sim' : 'sau-badge-nao' ?>"><?= e($controlada_val) ?></span>
                    <?php endif; ?>
                  </span>
                </div>

                <div class="sau-info-linha">
                  <span class="sau-info-label"><i class="fa fa-medkit"></i> Remédios:</span>
                  <span class="sau-info-valor"><?= $remedios_val !== '' ? e($remedios_val) : '-' ?></span>
                </div>
              </div>
            </div>
          </div>

          <!-- Necessidades: texto em largura total -->
          <div class="sau-texto-largo">
            <div class="sau-texto-largo-titulo">
              <i class="fa fa-info-circle"></i> Necessidades
            </div>
            <div class="sau-texto-largo-valor"><?= $necessidades !== '' ? e($necessidades) : '-' ?></div>
          </div>

          <!-- Ações -->
          <div class="sau-rodape">
            <div class="sau-card-acoes">
              <button type="button" class="btn-icon-acao editar" title="Alterar Registro" aria-label="Alterar Registro"
                      onclick="abrirModalEditar(
                        <?= $id_saude ?>,
                        <?= $aluno_id ?>,
                        <?= e(json_encode($nome_aluno, JSON_UNESCAPED_UNICODE)) ?>,
                        <?= e(json_encode($codigo_aluno, JSON_UNESCAPED_UNICODE)) ?>,
                        <?= e(json_encode($alergia_val, JSON_UNESCAPED_UNICODE)) ?>,
                        <?= e(json_encode($qual_alergia, JSON_UNESCAPED_UNICODE)) ?>,
                        <?= e(json_encode($controlada_val, JSON_UNESCAPED_UNICODE)) ?>,
                        <?= e(json_encode($remedios_val, JSON_UNESCAPED_UNICODE)) ?>,
                        <?= e(json_encode($necessidades, JSON_UNESCAPED_UNICODE)) ?>
                      );">
                <i class="fa fa-pencil"></i>
              </button>

              <button type="button" class="btn-icon-acao excluir" title="Excluir Registro" aria-label="Excluir Registro"
                      onclick="confirmarExclusao(
                        <?= $id_saude ?>,
                        <?= e(json_encode($nome_aluno, JSON_UNESCAPED_UNICODE)) ?>
                      );">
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
        $query_params = ['pagina' => 'administracao/saude'];
        if ($filtro_busca !== '')      $query_params['filtro_busca']      = $filtro_busca;
        if ($filtro_alergia !== '')    $query_params['filtro_alergia']    = $filtro_alergia;
        if ($filtro_controlada !== '') $query_params['filtro_controlada'] = $filtro_controlada;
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

<!-- Modal de Cadastro / Alteração de Registro de Saúde -->
<div id="modalSaude" class="modal-overlay" style="display: none;">
  <div class="modal-box">
    <form method="POST" action="/prisma/paginas/administracao/salvar_saude.php" id="formSalvarSaude">
      <input type="hidden" name="acao" id="acaoModal" value="inserir">
      <input type="hidden" name="id" id="id_saude" value="">

      <div class="modal-header-custom">
        <h4 id="tituloModal"><i class="fa fa-plus-circle"></i> Novo Registro de Saúde</h4>
        <button type="button" class="modal-close-btn" onclick="fecharModal()" aria-label="Fechar modal">×</button>
      </div>

      <div class="modal-body-custom">
        <!-- Aluno (Select2 na inclusão; rótulo fixo na alteração) -->
        <div class="sau-form-group" id="grupo_aluno_select">
          <label for="modal_aluno_id">Aluno</label>
          <select class="select2-pesquisa" id="modal_aluno_id" name="alunoId">
            <option value="">Selecione ou pesquise o aluno...</option>
            <?php foreach ($alunos_lista as $aluno): ?>
              <option value="<?= (int) $aluno['id'] ?>"><?= e($aluno['codigo'] . ' - ' . $aluno['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="sau-form-group" id="grupo_aluno_texto" style="display: none;">
          <label>Aluno</label>
          <div class="sau-aluno-edicao-box" id="texto_aluno_edicao"></div>
        </div>

        <!-- Linha 1: Alergia (Sim/Não) e Controlada (Sim/Não), independentes -->
        <div class="sau-form-row">
          <div class="sau-form-group sau-col-half">
            <label>Alergia</label>
            <div class="sau-radio-group" role="radiogroup" aria-label="Alergia">
              <label class="sau-radio-option" for="alergia_sim">
                <input type="radio" id="alergia_sim" name="alergia" value="Sim">
                <span>Sim</span>
              </label>
              <label class="sau-radio-option" for="alergia_nao">
                <input type="radio" id="alergia_nao" name="alergia" value="Não">
                <span>Não</span>
              </label>
            </div>
          </div>

          <div class="sau-form-group sau-col-half">
            <label>Controlada</label>
            <div class="sau-radio-group" role="radiogroup" aria-label="Controlada">
              <label class="sau-radio-option" for="controlada_sim">
                <input type="radio" id="controlada_sim" name="controlada" value="Sim">
                <span>Sim</span>
              </label>
              <label class="sau-radio-option" for="controlada_nao">
                <input type="radio" id="controlada_nao" name="controlada" value="Não">
                <span>Não</span>
              </label>
            </div>
          </div>
        </div>

        <!-- Linha 2: Qual alergia (habilitado somente quando Alergia = Sim) -->
        <div class="sau-form-row">
          <div class="sau-form-group sau-col-full" id="grupo_qual_alergia">
            <label for="modal_qual_alergia">Qual alergia</label>
            <div class="sau-input-icon">
              <i class="fa fa-tag"></i>
              <input type="text" id="modal_qual_alergia" name="qualAlergia" placeholder="Ex: Amendoim, Dipirona..." disabled>
            </div>
          </div>
        </div>

        <!-- Linha 3: Remédios -->
        <div class="sau-form-row">
          <div class="sau-form-group sau-col-full">
            <label for="modal_remedios">Remédios</label>
            <div class="sau-input-icon">
              <i class="fa fa-medkit"></i>
              <input type="text" id="modal_remedios" name="remedios" placeholder="Ex: Ritalina 10mg (manhã)">
            </div>
          </div>
        </div>

        <!-- Linha 4: Necessidades -->
        <div class="sau-form-row">
          <div class="sau-form-group sau-col-full" style="margin-bottom: 0;">
            <label for="modal_necessidades">Necessidades</label>
            <textarea class="sau-textarea" id="modal_necessidades" name="necessidades" placeholder="Descreva necessidades específicas do aluno..."></textarea>
          </div>
        </div>
      </div>

      <div class="modal-footer-custom">
        <button type="button" class="btn-prisma btn-prisma-ghost" onclick="fecharModal()">Cancelar</button>
        <button type="submit" class="btn-prisma btn-prisma-primary" id="btnSalvarModal">
          <i class="fa fa-save"></i> Cadastrar Registro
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
window.avisoPesquisa = <?= json_encode($aviso_pesquisa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<!-- Script de gerenciamento da página -->
<script src="<?= asset($url_js_saude . '?v=' . $versao_js) ?>"></script>