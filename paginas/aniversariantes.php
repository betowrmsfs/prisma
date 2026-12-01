<?php
/**
 * PRISMA - Aniversariantes do dia (cards com foto, busca e paginação de 8 por página)
 * Caminho: /prisma/paginas/administracao/aniversariantes.php  (blank.php?pagina=administracao/aniversariantes)
 * Fonte: tabela geral (coluna nascimento) + tabela alunos (codigo, nome, sexo, situacao) via geral.alunoId = alunos.id
 * Fotos: /prisma/uploads/alunos/{codigo}.jpg  (codigo vindo da tabela alunos)
 * Incluído pelo template.php: $pdo, e() e asset() já estão disponíveis.
 */

if (!isset($pdo)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

$meses = [
    1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril', 5 => 'Maio', 6 => 'Junho',
    7 => 'Julho', 8 => 'Agosto', 9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro',
];

$por_pagina   = 8;
$hoje         = new DateTime('now', new DateTimeZone('America/Cuiaba'));
$diaHoje      = $hoje->format('m-d');           // compara mês e dia, ignorando o ano
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));

// Somente quem faz aniversário hoje; busca opcional por código ou nome (wildcards escapados)
$where  = " WHERE DATE_FORMAT(g.nascimento, '%m-%d') = :hoje";
$params = [':hoje' => $diaHoje];
if ($busca !== '') {
    $termo  = '%' . addcslashes($busca, '%_\\') . '%';
    $where .= " AND (a.codigo LIKE :busca_codigo OR a.nome LIKE :busca_nome)";
    $params[':busca_codigo'] = $termo;
    $params[':busca_nome']   = $termo;
}

$stmtTotal = $pdo->prepare(
    "SELECT COUNT(*)
       FROM geral g
       INNER JOIN alunos a ON a.id = g.alunoId" . $where
);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtLista = $pdo->prepare(
    "SELECT a.id, a.codigo, a.nome, a.sexo, a.situacao, g.nascimento
       FROM geral g
       INNER JOIN alunos a ON a.id = g.alunoId" . $where . "
      ORDER BY a.nome ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    $stmtLista->bindValue($chave, $valor);
}
$stmtLista->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtLista->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtLista->execute();
$listaAniversariantes = $stmtLista->fetchAll(PDO::FETCH_ASSOC);

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

/** Endereço da listagem para uma página, mantendo a busca ativa */
$linkPagina = function (int $p) use ($busca): string {
    $query = ['pagina' => 'administracao/aniversariantes', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    return 'blank.php?' . http_build_query($query);
};

/**
 * URL da foto do aluno: /prisma/uploads/alunos/{codigo}.(jpg|jpeg|png|webp)
 * Retorna null se nenhum arquivo existir para o código.
 */
$fotoAluno = function (string $codigo): ?string {
    $codigo = trim($codigo);
    if ($codigo === '' || preg_match('/[\/\\\\]|\.\./', $codigo)) {
        return null;
    }
    // Pasta física das fotos: tenta o caminho relativo ao arquivo e o caminho pelo DOCUMENT_ROOT
    $candidatas = [
        __DIR__ . '/../../uploads/alunos/',
        rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') . '/prisma/uploads/alunos/',
    ];
    $pasta = null;
    foreach ($candidatas as $candidata) {
        if (is_dir($candidata)) {
            $pasta = $candidata;
            break;
        }
    }
    if ($pasta === null) {
        return null;
    }
    // Varre a pasta: no Linux is_file() diferencia maiúsculas de minúsculas (.JPG não casa com .jpg)
    foreach (scandir($pasta) ?: [] as $arquivo) {
        if ($arquivo === '.' || $arquivo === '..') {
            continue;
        }
        $nomeBase = pathinfo($arquivo, PATHINFO_FILENAME);
        $extensao = strtolower(pathinfo($arquivo, PATHINFO_EXTENSION));
        if (strcasecmp($nomeBase, $codigo) === 0 && in_array($extensao, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return '/prisma/uploads/alunos/' . rawurlencode($arquivo);
        }
    }
    return null;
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
$anoAtual     = (int) $hoje->format('Y');
$dataHojeTxt  = $hoje->format('d/m/Y');
?>

<style>
  .aniv-card .card-head { flex-wrap: wrap; gap: 12px; }

  /* ---------- Botões padronizados (Pesquisar, Limpar) ---------- */
  .aniv-busca .btn-primary,
  .aniv-busca .aniv-limpar {
    height: 36px;
    min-width: 150px;
    padding: 0 16px;
    box-sizing: border-box;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    margin: 0;
    font-family: inherit;
    font-size: 13px;
    font-weight: 500;
    line-height: 1;
    border-radius: 8px;
    cursor: pointer;
    text-decoration: none;
    white-space: nowrap;
  }

  /* ---------- Busca ---------- */
  .aniv-busca {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 18px;
  }

  .aniv-campo {
    flex: 1;
    min-width: 220px;
    height: 36px;
    box-sizing: border-box;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 0 12px;
    border-radius: 8px;
    border: 0.5px solid var(--line-strong);
    background: var(--bg-800);
    color: var(--text-500);
  }
  .aniv-campo:focus-within {
    border-color: var(--gold);
    box-shadow: 0 0 0 3px rgba(212, 169, 79, 0.18);
  }
  .aniv-campo input {
    flex: 1;
    min-width: 0;
    height: 100%;
    border: none;
    background: transparent;
    color: var(--text-100);
    font-family: inherit;
    font-size: 13px;
    outline: none;
  }
  .aniv-campo input::placeholder { color: var(--text-600); }

  /* ---------- Grade de cards: 4 por linha ---------- */
  .aniv-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
  }

  .aniv-item {
    display: flex;
    flex-direction: column;
    min-width: 0;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    overflow: hidden;
    transition: transform 0.15s ease, box-shadow 0.15s ease;
  }
  .aniv-item:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(15, 23, 42, 0.08);
  }

  /* Barra de título: azul-marinho com texto branco (igual aos cards de avisos e documentos) */
  .aniv-item .aniv-topo {
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 0;
    padding: 10px 14px;
    background: #33445f !important;
    border-bottom: 1px solid #222d32;
  }
  .aniv-item .aniv-topo .aniv-nome {
    margin: 0;
    width: 100%;
    text-align: center;
    font-size: 13.5px;
    font-weight: 600;
    color: #ffffff !important;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  /* Corpo do cartão: fundo branco com letras escuras */
  .aniv-corpo {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 14px 14px 12px;
    text-align: center;
    background: #ffffff;
  }

  /* Moldura da foto com borda dourada (igual ao endereco.css): altura de 143 px */
  .aniv-foto {
    display: flex;
    justify-content: center;
    margin-top: 4px;
    margin-bottom: 4px;
    padding: 3px;
    border-radius: 14px;
    background: linear-gradient(135deg, #D4A94F, transparent 70%);
  }
  .aniv-foto img {
    display: block;
    height: 143px;
    width: auto;
    max-width: 100%;
    border-radius: 11px;
    background: #edf0f4;
  }

  /* Sem foto: quadrado de 143 px com as iniciais do nome, com a mesma moldura dourada */
  .aniv-foto .aniv-iniciais {
    width: 143px;
    height: 143px;
    border-radius: 11px;
    background: #edf0f4;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #33445f;
    font-size: 37px;
    font-weight: 600;
    letter-spacing: 0.02em;
  }

  .aniv-codigo {
    font-size: 11.5px;
    color: #4b5563;
    letter-spacing: 0.03em;
  }

  .aniv-meta {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 2px;
  }

  .aniv-sexo {
    font-size: 11px;
    color: #4b5563;
  }

  /* Data de nascimento (dd/mm) */
  .aniv-data {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 2px 9px;
    border-radius: 999px;
    border: 1px solid #cbd5e1;
    background: #e2e8f0;
    color: #33445f;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
  }
  .aniv-data i { font-size: 13px; color: inherit; }

  .aniv-idade {
    font-size: 11.5px;
    color: #4b5563;
  }

  .situacao-tag {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 2px 9px;
    border-radius: 999px;
    border: 0.5px solid;
    font-size: 11px;
    font-weight: 500;
    white-space: nowrap;
  }
  .situacao-tag.is-ativo   { color: #047857; background: #d1fae5; border-color: #a7f3d0; }
  .situacao-tag.is-inativo { color: #b91c1c; background: #fee2e2; border-color: #fecaca; }

  .aniv-vazio {
    padding: 32px 16px;
    text-align: center;
    color: var(--text-500);
    font-size: 13px;
  }

  /* ---------- Paginação ---------- */
  .paginacao-aniv {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 18px;
    font-size: 12.5px;
    color: var(--text-500);
  }
  .paginacao-aniv strong { color: var(--text-200); font-weight: 500; }

  .paginacao-aniv ul {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin: 0;
    padding: 0;
    list-style: none;
  }

  .paginacao-aniv a {
    min-width: 32px;
    height: 32px;
    padding: 0 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    border-radius: 8px;
    border: 0.5px solid var(--line-strong);
    color: var(--text-300);
    font-size: 12.5px;
    text-decoration: none;
    transition: background 0.15s, color 0.15s;
  }
  .paginacao-aniv a:hover { color: var(--text-100); background: var(--bg-600); }

  .paginacao-aniv li.active a {
    background: var(--gold);
    border-color: var(--gold);
    color: var(--bg-900);
    font-weight: 600;
  }
  .paginacao-aniv li.disabled a { opacity: 0.4; pointer-events: none; }

  /* ---------- Botão de mensagem por IA ---------- */
  .aniv-parabens {
    width: 30px;
    height: 30px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 999px;
    border: 1px solid #e8d49a;
    background: #fdf8e8;
    color: #9a7420;
    cursor: pointer;
    transition: background 0.15s, transform 0.15s;
  }
  .aniv-parabens:hover { background: #f7ecc8; transform: scale(1.08); }
  .aniv-parabens:focus-visible { outline: 2px solid #d4a94f; outline-offset: 2px; }
  .aniv-parabens i { font-size: 16px; }

  /* ---------- Responsivo ---------- */
  @media (max-width: 1100px) {
    .aniv-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
  }

  @media (max-width: 800px) {
    .aniv-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
  }

  @media (max-width: 560px) {
    .aniv-campo { min-width: 100%; }
    .aniv-busca .btn-primary,
    .aniv-busca .aniv-limpar { min-width: 120px; }
  }

  @media (prefers-reduced-motion: reduce) {
    .aniv-item { transition: none; }
  }
</style>

<section class="card aniv-card">
  <div class="card-head">
    <div>
      <div class="card-title">Aniversariantes do dia</div>
      <div class="card-note"><?= e($dataHojeTxt) ?> · <?= e($meses[(int) $hoje->format('n')]) ?></div>
    </div>
  </div>

  <form method="get" action="blank.php" class="aniv-busca" role="search">
    <input type="hidden" name="pagina" value="administracao/aniversariantes">
    <label class="aniv-campo">
      <i class="ti ti-search" aria-hidden="true"></i>
      <input type="text" name="busca" value="<?= e($busca) ?>"
             placeholder="Buscar por código ou nome" aria-label="Buscar aniversariante por código ou nome">
    </label>
    <button type="submit" class="btn-primary">Pesquisar</button>
    <?php if ($busca !== ''): ?>
      <a class="btn-ghost aniv-limpar" href="blank.php?pagina=administracao/aniversariantes">Limpar</a>
    <?php endif; ?>
  </form>

  <?php if (empty($listaAniversariantes)): ?>
    <div class="aniv-vazio">
      <?php if ($busca !== ''): ?>
        Nenhum aniversariante encontrado para "<?= e($busca) ?>" hoje.
      <?php else: ?>
        Nenhum aniversariante hoje.
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="aniv-grid" id="gridAniversariantes">
      <?php foreach ($listaAniversariantes as $aniv):
          $ativo      = strtoupper(trim((string) $aniv['situacao'])) === 'ATIVO';
          $foto       = $fotoAluno((string) $aniv['codigo']);
          $nascimento = new DateTime((string) $aniv['nascimento']);
          $idade      = $anoAtual - (int) $nascimento->format('Y');
      ?>
        <article class="aniv-item">

          <div class="aniv-topo">
            <h4 class="aniv-nome" title="<?= e($aniv['nome']) ?>"><?= e($aniv['nome']) ?></h4>
          </div>

          <div class="aniv-corpo">
          <div class="aniv-foto">
            <?php if ($foto !== null): ?>
              <img src="<?= e($foto) ?>" alt="Foto de <?= e($aniv['nome']) ?>" loading="lazy">
            <?php else: ?>
              <span class="aniv-iniciais" aria-hidden="true"><?= e($iniciaisAluno((string) $aniv['nome'])) ?></span>
            <?php endif; ?>
          </div>

          <div class="aniv-codigo">Código <?= e($aniv['codigo']) ?></div>

          <div class="aniv-meta">
            <span class="aniv-data">
              <i class="ti ti-cake" aria-hidden="true"></i>
              <?= e($nascimento->format('d/m')) ?>
            </span>
            <span class="aniv-sexo"><?= e($aniv['sexo']) ?></span>
          </div>

          <div class="aniv-meta">
            <span class="aniv-idade"><?= $idade ?> anos em <?= $anoAtual ?></span>
            <span class="situacao-tag <?= $ativo ? 'is-ativo' : 'is-inativo' ?>">
              <i class="ti <?= $ativo ? 'ti-circle-check' : 'ti-circle-x' ?>" aria-hidden="true"></i>
              <?= $ativo ? 'Ativo' : 'Inativo' ?>
            </span>
            <button type="button" class="aniv-parabens"
                    data-nome="<?= e($aniv['nome']) ?>"
                    data-sexo="<?= e((string) $aniv['sexo']) ?>"
                    data-idade="<?= (int) $idade ?>"
                    title="Gerar mensagem de parabéns" aria-label="Gerar mensagem de parabéns">
              <i class="ti ti-sparkles" aria-hidden="true"></i>
            </button>
          </div>
          </div>

        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($total_registros > 0): ?>
    <nav class="paginacao-aniv" aria-label="Paginação de aniversariantes">
      <span>
        Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> aniversariantes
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

<script>
(function () {
  var grid = document.getElementById('gridAniversariantes');
  if (!grid) return;

  var carregando = null;

  // Texto padrão de aniversário (o mesmo para todos os alunos; só o primeiro nome muda)
  function montarMensagem(primeiroNome) {
    return 'Olá, ' + primeiroNome + '!\n\n' +
      'Hoje é um dia especial e a equipe da escola deseja a você um feliz aniversário! ' +
      'Que este novo ciclo traga muita saúde, alegria, conquistas e realizações.\n\n' +
      'Continue brilhando e aproveite muito o seu dia! 🎉';
  }

  // Carrega o SweetAlert2 apenas quando necessário (se o template ainda não o tiver)
  function obterSwal() {
    if (window.Swal) return Promise.resolve(window.Swal);
    if (!carregando) {
      carregando = new Promise(function (ok, erro) {
        var s = document.createElement('script');
        s.src = 'https://cdn.jsdelivr.net/npm/sweetalert2@11';
        s.onload = function () { ok(window.Swal); };
        s.onerror = function () { erro(new Error('Falha ao carregar o SweetAlert2')); };
        document.head.appendChild(s);
      });
    }
    return carregando;
  }

  grid.addEventListener('click', function (ev) {
    var botao = ev.target.closest('.aniv-parabens');
    if (!botao) return;

    var nomeCompleto = botao.dataset.nome || '';
    var primeiroNome = nomeCompleto.split(' ')[0] || '';
    var mensagem = montarMensagem(primeiroNome);

    obterSwal().then(function (Swal) {
      Swal.fire({
        title: 'Feliz aniversário, ' + primeiroNome + '! 🎂',
        text: mensagem,              // text (não html): evita injeção de conteúdo
        showCancelButton: true,
        confirmButtonText: 'Copiar mensagem',
        cancelButtonText: 'Fechar',
        confirmButtonColor: '#33445f',
        cancelButtonColor: '#9ca3af',
        customClass: { popup: 'aniv-swal', title: 'aniv-swal-titulo' }
      }).then(function (res) {
        if (res.isConfirmed && navigator.clipboard) {
          navigator.clipboard.writeText(mensagem);
          Swal.fire({ icon: 'success', title: 'Copiado!', timer: 1200, showConfirmButton: false });
        }
      });
    }).catch(function (err) {
      alert(err.message || 'Erro ao exibir a mensagem.');
    });
  });
})();
</script>
</section>