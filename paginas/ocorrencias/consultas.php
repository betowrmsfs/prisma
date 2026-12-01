<?php
/**
 * PRISMA - Consulta / Listagem de Ocorrências (tabela registros)
 * Local: /prisma/paginas/ocorrencias/consultas.php (incluída pelo template.php)
 * Acesso: blank.php?pagina=ocorrencias/consultas
 *
 * Filtros: Período, Data inicial, Data final, Código (exato) ou Nome (parte), Ação e Tipo.
 */

if (!defined('DENTRO_DO_SISTEMA')) {
    header('Location: /prisma/blank.php?pagina=ocorrencias/consultas');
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

function dataHoraBrPq(?string $valor): string
{
    $valor = trim((string) $valor);
    if ($valor === '' || strpos($valor, '0000-00-00') === 0) {
        return '-';
    }
    $ts = strtotime($valor);
    return $ts === false ? $valor : date('d/m/Y H:i', $ts);
}

/**
 * Foto do aluno: /prisma/uploads/alunos/<codigo>.jpg
 * Se não existir: imgSemFeminino.jpg (sexo F) ou imgSemMasculino.jpg (demais casos).
 * Retorna [url_da_foto, url_do_padrao].
 */
function fotoAlunoPq($codigo, $sexo): array
{
    $dirFs  = __DIR__ . '/../../uploads/alunos/';
    $dirUrl = '/prisma/uploads/alunos/';

    $sx     = strtoupper(trim((string) $sexo));
    $padrao = ($sx === 'F' || $sx === 'FEMININO') ? 'imgSemFeminino.jpg' : 'imgSemMasculino.jpg';

    $cod = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $codigo);
    $arq = ($cod !== '' && is_file($dirFs . $cod . '.jpg')) ? $cod . '.jpg' : $padrao;

    return [$dirUrl . $arq, $dirUrl . $padrao];
}

function dataValidaPq(string $valor): ?string
{
    $valor = trim($valor);
    $dt = DateTime::createFromFormat('Y-m-d', $valor);
    return ($dt && $dt->format('Y-m-d') === $valor) ? $valor : null;
}

function montarItemRelatorioPq(array $r): array
{
    $sit = strtoupper(trim((string) ($r['situacao'] ?? 'ORIGINAL')));
    [$fotoUrl, $fotoPadrao] = fotoAlunoPq($r['aluno_codigo'] ?? '', $r['aluno_sexo'] ?? '');
    $codigoAl = trim((string) ($r['aluno_codigo'] ?? ''));

    return [
        'id'        => (int) $r['id'],
        'aluno'     => (string) $r['aluno_nome'],
        'codigo'    => $codigoAl,
        'tipo'      => (string) $r['tipo_descricao'],
        'acao'      => (string) ($r['acao_descricao'] ?? '-'),
        'periodo'   => (string) ($r['periodo_descricao'] ?? '-'),
        'data'      => dataHoraBrPq($r['dtaoco']),
        'digitador' => (string) ($r['digitador_nome'] ?? 'Sistema'),
        'situacao'  => $sit !== '' ? $sit : 'ORIGINAL',
        'relato'    => (string) $r['relato'],
        'foto'      => $fotoUrl,
        'fotoPad'   => $fotoPadrao,
    ];
}

/* ---------- Entrada ---------- */
$f_periodo     = trim((string) ($_GET['f_periodo'] ?? ''));
$f_acao        = trim((string) ($_GET['f_acao'] ?? ''));
$f_tipo        = trim((string) ($_GET['f_tipo'] ?? ''));
$f_aluno       = trim((string) ($_GET['f_aluno'] ?? ''));
$f_ini_raw     = trim((string) ($_GET['f_data_ini'] ?? ''));
$f_fim_raw     = trim((string) ($_GET['f_data_fim'] ?? ''));
$pesquisou     = isset($_GET['pesquisar']);
$imprimirTodos = isset($_GET['imprimir_todos']) && (string) $_GET['imprimir_todos'] === '1';

$f_ini = dataValidaPq($f_ini_raw);
$f_fim = dataValidaPq($f_fim_raw);

$avisos        = [];
$por_pagina    = 5;
$pagina_atual  = 1;
$total_paginas = 1;
$dadosRel      = [];
$tipos         = [];
$acoes         = [];
$periodos      = [];
$resultado     = [];
$total         = 0;
$erro          = '';

if ($f_ini_raw !== '' && $f_ini === null) {
    $avisos[] = 'A data de início informada é inválida e foi ignorada.';
}
if ($f_fim_raw !== '' && $f_fim === null) {
    $avisos[] = 'A data de término informada é inválida e foi ignorada.';
}
if ($f_ini !== null && $f_fim !== null && $f_ini > $f_fim) {
    [$f_ini, $f_fim] = [$f_fim, $f_ini];
    $avisos[] = 'A data de início era maior que a de término; as datas foram invertidas.';
}

if (isset($pdo)) {
    if (!$imprimirTodos) {
        try { $periodos = $pdo->query("SELECT id, DESCRICAO FROM periodos ORDER BY DESCRICAO ASC")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
        try { $acoes    = $pdo->query("SELECT id, DESCRICAO FROM acoes ORDER BY DESCRICAO ASC")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
        try { $tipos    = $pdo->query("SELECT id, descricao FROM tipos ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
    }

    if ($pesquisou || $imprimirTodos) {
        try {
            $where  = ["(r.situacao IS NULL OR r.situacao != 'EXCLUÍDA')"];
            $params = [];

            if ($f_periodo !== '' && ctype_digit($f_periodo) && (int) $f_periodo > 0) {
                $where[] = 'r.periodo = :periodo';
                $params[':periodo'] = (int) $f_periodo;
            }

            if ($f_acao !== '' && ctype_digit($f_acao) && (int) $f_acao > 0) {
                $where[] = 'r.acao = :acao';
                $params[':acao'] = (int) $f_acao;
            }

            if ($f_tipo !== '' && ctype_digit($f_tipo) && (int) $f_tipo > 0) {
                $where[] = 'r.tipo = :tipo';
                $params[':tipo'] = (int) $f_tipo;
            }

            if ($f_ini !== null) {
                $where[] = 'r.dtaoco >= :data_ini';
                $params[':data_ini'] = $f_ini . ' 00:00:00';
            }
            if ($f_fim !== null) {
                $where[] = 'r.dtaoco < :data_fim';
                $params[':data_fim'] = date('Y-m-d', strtotime($f_fim . ' +1 day')) . ' 00:00:00';
            }

            if ($f_aluno !== '') {
                $where[] = '(a.codigo = :aluno_codigo OR a.nome LIKE :aluno_nome)';
                $params[':aluno_codigo'] = $f_aluno;
                $params[':aluno_nome']   = '%' . $f_aluno . '%';
            }

            $sqlBase = "FROM registros r
                        INNER JOIN alunos a ON a.id = r.aluno
                        INNER JOIN tipos t ON t.id = r.tipo
                        LEFT JOIN acoes ac ON ac.id = r.acao
                        LEFT JOIN periodos pe ON pe.id = r.periodo
                        LEFT JOIN usuarios u ON u.id = r.digitador
                        WHERE " . implode(' AND ', $where);

            $sqlSelect = "SELECT r.id, r.dtaoco, r.relato, r.situacao,
                                 a.codigo AS aluno_codigo, a.nome AS aluno_nome, a.sexo AS aluno_sexo,
                                 t.descricao AS tipo_descricao,
                                 ac.DESCRICAO AS acao_descricao,
                                 pe.DESCRICAO AS periodo_descricao,
                                 u.nome AS digitador_nome
                          " . $sqlBase . "
                          ORDER BY r.dtaoco DESC, r.id DESC";

            if ($imprimirTodos) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                if (!headers_sent()) {
                    header('Content-Type: application/json; charset=UTF-8');
                }
                $stmtTodos = $pdo->prepare($sqlSelect . " LIMIT 500");
                $stmtTodos->execute($params);
                $linhasTodos = $stmtTodos->fetchAll(PDO::FETCH_ASSOC);
                $itensRel = [];
                foreach ($linhasTodos as $linha) {
                    $itensRel[] = montarItemRelatorioPq($linha);
                }
                echo '<!--JSON_START-->' . json_encode([
                    'ok'    => true,
                    'total' => count($itensRel),
                    'itens' => $itensRel,
                ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . '<!--JSON_END-->';
                exit();
            }

            $stmtTotal = $pdo->prepare("SELECT COUNT(*) " . $sqlBase);
            $stmtTotal->execute($params);
            $total = (int) $stmtTotal->fetchColumn();

            $total_paginas = max(1, (int) ceil($total / $por_pagina));
            $pagina_atual  = (int) ($_GET['pg'] ?? 1);
            $pagina_atual  = min(max(1, $pagina_atual), $total_paginas);
            $offset        = ($pagina_atual - 1) * $por_pagina;

            $stmt = $pdo->prepare(
                $sqlSelect . " LIMIT " . (int) $por_pagina . " OFFSET " . (int) $offset
            );
            $stmt->execute($params);
            $resultado = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $ex) {
            if ($imprimirTodos) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                if (!headers_sent()) {
                    header('Content-Type: application/json; charset=UTF-8');
                    http_response_code(500);
                }
                echo '<!--JSON_START-->' . json_encode(['ok' => false, 'erro' => $ex->getMessage()], JSON_UNESCAPED_UNICODE) . '<!--JSON_END-->';
                exit();
            }
            $erro = $ex->getMessage();
        }
    }
}

$mesesPq = ['janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'];
$emissaoLocalData = 'Cuiabá, ' . date('j') . ' de ' . $mesesPq[(int) date('n') - 1] . ' de ' . date('Y');
$emitidoEm        = date('d/m/Y H:i');

function urlPaginaPq(int $pg): string
{
    $q = $_GET;
    $q['pagina'] = 'ocorrencias/consultas';
    $q['pesquisar'] = 1;
    $q['pg'] = $pg;
    return 'blank.php?' . http_build_query($q);
}

function urlTodosRelatorioPq(): string
{
    $q = $_GET;
    $q['pagina'] = 'ocorrencias/consultas';
    $q['pesquisar'] = 1;
    $q['imprimir_todos'] = '1';
    unset($q['pg']);
    return 'blank.php?' . http_build_query($q);
}

function listaPaginasPq(int $atual, int $total): array
{
    $itens = [];
    for ($i = 1; $i <= $total; $i++) {
        if ($i === 1 || $i === $total || abs($i - $atual) <= 2) {
            $itens[] = $i;
        } elseif (end($itens) !== '...') {
            $itens[] = '...';
        }
    }
    return $itens;
}

$raiz       = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$urlCssOco  = '/prisma/estilos/ocorrencias.css';
$verCssOco  = @filemtime($raiz . $urlCssOco) ?: 1;
$urlCssPq   = '/prisma/estilos/consultas_oco.css';
$verCssPq   = @filemtime($raiz . $urlCssPq) ?: 1;
$urlJsPq    = '/prisma/scripts/consultas_oco.js';
$verJsPq    = @filemtime($raiz . $urlJsPq) ?: 1;
?>

<link rel="stylesheet" href="<?= asset($urlCssOco . '?v=' . $verCssOco) ?>">
<link rel="stylesheet" href="<?= asset($urlCssPq . '?v=' . $verCssPq) ?>">

<section class="greeting oco-greeting">
  <div>
    <h2>Consulta de Ocorrências</h2>
    <p>Liste as ocorrências por período, intervalo de datas, aluno, ação e tipo.</p>
  </div>
  <nav class="oco-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Ocorrências</span>
    <span>/</span>
    <strong>Consultas</strong>
  </nav>
</section>

<!-- Filtros -->
<section class="card oco-filter-card">
  <form method="GET" action="blank.php" class="oco-filter-form">
    <input type="hidden" name="pagina" value="ocorrencias/consultas">
    <input type="hidden" name="pesquisar" value="1">

    <div class="oco-filter-field oco-filter-opt">
      <label for="f_periodo">Período</label>
      <div class="oco-input-icon">
        <i class="fa fa-clock-o"></i>
        <select id="f_periodo" name="f_periodo">
          <option value="">Todos os períodos</option>
          <?php foreach ($periodos as $p): ?>
            <option value="<?= (int) $p['id'] ?>" <?= $f_periodo === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['DESCRICAO']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="oco-filter-field oco-filter-opt">
      <label for="f_data_ini">Data de início</label>
      <div class="oco-input-icon">
        <i class="fa fa-calendar"></i>
        <input type="date" id="f_data_ini" name="f_data_ini" value="<?= e($f_ini ?? '') ?>">
      </div>
    </div>

    <div class="oco-filter-field oco-filter-opt">
      <label for="f_data_fim">Data de término</label>
      <div class="oco-input-icon">
        <i class="fa fa-calendar-check-o"></i>
        <input type="date" id="f_data_fim" name="f_data_fim" value="<?= e($f_fim ?? '') ?>">
      </div>
    </div>

    <div class="oco-filter-field">
      <label for="f_aluno">Código (exato) ou Nome (parte)</label>
      <div class="oco-input-icon">
        <i class="fa fa-search"></i>
        <input type="text" id="f_aluno" name="f_aluno" value="<?= e($f_aluno) ?>" placeholder="Ex.: 12345 ou parte do nome do aluno">
      </div>
    </div>

    <div class="pq-acoes-linha">
      <div class="pq-filtros-par">
        <div class="oco-filter-field oco-filter-opt">
          <label for="f_acao">Ação</label>
          <div class="oco-input-icon">
            <i class="fa fa-gavel"></i>
            <select id="f_acao" name="f_acao">
              <option value="">Todas as ações</option>
              <?php foreach ($acoes as $ac): ?>
                <option value="<?= (int) $ac['id'] ?>" <?= $f_acao === (string) $ac['id'] ? 'selected' : '' ?>><?= e($ac['DESCRICAO']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="oco-filter-field oco-filter-opt">
          <label for="f_tipo">Tipo</label>
          <div class="oco-input-icon">
            <i class="fa fa-tag"></i>
            <select id="f_tipo" name="f_tipo">
              <option value="">Todos os tipos</option>
              <?php foreach ($tipos as $t): ?>
                <option value="<?= (int) $t['id'] ?>" <?= $f_tipo === (string) $t['id'] ? 'selected' : '' ?>><?= e($t['descricao'] ?? $t['DESCRICAO'] ?? '') ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>

      <div class="oco-filter-actions">
        <button type="submit" class="btn-prisma btn-prisma-primary"><i class="fa fa-search"></i> Pesquisar</button>
        <a href="blank.php?pagina=ocorrencias/consultas" class="btn-prisma btn-prisma-ghost"><i class="fa fa-times"></i> Limpar</a>
      </div>
    </div>
  </form>
</section>

<!-- Resultado -->
<section class="card">
  <div class="card-head">
    <div>
      <div class="card-title">Ocorrências encontradas</div>
      <div class="card-note">
        <?php if (!$pesquisou): ?>
          Informe os critérios desejados e clique em Pesquisar (sem critérios, lista todas as ocorrências, até <?= $por_pagina ?> por página).
        <?php else: ?>
          <?= number_format($total, 0, ',', '.') ?> ocorrência(s) encontrada(s) · página <?= $pagina_atual ?> de <?= $total_paginas ?> (até <?= $por_pagina ?> por página)
        <?php endif; ?>
      </div>
    </div>
    <?php if ($pesquisou && $total > 0 && $erro === ''): ?>
      <div class="pq-head-acoes">
        <button type="button" id="btnImprimirTodos" class="btn-prisma btn-prisma-primary" data-action="todos">
          <i class="fa fa-print"></i> Imprimir todos (<?= (int) $total ?>)
        </button>
      </div>
    <?php endif; ?>
  </div>

  <?php foreach ($avisos as $aviso): ?>
    <div class="pq-aviso"><?= e($aviso) ?></div>
  <?php endforeach; ?>

  <?php if ($erro !== ''): ?>
    <div class="pq-aviso pq-erro">Erro ao pesquisar: <?= e($erro) ?></div>
  <?php endif; ?>

  <?php if ($pesquisou && empty($resultado) && $erro === ''): ?>
    <div class="oco-empty-state">
      <i class="fa fa-file-text-o"></i>
      <p>Nenhuma ocorrência encontrada.</p>
      <span>Revise os critérios informados e tente novamente.</span>
    </div>
  <?php elseif (!empty($resultado)): ?>
    <div class="pq-lista">
      <?php foreach ($resultado as $r):
          $itemRel = montarItemRelatorioPq($r);
          $dadosRel[(int) $r['id']] = $itemRel;
          $sit = $itemRel['situacao'];
          $fotoUrl = $itemRel['foto'];
          $fotoPadrao = $itemRel['fotoPad'];
          $codigoAl = $itemRel['codigo'];
      ?>
        <article class="pq-item">
          <button type="button" class="btn-icon-acao editar pq-btn-print" title="Imprimir registro" aria-label="Imprimir registro"
                  data-print-id="<?= (int) $r['id'] ?>"><i class="fa fa-print"></i></button>
          <div class="pq-item-topo">
            <img class="pq-foto" src="<?= e($fotoUrl) ?>" alt="Foto de <?= e($r['aluno_nome']) ?>" loading="lazy"
                 onerror="this.onerror=null;this.src='<?= e($fotoPadrao) ?>';">

            <div class="pq-dados">
              <div class="pq-nome" title="<?= e($r['aluno_nome']) ?>">
                <?= e($r['aluno_nome']) ?>
                <?php if ($codigoAl !== ''): ?><small>#<?= e($codigoAl) ?></small><?php endif; ?>
                <small class="pq-id">ID <?= (int) $r['id'] ?></small>
              </div>

              <div class="pq-linha">
                <span><i class="fa fa-tag"></i><b><?= e($r['tipo_descricao']) ?></b></span>
                <span><i class="fa fa-gavel"></i><?= e($r['acao_descricao'] ?? '-') ?></span>
                <span><i class="fa fa-clock-o"></i><?= e($r['periodo_descricao'] ?? '-') ?></span>
              </div>

              <div class="pq-linha">
                <span><i class="fa fa-user-o"></i><?= e($r['digitador_nome'] ?? 'Sistema') ?></span>
                <span><i class="fa fa-calendar"></i><?= e(dataHoraBrPq($r['dtaoco'])) ?></span>
                <span class="<?= $sit === 'ALTERADO' ? 'oco-badge-alterado' : 'oco-badge-original' ?>"><?= e($sit) ?></span>
              </div>
            </div>
          </div>

          <div class="pq-relato">
            <span class="pq-relato-label">Relato</span>
            <?= e($r['relato']) ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>

    <?php if ($total_paginas > 1):
        $de  = ($pagina_atual - 1) * $por_pagina + 1;
        $ate = min($total, $pagina_atual * $por_pagina);
    ?>
      <div class="paginacao-container">
        <div class="paginacao-info">
          Exibindo <?= $de ?> a <?= $ate ?> de <?= number_format($total, 0, ',', '.') ?> ocorrência(s)
        </div>
        <ul class="pagination-custom">
          <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
            <a href="<?= e(urlPaginaPq(max(1, $pagina_atual - 1))) ?>"><i class="fa fa-angle-left"></i> Anterior</a>
          </li>
          <?php foreach (listaPaginasPq($pagina_atual, $total_paginas) as $item): ?>
            <?php if ($item === '...'): ?>
              <li class="disabled"><a href="#">…</a></li>
            <?php else: ?>
              <li class="<?= $item === $pagina_atual ? 'active' : '' ?>">
                <a href="<?= e(urlPaginaPq($item)) ?>"><?= $item ?></a>
              </li>
            <?php endif; ?>
          <?php endforeach; ?>
          <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
            <a href="<?= e(urlPaginaPq(min($total_paginas, $pagina_atual + 1))) ?>">Próxima <i class="fa fa-angle-right"></i></a>
          </li>
        </ul>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>

<!-- Pré-visualização do relatório (modelo PDF) -->
<div id="pqOverlay" class="pq-ov">
  <div class="pq-ov-bar">
    <strong id="pqOvTitulo"><i class="fa fa-file-pdf-o"></i> Pré-visualização do relatório</strong>
    <div>
      <button type="button" id="btnExecutarImpressao" class="btn-prisma btn-prisma-primary"><i class="fa fa-print"></i> Imprimir / Salvar PDF</button>
      <button type="button" id="btnFecharRelatorio" class="btn-prisma btn-prisma-ghost"><i class="fa fa-times"></i> Fechar</button>
    </div>
  </div>
  <div class="pq-folha" id="pqFolha"></div>
</div>

<script>
window.PQ_REG = <?= json_encode($dadosRel, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
window.PQ_TODOS_URL = <?= json_encode(urlTodosRelatorioPq(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
window.PQ_LOCAL_DATA = <?= json_encode($emissaoLocalData, JSON_UNESCAPED_UNICODE) ?>;
window.PQ_EMITIDO_EM = <?= json_encode($emitidoEm, JSON_UNESCAPED_UNICODE) ?>;
window.PQ_CSS_URL = <?= json_encode($urlCssPq . '?v=' . $verCssPq, JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= asset($urlJsPq . '?v=' . $verJsPq) ?>"></script>
