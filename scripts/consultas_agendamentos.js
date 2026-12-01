(function () {
  'use strict';

  var formFiltro     = document.getElementById('formFiltroConsultas');
  var campoBusca     = document.getElementById('campoBuscaConsulta');
  var campoData      = document.getElementById('campoDataConsulta');
  var selectTurno    = document.getElementById('filtroTurnoConsulta');
  var areaResultados = document.getElementById('areaResultadosConsultas');

  if (!formFiltro || !areaResultados) return;

  var hojeIso        = areaResultados.dataset.hoje || '';
  var reqAtual       = null;
  var debounceBusca  = null;
  var ultimaChaveReq = construirChaveEstado(
    campoBusca ? campoBusca.value : '',
    campoData ? campoData.value : '',
    selectTurno ? selectTurno.value : ''
  );

  function construirChaveEstado(busca, data, turno) {
    return [
      String(busca || '').trim(),
      String(data || '').trim(),
      String(turno || '').trim()
    ].join('||');
  }

  function temFiltroAlémDoPadrao(busca, data, turno) {
    return busca !== '' || turno !== '' || (hojeIso !== '' && data !== hojeIso);
  }

  function construirUrlConsulta(opcoes) {
    var opts  = opcoes || {};
    var busca = opts.busca !== undefined ? String(opts.busca).trim() : (campoBusca ? campoBusca.value.trim() : '');
    var data  = opts.data !== undefined ? String(opts.data).trim() : (campoData ? campoData.value.trim() : '');
    var turno = opts.turno !== undefined ? String(opts.turno).trim() : (selectTurno ? selectTurno.value.trim() : '');

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'agendamentos/consultas');
    if (busca !== '') paramsVisiveis.set('busca', busca);
    if (campoData && (opts.data !== undefined || campoData.value !== hojeIso || data === '')) {
      paramsVisiveis.set('data', data);
    }
    if (turno !== '') paramsVisiveis.set('turno', turno);

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax: 'blank.php?' + paramsAjax.toString()
    };
  }

  function atualizarBotaoLimpar(busca, data, turno) {
    var btnLimpar = formFiltro.querySelector('.alunos-limpar');
    var ativo     = temFiltroAlémDoPadrao(busca, data, turno);

    if (ativo && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=agendamentos/consultas';
      link.textContent = 'Limpar';
      formFiltro.appendChild(link);
    } else if (!ativo && btnLimpar) {
      btnLimpar.remove();
    }
  }

  function aplicarHtmlSemPiscar(novoHtml) {
    if (typeof window.requestAnimationFrame === 'function') {
      window.requestAnimationFrame(function () {
        areaResultados.innerHTML = novoHtml;
      });
    } else {
      areaResultados.innerHTML = novoHtml;
    }
  }

  function carregarResultadosSemPiscar(opcoes, forcar) {
    var opts       = opcoes || {};
    var buscaAtual = opts.busca !== undefined ? String(opts.busca).trim() : (campoBusca ? campoBusca.value.trim() : '');
    var dataAtual  = opts.data !== undefined ? String(opts.data).trim() : (campoData ? campoData.value.trim() : '');
    var turnoAtual = opts.turno !== undefined ? String(opts.turno).trim() : (selectTurno ? selectTurno.value.trim() : '');
    var chaveAtual = construirChaveEstado(buscaAtual, dataAtual, turnoAtual);

    if (!forcar && chaveAtual === ultimaChaveReq) {
      return;
    }

    if (typeof window.fetch !== 'function') {
      var fallback = construirUrlConsulta(opts);
      window.location.href = fallback.urlVisivel;
      return;
    }

    var urls = construirUrlConsulta(opts);

    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');
    atualizarBotaoLimpar(buscaAtual, dataAtual, turnoAtual);

    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState(null, '', urls.urlVisivel);
    }

    fetch(urls.urlAjax, {
      method: 'GET',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      signal: controller ? controller.signal : undefined
    })
      .then(function (resp) {
        if (!resp.ok) throw new Error('Falha na consulta');
        return resp.json();
      })
      .then(function (dataResp) {
        if (!dataResp || dataResp.sucesso !== true || typeof dataResp.html !== 'string') {
          window.location.href = urls.urlVisivel;
          return;
        }
        ultimaChaveReq = chaveAtual;
        aplicarHtmlSemPiscar(dataResp.html);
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
    clearTimeout(debounceBusca);
    carregarResultadosSemPiscar({
      busca: campoBusca ? campoBusca.value : '',
      data: campoData ? campoData.value : '',
      turno: selectTurno ? selectTurno.value : ''
    }, true);
  });

  formFiltro.addEventListener('click', function (ev) {
    var linkLimpar = ev.target.closest('.alunos-limpar');
    if (!linkLimpar) return;
    ev.preventDefault();
    clearTimeout(debounceBusca);
    if (campoBusca) campoBusca.value = '';
    if (campoData) campoData.value = hojeIso;
    if (selectTurno) selectTurno.value = '';
    carregarResultadosSemPiscar({ busca: '', data: hojeIso, turno: '' });
  });

  if (selectTurno) {
    selectTurno.addEventListener('change', function () {
      clearTimeout(debounceBusca);
      carregarResultadosSemPiscar({
        busca: campoBusca ? campoBusca.value : '',
        data: campoData ? campoData.value : '',
        turno: selectTurno.value
      });
    });
  }

  if (campoData) {
    campoData.addEventListener('change', function () {
      clearTimeout(debounceBusca);
      carregarResultadosSemPiscar({
        busca: campoBusca ? campoBusca.value : '',
        data: campoData.value,
        turno: selectTurno ? selectTurno.value : ''
      });
    });
  }

  if (campoBusca) {
    campoBusca.addEventListener('input', function () {
      clearTimeout(debounceBusca);
      var valorDigitado = campoBusca.value;
      debounceBusca = setTimeout(function () {
        carregarResultadosSemPiscar({
          busca: valorDigitado,
          data: campoData ? campoData.value : '',
          turno: selectTurno ? selectTurno.value : ''
        });
      }, 350);
    });
  }
})();