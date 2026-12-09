<?php
/**
 * PRISMA - Gerenciamento de Conteúdos Previstos
 * Caminho: /prisma/paginas/diario/previstos.php (blank.php?pagina=diario/previstos)
 * Estilos: /prisma/estilos/previstos.css
 * Scripts: /prisma/scripts/previstos.js
 * Tabela: previstos (id, Ano, Periodo, Disciplina, Serie, Professor, Conteudo)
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

if (!function_exists('assetPrevistos')) {
    function assetPrevistos(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('previstosIdUsuarioLogado')) {
    /** Id do usuário logado, lido da sessão (aceita as chaves mais comuns). */
    function previstosIdUsuarioLogado(): int {
        foreach (['id', 'usuario_id', 'id_usuario', 'user_id', 'usuario_logado_id', 'uid'] as $chave) {
            if (isset($_SESSION[$chave]) && is_numeric($_SESSION[$chave]) && (int) $_SESSION[$chave] > 0) {
                return (int) $_SESSION[$chave];
            }
        }
        foreach (['usuario', 'user', 'usuario_logado', 'login'] as $chave) {
            if (isset($_SESSION[$chave]) && is_array($_SESSION[$chave])) {
                foreach (['id', 'usuario_id', 'id_usuario'] as $sub) {
                    if (isset($_SESSION[$chave][$sub]) && is_numeric($_SESSION[$chave][$sub]) && (int) $_SESSION[$chave][$sub] > 0) {
                        return (int) $_SESSION[$chave][$sub];
                    }
                }
            }
        }
        return 0;
    }
}

if (!function_exists('previstosUsuarioEhProfessor')) {
    /** Professor = usuarios.cargo -> funcoes.id, com funcoes.cargo contendo "professor". */
    function previstosUsuarioEhProfessor(PDO $pdo, int $usuarioId): bool {
        if ($usuarioId <= 0) {
            return false;
        }
        try {
            $stmt = $pdo->prepare(
                "SELECT f.cargo
                   FROM usuarios u
              LEFT JOIN funcoes f ON f.id = u.cargo
                  WHERE u.id = :id
                  LIMIT 1"
            );
            $stmt->execute([':id' => $usuarioId]);
            $cargo = (string) ($stmt->fetchColumn() ?: '');
            return $cargo !== '' && stripos($cargo, 'professor') !== false;
        } catch (Throwable $erro) {
            error_log('previstos: falha ao identificar usuário logado - ' . $erro->getMessage());
            return false;
        }
    }
}

if (!function_exists('previstosListarProfessores')) {
    /** Todos os usuários cujo cargo (tabela funcoes) é professor. */
    function previstosListarProfessores(PDO $pdo): array {
        try {
            return $pdo->query(
                "SELECT u.id, u.nome
                   FROM usuarios u
             INNER JOIN funcoes f ON f.id = u.cargo
                  WHERE LOWER(f.cargo) LIKE '%professor%'
                  ORDER BY u.nome ASC, u.id ASC"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $erro) {
            error_log('previstos: falha ao listar professores - ' . $erro->getMessage());
            return [];
        }
    }
}

$professor_logado_id = previstosIdUsuarioLogado();
$ano_padrao          = (int) date('Y');

/* Usuário logado é professor? Professor vê só os próprios dados; os demais escolhem o professor. */
$logado_eh_professor = previstosUsuarioEhProfessor($pdo, $professor_logado_id);
$professores_lista   = $logado_eh_professor ? [] : previstosListarProfessores($pdo);
$ids_professores     = array_map('intval', array_column($professores_lista, 'id'));

$filtro_professor = $logado_eh_professor
    ? $professor_logado_id
    : max(0, (int) ($_GET['filtro_professor'] ?? 0));
if (!$logado_eh_professor && $filtro_professor > 0 && !in_array($filtro_professor, $ids_professores, true)) {
    $filtro_professor = 0;
}

/* Professor cujos dados estão sendo vistos/gravados (0 = todos, só para quem não é professor) */
$professor_alvo_id = $filtro_professor;

$filtro_ano        = max(0, (int) ($_GET['filtro_ano'] ?? $ano_padrao));
if ($filtro_ano <= 0) {
    $filtro_ano = $ano_padrao;
}
$filtro_celula     = max(0, (int) ($_GET['filtro_celula'] ?? 0));
$filtro_serie      = max(0, (int) ($_GET['filtro_serie'] ?? 0));
$filtro_periodo    = max(0, (int) ($_GET['filtro_periodo'] ?? 0));
$filtro_disciplina = max(0, (int) ($_GET['filtro_disciplina'] ?? 0));

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_previsto'])) {
    $acao = trim((string) ($_POST['acao_previsto'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($professor_logado_id <= 0) {
            throw new RuntimeException('Sessão do professor não identificada.');
        }
        if ($professor_alvo_id <= 0) {
            throw new RuntimeException('Selecione o professor nos filtros antes de gravar ou excluir.');
        }

        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Registro inválido para exclusão.');
            }

            $stmtVal = $pdo->prepare("SELECT id FROM previstos WHERE id = :id AND Professor = :prof_id LIMIT 1");
            $stmtVal->execute([
                ':id'      => $id,
                ':prof_id' => $professor_alvo_id
            ]);
            if (!$stmtVal->fetch()) {
                throw new RuntimeException('Você não tem permissão para excluir este registro ou ele não existe.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM previstos WHERE id = :id AND Professor = :prof_id");
            $stmtDel->execute([
                ':id'      => $id,
                ':prof_id' => $professor_alvo_id
            ]);

            $_SESSION['flash_previstos'] = [
                'tipo'   => 'excluido',
                'titulo' => 'Excluído!',
                'texto'  => 'Conteúdo previsto excluído com sucesso!'
            ];
        } else {
            $anoVal      = (int) ($_POST['ano'] ?? $filtro_ano);
            $conteudoVal = trim((string) ($_POST['conteudo'] ?? ''));

            if ($filtro_celula <= 0 || $filtro_serie <= 0 || $filtro_periodo <= 0 || $filtro_disciplina <= 0) {
                throw new RuntimeException('Selecione Ano, Célula, Série, Período e Disciplina nos filtros antes de gravar.');
            }

            if ($anoVal < 2000 || $anoVal > 2100) {
                throw new RuntimeException('Informe um ano letivo válido.');
            }

            if ($conteudoVal === '') {
                throw new RuntimeException('Informe o conteúdo previsto.');
            }

            $pdo->beginTransaction();

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM previstos WHERE id = :id AND Professor = :prof_id LIMIT 1");
                $check->execute([
                    ':id'      => $id,
                    ':prof_id' => $professor_alvo_id
                ]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Conteúdo previsto não encontrado para alteração.');
                }

                $stmtUp = $pdo->prepare(
                    "UPDATE previstos
                        SET Ano = :ano,
                            Periodo = :periodo,
                            Disciplina = :disciplina,
                            Serie = :serie,
                            Conteudo = :conteudo
                      WHERE id = :id AND Professor = :professor"
                );
                $stmtUp->execute([
                    ':ano'        => $anoVal,
                    ':periodo'    => $filtro_periodo,
                    ':disciplina' => $filtro_disciplina,
                    ':serie'      => $filtro_serie,
                    ':conteudo'   => $conteudoVal,
                    ':id'         => $id,
                    ':professor'  => $professor_alvo_id
                ]);

                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Conteúdo previsto alterado com sucesso!';
            } else {
                $stmtIns = $pdo->prepare(
                    "INSERT INTO previstos (Ano, Periodo, Disciplina, Serie, Professor, Conteudo)
                     VALUES (:ano, :periodo, :disciplina, :serie, :professor, :conteudo)"
                );
                $stmtIns->execute([
                    ':ano'        => $anoVal,
                    ':periodo'    => $filtro_periodo,
                    ':disciplina' => $filtro_disciplina,
                    ':serie'      => $filtro_serie,
                    ':professor'  => $professor_alvo_id,
                    ':conteudo'   => $conteudoVal
                ]);

                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Conteúdo previsto inserido com sucesso!';
            }

            $pdo->commit();
            $filtro_ano = $anoVal;

            $_SESSION['flash_previstos'] = [
                'tipo'   => 'toast',
                'titulo' => $tituloMsg,
                'texto'  => $textoMsg
            ];
        }
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash_previstos'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $erro->getMessage()
        ];
    }

    $queryRedirect = ['pagina' => 'diario/previstos'];
    if ($filtro_ano > 0)        $queryRedirect['filtro_ano']        = $filtro_ano;
    if ($filtro_celula > 0)     $queryRedirect['filtro_celula']     = $filtro_celula;
    if ($filtro_serie > 0)      $queryRedirect['filtro_serie']      = $filtro_serie;
    if ($filtro_periodo > 0)    $queryRedirect['filtro_periodo']    = $filtro_periodo;
    if ($filtro_disciplina > 0) $queryRedirect['filtro_disciplina'] = $filtro_disciplina;
    if (!$logado_eh_professor && $filtro_professor > 0) $queryRedirect['filtro_professor'] = $filtro_professor;
    if (!empty($_GET['p']) && (int) $_GET['p'] > 1) {
        $queryRedirect['p'] = (int) $_GET['p'];
    }
    $urlDestino = 'blank.php?' . http_build_query($queryRedirect);

    if (!headers_sent()) {
        header('Location: ' . $urlDestino);
        exit;
    }

    echo '<script>window.location.replace(' . json_encode($urlDestino, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ');</script>';
    return;
}

/* ==========================================================================
   CONSULTA EM CASCATA, FILTROS E PAGINAÇÃO
   ========================================================================== */
$por_pagina      = 8;
$pagina_atual    = max(1, (int) ($_GET['p'] ?? 1));
$total_registros = 0;
$total_paginas   = 1;

$previstos_lista   = [];
$anos_lista        = [];
$celulas_lista     = [];
$series_lista      = [];
$periodos_lista    = [];
$disciplinas_lista = [];

if ($professor_logado_id > 0) {
    $anosMap = [$ano_padrao => $ano_padrao, $filtro_ano => $filtro_ano];

    $stmtAnosPer = $pdo->query("SELECT DISTINCT ano FROM periodos WHERE ano IS NOT NULL AND ano > 0 ORDER BY ano DESC");
    foreach ($stmtAnosPer->fetchAll(PDO::FETCH_COLUMN) as $aItem) {
        $aInt = (int) $aItem;
        if ($aInt > 0) $anosMap[$aInt] = $aInt;
    }

    if ($professor_alvo_id > 0) {
        $stmtAnosPrev = $pdo->prepare("SELECT DISTINCT Ano FROM previstos WHERE Professor = :prof_id AND Ano IS NOT NULL AND Ano > 0 ORDER BY Ano DESC");
        $stmtAnosPrev->execute([':prof_id' => $professor_alvo_id]);
    } else {
        $stmtAnosPrev = $pdo->query("SELECT DISTINCT Ano FROM previstos WHERE Ano IS NOT NULL AND Ano > 0 ORDER BY Ano DESC");
    }
    foreach ($stmtAnosPrev->fetchAll(PDO::FETCH_COLUMN) as $aItem) {
        $aInt = (int) $aItem;
        if ($aInt > 0) $anosMap[$aInt] = $aInt;
    }

    krsort($anosMap);
    $anos_lista = array_values($anosMap);

    $celulas_lista = $pdo->query("SELECT id, descricao FROM celulas ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);

    if ($filtro_celula > 0) {
        $stmtSer = $pdo->prepare("SELECT id, descricao FROM series WHERE celula = :celula_id ORDER BY descricao ASC");
        $stmtSer->execute([':celula_id' => $filtro_celula]);
        $series_lista = $stmtSer->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $series_lista = $pdo->query("SELECT id, descricao FROM series ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    $sqlPer = "SELECT DISTINCT p.id, p.descricao, p.sigla, p.ano
               FROM periodos p
               INNER JOIN sala_disc_prof sdp ON sdp.periodo = p.id
               WHERE p.ano = :ano_filtro";
    $paramsPer = [':ano_filtro' => $filtro_ano];
    if ($professor_alvo_id > 0) {
        $sqlPer .= " AND sdp.professor = :prof_id";
        $paramsPer[':prof_id'] = $professor_alvo_id;
    }
    $sqlPer .= " ORDER BY p.ano DESC, p.id DESC";
    $stmtPer = $pdo->prepare($sqlPer);
    $stmtPer->execute($paramsPer);
    $periodos_lista = $stmtPer->fetchAll(PDO::FETCH_ASSOC);
    if (empty($periodos_lista)) {
        $stmtPerFallback = $pdo->prepare("SELECT id, descricao, sigla, ano FROM periodos WHERE ano = :ano_filtro ORDER BY ano DESC, id DESC");
        $stmtPerFallback->execute([':ano_filtro' => $filtro_ano]);
        $periodos_lista = $stmtPerFallback->fetchAll(PDO::FETCH_ASSOC);
    }

    $sqlDisc = "SELECT DISTINCT d.id, d.nome
                FROM sala_disc_prof sdp
                INNER JOIN disciplinas d ON sdp.disciplina = d.id
                INNER JOIN salas s ON sdp.sala = s.id
                INNER JOIN periodos p ON sdp.periodo = p.id
                WHERE p.ano = :ano_filtro";
    $paramsDisc = [':ano_filtro' => $filtro_ano];
    if ($professor_alvo_id > 0) {
        $sqlDisc .= " AND sdp.professor = :prof_id";
        $paramsDisc[':prof_id'] = $professor_alvo_id;
    }
    if ($filtro_periodo > 0) {
        $sqlDisc .= " AND sdp.periodo = :periodo_id";
        $paramsDisc[':periodo_id'] = $filtro_periodo;
    }
    if ($filtro_celula > 0) {
        $sqlDisc .= " AND s.celula = :celula_id";
        $paramsDisc[':celula_id'] = $filtro_celula;
    }
    $sqlDisc .= " ORDER BY d.nome ASC";
    $stmtDisc = $pdo->prepare($sqlDisc);
    $stmtDisc->execute($paramsDisc);
    $disciplinas_lista = $stmtDisc->fetchAll(PDO::FETCH_ASSOC);
    if (empty($disciplinas_lista)) {
        $disciplinas_lista = $pdo->query("SELECT id, nome FROM disciplinas ORDER BY nome ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    $whereSql = "WHERE pr.Ano = :ano_filtro";
    $paramsFiltro = [':ano_filtro' => $filtro_ano];

    if ($professor_alvo_id > 0) {
        $whereSql .= " AND pr.Professor = :prof_logado";
        $paramsFiltro[':prof_logado'] = $professor_alvo_id;
    }

    if ($filtro_periodo > 0) {
        $whereSql .= " AND pr.Periodo = :periodo_filtro";
        $paramsFiltro[':periodo_filtro'] = $filtro_periodo;
    }
    if ($filtro_disciplina > 0) {
        $whereSql .= " AND pr.Disciplina = :disc_filtro";
        $paramsFiltro[':disc_filtro'] = $filtro_disciplina;
    }
    if ($filtro_serie > 0) {
        $whereSql .= " AND pr.Serie = :serie_filtro";
        $paramsFiltro[':serie_filtro'] = $filtro_serie;
    }
    if ($filtro_celula > 0) {
        $whereSql .= " AND s.celula = :celula_filtro";
        $paramsFiltro[':celula_filtro'] = $filtro_celula;
    }

    $stmtCount = $pdo->prepare(
        "SELECT COUNT(DISTINCT pr.id)
           FROM previstos pr
           INNER JOIN series s ON pr.Serie = s.id
           INNER JOIN disciplinas d ON pr.Disciplina = d.id
           INNER JOIN periodos p ON pr.Periodo = p.id
           {$whereSql}"
    );
    $stmtCount->execute($paramsFiltro);
    $total_registros = (int) $stmtCount->fetchColumn();

    $total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
    $pagina_atual  = min($pagina_atual, $total_paginas);
    $offset        = ($pagina_atual - 1) * $por_pagina;

    $stmtList = $pdo->prepare(
        "SELECT pr.*,
                p.descricao AS periodo_desc, p.sigla AS periodo_sigla, p.ano AS periodo_ano,
                d.nome AS disciplina_nome,
                s.descricao AS serie_desc, c.descricao AS celula_desc,
                u.nome AS professor_nome
           FROM previstos pr
           LEFT JOIN usuarios u ON u.id = pr.Professor
           INNER JOIN series s ON pr.Serie = s.id
           LEFT JOIN celulas c ON s.celula = c.id
           INNER JOIN disciplinas d ON pr.Disciplina = d.id
           INNER JOIN periodos p ON pr.Periodo = p.id
           {$whereSql}
          ORDER BY pr.id DESC
          LIMIT :limit OFFSET :offset"
    );
    foreach ($paramsFiltro as $key => $val) {
        $stmtList->bindValue($key, $val);
    }
    $stmtList->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
    $stmtList->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmtList->execute();
    $previstos_lista = $stmtList->fetchAll(PDO::FETCH_ASSOC);
}

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

$linkPagina = function (int $p) use ($filtro_ano, $filtro_celula, $filtro_serie, $filtro_periodo, $filtro_disciplina, $filtro_professor, $logado_eh_professor): string {
    $query = ['pagina' => 'diario/previstos', 'p' => $p];
    if ($filtro_ano > 0)        $query['filtro_ano']        = $filtro_ano;
    if ($filtro_celula > 0)     $query['filtro_celula']     = $filtro_celula;
    if ($filtro_serie > 0)      $query['filtro_serie']      = $filtro_serie;
    if ($filtro_periodo > 0)    $query['filtro_periodo']    = $filtro_periodo;
    if ($filtro_disciplina > 0) $query['filtro_disciplina'] = $filtro_disciplina;
    if (!$logado_eh_professor && $filtro_professor > 0) $query['filtro_professor'] = $filtro_professor;
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

$renderizarGradePrevistos = function () use (
    $previstos_lista,
    $filtro_ano,
    $ano_padrao,
    $filtro_celula,
    $filtro_serie,
    $filtro_periodo,
    $filtro_disciplina,
    $filtro_professor,
    $logado_eh_professor,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPagina,
    $janelaInicio,
    $janelaFim
): void {
    $temFiltro = ($filtro_ano !== $ano_padrao || $filtro_celula > 0 || $filtro_serie > 0 || $filtro_periodo > 0 || $filtro_disciplina > 0 || (!$logado_eh_professor && $filtro_professor > 0));
    if (empty($previstos_lista)): ?>
      <div class="alunos-vazio">
        <?= $temFiltro
            ? 'Nenhum conteúdo previsto encontrado para os filtros selecionados no ano ' . (int) $filtro_ano . '.'
            : 'Nenhum conteúdo previsto cadastrado para o ano ' . (int) $filtro_ano . '.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid prev-grid" id="gridPrevistos">
        <?php foreach ($previstos_lista as $rowBruto):
            /* O PDO devolve os nomes das colunas exatamente como existem no banco
               (ex.: "conteudo", "ano"); normaliza para minúsculas para não depender do caso. */
            $row         = array_change_key_case($rowBruto, CASE_LOWER);
            $idPrev      = (int) ($row['id'] ?? 0);
            $anoPrev     = (int) ($row['ano'] ?? $row['periodo_ano'] ?? $filtro_ano);
            $conteudoStr = (string) ($row['conteudo'] ?? '');
            $discNome    = (string) ($row['disciplina_nome'] ?? '');
            $serieDesc   = (string) ($row['serie_desc'] ?? '');
            $perSigla    = (string) ($row['periodo_sigla'] ?? '');
            $profNomeCard = trim((string) ($row['professor_nome'] ?? ''));
            $resumoLabel = mb_strimwidth($conteudoStr, 0, 50, '...');
        ?>
          <article class="aluno-card prev-card">
            <div class="prev-card-topo">
              <span class="prev-id-badge">Registro: <?= $idPrev ?></span>
              <span class="prev-tag">
                <i class="ti ti-book" aria-hidden="true"></i>
                Previsto
              </span>
            </div>

            <div class="prev-corpo">
              <p class="prev-conteudo"><?= nl2br(e($conteudoStr)) ?></p>
              <p class="prev-detalhes"><?= e($serieDesc) ?> · <?= e($discNome) ?></p>
              <p class="prev-detalhes"><?= e($perSigla) ?> · Ano: <?= $anoPrev ?></p>
              <?php if (!$logado_eh_professor && $profNomeCard !== ''): ?>
                <p class="prev-detalhes">Professor: <?= e($profNomeCard) ?></p>
              <?php endif; ?>
            </div>

            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações do conteúdo previsto">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idPrev ?>"
                      data-ano="<?= $anoPrev ?>"
                      data-conteudo="<?= e($conteudoStr) ?>"
                      title="Alterar conteúdo previsto" aria-label="Alterar conteúdo previsto">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idPrev ?>"
                      data-descricao="<?= e($resumoLabel) ?>"
                      title="Excluir conteúdo previsto" aria-label="Excluir conteúdo previsto">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de conteúdos previstos">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> previstos
          · Página <strong><?= $pagina_atual ?></strong> de <strong><?= $total_paginas ?></strong>
        </span>

        <?php if ($total_paginas > 1): ?>
          <ul>
            <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
              <a href="<?= e($linkPagina(1)) ?>" title="Primeira página" aria-label="Primeira página">
                <i class="ti ti-chevrons-left" aria-hidden="true"></i>
              </a>
            </li>
            <li class="<?= $pagina_atual <= 1 ? 'disabled' : '' ?>">
              <a href="<?= e($linkPagina(max(1, $pagina_atual - 1))) ?>" title="Página anterior">
                <i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior
              </a>
            </li>

            <?php for ($i = $janelaInicio; $i <= $janelaFim; $i++): ?>
              <li class="<?= $i === $pagina_atual ? 'active' : '' ?>">
                <a href="<?= e($linkPagina($i)) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>

            <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
              <a href="<?= e($linkPagina(min($total_paginas, $pagina_atual + 1))) ?>" title="Próxima página">
                Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i>
              </a>
            </li>
            <li class="<?= $pagina_atual >= $total_paginas ? 'disabled' : '' ?>">
              <a href="<?= e($linkPagina($total_paginas)) ?>" title="Última página" aria-label="Última página">
                <i class="ti ti-chevrons-right" aria-hidden="true"></i>
              </a>
            </li>
          </ul>
        <?php endif; ?>
      </nav>
    <?php endif;
};

/* Resposta AJAX: grade, paginação e opções atualizadas da cascata em JSON */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    ob_start();
    $renderizarGradePrevistos();
    $htmlGrade = (string) ob_get_clean();

    $opcoesCascata = [
        'series' => array_map(function ($s) {
            return ['id' => (int) $s['id'], 'label' => (string) $s['descricao']];
        }, $series_lista),
        'periodos' => array_map(function ($p) {
            return ['id' => (int) $p['id'], 'label' => (string) ($p['sigla'] . ' - ' . $p['descricao'] . ' (' . $p['ano'] . ')')];
        }, $periodos_lista),
        'disciplinas' => array_map(function ($d) {
            return ['id' => (int) $d['id'], 'label' => (string) $d['nome']];
        }, $disciplinas_lista)
    ];

    echo json_encode([
        'sucesso'         => true,
        'html'            => $htmlGrade,
        'opcoes'          => $opcoesCascata,
        'total_registros' => $total_registros,
        'pagina_atual'    => $pagina_atual,
        'total_paginas'   => $total_paginas,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$flash = $_SESSION['flash_previstos'] ?? null;
unset($_SESSION['flash_previstos']);

$paramsForm = ['pagina' => 'diario/previstos'];
if ($filtro_ano > 0)        $paramsForm['filtro_ano']        = $filtro_ano;
if ($filtro_celula > 0)     $paramsForm['filtro_celula']     = $filtro_celula;
if ($filtro_serie > 0)      $paramsForm['filtro_serie']      = $filtro_serie;
if ($filtro_periodo > 0)    $paramsForm['filtro_periodo']    = $filtro_periodo;
if ($filtro_disciplina > 0) $paramsForm['filtro_disciplina'] = $filtro_disciplina;
if (!$logado_eh_professor && $filtro_professor > 0) $paramsForm['filtro_professor'] = $filtro_professor;
$actionFormModal = 'blank.php?' . http_build_query($paramsForm);
?>

<link rel="stylesheet" href="<?= e(assetPrevistos('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetPrevistos('estilos/previstos.css')) ?>">

<?php if ($flash): ?>
<div id="flashPrevistoData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<!-- Caminho (Breadcrumb) -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">previstos</span>
</nav>

<section class="card alunos-card">
  <!-- Título em uma linha + duas linhas completas de parâmetros e ações -->
  <div class="prev-toolbar<?= $logado_eh_professor ? '' : ' prev-toolbar-com-prof' ?>">
    <div class="prev-toolbar-titulo">
      <div class="card-title">Conteúdos Previstos</div>
      <div class="card-note" id="subtituloAnoPrevisto">Planejamento de aulas · Ano <?= (int) $filtro_ano ?></div>
    </div>

    <form method="get" action="blank.php" class="prev-busca-form" id="formFiltroPrevistos">
      <input type="hidden" name="pagina" value="diario/previstos">

      <div class="prev-filtros-linha prev-filtros-linha-superior">
        <?php if (!$logado_eh_professor): ?>
        <!-- Dropdown excedente: só para quem NÃO é professor (professores = usuarios.cargo -> funcoes) -->
        <label class="prev-select-campo prev-select-prof">
          <i class="ti ti-user" aria-hidden="true"></i>
          <select name="filtro_professor" id="selectProfessorPrevisto" aria-label="Filtrar por professor">
            <option value="">-- Professor --</option>
            <?php foreach ($professores_lista as $profOp):
                $profOpId = (int) $profOp['id'];
            ?>
              <option value="<?= $profOpId ?>" <?= $profOpId === $filtro_professor ? 'selected' : '' ?>>
                <?= e(trim((string) $profOp['nome'])) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php endif; ?>

        <label class="prev-select-campo prev-select-ano">
          <i class="ti ti-calendar" aria-hidden="true"></i>
          <select name="filtro_ano" id="selectAnoPrevisto" data-ano-padrao="<?= $ano_padrao ?>" aria-label="Filtrar por ano">
            <?php foreach ($anos_lista as $anoItem):
                $anoInt = (int) $anoItem;
            ?>
              <option value="<?= $anoInt ?>" <?= $anoInt === $filtro_ano ? 'selected' : '' ?>>
                <?= $anoInt ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="prev-select-campo prev-select-celula">
          <i class="ti ti-layout-grid" aria-hidden="true"></i>
          <select name="filtro_celula" id="selectCelulaPrevisto" aria-label="Filtrar por célula">
            <option value="">-- Célula --</option>
            <?php foreach ($celulas_lista as $cel):
                $celId = (int) $cel['id'];
            ?>
              <option value="<?= $celId ?>" <?= $celId === $filtro_celula ? 'selected' : '' ?>>
                <?= e($cel['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>

      <div class="prev-filtros-linha prev-filtros-linha-inferior">
        <label class="prev-select-campo">
          <i class="ti ti-school" aria-hidden="true"></i>
          <select name="filtro_serie" id="selectSeriePrevisto" aria-label="Filtrar por série">
            <option value="">-- Série --</option>
            <?php foreach ($series_lista as $ser):
                $serId = (int) $ser['id'];
            ?>
              <option value="<?= $serId ?>" <?= $serId === $filtro_serie ? 'selected' : '' ?>>
                <?= e($ser['descricao']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="prev-select-campo">
          <i class="ti ti-calendar-event" aria-hidden="true"></i>
          <select name="filtro_periodo" id="selectPeriodoPrevisto" aria-label="Filtrar por período">
            <option value="">-- Período --</option>
            <?php foreach ($periodos_lista as $per):
                $perId = (int) $per['id'];
            ?>
              <option value="<?= $perId ?>" <?= $perId === $filtro_periodo ? 'selected' : '' ?>>
                <?= e($per['sigla'] . ' - ' . $per['descricao'] . ' (' . $per['ano'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="prev-select-campo">
          <i class="ti ti-book-2" aria-hidden="true"></i>
          <select name="filtro_disciplina" id="selectDisciplinaPrevisto" aria-label="Filtrar por disciplina">
            <option value="">-- Disciplina --</option>
            <?php foreach ($disciplinas_lista as $disc):
                $discId = (int) $disc['id'];
            ?>
              <option value="<?= $discId ?>" <?= $discId === $filtro_disciplina ? 'selected' : '' ?>>
                <?= e($disc['nome']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <?php if ($filtro_ano !== $ano_padrao || $filtro_celula > 0 || $filtro_serie > 0 || $filtro_periodo > 0 || $filtro_disciplina > 0 || (!$logado_eh_professor && $filtro_professor > 0)): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/previstos">Limpar</a>
        <?php endif; ?>

        <button type="button" class="btn-primary" id="btnNovoPrevisto">
          <i class="ti ti-plus" aria-hidden="true"></i>Novo previsto
        </button>
      </div>
    </form>
  </div>

  <div id="areaResultadosPrevistos">
    <?php $renderizarGradePrevistos(); ?>
  </div>
</section>

<!-- Formulário oculto para exclusão -->
<form method="post" id="formExcluirPrevisto" action="<?= e($actionFormModal) ?>" hidden>
  <input type="hidden" name="acao_previsto" value="excluir">
  <input type="hidden" name="id" id="campoExcluirPrevistoId" value="0">
</form>

<!-- Modal de inserção / alteração de conteúdo previsto (padrão PRISMA) -->
<div class="aluno-overlay" id="modalPrevisto" role="dialog" aria-modal="true" aria-labelledby="modalPrevistoTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formPrevisto" action="<?= e($actionFormModal) ?>" novalidate>
      <input type="hidden" name="acao_previsto" id="campoAcaoPrevisto" value="inserir">
      <input type="hidden" name="id" id="campoIdPrevisto" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-book" aria-hidden="true"></i>
          <span id="modalPrevistoTitulo">Novo conteúdo previsto</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="prev-aviso-box">
          <i class="ti ti-info-circle" aria-hidden="true"></i>
          <span>O conteúdo será vinculado ao <?= $logado_eh_professor ? '' : 'Professor, ' ?>Ano, Célula, Série, Período e Disciplina selecionados nos filtros.</span>
        </div>

        <div class="prev-modal-linha-ano">
          <div class="aluno-campo">
            <label for="campoAnoPrevisto">Ano *</label>
            <select class="aluno-input" id="campoAnoPrevisto" name="ano">
              <?php foreach ($anos_lista as $anoItem):
                  $anoInt = (int) $anoItem;
              ?>
                <option value="<?= $anoInt ?>" <?= $anoInt === $filtro_ano ? 'selected' : '' ?>>
                  <?= $anoInt ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="aluno-campo">
          <label for="campoConteudoPrevisto">Conteúdo *</label>
          <textarea class="aluno-input prev-textarea" id="campoConteudoPrevisto" name="conteudo"
                    rows="6" placeholder="Digite o conteúdo previsto..."></textarea>
          <span class="prev-ajuda">O ID é gerado automaticamente.</span>
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarPrevisto">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetPrevistos('scripts/previstos.js')) ?>"></script>
