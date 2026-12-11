(function () {
  'use strict';

  function el(id) { return document.getElementById(id); }

  var modal          = el('modalNulo');
  var formFiltro     = el('formFiltroNulo');
  var selectPeriodo  = el('selectPeriodo');
  var selectCelula   = el('selectCelula');
  var selectSerie    = el('selectSerie');
  var selectProva    = el('selectProva');
  var campoBusca     = el('campoBuscaNulo');
  var areaResultados = el('areaResultadosNulo');
  var formPreencher  = el('formPreencherNulo');
  var botaoTodos     = el('btnPreencherTodos');
  var botaoAluno     = el('btnPreencherAluno');

  if (!modal || !formFiltro || !areaResultados || !formPreencher) return;

  var FUNDO_CLARO   = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST   = 2200;
  var reqAtual      = null;
  var reqOpcoes     = {};
  var debounceBusca = null;
  var focoAnterior  = null;
  var raModal       = '';

  var ALERTA_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_CLARO,
    showClass: { popup: 'swal-fil-entrada' },
    customClass: {
      container: 'swal-fil-container',
      popup: 'swal-fil-popup',
      title: 'swal-fil-titulo',
      htmlContainer: 'swal-fil-html',
      actions: 'swal-fil-acoes',
      confirmButton: 'swal-fil-btn',
      cancelButton: 'swal-fil-btn'
    }
  };

  function escaparHtml(texto) {
    var div = document.createElement('div');
    div.textContent = texto == null ? '' : String(texto);
    return div.innerHTML;
  }

  function areaToast() {
    var area = document.getElementById('aluno-toast-area');
    if (!area) {
      area = document.createElement('div');
      area.id = 'aluno-toast-area';
      area.className = 'aluno-toast-area';
      document.body.appendChild(area);
    }
    return area;
  }

  function mostrarToast(titulo, texto) {
    return new Promise(function (resolve) {
      var toast = document.createElement('div');
      toast.className = 'aluno-toast';
      toast.setAttribute('role', 'status');
      toast.setAttribute('aria-live', 'polite');

      var icone = document.createElement('div');
      icone.className = 'aluno-toast-icone';
      var i = document.createElement('i');
      i.className = 'ti ti-check';
      i.setAttribute('aria-hidden', 'true');
      icone.appendChild(i);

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
      areaToast().appendChild(toast);

      var encerrado = false;
      var temporizador = null;

      function sair() {
        if (encerrado) return;
        encerrado = true;
        clearTimeout(temporizador);
        toast.classList.add('is-saindo');
        setTimeout(function () {
          if (toast.parentNode) toast.parentNode.removeChild(toast);
          resolve();
        }, 350);
      }

      temporizador = setTimeout(sair, TEMPO_TOAST);
      toast.addEventListener('click', sair);
    });
  }

  function avisar(icone, titulo, texto) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          icon: icone,
          title: titulo,
          html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
          timer: icone === 'success' ? 1500 : undefined,
          showConfirmButton: icone !== 'success'
        });
        Swal.fire(config).then(resolve);
      } else {
        window.alert(titulo + (texto ? '\n' + texto : ''));
        resolve();
      }
    });
  }

  function confirmar(titulo, texto) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          title: titulo,
          html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
          icon: 'warning',
          showCancelButton: true,
          reverseButtons: true,
          focusCancel: true,
          confirmButtonText: 'Sim, preencher',
          cancelButtonText: 'Cancelar'
        });
        Swal.fire(config).then(function (res) { resolve(!!res.isConfirmed); });
      } else {
        resolve(window.confirm(titulo + '\n' + texto));
      }
    });
  }

  /* ============ Mensagens vindas da sessão ============ */
  var flashEl = el('flashNuloData');
  if (flashEl) {
    var d = flashEl.dataset;
    if (d.tipo === 'toast') mostrarToast(d.titulo, d.texto);
    else avisar(d.tipo === 'erro' ? 'error' : 'warning', d.titulo, d.texto);
  }

  /* ============ Filtros e atualização sem piscar ============ */
  function montarParams(pagina) {
    var params = new URLSearchParams({ pagina: 'simulados/nulo' });
    if (selectPeriodo.value) params.set('periodo', selectPeriodo.value);
    if (selectCelula.value) params.set('celula', selectCelula.value);
    if (selectSerie.value) params.set('serie', selectSerie.value);
    if (selectProva.value) params.set('prova', selectProva.value);
    if (campoBusca.value.trim()) params.set('busca', campoBusca.value.trim());
    if (pagina > 1) params.set('p', String(pagina));
    return params;
  }

  function atualizarBotaoTodos() {
    var resumo = el('nuloResumo');
    botaoTodos.disabled = !resumo || Number(resumo.dataset.total) === 0;
  }

  function carregarResultados(pagina) {
    clearTimeout(debounceBusca);
    var params = montarParams(pagina || 1);
    var urlVisivel = 'blank.php?' + params.toString();
    params.set('ajax', '1');

    if (reqAtual) reqAtual.abort();
    var controller = new AbortController();
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');
    botaoTodos.disabled = true;
    window.history.replaceState(null, '', urlVisivel);

    fetch('blank.php?' + params.toString(), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      signal: controller.signal
    })
      .then(function (resp) {
        if (!resp.ok) throw new Error('Falha na consulta');
        return resp.json();
      })
      .then(function (data) {
        if (controller.signal.aborted) return;
        areaResultados.innerHTML = data.html;
        areaResultados.classList.remove('is-atualizando');
        atualizarBotaoTodos();
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        window.location.href = urlVisivel;
      });
  }

  function limparSelect(select) {
    select.innerHTML = '';
    select.add(new Option(select.dataset.rotulo, ''));
    select.disabled = true;
  }

  function cancelarOpcao(tipo) {
    if (reqOpcoes[tipo]) {
      reqOpcoes[tipo].abort();
      delete reqOpcoes[tipo];
    }
  }

  function carregarOpcoes(tipo, select) {
    cancelarOpcao(tipo);

    var periodo = selectPeriodo.value;
    var celula  = selectCelula.value;

    if (tipo === 'celulas' && !periodo) {
      limparSelect(select);
      return;
    }
    if ((tipo === 'series' || tipo === 'provas') && (!periodo || !celula)) {
      limparSelect(select);
      return;
    }

    var params = new URLSearchParams({ pagina: 'simulados/nulo', ajax: tipo });
    if (periodo) params.set('periodo', periodo);
    if (celula && (tipo === 'series' || tipo === 'provas')) params.set('celula', celula);

    var controller = new AbortController();
    reqOpcoes[tipo] = controller;

    fetch('blank.php?' + params.toString(), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      signal: controller.signal
    })
      .then(function (resp) {
        if (!resp.ok) throw new Error('Falha ao carregar ' + tipo);
        return resp.json();
      })
      .then(function (lista) {
        if (controller.signal.aborted) return;
        if (periodo !== selectPeriodo.value) return;
        if ((tipo === 'series' || tipo === 'provas') && celula !== selectCelula.value) return;

        limparSelect(select);
        if (!Array.isArray(lista)) return;
        lista.forEach(function (item) {
          select.add(new Option(item.descricao, item.id));
        });
        select.disabled = lista.length === 0;
        if (!lista.length) select.options[0].text = 'Nenhum resultado';
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        avisar('error', 'Erro!', 'Não foi possível carregar as opções.');
      });
  }

  /* 1. Ao selecionar o período: carrega APENAS as células; zera série e prova */
  selectPeriodo.addEventListener('change', function () {
    cancelarOpcao('series');
    cancelarOpcao('provas');
    limparSelect(selectCelula);
    limparSelect(selectSerie);
    limparSelect(selectProva);

    if (selectPeriodo.value) {
      carregarOpcoes('celulas', selectCelula);
    }
    carregarResultados(1);
  });

  /* 2. Ao selecionar a célula: carrega séries e provas (com período + célula) */
  selectCelula.addEventListener('change', function () {
    cancelarOpcao('series');
    cancelarOpcao('provas');
    limparSelect(selectSerie);
    limparSelect(selectProva);

    if (selectPeriodo.value && selectCelula.value) {
      carregarOpcoes('series', selectSerie);
      carregarOpcoes('provas', selectProva);
    }
    carregarResultados(1);
  });

  selectSerie.addEventListener('change', function () { carregarResultados(1); });

  selectProva.addEventListener('change', function () { carregarResultados(1); });

  campoBusca.addEventListener('input', function () {
    clearTimeout(debounceBusca);
    debounceBusca = setTimeout(function () { carregarResultados(1); }, 220);
  });

  formFiltro.addEventListener('submit', function (ev) {
    ev.preventDefault();
    carregarResultados(1);
  });

  formFiltro.addEventListener('click', function (ev) {
    if (!ev.target.closest('.alunos-limpar')) return;
    ev.preventDefault();
    cancelarOpcao('celulas');
    cancelarOpcao('series');
    cancelarOpcao('provas');
    selectPeriodo.value = '';
    campoBusca.value = '';
    limparSelect(selectCelula);
    limparSelect(selectSerie);
    limparSelect(selectProva);
    carregarResultados(1);
  });

  /* ============ Envio ============ */
  function enviar(acao, ra) {
    el('campoAcaoNulo').value = acao;
    el('campoProvaNulo').value = selectProva.value;
    el('campoRaNulo').value = ra || '';
    el('campoSerieNulo').value = selectSerie.value;
    botaoTodos.disabled = true;
    botaoAluno.disabled = true;

    if (window.Swal) {
      Swal.fire(Object.assign({}, ALERTA_BASE, {
        title: 'Atualizando campos. Aguarde.',
        showConfirmButton: false,
        allowOutsideClick: false,
        allowEscapeKey: false,
        didOpen: function () { Swal.showLoading(); }
      }));
    }
    formPreencher.submit();
  }

  botaoTodos.addEventListener('click', function () {
    var total = el('nuloResumo').dataset.total;
    var prova = selectProva.options[selectProva.selectedIndex].text;
    var serie = selectSerie.value ? ', série "' + selectSerie.options[selectSerie.selectedIndex].text + '",' : '';
    confirmar('Tem certeza?', 'Os campos vazios de ' + total + ' registro(s) da prova "' + prova + '"' + serie + ' serão preenchidos com 0.')
      .then(function (ok) { if (ok) enviar('prova'); });
  });

  /* ============ Modal ============ */
  function abrirModal(botao) {
    focoAnterior = botao;
    raModal = botao.dataset.ra;
    el('modalNuloTitulo').textContent = 'Questões vazias - RA ' + raModal;

    var lista = el('listaVazias');
    lista.innerHTML = '';
    botao.dataset.vazias.split(',').forEach(function (numero) {
      var item = document.createElement('span');
      item.textContent = 'Q' + numero;
      lista.appendChild(item);
    });

    modal.hidden = false;
    document.body.classList.add('aluno-modal-aberto');
    botaoAluno.focus();
  }

  function fecharModal() {
    if (modal.hidden) return;
    modal.hidden = true;
    document.body.classList.remove('aluno-modal-aberto');
    if (focoAnterior) focoAnterior.focus();
  }

  modal.addEventListener('mousedown', function (ev) {
    if (ev.target === modal || ev.target.closest('[data-fechar]')) fecharModal();
  });

  /* cobre o acionamento de Fechar/Cancelar pelo teclado */
  modal.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-fechar]')) fecharModal();
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && !document.querySelector('.swal2-container')) fecharModal();
  });

  botaoAluno.addEventListener('click', function () {
    var ra = raModal;
    fecharModal();
    enviar('aluno', ra);
  });

  /* ============ Ações nos cards e paginação ============ */
  areaResultados.addEventListener('click', function (ev) {
    var botao = ev.target.closest('button[data-acao]');
    if (botao) {
      if (botao.dataset.acao === 'ver') {
        abrirModal(botao);
      } else {
        var ra = botao.dataset.ra;
        confirmar('Tem certeza?', 'Os campos vazios do RA ' + ra + ' serão preenchidos com 0.')
          .then(function (ok) { if (ok) enviar('aluno', ra); });
      }
      return;
    }

    var link = ev.target.closest('.paginacao-alunos a');
    if (!link) return;
    ev.preventDefault();
    var li = link.closest('li');
    if (li.classList.contains('disabled') || li.classList.contains('active')) return;
    carregarResultados(parseInt(new URL(link.href).searchParams.get('p') || '1', 10));
  });

  atualizarBotaoTodos();
})();