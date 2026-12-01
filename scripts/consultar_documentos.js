(function () {
  'use strict';

  var raiz = document.getElementById('consultaDocumentos');
  if (!raiz) return;

  var blocoBusca        = document.getElementById('consBlocoBusca');
  var campoBusca        = document.getElementById('consCampoBusca');
  var resultadoBusca    = document.getElementById('consResultadoBusca');
  var alunoSelecionado  = document.getElementById('consAlunoSelecionado');
  var textoAluno        = document.getElementById('consTextoAluno');
  var btnTrocar         = document.getElementById('consBtnTrocarAluno');
  var blocoDocs         = document.getElementById('consBlocoDocs');
  var contagem          = document.getElementById('consContagem');
  var btnImprimirTodos  = document.getElementById('consBtnImprimirTodos');
  var estado            = document.getElementById('consEstado');
  var grid              = document.getElementById('consGrid');
  var paginacao         = document.getElementById('consPaginacao');

  /* 3 documentos por linha, 1 linha por página = 3 documentos por página (deve bater com CONS_POR_PAGINA no PHP) */
  var POR_PAGINA    = 3;
  var ENDPOINT_PHP  = '/prisma/paginas/secretaria/consultar_documentos.php';
  var reqAluno      = null;
  var reqDocs       = null;
  var debounceBusca = null;
  var itensAlunos   = [];
  var alunoAtual    = null;

  /*
   * Mostra ou oculta um elemento. Altera o atributo hidden E o style.display,
   * porque o atributo hidden (presente no HTML) tem prioridade sobre um display vazio.
   */
  function mostrar(elemento, visivel) {
    if (!elemento) return;
    elemento.hidden = !visivel;
    elemento.style.display = visivel ? '' : 'none';
  }

  function escaparHtml(texto) {
    var div = document.createElement('div');
    div.textContent = texto == null ? '' : String(texto);
    return div.innerHTML;
  }

  /* URL direta ao PHP (evita o HTML do template.php tanto no JSON quanto nos arquivos/impressão) */
  function montarUrlAjax(params) {
    var p = new URLSearchParams(params || {});
    p.set('ajax', '1');
    return ENDPOINT_PHP + '?' + p.toString();
  }

  /* URL que entrega o arquivo para visualizar ('ver') ou imprimir ('imprimir') */
  function urlArquivo(id, modo) {
    return montarUrlAjax({ acao: 'arquivo', id: id, modo: modo });
  }

  /* Lê a resposta como texto e converte em JSON. Se não for JSON, informa o início do conteúdo recebido. */
  function lerJson(resposta) {
    return resposta.text().then(function (texto) {
      try {
        return JSON.parse(texto);
      } catch (erro) {
        var trecho = String(texto || '')
          .replace(/<[^>]*>/g, ' ')
          .replace(/\s+/g, ' ')
          .trim()
          .slice(0, 160);
        console.error('Consulta de documentos: resposta não é JSON.', texto);
        return {
          sucesso: false,
          titulo: 'Erro!',
          mensagem: 'Resposta inválida do servidor' + (trecho ? ': ' + trecho : '.')
        };
      }
    });
  }

  /* ============ Pesquisa de aluno (código ou parte do nome) ============ */
  function esconderResultadosAluno() {
    mostrar(resultadoBusca, false);
    resultadoBusca.innerHTML = '';
    itensAlunos = [];
  }

  function renderizarAlunos(itens) {
    itensAlunos = itens;
    mostrar(resultadoBusca, true);

    if (!itens.length) {
      resultadoBusca.innerHTML = '<div class="cons-vazio">Nenhum aluno encontrado.</div>';
      return;
    }

    resultadoBusca.innerHTML = itens.map(function (aluno, indice) {
      return '<button type="button" class="cons-item-aluno" data-indice="' + indice + '">' +
               '<span class="cons-item-codigo">' + escaparHtml(aluno.codigo) + '</span>' +
               '<span class="cons-item-nome">' + escaparHtml(aluno.nome) + '</span>' +
               '<span class="cons-item-sexo">' + escaparHtml(aluno.sexo || '') + '</span>' +
             '</button>';
    }).join('');
  }

  function buscarAlunos(termo) {
    var q = termo.trim();
    if (reqAluno) reqAluno.abort();

    if (q === '') {
      esconderResultadosAluno();
      return;
    }

    var controle = new AbortController();
    reqAluno = controle;

    mostrar(resultadoBusca, true);
    resultadoBusca.innerHTML = '<div class="cons-vazio">Buscando...</div>';

    fetch(montarUrlAjax({ acao: 'alunos', q: q }), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      signal: controle.signal
    })
      .then(lerJson)
      .then(function (dados) {
        if (reqAluno !== controle) return;
        if (!dados || dados.sucesso !== true) {
          throw new Error((dados && dados.mensagem) || 'Falha na busca');
        }
        renderizarAlunos(dados.itens || []);
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        mostrar(resultadoBusca, true);
        resultadoBusca.innerHTML = '<div class="cons-vazio">' +
          escaparHtml((err && err.message) || 'Não foi possível realizar a busca.') +
        '</div>';
      });
  }

  function selecionarAluno(aluno) {
    alunoAtual = aluno;
    textoAluno.textContent = aluno.codigo + ' - ' + aluno.nome;

    mostrar(alunoSelecionado, true);
    mostrar(blocoBusca, false);
    campoBusca.value = '';
    esconderResultadosAluno();

    mostrar(blocoDocs, true);
    carregarDocumentos(1);
  }

  function trocarAluno() {
    alunoAtual = null;
    if (reqDocs) reqDocs.abort();

    mostrar(alunoSelecionado, false);
    mostrar(blocoBusca, true);
    mostrar(blocoDocs, false);
    mostrar(estado, false);
    mostrar(btnImprimirTodos, false);
    grid.innerHTML = '';
    paginacao.innerHTML = '';
    contagem.textContent = '';

    campoBusca.focus();
  }

  resultadoBusca.addEventListener('click', function (ev) {
    var item = ev.target.closest('.cons-item-aluno');
    if (!item) return;
    var aluno = itensAlunos[parseInt(item.dataset.indice, 10)];
    if (aluno) selecionarAluno(aluno);
  });

  campoBusca.addEventListener('input', function () {
    clearTimeout(debounceBusca);
    var valor = campoBusca.value;
    debounceBusca = setTimeout(function () {
      buscarAlunos(valor);
    }, 220);
  });

  btnTrocar.addEventListener('click', trocarAluno);

  /* ============ Imprimir todos os documentos do aluno em uma folha única ============ */
  btnImprimirTodos.addEventListener('click', function () {
    if (!alunoAtual) return;
    window.open(montarUrlAjax({ acao: 'imprimirTodos', alunoId: alunoAtual.id }), '_blank');
  });

  /* ============ Ações dos cards: visualizar e imprimir ============ */
  grid.addEventListener('click', function (ev) {
    var botao = ev.target.closest('button[data-acao]');
    if (!botao) return;

    var id = botao.dataset.id;
    if (botao.dataset.acao === 'ver') {
      window.open(urlArquivo(id, 'ver'), '_blank', 'noopener');
    } else if (botao.dataset.acao === 'imprimir') {
      window.open(urlArquivo(id, 'imprimir'), '_blank', 'width=960,height=760');
    }
  });

  /* ============ Documentos do aluno (cards paginados) ============ */
  function mostrarEstado(texto, tipo) {
    estado.className = 'cons-estado' + (tipo ? ' cons-estado-' + tipo : '');
    estado.innerHTML = texto;
    mostrar(estado, true);
  }

  function carregarDocumentos(pagina) {
    if (!alunoAtual) return;

    if (reqDocs) reqDocs.abort();
    var controle = new AbortController();
    reqDocs = controle;

    mostrarEstado('<i class="ti ti-loader-2" aria-hidden="true"></i>Carregando documentos...', 'carregando');
    mostrar(btnImprimirTodos, false);
    grid.innerHTML = '';
    paginacao.innerHTML = '';
    contagem.textContent = '';

    fetch(montarUrlAjax({ acao: 'documentosAluno', alunoId: alunoAtual.id, p: pagina }), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      signal: controle.signal
    })
      .then(lerJson)
      .then(function (dados) {
        if (reqDocs !== controle) return;
        if (!dados || dados.sucesso !== true) {
          throw new Error((dados && dados.mensagem) || 'Não foi possível carregar os documentos.');
        }
        renderizarDocumentos(dados);
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        console.error('Consulta de documentos:', err);
        mostrarEstado('<i class="ti ti-alert-circle" aria-hidden="true"></i>' +
          escaparHtml((err && err.message) || 'Não foi possível carregar os documentos.'), 'erro');
      });
  }

  function renderizarDocumentos(dados) {
    var itens     = dados.itens || [];
    var total     = parseInt(dados.total, 10) || 0;
    var pagina    = parseInt(dados.pagina, 10) || 1;
    var totalPags = parseInt(dados.totalPaginas, 10) || 1;

    contagem.textContent = total === 1 ? '1 documento' : total + ' documentos';
    mostrar(btnImprimirTodos, total > 0);

    if (!total) {
      var diag = dados.diagnostico
        ? '<small class="cons-diagnostico">' + escaparHtml(dados.diagnostico) + '</small>'
        : '';
      mostrarEstado('<i class="ti ti-folder-off" aria-hidden="true"></i><span>Nenhum documento cadastrado para este aluno.' +
        (diag ? '<br>' + diag : '') + '</span>', 'vazio');
      grid.innerHTML = '';
      paginacao.innerHTML = '';
      return;
    }

    if (!itens.length) {
      mostrarEstado('<i class="ti ti-alert-circle" aria-hidden="true"></i>Os registros desta página não puderam ser exibidos.', 'erro');
      grid.innerHTML = '';
      renderizarPaginacao(pagina, totalPags, total);
      return;
    }

    mostrar(estado, false);

    grid.innerHTML = itens.map(function (item) {
      var id = escaparHtml(item.id);
      return '<article class="cons-card">' +
               '<div class="cons-card-topo">' +
                 '<span class="cons-id">Registro: ' + id + '</span>' +
                 '<span class="cons-tag"><i class="ti ti-file-certificate" aria-hidden="true"></i>Documento</span>' +
               '</div>' +
               '<div class="cons-corpo">' +
                 '<div class="cons-documento">' + escaparHtml(item.documento || 'Documento não identificado') + '</div>' +
                 '<div class="cons-linha"><i class="ti ti-archive" aria-hidden="true"></i>' + escaparHtml(item.local || '-') + '</div>' +
                 '<div class="cons-linha"><i class="ti ti-folder" aria-hidden="true"></i>' + escaparHtml(item.pasta || '-') + '</div>' +
                 '<div class="cons-linha"><i class="ti ti-calendar" aria-hidden="true"></i>' + escaparHtml(item.dataUpload || '-') + '</div>' +
                 '<div class="cons-arquivo"><i class="ti ti-file" aria-hidden="true"></i>' + escaparHtml(item.nomeArquivo || '-') + '</div>' +
                 '<div class="cons-acoes">' +
                   '<button type="button" class="cons-acao-btn" data-acao="ver" data-id="' + id + '" title="Visualizar documento" aria-label="Visualizar documento">' +
                     '<i class="ti ti-eye" aria-hidden="true"></i>' +
                   '</button>' +
                   '<button type="button" class="cons-acao-btn" data-acao="imprimir" data-id="' + id + '" title="Imprimir documento" aria-label="Imprimir documento">' +
                     '<i class="ti ti-printer" aria-hidden="true"></i>' +
                   '</button>' +
                 '</div>' +
               '</div>' +
             '</article>';
    }).join('');

    renderizarPaginacao(pagina, totalPags, total);
  }

  function renderizarPaginacao(pagina, totalPags, total) {
    var inicio = (pagina - 1) * POR_PAGINA + 1;
    var fim    = Math.min(pagina * POR_PAGINA, total);

    var html = '<nav class="paginacao-alunos" aria-label="Paginação de documentos">' +
                 '<span>Mostrando ' + inicio + ' a ' + fim + ' de ' + total + ' documentos' +
                 ' · Página <strong>' + pagina + '</strong> de <strong>' + totalPags + '</strong></span>';

    if (totalPags > 1) {
      var janelaIni = Math.max(1, pagina - 2);
      var janelaFim = Math.min(totalPags, pagina + 2);

      html += '<ul>' +
        '<li class="' + (pagina <= 1 ? 'disabled' : '') + '">' +
          (pagina <= 1
            ? '<span><i class="ti ti-chevrons-left" aria-hidden="true"></i></span>'
            : '<a href="#" data-pagina="1" title="Primeira página" aria-label="Primeira página"><i class="ti ti-chevrons-left" aria-hidden="true"></i></a>') +
        '</li>' +
        '<li class="' + (pagina <= 1 ? 'disabled' : '') + '">' +
          (pagina <= 1
            ? '<span><i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior</span>'
            : '<a href="#" data-pagina="' + (pagina - 1) + '" title="Página anterior"><i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior</a>') +
        '</li>';

      for (var i = janelaIni; i <= janelaFim; i++) {
        html += '<li class="' + (i === pagina ? 'active' : '') + '">' +
                  (i === pagina
                    ? '<span>' + i + '</span>'
                    : '<a href="#" data-pagina="' + i + '">' + i + '</a>') +
                '</li>';
      }

      html += '<li class="' + (pagina >= totalPags ? 'disabled' : '') + '">' +
          (pagina >= totalPags
            ? '<span>Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i></span>'
            : '<a href="#" data-pagina="' + (pagina + 1) + '" title="Próxima página">Próxima<i class="ti ti-chevron-right" aria-hidden="true"></i></a>') +
        '</li>' +
        '<li class="' + (pagina >= totalPags ? 'disabled' : '') + '">' +
          (pagina >= totalPags
            ? '<span><i class="ti ti-chevrons-right" aria-hidden="true"></i></span>'
            : '<a href="#" data-pagina="' + totalPags + '" title="Última página" aria-label="Última página"><i class="ti ti-chevrons-right" aria-hidden="true"></i></a>') +
        '</li>' +
      '</ul>';
    }

    html += '</nav>';
    paginacao.innerHTML = html;
  }

  paginacao.addEventListener('click', function (ev) {
    var link = ev.target.closest('a[data-pagina]');
    if (!link) return;
    ev.preventDefault();
    var destino = parseInt(link.dataset.pagina, 10);
    if (!destino) return;
    carregarDocumentos(destino);
    raiz.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });

  /* ============ Estado inicial ============ */
  mostrar(resultadoBusca, false);
  mostrar(alunoSelecionado, false);
  mostrar(blocoDocs, false);
  mostrar(estado, false);
  mostrar(btnImprimirTodos, false);
})();