/**
 * PRISMA - Diário Completo (filtros em cascata, seleção de salas, PDF)
 * Caminho: /prisma/scripts/diario_completo.js
 * Usado por: /prisma/paginas/diario/diario_completo.php
 * Dependências (carregadas antes pelo PHP): SweetAlert2 e html2pdf.js
 */
(function () {
  'use strict';

  var selectUsuario   = document.getElementById('filtro_usuario');
  var selectCelula    = document.getElementById('filtro_celula');
  var selectSerie     = document.getElementById('filtro_serie');
  var selectPeriodo   = document.getElementById('filtro_periodo');
  var selectDisc      = document.getElementById('filtro_disciplina');
  var areaResultados  = document.getElementById('areaResultadosDiarioCompleto');
  var filtrosLinha    = document.getElementById('dcFiltrosLinha');
  var reqAtual        = null;
  var ultimoHtmlArea  = null;

  var LARGURA_PAGINA_MM = 281;

  window.escaparHtml = function (texto) {
    var div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
  };

  /* Toast padrão PRISMA */
  var ToastPrisma = typeof Swal !== 'undefined' ? Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 2600,
    timerProgressBar: true,
    background: '#132c4e',
    color: '#f1f5f9',
    didOpen: function (toast) {
      toast.addEventListener('mouseenter', Swal.stopTimer);
      toast.addEventListener('mouseleave', Swal.resumeTimer);
    }
  }) : null;

  window.notificarToast = function (icon, title) {
    if (ToastPrisma) {
      ToastPrisma.fire({ icon: icon || 'info', title: title || '' });
    }
  };

  /* Modal SweetAlert2 padrão PRISMA */
  var BASE_SWAL = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    showClass: { popup: 'swal-fil-entrada' },
    customClass: {
      container: 'swal-fil-container',
      popup: 'swal-fil-popup',
      title: 'swal-fil-titulo',
      htmlContainer: 'swal-fil-html',
      actions: 'swal-fil-acoes',
      confirmButton: 'swal-fil-btn'
    }
  };

  window.alertaPadrao = function (opcoes) {
    if (typeof Swal === 'undefined') {
      window.alert((opcoes && opcoes.mensagem) || 'Aviso');
      return Promise.resolve();
    }
    var config = Object.assign({}, BASE_SWAL, opcoes || {});
    if (config.mensagem !== undefined) {
      config.html = '<p style="text-align: left; margin: 0;">' + window.escaparHtml(String(config.mensagem)) + '</p>';
      delete config.mensagem;
    }
    return Swal.fire(config);
  };

  function isUsuarioBloqueado() {
    return !!(selectUsuario && selectUsuario.classList.contains('select-locked'));
  }

  function lerFiltros() {
    return {
      filtro_usuario:    selectUsuario ? String(selectUsuario.value || '').trim() : '',
      filtro_celula:     selectCelula  ? String(selectCelula.value || '').trim()  : '',
      filtro_serie:      selectSerie   ? String(selectSerie.value || '').trim()   : '',
      filtro_periodo:    selectPeriodo ? String(selectPeriodo.value || '').trim() : '',
      filtro_disciplina: selectDisc    ? String(selectDisc.value || '').trim()    : ''
    };
  }

  function setSelectHabilitado(selectEl, habilitado) {
    if (!selectEl) return;
    selectEl.disabled = !habilitado;
    selectEl.classList.toggle('select-disabled', !habilitado);
    var wrap = selectEl.closest('.dc-select-campo');
    if (wrap) {
      wrap.classList.toggle('is-disabled', !habilitado);
    }
  }

  function atualizarEstadoControles(f) {
    var dados  = f || lerFiltros();
    var usrOk  = parseInt(dados.filtro_usuario || '0', 10) > 0;
    var celOk  = usrOk && parseInt(dados.filtro_celula || '0', 10) > 0;
    var serOk  = celOk && parseInt(dados.filtro_serie || '0', 10) > 0;
    var perOk  = serOk && parseInt(dados.filtro_periodo || '0', 10) > 0;

    if (selectUsuario) {
      var travado = isUsuarioBloqueado();
      selectUsuario.disabled = travado;
      var wrapUsr = selectUsuario.closest('.dc-select-campo');
      if (wrapUsr) wrapUsr.classList.toggle('is-locked', travado);
    }

    setSelectHabilitado(selectCelula, usrOk);
    setSelectHabilitado(selectSerie, celOk);
    setSelectHabilitado(selectPeriodo, serOk);
    setSelectHabilitado(selectDisc, perOk);
  }

  function opcoesIguais(selectEl, esperado) {
    if (selectEl.options.length !== esperado.length) return false;
    for (var k = 0; k < esperado.length; k++) {
      var opt = selectEl.options[k];
      if (opt.value !== esperado[k][0] || opt.textContent !== esperado[k][1]) return false;
    }
    return true;
  }

  function sincronizarOptions(selectEl, opcoes, valorAtual, textoPlaceholder, manterSemVazio) {
    if (!selectEl) return;
    var primeiroTexto = textoPlaceholder || (selectEl.options.length > 0 ? selectEl.options[0].textContent : '-- Selecione --');

    var esperado = [];
    if (!manterSemVazio) esperado.push(['', primeiroTexto]);
    (opcoes || []).forEach(function (item) {
      esperado.push([String(item.id), String(item.label)]);
    });

    /* Só reconstrói o <select> se as opções realmente mudaram (evita piscar) */
    if (!opcoesIguais(selectEl, esperado)) {
      var frag = document.createDocumentFragment();
      esperado.forEach(function (par) {
        var opt = document.createElement('option');
        opt.value = par[0];
        opt.textContent = par[1];
        frag.appendChild(opt);
      });
      selectEl.innerHTML = '';
      selectEl.appendChild(frag);
    }

    var existe = valorAtual !== '' && esperado.some(function (par) {
      return par[0] === String(valorAtual);
    });

    if (existe) {
      if (selectEl.value !== String(valorAtual)) selectEl.value = String(valorAtual);
    } else if (manterSemVazio && selectEl.options.length > 0) {
      selectEl.selectedIndex = 0;
    } else if (selectEl.value !== '') {
      selectEl.value = '';
    }
  }

  function atualizarBotaoLimpar(f, salasStr) {
    if (!filtrosLinha) return;
    var btnLimpar = document.getElementById('btnLimparFiltrosDc');
    var temFiltro = !!(
      (!isUsuarioBloqueado() && f.filtro_usuario) ||
      f.filtro_celula ||
      f.filtro_serie ||
      f.filtro_periodo ||
      f.filtro_disciplina ||
      (salasStr && salasStr !== '')
    );

    if (!btnLimpar) {
      btnLimpar = document.createElement('a');
      btnLimpar.id = 'btnLimparFiltrosDc';
      btnLimpar.className = 'btn-ghost dc-btn-limpar';
      btnLimpar.href = 'blank.php?pagina=diario/diario_completo';
      btnLimpar.textContent = 'Limpar';
      filtrosLinha.appendChild(btnLimpar);
    }

    btnLimpar.classList.toggle('is-oculto', !temFiltro);
    if (temFiltro) {
      btnLimpar.removeAttribute('aria-hidden');
      btnLimpar.removeAttribute('tabindex');
    } else {
      btnLimpar.setAttribute('aria-hidden', 'true');
      btnLimpar.setAttribute('tabindex', '-1');
    }
  }

  function construirUrlDiario(opcoes) {
    var opts  = opcoes || {};
    var atual = lerFiltros();

    var f = {
      filtro_usuario:    opts.filtro_usuario    !== undefined ? String(opts.filtro_usuario).trim()    : atual.filtro_usuario,
      filtro_celula:     opts.filtro_celula     !== undefined ? String(opts.filtro_celula).trim()     : atual.filtro_celula,
      filtro_serie:      opts.filtro_serie      !== undefined ? String(opts.filtro_serie).trim()      : atual.filtro_serie,
      filtro_periodo:    opts.filtro_periodo    !== undefined ? String(opts.filtro_periodo).trim()    : atual.filtro_periodo,
      filtro_disciplina: opts.filtro_disciplina !== undefined ? String(opts.filtro_disciplina).trim() : atual.filtro_disciplina,
      filtro_salas:      opts.filtro_salas      !== undefined ? String(opts.filtro_salas).trim()      : ''
    };

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'diario/diario_completo');
    if (f.filtro_usuario)    paramsVisiveis.set('filtro_usuario', f.filtro_usuario);
    if (f.filtro_celula)     paramsVisiveis.set('filtro_celula', f.filtro_celula);
    if (f.filtro_serie)      paramsVisiveis.set('filtro_serie', f.filtro_serie);
    if (f.filtro_periodo)    paramsVisiveis.set('filtro_periodo', f.filtro_periodo);
    if (f.filtro_disciplina) paramsVisiveis.set('filtro_disciplina', f.filtro_disciplina);
    if (f.filtro_salas)      paramsVisiveis.set('filtro_salas', f.filtro_salas);

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax:    'blank.php?' + paramsAjax.toString(),
      filtros:    f
    };
  }

  function carregarSemPiscar(opcoes, onConcluido) {
    if (!areaResultados) return;
    var urls = construirUrlDiario(opcoes);
    var f    = urls.filtros;

    atualizarBotaoLimpar(f, f.filtro_salas);
    atualizarEstadoControles(f);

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
        if (!resp.ok) throw new Error('HTTP ' + resp.status);
        return resp.json();
      })
      .then(function (data) {
        if (!data || data.sucesso !== true || typeof data.html !== 'string') {
          window.location.href = urls.urlVisivel;
          return;
        }

        if (data.html !== ultimoHtmlArea) {
          var alturaAntes = areaResultados.offsetHeight;
          var scrollAntes = window.pageYOffset || document.documentElement.scrollTop || 0;

          areaResultados.style.minHeight = alturaAntes + 'px';
          areaResultados.innerHTML = data.html;
          ultimoHtmlArea = data.html;
          window.scrollTo(0, scrollAntes);

          requestAnimationFrame(function () {
            areaResultados.style.minHeight = '';
            window.scrollTo(0, scrollAntes);
          });
        }

        var efetivos = data.filtros ? Object.assign({}, f, {
          filtro_usuario:    String(data.filtros.filtro_usuario || ''),
          filtro_celula:     String(data.filtros.filtro_celula || ''),
          filtro_serie:      String(data.filtros.filtro_serie || ''),
          filtro_periodo:    String(data.filtros.filtro_periodo || ''),
          filtro_disciplina: String(data.filtros.filtro_disciplina || ''),
          filtro_salas:      String(data.filtros.filtro_salas || '')
        }) : f;

        if (data.opcoes) {
          if (selectUsuario && Array.isArray(data.opcoes.usuarios)) {
            sincronizarOptions(selectUsuario, data.opcoes.usuarios, efetivos.filtro_usuario, '-- 1. Usuário (Professor) --', isUsuarioBloqueado());
          }
          var usrOk = parseInt(efetivos.filtro_usuario || '0', 10) > 0;
          var celOk = usrOk && parseInt(efetivos.filtro_celula || '0', 10) > 0;
          var serOk = celOk && parseInt(efetivos.filtro_serie || '0', 10) > 0;
          var perOk = serOk && parseInt(efetivos.filtro_periodo || '0', 10) > 0;

          sincronizarOptions(selectCelula, data.opcoes.celulas, efetivos.filtro_celula, usrOk ? '-- 2. Célula --' : '-- Aguardando Usuário --');
          sincronizarOptions(selectSerie, data.opcoes.series, efetivos.filtro_serie, celOk ? '-- 3. Série --' : '-- Aguardando Célula --');
          sincronizarOptions(selectPeriodo, data.opcoes.periodos, efetivos.filtro_periodo, serOk ? '-- 4. Período --' : '-- Aguardando Série --');
          sincronizarOptions(selectDisc, data.opcoes.disciplinas, efetivos.filtro_disciplina, perOk ? '-- 5. Disciplina --' : '-- Aguardando Período --');
        }

        atualizarBotaoLimpar(efetivos, efetivos.filtro_salas);
        atualizarEstadoControles(efetivos);

        if (typeof onConcluido === 'function') {
          onConcluido(efetivos);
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

  /* Eventos da cascata */
  if (selectUsuario) {
    selectUsuario.addEventListener('change', function () {
      if (selectCelula)  selectCelula.value  = '';
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      carregarSemPiscar({
        filtro_usuario: selectUsuario.value,
        filtro_celula: '', filtro_serie: '', filtro_periodo: '', filtro_disciplina: '', filtro_salas: ''
      });
    });
  }

  if (selectCelula) {
    selectCelula.addEventListener('change', function () {
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      carregarSemPiscar({
        filtro_celula: selectCelula.value,
        filtro_serie: '', filtro_periodo: '', filtro_disciplina: '', filtro_salas: ''
      });
    });
  }

  if (selectSerie) {
    selectSerie.addEventListener('change', function () {
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      carregarSemPiscar({
        filtro_serie: selectSerie.value,
        filtro_periodo: '', filtro_disciplina: '', filtro_salas: ''
      });
    });
  }

  if (selectPeriodo) {
    selectPeriodo.addEventListener('change', function () {
      if (selectDisc) selectDisc.value = '';
      carregarSemPiscar({
        filtro_periodo: selectPeriodo.value,
        filtro_disciplina: '', filtro_salas: ''
      });
    });
  }

  if (selectDisc) {
    selectDisc.addEventListener('change', function () {
      carregarSemPiscar({
        filtro_disciplina: selectDisc.value,
        filtro_salas: ''
      });
    });
  }

  /* Delegação de eventos na área dinâmica (Limpar, Checkboxes, Carregar Salas e Gerar PDF) */
  document.addEventListener('click', function (ev) {
    var btnLimpar = ev.target.closest('#btnLimparFiltrosDc');
    if (btnLimpar) {
      ev.preventDefault();
      var usuarioReset = isUsuarioBloqueado() && selectUsuario ? selectUsuario.value : '';
      if (selectUsuario && !isUsuarioBloqueado()) selectUsuario.value = '';
      if (selectCelula)  selectCelula.value  = '';
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      carregarSemPiscar({
        filtro_usuario: usuarioReset,
        filtro_celula: '', filtro_serie: '', filtro_periodo: '', filtro_disciplina: '', filtro_salas: ''
      }, function () {
        window.notificarToast('info', 'Filtros redefinidos.');
      });
      return;
    }

    var btnCarregar = ev.target.closest('#btnCarregarSalasDc');
    if (btnCarregar) {
      var ids = Array.from(document.querySelectorAll('input[name="sala_check"]:checked')).map(function (c) { return c.value; });
      if (!ids.length) {
        window.alertaPadrao({
          icon: 'warning',
          title: 'Atenção',
          mensagem: 'Marque ao menos uma sala para carregar o Diário Completo.'
        });
        return;
      }
      carregarSemPiscar({ filtro_salas: ids.join(',') }, function () {
        window.notificarToast('success', ids.length + (ids.length === 1 ? ' sala carregada!' : ' salas carregadas!'));
      });
      return;
    }

    var btnVer = ev.target.closest('#btnVisualizarDiarioCompleto');
    if (btnVer) {
      visualizarDiarioCompletoPdf();
      return;
    }

    var btnPdf = ev.target.closest('#btnGerarDiarioCompleto');
    if (btnPdf) {
      baixarDiarioCompletoPdf();
      return;
    }

    if (ev.target.closest('[data-dc-fechar]')) {
      fecharVisualizadorPdf();
    }
  });

  document.addEventListener('change', function (ev) {
    if (ev.target && ev.target.id === 'dc_marcar_todas') {
      var marcar = ev.target.checked;
      document.querySelectorAll('input[name="sala_check"]').forEach(function (c) {
        c.checked = marcar;
        var card = c.closest('.dc-sala-check-card');
        if (card) card.classList.toggle('is-checked', marcar);
      });
      return;
    }

    if (ev.target && ev.target.name === 'sala_check') {
      var cardAtual = ev.target.closest('.dc-sala-check-card');
      if (cardAtual) cardAtual.classList.toggle('is-checked', ev.target.checked);

      var todos = Array.from(document.querySelectorAll('input[name="sala_check"]'));
      var chkTodas = document.getElementById('dc_marcar_todas');
      if (chkTodas && todos.length > 0) {
        chkTodas.checked = todos.every(function (c) { return c.checked; });
      }
    }
  });

  /* Ajuste fino para versos com 35 a 48 dias */
  function ajustarVersoParaMuitosDias(elemento) {
    var folha = elemento.querySelector('.pdf-folha-a4-paisagem-verso');
    if (!folha) return;
    var totalDias = parseInt(folha.getAttribute('data-total-dias') || '0', 10);
    if (totalDias <= 34) return;

    elemento.querySelectorAll('.pdf-col-dia-head').forEach(function (el) {
      el.style.width = '11.5px'; el.style.minWidth = '11.5px'; el.style.fontSize = '5.2pt';
    });
    elemento.querySelectorAll('.pdf-checkbox-freq').forEach(function (el) {
      el.style.width = '11.5px'; el.style.height = '11.5px';
      el.style.minWidth = '11.5px'; el.style.fontSize = '6.2pt';
    });
    elemento.querySelectorAll('.pdf-col-dias-grupo').forEach(function (el) {
      el.style.gap = '1px';
    });
  }

  /* ======================================================================
     PDF ÚNICO (Frente + Verso de cada sala) — Visualizar em tela OU baixar
     ====================================================================== */
  var cachePdf          = { assinatura: '', blob: null, url: null, paginas: 0 };
  var gerandoPdf        = false;
  var visualizadorPdf   = null;

  function nomeArquivoPdf() {
    var d = new Date();
    var p = function (n) { return String(n).padStart(2, '0'); };
    return 'diario_completo_' + d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + '.pdf';
  }

  function alternarBotoesPdf(desabilitar) {
    ['btnVisualizarDiarioCompleto', 'btnGerarDiarioCompleto'].forEach(function (id) {
      var b = document.getElementById(id);
      if (b) b.disabled = !!desabilitar;
    });
  }

  /* Gera o PDF (ou reaproveita o já gerado se as salas não mudaram) */
  async function obterPdfDiario() {
    var moldes = document.getElementById('moldes-impressao-dc');
    var origem = moldes ? Array.from(moldes.querySelectorAll('.pagina-diario')) : [];

    if (!origem.length) {
      window.alertaPadrao({
        icon: 'warning',
        title: 'Nada para gerar',
        mensagem: 'Carregue ao menos uma sala antes de gerar o PDF.'
      });
      return null;
    }

    if (typeof html2pdf === 'undefined') {
      window.alertaPadrao({
        icon: 'error',
        title: 'Biblioteca indisponível',
        mensagem: 'A biblioteca de geração de PDF não foi carregada. Verifique sua conexão.'
      });
      return null;
    }

    var assinatura = moldes.innerHTML;
    if (cachePdf.blob && cachePdf.assinatura === assinatura) {
      return cachePdf;
    }

    var totalPaginas = origem.length;

    Swal.fire({
      title: 'Gerando Diário Completo...',
      text: 'Processando página 1 de ' + totalPaginas,
      allowOutsideClick: false,
      customClass: { container: 'swal-fil-container', popup: 'swal-fil-popup', title: 'swal-fil-titulo' },
      didOpen: function () { Swal.showLoading(); }
    });

    var opcoes = {
      margin:      [3, 8, 5, 8],
      image:       { type: 'jpeg', quality: 0.98 },
      html2canvas: { scale: 2, useCORS: true, letterRendering: true, scrollY: 0, scrollX: 0 },
      jsPDF:       { unit: 'mm', format: 'a4', orientation: 'landscape' }
    };

    var captura = document.createElement('div');
    captura.style.position   = 'fixed';
    captura.style.top        = '0';
    captura.style.left       = '0';
    captura.style.width      = '281mm';
    captura.style.background = '#ffffff';
    captura.style.zIndex     = '-9999';
    captura.style.opacity    = '1';
    document.body.appendChild(captura);

    try {
      var pdf = null;

      for (var i = 0; i < totalPaginas; i++) {
        Swal.update({ text: 'Processando página ' + (i + 1) + ' de ' + totalPaginas });

        var clone = origem[i].cloneNode(true);
        clone.removeAttribute('id');
        ajustarVersoParaMuitosDias(clone);

        captura.innerHTML = '';
        captura.appendChild(clone);

        if (i === 0) {
          pdf = await html2pdf().set(opcoes).from(clone).toPdf().get('pdf');
        } else {
          var canvas   = await html2pdf().set(opcoes).from(clone).toCanvas().get('canvas');
          var alturaMm = canvas.height * LARGURA_PAGINA_MM / canvas.width;
          pdf.addPage('a4', 'landscape');
          pdf.addImage(canvas.toDataURL('image/jpeg', 0.98), 'JPEG', 8, 3, LARGURA_PAGINA_MM, alturaMm);
        }
      }

      var blob = pdf.output('blob');
      if (cachePdf.url) {
        URL.revokeObjectURL(cachePdf.url);
      }
      cachePdf = {
        assinatura: assinatura,
        blob:       blob,
        url:        URL.createObjectURL(blob),
        paginas:    totalPaginas
      };

      Swal.close();
      return cachePdf;
    } catch (err) {
      console.error('Erro ao gerar Diário Completo:', err);
      Swal.close();
      window.alertaPadrao({
        icon: 'error',
        title: 'Erro ao gerar PDF',
        mensagem: 'Não foi possível gerar o PDF. Verifique o console (F12) para mais detalhes.'
      });
      return null;
    } finally {
      if (document.body.contains(captura)) {
        document.body.removeChild(captura);
      }
    }
  }

  /* Visualizador próprio (tela cheia) — independente do SweetAlert2 */
  function fecharVisualizadorPdf() {
    if (visualizadorPdf && visualizadorPdf.parentNode) {
      visualizadorPdf.parentNode.removeChild(visualizadorPdf);
    }
    visualizadorPdf = null;
    document.body.style.overflow = '';
  }

  function abrirVisualizadorPdf(info) {
    fecharVisualizadorPdf();

    var nome   = nomeArquivoPdf();
    var inline = (typeof navigator.pdfViewerEnabled === 'boolean') ? navigator.pdfViewerEnabled : true;

    var corpo = inline
      ? '<iframe class="dc-viewer-frame" src="' + info.url + '" title="Diário Completo em PDF"></iframe>'
      : '<div class="dc-viewer-aviso">Este navegador não exibe PDF dentro da página.<br>' +
        'Use <strong>Abrir em nova aba</strong> ou <strong>Baixar PDF</strong>.</div>';

    var ov = document.createElement('div');
    ov.className = 'dc-viewer-overlay';
    ov.setAttribute('role', 'dialog');
    ov.setAttribute('aria-modal', 'true');
    ov.innerHTML =
      '<div class="dc-viewer-barra">' +
        '<h3 class="dc-viewer-titulo">Diário Completo — ' + info.paginas + ' página(s)</h3>' +
        '<div class="dc-viewer-acoes">' +
          '<a class="dc-viewer-btn" href="' + info.url + '" target="_blank" rel="noopener">Abrir em nova aba</a>' +
          '<a class="dc-viewer-btn is-pdf" href="' + info.url + '" download="' + nome + '">Baixar PDF</a>' +
          '<button type="button" class="dc-viewer-btn" data-dc-fechar="1">Fechar (Esc)</button>' +
        '</div>' +
      '</div>' +
      '<div class="dc-viewer-corpo">' + corpo + '</div>';

    document.body.appendChild(ov);
    document.body.style.overflow = 'hidden';
    visualizadorPdf = ov;
  }

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && visualizadorPdf) {
      fecharVisualizadorPdf();
    }
  });

  /* Botão: VISUALIZAR PDF */
  async function visualizarDiarioCompletoPdf() {
    if (gerandoPdf) return;
    gerandoPdf = true;
    alternarBotoesPdf(true);
    try {
      var info = await obterPdfDiario();
      if (info) {
        abrirVisualizadorPdf(info);
      }
    } finally {
      gerandoPdf = false;
      alternarBotoesPdf(false);
    }
  }

  /* Botão: BAIXAR PDF */
  async function baixarDiarioCompletoPdf() {
    if (gerandoPdf) return;
    gerandoPdf = true;
    alternarBotoesPdf(true);
    try {
      var info = await obterPdfDiario();
      if (info) {
        var a = document.createElement('a');
        a.href = info.url;
        a.download = nomeArquivoPdf();
        a.style.display = 'none';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () {
          if (a.parentNode) a.parentNode.removeChild(a);
        }, 1000);
        window.notificarToast('success', 'Download do PDF iniciado (' + info.paginas + ' página(s)).');
      }
    } finally {
      gerandoPdf = false;
      alternarBotoesPdf(false);
    }
  }

  atualizarEstadoControles(lerFiltros());
})();