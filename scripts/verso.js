/**
 * PRISMA - Verso do Diário (filtros em cascata, seleção de sala, boletim e PDF A4 paisagem)
 * Caminho: /prisma/scripts/verso.js
 * Usado por: /prisma/paginas/diario/verso.php
 * Dependências (carregadas antes pelo PHP): SweetAlert2 e html2pdf.js
 */
(function () {
  'use strict';

  var PAGINA = 'diario/verso';

  var selectUsuario  = document.getElementById('filtro_usuario');
  var selectCelula   = document.getElementById('filtro_celula');
  var selectSerie    = document.getElementById('filtro_serie');
  var selectPeriodo  = document.getElementById('filtro_periodo');
  var selectDisc     = document.getElementById('filtro_disciplina');
  var selectSala     = document.getElementById('filtro_sala_id');
  var areaResultados = document.getElementById('areaResultadosVerso');
  var filtrosLinha   = document.getElementById('vsFiltrosLinha');
  var reqAtual       = null;
  var ultimoHtmlArea = null;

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
      confirmButton: 'swal-fil-btn',
      cancelButton: 'swal-fil-btn'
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

  /* ======================================================================
     FILTROS EM CASCATA (sem recarregar a página, sem piscar)
     ====================================================================== */
  function isUsuarioBloqueado() {
    return !!(selectUsuario && selectUsuario.classList.contains('select-locked'));
  }

  function valorDe(selectEl) {
    return selectEl ? String(selectEl.value || '').trim() : '';
  }

  function lerFiltros() {
    return {
      filtro_usuario:    valorDe(selectUsuario),
      filtro_celula:     valorDe(selectCelula),
      filtro_serie:      valorDe(selectSerie),
      filtro_periodo:    valorDe(selectPeriodo),
      filtro_disciplina: valorDe(selectDisc),
      filtro_sala_id:    valorDe(selectSala)
    };
  }

  function setSelectHabilitado(selectEl, habilitado) {
    if (!selectEl) return;
    selectEl.disabled = !habilitado;
    selectEl.classList.toggle('select-disabled', !habilitado);
    var wrap = selectEl.closest('.vs-select-campo');
    if (wrap) {
      wrap.classList.toggle('is-disabled', !habilitado);
    }
  }

  function atualizarEstadoControles(f) {
    var dados = f || lerFiltros();
    var usrOk = parseInt(dados.filtro_usuario || '0', 10) > 0;
    var celOk = usrOk && parseInt(dados.filtro_celula || '0', 10) > 0;
    var serOk = celOk && parseInt(dados.filtro_serie || '0', 10) > 0;
    var perOk = serOk && parseInt(dados.filtro_periodo || '0', 10) > 0;
    var disOk = perOk && parseInt(dados.filtro_disciplina || '0', 10) > 0;

    if (selectUsuario) {
      var travado = isUsuarioBloqueado();
      selectUsuario.disabled = travado;
      var wrapUsr = selectUsuario.closest('.vs-select-campo');
      if (wrapUsr) wrapUsr.classList.toggle('is-locked', travado);
    }

    setSelectHabilitado(selectCelula, usrOk);
    setSelectHabilitado(selectSerie, celOk);
    setSelectHabilitado(selectPeriodo, serOk);
    setSelectHabilitado(selectDisc, perOk);
    setSelectHabilitado(selectSala, disOk);
  }

  function opcoesIguais(selectEl, esperado) {
    if (selectEl.options.length !== esperado.length) return false;
    for (var k = 0; k < esperado.length; k++) {
      var opt = selectEl.options[k];
      if (opt.value !== esperado[k][0] || opt.textContent !== esperado[k][1]) return false;
    }
    return true;
  }

  /* Só reconstrói o <select> se as opções realmente mudaram (evita piscar) */
  function sincronizarOptions(selectEl, opcoes, valorAtual, textoPlaceholder, manterSemVazio) {
    if (!selectEl) return;
    var primeiroTexto = textoPlaceholder || (selectEl.options.length > 0 ? selectEl.options[0].textContent : '-- Selecione --');

    var esperado = [];
    if (!manterSemVazio) esperado.push(['', primeiroTexto]);
    (opcoes || []).forEach(function (item) {
      esperado.push([String(item.id), String(item.label)]);
    });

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

  function atualizarBotaoLimpar(f) {
    if (!filtrosLinha) return;
    var btnLimpar = document.getElementById('btnLimparFiltrosVs');
    var temFiltro = !!(
      (!isUsuarioBloqueado() && f.filtro_usuario) ||
      f.filtro_celula ||
      f.filtro_serie ||
      f.filtro_periodo ||
      f.filtro_disciplina ||
      f.filtro_sala_id
    );

    if (!btnLimpar) {
      btnLimpar = document.createElement('a');
      btnLimpar.id = 'btnLimparFiltrosVs';
      btnLimpar.className = 'btn-ghost vs-btn-limpar';
      btnLimpar.href = 'blank.php?pagina=' + PAGINA;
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

  function construirUrl(opcoes) {
    var opts  = opcoes || {};
    var atual = lerFiltros();
    var chaves = ['filtro_usuario', 'filtro_celula', 'filtro_serie', 'filtro_periodo', 'filtro_disciplina', 'filtro_sala_id'];
    var f = {};

    chaves.forEach(function (c) {
      f[c] = opts[c] !== undefined ? String(opts[c]).trim() : atual[c];
    });

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', PAGINA);
    chaves.forEach(function (c) {
      if (f[c]) paramsVisiveis.set(c, f[c]);
    });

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
    var urls = construirUrl(opcoes);
    var f    = urls.filtros;

    atualizarBotaoLimpar(f);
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

        var efetivos = Object.assign({}, f);
        if (data.filtros) {
          Object.keys(data.filtros).forEach(function (c) {
            efetivos[c] = String(data.filtros[c] || '');
          });
        }

        if (data.opcoes) {
          var usrOk = parseInt(efetivos.filtro_usuario || '0', 10) > 0;
          var celOk = usrOk && parseInt(efetivos.filtro_celula || '0', 10) > 0;
          var serOk = celOk && parseInt(efetivos.filtro_serie || '0', 10) > 0;
          var perOk = serOk && parseInt(efetivos.filtro_periodo || '0', 10) > 0;
          var disOk = perOk && parseInt(efetivos.filtro_disciplina || '0', 10) > 0;

          if (selectUsuario && Array.isArray(data.opcoes.usuarios)) {
            sincronizarOptions(selectUsuario, data.opcoes.usuarios, efetivos.filtro_usuario, '-- 1. Usuário (Professor) --', isUsuarioBloqueado());
          }
          sincronizarOptions(selectCelula,  data.opcoes.celulas,     efetivos.filtro_celula,     usrOk ? '-- 2. Célula --'     : '-- Aguardando Usuário --');
          sincronizarOptions(selectSerie,   data.opcoes.series,      efetivos.filtro_serie,      celOk ? '-- 3. Série --'      : '-- Aguardando Célula --');
          sincronizarOptions(selectPeriodo, data.opcoes.periodos,    efetivos.filtro_periodo,    serOk ? '-- 4. Período --'    : '-- Aguardando Série --');
          sincronizarOptions(selectDisc,    data.opcoes.disciplinas, efetivos.filtro_disciplina, perOk ? '-- 5. Disciplina --' : '-- Aguardando Período --');
          sincronizarOptions(selectSala,    data.opcoes.salas,       efetivos.filtro_sala_id,    disOk ? '-- 6. Escolha uma sala --' : '-- Conclua os filtros acima para listar as salas --');
        }

        atualizarBotaoLimpar(efetivos);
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

  /* Eventos da cascata: cada nível limpa os níveis seguintes */
  if (selectUsuario) {
    selectUsuario.addEventListener('change', function () {
      carregarSemPiscar({
        filtro_usuario: selectUsuario.value,
        filtro_celula: '', filtro_serie: '', filtro_periodo: '', filtro_disciplina: '', filtro_sala_id: ''
      });
    });
  }

  if (selectCelula) {
    selectCelula.addEventListener('change', function () {
      carregarSemPiscar({
        filtro_celula: selectCelula.value,
        filtro_serie: '', filtro_periodo: '', filtro_disciplina: '', filtro_sala_id: ''
      });
    });
  }

  if (selectSerie) {
    selectSerie.addEventListener('change', function () {
      carregarSemPiscar({
        filtro_serie: selectSerie.value,
        filtro_periodo: '', filtro_disciplina: '', filtro_sala_id: ''
      });
    });
  }

  if (selectPeriodo) {
    selectPeriodo.addEventListener('change', function () {
      carregarSemPiscar({
        filtro_periodo: selectPeriodo.value,
        filtro_disciplina: '', filtro_sala_id: ''
      });
    });
  }

  if (selectDisc) {
    selectDisc.addEventListener('change', function () {
      carregarSemPiscar({
        filtro_disciplina: selectDisc.value,
        filtro_sala_id: ''
      });
    });
  }

  if (selectSala) {
    selectSala.addEventListener('change', function () {
      var temSala = parseInt(selectSala.value || '0', 10) > 0;
      carregarSemPiscar({ filtro_sala_id: selectSala.value }, function () {
        if (temSala) {
          window.notificarToast('success', 'Boletim da sala carregado!');
        }
      });
    });
  }

  /* ======================================================================
     PDF (A4 paisagem) — Visualizar em tela OU baixar
     ====================================================================== */
  var cachePdf        = { assinatura: '', blob: null, url: null, nome: '' };
  var gerandoPdf      = false;
  var visualizadorPdf = null;

  function nomeArquivoPdf(molde) {
    var nome = molde ? molde.getAttribute('data-arquivo') : '';
    if (nome) return nome;
    var d = new Date();
    var p = function (n) { return String(n).padStart(2, '0'); };
    return 'verso_diario_' + d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + '.pdf';
  }

  function alternarBotoesPdf(desabilitar) {
    ['btnVisualizarVerso', 'btnGerarVerso'].forEach(function (id) {
      var b = document.getElementById(id);
      if (b) b.disabled = !!desabilitar;
    });
  }

  /* Ajuste fino para versos com 35 a 48 dias (mantém folga para o nome do aluno) */
  function ajustarVersoParaMuitosDias(elemento) {
    var totalDias = parseInt(elemento.getAttribute('data-total-dias') || '0', 10);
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

  /* Gera o PDF (ou reaproveita o já gerado se os dados não mudaram) */
  async function obterPdfVerso() {
    var molde = document.getElementById('molde-pdf-verso');

    if (!molde) {
      window.alertaPadrao({
        icon: 'warning',
        title: 'Nada para gerar',
        mensagem: 'Selecione uma sala com alunos no boletim antes de gerar o PDF.'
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

    var assinatura = molde.outerHTML;
    if (cachePdf.blob && cachePdf.assinatura === assinatura) {
      return cachePdf;
    }

    Swal.fire({
      title: 'Gerando Verso do Diário...',
      text: 'Formatando verso do diário em A4 paisagem...',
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

    /* Clone visível apenas durante a captura: garante que rodapé, horas e assinatura não sejam cortados */
    var captura = document.createElement('div');
    captura.style.position   = 'fixed';
    captura.style.top        = '0';
    captura.style.left       = '0';
    captura.style.width      = LARGURA_PAGINA_MM + 'mm';
    captura.style.background = '#ffffff';
    captura.style.zIndex     = '-9999';
    captura.style.opacity    = '1';

    var clone = molde.cloneNode(true);
    clone.removeAttribute('id');
    ajustarVersoParaMuitosDias(clone);
    captura.appendChild(clone);
    document.body.appendChild(captura);

    try {
      var pdf  = await html2pdf().set(opcoes).from(clone).toPdf().get('pdf');
      var blob = pdf.output('blob');

      if (cachePdf.url) {
        URL.revokeObjectURL(cachePdf.url);
      }
      cachePdf = {
        assinatura: assinatura,
        blob:       blob,
        url:        URL.createObjectURL(blob),
        nome:       nomeArquivoPdf(molde)
      };

      Swal.close();
      return cachePdf;
    } catch (err) {
      console.error('Erro ao gerar Verso do Diário:', err);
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

    var inline = (typeof navigator.pdfViewerEnabled === 'boolean') ? navigator.pdfViewerEnabled : true;

    var corpo = inline
      ? '<iframe class="vs-viewer-frame" src="' + info.url + '" title="Verso do Diário em PDF"></iframe>'
      : '<div class="vs-viewer-aviso">Este navegador não exibe PDF dentro da página.<br>' +
        'Use <strong>Abrir em nova aba</strong> ou <strong>Baixar PDF</strong>.</div>';

    var ov = document.createElement('div');
    ov.className = 'vs-viewer-overlay';
    ov.setAttribute('role', 'dialog');
    ov.setAttribute('aria-modal', 'true');
    ov.innerHTML =
      '<div class="vs-viewer-barra">' +
        '<h3 class="vs-viewer-titulo">Verso do Diário — A4 Paisagem</h3>' +
        '<div class="vs-viewer-acoes">' +
          '<a class="vs-viewer-btn" href="' + info.url + '" target="_blank" rel="noopener">Abrir em nova aba</a>' +
          '<a class="vs-viewer-btn is-pdf" href="' + info.url + '" download="' + window.escaparHtml(info.nome) + '">Baixar PDF</a>' +
          '<button type="button" class="vs-viewer-btn" data-vs-fechar="1">Fechar (Esc)</button>' +
        '</div>' +
      '</div>' +
      '<div class="vs-viewer-corpo">' + corpo + '</div>';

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
  async function visualizarVersoPdf() {
    if (gerandoPdf) return;
    gerandoPdf = true;
    alternarBotoesPdf(true);
    try {
      var info = await obterPdfVerso();
      if (info) {
        abrirVisualizadorPdf(info);
      }
    } finally {
      gerandoPdf = false;
      alternarBotoesPdf(false);
    }
  }

  /* Botão: BAIXAR PDF */
  async function baixarVersoPdf() {
    if (gerandoPdf) return;
    gerandoPdf = true;
    alternarBotoesPdf(true);
    try {
      var info = await obterPdfVerso();
      if (info) {
        var a = document.createElement('a');
        a.href = info.url;
        a.download = info.nome;
        a.style.display = 'none';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () {
          if (a.parentNode) a.parentNode.removeChild(a);
        }, 1000);
        window.notificarToast('success', 'Download do PDF iniciado.');
      }
    } finally {
      gerandoPdf = false;
      alternarBotoesPdf(false);
    }
  }

  /* Cliques (delegação: a área de resultados é substituída via AJAX) */
  document.addEventListener('click', function (ev) {
    var btnLimpar = ev.target.closest('#btnLimparFiltrosVs');
    if (btnLimpar) {
      ev.preventDefault();
      var usuarioReset = isUsuarioBloqueado() && selectUsuario ? selectUsuario.value : '';
      carregarSemPiscar({
        filtro_usuario: usuarioReset,
        filtro_celula: '', filtro_serie: '', filtro_periodo: '', filtro_disciplina: '', filtro_sala_id: ''
      }, function () {
        window.notificarToast('info', 'Filtros redefinidos.');
      });
      return;
    }

    if (ev.target.closest('#btnVisualizarVerso')) {
      visualizarVersoPdf();
      return;
    }

    if (ev.target.closest('#btnGerarVerso')) {
      baixarVersoPdf();
      return;
    }

    if (ev.target.closest('[data-vs-fechar]')) {
      fecharVisualizadorPdf();
    }
  });

  atualizarEstadoControles(lerFiltros());
})();