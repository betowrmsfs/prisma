<?php
/**
 * PRISMA - Apoio à consulta dos dados do aluno (seções, tabelas e colunas)
 * Local: /prisma/includes/alunos_dados.php
 * Usado por: paginas/administracao/dados_aluno.php e paginas/administracao/ver_documento.php
 *
 * Regras:
 * - Nomes de tabela e coluna são comparados sem acento, sem maiúsculas e sem "_",
 *   então alunoId, aluno_id e ALUNOID são tratados como o mesmo campo.
 * - Colunas de identificação (id, alunoId, xxxId) nunca são exibidas.
 * - Colunas listadas em 'fk' são substituídas pelo nome vindo da tabela relacionada.
 * - Colunas listadas em 'arquivo' viram o botão "Visualizar documento".
 */

/** Seções de dados do aluno (chave = seção usada na URL e nos ícones) */
function alunos_secoes(): array
{
    return [
        'documentos' => [
            'titulo'  => 'Documentos',
            'tabelas' => ['documentos'],
            'arquivo' => ['caminho', 'arquivo', 'path', 'caminhoarquivo', 'url'],
            'fk'      => [],
        ],
        'filiacao' => [
            'titulo'  => 'Filiação',
            'tabelas' => ['filiacao'],
            'arquivo' => [],
            'fk'      => [
                'representanteid' => ['tabelas' => ['responsaveis'], 'coluna' => ['nome']],
            ],
        ],
        'saude' => [
            'titulo'  => 'Saúde',
            'tabelas' => ['saude'],
            'arquivo' => [],
            'fk'      => [],
        ],
        'enderecos' => [
            'titulo'  => 'Endereço',
            'tabelas' => ['enderecos', 'endereco'],
            'arquivo' => [],
            'fk'      => [],
        ],
        'geral' => [
            'titulo'  => 'Geral',
            'tabelas' => ['geral'],
            'arquivo' => [],
            'fk'      => [],
        ],
    ];
}

/** Normaliza um nome: sem acento, minúsculo e só letras e números */
function alunos_normalizar(string $texto): string
{
    $texto = mb_strtolower(trim($texto), 'UTF-8');
    $texto = strtr($texto, [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n',
    ]);
    return preg_replace('/[^a-z0-9]/', '', $texto);
}

/** Crase para identificadores SQL (tabela, coluna, alias) */
function alunos_crase(string $identificador): string
{
    return '`' . str_replace('`', '``', $identificador) . '`';
}

/** Tabelas do banco: nome normalizado => nome real */
function alunos_mapa_tabelas(PDO $pdo): array
{
    static $mapa = null;
    if ($mapa === null) {
        $mapa = [];
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $nome) {
            $mapa[alunos_normalizar((string) $nome)] = (string) $nome;
        }
    }
    return $mapa;
}

/** Encontra o nome real da primeira tabela candidata que existir */
function alunos_resolver_tabela(PDO $pdo, array $candidatas): ?string
{
    $mapa = alunos_mapa_tabelas($pdo);
    foreach ($candidatas as $candidata) {
        $normalizado = alunos_normalizar($candidata);
        if (isset($mapa[$normalizado])) {
            return $mapa[$normalizado];
        }
    }
    return null;
}

/** Colunas de uma tabela: nome normalizado => nome real */
function alunos_mapa_colunas(PDO $pdo, string $tabela): array
{
    $stmt = $pdo->query('SHOW COLUMNS FROM ' . alunos_crase($tabela));
    $mapa = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $nome) {
        $mapa[alunos_normalizar((string) $nome)] = (string) $nome;
    }
    return $mapa;
}

/** Encontra o nome real da primeira coluna candidata que existir */
function alunos_primeira_coluna(array $mapa, array $candidatas): ?string
{
    foreach ($candidatas as $candidata) {
        $normalizado = alunos_normalizar($candidata);
        if (isset($mapa[$normalizado])) {
            return $mapa[$normalizado];
        }
    }
    return null;
}

/** Indica se a coluna é identificador (id, alunoId, xxxId ou xxx_id) */
function alunos_e_identificador(string $coluna): bool
{
    return (bool) preg_match('/(^[iI]d|[a-z0-9]Id|_id)$/', $coluna);
}

/** Rótulo legível: "dataNascimento" -> "Data nascimento" */
function alunos_rotulo(string $coluna): string
{
    $texto = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', $coluna);
    $texto = str_replace('_', ' ', $texto);
    $texto = trim(preg_replace('/\s+/', ' ', $texto));
    return mb_strtoupper(mb_substr($texto, 0, 1, 'UTF-8'), 'UTF-8')
         . mb_strtolower(mb_substr($texto, 1, null, 'UTF-8'), 'UTF-8');
}

/** Texto seguro para exibição: trata nulo, vazio e codificação diferente de UTF-8 */
function alunos_texto($valor): string
{
    if ($valor === null || $valor === '') {
        return '—';
    }
    $texto = (string) $valor;
    if (!mb_check_encoding($texto, 'UTF-8')) {
        $texto = mb_convert_encoding($texto, 'UTF-8', 'ISO-8859-1');
    }
    return $texto;
}

/**
 * Carrega os registros de uma seção vinculados ao aluno.
 * Retorna ['tabela' => string, 'registros' => array de ['campos' => array]]
 * Cada campo: ['rotulo' => string, 'tipo' => 'texto'|'arquivo', 'valor' => string, 'url' => ?string]
 * Lança RuntimeException com mensagem amigável quando a estrutura não é encontrada.
 */
function alunos_carregar_secao(PDO $pdo, string $chave, int $alunoId): array
{
    $secoes = alunos_secoes();
    if (!isset($secoes[$chave])) {
        throw new RuntimeException('Seção inválida.');
    }
    $cfg = $secoes[$chave];

    $tabela = alunos_resolver_tabela($pdo, $cfg['tabelas']);
    if ($tabela === null) {
        error_log('PRISMA alunos_dados: tabela não encontrada para a seção ' . $chave);
        throw new RuntimeException('A tabela desta seção não foi encontrada no banco de dados.');
    }

    $colunas  = alunos_mapa_colunas($pdo, $tabela);
    $colAluno = alunos_primeira_coluna($colunas, ['alunoId']);
    $colId    = alunos_primeira_coluna($colunas, ['id']);

    if ($colAluno === null || $colId === null) {
        error_log('PRISMA alunos_dados: tabela ' . $tabela . ' sem coluna alunoId ou id');
        throw new RuntimeException('A tabela desta seção não possui as colunas alunoId e id.');
    }

    $colArquivo = alunos_primeira_coluna($colunas, $cfg['arquivo']);

    // Subconsultas para as chaves estrangeiras (ex.: representanteId -> responsaveis.nome)
    $subconsultas = [];
    $aliasFk      = [];
    foreach ($cfg['fk'] as $nomeNormalizado => $regra) {
        if (!isset($colunas[$nomeNormalizado])) {
            continue;
        }
        $colFk  = $colunas[$nomeNormalizado];
        $tabFk  = alunos_resolver_tabela($pdo, $regra['tabelas']);
        if ($tabFk === null) {
            error_log('PRISMA alunos_dados: tabela relacionada não encontrada para ' . $colFk);
            continue;
        }
        $colsFk     = alunos_mapa_colunas($pdo, $tabFk);
        $colExibe   = alunos_primeira_coluna($colsFk, $regra['coluna']);
        $colChaveFk = alunos_primeira_coluna($colsFk, ['id']);
        if ($colExibe === null || $colChaveFk === null) {
            error_log('PRISMA alunos_dados: colunas de exibição/id ausentes em ' . $tabFk);
            continue;
        }

        $alias = '__fk_' . $nomeNormalizado;
        $subconsultas[] = '(SELECT r.' . alunos_crase($colExibe)
                        . ' FROM ' . alunos_crase($tabFk) . ' r'
                        . ' WHERE r.' . alunos_crase($colChaveFk) . ' = t.' . alunos_crase($colFk)
                        . ' LIMIT 1) AS ' . alunos_crase($alias);
        $aliasFk[$nomeNormalizado] = $alias;
    }

    $select = 't.*' . ($subconsultas ? ', ' . implode(', ', $subconsultas) : '');
    $sql = 'SELECT ' . $select
         . ' FROM ' . alunos_crase($tabela) . ' t'
         . ' WHERE t.' . alunos_crase($colAluno) . ' = :aluno'
         . ' ORDER BY t.' . alunos_crase($colId);

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':aluno' => $alunoId]);
    $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $registros = [];
    foreach ($linhas as $linha) {
        $campos = [];

        foreach ($colunas as $nomeNormalizado => $nomeReal) {
            // Arquivo: botão de visualização, sem exibir o caminho
            if ($colArquivo !== null && $nomeReal === $colArquivo) {
                $caminho = trim((string) ($linha[$nomeReal] ?? ''));
                if ($caminho === '') {
                    $campos[] = ['rotulo' => 'Documento', 'tipo' => 'texto', 'valor' => '—', 'url' => null];
                } else {
                    $campos[] = [
                        'rotulo' => 'Documento',
                        'tipo'   => 'arquivo',
                        'valor'  => '',
                        'url'    => 'paginas/administracao/ver_documento.php?' . http_build_query([
                            'secao' => $chave,
                            'id'    => (int) $linha[$colId],
                        ]),
                    ];
                }
                continue;
            }

            // Identificadores: só aparecem quando são chave estrangeira configurada,
            // e nesse caso mostram o nome relacionado
            if (alunos_e_identificador($nomeReal)) {
                if (isset($aliasFk[$nomeNormalizado])) {
                    $rotuloFk = alunos_rotulo(preg_replace('/id$/i', '', $nomeReal));
                    $campos[] = [
                        'rotulo' => $rotuloFk,
                        'tipo'   => 'texto',
                        'valor'  => alunos_texto($linha[$aliasFk[$nomeNormalizado]] ?? null),
                        'url'    => null,
                    ];
                }
                continue;
            }

            $campos[] = [
                'rotulo' => alunos_rotulo($nomeReal),
                'tipo'   => 'texto',
                'valor'  => alunos_texto($linha[$nomeReal] ?? null),
                'url'    => null,
            ];
        }

        $registros[] = ['campos' => $campos];
    }

    return ['tabela' => $tabela, 'registros' => $registros];
}