<?php
/**
 * PRISMA - Anulação / Ajuste de Questão (Simulados)
 * Caminho: /prisma/paginas/simulados/anula.php (blank.php?pagina=simulados/anula)
 * Estilos: /prisma/estilos/anula.css
 * Scripts: /prisma/scripts/anula.js
 * Database: prisma
 * Tabelas: prisma.respostas, prisma.periodos, prisma.celulas, prisma.series, prisma.concursos
 */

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

function carregarPdoAnula(): ?PDO {
    global $pdo;
    $instancia = null;

    if (isset($pdo) && $pdo instanceof PDO) {
        $instancia = $pdo;
    } else {
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim(str_replace('\\', '/', (string) $_SERVER['DOCUMENT_ROOT']), '/') : '';
        $candidatos = [
            __DIR__ . '/config.php',
            __DIR__ . '/../config.php',
            __DIR__ . '/../../config.php',
            __DIR__ . '/../../../config.php',
            $docRoot !== '' ? $docRoot . '/config.php' : '',
            $docRoot !== '' ? $docRoot . '/prisma/config.php' : '',
            $docRoot !== '' ? $docRoot . '/includes/config.php' : '',
            $docRoot !== '' ? $docRoot . '/prisma/includes/config.php' : '',
            $docRoot !== '' ? $docRoot . '/conexao.php' : '',
            $docRoot !== '' ? $docRoot . '/prisma/conexao.php' : '',
        ];

        foreach ($candidatos as $arquivo) {
            if ($arquivo !== '' && is_file($arquivo)) {
                ob_start();
                require_once $arquivo;
                @ob_end_clean();
                if (isset($pdo) && $pdo instanceof PDO) {
                    $instancia = $pdo;
                    break;
                }
                if (isset($conn) && $conn instanceof PDO) {
                    $instancia = $conn;
                    $pdo = $conn;
                    break;
                }
            }
        }
    }

    if ($instancia instanceof PDO) {
        try {
            $instancia->exec("USE `prisma`");
        } catch (Throwable $ignore) {
            // Caso a conexão já esteja restrita ao database prisma
        }
        return $instancia;
    }

    return null;
}

$pdo = carregarPdoAnula();
if (!$pdo) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados prisma.</p></div>';
    return;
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
    echo '<!--JSON-->' . json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '<!--/JSON-->';
    exit;
}

$ajax = (string) ($_GET['ajax'] ?? '');

/* Séries filtradas pela célula selecionada */
if ($ajax === 'series') {
    $celula = (int) ($_GET['celula'] ?? 0);
    if ($celula <= 0) {
        responderAnula([]);
    }
    $st = $pdo->prepare(
        "SELECT id, descricao
           FROM prisma.series
          WHERE celula = :celula
       ORDER BY descricao ASC"
    );
    $st->execute([':celula' => $celula]);
    responderAnula($st->fetchAll(PDO::FETCH_ASSOC));
}

/* Provas filtradas por período e célula */
if ($ajax === 'provas') {
    $periodo = (int) ($_GET['periodo'] ?? 0);
    $celula  = (int) ($_GET['celula'] ?? 0);
    if ($periodo <= 0 || $celula <= 0) {
        responderAnula([]);
    }
    $st = $pdo->prepare(
        "SELECT id, descricao
           FROM prisma.concursos
          WHERE periodo = :periodo AND celula = :celula
       ORDER BY descricao ASC"
    );
    $st->execute([':periodo' => $periodo, ':celula' => $celula]);
    responderAnula($st->fetchAll(PDO::FETCH_ASSOC));
}

/* ==========================================================================
   ANULAÇÃO / AJUSTE (POST via AJAX, sem recarregar a página)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ajax === 'anular') {
    $periodo = (int) ($_POST['periodo'] ?? 0);
    $celula  = (int) ($_POST['celula'] ?? 0);
    $serie   = trim((string) ($_POST['serie'] ?? ''));
    $prova   = trim((string) ($_POST['prova'] ?? ''));
    $cor     = trim((string) ($_POST['cor'] ?? ''));
    $lingua  = trim((string) ($_POST['lingua'] ?? ''));
    $questao = (int) ($_POST['questao'] ?? 0);
    $valor   = (string) ($_POST['pontuacao'] ?? '');

    try {
        if ($periodo <= 0 || $celula <= 0 || $serie === '' || $prova === '' || !isset($cores[$cor], $linguas[$lingua], $valores[$valor])) {
            throw new RuntimeException('Selecione período, célula, série, prova, gabarito, língua e valor da questão.');
        }
        if ($questao < 1 || $questao > 100) {
            throw new RuntimeException('Número da questão inválido. Escolha entre 1 e 100.');
        }

        $colunaQuestao = "Q{$questao}";
        $st = $pdo->prepare(
            "UPDATE prisma.respostas
                SET `{$colunaQuestao}` = :pontuacao
              WHERE SERIE = :serie
                AND COR = :cor
                AND LINGUA = :lingua
                AND prova = :prova"
        );
        $st->execute([
            ':pontuacao' => (int) $valor,
            ':serie'     => $serie,
            ':cor'       => $cor,
            ':lingua'    => $lingua,
            ':prova'     => $prova,
        ]);
        $total = $st->rowCount();

        $retorno = $total > 0
            ? ['sucesso', 'Ajuste aplicado!', "Questão Q{$questao} atualizada em {$total} registro(s) da tabela respostas."]
            : ['aviso', 'Atenção!', 'Nenhum registro foi alterado: não há respostas para os filtros informados ou o valor já era esse.'];
    } catch (Throwable $erro) {
        $retorno = ['erro', 'Erro!', $erro->getMessage()];
    }

    responderAnula(['tipo' => $retorno[0], 'titulo' => $retorno[1], 'texto' => $retorno[2]]);
}

/* Carregamento inicial: Períodos e Células carregam junto com a página */
$listaPeriodos = $pdo->query("SELECT id, descricao FROM prisma.periodos ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);
$listaCelulas  = $pdo->query("SELECT id, descricao FROM prisma.celulas ORDER BY descricao ASC")->fetchAll(PDO::FETCH_ASSOC);

/* [id, nome, rótulo, opções (valor => texto), habilitadoInicial] */
$filtros = [
    ['selectPeriodo', 'periodo', 'Período', array_column($listaPeriodos, 'descricao', 'id'), true],
    ['selectCelula',  'celula',  'Célula',  array_column($listaCelulas, 'descricao', 'id'),  true],
    ['selectSerie',   'serie',   'Série',   [],                                                 false],
    ['selectProva',   'prova',   'Prova',   [],                                                 false],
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
      <div class="card-note">Atribui o mesmo valor a uma questão na tabela respostas por série, cor, língua e prova</div>
    </div>
    <div class="anula-toolbar-controles">
      <button type="button" class="btn-ghost anula-btn" id="btnLimpar">Limpar</button>
      <button type="submit" form="formAnula" class="btn-primary anula-btn" id="btnAnular">
        <i class="ti ti-ban" aria-hidden="true"></i>Aplicar ajuste
      </button>
    </div>
  </div>

  <form class="anula-filtros" id="formAnula" novalidate>
    <?php foreach ($filtros as [$idSelect, $nomeSelect, $rotulo, $opcoes, $habilitado]): ?>
      <label class="anula-filtro"><span><?= e($rotulo) ?></span>
        <select name="<?= e($nomeSelect) ?>" id="<?= e($idSelect) ?>" <?= $habilitado ? '' : 'disabled' ?>>
          <option value="">Selecione...</option>
          <?php foreach ($opcoes as $valor => $texto): ?>
            <option value="<?= e($valor) ?>"><?= e($texto) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endforeach; ?>

    <label class="anula-filtro anula-filtro-span2"><span>Nº da questão</span>
      <input type="number" name="questao" id="campoQuestao" min="1" max="100" placeholder="1 a 100" inputmode="numeric">
    </label>

    <?php foreach ([['cor', 'Gabarito (Cor)', $cores], ['lingua', 'Língua', $linguas], ['pontuacao', 'Valor da questão', $valores]] as [$nomeGrupo, $rotulo, $opcoes]): ?>
      <fieldset class="anula-grupo <?= $nomeGrupo === 'pontuacao' ? 'anula-grupo-total' : '' ?>">
        <legend><?= e($rotulo) ?></legend>
        <div class="anula-radios">
          <?php foreach ($opcoes as $valor => $texto): ?>
            <label><input type="radio" name="<?= e($nomeGrupo) ?>" value="<?= e($valor) ?>"><?= e($texto) ?></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
    <?php endforeach; ?>
  </form>
</section>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?= e(assetAnula('scripts/anula.js')) ?>"></script>

