<?php
/**
 * PRISMA - Consulta de Documentos de Alunos
 * Caminho: /prisma/paginas/secretaria/consultar_documentos.php (blank.php?pagina=secretaria/consultar_documentos)
 * Estilos: /prisma/estilos/consultar_documentos.css
 * Scripts: /prisma/scripts/consultar_documentos.js
 * Tabela principal: upload_documentos (id, alunoId, documentoId, localizacaoId, pasta, usuarioId, dtaUpload, nomeArquivo)
 * Tabelas de apoio: alunos (id, codigo, nome, sexo), tipo_documentos (id, descricao), local_armazenamento (id, armario, gaveta)
 * Arquivos físicos: /prisma/uploads/secretaria/{nomeArquivo}
 * Incluído pelo template.php: $pdo, e() e asset() já estão disponíveis.
 */

$ehAjax = isset($_GET['ajax']) && $_GET['ajax'] === '1';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $caminhosConexao = [
        dirname(__DIR__, 2) . '/includes/conexao.php',
        dirname(__DIR__, 3) . '/prisma/includes/conexao.php',
        rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\') . '/prisma/includes/conexao.php',
    ];

    foreach ($caminhosConexao as $arqConexao) {
        if ($arqConexao !== '' && is_file($arqConexao)) {
            require_once $arqConexao;
            if (isset($pdo) && ($pdo instanceof PDO)) {
                break;
            }
        }
    }
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    if ($ehAjax) {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['sucesso' => false, 'titulo' => 'Erro!', 'mensagem' => 'Não foi possível conectar ao banco de dados.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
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

if (!function_exists('assetConsultarDocumentos')) {
    function assetConsultarDocumentos(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

/* 3 documentos por linha, 1 linha por página = 3 documentos por página */
if (!defined('CONS_POR_PAGINA')) {
    define('CONS_POR_PAGINA', 3);
}

/* Extensões de imagem que podem ser impressas diretamente na folha única */
if (!defined('CONS_EXTENSOES_IMAGEM')) {
    define('CONS_EXTENSOES_IMAGEM', ['jpg', 'jpeg', 'png', 'gif', 'webp']);
}

if (!function_exists('consJson')) {
    function consJson(array $dados, int $status = 200): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        http_response_code($status);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
        }
        echo json_encode($dados, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/** Pasta física onde os arquivos enviados ficam gravados */
if (!function_exists('consPastaArquivos')) {
    function consPastaArquivos(): string {
        $raiz = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\');
        if ($raiz === '') {
            $raiz = dirname(__DIR__, 3);
        }
        return $raiz . '/prisma/uploads/secretaria';
    }
}

/** Tipo MIME usado ao entregar o arquivo ao navegador */
if (!function_exists('consMimeArquivo')) {
    function consMimeArquivo(string $extensao): string {
        $mapa = [
            'pdf'  => 'application/pdf',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
            'txt'  => 'text/plain; charset=utf-8',
        ];
        return $mapa[$extensao] ?? 'application/octet-stream';
    }
}

/**
 * Busca linhas de uma tabela de apoio pelos ids informados e devolve [id => linha].
 * O SQL deve conter {IN} no lugar da lista de marcadores.
 */
if (!function_exists('consBuscarPorIds')) {
    function consBuscarPorIds(PDO $pdo, string $sql, array $ids): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $stmt   = $pdo->prepare(str_replace('{IN}', $marcas, $sql));
        $stmt->execute($ids);

        $mapa = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
            $mapa[(int) $linha['id']] = $linha;
        }
        return $mapa;
    }
}

/* ==========================================================================
   REQUISIÇÕES AJAX (GET): pesquisa, documentos paginados, arquivos e folha de impressão
   ========================================================================== */
if ($ehAjax && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $acaoAjax = trim((string) ($_GET['acao'] ?? ''));

    if ($acaoAjax === 'alunos') {
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q === '') {
            consJson(['sucesso' => true, 'itens' => []]);
        }

        // Código: busca parcial (convertido para texto)
        // Nome: todas as palavras digitadas precisam aparecer no nome, em qualquer ordem
        $params   = [':codigo' => '%' . addcslashes($q, '%_\\') . '%'];
        $partes   = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY);
        $condNome = [];

        foreach ($partes as $indice => $parte) {
            $chave = ':nome' . $indice;
            $condNome[] = 'nome LIKE ' . $chave;
            $params[$chave] = '%' . addcslashes($parte, '%_\\') . '%';
        }

        $where = 'CAST(codigo AS CHAR) LIKE :codigo OR (' . implode(' AND ', $condNome) . ')';

        try {
            $stmt = $pdo->prepare(
                "SELECT id, codigo, nome, sexo
                   FROM alunos
                  WHERE " . $where . "
                  ORDER BY nome ASC
                  LIMIT 10"
            );
            $stmt->execute($params);
            $itens = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $erro) {
            consJson([
                'sucesso'  => false,
                'titulo'   => 'Erro!',
                'mensagem' => 'Não foi possível consultar os alunos. Verifique a tabela alunos.'
            ], 500);
        }

        consJson(['sucesso' => true, 'itens' => $itens]);
    }

    if ($acaoAjax === 'documentosAluno') {
        $alunoId          = (int) ($_GET['alunoId'] ?? 0);
        $paginaSolicitada = max(1, (int) ($_GET['p'] ?? 1));

        if ($alunoId <= 0) {
            consJson([
                'sucesso'      => true,
                'itens'        => [],
                'total'        => 0,
                'pagina'       => 1,
                'totalPaginas' => 1,
                'porPagina'    => CONS_POR_PAGINA,
                'diagnostico'  => 'Aluno não informado.'
            ]);
        }

        try {
            // 1) Quantos registros este aluno tem na tabela upload_documentos
            $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM upload_documentos WHERE alunoId = :alunoId");
            $stmtTotal->execute([':alunoId' => $alunoId]);
            $total = (int) $stmtTotal->fetchColumn();

            $totalPaginas = max(1, (int) ceil($total / CONS_POR_PAGINA));
            $paginaAtual  = min($paginaSolicitada, $totalPaginas);
            $offset       = ($paginaAtual - 1) * CONS_POR_PAGINA;

            // 2) Registros da página ordenados em ordem alfabética pelo tipo de documento
            $stmt = $pdo->prepare(
                "SELECT ud.id, ud.documentoId, ud.localizacaoId, ud.pasta, ud.dtaUpload, ud.nomeArquivo
                   FROM upload_documentos ud
                   LEFT JOIN tipo_documentos td ON td.id = ud.documentoId
                  WHERE ud.alunoId = :alunoId
                  ORDER BY td.descricao ASC, ud.nomeArquivo ASC, ud.id DESC
                  LIMIT :limite OFFSET :deslocamento"
            );
            $stmt->bindValue(':alunoId', $alunoId, PDO::PARAM_INT);
            $stmt->bindValue(':limite', CONS_POR_PAGINA, PDO::PARAM_INT);
            $stmt->bindValue(':deslocamento', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // 3) Descrições dos tipos de documento e dos locais de armazenamento
            $mapaDocumentos = consBuscarPorIds(
                $pdo,
                "SELECT id, descricao FROM tipo_documentos WHERE id IN ({IN})",
                array_column($linhas, 'documentoId')
            );
            $mapaLocais = consBuscarPorIds(
                $pdo,
                "SELECT id, armario, gaveta FROM local_armazenamento WHERE id IN ({IN})",
                array_column($linhas, 'localizacaoId')
            );

            // 4) Diagnóstico, usado somente quando o aluno não tem registros
            $diagnostico = '';
            if ($total === 0) {
                $totalGeral = (int) $pdo->query("SELECT COUNT(*) FROM upload_documentos")->fetchColumn();
                $idsExistentes = $pdo->query("SELECT DISTINCT alunoId FROM upload_documentos ORDER BY alunoId LIMIT 10")
                                     ->fetchAll(PDO::FETCH_COLUMN);
                $diagnostico = 'alunoId consultado: ' . $alunoId
                    . ' · Registros na tabela upload_documentos: ' . $totalGeral
                    . ' · alunoId existentes na tabela: '
                    . ($idsExistentes ? implode(', ', $idsExistentes) : 'nenhum');
            }
        } catch (Throwable $erro) {
            consJson([
                'sucesso'  => false,
                'titulo'   => 'Erro!',
                'mensagem' => 'Erro ao consultar os documentos: ' . $erro->getMessage()
            ], 500);
        }

        $itens = [];
        foreach ($linhas as $linha) {
            $doc = $mapaDocumentos[(int) $linha['documentoId']] ?? null;
            $loc = $mapaLocais[(int) $linha['localizacaoId']] ?? null;

            $itens[] = [
                'id'          => (int) $linha['id'],
                'documento'   => $doc ? (string) $doc['descricao'] : 'Documento não identificado',
                'local'       => $loc ? trim((string) $loc['armario']) . ' · Gaveta ' . trim((string) $loc['gaveta']) : '',
                'pasta'       => (string) ($linha['pasta'] ?? ''),
                'dataUpload'  => !empty($linha['dtaUpload']) ? date('d/m/Y H:i', strtotime($linha['dtaUpload'])) : '',
                'nomeArquivo' => (string) ($linha['nomeArquivo'] ?? ''),
            ];
        }

        consJson([
            'sucesso'      => true,
            'itens'        => $itens,
            'total'        => $total,
            'pagina'       => $paginaAtual,
            'totalPaginas' => $totalPaginas,
            'porPagina'    => CONS_POR_PAGINA,
            'diagnostico'  => $diagnostico
        ]);
    }

    /* Entrega o arquivo para visualizar ou imprimir. O id é validado na tabela upload_documentos. */
    if ($acaoAjax === 'arquivo') {
        $id   = (int) ($_GET['id'] ?? 0);
        $modo = ($_GET['modo'] ?? 'ver') === 'imprimir' ? 'imprimir' : 'ver';

        $nomeArquivo = '';
        if ($id > 0) {
            try {
                $stmtArq = $pdo->prepare("SELECT nomeArquivo FROM upload_documentos WHERE id = :id LIMIT 1");
                $stmtArq->execute([':id' => $id]);
                $nomeArquivo = (string) $stmtArq->fetchColumn();
            } catch (Throwable $erro) {
                $nomeArquivo = '';
            }
        }

        // basename() impede caminhos como ../../ dentro do nome gravado
        $nomeSeguro = basename($nomeArquivo);
        $caminho    = consPastaArquivos() . DIRECTORY_SEPARATOR . $nomeSeguro;

        if ($nomeSeguro === '' || !is_file($caminho)) {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Arquivo não encontrado.';
            exit;
        }

        $extensao = strtolower((string) pathinfo($nomeSeguro, PATHINFO_EXTENSION));

        // Modo impressão individual: página simples que carrega o arquivo e abre a caixa de impressão
        if ($modo === 'imprimir') {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');

            $urlVer = '/prisma/paginas/secretaria/consultar_documentos.php?ajax=1&acao=arquivo&modo=ver&id=' . $id;
            $ehImagem = in_array($extensao, CONS_EXTENSOES_IMAGEM, true);

            echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><title>Imprimir documento</title>'
               . '<style>html,body{margin:0;height:100%;background:#fff}'
               . 'iframe{width:100%;height:100%;border:0}'
               . 'img{display:block;max-width:100%;margin:0 auto}</style></head><body>';

            if ($ehImagem) {
                echo '<img src="' . e($urlVer) . '" alt="" onload="window.print()">';
            } else {
                echo '<iframe src="' . e($urlVer) . '" onload="try{this.contentWindow.focus();this.contentWindow.print();}catch(err){}"></iframe>';
            }

            echo '</body></html>';
            exit;
        }

        // Modo visualização: entrega o arquivo para exibição no navegador
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: ' . consMimeArquivo($extensao));
        header('Content-Length: ' . filesize($caminho));
        header('Content-Disposition: inline; filename="' . rawurlencode($nomeSeguro) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=0, must-revalidate');
        readfile($caminho);
        exit;
    }

    /* Folha única para impressão: todos os documentos do aluno em ordem alfabética */
    if ($acaoAjax === 'imprimirTodos') {
        $alunoId = (int) ($_GET['alunoId'] ?? 0);

        if ($alunoId <= 0) {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Aluno não informado.';
            exit;
        }

        try {
            $stmtAluno = $pdo->prepare("SELECT codigo, nome FROM alunos WHERE id = :id LIMIT 1");
            $stmtAluno->execute([':id' => $alunoId]);
            $aluno = $stmtAluno->fetch(PDO::FETCH_ASSOC);

            // Sem paginação: todos os registros do aluno em ordem alfabética
            $stmt = $pdo->prepare(
                "SELECT ud.id, ud.documentoId, ud.localizacaoId, ud.pasta, ud.dtaUpload, ud.nomeArquivo
                   FROM upload_documentos ud
                   LEFT JOIN tipo_documentos td ON td.id = ud.documentoId
                  WHERE ud.alunoId = :alunoId
                  ORDER BY td.descricao ASC, ud.nomeArquivo ASC, ud.id DESC"
            );
            $stmt->execute([':alunoId' => $alunoId]);
            $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $mapaDocumentos = consBuscarPorIds(
                $pdo,
                "SELECT id, descricao FROM tipo_documentos WHERE id IN ({IN})",
                array_column($linhas, 'documentoId')
            );
            $mapaLocais = consBuscarPorIds(
                $pdo,
                "SELECT id, armario, gaveta FROM local_armazenamento WHERE id IN ({IN})",
                array_column($linhas, 'localizacaoId')
            );
        } catch (Throwable $erro) {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Erro ao preparar a impressão: ' . $erro->getMessage();
            exit;
        }

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        $tituloAluno = $aluno
            ? e($aluno['codigo'] . ' - ' . $aluno['nome'])
            : 'Aluno não encontrado';

        echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8">'
           . '<title>Documentos do aluno - ' . $tituloAluno . '</title>'
           . '<style>'
           . '@page{size:A4;margin:12mm}'
           . 'body{font-family:Arial,Helvetica,sans-serif;color:#111;margin:0}'
           . '.cab{border-bottom:2px solid #d4a94f;padding-bottom:8px;margin-bottom:14px}'
           . '.cab h1{font-size:16px;margin:0;color:#33445f}'
           . '.cab p{margin:4px 0 0;font-size:12px;color:#555}'
           . '.doc{page-break-inside:avoid;border:1px solid #cfd6df;border-radius:6px;padding:10px;margin-bottom:18px}'
           . '.doc-titulo{font-weight:bold;font-size:13px;color:#33445f;margin-bottom:4px}'
           . '.doc-info{font-size:11px;color:#555;margin-bottom:8px}'
           . '.doc img{display:block;max-width:100%;height:auto;margin:0 auto}'
           . '.nao-img{font-size:12px;background:#f5f1e6;padding:8px;border-left:3px solid #d4a94f}'
           . '@media screen{body{padding:16px}}'
           . '</style></head><body>';

        echo '<div class="cab"><h1>Documentos do aluno</h1><p>' . $tituloAluno . '</p></div>';

        if (!$linhas) {
            echo '<p>Nenhum documento cadastrado para este aluno.</p>';
        }

        foreach ($linhas as $linha) {
            $id    = (int) $linha['id'];
            $doc   = $mapaDocumentos[(int) $linha['documentoId']] ?? null;
            $loc   = $mapaLocais[(int) $linha['localizacaoId']] ?? null;
            $nome  = basename((string) ($linha['nomeArquivo'] ?? ''));
            $ext   = strtolower((string) pathinfo($nome, PATHINFO_EXTENSION));
            $ehImg = in_array($ext, CONS_EXTENSOES_IMAGEM, true);

            $descDoc  = $doc ? (string) $doc['descricao'] : 'Documento não identificado';
            $localTxt = $loc ? trim((string) $loc['armario']) . ' · Gaveta ' . trim((string) $loc['gaveta']) : '-';
            $dataTxt  = !empty($linha['dtaUpload']) ? date('d/m/Y H:i', strtotime($linha['dtaUpload'])) : '-';
            $urlVer   = 'blank.php?pagina=secretaria/consultar_documentos&ajax=1&acao=arquivo&modo=ver&id=' . $id;

            echo '<section class="doc">';
            echo '<div class="doc-titulo">' . e($descDoc) . '</div>';
            echo '<div class="doc-info">Local: ' . e($localTxt)
               . ' · Pasta: ' . e($linha['pasta'] ?? '-')
               . ' · Data: ' . e($dataTxt)
               . ' · Arquivo: ' . e($nome) . '</div>';

            if ($ehImg) {
                echo '<img src="' . e($urlVer) . '" alt="' . e($descDoc) . '">';
            } else {
                echo '<div class="nao-img">Arquivo ' . e(strtoupper($ext !== '' ? $ext : 'sem extensão'))
                   . ' não pode ser impresso junto com esta folha. Use o ícone de impressão deste documento na tela de consulta.</div>';
            }

            echo '</section>';
        }

        echo '<script>window.addEventListener("load",function(){setTimeout(function(){window.print();},300);});</script>';
        echo '</body></html>';
        exit;
    }

    consJson(['sucesso' => false, 'titulo' => 'Erro!', 'mensagem' => 'Ação inválida.'], 400);
}
?>

<link rel="stylesheet" href="<?= e(assetConsultarDocumentos('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetConsultarDocumentos('estilos/consultar_documentos.css')) ?>">

<!-- Caminho (Breadcrumb) -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">secretaria</span>
  <span class="sep">/</span>
  <span class="atual">consultar_documentos</span>
</nav>

<section class="card cons-card-principal" id="consultaDocumentos">
  <div class="cons-cabecalho">
    <div class="card-title">Consulta de Documentos</div>
    <div class="card-note">Pesquise um aluno para visualizar os documentos já cadastrados</div>
  </div>

  <!-- Etapa 1: localizar o aluno -->
  <div class="cons-bloco" id="consBlocoBusca">
    <h4 class="cons-titulo-bloco"><i class="ti ti-user-search" aria-hidden="true"></i>1. Localizar aluno</h4>

    <label class="cons-busca-campo">
      <i class="ti ti-search" aria-hidden="true"></i>
      <input type="text" id="consCampoBusca" class="cons-input-busca" autocomplete="off"
             placeholder="Digite o código ou parte do nome do aluno..." aria-label="Buscar aluno por código ou nome">
    </label>
    <div id="consResultadoBusca" class="cons-resultado-lista" hidden></div>
  </div>

  <div class="cons-aluno-selecionado" id="consAlunoSelecionado" hidden>
    <div>
      <span class="cons-aluno-rotulo">Aluno selecionado</span>
      <strong id="consTextoAluno"></strong>
    </div>
    <button type="button" class="btn-ghost" id="consBtnTrocarAluno">Trocar aluno</button>
  </div>

  <!-- Etapa 2: documentos cadastrados do aluno -->
  <div class="cons-bloco" id="consBlocoDocs" hidden>
    <div class="cons-titulo-docs">
      <h4 class="cons-titulo-bloco"><i class="ti ti-files" aria-hidden="true"></i>2. Documentos cadastrados</h4>
      <div class="cons-acoes-topo">
        <span class="cons-contagem" id="consContagem"></span>
        <button type="button" class="cons-btn-imprimir-todos" id="consBtnImprimirTodos" hidden>
          <i class="ti ti-printer" aria-hidden="true"></i>Imprimir todos
        </button>
      </div>
    </div>

    <div id="consEstado" class="cons-estado" hidden></div>
    <div id="consGrid" class="cons-grid"></div>
    <div id="consPaginacao" class="cons-paginacao"></div>
  </div>
</section>

<script src="<?= e(assetConsultarDocumentos('scripts/consultar_documentos.js')) ?>"></script>