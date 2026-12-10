<?php
/**
 * PRISMA - Anulação / Ajuste de Questão (Simulados)
 * Caminho: /prisma/paginas/simulados/anula.php (blank.php?pagina=simulados/anula)
 * Estilos: /prisma/estilos/anula.css
 * Scripts: /prisma/scripts/anula.js
 * Tabelas: respostas, periodos, celulas, concursos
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

if (!function_exists('assetAnula')) {
    function assetAnula(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

$cores   = ['1' => 'Gabarito 01', '2' => 'Gabarito 02', '3' => 'Gabarito 03'];
$linguas = ['1' => 'Inglês', '2' => 'Espanhol', '3' => 'Sem língua'];
$valores = ['1' => '+1 ponto (anulada / correta para todos)', '0' => '0 ponto (zerar questão)'];

/* Resposta AJAX: encerra o script para o template não acrescentar HTML */
function responderAnula(array $dados): void {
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
    responderAnula($st->fetchAll(PDO::FETCH_ASSOC));
}

if ($ajax === 'provas') {
    $st = $pdo->prepare(
        "SELECT id, descricao FROM concursos
          WHERE periodo = :periodo AND celula = :celula ORDER BY descricao ASC"
    );
    $st->execute([':periodo' => (int) ($_GET['periodo'] ?? 0), ':celula' => (int) ($_GET['celula'] ?? 0)]);
    responderAnula($st->fetchAll(PDO::FETCH_ASSOC));
}

/* ==========================================================================
   ANULAÇÃO / AJUSTE (POST via AJAX, sem recarregar a página)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ajax === 'anular') {
    $prova   = (int) ($_POST['prova'] ?? 0);
    $cor     = (string) ($_POST['cor'] ?? '');
    $lingua  = (string) ($_POST['lingua'] ?? '');
    $questao = (int) ($_POST['questao'] ?? 0);
    $valor   = (string) ($_POST['pontuacao'] ?? '');

    try {
        if ($prova <= 0 || !isset($cores[$cor], $linguas[$lingua], $valores[$valor])) {
            throw new RuntimeException('Selecione a prova, o gabarito, a língua e o valor da questão.');
        }
        if ($questao < 1 || $questao > 100) {
            throw new RuntimeException('Número da questão inválido. Escolha entre 1 e 100.');
        }

        $st = $pdo->prepare(
            "UPDATE respostas SET `Q{$questao}` = :pontuacao
              WHERE COR = :cor AND LINGUA = :lingua AND prova = :prova"
        );
        $st->execute([':pontuacao' => (int) $valor, ':cor' => $cor, ':lingua' => $lingua, ':prova' => $prova]);
        $total = $st->rowCount();

        $retorno = $total > 0
            ? ['sucesso', 'Ajuste aplicado!', "Questão Q{$questao} atualizada em {$total} registro(s)."]
            : ['aviso', 'Atenção!', 'Nenhum registro foi alterado: não há respostas para os filtros ou o valor já era esse.'];
    } catch (Throwable $erro) {
        $retorno = ['erro', 'Erro!', $erro->getMessage()];
    }

    responderAnula(['tipo' => $retorno[0], 'titulo' => $retorno[1], 'texto' => $retorno[2]]);
}

$listaPeriodos = $pdo->query("SELECT id, descricao FROM periodos ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);

/* [id, nome, rótulo, opções (valor => texto)] */
$filtros = [
    ['selectPeriodo', 'periodo', 'Período', array_column($listaPeriodos, 'descricao', 'id')],
    ['selectCelula', 'celula', 'Célula', []],
    ['selectProva', 'prova', 'Prova', []],
];
?>

<link rel="stylesheet" href="<?= e(assetAnula('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetAnula('estilos/anula.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">anula</span>
</nav>

<section class="card alunos-card">
  <div class="anula-toolbar">
    <div class="anula-toolbar-titulo">
      <div class="card-title">Anulação / Ajuste de Questão</div>
      <div class="card-note">Atribui o mesmo valor a uma questão para todos os alunos do filtro</div>
    </div>
    <div class="anula-toolbar-controles">
      <button type="button" class="btn-ghost anula-btn" id="btnLimpar">Limpar</button>
      <button type="submit" form="formAnula" class="btn-primary anula-btn" id="btnAnular">
        <i class="ti ti-ban" aria-hidden="true"></i>Aplicar ajuste
      </button>
    </div>
  </div>

  <form class="anula-filtros" id="formAnula" novalidate>
    <?php foreach ($filtros as [$idSelect, $nomeSelect, $rotulo, $opcoes]): ?>
      <label class="anula-filtro"><span><?= $rotulo ?></span>
        <select name="<?= $nomeSelect ?>" id="<?= $idSelect ?>" <?= $opcoes ? '' : 'disabled' ?>>
          <option value="">Selecione...</option>
          <?php foreach ($opcoes as $valor => $texto): ?>
            <option value="<?= e($valor) ?>"><?= e($texto) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endforeach; ?>
    <label class="anula-filtro"><span>Nº da questão</span>
      <input type="number" name="questao" id="campoQuestao" min="1" max="100" placeholder="1 a 100" inputmode="numeric">
    </label>

    <?php foreach ([['cor', 'Gabarito', $cores], ['lingua', 'Língua', $linguas], ['pontuacao', 'Valor da questão', $valores]] as [$nomeGrupo, $rotulo, $opcoes]): ?>
      <fieldset class="anula-grupo <?= $nomeGrupo === 'pontuacao' ? 'anula-grupo-total' : '' ?>">
        <legend><?= $rotulo ?></legend>
        <div class="anula-radios">
          <?php foreach ($opcoes as $valor => $texto): ?>
            <label><input type="radio" name="<?= $nomeGrupo ?>" value="<?= e($valor) ?>"><?= e($texto) ?></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
    <?php endforeach; ?>
  </form>
</section>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?= e(assetAnula('scripts/anula.js')) ?>"></script>