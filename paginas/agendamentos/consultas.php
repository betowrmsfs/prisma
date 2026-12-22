<?php
/**
 * PRISMA - Consultas de Agendamentos
 * Caminho: /prisma/paginas/agendamentos/consultas.php (blank.php?pagina=agendamentos/consultas)
 * Estilos: /prisma/estilos/consultas_agendamentos.css
 * Scripts: /prisma/scripts/consultas_agendamentos.js
 * Tabelas: agendamentos (id, usuarioId, recursoId, aulaId, dta, programa, link, observacao),
 *          usuarios (id, codigo, nome), recursos (id, nome, tipo), aulas (id, turno, ordem, inicio, termino)
 * Somente leitura: filtros por recurso/programa, data e turno; sem paginação.
 * Data padrão: dia atual. Campo de data vazio = todas as datas.
 * Foto do usuário: /prisma/uploads/usuarios/{codigo}.{jpg|jpeg|bmp|png|webp}
 * Incluído pelo template.php: $pdo, e() e asset() já estão disponíveis.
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

if (!function_exists('assetConsultaAgendamento')) {
    function assetConsultaAgendamento(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

$turnosConsulta = ['Matutino', 'Vespertino', 'Noturno'];
$iconesTurno    = ['Matutino' => 'ti-sun', 'Vespertino' => 'ti-sunset-2', 'Noturno' => 'ti-moon'];
$hojeIso        = date('Y-m-d');

if (!function_exists('dataBrConsulta')) {
    function dataBrConsulta(string $ymd): string {
        $d = DateTime::createFromFormat('Y-m-d', $ymd);
        return $d ? $d->format('d/m/Y') : $ymd;
    }
}

/**
 * Identifica se o primeiro nome é feminino ou masculino.
 * Regra: nomes terminados em "a" são considerados femininos, exceto
 * alguns nomes masculinos comuns que terminam em "a".
 */
if (!function_exists('generoPorNomeConsulta')) {
    function generoPorNomeConsulta(string $nomeCompleto): string {
        $partes       = preg_split('/\s+/', trim($nomeCompleto));
        $primeiro     = mb_strtolower($partes[0] ?? '', 'UTF-8');
        $excecoesMasc = ['luca', 'lucca', 'joshua', 'elias', 'josé', 'jose', 'matheus', 'thomas', 'nicolas', 'jonas'];

        if ($primeiro === '') {
            return 'masculino';
        }
        if (in_array($primeiro, $excecoesMasc, true)) {
            return 'masculino';
        }
        return mb_substr($primeiro, -1, null, 'UTF-8') === 'a' ? 'feminino' : 'masculino';
    }
}

/**
 * Recupera dados do usuário logado na sessão (id, codigo e nome).
 */
if (!function_exists('usuarioSessaoConsulta')) {
    function usuarioSessaoConsulta(PDO $pdo): array {
        $idSessao = (int) (
            $_SESSION['usuario_id']
            ?? $_SESSION['usuarioId']
            ?? $_SESSION['id_usuario']
            ?? $_SESSION['user_id']
            ?? $_SESSION['usuario']['id']
            ?? $_SESSION['id']
            ?? 0
        );

        if ($idSessao <= 0) {
            return ['id' => 0, 'codigo' => '', 'nome' => ''];
        }

        $stmt = $pdo->prepare('SELECT id, codigo, nome FROM usuarios WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $idSessao]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'id'     => (int) ($row['id'] ?? $idSessao),
            'codigo' => trim((string) ($row['codigo'] ?? '')),
            'nome'   => trim((string) ($row['nome'] ?? '')),
        ];
    }
}

/**
 * Foto pela coluna `codigo` da tabela `usuarios` em /prisma/uploads/usuarios/{codigo}.{ext}
 * Extensões permitidas: jpg, jpeg, bmp, png, webp.
 * Sem foto encontrada, usa a imagem padrão conforme o gênero estimado pelo nome.
 */
if (!function_exists('fotoUsuarioConsulta')) {
    function fotoUsuarioConsulta(string $codigoUsuario, string $nome, string $raiz): string {
        $codigoLimpo = preg_replace('/[^a-zA-Z0-9._-]/', '', trim($codigoUsuario));
        $extensoes   = ['jpg', 'jpeg', 'bmp', 'png', 'webp'];

        if ($codigoLimpo !== '') {
            $pastaRelativa = 'uploads/usuarios/';
            $pastasFisicas = array_unique(array_filter([
                $raiz !== '' ? $raiz . '/prisma/' . $pastaRelativa : '',
                str_replace('\\', '/', dirname(__DIR__, 2)) . '/' . $pastaRelativa,
            ]));

            foreach ($pastasFisicas as $pastaAbsoluta) {
                if (!is_dir($pastaAbsoluta)) {
                    continue;
                }
                foreach ($extensoes as $ext) {
                    foreach ([$ext, strtoupper($ext)] as $extVariacao) {
                        $nomeArquivo = $codigoLimpo . '.' . $extVariacao;
                        $caminhoFull = $pastaAbsoluta . $nomeArquivo;

                        if (is_file($caminhoFull)) {
                            return $pastaRelativa . rawurlencode($nomeArquivo) . '?v=' . filemtime($caminhoFull);
                        }
                    }
                }
            }
        }

        return assetConsultaAgendamento(generoPorNomeConsulta($nome) === 'feminino'
            ? 'imagens/imgSemFeminino.jpg'
            : 'imagens/imgSemMasculino.jpg');
    }
}

$raiz          = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$usuarioLogado = usuarioSessaoConsulta($pdo);

/* ==========================================================================
   FILTROS
   - Data: se o parâmetro não vier na URL, usa o dia atual.
   - Data enviada vazia: não filtra por data (mostra todas).
   ========================================================================== */
$busca       = trim((string) ($_GET['busca'] ?? ''));
$filtroTurno = trim((string) ($_GET['turno'] ?? ''));

if (array_key_exists('data', $_GET)) {
    $dataFiltro = trim((string) $_GET['data']);
    $dataObj    = DateTime::createFromFormat('Y-m-d', $dataFiltro);
    if ($dataFiltro !== '' && (!$dataObj || $dataObj->format('Y-m-d') !== $dataFiltro)) {
        $dataFiltro = $hojeIso;
    }
} else {
    $dataFiltro = $hojeIso;
}

$whereClauses = [];
$params       = [];

if ($busca !== '') {
    $termo = '%' . addcslashes($busca, '%_\\') . '%';
    $whereClauses[] = "(r.nome LIKE :busca_recurso OR g.programa LIKE :busca_programa)";
    $params[':busca_recurso']  = $termo;
    $params[':busca_programa'] = $termo;
}

if ($dataFiltro !== '') {
    $whereClauses[] = "g.dta = :dta";
    $params[':dta'] = $dataFiltro;
}

if ($filtroTurno !== '' && in_array($filtroTurno, $turnosConsulta, true)) {
    $whereClauses[] = "a.turno = :turno";
    $params[':turno'] = $filtroTurno;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

/* Filtro ativo além da data padrão (usado para mostrar o botão Limpar) */
$temFiltroAtivo = $busca !== '' || $filtroTurno !== '' || $dataFiltro !== $hojeIso;

/* ==========================================================================
   CONSULTA (todos os resultados que atendem aos filtros, sem paginação)
   ========================================================================== */
$stmtLista = $pdo->prepare(
    "SELECT g.id, g.usuarioId, g.dta, g.programa, g.link, g.observacao,
            r.nome AS recurso_nome, r.tipo AS recurso_tipo,
            a.turno, a.ordem, a.inicio, a.termino,
            u.codigo AS usuario_codigo,
            u.nome AS usuario_nome
       FROM agendamentos g
       JOIN recursos r ON r.id = g.recursoId
       JOIN aulas a ON a.id = g.aulaId
       LEFT JOIN usuarios u ON u.id = g.usuarioId"
    . $whereSql . "
      ORDER BY g.dta DESC,
               FIELD(a.turno, 'Matutino', 'Vespertino', 'Noturno') ASC,
               a.ordem ASC"
);
$stmtLista->execute($params);
$listaConsulta = $stmtLista->fetchAll(PDO::FETCH_ASSOC);
$totalConsulta = count($listaConsulta);

/* Renderiza contador, aviso de vazio e grade para atualização AJAX sem piscar */
$renderizarResultadosConsulta = function () use (
    $totalConsulta,
    $dataFiltro,
    $listaConsulta,
    $temFiltroAtivo,
    $iconesTurno,
    $usuarioLogado,
    $raiz
): void { ?>
  <div class="con-total">
    <?= $totalConsulta ?> agendamento<?= $totalConsulta === 1 ? '' : 's' ?> encontrado<?= $totalConsulta === 1 ? '' : 's' ?>
    <?php if ($dataFiltro !== ''): ?>
      em <?= e(dataBrConsulta($dataFiltro)) ?>
    <?php else: ?>
      em todas as datas
    <?php endif; ?>
  </div>

  <?php if (empty($listaConsulta)): ?>
    <div class="alunos-vazio">
      <?= $temFiltroAtivo
          ? 'Nenhum agendamento encontrado para os filtros informados.'
          : 'Nenhum agendamento cadastrado para hoje.' ?>
    </div>
  <?php else: ?>
    <div class="alunos-grid" id="gridConsultas">
      <?php foreach ($listaConsulta as $reg):
          $iconeTurno    = $iconesTurno[$reg['turno']] ?? 'ti-clock';
          $inicioCurto   = substr((string) $reg['inicio'], 0, 5);
          $terminoCurto  = substr((string) $reg['termino'], 0, 5);
          $linkReg       = (string) $reg['link'];
          $linkEhUrl     = (bool) preg_match('#^https?://#i', $linkReg);
          $obsReg        = trim((string) ($reg['observacao'] ?? ''));
          $nomeAgendou   = trim((string) ($reg['usuario_nome'] ?? '')) !== ''
              ? (string) $reg['usuario_nome']
              : ($usuarioLogado['nome'] !== '' ? $usuarioLogado['nome'] : 'Usuário');
          $codigoUsuario = trim((string) ($reg['usuario_codigo'] ?? '')) !== ''
              ? (string) $reg['usuario_codigo']
              : $usuarioLogado['codigo'];
          $srcFotoReg    = fotoUsuarioConsulta($codigoUsuario, $nomeAgendou, $raiz);
      ?>
        <article class="aluno-card">
          <!-- Topo: Data e Turno (turno vem da aula) -->
          <div class="con-card-topo">
            <span class="con-data-badge"><?= e(dataBrConsulta((string) $reg['dta'])) ?></span>
            <span class="con-tag">
              <i class="ti <?= e($iconeTurno) ?>" aria-hidden="true"></i>
              <?= e($reg['turno']) ?>
            </span>
          </div>

          <!-- Foto de 70px à esquerda; Aula, Recurso e Usuário alinhados à direita -->
          <div class="con-avatar-bloco">
            <img class="con-avatar" src="<?= e($srcFotoReg) ?>" alt="Foto de <?= e($nomeAgendou) ?>">
            <div class="con-topo-meta">
              <span class="con-aula-info">Aula <?= (int) $reg['ordem'] ?> · <?= e($inicioCurto) ?> – <?= e($terminoCurto) ?></span>
              <h4 class="aluno-card-nome" title="<?= e($reg['recurso_nome']) ?>"><?= e($reg['recurso_nome']) ?></h4>
              <div class="con-por" title="<?= e($nomeAgendou) ?>"><?= e($nomeAgendou) ?></div>
            </div>
          </div>

          <ul class="con-detalhes">
            <li><strong>Programa:</strong> <?= e($reg['programa']) ?></li>
            <li>
              <strong>Link:</strong>
              <?php if ($linkEhUrl): ?>
                <a href="<?= e($linkReg) ?>" target="_blank" rel="noopener noreferrer"><?= e($linkReg) ?></a>
              <?php else: ?>
                <?= e($linkReg) ?>
              <?php endif; ?>
            </li>
            <li class="con-obs"><strong>Obs.:</strong> <?= $obsReg !== '' ? e($obsReg) : 'Sem observação.' ?></li>
          </ul>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif;
};

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    if (ob_get_level() > 0) {
        ob_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    ob_start();
    $renderizarResultadosConsulta();
    $htmlResultados = (string) ob_get_clean();

    echo json_encode([
        'sucesso' => true,
        'html'    => $htmlResultados,
        'total'   => $totalConsulta,
    ], JSON_UNESCAPED_UNICODE);
    return;
}
?>

<link rel="stylesheet" href="<?= e(assetConsultaAgendamento('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetConsultaAgendamento('estilos/consultas_agendamentos.css')) ?>">

<!-- Caminho (Breadcrumb) no mesmo padrão da imagem -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">agendamentos</span>
  <span class="sep">/</span>
  <span class="atual">consultas</span>
</nav>

<section class="card alunos-card">
  <!-- Título e filtros (pesquisa, data, turno, botões) na mesma linha horizontal -->
  <div class="con-toolbar">
    <div class="con-toolbar-titulo">
      <div class="card-title">Consultas de agendamentos</div>
      <div class="card-note">Veja os horários reservados por recurso, programa, data e turno</div>
    </div>

    <div class="con-toolbar-controles">
      <form method="get" action="blank.php" class="con-filtro-form" id="formFiltroConsultas" role="search">
        <input type="hidden" name="pagina" value="agendamentos/consultas">

        <label class="con-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaConsulta" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar recurso ou programa..." aria-label="Buscar por recurso ou programa">
        </label>

        <label class="con-data-campo">
          <i class="ti ti-calendar" aria-hidden="true"></i>
          <input type="date" id="campoDataConsulta" name="data" value="<?= e($dataFiltro) ?>" aria-label="Filtrar por data">
        </label>

        <select name="turno" id="filtroTurnoConsulta" class="con-filtro-select" aria-label="Filtrar por turno">
          <option value="">Todos os turnos</option>
          <?php foreach ($turnosConsulta as $t): ?>
            <option value="<?= e($t) ?>" <?= $filtroTurno === $t ? 'selected' : '' ?>><?= e($t) ?></option>
          <?php endforeach; ?>
        </select>

        <button type="submit" class="btn-primary">
          <i class="ti ti-filter" aria-hidden="true"></i>Filtrar
        </button>

        <?php if ($temFiltroAtivo): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=agendamentos/consultas">Limpar</a>
        <?php endif; ?>
      </form>
    </div>
  </div>

  <div id="areaResultadosConsultas" data-hoje="<?= e($hojeIso) ?>">
    <?php $renderizarResultadosConsulta(); ?>
  </div>
</section>

<script src="<?= e(assetConsultaAgendamento('scripts/consultas_agendamentos.js')) ?>"></script>