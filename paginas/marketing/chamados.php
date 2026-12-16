<?php
/**
 * PRISMA - Abertura e Visualização de Chamados para o Departamento de Marketing
 * Caminho: /prisma/paginas/marketing/chamados.php
 * Estilos: /prisma/estilos/chamados.css
 * Scripts: /prisma/scripts/chamados.js
 * Tabelas: chamados, profissionais, setores, usuarios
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

if (!function_exists('assetChamados')) {
    function assetChamados(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

/* Identifica o usuário logado na sessão do PRISMA */
$usuarioLogadoId = (int) (
    $_SESSION['usuario_id']
    ?? $_SESSION['id_usuario']
    ?? $_SESSION['user_id']
    ?? 0
);

if ($usuarioLogadoId <= 0) {
    echo '<div class="card"><p class="muted">Sessão inválida ou usuário não autenticado. Faça login novamente para abrir um chamado.</p></div>';
    return;
}

$stmtUsuario = $pdo->prepare("SELECT id, nome FROM usuarios WHERE id = :id LIMIT 1");
$stmtUsuario->execute([':id' => $usuarioLogadoId]);
$usuarioLogado = $stmtUsuario->fetch(PDO::FETCH_ASSOC);

if (!$usuarioLogado) {
    echo '<div class="card"><p class="muted">Usuário logado não encontrado na tabela de usuários.</p></div>';
    return;
}

$frentesValidas = [
    'ARTE'     => ['label' => 'ARTE', 'icone' => 'ti-palette'],
    'FILMAGEM' => ['label' => 'FILMAGEM', 'icone' => 'ti-video'],
    'FOTO'     => ['label' => 'FOTO', 'icone' => 'ti-camera'],
];

$prioridadesValidas = ['BAIXA', 'NORMAL', 'ALTA', 'URGENTE'];

$objetivosValidos = [
    'INFORMAR_ENGAJAR_PAIS' => 'Informar e engajar pais',
    'ENGAJAR_ALUNOS'        => 'Engajar alunos',
    'CAPTACAO_DIVULGACAO'   => 'Captação e divulgação',
    'COMUNICACAO_INTERNA'   => 'Comunicação interna',
];

$canaisDisponiveis = [
    'INSTAGRAM'   => 'Instagram',
    'FACEBOOK'    => 'Facebook',
    'YOUTUBE'     => 'YouTube',
    'SITE_CSSG'   => 'Site CSSG',
    'CLIP_ESCOLA' => 'ClipEscola',
    'WHATSAPP'    => 'WhatsApp',
    'IMPRESSO'    => 'Material Impresso',
    'TV_INTERNA'  => 'TV Interna',
];

/* Helpers de filtro de listagem (data exata de abertura e frente) */
$normalizarDataFiltro = static function (string $raw): string {
    $limpo = trim($raw);
    if ($limpo === '') {
        return '';
    }
    $dt = DateTime::createFromFormat('Y-m-d', $limpo);
    return ($dt && $dt->format('Y-m-d') === $limpo) ? $limpo : '';
};

$normalizarFrenteFiltro = static function (string $raw) use ($frentesValidas): string {
    $limpo = strtoupper(trim($raw));
    return array_key_exists($limpo, $frentesValidas) ? $limpo : '';
};

/* ==========================================================================
   PROCESSAMENTO DA ABERTURA E EXCLUSÃO DE CHAMADO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_chamado'])) {
    $acaoChamado = trim((string) $_POST['acao_chamado']);

    $filtroDataPost   = $normalizarDataFiltro((string) ($_POST['filtro_data'] ?? ($_GET['data'] ?? '')));
    $filtroFrentePost = $normalizarFrenteFiltro((string) ($_POST['filtro_frente'] ?? ($_GET['frente'] ?? '')));
    $paginaPost       = max(1, (int) ($_POST['p'] ?? ($_GET['p'] ?? 1)));

    $montarQueryRetorno = static function (int $pag = 1) use ($filtroDataPost, $filtroFrentePost): array {
        $q = ['pagina' => 'marketing/chamados'];
        if ($filtroDataPost !== '') {
            $q['data'] = $filtroDataPost;
        }
        if ($filtroFrentePost !== '') {
            $q['frente'] = $filtroFrentePost;
        }
        if ($pag > 1) {
            $q['p'] = $pag;
        }
        return $q;
    };

    if ($acaoChamado === 'excluir') {
        try {
            $idExcluir = (int) ($_POST['id'] ?? 0);
            if ($idExcluir <= 0) {
                throw new RuntimeException('Chamado inválido para exclusão.');
            }

            $stmtBusca = $pdo->prepare(
                "SELECT id, solicitante_id, protocolo
                   FROM chamados
                  WHERE id = :id
                  LIMIT 1"
            );
            $stmtBusca->execute([':id' => $idExcluir]);
            $chamadoAlvo = $stmtBusca->fetch(PDO::FETCH_ASSOC);

            if (!$chamadoAlvo) {
                throw new RuntimeException('Chamado não encontrado.');
            }

            if ((int) $chamadoAlvo['solicitante_id'] !== $usuarioLogadoId) {
                throw new RuntimeException('Apenas o usuário que efetuou o chamado pode excluí-lo.');
            }

            $pdo->beginTransaction();
            $stmtDel = $pdo->prepare(
                "DELETE FROM chamados
                  WHERE id = :id AND solicitante_id = :solicitante_id"
            );
            $stmtDel->execute([
                ':id'             => $idExcluir,
                ':solicitante_id' => $usuarioLogadoId,
            ]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Não foi possível excluir o chamado.');
            }
            $pdo->commit();

            $_SESSION['flash_chamados_mkt'] = [
                'tipo'   => 'toast',
                'titulo' => 'Chamado excluído!',
                'texto'  => 'Protocolo ' . ($chamadoAlvo['protocolo'] ?: ('#' . $idExcluir)) . ' removido.'
            ];
        } catch (Throwable $erro) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['flash_chamados_mkt'] = [
                'tipo'   => 'erro',
                'titulo' => 'Erro ao excluir chamado',
                'texto'  => $erro->getMessage()
            ];
        }

        echo '<script>window.location.replace("blank.php?' . http_build_query($montarQueryRetorno($paginaPost)) . '");</script>';
        return;
    }

    if ($acaoChamado === 'abrir') {
        try {
            $setorId        = (int) ($_POST['setor_id'] ?? 0);
            $frente         = strtoupper(trim((string) ($_POST['frente'] ?? '')));
            $profissionalId = (int) ($_POST['profissional_id'] ?? 0);
            $prioridade     = strtoupper(trim((string) ($_POST['prioridade'] ?? 'NORMAL')));
            $objetivo       = strtoupper(trim((string) ($_POST['objetivo'] ?? '')));
            $relato         = trim((string) ($_POST['relato'] ?? ''));
            $prazoEntrega   = trim((string) ($_POST['prazo_entrega'] ?? ''));
            $canaisPost     = $_POST['canais'] ?? [];

            if ($setorId <= 0) {
                throw new RuntimeException('Selecione um setor válido.');
            }

            $checkSetor = $pdo->prepare("SELECT id FROM setores WHERE id = :id AND ativo = 1 LIMIT 1");
            $checkSetor->execute([':id' => $setorId]);
            if (!$checkSetor->fetchColumn()) {
                throw new RuntimeException('O setor selecionado não existe ou está inativo.');
            }

            if (!array_key_exists($frente, $frentesValidas)) {
                throw new RuntimeException('Selecione uma frente válida (ARTE, FILMAGEM ou FOTO).');
            }

            if (!in_array($prioridade, $prioridadesValidas, true)) {
                $prioridade = 'NORMAL';
            }

            if (!array_key_exists($objetivo, $objetivosValidos)) {
                throw new RuntimeException('Selecione o objetivo do chamado.');
            }

            if ($relato === '') {
                throw new RuntimeException('Informe no campo Relato do que se trata o chamado.');
            }

            $profissionalParam = null;
            if ($profissionalId > 0) {
                $checkProf = $pdo->prepare(
                    "SELECT id FROM profissionais
                      WHERE id = :id AND ativo = 1 AND frente = :frente
                      LIMIT 1"
                );
                $checkProf->execute([
                    ':id'     => $profissionalId,
                    ':frente' => $frente,
                ]);
                if (!$checkProf->fetchColumn()) {
                    throw new RuntimeException('O profissional selecionado não está ativo ou não pertence à frente escolhida.');
                }
                $profissionalParam = $profissionalId;
            }

            $prazoParam = null;
            if ($prazoEntrega !== '') {
                $dt = DateTime::createFromFormat('Y-m-d', $prazoEntrega);
                if (!$dt || $dt->format('Y-m-d') !== $prazoEntrega) {
                    throw new RuntimeException('Data do Evento / Entrega inválida.');
                }
                $prazoParam = $prazoEntrega;
            }

            $canaisSelecionados = [];
            if (is_array($canaisPost)) {
                foreach ($canaisPost as $canal) {
                    $canalLimpo = strtoupper(trim((string) $canal));
                    if (array_key_exists($canalLimpo, $canaisDisponiveis) && !in_array($canalLimpo, $canaisSelecionados, true)) {
                        $canaisSelecionados[] = $canalLimpo;
                    }
                }
            }
            $canaisJson = !empty($canaisSelecionados)
                ? json_encode($canaisSelecionados, JSON_UNESCAPED_UNICODE)
                : null;

            $protocolo = 'MKT-' . date('YmdHis') . '-' . random_int(100, 999);

            $pdo->beginTransaction();

            $stmtInsert = $pdo->prepare(
                "INSERT INTO chamados (
                    protocolo,
                    solicitante_id,
                    setor_id,
                    frente,
                    profissional_id,
                    status,
                    prioridade,
                    objetivo,
                    relato,
                    canais,
                    prazo_entrega,
                    prazo_pausado
                ) VALUES (
                    :protocolo,
                    :solicitante_id,
                    :setor_id,
                    :frente,
                    :profissional_id,
                    'ABERTO',
                    :prioridade,
                    :objetivo,
                    :relato,
                    :canais,
                    :prazo_entrega,
                    0
                )"
            );

            $stmtInsert->execute([
                ':protocolo'       => $protocolo,
                ':solicitante_id'  => $usuarioLogadoId,
                ':setor_id'        => $setorId,
                ':frente'          => $frente,
                ':profissional_id' => $profissionalParam,
                ':prioridade'      => $prioridade,
                ':objetivo'        => $objetivo,
                ':relato'          => $relato,
                ':canais'          => $canaisJson,
                ':prazo_entrega'   => $prazoParam,
            ]);

            $pdo->commit();

            $_SESSION['flash_chamados_mkt'] = [
                'tipo'   => 'toast',
                'titulo' => 'Chamado aberto!',
                'texto'  => 'Protocolo ' . $protocolo . ' registrado para o Marketing.'
            ];
        } catch (Throwable $erro) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['flash_chamados_mkt'] = [
                'tipo'   => 'erro',
                'titulo' => 'Erro ao abrir chamado',
                'texto'  => $erro->getMessage()
            ];
        }

        echo '<script>window.location.replace("blank.php?' . http_build_query($montarQueryRetorno(1)) . '");</script>';
        return;
    }
}

/* ==========================================================================
   CONSULTA DE SETORES, PROFISSIONAIS E CHAMADOS (3 POR PÁGINA, 3 POR LINHA)
   ========================================================================== */
$setores = $pdo->query(
    "SELECT id, nome
       FROM setores
      WHERE ativo = 1
      ORDER BY nome ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$profissionais = $pdo->query(
    "SELECT p.id, p.usuario_id, p.frente, u.nome AS usuario_nome
       FROM profissionais p
       INNER JOIN usuarios u ON u.id = p.usuario_id
      WHERE p.ativo = 1
      ORDER BY u.nome ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$filtroData   = $normalizarDataFiltro((string) ($_GET['data'] ?? ''));
$filtroFrente = $normalizarFrenteFiltro((string) ($_GET['frente'] ?? ''));

$whereClauses = [];
$params = [];

if ($filtroData !== '') {
    $whereClauses[] = "DATE(c.data_abertura) = :data_abertura";
    $params[':data_abertura'] = $filtroData;
}

if ($filtroFrente !== '') {
    $whereClauses[] = "c.frente = :frente";
    $params[':frente'] = $filtroFrente;
}

$sqlWhere = !empty($whereClauses) ? (' WHERE ' . implode(' AND ', $whereClauses)) : '';

$por_pagina   = 3;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));

$stmtTotal = $pdo->prepare(
    "SELECT COUNT(*)
       FROM chamados c
       INNER JOIN setores s ON s.id = c.setor_id
       INNER JOIN usuarios u_sol ON u_sol.id = c.solicitante_id
      {$sqlWhere}"
);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$sqlRecentes = "SELECT c.id, c.protocolo, c.solicitante_id, c.frente, c.status, c.prioridade,
                       c.objetivo, c.relato, c.canais, c.prazo_entrega, c.prazo_pausado,
                       c.data_abertura, s.nome AS setor_nome,
                       u_sol.nome AS solicitante_nome,
                       u_prof.nome AS profissional_nome
                  FROM chamados c
                  INNER JOIN setores s ON s.id = c.setor_id
                  INNER JOIN usuarios u_sol ON u_sol.id = c.solicitante_id
                  LEFT JOIN profissionais p ON p.id = c.profissional_id
                  LEFT JOIN usuarios u_prof ON u_prof.id = p.usuario_id
                 {$sqlWhere}
                 ORDER BY c.id DESC
                 LIMIT :limit OFFSET :offset";

$stmtRecentes = $pdo->prepare($sqlRecentes);
foreach ($params as $chave => $valor) {
    $stmtRecentes->bindValue($chave, $valor);
}
$stmtRecentes->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtRecentes->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtRecentes->execute();
$chamadosRecentes = $stmtRecentes->fetchAll(PDO::FETCH_ASSOC);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

$linkPaginaChamados = function (int $p) use ($filtroData, $filtroFrente): string {
    $query = ['pagina' => 'marketing/chamados'];
    if ($filtroData !== '') {
        $query['data'] = $filtroData;
    }
    if ($filtroFrente !== '') {
        $query['frente'] = $filtroFrente;
    }
    if ($p > 1) {
        $query['p'] = $p;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

$renderizarListaChamados = function () use (
    $chamadosRecentes,
    $frentesValidas,
    $objetivosValidos,
    $canaisDisponiveis,
    $usuarioLogadoId,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPaginaChamados,
    $janelaInicio,
    $janelaFim,
    $filtroData,
    $filtroFrente
): void {
    $partesDescricao = ['Todos os chamados'];
    if ($filtroData !== '') {
        $dtExib = DateTime::createFromFormat('Y-m-d', $filtroData);
        $partesDescricao[] = 'data ' . ($dtExib ? $dtExib->format('d/m/Y') : $filtroData);
    }
    if ($filtroFrente !== '') {
        $partesDescricao[] = 'frente ' . $filtroFrente;
    }
    $partesDescricao[] = '3 por linha e por página';
    ?>
    <div class="cham-secao-cabecalho">
      <div>
        <div class="card-title">Chamados para o Marketing</div>
        <div class="card-note"><?= e(implode(' · ', $partesDescricao)) ?></div>
      </div>
      <span class="cham-contador-badge">
        <i class="ti ti-list-check" aria-hidden="true"></i>
        Total: <?= $total_registros ?>
      </span>
    </div>

    <?php if (empty($chamadosRecentes)): ?>
      <div class="alunos-vazio">Nenhum chamado encontrado para o filtro selecionado.</div>
    <?php else: ?>
      <div class="alunos-grid cham-grid" id="gridChamados">
        <?php foreach ($chamadosRecentes as $ch):
            $idChamado = (int) $ch['id'];
            $frenteKey = (string) $ch['frente'];
            $frenteInfo = $frentesValidas[$frenteKey] ?? ['label' => $frenteKey, 'icone' => 'ti-tag'];
            $statusKey = strtolower((string) $ch['status']);
            $prioKey = strtolower((string) $ch['prioridade']);
            $podeExcluir = ((int) $ch['solicitante_id'] === $usuarioLogadoId);

            $relatoPlano = trim((string) preg_replace('/\s+/', ' ', (string) ($ch['relato'] ?? '')));

            $canaisDecodificados = [];
            if (!empty($ch['canais'])) {
                $decoded = json_decode((string) $ch['canais'], true);
                if (is_array($decoded)) {
                    foreach ($decoded as $cCod) {
                        $cUpper = strtoupper((string) $cCod);
                        $canaisDecodificados[] = $canaisDisponiveis[$cUpper] ?? $cUpper;
                    }
                }
            }
        ?>
          <article class="cham-card">
            <div class="cham-card-topo">
              <span class="cham-protocolo">
                <i class="ti ti-hash" aria-hidden="true"></i>
                <?= e($ch['protocolo'] ?: ('#' . $idChamado)) ?>
              </span>
              <span class="cham-tag">
                <i class="ti <?= e($frenteInfo['icone']) ?>" aria-hidden="true"></i>
                <?= e($frenteInfo['label']) ?>
              </span>
            </div>

            <div class="cham-corpo">
              <div class="cham-objetivo-box">
                <i class="ti ti-target-arrow" aria-hidden="true"></i>
                <p class="cham-titulo"><?= e($objetivosValidos[$ch['objetivo']] ?? $ch['objetivo']) ?></p>
              </div>

              <?php if ($relatoPlano !== ''): ?>
                <div class="cham-relato-box">
                  <span class="cham-relato-titulo">
                    <i class="ti ti-file-text" aria-hidden="true"></i>Relato
                  </span>
                  <p class="cham-relato-texto" title="<?= e((string) $ch['relato']) ?>"><?= e($relatoPlano) ?></p>
                </div>
              <?php endif; ?>

              <div class="cham-linha-info">
                <span class="cham-linha-label">
                  <i class="ti ti-user" aria-hidden="true"></i>Solicitante
                </span>
                <span class="cham-linha-valor"><?= e($ch['solicitante_nome']) ?></span>
              </div>

              <div class="cham-linha-info">
                <span class="cham-linha-label">
                  <i class="ti ti-activity" aria-hidden="true"></i>Status
                </span>
                <span class="cham-pill cham-status-<?= e($statusKey) ?>">
                  <?= e(str_replace('_', ' ', (string) $ch['status'])) ?>
                </span>
              </div>

              <div class="cham-linha-info">
                <span class="cham-linha-label">
                  <i class="ti ti-flag" aria-hidden="true"></i>Prioridade
                </span>
                <span class="cham-pill cham-prio-<?= e($prioKey) ?>">
                  <?= e($ch['prioridade']) ?>
                </span>
              </div>

              <div class="cham-linha-info">
                <span class="cham-linha-label">
                  <i class="ti ti-building" aria-hidden="true"></i>Setor
                </span>
                <span class="cham-linha-valor"><?= e($ch['setor_nome']) ?></span>
              </div>

              <div class="cham-linha-info">
                <span class="cham-linha-label">
                  <i class="ti ti-user-check" aria-hidden="true"></i>Profissional
                </span>
                <span class="cham-linha-valor">
                  <?= !empty($ch['profissional_nome']) ? e($ch['profissional_nome']) : 'A definir' ?>
                </span>
              </div>

              <div class="cham-linha-info">
                <span class="cham-linha-label">
                  <i class="ti ti-calendar-event" aria-hidden="true"></i>Data do Evento / Entrega
                </span>
                <span class="cham-linha-valor">
                  <?php if (!empty($ch['prazo_entrega'])): ?>
                    <?= e(date('d/m/Y', strtotime((string) $ch['prazo_entrega']))) ?>
                    <?= !empty($ch['prazo_pausado']) ? ' (Pausado)' : '' ?>
                  <?php else: ?>
                    Não informada
                  <?php endif; ?>
                </span>
              </div>

              <div class="cham-linha-info">
                <span class="cham-linha-label">
                  <i class="ti ti-clock" aria-hidden="true"></i>Abertura
                </span>
                <span class="cham-linha-valor">
                  <?= !empty($ch['data_abertura']) ? e(date('d/m/Y H:i', strtotime((string) $ch['data_abertura']))) : '-' ?>
                </span>
              </div>

              <?php if (!empty($canaisDecodificados)): ?>
                <div class="cham-canais-card">
                  <span class="cham-linha-label">
                    <i class="ti ti-share" aria-hidden="true"></i>Canais
                  </span>
                  <div class="cham-canais-tags">
                    <?php foreach ($canaisDecodificados as $nomeCanalCard): ?>
                      <span class="cham-canal-mini"><?= e($nomeCanalCard) ?></span>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endif; ?>
            </div>

            <?php if ($podeExcluir): ?>
              <div class="cham-card-acoes">
                <button type="button"
                        class="cham-btn-excluir"
                        data-acao="excluir-chamado"
                        data-id="<?= $idChamado ?>"
                        data-protocolo="<?= e($ch['protocolo'] ?: ('#' . $idChamado)) ?>"
                        title="Excluir chamado">
                  <i class="ti ti-trash" aria-hidden="true"></i>Excluir chamado
                </button>
              </div>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos cham-paginacao" aria-label="Paginação de chamados">
        <span class="cham-paginacao-info">
          Exibindo <strong><?= $inicioItem ?>–<?= $fimItem ?></strong> de <strong><?= $total_registros ?></strong>
          · Página <strong><?= $pagina_atual ?></strong>/<strong><?= $total_paginas ?></strong>
        </span>

        <?php if ($total_paginas > 1): ?>
          <ul class="cham-paginacao-lista">
            <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
              <a href="<?= e($linkPaginaChamados(1)) ?>" title="Primeira página" aria-label="Primeira página">
                <i class="ti ti-chevrons-left" aria-hidden="true"></i>
              </a>
            </li>
            <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
              <a href="<?= e($linkPaginaChamados(max(1, $pagina_atual - 1))) ?>" title="Página anterior">
                <i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior
              </a>
            </li>

            <?php for ($i = $janelaInicio; $i <= $janelaFim; $i++): ?>
              <li class="<?= $i === $pagina_atual ? 'active' : '' ?>">
                <a href="<?= e($linkPaginaChamados($i)) ?>" aria-current="<?= $i === $pagina_atual ? 'page' : 'false' ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>

            <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
              <a href="<?= e($linkPaginaChamados(min($total_paginas, $pagina_atual + 1))) ?>" title="Próxima página">
                Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i>
              </a>
            </li>
            <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
              <a href="<?= e($linkPaginaChamados($total_paginas)) ?>" title="Última página" aria-label="Última página">
                <i class="ti ti-chevrons-right" aria-hidden="true"></i>
              </a>
            </li>
          </ul>
        <?php endif; ?>
      </nav>
    <?php endif;
};

/* Resposta AJAX: somente o HTML da listagem e da paginação, em JSON */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    if (ob_get_level() > 0) {
        ob_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    ob_start();
    $renderizarListaChamados();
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

$flash = $_SESSION['flash_chamados_mkt'] ?? null;
unset($_SESSION['flash_chamados_mkt']);
?>

<link rel="stylesheet" href="<?= e(assetChamados('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetChamados('estilos/chamados.css')) ?>">

<?php if ($flash): ?>
<div id="flashChamadoData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<!-- Caminho (Breadcrumb) -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">marketing</span>
  <span class="sep">/</span>
  <span class="atual">chamados</span>
</nav>

<section class="card alunos-card">
  <div class="cham-toolbar">
    <div>
      <div class="card-title">Abrir Chamado — Marketing</div>
      <div class="card-note">Solicitação de arte, filmagem ou fotografia para o Departamento de Marketing</div>
    </div>
    <span class="cham-badge-depto">
      <i class="ti ti-speakerphone" aria-hidden="true"></i>
      Departamento de Marketing
    </span>
  </div>

  <form method="post" id="formAbrirChamado" novalidate>
    <input type="hidden" name="acao_chamado" value="abrir">
    <input type="hidden" name="filtro_data" id="postFiltroData" value="<?= e($filtroData) ?>">
    <input type="hidden" name="filtro_frente" id="postFiltroFrente" value="<?= e($filtroFrente) ?>">
    <input type="hidden" name="p" id="postPaginaAtual" value="<?= (int) $pagina_atual ?>">

    <div class="cham-form-stack">
      <!-- Linha 1: Solicitante, Setor, Frente de Atendimento, Profissional -->
      <div class="cham-linha-4">
        <div class="cham-campo">
          <label for="campoSolicitanteNome">Solicitante (Usuário logado)</label>
          <input type="text"
                 id="campoSolicitanteNome"
                 class="cham-input"
                 value="<?= e($usuarioLogado['nome']) ?> (#<?= (int) $usuarioLogado['id'] ?>)"
                 readonly>
          <span class="cham-ajuda">Gravado automaticamente em <code>solicitante_id</code>.</span>
        </div>

        <div class="cham-campo">
          <label for="campoSetorId">Setor *</label>
          <select name="setor_id" id="campoSetorId" class="cham-select" required>
            <option value="">Selecione o setor...</option>
            <?php foreach ($setores as $setor): ?>
              <option value="<?= (int) $setor['id'] ?>"><?= e($setor['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="cham-campo">
          <label for="campoFrente">Frente de Atendimento *</label>
          <select name="frente" id="campoFrente" class="cham-select" required>
            <option value="">Selecione a frente...</option>
            <option value="ARTE">ARTE</option>
            <option value="FILMAGEM">FILMAGEM</option>
            <option value="FOTO">FOTO</option>
          </select>
        </div>

        <div class="cham-campo">
          <label for="campoProfissionalId">Profissional (opcional)</label>
          <select name="profissional_id" id="campoProfissionalId" class="cham-select">
            <option value="">A definir pelo Marketing</option>
            <?php foreach ($profissionais as $prof): ?>
              <option value="<?= (int) $prof['id'] ?>" data-frente="<?= e($prof['frente']) ?>">
                <?= e($prof['usuario_nome']) ?> (<?= e($prof['frente']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <!-- Linha 2: Objetivo, Prioridade, Data do Evento / Entrega -->
      <div class="cham-linha-3">
        <div class="cham-campo">
          <label for="campoObjetivo">Objetivo *</label>
          <select name="objetivo" id="campoObjetivo" class="cham-select" required>
            <option value="">Selecione o objetivo...</option>
            <?php foreach ($objetivosValidos as $valorObj => $rotuloObj): ?>
              <option value="<?= e($valorObj) ?>"><?= e($rotuloObj) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="cham-campo">
          <label for="campoPrioridade">Prioridade *</label>
          <select name="prioridade" id="campoPrioridade" class="cham-select" required>
            <option value="BAIXA">BAIXA</option>
            <option value="NORMAL" selected>NORMAL</option>
            <option value="ALTA">ALTA</option>
            <option value="URGENTE">URGENTE</option>
          </select>
        </div>

        <div class="cham-campo">
          <label for="campoPrazoEntrega">Data do Evento / Entrega</label>
          <input type="date" name="prazo_entrega" id="campoPrazoEntrega" class="cham-input">
        </div>
      </div>

      <!-- Linha de Relato em toda a extensão horizontal -->
      <div class="cham-linha-relato">
        <div class="cham-campo">
          <label for="campoRelato">Relato *</label>
          <textarea name="relato"
                    id="campoRelato"
                    class="cham-textarea"
                    placeholder="Descreva detalhadamente do que se trata o chamado, contexto, informações necessárias e o que será produzido..."
                    required></textarea>
          <span class="cham-ajuda">Gravado no campo <code>relato</code> (tipo texto).</span>
        </div>
      </div>

      <!-- Linha final: Checkboxes de Canais + botões Limpar e Abrir chamado -->
      <div class="cham-linha-rodape-form">
        <div class="cham-canais-bloco">
          <label>Canais de divulgação</label>
          <div class="cham-canais-lista">
            <?php foreach ($canaisDisponiveis as $codCanal => $nomeCanal): ?>
              <label class="cham-canal-chip">
                <input type="checkbox" name="canais[]" value="<?= e($codCanal) ?>">
                <span><?= e($nomeCanal) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <span class="cham-ajuda">Salvo em formato JSON no campo <code>canais</code>.</span>
        </div>

        <div class="cham-acoes-form">
          <button type="button" class="btn-ghost" id="btnLimparChamado">Limpar</button>
          <button type="submit" class="btn-primary" id="btnAbrirChamado">
            <i class="ti ti-send" aria-hidden="true"></i>Abrir chamado
          </button>
        </div>
      </div>
    </div>
  </form>

  <!-- Formulário oculto para exclusão de chamado do próprio solicitante -->
  <form method="post" id="formExcluirChamado" hidden>
    <input type="hidden" name="acao_chamado" value="excluir">
    <input type="hidden" name="id" id="campoExcluirChamadoId" value="0">
    <input type="hidden" name="filtro_data" id="exclFiltroData" value="<?= e($filtroData) ?>">
    <input type="hidden" name="filtro_frente" id="exclFiltroFrente" value="<?= e($filtroFrente) ?>">
    <input type="hidden" name="p" id="exclPaginaAtual" value="<?= (int) $pagina_atual ?>">
  </form>

  <!-- Barra de filtros por data exata e por frente -->
  <div class="cham-filtros-bar" id="barraFiltrosChamados">
    <div class="cham-filtros-campos">
      <div class="cham-campo">
        <label for="filtroDataChamado">Data exata do chamado</label>
        <input type="date"
               id="filtroDataChamado"
               class="cham-input"
               value="<?= e($filtroData) ?>">
      </div>

      <div class="cham-campo">
        <label for="filtroFrenteChamado">Frente</label>
        <select id="filtroFrenteChamado" class="cham-select">
          <option value="">Todas as frentes</option>
          <option value="ARTE" <?= $filtroFrente === 'ARTE' ? 'selected' : '' ?>>ARTE</option>
          <option value="FILMAGEM" <?= $filtroFrente === 'FILMAGEM' ? 'selected' : '' ?>>FILMAGEM</option>
          <option value="FOTO" <?= $filtroFrente === 'FOTO' ? 'selected' : '' ?>>FOTO</option>
        </select>
      </div>

      <div class="cham-filtros-acoes">
        <button type="button" class="btn-ghost" id="btnLimparFiltrosChamados">
          Limpar filtros
        </button>
      </div>
    </div>
  </div>

  <!-- Listagem paginada: 3 chamados por linha e por página -->
  <div class="cham-secao-recentes" id="areaResultadosChamados">
    <?php $renderizarListaChamados(); ?>
  </div>
</section>

<script src="<?= e(assetChamados('scripts/chamados.js')) ?>"></script>