<?php
/**
 * PRISMA - Pesquisa / Listagem de Ocorrências (tabela registros)
 * Local: /prisma/paginas/ocorrencias/pesquisa_ocorrencias.php (incluída pelo template.php)
 * Acesso: blank.php?pagina=ocorrencias/pesquisa_ocorrencias
 *
 * Filtros: Período, Data inicial, Data final, Código (exato) ou Nome (parte), Tipo e Ação.
 */

if (!defined('DENTRO_DO_SISTEMA')) {
    header('Location: /prisma/blank.php?pagina=ocorrencias/pesquisa_ocorrencias');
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

function dataValidaPq(string $valor): ?string
{
    $valor = trim($valor);
    $dt = DateTime::createFromFormat('Y-m-d', $valor);
    return ($dt && $dt->format('Y-m-d') === $valor) ? $valor : null;
}

/* ---------- Entrada ---------- */
$f_periodo = trim((string) ($_GET['f_periodo'] ?? ''));
$f_tipo    = trim((string) ($_GET['f_tipo'] ?? ''));
$f_acao    = trim((string) ($_GET['f_acao'] ?? ''));
$f_aluno   = trim((string) ($_GET['f_aluno'] ?? ''));
$f_ini_raw = trim((string) ($_GET['f_data_ini'] ?? ''));
$f_fim_raw = trim((string) ($_GET['f_data_fim'] ?? ''));
$pesquisou = isset($_GET['pesquisar']);

$f_ini = dataValidaPq($f_ini_raw);
$f_fim = dataValidaPq($f_fim_raw);

$avisos       = [];
$limite       = 2000;
$tipos        = [];
$acoes        = [];
$periodos     = [];
$resultado    = [];
$total        = 0;
$erro         = '';

if ($f_ini_raw !== '' && $f_ini === null) {
    $avisos[] = 'A data de início informada é inválida e foi ignorada.';
}
if ($f_fim_raw !== '' && $f_fim === null) {
    $avisos[] = 'A data de término informada é inválida e foi ignorada.';
}
if ($f_ini !== null && $f_fim !== null && $f_ini > $f_fim) {
    // Inverte automaticamente para não retornar vazio por engano
    [$f_ini, $f_fim] = [$f_fim, $f_ini];
    $avisos[] = 'A data de início era maior que a de término; as datas foram invertidas.';
}

if (isset($pdo)) {
    try { $tipos    = $pdo->query("SELECT id, DESCRICAO FROM tipos ORDER BY DESCRICAO ASC")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
    try { $acoes    = $pdo->query("SELECT id, DESCRICAO FROM acoes ORDER BY DESCRICAO ASC")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
    try { $periodos = $pdo->query("SELECT id, DESCRICAO FROM periodos ORDER BY DESCRICAO ASC")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}

    if ($pesquisou) {
        try {
            $where  = ["(r.situacao IS NULL OR r.situacao != 'EXCLUÍDA')"];
            $params = [];

            if ($f_periodo !== '' && ctype_digit($f_periodo) && (int) $f_periodo > 0) {
                $where[] = 'r.periodo = :periodo';
                $params[':periodo'] = (int) $f_periodo;
            }

            if ($f_tipo !== '' && ctype_digit($f_tipo) && (int) $f_tipo > 0) {
                $where[] = 'r.tipo = :tipo';
                $params[':tipo'] = (int) $f_tipo;
            }

            if ($f_acao !== '' && ctype_digit($f_acao) && (int) $f_acao > 0) {
                $where[] = 'r.acao = :acao';
                $params[':acao'] = (int) $f_acao;
            }

            // Período de datas (inclusive): do início do dia inicial até o fim do dia final
            if ($f_ini !== null) {
                $where[] = 'r.dtaoco >= :data_ini';
                $params[':data_ini'] = $f_ini . ' 00:00:00';
            }
            if ($f_fim !== null) {
                $where[] = 'r.dtaoco < :data_fim';
                $params[':data_fim'] = date('Y-m-d', strtotime($f_fim . ' +1 day')) . ' 00:00:00';
            }

            // Aluno: código EXATO ou nome PARCIAL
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

            $stmtTotal = $pdo->prepare("SELECT COUNT(*) " . $sqlBase);
            $stmtTotal->execute($params);
            $total = (int) $stmtTotal->fetchColumn();

            $stmt = $pdo->prepare(
                "SELECT r.id, r.dtaoco, r.relato, r.situacao,
                        a.codigo AS aluno_codigo, a.nome AS aluno_nome,
                        t.DESCRICAO AS tipo_descricao,
                        ac.DESCRICAO AS acao_descricao,
                        pe.DESCRICAO AS periodo_descricao,
                        u.nome AS digitador_nome
                 " . $sqlBase . "
                 ORDER BY r.dtaoco DESC, r.id DESC
                 LIMIT " . (int) $limite
            );
            $stmt->execute($params);
            $resultado = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $ex) {
            $erro = $ex->getMessage();
        }
    }
}

$urlCss  = '/prisma/estilos/ocorrencias.css';
$raiz    = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$versao  = @filemtime($raiz . $urlCss) ?: 1;
?>

<link rel="stylesheet" href="<?= asset($urlCss . '?v=' . $versao) ?>">

<style>
  .pq-datas { display: flex; gap: 12px; flex-wrap: wrap; }
  .pq-hint { font-size: 11px; color: var(--text-600, #5C7396); margin-top: 4px; }
  .pq-aviso {
    background: rgba(212, 169, 79, 0.10);
    border: 0.5px solid var(--gold, #D4A94F);
    color: var(--text-200, #E8EEF7);
    border-radius: 8px; padding: 8px 12px; font-size: 12px; margin-bottom: 10px;
  }
  .pq-erro { border-color: #c0504d; background: rgba(192, 80, 77, 0.10); }
  .pq-table { width: 100%; border-collapse: collapse; font-size: 13px; }
  .pq-table thead th {
    text-transform: uppercase; letter-spacing: .06em; font-size: 10px;
    color: var(--text-600, #5C7396); background: var(--bg-800, #081426);
    border-bottom: 1px solid var(--line-strong, #2A4468);
    padding: 9px 10px; text-align: left; white-space: nowrap;
  }
  .pq-table td {
    padding: 10px; vertical-align: top; color: var(--text-200, #E8EEF7);
    border-bottom: 0.5px solid var(--line, #1C3352);
  }
  .pq-table tbody tr:hover { background: var(--bg-600, #132C4E); }
  .pq-aluno strong { display: block; color: var(--text-100, #F3F6FB); font-weight: 500; }
  .pq-aluno small { color: var(--gold, #D4A94F); }
  .pq-relato { min-width: 260px; max-width: 420px; color: var(--text-300, #C9D6E8); white-space: pre-line; }
  .pq-nowrap { white-space: nowrap; }
  .pq-wrap { overflow-x: auto; }

  @media print {
    .oco-filter-card, .oco-breadcrumb, .pq-no-print { display: none !important; }
  }
</style>

<section class="greeting oco-greeting">
  <div>
    <h2>Pesquisa de Ocorrências</h2>
    <p>Liste as ocorrências por período, intervalo de datas, aluno, tipo e ação.</p>
  </div>
  <nav class="oco-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Ocorrências</span>
    <span>/</span>
    <strong>Pesquisa</strong>
  </nav>
</section>

<!-- Filtros -->
<section class="card oco-filter-card">
  <form method="GET" action="blank.php" class="oco-filter-form">
    <input type="hidden" name="pagina" value="ocorrencias/pesquisa_ocorrencias">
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

    <div class="oco-filter-field oco-filter-opt">
      <label for="f_tipo">Tipo</label>
      <div class="oco-input-icon">
        <i class="fa fa-tag"></i>
        <select id="f_tipo" name="f_tipo">
          <option value="">Todos os tipos</option>
          <?php foreach ($tipos as $t): ?>
            <option value="<?= (int) $t['id'] ?>" <?= $f_tipo === (string) $t['id'] ? 'selected' : '' ?>><?= e($t['DESCRICAO']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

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

    <div class="oco-filter-actions">
      <button type="submit" class="btn-prisma btn-prisma-primary"><i class="fa fa-search"></i> Pesquisar</button>
      <a href="blank.php?pagina=ocorrencias/pesquisa_ocorrencias" class="btn-prisma btn-prisma-ghost"><i class="fa fa-times"></i> Limpar</a>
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
          Informe os critérios desejados e clique em Pesquisar (sem critérios, lista todas as ocorrências).
        <?php else: ?>
          <?= number_format(count($resultado), 0, ',', '.') ?> exibida(s) de <?= number_format($total, 0, ',', '.') ?> encontrada(s)
        <?php endif; ?>
      </div>
    </div>
    <?php if ($pesquisou && !empty($resultado)): ?>
      <button type="button" class="btn-prisma btn-prisma-ghost pq-no-print" onclick="window.print()">
        <i class="fa fa-print"></i> Imprimir
      </button>
    <?php endif; ?>
  </div>

  <?php foreach ($avisos as $aviso): ?>
    <div class="pq-aviso"><?= e($aviso) ?></div>
  <?php endforeach; ?>

  <?php if ($erro !== ''): ?>
    <div class="pq-aviso pq-erro">Erro ao pesquisar: <?= e($erro) ?></div>
  <?php endif; ?>

  <?php if ($pesquisou && $total > $limite): ?>
    <div class="pq-aviso">Foram encontradas <?= number_format($total, 0, ',', '.') ?> ocorrências; por segurança, são exibidas apenas as <?= number_format($limite, 0, ',', '.') ?> mais recentes. Refine os filtros para ver as demais.</div>
  <?php endif; ?>

  <?php if ($pesquisou && empty($resultado) && $erro === ''): ?>
    <div class="oco-empty-state">
      <i class="fa fa-file-text-o"></i>
      <p>Nenhuma ocorrência encontrada.</p>
      <span>Revise os critérios informados e tente novamente.</span>
    </div>
  <?php elseif (!empty($resultado)): ?>
    <div class="pq-wrap">
      <table class="pq-table">
        <thead>
          <tr>
            <th>ID</th>
            <th>Aluno</th>
            <th>Tipo</th>
            <th>Ação</th>
            <th>Período</th>
            <th>Data/Hora</th>
            <th>Digitador</th>
            <th>Situação</th>
            <th>Relato</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($resultado as $r):
              $sit = strtoupper(trim((string) ($r['situacao'] ?? 'ORIGINAL')));
          ?>
            <tr>
              <td class="pq-nowrap">#<?= (int) $r['id'] ?></td>
              <td class="pq-aluno">
                <strong><?= e($r['aluno_nome']) ?></strong>
                <?php if (trim((string) $r['aluno_codigo']) !== ''): ?><small>#<?= e($r['aluno_codigo']) ?></small><?php endif; ?>
              </td>
              <td><?= e($r['tipo_descricao']) ?></td>
              <td><?= e($r['acao_descricao'] ?? '-') ?></td>
              <td><?= e($r['periodo_descricao'] ?? '-') ?></td>
              <td class="pq-nowrap"><?= e(dataHoraBrPq($r['dtaoco'])) ?></td>
              <td><?= e($r['digitador_nome'] ?? 'Sistema') ?></td>
              <td><span class="<?= $sit === 'ALTERADO' ? 'oco-badge-alterado' : 'oco-badge-original' ?>"><?= e($sit !== '' ? $sit : 'ORIGINAL') ?></span></td>
              <td class="pq-relato"><?= e($r['relato']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>