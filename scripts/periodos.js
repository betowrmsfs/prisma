(function () {
  'use strict';

  var modal          = document.getElementById('modalPeriodo');
  var form           = document.getElementById('formPeriodo');
  var botaoNovo      = document.getElementById('btnNovoPeriodo');
  var formFiltro     = document.getElementById('formFiltroPeriodos');
  var campoBusca     = document.getElementById('campoBuscaPeriodo');
  var selectAno      = document.getElementById('selectAnoPeriodo');
  var areaResultados = document.getElementById('areaResultadosPeriodos');
  var formExcluir    = document.getElementById('formExcluirPeriodo');
  var campoExcluirId = document.getElementById('campoExcluirPeriodoId');

  if (!modal || !form || !botaoNovo) return;

  var tituloTexto      = document.getElementById('modalPeriodoTitulo');
  var campoAcao        = document.getElementById('campoAcaoPeriodo');
  var campoId          = document.getElementById('campoIdPeriodo');
  var campoSigla       = document.getElementById('campoSiglaPeriodo');
  var campoDescricao   = document.getElementById('campoDescricaoPeriodo');
  var campoDtaInicio   = document.getElementById('campoDtaInicioPeriodo');
  var campoDtaFim      = document.getElementById('campoDtaFimPeriodo');
  var campoAno         = document.getElementById('campoAnoPeriodo');
  var botaoGravar      = document.getElementById('btnGravarPeriodo');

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
  var flashEl = document.getElementById('flashPeriodoData');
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

  /* ============ Filtros: busca e ano ============ */
  function valorBusca() {
    return campoBusca ? campoBusca.value.trim() : '';
  }

  function valorAno() {
    return selectAno ? selectAno.value : '';
  }

  function construirUrlConsulta(opcoes) {
    var opts   = opcoes || {};
    var busca  = opts.busca !== undefined ? String(opts.busca).trim() : valorBusca();
    var ano    = opts.ano   !== undefined ? String(opts.ano).trim()   : valorAno();
    var pagina = parseInt(opts.p || '1', 10);
    if (isNaN(pagina) || pagina < 1) pagina = 1;

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'diario/periodos');
    if (busca !== '') paramsVisiveis.set('busca', busca);
    if (ano !== '')   paramsVisiveis.set('ano', ano);
    if (pagina > 1)   paramsVisiveis.set('p', String(pagina));

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax: 'blank.php?' + paramsAjax.toString()
    };
  }

  function atualizarBotaoLimpar(busca, ano) {
    if (!formFiltro) return;
    var btnLimpar = formFiltro.querySelector('.alunos-limpar');
    var temFiltro = busca !== '' || ano !== '';

    if (temFiltro && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=diario/periodos';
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
    var buscaAtual = opcoes && opcoes.busca !== undefined ? String(opcoes.busca).trim() : valorBusca();
    var anoAtual   = opcoes && opcoes.ano   !== undefined ? String(opcoes.ano).trim()   : valorAno();

    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');
    atualizarBotaoLimpar(buscaAtual, anoAtual);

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
      if (selectAno) selectAno.value = '';
      carregarResultadosSemPiscar({ busca: '', ano: '', p: 1 });
    });
  }

  /* Trocar o ano atualiza a listagem na hora */
  if (selectAno) {
    selectAno.addEventListener('change', function () {
      clearTimeout(debounceBusca);
      carregarResultadosSemPiscar({
        busca: valorBusca(),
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
          ano: valorAno(),
          p: 1
        });
      }, 220);
    });
  }

  /* Preenche automaticamente o ano a partir da data inicial se o campo ano estiver vazio */
  if (campoDtaInicio && campoAno) {
    campoDtaInicio.addEventListener('change', function () {
      if (campoDtaInicio.value && campoDtaInicio.value.length >= 4 && !campoAno.value.trim()) {
        campoAno.value = campoDtaInicio.value.substring(0, 4);
      }
    });
  }

  /* ============ Controle do Modal ============ */
  function abrirModal(origem) {
    focoAnterior = origem || document.activeElement;
    modal.hidden = false;
    modal.removeAttribute('hidden');
    document.body.classList.add('aluno-modal-aberto');
  }

  function fecharModal() {
    if (modal.hidden) return;
    modal.hidden = true;
    modal.setAttribute('hidden', '');
    document.body.classList.remove('aluno-modal-aberto');
    if (focoAnterior && typeof focoAnterior.focus === 'function') {
      focoAnterior.focus();
    }
  }

  function abrirCadastro(dados, origem) {
    var alterando = !!dados;

    form.reset();
    if (campoAcao)      campoAcao.value         = alterando ? 'alterar' : 'inserir';
    if (campoId)        campoId.value           = alterando ? (dados.id || '0') : '0';
    if (tituloTexto)    tituloTexto.textContent = alterando ? 'Alterar período' : 'Novo período';
    if (campoSigla)     campoSigla.value        = alterando ? (dados.sigla || '') : '';
    if (campoDescricao) campoDescricao.value    = alterando ? (dados.descricao || '') : '';
    if (campoDtaInicio) campoDtaInicio.value    = alterando ? (dados.dtainicio || '') : '';
    if (campoDtaFim)    campoDtaFim.value       = alterando ? (dados.dtafim || '') : '';
    if (campoAno)       campoAno.value          = alterando ? (dados.ano || '') : String(new Date().getFullYear());

    abrirModal(origem);
    if (campoSigla && typeof campoSigla.focus === 'function') {
      campoSigla.focus();
    }
  }

  botaoNovo.addEventListener('click', function (ev) {
    ev.preventDefault();
    abrirCadastro(null, botaoNovo);
  });

  /* ============ Ações nos cards e paginação ============ */
  if (areaResultados) {
    areaResultados.addEventListener('click', function (ev) {
      var botao = ev.target.closest('button[data-acao], [data-acao]');
      if (botao && areaResultados.contains(botao)) {
        if (botao.dataset.acao === 'alterar') {
          ev.preventDefault();
          abrirCadastro({
            id:        botao.dataset.id,
            sigla:     botao.dataset.sigla,
            descricao: botao.dataset.descricao,
            dtainicio: botao.dataset.dtainicio,
            dtafim:    botao.dataset.dtafim,
            ano:       botao.dataset.ano
          }, botao);
          return;
        }
        if (botao.dataset.acao === 'excluir') {
          ev.preventDefault();
          var id    = botao.dataset.id;
          var label = botao.dataset.sigla || botao.dataset.descricao;

          confirmar('Tem certeza?', 'O período "' + label + '" será excluído permanentemente.').then(function (ok) {
            if (!ok) return;
            if (campoExcluirId) campoExcluirId.value = id;
            if (formExcluir) formExcluir.submit();
          });
          return;
        }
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
    var sigla     = campoSigla ? campoSigla.value.trim() : '';
    var descricao = campoDescricao ? campoDescricao.value.trim() : '';
    var dtainicio = campoDtaInicio ? campoDtaInicio.value.trim() : '';
    var dtafim    = campoDtaFim ? campoDtaFim.value.trim() : '';
    var ano       = campoAno ? campoAno.value.trim() : '';

    if (sigla === '') {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Informe a sigla do período.').then(function () {
        if (campoSigla) campoSigla.focus();
      });
      return;
    }

    if (sigla.length > 20) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'A sigla deve ter no máximo 20 caracteres.').then(function () {
        if (campoSigla) campoSigla.focus();
      });
      return;
    }

    if (descricao === '') {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Informe a descrição do período.').then(function () {
        if (campoDescricao) campoDescricao.focus();
      });
      return;
    }

    if (descricao.length > 100) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'A descrição deve ter no máximo 100 caracteres.').then(function () {
        if (campoDescricao) campoDescricao.focus();
      });
      return;
    }

    if (dtainicio === '') {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Informe a data de início do período.').then(function () {
        if (campoDtaInicio) campoDtaInicio.focus();
      });
      return;
    }

    if (dtafim === '') {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Informe a data de fim do período.').then(function () {
        if (campoDtaFim) campoDtaFim.focus();
      });
      return;
    }

    if (dtafim < dtainicio) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'A data de fim não pode ser anterior à data de início.').then(function () {
        if (campoDtaFim) campoDtaFim.focus();
      });
      return;
    }

    var anoNum = parseInt(ano, 10);
    if (ano === '' || isNaN(anoNum) || anoNum < 1900 || anoNum > 2999) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Informe um ano letivo válido (4 dígitos).').then(function () {
        if (campoAno) campoAno.focus();
      });
      return;
    }

    if (botaoGravar) {
      botaoGravar.disabled = true;
      botaoGravar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Gravando...';
    }
  });
})();