<?php
/**
 * PRISMA - Página Visão geral (dashboard)
 * Local: /prisma/dash.php  (incluída pelo template.php)
 * Usa as variáveis do template: $pdo, $saudacao, $primeiroNome, $count_notif
 */

if (!defined('DENTRO_DO_SISTEMA')) {
    header('Location: blank.php?pagina=dashboard');
    exit();
}

/*
 * Funções do template. Estas definições só são usadas se o arquivo for aberto
 * isoladamente (o template.php já as declara antes de incluir esta página).
 */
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

/* Variáveis do template, com valores padrão caso não existam */
/*
 * Saudação calculada aqui, sempre no fuso de Cuiabá/MT (America/Cuiaba, UTC-4),
 * independentemente do fuso configurado no servidor PHP (que costuma ser UTC).
 * Bom dia: 05h–11h59 | Boa tarde: 12h–17h59 | Boa noite: 18h–04h59
 */
$horaCuiaba = (int) (new DateTime('now', new DateTimeZone('America/Cuiaba')))->format('G');
if ($horaCuiaba >= 5 && $horaCuiaba < 12) {
    $saudacao = 'Bom dia';
} elseif ($horaCuiaba >= 12 && $horaCuiaba < 18) {
    $saudacao = 'Boa tarde';
} else {
    $saudacao = 'Boa noite';
}
$primeiroNome = $primeiroNome ?? '';
$count_notif  = max(0, (int) ($count_notif ?? 0));

$totalSalas         = 0;
$salasPorCelula     = [];
$totalAlunos        = 0;
$alunosMasculino    = 0;
$alunosFeminino     = 0;
$alunosOutros       = 0;
$ultimasOcorrencias = [];
$perfis             = [];

if (isset($pdo)) {
    try {
        // Total de Salas
        $totalSalas = (int) $pdo->query("SELECT COUNT(id) FROM salas")->fetchColumn();

        // Total de Salas agrupadas por Célula (fazendo JOIN com a tabela celulas para buscar a descrição)
        $stmtSalasCelula = $pdo->query(
            "SELECT c.descricao AS celula_nome, COUNT(s.id) AS total_salas
               FROM celulas c
               LEFT JOIN salas s ON s.celula = c.id
              GROUP BY c.id, c.descricao
              ORDER BY c.descricao ASC"
        );
        $salasPorCelula = $stmtSalasCelula->fetchAll(PDO::FETCH_ASSOC);

        // Total de Alunos
        $totalAlunos = (int) $pdo->query("SELECT COUNT(id) FROM alunos")->fetchColumn();

        // Contagem de Alunos por Gênero/Sexo
        $stmtAlunosSexo = $pdo->query(
            "SELECT
                SUM(CASE WHEN sexo IN ('M', 'Masculino', 'MASCULINO') THEN 1 ELSE 0 END) AS masculino,
                SUM(CASE WHEN sexo IN ('F', 'Feminino', 'FEMININO') THEN 1 ELSE 0 END) AS feminino,
                SUM(CASE WHEN sexo IS NULL OR sexo = '' OR sexo NOT IN ('M', 'Masculino', 'MASCULINO', 'F', 'Feminino', 'FEMININO') THEN 1 ELSE 0 END) AS nao_informado
             FROM alunos"
        );
        $dadosSexo = $stmtAlunosSexo->fetch(PDO::FETCH_ASSOC);
        if ($dadosSexo) {
            $alunosMasculino = (int) ($dadosSexo['masculino'] ?? 0);
            $alunosFeminino  = (int) ($dadosSexo['feminino'] ?? 0);
            $alunosOutros    = (int) ($dadosSexo['nao_informado'] ?? 0);
        }

        // Perfis mais usados com base nos acessos (Cruzando acessos -> usuarios -> funcoes)
        $stmtPerfis = $pdo->query(
            "SELECT f.cargo, COUNT(a.id) AS total
               FROM acessos a
              INNER JOIN usuarios u ON u.id = a.usuarioId
              INNER JOIN funcoes f ON f.id = u.cargo
              GROUP BY f.id, f.cargo
              ORDER BY total DESC, f.cargo ASC
              LIMIT 3"
        );
        $perfis = $stmtPerfis->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Em caso de erro na consulta, a tela é exibida com valores zerados
    }
}

$coresPerfis = ['#D4A94F', '#5B8BC4', '#5B8BC4'];

/*
 * Últimas ocorrências registradas.
 * A consulta descobre sozinha os nomes das colunas (alunoId/aluno, usuario/digitador,
 * dtaoco/data, texto da tabela tipos), então não depende de suposições.
 * Se algo falhar, a mensagem de erro aparece na própria lista.
 */
$erroOcorrencias = '';
if (isset($pdo)) {
    try {
        $colunas = function (string $tabela) use ($pdo): array {
            $lista = [];
            foreach ($pdo->query("SHOW COLUMNS FROM `" . $tabela . "`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $lista[$c['Field']] = strtolower($c['Type']);
            }
            return $lista;
        };
        $escolher = function (array $cols, array $candidatas): ?string {
            foreach ($candidatas as $n) {
                foreach (array_keys($cols) as $real) {
                    if (strcasecmp($real, $n) === 0) return $real;
                }
            }
            return null;
        };

        $colReg   = $colunas('registros');
        $colTipos = $colunas('tipos');

        $cAluno = $escolher($colReg, ['alunoId', 'aluno', 'aluno_id']);
        $cUser  = $escolher($colReg, ['usuario', 'digitador', 'usuarioId']);
        $cData  = $escolher($colReg, ['dtaoco', 'data_ocorrencia', 'data']);
        $cTipo  = $escolher($colReg, ['tipo', 'tipoId', 'tipo_id']);

        // Coluna de texto da tabela tipos
        $cTexto = $escolher($colTipos, ['descricao', 'nome', 'tipo', 'titulo', 'descr']);
        if ($cTexto === null) {
            foreach ($colTipos as $nome => $tipoCol) {
                if (strcasecmp($nome, 'id') !== 0 && (strpos($tipoCol, 'char') !== false || strpos($tipoCol, 'text') !== false)) {
                    $cTexto = $nome;
                    break;
                }
            }
        }

        if (!$cAluno) {
            throw new RuntimeException('Coluna do aluno não encontrada em registros (colunas: ' . implode(', ', array_keys($colReg)) . ')');
        }

        $selUser = $cUser ? "u.nome" : "NULL";
        $selData = $cData ? "r.`$cData`" : "NULL";
        $selTipo = ($cTipo && $cTexto) ? "t.`$cTexto`" : "NULL";
        $joinUser = $cUser ? "LEFT JOIN usuarios u ON u.id = r.`$cUser`" : "";
        $joinTipo = ($cTipo && $cTexto) ? "LEFT JOIN tipos t ON t.id = r.`$cTipo`" : "";

        $ultimasOcorrencias = $pdo->query(
            "SELECT r.id,
                    a.nome AS nome_aluno,
                    a.codigo AS codigo_aluno,
                    a.sexo AS sexo_aluno,
                    $selUser AS digitador_nome,
                    $selData AS data_digitacao,
                    $selTipo AS tipo
               FROM registros r
              LEFT JOIN alunos a ON a.id = r.`$cAluno`
              $joinUser
              $joinTipo
              ORDER BY r.id DESC
              LIMIT 5"
        )->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $erroOcorrencias = $e->getMessage();
    }
}

/*
 * Foto do aluno: /prisma/uploads/alunos/<codigo>.jpg
 * Se não existir, usa imgSemMasculino.jpg ou imgSemFeminino.jpg conforme o sexo.
 * Retorna [url_da_foto, url_do_padrao].
 */
function fotoAluno($codigo, $sexo): array
{
    $dirFs  = __DIR__ . '/uploads/alunos/';
    $dirUrl = 'uploads/alunos/';

    $sx = strtoupper(trim((string) $sexo));
    $padrao = ($sx === 'F' || $sx === 'FEMININO') ? 'imgSemFeminino.jpg' : 'imgSemMasculino.jpg';

    $cod = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $codigo);
    $arq = ($cod !== '' && is_file($dirFs . $cod . '.jpg')) ? $cod . '.jpg' : $padrao;

    return [asset($dirUrl . $arq), asset($dirUrl . $padrao)];
}

/*
 * Ícone (Tabler Icons) conforme o tipo da ocorrência.
 * A busca é feita por palavra-chave no texto, sem acentos e sem diferenciar maiúsculas.
 * Para incluir novos tipos, basta acrescentar uma linha em $mapa.
 */
function iconeTipo(string $tipo): string
{
    $t = mb_strtolower($tipo, 'UTF-8');
    $t = strtr($t, [
        'á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o',
        'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c',
    ]);

    $mapa = [
        'ti-heartbeat'          => ['saude', 'medic', 'enferm', 'doenca', 'acidente', 'mal-estar', 'primeiros socorros'],
        'ti-school'             => ['pedagog', 'ensino', 'aprendiz', 'didatic', 'rendimento', 'nota', 'tarefa', 'atividade escolar'],
        'ti-gavel'              => ['disciplin', 'indisciplin', 'infra', 'agress', 'briga', 'violen', 'bullying', 'advertenc', 'suspens'],
        'ti-ban'                => ['proibi', 'irregular', 'celular', 'uniforme'],
        'ti-clock-exclamation'  => ['atraso', 'falta', 'frequenc', 'evasao', 'ausenc', 'saida'],
        'ti-brain'              => ['psicolog', 'emocional', 'psiquic', 'comportament'],
        'ti-users'              => ['famil', 'responsavel', 'pais', 'social', 'assistencia'],
        'ti-star'               => ['elogio', 'merito', 'positiv', 'destaque', 'parabeni'],
        'ti-clipboard-text'     => ['administr', 'document', 'secretaria', 'cadastr'],
    ];

    foreach ($mapa as $icone => $palavras) {
        foreach ($palavras as $palavra) {
            if (strpos($t, $palavra) !== false) {
                return $icone;
            }
        }
    }
    return 'ti-tag';
}

/* Iniciais do aluno para o avatar da lista */
function iniciaisNome(string $nome): string
{
    $partes = preg_split('/\s+/', trim($nome), -1, PREG_SPLIT_NO_EMPTY);
    if (!$partes) return '?';
    $ini = mb_substr($partes[0], 0, 1, 'UTF-8');
    if (count($partes) > 1) {
        $ini .= mb_substr(end($partes), 0, 1, 'UTF-8');
    }
    return mb_strtoupper($ini, 'UTF-8');
}

/* Data/hora no formato brasileiro */
function dataBr($valor): array
{
    if (empty($valor)) return ['—', ''];
    $ts = strtotime((string) $valor);
    if (!$ts) return [(string) $valor, ''];
    $hora = date('H:i', $ts);
    return [date('d/m/Y', $ts), $hora !== '00:00' ? $hora : ''];
}

/*
 * Gráfico "Acessos da semana" (Segunda a Sexta-feira da semana atual).
 * Utiliza WEEKDAY(data_acesso) onde 0 = Segunda, 1 = Terça, 2 = Quarta, 3 = Quinta, 4 = Sexta.
 */
$valoresAcessos = [0, 0, 0, 0, 0];
$rotulosSemanas = ['Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta'];

if (isset($pdo)) {
    try {
        $stmtAcessos = $pdo->query(
            "SELECT WEEKDAY(data_acesso) AS dia_sem, COUNT(*) AS total
               FROM acessos
              WHERE YEARWEEK(data_acesso, 1) = YEARWEEK(NOW(), 1)
                AND WEEKDAY(data_acesso) BETWEEN 0 AND 4
              GROUP BY WEEKDAY(data_acesso)"
        );
        $resultadosAcessos = $stmtAcessos->fetchAll(PDO::FETCH_ASSOC);

        $mapaDias = [0 => 0, 1 => 0, 2 => 0, 3 => 0, 4 => 0];
        foreach ($resultadosAcessos as $row) {
            $dia = (int) $row['dia_sem'];
            if ($dia >= 0 && $dia <= 4) {
                $mapaDias[$dia] = (int) $row['total'];
            }
        }
        $valoresAcessos = array_values($mapaDias);
    } catch (PDOException $e) {
        // Em caso de erro, mantém os valores zerados
    }
}

// Calcula o total geral de acessos contabilizados nos perfis para transformar em porcentagem correta
$totalAcessosPerfis = array_sum(array_column($perfis, 'total'));
?>

<link rel="stylesheet" href="<?= asset('estilos/graficos.css') ?>">

<section class="greeting">
  <h2><?= e($saudacao) ?>, <?= e($primeiroNome) ?></h2>
  <p>Resumo das atividades da sua instituição nesta semana.</p>
</section>

<section class="kpis">
  <div class="card">
    <div class="kpi-label">Salas</div>
    <div class="kpi-value"><?= number_format($totalSalas, 0, ',', '.') ?></div>
    <div class="kpi-sub">
      <?php
      if (!empty($salasPorCelula)) {
          $partes = [];
          foreach ($salasPorCelula as $sc) {
              $partes[] = e($sc['celula_nome']) . ': ' . (int) $sc['total_salas'];
          }
          echo implode(' · ', $partes);
      } else {
          echo 'Nenhuma célula cadastrada';
      }
      ?>
    </div>
  </div>

  <div class="card">
    <div class="kpi-label">Alunos</div>
    <div class="kpi-value"><?= number_format($totalAlunos, 0, ',', '.') ?></div>
    <div class="kpi-sub">
      <?= $alunosMasculino ?> Masculino · <?= $alunosFeminino ?> Feminino · <?= $alunosOutros ?> Não informado
    </div>
  </div>

  <div class="card">
    <div class="kpi-label">Pendências</div>
    <div class="kpi-value" id="dashPendenciasNotif"><?= (int) $count_notif ?></div>
    <div class="kpi-sub">avisos não lidos</div>
  </div>
</section>

<section class="split">
  <div class="card">
    <div class="card-head">
      <div class="card-title">Acessos da semana</div>
      <div class="card-note">segunda a sexta-feira</div>
    </div>

    <!-- Gráfico de área (charts.js): dados e rótulos vêm dos atributos data-* -->
    <div class="chart__wrap dash-chart" data-chart="area" data-height="200"
         data-title="Acessos da semana"
         data-values="<?= e(implode(',', $valoresAcessos)) ?>"
         data-labels="<?= e(implode(',', $rotulosSemanas)) ?>"></div>
  </div>

  <div class="card">
    <div class="card-head">
      <div class="card-title">Perfis mais usados</div>
    </div>
    <div class="profile-list">
      <?php if (empty($perfis)): ?>
        <span class="muted">Sem dados de perfis.</span>
      <?php endif; ?>

      <?php foreach ($perfis as $i => $perfil):
          $pct = $totalAcessosPerfis > 0 ? round(((int) $perfil['total'] / $totalAcessosPerfis) * 100) : 0;
          $cor = $coresPerfis[$i] ?? '#5B8BC4';
      ?>
        <div>
          <div class="profile-row-head">
            <span><?= e($perfil['cargo']) ?></span>
            <span><?= $pct ?>%</span>
          </div>
          <div class="track"><div style="width:<?= $pct ?>%; background:<?= $cor ?>;"></div></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="card">
  <div class="card-head">
    <div>
      <div class="card-title">Últimos alunos com ocorrências registradas</div>
      <div class="card-note">As 5 ocorrências mais recentes</div>
    </div>
    <a href="blank.php?pagina=ocorrencias" class="card-link">Ver todas</a>
  </div>

  <div class="table-wrap">
    <table class="oc-table">
      <thead>
        <tr>
          <th>Aluno</th>
          <th>Tipo</th>
          <th>Registrado por</th>
          <th>Data da digitação</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($ultimasOcorrencias)): ?>
          <tr><td colspan="4" class="muted">
            <?= $erroOcorrencias !== '' ? 'Erro ao carregar: ' . e($erroOcorrencias) : 'Nenhuma ocorrência registrada.' ?>
          </td></tr>
        <?php endif; ?>

        <?php foreach ($ultimasOcorrencias as $oc):
            [$dataFmt, $horaFmt] = dataBr($oc['data_digitacao'] ?? null);
            $tipo = trim((string) ($oc['tipo'] ?? ''));
            $dig  = trim((string) ($oc['digitador_nome'] ?? ''));
            [$fotoUrl, $fotoPadrao] = fotoAluno($oc['codigo_aluno'] ?? '', $oc['sexo_aluno'] ?? '');
        ?>
          <tr>
            <td data-label="Aluno">
              <div class="oc-aluno">
                <img class="oc-foto" src="<?= $fotoUrl ?>" alt="Foto de <?= e($oc['nome_aluno'] ?? 'aluno') ?>"
                     loading="lazy" onerror="this.onerror=null;this.src='<?= $fotoPadrao ?>';">
                <span class="oc-nome"><?= e($oc['nome_aluno'] ?? 'Aluno não encontrado') ?></span>
              </div>
            </td>
            <td data-label="Tipo">
              <span class="tag-tipo"><i class="ti <?= e(iconeTipo($tipo)) ?>" aria-hidden="true"></i><?= e($tipo !== '' ? $tipo : 'Não informado') ?></span>
            </td>
            <td data-label="Registrado por" class="muted"><?= e($dig !== '' ? $dig : 'Não informado') ?></td>
            <td data-label="Data da digitação">
              <span class="oc-data"><?= e($dataFmt) ?></span>
              <?php if ($horaFmt !== ''): ?><span class="oc-hora"><?= e($horaFmt) ?></span><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<script src="<?= asset('scripts/charts.js') ?>"></script>
<script>
document.addEventListener('notificacoes:atualizadas', function (ev) {
    var el = document.getElementById('dashPendenciasNotif');
    if (!el) return;
    var novo = (ev && ev.detail && typeof ev.detail.count !== 'undefined')
        ? Math.max(0, parseInt(ev.detail.count, 10) || 0)
        : 0;
    el.textContent = String(novo);
});
</script>