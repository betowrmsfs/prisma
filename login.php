<?php
/**
 * PRISMA - Tela de login
 * Local: /prisma/login.php
 * Conexão: /prisma/includes/conexao.php (deve disponibilizar a variável $pdo, instância PDO)
 * Estilos: /prisma/estilos/tokens.css, shell.css, ui.css, login.css
 * Scripts: /prisma/scripts/login.js
 * Imagem: /prisma/img/imagem.jpg
 */

session_start();

$urlDestino  = '/prisma/dash.php';
$maxVisiveis = 9; // máximo de botões de função visíveis ao mesmo tempo
$colunas     = 3; // botões por linha

// Já autenticado: segue direto para o destino
if (isset($_SESSION['usuario_id'])) {
    header('Location: ' . $urlDestino);
    exit();
}

require_once __DIR__ . '/includes/conexao.php';

/* ---------------------------------------------------------------
 * Utilitários
 * ------------------------------------------------------------- */

function normalizarTexto(string $texto): string
{
    $texto = mb_strtolower(trim($texto), 'UTF-8');
    return strtr($texto, [
        'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
        'é' => 'e', 'ê' => 'e', 'í' => 'i',
        'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ç' => 'c',
    ]);
}

function ehOutro(string $cargo): bool
{
    return normalizarTexto($cargo) === 'outro';
}

function iconeFuncao(string $cargo, int $indice = 0): string
{
    $chave = normalizarTexto($cargo);

    $mapa = [
        'professor'    => 'ti-school',
        'professora'   => 'ti-school',
        'coordenador'  => 'ti-clipboard-check',
        'coordenadora' => 'ti-clipboard-check',
        'diretor'      => 'ti-briefcase',
        'diretora'     => 'ti-briefcase',
        'ti'           => 'ti-device-desktop-cog',
        'tecnologia'   => 'ti-device-desktop-cog',
        'secretaria'   => 'ti-id-badge-2',
        'secretario'   => 'ti-id-badge-2',
        'financeiro'   => 'ti-coin',
        'orientacao'   => 'ti-heart-handshake',
        'orientador'   => 'ti-heart-handshake',
        'orientadora'  => 'ti-heart-handshake',
        'advogado'     => 'ti-scale',
        'advogada'     => 'ti-scale',
        'supervisor'   => 'ti-user-cog',
        'supervisora'  => 'ti-user-cog',
        'outro'        => 'ti-dots',
        'outros'       => 'ti-dots',
    ];

    if (isset($mapa[$chave])) {
        return $mapa[$chave];
    }

    $pool = ['ti-user', 'ti-user-star', 'ti-user-check', 'ti-user-shield',
             'ti-user-heart', 'ti-user-edit', 'ti-user-circle', 'ti-users'];

    return $pool[$indice % count($pool)];
}

function responderJson(array $dados): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit();
}

/* ---------------------------------------------------------------
 * POST: dica de senha e autenticação (respostas em JSON via fetch)
 * ------------------------------------------------------------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $acao = trim($_POST['acao'] ?? 'login');

    /* ----- Dica de senha ----- */
    if ($acao === 'dica') {
        $email = trim($_POST['email'] ?? '');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            responderJson(['status' => 'error', 'message' => 'Informe um e-mail válido para ver a dica.']);
        }

        try {
            $stmtDica = $pdo->prepare(
                "SELECT dica FROM usuarios
                  WHERE email = :email AND ativo = 'ATIVO'
                  LIMIT 1"
            );
            $stmtDica->execute(['email' => $email]);
            $dica = $stmtDica->fetchColumn();

            // Mensagem genérica quando não há usuário ou dica (não revela existência do e-mail)
            if ($dica === false || trim((string) $dica) === '') {
                responderJson(['status' => 'success', 'dica' => 'Nenhuma dica de senha disponível para este e-mail.']);
            }

            responderJson(['status' => 'success', 'dica' => (string) $dica]);

        } catch (PDOException $e) {
            responderJson(['status' => 'error', 'message' => 'Não foi possível carregar a dica no momento.']);
        }
    }

    /* ----- Autenticação ----- */
    $email   = trim($_POST['email'] ?? '');
    $senha   = trim($_POST['senha'] ?? '');
    $cargoId = trim($_POST['cargo_id'] ?? '');

    if ($email === '' || $senha === '' || $cargoId === '') {
        responderJson(['status' => 'error', 'message' => 'Preencha todos os campos e selecione uma função.']);
    }

    if (!ctype_digit($cargoId)) {
        responderJson(['status' => 'error', 'message' => 'Função inválida.']);
    }

    try {
        $sql = "SELECT u.id, u.nome, u.email, u.senha, u.foto, u.cargo,
                       f.cargo AS nome_cargo
                  FROM usuarios u
                 INNER JOIN funcoes f ON f.id = u.cargo
                 WHERE u.email = :email
                   AND u.cargo = :cargo_id
                   AND u.ativo = 'ATIVO'
                 LIMIT 1";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'email'    => $email,
            'cargo_id' => (int) $cargoId,
        ]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$usuario) {
            responderJson(['status' => 'error', 'message' => 'E-mail, senha ou função não conferem ou a conta está inativa.']);
        }

        $senhaBanco  = (string) ($usuario['senha'] ?? '');
        $senhaValida = false;

        if ($senhaBanco !== '') {
            $info = password_get_info($senhaBanco);
            if (!empty($info['algo'])) {
                $senhaValida = password_verify($senha, $senhaBanco);
            } else {
                // Compatibilidade com senhas antigas em texto puro ou MD5
                $senhaValida = hash_equals($senhaBanco, $senha)
                            || hash_equals($senhaBanco, md5($senha));
            }
        }

        if (!$senhaValida) {
            responderJson(['status' => 'error', 'message' => 'E-mail ou senha incorretos.']);
        }

        // Grava o acesso bem-sucedido na tabela acessos
        $stmtAcesso = $pdo->prepare(
            "INSERT INTO acessos (usuarioId, data_acesso) 
             VALUES (:usuarioId, NOW())"
        );
        $stmtAcesso->execute([
            'usuarioId' => $usuario['id']
        ]);

        session_regenerate_id(true);

        $_SESSION['usuario_id']       = $usuario['id'];
        $_SESSION['usuario_nome']     = $usuario['nome'];
        $_SESSION['usuario_email']    = $usuario['email'];
        $_SESSION['usuario_foto']     = !empty($usuario['foto']) ? $usuario['foto'] : 'dist/img/user2-160x160.jpg';
        $_SESSION['usuario_cargo_id'] = $usuario['cargo'];
        $_SESSION['usuario_cargo']    = $usuario['nome_cargo'] ?? 'Usuário';

        responderJson(['status' => 'success', 'message' => 'Autenticado com sucesso!', 'redirect' => $urlDestino]);

    } catch (PDOException $e) {
        responderJson(['status' => 'error', 'message' => 'Erro ao processar o login. Tente novamente.']);
    }
}

/* ---------------------------------------------------------------
 * GET: funções para os botões (alfabética, "Outro" sempre por último)
 * ------------------------------------------------------------- */

$listaFuncoes     = [];
$erroCarregamento = '';

try {
    $stmtFuncoes = $pdo->query(
        "SELECT id, cargo
           FROM funcoes
          ORDER BY CASE WHEN LOWER(TRIM(cargo)) = 'outro' THEN 1 ELSE 0 END ASC,
                   cargo ASC"
    );
    $listaFuncoes = $stmtFuncoes->fetchAll(PDO::FETCH_ASSOC);

    // Garante "Outro" no fim independentemente da collation do banco
    usort($listaFuncoes, function ($a, $b) {
        $oa = ehOutro($a['cargo']) ? 1 : 0;
        $ob = ehOutro($b['cargo']) ? 1 : 0;
        if ($oa !== $ob) {
            return $oa <=> $ob;
        }
        return strcasecmp(normalizarTexto($a['cargo']), normalizarTexto($b['cargo']));
    });
} catch (Exception $e) {
    $erroCarregamento = 'Não foi possível carregar as funções.';
}

/* ---------------------------------------------------------------
 * Indicadores da coluna direita
 * ------------------------------------------------------------- */

// Total de usuários (contagem real de usuarios.id)
$totalUsuarios = 0;
try {
    $totalUsuarios = (int) $pdo->query("SELECT COUNT(id) FROM usuarios")->fetchColumn();
} catch (Exception $e) {
    $totalUsuarios = 0;
}

// ALUNOS: valor atual fixo (86). Quando a tabela alunos existir, descomente o bloco abaixo.
$totalAlunos = 86;
/*
try {
    $totalAlunos = number_format((int) $pdo->query("SELECT COUNT(id) FROM alunos")->fetchColumn(), 0, ',', '.');
} catch (Exception $e) {
    $totalAlunos = '0';
}
*/

// SALAS: valor atual fixo (99,9%). Quando a tabela salas existir, descomente o bloco abaixo.
$totalSalas = '99,9%';
/*
try {
    $totalSalas = number_format((int) $pdo->query("SELECT COUNT(id) FROM salas")->fetchColumn(), 0, ',', '.');
} catch (Exception $e) {
    $totalSalas = '0';
}
*/

$emailPreenchido = htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-BR" data-theme="dark">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Entrar · PRISMA</title>

<link rel="preconnect" href="https://fonts.googleapis.com" />
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
<link href="https://fonts.googleapis.com/css2?family=Host+Grotesk:wght@500;600;700;800&family=Schibsted+Grotesk:wght@400;500;600;700&family=Azeret+Mono:wght@400;500;600&display=swap" rel="stylesheet" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.19.0/dist/tabler-icons.min.css" />

<link rel="stylesheet" href="estilos/tokens.css" />
<link rel="stylesheet" href="estilos/shell.css" />
<link rel="stylesheet" href="estilos/ui.css" />
<link rel="stylesheet" href="estilos/login.css" />

<script src="scripts/login.js" defer></script>
</head>
<body>

<main class="auth">

  <section class="auth__form">
    <a class="brand" href="#" aria-label="PRISMA">
      <span class="brand__mark" aria-hidden="true"><i></i><i></i><i></i></span>
      <span class="brand__word">PRISMA</span>
    </a>

    <div>
      <h1 class="auth-title">Entrar na sua conta</h1>
      <p class="soft" style="font-size:var(--text-sm)">Selecione sua função e informe suas credenciais.</p>
    </div>

    <form id="loginForm" class="grid" style="gap:var(--s-3)" novalidate>

      <input type="hidden" name="cargo_id" id="cargo_id" value="">

      <div>
        <span class="profiles-label" id="profilesLabel">Função de acesso</span>

        <div class="profiles-wrap">
          <div class="profiles" role="radiogroup" aria-labelledby="profilesLabel" id="profiles">
            <?php if ($erroCarregamento !== ''): ?>
              <div class="profiles-empty"><?= htmlspecialchars($erroCarregamento, ENT_QUOTES, 'UTF-8') ?></div>
            <?php elseif (empty($listaFuncoes)): ?>
              <div class="profiles-empty">Nenhuma função cadastrada.</div>
            <?php else: ?>
              <?php foreach ($listaFuncoes as $indice => $funcao): ?>
                <?php
                  $idFuncao   = (string) $funcao['id'];
                  $nomeFuncao = (string) $funcao['cargo'];
                  $icone      = iconeFuncao($nomeFuncao, $indice);
                ?>
                <button type="button"
                        class="profile-btn"
                        role="radio"
                        aria-checked="false"
                        data-id="<?= htmlspecialchars($idFuncao, ENT_QUOTES, 'UTF-8') ?>">
                  <i class="ti <?= $icone ?>" aria-hidden="true"></i>
                  <span><?= htmlspecialchars($nomeFuncao, ENT_QUOTES, 'UTF-8') ?></span>
                </button>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <div class="profiles-nav" id="profilesNav" hidden>
          <button type="button" id="navUp" aria-label="Ver funções anteriores"><i class="ti ti-chevron-up" aria-hidden="true"></i></button>
          <button type="button" id="navDown" aria-label="Ver mais funções"><i class="ti ti-chevron-down" aria-hidden="true"></i></button>
        </div>

        <div class="form-error" id="profileError"></div>
      </div>

      <div>
        <label class="field-label" for="email">E-mail</label>
        <div class="field-light">
          <i class="ti ti-mail" aria-hidden="true"></i>
          <input type="email" id="email" name="email" placeholder="nome@empresa.com"
                 autocomplete="username" value="<?= $emailPreenchido ?>" />
        </div>
        <div class="form-error" id="emailError"></div>
      </div>

      <div>
        <label class="field-label" for="senha">Senha</label>
        <div class="field-light">
          <i class="ti ti-lock" aria-hidden="true"></i>
          <input type="password" id="senha" name="senha" placeholder="••••••••" autocomplete="current-password" />
          <button type="button" class="eye" id="togglePass" aria-label="Mostrar ou ocultar senha">
            <i class="ti ti-eye" aria-hidden="true"></i>
          </button>
        </div>
        <div class="form-error" id="senhaError"></div>
      </div>

      <button class="btn btn--primary btn-block" type="submit" id="submitBtn">Entrar</button>
    </form>

    <div style="display:grid;gap:var(--s-3);justify-items:center">
      <button type="button" class="btn btn--quiet btn--sm" id="passwordHintBtn" aria-expanded="false">Dica de senha</button>
      <div class="pwd-hint-box" id="passwordHint" hidden>
        <span id="passwordHintText"></span>
      </div>
    </div>

    <div class="status" id="status" aria-live="polite" style="font-size:var(--text-sm);color:var(--fg-soft);min-height:18px"></div>

    <p class="muted" style="font-size:var(--text-xs)">
      Acesso restrito a colaboradores autorizados. Ao continuar, você concorda com os
      <a href="#" style="color:var(--fg-soft)">termos</a> e a <a href="#" style="color:var(--fg-soft)">política de privacidade</a>.
    </p>
  </section>

  <aside class="auth__aside">
    <img class="auth__bg" src="img/imagem.jpg" alt="" width="1400" height="933" fetchpriority="high" />

    <blockquote class="auth__quote">
      Múltiplas perspectivas em uma visão de aprendizagem individualizada.
    </blockquote>

    <div class="auth__proof">
      <div>
        <p class="num"><?= number_format($totalUsuarios, 0, ',', '.') ?></p>
        <p class="label">Usuários</p>
      </div>
      <div>
        <p class="num"><?= htmlspecialchars((string) $totalAlunos, ENT_QUOTES, 'UTF-8') ?></p>
        <p class="label">ALUNOS</p>
      </div>
      <div>
        <p class="num"><?= htmlspecialchars((string) $totalSalas, ENT_QUOTES, 'UTF-8') ?></p>
        <p class="label">SALAS</p>
      </div>
    </div>
  </aside>

</main>

<div class="toasts" aria-live="polite"></div>

</body>
</html>