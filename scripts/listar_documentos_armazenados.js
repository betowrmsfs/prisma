(function () {
  'use strict';

  var area = document.getElementById('ldocArea');
  if (!area) return;

  var BASE          = 'blank.php?pagina=secretaria/listar_documentos_armazenados';
  var reqAtual      = null;
  var timerBusca    = null;
  var modoTodos     = new URLSearchParams(window.location.search).get('modo') === 'todos';

  function esc(texto) {
    var div = document.createElement('div');
    div.textContent = texto == null ? '' : String(texto);
    return div.innerHTML;
  }

  /* Acrescenta ajax=1 ao link para o servidor responder apenas o conteúdo da página */
  function comAjax(url) {
    return url + (url.indexOf('?') === -1 ? '?' : '&') + 'ajax=1';
  }

  function campos() {
    return {
      busca: document.getElementById('ldocCampoBusca'),
      doc:   document.getElementById('ldocSelectDocumento'),
      loc:   document.getElementById('ldocSelectLocal')
    };
  }

  /* Monta o link da listagem com os filtros atuais do formulário */
  function urlAtual() {
    var c = campos();
    var params = new URLSearchParams();

    if (c.busca && c.busca.value.trim() !== '') params.set('q', c.busca.value.trim());
    if (c.doc && c.doc.value) params.set('documentoId', c.doc.value);
    if (c.loc && c.loc.value) params.set('localizacaoId', c.loc.value);
    if (modoTodos) params.set('modo', 'todos');

    var qs = params.toString();
    return BASE + (qs ? '&' + qs : '');
  }

  function mostrarErro(mensagem) {
    var alvo = document.getElementById('ldocResultados');
    if (!alvo) return;
    alvo.innerHTML = '<div class="ldoc-estado erro"><i class="ti ti-alert-circle" aria-hidden="true"></i>' +
                     esc(mensagem) + '</div>';
  }

  /*
   * Busca a listagem e troca somente a área de resultados.
   * O formulário de filtros não é recarregado, então o campo de pesquisa mantém o foco e o texto.
   */
  function carregar(url) {
    if (reqAtual) reqAtual.abort();
    var controle = new AbortController();
    reqAtual = controle;

    area.classList.add('ldoc-carregando');

    fetch(comAjax(url), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      signal: controle.signal
    })
      .then(function (resposta) { return resposta.text(); })
      .then(function (html) {
        if (reqAtual !== controle) return;

        var documento = new DOMParser().parseFromString(html, 'text/html');
        var novo      = documento.getElementById('ldocResultados');
        var alvo      = document.getElementById('ldocResultados');

        if (!novo || !alvo) {
          throw new Error('A resposta do servidor não contém a listagem. Verifique a página no servidor.');
        }

        alvo.innerHTML = novo.innerHTML;

        if (window.history && window.history.replaceState) {
          window.history.replaceState(null, '', url);
        }
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        mostrarErro((err && err.message) || 'Não foi possível atualizar a listagem.');
      })
      .then(function () {
        if (reqAtual === controle) {
          reqAtual = null;
          area.classList.remove('ldoc-carregando');
        }
      });
  }

  /* Paginação e botão Limpar */
  area.addEventListener('click', function (ev) {
    var link = ev.target.closest('a[data-ldoc-link]');
    if (link) {
      ev.preventDefault();
      carregar(link.getAttribute('href'));
      var alvo = document.getElementById('ldocResultados');
      if (alvo) alvo.scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }

    var limpar = ev.target.closest('#ldocBtnLimpar');
    if (limpar) {
      ev.preventDefault();
      var c = campos();
      if (c.busca) c.busca.value = '';
      if (c.doc)   c.doc.value = '';
      if (c.loc)   c.loc.value = '';
      modoTodos = false;
      carregar(urlAtual());
    }
  });

  /* Pesquisar (Enter ou botão) e Mostrar todos */
  area.addEventListener('submit', function (ev) {
    if (!ev.target || ev.target.id !== 'ldocForm') return;
    ev.preventDefault();

    var botao = ev.submitter;
    modoTodos = !!(botao && botao.name === 'modo' && botao.value === 'todos');

    if (modoTodos) {
      // Mostrar todos ignora os filtros preenchidos
      var c = campos();
      if (c.busca) c.busca.value = '';
      if (c.doc)   c.doc.value = '';
      if (c.loc)   c.loc.value = '';
    }

    carregar(urlAtual());
  });

  /* Trocar o tipo ou o local atualiza a listagem */
  area.addEventListener('change', function (ev) {
    if (!ev.target) return;
    if (ev.target.id === 'ldocSelectDocumento' || ev.target.id === 'ldocSelectLocal') {
      carregar(urlAtual());
    }
  });

  /* Digitação no campo de aluno, com pequena pausa para não buscar a cada tecla */
  area.addEventListener('input', function (ev) {
    if (!ev.target || ev.target.id !== 'ldocCampoBusca') return;

    clearTimeout(timerBusca);
    timerBusca = setTimeout(function () {
      carregar(urlAtual());
    }, 300);
  });
})();