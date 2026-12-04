(function () {
  'use strict';

  var formFiltro     = document.getElementById('formFiltrosDias');
  var areaResultados = document.getElementById('areaResultadosDias');

  if (!formFiltro || !areaResultados) return;

  var anoPadrao = parseInt(
    (formFiltro.dataset && formFiltro.dataset.anoPadrao) || String(new Date().getFullYear()),
    10
  ) || new Date().getFullYear();
  var reqAtual = null;

  /* ============ Leitura segura das respostas AJAX ============ */
  function lerRespostaJson(resp) {
    return resp.text().then(function (txt) {
      var bruto = String(txt || '');
      var ini = bruto.indexOf('<!--HP_JSON_INI-->');
      var fim = bruto.lastIndexOf('<!--HP_JSON_FIM-->');
      if (ini !== -1 && fim > ini) {
        bruto = bruto.substring(ini + 18, fim);
      }
      var data = null;
      try {
        data = JSON.parse(bruto);
      } catch (e) {
        data = null;
        console.error('Resposta não-JSON do servidor (HTTP ' + resp.status + '):', String(txt || '').slice(0, 2000));
      }
      return { ok: resp.ok, status: resp.status, data: data };
    });
  }

  /* ============ Filtros: ano, professor, período, disciplina, sala e turno ============ */
  var CAMPOS_FILTRO = [
    'filtro_ano',
    'filtro_professor',
    'filtro_periodo',
    'filtro_disciplina',
    'filtro_sala',
    'filtro_turno'
  ];

  function lerFiltros() {
    var f = {};
    CAMPOS_FILTRO.forEach(function (nome) {
      var el = formFiltro ? formFiltro.elements[nome] : null;
      f[nome] = el ? String(el.value).trim() : '';
    });
    if (!formFiltro || !formFiltro.elements.filtro_ano) f.filtro_ano = String(anoPadrao);
    return f;
  }

  function filtrosPadrao() {
    var f = {};
    CAMPOS_FILTRO.forEach(function (nome) { f[nome] = ''; });
    f.filtro_ano = String(anoPadrao);
    return f;
  }

  function temFiltro(f) {
    return f.filtro_professor !== '' || f.filtro_periodo !== '' || f.filtro_disciplina !== '' ||
           f.filtro_sala !== '' || f.filtro_turno !== '' ||
           (f.filtro_ano !== '' && f.filtro_ano !== String(anoPadrao));
  }

  function construirUrlConsulta(f, pagina) {
    var p = parseInt(pagina || '1', 10);
    if (isNaN(p) || p < 1) p = 1;

    var visiveis = new URLSearchParams();
    visiveis.set('pagina', 'diario/conSabados');
    visiveis.set('filtro_ano', f.filtro_ano);
    ['filtro_professor', 'filtro_periodo', 'filtro_disciplina', 'filtro_sala', 'filtro_turno'].forEach(function (nome) {
      if (f[nome] !== '') visiveis.set(nome, f[nome]);
    });
    if (p > 1) visiveis.set('p', String(p));

    var ajax = new URLSearchParams(visiveis.toString());
    ajax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + visiveis.toString(),
      urlAjax: 'blank.php?' + ajax.toString()
    };
  }

  function atualizarBotaoLimpar(f) {
    var btnLimpar = formFiltro.querySelector('.alunos-limpar');
    var ativo = temFiltro(f);

    if (ativo && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=diario/conSabados';
      link.textContent = 'Limpar';
      formFiltro.appendChild(link);
    } else if (!ativo && btnLimpar) {
      btnLimpar.remove();
    }
  }

  function carregarResultadosSemPiscar(filtros, pagina) {
    var f = filtros || lerFiltros();
    var urls = construirUrlConsulta(f, pagina);

    if (typeof window.fetch !== 'function') {
      window.location.href = urls.urlVisivel;
      return Promise.resolve();
    }

    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');
    atualizarBotaoLimpar(f);

    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState(null, '', urls.urlVisivel);
    }

    return fetch(urls.urlAjax, {
      method: 'GET',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      cache: 'no-store',
      credentials: 'same-origin',
      signal: controller ? controller.signal : undefined
    })
      .then(lerRespostaJson)
      .then(function (res) {
        var data = res.data;
        if (!data || data.sucesso !== true || typeof data.html !== 'string') {
          window.location.href = urls.urlVisivel;
          return;
        }
        areaResultados.innerHTML = data.html;
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        window.location.href = urls.urlVisivel;
      })
      .finally(function () {
        if (reqAtual === controller) {
          reqAtual = null;
          areaResultados.classList.remove('is-atualizando');
        }
      });
  }

  formFiltro.addEventListener('submit', function (ev) {
    ev.preventDefault();
    carregarResultadosSemPiscar(lerFiltros(), 1);
  });

  formFiltro.addEventListener('click', function (ev) {
    var linkLimpar = ev.target.closest('.alunos-limpar');
    if (!linkLimpar) return;
    ev.preventDefault();
    var padrao = filtrosPadrao();
    CAMPOS_FILTRO.forEach(function (nome) {
      var el = formFiltro.elements[nome];
      if (el) el.value = padrao[nome];
    });
    carregarResultadosSemPiscar(padrao, 1);
  });

  CAMPOS_FILTRO.forEach(function (nome) {
    var sel = formFiltro.elements[nome];
    if (!sel) return;
    sel.addEventListener('change', function () {
      carregarResultadosSemPiscar(lerFiltros(), 1);
    });
  });

  /* ============ Paginação ============ */
  areaResultados.addEventListener('click', function (ev) {
    var linkPag = ev.target.closest('.paginacao-alunos a');
    if (!linkPag) return;

    var liPai = linkPag.closest('li');
    if (liPai && (liPai.classList.contains('disabled') || liPai.classList.contains('active'))) {
      ev.preventDefault();
      return;
    }
    try {
      var urlObj  = new URL(linkPag.href, window.location.origin);
      var pagAlvo = parseInt(urlObj.searchParams.get('p') || '1', 10);
      ev.preventDefault();
      carregarResultadosSemPiscar(lerFiltros(), isNaN(pagAlvo) ? 1 : pagAlvo);
    } catch (e) {
      /* deixa seguir se URL inválida */
    }
  });
})();