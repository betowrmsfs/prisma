(function () {
  'use strict';

  var form = document.getElementById('formAbrirChamado');
  var areaResultados = document.getElementById('areaResultadosChamados');
  var formExcluir = document.getElementById('formExcluirChamado');
  var campoExcluirId = document.getElementById('campoExcluirChamadoId');

  var filtroData = document.getElementById('filtroDataChamado');
  var filtroFrente = document.getElementById('filtroFrenteChamado');
  var btnLimparFiltros = document.getElementById('btnLimparFiltrosChamados');

  var postFiltroData = document.getElementById('postFiltroData');
  var postFiltroFrente = document.getElementById('postFiltroFrente');
  var postPaginaAtual = document.getElementById('postPaginaAtual');

  var exclFiltroData = document.getElementById('exclFiltroData');
  var exclFiltroFrente = document.getElementById('exclFiltroFrente');
  var exclPaginaAtual = document.getElementById('exclPaginaAtual');

  var selectSetor        = document.getElementById('campoSetorId');
  var selectFrente       = document.getElementById('campoFrente');
  var selectProfissional = document.getElementById('campoProfissionalId');
  var selectObjetivo     = document.getElementById('campoObjetivo');
  var campoRelato        = document.getElementById('campoRelato');
  var campoPrazo         = document.getElementById('campoPrazoEntrega');
  var btnEnviar          = document.getElementById('btnAbrirChamado');
  var btnLimpar          = document.getElementById('btnLimparChamado');

  var FUNDO_CLARO = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST = 2400;
  var reqAtual    = null;
  var paginaCorrente = postPaginaAtual ? (parseInt(postPaginaAtual.value || '1', 10) || 1) : 1;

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

    setTimeout(function () {
      toast.classList.add('is-saindo');
      setTimeout(function () {
        if (toast.parentNode) toast.parentNode.removeChild(toast);
      }, 350);
    }, TEMPO_TOAST);
  }

  function avisar(icone, titulo, texto) {
    if (window.Swal) {
      Swal.fire(Object.assign({}, ALERTA_BASE, {
        icon: icone,
        title: titulo,
        html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>'
      }));
    } else {
      window.alert(titulo + (texto ? '\n' + texto : ''));
    }
  }

  function confirmarExclusao(titulo, texto) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        Swal.fire(Object.assign({}, ALERTA_BASE, {
          icon: 'warning',
          title: titulo,
          html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
          showCancelButton: true,
          reverseButtons: true,
          focusCancel: true,
          confirmButtonText: 'Sim, excluir',
          cancelButtonText: 'Cancelar'
        })).then(function (res) {
          resolve(!!res.isConfirmed);
        });
      } else {
        resolve(window.confirm(titulo + '\n' + texto));
      }
    });
  }

  /* Mensagem de sessão após POST */
  var flashEl = document.getElementById('flashChamadoData');
  if (flashEl) {
    var fTipo   = flashEl.dataset.tipo;
    var fTitulo = flashEl.dataset.titulo;
    var fTexto  = flashEl.dataset.texto;
    if (fTipo === 'toast') {
      mostrarToast(fTitulo, fTexto);
    } else if (fTipo === 'erro') {
      avisar('error', fTitulo, fTexto);
    }
  }

  /* Filtra opções do select de profissionais conforme a frente escolhida */
  function filtrarProfissionaisPorFrente() {
    if (!selectProfissional || !selectFrente) return;
    var frenteSelecionada = selectFrente.value;
    var opcoes = selectProfissional.querySelectorAll('option[data-frente]');

    opcoes.forEach(function (opt) {
      var frenteOpt = opt.getAttribute('data-frente');
      var compativel = !frenteSelecionada || frenteOpt === frenteSelecionada;
      opt.hidden = !compativel;
      opt.disabled = !compativel;
      if (!compativel && opt.selected) {
        selectProfissional.value = '';
      }
    });
  }

  if (selectFrente) {
    selectFrente.addEventListener('change', filtrarProfissionaisPorFrente);
    filtrarProfissionaisPorFrente();
  }

  if (btnLimpar && form) {
    btnLimpar.addEventListener('click', function () {
      form.reset();
      filtrarProfissionaisPorFrente();
    });
  }

  function sincronizarCamposOcultos(pagina) {
    var dta = filtroData ? filtroData.value : '';
    var frt = filtroFrente ? filtroFrente.value : '';
    var pagStr = String(pagina);

    if (postFiltroData) postFiltroData.value = dta;
    if (postFiltroFrente) postFiltroFrente.value = frt;
    if (postPaginaAtual) postPaginaAtual.value = pagStr;

    if (exclFiltroData) exclFiltroData.value = dta;
    if (exclFiltroFrente) exclFiltroFrente.value = frt;
    if (exclPaginaAtual) exclPaginaAtual.value = pagStr;
  }

  /* Construção de URL com filtros de data exata, frente e paginação */
  function construirUrlListagem(pagina) {
    var pag = parseInt(pagina || '1', 10);
    if (isNaN(pag) || pag < 1) pag = 1;

    var dta = filtroData ? filtroData.value.trim() : '';
    var frt = filtroFrente ? filtroFrente.value.trim() : '';

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'marketing/chamados');
    if (dta) paramsVisiveis.set('data', dta);
    if (frt) paramsVisiveis.set('frente', frt);
    if (pag > 1) paramsVisiveis.set('p', String(pag));

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax: 'blank.php?' + paramsAjax.toString(),
      pagina: pag
    };
  }

  function carregarListagemChamados(pagina) {
    var urls = construirUrlListagem(pagina);
    paginaCorrente = urls.pagina;
    sincronizarCamposOcultos(paginaCorrente);

    if (!areaResultados || typeof window.fetch !== 'function') {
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
        if (typeof data.pagina_atual === 'number') {
          paginaCorrente = data.pagina_atual;
          sincronizarCamposOcultos(paginaCorrente);
        }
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

  if (filtroData) {
    filtroData.addEventListener('change', function () {
      carregarListagemChamados(1);
    });
  }

  if (filtroFrente) {
    filtroFrente.addEventListener('change', function () {
      carregarListagemChamados(1);
    });
  }

  if (btnLimparFiltros) {
    btnLimparFiltros.addEventListener('click', function () {
      if (filtroData) filtroData.value = '';
      if (filtroFrente) filtroFrente.value = '';
      carregarListagemChamados(1);
    });
  }

  /* Paginação e exclusão via delegação de eventos na listagem */
  if (areaResultados) {
    areaResultados.addEventListener('click', function (ev) {
      var btnExcluir = ev.target.closest('button[data-acao="excluir-chamado"]');
      if (btnExcluir) {
        var idChamado = btnExcluir.getAttribute('data-id') || '0';
        var protocolo = btnExcluir.getAttribute('data-protocolo') || ('#' + idChamado);
        confirmarExclusao(
          'Excluir chamado?',
          'Deseja excluir permanentemente o chamado ' + protocolo + '?'
        ).then(function (ok) {
          if (!ok || !formExcluir || !campoExcluirId) return;
          sincronizarCamposOcultos(paginaCorrente);
          campoExcluirId.value = idChamado;
          formExcluir.submit();
        });
        return;
      }

      var linkPag = ev.target.closest('.paginacao-alunos a');
      if (!linkPag) return;

      var liPai = linkPag.closest('li');
      if (liPai && (liPai.classList.contains('disabled') || liPai.classList.contains('active'))) {
        ev.preventDefault();
        return;
      }

      try {
        var urlObj = new URL(linkPag.href, window.location.origin);
        var pagAlvo = parseInt(urlObj.searchParams.get('p') || '1', 10);
        ev.preventDefault();
        carregarListagemChamados(isNaN(pagAlvo) ? 1 : pagAlvo);
      } catch (e) {
        /* segue navegação padrão se URL inválida */
      }
    });
  }

  if (form) {
    form.addEventListener('submit', function (ev) {
      sincronizarCamposOcultos(paginaCorrente);

      if (selectSetor && selectSetor.value === '') {
        ev.preventDefault();
        avisar('warning', 'Atenção!', 'Selecione o setor solicitante.');
        selectSetor.focus();
        return;
      }

      if (selectFrente && selectFrente.value === '') {
        ev.preventDefault();
        avisar('warning', 'Atenção!', 'Selecione a frente do Marketing (Arte, Filmagem ou Foto).');
        selectFrente.focus();
        return;
      }

      if (selectObjetivo && selectObjetivo.value === '') {
        ev.preventDefault();
        avisar('warning', 'Atenção!', 'Selecione o objetivo do chamado.');
        selectObjetivo.focus();
        return;
      }

      if (campoRelato && campoRelato.value.trim() === '') {
        ev.preventDefault();
        avisar('warning', 'Atenção!', 'Descreva no campo Relato do que se trata o chamado.');
        campoRelato.focus();
        return;
      }

      if (campoPrazo && campoPrazo.value !== '') {
        var hoje = new Date();
        var yyyy = hoje.getFullYear();
        var mm = String(hoje.getMonth() + 1).padStart(2, '0');
        var dd = String(hoje.getDate()).padStart(2, '0');
        var hojeStr = yyyy + '-' + mm + '-' + dd;
        if (campoPrazo.value < hojeStr) {
          ev.preventDefault();
          avisar('warning', 'Atenção!', 'A Data do Evento / Entrega não pode ser anterior à data de hoje.');
          campoPrazo.focus();
          return;
        }
      }

      if (btnEnviar) {
        btnEnviar.disabled = true;
        btnEnviar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Enviando...';
      }
    });
  }
})();