<?php
/**
 * PRISMA - Relatório de Habilidades e Competências por Aluno
 * Caminho: /prisma/paginas/simulados/relatorioHabilidades.php (blank.php?pagina=simulados/relatorioHabilidades)
 * Estilos: /prisma/estilos/alunos.css, /prisma/estilos/corrigir.css
 * Scripts: /prisma/scripts/relatorioHabilidades.js
 */

if (!isset($pdo) || !($pdo instanceof PDO)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetRelHab')) {
    function assetRelHab(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

$cores   = ['1' => 'Caderno 1', '2' => 'Caderno 2', '3' => 'Caderno 3'];
$linguas = ['1' => 'Inglês', '2' => 'Espanhol', '3' => 'Sem língua'];

function responderRelHab(array $dados): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo '<!--JSON-->' . json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '<!--/JSON-->';
    exit;
}

function rhTabelaExiste(PDO $pdo, string $tabela): bool {
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabela)) {
        return false;
    }
    $st = $pdo->prepare("SHOW TABLES LIKE :t");
    $st->execute([':t' => $tabela]);
    return (bool) $st->fetchColumn();
}

function rhBuscarAlunosFiltro(
    PDO $pdo,
    int $prova,
    string $serie,
    string $cor,
    string $lingua
): array {
    if ($prova <= 0 || $serie === '' || $cor === '' || $lingua === '' || !rhTabelaExiste($pdo, 'respostas_letras')) {
        return [];
    }

    $sql = "SELECT DISTINCT
                   TRIM(CAST(rl.RA AS CHAR)) AS ra,
                   COALESCE(NULLIF(TRIM(a.nome), ''), CONCAT('RA ', TRIM(CAST(rl.RA AS CHAR)))) AS nome
              FROM `respostas_letras` rl
              LEFT JOIN `alunos` a
                ON CONVERT(TRIM(CAST(a.codigo AS CHAR)) USING utf8mb4) COLLATE utf8mb4_general_ci
                 = CONVERT(TRIM(CAST(rl.RA AS CHAR)) USING utf8mb4) COLLATE utf8mb4_general_ci
             WHERE rl.prova = :prova
               AND CAST(rl.SERIE AS CHAR) = :serie
               AND CAST(rl.COR AS CHAR) = :cor
               AND CAST(rl.LINGUA AS CHAR) = :lingua
             ORDER BY nome ASC, ra ASC";

    $st = $pdo->prepare($sql);
    $st->execute([
        ':prova'  => $prova,
        ':serie'  => $serie,
        ':cor'    => $cor,
        ':lingua' => $lingua,
    ]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

$ajax = (string) ($_GET['ajax'] ?? '');

if ($ajax === 'celulas') {
    $st = $pdo->prepare(
        "SELECT DISTINCT c.id, c.descricao
           FROM `celulas` c
           INNER JOIN `concursos` co ON co.celula = c.id
          WHERE co.periodo = :periodo
          ORDER BY c.descricao ASC"
    );
    $st->execute([':periodo' => (int) ($_GET['periodo'] ?? 0)]);
    responderRelHab($st->fetchAll(PDO::FETCH_ASSOC));
}

if ($ajax === 'provas') {
    $st = $pdo->prepare(
        "SELECT id, descricao
           FROM `concursos`
          WHERE periodo = :periodo AND celula = :celula
          ORDER BY descricao ASC"
    );
    $st->execute([
        ':periodo' => (int) ($_GET['periodo'] ?? 0),
        ':celula'  => (int) ($_GET['celula'] ?? 0),
    ]);
    responderRelHab($st->fetchAll(PDO::FETCH_ASSOC));
}

if ($ajax === 'series') {
    $st = $pdo->prepare(
        "SELECT id, descricao
           FROM `series`
          WHERE celula = :celula
          ORDER BY descricao ASC"
    );
    $st->execute([':celula' => (int) ($_GET['celula'] ?? 0)]);
    responderRelHab($st->fetchAll(PDO::FETCH_ASSOC));
}

if ($ajax === 'alunos') {
    responderRelHab(rhBuscarAlunosFiltro(
        $pdo,
        (int) ($_GET['prova'] ?? 0),
        trim((string) ($_GET['serie'] ?? '')),
        trim((string) ($_GET['cor'] ?? '')),
        trim((string) ($_GET['lingua'] ?? ''))
    ));
}

$periodoSel = trim((string) ($_POST['periodo'] ?? $_GET['periodo'] ?? ''));
$celulaSel  = trim((string) ($_POST['celula'] ?? $_GET['celula'] ?? ''));
$provaSel   = trim((string) ($_POST['prova'] ?? $_GET['prova'] ?? ''));
$serieSel   = trim((string) ($_POST['serie'] ?? $_GET['serie'] ?? ''));
$corSel     = trim((string) ($_POST['cor'] ?? $_GET['cor'] ?? ''));
$linguaSel  = trim((string) ($_POST['lingua'] ?? $_GET['lingua'] ?? ''));
$raSel      = trim((string) ($_POST['ra'] ?? $_GET['ra'] ?? ''));

$listaPeriodos = $pdo->query("SELECT id, descricao FROM `periodos` ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);
$listaCelulas  = [];
$listaProvas   = [];
$listaSeries   = [];
$listaAlunos   = [];

if ((int) $periodoSel > 0) {
    $st = $pdo->prepare(
        "SELECT DISTINCT c.id, c.descricao
           FROM `celulas` c
           INNER JOIN `concursos` co ON co.celula = c.id
          WHERE co.periodo = :periodo
          ORDER BY c.descricao ASC"
    );
    $st->execute([':periodo' => (int) $periodoSel]);
    $listaCelulas = $st->fetchAll(PDO::FETCH_ASSOC);
}

if ((int) $periodoSel > 0 && (int) $celulaSel > 0) {
    $st = $pdo->prepare(
        "SELECT id, descricao
           FROM `concursos`
          WHERE periodo = :periodo AND celula = :celula
          ORDER BY descricao ASC"
    );
    $st->execute([':periodo' => (int) $periodoSel, ':celula' => (int) $celulaSel]);
    $listaProvas = $st->fetchAll(PDO::FETCH_ASSOC);
}

if ((int) $celulaSel > 0) {
    $st = $pdo->prepare("SELECT id, descricao FROM `series` WHERE celula = :celula ORDER BY descricao ASC");
    $st->execute([':celula' => (int) $celulaSel]);
    $listaSeries = $st->fetchAll(PDO::FETCH_ASSOC);
}

if ((int) $provaSel > 0 && $serieSel !== '' && $corSel !== '' && $linguaSel !== '') {
    $listaAlunos = rhBuscarAlunosFiltro($pdo, (int) $provaSel, $serieSel, $corSel, $linguaSel);
}

$erroRelatorio = '';
$dadosAluno = null;
$errosDetalhados = [];
$resumoHabilidades = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if ((int) $periodoSel <= 0 || (int) $celulaSel <= 0 || (int) $provaSel <= 0 || $serieSel === '') {
            throw new RuntimeException('Selecione período, célula, prova e série.');
        }
        if (!isset($cores[$corSel], $linguas[$linguaSel])) {
            throw new RuntimeException('Selecione a cor (caderno) e a língua.');
        }
        if ($raSel === '') {
            throw new RuntimeException('Selecione o aluno (RA) para gerar o relatório.');
        }

        foreach (['respostas_letras', 'prova_questoes_matriz', 'habilidades', 'competencias'] as $tbl) {
            if (!rhTabelaExiste($pdo, $tbl)) {
                throw new RuntimeException("Tabela obrigatória não encontrada: {$tbl}.");
            }
        }
        $temDistratores = rhTabelaExiste($pdo, 'questao_distratores');
        $temDisciplinas = rhTabelaExiste($pdo, 'disciplinas');

        $stResp = $pdo->prepare(
            "SELECT rl.*,
                    COALESCE(NULLIF(TRIM(a.nome), ''), CONCAT('RA ', TRIM(CAST(rl.RA AS CHAR)))) AS nome_aluno,
                    sr.descricao AS nome_serie,
                    co.descricao AS nome_prova
               FROM `respostas_letras` rl
               LEFT JOIN `alunos` a
                 ON CONVERT(TRIM(CAST(a.codigo AS CHAR)) USING utf8mb4) COLLATE utf8mb4_general_ci
                  = CONVERT(TRIM(CAST(rl.RA AS CHAR)) USING utf8mb4) COLLATE utf8mb4_general_ci
               LEFT JOIN `series` sr ON CAST(sr.id AS CHAR) = CAST(rl.SERIE AS CHAR)
               LEFT JOIN `concursos` co ON co.id = rl.prova
              WHERE rl.prova = :prova
                AND CAST(rl.SERIE AS CHAR) = :serie
                AND CAST(rl.COR AS CHAR) = :cor
                AND CAST(rl.LINGUA AS CHAR) = :lingua
                AND TRIM(CAST(rl.RA AS CHAR)) = :ra
              LIMIT 1"
        );
        $stResp->execute([
            ':prova'  => (int) $provaSel,
            ':serie'  => $serieSel,
            ':cor'    => $corSel,
            ':lingua' => $linguaSel,
            ':ra'     => $raSel,
        ]);
        $registroAluno = $stResp->fetch(PDO::FETCH_ASSOC);

        if (!$registroAluno) {
            throw new RuntimeException('Nenhuma resposta encontrada para o aluno e parâmetros selecionados.');
        }

        $joinDisc = $temDisciplinas
            ? "LEFT JOIN `disciplinas` d ON d.id = c.disciplina"
            : "";
        $selDisc = $temDisciplinas
            ? ", COALESCE(d.codigo, '') AS cod_disciplina, COALESCE(d.nome, '') AS nome_disciplina"
            : ", '' AS cod_disciplina, '' AS nome_disciplina";

        $joinDist = $temDistratores
            ? "LEFT JOIN `questao_distratores` qd ON qd.questao_matriz_id = qm.id AND UPPER(TRIM(qd.alternativa)) = :letra_marcada"
            : "";
        $selDist = $temDistratores
            ? ", COALESCE(qd.diagnostico_erro, '') AS diagnostico_erro, COALESCE(qd.intervencao, '') AS intervencao"
            : ", '' AS diagnostico_erro, '' AS intervencao";

        $stMatriz = $pdo->prepare(
            "SELECT qm.id,
                    qm.numero_questao,
                    UPPER(TRIM(qm.gabarito)) AS gabarito,
                    qm.dificuldade,
                    h.id AS habilidade_id,
                    h.codigo AS cod_habilidade,
                    h.descricao AS habilidade_desc,
                    COALESCE(h.recomendacao_estudo, '') AS recomendacao_estudo,
                    c.id AS competencia_id,
                    c.codigo AS cod_competencia,
                    c.descricao AS competencia_desc
                    {$selDisc}
               FROM `prova_questoes_matriz` qm
               INNER JOIN `habilidades` h ON h.id = qm.habilidade_id
               INNER JOIN `competencias` c ON c.id = h.competencia_id
               {$joinDisc}
              WHERE qm.prova = :prova
                AND CAST(qm.serie AS CHAR) = :serie
                AND CAST(qm.cor AS CHAR) = :cor
                AND CAST(qm.lingua AS CHAR) = :lingua
              ORDER BY qm.numero_questao ASC"
        );
        $stMatriz->execute([
            ':prova'  => (int) $provaSel,
            ':serie'  => $serieSel,
            ':cor'    => $corSel,
            ':lingua' => $linguaSel,
        ]);
        $questoesMatriz = $stMatriz->fetchAll(PDO::FETCH_ASSOC);

        if (!$questoesMatriz) {
            throw new RuntimeException('Nenhuma questão cadastrada em prova_questoes_matriz para estes parâmetros.');
        }

        $stDistSingle = $temDistratores
            ? $pdo->prepare(
                "SELECT COALESCE(diagnostico_erro, '') AS diagnostico_erro,
                        COALESCE(intervencao, '') AS intervencao
                   FROM `questao_distratores`
                  WHERE questao_matriz_id = :qid
                    AND UPPER(TRIM(alternativa)) = :alt
                  LIMIT 1"
            )
            : null;

        $totalAvaliadas = 0;
        $totalAcertos   = 0;

        foreach ($questoesMatriz as $qm) {
            $numQ = (int) $qm['numero_questao'];
            $campoQ = "Q{$numQ}";
            $letraMarcada = strtoupper(trim((string) ($registroAluno[$campoQ] ?? '')));
            if ($letraMarcada === '' || !in_array($letraMarcada, ['A', 'B', 'C', 'D', 'E'], true)) {
                continue;
            }

            $totalAvaliadas++;
            $acertou = ($letraMarcada === $qm['gabarito']);
            if ($acertou) {
                $totalAcertos++;
            }

            $habId = (int) $qm['habilidade_id'];
            if (!isset($resumoHabilidades[$habId])) {
                $resumoHabilidades[$habId] = [
                    'cod_habilidade'      => $qm['cod_habilidade'],
                    'habilidade_desc'     => $qm['habilidade_desc'],
                    'cod_competencia'     => $qm['cod_competencia'],
                    'competencia_desc'    => $qm['competencia_desc'],
                    'recomendacao_estudo' => $qm['recomendacao_estudo'],
                    'total'               => 0,
                    'acertos'             => 0,
                    'erros'               => 0,
                ];
            }
            $resumoHabilidades[$habId]['total']++;
            if ($acertou) {
                $resumoHabilidades[$habId]['acertos']++;
            } else {
                $resumoHabilidades[$habId]['erros']++;

                $diagnostico = '';
                $intervencao = '';
                if ($stDistSingle) {
                    $stDistSingle->execute([
                        ':qid' => (int) $qm['id'],
                        ':alt' => $letraMarcada,
                    ]);
                    $distRow = $stDistSingle->fetch(PDO::FETCH_ASSOC);
                    if ($distRow) {
                        $diagnostico = (string) $distRow['diagnostico_erro'];
                        $intervencao = (string) $distRow['intervencao'];
                    }
                }

                $errosDetalhados[] = [
                    'numero_questao'      => $numQ,
                    'letra_marcada'       => $letraMarcada,
                    'gabarito'            => $qm['gabarito'],
                    'dificuldade'         => $qm['dificuldade'],
                    'cod_disciplina'      => $qm['cod_disciplina'],
                    'nome_disciplina'     => $qm['nome_disciplina'],
                    'cod_competencia'     => $qm['cod_competencia'],
                    'competencia_desc'    => $qm['competencia_desc'],
                    'cod_habilidade'      => $qm['cod_habilidade'],
                    'habilidade_desc'     => $qm['habilidade_desc'],
                    'recomendacao_estudo' => $qm['recomendacao_estudo'],
                    'diagnostico_erro'    => $diagnostico,
                    'intervencao'         => $intervencao,
                ];
            }
        }

        foreach ($resumoHabilidades as &$rh) {
            $rh['aproveitamento'] = $rh['total'] > 0
                ? round(($rh['acertos'] / $rh['total']) * 100, 1)
                : 0.0;
        }
        unset($rh);

        usort($resumoHabilidades, static function (array $a, array $b): int {
            return ($a['aproveitamento'] <=> $b['aproveitamento'])
                ?: ($b['erros'] <=> $a['erros']);
        });

        $dadosAluno = [
            'ra'             => (string) $registroAluno['RA'],
            'nome'           => (string) $registroAluno['nome_aluno'],
            'nome_serie'     => (string) ($registroAluno['nome_serie'] ?: $serieSel),
            'nome_prova'     => (string) ($registroAluno['nome_prova'] ?: ('Prova #' . $provaSel)),
            'cor_texto'      => $cores[$corSel],
            'lingua_texto'   => $linguas[$linguaSel],
            'total_avaliada' => $totalAvaliadas,
            'total_acertos'  => $totalAcertos,
            'total_erros'    => count($errosDetalhados),
        ];
    } catch (Throwable $erro) {
        $erroRelatorio = $erro->getMessage();
    }
}
?>

<link rel="stylesheet" href="<?= e(assetRelHab('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetRelHab('estilos/corrigir.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">relatorioHabilidades</span>
</nav>

<section class="card alunos-card">
  <div class="corrigir-toolbar">
    <div class="corrigir-toolbar-titulo">
      <div class="card-title">Relatório de Habilidades e Competências</div>
      <div class="card-note">Diagnóstico individual a partir das alternativas marcadas pelo aluno</div>
    </div>
    <div class="corrigir-toolbar-controles">
      <button type="button" class="btn-ghost corrigir-btn" id="btnLimparRelHab">Limpar</button>
      <button type="submit" form="formRelHab" class="btn-primary corrigir-btn" id="btnGerarRelHab">
        <i class="ti ti-report-analytics" aria-hidden="true"></i>Gerar relatório
      </button>
    </div>
  </div>

  <form method="post" action="blank.php?pagina=simulados/relatorioHabilidades" class="corrigir-filtros" id="formRelHab" novalidate>
    <label class="corrigir-filtro">
      <span>Período</span>
      <select name="periodo" id="rhPeriodo">
        <option value="">Selecione...</option>
        <?php foreach ($listaPeriodos as $p): ?>
          <option value="<?= e($p['id']) ?>" <?= (string) $p['id'] === $periodoSel ? 'selected' : '' ?>>
            <?= e($p['descricao']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="corrigir-filtro">
      <span>Célula</span>
      <select name="celula" id="rhCelula" <?= empty($listaCelulas) ? 'disabled' : '' ?>>
        <option value="">Selecione...</option>
        <?php foreach ($listaCelulas as $c): ?>
          <option value="<?= e($c['id']) ?>" <?= (string) $c['id'] === $celulaSel ? 'selected' : '' ?>>
            <?= e($c['descricao']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="corrigir-filtro">
      <span>Prova</span>
      <select name="prova" id="rhProva" <?= empty($listaProvas) ? 'disabled' : '' ?>>
        <option value="">Selecione...</option>
        <?php foreach ($listaProvas as $pr): ?>
          <option value="<?= e($pr['id']) ?>" <?= (string) $pr['id'] === $provaSel ? 'selected' : '' ?>>
            <?= e($pr['descricao']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="corrigir-filtro">
      <span>Série</span>
      <select name="serie" id="rhSerie" <?= empty($listaSeries) ? 'disabled' : '' ?>>
        <option value="">Selecione...</option>
        <?php foreach ($listaSeries as $sr): ?>
          <option value="<?= e($sr['id']) ?>" <?= (string) $sr['id'] === $serieSel ? 'selected' : '' ?>>
            <?= e($sr['descricao']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <fieldset class="corrigir-grupo">
      <legend>Cor (Caderno)</legend>
      <div class="corrigir-radios">
        <?php foreach ($cores as $val => $rot): ?>
          <label><input type="radio" name="cor" value="<?= e($val) ?>" <?= $corSel === (string) $val ? 'checked' : '' ?>><?= e($rot) ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>

    <fieldset class="corrigir-grupo">
      <legend>Língua</legend>
      <div class="corrigir-radios">
        <?php foreach ($linguas as $val => $rot): ?>
          <label><input type="radio" name="lingua" value="<?= e($val) ?>" <?= $linguaSel === (string) $val ? 'checked' : '' ?>><?= e($rot) ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>

    <label class="corrigir-filtro">
      <span>Aluno (RA)</span>
      <select name="ra" id="rhAluno" <?= empty($listaAlunos) ? 'disabled' : '' ?>>
        <option value="">Selecione...</option>
        <?php foreach ($listaAlunos as $al): ?>
          <option value="<?= e($al['ra']) ?>" <?= (string) $al['ra'] === $raSel ? 'selected' : '' ?>>
            <?= e($al['nome'] . ' (' . $al['ra'] . ')') ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
  </form>

  <?php if ($erroRelatorio !== ''): ?>
    <div id="flashRelHab" hidden data-tipo="error" data-titulo="Atenção!" data-texto="<?= e($erroRelatorio) ?>"></div>
  <?php endif; ?>

  <?php if (is_array($dadosAluno)): ?>
    <div class="relatorio-bloco" style="margin-top:20px;padding-top:18px;border-top:1px solid rgba(15,23,42,0.12);">
      <div class="card-title">
        <?= e($dadosAluno['nome']) ?> (RA <?= e($dadosAluno['ra']) ?>) — <?= e($dadosAluno['nome_serie']) ?>
      </div>
      <div class="card-note">
        <?= e($dadosAluno['nome_prova']) ?> · <?= e($dadosAluno['cor_texto']) ?> · <?= e($dadosAluno['lingua_texto']) ?> ·
        Acertos: <?= (int) $dadosAluno['total_acertos'] ?>/<?= (int) $dadosAluno['total_avaliada'] ?> ·
        Questões para trabalhar: <?= (int) $dadosAluno['total_erros'] ?>
      </div>

      <h3 style="margin:16px 0 8px;font-size:15px;">Resumo por Habilidade (menor aproveitamento primeiro)</h3>
      <div class="table-responsive">
        <table class="tabela-prisma">
          <thead>
            <tr>
              <th>Habilidade</th>
              <th>Competência</th>
              <th>Desempenho</th>
              <th>Recomendação de estudo</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($resumoHabilidades as $rh): ?>
              <tr>
                <td>
                  <strong><?= e($rh['cod_habilidade']) ?></strong><br>
                  <span><?= e($rh['habilidade_desc']) ?></span>
                </td>
                <td>
                  <strong><?= e($rh['cod_competencia']) ?></strong><br>
                  <span><?= e($rh['competencia_desc']) ?></span>
                </td>
                <td>
                  <strong><?= e(number_format((float) $rh['aproveitamento'], 1, ',', '.')) ?>%</strong><br>
                  <span class="card-note"><?= (int) $rh['acertos'] ?>/<?= (int) $rh['total'] ?> acerto(s)</span>
                </td>
                <td><?= e($rh['recomendacao_estudo'] !== '' ? $rh['recomendacao_estudo'] : '—') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <h3 style="margin:20px 0 8px;font-size:15px;">Detalhamento das Respostas Incorretas e Distratores</h3>
      <?php if (empty($errosDetalhados)): ?>
        <p class="card-note">O aluno não errou nenhuma questão avaliada nesta prova.</p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="tabela-prisma">
            <thead>
              <tr>
                <th>Questão</th>
                <th>Marcou / Gab.</th>
                <th>Habilidade e Competência</th>
                <th>Análise da alternativa marcada</th>
                <th>Intervenção sugerida</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($errosDetalhados as $err): ?>
                <tr>
                  <td>
                    <strong>Q<?= (int) $err['numero_questao'] ?></strong><br>
                    <span class="card-note"><?= e($err['dificuldade']) ?></span>
                  </td>
                  <td>
                    Marcou: <strong><?= e($err['letra_marcada']) ?></strong><br>
                    Gabarito: <strong><?= e($err['gabarito']) ?></strong>
                  </td>
                  <td>
                    <strong><?= e($err['cod_habilidade']) ?>:</strong> <?= e($err['habilidade_desc']) ?><br>
                    <span class="card-note"><strong><?= e($err['cod_competencia']) ?>:</strong> <?= e($err['competencia_desc']) ?></span>
                  </td>
                  <td><?= e($err['diagnostico_erro'] !== '' ? $err['diagnostico_erro'] : 'Distrator não cadastrado para esta alternativa.') ?></td>
                  <td><?= e($err['intervencao'] !== '' ? $err['intervencao'] : ($err['recomendacao_estudo'] !== '' ? $err['recomendacao_estudo'] : '—')) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?= e(assetRelHab('scripts/relatorioHabilidades.js')) ?>"></script>