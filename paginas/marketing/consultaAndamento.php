<?php
/**
 * PRISMA - Consulta de Demandas e Andamentos (Marketing - Somente Leitura)
 * Caminho: /prisma/paginas/marketing/consultaAndamento.php
 * Estilos: /prisma/estilos/consultaAndamento.css
 * Scripts: /prisma/scripts/consultaAndamento.js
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

if (!function_exists('assetConsultaAndamento')) {
    function assetConsultaAndamento(string $caminhoRelativo): string {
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

$frentesValidas = ['ARTE', 'FILMAGEM', 'FOTO'];

$objetivosValidos = [
    'INFORMAR_ENGAJAR_PAIS' => 'Informar e engajar pais',
    'ENGAJAR_ALUNOS'        => 'Engajar alunos',
    'CAPTACAO_DIVULGACAO'   => 'Captação e divulgação',
    'COMUNICACAO_INTERNA'   => 'Comunicação interna',
];

/* Lista de usuários para o filtro "Usuário" */
$stmtListaUsuarios = $pdo->query(
    "SELECT DISTINCT u.id, u.nome
       FROM usuarios u
      WHERE EXISTS (SELECT 1 FROM chamados c_s WHERE c_s.solicitante_id = u.id)
         OR EXISTS (
             SELECT 1 FROM chamados c_p
              INNER JOIN profissionais p_f ON p_f.id = c_p.profissional_id
              WHERE p_f.usuario_id = u.id
         )
         OR EXISTS (SELECT 1 FROM andamentos_chamados a_u WHERE a_u.usuario = u.id)
      ORDER BY u.nome ASC"
);
$listaUsuarios = $stmtListaUsuarios ? $stmtListaUsuarios->fetchAll(PDO::FETCH_ASSOC) : [];

/* ==========================================================================
   FILTROS E CONSULTA PAGINADA (10 CHAMADOS POR PÁGINA - SOMENTE CONSULTA)
   ========================================================================== */
$filtroEncerrados = strtoupper(trim((string) ($_GET['filtro_encerrados'] ?? 'NAO_ENCERRADOS')));
if (!in_array($filtroEncerrados, ['NAO_ENCERRADOS', 'SOMENTE_ENCERRADOS', 'TODOS'], true)) {
    $filtroEncerrados = 'NAO_ENCERRADOS';
}

$filtroFrente = strtoupper(trim((string) ($_GET['frente'] ?? '')));
if (!in_array($filtroFrente, $frentesValidas, true)) {
    $filtroFrente = '';
}

$filtroUsuarioId = (int) ($_GET['usuario'] ?? 0);
$filtroDataAbertura = trim((string) ($_GET['data_abertura'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtroDataAbertura)) {
    $filtroDataAbertura = '';
}

$filtroDemanda = trim((string) ($_GET['demanda'] ?? ''));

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

if ($filtroUsuarioId > 0) {
    $whereClauses[] = "(
        c.solicitante_id = :usuario_id
        OR p.usuario_id = :usuario_id
        OR EXISTS (
            SELECT 1 FROM andamentos_chamados a_usr
             WHERE a_usr.demanda = c.id
               AND a_usr.usuario = :usuario_id
        )
    )";
    $params[':usuario_id'] = $filtroUsuarioId;
}

if ($filtroDataAbertura !== '') {
    $whereClauses[] = "DATE(c.data_abertura) = :data_abertura";
    $params[':data_abertura'] = $filtroDataAbertura;
}

if ($filtroDemanda !== '') {
    $whereClauses[] = "(
        CAST(c.id AS CHAR) LIKE :demanda
        OR c.protocolo LIKE :demanda
        OR c.relato LIKE :demanda
    )";
    $params[':demanda'] = '%' . $filtroDemanda . '%';
}

$sqlWhere = !empty($whereClauses) ? (' WHERE ' . implode(' AND ', $whereClauses)) : '';

$por_pagina   = 10;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));

$sqlCount = "SELECT COUNT(*)
               FROM chamados c
               INNER JOIN setores s ON s.id = c.setor_id
               INNER JOIN usuarios u_sol ON u_sol.id = c.solicitante_id
               LEFT JOIN profissionais p ON p.id = c.profissional_id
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

$linkPaginaConsulta = function (int $p) use (
    $filtroEncerrados,
    $filtroFrente,
    $filtroUsuarioId,
    $filtroDataAbertura,
    $filtroDemanda
): string {
    $query = ['pagina' => 'marketing/consultaAndamento'];
    if ($filtroEncerrados !== 'NAO_ENCERRADOS') {
        $query['filtro_encerrados'] = $filtroEncerrados;
    }
    if ($filtroFrente !== '') {
        $query['frente'] = $filtroFrente;
    }
    if ($filtroUsuarioId > 0) {
        $query['usuario'] = $filtroUsuarioId;
    }
    if ($filtroDataAbertura !== '') {
        $query['data_abertura'] = $filtroDataAbertura;
    }
    if ($filtroDemanda !== '') {
        $query['demanda'] = $filtroDemanda;
    }
    if ($p > 1) {
        $query['p'] = $p;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

$renderizarListagemConsulta = function () use (
    $demandas,
    $timelinesPorDemanda,
    $objetivosValidos,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPaginaConsulta,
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
        <div class="card-title">Consulta de chamados e timeline de andamentos</div>
        <div class="card-note"><?= e($rotuloFiltro) ?> · Somente consulta · 10 chamados por página</div>
      </div>
      <span class="ca-contador-badge">
        <i class="ti ti-list-details" aria-hidden="true"></i>
        Total: <?= $total_registros ?>
      </span>
    </div>

    <?php if (empty($demandas)): ?>
      <div class="alunos-vazio">Nenhum chamado encontrado para os filtros informados.</div>
    <?php else: ?>
      <div class="ca-tabela-wrap">
        <table class="ca-tabela">
          <thead>
            <tr>
              <th>Protocolo / Abertura</th>
              <th>Frente</th>
              <th>Solicitante / Setor</th>
              <th>Demanda / Objetivo</th>
              <th>Prioridade</th>
              <th>Entrega</th>
              <th>Último Andamento</th>
              <th>Timeline</th>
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
                <td class="ca-protocolo-cell">
                  <div><?= e($protocoloExib) ?></div>
                  <div style="font-size:10.5px;color:#64748b;font-weight:500;">
                    <?= !empty($dm['data_abertura']) ? e(date('d/m/Y H:i', strtotime((string) $dm['data_abertura']))) : '—' ?>
                  </div>
                </td>

                <td>
                  <span class="ca-pill ca-sit-em_estudo"><?= e((string) $dm['frente']) ?></span>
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
                    <div class="ca-relato-resumo" title="<?= e((string) $dm['relato']) ?>">
                      <?= e(trim((string) preg_replace('/\s+/', ' ', (string) $dm['relato']))) ?>
                    </div>
                  <?php endif; ?>
                </td>

                <td>
                  <span class="ca-pill ca-prio-<?= e($slugPrio) ?>"><?= e((string) $dm['prioridade']) ?></span>
                </td>

                <td style="white-space:nowrap;">
                  <?= !empty($dm['prazo_entrega']) ? e(date('d/m/Y', strtotime((string) $dm['prazo_entrega']))) : '—' ?>
                </td>

                <td>
                  <span class="ca-pill ca-sit-<?= e($slugSit) ?>"><?= e($situacaoAtual) ?></span>
                  <?php if (!empty($dm['ultima_descricao'])): ?>
                    <div class="ca-ultimo-andamento" style="margin-top:3px;">
                      <strong>
                        <?= !empty($dm['ultima_data']) ? e(date('d/m/Y H:i', strtotime((string) $dm['ultima_data']))) : '' ?>
                      </strong>
                      <span><?= e(trim((string) preg_replace('/\s+/', ' ', (string) $dm['ultima_descricao']))) ?></span>
                    </div>
                  <?php else: ?>
                    <div class="ca-ultimo-andamento" style="margin-top:3px;">Sem andamento</div>
                  <?php endif; ?>
                </td>

                <td>
                  <div class="ca-acoes-cell">
                    <button type="button"
                            class="ca-btn-timeline"
                            data-acao="timeline"
                            data-id="<?= $idDemanda ?>"
                            data-protocolo="<?= e($protocoloExib) ?>"
                            data-frente="<?= e((string) $dm['frente']) ?>"
                            data-setor="<?= e((string) $dm['setor_nome']) ?>"
                            data-solicitante="<?= e((string) $dm['solicitante_nome']) ?>"
                            data-objetivo="<?= e((string) $objetivoLabel) ?>"
                            title="Visualizar timeline de andamentos">
                      <i class="ti ti-timeline" aria-hidden="true"></i>Timeline
                      <span class="ca-timeline-count"><?= $totalAnd ?></span>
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
      <nav class="paginacao-alunos ca-paginacao" aria-label="Paginação de demandas">
        <span class="ca-paginacao-info">
          Exibindo <strong><?= $inicioItem ?>–<?= $fimItem ?></strong> de <strong><?= $total_registros ?></strong> chamados
          · Página <strong><?= $pagina_atual ?></strong> de <strong><?= $total_paginas ?></strong>
        </span>

        <?php if ($total_paginas > 1): ?>
          <ul class="ca-paginacao-lista">
            <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
              <a href="<?= e($linkPaginaConsulta(1)) ?>" title="Primeira página" aria-label="Primeira página">
                <i class="ti ti-chevrons-left" aria-hidden="true"></i>
              </a>
            </li>
            <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
              <a href="<?= e($linkPaginaConsulta(max(1, $pagina_atual - 1))) ?>" title="Página anterior">
                <i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior
              </a>
            </li>

            <?php for ($i = $janelaInicio; $i <= $janelaFim; $i++): ?>
              <li class="<?= $i === $pagina_atual ? 'active' : '' ?>">
                <a href="<?= e($linkPaginaConsulta($i)) ?>" aria-current="<?= $i === $pagina_atual ? 'page' : 'false' ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>

            <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
              <a href="<?= e($linkPaginaConsulta(min($total_paginas, $pagina_atual + 1))) ?>" title="Próxima página">
                Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i>
              </a>
            </li>
            <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
              <a href="<?= e($linkPaginaConsulta($total_paginas)) ?>" title="Última página" aria-label="Última página">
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
    $renderizarListagemConsulta();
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
?>

<link rel="stylesheet" href="<?= e(assetConsultaAndamento('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetConsultaAndamento('estilos/consultaAndamento.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">marketing</span>
  <span class="sep">/</span>
  <span class="atual">consultaAndamento</span>
</nav>

<section class="card alunos-card">
  <div class="ca-toolbar">
    <div>
      <div class="card-title">Consulta de Andamentos — Marketing</div>
      <div class="card-note">Visualização de chamados e linha do tempo de <code>andamentos_chamados</code> (somente consulta)</div>
    </div>
    <span class="ca-badge-depto">
      <i class="ti ti-timeline" aria-hidden="true"></i>
      Consulta de Andamentos
    </span>
  </div>

  <div class="ca-filtros-bar">
    <div class="ca-filtros-campos">
      <div class="ca-campo">
        <label for="filtroUsuario">Usuário</label>
        <select id="filtroUsuario" class="ca-select">
          <option value="">Todos os usuários</option>
          <?php foreach ($listaUsuarios as $usrItem): ?>
            <option value="<?= (int) $usrItem['id'] ?>" <?= $filtroUsuarioId === (int) $usrItem['id'] ? 'selected' : '' ?>>
              <?= e((string) $usrItem['nome']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="ca-campo">
        <label for="filtroDataAbertura">Data de abertura</label>
        <input type="date"
               id="filtroDataAbertura"
               class="ca-input"
               value="<?= e($filtroDataAbertura) ?>">
      </div>

      <div class="ca-campo" style="min-width:220px;flex:1 1 200px;">
        <label for="filtroDemanda">Demanda (Protocolo, ID, Relato)</label>
        <input type="text"
               id="filtroDemanda"
               class="ca-input"
               value="<?= e($filtroDemanda) ?>"
               placeholder="Ex.: MKT-2026... ou palavra-chave">
      </div>

      <div class="ca-campo">
        <label for="filtroEncerrados">Status / Encerrados</label>
        <select id="filtroEncerrados" class="ca-select">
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

      <div class="ca-campo">
        <label for="filtroFrente">Frente</label>
        <select id="filtroFrente" class="ca-select">
          <option value="">Todas as frentes</option>
          <option value="ARTE" <?= $filtroFrente === 'ARTE' ? 'selected' : '' ?>>ARTE</option>
          <option value="FILMAGEM" <?= $filtroFrente === 'FILMAGEM' ? 'selected' : '' ?>>FILMAGEM</option>
          <option value="FOTO" <?= $filtroFrente === 'FOTO' ? 'selected' : '' ?>>FOTO</option>
        </select>
      </div>

      <div class="ca-campo" style="min-width:auto;">
        <label aria-hidden="true"> </label>
        <button type="button" class="btn-ghost" id="btnLimparFiltros" style="height:36px;">
          Limpar filtros
        </button>
      </div>
    </div>
  </div>

  <div id="areaResultadosConsultaAndamento">
    <?php $renderizarListagemConsulta(); ?>
  </div>
</section>

<!-- Modal / Popup tipo Timeline com todos os andamentos do chamado -->
<div class="ca-modal-backdrop" id="modalTimelineAndamentos" aria-hidden="true" role="dialog" aria-modal="true">
  <div class="ca-modal">
    <div class="ca-modal-header">
      <h3 class="ca-modal-titulo" id="tituloTimelineModal">
        <i class="ti ti-timeline" aria-hidden="true"></i>
        Timeline de Andamentos
      </h3>
      <button type="button" class="ca-modal-fechar" id="btnFecharModalTimeline" aria-label="Fechar">
        <i class="ti ti-x" aria-hidden="true"></i>
      </button>
    </div>

    <div class="ca-modal-body">
      <div class="ca-resumo-demanda" id="resumoTimelineModal"></div>
      <div id="corpoTimelineModal"></div>
    </div>

    <div class="ca-modal-footer">
      <button type="button" class="ca-btn-pdf" id="btnImprimirTimelinePdf">
        <i class="ti ti-file-type-pdf" aria-hidden="true"></i>Imprimir PDF
      </button>
      <button type="button" class="ca-btn-cancelar" id="btnFecharTimelineRodape">Fechar</button>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.4/dist/jspdf.plugin.autotable.min.js"></script>
<script src="<?= e(assetConsultaAndamento('scripts/consultaAndamento.js')) ?>"></script>