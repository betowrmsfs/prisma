<?php
/**
 * PRISMA - Avisos (cards, busca, paginação de 8 por página, criação, edição, exclusão e visualizações)
 * Caminho: /prisma/paginas/administracao/avisos.php  (blank.php?pagina=administracao/avisos)
 * Tabelas: avisos (id, titulo, mensagem, data_criacao, usuario_id),
 *          avisos_leitura (aviso_id, usuario_id, lido, data_leitura),
 *          usuarios (id, nome, foto)
 * Incluído pelo template.php: $pdo, e() e asset() já estão disponíveis.
 */

// Conexão: o template fornece $pdo; se não fornecer, usa o mesmo arquivo de salvar_alunos.php
if (!isset($pdo) && file_exists(__DIR__ . '/../../includes/conexao.php')) {
    require_once __DIR__ . '/../../includes/conexao.php';
}

if (!isset($pdo)) {
    echo '<div class="card"><p class="muted">Não foi possível conectar ao banco de dados.</p></div>';
    return;
}

$usuarioLogadoId = (int) ($_SESSION['usuario_id'] ?? 0);

/** Mostra um alerta SweetAlert e volta para a listagem (o template já iniciou a saída) */
if (!function_exists('avisoAlertaERedirecionar')) {
    function avisoAlertaERedirecionar(string $icone, string $titulo, string $texto): void
    {
        $iconeJs  = json_encode($icone, JSON_HEX_TAG | JSON_HEX_AMP);
        $tituloJs = json_encode($titulo, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        $textoJs  = json_encode($texto, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        echo "<script>
            if (typeof Swal !== 'undefined') {
                Swal.fire({ icon: {$iconeJs}, title: {$tituloJs}, text: {$textoJs},
                    timer: 1500, showConfirmButton: false
                }).then(() => { window.location.href = 'blank.php?pagina=administracao/avisos'; });
            } else {
                window.location.href = 'blank.php?pagina=administracao/avisos';
            }
        </script>";
        exit();
    }
}

// ---------- Inserir / alterar (POST do formulário dos modais) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao'])) {
    $acao     = (string) $_POST['acao'];
    $titulo   = trim((string) ($_POST['titulo'] ?? ''));
    $mensagem = trim((string) ($_POST['mensagem'] ?? ''));

    if ($acao === 'inserir' && $usuarioLogadoId > 0) {
        if ($titulo === '' || $mensagem === '') {
            avisoAlertaERedirecionar('warning', 'Atenção', 'Preencha o título e a mensagem.');
        }
        $stmt = $pdo->prepare(
            "INSERT INTO avisos (titulo, mensagem, data_criacao, usuario_id)
             VALUES (:titulo, :mensagem, NOW(), :usuario_id)"
        );
        $stmt->execute([
            ':titulo'     => $titulo,
            ':mensagem'   => $mensagem,
            ':usuario_id' => $usuarioLogadoId,
        ]);
        avisoAlertaERedirecionar('success', 'Cadastrado!', 'Novo aviso criado com sucesso!');
    }

    if ($acao === 'editar') {
        $idEditar = (int) ($_POST['id'] ?? 0);
        if ($idEditar > 0 && $titulo !== '' && $mensagem !== '') {
            $stmt = $pdo->prepare("SELECT usuario_id FROM avisos WHERE id = :id");
            $stmt->execute([':id' => $idEditar]);
            $aviso = $stmt->fetch(PDO::FETCH_ASSOC);

            // Somente o autor altera o aviso
            if ($aviso && (int) $aviso['usuario_id'] === $usuarioLogadoId) {
                $stmt = $pdo->prepare("UPDATE avisos SET titulo = :titulo, mensagem = :mensagem WHERE id = :id");
                $stmt->execute([
                    ':titulo'   => $titulo,
                    ':mensagem' => $mensagem,
                    ':id'       => $idEditar,
                ]);

                // Alteração do aviso: quem já tinha lido precisa ler de novo, então remove as leituras marcadas
                $stmt = $pdo->prepare("DELETE FROM avisos_leitura WHERE aviso_id = :id AND lido = 1");
                $stmt->execute([':id' => $idEditar]);

                avisoAlertaERedirecionar('success', 'Atualizado!', 'Aviso alterado com sucesso!');
            }
        }
    }
}

// ---------- Excluir (GET, somente o autor) ----------
if (isset($_GET['acao']) && $_GET['acao'] === 'excluir' && isset($_GET['id'])) {
    $idExcluir = (int) $_GET['id'];
    $stmt = $pdo->prepare("SELECT usuario_id FROM avisos WHERE id = :id");
    $stmt->execute([':id' => $idExcluir]);
    $aviso = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($aviso && (int) $aviso['usuario_id'] === $usuarioLogadoId) {
        $stmt = $pdo->prepare("DELETE FROM avisos WHERE id = :id");
        $stmt->execute([':id' => $idExcluir]);
        avisoAlertaERedirecionar('success', 'Sucesso!', 'Aviso excluído com sucesso!');
    }
}

// ---------- Busca e paginação ----------
$por_pagina   = 4;
$pagina_atual = max(1, (int) ($_GET['p'] ?? 1));
$busca        = trim((string) ($_GET['busca'] ?? ''));

$where  = '';
$params = [];
if ($busca !== '') {
    $termo  = '%' . addcslashes($busca, '%_\\') . '%';
    $where  = " WHERE a.titulo LIKE :busca_titulo OR a.mensagem LIKE :busca_mensagem OR u.nome LIKE :busca_autor";
    $params = [
        ':busca_titulo'   => $termo,
        ':busca_mensagem' => $termo,
        ':busca_autor'    => $termo,
    ];
}

$stmtTotal = $pdo->prepare(
    "SELECT COUNT(*)
       FROM avisos a
       LEFT JOIN usuarios u ON u.id = a.usuario_id" . $where
);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtAvisos = $pdo->prepare(
    "SELECT a.id, a.titulo, a.mensagem, a.data_criacao, a.usuario_id, u.nome AS autor_nome
       FROM avisos a
       LEFT JOIN usuarios u ON u.id = a.usuario_id" . $where . "
      ORDER BY a.data_criacao DESC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    $stmtAvisos->bindValue($chave, $valor);
}
$stmtAvisos->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtAvisos->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtAvisos->execute();
$listaAvisos = $stmtAvisos->fetchAll(PDO::FETCH_ASSOC);

// Leituras somente dos avisos desta página, em uma consulta
$leiturasPorAviso = [];
if (!empty($listaAvisos)) {
    $ids          = array_map(fn($a) => (int) $a['id'], $listaAvisos);
    $marcadores   = implode(',', array_fill(0, count($ids), '?'));
    $stmtLeitura  = $pdo->prepare(
        "SELECT al.aviso_id, u.nome, u.foto, al.data_leitura
           FROM avisos_leitura al
           INNER JOIN usuarios u ON u.id = al.usuario_id
          WHERE al.lido = 1 AND al.aviso_id IN ($marcadores)
          ORDER BY al.data_leitura DESC"
    );
    $stmtLeitura->execute($ids);
    foreach ($stmtLeitura->fetchAll(PDO::FETCH_ASSOC) as $leitura) {
        $leiturasPorAviso[(int) $leitura['aviso_id']][] = [
            'nome' => (string) $leitura['nome'],
            'foto' => (string) ($leitura['foto'] ?? ''),
            'data' => !empty($leitura['data_leitura']) ? date('d/m/Y H:i:s', strtotime($leitura['data_leitura'])) : '-',
        ];
    }
}

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);
$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/** Endereço da listagem para uma página, mantendo a busca ativa */
$linkPagina = function (int $p) use ($busca): string {
    $query = ['pagina' => 'administracao/avisos', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    return 'blank.php?' . http_build_query($query);
};
?>

<style>
  .avi-card .card-head { flex-wrap: wrap; gap: 12px; }

  /* ---------- Botões padronizados em dourado (Novo aviso, Pesquisar, Gravar) ---------- */
  .avi-card #btnNovoAviso,
  .avi-card .avi-busca .btn-primary,
  .avi-foot .btn-primary,
  .avi-card .avi-busca .avi-limpar,
  .avi-foot .btn-ghost {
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
    font-weight: 600;
    line-height: 1;
    border-radius: 8px;
    cursor: pointer;
    text-decoration: none;
    white-space: nowrap;
    transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
  }

  .avi-card #btnNovoAviso,
  .avi-card .avi-busca .btn-primary,
  .avi-foot .btn-primary {
    background: #D4A94F;
    color: #1e293b;
    border: 1px solid #D4A94F;
  }
  .avi-card #btnNovoAviso:hover,
  .avi-card .avi-busca .btn-primary:hover,
  .avi-foot .btn-primary:hover {
    background: #c4973f;
    border-color: #c4973f;
    color: #1e293b;
  }
  .avi-foot .btn-primary:disabled { opacity: 0.6; cursor: wait; }

  .avi-card .avi-busca .avi-limpar,
  .avi-foot .btn-ghost {
    background: transparent;
    color: var(--text-200, #e2e8f0);
    border: 1px solid rgba(255, 255, 255, 0.18);
  }
  .avi-card .avi-busca .avi-limpar:hover,
  .avi-foot .btn-ghost:hover {
    background: rgba(255, 255, 255, 0.08);
    color: var(--text-100, #f1f5f9);
  }

  /* ---------- Busca ---------- */
  .avi-busca {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 18px;
  }
  .avi-busca-campo {
    flex: 1;
    min-width: 220px;
    height: 36px;
    box-sizing: border-box;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 0 12px;
    border-radius: 8px;
    border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14));
    background: var(--bg-800, #0f2340);
    color: var(--text-500, #94a3b8);
  }
  .avi-busca-campo:focus-within {
    border-color: var(--gold, #D4A94F);
    box-shadow: 0 0 0 3px rgba(212, 169, 79, 0.18);
  }
  .avi-busca-campo input {
    flex: 1;
    min-width: 0;
    height: 100%;
    border: none;
    background: transparent;
    color: var(--text-100, #f1f5f9);
    font-family: inherit;
    font-size: 13px;
    outline: none;
  }
  .avi-busca-campo input::placeholder { color: var(--text-600, #64748b); }

  /* ---------- Grade de cards (azul escuro do tema, como a listagem de tipos) ---------- */
  .avi-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
  }

  .avi-item {
    display: flex;
    flex-direction: column;
    min-width: 0;
    background: var(--bg-800, #0f2340);
    border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14));
    border-radius: 10px;
    overflow: hidden;
    transition: transform 0.15s ease, box-shadow 0.15s ease;
  }
  .avi-item:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 22px rgba(0, 0, 0, 0.35);
  }

  .avi-item .avi-topo {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 10px 14px;
    background: var(--bg-600, #1a3a63) !important;
    color: var(--text-100, #f1f5f9) !important;
    border-bottom: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14));
  }
  .avi-titulo {
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--text-100, #f1f5f9) !important;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .avi-titulo i { color: var(--gold, #D4A94F); font-size: 16px; flex-shrink: 0; }

  .avi-id {
    flex-shrink: 0;
    padding: 2px 9px;
    border-radius: 999px;
    border: 0.5px solid rgba(212, 169, 79, 0.5);
    background: rgba(212, 169, 79, 0.12);
    color: var(--gold, #D4A94F);
    font-size: 11px;
    font-weight: 600;
  }

  .avi-texto {
    flex: 1;
    padding: 14px;
    font-size: 13px;
    line-height: 1.55;
    color: var(--text-200, #e2e8f0);
    word-break: break-word;
    display: -webkit-box;
    -webkit-line-clamp: 4;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }

  .avi-rodape {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 10px 14px;
    background: var(--bg-700, #132c4e);
    border-top: 0.5px solid var(--line, rgba(255, 255, 255, 0.1));
  }
  .avi-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 6px 12px;
    font-size: 12px;
    color: var(--text-500, #94a3b8);
  }
  .avi-meta b { color: var(--text-100, #f1f5f9); font-weight: 600; }
  .avi-meta i { color: var(--gold, #D4A94F); }

  .avi-acoes {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    align-items: center;
    gap: 6px;
  }

  /* Botões de ação do card: 30 px, tons de azul com destaques dourados e vermelho para excluir */
  .avi-acao-btn {
    height: 30px;
    min-width: 30px;
    padding: 0 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    border-radius: 8px;
    border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14));
    background: transparent;
    color: var(--text-100, #f1f5f9);
    font-family: inherit;
    font-size: 12px;
    cursor: pointer;
    transition: all 0.15s ease;
  }
  .avi-acao-btn i { font-size: 16px; color: inherit; }
  .avi-acao-btn:hover {
    background: rgba(255, 255, 255, 0.08);
    border-color: rgba(255, 255, 255, 0.3);
  }
  .avi-acao-btn[data-acao="visualizacoes"] { color: var(--text-200, #e2e8f0); }
  .avi-acao-btn[data-acao="editar"] {
    color: var(--gold, #D4A94F);
    border-color: rgba(212, 169, 79, 0.45);
  }
  .avi-acao-btn[data-acao="editar"]:hover {
    background: rgba(212, 169, 79, 0.12);
    border-color: var(--gold, #D4A94F);
  }
  .avi-acao-btn[data-acao="excluir"] {
    color: #f87171;
    border-color: rgba(248, 113, 113, 0.45);
  }
  .avi-acao-btn[data-acao="excluir"]:hover {
    background: rgba(248, 113, 113, 0.12);
    border-color: #f87171;
    color: #fca5a5;
  }
  .avi-acao-btn:focus-visible { outline: 2px solid var(--gold, #D4A94F); outline-offset: 2px; }

  .avi-badge {
    min-width: 18px;
    height: 18px;
    padding: 0 5px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 999px;
    background: var(--bg-600, #1a3a63);
    color: var(--text-100, #f1f5f9);
    font-size: 11px;
    font-weight: 600;
  }

  .avi-vazio {
    padding: 32px 16px;
    text-align: center;
    color: var(--text-500, #94a3b8);
    font-size: 13px;
  }
  .avi-vazio i { display: block; margin-bottom: 8px; font-size: 26px; color: var(--gold, #D4A94F); }

  /* ---------- Paginação (mesmo padrão de tipos.php e alunos.php) ---------- */
  .avi-paginacao {
    margin-top: 20px;
    padding-top: 14px;
    border-top: 1px solid var(--line, rgba(255, 255, 255, 0.1));
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    font-size: 12.5px;
    color: var(--text-500, #94a3b8);
  }
  .avi-paginacao strong { color: var(--text-200, #e2e8f0); font-weight: 600; }
  .avi-paginacao ul {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
  }
  .avi-paginacao a {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 5px 10px;
    border-radius: 6px;
    border: 1px solid #e2e8f0;
    background: #ffffff;
    color: #1e293b;
    font-size: 12.5px;
    font-weight: 500;
    text-decoration: none;
    transition: all 0.15s ease;
  }
  .avi-paginacao a:hover {
    background: #edf0f4;
    border-color: #cbd5e1;
    color: #1e293b;
  }
  .avi-paginacao li.active a {
    background: #33445f;
    border-color: #33445f;
    color: #ffffff;
    font-weight: 600;
  }
  .avi-paginacao li.disabled a { opacity: 0.45; pointer-events: none; }

  /* ---------- Modais (mesmo visual do cadastro de alunos e tipos) ---------- */
  body.avi-modal-aberto { overflow: hidden; }

  .avi-overlay {
    position: fixed;
    inset: 0;
    z-index: 1050;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
    background: rgba(241, 245, 249, 0.72);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
    animation: avi-fundo 0.15s ease-out;
  }
  .avi-overlay[hidden] { display: none; }

  .avi-dialog {
    width: 100%;
    max-width: 560px;
    max-height: calc(100vh - 32px);
    display: flex;
    flex-direction: column;
    background: var(--bg-700, #132c4e);
    border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14));
    border-radius: 12px;
    box-shadow: 0 30px 70px rgba(15, 23, 42, 0.35), 0 0 0 6px rgba(255, 255, 255, 0.6);
    overflow: hidden;
    outline: none;
    animation: avi-entrada 0.18s ease-out;
  }
  .avi-dialog-largo { max-width: 640px; }
  .avi-dialog form { display: flex; flex-direction: column; min-height: 0; }

  @keyframes avi-fundo   { from { opacity: 0; } to { opacity: 1; } }
  @keyframes avi-entrada { from { opacity: 0; transform: translateY(8px) scale(0.98); } to { opacity: 1; transform: none; } }

  .avi-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 16px;
    background: var(--bg-600, #1a3a63);
    border-bottom: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14));
  }
  .avi-head h3 {
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 15px;
    font-weight: 500;
    color: var(--text-100, #f1f5f9);
  }
  .avi-head h3 i { color: var(--gold, #D4A94F); font-size: 18px; }

  .avi-fechar {
    width: 30px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    border: 0.5px solid transparent;
    background: transparent;
    color: var(--text-500, #94a3b8);
    cursor: pointer;
  }
  .avi-fechar:hover { color: var(--text-100, #f1f5f9); border-color: var(--line-strong, rgba(255, 255, 255, 0.14)); }

  .avi-body {
    flex: 1;
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 14px;
    overflow-y: auto;
  }

  .avi-campo { display: flex; flex-direction: column; gap: 6px; }
  .avi-campo label { font-size: 12px; color: var(--text-400, #cbd5e1); }

  .avi-input {
    width: 100%;
    box-sizing: border-box;
    height: 36px;
    padding: 0 10px;
    border-radius: 8px;
    border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14));
    background: var(--bg-800, #0f2340);
    color: var(--text-100, #f1f5f9);
    font-family: inherit;
    font-size: 13px;
  }
  .avi-input::placeholder { color: var(--text-600, #64748b); }
  textarea.avi-input { height: auto; min-height: 120px; padding: 8px 10px; resize: vertical; }
  .avi-input:focus {
    outline: none;
    border-color: var(--gold, #D4A94F);
    box-shadow: 0 0 0 3px rgba(212, 169, 79, 0.18);
  }

  .avi-foot {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    padding: 12px 16px;
    background: var(--bg-800, #0f2340);
    border-top: 0.5px solid var(--line, rgba(255, 255, 255, 0.1));
  }

  /* Tabela de visualizações dentro do modal */
  .avi-tabela { width: 100%; border-collapse: collapse; font-size: 13px; }
  .avi-tabela th {
    text-align: left;
    padding: 8px 6px;
    font-size: 12px;
    font-weight: 500;
    color: var(--text-500, #94a3b8);
    border-bottom: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14));
  }
  .avi-tabela td {
    padding: 8px 6px;
    color: var(--text-100, #f1f5f9);
    border-bottom: 0.5px solid var(--line, rgba(255, 255, 255, 0.1));
    vertical-align: middle;
  }
  .avi-tabela td.avi-data { color: var(--text-400, #cbd5e1); white-space: nowrap; }
  .avi-usuario { display: flex; align-items: center; gap: 8px; min-width: 0; }
  .avi-usuario span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .avi-avatar {
    width: 32px;
    height: 32px;
    flex-shrink: 0;
    border-radius: 50%;
    background: var(--bg-600, #1a3a63);
    color: var(--gold, #D4A94F);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    font-weight: 600;
    object-fit: cover;
  }
  .avi-msg-vazia {
    padding: 24px 12px;
    text-align: center;
    color: var(--text-500, #94a3b8);
    font-size: 13px;
  }
  .avi-msg-vazia i { display: block; margin-bottom: 6px; font-size: 26px; color: var(--gold, #D4A94F); }

  /* ---------- Mensagens SweetAlert2 no padrão azul com botões dourados (mesmo de tipos.php) ---------- */
  .swal2-container {
    background: rgba(241, 245, 249, 0.72) !important;
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
  }
  .swal2-popup {
    background: var(--bg-700, #132c4e) !important;
    color: var(--text-100, #f1f5f9) !important;
    border-radius: 12px !important;
    padding: 22px 24px !important;
    max-width: 480px !important;
    font-family: inherit !important;
    border: 0.5px solid var(--line-strong, rgba(255, 255, 255, 0.14)) !important;
    box-shadow: 0 30px 70px rgba(15, 23, 42, 0.35), 0 0 0 6px rgba(255, 255, 255, 0.6) !important;
  }
  .swal2-title {
    font-size: 17px !important;
    font-weight: 600 !important;
    color: var(--text-100, #f1f5f9) !important;
    margin-bottom: 6px !important;
  }
  .swal2-html-container,
  .swal2-content {
    font-size: 13.5px !important;
    color: var(--text-200, #e2e8f0) !important;
    margin: 8px 0 0 !important;
  }
  .swal2-actions { gap: 8px !important; margin-top: 16px !important; }
  .swal2-styled.swal2-confirm {
    height: 36px;
    padding: 0 16px !important;
    border-radius: 8px !important;
    font-size: 13px !important;
    font-weight: 600 !important;
    background: #D4A94F !important;
    border: 1px solid #D4A94F !important;
    color: #1e293b !important;
    box-shadow: none !important;
  }
  .swal2-styled.swal2-confirm:hover,
  .swal2-styled.swal2-confirm:focus {
    background: #c4973f !important;
    border-color: #c4973f !important;
    color: #1e293b !important;
  }
  .swal2-styled.swal2-cancel {
    height: 36px;
    padding: 0 16px !important;
    border-radius: 8px !important;
    font-size: 13px !important;
    font-weight: 600 !important;
    background: transparent !important;
    border: 1px solid rgba(255, 255, 255, 0.18) !important;
    color: var(--text-200, #e2e8f0) !important;
    box-shadow: none !important;
  }
  .swal2-styled.swal2-cancel:hover {
    background: rgba(255, 255, 255, 0.08) !important;
    color: var(--text-100, #f1f5f9) !important;
  }
  .swal2-icon.swal2-success [class^=swal2-success-line] { background-color: #D4A94F !important; }
  .swal2-icon.swal2-success .swal2-success-ring { border-color: rgba(212, 169, 79, 0.35) !important; }

  /* ---------- Responsivo ---------- */
  @media (max-width: 800px) {
    .avi-grid { gap: 12px; }
  }
  @media (max-width: 560px) {
    .avi-busca-campo { min-width: 100%; }
    .avi-card #btnNovoAviso,
    .avi-card .avi-busca .btn-primary,
    .avi-card .avi-busca .avi-limpar,
    .avi-foot .btn-primary,
    .avi-foot .btn-ghost { min-width: 120px; }
    .avi-grid { grid-template-columns: 1fr; }
  }
  @media (prefers-reduced-motion: reduce) {
    .avi-overlay, .avi-dialog, .avi-item { animation: none; transition: none; }
  }
</style>

<section class="card avi-card">
  <div class="card-head">
    <div>
      <div class="card-title">Avisos</div>
      <div class="card-note">Lista de avisos cadastrados no sistema</div>
    </div>
    <button type="button" class="btn-primary" id="btnNovoAviso">
      <i class="ti ti-plus" aria-hidden="true"></i>Novo aviso
    </button>
  </div>

  <form method="get" action="blank.php" class="avi-busca" role="search">
    <input type="hidden" name="pagina" value="administracao/avisos">
    <label class="avi-busca-campo">
      <i class="ti ti-search" aria-hidden="true"></i>
      <input type="text" name="busca" value="<?= e($busca) ?>"
             placeholder="Buscar por título, mensagem ou autor" aria-label="Buscar aviso">
    </label>
    <button type="submit" class="btn-primary">Pesquisar</button>
    <?php if ($busca !== ''): ?>
      <a class="btn-ghost avi-limpar" href="blank.php?pagina=administracao/avisos">Limpar</a>
    <?php endif; ?>
  </form>

  <?php if (empty($listaAvisos)): ?>
    <div class="avi-vazio">
      <i class="ti ti-info-circle" aria-hidden="true"></i>
      <?= $busca !== '' ? 'Nenhum aviso encontrado para "' . e($busca) . '".' : 'Nenhum aviso cadastrado no momento.' ?>
    </div>
  <?php else: ?>
    <div class="avi-grid" id="gridAvisos">
      <?php foreach ($listaAvisos as $aviso):
          $idAviso    = (int) $aviso['id'];
          $ehAutor    = (int) $aviso['usuario_id'] === $usuarioLogadoId;
          $totalLidos = count($leiturasPorAviso[$idAviso] ?? []);
      ?>
        <article class="avi-item">

          <div class="avi-topo">
            <h4 class="avi-titulo" title="<?= e($aviso['titulo']) ?>">
              <i class="ti ti-speakerphone" aria-hidden="true"></i>
              <span><?= e($aviso['titulo']) ?></span>
            </h4>
            <span class="avi-id">#<?= $idAviso ?></span>
          </div>

          <div class="avi-texto"><?= nl2br(e($aviso['mensagem'])) ?></div>

          <div class="avi-rodape">
            <div class="avi-meta">
              <span><i class="ti ti-user" aria-hidden="true"></i> Autor: <b><?= !empty($aviso['autor_nome']) ? e($aviso['autor_nome']) : 'Sistema' ?></b></span>
              <span><i class="ti ti-clock" aria-hidden="true"></i>
                <?= !empty($aviso['data_criacao']) ? e(date('d/m/Y H:i', strtotime($aviso['data_criacao']))) : '' ?>
              </span>
            </div>

            <div class="avi-acoes" role="group" aria-label="Ações do aviso">
              <button type="button" class="avi-acao-btn" data-acao="visualizacoes" data-id="<?= $idAviso ?>"
                      title="Visualizações" aria-label="Visualizações do aviso">
                <i class="ti ti-eye" aria-hidden="true"></i>
                <span class="avi-badge"><?= $totalLidos ?></span>
              </button>

              <?php if ($ehAutor): ?>
                <button type="button" class="avi-acao-btn" data-acao="editar" data-id="<?= $idAviso ?>"
                        data-titulo="<?= e($aviso['titulo']) ?>" data-mensagem="<?= e($aviso['mensagem']) ?>"
                        title="Editar aviso" aria-label="Editar aviso">
                  <i class="ti ti-pencil" aria-hidden="true"></i>
                </button>
                <button type="button" class="avi-acao-btn" data-acao="excluir" data-id="<?= $idAviso ?>"
                        title="Excluir aviso" aria-label="Excluir aviso">
                  <i class="ti ti-trash" aria-hidden="true"></i>
                </button>
              <?php endif; ?>
            </div>
          </div>

        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($total_registros > 0): ?>
    <nav class="avi-paginacao" aria-label="Paginação de avisos">
      <span>
        Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> avisos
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

<!-- Modal de novo aviso -->
<div class="avi-overlay" id="modalNovoAviso" role="dialog" aria-modal="true" aria-labelledby="modalNovoTitulo" hidden>
  <div class="avi-dialog" tabindex="-1">
    <form method="post" action="blank.php?pagina=administracao/avisos" novalidate>
      <input type="hidden" name="acao" value="inserir">

      <div class="avi-head">
        <h3><i class="ti ti-plus" aria-hidden="true"></i><span id="modalNovoTitulo">Novo aviso</span></h3>
        <button type="button" class="avi-fechar" data-fechar aria-label="Fechar"><i class="ti ti-x" aria-hidden="true"></i></button>
      </div>

      <div class="avi-body">
        <div class="avi-campo">
          <label for="novo_titulo">Título do aviso *</label>
          <input type="text" class="avi-input" id="novo_titulo" name="titulo" maxlength="200" placeholder="Ex: Reunião de pais">
        </div>
        <div class="avi-campo">
          <label for="novo_mensagem">Mensagem *</label>
          <textarea class="avi-input" id="novo_mensagem" name="mensagem" rows="5" placeholder="Digite a mensagem..."></textarea>
        </div>
      </div>

      <div class="avi-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary"><i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar aviso</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal de edição de aviso -->
<div class="avi-overlay" id="modalEditarAviso" role="dialog" aria-modal="true" aria-labelledby="modalEditarTitulo" hidden>
  <div class="avi-dialog" tabindex="-1">
    <form method="post" action="blank.php?pagina=administracao/avisos" novalidate>
      <input type="hidden" name="acao" value="editar">
      <input type="hidden" name="id" id="edit_id">

      <div class="avi-head">
        <h3><i class="ti ti-pencil" aria-hidden="true"></i><span id="modalEditarTitulo">Editar aviso</span></h3>
        <button type="button" class="avi-fechar" data-fechar aria-label="Fechar"><i class="ti ti-x" aria-hidden="true"></i></button>
      </div>

      <div class="avi-body">
        <div class="avi-campo">
          <label for="edit_titulo">Título do aviso *</label>
          <input type="text" class="avi-input" id="edit_titulo" name="titulo" maxlength="200">
        </div>
        <div class="avi-campo">
          <label for="edit_mensagem">Mensagem *</label>
          <textarea class="avi-input" id="edit_mensagem" name="mensagem" rows="5"></textarea>
        </div>
      </div>

      <div class="avi-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary"><i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar alteração</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal de visualizações -->
<div class="avi-overlay" id="modalVisualizacoes" role="dialog" aria-modal="true" aria-labelledby="modalVisTitulo" hidden>
  <div class="avi-dialog avi-dialog-largo" tabindex="-1">
    <div class="avi-head">
      <h3><i class="ti ti-eye" aria-hidden="true"></i><span id="modalVisTitulo">Usuários que visualizaram o aviso</span></h3>
      <button type="button" class="avi-fechar" data-fechar aria-label="Fechar"><i class="ti ti-x" aria-hidden="true"></i></button>
    </div>
    <div class="avi-body" id="conteudoVisualizacoes"></div>
    <div class="avi-foot">
      <button type="button" class="btn-ghost" data-fechar>Fechar</button>
    </div>
  </div>
</div>

<script>
  // Leituras dos avisos desta página, carregadas pelo PHP (sem nova requisição)
  const AVISOS_LEITURAS = <?= json_encode($leiturasPorAviso, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

  (function () {
    const body = document.body;

    function abrir(modal) {
      modal.hidden = false;
      body.classList.add('avi-modal-aberto');
      const foco = modal.querySelector('input, textarea, button');
      if (foco) foco.focus();
    }

    function fechar(modal) {
      modal.hidden = true;
      if (!document.querySelector('.avi-overlay:not([hidden])')) {
        body.classList.remove('avi-modal-aberto');
      }
    }

    function fecharTodos() {
      document.querySelectorAll('.avi-overlay').forEach(fechar);
    }

    /** Monta a tabela de visualizações usando textContent (sem HTML injetado) */
    function montarVisualizacoes(id) {
      const area = document.getElementById('conteudoVisualizacoes');
      area.textContent = '';
      const lista = AVISOS_LEITURAS[id] || [];

      if (lista.length === 0) {
        const vazio = document.createElement('div');
        vazio.className = 'avi-msg-vazia';
        const icone = document.createElement('i');
        icone.className = 'ti ti-info-circle';
        vazio.appendChild(icone);
        vazio.appendChild(document.createTextNode('Nenhum usuário visualizou este aviso ainda.'));
        area.appendChild(vazio);
        return;
      }

      const tabela = document.createElement('table');
      tabela.className = 'avi-tabela';

      const cabeca = document.createElement('thead');
      const linhaCabeca = document.createElement('tr');
      ['Usuário', 'Data e hora'].forEach(function (texto) {
        const th = document.createElement('th');
        th.textContent = texto;
        linhaCabeca.appendChild(th);
      });
      cabeca.appendChild(linhaCabeca);
      tabela.appendChild(cabeca);

      const corpo = document.createElement('tbody');
      lista.forEach(function (item) {
        const tr = document.createElement('tr');

        const tdNome = document.createElement('td');
        const wrap = document.createElement('div');
        wrap.className = 'avi-usuario';
        if (item.foto) {
          const img = document.createElement('img');
          img.className = 'avi-avatar';
          img.src = item.foto;
          img.alt = '';
          wrap.appendChild(img);
        } else {
          const inicial = document.createElement('span');
          inicial.className = 'avi-avatar';
          inicial.textContent = (item.nome || '?').charAt(0).toUpperCase();
          wrap.appendChild(inicial);
        }
        const nome = document.createElement('span');
        nome.textContent = item.nome;
        wrap.appendChild(nome);
        tdNome.appendChild(wrap);

        const tdData = document.createElement('td');
        tdData.className = 'avi-data';
        tdData.textContent = item.data;

        tr.appendChild(tdNome);
        tr.appendChild(tdData);
        corpo.appendChild(tr);
      });
      tabela.appendChild(corpo);
      area.appendChild(tabela);
    }

    // Botão "Novo aviso"
    document.getElementById('btnNovoAviso').addEventListener('click', function () {
      document.getElementById('novo_titulo').value = '';
      document.getElementById('novo_mensagem').value = '';
      abrir(document.getElementById('modalNovoAviso'));
    });

    // Ações dos cards (delegação de eventos)
    document.getElementById('gridAvisos')?.addEventListener('click', function (ev) {
      const btn = ev.target.closest('.avi-acao-btn');
      if (!btn) return;
      const id = btn.dataset.id;

      if (btn.dataset.acao === 'visualizacoes') {
        montarVisualizacoes(id);
        abrir(document.getElementById('modalVisualizacoes'));
      }

      if (btn.dataset.acao === 'editar') {
        document.getElementById('edit_id').value = id;
        document.getElementById('edit_titulo').value = btn.dataset.titulo || '';
        document.getElementById('edit_mensagem').value = btn.dataset.mensagem || '';
        abrir(document.getElementById('modalEditarAviso'));
      }

      if (btn.dataset.acao === 'excluir') {
        confirmarExclusao(id);
      }
    });

    function confirmarExclusao(id) {
      const url = 'blank.php?pagina=administracao/avisos&acao=excluir&id=' + encodeURIComponent(id);
      if (typeof Swal !== 'undefined') {
        Swal.fire({
          title: 'Tem certeza?',
          text: 'Esta ação excluirá o aviso permanentemente!',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonText: 'Sim, excluir!',
          cancelButtonText: 'Cancelar'
        }).then(function (resultado) {
          if (resultado.isConfirmed) window.location.href = url;
        });
      } else if (confirm('Deseja realmente excluir este aviso?')) {
        window.location.href = url;
      }
    }

    // Fechar: botões data-fechar, clique no fundo e tecla Esc
    document.querySelectorAll('.avi-overlay').forEach(function (modal) {
      modal.addEventListener('click', function (ev) {
        if (ev.target === modal || ev.target.closest('[data-fechar]')) fechar(modal);
      });
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') fecharTodos();
    });
  })();
</script>