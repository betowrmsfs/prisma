<?php
/**
 * PRISMA - Página Gerenciamento Geral (tabela geral)
 * Local: /prisma/paginas/administracao/geral.php (incluída pelo template.php)
 * Colunas da tabela geral: id, alunoId, nascimento, entrou, familiar, pais, celular, email
 */

ob_start();

if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: /prisma/blank.php?pagina=administracao/geral");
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

function primeiroEUltimoNomeCabecalhoGer($nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim((string) $nome)), 'strlen'));
    if (empty($partes)) {
        return '';
    }
    return (count($partes) === 1) ? $partes[0] : $partes[0] . ' ' . end($partes);
}

function iniciaisAlunoGer(string $nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim($nome)), 'strlen'));
    if (empty($partes)) {
        return '?';
    }
    $primeira = mb_substr($partes[0], 0, 1, 'UTF-8');
    $ultima   = count($partes) > 1 ? mb_substr(end($partes), 0, 1, 'UTF-8') : '';
    return mb_strtoupper($primeira . $ultima, 'UTF-8');
}

function formatarDataBrGer(?string $dataIso): string
{
    $dataIso = trim((string) $dataIso);
    if ($dataIso === '' || $dataIso === '0000-00-00') {
        return '-';
    }
    $dt = DateTime::createFromFormat('Y-m-d', substr($dataIso, 0, 10));
    if ($dt instanceof DateTime) {
        return $dt->format('d/m/Y');
    }
    return $dataIso;
}

function formatarCelularBrGer(?string $celular): string
{
    $digitos = preg_replace('/\D+/', '', (string) $celular);
    if ($digitos === '') {
        return '-';
    }
    if (strlen($digitos) === 11) {
        return sprintf(
            '(%s) %s %s-%s',
            substr($digitos, 0, 2),
            substr($digitos, 2, 1),
            substr($digitos, 3, 4),
            substr($digitos, 7, 4)
        );
    }
    return (string) $celular;
}

function normalizarSimNaoGer(?string $valor): string
{
    $v = mb_strtolower(trim((string) $valor), 'UTF-8');
    if (in_array($v, ['sim', 's', '1', 'true'], true)) {
        return 'Sim';
    }
    if (in_array($v, ['nao', 'não', 'n', '0', 'false'], true)) {
        return 'Não';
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
            $stmt = $pdo->prepare("DELETE FROM geral WHERE id = :id");
            $stmt->execute([':id' => $id_excluir]);

            echo json_encode(['sucesso' => true, 'mensagem' => 'Registro geral excluído com sucesso!'], $flags_json);
        } catch (Throwable $e) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'Erro ao excluir: ' . $e->getMessage()], $flags_json);
        }
    } else {
        echo json_encode(['sucesso' => false, 'mensagem' => 'Erro de conexão com o banco de dados.'], $flags_json);
    }
    exit();
}

$filtro_busca    = trim((string) ($_GET['filtro_busca'] ?? ''));
$filtro_familiar = trim((string) ($_GET['filtro_familiar'] ?? ''));
$filtro_pais     = trim((string) ($_GET['filtro_pais'] ?? ''));

$geral_lista            = [];
$total_registros        = 0;
$total_paginas          = 1;
$pagina_atual           = isset($_GET['p']) ? max(1, (int) $_GET['p']) : 1;
$por_pagina             = 6;
$aviso_pesquisa         = null;
$alunos_lista           = [];
$total_alunos_ativos    = 0;
$total_com_familiar_sim = 0;
$total_com_pais_sim     = 0;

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
        $stmt_fam = $pdo->query("SELECT COUNT(*) FROM geral WHERE LOWER(TRIM(familiar)) IN ('sim', 's', '1')");
        $total_com_familiar_sim = (int) $stmt_fam->fetchColumn();
    } catch (Exception $e) {}

    try {
        $stmt_pais = $pdo->query("SELECT COUNT(*) FROM geral WHERE LOWER(TRIM(pais)) IN ('sim', 's', '1')");
        $total_com_pais_sim = (int) $stmt_pais->fetchColumn();
    } catch (Exception $e) {}

    $where_clauses = [];
    $params        = [];

    $sql_base = "FROM geral
                 INNER JOIN alunos ON geral.alunoId = alunos.id";

    if ($filtro_busca !== '') {
        $where_clauses[] = "(alunos.nome LIKE :filtro_nome OR alunos.codigo LIKE :filtro_codigo OR geral.email LIKE :filtro_email OR geral.celular LIKE :filtro_celular)";
        $params[':filtro_nome']    = '%' . $filtro_busca . '%';
        $params[':filtro_codigo']  = '%' . $filtro_busca . '%';
        $params[':filtro_email']   = '%' . $filtro_busca . '%';
        $params[':filtro_celular'] = '%' . $filtro_busca . '%';
    }

    if ($filtro_familiar !== '') {
        $fam_norm = normalizarSimNaoGer($filtro_familiar);
        if ($fam_norm === 'Sim') {
            $where_clauses[] = "LOWER(TRIM(geral.familiar)) IN ('sim', 's', '1')";
        } else {
            $where_clauses[] = "LOWER(TRIM(geral.familiar)) IN ('nao', 'não', 'n', '0')";
        }
    }

    if ($filtro_pais !== '') {
        $pais_norm = normalizarSimNaoGer($filtro_pais);
        if ($pais_norm === 'Sim') {
            $where_clauses[] = "LOWER(TRIM(geral.pais)) IN ('sim', 's', '1')";
        } else {
            $where_clauses[] = "LOWER(TRIM(geral.pais)) IN ('nao', 'não', 'n', '0')";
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
            $stmt_com_ger = $pdo->query("SELECT DISTINCT alunoId FROM geral WHERE alunoId IN ($ids_encontrados)");
            $ids_com_ger = array_map('intval', $stmt_com_ger->fetchAll(PDO::FETCH_COLUMN));

            $nomes_sem_ger = [];
            foreach ($alunos_encontrados as $al) {
                if (!in_array((int) $al['id'], $ids_com_ger, true)) {
                    $nomes_sem_ger[] = ['codigo' => $al['codigo'], 'nome' => $al['nome']];
                }
            }

            if (!empty($nomes_sem_ger)) {
                $aviso_pesquisa = [
                    'tipo'   => 'sem_registro',
                    'alunos' => array_slice($nomes_sem_ger, 0, 5),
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

    $sql_lista = "SELECT geral.id, geral.alunoId, geral.nascimento, geral.entrou,
                         geral.familiar, geral.pais, geral.celular, geral.email,
                         alunos.codigo, alunos.nome AS aluno_nome, alunos.situacao AS aluno_situacao
                  " . $sql_base . "
                  " . $sql_where . "
                  ORDER BY alunos.nome ASC, geral.id DESC
                  LIMIT :limit OFFSET :offset";

    $stmt_lista = $pdo->prepare($sql_lista);
    foreach ($params as $key => $val) {
        $stmt_lista->bindValue($key, $val);
    }
    $stmt_lista->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
    $stmt_lista->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt_lista->execute();
    $geral_lista = $stmt_lista->fetchAll(PDO::FETCH_ASSOC);
}

$url_css_geral  = '/prisma/estilos/geral.css';
$url_js_geral   = '/prisma/scripts/geral.js';
$raiz_site      = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$versao_css_ger = @filemtime($raiz_site . $url_css_geral) ?: 1;
$versao_js_ger  = @filemtime($raiz_site . $url_js_geral) ?: 1;

// Localiza caminhos reais de Bootstrap e Font Awesome se existirem dentro de /prisma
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

<!-- Estilos da página Geral (padrão PRISMA) -->
<link rel="stylesheet" href="<?= asset($url_css_geral . '?v=' . $versao_css_ger) ?>">

<!-- Cabeçalho da Página -->
<section class="greeting ger-greeting">
  <div>
    <h2>Gerenciamento Geral</h2>
    <p>Informações gerais de nascimento, ingresso, vínculo familiar, país e contato dos alunos.</p>
  </div>
  <nav class="ger-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Administração</span>
    <span>/</span>
    <strong>Geral</strong>
  </nav>
</section>

<?php
$base_alunos   = max(0, (int) $total_alunos_ativos);
$pct_cadastros = $base_alunos > 0 ? (int) min(100, round(($total_registros / $base_alunos) * 100)) : 0;
$pct_familiar  = $total_registros > 0 ? (int) min(100, round(($total_com_familiar_sim / $total_registros) * 100)) : 0;
$pct_pais      = $total_registros > 0 ? (int) min(100, round(($total_com_pais_sim / $total_registros) * 100)) : 0;

$cards_totais_geral = [
    [
        'numero'  => number_format($total_registros, 0, ',', '.'),
        'percent' => $pct_cadastros,
        'detalhe' => 'de ' . number_format($total_alunos_ativos, 0, ',', '.') . ' alunos ativos',
        'nome'    => 'Registros Gerais',
        'id'      => 'contadorRegistros',
    ],
    [
        'numero'  => number_format($total_com_familiar_sim, 0, ',', '.'),
        'percent' => $pct_familiar,
        'detalhe' => $pct_familiar . '% marcados como Sim',
        'nome'    => 'Possuem Familiar (Sim)',
        'id'      => '',
    ],
    [
        'numero'  => number_format($total_com_pais_sim, 0, ',', '.'),
        'percent' => $pct_pais,
        'detalhe' => $pct_pais . '% marcados como Sim',
        'nome'    => 'Possuem Pais (Sim)',
        'id'      => '',
    ],
];
?>
<!-- Cards de Totalização -->
<section class="totais-area-wrapper">
  <div class="totais-area-titulo">
    <i class="fa fa-bar-chart"></i> Resumo dos Dados Gerais
  </div>

  <div class="totais-linha">
    <?php foreach ($cards_totais_geral as $card): ?>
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
<section class="card ger-filter-card">
  <form method="GET" action="blank.php" class="ger-filter-form">
    <input type="hidden" name="pagina" value="administracao/geral">

    <div class="ger-filter-field">
      <label for="filtro_busca">Pesquisar por Nome, Código, E-mail ou Celular</label>
      <div class="ger-input-icon">
        <i class="fa fa-search"></i>
        <input type="text" id="filtro_busca" name="filtro_busca" value="<?= e($filtro_busca) ?>" placeholder="Digite o nome, código, celular ou e-mail...">
      </div>
    </div>

    <div class="ger-filter-field ger-filter-opt">
      <label for="filtro_familiar">Familiar</label>
      <div class="ger-input-icon">
        <i class="fa fa-users"></i>
        <select id="filtro_familiar" name="filtro_familiar">
          <option value="">Todos</option>
          <option value="Sim" <?= ($filtro_familiar === 'Sim') ? 'selected' : '' ?>>Sim</option>
          <option value="Não" <?= ($filtro_familiar === 'Não' || $filtro_familiar === 'Nao') ? 'selected' : '' ?>>Não</option>
        </select>
      </div>
    </div>

    <div class="ger-filter-field ger-filter-opt">
      <label for="filtro_pais">Pais</label>
      <div class="ger-input-icon">
        <i class="fa fa-heart"></i>
        <select id="filtro_pais" name="filtro_pais">
          <option value="">Todos</option>
          <option value="Sim" <?= ($filtro_pais === 'Sim') ? 'selected' : '' ?>>Sim</option>
          <option value="Não" <?= ($filtro_pais === 'Não' || $filtro_pais === 'Nao') ? 'selected' : '' ?>>Não</option>
        </select>
      </div>
    </div>

    <div class="ger-filter-actions">
      <button type="submit" class="btn-prisma btn-prisma-primary">
        <i class="fa fa-filter"></i> Filtrar
      </button>
      <?php if ($filtro_busca !== '' || $filtro_familiar !== '' || $filtro_pais !== ''): ?>
        <a href="blank.php?pagina=administracao/geral" class="btn-prisma btn-prisma-ghost" title="Limpar Filtros">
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
      <div class="card-title">Registros gerais cadastrados</div>
      <div class="card-note">
        Exibindo <?= count($geral_lista) ?> de <?= number_format($total_registros, 0, ',', '.') ?> registro(s) encontrado(s)
      </div>
    </div>

    <button type="button" class="btn-prisma btn-prisma-primary" onclick="abrirModalNovo()">
      <i class="fa fa-plus"></i> Novo Registro
    </button>
  </div>

  <?php if (empty($geral_lista)): ?>
    <div class="ger-empty-state">
      <i class="fa fa-address-card-o"></i>
      <p>Nenhum registro geral encontrado.</p>
      <span>Clique em <strong>Novo Registro</strong> para cadastrar os dados gerais de um aluno.</span>
    </div>
  <?php else: ?>
    <div class="row-alunos">
      <?php foreach ($geral_lista as $item): ?>
        <?php
            $id_geral       = (int) $item['id'];
            $aluno_id       = (int) $item['alunoId'];
            $codigo_aluno   = trim((string) ($item['codigo'] ?? ''));
            $nome_aluno     = (string) ($item['aluno_nome'] ?? '');
            $situacao_aluno = strtoupper(trim((string) ($item['aluno_situacao'] ?? 'ATIVO')));
            $is_ativo       = ($situacao_aluno === 'ATIVO' || $situacao_aluno === '1');
            $nascimento_iso = substr((string) ($item['nascimento'] ?? ''), 0, 10);
            $nascimento_br  = formatarDataBrGer($nascimento_iso);
            $entrou_val     = (int) ($item['entrou'] ?? 0);
            $familiar_val   = normalizarSimNaoGer($item['familiar'] ?? 'Não');
            $pais_val       = normalizarSimNaoGer($item['pais'] ?? 'Não');
            $celular_br     = formatarCelularBrGer($item['celular'] ?? '');
            $email_val      = trim((string) ($item['email'] ?? ''));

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
            <span class="aluno-card-nome"><?= e(primeiroEUltimoNomeCabecalhoGer($nome_aluno)) ?></span>
            <?php if ($codigo_aluno !== ''): ?>
              <span class="aluno-card-codigo">#<?= e($codigo_aluno) ?></span>
            <?php endif; ?>
          </div>

          <div class="aluno-card-body">
            <div class="ger-aluno-foto-wrap">
              <div class="ger-aluno-foto">
                <?php if ($url_foto_aluno !== ''): ?>
                  <img src="<?= e($url_foto_aluno) ?>" alt="Foto de <?= e($nome_aluno) ?>" loading="lazy">
                <?php else: ?>
                  <span class="ger-aluno-iniciais" aria-hidden="true"><?= e(iniciaisAlunoGer($nome_aluno)) ?></span>
                <?php endif; ?>
              </div>
            </div>

            <div class="ger-dados-bloco">
              <div class="ger-dados-titulo">
                <span><i class="fa fa-id-card-o"></i> Dados Gerais</span>
              </div>

              <div class="ger-info-box">
                <div class="ger-info-linha">
                  <span class="ger-info-label"><i class="fa fa-calendar"></i> Nascimento:</span>
                  <span class="ger-info-valor"><?= e($nascimento_br) ?></span>
                </div>

                <div class="ger-info-linha">
                  <span class="ger-info-label"><i class="fa fa-sign-in"></i> Entrou:</span>
                  <span class="ger-info-valor"><?= $entrou_val > 0 ? e((string) $entrou_val) : '-' ?></span>
                </div>

                <div class="ger-info-linha">
                  <span class="ger-info-label"><i class="fa fa-users"></i> Familiar:</span>
                  <span class="ger-info-valor">
                    <span class="<?= ($familiar_val === 'Sim') ? 'ger-badge-sim' : 'ger-badge-nao' ?>"><?= e($familiar_val) ?></span>
                  </span>
                </div>

                <div class="ger-info-linha">
                  <span class="ger-info-label"><i class="fa fa-heart"></i> Pais:</span>
                  <span class="ger-info-valor">
                    <span class="<?= ($pais_val === 'Sim') ? 'ger-badge-sim' : 'ger-badge-nao' ?>"><?= e($pais_val) ?></span>
                  </span>
                </div>

                <div class="ger-info-linha">
                  <span class="ger-info-label"><i class="fa fa-phone"></i> Celular:</span>
                  <span class="ger-info-valor"><?= e($celular_br) ?></span>
                </div>

                <div class="ger-info-linha">
                  <span class="ger-info-label"><i class="fa fa-envelope-o"></i> E-mail:</span>
                  <span class="ger-info-valor"><?= $email_val !== '' ? e($email_val) : '-' ?></span>
                </div>

                <div class="ger-card-acoes">
                  <button type="button" class="btn-icon-acao editar" title="Alterar Registro" aria-label="Alterar Registro"
                          onclick="abrirModalEditar(
                            <?= $id_geral ?>,
                            <?= $aluno_id ?>,
                            <?= e(json_encode($nome_aluno, JSON_UNESCAPED_UNICODE)) ?>,
                            <?= e(json_encode($codigo_aluno, JSON_UNESCAPED_UNICODE)) ?>,
                            <?= e(json_encode($nascimento_iso, JSON_UNESCAPED_UNICODE)) ?>,
                            <?= $entrou_val ?>,
                            <?= e(json_encode($familiar_val, JSON_UNESCAPED_UNICODE)) ?>,
                            <?= e(json_encode($pais_val, JSON_UNESCAPED_UNICODE)) ?>,
                            <?= e(json_encode($celular_br === '-' ? '' : $celular_br, JSON_UNESCAPED_UNICODE)) ?>,
                            <?= e(json_encode($email_val, JSON_UNESCAPED_UNICODE)) ?>
                          );">
                    <i class="fa fa-pencil"></i>
                  </button>

                  <button type="button" class="btn-icon-acao excluir" title="Excluir Registro" aria-label="Excluir Registro"
                          onclick="confirmarExclusao(
                            <?= $id_geral ?>,
                            <?= e(json_encode($nome_aluno, JSON_UNESCAPED_UNICODE)) ?>
                          );">
                    <i class="fa fa-trash-o"></i>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($total_paginas > 1): ?>
    <?php
        $query_params = ['pagina' => 'administracao/geral'];
        if ($filtro_busca !== '')    $query_params['filtro_busca']    = $filtro_busca;
        if ($filtro_familiar !== '') $query_params['filtro_familiar'] = $filtro_familiar;
        if ($filtro_pais !== '')     $query_params['filtro_pais']     = $filtro_pais;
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

<!-- Modal de Cadastro / Alteração de Registro Geral -->
<div id="modalGeral" class="modal-overlay" style="display: none;">
  <div class="modal-box">
    <form method="POST" action="/prisma/paginas/administracao/salvar_geral.php" id="formSalvarGeral">
      <input type="hidden" name="acao" id="acaoModal" value="inserir">
      <input type="hidden" name="id" id="id_geral" value="">
      <input type="hidden" name="alunoId_edicao" id="id_aluno_edicao" value="">

      <div class="modal-header-custom">
        <h4 id="tituloModal"><i class="fa fa-plus-circle"></i> Novo Registro Geral</h4>
        <button type="button" class="modal-close-btn" onclick="fecharModal()" aria-label="Fechar modal">×</button>
      </div>

      <div class="modal-body-custom">
        <!-- Aluno (Select2 na inclusão; rótulo fixo na alteração) -->
        <div class="ger-form-group" id="grupo_aluno_select">
          <label for="modal_aluno_id">Aluno</label>
          <select class="select2-pesquisa" id="modal_aluno_id" name="alunoId">
            <option value="">Selecione ou pesquise o aluno...</option>
            <?php foreach ($alunos_lista as $aluno): ?>
              <option value="<?= (int) $aluno['id'] ?>"><?= e($aluno['codigo'] . ' - ' . $aluno['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="ger-form-group" id="grupo_aluno_texto" style="display: none;">
          <label>Aluno</label>
          <div class="ger-aluno-edicao-box" id="texto_aluno_edicao"></div>
        </div>

        <!-- Linha 1: Nascimento (date) e Entrou (integer) -->
        <div class="ger-form-row">
          <div class="ger-form-group ger-col-half">
            <label for="modal_nascimento">Nascimento</label>
            <div class="ger-input-icon">
              <i class="fa fa-calendar"></i>
              <input type="date" id="modal_nascimento" name="nascimento" required>
            </div>
          </div>

          <div class="ger-form-group ger-col-half">
            <label for="modal_entrou">Entrou</label>
            <div class="ger-input-icon">
              <i class="fa fa-sign-in"></i>
              <input type="text" id="modal_entrou" name="entrou" inputmode="numeric" maxlength="4" placeholder="Ex: 2026" required>
            </div>
          </div>
        </div>

        <!-- Linha 2: Familiar (Radiobutton Sim / Não) e Pais (Radiobutton Sim / Não) -->
        <div class="ger-form-row">
          <div class="ger-form-group ger-col-half">
            <label>Familiar</label>
            <div class="ger-radio-group" role="radiogroup" aria-label="Familiar">
              <label class="ger-radio-option" for="familiar_sim">
                <input type="radio" id="familiar_sim" name="familiar" value="Sim" required>
                <span>Sim</span>
              </label>
              <label class="ger-radio-option" for="familiar_nao">
                <input type="radio" id="familiar_nao" name="familiar" value="Não" required>
                <span>Não</span>
              </label>
            </div>
          </div>

          <div class="ger-form-group ger-col-half">
            <label>Pais</label>
            <div class="ger-radio-group" role="radiogroup" aria-label="Pais">
              <label class="ger-radio-option" for="pais_sim">
                <input type="radio" id="pais_sim" name="pais" value="Sim" required>
                <span>Sim</span>
              </label>
              <label class="ger-radio-option" for="pais_nao">
                <input type="radio" id="pais_nao" name="pais" value="Não" required>
                <span>Não</span>
              </label>
            </div>
          </div>
        </div>

        <!-- Linha 3: Celular (xx) x xxxx-xxxx e E-mail -->
        <div class="ger-form-row">
          <div class="ger-form-group ger-col-half" style="margin-bottom: 0;">
            <label for="modal_celular">Celular</label>
            <div class="ger-input-icon">
              <i class="fa fa-phone"></i>
              <input type="text" id="modal_celular" name="celular" inputmode="numeric" maxlength="16" placeholder="(xx) x xxxx-xxxx" required>
            </div>
            <small class="ger-help-text">Somente números no formato (xx) x xxxx-xxxx.</small>
          </div>

          <div class="ger-form-group ger-col-half" style="margin-bottom: 0;">
            <label for="modal_email">E-mail</label>
            <div class="ger-input-icon">
              <i class="fa fa-envelope-o"></i>
              <input type="email" id="modal_email" name="email" maxlength="200" placeholder="exemplo@email.com" required>
            </div>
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
<script src="<?= asset($url_js_geral . '?v=' . $versao_js_ger) ?>"></script>