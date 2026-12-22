<?php
/**
 * PRISMA - Cadastro de alunos (cards com foto, busca, paginação de 8 por página,
 * dados por seção em SweetAlert2 e exclusão)
 * Caminho: /prisma/paginas/administracao/alunos.php  (blank.php?pagina=administracao/alunos)
 * Estilos: /prisma/estilos/alunos.css
 * Scripts: /prisma/scripts/alunos.js
 * Fotos:   /prisma/uploads/alunos/{codigo}.jpg
 * Salvar/excluir: paginas/administracao/salvar_alunos.php
 * Dados por seção: paginas/administracao/dados_aluno.php
 * Incluído pelo template.php: $pdo, e() e asset() já estão disponíveis.
 */

if (!isset($pdo)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

/** Seções exibidas no topo de cada card (chave, título e ícone) */
$secoesDados = [
    'documentos' => ['titulo' => 'Documentos', 'icone' => 'ti-file-text'],
    'filiacao'   => ['titulo' => 'Filiação',   'icone' => 'ti-users-group'],
    'saude'      => ['titulo' => 'Saúde',      'icone' => 'ti-heartbeat'],
    'enderecos'  => ['titulo' => 'Endereço',   'icone' => 'ti-map-pin'],
    'geral'      => ['titulo' => 'Geral',      'icone' => 'ti-info-circle'],
];

$por_pagina   = 8;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));

// Filtro: código ou parte do nome (wildcards do LIKE são escapados)
$where  = '';
$params = [];
if ($busca !== '') {
    $termo  = '%' . addcslashes($busca, '%_\\') . '%';
    $where  = " WHERE codigo LIKE :busca_codigo OR nome LIKE :busca_nome";
    $params = [':busca_codigo' => $termo, ':busca_nome' => $termo];
}

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM alunos" . $where);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtAlunos = $pdo->prepare(
    "SELECT id, codigo, nome, sexo, situacao
       FROM alunos" . $where . "
      ORDER BY nome ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    $stmtAlunos->bindValue($chave, $valor);
}
$stmtAlunos->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtAlunos->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtAlunos->execute();
$listaAlunos = $stmtAlunos->fetchAll(PDO::FETCH_ASSOC);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

/** Endereço da listagem para uma página, mantendo a busca ativa */
$linkPagina = function (int $p) use ($busca): string {
    $query = ['pagina' => 'administracao/alunos', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    return 'blank.php?' . http_build_query($query);
};

/** Identifica se o nome/sexo é feminino ou masculino para imagem padrão */
$ehNomeFeminino = function (string $nome, string $sexo = ''): bool {
    $sexoLimpo = mb_strtolower(trim($sexo), 'UTF-8');
    if (in_array($sexoLimpo, ['f', 'fem', 'feminino'], true)) {
        return true;
    }
    if (in_array($sexoLimpo, ['m', 'masc', 'masculino'], true)) {
        return false;
    }

    $nomeLimpo = trim(mb_strtolower($nome, 'UTF-8'));
    if ($nomeLimpo === '') {
        return false;
    }

    $partes = preg_split('/\s+/u', $nomeLimpo);
    $primeiroNome = $partes[0] ?? '';

    $excecoesMasculinas = ['lucas', 'nicolas', 'elias', 'esdras', 'messias', 'barnabe', 'joshua', 'matthias'];
    if (in_array($primeiroNome, $excecoesMasculinas, true)) {
        return false;
    }

    $excecoesFemininas = ['beatriz', 'raquel', 'carmen', 'karen', 'ester', 'thais', 'iris'];
    if (in_array($primeiroNome, $excecoesFemininas, true)) {
        return true;
    }

    $ultimaLetra = mb_substr($primeiroNome, -1, 1, 'UTF-8');
    return in_array($ultimaLetra, ['a', 'e', 'i'], true);
};

/** Caminho web da foto do aluno, ou imagem padrão masculina/feminina se não existir */
$fotoAluno = function (string $codigo, string $nome = '', string $sexo = '') use ($ehNomeFeminino): ?string {
    if ($codigo !== '' && !preg_match('/[\/\\\\]|\.\./', $codigo)) {
        $arquivo = __DIR__ . '/../../uploads/alunos/' . $codigo . '.jpg';
        if (is_file($arquivo)) {
            return 'uploads/alunos/' . rawurlencode($codigo) . '.jpg?v=' . filemtime($arquivo);
        }
    }

    $arquivoPadrao = $ehNomeFeminino($nome, $sexo) ? 'imgSemFeminino.jpg' : 'imgSemMasculino.jpg';
    $caminhoPadrao = __DIR__ . '/../../uploads/alunos/' . $arquivoPadrao;
    if (is_file($caminhoPadrao)) {
        return 'uploads/alunos/' . $arquivoPadrao . '?v=' . filemtime($caminhoPadrao);
    }

    return '/prisma/uploads/alunos/' . $arquivoPadrao;
};

/** Iniciais do nome (primeira e última palavra) para quando não há foto */
$iniciaisAluno = function (string $nome): string {
    $partes = array_values(array_filter(preg_split('/\s+/u', trim($nome)), 'strlen'));
    if (empty($partes)) {
        return '?';
    }
    $primeira = mb_substr($partes[0], 0, 1, 'UTF-8');
    $ultima   = count($partes) > 1 ? mb_substr(end($partes), 0, 1, 'UTF-8') : '';
    return mb_strtoupper($primeira . $ultima, 'UTF-8');
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);
?>

<link rel="stylesheet" href="<?= asset('estilos/alunos.css') ?>">

<section class="card alunos-card">
  <div class="card-head">
    <div>
      <div class="card-title">Alunos</div>
      <div class="card-note">Relação de alunos cadastrados</div>
    </div>
    <button type="button" class="btn-primary" id="btnNovoAluno">
      <i class="ti ti-user-plus" aria-hidden="true"></i>Novo aluno
    </button>
  </div>

  <form method="get" action="blank.php" class="alunos-busca" role="search">
    <input type="hidden" name="pagina" value="administracao/alunos">
    <label class="alunos-busca-campo">
      <i class="ti ti-search" aria-hidden="true"></i>
      <input type="text" name="busca" value="<?= e($busca) ?>"
             placeholder="Buscar por código ou nome" aria-label="Buscar aluno por código ou nome">
    </label>
    <button type="submit" class="btn-primary">Pesquisar</button>
    <?php if ($busca !== ''): ?>
      <a class="btn-ghost alunos-limpar" href="blank.php?pagina=administracao/alunos">Limpar</a>
    <?php endif; ?>
  </form>

  <?php if (empty($listaAlunos)): ?>
    <div class="alunos-vazio">
      <?= $busca !== '' ? 'Nenhum aluno encontrado para "' . e($busca) . '".' : 'Nenhum aluno cadastrado.' ?>
    </div>
  <?php else: ?>
    <div class="alunos-grid" id="gridAlunos">
      <?php foreach ($listaAlunos as $aluno):
          $ativo   = strtoupper(trim((string) $aluno['situacao'])) === 'ATIVO';
          $foto    = $fotoAluno((string) $aluno['codigo'], (string) $aluno['nome'], (string) $aluno['sexo']);
          $idAluno = (int) $aluno['id'];
      ?>
        <article class="aluno-card">

          <!-- Topo: ícones de dados por seção -->
          <div class="aluno-acoes aluno-acoes-topo" role="group" aria-label="Dados do aluno">
            <?php foreach ($secoesDados as $chave => $secao):
                $rotulo = 'Visualizar ' . mb_strtolower($secao['titulo'], 'UTF-8');
            ?>
              <button type="button" class="aluno-acao-btn"
                      data-secao="<?= e($chave) ?>"
                      data-titulo="<?= e($secao['titulo']) ?>"
                      data-id="<?= $idAluno ?>"
                      title="<?= e($rotulo) ?>"
                      aria-label="<?= e($rotulo) ?>">
                <i class="ti <?= e($secao['icone']) ?>" aria-hidden="true"></i>
              </button>
            <?php endforeach; ?>
          </div>

          <div class="aluno-card-body">
            <div class="aluno-foto">
              <?php if ($foto !== null): ?>
                <img src="<?= e($foto) ?>" alt="Foto de <?= e($aluno['nome']) ?>" loading="lazy">
              <?php else: ?>
                <span class="aluno-iniciais" aria-hidden="true"><?= e($iniciaisAluno((string) $aluno['nome'])) ?></span>
              <?php endif; ?>
            </div>

            <div class="aluno-dados">
              <h4 class="aluno-card-nome" title="<?= e($aluno['nome']) ?>"><?= e($aluno['nome']) ?></h4>
              <div class="aluno-card-codigo">Código <?= e($aluno['codigo']) ?></div>

              <div class="aluno-card-meta">
                <span class="aluno-sexo"><?= e($aluno['sexo']) ?></span>
                <span class="situacao-tag <?= $ativo ? 'is-ativo' : 'is-inativo' ?>">
                  <i class="ti <?= $ativo ? 'ti-circle-check' : 'ti-circle-x' ?>" aria-hidden="true"></i>
                  <?= $ativo ? 'Ativo' : 'Inativo' ?>
                </span>
              </div>

              <!-- Base: alterar e excluir -->
              <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações do aluno">
                <button type="button" class="aluno-acao-btn"
                        data-acao="alterar"
                        data-id="<?= $idAluno ?>"
                        data-codigo="<?= e($aluno['codigo']) ?>"
                        data-nome="<?= e($aluno['nome']) ?>"
                        data-sexo="<?= e($aluno['sexo']) ?>"
                        data-situacao="<?= $ativo ? 'ATIVO' : 'INATIVO' ?>"
                        title="Alterar aluno" aria-label="Alterar aluno">
                  <i class="ti ti-pencil" aria-hidden="true"></i>
                </button>
                <button type="button" class="aluno-acao-btn excluir"
                        data-acao="excluir"
                        data-id="<?= $idAluno ?>"
                        data-nome="<?= e($aluno['nome']) ?>"
                        title="Excluir aluno" aria-label="Excluir aluno">
                  <i class="ti ti-trash" aria-hidden="true"></i>
                </button>
              </div>
            </div><!-- /.aluno-dados -->
          </div><!-- /.aluno-card-body -->

        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($total_registros > 0): ?>
    <nav class="paginacao-alunos" aria-label="Paginação de alunos">
      <span>
        Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> alunos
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
  <?php endif; ?>
</section>

<!-- Modal de inserção / alteração de aluno -->
<div class="aluno-overlay" id="modalAluno" role="dialog" aria-modal="true" aria-labelledby="modalAlunoTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form id="formAluno" novalidate>
      <input type="hidden" name="acao" id="campoAcao" value="inserir">
      <input type="hidden" name="id" id="campoId" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-user-plus" aria-hidden="true"></i>
          <span id="modalAlunoTitulo">Novo aluno</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-linha">
          <div class="aluno-campo">
            <label for="campoCodigo">Código</label>
            <input type="text" class="aluno-input" id="campoCodigo" name="codigo" maxlength="50" placeholder="Ex: MAT202601">
          </div>
          <div class="aluno-campo">
            <label for="campoSexo">Sexo</label>
            <select class="aluno-input" id="campoSexo" name="sexo">
              <option value="Não informado">Não informado</option>
              <option value="Masculino">Masculino</option>
              <option value="Feminino">Feminino</option>
            </select>
          </div>
          <div class="aluno-campo">
            <label for="campoSituacao">Situação</label>
            <select class="aluno-input" id="campoSituacao" name="situacao">
              <option value="ATIVO">Ativo</option>
              <option value="INATIVO">Inativo</option>
            </select>
          </div>
        </div>

        <div class="aluno-campo">
          <label for="campoNome">Nome *</label>
          <input type="text" class="aluno-input" id="campoNome" name="nome" maxlength="200" placeholder="Ex: Maria Oliveira">
        </div>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarAluno">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= asset('scripts/alunos.js') ?>"></script>