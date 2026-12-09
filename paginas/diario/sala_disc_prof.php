<?php
/**
 * PRISMA - Gerenciamento de Salas x Disciplinas x Professor
 * Caminho: /prisma/paginas/diario/sala_disc_prof.php (blank.php?pagina=diario/sala_disc_prof)
 * Estilos: /prisma/estilos/sala_disc_prof.css
 * Scripts: /prisma/scripts/sala_disc_prof.js
 * Tabela: sala_disc_prof (
 *   id,
 *   periodo    -> periodos(id),
 *   sala       -> salas(id),
 *   disciplina -> disciplinas(id, codigo, nome, area),
 *   professor  -> usuarios(id)
 * )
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

if (!function_exists('assetSalaDiscProf')) {
    function assetSalaDiscProf(string $caminhoRelativo): string {
        if (function_exists('asset')) {
            return asset($caminhoRelativo);
        }
        return '/prisma/' . ltrim($caminhoRelativo, '/');
    }
}

if (!function_exists('nomePrimeiroUltimoSalaDiscProf')) {
    function nomePrimeiroUltimoSalaDiscProf(?string $nomeCompleto): string {
        $limpo = trim((string) $nomeCompleto);
        if ($limpo === '') {
            return '';
        }
        $partes = preg_split('/\s+/u', $limpo) ?: [];
        if (count($partes) <= 1) {
            return $limpo;
        }
        return $partes[0] . ' ' . $partes[count($partes) - 1];
    }
}

/* Detecta dinamicamente a coluna de nome de usuário em `usuarios` com segurança */
$colunaNomeUsuario   = 'nome';
$colunaCodigoUsuario = 'id';
try {
    $stmtCols = $pdo->query("SHOW COLUMNS FROM usuarios");
    $colunasEncontradas = [];
    foreach ($stmtCols->fetchAll(PDO::FETCH_ASSOC) as $col) {
        if (!empty($col['Field'])) {
            $colunasEncontradas[] = (string) $col['Field'];
        }
    }
    foreach (['nome', 'nome_completo', 'usuario', 'login', 'email'] as $candidata) {
        if (in_array($candidata, $colunasEncontradas, true)) {
            $colunaNomeUsuario = $candidata;
            break;
        }
    }
    if (in_array('codigo', $colunasEncontradas, true)) {
        $colunaCodigoUsuario = 'codigo';
    }
} catch (Throwable $ignore) {
    $colunaNomeUsuario = 'nome';
}

/* ==========================================================================
   PROFESSORES PERMITIDOS NO CADASTRO
   - Usuário logado é professor  -> somente ele aparece no dropdown.
   - Usuário logado não é professor -> todos os professores ativos.
   Professor = usuarios.cargo (FK) -> funcoes.id cuja descrição contém "professor".
   ========================================================================== */
if (!function_exists('idUsuarioLogadoSalaDiscProf')) {
    function idUsuarioLogadoSalaDiscProf(): int {
        foreach (['usuario_id', 'id_usuario', 'user_id', 'usuario_logado_id', 'uid', 'id'] as $chave) {
            if (isset($_SESSION[$chave]) && is_numeric($_SESSION[$chave]) && (int) $_SESSION[$chave] > 0) {
                return (int) $_SESSION[$chave];
            }
        }
        foreach (['usuario', 'user', 'usuario_logado', 'login'] as $chave) {
            if (isset($_SESSION[$chave]) && is_array($_SESSION[$chave])) {
                foreach (['id', 'usuario_id', 'id_usuario'] as $sub) {
                    if (isset($_SESSION[$chave][$sub]) && is_numeric($_SESSION[$chave][$sub]) && (int) $_SESSION[$chave][$sub] > 0) {
                        return (int) $_SESSION[$chave][$sub];
                    }
                }
            }
        }
        return 0;
    }
}

if (!function_exists('listarProfessoresSalaDiscProf')) {
    function listarProfessoresSalaDiscProf(PDO $pdo, string $colNome, string $colCodigo, int $idLogado): array {
        try {
            /* Coluna de texto da tabela funcoes (descrição do cargo) */
            $colunasFuncoes = [];
            foreach ($pdo->query("SHOW COLUMNS FROM funcoes")->fetchAll(PDO::FETCH_ASSOC) as $col) {
                if (!empty($col['Field'])) {
                    $colunasFuncoes[] = (string) $col['Field'];
                }
            }
            $colFuncaoTexto = '';
            foreach (['descricao', 'nome', 'funcao', 'titulo', 'cargo', 'descricao_funcao'] as $candidata) {
                if (in_array($candidata, $colunasFuncoes, true)) {
                    $colFuncaoTexto = $candidata;
                    break;
                }
            }
            if ($colFuncaoTexto === '') {
                foreach ($colunasFuncoes as $c) {
                    if ($c !== 'id') {
                        $colFuncaoTexto = $c;
                        break;
                    }
                }
            }
            if ($colFuncaoTexto === '') {
                return [];
            }

            /* Coluna de situação (ativo) em usuarios, quando existir */
            $colunasUsuarios = [];
            foreach ($pdo->query("SHOW COLUMNS FROM usuarios")->fetchAll(PDO::FETCH_ASSOC) as $col) {
                if (!empty($col['Field'])) {
                    $colunasUsuarios[] = (string) $col['Field'];
                }
            }
            $condAtivo = '';
            foreach (['ativo', 'status', 'situacao'] as $candidata) {
                if (in_array($candidata, $colunasUsuarios, true)) {
                    $condAtivo = " AND LOWER(CAST(us.`{$candidata}` AS CHAR)) IN ('1','s','sim','ativo','a','y','true')";
                    break;
                }
            }

            $selectBase =
                "SELECT us.id, us.`{$colNome}` AS nome_usuario, us.`{$colCodigo}` AS codigo_usuario
                   FROM usuarios us
             INNER JOIN funcoes fn ON fn.id = us.cargo
                  WHERE LOWER(fn.`{$colFuncaoTexto}`) LIKE '%professor%'";

            /* Usuário logado é professor: somente ele */
            if ($idLogado > 0) {
                $stmtProprio = $pdo->prepare($selectBase . " AND us.id = :id_logado LIMIT 1");
                $stmtProprio->execute([':id_logado' => $idLogado]);
                $proprio = $stmtProprio->fetch(PDO::FETCH_ASSOC);
                if ($proprio) {
                    return [$proprio];
                }
            }

            /* Demais usuários: todos os professores ativos */
            return $pdo->query(
                $selectBase . $condAtivo . " ORDER BY us.`{$colNome}` ASC, us.id ASC"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $erro) {
            error_log('sala_disc_prof: falha ao listar professores - ' . $erro->getMessage());
            return [];
        }
    }
}

$listaProfessores = listarProfessoresSalaDiscProf(
    $pdo,
    $colunaNomeUsuario,
    $colunaCodigoUsuario,
    idUsuarioLogadoSalaDiscProf()
);
$idsProfessoresPermitidos = array_map('intval', array_column($listaProfessores, 'id'));

/* ==========================================================================
   PROCESSAMENTO DE SALVAMENTO E EXCLUSÃO (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_sala_disc_prof'])) {
    $acao = trim((string) ($_POST['acao_sala_disc_prof'] ?? ''));
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'excluir') {
            if ($id <= 0) {
                throw new RuntimeException('Vínculo inválido para exclusão.');
            }

            $stmtDel = $pdo->prepare("DELETE FROM sala_disc_prof WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            if ($stmtDel->rowCount() === 0) {
                throw new RuntimeException('Registro não encontrado.');
            }

            $_SESSION['flash_sala_disc_prof'] = [
                'tipo'   => 'excluido',
                'titulo' => 'Excluído!',
                'texto'  => 'Vínculo excluído com sucesso!'
            ];
        } elseif ($acao === 'inserir_lote') {
            /* Gravação em lote: recebe a lista montada no modal (JSON) e insere tudo em um único loop */
            $itensBrutos = json_decode((string) ($_POST['itens_lote'] ?? '[]'), true);
            if (!is_array($itensBrutos) || empty($itensBrutos)) {
                throw new RuntimeException('Adicione ao menos um vínculo à lista antes de gravar.');
            }
            if (count($itensBrutos) > 200) {
                throw new RuntimeException('Limite de 200 vínculos por gravação. Divida a lista em partes.');
            }

            // Ano: usa o informado (se válido) ou o ano atual como padrão
            $anoVal = (int) ($_POST['ano'] ?? 0);
            if ($anoVal < 2000 || $anoVal > 2100) {
                $anoVal = (int) date('Y');
            }

            // Tabelas fixas (lista branca) usadas para confirmar que cada id existe
            $tabelasRef   = ['periodo' => 'periodos', 'sala' => 'salas', 'disciplina' => 'disciplinas', 'professor' => 'usuarios'];
            $cacheExiste  = [];
            $existeRegistro = function (string $tabela, int $idReg) use ($pdo, &$cacheExiste): bool {
                $chave = $tabela . ':' . $idReg;
                if (!isset($cacheExiste[$chave])) {
                    $stmtChk = $pdo->prepare("SELECT 1 FROM {$tabela} WHERE id = :id LIMIT 1");
                    $stmtChk->execute([':id' => $idReg]);
                    $cacheExiste[$chave] = (bool) $stmtChk->fetchColumn();
                }
                return $cacheExiste[$chave];
            };

            $stmtDup = $pdo->prepare(
                "SELECT id FROM sala_disc_prof
                  WHERE periodo = :periodo AND sala = :sala
                    AND disciplina = :disciplina AND professor = :professor
                  LIMIT 1"
            );

            $itensValidos = [];
            $chavesVistas = [];
            foreach (array_values($itensBrutos) as $indice => $bruto) {
                $linha = $indice + 1;
                if (!is_array($bruto)) {
                    throw new RuntimeException("Item {$linha} da lista é inválido.");
                }

                $item = [                    'periodo'    => (int) ($bruto['periodo'] ?? 0),
                    'sala'       => (int) ($bruto['sala'] ?? 0),
                    'disciplina' => (int) ($bruto['disciplina'] ?? 0),
                    'professor'  => (int) ($bruto['professor'] ?? 0),
                ];

                foreach ($tabelasRef as $campo => $tabela) {
                    if ($item[$campo] <= 0) {
                        throw new RuntimeException("Item {$linha}: dados incompletos.");
                    }
                    if (!$existeRegistro($tabela, $item[$campo])) {
                        throw new RuntimeException("Item {$linha}: um dos registros informados (período, sala, disciplina ou professor) não existe.");
                    }
                }

                if (!in_array($item['professor'], $idsProfessoresPermitidos, true)) {
                    throw new RuntimeException("Item {$linha}: o professor informado não é permitido para este usuário.");
                }

                $chave = implode('-', $item);
                if (isset($chavesVistas[$chave])) {
                    throw new RuntimeException("Item {$linha}: combinação repetida na lista.");
                }
                $chavesVistas[$chave] = true;

                $stmtDup->execute([
                    ':periodo'    => $item['periodo'],
                    ':sala'       => $item['sala'],
                    ':disciplina' => $item['disciplina'],
                    ':professor'  => $item['professor'],
                ]);
                if ($stmtDup->fetchColumn()) {
                    throw new RuntimeException("Item {$linha}: já existe um vínculo cadastrado com esta combinação.");
                }

                $itensValidos[] = $item;
            }

            $pdo->beginTransaction();
            $stmtIns = $pdo->prepare(
                "INSERT INTO sala_disc_prof (ano, periodo, sala, disciplina, professor)
                 VALUES (:ano, :periodo, :sala, :disciplina, :professor)"
            );
            $totalInseridos = 0;
            foreach ($itensValidos as $item) {
                $stmtIns->execute([
                    ':ano'        => $anoVal,
                    ':periodo'    => $item['periodo'],
                    ':sala'       => $item['sala'],
                    ':disciplina' => $item['disciplina'],
                    ':professor'  => $item['professor'],
                ]);
                $totalInseridos++;
            }
            $pdo->commit();

            $_SESSION['flash_sala_disc_prof'] = [
                'tipo'   => 'toast',
                'titulo' => 'Cadastro realizado',
                'texto'  => $totalInseridos === 1
                    ? '1 vínculo inserido com sucesso!'
                    : "{$totalInseridos} vínculos inseridos com sucesso!"
            ];
        } else {
            $periodoId    = (int) ($_POST['periodo'] ?? 0);
            $salaId       = (int) ($_POST['sala'] ?? 0);
            $disciplinaId = (int) ($_POST['disciplina'] ?? 0);
            $professorId  = (int) ($_POST['professor'] ?? 0);

            // Ano: usa o informado (se válido) ou o ano atual como padrão
            $anoVal = (int) ($_POST['ano'] ?? 0);
            if ($anoVal < 2000 || $anoVal > 2100) {
                $anoVal = (int) date('Y');
            }

            if ($periodoId <= 0) {
                throw new RuntimeException('Selecione um período válido.');
            }
            if ($salaId <= 0) {
                throw new RuntimeException('Selecione uma sala válida.');
            }
            if ($disciplinaId <= 0) {
                throw new RuntimeException('Selecione uma disciplina válida.');
            }
            if ($professorId <= 0) {
                throw new RuntimeException('Selecione um professor válido.');
            }

            $chkPeriodo = $pdo->prepare("SELECT id FROM periodos WHERE id = :id LIMIT 1");
            $chkPeriodo->execute([':id' => $periodoId]);
            if (!$chkPeriodo->fetchColumn()) {
                throw new RuntimeException('O período selecionado não existe.');
            }

            $chkSala = $pdo->prepare("SELECT id FROM salas WHERE id = :id LIMIT 1");
            $chkSala->execute([':id' => $salaId]);
            if (!$chkSala->fetchColumn()) {
                throw new RuntimeException('A sala selecionada não existe.');
            }

            $chkDisc = $pdo->prepare("SELECT id FROM disciplinas WHERE id = :id LIMIT 1");
            $chkDisc->execute([':id' => $disciplinaId]);
            if (!$chkDisc->fetchColumn()) {
                throw new RuntimeException('A disciplina selecionada não existe.');
            }

            $chkProf = $pdo->prepare("SELECT id FROM usuarios WHERE id = :id LIMIT 1");
            $chkProf->execute([':id' => $professorId]);
            if (!$chkProf->fetchColumn()) {
                throw new RuntimeException('O professor selecionado não existe.');
            }

            if (!in_array($professorId, $idsProfessoresPermitidos, true)) {
                /* Na edição, mantém o professor que já estava gravado no vínculo */
                $professorMantido = false;
                if ($id > 0) {
                    $chkMantido = $pdo->prepare("SELECT 1 FROM sala_disc_prof WHERE id = :id AND professor = :professor LIMIT 1");
                    $chkMantido->execute([':id' => $id, ':professor' => $professorId]);
                    $professorMantido = (bool) $chkMantido->fetchColumn();
                }
                if (!$professorMantido) {
                    throw new RuntimeException('O professor selecionado não é permitido para este usuário.');
                }
            }

            $pdo->beginTransaction();

            if ($id > 0) {
                $check = $pdo->prepare("SELECT id FROM sala_disc_prof WHERE id = :id LIMIT 1");
                $check->execute([':id' => $id]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Registro não encontrado.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE sala_disc_prof
                        SET periodo = :periodo,
                            sala = :sala,
                            disciplina = :disciplina,
                            professor = :professor
                      WHERE id = :id"
                );
                $stmt->execute([
                    ':periodo'    => $periodoId,
                    ':sala'       => $salaId,
                    ':disciplina' => $disciplinaId,
                    ':professor'  => $professorId,
                    ':id'         => $id
                ]);
                $tituloMsg = 'Alteração salva';
                $textoMsg  = 'Vínculo alterado com sucesso!';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO sala_disc_prof (ano, periodo, sala, disciplina, professor)
                     VALUES (:ano, :periodo, :sala, :disciplina, :professor)"
                );
                $stmt->execute([
                    ':ano'        => $anoVal,
                    ':periodo'    => $periodoId,
                    ':sala'       => $salaId,
                    ':disciplina' => $disciplinaId,
                    ':professor'  => $professorId
                ]);
                $tituloMsg = 'Cadastro realizado';
                $textoMsg  = 'Vínculo inserido com sucesso!';
            }

            $pdo->commit();

            $_SESSION['flash_sala_disc_prof'] = [
                'tipo'   => 'toast',
                'titulo' => $tituloMsg,
                'texto'  => $textoMsg
            ];
        }
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $mensagemErro = $erro->getMessage();
        if ($erro instanceof PDOException) {
            if ($erro->getCode() === '23000' && strpos($mensagemErro, '1451') !== false) {
                $mensagemErro = 'Não é possível excluir este registro pois ele está vinculado a outros lançamentos.';
            } elseif ($erro->getCode() === '23000' && strpos($mensagemErro, '1452') !== false) {
                $mensagemErro = 'Um dos registros relacionados (período, sala, disciplina ou professor) não é válido.';
            } elseif (strpos($mensagemErro, '1062') !== false) {
                $mensagemErro = 'Já existe um vínculo cadastrado com esta combinação.';
            }
        }
        $_SESSION['flash_sala_disc_prof'] = [
            'tipo'   => 'erro',
            'titulo' => 'Erro!',
            'texto'  => $mensagemErro
        ];
    }

    // Mantém busca, período, professor e página atual ao recarregar via PRG (Post/Redirect/Get)
    $queryRedirect = ['pagina' => 'diario/sala_disc_prof'];
    if (!empty($_GET['busca'])) {
        $queryRedirect['busca'] = trim((string) $_GET['busca']);
    }
    if (!empty($_GET['periodo']) && (int) $_GET['periodo'] > 0) {
        $queryRedirect['periodo'] = (int) $_GET['periodo'];
    }
    if (!empty($_GET['professor']) && (int) $_GET['professor'] > 0) {
        $queryRedirect['professor'] = (int) $_GET['professor'];
    }
    if (!empty($_GET['p']) && (int) $_GET['p'] > 1) {
        $queryRedirect['p'] = (int) $_GET['p'];
    }
    $urlDestino = 'blank.php?' . http_build_query($queryRedirect);

    if (!headers_sent()) {
        header('Location: ' . $urlDestino);
        exit;
    }

    echo '<script>window.location.replace(' . json_encode($urlDestino, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ');</script>';
    return;
}

/* ==========================================================================
   CONSULTA, FILTROS E PAGINAÇÃO (4 CARDS POR LINHA, 2 LINHAS = 8 CARDS POR PÁGINA)
   Busca: período, sala (GSTP/série), disciplina (código, nome, área) ou professor.
   Filtros dropdown: período (sdp.periodo) e professor (sdp.professor).
   ========================================================================== */
$por_pagina      = 8;
$pagina_atual    = max(1, (int) ($_GET['p'] ?? 1));
$busca           = trim((string) ($_GET['busca'] ?? ''));
$periodoFiltro   = (int) ($_GET['periodo'] ?? 0);
$professorFiltro = (int) ($_GET['professor'] ?? 0);

$whereClauses = [];
$params       = [];

if ($busca !== '') {
    $likeTerm = '%' . addcslashes($busca, '%_\\') . '%';
    if (ctype_digit($busca)) {
        $whereClauses[] = "(sdp.id = :busca_id OR pe.descricao LIKE :busca_per OR sa.gstp LIKE :busca_gstp OR se.descricao LIKE :busca_serie OR di.codigo LIKE :busca_cod OR di.nome LIKE :busca_nome OR di.area LIKE :busca_area OR us.`{$colunaNomeUsuario}` LIKE :busca_prof)";
        $params[':busca_id']     = (int) $busca;
        $params[':busca_per']    = $likeTerm;
        $params[':busca_gstp']   = $likeTerm;
        $params[':busca_serie']  = $likeTerm;
        $params[':busca_cod']    = $likeTerm;
        $params[':busca_nome']   = $likeTerm;
        $params[':busca_area']   = $likeTerm;
        $params[':busca_prof']   = $likeTerm;
    } else {
        $whereClauses[] = "(pe.descricao LIKE :busca_per OR sa.gstp LIKE :busca_gstp OR se.descricao LIKE :busca_serie OR di.codigo LIKE :busca_cod OR di.nome LIKE :busca_nome OR di.area LIKE :busca_area OR us.`{$colunaNomeUsuario}` LIKE :busca_prof)";
        $params[':busca_per']    = $likeTerm;
        $params[':busca_gstp']   = $likeTerm;
        $params[':busca_serie']  = $likeTerm;
        $params[':busca_cod']    = $likeTerm;
        $params[':busca_nome']   = $likeTerm;
        $params[':busca_area']   = $likeTerm;
        $params[':busca_prof']   = $likeTerm;
    }
}

if ($periodoFiltro > 0) {
    $whereClauses[] = "sdp.periodo = :periodo_filtro";
    $params[':periodo_filtro'] = $periodoFiltro;
}

if ($professorFiltro > 0) {
    $whereClauses[] = "sdp.professor = :professor_filtro";
    $params[':professor_filtro'] = $professorFiltro;
}

$whereSql = $whereClauses ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

$stmtTotal = $pdo->prepare(
    "SELECT COUNT(*)
       FROM sala_disc_prof sdp
  LEFT JOIN periodos pe    ON pe.id = sdp.periodo
  LEFT JOIN salas sa       ON sa.id = sdp.sala
  LEFT JOIN series se      ON se.id = sa.serie
  LEFT JOIN disciplinas di ON di.id = sdp.disciplina
  LEFT JOIN usuarios us    ON us.id = sdp.professor" . $whereSql
);
$stmtTotal->execute($params);
$total_registros = (int) $stmtTotal->fetchColumn();

$total_paginas = max(1, (int) ceil($total_registros / $por_pagina));
$pagina_atual  = min($pagina_atual, $total_paginas);
$offset        = ($pagina_atual - 1) * $por_pagina;

$stmtRegistros = $pdo->prepare(
    "SELECT sdp.id,
            sdp.periodo,
            sdp.sala,
            sdp.disciplina,
            sdp.professor,
            pe.descricao              AS periodo_descricao,
            sa.gstp                   AS sala_gstp,
            sa.turno                  AS sala_turno,
            se.descricao              AS serie_descricao,
            di.codigo                 AS disciplina_codigo,
            di.nome                   AS disciplina_nome,
            di.area                   AS disciplina_area,
            us.`{$colunaNomeUsuario}` AS professor_nome
       FROM sala_disc_prof sdp
  LEFT JOIN periodos pe    ON pe.id = sdp.periodo
  LEFT JOIN salas sa       ON sa.id = sdp.sala
  LEFT JOIN series se      ON se.id = sa.serie
  LEFT JOIN disciplinas di ON di.id = sdp.disciplina
  LEFT JOIN usuarios us    ON us.id = sdp.professor" . $whereSql . "
      ORDER BY pe.id DESC, sa.gstp ASC, di.nome ASC, sdp.id ASC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $chave => $valor) {
    if (in_array($chave, [':busca_id', ':periodo_filtro', ':professor_filtro'], true)) {
        $stmtRegistros->bindValue($chave, (int) $valor, PDO::PARAM_INT);
    } else {
        $stmtRegistros->bindValue($chave, $valor, PDO::PARAM_STR);
    }
}
$stmtRegistros->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmtRegistros->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtRegistros->execute();
$listaRegistros = $stmtRegistros->fetchAll(PDO::FETCH_ASSOC);

/* Opções para os selects do modal e filtros */
$listaPeriodos = $pdo->query(
    "SELECT id, descricao
       FROM periodos
      ORDER BY id DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$listaSalas = $pdo->query(
    "SELECT sa.id,
            sa.gstp,
            sa.turno,
            sa.serie AS serie_id,
            se.descricao AS serie_descricao
       FROM salas sa
  LEFT JOIN series se ON se.id = sa.serie
      ORDER BY sa.gstp ASC, sa.id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

/* Cascata do modal: célula -> série -> sala */
$listaCelulas = $pdo->query(
    "SELECT id, descricao
       FROM celulas
      ORDER BY descricao ASC, id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$listaSeriesCascata = $pdo->query(
    "SELECT id, descricao, celula
       FROM series
      ORDER BY descricao ASC, id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$seriesJson = [];
foreach ($listaSeriesCascata as $serItem) {
    $seriesJson[] = [
        'id'        => (int) $serItem['id'],
        'celula'    => (int) $serItem['celula'],
        'descricao' => trim((string) ($serItem['descricao'] ?? '')) !== ''
            ? trim((string) $serItem['descricao'])
            : ('Série #' . (int) $serItem['id'])
    ];
}

$listaDisciplinas = $pdo->query(
    "SELECT id, codigo, nome, area
       FROM disciplinas
      ORDER BY nome ASC, codigo ASC, id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

/* Professores do modal de cadastro/edição: já carregados acima ($listaProfessores) */

/* Somente usuários que possuem registro em sala_disc_prof, sem repetição de nome */
$listaProfessoresFiltroBruto = $pdo->query(
    "SELECT DISTINCT us.id,
            us.`{$colunaNomeUsuario}` AS nome_usuario
       FROM sala_disc_prof sdp
 INNER JOIN usuarios us ON us.id = sdp.professor
      ORDER BY us.`{$colunaNomeUsuario}` ASC, us.id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$listaProfessoresFiltro = [];
$nomesProfessoresVistos = [];
foreach ($listaProfessoresFiltroBruto as $profItem) {
    $idProfItem = (int) ($profItem['id'] ?? 0);
    if ($idProfItem <= 0) {
        continue;
    }
    $nomeCurto = nomePrimeiroUltimoSalaDiscProf((string) ($profItem['nome_usuario'] ?? ''));
    $rotulo    = $nomeCurto !== '' ? $nomeCurto : ('Usuário #' . $idProfItem);
    $chaveNome = mb_strtolower($rotulo, 'UTF-8');

    if (isset($nomesProfessoresVistos[$chaveNome]) && $idProfItem !== $professorFiltro) {
        continue;
    }
    $nomesProfessoresVistos[$chaveNome] = true;
    $listaProfessoresFiltro[] = [        'id'   => $idProfItem,        'nome' => $rotulo    ];
}

$inicioItem = $total_registros > 0 ? $offset + 1 : 0;
$fimItem    = min($offset + $por_pagina, $total_registros);

/* Monta o link de paginação mantendo busca, período e professor */
$linkPagina = function (int $p) use ($busca, $periodoFiltro, $professorFiltro): string {
    $query = ['pagina' => 'diario/sala_disc_prof', 'p' => $p];
    if ($busca !== '') {
        $query['busca'] = $busca;
    }
    if ($periodoFiltro > 0) {
        $query['periodo'] = $periodoFiltro;
    }
    if ($professorFiltro > 0) {
        $query['professor'] = $professorFiltro;
    }
    return 'blank.php?' . http_build_query($query);
};

$janelaInicio = max(1, $pagina_atual - 2);
$janelaFim    = min($total_paginas, $pagina_atual + 2);

/* Renderiza apenas a grade e a paginação para atualização AJAX sem piscar */
$renderizarGradeSalaDiscProf = function () use (
    $listaRegistros,
    $busca,
    $periodoFiltro,
    $professorFiltro,
    $total_registros,
    $inicioItem,
    $fimItem,
    $pagina_atual,
    $total_paginas,
    $linkPagina,
    $janelaInicio,
    $janelaFim
): void {
    if (empty($listaRegistros)): ?>
      <div class="alunos-vazio">
        <?= ($busca !== '' || $periodoFiltro > 0 || $professorFiltro > 0)
            ? 'Nenhum vínculo encontrado para o filtro informado.'
            : 'Nenhum vínculo cadastrado.' ?>
      </div>
    <?php else: ?>
      <div class="alunos-grid sdp-grid" id="gridSalaDiscProf">
        <?php foreach ($listaRegistros as $item):
            $idItem       = (int) $item['id'];
            $periodoId    = (int) $item['periodo'];
            $salaId       = (int) $item['sala'];
            $disciplinaId = (int) $item['disciplina'];
            $professorId  = (int) $item['professor'];

            $periodoDesc  = trim((string) ($item['periodo_descricao'] ?? ''));
            $periodoLabel = $periodoDesc !== '' ? $periodoDesc : ('Período #' . $periodoId);

            $gstpSala     = trim((string) ($item['sala_gstp'] ?? ''));
            $serieSala    = trim((string) ($item['serie_descricao'] ?? ''));
            $turnoSala    = trim((string) ($item['sala_turno'] ?? ''));
            $salaLabel    = $gstpSala !== ''
                ? ($serieSala !== '' ? ($gstpSala . ' · ' . $serieSala) : $gstpSala)
                : ('Sala #' . $salaId);
            if ($turnoSala !== '') {
                $salaLabel .= ' (' . $turnoSala . ')';
            }

            $discCodigo   = trim((string) ($item['disciplina_codigo'] ?? ''));
            $discNome     = trim((string) ($item['disciplina_nome'] ?? ''));
            $discArea     = trim((string) ($item['disciplina_area'] ?? ''));
            $discTitulo   = $discNome !== '' ? $discNome : ('Disciplina #' . $disciplinaId);
            if ($discCodigo !== '') {
                $discTitulo = $discCodigo . ' - ' . $discTitulo;
            }

            $profCurto    = nomePrimeiroUltimoSalaDiscProf((string) ($item['professor_nome'] ?? ''));
            $profLabel    = $profCurto !== '' ? $profCurto : ('Usuário #' . $professorId);

            $resumoExclusao = $discTitulo . ' · ' . ($gstpSala !== '' ? $gstpSala : ('Sala #' . $salaId)) . ' (' . $profLabel . ')';
        ?>
          <article class="aluno-card sdp-card">
            <div class="sdp-card-topo">
              <span class="sdp-id-badge">Registro: <?= $idItem ?></span>
              <span class="sdp-tag">
                <i class="ti ti-calendar-stats" aria-hidden="true"></i>
                <?= e($periodoLabel) ?>
              </span>
            </div>

            <div class="sdp-corpo">
              <p class="sdp-disciplina"><strong><?= e($discTitulo) ?></strong></p>
              <?php if ($discArea !== ''): ?>
                <p class="sdp-detalhes">Área: <?= e($discArea) ?></p>
              <?php endif; ?>
              <p class="sdp-detalhes">Sala: <?= e($salaLabel) ?></p>
              <p class="sdp-detalhes">Professor: <?= e($profLabel) ?></p>
            </div>

            <div class="aluno-acoes aluno-acoes-base" role="group" aria-label="Ações do vínculo">
              <button type="button" class="aluno-acao-btn"
                      data-acao="alterar"
                      data-id="<?= $idItem ?>"
                      data-periodo="<?= $periodoId ?>"
                      data-sala="<?= $salaId ?>"
                      data-disciplina="<?= $disciplinaId ?>"
                      data-professor="<?= $professorId ?>"
                      title="Alterar vínculo" aria-label="Alterar vínculo">
                <i class="ti ti-pencil" aria-hidden="true"></i>
              </button>
              <button type="button" class="aluno-acao-btn excluir"
                      data-acao="excluir"
                      data-id="<?= $idItem ?>"
                      data-descricao="<?= e($resumoExclusao) ?>"
                      title="Excluir vínculo" aria-label="Excluir vínculo">
                <i class="ti ti-trash" aria-hidden="true"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($total_registros > 0): ?>
      <nav class="paginacao-alunos" aria-label="Paginação de vínculos">
        <span>
          Mostrando <?= $inicioItem ?> a <?= $fimItem ?> de <?= $total_registros ?> registros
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
    <?php endif;
};

/* Resposta AJAX: somente o HTML da grade e da paginação, em JSON */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    ob_start();
    $renderizarGradeSalaDiscProf();
    $htmlGrade = (string) ob_get_clean();

    echo json_encode([
        'sucesso'         => true,
        'html'            => $htmlGrade,
        'total_registros' => $total_registros,
        'pagina_atual'    => $pagina_atual,
        'total_paginas'   => $total_paginas,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$flash = $_SESSION['flash_sala_disc_prof'] ?? null;
unset($_SESSION['flash_sala_disc_prof']);
?>

<link rel="stylesheet" href="<?= e(assetSalaDiscProf('estilos/alunos.css')) ?>">
<link rel="stylesheet" href="<?= e(assetSalaDiscProf('estilos/sala_disc_prof.css')) ?>">

<?php if ($flash): ?>
<div id="flashSalaDiscProfData"
     hidden
     data-tipo="<?= e($flash['tipo'] ?? '') ?>"
     data-titulo="<?= e($flash['titulo'] ?? '') ?>"
     data-texto="<?= e($flash['texto'] ?? '') ?>"></div>
<?php endif; ?>

<!-- Caminho (Breadcrumb) -->
<nav class="prisma-caminho-bar" aria-label="Caminho de navegação">
  <a href="blank.php?pagina=dashboard">Início</a>
  <span class="sep">/</span>
  <span class="item">diario</span>
  <span class="sep">/</span>
  <span class="atual">Salas x Disciplinas x Professor</span>
</nav>

<section class="card alunos-card">
  <!-- Título, busca, filtros de período e professor e botão Novo na mesma linha -->
  <div class="sdp-toolbar">
    <div class="sdp-toolbar-titulo">
      <div class="card-title">Salas x Disciplinas x Professor</div>
      <div class="card-note">Vinculação de período, sala, disciplina e professor</div>
    </div>

    <div class="sdp-toolbar-controles">
      <form method="get" action="blank.php" class="sdp-busca-form" id="formFiltroSalaDiscProf" role="search">
        <input type="hidden" name="pagina" value="diario/sala_disc_prof">

        <label class="sdp-busca-campo">
          <i class="ti ti-search" aria-hidden="true"></i>
          <input type="text" id="campoBuscaSalaDiscProf" name="busca" value="<?= e($busca) ?>"
                 placeholder="Buscar por sala, disciplina, área ou professor..." aria-label="Buscar vínculo por sala, disciplina, área ou professor">
        </label>

        <label class="sdp-select-campo">
          <i class="ti ti-calendar-stats" aria-hidden="true"></i>
          <select name="periodo" id="selectPeriodoFiltroSalaDiscProf" aria-label="Filtrar vínculos por período">
            <option value="">Todos os períodos</option>
            <?php foreach ($listaPeriodos as $perOp):
                $idPerOp   = (int) $perOp['id'];
                $descPerOp = trim((string) ($perOp['descricao'] ?? ''));
            ?>
              <option value="<?= $idPerOp ?>" <?= $idPerOp === $periodoFiltro ? 'selected' : '' ?>>
                <?= e($descPerOp !== '' ? $descPerOp : ('Período #' . $idPerOp)) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="sdp-select-campo">
          <i class="ti ti-user" aria-hidden="true"></i>
          <select name="professor" id="selectProfessorFiltroSalaDiscProf" aria-label="Filtrar vínculos por professor">
            <option value="">Todos os professores</option>
            <?php foreach ($listaProfessoresFiltro as $profOp):
                $idProfOp   = (int) $profOp['id'];
                $nomeProfOp = (string) $profOp['nome'];
            ?>
              <option value="<?= $idProfOp ?>" <?= $idProfOp === $professorFiltro ? 'selected' : '' ?>>
                <?= e($nomeProfOp) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <?php if ($busca !== '' || $periodoFiltro > 0 || $professorFiltro > 0): ?>
          <a class="btn-ghost alunos-limpar" href="blank.php?pagina=diario/sala_disc_prof">Limpar</a>
        <?php endif; ?>
      </form>

      <button type="button" class="btn-primary" id="btnNovoSalaDiscProf">
        <i class="ti ti-plus" aria-hidden="true"></i>Novo vínculo
      </button>
    </div>
  </div>

  <div id="areaResultadosSalaDiscProf">
    <?php $renderizarGradeSalaDiscProf(); ?>
  </div>
</section>

<!-- Formulário oculto para exclusão -->
<form method="post" id="formExcluirSalaDiscProf" hidden>
  <input type="hidden" name="acao_sala_disc_prof" value="excluir">
  <input type="hidden" name="id" id="campoExcluirSalaDiscProfId" value="0">
</form>

<!-- Modal de inserção / alteração de vínculo -->
<div class="aluno-overlay" id="modalSalaDiscProf" role="dialog" aria-modal="true" aria-labelledby="modalSalaDiscProfTitulo" hidden>
  <div class="aluno-dialog" tabindex="-1">
    <form method="post" id="formSalaDiscProf" novalidate>
      <input type="hidden" name="acao_sala_disc_prof" id="campoAcaoSalaDiscProf" value="inserir">
      <input type="hidden" name="id" id="campoIdSalaDiscProf" value="0">

      <div class="aluno-head">
        <h3>
          <i class="ti ti-link" aria-hidden="true"></i>
          <span id="modalSalaDiscProfTitulo">Novo vínculo</span>
        </h3>
        <button type="button" class="aluno-fechar" data-fechar aria-label="Fechar">
          <i class="ti ti-x" aria-hidden="true"></i>
        </button>
      </div>

      <div class="aluno-body">
        <div class="aluno-campo">
          <label for="selectPeriodoSalaDiscProf">Período *</label>
          <select class="aluno-input" id="selectPeriodoSalaDiscProf" name="periodo">
            <option value="">Selecione um período...</option>
            <?php foreach ($listaPeriodos as $perForm):
                $idPerForm   = (int) $perForm['id'];
                $descPerForm = trim((string) ($perForm['descricao'] ?? ''));
            ?>
              <option value="<?= $idPerForm ?>">
                <?= e($descPerForm !== '' ? $descPerForm : ('Período #' . $idPerForm)) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- Célula (somente filtro: não é gravada) -->
        <div class="aluno-campo">
          <label for="selectCelulaSalaDiscProf">Célula *</label>
          <select class="aluno-input" id="selectCelulaSalaDiscProf">
            <option value="">Selecione uma célula...</option>
            <?php foreach ($listaCelulas as $celForm):
                $idCelForm   = (int) $celForm['id'];
                $descCelForm = trim((string) ($celForm['descricao'] ?? ''));
            ?>
              <option value="<?= $idCelForm ?>"><?= e($descCelForm !== '' ? $descCelForm : ('Célula #' . $idCelForm)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- Série (preenchida pelo JS com as séries da célula escolhida; não é gravada) -->
        <div class="aluno-campo">
          <label for="selectSerieSalaDiscProf">Série *</label>
          <select class="aluno-input" id="selectSerieSalaDiscProf" disabled>
            <option value="">Selecione a célula primeiro...</option>
          </select>
          <div id="dadosSeriesSalaDiscProf" hidden data-series="<?= e(json_encode($seriesJson, JSON_UNESCAPED_UNICODE)) ?>"></div>
        </div>

        <!-- Sala: UM único dropdown; uma sala por linha, com checkbox na frente; só as salas da série escolhida -->
        <div class="aluno-campo" id="campoSala">
          <label id="rotuloSala">Sala *</label>
          <input type="hidden" name="sala" id="selectSalaSalaDiscProf" value="">
          <div class="sdp-multi" id="multiSalas">
            <button type="button" class="aluno-input sdp-multi-btn" id="btnSalasDropdown" disabled
                    aria-haspopup="true" aria-expanded="false" aria-labelledby="rotuloSala resumoSalas">
              <span class="aluno-input sdp-multi-resumo is-vazio" id="resumoSalas">Selecione a série primeiro...</span>
              <i class="ti ti-chevron-down" aria-hidden="true"></i>
            </button>

            <div class="sdp-multi-painel" id="painelSalas" hidden>
              <div class="sdp-salas-lista" id="listaSalasLote" role="group" aria-label="Salas da série">
                <?php foreach ($listaSalas as $salaForm):
                    $idSalaForm   = (int) $salaForm['id'];
                    $serieSalaId  = (int) ($salaForm['serie_id'] ?? 0);
                    $gstpSalaForm = trim((string) ($salaForm['gstp'] ?? ''));
                    $serieSalaF   = trim((string) ($salaForm['serie_descricao'] ?? ''));
                    $turnoSalaF   = trim((string) ($salaForm['turno'] ?? ''));
                    $nomeSala     = $gstpSalaForm !== '' ? $gstpSalaForm : ('Sala #' . $idSalaForm);
                    $rotuloSala   = $nomeSala
                        . ($serieSalaF !== '' ? (' · ' . $serieSalaF) : '')
                        . ($turnoSalaF !== '' ? (' (' . $turnoSalaF . ')') : '');
                ?>
                  <div class="aluno-input sdp-sala-op" hidden data-serie="<?= $serieSalaId ?>">
                    <input type="checkbox" class="chk-sala-lote"
                           value="<?= $idSalaForm ?>"
                           data-gstp="<?= e($gstpSalaForm) ?>"
                           data-rotulo="<?= e($rotuloSala) ?>"
                           aria-label="<?= e($rotuloSala) ?>">
                    <span class="sdp-sala-gstp"><?= e($nomeSala) ?></span>
                    <?php if ($turnoSalaF !== ''): ?>
                      <span class="sdp-sala-turno"><?= e($turnoSalaF) ?></span>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
              <div class="sdp-salas-vazio" id="salasVazioSalaDiscProf" hidden>Nenhuma sala cadastrada para esta série.</div>
            </div>
          </div>
        </div>

        <div class="aluno-campo">
          <label for="selectDisciplinaSalaDiscProf">Disciplina *</label>
          <select class="aluno-input" id="selectDisciplinaSalaDiscProf" name="disciplina">
            <option value="">Selecione uma disciplina...</option>
            <?php foreach ($listaDisciplinas as $discForm):
                $idDiscForm   = (int) $discForm['id'];
                $codDiscForm  = trim((string) ($discForm['codigo'] ?? ''));
                $nomeDiscForm = trim((string) ($discForm['nome'] ?? ''));
                $areaDiscForm = trim((string) ($discForm['area'] ?? ''));
                $rotuloDisc   = ($codDiscForm !== '' ? ($codDiscForm . ' - ') : '')
                    . ($nomeDiscForm !== '' ? $nomeDiscForm : ('Disciplina #' . $idDiscForm))
                    . ($areaDiscForm !== '' ? (' · ' . $areaDiscForm) : '');
            ?>
              <option value="<?= $idDiscForm ?>" data-codigo="<?= e($codDiscForm) ?>"><?= e($rotuloDisc) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="aluno-campo">
          <label for="selectProfessorSalaDiscProf">Professor *</label>
          <select class="aluno-input" id="selectProfessorSalaDiscProf" name="professor">
            <option value="">Selecione um professor...</option>
            <?php foreach ($listaProfessores as $profForm):
                $idProfForm   = (int) $profForm['id'];
                $nomeProfForm = nomePrimeiroUltimoSalaDiscProf((string) ($profForm['nome_usuario'] ?? ''));
                $rotuloProf   = $nomeProfForm !== '' ? $nomeProfForm : ('Usuário #' . $idProfForm);
                $codProfForm  = trim((string) ($profForm['codigo_usuario'] ?? ''));
                if ($codProfForm === '') {
                    $codProfForm = (string) $idProfForm;
                }
            ?>
              <option value="<?= $idProfForm ?>" data-codigo="<?= e($codProfForm) ?>"><?= e($rotuloProf) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- Lista temporária (somente ao cadastrar): vários vínculos gravados de uma só vez -->
        <div class="sdp-lote-acoes" id="blocoAdicionarLote">
          <button type="button" class="btn-ghost" id="btnAdicionarLista">
            <i class="ti ti-playlist-add" aria-hidden="true"></i>Adicionar à lista
          </button>
        </div>

        <div class="sdp-lote" id="blocoListaLote">
          <div class="sdp-lote-vazio" id="listaLoteVazia">
            Preencha os campos acima e clique em “Adicionar à lista” antes de gravar.
          </div>
          <div class="sdp-lote-cab" id="cabLote" hidden></div>
          <div class="sdp-lote-lista" id="listaLote" aria-live="polite"></div>
        </div>
        <input type="hidden" name="itens_lote" id="campoItensLote" value="[]">

        <span class="sdp-ajuda">O ID é gerado automaticamente.</span>
      </div>

      <div class="aluno-foot">
        <button type="button" class="btn-ghost" data-fechar>Cancelar</button>
        <button type="submit" class="btn-primary" id="btnGravarSalaDiscProf">
          <i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar
        </button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(assetSalaDiscProf('scripts/sala_disc_prof.js')) ?>"></script>