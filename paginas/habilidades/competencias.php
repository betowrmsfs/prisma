<?php
/**
 * PRISMA - Cadastro e Gerenciamento de Competências
 * Caminho: /prisma/paginas/simulados/competencias.php (blank.php?pagina=simulados/competencias)
 * Estilos: /prisma/estilos/alunos.css, /prisma/estilos/corrigir.css
 * Scripts: /prisma/scripts/competencias.js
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

if (!function_exists('assetComp')) {
    function assetComp(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

function responderComp(array $dados): void {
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

function compTabelaExiste(PDO $pdo, string $tabela): bool {
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabela)) {
        return false;
    }
    $st = $pdo->prepare("SHOW TABLES LIKE :t");
    $st->execute([':t' => $tabela]);
    return (bool) $st->fetchColumn();
}

function compListar(PDO $pdo, int $disciplinaId = 0, string $busca = ''): array {
    if (!compTabelaExiste($pdo, 'competencias')) {
        return [];
    }

    $temDisc = compTabelaExiste($pdo, 'disciplinas');
    $temHab  = compTabelaExiste($pdo, 'habilidades');

    $sql = "SELECT c.id,
                   c.disciplina,
                   c.codigo,
                   c.descricao"
        . ($temDisc ? ", COALESCE(d.codigo, '') AS cod_disciplina, COALESCE(d.nome, '') AS nome_disciplina" : ", '' AS cod_disciplina, '' AS nome_disciplina")
        . ($temHab ? ", (SELECT COUNT(*) FROM `habilidades` h WHERE h.competencia_id = c.id) AS qtd_habilidades" : ", 0 AS qtd_habilidades")
        . " FROM `competencias` c"
        . ($temDisc ? " LEFT JOIN `disciplinas` d ON d.id = c.disciplina" : "")
        . " WHERE 1=1";

    $params = [];
    if ($disciplinaId > 0) {
        $sql .= " AND c.disciplina = :disc";
        $params[':disc'] = $disciplinaId;
    }
    if ($busca !== '') {
        $sql .= " AND (c.codigo LIKE :busca OR c.descricao LIKE :busca)";
        $params[':busca'] = '%' . $busca . '%';
    }

    $sql .= " ORDER BY c.codigo ASC, c.descricao ASC, c.id ASC";

    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

$ajax = (string) ($_GET['ajax'] ?? '');

if ($ajax === 'listar') {
    responderComp(compListar(
        $pdo,
        (int) ($_GET['disciplina_id'] ?? 0),
        trim((string) ($_GET['busca'] ?? ''))
    ));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ajax === 'salvar') {
    try {
        if (!compTabelaExiste($pdo, 'competencias')) {
            throw new RuntimeException('Tabela competencias não encontrada no banco de dados.');
        }

        $id         = (int) ($_POST['id'] ?? 0);
        $disciplina = (int) ($_POST['disciplina_id'] ?? 0);
        $codigo     = trim((string) ($_POST['codigo'] ?? ''));
        $descricao  = trim((string) ($_POST['descricao'] ?? ''));

        if ($disciplina <= 0) {
            throw new RuntimeException('Selecione a disciplina.');
        }
        if ($codigo === '') {
            throw new RuntimeException('Informe o código da competência.');
        }
        if ($descricao === '') {
            throw new RuntimeException('Informe a descrição da competência.');
        }

        if ($id > 0) {
            $st = $pdo->prepare(
                "UPDATE `competencias`
                    SET `disciplina` = :disc,
                        `codigo`     = :cod,
                        `descricao`  = :desc
                  WHERE `id` = :id"
            );
            $st->execute([
                ':disc' => $disciplina,
                ':cod'  => $codigo,
                ':desc' => $descricao,
                ':id'   => $id,
            ]);
            $msg = 'Competência atualizada com sucesso.';
        } else {
            $st = $pdo->prepare(
                "INSERT INTO `competencias` (`disciplina`, `codigo`, `descricao`)
                 VALUES (:disc, :cod, :desc)"
            );
            $st->execute([
                ':disc' => $disciplina,
                ':cod'  => $codigo,
                ':desc' => $descricao,
            ]);
            $id  = (int) $pdo->lastInsertId();
            $msg = 'Competência cadastrada com sucesso.';
        }

        responderComp([
            'tipo'   => 'sucesso',
            'titulo' => 'Salvo!',
            'texto'  => $msg,
            'id'     => $id,
            'itens'  => compListar(
                $pdo,
                (int) ($_POST['filtro_disciplina'] ?? 0),
                trim((string) ($_POST['filtro_busca'] ?? ''))
            ),
        ]);
    } catch (Throwable $erro) {
        responderComp(['tipo' => 'erro', 'titulo' => 'Erro!', 'texto' => $erro->getMessage()]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ajax === 'excluir') {
    try {
        if (!compTabelaExiste($pdo, 'competencias')) {
            throw new RuntimeException('Tabela competencias não encontrada.');
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            throw new RuntimeException('Competência inválida.');
        }

        if (compTabelaExiste($pdo, 'habilidades')) {
            $stCheck = $pdo->prepare("SELECT COUNT(*) FROM `habilidades` WHERE `competencia_id` = :id");
            $stCheck->execute([':id' => $id]);
            if ((int) $stCheck->fetchColumn() > 0) {
                throw new RuntimeException('Não é possível excluir: existem habilidades vinculadas a esta competência.');
            }
        }

        $st = $pdo->prepare("DELETE FROM `competencias` WHERE `id` = :id");
        $st->execute([':id' => $id]);

        responderComp([
            'tipo'   => 'sucesso',
            'titulo' => 'Excluído!',
            'texto'  => 'Competência removida com sucesso.',
            'itens'  => compListar(
                $pdo,
                (int) ($_POST['filtro_disciplina'] ?? 0),
                trim((string) ($_POST['filtro_busca'] ?? ''))
            ),
        ]);
    } catch (Throwable $erro) {
        responderComp(['tipo' => 'erro', 'titulo' => 'Erro!', 'texto' => $erro->getMessage()]);
    }
}

$listaDisciplinas = compTabelaExiste($pdo, 'disciplinas')
    ? $pdo->query("SELECT id, COALESCE(codigo, '') AS codigo, COALESCE(nome, '') AS nome FROM `disciplinas` ORDER BY codigo ASC, nome ASC")->fetchAll(PDO::FETCH_ASSOC)
    : [];

$competenciasIniciais = compListar($pdo);
?>

<link rel="stylesheet" href="<?= e(assetComp('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetComp('estilos/corrigir.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">competencias</span>
</nav>

<section class="card alunos-card">
  <div class="corrigir-toolbar">
    <div class="corrigir-toolbar-titulo">
      <div class="card-title">Cadastro de Competências</div>
      <div class="card-note">Gerencie os eixos de competência vinculados às disciplinas da matriz de avaliação</div>
    </div>
    <div class="corrigir-toolbar-controles">
      <button type="button" class="btn-ghost corrigir-btn" id="btnLimparComp">Novo / Limpar</button>
      <button type="submit" form="formCompetencia" class="btn-primary corrigir-btn" id="btnSalvarComp">
        <i class="ti ti-device-floppy" aria-hidden="true"></i>Salvar Competência
      </button>
    </div>
  </div>

  <form class="corrigir-filtros" id="formCompetencia" novalidate>
    <input type="hidden" name="id" id="compId" value="">

    <label class="corrigir-filtro">
      <span>Disciplina</span>
      <select name="disciplina_id" id="compDisciplina">
        <option value="">Selecione...</option>
        <?php foreach ($listaDisciplinas as $dc): ?>
          <option value="<?= e($dc['id']) ?>"><?= e(trim($dc['codigo'] . ' ' . $dc['nome'])) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="corrigir-filtro">
      <span>Código</span>
      <input type="text" name="codigo" id="compCodigo" class="aluno-input" maxlength="30" placeholder="Ex: C1, MAT-C2, CH-C3">
    </label>

    <label class="corrigir-filtro" style="grid-column: 1 / -1;">
      <span>Descrição da competência</span>
      <input type="text" name="descricao" id="compDescricao" class="aluno-input" placeholder="Ex: Compreender e aplicar conceitos de funções e representação gráfica">
    </label>
  </form>

  <div style="margin-top:22px;padding-top:16px;border-top:1px solid rgba(15,23,42,0.12);">
    <div class="corrigir-toolbar" style="margin-bottom:10px;">
      <div class="card-title" style="font-size:15px;">Competências Cadastradas</div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <select id="filtroCompDisciplina" class="aluno-input" style="min-width:190px;height:36px;">
          <option value="">Todas as disciplinas</option>
          <?php foreach ($listaDisciplinas as $dc): ?>
            <option value="<?= e($dc['id']) ?>"><?= e(trim($dc['codigo'] . ' ' . $dc['nome'])) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="search" id="filtroCompBusca" class="aluno-input" style="min-width:220px;height:36px;" placeholder="Buscar código ou descrição...">
      </div>
    </div>

    <div class="table-responsive">
      <table class="tabela-prisma" id="tabelaCompetencias">
        <thead>
          <tr>
            <th>Código</th>
            <th>Disciplina</th>
            <th>Descrição</th>
            <th>Habilidades</th>
            <th>Ações</th>
          </tr>
        </thead>
        <tbody id="corpoCompetencias">
          <?php if (empty($competenciasIniciais)): ?>
            <tr><td colspan="5" class="card-note">Nenhuma competência cadastrada até o momento.</td></tr>
          <?php else: ?>
            <?php foreach ($competenciasIniciais as $cp): ?>
              <?php
                $rotDisc = trim((string) (($cp['cod_disciplina'] ?? '') . ' ' . ($cp['nome_disciplina'] ?? '')));
                if ($rotDisc === '') {
                    $rotDisc = 'Disciplina #' . (int) $cp['disciplina'];
                }
              ?>
              <tr
                data-id="<?= (int) $cp['id'] ?>"
                data-disciplina="<?= (int) $cp['disciplina'] ?>"
                data-codigo="<?= e($cp['codigo']) ?>"
                data-descricao="<?= e($cp['descricao']) ?>"
              >
                <td><strong><?= e($cp['codigo']) ?></strong></td>
                <td><?= e($rotDisc) ?></td>
                <td><?= e($cp['descricao']) ?></td>
                <td><?= (int) ($cp['qtd_habilidades'] ?? 0) ?></td>
                <td>
                  <button type="button" class="aluno-acao-btn editar btn-editar-comp" aria-label="Editar competência" title="Editar">
                    <i class="ti ti-pencil" aria-hidden="true"></i>
                  </button>
                  <button type="button" class="aluno-acao-btn excluir btn-excluir-comp" aria-label="Excluir competência" title="Excluir">
                    <i class="ti ti-trash" aria-hidden="true"></i>
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?= e(assetComp('scripts/competencias.js')) ?>"></script>