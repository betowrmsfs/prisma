<?php
/**
 * PRISMA - Gerenciamento de Demandas e Andamentos (Marketing)
 * Caminho: /prisma/paginas/marketing/gerencia_demanda.html
 * Estilos: /prisma/estilos/gerencia_demanda.css
 * Scripts: /prisma/scripts/gerencia_demanda.js
 * Tabelas: chamados, andamentos_chamados, profissionais, setores, usuarios
 */

if (!isset($pdo)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetGerencia')) {
    function assetGerencia(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

$usuarioLogadoId = (int) (
    $_SESSION['usuario_id']
    ?? $_SESSION['id_usuario']
    ?? $_SESSION['user_id']
    ?? 0
);

if ($usuarioLogadoId <= 0) {
    echo '<div class="card"><p class="muted">Sessão inválida ou usuário não autenticado. Faça login novamente.</p></div>';
    return;
}

$stmtUsuario = $pdo->prepare("SELECT id, nome FROM usuarios WHERE id = :id LIMIT 1");
$stmtUsuario->execute([':id' => $usuarioLogadoId]);
$usuarioLogado = $stmtUsuario->fetch(PDO::FETCH_ASSOC);

if (!$usuarioLogado) {
    echo '<div class="card"><p class="muted">Usuário logado não encontrado na tabela de usuários.</p></div>';
    return;
}

$situacoesValidas = [
    'EM ESTUDO',
    'AGUARDANDO SOLICITANTE',
    'EM ESPERA',
    'PROVIDÊNCIAS TOMADAS',
    'ENCERRADO',
];

$frentesValidas = ['ARTE', 'FILMAGEM', 'FOTO'];

$objetivosValidos = [
    'INFORMAR_ENGAJAR_PAIS' => 'Informar e engajar pais',
    'ENGAJAR_ALUNOS'        => 'Engajar alunos',
    'CAPTACAO_DIVULGACAO'   => 'Captação e divulgação',
    'COMUNICACAO_INTERNA'   => 'Comunicação interna',
];

/* ==========================================================================
   REGISTRO DE NOVO ANDAMENTO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_demanda']) && $_POST['acao_demanda'] === 'andamento') {
    try {
        $demandaId = (int) ($_POST['demanda_id'] ?? 0);
        $situacao  = mb_strtoupper(trim((string) ($_POST['situacao'] ?? '')), 'UTF-8');
        $descricao = trim((string) ($_POST['descricao'] ?? ''));
        $dtaRaw    = trim((string) ($_POST['dtaAndamentto'] ?? ''));

        if ($demandaId <= 0) {
            throw new RuntimeException('Chamado / demanda inválido.');
        }

        if (!in_array($situacao, $situacoesValidas, true)) {
            throw new RuntimeException('Situação de andamento inválida.');
        }

        if ($descricao === '') {
            throw new RuntimeException('Informe a descrição do andamento.');
        }

        $dtaFormatada = date('Y-m-d H:i:s');
        if ($dtaRaw !== '') {
            $normalizada = str_replace('T', ' ', $dtaRaw);
            if (strlen($normalizada) === 16) {
                $normalizada .= ':00';
            }
            $dtObj = DateTime::createFromFormat('Y-m-d H:i:s', $normalizada);
            if ($dtObj) {
                $dtaFormatada = $dtObj->format('Y-m-d H:i:s');
            }
        }

        $stmtCheck = $pdo->prepare("SELECT id, protocolo FROM chamados WHERE id = :id LIMIT 1");
        $stmtCheck->execute([':id' => $demandaId]);
        $chamadoExiste = $stmtCheck->fetch(PDO::FETCH_ASSOC);
        if (!$chamadoExiste) {
            throw new RuntimeException('Chamado não encontrado na base de dados.');
        }

        $pdo->beginTransaction();

        $stmtInsertAnd = $pdo->prepare(
            "INSERT INTO andamentos_chamados (
                demanda,
                usuario,
                dtaAndamentto,
                situacao,
                descricao
            ) VALUES (
                :demanda,
                :usuario,
                :dtaAndamentto,
                :situacao,
                :descricao
            )"
        );

        $stmtInsertAnd->execute([
            ':demanda'       => $demandaId,
            ':usuario'       => $usuarioLogadoId,
            ':dtaAndamentto' => $dtaFormatada,
            ':situacao'      => $situacao,
            ':descricao'     => $descricao,
        ]);

        if ($situacao === 'ENCERRADO') {
            $stmtUpd = $pdo->prepare("UPDATE chamados SET status = 'ENCERRADO' WHERE id = :id");
            $stmtUpd->execute([':id' => $demandaId]);
        } elseif ($situacao === 'AGUARDANDO SOLICITANTE') {
            $stmtUpd = $pdo->prepare("UPDATE chamados SET status = 'AGUARDANDO_SOLICITANTE' WHERE id = :id AND status <> 'ENCERRADO'");
            $stmtUpd->execute([':id' => $demandaId]);
        } else {
            $stmtUpd = $pdo->prepare("UPDATE chamados SET status = 'EM_PRODUCAO' WHERE id = :id AND status = 'ABERTO'");
            $stmtUpd->execute([':id' => $demandaId]);
        }

        $pdo->commit();

        $_SESSION['flash_gerencia_mkt'] = [
            'tipo'   => 'toast',
            'titulo' => 'Andamento registrado!',
            'texto'  => 'Andamento salvo (' . $situacao . ') no chamado ' . ($chamadoExiste['protocolo'] ?: ('#' . $demandaId)) . '.'
        ];
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash_gerencia_mkt'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro ao registrar andamento',
            'texto'  => $erro->getMessage()
        ];
    }

    $queryRedirect = ['pagina' => 'marketing/gerencia_demanda'];
    foreach (['filtro_encerrados', 'frente', 'busca', 'p'] as $k) {
        if (!empty($_GET[$k])) {
            $queryRedirect[$k] = $_GET[$k];
        }
    }
    echo '<script>window.location.replace("blank.php?' . http_build_query($queryRedirect) . '");</script>';
    return;
}

/* ==========================================================================
   FILTROS E CONSULTA PAGINADA (10 CHAMADOS POR PÁGINA)
   ========================================================================== */
$filtroEncerrados = strtoupper(trim((string) ($_GET['filtro_encerrados'] ?? 'NAO_ENCERRADOS')));
if (!in_array($filtroEncerrados, ['NAO_ENCERRADOS', 'SOMENTE_ENCERRADOS', 'TODOS'], true)) {
    $filtroEncerrados = 'NAO_ENCERRADOS';
}

$filtroFrente = strtoupper(trim((string) ($_GET['frente'] ?? '')));
if (!in_array($filtroFrente, $frentesValidas, true)) {
    $filtroFrente = '';
}

$filtroBusca = trim((string) ($_GET['busca'] ?? ''));

$whereClauses = [];
$params = [];

$condNaoEncerrado = "(
    UPPER(COALESCE(c.status, '')) <> 'ENCERRADO'
    AND NOT EXISTS (
        SELECT 1 FROM andamentos_chamados a_enc
         WHERE a_enc.demanda = c.id
           AND UPPER(TRIM(a_enc.situacao)) = 'ENCERRADO'
    )
)";

$condEncerrado = "(
    UPPER(COALESCE(c.status, '')) = 'ENCERRADO'
    OR EXISTS (
        SELECT 1 FROM andamentos_chamados a_enc
         WHERE a_enc.demanda = c.id
           AND UPPER(TRIM(a_enc.situacao)) = 'ENCERRADO'
    )
)";

if ($filtroEncerrados === 'NAO_ENCERRADOS') {
    $whereClauses[] = $condNaoEncerrado;
} elseif ($filtroEncerrados === 'SOMENTE_ENCERRADOS') {
    $whereClauses[] = $condEncerrado;
}

if ($filtroFrente !== '') {
    $whereClauses[] = "c.frente = :frente";
    $params[':frente'] = $filtroFrente;
}

if ($filtroBusca !== '') {
    $whereClauses[] = "(
        c.protocolo LIKE :busca
        OR c.relato LIKE :busca
        OR u_sol.nome LIKE :busca
        OR s.nome LIKE :busca
    )";
    $params[':busca'] = '%' . $filtroBusca . '%';
}

$sqlWhere = !empty($whereClauses) ? (' WHERE ' . implode(' AND ', $whereClauses)) : '';

$por_pagina   = 10;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));

$sqlCount = "SELECT COUNT(*)
               FROM chamados c
               INNER JOIN setores s ON s.id = c.setor_id
               INNER JOIN usuarios u_sol ON u_sol.id = c.solicitante_id
              {$sqlWhere}";
$stmtCount = $pdo->prepare($sqlCount);
$stmtCount->execute($params);
$total_registros = (int) $stmtCount->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$sqlLista = "SELECT c.id, c.protocolo, c.frente, c.status, c.prioridade, c.objetivo,
                    c.relato, c.prazo_entrega, c.data_abertura,
                    s.nome AS setor_nome,
                    u_sol.nome AS solicitante_nome,
                    u_prof.nome AS profissional_nome,
                    (SELECT a1.situacao
                       FROM andamentos_chamados a1
                      WHERE a1.demanda = c.id
                      ORDER BY a1.dtaAndamentto DESC, a1.id DESC
                      LIMIT 1) AS ultima_situacao,
                    (SELECT a1.descricao
                       FROM andamentos_chamados a1
                      WHERE a1.demanda = c.id
                      ORDER BY a1.dtaAndamentto DESC, a1.id DESC
                      LIMIT 1) AS ultima_descricao,
                    (SELECT a1.dtaAndamentto
                       FROM andamentos_chamados a1
                      WHERE a1.demanda = c.id
                      ORDER BY a1.dtaAndamentto DESC, a1.id DESC
                      LIMIT 1) AS ultima_data,
                    (SELECT COUNT(*)
                       FROM andamentos_chamados a2
                      WHERE a2.demanda = c.id) AS total_andamentos
               FROM chamados c
               INNER JOIN setores s ON s.id = c.setor_id
               INNER JOIN usuarios u_sol ON u_sol.id = c.solicitante_id
               LEFT JOIN profissionais p ON p.id = c.profissional_id
               LEFT JOIN usuarios u_prof ON u_prof.id = p.usuario_id
              {$sqlWhere}
              ORDER BY c.id DESC
              LIMIT :limit OFFSET :offset";

$stmtLista = $pdo->prepare($sqlLista);
foreach ($params as $k => $v) {
    $stmtLista->bindValue($k, $v);
}
$stmtLista->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtLista->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtLista->execute();
$demandas = $stmtLista->fetchAll(PDO::FETCH_ASSOC);

/* Carrega os andamentos dos chamados listados na página atual para exibição instantânea na timeline */
$timelinesPorDemanda = [];
if (!empty($demandas)) {
    $idsPagina = array_values(array_unique(array_map(static fn($row) => (int) $row['id'], $demandas)));
    $placeholders = implode(',', array_fill(0, count($idsPagina), '?'));
    $sqlTimelines = "SELECT a.id, a.demanda, a.usuario, a.dtaAndamentto, a.situacao, a.descricao,
                            u.nome AS usuario_nome
                       FROM andamentos_chamados a
                       LEFT JOIN usuarios u ON u.id = a.usuario
                      WHERE a.demanda IN ({$placeholders})
                      ORDER BY a.dtaAndamentto DESC, a.id DESC";
    $stmtTl = $pdo->prepare($sqlTimelines);
    $stmtTl->execute($idsPagina);
    while ($rowTl = $stmtTl->fetch(PDO::FETCH_ASSOC)) {
        $dId = (string) $rowTl['demanda'];
        $rowTl['data_formatada'] = !empty($rowTl['dtaAndamentto'])
            ? date('d/m/Y H:i', strtotime((string) $rowTl['dtaAndamentto']))
            : '';
        $timelinesPorDemanda[$dId][] = $rowTl;
    }
}

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

$linkPaginaDemandas = function (int $p) use ($filtroEncerrados, $filtroFrente, $filtroBusca): string {
    $query = ['pagina' => 'marketing/gerencia_demanda'];
    if ($filtroEncerrados !== 'NAO_ENCERRADOS') {
        $query['filtro_encerrados'] = $filtroEncerrados;
    }
    if ($filtroFrente !== '') {
        $query['frente'] = $filtroFrente;
    }
    if ($filtroBusca !== '') {
        $query['busca'] = $filtroBusca;
    }
    if ($p > 1) {
        $query['p'] = $p;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

$renderizarListagemDemandas = function () use (
    $demandas,
    $timelinesPorDemanda,
    $objetivosValidos,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPaginaDemandas,
    $janelaInicio,
    $janelaFim,
    $filtroEncerrados
): void {
    $rotuloFiltro = match ($filtroEncerrados) {
        'SOMENTE_ENCERRADOS' => 'Exibindo apenas chamados ENCERRADOS',
        'TODOS'              => 'Exibindo todos os chamados (ativos e encerrados)',
        default              => 'Exibindo chamados não encerrados',
    };
    $jsonTimelines = json_encode(
        $timelinesPorDemanda,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );
    ?>
    <script type="application/json" id="dadosTimelinePagina"><?= $jsonTimelines ?: '{}' ?></script>

    <div class="cham-secao-cabecalho" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
      <div>
        <div class="card-title">Listagem de chamados para gerenciamento</div>
        <div class="card-note"><?= e($rotuloFiltro) ?> · 10 chamados por página</div>
      </div>
      <span class="gd-contador-badge">
        <i class="ti ti-list-details" aria-hidden="true"></i>
        Total: <?= $total_registros ?>
      </span>
    </div>

    <?php if (empty($demandas)): ?>
      <div class="alunos-vazio">Nenhum chamado encontrado para o filtro selecionado.</div>
    <?php else: ?>
      <div class="gd-tabela-wrap">
        <table class="gd-tabela">
          <thead>
            <tr>
              <th>Protocolo</th>
              <th>Frente</th>
              <th>Solicitante / Setor</th>
              <th>Objetivo / Relato</th>
              <th>Prioridade</th>
              <th>Entrega</th>
              <th>Atualização</th>
              <th>Ações</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($demandas as $dm):
                $idDemanda = (int) $dm['id'];
                $protocoloExib = (string) ($dm['protocolo'] ?: ('#' . $idDemanda));
                $situacaoAtual = !empty($dm['ultima_situacao'])
                    ? mb_strtoupper(trim((string) $dm['ultima_situacao']), 'UTF-8')
                    : mb_strtoupper(trim((string) $dm['status']), 'UTF-8');
                $slugSit = preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($situacaoAtual, 'UTF-8'));
                $slugPrio = preg_replace('/[^a-z0-9]+/', '_', mb_strtolower((string) $dm['prioridade'], 'UTF-8'));
                $objetivoLabel = $objetivosValidos[$dm['objetivo']] ?? $dm['objetivo'];
                $totalAnd = (int) ($dm['total_andamentos'] ?? 0);
            ?>
              <tr>
                <td class="gd-protocolo-cell">
                  <div><?= e($protocoloExib) ?></div>
                  <div style="font-size:10.5px;color:#64748b;font-weight:500;">
                    <?= !empty($dm['data_abertura']) ? e(date('d/m/Y H:i', strtotime((string) $dm['data_abertura']))) : '' ?>
                  </div>
                </td>

                <td>
                  <span class="gd-pill gd-sit-em_estudo"><?= e((string) $dm['frente']) ?></span>
                </td>

                <td>
                  <div><strong><?= e((string) $dm['solicitante_nome']) ?></strong></div>
                  <div style="font-size:11px;color:#475569;"><?= e((string) $dm['setor_nome']) ?></div>
                  <?php if (!empty($dm['profissional_nome'])): ?>
                    <div style="font-size:10.5px;color:#64748b;">Resp.: <?= e((string) $dm['profissional_nome']) ?></div>
                  <?php endif; ?>
                </td>

                <td>
                  <div style="font-weight:700;color:#0f172a;margin-bottom:2px;"><?= e((string) $objetivoLabel) ?></div>
                  <?php if (!empty($dm['relato'])): ?>
                    <div class="gd-relato-resumo" title="<?= e((string) $dm['relato']) ?>">
                      <?= e(trim((string) preg_replace('/\s+/', ' ', (string) $dm['relato']))) ?>
                    </div>
                  <?php endif; ?>
                </td>

                <td>
                  <span class="gd-pill gd-prio-<?= e($slugPrio) ?>"><?= e((string) $dm['prioridade']) ?></span>
                </td>

                <td style="white-space:nowrap;">
                  <?= !empty($dm['prazo_entrega']) ? e(date('d/m/Y', strtotime((string) $dm['prazo_entrega']))) : '—' ?>
                </td>

                <td>
                  <span class="gd-pill gd-sit-<?= e($slugSit) ?>"><?= e($situacaoAtual) ?></span>
                  <?php if (!empty($dm['ultima_descricao'])): ?>
                    <div class="gd-ultimo-andamento" style="margin-top:3px;">
                      <strong>
                        <?= !empty($dm['ultima_data']) ? e(date('d/m/Y H:i', strtotime((string) $dm['ultima_data']))) : '' ?>
                      </strong>
                      <span><?= e(trim((string) preg_replace('/\s+/', ' ', (string) $dm['ultima_descricao']))) ?></span>
                    </div>
                  <?php else: ?>
                    <div class="gd-ultimo-andamento" style="margin-top:3px;">Sem andamento</div>
                  <?php endif; ?>
                </td>

                <td>
                  <div class="gd-acoes-cell">
                    <button type="button"
                            class="gd-btn-andamento"
                            data-acao="andamento"
                            data-id="<?= $idDemanda ?>"
                            data-protocolo="<?= e($protocoloExib) ?>"
                            data-frente="<?= e((string) $dm['frente']) ?>"
                            data-setor="<?= e((string) $dm['setor_nome']) ?>"
                            data-solicitante="<?= e((string) $dm['solicitante_nome']) ?>"
                            data-objetivo="<?= e((string) $objetivoLabel) ?>">
                      <i class="ti ti-plus" aria-hidden="true"></i>Andamento
                    </button>

                    <button type="button"
                            class="gd-btn-timeline"
                            data-acao="timeline"
                            data-id="<?= $idDemanda ?>"
                            data-protocolo="<?= e($protocoloExib) ?>"
                            data-frente="<?= e((string) $dm['frente']) ?>"
                            data-setor="<?= e((string) $dm['setor_nome']) ?>"
                            data-solicitante="<?= e((string) $dm['solicitante_nome']) ?>"
                            data-objetivo="<?= e((string) $objetivoLabel) ?>"
                            title="Visualizar timeline de andamentos">
                      <i class="ti ti-timeline" aria-hidden="true"></i>Timeline
                      <span class="gd-timeline-count"><?= $totalAnd ?></span>
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos gd-paginacao" aria-label="Paginação de demandas">
        <span class="gd-paginacao-info">
          Exibindo <strong><?= $inicioItem ?>–<?= $fimItem ?></strong> de <strong><?= $total_registros ?></strong> chamados
          · Página <strong><?= $pagina_atual ?></strong> de <strong><?= $total_paginas ?></strong>
        </span>

        <?php if ($total_paginas > 1): ?>
          <ul class="gd-paginacao-lista">
            <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
              <a href="<?= e($linkPaginaDemandas(1)) ?>" title="Primeira página" aria-label="Primeira página">
                <i class="ti ti-chevrons-left" aria-hidden="true"></i>
              </a>
            </li>
            <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
              <a href="<?= e($linkPaginaDemandas(max(1, $pagina_atual - 1))) ?>" title="Página anterior">
                <i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior
              </a>
            </li>

            <?php for ($i = $janelaInicio; $i <= $janelaFim; $i++): ?>
              <li class="<?= $i === $pagina_atual ? 'active' : '' ?>">
                <a href="<?= e($linkPaginaDemandas($i)) ?>" aria-current="<?= $i === $pagina_atual ? 'page' : 'false' ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>

            <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
              <a href="<?= e($linkPaginaDemandas(min($total_paginas, $pagina_atual + 1))) ?>" title="Próxima página">
                Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i>
              </a>
            </li>
            <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
              <a href="<?= e($linkPaginaDemandas($total_paginas)) ?>" title="Última página" aria-label="Última página">
                <i class="ti ti-chevrons-right" aria-hidden="true"></i>
              </a>
            </li>
          </ul>
        <?php endif; ?>
      </nav>
    <?php endif;
};

/* Resposta AJAX da listagem */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    ob_start();
    $renderizarListagemDemandas();
    $htmlLista = (string) ob_get_clean();

    echo json_encode([
        'sucesso'         => true,
        'html'            => $htmlLista,
        'total_registros' => $total_registros,
        'pagina_atual'    => $pagina_atual,
        'total_paginas'   => $total_paginas,
    ], JSON_UNESCAPED_UNICODE);
    return;
}

$flash = $_SESSION['flash_gerencia_mkt'] ?? null;
unset($_SESSION['flash_gerencia_mkt']);
?>

<link rel="stylesheet" href="<?= e(assetGerencia('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetGerencia('estilos/gerencia_demanda.css')) ?>">

<?php if ($flash): ?>
<div id="flashGerenciaData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">marketing</span>
  <span class="sep">/</span>
  <span class="atual">gerencia_demanda</span>
</nav>

<section class="card alunos-card">
  <div class="gd-toolbar">
    <div>
      <div class="card-title">Gerenciar Demandas — Marketing</div>
      <div class="card-note">Acompanhamento de chamados e registro de andamentos em <code>andamentos_chamados</code></div>
    </div>
    <span class="gd-badge-depto">
      <i class="ti ti-clipboard-check" aria-hidden="true"></i>
      Gestão de Demandas
    </span>
  </div>

  <div class="gd-filtros-bar">
    <div class="gd-filtros-campos">
      <div class="gd-campo">
        <label for="filtroEncerrados">Status / Encerrados</label>
        <select id="filtroEncerrados" class="gd-select">
          <option value="NAO_ENCERRADOS" <?= $filtroEncerrados === 'NAO_ENCERRADOS' ? 'selected' : '' ?>>
            Apenas não encerrados
          </option>
          <option value="SOMENTE_ENCERRADOS" <?= $filtroEncerrados === 'SOMENTE_ENCERRADOS' ? 'selected' : '' ?>>
            Somente encerrados
          </option>
          <option value="TODOS" <?= $filtroEncerrados === 'TODOS' ? 'selected' : '' ?>>
            Todos os chamados
          </option>
        </select>
      </div>

      <div class="gd-campo">
        <label for="filtroFrente">Frente</label>
        <select id="filtroFrente" class="gd-select">
          <option value="">Todas as frentes</option>
          <option value="ARTE" <?= $filtroFrente === 'ARTE' ? 'selected' : '' ?>>ARTE</option>
          <option value="FILMAGEM" <?= $filtroFrente === 'FILMAGEM' ? 'selected' : '' ?>>FILMAGEM</option>
          <option value="FOTO" <?= $filtroFrente === 'FOTO' ? 'selected' : '' ?>>FOTO</option>
        </select>
      </div>

      <div class="gd-campo" style="min-width:230px;flex:1 1 220px;">
        <label for="filtroBusca">Buscar (Protocolo, Solicitante, Setor, Relato)</label>
        <input type="text"
               id="filtroBusca"
               class="gd-input"
               value="<?= e($filtroBusca) ?>"
               placeholder="Digite para filtrar...">
      </div>

      <div class="gd-campo" style="min-width:auto;">
        <label aria-hidden="true"> </label>
        <button type="button" class="btn-ghost" id="btnLimparFiltros" style="height:36px;">
          Limpar filtros
        </button>
      </div>
    </div>
  </div>

  <div id="areaResultadosDemandas">
    <?php $renderizarListagemDemandas(); ?>
  </div>
</section>

<!-- Modal / Popup para inserção de novo andamento -->
<div class="gd-modal-backdrop" id="modalAndamentoDemanda" aria-hidden="true" role="dialog" aria-modal="true">
  <div class="gd-modal">
    <div class="gd-modal-header">
      <h3 class="gd-modal-titulo">
        <i class="ti ti-message-plus" aria-hidden="true"></i>
        Novo Andamento
      </h3>
      <button type="button" class="gd-modal-fechar" id="btnFecharModalAndamento" aria-label="Fechar">
        <i class="ti ti-x" aria-hidden="true"></i>
      </button>
    </div>

    <form method="post" id="formAndamentoDemanda" novalidate>
      <input type="hidden" name="acao_demanda" value="andamento">
      <input type="hidden" name="demanda_id" id="campoDemandaId" value="0">

      <div class="gd-modal-body">
        <div class="gd-resumo-demanda" id="resumoDemandaModal"></div>

        <div class="gd-modal-grid-2">
          <div class="gd-modal-campo">
            <label for="campoSituacao">Situação *</label>
            <select name="situacao" id="campoSituacao" class="gd-select" required>
              <?php foreach ($situacoesValidas as $sit): ?>
                <option value="<?= e($sit) ?>"><?= e($sit) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="gd-modal-campo">
            <label for="campoDtaAndamento">Data / Hora do Andamento</label>
            <input type="datetime-local" name="dtaAndamentto" id="campoDtaAndamento" class="gd-input">
          </div>
        </div>

        <div class="gd-modal-campo">
          <label for="campoDescricaoAndamento">Descrição do andamento *</label>
          <textarea name="descricao"
                    id="campoDescricaoAndamento"
                    class="gd-textarea"
                    placeholder="Descreva o andamento dado, providências tomadas ou retorno para o solicitante..."
                    required></textarea>
        </div>
      </div>

      <div class="gd-modal-footer">
        <button type="button" class="gd-btn-cancelar" id="btnCancelarModalAndamento">Cancelar</button>
        <button type="submit" class="gd-btn-salvar" id="btnSalvarAndamento">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Salvar andamento
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal / Popup tipo Timeline com todos os andamentos do chamado -->
<div class="gd-modal-backdrop" id="modalTimelineAndamentos" aria-hidden="true" role="dialog" aria-modal="true">
  <div class="gd-modal">
    <div class="gd-modal-header">
      <h3 class="gd-modal-titulo" id="tituloTimelineModal">
        <i class="ti ti-timeline" aria-hidden="true"></i>
        Timeline de Andamentos
      </h3>
      <button type="button" class="gd-modal-fechar" id="btnFecharModalTimeline" aria-label="Fechar">
        <i class="ti ti-x" aria-hidden="true"></i>
      </button>
    </div>

    <div class="gd-modal-body">
      <div class="gd-resumo-demanda" id="resumoTimelineModal"></div>
      <div id="corpoTimelineModal"></div>
    </div>

    <div class="gd-modal-footer">
      <button type="button" class="gd-btn-pdf" id="btnImprimirTimelinePdf">
        <i class="ti ti-file-type-pdf" aria-hidden="true"></i>Imprimir PDF
      </button>
      <button type="button" class="gd-btn-cancelar" id="btnFecharTimelineRodape">Fechar</button>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.4/dist/jspdf.plugin.autotable.min.js"></script>
<script src="<?= e(assetGerencia('scripts/gerencia_demanda.js')) ?>"></script>