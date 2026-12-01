<?php
/**
 * PRISMA - Página Gerenciamento de Usuários (padrão da página de Responsáveis)
 * Local: /prisma/paginas/administracao/usuarios.php (incluída pelo template.php)
 * Estilos: /prisma/estilos/usuarios.css
 * Scripts: /prisma/scripts/usuarios.js
 * Salvar: paginas/administracao/salvar_usuario.php
 */

if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: ../blank.php?pagina=administracao/usuarios");
    exit();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($pdo)) {
    if (file_exists(__DIR__ . '/../includes/conexao.php')) {
        require_once __DIR__ . '/../includes/conexao.php';
    } elseif (file_exists(__DIR__ . '/../../includes/conexao.php')) {
        require_once __DIR__ . '/../../includes/conexao.php';
    }
}

if (!function_exists('e')) {
    function e($valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('asset')) {
    function asset(string $caminho): string
    {
        return htmlspecialchars($caminho, ENT_QUOTES, 'UTF-8');
    }
}

// Remove o arquivo de foto do disco, somente se estiver dentro de uploads/usuarios
if (!function_exists('excluirFotoArquivoUsuario')) {
    function excluirFotoArquivoUsuario($caminho_salvo)
    {
        if (empty($caminho_salvo) || preg_match('#^https?://#i', (string) $caminho_salvo)) {
            return;
        }
        $relativo   = preg_replace('#^prisma/#', '', ltrim((string) $caminho_salvo, '/'));
        $pasta_base = realpath(__DIR__ . '/../../uploads/usuarios');
        $arquivo    = realpath(__DIR__ . '/../../' . $relativo);
        if ($pasta_base && $arquivo && is_file($arquivo)
            && strpos($arquivo, $pasta_base . DIRECTORY_SEPARATOR) === 0) {
            @unlink($arquivo);
        }
    }
}

// Processamento de exclusão via AJAX
if (isset($_GET['acao']) && $_GET['acao'] === 'excluir' && isset($_GET['id'])) {
    $id_excluir = intval($_GET['id']);
    header('Content-Type: application/json; charset=utf-8');

    if (isset($pdo)) {
        try {
            $stmt_foto = $pdo->prepare("SELECT foto FROM usuarios WHERE id = :id");
            $stmt_foto->execute([':id' => $id_excluir]);
            $foto_excluir = $stmt_foto->fetchColumn();

            $pdo->prepare("DELETE FROM usuarios WHERE id = :id")->execute([':id' => $id_excluir]);

            // A foto só é removida depois que o registro foi excluído do banco
            excluirFotoArquivoUsuario($foto_excluir);

            echo json_encode(['sucesso' => true, 'mensagem' => 'Usuário excluído com sucesso!']);
        } catch (Exception $ex) {
            echo json_encode(['sucesso' => false, 'mensagem' => 'Não foi possível excluir o usuário.']);
        }
    } else {
        echo json_encode(['sucesso' => false, 'mensagem' => 'Erro de conexão.']);
    }
    exit();
}

// Primeiro e último nome, em maiúsculas, para o cabeçalho do card
if (!function_exists('usuarioNomeCabecalho')) {
    function usuarioNomeCabecalho($nome): string
    {
        $partes = array_values(array_filter(preg_split('/\s+/u', trim((string) $nome)), 'strlen'));
        if (empty($partes)) {
            return '';
        }
        $resultado = (count($partes) === 1) ? $partes[0] : $partes[0] . ' ' . end($partes);
        return mb_strtoupper($resultado, 'UTF-8');
    }
}

// Normaliza texto (remove acentos e deixa em minúsculas) para verificação de nome/sexo
if (!function_exists('usuarioNormalizarTexto')) {
    function usuarioNormalizarTexto(string $texto): string
    {
        $texto = mb_strtolower(trim($texto), 'UTF-8');
        $mapa  = [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
        ];
        return strtr($texto, $mapa);
    }
}

// Infere o sexo ('F' ou 'M') a partir do primeiro nome do usuário; na dúvida retorna 'M'
if (!function_exists('usuarioInferirSexoPorNome')) {
    function usuarioInferirSexoPorNome(string $nome): string
    {
        $nomeLimpo = trim($nome);
        if ($nomeLimpo === '') {
            return 'M';
        }

        $partes = preg_split('/[\s\-]+/u', $nomeLimpo);
        $primeiro = usuarioNormalizarTexto((string) ($partes[0] ?? ''));
        $primeiro = preg_replace('/[^a-z]/', '', $primeiro);

        if ($primeiro === '') {
            return 'M';
        }

        // Exceções comuns masculinos terminados em 'a' ou 'e'
        $excecoesMasculinas = [
            'luca', 'lucas', 'joshua', 'noah', 'elias', 'jonas', 'tomas', 'tobias',
            'matias', 'misael', 'samuel', 'rafael', 'gabriel', 'daniel', 'miguel',
            'emanuel', 'israel', 'ezequiel', 'davi', 'levi', 'joao', 'paulo', 'pedro',
            'jose', 'andre', 'felipe', 'guilherme', 'henrique', 'jorge', 'caio',
            'fabio', 'marcio', 'claudio', 'mauricio', 'rogerio', 'sergio', 'vinicio',
            'murilo', 'otavio', 'danilo', 'camilo', 'renato', 'eduardo', 'fernando',
            'ricardo', 'roberto', 'carlos', 'marcos', 'luiz', 'luis', 'igor', 'vitor',
            'victor', 'arthur', 'artur', 'heitor', 'bernardo', 'theo', 'teo', 'enzo',
            'lorenzo', 'benjamin', 'benicio', 'gustavo', 'leonardo', 'rodrigo', 'tiago',
            'thiago', 'bruno', 'diego', 'alan', 'allan', 'alex', 'andre', 'ari',
        ];
        if (in_array($primeiro, $excecoesMasculinas, true)) {
            return 'M';
        }

        // Exceções comuns femininos terminados em consoante ou 'o'
        $excecoesFemininas = [
            'raquel', 'rachel', 'esther', 'ester', 'isabel', 'isabela', 'miriam',
            'deborah', 'debora', 'beatriz', 'ines', 'iris', 'ingrid', 'thais', 'tais',
            'laís', 'lais', 'alice', 'beatrice', 'chloe', 'zoe', 'naomi', 'ruth',
            'mary', 'kelly', 'kimberly', 'jennifer', 'michelle', 'simone', 'tatiane',
            'eliane', 'roseane', 'solange', 'edilene', 'iracema', 'marlene', 'arlene',
        ];
        if (in_array($primeiro, $excecoesFemininas, true)) {
            return 'F';
        }

        // Terminações tipicamente femininas em português
        if (preg_match('/(a|ela|ina|isa|ita|iza|ice|ine|ise|ite|ize|ane|ene|one|une|riz)$/', $primeiro)) {
            return 'F';
        }

        return 'M';
    }
}

// Resolve o caminho da foto do usuário ou retorna imgSemMasculino.jpg / imgSemFeminino.jpg em /prisma/uploads/usuarios/
if (!function_exists('usuarioResolverFoto')) {
    function usuarioResolverFoto($foto, $raiz, string $nomeUsuario = '', string $codigoUsuario = ''): string
    {
        $pastaWeb = '/prisma/uploads/usuarios/';
        $pastaFisica = __DIR__ . '/../../uploads/usuarios/';
        $sexo = usuarioInferirSexoPorNome($nomeUsuario);
        $padraoArquivo = ($sexo === 'F') ? 'imgSemFeminino.jpg' : 'imgSemMasculino.jpg';
        $padraoWeb = $pastaWeb . $padraoArquivo;

        $foto = trim((string) $foto);
        if ($foto !== '') {
            if (filter_var($foto, FILTER_VALIDATE_URL)) {
                return $foto;
            }

            $limpo = ltrim($foto, '/');
            $candidatos = [
                '/prisma/' . $limpo,
                '/' . $limpo,
                $pastaWeb . basename($limpo),
            ];

            if ($raiz !== '') {
                foreach ($candidatos as $candidato) {
                    if (is_file($raiz . $candidato)) {
                        $mtime = @filemtime($raiz . $candidato);
                        return $candidato . ($mtime ? '?v=' . $mtime : '');
                    }
                }
            }

            $arquivoDireto = $pastaFisica . basename($limpo);
            if (is_file($arquivoDireto)) {
                $mtime = @filemtime($arquivoDireto);
                return $pastaWeb . rawurlencode(basename($limpo)) . ($mtime ? '?v=' . $mtime : '');
            }
        }

        // Tenta localizar imagem associada ao código ou nome normalizado dentro de /prisma/uploads/usuarios
        $chavesBusca = [];
        if ($codigoUsuario !== '') {
            $chavesBusca[] = preg_replace('/[^a-zA-Z0-9_-]/', '', $codigoUsuario);
        }
        if ($nomeUsuario !== '') {
            $slugNome = preg_replace('/[^a-z0-9]+/', '_', usuarioNormalizarTexto($nomeUsuario));
            $slugNome = trim((string) $slugNome, '_');
            if ($slugNome !== '') {
                $chavesBusca[] = $slugNome;
            }
        }

        $extensoes = ['jpg', 'jpeg', 'png', 'webp'];
        foreach ($chavesBusca as $chave) {
            if ($chave === '') {
                continue;
            }
            foreach ($extensoes as $ext) {
                $nomeArq = $chave . '.' . $ext;
                $caminhoFisico = $pastaFisica . $nomeArq;
                if (is_file($caminhoFisico)) {
                    $mtime = @filemtime($caminhoFisico);
                    return $pastaWeb . rawurlencode($nomeArq) . ($mtime ? '?v=' . $mtime : '');
                }
            }
        }

        $caminhoPadraoFisico = $pastaFisica . $padraoArquivo;
        if (is_file($caminhoPadraoFisico)) {
            $mtimePadrao = @filemtime($caminhoPadraoFisico);
            return $padraoWeb . ($mtimePadrao ? '?v=' . $mtimePadrao : '');
        }

        return $padraoWeb;
    }
}

$raiz_site = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');

// Parâmetros de Filtro e Paginação
$filtro_nome  = trim((string) ($_GET['filtro_nome'] ?? ''));
$filtro_cargo = trim((string) ($_GET['filtro_cargo'] ?? ''));
$filtro_ativo = trim((string) ($_GET['filtro_ativo'] ?? ''));

$usuarios_lista         = [];
$cargos_lista           = [];
$totais_cargo           = [];
$linhas_totais_cargos   = [];
$total_geral_usuarios   = 0;
$total_registros        = 0;
$total_paginas          = 1;
$pagina_atual           = isset($_GET['p']) ? max(1, intval($_GET['p'])) : 1;
$por_pagina             = 10;

if (isset($pdo)) {
    $where_clauses = [];
    $params        = [];

    // Pesquisa por NOME, CÓDIGO ou E-MAIL, palavra por palavra
    if ($filtro_nome !== '') {
        $termo_normalizado = preg_replace('/\s+/u', ' ', $filtro_nome);
        $palavras = array_filter(explode(' ', trim($termo_normalizado)), 'strlen');
        $i = 0;
        foreach ($palavras as $palavra) {
            $chave_nome   = ':busca_nome_' . $i;
            $chave_codigo = ':busca_cod_' . $i;
            $chave_email  = ':busca_email_' . $i;
            $where_clauses[] = "(usuarios.nome LIKE $chave_nome OR usuarios.codigo LIKE $chave_codigo OR usuarios.email LIKE $chave_email)";
            $params[$chave_nome]   = '%' . $palavra . '%';
            $params[$chave_codigo] = '%' . $palavra . '%';
            $params[$chave_email]  = '%' . $palavra . '%';
            $i++;
        }
    }

    if ($filtro_cargo !== '') {
        $where_clauses[] = "usuarios.cargo = :filtro_cargo";
        $params[':filtro_cargo'] = $filtro_cargo;
    }

    if ($filtro_ativo !== '') {
        $where_clauses[] = "UPPER(TRIM(usuarios.ativo)) = :filtro_ativo";
        $params[':filtro_ativo'] = strtoupper($filtro_ativo);
    }

    $sql_where = !empty($where_clauses) ? " WHERE " . implode(" AND ", $where_clauses) : "";

    $stmt_total = $pdo->prepare("SELECT COUNT(*) FROM usuarios" . $sql_where);
    foreach ($params as $key => $val) {
        $stmt_total->bindValue($key, $val);
    }
    $stmt_total->execute();
    $total_registros = (int) $stmt_total->fetchColumn();
    $total_paginas   = max(1, (int) ceil($total_registros / $por_pagina));

    if ($pagina_atual > $total_paginas) {
        $pagina_atual = $total_paginas;
    }

    $offset = ($pagina_atual - 1) * $por_pagina;

    $sql_busca = "SELECT usuarios.id, usuarios.codigo, usuarios.nome, usuarios.email, usuarios.celular,
                         usuarios.foto, usuarios.cargo AS cargo_id, usuarios.ativo,
                         funcoes.cargo AS descricao_cargo
                  FROM usuarios
                  LEFT JOIN funcoes ON usuarios.cargo = funcoes.id"
                . $sql_where . "
                  ORDER BY usuarios.nome ASC
                  LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql_busca);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $usuarios_lista = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt_cargos  = $pdo->query("SELECT id, cargo FROM funcoes WHERE cargo IS NOT NULL AND cargo != '' ORDER BY cargo ASC");
    $cargos_lista = $stmt_cargos->fetchAll(PDO::FETCH_ASSOC);

    // Totalização por cargo com contagem de ativos e inativos
    $totais_where_sql = "";
    $totais_params    = [];
    if ($filtro_ativo !== '') {
        $totais_where_sql = " AND UPPER(TRIM(usuarios.ativo)) = :f_ativo";
        $totais_params[':f_ativo'] = strtoupper($filtro_ativo);
    }

    $sql_totais = "
        SELECT f.id AS cargo_id,
               COALESCE(NULLIF(f.cargo, ''), 'Sem cargo') AS cargo_nome,
               (SELECT COUNT(*) FROM usuarios WHERE usuarios.cargo = f.id" . $totais_where_sql . ") AS total,
               (SELECT COUNT(*) FROM usuarios WHERE usuarios.cargo = f.id AND UPPER(TRIM(usuarios.ativo)) = 'ATIVO'" . $totais_where_sql . ") AS total_ativos,
               (SELECT COUNT(*) FROM usuarios WHERE usuarios.cargo = f.id AND UPPER(TRIM(usuarios.ativo)) <> 'ATIVO'" . $totais_where_sql . ") AS total_inativos
        FROM funcoes f
        WHERE f.cargo IS NOT NULL AND f.cargo != ''
        ORDER BY cargo_nome ASC
    ";
    $stmt_totais = $pdo->prepare($sql_totais);
    foreach ($totais_params as $k => $v) {
        $stmt_totais->bindValue($k, $v);
    }
    $stmt_totais->execute();
    $totais_cargo         = $stmt_totais->fetchAll(PDO::FETCH_ASSOC);
    $total_geral_usuarios = array_sum(array_column($totais_cargo, 'total'));

    // Distribuição equilibrada: no máximo 5 cards por linha
    $max_por_linha = 5;
    $total_cargos  = count($totais_cargo);
    if ($total_cargos > 0) {
        $num_linhas = (int) ceil($total_cargos / $max_por_linha);
        $base       = intdiv($total_cargos, $num_linhas);
        $sobra      = $total_cargos % $num_linhas;
        $posicao    = 0;
        for ($l = 0; $l < $num_linhas; $l++) {
            $tamanho = $base + ($l < $sobra ? 1 : 0);
            $linhas_totais_cargos[] = array_slice($totais_cargo, $posicao, $tamanho);
            $posicao += $tamanho;
        }
    }
}

// Aviso da pesquisa sem resultados
$aviso_pesquisa = null;
if ($filtro_nome !== '' && $total_registros === 0) {
    $aviso_pesquisa = ['tipo' => 'nao_encontrado'];
}

// Versão dos arquivos estáticos (evita cache do navegador)
$url_css_usuarios    = '/prisma/estilos/usuarios.css';
$url_js_usuarios     = '/prisma/scripts/usuarios.js';
$versao_css_usuarios = @filemtime($raiz_site . $url_css_usuarios) ?: 1;
$versao_js_usuarios  = @filemtime($raiz_site . $url_js_usuarios) ?: 1;
?>

<!-- Estilos da página de Usuários (padrão PRISMA) -->
<link rel="stylesheet" href="<?= asset($url_css_usuarios . '?v=' . $versao_css_usuarios) ?>">

<!-- Cabeçalho da Página (padrão PRISMA) -->
<section class="greeting usr-greeting">
  <div>
    <h2>Gerenciamento de Usuários</h2>
    <p>Relação de usuários cadastrados no sistema.</p>
  </div>
  <nav class="usr-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Administração</span>
    <span>/</span>
    <strong>Usuários</strong>
  </nav>
</section>

<!-- Card de Pesquisa / Filtros -->
<section class="card usr-filter-card">
  <form method="GET" action="blank.php" class="usr-filter-form" role="search">
    <input type="hidden" name="pagina" value="administracao/usuarios">

    <div class="usr-filter-field">
      <label for="filtro_nome">Pesquisar por Nome, Código ou E-mail</label>
      <div class="usr-input-icon">
        <i class="fa fa-search"></i>
        <input type="text" id="filtro_nome" name="filtro_nome" value="<?= e($filtro_nome) ?>" placeholder="Digite qualquer parte do nome, código ou e-mail...">
      </div>
    </div>

    <div class="usr-filter-field usr-filter-cargo">
      <label for="filtro_cargo">Cargo</label>
      <div class="usr-input-icon">
        <i class="fa fa-briefcase"></i>
        <select id="filtro_cargo" name="filtro_cargo">
          <option value="">Todos os cargos</option>
          <?php foreach ($cargos_lista as $c): ?>
            <option value="<?= e($c['id']) ?>" <?= ((string) $filtro_cargo === (string) $c['id']) ? 'selected' : '' ?>><?= e($c['cargo']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="usr-filter-field usr-filter-situacao">
      <label for="filtro_ativo">Situação</label>
      <div class="usr-input-icon">
        <i class="fa fa-check-circle"></i>
        <select id="filtro_ativo" name="filtro_ativo">
          <option value="">Todos (ativos e inativos)</option>
          <option value="ATIVO" <?= ($filtro_ativo === 'ATIVO') ? 'selected' : '' ?>>Ativo</option>
          <option value="INATIVO" <?= ($filtro_ativo === 'INATIVO') ? 'selected' : '' ?>>Inativo</option>
        </select>
      </div>
    </div>

    <div class="usr-filter-actions">
      <button type="submit" class="btn-prisma btn-prisma-primary">
        <i class="fa fa-filter"></i> Filtrar
      </button>
      <?php if ($filtro_nome !== '' || $filtro_cargo !== '' || $filtro_ativo !== ''): ?>
        <a href="blank.php?pagina=administracao/usuarios" class="btn-prisma btn-prisma-ghost" title="Limpar Filtros">
          <i class="fa fa-times"></i> Limpar
        </a>
      <?php endif; ?>
    </div>
  </form>
</section>

<!-- Card Principal de Listagem -->
<section class="card">
  <div class="card-head">
    <div>
      <div class="card-title">Lista de Usuários</div>
      <div class="card-note">
        Total: <span id="contadorRegistros"><?= number_format($total_registros, 0, ',', '.') ?></span> registro(s)
      </div>
    </div>

    <button type="button" class="btn-prisma btn-prisma-primary" onclick="abrirModalNovo();">
      <i class="fa fa-user-plus"></i> Novo Usuário
    </button>
  </div>

  <!-- Totalização por cargo (carregada fixa no início) -->
  <?php if (!empty($linhas_totais_cargos)): ?>
    <div class="totais-area-wrapper">
      <div class="totais-area-titulo">
        <i class="fa fa-bar-chart"></i> Usuários por Cargo
        <span>(total geral: <strong><?= (int) $total_geral_usuarios ?></strong>)</span>
      </div>

      <?php foreach ($linhas_totais_cargos as $linha): ?>
        <div class="totais-linha">
          <?php foreach ($linha as $t): ?>
            <?php
                $qtd_cargo    = (int) $t['total'];
                $qtd_ativos   = (int) $t['total_ativos'];
                $qtd_inativos = (int) $t['total_inativos'];
                $percentual   = $total_geral_usuarios > 0
                    ? round(($qtd_cargo / $total_geral_usuarios) * 100)
                    : 0;
                $params_url = ['pagina' => 'administracao/usuarios', 'filtro_cargo' => $t['cargo_id']];
                if ($filtro_ativo !== '') {
                    $params_url['filtro_ativo'] = $filtro_ativo;
                }
                if ($filtro_nome !== '') {
                    $params_url['filtro_nome'] = $filtro_nome;
                }
                $url_cargo = 'blank.php?' . http_build_query($params_url);
            ?>
            <div class="totais-col">
              <a href="<?= e($url_cargo) ?>" class="totais-area-card" title="Filtrar por cargo: <?= e($t['cargo_nome']) ?>">
                <div class="totais-area-topo">
                  <div class="totais-area-numero"><?= $qtd_cargo ?></div>
                  <div class="totais-area-meio">
                    <div class="totais-area-barra">
                      <span style="width: <?= $percentual ?>%;"></span>
                    </div>
                    <div class="totais-area-pct"><?= $percentual ?>% do total</div>
                  </div>
                </div>
                <div class="totais-area-status">
                  <span class="status-badge-ativo"><i class="fa fa-check-circle"></i> <?= $qtd_ativos ?> ativos</span>
                  <span class="status-badge-inativo"><i class="fa fa-times-circle"></i> <?= $qtd_inativos ?> inativos</span>
                </div>
                <div class="totais-area-nome"><?= e($t['cargo_nome']) ?></div>
              </a>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if (empty($usuarios_lista)): ?>
    <div class="usr-empty-state">
      <i class="fa fa-info-circle"></i>
      <p>Nenhum usuário encontrado com os critérios informados.</p>
    </div>
  <?php else: ?>
    <div class="row-usuarios">
      <?php foreach ($usuarios_lista as $u): ?>
        <?php
            $id_user         = (int) $u['id'];
            $codigo_user     = (string) ($u['codigo'] ?? '');
            $nome_user       = (string) ($u['nome'] ?? '');
            $email_user      = (string) ($u['email'] ?? '');
            $celular_user    = (string) ($u['celular'] ?? '');
            $foto_db         = (string) ($u['foto'] ?? '');
            $cargo_id        = (string) ($u['cargo_id'] ?? '');
            $descricao_cargo = (string) ($u['descricao_cargo'] ?? 'Não definido');
            $ativo_user      = strtoupper(trim((string) ($u['ativo'] ?? 'ATIVO')));
            $is_ativo        = ($ativo_user === 'ATIVO' || $ativo_user === '1');
            $foto_final      = usuarioResolverFoto($foto_db, $raiz_site, $nome_user, $codigo_user);
            $nome_cabecalho  = usuarioNomeCabecalho($nome_user);
        ?>
        <article class="usuario-card <?= $is_ativo ? '' : 'inativo' ?>">
          <div class="usuario-card-header" title="<?= e($nome_user) ?>">
            <span><?= e($nome_cabecalho) ?></span>
          </div>

          <div class="usuario-card-body">
            <div class="usuario-foto-wrap">
              <div class="usuario-foto-container">
                <img src="<?= e($foto_final) ?>" alt="Foto de <?= e($nome_user) ?>" loading="lazy">
              </div>
            </div>

            <?php if ($codigo_user !== ''): ?>
              <div class="usuario-info">
                <i class="fa fa-barcode"></i> Cód: <?= e($codigo_user) ?>
              </div>
            <?php endif; ?>

            <?php if ($email_user !== ''): ?>
              <div class="usuario-info usuario-info-email" title="<?= e($email_user) ?>">
                <i class="fa fa-envelope-o"></i> <?= e($email_user) ?>
              </div>
            <?php endif; ?>

            <?php if ($celular_user !== ''): ?>
              <div class="usuario-info">
                <i class="fa fa-phone"></i> <?= e($celular_user) ?>
              </div>
            <?php endif; ?>

            <div class="usuario-info usuario-info-cargo">
              <i class="fa fa-briefcase"></i> <?= e($descricao_cargo) ?>
            </div>

            <div class="usuario-status">
              <?php if ($is_ativo): ?>
                <span class="usuario-status-ativo"><i class="fa fa-check-circle"></i> Ativo</span>
              <?php else: ?>
                <span class="usuario-status-inativo"><i class="fa fa-times-circle"></i> Inativo</span>
              <?php endif; ?>
            </div>

            <div class="usuario-card-acoes">
              <button type="button" class="btn-icon-acao editar" title="Alterar Usuário" aria-label="Alterar Usuário"
                      onclick="abrirModalEditar(
                          <?= $id_user ?>,
                          <?= e(json_encode($codigo_user, JSON_UNESCAPED_UNICODE)) ?>,
                          <?= e(json_encode($nome_user, JSON_UNESCAPED_UNICODE)) ?>,
                          <?= e(json_encode($email_user, JSON_UNESCAPED_UNICODE)) ?>,
                          <?= e(json_encode($celular_user, JSON_UNESCAPED_UNICODE)) ?>,
                          <?= e(json_encode($foto_db, JSON_UNESCAPED_UNICODE)) ?>,
                          <?= e(json_encode($cargo_id, JSON_UNESCAPED_UNICODE)) ?>,
                          <?= e(json_encode($ativo_user, JSON_UNESCAPED_UNICODE)) ?>
                      );">
                <i class="fa fa-pencil"></i>
              </button>

              <button type="button" class="btn-icon-acao excluir" title="Excluir Usuário" aria-label="Excluir Usuário"
                      onclick="confirmarExclusao(<?= $id_user ?>, <?= e(json_encode($nome_user, JSON_UNESCAPED_UNICODE)) ?>)">
                <i class="fa fa-trash-o"></i>
              </button>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($total_paginas > 1): ?>
    <?php
        $query_params = [];
        if ($filtro_nome !== '')  $query_params['filtro_nome']  = $filtro_nome;
        if ($filtro_cargo !== '') $query_params['filtro_cargo'] = $filtro_cargo;
        if ($filtro_ativo !== '') $query_params['filtro_ativo'] = $filtro_ativo;
        $query_params['pagina'] = 'administracao/usuarios';
    ?>
    <div class="paginacao-container">
      <div class="paginacao-info">
        Página <strong><?= $pagina_atual ?></strong> de <strong><?= $total_paginas ?></strong>
      </div>
      <ul class="pagination-custom">
        <?php $query_params['p'] = 1; ?>
        <li class="<?= ($pagina_atual <= 1) ? 'disabled' : '' ?>">
          <a href="<?= ($pagina_atual > 1) ? 'blank.php?' . http_build_query($query_params) : '#' ?>" title="Primeira Página">
            <i class="fa fa-angle-double-left"></i>
          </a>
        </li>
        <?php $query_params['p'] = $pagina_atual - 1; ?>
        <li class="<?= ($pagina_atual <= 1) ? 'disabled' : '' ?>">
          <a href="<?= ($pagina_atual > 1) ? 'blank.php?' . http_build_query($query_params) : '#' ?>" title="Página Anterior">
            <i class="fa fa-angle-left"></i> Anterior
          </a>
        </li>

        <?php
            $inicio_pag = max(1, $pagina_atual - 2);
            $fim_pag    = min($total_paginas, $pagina_atual + 2);
            for ($i = $inicio_pag; $i <= $fim_pag; $i++):
                $query_params['p'] = $i;
        ?>
          <li class="<?= ($i === $pagina_atual) ? 'active' : '' ?>">
            <a href="blank.php?<?= http_build_query($query_params) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>

        <?php $query_params['p'] = $pagina_atual + 1; ?>
        <li class="<?= ($pagina_atual >= $total_paginas) ? 'disabled' : '' ?>">
          <a href="<?= ($pagina_atual < $total_paginas) ? 'blank.php?' . http_build_query($query_params) : '#' ?>" title="Próxima Página">
            Próxima <i class="fa fa-angle-right"></i>
          </a>
        </li>
        <?php $query_params['p'] = $total_paginas; ?>
        <li class="<?= ($pagina_atual >= $total_paginas) ? 'disabled' : '' ?>">
          <a href="<?= ($pagina_atual < $total_paginas) ? 'blank.php?' . http_build_query($query_params) : '#' ?>" title="Última Página">
            <i class="fa fa-angle-double-right"></i>
          </a>
        </li>
      </ul>
    </div>
  <?php endif; ?>
</section>

<!-- Modal de Inserção / Alteração de Usuário -->
<div id="modalNovoUsuario" class="modal-overlay" style="display: none;">
  <div class="modal-box">
    <form id="formSalvarUsuario" method="POST" action="paginas/administracao/salvar_usuario.php" enctype="multipart/form-data">
      <input type="hidden" name="acao" id="acaoModal" value="inserir">
      <input type="hidden" name="id" id="id_usuario" value="">
      <input type="hidden" name="foto_atual" id="foto_atual" value="">

      <div class="modal-header-custom">
        <h4 id="tituloModal"><i class="fa fa-user-plus"></i> Novo Usuário</h4>
        <button type="button" class="modal-close-btn" onclick="fecharModalNovo()" aria-label="Fechar modal">×</button>
      </div>

      <div class="modal-body-custom">
        <!-- Linha 1: Código e Nome -->
        <div class="usr-form-row">
          <div class="usr-form-group usr-col-half">
            <label for="modal_codigo">Código</label>
            <div class="usr-input-icon">
              <i class="fa fa-barcode"></i>
              <input type="text" id="modal_codigo" name="codigo" maxlength="50" placeholder="Ex: COD123">
            </div>
          </div>

          <div class="usr-form-group usr-col-half">
            <label for="modal_nome">Nome Completo</label>
            <div class="usr-input-icon">
              <i class="fa fa-user"></i>
              <input type="text" id="modal_nome" name="nome" maxlength="200" required placeholder="Ex: João da Silva">
            </div>
          </div>
        </div>

        <!-- Linha 2: E-mail e Celular -->
        <div class="usr-form-row">
          <div class="usr-form-group usr-col-half">
            <label for="modal_email">E-mail</label>
            <div class="usr-input-icon">
              <i class="fa fa-envelope-o"></i>
              <input type="email" id="modal_email" name="email" maxlength="200" required placeholder="Ex: joao@escola.com">
            </div>
          </div>

          <div class="usr-form-group usr-col-half">
            <label for="modal_celular">Celular</label>
            <div class="usr-input-icon">
              <i class="fa fa-phone"></i>
              <input type="text" id="modal_celular" name="celular" maxlength="20" placeholder="(65) 9 xxxx-xxxx">
            </div>
          </div>
        </div>

        <!-- Linha 3: Senha e Cargo -->
        <div class="usr-form-row">
          <div class="usr-form-group usr-col-half" id="grupoSenha">
            <label for="modal_senha">Senha <small id="labelSenhaDica"></small></label>
            <div class="usr-input-icon">
              <i class="fa fa-lock"></i>
              <input type="password" id="modal_senha" name="senha" placeholder="Digite apenas para definir ou alterar a senha">
            </div>
          </div>

          <div class="usr-form-group usr-col-half">
            <label for="modal_cargo">Cargo</label>
            <div class="usr-input-icon">
              <i class="fa fa-briefcase"></i>
              <select id="modal_cargo" name="cargo" required>
                <option value="">Selecione o cargo...</option>
                <?php foreach ($cargos_lista as $c): ?>
                  <option value="<?= e($c['id']) ?>"><?= e($c['cargo']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </div>

        <!-- Linha 4: Situação -->
        <div class="usr-form-group">
          <label for="modal_ativo">Situação</label>
          <div class="usr-input-icon">
            <i class="fa fa-check-circle"></i>
            <select id="modal_ativo" name="ativo">
              <option value="ATIVO">Ativo</option>
              <option value="INATIVO">Inativo</option>
            </select>
          </div>
        </div>

        <!-- Linha 5: Foto (Arquivo ou URL) -->
        <div class="usr-form-group" style="margin-bottom: 0;">
          <label for="modal_foto_arquivo">Foto (Arquivo ou URL)</label>
          <div class="usr-file-wrap">
            <input type="file" id="modal_foto_arquivo" name="foto_arquivo" accept="image/*">
          </div>
          <input type="text" class="usr-url-input" id="modal_foto_url" name="foto_url" placeholder="Ou informe a URL da foto...">
        </div>
      </div>

      <div class="modal-footer-custom">
        <button type="button" class="btn-prisma btn-prisma-ghost" onclick="fecharModalNovo()">Cancelar</button>
        <button type="submit" class="btn-prisma btn-prisma-primary">
          <i class="fa fa-save"></i> Gravar Usuário
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Garante SweetAlert2 caso o template ainda não o tenha carregado -->
<script>
if (typeof window.Swal === 'undefined') {
    document.write('<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"><\/script>');
}
</script>

<!-- Dados vindos do PHP para o script da página -->
<script>
window.avisoPesquisa = <?= json_encode($aviso_pesquisa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<!-- Script da página -->
<script src="<?= asset($url_js_usuarios . '?v=' . $versao_js_usuarios) ?>"></script>