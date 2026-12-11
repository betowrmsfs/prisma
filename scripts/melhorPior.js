/* ==========================================================================
   PRISMA - Scripts de Melhores e Piores Notas
   Caminho: /prisma/scripts/melhorPior.js
   ========================================================================== */
(function () {
  'use strict';

  var TEMPO_TOAST = 2400;
  var ALERTA_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: 'rgba(241, 245, 249, 0.72)',
    customClass: {
      popup: 'swal-fil-popup',
      title: 'swal-fil-titulo',
      confirmButton: 'swal-fil-btn',
      cancelButton: 'swal-fil-btn'
    }
  };

  function mostrarToast(titulo, texto) {
    var area = document.getElementById('aluno-toast-area');
    if (!area) {
      area = document.createElement('div');
      area.id = 'aluno-toast-area';
      area.className = 'aluno-toast-area';
      document.body.appendChild(area);
    }

    var toast = document.createElement('div');
    toast.className = 'aluno-toast';
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');

    var icone = document.createElement('div');
    icone.className = 'aluno-toast-icone';
    var iEl = document.createElement('i');
    iEl.className = 'ti ti-check';
    iEl.setAttribute('aria-hidden', 'true');
    icone.appendChild(iEl);

    var corpo = document.createElement('div');
    corpo.className = 'aluno-toast-corpo';

    var tituloEl = document.createElement('span');
    tituloEl.className = 'aluno-toast-titulo';
    tituloEl.textContent = titulo;

    var textoEl = document.createElement('span');
    textoEl.className = 'aluno-toast-texto';
    textoEl.textContent = texto;

    corpo.appendChild(tituloEl);
    corpo.appendChild(textoEl);

    var barra = document.createElement('div');
    barra.className = 'aluno-toast-barra';

    var progresso = document.createElement('div');
    progresso.className = 'aluno-toast-progresso';
    progresso.style.animationDuration = TEMPO_TOAST + 'ms';

    barra.appendChild(progresso);

    toast.appendChild(icone);
    toast.appendChild(corpo);
    toast.appendChild(barra);
    area.appendChild(toast);

    var encerrado = false;

    function sair() {
      if (encerrado) return;
      encerrado = true;
      toast.classList.add('is-saindo');
      setTimeout(function () {
        if (toast.parentNode) {
          toast.parentNode.removeChild(toast);
        }
      }, 350);
    }

    var timer = setTimeout(sair, TEMPO_TOAST);
    toast.addEventListener('click', function () {
      clearTimeout(timer);
      sair();
    });
  }

  function avisar(icone, titulo, texto) {
    if (window.Swal) {
      return Swal.fire(Object.assign({}, ALERTA_BASE, {
        icon: icone,
        title: titulo,
        text: texto
      }));
    }
    window.alert(titulo + (texto ? '\n' + texto : ''));
    return Promise.resolve();
  }

  var flashEl = document.getElementById('flashPontuacaoData');
  if (flashEl) {
    if (flashEl.dataset.tipo === 'toast') {
      mostrarToast(flashEl.dataset.titulo || 'Sucesso!', flashEl.dataset.texto || '');
    } else if (flashEl.dataset.tipo === 'error' || flashEl.dataset.tipo === 'erro') {
      avisar('error', flashEl.dataset.titulo || 'Erro!', flashEl.dataset.texto || '');
    }
  }

  var form = document.getElementById('formPontuacaoGeral');
  var selectPeriodo = document.getElementById('selectPeriodoId');
  var selectCelula = document.getElementById('selectCelulaId');
  var selectConcurso = document.getElementById('selectConcursoId');
  var selectSerie = document.getElementById('selectSerieId');
  var selectSala = document.getElementById('selectSalaId');
  var gradeDivisoes = null;
  var selectDisciplina = document.getElementById('selectDisciplinaId');

  if (!form || !selectPeriodo || !selectCelula || !selectConcurso || !selectSerie || !selectSala || !selectDisciplina) {
    return;
  }

  var cfg = window.__PONTUACAO_CONFIG__ || {};
  var endpointAjax = cfg.endpointAjax || 'blank.php?pagina=simulados/melhorPior';
  var disciplinaAtiva = selectDisciplina.value || cfg.disciplinaSelecionada || '';

  selectDisciplina.addEventListener('change', function () {
    disciplinaAtiva = this.value || '';
  });

  function montarUrlAjax(paramsObj) {
    var sep = endpointAjax.indexOf('?') === -1 ? '?' : '&';
    var partes = [];
    Object.keys(paramsObj).forEach(function (k) {
      partes.push(encodeURIComponent(k) + '=' + encodeURIComponent(paramsObj[k]));
    });
    return endpointAjax + sep + partes.join('&');
  }

  // Localiza o JSON mesmo que o servidor envie HTML antes dele
  function extrairJson(texto) {
    var inicio = texto.lastIndexOf('{"sucesso":');
    if (inicio === -1) {
      throw new Error('O servidor não devolveu uma resposta válida. Verifique se a sessão expirou ou se há erro no log do PHP.');
    }
    return JSON.parse(texto.slice(inicio).trim());
  }

  function consultarAjax(paramsObj) {
    return fetch(montarUrlAjax(paramsObj), {
      method: 'GET',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      cache: 'no-store',
      credentials: 'same-origin'
    })
      .then(function (r) {
        if (!r.ok) {
          throw new Error('Falha na consulta (HTTP ' + r.status + ').');
        }
        return r.text();
      })
      .then(extrairJson);
  }

  function resetarConcurso() {
    selectConcurso.innerHTML = '<option value="">Selecione primeiro a célula...</option>';
    selectConcurso.disabled = true;
    renderizarDivisoes([], '');
  }

  function resetarSeries() {
    selectSerie.innerHTML = '<option value="">Selecione primeiro a célula...</option>';
    selectSerie.disabled = true;
  }

  function resetarSalas() {
    selectSala.innerHTML = '<option value="">Selecione primeiro a célula...</option>';
    selectSala.disabled = true;
  }

  // Preenche o dropdown de disciplinas com as divisões do concurso sem perder a seleção
  function renderizarDivisoes(divisoes, disciplinaPrevia) {
    var alvo = (typeof disciplinaPrevia === 'string' && disciplinaPrevia !== '')
      ? disciplinaPrevia
      : (selectDisciplina.value || disciplinaAtiva || '');

    var codigos = [];
    (divisoes || []).forEach(function (d) {
      if (d && d.codigo && codigos.indexOf(d.codigo) === -1) {
        codigos.push(d.codigo);
      }
    });

    if (codigos.length === 0 && selectDisciplina.options.length > 1) {
      for (var i = 0; i < selectDisciplina.options.length; i++) {
        var valOpt = selectDisciplina.options[i].value;
        if (valOpt && valOpt !== '__media__' && codigos.indexOf(valOpt) === -1) {
          codigos.push(valOpt);
        }
      }
    }

    selectDisciplina.innerHTML = '';
    var vazio = new Option(codigos.length ? 'Selecione a disciplina...' : 'Selecione primeiro o concurso...', '');
    selectDisciplina.add(vazio);

    if (codigos.length) {
      var optMedia = new Option('Média Geral', '__media__');
      if (alvo === '__media__') {
        optMedia.selected = true;
      }
      selectDisciplina.add(optMedia);
    }

    codigos.forEach(function (c) {
      var opt = new Option(c, c);
      if (alvo === c) {
        opt.selected = true;
      }
      selectDisciplina.add(opt);
    });

    selectDisciplina.disabled = codigos.length === 0;
    if (alvo !== '') {
      selectDisciplina.value = alvo;
      disciplinaAtiva = selectDisciplina.value || alvo;
    }
  }

  function carregarDivisoes(concursoId, disciplinaPrevia) {
    var idNum = parseInt(concursoId || '0', 10);
    if (!idNum) {
      renderizarDivisoes([], disciplinaPrevia);
      return;
    }

    if (gradeDivisoes) {
      gradeDivisoes.innerHTML = '<p class="card-note">Carregando divisões da prova...</p>';
    }

    consultarAjax({ acao_ajax: 'divisoes', concurso_id: idNum })
      .then(function (data) {
        if (!data.sucesso) {
          renderizarDivisoes([], disciplinaPrevia);
          return;
        }
        renderizarDivisoes(data.divisoes || [], disciplinaPrevia);
      })
      .catch(function (err) {
        console.error('melhorPior - divisoes:', err);
        renderizarDivisoes([], disciplinaPrevia);
      });
  }

  function carregarConcursos(periodoId, celulaId, concursoPrevio, disciplinaPrevia) {
    var pId = parseInt(periodoId || '0', 10);
    var cId = parseInt(celulaId || '0', 10);
    if (!pId || !cId) {
      resetarConcurso();
      return;
    }

    selectConcurso.innerHTML = '<option value="">Carregando concursos...</option>';
    selectConcurso.disabled = true;

    consultarAjax({ acao_ajax: 'concursos', periodo_id: pId, celula_id: cId })
      .then(function (data) {
        selectConcurso.innerHTML = '';
        var optVazio = document.createElement('option');
        optVazio.value = '';
        if (!data.sucesso || !Array.isArray(data.concursos) || data.concursos.length === 0) {
          optVazio.textContent = 'Nenhum concurso encontrado';
          selectConcurso.appendChild(optVazio);
          renderizarDivisoes([], '');
          return;
        }

        optVazio.textContent = 'Selecione o concurso...';
        selectConcurso.appendChild(optVazio);

        var selecionadoId = '';
        data.concursos.forEach(function (co) {
          var opt = document.createElement('option');
          opt.value = String(co.id);
          opt.textContent = (co.rotulo || co.descricao || ('Concurso #' + co.id)) + ' (#' + co.id + ')';
          if (concursoPrevio && String(co.id) === String(concursoPrevio)) {
            opt.selected = true;
            selecionadoId = String(co.id);
          }
          selectConcurso.appendChild(opt);
        });

        selectConcurso.disabled = false;
        if (selecionadoId !== '') {
          carregarDivisoes(selecionadoId, disciplinaPrevia);
        } else {
          renderizarDivisoes([], disciplinaPrevia);
        }
      })
      .catch(function (err) {
        console.error('melhorPior - concursos:', err);
        selectConcurso.innerHTML = '<option value="">Erro ao carregar concursos</option>';
        renderizarDivisoes([], disciplinaPrevia);
      });
  }

  function carregarSeries(celulaId, seriePrevia) {
    var cId = parseInt(celulaId || '0', 10);
    if (!cId) {
      resetarSeries();
      return;
    }

    selectSerie.innerHTML = '<option value="">Carregando séries...</option>';
    selectSerie.disabled = true;

    consultarAjax({ acao_ajax: 'series', celula_id: cId })
      .then(function (data) {
        selectSerie.innerHTML = '';

        var optPadrao = document.createElement('option');
        optPadrao.value = '';
        optPadrao.textContent = 'Todas as séries da célula...';
        selectSerie.appendChild(optPadrao);

        var seriesLista = (data && data.sucesso && Array.isArray(data.series)) ? data.series : [];
        seriesLista.forEach(function (sr) {
          var opt = document.createElement('option');
          opt.value = String(sr.id);
          opt.textContent = sr.descricao || ('Série #' + sr.id);
          if (seriePrevia && String(sr.id) === String(seriePrevia)) {
            opt.selected = true;
          }
          selectSerie.appendChild(opt);
        });

        selectSerie.disabled = false;
      })
      .catch(function (err) {
        console.error('melhorPior - series:', err);
        selectSerie.innerHTML = '<option value="">Erro ao carregar séries</option>';
      });
  }

  function carregarSalas(celulaId, salaPrevia) {
    var cId = parseInt(celulaId || '0', 10);
    if (!cId) {
      resetarSalas();
      return;
    }

    selectSala.innerHTML = '<option value="">Carregando salas...</option>';
    selectSala.disabled = true;

    consultarAjax({ acao_ajax: 'salas', celula_id: cId })
      .then(function (data) {
        selectSala.innerHTML = '';

        var optPadrao = document.createElement('option');
        optPadrao.value = '';
        optPadrao.textContent = 'Selecione a sala...';
        selectSala.appendChild(optPadrao);

        var optTodas = document.createElement('option');
        optTodas.value = '__TODAS__';
        optTodas.textContent = 'TODAS AS SALAS';
        if (salaPrevia === '__TODAS__') {
          optTodas.selected = true;
        }
        selectSala.appendChild(optTodas);

        var salas = (data && data.sucesso && Array.isArray(data.salas)) ? data.salas : [];
        salas.forEach(function (sala) {
          var opt = document.createElement('option');
          opt.value = String(sala.id);
          opt.textContent = sala.gstp;
          if (salaPrevia && salaPrevia !== '__TODAS__' && String(sala.id) === String(salaPrevia)) {
            opt.selected = true;
          }
          selectSala.appendChild(opt);
        });

        selectSala.disabled = false;
      })
      .catch(function (err) {
        console.error('melhorPior - salas:', err);
        selectSala.innerHTML = '<option value="">Erro ao carregar salas</option>';
      });
  }

  function carregarCelulas(periodoId, celulaPrevia, concursoPrevia, seriePrevia, salaPrevia, disciplinaPrevia) {
    var pId = parseInt(periodoId || '0', 10);
    if (!pId) {
      selectCelula.innerHTML = '<option value="">Selecione primeiro o período...</option>';
      selectCelula.disabled = true;
      resetarConcurso();
      resetarSeries();
      resetarSalas();
      return;
    }

    selectCelula.innerHTML = '<option value="">Carregando células...</option>';
    selectCelula.disabled = true;

    consultarAjax({ acao_ajax: 'celulas', periodo_id: pId })
      .then(function (data) {
        selectCelula.innerHTML = '';
        var optVazio = document.createElement('option');
        optVazio.value = '';

        if (!data.sucesso || !Array.isArray(data.celulas) || data.celulas.length === 0) {
          optVazio.textContent = 'Nenhuma célula encontrada para este período';
          selectCelula.appendChild(optVazio);
          resetarConcurso();
          resetarSeries();
          resetarSalas();
          return;
        }

        optVazio.textContent = 'Selecione a célula...';
        selectCelula.appendChild(optVazio);

        var celulaAtiva = '';
        data.celulas.forEach(function (cel) {
          var opt = document.createElement('option');
          opt.value = String(cel.id);
          opt.textContent = cel.descricao;
          if (celulaPrevia && String(cel.id) === String(celulaPrevia)) {
            opt.selected = true;
            celulaAtiva = String(cel.id);
          }
          selectCelula.appendChild(opt);
        });

        selectCelula.disabled = false;
        if (celulaAtiva !== '') {
          carregarConcursos(pId, celulaAtiva, concursoPrevia, disciplinaPrevia);
          carregarSeries(celulaAtiva, seriePrevia);
          carregarSalas(celulaAtiva, salaPrevia);
        } else {
          resetarConcurso();
          resetarSeries();
          resetarSalas();
        }
      })
      .catch(function (err) {
        console.error('melhorPior - celulas:', err);
        selectCelula.innerHTML = '<option value="">Erro ao carregar células</option>';
        resetarConcurso();
        resetarSeries();
        resetarSalas();
      });
  }

  selectPeriodo.addEventListener('change', function () {
    disciplinaAtiva = '';
    resetarConcurso();
    resetarSeries();
    resetarSalas();
    carregarCelulas(this.value, '', '', '', '', '');
  });

  selectCelula.addEventListener('change', function () {
    disciplinaAtiva = '';
    carregarConcursos(selectPeriodo.value, this.value, '', '');
    carregarSeries(this.value, '');
    carregarSalas(this.value, '');
  });

  selectConcurso.addEventListener('change', function () {
    carregarDivisoes(this.value, selectDisciplina.value || disciplinaAtiva);
  });

  if (selectPeriodo.value) {
    if (selectCelula.options.length <= 1) {
      carregarCelulas(
        selectPeriodo.value,
        cfg.celulaSelecionada || '',
        cfg.concursoSelecionado || '',
        cfg.serieSelecionada || '',
        cfg.salaSelecionada || '',
        disciplinaAtiva
      );
    } else if (selectCelula.value) {
      carregarConcursos(selectPeriodo.value, selectCelula.value, cfg.concursoSelecionado || '', disciplinaAtiva);
      if (selectSerie.options.length <= 1) {
        carregarSeries(selectCelula.value, cfg.serieSelecionada || '');
      }
      if (selectSala.options.length <= 2) {
        carregarSalas(selectCelula.value, cfg.salaSelecionada || '');
      }
    }
  } else if (selectConcurso.value && selectDisciplina.options.length > 1) {
    renderizarDivisoes([], disciplinaAtiva);
  }

  function baixarArquivo(base64, nome, mime) {
    var binario = window.atob(base64);
    var bytes = new Uint8Array(binario.length);
    for (var i = 0; i < binario.length; i++) {
      bytes[i] = binario.charCodeAt(i);
    }

    var url = URL.createObjectURL(new Blob([bytes], { type: mime }));
    var link = document.createElement('a');
    link.href = url;
    link.download = nome;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);

    setTimeout(function () {
      URL.revokeObjectURL(url);
    }, 1000);
  }

  var btnPdf = document.getElementById('btnExportarPdf');
  if (!btnPdf) return;

  btnPdf.addEventListener('click', function () {
    var dados = new FormData();
    Object.keys(cfg.filtrosPdf).forEach(function (k) {
      dados.append(k, cfg.filtrosPdf[k]);
    });
    btnPdf.disabled = true;

    fetch(endpointAjax, { method: 'POST', body: dados, cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) {
        if (!r.ok) throw new Error('Falha ao gerar o PDF (HTTP ' + r.status + ').');
        return r.text();
      })
      .then(extrairJson)
      .then(function (data) {
        if (!data.sucesso) throw new Error(data.mensagem || 'Não foi possível gerar o PDF.');
        baixarArquivo(data.conteudo, data.nome, data.mime);
        mostrarToast('Sucesso!', 'Download iniciado: ' + data.nome);
      })
      .catch(function (err) {
        console.error('melhorPior - pdf:', err);
        avisar('error', 'Erro!', err.message);
      })
      .then(function () {
        btnPdf.disabled = false;
      });
  });
})();
