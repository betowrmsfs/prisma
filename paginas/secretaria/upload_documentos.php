<?php
/**
 * PRISMA - Upload de Documentos de Alunos
 * Caminho: /prisma/paginas/secretaria/upload_documentos.php (blank.php?pagina=secretaria/upload_documentos)
 * Estilos: /prisma/estilos/upload_documentos.css
 * Scripts: /prisma/scripts/upload_documentos.js
 * Tabela: upload_documentos (id, alunoId, documentoId, localizacaoId, pasta, usuarioId, dtaUpload, nomeArquivo)
 * Tabela de consulta: alunos (id, codigo, nome, sexo)
 * Arquivos gravados em: /prisma/uploads/secretaria/{id}-{codigoAluno}-{nomeNormalizado}.{ext}
 * Incluído pelo template.php (via blank.php) ou chamado diretamente em ?ajax=1.
 */

/* Requisições AJAX devem responder somente JSON: descarta qualquer saída anterior e avisos do PHP */
$ehAjax = isset($_GET['ajax']) && $_GET['ajax'] === '1';
if ($ehAjax) {
    ini_set('display_errors', '0');
    ob_start();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $arquivoConexao = dirname(__DIR__, 2) . '/includes/conexao.php';
    if (is_file($arquivoConexao)) {
        require_once $arquivoConexao;
    }
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    if ($ehAjax) {
        while (ob_get_level() > 0) { ob_end_clean(); }
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['sucesso' => false, 'titulo' => 'Erro!', 'mensagem' => 'Não foi possível conectar ao banco de dados.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

if (!function_exists('e')) {
    function e($valor): string {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('assetUploadDocumentos')) {
    function assetUploadDocumentos(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!defined('UPL_TAMANHO_MAX')) {
    define('UPL_TAMANHO_MAX', 20 * 1024 * 1024);
}

if (!defined('UPL_EXTENSOES_BLOQUEADAS')) {
    define('UPL_EXTENSOES_BLOQUEADAS', [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'phps', 'pht', 'phpt',
        'shtml', 'cgi', 'pl', 'py', 'exe', 'bat', 'cmd', 'com', 'msi', 'sh', 'bash',
        'js', 'jsp', 'asp', 'aspx', 'html', 'htm', 'svg', 'htaccess', 'ini'
    ]);
}

if (!function_exists('uplUsuarioLogadoId')) {
    function uplUsuarioLogadoId(): int {
        foreach (['usuario_id', 'usuarioId', 'usuario_id', 'id_usuario', 'idUsuario'] as $chave) {
            if (!empty($_SESSION[$chave])) {
                return (int) $_SESSION[$chave];
            }
        }
        return 0;
    }
}

if (!function_exists('uplPastaUploadAbsoluta')) {
    function uplPastaUploadAbsoluta(): string {
        $raiz = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\');
        if ($raiz === '') {
            $raiz = dirname(__DIR__, 3);
        }
        return $raiz . '/prisma/uploads/secretaria';
    }
}

/**
 * Normaliza a parte do nome do arquivo digitada pelo usuário:
 * - remove acentos (inclusive ç, que vira c);
 * - troca espaços por underscore;
 * - remove qualquer outro caractere que não seja letra, número, underscore ou hífen.
 */
if (!function_exists('uplNormalizarNomeArquivo')) {
    function uplNormalizarNomeArquivo(string $nome): string {
        $mapa = [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'ç' => 'c', 'Ç' => 'C', 'ñ' => 'n', 'Ñ' => 'N',
        ];

        $nome = strtr($nome, $mapa);
        $nome = preg_replace('/\s+/u', '_', $nome);
        $nome = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $nome);
        $nome = preg_replace('/_+/', '_', (string) $nome);

        return trim((string) $nome, '_-');
    }
}

if (!function_exists('uplJson')) {
    function uplJson(array $dados, int $status = 200): void {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo json_encode($dados, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/* ==========================================================================
   REQUISIÇÕES AJAX (GET): busca de alunos, pastas, totais e lista de documentos
   ========================================================================== */
if ($ehAjax && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $acaoAjax = trim((string) ($_GET['acao'] ?? ''));

    if ($acaoAjax === 'alunos') {
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q === '') {
            uplJson(['sucesso' => true, 'itens' => []]);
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
            uplJson([
                'sucesso'  => false,
                'titulo'   => 'Erro!',
                'mensagem' => 'Não foi possível consultar os alunos. Verifique a tabela alunos.'
            ], 500);
        }

        uplJson(['sucesso' => true, 'itens' => $itens]);
    }

    if ($acaoAjax === 'pastas') {
        $alunoId = (int) ($_GET['alunoId'] ?? 0);
        $q       = trim((string) ($_GET['q'] ?? ''));
        if ($alunoId <= 0) {
            uplJson(['sucesso' => true, 'itens' => []]);
        }

        $termo = '%' . addcslashes($q, '%_\\') . '%';
        $stmt  = $pdo->prepare(
            "SELECT DISTINCT pasta
               FROM upload_documentos
              WHERE alunoId = :alunoId AND pasta LIKE :pasta
              ORDER BY pasta ASC
              LIMIT 10"
        );
        $stmt->execute([':alunoId' => $alunoId, ':pasta' => $termo]);
        uplJson(['sucesso' => true, 'itens' => $stmt->fetchAll(PDO::FETCH_COLUMN)]);
    }

    if ($acaoAjax === 'totalDocumentosAluno') {
        $alunoId = (int) ($_GET['alunoId'] ?? 0);
        if ($alunoId <= 0) {
            uplJson(['sucesso' => true, 'total' => 0]);
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM upload_documentos WHERE alunoId = :alunoId");
        $stmt->execute([':alunoId' => $alunoId]);
        uplJson(['sucesso' => true, 'total' => (int) $stmt->fetchColumn()]);
    }

    if ($acaoAjax === 'documentosAluno') {
        $alunoId = (int) ($_GET['alunoId'] ?? 0);
        if ($alunoId <= 0) {
            uplJson(['sucesso' => true, 'itens' => []]);
        }

        try {
            $stmt = $pdo->prepare(
                "SELECT ud.id,
                        ud.pasta,
                        ud.dtaUpload,
                        ud.nomeArquivo,
                        td.descricao AS documento,
                        la.armario,
                        la.gaveta
                   FROM upload_documentos ud
                   LEFT JOIN tipo_documentos td ON td.id = ud.documentoId
                   LEFT JOIN local_armazenamento la ON la.id = ud.localizacaoId
                  WHERE ud.alunoId = :alunoId
                  ORDER BY td.descricao ASC, ud.nomeArquivo ASC, ud.id DESC"
            );
            $stmt->execute([':alunoId' => $alunoId]);
            $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $erro) {
            uplJson([
                'sucesso'  => false,
                'titulo'   => 'Erro!',
                'mensagem' => 'Não foi possível listar os documentos do aluno.'
            ], 500);
        }

        $itens = array_map(function (array $linha): array {
            $local = trim(($linha['armario'] ?? '') . ' · Gaveta ' . ($linha['gaveta'] ?? ''), ' ·');
            return [
                'id'          => (int) $linha['id'],
                'documento'   => (string) ($linha['documento'] ?? ''),
                'local'       => $local !== 'Gaveta' ? $local : '',
                'pasta'       => (string) ($linha['pasta'] ?? ''),
                'dataUpload'  => !empty($linha['dtaUpload']) ? date('d/m/Y H:i', strtotime($linha['dtaUpload'])) : '',
                'nomeArquivo' => (string) ($linha['nomeArquivo'] ?? ''),
            ];
        }, $linhas);

        uplJson(['sucesso' => true, 'itens' => $itens]);
    }

    uplJson(['sucesso' => false, 'titulo' => 'Erro!', 'mensagem' => 'Ação inválida.'], 400);
}

/* ==========================================================================
   ENVIO DO ARQUIVO (POST AJAX)
   ========================================================================== */
if ($ehAjax && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $arquivoDestino = null;

    try {
        $alunoId       = (int) ($_POST['alunoId'] ?? 0);
        $documentoId   = (int) ($_POST['documentoId'] ?? 0);
        $localizacaoId = (int) ($_POST['localizacaoId'] ?? 0);
        $pasta         = trim((string) ($_POST['pasta'] ?? ''));
        $nomeDigitado  = trim((string) ($_POST['nomeArquivo'] ?? ''));
        $usuarioId     = uplUsuarioLogadoId();

        if ($usuarioId <= 0) {
            throw new RuntimeException('Sessão de usuário não encontrada. Faça login novamente.');
        }
        if ($alunoId <= 0) {
            throw new RuntimeException('Selecione um aluno.');
        }
        if ($documentoId <= 0) {
            throw new RuntimeException('Selecione o tipo de documento.');
        }
        if ($localizacaoId <= 0) {
            throw new RuntimeException('Selecione o local de armazenamento.');
        }
        if ($pasta === '' || mb_strlen($pasta, 'UTF-8') > 100) {
            throw new RuntimeException('Informe a pasta (até 100 caracteres).');
        }
        if ($nomeDigitado === '' || mb_strlen($nomeDigitado, 'UTF-8') > 120) {
            throw new RuntimeException('Informe o nome do arquivo (até 120 caracteres).');
        }

        $arquivo = $_FILES['arquivo'] ?? null;
        if (!is_array($arquivo) || !isset($arquivo['error'])) {
            throw new RuntimeException('Selecione um arquivo para enviar.');
        }
        if ($arquivo['error'] === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Selecione um arquivo para enviar.');
        }
        if ($arquivo['error'] === UPLOAD_ERR_INI_SIZE || $arquivo['error'] === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException('O arquivo excede o tamanho máximo permitido.');
        }
        if ($arquivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'])) {
            throw new RuntimeException('Falha no envio do arquivo. Tente novamente.');
        }
        if ((int) $arquivo['size'] > UPL_TAMANHO_MAX) {
            throw new RuntimeException('O arquivo deve ter no máximo 20 MB.');
        }

        $extensao = strtolower((string) pathinfo((string) $arquivo['name'], PATHINFO_EXTENSION));
        if (in_array($extensao, UPL_EXTENSOES_BLOQUEADAS, true)) {
            throw new RuntimeException('Este tipo de arquivo não é permitido.');
        }

        $stmtAluno = $pdo->prepare("SELECT codigo FROM alunos WHERE id = :id LIMIT 1");
        $stmtAluno->execute([':id' => $alunoId]);
        $codigoAluno = $stmtAluno->fetchColumn();
        if ($codigoAluno === false) {
            throw new RuntimeException('Aluno não encontrado.');
        }

        $stmtDoc = $pdo->prepare("SELECT id FROM tipo_documentos WHERE id = :id LIMIT 1");
        $stmtDoc->execute([':id' => $documentoId]);
        if (!$stmtDoc->fetchColumn()) {
            throw new RuntimeException('Tipo de documento não encontrado.');
        }

        $stmtLoc = $pdo->prepare("SELECT id FROM local_armazenamento WHERE id = :id LIMIT 1");
        $stmtLoc->execute([':id' => $localizacaoId]);
        if (!$stmtLoc->fetchColumn()) {
            throw new RuntimeException('Local de armazenamento não encontrado.');
        }

        // Remove caracteres inválidos, a extensão repetida digitada pelo usuário e normaliza
        // acentos, ç e espaços (espaços viram underscore)
        $nomeLimpo = preg_replace('/[\/\\\\:*?"<>|\x00-\x1F]/', '', $nomeDigitado);
        $nomeLimpo = trim((string) $nomeLimpo, " .");
        if ($extensao !== '' && strtolower(substr($nomeLimpo, -(strlen($extensao) + 1))) === '.' . $extensao) {
            $nomeLimpo = substr($nomeLimpo, 0, -(strlen($extensao) + 1));
        }
        $nomeLimpo = uplNormalizarNomeArquivo($nomeLimpo);
        if ($nomeLimpo === '') {
            throw new RuntimeException('Informe um nome de arquivo válido (use letras, números, espaços ou hífen).');
        }

        $pdo->beginTransaction();

        $stmtIns = $pdo->prepare(
            "INSERT INTO upload_documentos
                (alunoId, documentoId, localizacaoId, pasta, usuarioId, dtaUpload, nomeArquivo)
             VALUES
                (:alunoId, :documentoId, :localizacaoId, :pasta, :usuarioId, NOW(), '')"
        );
        $stmtIns->execute([
            ':alunoId'       => $alunoId,
            ':documentoId'   => $documentoId,
            ':localizacaoId' => $localizacaoId,
            ':pasta'         => $pasta,
            ':usuarioId'     => $usuarioId
        ]);
        $novoId = (int) $pdo->lastInsertId();

        $nomeFinal = $novoId . '-' . $codigoAluno . '-' . $nomeLimpo . ($extensao !== '' ? '.' . $extensao : '');

        $pastaDestino = uplPastaUploadAbsoluta();
        if (!is_dir($pastaDestino) && !mkdir($pastaDestino, 0775, true) && !is_dir($pastaDestino)) {
            throw new RuntimeException('Não foi possível criar a pasta de uploads no servidor.');
        }

        $arquivoDestino = $pastaDestino . DIRECTORY_SEPARATOR . $nomeFinal;
        if (!move_uploaded_file($arquivo['tmp_name'], $arquivoDestino)) {
            throw new RuntimeException('Não foi possível gravar o arquivo no servidor.');
        }

        $stmtUpd = $pdo->prepare("UPDATE upload_documentos SET nomeArquivo = :nome WHERE id = :id");
        $stmtUpd->execute([':nome' => $nomeFinal, ':id' => $novoId]);

        $pdo->commit();

        uplJson([
            'sucesso'  => true,
            'titulo'   => 'Cadastro realizado',
            'mensagem' => 'Arquivo enviado com sucesso!'
        ]);
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($arquivoDestino !== null && is_file($arquivoDestino)) {
            @unlink($arquivoDestino);
        }

        $mensagem = $erro->getMessage();
        if ($erro instanceof PDOException && strpos($mensagem, '1452') !== false) {
            $mensagem = 'Um dos vínculos informados (aluno, documento ou local) não é válido.';
        }

        uplJson([
            'sucesso'  => false,
            'titulo'   => $erro instanceof RuntimeException ? 'Atenção!' : 'Erro!',
            'mensagem' => $mensagem
        ]);
    }
}

/* ==========================================================================
   CARGA INICIAL DOS DROPDOWNS (renderização da página)
   ========================================================================== */
$listaDocumentos = $pdo->query("SELECT id, descricao FROM tipo_documentos ORDER BY descricao ASC")
                       ->fetchAll(PDO::FETCH_ASSOC);
$listaLocais     = $pdo->query("SELECT id, armario, gaveta FROM local_armazenamento ORDER BY armario ASC, gaveta ASC")
                       ->fetchAll(PDO::FETCH_ASSOC);
?>

<link rel="stylesheet" href="<?= e(assetUploadDocumentos('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetUploadDocumentos('estilos/upload_documentos.css')) ?>">

<!-- Caminho (Breadcrumb) -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">secretaria</span>
  <span class="sep">/</span>
  <span class="atual">upload_documentos</span>
</nav>

<section class="card upl-card">
  <div class="upl-cabecalho">
    <div class="card-title">Upload de Documentos</div>
    <div class="card-note">Envie documentos digitalizados vinculados a um aluno</div>
  </div>

  <form id="formUploadDocumento" method="post"
        action="blank.php?pagina=secretaria/upload_documentos&ajax=1"
        enctype="multipart/form-data" novalidate>

    <input type="hidden" name="alunoId" id="campoAlunoIdUpload" value="">

    <!-- Etapa 1: localizar o aluno -->
    <div class="upl-bloco">
      <h4 class="upl-titulo-bloco"><i class="ti ti-user-search" aria-hidden="true"></i>1. Localizar aluno</h4>

      <div id="blocoBuscaAlunoUpload">
        <label class="upl-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaAlunoUpload" class="upl-input-busca" autocomplete="off"
                 placeholder="Digite o código ou parte do nome do aluno..." aria-label="Buscar aluno por código ou nome">
        </label>
        <div id="resultadoBuscaAlunoUpload" class="upl-resultado-lista" hidden></div>
      </div>

      <div id="alunoSelecionadoUpload" class="upl-aluno-selecionado" hidden>
        <div>
          <span class="upl-aluno-rotulo">Aluno selecionado</span>
          <strong id="textoAlunoSelecionadoUpload"></strong>
        </div>
        <div class="upl-aluno-acoes">
          <button type="button" class="upl-badge-docs" id="badgeDocsAlunoUpload" title="Ver documentos já cadastrados deste aluno" hidden>
            <i class="ti ti-files" aria-hidden="true"></i>
            <span>Documentos cadastrados</span>
            <span class="upl-badge-total" id="totalDocsAlunoUpload">0</span>
          </button>
          <button type="button" class="btn-ghost" id="btnTrocarAlunoUpload">Trocar aluno</button>
        </div>
      </div>
    </div>

    <!-- Etapa 2: dados do documento (liberados após selecionar o aluno) -->
    <fieldset class="upl-bloco upl-bloqueado" id="camposDocumentoUpload" disabled>
      <div class="upl-grade">
        <div class="upl-campo">
          <label for="selectDocumentoUpload">Tipo de documento *</label>
          <select name="documentoId" id="selectDocumentoUpload" class="upl-input">
            <option value="">Selecione...</option>
            <?php foreach ($listaDocumentos as $doc): ?>
              <option value="<?= (int) $doc['id'] ?>"><?= e($doc['descricao']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="upl-campo">
          <label for="selectLocalUpload">Local de armazenamento *</label>
          <select name="localizacaoId" id="selectLocalUpload" class="upl-input">
            <option value="">Selecione...</option>
            <?php foreach ($listaLocais as $loc): ?>
              <option value="<?= (int) $loc['id'] ?>"><?= e($loc['armario']) ?> · Gaveta <?= e($loc['gaveta']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="upl-campo upl-campo-pasta" id="campoPastaWrapperUpload">
          <label for="campoPastaUpload">Pasta *</label>
          <input type="text" name="pasta" id="campoPastaUpload" class="upl-input"
                 maxlength="100" autocomplete="off" placeholder="Digite ou escolha uma pasta">
          <div id="listaPastasUpload" class="upl-sugestoes" hidden></div>
        </div>

        <div class="upl-campo">
          <label for="campoNomeArquivoUpload">Nome do arquivo *</label>
          <input type="text" name="nomeArquivo" id="campoNomeArquivoUpload" class="upl-input"
                 maxlength="120" autocomplete="off" placeholder="Ex: Certidão de Nascimento 2026">
        </div>
      </div>

      <div class="upl-campo upl-campo-arquivo">
        <label>Arquivo *</label>
        <label for="campoArquivoUpload" class="btn-primary upl-botao-arquivo">
          <i class="ti ti-upload" aria-hidden="true"></i>Escolher arquivo
        </label>
        <input type="file" name="arquivo" id="campoArquivoUpload" class="upl-arquivo-oculto">
        <span id="textoArquivoUpload" class="upl-arquivo-texto">Nenhum arquivo selecionado</span>
      </div>
    </fieldset>

    <div class="upl-rodape">
      <button type="button" class="btn-ghost" id="btnLimparFormUpload">Limpar</button>
      <button type="submit" class="btn-primary" id="btnGravarUpload" disabled>
        <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
      </button>
    </div>
  </form>
</section>

<!-- Modal: documentos já cadastrados para o aluno selecionado -->
<div class="aluno-overlay upl-modal-docs" id="modalDocsAlunoUpload" role="dialog" aria-modal="true"
     aria-labelledby="modalDocsAlunoTitulo" hidden>
  <div class="aluno-dialog upl-modal-dialog" tabindex="-1">
    <div class="aluno-head upl-modal-head">
      <h3>
        <i class="ti ti-files" aria-hidden="true"></i>
        <span id="modalDocsAlunoTitulo">Documentos do aluno</span>
      </h3>
      <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
        <i class="ti ti-x" aria-hidden="true"></i>
      </button>
    </div>

    <div class="aluno-body upl-modal-body">
      <p class="upl-modal-aluno">
        <span id="modalDocsAlunoNome"></span>
        <span class="upl-modal-contagem" id="modalDocsAlunoContagem"></span>
      </p>
      <div id="modalDocsAlunoLista" class="upl-modal-lista"></div>
    </div>

    <div class="aluno-foot upl-modal-foot">
      <button type="button" class="btn-ghost" data-fechar>Fechar</button>
    </div>
  </div>
</div>

<script src="<?= e(assetUploadDocumentos('scripts/upload_documentos.js')) ?>"></script>
