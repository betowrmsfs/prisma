<?php
/**
 * PRISMA - Página Endereços dos Alunos
 * Local: /prisma/administracao/enderecoAluno.php (incluída pelo template.php)
 *
 * Tabelas utilizadas:
 *   alunos       (id, codigo, nome, situacao)
 *   filiacao     (id, alunoId, tipo, representanteId)  -> vínculo aluno x responsável (tipo = parentesco)
 *   responsaveis (id, nome, email, telefone, foto)
 *   enderecos    (id, responsavelId, cep, rua, numero, bairro, cidade, estado, complemento)
 *     responsavelId -> responsaveis.id  (o endereço pertence ao responsável)
 *
 * Esta página NÃO insere endereços de alunos: o endereço é sempre o do responsável
 * vinculado ao aluno (via filiacao). Permite apenas alterar.
 *
 * Caminho do relacionamento: alunos.id = filiacao.alunoId
 *                            filiacao.representanteId = responsaveis.id
 *                            enderecos.responsavelId = responsaveis.id
 */

ob_start();

if (!defined('DENTRO_DO_SISTEMA')) {
    header("Location: ../blank.php?pagina=administracao/enderecoAluno");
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

// Exibe apenas o primeiro e o último nome no cabeçalho do card
function primeiroEUltimoNomeEndereco($nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim((string) $nome)), 'strlen'));
    if (empty($partes)) {
        return '';
    }
    return (count($partes) === 1) ? $partes[0] : $partes[0] . ' ' . end($partes);
}

// Iniciais (primeira e última palavra) para quando não há foto
function iniciaisAlunoEndereco(string $nome): string
{
    $partes = array_values(array_filter(preg_split('/\s+/u', trim($nome)), 'strlen'));
    if (empty($partes)) {
        return '?';
    }
    $primeira = mb_substr($partes[0], 0, 1, 'UTF-8');
    $ultima   = count($partes) > 1 ? mb_substr(end($partes), 0, 1, 'UTF-8') : '';
    return mb_strtoupper($primeira . $ultima, 'UTF-8');
}

// Formata CEP 00000000 -> 00000-000
function formatarCepEndereco(?string $cep): string
{
    $digitos = preg_replace('/\D/', '', (string) $cep);
    if (strlen($digitos) === 8) {
        return substr($digitos, 0, 5) . '-' . substr($digitos, 5);
    }
    return (string) $cep;
}

$filtro_busca = trim($_GET['filtro_busca'] ?? '');

$alunos_com_endereco = [];   // [alunoId => ['codigo', 'nome', 'situacao', 'enderecos' => [...]]]
$total_registros     = 0;
$total_paginas       = 1;
$pagina_atual        = isset($_GET['p']) ? max(1, intval($_GET['p'])) : 1;
$por_pagina          = 6;

$aviso_pesquisa = null;

// Totalizações
$total_alunos_ativos      = 0;
$total_alunos_com_endereco = 0;
$total_enderecos          = 0;

if (isset($pdo)) {
    // 1. Alunos ativos
    try {
        $stmt_ativos = $pdo->query("SELECT COUNT(id) FROM alunos WHERE UPPER(TRIM(situacao)) = 'ATIVO' OR situacao = '1'");
        $total_alunos_ativos = intval($stmt_ativos->fetchColumn());
    } catch (Exception $e) {}

    // 2. Alunos com pelo menos um endereço
    try {
        $stmt_com_end = $pdo->query(
            "SELECT COUNT(DISTINCT a.id)
               FROM alunos a
               INNER JOIN filiacao f ON f.alunoId = a.id
               INNER JOIN enderecos en ON en.responsavelId = f.representanteId"
        );
        $total_alunos_com_endereco = intval($stmt_com_end->fetchColumn());
    } catch (Exception $e) {}

    // 3. Total de endereços cadastrados
    try {
        $total_enderecos = intval($pdo->query("SELECT COUNT(id) FROM enderecos")->fetchColumn());
    } catch (Exception $e) {}

    $sql_base = "FROM alunos a
                 INNER JOIN filiacao f   ON f.alunoId = a.id
                 INNER JOIN enderecos en ON en.responsavelId = f.representanteId";

    $where_clauses = [];
    $params = [];
    if ($filtro_busca !== '') {
        $where_clauses[] = "(a.nome LIKE :filtro_nome OR a.codigo LIKE :filtro_codigo)";
        $params[':filtro_nome']   = '%' . $filtro_busca . '%';
        $params[':filtro_codigo'] = '%' . $filtro_busca . '%';
    }
    $sql_where = $where_clauses ? ' WHERE ' . implode(' AND ', $where_clauses) : '';

    // Total de alunos que atendem ao filtro (para paginação)
    $stmt_total = $pdo->prepare("SELECT COUNT(DISTINCT a.id) " . $sql_base . $sql_where);
    foreach ($params as $chave => $valor) {
        $stmt_total->bindValue($chave, $valor);
    }
    $stmt_total->execute();
    $total_registros = (int) $stmt_total->fetchColumn();
    $total_paginas   = max(1, (int) ceil($total_registros / $por_pagina));

    // Pesquisa sem resultado: verifica se o aluno existe mas não tem endereço
    if ($filtro_busca !== '' && $total_registros === 0) {
        $stmt_busca = $pdo->prepare(
            "SELECT id, codigo, nome FROM alunos
              WHERE nome LIKE :busca_nome OR codigo LIKE :busca_codigo
              ORDER BY nome ASC
              LIMIT 6"
        );
        $stmt_busca->bindValue(':busca_nome', '%' . $filtro_busca . '%');
        $stmt_busca->bindValue(':busca_codigo', '%' . $filtro_busca . '%');
        $stmt_busca->execute();
        $alunos_encontrados = $stmt_busca->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($alunos_encontrados)) {
            $ids_encontrados = implode(',', array_map('intval', array_column($alunos_encontrados, 'id')));
            $ids_com_end = array_map('intval', $pdo->query(
                "SELECT DISTINCT a.id FROM alunos a
                   INNER JOIN filiacao f ON f.alunoId = a.id
                   INNER JOIN enderecos en ON en.responsavelId = f.representanteId
                  WHERE a.id IN ($ids_encontrados)"
            )->fetchAll(PDO::FETCH_COLUMN));

            $sem_endereco = [];
            foreach ($alunos_encontrados as $al) {
                if (!in_array((int) $al['id'], $ids_com_end, true)) {
                    $sem_endereco[] = ['codigo' => $al['codigo'], 'nome' => $al['nome']];
                }
            }

            if (!empty($sem_endereco)) {
                $aviso_pesquisa = [
                    'tipo'   => 'sem_endereco',
                    'alunos' => array_slice($sem_endereco, 0, 5),
                    'mais'   => count($alunos_encontrados) > 5
                ];
            }
        } else {
            $aviso_pesquisa = ['tipo' => 'nao_encontrado'];
        }
    }

    if ($pagina_atual > $total_paginas) {
        $pagina_atual = $total_paginas;
    }
    $offset = ($pagina_atual - 1) * $por_pagina;

    // Alunos da página atual
    $stmt_pag = $pdo->prepare(
        "SELECT DISTINCT a.id, a.nome " . $sql_base . $sql_where . "
          ORDER BY a.nome ASC
          LIMIT :limite OFFSET :deslocamento"
    );
    foreach ($params as $chave => $valor) {
        $stmt_pag->bindValue($chave, $valor);
    }
    $stmt_pag->bindValue(':limite', $por_pagina, PDO::PARAM_INT);
    $stmt_pag->bindValue(':deslocamento', $offset, PDO::PARAM_INT);
    $stmt_pag->execute();
    $ids_alunos_rows = $stmt_pag->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($ids_alunos_rows)) {
        $in_ids = implode(',', array_map('intval', array_column($ids_alunos_rows, 'id')));

        $stmt_det = $pdo->query(
            "SELECT DISTINCT a.id AS aluno_id, a.codigo, a.nome AS aluno_nome, a.situacao AS aluno_situacao,
                    r.id AS responsavel_id, r.nome AS responsavel_nome, f.tipo AS parentesco,
                    en.id AS endereco_id, en.responsavelId, en.cep, en.rua, en.numero,
                    en.bairro, en.cidade, en.estado, en.complemento
               FROM alunos a
               INNER JOIN filiacao f   ON f.alunoId = a.id
               INNER JOIN responsaveis r ON r.id = f.representanteId
               INNER JOIN enderecos en ON en.responsavelId = r.id
              WHERE a.id IN ($in_ids)
              ORDER BY a.nome ASC, r.nome ASC, f.tipo ASC"
        );

        foreach ($stmt_det->fetchAll(PDO::FETCH_ASSOC) as $linha) {
            $aluno_id = (int) $linha['aluno_id'];

            if (!isset($alunos_com_endereco[$aluno_id])) {
                $alunos_com_endereco[$aluno_id] = [
                    'codigo'    => $linha['codigo'],
                    'nome'      => $linha['aluno_nome'],
                    'situacao'  => $linha['aluno_situacao'] ?? 'ATIVO',
                    'enderecos' => [],
                    'indice'    => []
                ];
            }

            $end_id = (int) $linha['endereco_id'];
            if (isset($alunos_com_endereco[$aluno_id]['indice'][$end_id])) {
                // Mesmo endereço pode aparecer em mais de um vínculo (ex.: Mãe e Madrasta)
                $idx = $alunos_com_endereco[$aluno_id]['indice'][$end_id];
                $parentesco_atual = $alunos_com_endereco[$aluno_id]['enderecos'][$idx]['parentesco'];
                if (!in_array($linha['parentesco'], explode(' / ', $parentesco_atual), true)) {
                    $alunos_com_endereco[$aluno_id]['enderecos'][$idx]['parentesco'] .= ' / ' . $linha['parentesco'];
                }
                continue;
            }
            $alunos_com_endereco[$aluno_id]['indice'][$end_id] = count($alunos_com_endereco[$aluno_id]['enderecos']);
            $alunos_com_endereco[$aluno_id]['enderecos'][] = [
                'id'               => $end_id,
                'responsavelId'    => (int) $linha['responsavelId'],
                'responsavel_nome' => $linha['responsavel_nome'],
                'parentesco'       => (string) $linha['parentesco'],
                'cep'              => (string) $linha['cep'],
                'rua'              => (string) $linha['rua'],
                'numero'           => (string) $linha['numero'],
                'bairro'           => (string) $linha['bairro'],
                'cidade'           => (string) $linha['cidade'],
                'estado'           => (string) $linha['estado'],
                'complemento'      => (string) $linha['complemento'],
            ];
        }
    }
}

// Porcentagem de cobertura com até 4 casas decimais e formatação brasileira
$porcentagem_bruta     = ($total_alunos_ativos > 0) ? (($total_alunos_com_endereco / $total_alunos_ativos) * 100) : 0;
$porcentagem_formatada = rtrim(rtrim(number_format($porcentagem_bruta, 4, ',', '.'), '0'), ',') . '%';

$url_css_end = '/prisma/estilos/enderecoAluno.css';
$url_js_end  = '/prisma/scripts/enderecoAluno.js';
$raiz_site   = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$versao_css_end = @filemtime($raiz_site . $url_css_end) ?: 1;
$versao_js_end  = @filemtime($raiz_site . $url_js_end) ?: 1;

$flags_json = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

if (ob_get_length()) {
    ob_end_clean();
}
?>

<!-- Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

<!-- Estilos da página de Endereços (padrão PRISMA) -->
<link rel="stylesheet" href="<?= asset($url_css_end . '?v=' . $versao_css_end) ?>">

<section class="greeting end-greeting">
  <div>
    <h2>Endereços dos Alunos</h2>
    <p>Endereços dos responsáveis vinculados aos alunos cadastrados no sistema.</p>
  </div>
  <nav class="end-breadcrumb" aria-label="Navegação estrutural">
    <a href="blank.php?pagina=dashboard"><i class="fa fa-home"></i> Início</a>
    <span>/</span>
    <span>Administração</span>
    <span>/</span>
    <strong>Endereços</strong>
  </nav>
</section>

<?php
// Cards de totalização (mesmo design dos cards de totalização de Usuários)
$cards_totais_enderecos = [
    [
        'numero'  => number_format($total_alunos_com_endereco, 0, ',', '.'),
        'percent' => (int) min(100, round($porcentagem_bruta)),
        'detalhe' => 'do total de alunos ativos',
        'nome'    => 'Alunos com Endereço',
    ],
    [
        'numero'  => $porcentagem_formatada,
        'percent' => (int) min(100, round($porcentagem_bruta)),
        'detalhe' => 'de ' . number_format($total_alunos_ativos, 0, ',', '.') . ' alunos ativos',
        'nome'    => 'Cobertura de Endereços',
    ],
    [
        'numero'  => number_format($total_enderecos, 0, ',', '.'),
        'percent' => 100,
        'detalhe' => 'registros na tabela de endereços',
        'nome'    => 'Endereços Cadastrados',
    ],
];
?>
<section class="totais-area-wrapper end-totais" id="moduloEnderecosAlunos">
  <div class="totais-area-titulo">
    <i class="fa fa-bar-chart"></i> Resumo dos Endereços dos Alunos
  </div>

  <div class="totais-linha">
    <?php foreach ($cards_totais_enderecos as $card): ?>
      <div class="totais-col">
        <div class="totais-area-card">
          <div class="totais-area-topo">
            <div class="totais-area-numero"><?= e($card['numero']) ?></div>
            <div class="totais-area-meio">
              <div class="totais-area-barra">
                <span style="width: <?= (int) $card['percent'] ?>%;"></span>
              </div>
              <div class="totais-area-pct"><?= e($card['detalhe']) ?></div>
            </div>
          </div>
          <div class="totais-area-nome"><?= e($card['nome']) ?></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="card end-filter-card">
  <form method="GET" action="blank.php" class="end-filter-form">
    <input type="hidden" name="pagina" value="administracao/enderecoAluno">

    <div class="end-filter-field">
      <label for="filtro_busca">Pesquisar por Nome ou Código do Aluno</label>
      <div class="end-input-icon">
        <i class="fa fa-search"></i>
        <input type="text" id="filtro_busca" name="filtro_busca" value="<?= e($filtro_busca) ?>" placeholder="Digite o nome ou código do aluno...">
      </div>
    </div>

    <div class="end-filter-actions">
      <button type="submit" class="btn-prisma btn-prisma-primary">
        <i class="fa fa-filter"></i> Filtrar
      </button>
      <?php if ($filtro_busca !== ''): ?>
        <a href="blank.php?pagina=administracao/enderecoAluno" class="btn-prisma btn-prisma-ghost" title="Limpar Filtros">
          <i class="fa fa-times"></i> Limpar
        </a>
      <?php endif; ?>
    </div>
  </form>
</section>

<section class="card">
  <div class="end-card-head">
    <div>
      <div class="end-card-title">Alunos com endereços cadastrados</div>
      <div class="end-card-note">
        Exibindo <?= count($alunos_com_endereco) ?> de <?= number_format($total_registros, 0, ',', '.') ?> aluno(s) encontrado(s)
      </div>
    </div>

  </div>

  <?php if (empty($alunos_com_endereco)): ?>
    <div class="end-empty-state">
      <i class="fa fa-map-marker"></i>
      <p>Nenhum aluno com endereço cadastrado encontrado.</p>
      <span>Os endereços são exibidos a partir dos responsáveis vinculados aos alunos (filiação).</span>
    </div>
  <?php else: ?>
    <div class="row-alunos" id="gridEnderecos">
      <?php foreach ($alunos_com_endereco as $aluno_id => $aluno): ?>
        <?php
            $codigo_aluno   = trim((string) ($aluno['codigo'] ?? ''));
            $nome_aluno     = (string) ($aluno['nome'] ?? '');
            $situacao_aluno = strtoupper(trim((string) ($aluno['situacao'] ?? 'ATIVO')));
            $is_ativo       = ($situacao_aluno === 'ATIVO' || $situacao_aluno === '1');

            // Foto do aluno no mesmo padrão de documentos.php
            $url_foto_aluno = '';
            if ($codigo_aluno !== '' && $raiz_site !== '' && !preg_match('/[\/\\\\]|\.\./', $codigo_aluno)) {
                $candidatos_relativos = [
                    '/prisma/uploads/alunos/' . $codigo_aluno . '.jpg',
                    '/prisma/uploads/alunos/' . strtolower($codigo_aluno) . '.jpg',
                    '/prisma/uploads/alunos/' . strtoupper($codigo_aluno) . '.jpg',
                ];
                foreach ($candidatos_relativos as $rel) {
                    $caminho_fisico_foto = $raiz_site . $rel;
                    if (is_file($caminho_fisico_foto)) {
                        $url_foto_aluno = $rel . '?v=' . filemtime($caminho_fisico_foto);
                        break;
                    }
                }
            }

            // Lista completa dos endereços do aluno (usada no botão visualizar)
            $json_todos_enderecos = e(json_encode($aluno['enderecos'], $flags_json));
            $qtd_enderecos        = count($aluno['enderecos']);
        ?>
        <article class="aluno-card <?= !$is_ativo ? 'inativo' : '' ?>">
          <div class="aluno-card-header" title="<?= e($nome_aluno) ?>">
            <span class="aluno-card-nome"><?= e(primeiroEUltimoNomeEndereco($nome_aluno)) ?></span>
            <?php if ($codigo_aluno !== ''): ?>
              <span class="aluno-card-codigo">#<?= e($codigo_aluno) ?></span>
            <?php endif; ?>
          </div>

          <div class="aluno-card-body">
            <div class="doc-aluno-foto-wrap">
              <div class="doc-aluno-foto">
                <?php if ($url_foto_aluno !== ''): ?>
                  <img src="<?= e($url_foto_aluno) ?>" alt="Foto de <?= e($nome_aluno) ?>" loading="lazy">
                <?php else: ?>
                  <span class="doc-aluno-iniciais" aria-hidden="true"><?= e(iniciaisAlunoEndereco($nome_aluno)) ?></span>
                <?php endif; ?>
              </div>
            </div>

            <div class="filiacao-familiares">
              <div class="filiacao-familiares-titulo">
                <span><i class="fa fa-user"></i> Responsáveis (<?= $qtd_enderecos ?>)</span>
                <button type="button" class="btn-icon-acao visualizar" title="Visualizar endereços" aria-label="Visualizar endereços"
                        data-acao="visualizar"
                        data-nome="<?= e($nome_aluno) ?>"
                        data-codigo="<?= e($codigo_aluno) ?>"
                        data-enderecos="<?= $json_todos_enderecos ?>">
                  <i class="fa fa-eye"></i>
                </button>
              </div>

              <?php foreach ($aluno['enderecos'] as $end): ?>
                <?php $json_endereco = e(json_encode($end, $flags_json)); ?>
                <div class="filiacao-item">
                  <div class="filiacao-item-linha">
                    <span class="filiacao-item-tipo">
                      <i class="fa fa-user"></i> <?= e($end['responsavel_nome'] ?: 'Responsável') ?><?= $end['parentesco'] !== '' ? ' · ' . e($end['parentesco']) : '' ?>
                    </span>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($total_paginas > 1): ?>
    <?php
        $query_params = [];
        if ($filtro_busca !== '') {
            $query_params['filtro_busca'] = $filtro_busca;
        }
        $query_params['pagina'] = 'administracao/enderecoAluno';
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

<!-- Modal de Cadastro / Alteração de Endereço -->
<div id="modalEndereco" class="endereco-overlay" hidden>
  <div class="endereco-dialog" role="dialog" aria-modal="true" aria-labelledby="modalEnderecoTitulo" tabindex="-1">
    <form method="POST" action="administracao/salvar_enderecoAluno.php" id="formEndereco" novalidate>
      <input type="hidden" name="acao" id="campoAcao" value="alterar">
      <input type="hidden" name="id" id="campoId" value="0">

      <div class="modal-header-custom">
        <h4>
          <i class="fa fa-pencil-square-o" id="modalEnderecoIcone"></i>
          <span id="modalEnderecoTitulo">Alterar Endereço</span>
        </h4>
        <button type="button" class="modal-close-btn" data-fechar aria-label="Fechar modal">×</button>
      </div>

      <div class="modal-body-custom">
        <div class="end-form-group">
          <label for="campoResponsavelNome">Responsável (dono do endereço)</label>
          <input type="text" id="campoResponsavelNome" class="end-input" readonly tabindex="-1">
        </div>

        <div class="end-form-linha">
          <div class="end-form-col end-form-col-cep">
            <label for="campoCep">CEP</label>
            <input type="text" id="campoCep" name="cep" class="end-input" maxlength="9" placeholder="00000-000" inputmode="numeric" autocomplete="postal-code">
          </div>
          <div class="end-form-col end-form-col-rua">
            <label for="campoRua">Logradouro / Rua</label>
            <input type="text" id="campoRua" name="rua" class="end-input" maxlength="150" required autocomplete="address-line1">
          </div>
          <div class="end-form-col end-form-col-num">
            <label for="campoNumero">Número</label>
            <input type="text" id="campoNumero" name="numero" class="end-input" maxlength="20">
          </div>
        </div>

        <div class="end-form-linha">
          <div class="end-form-col end-form-col-bairro">
            <label for="campoBairro">Bairro</label>
            <input type="text" id="campoBairro" name="bairro" class="end-input" maxlength="100" autocomplete="address-level3">
          </div>
          <div class="end-form-col end-form-col-cidade">
            <label for="campoCidade">Cidade</label>
            <input type="text" id="campoCidade" name="cidade" class="end-input" maxlength="100" required autocomplete="address-level2">
          </div>
          <div class="end-form-col end-form-col-uf">
            <label for="campoEstado">UF</label>
            <input type="text" id="campoEstado" name="estado" class="end-input" maxlength="2" autocomplete="address-level1">
          </div>
        </div>

        <div class="end-form-group">
          <label for="campoComplemento">Complemento</label>
          <input type="text" id="campoComplemento" name="complemento" class="end-input" maxlength="150">
        </div>
      </div>

      <div class="modal-footer-custom">
        <button type="button" class="btn-prisma btn-prisma-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-prisma btn-prisma-primary" id="btnGravarEndereco">
          <i class="fa fa-save"></i> Salvar Endereço
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Garante jQuery e SweetAlert2 caso o template ainda não os tenha carregado -->
<script>
if (typeof window.jQuery === 'undefined') {
    document.write('<script src="https://code.jquery.com/jquery-3.7.1.min.js"><\/script>');
}
if (typeof window.Swal === 'undefined') {
    document.write('<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"><\/script>');
}
</script>

<!-- Select2 JS -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<!-- Dados vindos do PHP para o script da página -->
<script>
window.avisoPesquisaEndereco = <?= json_encode($aviso_pesquisa, $flags_json) ?>;
</script>

<!-- Script de gerenciamento da página -->
<script src="<?= asset($url_js_end . '?v=' . $versao_js_end) ?>"></script>