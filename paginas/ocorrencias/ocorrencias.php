<?php
/**
 * PRISMA - Página Gerenciamento de Ocorrências (tabela registros)
 * Local: /prisma/paginas/ocorrencias/ocorrencias.php (incluída pelo template.php)
 * Colunas da tabela registros: id, tipo, acao, periodo, aluno, digitador, dtaoco, relato, situacao
 */

ob_start();

if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: /prisma/blank.php?pagina=ocorrencias/ocorrencias");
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

function primeiroEUltimoNomeCabecalhoOco($nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim((string) $nome)), 'strlen'));
    if (empty($partes)) {
        return '';
    }
    return (count($partes) === 1) ? $partes[0] : $partes[0] . ' ' . end($partes);
}

function iniciaisAlunoOco(string $nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim($nome)), 'strlen'));
    if (empty($partes)) {
        return '?';
    }
    $primeira = mb_substr($partes[0], 0, 1, 'UTF-8');
    $ultima   = count($partes) > 1 ? mb_substr(end($partes), 0, 1, 'UTF-8') : '';
    return mb_strtoupper($primeira . $ultima, 'UTF-8');
}

function formatarDataHoraBrOco(?string $dataIso): string
{
    $dataIso = trim((string) $dataIso);
    if ($dataIso === '' || $dataIso === '0000-00-00' || $dataIso === '0000-00-00 00:00:00') {
        return '-';
    }
    $ts = strtotime($dataIso);
    if ($ts === false) {
        return $dataIso;
    }
    return date('d/m/Y H:i', $ts);
}

/** Descobre o sexo do aluno: 'M', 'F' ou null quando não é possível determinar */
function sexoAlunoOco(string $sexo, string $nome): ?string
{
    $s = mb_strtolower(trim($sexo), 'UTF-8');
    if (in_array($s, ['m', 'masc', 'masculino'], true)) {
        return 'M';
    }
    if (in_array($s, ['f', 'fem', 'feminino'], true)) {
        return 'F';
    }

    $partes = preg_split('/\s+/u', mb_strtolower(trim($nome), 'UTF-8'));
    $primeiro = $partes[0] ?? '';
    if ($primeiro === '') {
        return null;
    }
    if (in_array($primeiro, ['lucas', 'nicolas', 'elias', 'esdras', 'messias', 'barnabe', 'joshua', 'matthias'], true)) {
        return 'M';
    }
    if (in_array($primeiro, ['beatriz', 'raquel', 'carmen', 'karen', 'ester', 'thais', 'iris'], true)) {
        return 'F';
    }

    $ultima = mb_substr($primeiro, -1, 1, 'UTF-8');
    if ($ultima === 'a') {
        return 'F';
    }
    if ($ultima === 'o') {
        return 'M';
    }
    return null;
}

/**
 * Resolve a URL da foto do aluno em /prisma/uploads/alunos/{codigo}.jpg,
 * com fallback para imgSemFeminino.jpg / imgSemMasculino.jpg.
 */
function resolverFotoAlunoOco(string $codigo, string $sexo, string $nome, string $raizSite): string
{
    $codigoLimpo = trim($codigo);
    if ($codigoLimpo !== '' && $raizSite !== '' && !preg_match('/[\/\\\\]|\.\./', $codigoLimpo)) {
        $candidatos = [
            '/prisma/uploads/alunos/' . $codigoLimpo . '.jpg',
            '/prisma/uploads/alunos/' . strtolower($codigoLimpo) . '.jpg',
            '/prisma/uploads/alunos/' . strtoupper($codigoLimpo) . '.jpg',
        ];
        foreach ($candidatos as $rel) {
            if (is_file($raizSite . $rel)) {
                return $rel . '?v=' . filemtime($raizSite . $rel);
            }
        }
    }

    if ($raizSite !== '') {
        $sexoFoto  = sexoAlunoOco($sexo, $nome);
        $padraoRel = $sexoFoto === 'F' ? '/prisma/uploads/alunos/imgSemFeminino.jpg'
                   : ($sexoFoto === 'M' ? '/prisma/uploads/alunos/imgSemMasculino.jpg' : '');
        if ($padraoRel !== '' && is_file($raizSite . $padraoRel)) {
            return $padraoRel . '?v=' . filemtime($raizSite . $padraoRel);
        }
    }

    return '';
}

// Exclusão via AJAX (atualiza situacao para EXCLUÍDA + grava em log_registros)
if (isset($_GET['acao']) && $_GET['acao'] === 'excluir' && isset($_GET['id'])) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }

    $id_excluir = (int) $_GET['id'];
    $id_usuario_logado = (int) ($_SESSION['usuario_id'] ?? $_SESSION['id_usuario'] ?? $_SESSION['id'] ?? 1);
    $flags_json = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    if ($id_excluir <= 0) {
        echo json_encode(['sucesso' => false, 'mensagem' => 'ID inválido para exclusão.'], $flags_json);
        exit();
    }

    if (isset($pdo)) {
        try {
            $pdo->beginTransaction();

            $stmtCheck = $pdo->prepare("SELECT id FROM registros WHERE id = :id LIMIT 1");
            $stmtCheck->execute([':id' => $id_excluir]);
            if (!$stmtCheck->fetchColumn()) {
                $pdo->rollBack();
                echo json_encode(['sucesso' => false, 'mensagem' => 'Ocorrência não encontrada.'], $flags_json);
                exit();
            }

            $stmtDel = $pdo->prepare("UPDATE registros SET situacao = 'EXCLUÍDA' WHERE id = :id");
            $stmtDel->execute([':id' => $id_excluir]);

            $stmtLog = $pdo->prepare(
                "INSERT INTO log_registros (dta, ocorrencia, acao, usuario)
                 VALUES (:dta, :ocorrencia, 'EXCLUIDA', :usuario)"
            );
            $stmtLog->execute([
                ':dta'        => date('Y-m-d H:i:s'),
                ':ocorrencia' => $id_excluir,
                ':usuario'    => $id_usuario_logado,
            ]);

            $pdo->commit();
            echo json_encode(['sucesso' => true, 'mensagem' => 'Ocorrência excluída com sucesso!'], $flags_json);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            echo json_encode(['sucesso' => false, 'mensagem' => 'Erro ao excluir: ' . $e->getMessage()], $flags_json);
        }
    } else {
        echo json_encode(['sucesso' => false, 'mensagem' => 'Erro de conexão com o banco de dados.'], $flags_json);
    }
    exit();
}

$filtro_busca   = trim((string) ($_GET['filtro_busca'] ?? ''));
$filtro_tipo    = trim((string) ($_GET['filtro_tipo'] ?? ''));
$filtro_periodo = trim((string) ($_GET['filtro_periodo'] ?? ''));

$tipos                   = [];
$acoes                   = [];
$periodos                = [];
$alunos_lista            = [];
$ocorrencias_lista       = [];
$cards_estatisticas      = [];
$total_registros         = 0;
$total_geral_ocorrencias = 0;
$total_ultimas_24h       = 0;
$total_alteradas         = 0;
$total_paginas           = 1;
$pagina_atual            = 1;
$filtro_ativo          = ($filtro_busca !== '' || $filtro_tipo !== '' || $filtro_periodo !== '');
$por_pagina              = $filtro_ativo ? 50 : 2;
$aviso_pesquisa          = null;

if (isset($pdo)) {
    try {
        $tipos = $pdo->query("SELECT id, DESCRICAO FROM tipos ORDER BY DESCRICAO ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}

    try {
        $acoes = $pdo->query("SELECT id, DESCRICAO FROM acoes ORDER BY DESCRICAO ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}

    try {
        $periodos = $pdo->query("SELECT id, DESCRICAO FROM periodos ORDER BY DESCRICAO ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}

    try {
        $alunos_lista = $pdo->query("SELECT id, codigo, nome, sexo FROM alunos ORDER BY nome ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}

    try {
        $total_geral_ocorrencias = (int) $pdo->query(
            "SELECT COUNT(*) FROM registros WHERE (situacao IS NULL OR situacao != 'EXCLUÍDA')"
        )->fetchColumn();
    } catch (Throwable $e) {}

    try {
        $stmt24 = $pdo->prepare(
            "SELECT COUNT(*) FROM registros
             WHERE (situacao IS NULL OR situacao != 'EXCLUÍDA')
               AND dtaoco >= :limite24h"
        );
        $stmt24->execute([':limite24h' => date('Y-m-d H:i:s', strtotime('-24 hours'))]);
        $total_ultimas_24h = (int) $stmt24->fetchColumn();
    } catch (Throwable $e) {}

    try {
        $total_alteradas = (int) $pdo->query(
            "SELECT COUNT(*) FROM registros
             WHERE (situacao IS NULL OR situacao != 'EXCLUÍDA')
               AND UPPER(TRIM(situacao)) = 'ALTERADO'"
        )->fetchColumn();
    } catch (Throwable $e) {}

    $where_clauses = ["(r.situacao IS NULL OR r.situacao != 'EXCLUÍDA')"];
    $params        = [];

    $sql_base = "FROM registros r
                 INNER JOIN alunos a ON r.aluno = a.id
                 INNER JOIN tipos t ON r.tipo = t.id
                 LEFT JOIN acoes ac ON r.acao = ac.id
                 LEFT JOIN periodos pe ON r.periodo = pe.id
                 LEFT JOIN usuarios u ON r.digitador = u.id";

    if ($filtro_busca !== '') {
        $where_clauses[] = "(r.relato LIKE :busca_relato OR a.nome LIKE :busca_nome OR a.codigo LIKE :busca_codigo OR t.DESCRICAO LIKE :busca_tipo OR u.nome LIKE :busca_digitador)";
        $termoLike = '%' . $filtro_busca . '%';
        $params[':busca_relato']    = $termoLike;
        $params[':busca_nome']      = $termoLike;
        $params[':busca_codigo']    = $termoLike;
        $params[':busca_tipo']      = $termoLike;
        $params[':busca_digitador'] = $termoLike;
    }

    if ($filtro_tipo !== '' && ctype_digit($filtro_tipo) && (int) $filtro_tipo > 0) {
        $where_clauses[] = "r.tipo = :filtro_tipo";
        $params[':filtro_tipo'] = (int) $filtro_tipo;
    }

    if ($filtro_periodo !== '' && ctype_digit($filtro_periodo) && (int) $filtro_periodo > 0) {
        $where_clauses[] = "r.periodo = :filtro_periodo";
        $params[':filtro_periodo'] = (int) $filtro_periodo;
    }

    $sql_where = " WHERE " . implode(" AND ", $where_clauses);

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
            $stmt_com_oco = $pdo->query(
                "SELECT DISTINCT aluno FROM registros
                 WHERE aluno IN ($ids_encontrados)
                   AND (situacao IS NULL OR situacao != 'EXCLUÍDA')"
            );
            $ids_com_oco = array_map('intval', $stmt_com_oco->fetchAll(PDO::FETCH_COLUMN));

            $nomes_sem_oco = [];
            foreach ($alunos_encontrados as $al) {
                if (!in_array((int) $al['id'], $ids_com_oco, true)) {
                    $nomes_sem_oco[] = ['codigo' => $al['codigo'], 'nome' => $al['nome']];
                }
            }

            if (!empty($nomes_sem_oco)) {
                $aviso_pesquisa = [
                    'tipo'   => 'sem_registro',
                    'alunos' => array_slice($nomes_sem_oco, 0, 5),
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

    $sql_lista = "SELECT r.id, r.tipo, r.acao, r.periodo, r.aluno, r.digitador, r.dtaoco, r.relato, r.situacao,
                         a.codigo, a.nome AS aluno_nome, a.situacao AS aluno_situacao, a.sexo AS aluno_sexo,
                         t.DESCRICAO AS tipo_descricao,
                         ac.DESCRICAO AS acao_descricao,
                         pe.DESCRICAO AS periodo_descricao,
                         u.nome AS digitador_nome
                  " . $sql_base . "
                  " . $sql_where . "
                  ORDER BY r.dtaoco DESC, r.id DESC
                  LIMIT :limit OFFSET :offset";

    $stmt_lista = $pdo->prepare($sql_lista);
    foreach ($params as $key => $val) {
        $stmt_lista->bindValue($key, $val);
    }
    $stmt_lista->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
    $stmt_lista->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt_lista->execute();
    $ocorrencias_lista = $stmt_lista->fetchAll(PDO::FETCH_ASSOC);

    try {
        $sql_cards = "SELECT
                          COALESCE(u.id, 0) AS digitador_id,
                          COALESCE(u.nome, 'Usuário Desconhecido') AS digitador_nome,
                          t.id AS tipo_id,
                          t.DESCRICAO AS tipo_descricao,
                          COUNT(r.id) AS total_tipo
                      FROM registros r
                      INNER JOIN alunos a ON r.aluno = a.id
                      INNER JOIN tipos t ON r.tipo = t.id
                      LEFT JOIN usuarios u ON r.digitador = u.id
                      WHERE (r.situacao IS NULL OR r.situacao != 'EXCLUÍDA')
                      GROUP BY u.id, u.nome, t.id, t.DESCRICAO
                      ORDER BY digitador_nome ASC, tipo_descricao ASC";
        $resultados_brutos = $pdo->query($sql_cards)->fetchAll(PDO::FETCH_ASSOC);

        foreach ($resultados_brutos as $row) {
            $dig_id = (int) $row['digitador_id'];
            if (!isset($cards_estatisticas[$dig_id])) {
                $cards_estatisticas[$dig_id] = [
                    'digitador_nome'        => $row['digitador_nome'],
                    'tipos'                 => [],
                    'total_geral_digitador' => 0,
                ];
            }
            $cards_estatisticas[$dig_id]['tipos'][] = [
                'tipo_descricao' => $row['tipo_descricao'],
                'total'          => (int) $row['total_tipo'],
            ];
            $cards_estatisticas[$dig_id]['total_geral_digitador'] += (int) $row['total_tipo'];
        }
    } catch (Throwable $e) {}
}

$url_css_oco     = '/prisma/estilos/ocorrencias.css';
$url_css_oco_pag = '/prisma/estilos/ocorrencias_oco.css';
$url_js_oco      = '/prisma/scripts/ocorrencias.js';
$url_js_oco_pag  = '/prisma/scripts/ocorrencias_oco.js';
$raiz_site       = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$versao_css_o    = @filemtime($raiz_site . $url_css_oco) ?: 1;
$versao_css_op   = @filemtime($raiz_site . $url_css_oco_pag) ?: 1;
$versao_js_o     = @filemtime($raiz_site . $url_js_oco) ?: 1;
$versao_js_op    = @filemtime($raiz_site . $url_js_oco_pag) ?: 1;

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

<!-- Estilos da página Ocorrências (padrão PRISMA) -->
<link rel="stylesheet" href="<?= asset($url_css_oco . '?v=' . $versao_css_o) ?>">
<link rel="stylesheet" href="<?= asset($url_css_oco_pag . '?v=' . $versao_css_op) ?>">

<!-- Cabeçalho da Página -->
<section class="greeting oco-greeting">
  <div>
    <h2>Gerenciamento de Ocorrências</h2>
    <p>Registro, acompanhamento, alteração e estatísticas de ocorrências disciplinares e pedagógicas dos alunos.</p>
  </div>
  <nav class="oco-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Ocorrências</span>
    <span>/</span>
    <strong>Registros</strong>
  </nav>
</section>

<?php
$base_oco    = max(1, (int) $total_geral_ocorrencias);
$pct_filtro  = $total_geral_ocorrencias > 0 ? (int) min(100, round(($total_registros / $total_geral_ocorrencias) * 100)) : 0;
$pct_24h     = $total_geral_ocorrencias > 0 ? (int) min(100, round(($total_ultimas_24h / $total_geral_ocorrencias) * 100)) : 0;
$pct_alt     = $total_geral_ocorrencias > 0 ? (int) min(100, round(($total_alteradas / $total_geral_ocorrencias) * 100)) : 0;

$cards_totais_oco = [
    [
        'numero'  => number_format($total_geral_ocorrencias, 0, ',', '.'),
        'percent' => 100,
        'detalhe' => number_format($total_registros, 0, ',', '.') . ' na consulta atual (' . $pct_filtro . '%)',
        'nome'    => 'Ocorrências Ativas',
        'id'      => 'contadorOcorrencias',
    ],
    [
        'numero'  => number_format($total_ultimas_24h, 0, ',', '.'),
        'percent' => $pct_24h,
        'detalhe' => $pct_24h . '% do total ativo nas últimas 24h',
        'nome'    => 'Últimas 24 Horas',
        'id'      => '',
    ],
    [
        'numero'  => number_format($total_alteradas, 0, ',', '.'),
        'percent' => $pct_alt,
        'detalhe' => $pct_alt . '% com situação ALTERADO',
        'nome'    => 'Registros Alterados',
        'id'      => '',
    ],
];
?>
<!-- Cards de Totalização -->
<section class="totais-area-wrapper">
  <div class="totais-area-titulo">
    <i class="fa fa-bar-chart"></i> Resumo das Ocorrências
  </div>

  <div class="totais-linha">
    <?php foreach ($cards_totais_oco as $card): ?>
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
<section class="card oco-filter-card">
  <form method="GET" action="blank.php" class="oco-filter-form">
    <input type="hidden" name="pagina" value="ocorrencias/ocorrencias">

    <div class="oco-filter-field">
      <label for="filtro_busca">Pesquisar por Aluno, Código, Tipo, Digitador ou Relato</label>
      <div class="oco-input-icon">
        <i class="fa fa-search"></i>
        <input type="text" id="filtro_busca" name="filtro_busca" value="<?= e($filtro_busca) ?>" placeholder="Digite o nome, código, tipo, usuário ou trecho do relato...">
      </div>
    </div>

    <div class="oco-filter-field oco-filter-opt">
      <label for="filtro_tipo">Tipo</label>
      <div class="oco-input-icon">
        <i class="fa fa-tag"></i>
        <select id="filtro_tipo" name="filtro_tipo">
          <option value="">Todos os tipos</option>
          <?php foreach ($tipos as $t): ?>
            <option value="<?= (int) $t['id'] ?>" <?= ($filtro_tipo === (string) $t['id']) ? 'selected' : '' ?>>
              <?= e($t['DESCRICAO']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="oco-filter-field oco-filter-opt">
      <label for="filtro_periodo">Período</label>
      <div class="oco-input-icon">
        <i class="fa fa-clock-o"></i>
        <select id="filtro_periodo" name="filtro_periodo">
          <option value="">Todos os períodos</option>
          <?php foreach ($periodos as $p): ?>
            <option value="<?= (int) $p['id'] ?>" <?= ($filtro_periodo === (string) $p['id']) ? 'selected' : '' ?>>
              <?= e($p['DESCRICAO']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="oco-filter-actions">
      <button type="submit" class="btn-prisma btn-prisma-primary">
        <i class="fa fa-filter"></i> Filtrar
      </button>
      <?php if ($filtro_busca !== '' || $filtro_tipo !== '' || $filtro_periodo !== ''): ?>
        <a href="blank.php?pagina=ocorrencias/ocorrencias" class="btn-prisma btn-prisma-ghost" title="Limpar Filtros">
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
      <div class="card-title">Ocorrências registradas</div>
      <div class="card-note">
        Exibindo <?= count($ocorrencias_lista) ?> de <?= number_format($total_registros, 0, ',', '.') ?> ocorrência(s) encontrada(s)
      </div>
    </div>

    <div class="oco-card-head-actions">
      <button type="button" class="btn-prisma btn-prisma-ghost" onclick="abrirModalEstatisticas()">
        <i class="fa fa-bar-chart"></i> Estatísticas
      </button>
      <button type="button" class="btn-prisma btn-prisma-primary" onclick="abrirModalNovo()">
        <i class="fa fa-plus"></i> Novo Registro
      </button>
    </div>
  </div>

  <?php if (empty($ocorrencias_lista)): ?>
    <div class="oco-empty-state">
      <i class="fa fa-file-text-o"></i>
      <p>Nenhuma ocorrência encontrada.</p>
      <span>Clique em <strong>Novo Registro</strong> para cadastrar uma ocorrência para um ou mais alunos.</span>
    </div>
  <?php else: ?>
    <div class="row-alunos">
      <?php foreach ($ocorrencias_lista as $reg): ?>
        <?php
            $id_reg           = (int) $reg['id'];
            $aluno_id         = (int) $reg['aluno'];
            $codigo_aluno     = trim((string) ($reg['codigo'] ?? ''));
            $nome_aluno       = (string) ($reg['aluno_nome'] ?? '');
            $situacao_aluno   = strtoupper(trim((string) ($reg['aluno_situacao'] ?? 'ATIVO')));
            $is_ativo         = ($situacao_aluno === 'ATIVO' || $situacao_aluno === '1');
            $tipo_id          = (int) ($reg['tipo'] ?? 0);
            $acao_id          = (int) ($reg['acao'] ?? 0);
            $periodo_id       = (int) ($reg['periodo'] ?? 0);
            $tipo_desc        = (string) ($reg['tipo_descricao'] ?? '-');
            $acao_desc        = (string) ($reg['acao_descricao'] ?? '-');
            $periodo_desc     = (string) ($reg['periodo_descricao'] ?? '-');
            $digitador_nome   = (string) ($reg['digitador_nome'] ?? 'Sistema');
            $dtaoco_raw       = (string) ($reg['dtaoco'] ?? '');
            $dtaoco_br        = formatarDataHoraBrOco($dtaoco_raw);
            $relato_texto     = (string) ($reg['relato'] ?? '');
            $situacao_reg     = strtoupper(trim((string) ($reg['situacao'] ?? 'ORIGINAL')));
            $url_foto_aluno   = resolverFotoAlunoOco($codigo_aluno, (string) ($reg['aluno_sexo'] ?? ''), $nome_aluno, $raiz_site);
        ?>
        <article class="aluno-card <?= (!$is_ativo) ? 'inativo' : '' ?>">
          <div class="aluno-card-header" title="<?= e($nome_aluno) ?>">
            <span class="aluno-card-nome"><?= e(primeiroEUltimoNomeCabecalhoOco($nome_aluno)) ?></span>
            <?php if ($codigo_aluno !== ''): ?>
              <span class="aluno-card-codigo">#<?= e($codigo_aluno) ?></span>
            <?php endif; ?>
          </div>

          <div class="aluno-card-body">
            <div class="oco-aluno-foto-wrap">
              <div class="oco-aluno-foto">
                <?php if ($url_foto_aluno !== ''): ?>
                  <img src="<?= e($url_foto_aluno) ?>" alt="Foto de <?= e($nome_aluno) ?>" loading="lazy">
                <?php else: ?>
                  <span class="oco-aluno-iniciais" aria-hidden="true"><?= e(iniciaisAlunoOco($nome_aluno)) ?></span>
                <?php endif; ?>
              </div>
              <span class="oco-id-pill">ID #<?= $id_reg ?></span>
            </div>

            <div class="oco-dados-bloco">
              <div class="oco-dados-titulo">
                <span><i class="fa fa-tag"></i> <?= e($tipo_desc) ?></span>
                <span class="<?= ($situacao_reg === 'ALTERADO') ? 'oco-badge-alterado' : 'oco-badge-original' ?>">
                  <?= e($situacao_reg !== '' ? $situacao_reg : 'ORIGINAL') ?>
                </span>
              </div>

              <div class="oco-info-box">
                <div class="oco-info-linha">
                  <span class="oco-info-label"><i class="fa fa-gavel"></i> Ação:</span>
                  <span class="oco-info-valor"><?= e($acao_desc !== '' ? $acao_desc : '-') ?></span>
                </div>

                <div class="oco-info-linha">
                  <span class="oco-info-label"><i class="fa fa-clock-o"></i> Período:</span>
                  <span class="oco-info-valor"><?= e($periodo_desc !== '' ? $periodo_desc : '-') ?></span>
                </div>

                <div class="oco-info-linha">
                  <span class="oco-info-label"><i class="fa fa-calendar"></i> Data/Hora:</span>
                  <span class="oco-info-valor"><?= e($dtaoco_br) ?></span>
                </div>

                <div class="oco-info-linha">
                  <span class="oco-info-label"><i class="fa fa-user-o"></i> Digitador:</span>
                  <span class="oco-info-valor"><?= e($digitador_nome) ?></span>
                </div>

                <div class="oco-card-acoes">
                  <button type="button" class="btn-icon-acao editar" title="Alterar Ocorrência" aria-label="Alterar Ocorrência"
                          onclick="abrirModalEditar(
                            <?= $id_reg ?>,
                            <?= $aluno_id ?>,
                            <?= e(json_encode($nome_aluno, JSON_UNESCAPED_UNICODE)) ?>,
                            <?= e(json_encode($codigo_aluno, JSON_UNESCAPED_UNICODE)) ?>,
                            <?= $tipo_id ?>,
                            <?= $acao_id ?>,
                            <?= $periodo_id ?>,
                            <?= e(json_encode($dtaoco_raw, JSON_UNESCAPED_UNICODE)) ?>,
                            <?= e(json_encode($relato_texto, JSON_UNESCAPED_UNICODE)) ?>
                          );">
                    <i class="fa fa-pencil"></i>
                  </button>

                  <button type="button" class="btn-icon-acao excluir" title="Excluir Ocorrência" aria-label="Excluir Ocorrência"
                          onclick="confirmarExclusao(
                            <?= $id_reg ?>,
                            <?= e(json_encode($nome_aluno, JSON_UNESCAPED_UNICODE)) ?>,
                            <?= e(json_encode($tipo_desc, JSON_UNESCAPED_UNICODE)) ?>,
                            <?= e(json_encode($dtaoco_br, JSON_UNESCAPED_UNICODE)) ?>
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

</section>

<!-- Modal de Cadastro / Alteração de Ocorrência -->
<div id="modalOcorrencia" class="modal-overlay" style="display: none;">
  <div class="modal-box modal-box-wide">
    <form method="POST" action="/prisma/paginas/ocorrencias/salvar_ocorrencia.php" id="formSalvarOcorrencia">
      <input type="hidden" name="acao" id="acaoModal" value="inserir">
      <input type="hidden" name="id" id="id_ocorrencia" value="">
      <input type="hidden" name="alunoId_edicao" id="id_aluno_edicao" value="">

      <div class="modal-header-custom">
        <h4 id="tituloModal"><i class="fa fa-plus-circle"></i> Novo Registro de Ocorrência</h4>
        <button type="button" class="modal-close-btn" onclick="fecharModal()" aria-label="Fechar modal">×</button>
      </div>

      <div class="modal-body-custom">
        <!-- Seleção de Aluno(s) na inclusão -->
        <div class="oco-form-group" id="grupo_aluno_cadastro">
          <label>Aluno(s) (Individual ou Múltiplos)</label>
          <div class="oco-alunos-grid">
            <div>
              <div class="oco-input-icon oco-busca-aluno-wrap">
                <i class="fa fa-search"></i>
                <input
                  type="text"
                  id="pesquisaAlunoInput"
                  placeholder="Filtrar aluno por nome ou código..."
                  oninput="filtrarAlunosDropdown()"
                >
              </div>
              <div class="oco-aluno-selecao-box" id="listaAlunosContainer" style="display: none;">
                <?php foreach ($alunos_lista as $al): ?>
                  <?php
                      $cod_al     = trim((string) ($al['codigo'] ?? ''));
                      $nome_al    = (string) ($al['nome'] ?? '');
                      $sexo_al    = (string) ($al['sexo'] ?? '');
                      $busca_str  = mb_strtolower($nome_al . ' ' . $cod_al, 'UTF-8');
                      $rotulo_al  = ($cod_al !== '' ? $cod_al . ' - ' : '') . $nome_al;
                      $foto_al    = resolverFotoAlunoOco($cod_al, $sexo_al, $nome_al, $raiz_site);
                      $iniciais_al = iniciaisAlunoOco($nome_al);
                  ?>
                  <div class="oco-aluno-item" data-id="<?= (int) $al['id'] ?>" data-busca="<?= e($busca_str) ?>">
                    <label class="oco-aluno-checkbox-label">
                      <input
                        type="checkbox"
                        name="alunos[]"
                        value="<?= (int) $al['id'] ?>"
                        data-label="<?= e($rotulo_al) ?>"
                        onchange="atualizarAlunosSelecionados()"
                      >
                      <span class="oco-aluno-thumb" aria-hidden="true">
                        <?php if ($foto_al !== ''): ?>
                          <img src="<?= e($foto_al) ?>" alt="" loading="lazy"
                               onerror="this.style.display='none';this.nextElementSibling.style.display='inline';">
                          <span style="display:none;"><?= e($iniciais_al) ?></span>
                        <?php else: ?>
                          <span><?= e($iniciais_al) ?></span>
                        <?php endif; ?>
                      </span>
                      <span><?= e($rotulo_al) ?></span>
                    </label>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>

            <div>
              <label class="oco-sublabel">Alunos Selecionados para Gravação:</label>
              <div class="oco-aluno-selecionados-box" id="containerAlunosSelecionados">
                <span class="oco-nenhum-aluno" id="nenhumAlunoTexto">Nenhum aluno selecionado.</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Rótulo fixo do aluno na alteração -->
        <div class="oco-form-group" id="grupo_aluno_texto" style="display: none;">
          <label>Aluno</label>
          <div class="oco-aluno-edicao-box" id="texto_aluno_edicao"></div>
        </div>

        <!-- Linha 1: Tipo, Ação e Período -->
        <div class="oco-form-row">
          <div class="oco-form-group oco-col-third">
            <label for="modal_tipo">Tipo de Ocorrência</label>
            <div class="oco-input-icon">
              <i class="fa fa-tag"></i>
              <select id="modal_tipo" name="tipo" required>
                <option value="">Selecione o Tipo...</option>
                <?php foreach ($tipos as $t): ?>
                  <option value="<?= (int) $t['id'] ?>"><?= e($t['DESCRICAO']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="oco-form-group oco-col-third">
            <label for="modal_acao">Ação</label>
            <div class="oco-input-icon">
              <i class="fa fa-gavel"></i>
              <select id="modal_acao" name="acao_id" required>
                <option value="">Selecione a Ação...</option>
                <?php foreach ($acoes as $ac): ?>
                  <option value="<?= (int) $ac['id'] ?>"><?= e($ac['DESCRICAO']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="oco-form-group oco-col-third">
            <label for="modal_periodo">Período</label>
            <div class="oco-input-icon">
              <i class="fa fa-clock-o"></i>
              <select id="modal_periodo" name="periodo" required>
                <option value="">Selecione o Período...</option>
                <?php foreach ($periodos as $p): ?>
                  <option value="<?= (int) $p['id'] ?>"><?= e($p['DESCRICAO']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </div>

        <!-- Linha 2: Data e Hora da Ocorrência -->
        <div class="oco-form-row">
          <div class="oco-form-group oco-col-full">
            <label for="modal_dtaoco">Data e Hora da Ocorrência</label>
            <div class="oco-input-icon">
              <i class="fa fa-calendar"></i>
              <input type="datetime-local" id="modal_dtaoco" name="dtaoco" value="<?= date('Y-m-d\TH:i') ?>" required>
            </div>
          </div>
        </div>

        <!-- Linha 3: Relato -->
        <div class="oco-form-group" style="margin-bottom: 0;">
          <label for="modal_relato">Relato</label>
          <textarea id="modal_relato" name="relato" rows="4" required placeholder="Descreva os detalhes da ocorrência..."></textarea>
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

<!-- Modal Popup de Estatísticas por Usuário -->
<div id="modalEstatisticas" class="modal-overlay" style="display: none;">
  <div class="modal-box modal-box-estatisticas">
    <div class="modal-header-custom">
      <h4><i class="fa fa-bar-chart"></i> Estatísticas de Ocorrências por Usuário</h4>
      <button type="button" class="modal-close-btn" onclick="fecharModalEstatisticas()" aria-label="Fechar modal">×</button>
    </div>

    <div class="modal-body-custom">
      <div class="oco-stats-resumo">
        <span>Total Geral de Ocorrências Ativas:</span>
        <span class="oco-stats-badge"><?= number_format($total_geral_ocorrencias, 0, ',', '.') ?></span>
      </div>

      <?php if (empty($cards_estatisticas)): ?>
        <div class="oco-empty-state" style="padding: 28px 16px;">
          <i class="fa fa-info-circle"></i>
          <p>Nenhuma estatística disponível.</p>
        </div>
      <?php else: ?>
        <div class="oco-stats-grid">
          <?php foreach ($cards_estatisticas as $card): ?>
            <div class="oco-stats-card">
              <div class="oco-stats-card-head">
                <i class="fa fa-user"></i>
                <span title="<?= e($card['digitador_nome']) ?>"><?= e($card['digitador_nome']) ?></span>
              </div>
              <div class="oco-stats-card-body">
                <table class="oco-stats-table">
                  <thead>
                    <tr>
                      <th>Tipo</th>
                      <th>Total</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($card['tipos'] as $t): ?>
                      <tr>
                        <td><?= e($t['tipo_descricao']) ?></td>
                        <td><?= (int) $t['total'] ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <div class="oco-stats-card-foot">
                <span>Total do Usuário:</span>
                <strong><?= (int) $card['total_geral_digitador'] ?></strong>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="modal-footer-custom">
      <button type="button" class="btn-prisma btn-prisma-ghost" onclick="fecharModalEstatisticas()">Fechar</button>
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
window.avisoPesquisaOco = <?= json_encode($aviso_pesquisa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<!-- Script de gerenciamento da página -->
<script src="<?= asset($url_js_oco . '?v=' . $versao_js_o) ?>"></script>
<script src="<?= asset($url_js_oco_pag . '?v=' . $versao_js_op) ?>"></script>
