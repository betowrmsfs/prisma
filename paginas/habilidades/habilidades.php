<?php
/**
 * PRISMA - Cadastro e Gerenciamento de Habilidades
 * Caminho: /prisma/paginas/simulados/habilidades.php (blank.php?pagina=simulados/habilidades)
 * Estilos: /prisma/estilos/alunos.css, /prisma/estilos/corrigir.css
 * Scripts: /prisma/scripts/habilidades.js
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

if (!function_exists('assetHab')) {
    function assetHab(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

function responderHab(array $dados): void {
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

function habTabelaExiste(PDO $pdo, string $tabela): bool {
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabela)) {
        return false;
    }
    $st = $pdo->prepare("SHOW TABLES LIKE :t");
    $st->execute([':t' => $tabela]);
    return (bool) $st->fetchColumn();
}

function habListar(PDO $pdo, int $competenciaId = 0, int $disciplinaId = 0, string $busca = ''): array {
    if (!habTabelaExiste($pdo, 'habilidades') || !habTabelaExiste($pdo, 'competencias')) {
        return [];
    }

    $temDisc   = habTabelaExiste($pdo, 'disciplinas');
    $temMatriz = habTabelaExiste($pdo, 'prova_questoes_matriz');

    $sql = "SELECT h.id,
                   h.competencia_id,
                   h.codigo,
                   h.descricao,
                   COALESCE(h.recomendacao_estudo, '') AS recomendacao_estudo,
                   c.codigo AS cod_competencia,
                   c.descricao AS competencia_desc,
                   c.disciplina"
        . ($temDisc ? ", COALESCE(d.codigo, '') AS cod_disciplina, COALESCE(d.nome, '') AS nome_disciplina" : ", '' AS cod_disciplina, '' AS nome_disciplina")
        . ($temMatriz ? ", (SELECT COUNT(*) FROM `prova_questoes_matriz` qm WHERE qm.habilidade_id = h.id) AS qtd_questoes" : ", 0 AS qtd_questoes")
        . " FROM `habilidades` h"
        . " INNER JOIN `competencias` c ON c.id = h.competencia_id"
        . ($temDisc ? " LEFT JOIN `disciplinas` d ON d.id = c.disciplina" : "")
        . " WHERE 1=1";

    $params = [];
    if ($competenciaId > 0) {
        $sql .= " AND h.competencia_id = :comp";
        $params[':comp'] = $competenciaId;
    }
    if ($disciplinaId > 0) {
        $sql .= " AND c.disciplina = :disc";
        $params[':disc'] = $disciplinaId;
    }
    if ($busca !== '') {
        $sql .= " AND (h.codigo LIKE :busca OR h.descricao LIKE :busca OR h.recomendacao_estudo LIKE :busca)";
        $params[':busca'] = '%' . $busca . '%';
    }

    $sql .= " ORDER BY h.codigo ASC, h.descricao ASC, h.id ASC";

    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

$ajax = (string) ($_GET['ajax'] ?? '');

if ($ajax === 'listar') {
    responderHab(habListar(
        $pdo,
        (int) ($_GET['competencia_id'] ?? 0),
        (int) ($_GET['disciplina_id'] ?? 0),
        trim((string) ($_GET['busca'] ?? ''))
    ));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ajax === 'salvar') {
    try {
        if (!habTabelaExiste($pdo, 'habilidades')) {
            throw new RuntimeException('Tabela habilidades não encontrada no banco de dados.');
        }

        $id           = (int) ($_POST['id'] ?? 0);
        $competencia  = (int) ($_POST['competencia_id'] ?? 0);
        $codigo       = trim((string) ($_POST['codigo'] ?? ''));
        $descricao    = trim((string) ($_POST['descricao'] ?? ''));
        $recomendacao = trim((string) ($_POST['recomendacao_estudo'] ?? ''));

        if ($competencia <= 0) {
            throw new RuntimeException('Selecione a competência vinculada.');
        }
        if ($codigo === '') {
            throw new RuntimeException('Informe o código da habilidade.');
        }
        if ($descricao === '') {
            throw new RuntimeException('Informe a descrição da habilidade.');
        }

        if ($id > 0) {
            $st = $pdo->prepare(
                "UPDATE `habilidades`
                    SET `competencia_id`      = :comp,
                        `codigo`              = :cod,
                        `descricao`           = :desc,
                        `recomendacao_estudo` = :rec
                  WHERE `id` = :id"
            );
            $st->execute([
                ':comp' => $competencia,
                ':cod'  => $codigo,
                ':desc' => $descricao,
                ':rec'  => $recomendacao !== '' ? $recomendacao : null,
                ':id'   => $id,
            ]);
            $msg = 'Habilidade atualizada com sucesso.';
        } else {
            $st = $pdo->prepare(
                "INSERT INTO `habilidades` (`competencia_id`, `codigo`, `descricao`, `recomendacao_estudo`)
                 VALUES (:comp, :cod, :desc, :rec)"
            );
            $st->execute([
                ':comp' => $competencia,
                ':cod'  => $codigo,
                ':desc' => $descricao,
                ':rec'  => $recomendacao !== '' ? $recomendacao : null,
            ]);
            $id  = (int) $pdo->lastInsertId();
            $msg = 'Habilidade cadastrada com sucesso.';
        }

        responderHab([
            'tipo'   => 'sucesso',
            'titulo' => 'Salvo!',
            'texto'  => $msg,
            'id'     => $id,
            'itens'  => habListar(
                $pdo,
                (int) ($_POST['filtro_competencia'] ?? 0),
                (int) ($_POST['filtro_disciplina'] ?? 0),
                trim((string) ($_POST['filtro_busca'] ?? ''))
            ),
        ]);
    } catch (Throwable $erro) {
        responderHab(['tipo' => 'erro', 'titulo' => 'Erro!', 'texto' => $erro->getMessage()]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ajax === 'excluir') {
    try {
        if (!habTabelaExiste($pdo, 'habilidades')) {
            throw new RuntimeException('Tabela habilidades não encontrada.');
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            throw new RuntimeException('Habilidade inválida.');
        }

        if (habTabelaExiste($pdo, 'prova_questoes_matriz')) {
            $stCheck = $pdo->prepare("SELECT COUNT(*) FROM `prova_questoes_matriz` WHERE `habilidade_id` = :id");
            $stCheck->execute([':id' => $id]);
            if ((int) $stCheck->fetchColumn() > 0) {
                throw new RuntimeException('Não é possível excluir: existem questões da matriz vinculadas a esta habilidade.');
            }
        }

        $st = $pdo->prepare("DELETE FROM `habilidades` WHERE `id` = :id");
        $st->execute([':id' => $id]);

        responderHab([
            'tipo'   => 'sucesso',
            'titulo' => 'Excluído!',
            'texto'  => 'Habilidade removida com sucesso.',
            'itens'  => habListar(
                $pdo,
                (int) ($_POST['filtro_competencia'] ?? 0),
                (int) ($_POST['filtro_disciplina'] ?? 0),
                trim((string) ($_POST['filtro_busca'] ?? ''))
            ),
        ]);
    } catch (Throwable $erro) {
        responderHab(['tipo' => 'erro', 'titulo' => 'Erro!', 'texto' => $erro->getMessage()]);
    }
}

$listaDisciplinas = habTabelaExiste($pdo, 'disciplinas')
    ? $pdo->query("SELECT id, COALESCE(codigo, '') AS codigo, COALESCE(nome, '') AS nome FROM `disciplinas` ORDER BY codigo ASC, nome ASC")->fetchAll(PDO::FETCH_ASSOC)
    : [];

$listaCompetencias = habTabelaExiste($pdo, 'competencias')
    ? $pdo->query("SELECT id, disciplina, codigo, descricao FROM `competencias` ORDER BY codigo ASC, descricao ASC")->fetchAll(PDO::FETCH_ASSOC)
    : [];

$habilidadesIniciais = habListar($pdo);
?>

<link rel="stylesheet" href="<?= e(assetHab('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetHab('estilos/corrigir.css')) ?>">

<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">simulados</span>
  <span class="sep">/</span>
  <span class="atual">habilidades</span>
</nav>

<section class="card alunos-card">
  <div class="corrigir-toolbar">
    <div class="corrigir-toolbar-titulo">
      <div class="card-title">Cadastro de Habilidades</div>
      <div class="card-note">Gerencie os descritores (BNCC / Matriz ENEM) e recomendações de estudo vinculados às competências</div>
    </div>
    <div class="corrigir-toolbar-controles">
      <button type="button" class="btn-ghost corrigir-btn" id="btnLimparHab">Novo / Limpar</button>
      <button type="submit" form="formHabilidade" class="btn-primary corrigir-btn" id="btnSalvarHab">
        <i class="ti ti-device-floppy" aria-hidden="true"></i>Salvar Habilidade
      </button>
    </div>
  </div>

  <form class="corrigir-filtros" id="formHabilidade" novalidate>
    <input type="hidden" name="id" id="habId" value="">

    <label class="corrigir-filtro">
      <span>Competência</span>
      <select name="competencia_id" id="habCompetencia">
        <option value="">Selecione...</option>
        <?php foreach ($listaCompetencias as $cp): ?>
          <option value="<?= e($cp['id']) ?>" data-disciplina="<?= e($cp['disciplina']) ?>">
            <?= e($cp['codigo'] . ' — ' . $cp['descricao']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="corrigir-filtro">
      <span>Código</span>
      <input type="text" name="codigo" id="habCodigo" class="aluno-input" maxlength="40" placeholder="Ex: EM13MAT302, H07">
    </label>

    <label class="corrigir-filtro" style="grid-column: 1 / -1;">
      <span>Descrição da habilidade</span>
      <input type="text" name="descricao" id="habDescricao" class="aluno-input" placeholder="Ex: Construir modelos empregando funções polinomiais de 1º ou 2º graus">
    </label>

    <label class="corrigir-filtro" style="grid-column: 1 / -1;">
      <span>Recomendação de estudo (exibida no boletim diagnóstico quando o aluno errar)</span>
      <input type="text" name="recomendacao_estudo" id="habRecomendacao" class="aluno-input" placeholder="Ex: Revisar coeficiente angular, taxa de variação e leitura de gráficos">
    </label>
  </form>

  <div style="margin-top:22px;padding-top:16px;border-top:1px solid rgba(15,23,42,0.12);">
    <div class="corrigir-toolbar" style="margin-bottom:10px;">
      <div class="card-title" style="font-size:15px;">Habilidades Cadastradas</div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <select id="filtroHabDisciplina" class="aluno-input" style="min-width:175px;height:36px;">
          <option value="">Todas as disciplinas</option>
          <?php foreach ($listaDisciplinas as $dc): ?>
            <option value="<?= e($dc['id']) ?>"><?= e(trim($dc['codigo'] . ' ' . $dc['nome'])) ?></option>
          <?php endforeach; ?>
        </select>
        <select id="filtroHabCompetencia" class="aluno-input" style="min-width:200px;height:36px;">
          <option value="">Todas as competências</option>
          <?php foreach ($listaCompetencias as $cp): ?>
            <option value="<?= e($cp['id']) ?>" data-disciplina="<?= e($cp['disciplina']) ?>">
              <?= e($cp['codigo'] . ' — ' . $cp['descricao']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <input type="search" id="filtroHabBusca" class="aluno-input" style="min-width:210px;height:36px;" placeholder="Buscar código ou descrição...">
      </div>
    </div>

    <div class="table-responsive">
      <table class="tabela-prisma" id="tabelaHabilidades">
        <thead>
          <tr>
            <th>Código</th>
            <th>Competência / Disciplina</th>
            <th>Descrição</th>
            <th>Recomendação de estudo</th>
            <th>Questões</th>
            <th>Ações</th>
          </tr>
        </thead>
        <tbody id="corpoHabilidades">
          <?php if (empty($habilidadesIniciais)): ?>
            <tr><td colspan="6" class="card-note">Nenhuma habilidade cadastrada até o momento.</td></tr>
          <?php else: ?>
            <?php foreach ($habilidadesIniciais as $hb): ?>
              <?php
                $rotDisc = trim((string) (($hb['cod_disciplina'] ?? '') . ' ' . ($hb['nome_disciplina'] ?? '')));
                if ($rotDisc === '') {
                    $rotDisc = 'Disciplina #' . (int) $hb['disciplina'];
                }
              ?>
              <tr
                data-id="<?= (int) $hb['id'] ?>"
                data-competencia="<?= (int) $hb['competencia_id'] ?>"
                data-codigo="<?= e($hb['codigo']) ?>"
                data-descricao="<?= e($hb['descricao']) ?>"
                data-recomendacao="<?= e($hb['recomendacao_estudo']) ?>"
              >
                <td><strong><?= e($hb['codigo']) ?></strong></td>
                <td>
                  <strong><?= e($hb['cod_competencia']) ?></strong>: <?= e($hb['competencia_desc']) ?><br>
                  <span class="card-note"><?= e($rotDisc) ?></span>
                </td>
                <td><?= e($hb['descricao']) ?></td>
                <td><?= e($hb['recomendacao_estudo'] !== '' ? $hb['recomendacao_estudo'] : '—') ?></td>
                <td><?= (int) ($hb['qtd_questoes'] ?? 0) ?></td>
                <td>
                  <button type="button" class="aluno-acao-btn editar btn-editar-hab" aria-label="Editar habilidade" title="Editar">
                    <i class="ti ti-pencil" aria-hidden="true"></i>
                  </button>
                  <button type="button" class="aluno-acao-btn excluir btn-excluir-hab" aria-label="Excluir habilidade" title="Excluir">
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
<script src="<?= e(assetHab('scripts/habilidades.js')) ?>"></script>