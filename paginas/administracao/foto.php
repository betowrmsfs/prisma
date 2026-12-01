<?php
/**
 * PRISMA - Cadastro / Atualização de Foto de Aluno
 * Local: /prisma/paginas/administracao/foto.php
 * Acesso: blank.php?pagina=administracao/foto
 */

if (!defined('DENTRO_DO_SISTEMA')) {
    header('Location: /prisma/blank.php?pagina=administracao/foto');
    exit();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($pdo)) {
    $caminhosConexao = [
        __DIR__ . '/../../includes/conexao.php',
        __DIR__ . '/../includes/conexao.php',
        __DIR__ . '/includes/conexao.php',
    ];
    foreach ($caminhosConexao as $arqConexao) {
        if (is_file($arqConexao)) {
            require_once $arqConexao;
            break;
        }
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

function responderJsonFoto(array $payload, int $statusCode = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=UTF-8');
    }
    echo '<!--JSON_START-->' . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . '<!--JSON_END-->';
    exit();
}

function sanitizarCodigoAlunoFoto(string $codigo): string
{
    return preg_replace('/[^A-Za-z0-9_\-]/', '', trim($codigo));
}

function obterCaminhoFotoAluno(string $codigoLimpo): array
{
    $dirFs  = __DIR__ . '/../../uploads/alunos/';
    $dirUrl = '/prisma/uploads/alunos/';
    $arq    = $codigoLimpo . '.jpg';
    return [
        'dirFs'  => $dirFs,
        'dirUrl' => $dirUrl,
        'arq'    => $arq,
        'fsPath' => $dirFs . $arq,
        'url'    => $dirUrl . $arq,
    ];
}

function salvarImagemComoJpg(string $tmpFile, string $destinoJpg): array
{
    if (!is_uploaded_file($tmpFile) && !is_file($tmpFile)) {
        return ['ok' => false, 'erro' => 'Arquivo temporário de imagem não encontrado.'];
    }

    $info = @getimagesize($tmpFile);
    if ($info === false || empty($info[2])) {
        return ['ok' => false, 'erro' => 'O arquivo enviado não é uma imagem válida.'];
    }

    $mime = (string) ($info['mime'] ?? '');
    $permitidos = ['image/jpeg', 'image/jpg', 'image/pjpeg', 'image/png', 'image/webp', 'image/gif'];
    if (!in_array(strtolower($mime), $permitidos, true)) {
        return ['ok' => false, 'erro' => 'Formato não suportado. Utilize JPG, JPEG, PNG, WEBP ou GIF.'];
    }

    if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
        $conteudo = @file_get_contents($tmpFile);
        $img = $conteudo !== false ? @imagecreatefromstring($conteudo) : false;

        if ($img !== false) {
            if (function_exists('imageexiforient') && function_exists('exif_read_data')) {
                $exif = @exif_read_data($tmpFile);
                if (!empty($exif['Orientation'])) {
                    switch ((int) $exif['Orientation']) {
                        case 3:
                            $img = @imagerotate($img, 180, 0);
                            break;
                        case 6:
                            $img = @imagerotate($img, -90, 0);
                            break;
                        case 8:
                            $img = @imagerotate($img, 90, 0);
                            break;
                    }
                }
            }

            $w = imagesx($img);
            $h = imagesy($img);
            $canvas = imagecreatetruecolor($w, $h);

            // Fundo branco evita transparência preta ao converter PNG/WEBP para JPG
            $branco = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $branco);
            imagecopy($canvas, $img, 0, 0, 0, 0, $w, $h);

            $salvou = @imagejpeg($canvas, $destinoJpg, 90);
            imagedestroy($canvas);
            imagedestroy($img);

            if ($salvou) {
                return ['ok' => true];
            }
            return ['ok' => false, 'erro' => 'Falha ao gravar o arquivo JPG no diretório de destino.'];
        }
    }

    // Fallback caso GD não esteja habilitado e o arquivo já seja JPEG
    if (in_array(strtolower($mime), ['image/jpeg', 'image/jpg', 'image/pjpeg'], true)) {
        if (@move_uploaded_file($tmpFile, $destinoJpg) || @copy($tmpFile, $destinoJpg)) {
            return ['ok' => true];
        }
    }

    return ['ok' => false, 'erro' => 'Não foi possível processar/converter a imagem para JPG.'];
}

/* ---------- Endpoints AJAX ---------- */
$acaoAjax = trim((string) ($_REQUEST['ajax_foto'] ?? ''));

if ($acaoAjax === 'buscar_alunos') {
    if (!isset($pdo)) {
        responderJsonFoto(['ok' => false, 'erro' => 'Conexão com o banco de dados indisponível.'], 500);
    }

    $termo = trim((string) ($_GET['termo'] ?? ''));
    if ($termo === '') {
        responderJsonFoto(['ok' => true, 'alunos' => []]);
    }

    try {
        // Detecta colunas opcionais como turma/serie/sexo sem quebrar se não existirem
        $sql = "SELECT id, codigo, nome, sexo
                FROM alunos
                WHERE codigo = :cod_exato OR nome LIKE :nome_like
                ORDER BY CASE WHEN codigo = :cod_ord THEN 0 ELSE 1 END, nome ASC
                LIMIT 25";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':cod_exato' => $termo,
            ':nome_like' => '%' . $termo . '%',
            ':cod_ord'   => $termo,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $alunos = [];
        foreach ($rows as $row) {
            $codLimpo = sanitizarCodigoAlunoFoto((string) ($row['codigo'] ?? ''));
            $sx       = strtoupper(trim((string) ($row['sexo'] ?? '')));
            $padrao   = ($sx === 'F' || $sx === 'FEMININO')
                ? '/prisma/uploads/alunos/imgSemFeminino.jpg'
                : '/prisma/uploads/alunos/imgSemMasculino.jpg';

            $infoFoto = $codLimpo !== '' ? obterCaminhoFotoAluno($codLimpo) : null;
            $existe   = ($infoFoto !== null && is_file($infoFoto['fsPath']));
            $urlAtual = $existe ? ($infoFoto['url'] . '?t=' . @filemtime($infoFoto['fsPath'])) : $padrao;

            $alunos[] = [
                'id'          => (int) ($row['id'] ?? 0),
                'codigo'      => (string) ($row['codigo'] ?? ''),
                'codigoLimpo' => $codLimpo,
                'nome'        => (string) ($row['nome'] ?? ''),
                'sexo'        => (string) ($row['sexo'] ?? ''),
                'existeFoto'  => $existe,
                'fotoUrl'     => $urlAtual,
                'fotoPadrao'  => $padrao,
            ];
        }

        responderJsonFoto(['ok' => true, 'alunos' => $alunos]);
    } catch (Throwable $ex) {
        responderJsonFoto(['ok' => false, 'erro' => 'Erro ao consultar alunos: ' . $ex->getMessage()], 500);
    }
}

if ($acaoAjax === 'upload_foto') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        responderJsonFoto(['ok' => false, 'erro' => 'Método de requisição inválido.'], 405);
    }

    $codigoRaw = trim((string) ($_POST['codigo'] ?? ''));
    $nomeAluno = trim((string) ($_POST['nome'] ?? ''));
    $substituir = (string) ($_POST['substituir'] ?? '0') === '1';
    $codLimpo  = sanitizarCodigoAlunoFoto($codigoRaw);

    if ($codLimpo === '') {
        responderJsonFoto(['ok' => false, 'erro' => 'Selecione um aluno com código válido antes de enviar a foto.'], 400);
    }

    $infoFoto = obterCaminhoFotoAluno($codLimpo);
    if (!is_dir($infoFoto['dirFs'])) {
        if (!@mkdir($infoFoto['dirFs'], 0775, true) && !is_dir($infoFoto['dirFs'])) {
            responderJsonFoto(['ok' => false, 'erro' => 'Diretório /prisma/uploads/alunos/ não existe e não pôde ser criado.'], 500);
        }
    }

    if (!is_writable($infoFoto['dirFs'])) {
        responderJsonFoto(['ok' => false, 'erro' => 'Sem permissão de escrita em /prisma/uploads/alunos/.'], 500);
    }

    if (!isset($_FILES['foto']) || !is_array($_FILES['foto'])) {
        responderJsonFoto(['ok' => false, 'erro' => 'Nenhuma imagem foi selecionada para upload.'], 400);
    }

    $errUpload = (int) ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errUpload !== UPLOAD_ERR_OK) {
        $mensagensErro = [
            UPLOAD_ERR_INI_SIZE   => 'A imagem excede o limite máximo permitido pelo servidor (upload_max_filesize).',
            UPLOAD_ERR_FORM_SIZE  => 'A imagem excede o tamanho máximo permitido pelo formulário.',
            UPLOAD_ERR_PARTIAL    => 'O upload da imagem foi interrompido pela metade.',
            UPLOAD_ERR_NO_FILE    => 'Selecione um arquivo de imagem para enviar.',
            UPLOAD_ERR_NO_TMP_DIR => 'Pasta temporária do servidor não encontrada.',
            UPLOAD_ERR_CANT_WRITE => 'Falha ao gravar o arquivo temporário no disco.',
            UPLOAD_ERR_EXTENSION  => 'Upload bloqueado por extensão do PHP.',
        ];
        responderJsonFoto(['ok' => false, 'erro' => $mensagensErro[$errUpload] ?? 'Erro no upload do arquivo.'], 400);
    }

    $tamanhoBytes = (int) ($_FILES['foto']['size'] ?? 0);
    $maxBytes = 8 * 1024 * 1024; // 8 MB
    if ($tamanhoBytes <= 0 || $tamanhoBytes > $maxBytes) {
        responderJsonFoto(['ok' => false, 'erro' => 'A imagem deve ter entre 1 byte e 8 MB.'], 400);
    }

    $jaExiste = is_file($infoFoto['fsPath']);
    if ($jaExiste && !$substituir) {
        responderJsonFoto([
            'ok'            => false,
            'jaExiste'      => true,
            'codigo'        => $codLimpo,
            'nome'          => $nomeAluno,
            'arquivo'       => $infoFoto['arq'],
            'fotoAtualUrl'  => $infoFoto['url'] . '?t=' . @filemtime($infoFoto['fsPath']),
            'mensagem'      => 'Já existe uma foto para o código ' . $codLimpo . ' (' . $infoFoto['arq'] . '). Deseja substituir a foto atual pela nova?',
        ]);
    }

    $tmpName = (string) $_FILES['foto']['tmp_name'];
    $resultadoSalvo = salvarImagemComoJpg($tmpName, $infoFoto['fsPath']);

    if (!$resultadoSalvo['ok']) {
        responderJsonFoto(['ok' => false, 'erro' => $resultadoSalvo['erro']], 500);
    }

    @chmod($infoFoto['fsPath'], 0664);

    responderJsonFoto([
        'ok'         => true,
        'substituida'=> $jaExiste && $substituir,
        'codigo'     => $codLimpo,
        'arquivo'    => $infoFoto['arq'],
        'caminho'    => '/prisma/uploads/alunos/' . $infoFoto['arq'],
        'fotoUrl'    => $infoFoto['url'] . '?t=' . time(),
        'mensagem'   => ($jaExiste && $substituir)
            ? 'Foto anterior substituída com sucesso em /prisma/uploads/alunos/' . $infoFoto['arq'] . '.'
            : 'Foto salva com sucesso em /prisma/uploads/alunos/' . $infoFoto['arq'] . '.',
    ]);
}

$raiz      = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$urlCssOco = '/prisma/estilos/ocorrencias.css';
$verCssOco = @filemtime($raiz . $urlCssOco) ?: 1;
$urlEndpointFoto = 'blank.php?pagina=administracao/foto';
?>

<link rel="stylesheet" href="<?= asset($urlCssOco . '?v=' . $verCssOco) ?>">

<style>
/* PRISMA - Gestão de Foto de Aluno (/prisma/paginas/administracao/foto.php) */
.ft-grid-principal {
  display: grid;
  grid-template-columns: 1.05fr 0.95fr;
  gap: 16px;
  align-items: start;
}

.ft-card {
  background: var(--bg-700, #102640);
  border: 0.5px solid var(--line, #1C3352);
  border-radius: 12px;
  padding: 18px;
}

.ft-card-titulo {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 14px;
  padding-bottom: 10px;
  border-bottom: 0.5px solid var(--line, #1C3352);
}

.ft-card-titulo h3 {
  margin: 0;
  font-size: 15px;
  font-weight: 600;
  color: var(--text-100, #F3F6FB);
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.ft-card-titulo h3 i {
  color: var(--gold, #D4A94F);
}

.ft-busca-row {
  display: flex;
  gap: 10px;
  align-items: stretch;
  margin-bottom: 14px;
}

.ft-busca-input-wrap {
  position: relative;
  flex: 1;
  min-width: 0;
}

.ft-busca-input-wrap i {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--gold, #D4A94F);
  pointer-events: none;
}

.ft-busca-input-wrap input {
  width: 100%;
  height: 40px;
  padding: 0 12px 0 36px;
  background: var(--bg-800, #081426);
  border: 1px solid var(--line-strong, #2A4468);
  border-radius: 8px;
  color: var(--text-100, #F3F6FB);
  font-size: 13.5px;
  outline: none;
  transition: border-color .15s ease;
}

.ft-busca-input-wrap input:focus {
  border-color: var(--gold, #D4A94F);
}

.ft-resultados {
  display: flex;
  flex-direction: column;
  gap: 8px;
  max-height: 390px;
  overflow-y: auto;
  padding-right: 2px;
}

.ft-aluno-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 10px 12px;
  background: var(--bg-800, #081426);
  border: 0.5px solid var(--line, #1C3352);
  border-radius: 10px;
  cursor: pointer;
  transition: border-color .15s ease, background .15s ease, transform .12s ease;
  text-align: left;
  width: 100%;
}

.ft-aluno-item:hover {
  border-color: var(--gold, #D4A94F);
  background: rgba(212, 169, 79, 0.08);
}

.ft-aluno-item.selecionado {
  border-color: var(--gold, #D4A94F);
  background: rgba(212, 169, 79, 0.14);
  box-shadow: inset 3px 0 0 var(--gold, #D4A94F);
}

.ft-aluno-esq {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
}

.ft-mini-avatar {
  width: 42px;
  height: 42px;
  border-radius: 8px;
  object-fit: cover;
  border: 1px solid var(--line-strong, #2A4468);
  background: var(--bg-700, #102640);
  flex-shrink: 0;
}

.ft-aluno-info {
  min-width: 0;
}

.ft-aluno-nome {
  font-size: 13.5px;
  font-weight: 600;
  color: var(--text-100, #F3F6FB);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.ft-aluno-meta {
  font-size: 11.5px;
  color: var(--text-300, #C9D6E8);
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 2px;
  flex-wrap: wrap;
}

.ft-tag-cod {
  color: var(--gold, #D4A94F);
  font-weight: 600;
}

.ft-badge-foto {
  font-size: 10.5px;
  padding: 2px 7px;
  border-radius: 999px;
  font-weight: 600;
  white-space: nowrap;
}

.ft-badge-ok {
  background: rgba(46, 160, 67, 0.16);
  color: #6ee79a;
  border: 0.5px solid rgba(110, 231, 154, 0.35);
}

.ft-badge-sem {
  background: rgba(212, 169, 79, 0.14);
  color: var(--gold, #D4A94F);
  border: 0.5px solid rgba(212, 169, 79, 0.35);
}

.ft-selecionado-box {
  background: var(--bg-800, #081426);
  border: 0.5px solid var(--line, #1C3352);
  border-left: 3px solid var(--gold, #D4A94F);
  border-radius: 10px;
  padding: 14px;
  margin-bottom: 14px;
}

.ft-selecionado-topo {
  display: flex;
  gap: 16px;
  align-items: center;
  flex-wrap: wrap;
}

.ft-preview-quadro {
  display: flex;
  gap: 14px;
  align-items: center;
  flex-wrap: wrap;
}

.ft-foto-box {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
}

.ft-foto-box span {
  font-size: 11px;
  color: var(--text-300, #C9D6E8);
}

.ft-foto-img {
  width: 112px;
  height: 112px;
  object-fit: cover;
  border-radius: 10px;
  border: 1px solid var(--gold, #D4A94F);
  background: var(--bg-700, #102640);
}

.ft-detalhes-aluno {
  flex: 1;
  min-width: 190px;
}

.ft-detalhes-aluno .ft-nome-destaque {
  font-size: 16px;
  font-weight: 600;
  color: var(--text-100, #F3F6FB);
  margin-bottom: 4px;
}

.ft-detalhes-aluno .ft-linha-info {
  font-size: 12.5px;
  color: var(--text-300, #C9D6E8);
  margin-bottom: 4px;
}

.ft-detalhes-aluno .ft-destino-arq {
  font-size: 12px;
  color: var(--gold, #D4A94F);
  word-break: break-all;
}

.ft-dropzone {
  position: relative;
  border: 1.5px dashed var(--line-strong, #2A4468);
  border-radius: 10px;
  background: var(--bg-800, #081426);
  padding: 18px 14px;
  text-align: center;
  transition: border-color .15s ease, background .15s ease;
  margin-bottom: 14px;
}

.ft-dropzone.dragover {
  border-color: var(--gold, #D4A94F);
  background: rgba(212, 169, 79, 0.10);
}

.ft-dropzone i {
  font-size: 24px;
  color: var(--gold, #D4A94F);
  margin-bottom: 6px;
  display: block;
}

.ft-dropzone p {
  margin: 0 0 4px;
  font-size: 13px;
  color: var(--text-100, #F3F6FB);
  font-weight: 500;
}

.ft-dropzone small {
  font-size: 11.5px;
  color: var(--text-300, #C9D6E8);
  display: block;
  margin-bottom: 10px;
}

.ft-file-input {
  display: none;
}

.ft-acoes-upload {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
  align-items: center;
}

.ft-vazio {
  padding: 28px 16px;
  text-align: center;
  color: var(--text-300, #C9D6E8);
  font-size: 13px;
  border: 0.5px dashed var(--line, #1C3352);
  border-radius: 10px;
  background: rgba(8, 20, 38, 0.45);
}

.ft-vazio i {
  font-size: 22px;
  color: var(--gold, #D4A94F);
  display: block;
  margin-bottom: 8px;
}

/* Padronização SweetAlert2 no tema escuro/dourado do PRISMA */
.swal2-popup.prisma-swal {
  background: #102640 !important;
  color: #F3F6FB !important;
  border: 1px solid #2A4468 !important;
  border-radius: 12px !important;
}
.swal2-popup.prisma-swal .swal2-title {
  color: #F3F6FB !important;
  font-size: 18px !important;
}
.swal2-popup.prisma-swal .swal2-html-container {
  color: #C9D6E8 !important;
  font-size: 13.5px !important;
}
.swal2-popup.prisma-swal .swal2-confirm {
  background-color: #D4A94F !important;
  color: #081426 !important;
  font-weight: 600 !important;
}
.swal2-popup.prisma-swal .swal2-cancel {
  background-color: #1C3352 !important;
  color: #F3F6FB !important;
}

@media (max-width: 900px) {
  .ft-grid-principal {
    grid-template-columns: 1fr;
  }
}
</style>

<section class="greeting oco-greeting">
  <div>
    <h2>Foto de Aluno</h2>
    <p>Pesquise por código ou nome, selecione o aluno e envie a foto para <strong>/prisma/uploads/alunos/&lt;codigo&gt;.jpg</strong>.</p>
  </div>
  <nav class="oco-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Administração</span>
    <span>/</span>
    <strong>Foto</strong>
  </nav>
</section>

<div class="ft-grid-principal">
  <!-- Coluna 1: Pesquisa e Seleção de Aluno -->
  <section class="ft-card">
    <div class="ft-card-titulo">
      <h3><i class="fa fa-search"></i> 1. Pesquisar e Selecionar Aluno</h3>
      <span id="ftContadorResultados" class="pq-id">0 resultado(s)</span>
    </div>

    <form id="formBuscaAlunoFoto" class="ft-busca-row" autocomplete="off">
      <div class="ft-busca-input-wrap">
        <i class="fa fa-id-card-o"></i>
        <input type="text" id="inputBuscaAlunoFoto" placeholder="Digite o código exato ou parte do nome do aluno...">
      </div>
      <button type="submit" id="btnBuscarAlunoFoto" class="btn-prisma btn-prisma-primary">
        <i class="fa fa-search"></i> Buscar
      </button>
    </form>

    <div id="listaAlunosFoto" class="ft-resultados">
      <div class="ft-vazio">
        <i class="fa fa-user-circle-o"></i>
        Digite o código ou o nome do aluno e clique em <strong>Buscar</strong> para selecionar.
      </div>
    </div>
  </section>

  <!-- Coluna 2: Upload e Substituição da Foto -->
  <section class="ft-card">
    <div class="ft-card-titulo">
      <h3><i class="fa fa-camera"></i> 2. Enviar Foto do Aluno</h3>
      <span id="ftStatusCodigo" class="ft-tag-cod">Nenhum selecionado</span>
    </div>

    <div id="painelSemSelecao" class="ft-vazio">
      <i class="fa fa-hand-pointer-o"></i>
      Selecione um aluno na lista ao lado para habilitar o envio da imagem.
    </div>

    <div id="painelUploadAluno" style="display:none;">
      <div class="ft-selecionado-box">
        <div class="ft-selecionado-topo">
          <div class="ft-preview-quadro">
            <div class="ft-foto-box">
              <img id="imgFotoAtualAluno" class="ft-foto-img" src="/prisma/uploads/alunos/imgSemMasculino.jpg" alt="Foto atual do aluno">
              <span id="legFotoAtual">Foto atual</span>
            </div>
            <div class="ft-foto-box" id="boxNovaPreview" style="display:none;">
              <img id="imgNovaPreview" class="ft-foto-img" src="" alt="Prévia da nova foto">
              <span>Nova imagem</span>
            </div>
          </div>

          <div class="ft-detalhes-aluno">
            <div id="detNomeAluno" class="ft-nome-destaque">-</div>
            <div id="detCodigoAluno" class="ft-linha-info">Código: -</div>
            <div id="detStatusArquivo" class="ft-linha-info">Status: -</div>
            <div id="detDestinoArquivo" class="ft-destino-arq">Destino: /prisma/uploads/alunos/.jpg</div>
          </div>
        </div>
      </div>

      <form id="formUploadFotoAluno" enctype="multipart/form-data">
        <input type="hidden" id="hidCodigoAluno" name="codigo" value="">
        <input type="hidden" id="hidNomeAluno" name="nome" value="">
        <input type="file" id="inputArquivoFoto" name="foto" class="ft-file-input" accept="image/jpeg,image/png,image/webp,image/gif">

        <div id="dropzoneFoto" class="ft-dropzone">
          <i class="fa fa-cloud-upload"></i>
          <p id="textoArquivoSelecionado">Clique para escolher uma imagem ou arraste até aqui</p>
          <small>Será salva automaticamente como <strong>&lt;codigo&gt;.jpg</strong> em /prisma/uploads/alunos/</small>
          <button type="button" id="btnEscolherArquivo" class="btn-prisma btn-prisma-ghost">
            <i class="fa fa-folder-open-o"></i> Selecionar imagem
          </button>
        </div>

        <div class="ft-acoes-upload">
          <button type="submit" id="btnSalvarFotoAluno" class="btn-prisma btn-prisma-primary">
            <i class="fa fa-upload"></i> Salvar Foto
          </button>
          <button type="button" id="btnLimparSelecaoFoto" class="btn-prisma btn-prisma-ghost">
            <i class="fa fa-times"></i> Limpar
          </button>
        </div>
      </form>
    </div>
  </section>
</div>

<script>
(function () {
  var ENDPOINT = <?= json_encode($urlEndpointFoto, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var alunoSelecionado = null;
  var arquivoSelecionado = null;

  var formBusca = document.getElementById('formBuscaAlunoFoto');
  var inputBusca = document.getElementById('inputBuscaAlunoFoto');
  var btnBuscar = document.getElementById('btnBuscarAlunoFoto');
  var listaAlunosEl = document.getElementById('listaAlunosFoto');
  var contadorEl = document.getElementById('ftContadorResultados');

  var painelSemSelecao = document.getElementById('painelSemSelecao');
  var painelUpload = document.getElementById('painelUploadAluno');
  var statusCodigoEl = document.getElementById('ftStatusCodigo');

  var imgFotoAtual = document.getElementById('imgFotoAtualAluno');
  var legFotoAtual = document.getElementById('legFotoAtual');
  var boxNovaPreview = document.getElementById('boxNovaPreview');
  var imgNovaPreview = document.getElementById('imgNovaPreview');
  var detNomeAluno = document.getElementById('detNomeAluno');
  var detCodigoAluno = document.getElementById('detCodigoAluno');
  var detStatusArquivo = document.getElementById('detStatusArquivo');
  var detDestinoArquivo = document.getElementById('detDestinoArquivo');

  var formUpload = document.getElementById('formUploadFotoAluno');
  var hidCodigo = document.getElementById('hidCodigoAluno');
  var hidNome = document.getElementById('hidNomeAluno');
  var inputArquivo = document.getElementById('inputArquivoFoto');
  var dropzone = document.getElementById('dropzoneFoto');
  var btnEscolherArquivo = document.getElementById('btnEscolherArquivo');
  var textoArquivo = document.getElementById('textoArquivoSelecionado');
  var btnSalvarFoto = document.getElementById('btnSalvarFotoAluno');
  var btnLimparSelecao = document.getElementById('btnLimparSelecaoFoto');

  function esc(v) {
    return String(v == null ? '' : v)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function extrairJson(txt) {
    var ini = txt.indexOf('<!--JSON_START-->');
    var fim = txt.indexOf('<!--JSON_END-->');
    var alvo = (ini !== -1 && fim !== -1 && fim > ini)
      ? txt.slice(ini + '<!--JSON_START-->'.length, fim).trim()
      : txt.trim();
    return JSON.parse(alvo);
  }

  function alertaPadrao(opcoes) {
    if (typeof window.Swal !== 'undefined' && typeof window.Swal.fire === 'function') {
      return window.Swal.fire(Object.assign({
        customClass: { popup: 'prisma-swal' }
      }, opcoes));
    }
    if (opcoes.showCancelButton) {
      var ok = window.confirm((opcoes.title ? opcoes.title + '\n\n' : '') + (opcoes.text || 'Confirmar?'));
      return Promise.resolve({ isConfirmed: ok });
    }
    window.alert((opcoes.title ? opcoes.title + '\n\n' : '') + (opcoes.text || ''));
    return Promise.resolve({ isConfirmed: true });
  }

  function limparArquivoEscolhido() {
    arquivoSelecionado = null;
    inputArquivo.value = '';
    textoArquivo.textContent = 'Clique para escolher uma imagem ou arraste até aqui';
    boxNovaPreview.style.display = 'none';
    imgNovaPreview.removeAttribute('src');
  }

  function atualizarDetalhesAluno(aluno) {
    if (!aluno) {
      alunoSelecionado = null;
      painelUpload.style.display = 'none';
      painelSemSelecao.style.display = '';
      statusCodigoEl.textContent = 'Nenhum selecionado';
      hidCodigo.value = '';
      hidNome.value = '';
      limparArquivoEscolhido();
      return;
    }

    alunoSelecionado = aluno;
    painelSemSelecao.style.display = 'none';
    painelUpload.style.display = '';

    var codExib = aluno.codigoLimpo || aluno.codigo || '-';
    statusCodigoEl.textContent = 'Código: ' + codExib;
    hidCodigo.value = aluno.codigoLimpo || '';
    hidNome.value = aluno.nome || '';

    detNomeAluno.textContent = aluno.nome || '-';
    detCodigoAluno.textContent = 'Código do aluno: ' + (aluno.codigo || '-');

    imgFotoAtual.onerror = function () {
      this.onerror = null;
      this.src = aluno.fotoPadrao || '/prisma/uploads/alunos/imgSemMasculino.jpg';
    };
    imgFotoAtual.src = aluno.fotoUrl || aluno.fotoPadrao || '/prisma/uploads/alunos/imgSemMasculino.jpg';

    if (aluno.existeFoto) {
      legFotoAtual.textContent = 'Foto existente';
      detStatusArquivo.innerHTML = 'Status atual: <span class="ft-badge-foto ft-badge-ok">Já existe (' + esc(aluno.codigoLimpo) + '.jpg)</span>';
    } else {
      legFotoAtual.textContent = 'Sem foto';
      detStatusArquivo.innerHTML = 'Status atual: <span class="ft-badge-foto ft-badge-sem">Sem foto cadastrada</span>';
    }

    detDestinoArquivo.textContent = 'Destino ao salvar: /prisma/uploads/alunos/' + (aluno.codigoLimpo || '<codigo>') + '.jpg';
    limparArquivoEscolhido();
  }

  function renderizarListaAlunos(alunos) {
    contadorEl.textContent = alunos.length + ' resultado(s)';

    if (!alunos || alunos.length === 0) {
      listaAlunosEl.innerHTML =
        '<div class="ft-vazio">' +
          '<i class="fa fa-search"></i>' +
          'Nenhum aluno encontrado para o código ou nome informado.' +
        '</div>';
      return;
    }

    listaAlunosEl.innerHTML = '';
    alunos.forEach(function (al) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'ft-aluno-item' + (alunoSelecionado && String(alunoSelecionado.id) === String(al.id) ? ' selecionado' : '');

      var badge = al.existeFoto
        ? '<span class="ft-badge-foto ft-badge-ok"><i class="fa fa-check"></i> Com foto</span>'
        : '<span class="ft-badge-foto ft-badge-sem">Sem foto</span>';

      btn.innerHTML =
        '<div class="ft-aluno-esq">' +
          '<img class="ft-mini-avatar" src="' + esc(al.fotoUrl) + '" alt="' + esc(al.nome) + '" onerror="this.onerror=null;this.src=\'' + esc(al.fotoPadrao) + '\';">' +
          '<div class="ft-aluno-info">' +
            '<div class="ft-aluno-nome">' + esc(al.nome) + '</div>' +
            '<div class="ft-aluno-meta">' +
              '<span class="ft-tag-cod">Cód.: ' + esc(al.codigo) + '</span>' +
              badge +
            '</div>' +
          '</div>' +
        '</div>' +
        '<i class="fa fa-chevron-right" style="color:var(--gold,#D4A94F);"></i>';

      btn.addEventListener('click', function () {
        Array.prototype.forEach.call(listaAlunosEl.querySelectorAll('.ft-aluno-item'), function (el) {
          el.classList.remove('selecionado');
        });
        btn.classList.add('selecionado');
        atualizarDetalhesAluno(al);
      });

      listaAlunosEl.appendChild(btn);
    });
  }

  function buscarAlunos() {
    var termo = inputBusca.value.trim();
    if (termo === '') {
      renderizarListaAlunos([]);
      listaAlunosEl.innerHTML =
        '<div class="ft-vazio">' +
          '<i class="fa fa-info-circle"></i>' +
          'Informe um código ou parte do nome do aluno para pesquisar.' +
        '</div>';
      return;
    }

    var htmlBtn = btnBuscar.innerHTML;
    btnBuscar.disabled = true;
    btnBuscar.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Buscando...';

    var sep = ENDPOINT.indexOf('?') === -1 ? '?' : '&';
    var url = ENDPOINT + sep + 'ajax_foto=buscar_alunos&termo=' + encodeURIComponent(termo);

    fetch(url, {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    })
      .then(function (resp) { return resp.text(); })
      .then(function (txt) {
        var data = extrairJson(txt);
        if (!data || !data.ok) {
          alertaPadrao({
            icon: 'error',
            title: 'Erro na pesquisa',
            text: (data && data.erro) ? data.erro : 'Não foi possível consultar os alunos.'
          });
          return;
        }
        renderizarListaAlunos(data.alunos || []);
      })
      .catch(function () {
        alertaPadrao({
          icon: 'error',
          title: 'Falha de comunicação',
          text: 'Não foi possível buscar os alunos no servidor.'
        });
      })
      .finally(function () {
        btnBuscar.disabled = false;
        btnBuscar.innerHTML = htmlBtn;
      });
  }

  function definirArquivo(file) {
    if (!file) return;
    var tiposValidos = ['image/jpeg', 'image/jpg', 'image/pjpeg', 'image/png', 'image/webp', 'image/gif'];
    if (file.type && tiposValidos.indexOf(file.type.toLowerCase()) === -1) {
      alertaPadrao({
        icon: 'warning',
        title: 'Formato inválido',
        text: 'Escolha um arquivo de imagem (JPG, PNG, WEBP ou GIF).'
      });
      return;
    }

    arquivoSelecionado = file;
    textoArquivo.textContent = file.name + ' (' + Math.max(1, Math.round(file.size / 1024)) + ' KB)';

    var reader = new FileReader();
    reader.onload = function (e) {
      imgNovaPreview.src = e.target.result;
      boxNovaPreview.style.display = '';
    };
    reader.readAsDataURL(file);
  }

  function enviarUpload(substituir) {
    if (!alunoSelecionado || !alunoSelecionado.codigoLimpo) {
      alertaPadrao({
        icon: 'warning',
        title: 'Aluno não selecionado',
        text: 'Selecione um aluno antes de enviar a foto.'
      });
      return;
    }

    if (!arquivoSelecionado) {
      alertaPadrao({
        icon: 'warning',
        title: 'Imagem não escolhida',
        text: 'Selecione uma imagem para enviar.'
      });
      return;
    }

    var fd = new FormData();
    fd.append('ajax_foto', 'upload_foto');
    fd.append('codigo', alunoSelecionado.codigoLimpo);
    fd.append('nome', alunoSelecionado.nome || '');
    fd.append('substituir', substituir ? '1' : '0');
    fd.append('foto', arquivoSelecionado);

    var htmlBtn = btnSalvarFoto.innerHTML;
    btnSalvarFoto.disabled = true;
    btnSalvarFoto.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Enviando...';

    var sep = ENDPOINT.indexOf('?') === -1 ? '?' : '&';
    fetch(ENDPOINT + sep + 'ajax_foto=upload_foto', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      body: fd
    })
      .then(function (resp) { return resp.text(); })
      .then(function (txt) {
        var res = extrairJson(txt);

        if (res && res.jaExiste) {
          alertaPadrao({
            icon: 'question',
            title: 'Foto já existente',
            html:
              '<p>Já existe uma foto gravada em <strong>/prisma/uploads/alunos/' + esc(res.arquivo) + '</strong> para o código <strong>' + esc(res.codigo) + '</strong>.</p>' +
              '<p style="margin-top:8px;">Deseja substituir a foto atual pela nova?</p>',
            showCancelButton: true,
            confirmButtonText: 'Sim, substituir',
            cancelButtonText: 'Não, manter atual'
          }).then(function (result) {
            if (result.isConfirmed) {
              enviarUpload(true);
            } else {
              alertaPadrao({
                icon: 'info',
                title: 'Foto anterior mantida',
                text: 'A foto atual em /prisma/uploads/alunos/' + (res.arquivo || (alunoSelecionado.codigoLimpo + '.jpg')) + ' foi mantida sem alterações.'
              });
            }
          });
          return;
        }

        if (!res || !res.ok) {
          alertaPadrao({
            icon: 'error',
            title: 'Não foi possível salvar',
            text: (res && res.erro) ? res.erro : 'Ocorreu um erro ao gravar a foto do aluno.'
          });
          return;
        }

        alunoSelecionado.existeFoto = true;
        alunoSelecionado.fotoUrl = res.fotoUrl;
        atualizarDetalhesAluno(alunoSelecionado);
        if (inputBusca.value.trim() !== '') {
          buscarAlunos();
        }

        alertaPadrao({
          icon: 'success',
          title: res.substituida ? 'Foto substituída!' : 'Foto gravada!',
          text: res.mensagem || ('Imagem salva em /prisma/uploads/alunos/' + alunoSelecionado.codigoLimpo + '.jpg.')
        });
      })
      .catch(function () {
        alertaPadrao({
          icon: 'error',
          title: 'Falha no upload',
          text: 'Não foi possível concluir o envio da imagem para o servidor.'
        });
      })
      .finally(function () {
        btnSalvarFoto.disabled = false;
        btnSalvarFoto.innerHTML = htmlBtn;
      });
  }

  formBusca.addEventListener('submit', function (ev) {
    ev.preventDefault();
    buscarAlunos();
  });

  btnEscolherArquivo.addEventListener('click', function () {
    inputArquivo.click();
  });

  dropzone.addEventListener('click', function (ev) {
    if (ev.target !== btnEscolherArquivo && !btnEscolherArquivo.contains(ev.target)) {
      inputArquivo.click();
    }
  });

  inputArquivo.addEventListener('change', function () {
    if (inputArquivo.files && inputArquivo.files[0]) {
      definirArquivo(inputArquivo.files[0]);
    }
  });

  ['dragenter', 'dragover'].forEach(function (evtName) {
    dropzone.addEventListener(evtName, function (ev) {
      ev.preventDefault();
      ev.stopPropagation();
      dropzone.classList.add('dragover');
    });
  });

  ['dragleave', 'drop'].forEach(function (evtName) {
    dropzone.addEventListener(evtName, function (ev) {
      ev.preventDefault();
      ev.stopPropagation();
      dropzone.classList.remove('dragover');
    });
  });

  dropzone.addEventListener('drop', function (ev) {
    var dt = ev.dataTransfer;
    if (dt && dt.files && dt.files[0]) {
      definirArquivo(dt.files[0]);
    }
  });

  formUpload.addEventListener('submit', function (ev) {
    ev.preventDefault();
    enviarUpload(false);
  });

  btnLimparSelecao.addEventListener('click', function () {
    atualizarDetalhesAluno(null);
    Array.prototype.forEach.call(listaAlunosEl.querySelectorAll('.ft-aluno-item'), function (el) {
      el.classList.remove('selecionado');
    });
  });
})();
</script>