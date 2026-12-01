<?php
/**
 * PRISMA - Página Alteração de Senha do Usuário Logado
 * Padrão visual alinhado a menu.php / correlacao.php / filiacao.php / alunos.php
 * Local sugerido: /prisma/paginas/administracao/trocar_senha.php
 */

// Inicia o buffer de saída para evitar que qualquer saída acidental corrompa o JSON das requisições AJAX
ob_start();

// Validação de segurança do sistema
if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: ../../blank.php?pagina=administracao/trocar_senha");
    exit();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Conexão com o banco de dados
if (file_exists(__DIR__ . '/../../includes/conexao.php')) {
    require_once __DIR__ . '/../../includes/conexao.php';
}

if (!function_exists('e')) {
    function e($valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Colunas reais da tabela `usuarios`
 */
$TABELA_USUARIOS = 'usuarios';
$COLUNA_ID       = 'id';
$COLUNA_CODIGO   = 'codigo';
$COLUNA_NOME     = 'nome';
$COLUNA_SENHA    = 'senha';
$COLUNA_DICA     = 'dica';

/**
 * Obtém exclusivamente o ID do usuário autenticado na sessão
 */
function obterIdUsuarioLogado(): int
{
    $chaves = ['usuario_id', 'id_usuario', 'user_id', 'id'];
    foreach ($chaves as $chave) {
        if (!empty($_SESSION[$chave]) && intval($_SESSION[$chave]) > 0) {
            return intval($_SESSION[$chave]);
        }
    }

    if (isset($_SESSION['usuario']) && is_array($_SESSION['usuario'])) {
        foreach (['id', 'usuario_id', 'id_usuario'] as $subchave) {
            if (!empty($_SESSION['usuario'][$subchave]) && intval($_SESSION['usuario'][$subchave]) > 0) {
                return intval($_SESSION['usuario'][$subchave]);
            }
        }
    }

    return 0;
}

$id_usuario_logado = obterIdUsuarioLogado();

// Processamento da alteração de senha via POST (AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao']) && $_POST['acao'] === 'trocar_senha') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }

    $flags_json = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
    $responder = function (bool $sucesso, string $mensagem) use ($flags_json) {
        echo json_encode(['sucesso' => $sucesso, 'mensagem' => $mensagem], $flags_json);
        exit();
    };

    if ($id_usuario_logado <= 0) {
        $responder(false, 'Sessão expirada ou usuário não identificado. Efetue o login novamente.');
    }

    if (!isset($pdo)) {
        $responder(false, 'Erro de conexão com o banco de dados.');
    }

    $nova_senha      = (string) ($_POST['nova_senha'] ?? '');
    $confirmar_senha = (string) ($_POST['confirmar_senha'] ?? '');
    $dica_senha      = trim((string) ($_POST['dica_senha'] ?? ''));

    if ($nova_senha === '') {
        $responder(false, 'Informe a nova senha.');
    }

    if (mb_strlen($nova_senha, 'UTF-8') < 6) {
        $responder(false, 'A nova senha deve conter no mínimo 6 caracteres.');
    }

    if ($confirmar_senha === '') {
        $responder(false, 'Confirme a nova senha.');
    }

    if ($nova_senha !== $confirmar_senha) {
        $responder(false, 'A nova senha e a confirmação não conferem.');
    }

    try {
        // Verifica se o usuário logado realmente existe na base
        $stmt_chk = $pdo->prepare("SELECT {$COLUNA_ID} FROM {$TABELA_USUARIOS} WHERE {$COLUNA_ID} = :id LIMIT 1");
        $stmt_chk->execute([':id' => $id_usuario_logado]);
        if (!$stmt_chk->fetch(PDO::FETCH_ASSOC)) {
            $responder(false, 'Usuário logado não encontrado no cadastro.');
        }

        $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);

        $sql_upd = "UPDATE {$TABELA_USUARIOS}
                       SET {$COLUNA_SENHA} = :senha,
                           {$COLUNA_DICA}  = :dica
                     WHERE {$COLUNA_ID}    = :id";

        $stmt_upd = $pdo->prepare($sql_upd);
        $stmt_upd->execute([
            ':senha' => $senha_hash,
            ':dica'  => ($dica_senha !== '' ? $dica_senha : null),
            ':id'    => $id_usuario_logado
        ]);

        $responder(true, 'Senha e dica atualizadas com sucesso!');
    } catch (Throwable $e) {
        $responder(false, 'Erro ao atualizar a senha: ' . $e->getMessage());
    }
}

// Recupera os dados atuais do usuário logado (código, nome e dica atual de senha)
$dados_usuario = [
    'codigo'     => '',
    'nome'       => $_SESSION['usuario_nome'] ?? ($_SESSION['nome'] ?? 'Usuário Logado'),
    'dica_senha' => ''
];
$erro_sessao = '';

if ($id_usuario_logado <= 0) {
    $erro_sessao = 'Não foi possível identificar o usuário logado na sessão atual.';
} elseif (isset($pdo)) {
    try {
        $sql_user = "SELECT {$COLUNA_ID} AS id,
                            {$COLUNA_CODIGO} AS codigo,
                            {$COLUNA_NOME} AS nome,
                            {$COLUNA_DICA} AS dica
                       FROM {$TABELA_USUARIOS}
                      WHERE {$COLUNA_ID} = :id
                      LIMIT 1";
        $stmt_user = $pdo->prepare($sql_user);
        $stmt_user->execute([':id' => $id_usuario_logado]);
        $row_user = $stmt_user->fetch(PDO::FETCH_ASSOC);

        if ($row_user) {
            $dados_usuario['codigo']     = $row_user['codigo'] ?? '';
            $dados_usuario['nome']       = $row_user['nome'] ?? $dados_usuario['nome'];
            $dados_usuario['dica_senha'] = $row_user['dica'] ?? '';
        } else {
            $erro_sessao = 'Cadastro do usuário logado não localizado na tabela de usuários.';
        }
    } catch (Throwable $e) {
        $erro_sessao = 'Erro ao carregar dados do usuário: ' . $e->getMessage();
    }
}

// Formata exibição apenas com Primeiro e Último nome no cabeçalho do cartão
$partes_nome = preg_split('/\s+/', trim((string) $dados_usuario['nome']));
$nome_exibicao = count($partes_nome) > 1
    ? $partes_nome[0] . ' ' . end($partes_nome)
    : ($partes_nome[0] ?? 'Usuário');

// Rota atual para o action do formulário
$pagina_atual = $_GET['pagina'] ?? 'administracao/trocar_senha';

if (ob_get_length()) {
    ob_end_clean();
}
?>

<!-- Estilos CSS embutidos no padrão PRISMA (tons de azul dos modais de alunos) -->
<style>
:root {
  --prisma-navy: #33445f;
  --prisma-navy-dark: #222d32;
  --prisma-navy-deep: #0f172a;
  --prisma-slate: #3b4d6a;
  --prisma-glow: #5a7ca9;
  --prisma-blue: #5B8BC4;
  --prisma-gold: #D4A94F;
  --prisma-gold-hover: #c4973f;
  --prisma-surface: #edf0f4;
  --prisma-border: #e2e8f0;
  --prisma-text: #1e293b;
  --prisma-muted: #64748b;
  --prisma-backdrop-light: rgba(241, 245, 249, 0.72);
  --prisma-dialog-bg: #132c4e;
  --prisma-head-bg: #1a3a63;
  --prisma-field-bg: #0f2340;
  --prisma-line: rgba(255, 255, 255, 0.1);
  --prisma-line-strong: rgba(255, 255, 255, 0.14);
  --prisma-text-100: #f1f5f9;
  --prisma-text-200: #e2e8f0;
  --prisma-text-500: #94a3b8;
}

/* Cabeçalho da página */
.senha-greeting {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.senha-breadcrumb {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12.5px;
  color: var(--prisma-muted);
}

.senha-breadcrumb a {
  color: var(--prisma-navy);
  text-decoration: none;
  font-weight: 500;
}

.senha-breadcrumb a:hover {
  text-decoration: underline;
}

.senha-breadcrumb strong {
  color: var(--prisma-text);
  font-weight: 600;
}

/* Área do formulário: ocupa toda a largura da área de conteúdo (como a listagem de alunos)
   e recebe 30px de respiro no topo */
.senha-wrapper {
  width: 100%;
  box-sizing: border-box;
  margin: 30px 0 0;
  padding: 0;
}

.senha-card {
  width: 100%;
  box-sizing: border-box;
  background: var(--bg-700, var(--prisma-dialog-bg));
  border: 0.5px solid var(--line-strong, var(--prisma-line-strong));
  border-radius: 12px;
  overflow: hidden;
  box-shadow: 0 30px 70px rgba(15, 23, 42, 0.35), 0 0 0 6px rgba(255, 255, 255, 0.6);
}

.senha-card-header {
  background: var(--bg-600, var(--prisma-head-bg));
  color: var(--prisma-text-100);
  padding: 16px 24px;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  border-bottom: 0.5px solid var(--line-strong, var(--prisma-line-strong));
}

.senha-card-header-info {
  display: flex;
  align-items: center;
  gap: 12px;
}

.senha-card-icon {
  width: 38px;
  height: 38px;
  border-radius: 9px;
  background: rgba(212, 169, 79, 0.14);
  color: var(--prisma-gold);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 17px;
  flex-shrink: 0;
}

.senha-card-header h3 {
  margin: 0;
  font-size: 15.5px;
  font-weight: 500;
  color: var(--prisma-text-100);
}

.senha-card-header p {
  margin: 2px 0 0;
  font-size: 12px;
  color: var(--prisma-text-500);
}

.senha-usuario-badge {
  background: var(--bg-800, var(--prisma-field-bg));
  border: 0.5px solid var(--prisma-line-strong);
  color: var(--prisma-text-100);
  padding: 5px 11px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 500;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  white-space: nowrap;
}

.senha-usuario-badge i {
  color: var(--prisma-gold);
}

.senha-card-body {
  padding: 24px;
  background: var(--bg-700, var(--prisma-dialog-bg));
}

.senha-alerta-erro {
  background: rgba(248, 113, 113, 0.12);
  border: 1px solid rgba(248, 113, 113, 0.35);
  color: #fecaca;
  padding: 12px 14px;
  border-radius: 8px;
  font-size: 13px;
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 18px;
}

/* Campos em grade: duas colunas em telas largas, dica ocupa a linha inteira */
.senha-campos {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 18px 20px;
}

.senha-form-group {
  min-width: 0;
}

.senha-form-group-largo {
  grid-column: 1 / -1;
}

.senha-form-group label {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  font-size: 12.5px;
  font-weight: 500;
  color: var(--prisma-text-200);
  margin-bottom: 6px;
}

.senha-form-group label span.label-hint {
  font-size: 11px;
  font-weight: 500;
  color: var(--prisma-text-500);
  text-align: right;
}

.senha-input-icon {
  position: relative;
  display: flex;
  align-items: center;
}

.senha-input-icon > i.icone-esquerda {
  position: absolute;
  left: 12px;
  color: var(--prisma-text-500);
  font-size: 13.5px;
  pointer-events: none;
  z-index: 2;
}

.senha-input-icon input {
  width: 100%;
  height: 38px;
  padding: 0 38px 0 36px;
  border: 0.5px solid var(--line-strong, var(--prisma-line-strong));
  border-radius: 8px;
  font-size: 13.5px;
  color: var(--prisma-text-100);
  background: var(--bg-800, var(--prisma-field-bg));
  outline: none;
  transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.senha-input-icon input::placeholder {
  color: #64748b;
}

.senha-input-icon input:focus {
  border-color: var(--prisma-gold);
  box-shadow: 0 0 0 3px rgba(212, 169, 79, 0.18);
}

.senha-input-icon:focus-within > i.icone-esquerda {
  color: var(--prisma-gold);
}

.senha-input-icon input:disabled {
  background: #0b1a30;
  color: #64748b;
  cursor: not-allowed;
}

.btn-toggle-senha {
  position: absolute;
  right: 8px;
  width: 28px;
  height: 28px;
  border: none;
  background: transparent;
  color: var(--prisma-text-500);
  border-radius: 6px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: color 0.15s ease, background 0.15s ease;
}

.btn-toggle-senha:hover {
  color: var(--prisma-text-100);
  background: rgba(255, 255, 255, 0.08);
}

.senha-help-text {
  margin-top: 6px;
  font-size: 11.5px;
  color: var(--prisma-text-500);
  display: flex;
  align-items: center;
  gap: 5px;
}

.senha-card-footer {
  padding: 16px 24px;
  background: var(--bg-800, var(--prisma-field-bg));
  border-top: 0.5px solid var(--prisma-line);
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 10px;
}

/* Botões padrão PRISMA (dourado sobre azul, como os modais de alunos) */
.btn-prisma {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  height: 36px;
  min-width: 130px;
  padding: 0 16px;
  border-radius: 8px;
  font-family: inherit;
  font-size: 13px;
  font-weight: 600;
  border: 1px solid transparent;
  cursor: pointer;
  text-decoration: none;
  transition: all 0.18s ease;
  white-space: nowrap;
}

.btn-prisma-primary {
  background: var(--prisma-gold);
  color: var(--prisma-text);
  border-color: var(--prisma-gold);
}

.btn-prisma-primary:hover {
  background: var(--prisma-gold-hover);
  border-color: var(--prisma-gold-hover);
  box-shadow: 0 4px 12px rgba(212, 169, 79, 0.25);
}

.btn-prisma-primary:disabled {
  opacity: 0.6;
  cursor: wait;
  box-shadow: none;
}

.btn-prisma-ghost {
  background: transparent;
  color: var(--prisma-text-200);
  border-color: rgba(255, 255, 255, 0.18);
}

.btn-prisma-ghost:hover {
  background: rgba(255, 255, 255, 0.08);
  color: var(--prisma-text-100);
}

/* SweetAlert2 no padrão azul dos popups de alunos (fundo esbranquiçado translúcido) */
.swal2-container.swal-senha-container {
  background: var(--prisma-backdrop-light) !important;
  backdrop-filter: blur(4px);
  -webkit-backdrop-filter: blur(4px);
}

@keyframes swalSenhaEntrada {
  from { opacity: 0; transform: translateY(-20px) scale(0.95); }
  to   { opacity: 1; transform: translateY(0) scale(1); }
}

.swal-senha-entrada {
  animation: swalSenhaEntrada 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;
}

.swal-senha-popup {
  background: var(--bg-700, var(--prisma-dialog-bg)) !important;
  color: var(--prisma-text-100) !important;
  border-radius: 12px !important;
  padding: 22px 24px !important;
  max-width: 480px !important;
  font-family: inherit !important;
  border: 0.5px solid var(--line-strong, var(--prisma-line-strong)) !important;
  box-shadow: 0 30px 70px rgba(15, 23, 42, 0.35), 0 0 0 6px rgba(255, 255, 255, 0.6) !important;
}

.swal-senha-titulo {
  font-size: 17px !important;
  font-weight: 600 !important;
  color: var(--prisma-text-100) !important;
  margin-bottom: 6px !important;
}

.swal-senha-html {
  font-size: 13.5px !important;
  color: var(--prisma-text-200) !important;
  margin: 8px 0 0 !important;
}

.swal-senha-intro {
  margin: 0 0 10px;
  line-height: 1.45;
  color: var(--prisma-text-200);
}

.swal-senha-acoes {
  gap: 8px !important;
  margin-top: 16px !important;
}

.swal-senha-btn {
  height: 36px;
  padding: 0 16px;
  border-radius: 8px;
  font-size: 13px;
  font-weight: 600;
  border: 1px solid var(--prisma-gold);
  background: var(--prisma-gold);
  color: var(--prisma-text);
  cursor: pointer;
  transition: background 0.15s ease, border-color 0.15s ease;
}

.swal-senha-btn:hover {
  background: var(--prisma-gold-hover);
  border-color: var(--prisma-gold-hover);
}

.swal2-cancel.swal-senha-btn {
  background: transparent;
  color: var(--prisma-text-200);
  border-color: rgba(255, 255, 255, 0.18);
}

.swal2-cancel.swal-senha-btn:hover {
  background: rgba(255, 255, 255, 0.08);
  color: var(--prisma-text-100);
}

/* Responsivo: em telas estreitas os campos empilham e os botões ocupam a largura */
@media (max-width: 700px) {
  .senha-campos {
    grid-template-columns: 1fr;
  }

  .senha-card-body {
    padding: 18px;
  }

  .senha-card-header,
  .senha-card-footer {
    padding-left: 18px;
    padding-right: 18px;
  }

  .senha-card-footer .btn-prisma {
    flex: 1 1 140px;
  }
}
</style>

<!-- Cabeçalho da Página (padrão PRISMA) -->
<section class="greeting senha-greeting">
  <div>
    <h2>Alterar Senha</h2>
    <p>Atualize sua senha de acesso e a dica de recuperação da sua conta.</p>
  </div>
  <nav class="senha-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Minha Conta</span>
    <span>/</span>
    <strong>Alterar Senha</strong>
  </nav>
</section>

<!-- Cartão Principal do Formulário (largura total, com 30px de respiro no topo) -->
<section class="senha-wrapper">
  <div class="senha-card">
    <div class="senha-card-header">
      <div class="senha-card-header-info">
        <span class="senha-card-icon"><i class="fa fa-lock"></i></span>
        <div>
          <h3>Segurança da Conta</h3>
          <p>A alteração será aplicada exclusivamente ao seu usuário</p>
        </div>
      </div>

      <span class="senha-usuario-badge" title="Usuário autenticado na sessão">
        <i class="fa fa-user-circle"></i>
        <?= e($nome_exibicao) ?><?= $dados_usuario['codigo'] !== '' ? ' (' . e($dados_usuario['codigo']) . ')' : '' ?>
      </span>
    </div>

    <form method="POST" action="blank.php?pagina=<?= e($pagina_atual) ?>" id="formTrocarSenha" autocomplete="off">
      <input type="hidden" name="acao" value="trocar_senha">

      <div class="senha-card-body">
        <?php if ($erro_sessao !== ''): ?>
          <div class="senha-alerta-erro" role="alert">
            <i class="fa fa-exclamation-triangle"></i>
            <span><?= e($erro_sessao) ?></span>
          </div>
        <?php endif; ?>

        <div class="senha-campos">
          <div class="senha-form-group">
            <label for="nova_senha">
              <span>Nova Senha</span>
              <span class="label-hint">Mínimo de 6 caracteres</span>
            </label>
            <div class="senha-input-icon">
              <i class="fa fa-key icone-esquerda"></i>
              <input type="password"
                     id="nova_senha"
                     name="nova_senha"
                     minlength="6"
                     maxlength="100"
                     required
                     autocomplete="new-password"
                     placeholder="Digite a nova senha"
                     <?= $erro_sessao !== '' ? 'disabled' : '' ?>>
              <button type="button" class="btn-toggle-senha" onclick="alternarVisibilidadeSenha('nova_senha', this)" title="Mostrar/Ocultar senha" aria-label="Mostrar ou ocultar nova senha">
                <i class="fa fa-eye"></i>
              </button>
            </div>
          </div>

          <div class="senha-form-group">
            <label for="confirmar_senha">
              <span>Confirmar Nova Senha</span>
            </label>
            <div class="senha-input-icon">
              <i class="fa fa-check-circle icone-esquerda"></i>
              <input type="password"
                     id="confirmar_senha"
                     name="confirmar_senha"
                     minlength="6"
                     maxlength="100"
                     required
                     autocomplete="new-password"
                     placeholder="Repita a nova senha"
                     <?= $erro_sessao !== '' ? 'disabled' : '' ?>>
              <button type="button" class="btn-toggle-senha" onclick="alternarVisibilidadeSenha('confirmar_senha', this)" title="Mostrar/Ocultar confirmação" aria-label="Mostrar ou ocultar confirmação da senha">
                <i class="fa fa-eye"></i>
              </button>
            </div>
          </div>

          <div class="senha-form-group senha-form-group-largo">
            <label for="dica_senha">
              <span>Dica de Senha</span>
              <span class="label-hint">Opcional (exibe a dica atual cadastrada)</span>
            </label>
            <div class="senha-input-icon">
              <i class="fa fa-lightbulb-o icone-esquerda"></i>
              <input type="text"
                     id="dica_senha"
                     name="dica_senha"
                     maxlength="255"
                     value="<?= e($dados_usuario['dica_senha']) ?>"
                     placeholder="Informe uma dica para lembrar sua senha"
                     <?= $erro_sessao !== '' ? 'disabled' : '' ?>>
            </div>
            <div class="senha-help-text">
              <i class="fa fa-info-circle"></i>
              <span>Evite colocar a própria senha na dica.</span>
            </div>
          </div>
        </div>
      </div>

      <div class="senha-card-footer">
        <button type="button" class="btn-prisma btn-prisma-ghost" onclick="cancelarOperacaoSenha()">
          <i class="fa fa-times"></i> Cancelar
        </button>

        <button type="submit" class="btn-prisma btn-prisma-primary" id="btnGravarSenha" <?= $erro_sessao !== '' ? 'disabled' : '' ?>>
          <i class="fa fa-save"></i> Gravar
        </button>
      </div>
    </form>
  </div>
</section>

<!-- Garante SweetAlert2 caso o template ainda não o tenha carregado -->
<script>
if (typeof window.Swal === 'undefined') {
    document.write('<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"><\/script>');
}
</script>

<!-- Scripts JavaScript embutidos no padrão PRISMA (SweetAlert2 azul + AJAX) -->
<script>
const FUNDO_ESBRANQUICADO_SENHA = 'rgba(241, 245, 249, 0.72)';

const CORES_ICONE_SENHA = {
    success: '#D4A94F',
    warning: '#D4A94F',
    error: '#f87171',
    info: '#5B8BC4',
    question: '#5B8BC4'
};

function escaparHtmlSenha(texto) {
    const div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
}

const ALERTA_SENHA_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_ESBRANQUICADO_SENHA,
    showClass: { popup: 'swal-senha-entrada' },
    customClass: {
        container: 'swal-senha-container',
        popup: 'swal-senha-popup',
        title: 'swal-senha-titulo',
        htmlContainer: 'swal-senha-html',
        actions: 'swal-senha-acoes',
        confirmButton: 'swal-senha-btn',
        cancelButton: 'swal-senha-btn'
    }
};

function alertaSenha(opcoes) {
    const config = Object.assign({}, ALERTA_SENHA_BASE, opcoes);
    if (config.mensagem !== undefined) {
        config.html = '<p class="swal-senha-intro">' + escaparHtmlSenha(String(config.mensagem)) + '</p>';
        delete config.mensagem;
    }
    if (config.icon && !config.iconColor) {
        config.iconColor = CORES_ICONE_SENHA[config.icon] || '#D4A94F';
    }
    return Swal.fire(config);
}

function interpretarRespostaJsonSenha(texto) {
    try {
        return JSON.parse(texto);
    } catch (e) {}

    const inicio = texto.lastIndexOf('{"sucesso"');
    if (inicio !== -1) {
        const fim = texto.lastIndexOf('}');
        if (fim > inicio) {
            try {
                return JSON.parse(texto.substring(inicio, fim + 1));
            } catch (e) {}
        }
    }
    return null;
}

function alternarVisibilidadeSenha(idCampo, botao) {
    const campo = document.getElementById(idCampo);
    if (!campo) return;

    const icone = botao.querySelector('i');
    if (campo.type === 'password') {
        campo.type = 'text';
        if (icone) icone.className = 'fa fa-eye-slash';
    } else {
        campo.type = 'password';
        if (icone) icone.className = 'fa fa-eye';
    }
}

function cancelarOperacaoSenha() {
    window.location.href = 'blank.php?pagina=dashboard';
}

document.addEventListener("DOMContentLoaded", function () {
    const formSenha = document.getElementById("formTrocarSenha");
    if (!formSenha) return;

    formSenha.onsubmit = function (e) {
        e.preventDefault();

        const novaSenha      = document.getElementById('nova_senha').value;
        const confirmarSenha = document.getElementById('confirmar_senha').value;

        if (novaSenha === '') {
            alertaSenha({
                icon: 'warning',
                title: 'Atenção',
                mensagem: 'Informe a nova senha.'
            });
            return false;
        }

        if (novaSenha.length < 6) {
            alertaSenha({
                icon: 'warning',
                title: 'Atenção',
                mensagem: 'A nova senha deve conter no mínimo 6 caracteres.'
            });
            return false;
        }

        if (novaSenha !== confirmarSenha) {
            alertaSenha({
                icon: 'warning',
                title: 'Senhas divergentes',
                mensagem: 'A nova senha e a confirmação não conferem.'
            });
            return false;
        }

        const formData = new FormData(formSenha);
        const btnSubmit = document.getElementById('btnGravarSenha');
        const textoOriginal = '<i class="fa fa-save"></i> Gravar';

        if (btnSubmit) {
            btnSubmit.disabled = true;
            btnSubmit.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Gravando...';
        }

        fetch(formSenha.action, {
            method: 'POST',
            body: formData
        })
        .then(response => response.text().then(texto => {
            const j = interpretarRespostaJsonSenha(texto);
            if (!j) {
                throw new Error(texto);
            }
            return j;
        }))
        .then(data => {
            if (data.sucesso) {
                document.getElementById('nova_senha').value = '';
                document.getElementById('confirmar_senha').value = '';

                alertaSenha({
                    icon: 'success',
                    title: 'Alteração salva',
                    mensagem: data.mensagem || 'Senha atualizada com sucesso!'
                }).then(() => {
                    window.location.href = 'blank.php?pagina=dashboard';
                });
            } else {
                alertaSenha({
                    icon: 'error',
                    title: 'Atenção',
                    mensagem: data.mensagem
                });
                if (btnSubmit) {
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = textoOriginal;
                }
            }
        })
        .catch(() => {
            alertaSenha({
                icon: 'error',
                title: 'Erro Crítico',
                mensagem: 'Ocorreu um erro ao comunicar com o servidor.'
            });
            if (btnSubmit) {
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = textoOriginal;
            }
        });

        return false;
    };
});
</script>