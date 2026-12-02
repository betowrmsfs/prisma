(function () {
  'use strict';

  var modal          = document.getElementById('modalCargaHoraria');
  var form           = document.getElementById('formCargaHoraria');
  var botaoNovo      = document.getElementById('btnNovaCargaHoraria');
  var formFiltro     = document.getElementById('formFiltroCargaHoraria');
  var campoBusca     = document.getElementById('campoBuscaCargaHoraria');
  var selectPeriodoF = document.getElementById('selectPeriodoFiltroCargaHoraria');
  var selectAno      = document.getElementById('selectAnoCargaHoraria');
  var areaResultados = document.getElementById('areaResultadosCargaHoraria');
  var formExcluir    = document.getElementById('formExcluirCargaHoraria');
  var campoExcluirId = document.getElementById('campoExcluirCargaHorariaId');

  if (!modal || !form || !botaoNovo) return;

  var tituloTexto      = document.getElementById('modalCargaHorariaTitulo');
  var campoAcao        = document.getElementById('campoAcaoCargaHoraria');
  var campoId          = document.getElementById('campoIdCargaHoraria');
  var selectPeriodo    = document.getElementById('selectPeriodoCargaHoraria');
  var selectDisciplina = document.getElementById('selectDisciplinaCargaHoraria');
  var selectSerie      = document.getElementById('selectSerieCargaHoraria');
  var campoAno         = document.getElementById('campoAnoCargaHoraria');
  var campoHoras       = document.getElementById('campoHorasCargaHoraria');
  var botaoGravar      = document.getElementById('btnGravarCargaHoraria');

  var focoAnterior  = null;
  var FUNDO_CLARO   = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST   = 2200;
  var reqAtual      = null;
  var debounceBusca = null;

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
      if (icone === 'success') {
        mostrarToast(titulo, texto).then(resolve);
        return;
      }

      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          icon: icone,
          title: titulo,
          html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
          showConfirmButton: true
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
          confirmButtonText: 'Sim, excluir',
          cancelButtonText: 'Cancelar'
        });
        Swal.fire(config).then(function (res) { resolve(!!res.isConfirmed); });
      } else {
        resolve(window.confirm(titulo + '\n' + texto));
      }
    });
  }

  /* ============ Mensagens vindas da sessão (após salvar/excluir) ============ */
  var flashEl = document.getElementById('flashCargaHorariaData');
  if (flashEl) {
    var fTipo   = flashEl.dataset.tipo;
    var fTitulo = flashEl.dataset.titulo;
    var fTexto  = flashEl.dataset.texto;

    if (fTipo === 'toast' || fTipo === 'excluido') {
      mostrarToast(fTitulo, fTexto);
    } else if (fTipo === 'erro') {
      avisar('error', fTitulo, fTexto);
    }
  }

  /* ============ Filtros: busca, período e ano ============ */
  function valorBusca() {
    return campoBusca ? campoBusca.value.trim() : '';
  }

  function valorPeriodo() {
    return selectPeriodoF ? selectPeriodoF.value : '';
  }

  function valorAno() {
    return selectAno ? selectAno.value : '';
  }

  function construirUrlConsulta(opcoes) {
    var opts    = opcoes || {};
    var busca   = opts.busca   !== undefined ? String(opts.busca).trim()   : valorBusca();
    var periodo = opts.periodo !== undefined ? String(opts.periodo).trim() : valorPeriodo();
    var ano     = opts.ano     !== undefined ? String(opts.ano).trim()     : valorAno();
    var pagina  = parseInt(opts.p || '1', 10);
    if (isNaN(pagina) || pagina < 1) pagina = 1;

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'diario/carga_horaria');
    if (busca !== '')   paramsVisiveis.set('busca', busca);
    if (periodo !== '') paramsVisiveis.set('periodo', periodo);
    if (ano !== '')     paramsVisiveis.set('ano', ano);
    if (pagina > 1)     paramsVisiveis.set('p', String(pagina));

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax: 'blank.php?' + paramsAjax.toString()
    };
  }

  function atualizarBotaoLimpar(busca, periodo, ano) {
    if (!formFiltro) return;
    var btnLimpar = formFiltro.querySelector('.alunos-limpar');
    var temFiltro = busca !== '' || periodo !== '' || ano !== '';

    if (temFiltro && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=diario/carga_horaria';
      link.textContent = 'Limpar';
      formFiltro.appendChild(link);
    } else if (!temFiltro && btnLimpar) {
      btnLimpar.remove();
    }
  }

  function carregarResultadosSemPiscar(opcoes) {
    if (!areaResultados || typeof window.fetch !== 'function') {
      var fallback = construirUrlConsulta(opcoes);
      window.location.href = fallback.urlVisivel;
      return;
    }

    var urls = construirUrlConsulta(opcoes);
    var buscaAtual   = opcoes && opcoes.busca   !== undefined ? String(opcoes.busca).trim()   : valorBusca();
    var periodoAtual = opcoes && opcoes.periodo !== undefined ? String(opcoes.periodo).trim() : valorPeriodo();
    var anoAtual     = opcoes && opcoes.ano     !== undefined ? String(opcoes.ano).trim()     : valorAno();

    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');
    atualizarBotaoLimpar(buscaAtual, periodoAtual, anoAtual);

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
      .then(function (data) {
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

  if (formFiltro) {
    formFiltro.addEventListener('submit', function (ev) {
      ev.preventDefault();
      clearTimeout(debounceBusca);
      carregarResultadosSemPiscar({
        busca: valorBusca(),
        periodo: valorPeriodo(),
        ano: valorAno(),
        p: 1
      });
    });

    formFiltro.addEventListener('click', function (ev) {
      var linkLimpar = ev.target.closest('.alunos-limpar');
      if (!linkLimpar) return;
      ev.preventDefault();
      clearTimeout(debounceBusca);
      if (campoBusca) campoBusca.value = '';
      if (selectPeriodoF) selectPeriodoF.value = '';
      if (selectAno) selectAno.value = '';
      carregarResultadosSemPiscar({ busca: '', periodo: '', ano: '', p: 1 });
    });
  }

  /* Trocar o período atualiza a listagem na hora */
  if (selectPeriodoF) {
    selectPeriodoF.addEventListener('change', function () {
      clearTimeout(debounceBusca);
      carregarResultadosSemPiscar({
        busca: valorBusca(),
        periodo: selectPeriodoF.value,
        ano: valorAno(),
        p: 1
      });
    });
  }

  /* Trocar o ano atualiza a listagem na hora */
  if (selectAno) {
    selectAno.addEventListener('change', function () {
      clearTimeout(debounceBusca);
      carregarResultadosSemPiscar({
        busca: valorBusca(),
        periodo: valorPeriodo(),
        ano: selectAno.value,
        p: 1
      });
    });
  }

  /* Digitação na busca, com pequena pausa */
  if (campoBusca) {
    campoBusca.addEventListener('input', function () {
      clearTimeout(debounceBusca);
      var valorDigitado = campoBusca.value;
      debounceBusca = setTimeout(function () {
        carregarResultadosSemPiscar({
          busca: valorDigitado,
          periodo: valorPeriodo(),
          ano: valorAno(),
          p: 1
        });
      }, 220);
    });
  }

  /* Ao selecionar um período no modal, preenche automaticamente o ano se estiver vazio */
  if (selectPeriodo && campoAno) {
    selectPeriodo.addEventListener('change', function () {
      var opt = selectPeriodo.options[selectPeriodo.selectedIndex];
      var anoPeriodo = opt ? opt.getAttribute('data-ano') : '';
      if (anoPeriodo && !campoAno.value.trim()) {
        campoAno.value = anoPeriodo;
      }
    });
  }

  /* ============ Controle do Modal ============ */
  function abrirModal(origem) {
    focoAnterior = origem || document.activeElement;
    modal.hidden = false;
    document.body.classList.add('aluno-modal-aberto');
  }

  function fecharModal() {
    if (modal.hidden) return;
    modal.hidden = true;
    document.body.classList.remove('aluno-modal-aberto');
    if (focoAnterior && typeof focoAnterior.focus === 'function') {
      focoAnterior.focus();
    }
  }

  function abrirCadastro(dados, origem) {
    var alterando = !!dados;

    form.reset();
    campoAcao.value         = alterando ? 'alterar' : 'inserir';
    campoId.value           = alterando ? dados.id : '0';
    tituloTexto.textContent = alterando ? 'Alterar carga horária' : 'Nova carga horária';
    selectPeriodo.value     = alterando ? (dados.periodo || '') : (valorPeriodo() || '');
    selectDisciplina.value  = alterando ? (dados.disciplina || '') : '';
    selectSerie.value       = alterando ? (dados.serie || '') : '';
    campoAno.value          = alterando ? (dados.ano || '') : (valorAno() || String(new Date().getFullYear()));
    campoHoras.value        = alterando ? (dados.horas || '') : '';

    abrirModal(origem);
    selectPeriodo.focus();
  }

  botaoNovo.addEventListener('click', function () {
    abrirCadastro(null, botaoNovo);
  });

  /* ============ Ações nos cards e paginação ============ */
  if (areaResultados) {
    areaResultados.addEventListener('click', function (ev) {
      var botao = ev.target.closest('button[data-acao]');
      if (botao) {
        if (botao.dataset.acao === 'alterar') {
          abrirCadastro({
            id:         botao.dataset.id,
            periodo:    botao.dataset.periodo,
            disciplina: botao.dataset.disciplina,
            serie:      botao.dataset.serie,
            ano:        botao.dataset.ano,
            horas:      botao.dataset.horas
          }, botao);
        } else if (botao.dataset.acao === 'excluir') {
          var id    = botao.dataset.id;
          var label = botao.dataset.descricao || ('Registro #' + id);

          confirmar('Tem certeza?', 'A carga horária "' + label + '" será excluída permanentemente.').then(function (ok) {
            if (!ok) return;
            campoExcluirId.value = id;
            formExcluir.submit();
          });
        }
        return;
      }

      var linkPag = ev.target.closest('.paginacao-alunos a');
      if (linkPag) {
        var liPai = linkPag.closest('li');
        if (liPai && (liPai.classList.contains('disabled') || liPai.classList.contains('active'))) {
          ev.preventDefault();
          return;
        }
        try {
          var urlObj = new URL(linkPag.href, window.location.origin);
          var pagAlvo = parseInt(urlObj.searchParams.get('p') || '1', 10);
          ev.preventDefault();
          carregarResultadosSemPiscar({
            busca: valorBusca(),
            periodo: valorPeriodo(),
            ano: valorAno(),
            p: isNaN(pagAlvo) ? 1 : pagAlvo
          });
        } catch (e) {
          /* deixa seguir se URL inválida */
        }
      }
    });
  }

  /* ============ Fechamento do Modal ============ */
  modal.addEventListener('mousedown', function (ev) {
    if (ev.target === modal || ev.target.closest('[data-fechar]')) {
      fecharModal();
    }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape' || document.querySelector('.swal2-container')) return;
    if (!modal.hidden) {
      fecharModal();
    }
  });

  /* ============ Validação antes do envio ============ */
  form.addEventListener('submit', function (ev) {
    var periodo    = selectPeriodo.value.trim();
    var disciplina = selectDisciplina.value.trim();
    var serie      = selectSerie.value.trim();
    var ano        = campoAno.value.trim();
    var horas      = campoHoras.value.trim().replace(',', '.');

    if (periodo === '' || parseInt(periodo, 10) <= 0) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione o período.').then(function () {
        selectPeriodo.focus();
      });
      return;
    }

    if (disciplina === '' || parseInt(disciplina, 10) <= 0) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione a disciplina.').then(function () {
        selectDisciplina.focus();
      });
      return;
    }

    if (serie === '' || parseInt(serie, 10) <= 0) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione a série.').then(function () {
        selectSerie.focus();
      });
      return;
    }

    var anoNum = parseInt(ano, 10);
    if (ano === '' || isNaN(anoNum) || anoNum < 1900 || anoNum > 2999) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Informe um ano letivo válido (4 dígitos).').then(function () {
        campoAno.focus();
      });
      return;
    }

    var horasNum = parseFloat(horas);
    if (horas === '' || isNaN(horasNum) || horasNum <= 0 || horasNum > 9999.99) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Informe uma quantidade de horas válida maior que zero.').then(function () {
        campoHoras.focus();
      });
      return;
    }

    botaoGravar.disabled = true;
    botaoGravar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Gravando...';
  });
})();