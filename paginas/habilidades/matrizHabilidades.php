<?php
/**
 * PRISMA - Cadastro de Matriz de Habilidades, Competências e Distratores
 * Caminho: /prisma/paginas/simulados/matrizHabilidades.php (blank.php?pagina=simulados/matrizHabilidades)
 * Estilos: /prisma/estilos/alunos.css, /prisma/estilos/corrigir.css
 * Scripts: /prisma/scripts/matrizHabilidades.js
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

if (!function_exists('assetMatrizHab')) {
    function assetMatrizHab(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

$cores        = ['1' => 'Caderno 1', '2' => 'Caderno 2', '3' => 'Caderno 3'];
$linguas      = ['1' => 'Inglês', '2' => 'Espanhol', '3' => 'Sem língua'];
$dificuldades = ['Facil', 'Media', 'Dificil'];
$letras       = ['A', 'B', 'C', 'D', 'E'];

function responderMatrizHab(array $dados): void {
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

function mhTabelaExiste(PDO $pdo, string $tabela): bool {
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabela)) {
        return false;
    }
    $st = $pdo->prepare("SHOW TABLES LIKE :t");
    $st->execute([':t' => $tabela]);
    return (bool) $st->fetchColumn();
}

function mhListarMatriz(PDO $pdo, int $prova, string $serie, string $cor, string $lingua): array {
    if ($prova <= 0 || $serie === '' || $cor === '' || $lingua === '') {
        return [];
    }
    if (!mhTabelaExiste($pdo, 'prova_questoes_matriz') || !mhTabelaExiste($pdo, 'habilidades') || !mhTabelaExiste($pdo, 'competencias')) {
        return [];
    }

    $temDist = mhTabelaExiste($pdo, 'questao_distratores');
    $sql = "SELECT qm.id,
                   qm.numero_questao,
                   qm.gabarito,
                   qm.dificuldade,
                   qm.habilidade_id,
                   h.codigo AS cod_habilidade,
                   h.descricao AS habilidade_desc,
                   c.codigo AS cod_competencia
                   " . ($temDist ? ", (SELECT COUNT(*) FROM `questao_distratores` qd WHERE qd.questao_matriz_id = qm.id) AS qtd_distratores" : ", 0 AS qtd_distratores") . "
              FROM `prova_questoes_matriz` qm
              INNER JOIN `habilidades` h ON h.id = qm.habilidade_id
              INNER JOIN `competencias` c ON c.id = h.competencia_id
             WHERE qm.prova = :prova
               AND CAST(qm.serie AS CHAR) = :serie
               AND CAST(qm.cor AS CHAR) = :cor
               AND CAST(qm.lingua AS CHAR) = :lingua
             ORDER BY qm.numero_questao ASC, qm.id ASC";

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
    responderMatrizHab($st->fetchAll(PDO::FETCH_ASSOC));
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
    responderMatrizHab($st->fetchAll(PDO::FETCH_ASSOC));
}

if ($ajax === 'series') {
    $st = $pdo->prepare("SELECT id, descricao FROM `series` WHERE celula = :celula ORDER BY descricao ASC");
    $st->execute([':celula' => (int) ($_GET['celula'] ?? 0)]);
    responderMatrizHab($st->fetchAll(PDO::FETCH_ASSOC));
}

if ($ajax === 'listar_matriz') {
    responderMatrizHab(mhListarMatriz(
        $pdo,
        (int) ($_GET['prova'] ?? 0),
        trim((string) ($_GET['serie'] ?? '')),
        trim((string) ($_GET['cor'] ?? '')),
        trim((string) ($_GET['lingua'] ?? ''))
    ));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ajax === 'salvar_competencia') {
    try {
        if (!mhTabelaExiste($pdo, 'competencias')) {
            throw new RuntimeException('Tabela competencias não encontrada.');
        }
        $disciplina = (int) ($_POST['disciplina_id'] ?? 0);
        $codigo     = trim((string) ($_POST['codigo'] ?? ''));
        $descricao  = trim((string) ($_POST['descricao'] ?? ''));

        if ($disciplina <= 0 || $codigo === '' || $descricao === '') {
            throw new RuntimeException('Informe disciplina, código e descrição da competência.');
        }

        $st = $pdo->prepare("INSERT INTO `competencias` (`disciplina`, `codigo`, `descricao`) VALUES (:disc, :cod, :desc)");
        $st->execute([':disc' => $disciplina, ':cod' => $codigo, ':desc' => $descricao]);
        $novoId = (int) $pdo->lastInsertId();

        responderMatrizHab([
            'tipo'      => 'sucesso',
            'titulo'    => 'Salvo!',
            'texto'     => 'Competência cadastrada com sucesso.',
            'id'        => $novoId,
            'rotulo'    => $codigo . ' — ' . $descricao,
        ]);
    } catch (Throwable $erro) {
        responderMatrizHab(['tipo' => 'erro', 'titulo' => 'Erro!', 'texto' => $erro->getMessage()]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ajax === 'salvar_habilidade') {
    try {
        if (!mhTabelaExiste($pdo, 'habilidades')) {
            throw new RuntimeException('Tabela habilidades não encontrada.');
        }
        $compId = (int) ($_POST['competencia_id'] ?? 0);
        $codigo = trim((string) ($_POST['codigo'] ?? ''));
        $desc   = trim((string) ($_POST['descricao'] ?? ''));
        $rec    = trim((string) ($_POST['recomendacao_estudo'] ?? ''));

        if ($compId <= 0 || $codigo === '' || $desc === '') {
            throw new RuntimeException('Informe competência, código e descrição da habilidade.');
        }

        $st = $pdo->prepare(
            "INSERT INTO `habilidades` (`competencia_id`, `codigo`, `descricao`, `recomendacao_estudo`)
             VALUES (:comp, :cod, :desc, :rec)"
        );
        $st->execute([
            ':comp' => $compId,
            ':cod'  => $codigo,
            ':desc' => $desc,
            ':rec'  => $rec !== '' ? $rec : null,
        ]);
        $novoId = (int) $pdo->lastInsertId();

        responderMatrizHab([
            'tipo'   => 'sucesso',
            'titulo' => 'Salvo!',
            'texto'  => 'Habilidade cadastrada com sucesso.',
            'id'     => $novoId,
            'rotulo' => $codigo . ' — ' . $desc,
        ]);
    } catch (Throwable $erro) {
        responderMatrizHab(['tipo' => 'erro', 'titulo' => 'Erro!', 'texto' => $erro->getMessage()]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ajax === 'salvar_questao') {
    try {
        foreach (['prova_questoes_matriz', 'questao_distratores'] as $tbl) {
            if (!mhTabelaExiste($pdo, $tbl)) {
                throw new RuntimeException("Tabela {$tbl} não encontrada.");
            }
        }

        $prova       = (int) ($_POST['prova'] ?? 0);
        $serie       = trim((string) ($_POST['serie'] ?? ''));
        $cor         = trim((string) ($_POST['cor'] ?? ''));
        $lingua      = trim((string) ($_POST['lingua'] ?? ''));
        $numQuestao  = (int) ($_POST['numero_questao'] ?? 0);
        $habId       = (int) ($_POST['habilidade_id'] ?? 0);
        $gabarito    = strtoupper(trim((string) ($_POST['gabarito'] ?? '')));
        $dificuldade = trim((string) ($_POST['dificuldade'] ?? 'Media'));
        $diagnostico = trim((string) ($_POST['diagnostico_erro'] ?? ''));
        $intervencao = trim((string) ($_POST['intervencao'] ?? ''));

        if ($prova <= 0 || $serie === '' || !isset($cores[$cor], $linguas[$lingua])) {
            throw new RuntimeException('Selecione prova, série, caderno (cor) e língua.');
        }
        if ($numQuestao < 1 || $numQuestao > 100) {
            throw new RuntimeException('Informe o número da questão entre 1 e 100.');
        }
        if ($habId <= 0) {
            throw new RuntimeException('Selecione uma habilidade.');
        }
        if (!in_array($gabarito, $letras, true)) {
            throw new RuntimeException('Selecione o gabarito (A a E).');
        }
        if (!in_array($dificuldade, $dificuldades, true)) {
            $dificuldade = 'Media';
        }

        $distratoresRaw = json_decode((string) ($_POST['distratores_json'] ?? '[]'), true);
        if (!is_array($distratoresRaw)) {
            $distratoresRaw = [];
        }

        $pdo->beginTransaction();

        $stUpsert = $pdo->prepare(
            "INSERT INTO `prova_questoes_matriz`
                (`prova`, `serie`, `cor`, `lingua`, `numero_questao`, `habilidade_id`, `gabarito`, `dificuldade`)
             VALUES
                (:prova, :serie, :cor, :lingua, :numq, :hab, :gab, :dif)
             ON DUPLICATE KEY UPDATE
                `habilidade_id` = VALUES(`habilidade_id`),
                `gabarito`      = VALUES(`gabarito`),
                `dificuldade`   = VALUES(`dificuldade`)"
        );
        $stUpsert->execute([
            ':prova' => $prova,
            ':serie' => $serie,
            ':cor'   => $cor,
            ':lingua'=> $lingua,
            ':numq'  => $numQuestao,
            ':hab'   => $habId,
            ':gab'   => $gabarito,
            ':dif'   => $dificuldade,
        ]);

        $stBuscaId = $pdo->prepare(
            "SELECT id FROM `prova_questoes_matriz`
              WHERE prova = :prova
                AND CAST(serie AS CHAR) = :serie
                AND CAST(cor AS CHAR) = :cor
                AND CAST(lingua AS CHAR) = :lingua
                AND numero_questao = :numq
              LIMIT 1"
        );
        $stBuscaId->execute([
            ':prova' => $prova,
            ':serie' => $serie,
            ':cor'   => $cor,
            ':lingua'=> $lingua,
            ':numq'  => $numQuestao,
        ]);
        $matrizId = (int) $stBuscaId->fetchColumn();
        if ($matrizId <= 0) {
            throw new RuntimeException('Não foi possível obter o registro da questão na matriz.');
        }

        $stDist = $pdo->prepare(
            "INSERT INTO `questao_distratores`
                (`questao_matriz_id`, `alternativa`, `eh_correta`, `diagnostico_erro`, `intervencao`)
             VALUES
                (:qid, :alt, :correta, :diag, :interv)
             ON DUPLICATE KEY UPDATE
                `eh_correta`       = VALUES(`eh_correta`),
                `diagnostico_erro` = VALUES(`diagnostico_erro`),
                `intervencao`      = VALUES(`intervencao`)"
        );

        $porLetra = [];
        foreach ($distratoresRaw as $item) {
            if (!is_array($item)) continue;
            $alt = strtoupper(trim((string) ($item['alternativa'] ?? '')));
            if (!in_array($alt, $letras, true)) continue;
            $porLetra[$alt] = [
                'diagnostico' => trim((string) ($item['diagnostico_erro'] ?? '')),
                'intervencao' => trim((string) ($item['intervencao'] ?? '')),
            ];
        }

        if ($diagnostico !== '' || $intervencao !== '') {
            foreach ($letras as $alt) {
                if ($alt === $gabarito) continue;
                if (!isset($porLetra[$alt])) {
                    $porLetra[$alt] = ['diagnostico' => '', 'intervencao' => ''];
                }
                if ($porLetra[$alt]['diagnostico'] === '' && $diagnostico !== '') {
                    $porLetra[$alt]['diagnostico'] = $diagnostico;
                }
                if ($porLetra[$alt]['intervencao'] === '' && $intervencao !== '') {
                    $porLetra[$alt]['intervencao'] = $intervencao;
                }
            }
        }

        foreach ($porLetra as $alt => $info) {
            if ($alt === $gabarito && $info['diagnostico'] === '' && $info['intervencao'] === '') {
                continue;
            }
            if ($info['diagnostico'] === '') {
                continue;
            }
            $stDist->execute([
                ':qid'    => $matrizId,
                ':alt'    => $alt,
                ':correta'=> ($alt === $gabarito) ? 1 : 0,
                ':diag'   => $info['diagnostico'],
                ':interv' => $info['intervencao'] !== '' ? $info['intervencao'] : null,
            ]);
        }

        $pdo->commit();

        responderMatrizHab([
            'tipo'   => 'sucesso',
            'titulo' => 'Salvo!',
            'texto'  => "Questão {$numQuestao} salva na matriz.",
            'itens'  => mhListarMatriz($pdo, $prova, $serie, $cor, $lingua),
        ]);
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        responderMatrizHab(['tipo' => 'erro', 'titulo' => 'Erro!', 'texto' => $erro->getMessage()]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ajax === 'excluir_questao') {
    try {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            throw new RuntimeException('Registro inválido.');
        }
        $st = $pdo->prepare("DELETE FROM `prova_questoes_matriz` WHERE id = :id");
        $st->execute([':id' => $id]);

        responderMatrizHab([
            'tipo'   => 'sucesso',
            'titulo' => 'Excluído!',
            'texto'  => 'Questão removida da matriz.',
        ]);
    } catch (Throwable $erro) {
        responderMatrizHab(['tipo' => 'erro', 'titulo' => 'Erro!', 'texto' => $erro->getMessage()]);
    }
}

$listaPeriodos = $pdo->query("SELECT id, descricao FROM `periodos` ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);
$listaDisciplinas = mhTabelaExiste($pdo, 'disciplinas')
    ? $pdo->query("SELECT id, COALESCE(codigo, '') AS codigo, COALESCE(nome, '') AS nome FROM `disciplinas` ORDER BY codigo ASC, nome ASC")->fetchAll(PDO::FETCH_ASSOC)
    : [];
$listaCompetencias = mhTabelaExiste($pdo, 'competencias')
    ? $pdo->query("SELECT id, codigo, descricao FROM `competencias` ORDER BY codigo ASC, descricao ASC")->fetchAll(PDO::FETCH_ASSOC)
    : [];
$listaHabilidades = mhTabelaExiste($pdo, 'habilidades')
    ? $pdo->query("SELECT id, codigo, descricao FROM `habilidades` ORDER BY codigo ASC, descricao ASC")->fetchAll(PDO::FETCH_ASSOC)
    : [];
?>

<link rel="stylesheet" href="<?= e(assetMatrizHab('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetMatrizHab('estilos/corrigir.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">matrizHabilidades</span>
</nav>

<section class="card alunos-card">
  <div class="corrigir-toolbar">
    <div class="corrigir-toolbar-titulo">
      <div class="card-title">Matriz de Habilidades, Competências e Distratores</div>
      <div class="card-note">Vincule questões da prova às habilidades e registre o diagnóstico das alternativas</div>
    </div>
    <div class="corrigir-toolbar-controles">
      <button type="button" class="btn-ghost corrigir-btn" id="btnAbrirNovaComp">
        <i class="ti ti-plus" aria-hidden="true"></i>Nova Competência
      </button>
      <button type="button" class="btn-ghost corrigir-btn" id="btnAbrirNovaHab">
        <i class="ti ti-plus" aria-hidden="true"></i>Nova Habilidade
      </button>
      <button type="submit" form="formMatrizQuestao" class="btn-primary corrigir-btn" id="btnSalvarQuestao">
        <i class="ti ti-device-floppy" aria-hidden="true"></i>Salvar Questão
      </button>
    </div>
  </div>

  <form class="corrigir-filtros" id="formMatrizQuestao" novalidate>
    <label class="corrigir-filtro">
      <span>Período</span>
      <select name="periodo" id="mhPeriodo">
        <option value="">Selecione...</option>
        <?php foreach ($listaPeriodos as $p): ?>
          <option value="<?= e($p['id']) ?>"><?= e($p['descricao']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="corrigir-filtro">
      <span>Célula</span>
      <select name="celula" id="mhCelula" disabled>
        <option value="">Selecione...</option>
      </select>
    </label>

    <label class="corrigir-filtro">
      <span>Prova</span>
      <select name="prova" id="mhProva" disabled>
        <option value="">Selecione...</option>
      </select>
    </label>

    <label class="corrigir-filtro">
      <span>Série</span>
      <select name="serie" id="mhSerie" disabled>
        <option value="">Selecione...</option>
      </select>
    </label>

    <fieldset class="corrigir-grupo">
      <legend>Cor (Caderno)</legend>
      <div class="corrigir-radios">
        <?php foreach ($cores as $val => $rot): ?>
          <label><input type="radio" name="cor" value="<?= e($val) ?>"><?= e($rot) ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>

    <fieldset class="corrigir-grupo">
      <legend>Língua</legend>
      <div class="corrigir-radios">
        <?php foreach ($linguas as $val => $rot): ?>
          <label><input type="radio" name="lingua" value="<?= e($val) ?>"><?= e($rot) ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>

    <label class="corrigir-filtro">
      <span>Nº Questão (1-100)</span>
      <input type="number" name="numero_questao" id="mhNumeroQuestao" class="aluno-input" min="1" max="100" placeholder="Ex: 1">
    </label>

    <label class="corrigir-filtro">
      <span>Gabarito</span>
      <select name="gabarito" id="mhGabarito">
        <option value="">Selecione...</option>
        <?php foreach ($letras as $lt): ?>
          <option value="<?= e($lt) ?>"><?= e($lt) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="corrigir-filtro">
      <span>Dificuldade</span>
      <select name="dificuldade" id="mhDificuldade">
        <?php foreach ($dificuldades as $dif): ?>
          <option value="<?= e($dif) ?>"><?= e($dif) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="corrigir-filtro" style="grid-column: 1 / -1;">
      <span>Habilidade</span>
      <select name="habilidade_id" id="mhHabilidade">
        <option value="">Selecione...</option>
        <?php foreach ($listaHabilidades as $hb): ?>
          <option value="<?= e($hb['id']) ?>"><?= e($hb['codigo'] . ' — ' . $hb['descricao']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <div style="grid-column: 1 / -1; margin-top: 8px;">
      <div class="card-title" style="font-size:15px;margin-bottom:8px;">Diagnóstico por Alternativa (Distratores)</div>
      <div class="table-responsive">
        <table class="tabela-prisma" id="tabelaDistratores">
          <thead>
            <tr>
              <th style="width:90px;">Alternativa</th>
              <th>Diagnóstico do erro (o que revela se o aluno marcar)</th>
              <th>Intervenção / o que trabalhar</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($letras as $lt): ?>
              <tr data-alt="<?= e($lt) ?>">
                <td><strong><?= e($lt) ?></strong></td>
                <td>
                  <input type="text" class="aluno-input mh-diag" data-alt="<?= e($lt) ?>" placeholder="Ex: Somou valor fixo com taxa variável...">
                </td>
                <td>
                  <input type="text" class="aluno-input mh-interv" data-alt="<?= e($lt) ?>" placeholder="Ex: Trabalhar tabela de valores para função afim...">
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </form>

  <div style="margin-top:22px;padding-top:16px;border-top:1px solid rgba(15,23,42,0.12);">
    <div class="card-title" style="font-size:15px;margin-bottom:8px;">Questões Cadastradas para o Recorte Selecionado</div>
    <div class="table-responsive">
      <table class="tabela-prisma" id="tabelaMatrizSalva">
        <thead>
          <tr>
            <th>Questão</th>
            <th>Gab.</th>
            <th>Dificuldade</th>
            <th>Habilidade / Competência</th>
            <th>Distratores</th>
            <th>Ações</th>
          </tr>
        </thead>
        <tbody id="corpoMatrizSalva">
          <tr><td colspan="6" class="card-note">Selecione prova, série, caderno e língua para listar as questões cadastradas.</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</section>

<div class="aluno-overlay" id="modalCompetencia" role="dialog" aria-modal="true" aria-label="Nova Competência" hidden>
  <div class="aluno-dialog corrigir-dialog" tabindex="-1">
    <div class="aluno-head">
      <h3><i class="ti ti-bookmarks" aria-hidden="true"></i><span>Nova Competência</span></h3>
      <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar"><i class="ti ti-x" aria-hidden="true"></i></button>
    </div>
    <div class="aluno-body">
      <label class="corrigir-filtro" style="margin-bottom:10px;">
        <span>Disciplina</span>
        <select id="compDisciplina">
          <option value="">Selecione...</option>
          <?php foreach ($listaDisciplinas as $dc): ?>
            <option value="<?= e($dc['id']) ?>"><?= e(trim($dc['codigo'] . ' ' . $dc['nome'])) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="corrigir-filtro" style="margin-bottom:10px;">
        <span>Código</span>
        <input type="text" id="compCodigo" class="aluno-input" placeholder="Ex: C2 ou MAT-C2">
      </label>
      <label class="corrigir-filtro">
        <span>Descrição</span>
        <input type="text" id="compDescricao" class="aluno-input" placeholder="Descrição da competência">
      </label>
    </div>
    <div class="aluno-foot">
      <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
      <button type="button" class="btn-primary" id="btnSalvarComp">Salvar</button>
    </div>
  </div>
</div>

<div class="aluno-overlay" id="modalHabilidade" role="dialog" aria-modal="true" aria-label="Nova Habilidade" hidden>
  <div class="aluno-dialog corrigir-dialog" tabindex="-1">
    <div class="aluno-head">
      <h3><i class="ti ti-target" aria-hidden="true"></i><span>Nova Habilidade</span></h3>
      <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar"><i class="ti ti-x" aria-hidden="true"></i></button>
    </div>
    <div class="aluno-body">
      <label class="corrigir-filtro" style="margin-bottom:10px;">
        <span>Competência</span>
        <select id="habCompetencia">
          <option value="">Selecione...</option>
          <?php foreach ($listaCompetencias as $cp): ?>
            <option value="<?= e($cp['id']) ?>"><?= e($cp['codigo'] . ' — ' . $cp['descricao']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="corrigir-filtro" style="margin-bottom:10px;">
        <span>Código</span>
        <input type="text" id="habCodigo" class="aluno-input" placeholder="Ex: EM13MAT302">
      </label>
      <label class="corrigir-filtro" style="margin-bottom:10px;">
        <span>Descrição</span>
        <input type="text" id="habDescricao" class="aluno-input" placeholder="Descrição da habilidade">
      </label>
      <label class="corrigir-filtro">
        <span>Recomendação de estudo</span>
        <input type="text" id="habRecomendacao" class="aluno-input" placeholder="O que revisar ao errar esta habilidade">
      </label>
    </div>
    <div class="aluno-foot">
      <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
      <button type="button" class="btn-primary" id="btnSalvarHab">Salvar</button>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?= e(assetMatrizHab('scripts/matrizHabilidades.js')) ?>"></script>