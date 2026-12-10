<?php
/**
 * PRISMA - Corretor de Provas (Simulados)
 * Caminho: /prisma/paginas/simulados/corrigir.php (blank.php?pagina=simulados/corrigir)
 * Estilos: /prisma/estilos/corrigir.css
 * Scripts: /prisma/scripts/corrigir.js
 * Tabelas: respostas, gabaritos, periodos, celulas, concursos
 * Incluído pelo template.php: $pdo, e() e asset() já estão disponíveis.
 */

if (!isset($pdo)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetCorrigir')) {
    function assetCorrigir(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

$letras  = ['A', 'B', 'C', 'D', 'E'];
$series  = ['1' => '1ª Série', '2' => '2ª Série', '3' => '3ª Série', '6' => '6º Ano', '7' => '7º Ano', '8' => '8º Ano', '9' => '9º Ano'];
$cores   = ['1' => 'Gabarito 01', '2' => 'Gabarito 02', '3' => 'Gabarito 03'];
$linguas = ['1' => 'Inglês', '2' => 'Espanhol', '3' => 'Sem língua'];

/* Resposta AJAX: encerra o script para o template não acrescentar HTML */
function responderCorrigir(array $dados): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
    }
    // Os marcadores permitem ler o JSON mesmo que o template já tenha enviado HTML
    echo '<!--JSON-->' . json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '<!--/JSON-->';
    exit;
}

$ajax = (string) ($_GET['ajax'] ?? '');

/* Filtros em cascata */
if ($ajax === 'celulas') {
    $st = $pdo->prepare(
        "SELECT DISTINCT c.id, c.descricao FROM celulas c
          INNER JOIN concursos co ON co.celula = c.id
          WHERE co.periodo = :periodo ORDER BY c.descricao ASC"
    );
    $st->execute([':periodo' => (int) ($_GET['periodo'] ?? 0)]);
    responderCorrigir($st->fetchAll(PDO::FETCH_ASSOC));
}

if ($ajax === 'provas') {
    $st = $pdo->prepare(
        "SELECT id, descricao FROM concursos
          WHERE periodo = :periodo AND celula = :celula ORDER BY descricao ASC"
    );
    $st->execute([':periodo' => (int) ($_GET['periodo'] ?? 0), ':celula' => (int) ($_GET['celula'] ?? 0)]);
    responderCorrigir($st->fetchAll(PDO::FETCH_ASSOC));
}

/* ==========================================================================
   CORREÇÃO (POST via AJAX, sem recarregar a página)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ajax === 'corrigir') {
    $prova  = (int) ($_POST['prova'] ?? 0);
    $serie  = (string) ($_POST['serie'] ?? '');
    $cor    = (string) ($_POST['cor'] ?? '');
    $lingua = (string) ($_POST['lingua'] ?? '');
    $tipo   = ($_POST['tipo'] ?? '') === 'multiplas' ? 'multiplas' : 'unica';

    $completo   = $prova > 0 && isset($series[$serie], $cores[$cor], $linguas[$lingua]);
    $filtroBase = " WHERE SERIE = :serie AND COR = :cor AND LINGUA = :lingua AND prova = :prova";
    $paramsBase = [':serie' => $serie, ':cor' => $cor, ':lingua' => $lingua, ':prova' => $prova];

    $multiplas = [];
    if ($tipo === 'multiplas') {
        $recebidas = json_decode((string) ($_POST['multiplas'] ?? ''), true);
        foreach (is_array($recebidas) ? $recebidas : [] as $num => $alternativas) {
            $num = (int) $num;
            $limpas = array_values(array_intersect($letras, (array) $alternativas));
            if ($num >= 1 && $num <= 100 && $limpas) {
                $multiplas[$num] = $limpas;
            }
        }
    }

    try {
        if (!$completo) {
            throw new RuntimeException('Selecione a prova, a série, o gabarito e a língua.');
        }
        if ($tipo === 'multiplas' && !$multiplas) {
            throw new RuntimeException('Adicione pelo menos uma questão com várias respostas válidas.');
        }

        $pdo->beginTransaction();

        $st = $pdo->prepare("SELECT * FROM gabaritos" . $filtroBase . " LIMIT 1");
        $st->execute($paramsBase);
        $gabarito = $st->fetch(PDO::FETCH_ASSOC);
        if (!$gabarito) {
            throw new RuntimeException("Nenhum gabarito encontrado para {$series[$serie]}, {$cores[$cor]}, {$linguas[$lingua]} nesta prova.");
        }

        $st = $pdo->prepare("SELECT * FROM respostas" . $filtroBase);
        $st->execute($paramsBase);
        $alunos = $st->fetchAll(PDO::FETCH_ASSOC);

        $totalRegistros = 0;
        $totalQuestoes  = 0;

        foreach ($alunos as $aluno) {
            $campos = [];
            $dados  = [':id' => $aluno['ID']];

            for ($i = 1; $i <= 100; $i++) {
                $resposta = strtoupper(trim((string) ($aluno["Q{$i}"] ?? '')));
                if (!in_array($resposta, $letras, true)) {
                    continue; // vazia ou já pontuada (0/1)
                }
                $validas = $multiplas[$i] ?? [strtoupper(trim((string) ($gabarito["Q{$i}"] ?? '')))];
                $campos[] = "`Q{$i}` = :q{$i}";
                $dados[":q{$i}"] = in_array($resposta, $validas, true) ? 1 : 0;
            }

            if ($campos) {
                $pdo->prepare("UPDATE respostas SET " . implode(', ', $campos) . " WHERE ID = :id")->execute($dados);
                $totalRegistros++;
                $totalQuestoes += count($campos);
            }
        }

        $pdo->commit();

        if ($totalRegistros > 0) {
            $retorno = ['sucesso', 'Correção concluída!', "{$totalRegistros} registro(s) e {$totalQuestoes} questão(ões) corrigidas."];
        } else {
            $retorno = ['aviso', 'Atenção!', $alunos
                ? 'Nenhuma questão pendente com letra (A-E). Todas já estavam pontuadas.'
                : 'Nenhum registro de respostas para os filtros selecionados.'];
        }
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $retorno = ['erro', 'Erro!', $erro->getMessage()];
    }

    responderCorrigir(['tipo' => $retorno[0], 'titulo' => $retorno[1], 'texto' => $retorno[2]]);
}

$listaPeriodos = $pdo->query("SELECT id, descricao FROM periodos ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);

/* [id, nome, rótulo, opções (valor => texto)] */
$filtros = [
    ['selectPeriodo', 'periodo', 'Período', array_column($listaPeriodos, 'descricao', 'id')],
    ['selectCelula', 'celula', 'Célula', []],
    ['selectProva', 'prova', 'Prova', []],
    ['selectSerie', 'serie', 'Série', $series],
];
?>

<link rel="stylesheet" href="<?= e(assetCorrigir('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetCorrigir('estilos/corrigir.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">corrigir</span>
</nav>

<section class="card alunos-card">
  <div class="corrigir-toolbar">
    <div class="corrigir-toolbar-titulo">
      <div class="card-title">Corretor de Provas</div>
      <div class="card-note">Converte as respostas (A a E) em acerto (1) ou erro (0)</div>
    </div>
    <div class="corrigir-toolbar-controles">
      <button type="button" class="btn-ghost corrigir-btn" id="btnLimpar">Limpar</button>
      <button type="button" class="btn-ghost corrigir-btn" id="btnConfigurar" hidden>
        <i class="ti ti-list-check" aria-hidden="true"></i>Configurar questões (<span id="qtdMultiplas">0</span>)
      </button>
      <button type="submit" form="formCorrigir" class="btn-primary corrigir-btn" id="btnCorrigir">
        <i class="ti ti-checks" aria-hidden="true"></i>Corrigir provas
      </button>
    </div>
  </div>

  <form class="corrigir-filtros" id="formCorrigir" novalidate>
    <?php foreach ($filtros as [$idSelect, $nomeSelect, $rotulo, $opcoes]): ?>
      <label class="corrigir-filtro"><span><?= $rotulo ?></span>
        <select name="<?= $nomeSelect ?>" id="<?= $idSelect ?>" <?= $opcoes ? '' : 'disabled' ?>>
          <option value="">Selecione...</option>
          <?php foreach ($opcoes as $valor => $texto): ?>
            <option value="<?= e($valor) ?>"><?= e($texto) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endforeach; ?>
    <?php foreach ([['cor', 'Gabarito', $cores], ['lingua', 'Língua', $linguas]] as [$nomeGrupo, $rotulo, $opcoes]): ?>
      <fieldset class="corrigir-grupo">
        <legend><?= $rotulo ?></legend>
        <div class="corrigir-radios">
          <?php foreach ($opcoes as $valor => $texto): ?>
            <label><input type="radio" name="<?= $nomeGrupo ?>" value="<?= e($valor) ?>"><?= e($texto) ?></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
    <?php endforeach; ?>

    <label class="corrigir-switch">
      <input type="checkbox" role="switch" name="tipo" value="multiplas" id="switchTipo">
      <span class="corrigir-trilho" aria-hidden="true"></span>
      <span>Várias respostas corretas por questão</span>
    </label>
  </form>
</section>

<!-- Modal: questões com várias respostas válidas -->
<div class="aluno-overlay" id="modalMultiplas" role="dialog" aria-modal="true" aria-label="Várias respostas válidas" hidden>
  <div class="aluno-dialog corrigir-dialog" tabindex="-1">
    <div class="aluno-head">
      <h3><i class="ti ti-list-check" aria-hidden="true"></i><span>Várias respostas válidas</span></h3>
      <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar"><i class="ti ti-x" aria-hidden="true"></i></button>
    </div>
    <div class="aluno-body">
      <p class="card-note">Digite o número da questão e toque em todas as letras corretas.</p>
      <div id="listaMultiplas" class="corrigir-linhas"></div>
      <button type="button" class="btn-ghost corrigir-btn" id="btnAddQuestao">
        <i class="ti ti-plus" aria-hidden="true"></i>Adicionar questão
      </button>
    </div>
    <div class="aluno-foot">
      <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
      <button type="button" class="btn-primary" id="btnSalvarMultiplas">Aplicar</button>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?= e(assetCorrigir('scripts/corrigir.js')) ?>"></script>