<?php
/**
 * PRISMA - Apoio à consulta dos dados do aluno
 * Local: /prisma/paginas/administracao/alunos_dados.php
 * Usado por: dados_aluno.php e ver_documento.php (mesma pasta)
 *
 * Estrutura confirmada pelo banco prisma:
 * - alunos(id, codigo, nome, situacao, sexo)
 * - documentos(id, alunoId, tipo, localizacao)   -> alunoId direto; localizacao = caminho do arquivo
 * - filiacao(id, alunoId, tipo, representanteId) -> alunoId direto; representanteId -> responsaveis.id
 * - responsaveis(id, nome, email, telefone, foto)
 * - saude(id, alunoId, alergia, qualAlergia, controlada, remedios, necessidades) -> alunoId direto
 * - geral(id, alunoId, nascimento, entrou, familiar, pais, celular, email) -> alunoId direto
 * - enderecos(id, cep, responsavelId, rua, numero, bairro, cidade, estado, complemento)
 *     NÃO possui alunoId. O endereço do aluno é o dos responsáveis ligados a ele em filiacao:
 *     filiacao.alunoId = aluno  ->  filiacao.representanteId = enderecos.responsavelId
 *
 * Regras de apresentação:
 * - Nomes de tabela e coluna são comparados sem acento, sem maiúsculas e sem "_".
 * - Colunas de identificação (id, alunoId, xxxId) não são exibidas diretamente.
 * - Colunas listadas em 'fk' mostram o nome vindo da tabela relacionada, com o rótulo configurado.
 * - Colunas listadas em 'arquivo' viram o botão "Visualizar"; o caminho nunca vai ao navegador.
 * - Colunas listadas em 'datas' são exibidas por extenso (ex.: 31 de agosto de 1962).
 * - Colunas listadas em 'rotulos' têm o rótulo personalizado.
 */

/** Seções de dados do aluno (chave = seção usada na URL e nos ícones) */
function alunos_secoes(): array
{
    return [
        'documentos' => [
            'titulo'  => 'Documentos',
            'tabelas' => ['documentos'],
            'arquivo' => ['localizacao', 'caminho', 'arquivo', 'path', 'url'],
            'fk'      => [],
        ],
        'filiacao' => [
            'titulo'  => 'Filiação',
            'tabelas' => ['filiacao'],
            'arquivo' => [],
            'fk'      => [
                'representanteid' => [
                    'rotulo'  => 'Responsável',
                    'tabelas' => ['responsaveis', 'responsavel'],
                    'chave'   => ['id'],
                    'coluna'  => ['nome', 'nomeCompleto', 'nome_completo'],
                ],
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
            'fk'      => [
                'responsavelid' => [
                    'rotulo'  => 'Responsável',
                    'tabelas' => ['responsaveis', 'responsavel'],
                    'chave'   => ['id'],
                    'coluna'  => ['nome', 'nomeCompleto', 'nome_completo'],
                ],
            ],
            // Ligação indireta: enderecos.responsavelId deve estar entre os representantes do aluno
            'via' => [
                'tabelas'       => ['filiacao'],
                'alunoColuna'   => ['alunoId'],
                'chaveColuna'   => ['representanteId'],
                'destinoColuna' => ['responsavelId'],
            ],
        ],
        'geral' => [
            'titulo'  => 'Geral',
            'tabelas' => ['geral'],
            'arquivo' => [],
            'fk'      => [],
            // Colunas exibidas por extenso (chave normalizada => formato)
            'datas'   => ['nascimento'],
            // Rótulos personalizados (chave normalizada => texto exibido)
            'rotulos' => [
                'entrou'   => 'Entrou na escola em',
                'familiar' => 'Familiar na escola',
                'pais'     => 'Pais estudaram na escola',
                'celular'  => 'Celular',
                'email'    => 'E-mail',
            ],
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
 * Converte uma data AAAA-MM-DD para o formato por extenso: "31 de agosto de 1962".
 * Datas zeradas ou inválidas aparecem como "—".
 */
function alunos_data_extenso($valor): string
{
    $texto = trim((string) $valor);
    if ($texto === '') {
        return '—';
    }

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $texto, $partes)) {
        return alunos_texto($valor);
    }

    $ano = (int) $partes[1];
    $mes = (int) $partes[2];
    $dia = (int) $partes[3];

    if ($ano <= 0 || $mes < 1 || $mes > 12 || $dia < 1 || $dia > 31) {
        return '—';
    }

    $meses = [
        'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
        'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
    ];

    return $dia . ' de ' . $meses[$mes - 1] . ' de ' . $ano;
}

/**
 * Resolve o caminho gravado em documentos.localizacao para um arquivo real.
 * Aceita caminhos como "/gapweb/uploads/documentos/x.pdf" (relativos à raiz do site)
 * ou "uploads/documentos/x.pdf" (relativos à pasta do projeto).
 * Só retorna arquivos dentro de uma pasta de uploads permitida; caso contrário retorna null.
 */
function alunos_resolver_arquivo(string $caminho): ?string
{
    $caminho = str_replace('\\', '/', trim($caminho));
    if ($caminho === '' || strpos($caminho, "\0") !== false) {
        return null;
    }

    // Este arquivo fica em /prisma/paginas/administracao, então a raiz do projeto é dois níveis acima
    $raizProjeto = realpath(__DIR__ . '/../..');                                          // /prisma
    $raizPai     = $raizProjeto !== false ? realpath($raizProjeto . '/..') : false;        // pasta que contém prisma e gapweb
    $docRoot     = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;

    // Pastas onde os arquivos podem estar
    $pastasPermitidas = [];
    $pastasCandidatas = [
        $raizProjeto !== false ? $raizProjeto . '/uploads' : null,
        $raizPai     !== false ? $raizPai . '/gapweb/uploads' : null,
        $raizPai     !== false ? $raizPai . '/prisma/uploads' : null,
        $docRoot     !== false ? $docRoot . '/gapweb/uploads' : null,
        $docRoot     !== false ? $docRoot . '/prisma/uploads' : null,
    ];
    foreach ($pastasCandidatas as $pasta) {
        if ($pasta === null) {
            continue;
        }
        $real = realpath($pasta);
        if ($real !== false) {
            $pastasPermitidas[] = str_replace('\\', '/', $real);
        }
    }

    // Possíveis localizações físicas do caminho gravado
    $candidatos = [];
    if (strpos($caminho, '/') === 0) {
        if ($docRoot !== false) {
            $candidatos[] = $docRoot . $caminho;
        }
        if ($raizPai !== false) {
            $candidatos[] = $raizPai . $caminho;
        }
    } else {
        if ($raizProjeto !== false) {
            $candidatos[] = $raizProjeto . '/uploads/' . $caminho;
            $candidatos[] = $raizProjeto . '/' . $caminho;
        }
        if ($raizPai !== false) {
            $candidatos[] = $raizPai . '/' . $caminho;
        }
    }

    foreach ($candidatos as $candidato) {
        $real = realpath($candidato);
        if ($real === false || !is_file($real)) {
            continue;
        }
        $real = str_replace('\\', '/', $real);
        foreach ($pastasPermitidas as $pasta) {
            if (strpos($real, rtrim($pasta, '/') . '/') === 0) {
                return $real;
            }
        }
    }

    return null;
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

    $datas   = $cfg['datas'] ?? [];
    $rotulos = $cfg['rotulos'] ?? [];

    $tabela = alunos_resolver_tabela($pdo, $cfg['tabelas']);
    if ($tabela === null) {
        error_log('PRISMA alunos_dados: tabela não encontrada para a seção ' . $chave);
        throw new RuntimeException('A tabela desta seção não foi encontrada no banco de dados.');
    }

    $colunas = alunos_mapa_colunas($pdo, $tabela);
    $colId   = alunos_primeira_coluna($colunas, ['id']);
    if ($colId === null) {
        error_log('PRISMA alunos_dados: tabela ' . $tabela . ' sem coluna id');
        throw new RuntimeException('A tabela ' . $tabela . ' não possui a coluna id.');
    }

    // Condição que liga os registros ao aluno
    if (isset($cfg['via'])) {
        $via       = $cfg['via'];
        $tabelaVia = alunos_resolver_tabela($pdo, $via['tabelas']);
        if ($tabelaVia === null) {
            error_log('PRISMA alunos_dados: tabela de vínculo não encontrada para ' . $chave);
            throw new RuntimeException('A tabela de vínculo desta seção não foi encontrada.');
        }

        $colsVia    = alunos_mapa_colunas($pdo, $tabelaVia);
        $viaAluno   = alunos_primeira_coluna($colsVia, $via['alunoColuna']);
        $viaChave   = alunos_primeira_coluna($colsVia, $via['chaveColuna']);
        $colDestino = alunos_primeira_coluna($colunas, $via['destinoColuna']);

        if ($viaAluno === null || $viaChave === null || $colDestino === null) {
            error_log('PRISMA alunos_dados: colunas de vínculo ausentes para ' . $chave
                    . ' (tabela ' . $tabelaVia . ', destino ' . $tabela . ')');
            throw new RuntimeException('Não foi possível localizar a ligação desta seção com o aluno.');
        }

        $condicao = 't.' . alunos_crase($colDestino)
                  . ' IN (SELECT v.' . alunos_crase($viaChave)
                  . ' FROM ' . alunos_crase($tabelaVia) . ' v'
                  . ' WHERE v.' . alunos_crase($viaAluno) . ' = :aluno)';
    } else {
        $colAluno = alunos_primeira_coluna($colunas, ['alunoId']);
        if ($colAluno === null) {
            error_log('PRISMA alunos_dados: tabela ' . $tabela . ' sem coluna alunoId');
            throw new RuntimeException('A tabela desta seção não possui a coluna alunoId.');
        }
        $condicao = 't.' . alunos_crase($colAluno) . ' = :aluno';
    }

    $colArquivo = alunos_primeira_coluna($colunas, $cfg['arquivo']);

    // Subconsultas para as chaves estrangeiras (ex.: representanteId -> responsaveis.nome)
    $subconsultas = [];
    $fkConfig     = [];
    foreach ($cfg['fk'] as $nomeNormalizado => $regra) {
        if (!isset($colunas[$nomeNormalizado])) {
            error_log('PRISMA alunos_dados: coluna de relação não encontrada em ' . $tabela . ' (' . $nomeNormalizado . ')');
            continue;
        }

        $colFk = $colunas[$nomeNormalizado];
        $alias = '__fk_' . $nomeNormalizado;

        // A linha é mantida mesmo se a relação não puder ser resolvida (aparece como "—")
        $fkConfig[$nomeNormalizado] = [
            'alias'  => $alias,
            'rotulo' => $regra['rotulo'] ?? alunos_rotulo(preg_replace('/id$/i', '', $colFk)),
        ];

        $tabFk = alunos_resolver_tabela($pdo, $regra['tabelas']);
        if ($tabFk === null) {
            error_log('PRISMA alunos_dados: tabela relacionada não encontrada para ' . $colFk);
            continue;
        }

        $colsFk     = alunos_mapa_colunas($pdo, $tabFk);
        $colExibe   = alunos_primeira_coluna($colsFk, $regra['coluna']);
        $colChaveFk = alunos_primeira_coluna($colsFk, $regra['chave'] ?? ['id']);

        if ($colExibe === null || $colChaveFk === null) {
            error_log('PRISMA alunos_dados: coluna de exibição ou chave ausente em ' . $tabFk
                    . ' (exibição: ' . implode('/', $regra['coluna']) . ')');
            continue;
        }

        $subconsultas[] = '(SELECT r.' . alunos_crase($colExibe)
                        . ' FROM ' . alunos_crase($tabFk) . ' r'
                        . ' WHERE r.' . alunos_crase($colChaveFk) . ' = t.' . alunos_crase($colFk)
                        . ' LIMIT 1) AS ' . alunos_crase($alias);
    }

    $select = 't.*' . ($subconsultas ? ', ' . implode(', ', $subconsultas) : '');
    $sql = 'SELECT ' . $select
         . ' FROM ' . alunos_crase($tabela) . ' t'
         . ' WHERE ' . $condicao
         . ' ORDER BY t.' . alunos_crase($colId);

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':aluno' => $alunoId]);
    $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $registros = [];
    foreach ($linhas as $linha) {
        $campos = [];

        foreach ($colunas as $nomeNormalizado => $nomeReal) {
            // Arquivo: botão "Visualizar", sem exibir o caminho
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

            // Chave estrangeira configurada: mostra o nome relacionado com o rótulo configurado
            if (isset($fkConfig[$nomeNormalizado])) {
                $campos[] = [
                    'rotulo' => $fkConfig[$nomeNormalizado]['rotulo'],
                    'tipo'   => 'texto',
                    'valor'  => alunos_texto($linha[$fkConfig[$nomeNormalizado]['alias']] ?? null),
                    'url'    => null,
                ];
                continue;
            }

            // Demais identificadores não aparecem
            if (alunos_e_identificador($nomeReal)) {
                continue;
            }

            $valorBruto = $linha[$nomeReal] ?? null;

            // Datas por extenso
            $valor = in_array($nomeNormalizado, $datas, true)
                ? alunos_data_extenso($valorBruto)
                : alunos_texto($valorBruto);

            // Rótulo personalizado ou rótulo automático
            $rotulo = $rotulos[$nomeNormalizado] ?? alunos_rotulo($nomeReal);

            $campos[] = [
                'rotulo' => $rotulo,
                'tipo'   => 'texto',
                'valor'  => $valor,
                'url'    => null,
            ];
        }

        $registros[] = ['campos' => $campos];
    }

    return ['tabela' => $tabela, 'registros' => $registros];
}