<?php
/**
 * PRISMA - Processamento AJAX da Importação de Notas (TXT)
 * Caminho: /prisma/paginas/diario/importar_notas_acao.php
 * Tabelas: usuarios, funcoes, sala_disc_prof, salas, alunos, alunos_sala, notas
 */

ob_start();
ini_set('display_errors', '0');
error_reporting(E_ALL);
set_time_limit(120);

register_shutdown_function(function () {
    $erro = error_get_last();
    if ($erro && in_array($erro['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'sucesso'     => false,
            'mensagem'    => 'Erro fatal no PHP ao processar a importação.',
            'diagnostico' => [
                'detalhe_tecnico' => $erro['message'] . "\nArquivo: " . basename($erro['file']) . ' (linha ' . $erro['line'] . ')'
            ]
        ], JSON_UNESCAPED_UNICODE);
    }
});

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function resposta_json(array $dados): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

function importarAcaoIdUsuarioLogado(): int
{
    foreach (['id', 'usuario_id', 'id_usuario', 'user_id', 'usuario_logado_id', 'uid', 'prof_id', 'professor_id'] as $chave) {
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

function importarAcaoColunasFuncao(PDO $pdo): array
{
    $colunas = [];
    try {
        $stmt = $pdo->query("DESCRIBE funcoes");
        if ($stmt) {
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
                $campo = (string) ($col['Field'] ?? '');
                $tipo  = strtolower((string) ($col['Type'] ?? ''));
                if ($campo !== '' && strtolower($campo) !== 'id' && (strpos($tipo, 'char') !== false || strpos($tipo, 'text') !== false)) {
                    $colunas[] = $campo;
                }
            }
        }
    } catch (Throwable $e) {
        // Ignora
    }
    return $colunas;
}

function normalizar_texto(string $texto): string
{
    $texto = str_replace("\xC2\xA0", ' ', $texto);
    $texto = preg_replace('/\s+/u', ' ', trim($texto));
    $texto = mb_strtoupper($texto, 'UTF-8');

    $com_acento = ['Á','À','Â','Ã','Ä','É','È','Ê','Ë','Í','Ì','Î','Ï','Ó','Ò','Ô','Õ','Ö','Ú','Ù','Û','Ü','Ç','Ñ'];
    $sem_acento = ['A','A','A','A','A','E','E','E','E','I','I','I','I','O','O','O','O','O','U','U','U','U','C','N'];

    return str_replace($com_acento, $sem_acento, $texto);
}

function item_diagnostico(int $linha, $id, string $nome, $nota, string $motivo = ''): array
{
    return [
        'linha'  => $linha,
        'id'     => $id,
        'nome'   => $nome,
        'nota'   => $nota,
        'motivo' => $motivo
    ];
}

try {
    if (!isset($pdo)) {
        if (file_exists(__DIR__ . '/../../includes/conexao.php')) {
            require_once __DIR__ . '/../../includes/conexao.php';
        } elseif (file_exists('includes/conexao.php')) {
            require_once 'includes/conexao.php';
        }
    }

    $usuario_logado_id = importarAcaoIdUsuarioLogado();

    if (!isset($pdo) || $usuario_logado_id <= 0) {
        throw new Exception("Sessão expirada ou conexão com o banco de dados indisponível.");
    }

    $colunasFuncao = importarAcaoColunasFuncao($pdo);
    $exprFuncao    = 'NULL';
    if (!empty($colunasFuncao)) {
        $partes = array_map(function ($c) {
            return 'COALESCE(CAST(f.`' . str_replace('`', '', $c) . '` AS CHAR), \'\')';
        }, $colunasFuncao);
        $exprFuncao = 'TRIM(CONCAT_WS(\' \', ' . implode(', ', $partes) . '))';
    }

    $stmt_usr = $pdo->prepare("
        SELECT u.id,
               {$exprFuncao} AS funcao_texto
          FROM usuarios u
     LEFT JOIN funcoes f ON f.id = u.cargo
         WHERE u.id = :uid
         LIMIT 1
    ");
    $stmt_usr->execute([':uid' => $usuario_logado_id]);
    $dados_usuario_log = $stmt_usr->fetch(PDO::FETCH_ASSOC);

    if (!$dados_usuario_log) {
        throw new Exception("Usuário logado não encontrado no sistema.");
    }

    $descFuncao      = mb_strtolower(trim((string) ($dados_usuario_log['funcao_texto'] ?? '')), 'UTF-8');
    $usuario_eh_prof = ($descFuncao !== '' && mb_strpos($descFuncao, 'professor') !== false);

    $professor_alvo_id = $usuario_eh_prof
        ? (int) $dados_usuario_log['id']
        : max(0, (int) ($_POST['filtro_usuario'] ?? 0));

    $sala_disc_selecionada = max(0, (int) ($_POST['filtro_sala_id'] ?? 0));
    $ano_selecionado       = max(0, (int) ($_POST['filtro_ano'] ?? date('Y')));
    if ($ano_selecionado <= 0) {
        $ano_selecionado = (int) date('Y');
    }

    if ($sala_disc_selecionada <= 0) {
        throw new Exception("Parâmetro de sala específico inválido. Selecione a sala no filtro.");
    }

    if (!isset($_FILES['arquivo_txt'])) {
        throw new Exception("Nenhum arquivo foi recebido pelo servidor.");
    }

    $codigos_upload = [
        UPLOAD_ERR_INI_SIZE   => 'O arquivo excede o limite upload_max_filesize do PHP.',
        UPLOAD_ERR_FORM_SIZE  => 'O arquivo excede o limite do formulário.',
        UPLOAD_ERR_PARTIAL    => 'O arquivo foi enviado apenas parcialmente.',
        UPLOAD_ERR_NO_FILE    => 'Nenhum arquivo foi selecionado.',
        UPLOAD_ERR_NO_TMP_DIR => 'Pasta temporária do servidor não encontrada.',
        UPLOAD_ERR_CANT_WRITE => 'Falha ao gravar o arquivo no servidor.',
        UPLOAD_ERR_EXTENSION  => 'Uma extensão do PHP bloqueou o envio.'
    ];
    $codigo_upload = $_FILES['arquivo_txt']['error'];
    if ($codigo_upload !== UPLOAD_ERR_OK) {
        throw new Exception($codigos_upload[$codigo_upload] ?? "Falha no envio do arquivo (código {$codigo_upload}).");
    }

    $nome_original = $_FILES['arquivo_txt']['name'];
    if (strtolower(pathinfo($nome_original, PATHINFO_EXTENSION)) !== 'txt') {
        throw new Exception("Formato inválido. Envie um arquivo .txt separado por tabulação.");
    }

    $conteudo = file_get_contents($_FILES['arquivo_txt']['tmp_name']);
    if ($conteudo === false || trim($conteudo) === '') {
        throw new Exception("O arquivo TXT está vazio.");
    }

    $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);
    if (!mb_check_encoding($conteudo, 'UTF-8')) {
        $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'Windows-1252');
    }

    $linhas = preg_split('/\r\n|\r|\n/', $conteudo);
    $linhas = array_values(array_filter($linhas, static function ($l) {
        return trim($l) !== '';
    }));

    if (count($linhas) < 2) {
        throw new Exception("O arquivo TXT precisa ter o cabeçalho na primeira linha e pelo menos uma linha de dados.");
    }

    $cabecalho_bruto = $linhas[0];
    if (strpos($cabecalho_bruto, "\t") === false) {
        throw new Exception("As colunas não estão separadas por tabulação. Salve o arquivo como 'Texto (separado por tabulações)'.");
    }

    $cabecalho    = array_map('normalizar_texto', explode("\t", $cabecalho_bruto));
    $indice_aluno = array_search('ALUNO', $cabecalho, true);
    $indice_nome  = array_search('NOME', $cabecalho, true);
    $indice_media = array_search('MEDIA', $cabecalho, true);

    if ($indice_aluno === false || $indice_media === false) {
        throw new Exception(
            "As colunas obrigatórias ALUNO e MÉDIA não foram encontradas no cabeçalho. Colunas lidas: "
            . implode(' | ', array_map('trim', explode("\t", $cabecalho_bruto)))
        );
    }

    if ($professor_alvo_id > 0) {
        $stmt_detalhes_sala = $pdo->prepare("
            SELECT sdp.id, sdp.sala AS sala_fk
              FROM sala_disc_prof sdp
        INNER JOIN salas s ON s.id = sdp.sala
             WHERE sdp.id = :sdp_id
               AND sdp.professor = :prof_id
             LIMIT 1
        ");
        $stmt_detalhes_sala->execute([
            ':sdp_id'  => $sala_disc_selecionada,
            ':prof_id' => $professor_alvo_id
        ]);
    } else {
        $stmt_detalhes_sala = $pdo->prepare("
            SELECT sdp.id, sdp.sala AS sala_fk
              FROM sala_disc_prof sdp
        INNER JOIN salas s ON s.id = sdp.sala
             WHERE sdp.id = :sdp_id
             LIMIT 1
        ");
        $stmt_detalhes_sala->execute([':sdp_id' => $sala_disc_selecionada]);
    }

    $vinculo_sala = $stmt_detalhes_sala->fetch(PDO::FETCH_ASSOC);
    if (!$vinculo_sala) {
        throw new Exception("Vínculo da sala selecionada não foi localizado ou não pertence ao professor informado.");
    }
    $sala_fk_real = (int) $vinculo_sala['sala_fk'];

    $stmt_alunos_ano = $pdo->prepare("
        SELECT DISTINCT a.id, a.nome
          FROM alunos a
    INNER JOIN alunos_sala als ON a.id = als.Aluno
         WHERE als.Sala = :sala_id
           AND als.Ano = :ano
      ORDER BY a.nome ASC
    ");
    $stmt_alunos_ano->execute([
        ':sala_id' => $sala_fk_real,
        ':ano'     => $ano_selecionado
    ]);
    $alunos_db = $stmt_alunos_ano->fetchAll(PDO::FETCH_ASSOC);

    if (empty($alunos_db)) {
        $stmt_alunos_sala = $pdo->prepare("
            SELECT DISTINCT a.id, a.nome
              FROM alunos a
        INNER JOIN alunos_sala als ON a.id = als.Aluno
             WHERE als.Sala = :sala_id
          ORDER BY a.nome ASC
        ");
        $stmt_alunos_sala->execute([':sala_id' => $sala_fk_real]);
        $alunos_db = $stmt_alunos_sala->fetchAll(PDO::FETCH_ASSOC);
    }

    $mapa_ids = [];
    foreach ($alunos_db as $al) {
        $mapa_ids[(int) $al['id']] = (string) $al['nome'];
    }

    if (count($mapa_ids) === 0) {
        throw new Exception("Nenhum aluno está vinculado a esta sala (tabela alunos_sala).");
    }

    $stmt_buscar = $pdo->prepare("
        SELECT id, nota
          FROM notas
         WHERE sala = :sala_sdp_id
           AND aluno = :aluno_id
           AND ano = :ano
         ORDER BY id DESC
         LIMIT 1
    ");

    $stmt_atualizar = $pdo->prepare("
        UPDATE notas
           SET nota = :nota,
               data_atualizacao = CURRENT_TIMESTAMP
         WHERE id = :id
    ");

    $stmt_inserir = $pdo->prepare("
        INSERT INTO notas (sala, aluno, nota, ano, data_atualizacao)
        VALUES (:sala_sdp_id, :aluno_id, :nota, :ano, CURRENT_TIMESTAMP)
    ");

    $pdo->beginTransaction();

    $importados      = [];
    $ja_existentes   = [];
    $nao_vinculados  = [];
    $notas_invalidas = [];
    $sem_nota        = [];
    $total_dados     = 0;

    $totalLinhas = count($linhas);
    for ($i = 1; $i < $totalLinhas; $i++) {
        $numero_linha  = $i + 1;
        $colunas       = explode("\t", $linhas[$i]);
        $id_planilha   = trim($colunas[$indice_aluno] ?? '');
        $nome_arquivo  = $indice_nome !== false ? trim($colunas[$indice_nome] ?? '') : '';
        $nota_planilha = trim($colunas[$indice_media] ?? '');

        if ($id_planilha === '' && $nome_arquivo === '' && $nota_planilha === '') {
            continue;
        }
        $total_dados++;

        $id_aluno = ctype_digit($id_planilha) ? (int) $id_planilha : 0;
        $nome_exibicao = ($id_aluno > 0 && isset($mapa_ids[$id_aluno]))
            ? $mapa_ids[$id_aluno]
            : ($nome_arquivo !== '' ? $nome_arquivo : '(sem nome)');

        if ($nota_planilha === '') {
            $sem_nota[] = item_diagnostico($numero_linha, $id_planilha, $nome_exibicao, '', 'Coluna MÉDIA vazia');
            continue;
        }

        if ($id_aluno <= 0 || !isset($mapa_ids[$id_aluno])) {
            $nao_vinculados[] = item_diagnostico($numero_linha, $id_planilha, $nome_exibicao, $nota_planilha, 'Aluno não vinculado a esta sala');
            continue;
        }

        $nota_limpa = str_replace(',', '.', $nota_planilha);
        if (!is_numeric($nota_limpa)) {
            $notas_invalidas[] = item_diagnostico($numero_linha, $id_aluno, $nome_exibicao, $nota_planilha, 'Valor de nota não numérico');
            continue;
        }

        $nota_float = (float) $nota_limpa;
        if ($nota_float < 0.0 || $nota_float > 10.0) {
            $notas_invalidas[] = item_diagnostico($numero_linha, $id_aluno, $nome_exibicao, $nota_planilha, 'Nota fora da faixa permitida (0 a 10)');
            continue;
        }

        $nota_decimal = number_format($nota_float, 2, '.', '');

        $stmt_buscar->execute([
            ':sala_sdp_id' => $sala_disc_selecionada,
            ':aluno_id'    => $id_aluno,
            ':ano'         => $ano_selecionado
        ]);
        $registro_existente = $stmt_buscar->fetch(PDO::FETCH_ASSOC);

        if ($registro_existente !== false) {
            $nota_atual_banco = $registro_existente['nota'] !== null
                ? number_format((float) $registro_existente['nota'], 2, '.', '')
                : null;

            if ($nota_atual_banco === $nota_decimal) {
                $ja_existentes[] = item_diagnostico(
                    $numero_linha,
                    $id_aluno,
                    $nome_exibicao,
                    $nota_decimal,
                    'Esta nota já está lançada para este aluno e ano'
                );
                continue;
            }

            $stmt_atualizar->execute([
                ':nota' => $nota_decimal,
                ':id'   => (int) $registro_existente['id']
            ]);
        } else {
            $stmt_inserir->execute([
                ':sala_sdp_id' => $sala_disc_selecionada,
                ':aluno_id'    => $id_aluno,
                ':nota'        => $nota_decimal,
                ':ano'         => $ano_selecionado
            ]);
        }

        $importados[] = item_diagnostico($numero_linha, $id_aluno, $nome_exibicao, $nota_decimal, 'Importada');
    }

    $pdo->commit();

    $total_importados     = count($importados);
    $total_nao_importados = count($ja_existentes) + count($nao_vinculados) + count($notas_invalidas) + count($sem_nota);

    $diagnostico = [
        'cabecalho_lido'       => array_map('trim', explode("\t", $cabecalho_bruto)),
        'linhas_de_dados'      => $total_dados,
        'alunos_na_sala'       => count($mapa_ids),
        'total_importados'     => $total_importados,
        'total_nao_importados' => $total_nao_importados,
        'importados'           => $importados,
        'ja_existentes'        => $ja_existentes,
        'nao_vinculados'       => $nao_vinculados,
        'notas_invalidas'      => $notas_invalidas,
        'sem_nota'             => $sem_nota
    ];

    if ($total_importados === 0) {
        resposta_json([
            'sucesso'     => false,
            'mensagem'    => 'Nenhuma nota nova foi importada. Confira os detalhes abaixo.',
            'diagnostico' => $diagnostico
        ]);
    }

    $msg_sucesso = $total_nao_importados === 0
        ? "Todas as {$total_importados} nota(s) foram importadas com sucesso!"
        : "Foram importadas {$total_importados} nota(s) e {$total_nao_importados} linha(s) não foram importadas.";

    resposta_json([
        'sucesso'     => true,
        'mensagem'    => $msg_sucesso,
        'diagnostico' => $diagnostico
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    resposta_json([
        'sucesso'     => false,
        'mensagem'    => $e->getMessage(),
        'diagnostico' => [
            'detalhe_tecnico' => get_class($e) . ': ' . $e->getMessage() . "\nArquivo: " . basename($e->getFile()) . ' (linha ' . $e->getLine() . ')'
        ]
    ]);
}