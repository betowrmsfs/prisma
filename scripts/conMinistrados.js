(function () {
  'use strict';

  var formFiltro      = document.getElementById('formFiltroMinistrados');
  var selectProfessor = document.getElementById('selectProfessorMinistrado');
  var selectAno       = document.getElementById('selectAnoMinistrado');
  var selectCelula    = document.getElementById('selectCelulaMinistrado');
  var selectSerie     = document.getElementById('selectSerieMinistrado');
  var selectPeriodo   = document.getElementById('selectPeriodoMinistrado');
  var selectDisc      = document.getElementById('selectDisciplinaMinistrado');
  var selectSala      = document.getElementById('selectSalaMinistrado');
  var areaResultados  = document.getElementById('areaResultadosMinistrados');
  var subtituloAno    = document.getElementById('subtituloAnoMinistrado');

  if (!formFiltro || !areaResultados) return;

  var reqAtual  = null;
  var anoPadrao = selectAno ? String(selectAno.dataset.anoPadrao || new Date().getFullYear()) : String(new Date().getFullYear());

  function lerFiltros() {
    return {
      filtro_professor:  selectProfessor ? String(selectProfessor.value || '').trim() : '',
      filtro_ano:        selectAno     ? String(selectAno.value || '').trim()     : anoPadrao,
      filtro_celula:     selectCelula  ? String(selectCelula.value || '').trim()  : '',
      filtro_serie:      selectSerie   ? String(selectSerie.value || '').trim()   : '',
      filtro_periodo:    selectPeriodo ? String(selectPeriodo.value || '').trim() : '',
      filtro_disciplina: selectDisc    ? String(selectDisc.value || '').trim()    : '',
      filtro_sala_id:    selectSala    ? String(selectSala.value || '').trim()    : ''
    };
  }

  function filtrosCompletosParaSala(f) {
    var dados = f || lerFiltros();
    return (
      parseInt(dados.filtro_serie || '0', 10) > 0 &&
      parseInt(dados.filtro_periodo || '0', 10) > 0 &&
      parseInt(dados.filtro_disciplina || '0', 10) > 0
    );
  }

  function setSelectHabilitado(selectEl, habilitado) {
    if (!selectEl) return;
    selectEl.disabled = !habilitado;
    var wrap = selectEl.closest('.min-select-campo');
    if (wrap) {
      wrap.classList.toggle('is-disabled', !habilitado);
    }
  }

  function atualizarEstadoControles(f) {
    var dados  = f || lerFiltros();
    var discOk = filtrosCompletosParaSala(dados);

    setSelectHabilitado(selectSerie, true);
    setSelectHabilitado(selectPeriodo, true);
    setSelectHabilitado(selectDisc, true);
    setSelectHabilitado(selectSala, discOk);
  }

  function sincronizarOptions(selectEl, opcoes, valorAtual, textoPlaceholder) {
    if (!selectEl) return;
    var primeiroTexto = textoPlaceholder || (selectEl.options.length > 0 ? selectEl.options[0].textContent : '-- Selecione --');
    selectEl.innerHTML = '';

    var optVazio = document.createElement('option');
    optVazio.value = '';
    optVazio.textContent = primeiroTexto;
    selectEl.appendChild(optVazio);

    var encontrado = false;
    (opcoes || []).forEach(function (item) {
      var opt = document.createElement('option');
      opt.value = String(item.id);
      opt.textContent = String(item.label);
      if (valorAtual !== '' && String(item.id) === String(valorAtual)) {
        opt.selected = true;
        encontrado = true;
      }
      selectEl.appendChild(opt);
    });

    if (!encontrado) {
      selectEl.value = '';
    }
  }

  function construirUrlConsulta(opcoes) {
    var opts = opcoes || {};
    var atual = lerFiltros();
    var f = {
      filtro_professor:  opts.filtro_professor  !== undefined ? String(opts.filtro_professor).trim()  : atual.filtro_professor,
      filtro_ano:        opts.filtro_ano        !== undefined ? String(opts.filtro_ano).trim()        : atual.filtro_ano,
      filtro_celula:     opts.filtro_celula     !== undefined ? String(opts.filtro_celula).trim()     : atual.filtro_celula,
      filtro_serie:      opts.filtro_serie      !== undefined ? String(opts.filtro_serie).trim()      : atual.filtro_serie,
      filtro_periodo:    opts.filtro_periodo    !== undefined ? String(opts.filtro_periodo).trim()    : atual.filtro_periodo,
      filtro_disciplina: opts.filtro_disciplina !== undefined ? String(opts.filtro_disciplina).trim() : atual.filtro_disciplina,
      filtro_sala_id:    opts.filtro_sala_id    !== undefined ? String(opts.filtro_sala_id).trim()    : atual.filtro_sala_id
    };

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'diario/conMinistrados');
    if (f.filtro_professor)  paramsVisiveis.set('filtro_professor', f.filtro_professor);
    if (f.filtro_ano)        paramsVisiveis.set('filtro_ano', f.filtro_ano);
    if (f.filtro_celula)     paramsVisiveis.set('filtro_celula', f.filtro_celula);
    if (f.filtro_serie)      paramsVisiveis.set('filtro_serie', f.filtro_serie);
    if (f.filtro_periodo)    paramsVisiveis.set('filtro_periodo', f.filtro_periodo);
    if (f.filtro_disciplina) paramsVisiveis.set('filtro_disciplina', f.filtro_disciplina);
    if (f.filtro_sala_id)    paramsVisiveis.set('filtro_sala_id', f.filtro_sala_id);

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax: 'blank.php?' + paramsAjax.toString(),
      filtros: f
    };
  }

  function atualizarBotaoLimpar(f) {
    var btnLimpar = formFiltro.querySelector('.alunos-limpar');
    var temFiltro = !!(
      f.filtro_professor ||
      (f.filtro_ano && f.filtro_ano !== anoPadrao) ||
      f.filtro_celula ||
      f.filtro_serie ||
      f.filtro_periodo ||
      f.filtro_disciplina ||
      f.filtro_sala_id
    );

    if (temFiltro && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=diario/conMinistrados';
      link.textContent = 'Limpar';
      var linhaInferior = formFiltro.querySelector('.min-filtros-linha-inferior') || formFiltro;
      linhaInferior.appendChild(link);
    } else if (!temFiltro && btnLimpar) {
      btnLimpar.remove();
    }
  }

  function carregarResultadosSemPiscar(opcoes) {
    var urls = construirUrlConsulta(opcoes);
    var f = urls.filtros;

    atualizarBotaoLimpar(f);
    atualizarEstadoControles(f);

    if (subtituloAno && f.filtro_ano) {
      subtituloAno.textContent = 'Conteúdos lançados por sala · Ano ' + f.filtro_ano;
    }

    if (typeof window.fetch !== 'function') {
      window.location.href = urls.urlVisivel;
      return;
    }

    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');

    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState(null, '', urls.urlVisivel);
    }

    fetch(urls.urlAjax, {
      method: 'GET',
      credentials: 'same-origin',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      signal: controller ? controller.signal : undefined
    })
      .then(function (resp) {
        if (!resp.ok) throw new Error('Falha na consulta: HTTP ' + resp.status);
        return resp.text();
      })
      .then(function (rawText) {
        var data = null;
        try {
          data = JSON.parse(rawText);
        } catch (parseErr) {
          throw new Error('Resposta AJAX inválida');
        }

        if (!data || data.sucesso !== true || typeof data.html !== 'string') {
          window.location.href = urls.urlVisivel;
          return;
        }

        areaResultados.innerHTML = data.html;

        var filtrosEfetivos = data.filtros ? Object.assign({}, f, {
          filtro_professor:  data.filtros.filtro_professor  !== undefined && parseInt(data.filtros.filtro_professor, 10) > 0 ? String(data.filtros.filtro_professor) : f.filtro_professor,
          filtro_serie:      data.filtros.filtro_serie      !== undefined ? String(data.filtros.filtro_serie || '')      : f.filtro_serie,
          filtro_periodo:    data.filtros.filtro_periodo    !== undefined ? String(data.filtros.filtro_periodo || '')    : f.filtro_periodo,
          filtro_disciplina: data.filtros.filtro_disciplina !== undefined ? String(data.filtros.filtro_disciplina || '') : f.filtro_disciplina,
          filtro_sala_id:    data.filtros.filtro_sala_id    !== undefined ? String(data.filtros.filtro_sala_id || '')    : f.filtro_sala_id
        }) : f;

        if (data.opcoes) {
          var discOk = filtrosCompletosParaSala(filtrosEfetivos);

          sincronizarOptions(
            selectSerie,
            data.opcoes.series,
            filtrosEfetivos.filtro_serie,
            '-- Série --'
          );
          sincronizarOptions(
            selectPeriodo,
            data.opcoes.periodos,
            filtrosEfetivos.filtro_periodo,
            '-- Período --'
          );
          sincronizarOptions(
            selectDisc,
            data.opcoes.disciplinas,
            filtrosEfetivos.filtro_disciplina,
            '-- Disciplina --'
          );
          sincronizarOptions(
            selectSala,
            data.opcoes.salas,
            filtrosEfetivos.filtro_sala_id,
            discOk ? '-- Escolha uma Sala para consultar os conteúdos --' : '-- Selecione Série, Período e Disciplina para carregar as salas --'
          );
          if (selectSala) {
            selectSala.value = filtrosEfetivos.filtro_sala_id || '';
          }
        }

        atualizarEstadoControles(filtrosEfetivos);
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
    carregarResultadosSemPiscar();
  });

  formFiltro.addEventListener('click', function (ev) {
    var linkLimpar = ev.target.closest('.alunos-limpar');
    if (!linkLimpar) return;
    ev.preventDefault();
    if (selectProfessor) selectProfessor.value = '';
    if (selectAno)     selectAno.value     = anoPadrao;
    if (selectCelula)  selectCelula.value  = '';
    if (selectSerie)   selectSerie.value   = '';
    if (selectPeriodo) selectPeriodo.value = '';
    if (selectDisc)    selectDisc.value    = '';
    if (selectSala)    selectSala.value    = '';
    carregarResultadosSemPiscar({
      filtro_professor: '',
      filtro_ano: anoPadrao,
      filtro_celula: '',
      filtro_serie: '',
      filtro_periodo: '',
      filtro_disciplina: '',
      filtro_sala_id: ''
    });
  });

  if (selectProfessor) {
    selectProfessor.addEventListener('change', function () {
      if (selectSala) selectSala.value = '';
      carregarResultadosSemPiscar({
        filtro_professor: selectProfessor.value,
        filtro_sala_id: ''
      });
    });
  }

  if (selectAno) {
    selectAno.addEventListener('change', function () {
      if (selectSala) selectSala.value = '';
      carregarResultadosSemPiscar({
        filtro_ano: selectAno.value,
        filtro_sala_id: ''
      });
    });
  }

  if (selectCelula) {
    selectCelula.addEventListener('change', function () {
      if (selectSala) selectSala.value = '';
      carregarResultadosSemPiscar({
        filtro_celula: selectCelula.value,
        filtro_sala_id: ''
      });
    });
  }

  if (selectSerie) {
    selectSerie.addEventListener('change', function () {
      if (selectSala) selectSala.value = '';
      carregarResultadosSemPiscar({
        filtro_serie: selectSerie.value,
        filtro_sala_id: ''
      });
    });
  }

  if (selectPeriodo) {
    selectPeriodo.addEventListener('change', function () {
      if (selectSala) selectSala.value = '';
      carregarResultadosSemPiscar({
        filtro_periodo: selectPeriodo.value,
        filtro_sala_id: ''
      });
    });
  }

  if (selectDisc) {
    selectDisc.addEventListener('change', function () {
      if (selectSala) selectSala.value = '';
      carregarResultadosSemPiscar({
        filtro_disciplina: selectDisc.value,
        filtro_sala_id: ''
      });
    });
  }

  if (selectSala) {
    selectSala.addEventListener('change', function () {
      carregarResultadosSemPiscar({
        filtro_sala_id: selectSala.value
      });
    });
  }

  atualizarEstadoControles(lerFiltros());
})();