(function () {
  'use strict';

  var areaResultados = document.getElementById('areaResultadosDemandas');
  var filtroEncerrados = document.getElementById('filtroEncerrados');
  var filtroFrente = document.getElementById('filtroFrente');
  var filtroBusca = document.getElementById('filtroBusca');
  var btnLimparFiltros = document.getElementById('btnLimparFiltros');

  var modalAndamento = document.getElementById('modalAndamentoDemanda');
  var formAndamento = document.getElementById('formAndamentoDemanda');
  var campoDemandaId = document.getElementById('campoDemandaId');
  var resumoDemandaEl = document.getElementById('resumoDemandaModal');
  var campoDtaAndamento = document.getElementById('campoDtaAndamento');
  var campoSituacao = document.getElementById('campoSituacao');
  var campoDescricao = document.getElementById('campoDescricaoAndamento');
  var btnFecharModal = document.getElementById('btnFecharModalAndamento');
  var btnCancelarModal = document.getElementById('btnCancelarModalAndamento');
  var btnSalvarAndamento = document.getElementById('btnSalvarAndamento');

  var modalTimeline = document.getElementById('modalTimelineAndamentos');
  var tituloTimelineEl = document.getElementById('tituloTimelineModal');
  var resumoTimelineEl = document.getElementById('resumoTimelineModal');
  var corpoTimelineEl = document.getElementById('corpoTimelineModal');
  var btnFecharTimeline = document.getElementById('btnFecharModalTimeline');
  var btnFecharTimelineRodape = document.getElementById('btnFecharTimelineRodape');
  var btnImprimirTimelinePdf = document.getElementById('btnImprimirTimelinePdf');

  var demandaTimelineAtual = null;

  var FUNDO_CLARO = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST = 2400;
  var reqAtual = null;
  var timerBusca = null;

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

  function slugSituacao(situacao) {
    return String(situacao || '')
      .toLowerCase()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/[^a-z0-9]+/g, '_')
      .replace(/^_|_$/g, '');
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

  var flashEl = document.getElementById('flashGerenciaData');
  if (flashEl) {
    var fTipo = flashEl.dataset.tipo;
    var fTitulo = flashEl.dataset.titulo;
    var fTexto = flashEl.dataset.texto;
    if (fTipo === 'toast') {
      mostrarToast(fTitulo, fTexto);
    } else if (fTipo === 'erro') {
      avisar('error', fTitulo, fTexto);
    }
  }

  function agoraDatetimeLocal() {
    var agora = new Date();
    var offsetMs = agora.getTimezoneOffset() * 60000;
    return new Date(agora.getTime() - offsetMs).toISOString().slice(0, 16);
  }

  function montarHtmlResumo(dados) {
    return (
      '<div><strong>Protocolo:</strong> ' + escaparHtml(dados.protocolo || ('#' + dados.id)) +
      ' · <strong>Frente:</strong> ' + escaparHtml(dados.frente || '-') +
      ' · <strong>Setor:</strong> ' + escaparHtml(dados.setor || '-') + '</div>' +
      '<div><strong>Solicitante:</strong> ' + escaparHtml(dados.solicitante || '-') +
      ' · <strong>Objetivo:</strong> ' + escaparHtml(dados.objetivo || '-') + '</div>'
    );
  }

  function obterMapaTimelines() {
    var scriptDados = document.getElementById('dadosTimelinePagina');
    if (!scriptDados) return {};
    try {
      var parsed = JSON.parse(scriptDados.textContent || '{}');
      return parsed && typeof parsed === 'object' ? parsed : {};
    } catch (e) {
      return {};
    }
  }

  function abrirModalAndamento(dados) {
    if (!modalAndamento || !formAndamento) return;
    campoDemandaId.value = dados.id || '';
    if (campoDtaAndamento) {
      campoDtaAndamento.value = agoraDatetimeLocal();
    }
    if (campoSituacao) {
      campoSituacao.value = 'EM ESTUDO';
    }
    if (campoDescricao) {
      campoDescricao.value = '';
    }
    if (resumoDemandaEl) {
      resumoDemandaEl.innerHTML = montarHtmlResumo(dados);
    }
    modalAndamento.classList.add('is-aberto');
    modalAndamento.setAttribute('aria-hidden', 'false');
    if (campoSituacao) campoSituacao.focus();
  }

  function fecharModalAndamento() {
    if (!modalAndamento) return;
    modalAndamento.classList.remove('is-aberto');
    modalAndamento.setAttribute('aria-hidden', 'true');
  }

  function fecharModalTimeline() {
    if (!modalTimeline) return;
    modalTimeline.classList.remove('is-aberto');
    modalTimeline.setAttribute('aria-hidden', 'true');
  }

  function abrirModalTimeline(dados) {
    if (!modalTimeline || !corpoTimelineEl) return;

    demandaTimelineAtual = dados || null;

    if (tituloTimelineEl) {
      tituloTimelineEl.innerHTML =
        '<i class="ti ti-timeline" aria-hidden="true"></i>Timeline de Andamentos — ' +
        escaparHtml(dados.protocolo || ('#' + dados.id));
    }
    if (resumoTimelineEl) {
      resumoTimelineEl.innerHTML = montarHtmlResumo(dados);
    }

    var mapa = obterMapaTimelines();
    var listaAndamentos = mapa[String(dados.id)] || [];

    if (!Array.isArray(listaAndamentos) || listaAndamentos.length === 0) {
      corpoTimelineEl.innerHTML =
        '<div class="gd-timeline-vazio">Nenhum andamento registrado para este chamado até o momento.</div>';
    } else {
      var itensHtml = listaAndamentos.map(function (item, idx) {
        var sitUpper = String(item.situacao || '').toUpperCase().trim();
        var slug = slugSituacao(sitUpper);
        var classesItem = 'gd-timeline-item';
        if (idx === 0) classesItem += ' is-atual';
        if (sitUpper === 'ENCERRADO') classesItem += ' is-encerrado';

        return (
          '<div class="' + classesItem + '">' +
            '<span class="gd-timeline-ponto" aria-hidden="true"></span>' +
            '<div class="gd-timeline-cabecalho">' +
              '<span class="gd-pill gd-sit-' + escaparHtml(slug) + '">' + escaparHtml(sitUpper) + '</span>' +
              '<span class="gd-timeline-data">' +
                '<i class="ti ti-calendar-time" aria-hidden="true"></i>' +
                escaparHtml(item.data_formatada || item.dtaAndamentto || '-') +
              '</span>' +
            '</div>' +
            '<div class="gd-timeline-meta">' +
              '<span><i class="ti ti-user" aria-hidden="true"></i><strong>Responsável:</strong> ' +
                escaparHtml(item.usuario_nome || ('#' + item.usuario)) +
              '</span>' +
              (idx === 0 ? '<span><i class="ti ti-pin" aria-hidden="true"></i>Última atualização</span>' : '') +
            '</div>' +
            '<p class="gd-timeline-desc">' + escaparHtml(item.descricao) + '</p>' +
          '</div>'
        );
      }).join('');

      corpoTimelineEl.innerHTML = '<div class="gd-timeline">' + itensHtml + '</div>';
    }

    modalTimeline.classList.add('is-aberto');
    modalTimeline.setAttribute('aria-hidden', 'false');
  }

  function exportarTimelinePdf() {
    if (!demandaTimelineAtual) return;

    var jspdfNs = window.jspdf || {};
    var JsPDF = jspdfNs.jsPDF;
    if (!JsPDF) {
      avisar('error', 'Biblioteca PDF não carregada', 'Inclua o jsPDF e o jsPDF-AutoTable para exportar o PDF.');
      return;
    }

    var doc = new JsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' });
    var protocolo = demandaTimelineAtual.protocolo || ('#' + demandaTimelineAtual.id);
    var mapa = obterMapaTimelines();
    var lista = mapa[String(demandaTimelineAtual.id)] || [];

    doc.setFillColor(51, 68, 95);
    doc.rect(0, 0, 210, 22, 'F');
    doc.setTextColor(255, 255, 255);
    doc.setFontSize(14);
    doc.setFont(undefined, 'bold');
    doc.text('PRISMA — Timeline de Andamentos (' + protocolo + ')', 14, 13.5);

    doc.setTextColor(15, 23, 42);
    doc.setFontSize(10);
    doc.setFont(undefined, 'normal');
    doc.text(
      'Frente: ' + (demandaTimelineAtual.frente || '-') +
      '   |   Setor: ' + (demandaTimelineAtual.setor || '-') +
      '   |   Solicitante: ' + (demandaTimelineAtual.solicitante || '-'),
      14,
      30
    );
    doc.text('Objetivo: ' + (demandaTimelineAtual.objetivo || '-'), 14, 36);

    if (!Array.isArray(lista) || lista.length === 0) {
      doc.text('Nenhum andamento registrado para este chamado.', 14, 46);
    } else {
      var linhas = lista.map(function (item) {
        return [
          item.data_formatada || item.dtaAndamentto || '-',
          String(item.situacao || '').toUpperCase(),
          item.usuario_nome || ('#' + item.usuario),
          item.descricao || ''
        ];
      });

      if (typeof doc.autoTable === 'function') {
        doc.autoTable({
          startY: 42,
          head: [['Data / Hora', 'Situação', 'Responsável', 'Descrição']],
          body: linhas,
          styles: { fontSize: 9, cellPadding: 3, overflow: 'linebreak' },
          headStyles: { fillColor: [51, 68, 95], textColor: [255, 255, 255] },
          alternateRowStyles: { fillColor: [247, 247, 247] },
          columnStyles: {
            0: { cellWidth: 32 },
            1: { cellWidth: 36 },
            2: { cellWidth: 38 },
            3: { cellWidth: 'auto' }
          }
        });
      }
    }

    var nomeArquivo = 'timeline_' + String(protocolo).replace(/[^a-zA-Z0-9_-]+/g, '_') + '.pdf';
    doc.save(nomeArquivo);
    mostrarToast('PDF gerado!', 'Arquivo ' + nomeArquivo + ' baixado com sucesso.');
  }

  if (btnFecharModal) btnFecharModal.addEventListener('click', fecharModalAndamento);
  if (btnCancelarModal) btnCancelarModal.addEventListener('click', fecharModalAndamento);
  if (modalAndamento) {
    modalAndamento.addEventListener('click', function (ev) {
      if (ev.target === modalAndamento) fecharModalAndamento();
    });
  }

  if (btnFecharTimeline) btnFecharTimeline.addEventListener('click', fecharModalTimeline);
  if (btnFecharTimelineRodape) btnFecharTimelineRodape.addEventListener('click', fecharModalTimeline);
  if (btnImprimirTimelinePdf) btnImprimirTimelinePdf.addEventListener('click', exportarTimelinePdf);
  if (modalTimeline) {
    modalTimeline.addEventListener('click', function (ev) {
      if (ev.target === modalTimeline) fecharModalTimeline();
    });
  }

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') {
      fecharModalAndamento();
      fecharModalTimeline();
    }
  });

  function construirUrls(pagina) {
    var pag = parseInt(pagina || '1', 10);
    if (isNaN(pag) || pag < 1) pag = 1;

    var enc = filtroEncerrados ? filtroEncerrados.value : 'NAO_ENCERRADOS';
    var frt = filtroFrente ? filtroFrente.value : '';
    var bsc = filtroBusca ? filtroBusca.value.trim() : '';

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'marketing/gerencia_demanda');
    if (enc && enc !== 'NAO_ENCERRADOS') paramsVisiveis.set('filtro_encerrados', enc);
    if (frt) paramsVisiveis.set('frente', frt);
    if (bsc) paramsVisiveis.set('busca', bsc);
    if (pag > 1) paramsVisiveis.set('p', String(pag));

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax: 'blank.php?' + paramsAjax.toString()
    };
  }

  function carregarLista(pagina) {
    var urls = construirUrls(pagina);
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
        return resp.text();
      })
      .then(function (texto) {
        var data = null;
        try {
          data = JSON.parse(texto);
        } catch (e) {
          var parser = new DOMParser();
          var doc = parser.parseFromString(texto, 'text/html');
          var novaArea = doc.getElementById('areaResultadosDemandas');
          if (novaArea) {
            areaResultados.innerHTML = novaArea.innerHTML;
            return;
          }
          window.location.href = urls.urlVisivel;
          return;
        }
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

  if (filtroEncerrados) {
    filtroEncerrados.addEventListener('change', function () {
      carregarLista(1);
    });
  }

  if (filtroFrente) {
    filtroFrente.addEventListener('change', function () {
      carregarLista(1);
    });
  }

  if (filtroBusca) {
    filtroBusca.addEventListener('input', function () {
      clearTimeout(timerBusca);
      timerBusca = setTimeout(function () {
        carregarLista(1);
      }, 260);
    });
  }

  if (btnLimparFiltros) {
    btnLimparFiltros.addEventListener('click', function () {
      if (filtroEncerrados) filtroEncerrados.value = 'NAO_ENCERRADOS';
      if (filtroFrente) filtroFrente.value = '';
      if (filtroBusca) filtroBusca.value = '';
      carregarLista(1);
    });
  }

  if (areaResultados) {
    areaResultados.addEventListener('click', function (ev) {
      var btnAnd = ev.target.closest('button[data-acao="andamento"]');
      if (btnAnd) {
        abrirModalAndamento({
          id: btnAnd.getAttribute('data-id'),
          protocolo: btnAnd.getAttribute('data-protocolo'),
          frente: btnAnd.getAttribute('data-frente'),
          setor: btnAnd.getAttribute('data-setor'),
          solicitante: btnAnd.getAttribute('data-solicitante'),
          objetivo: btnAnd.getAttribute('data-objetivo')
        });
        return;
      }

      var btnTl = ev.target.closest('button[data-acao="timeline"]');
      if (btnTl) {
        abrirModalTimeline({
          id: btnTl.getAttribute('data-id'),
          protocolo: btnTl.getAttribute('data-protocolo'),
          frente: btnTl.getAttribute('data-frente'),
          setor: btnTl.getAttribute('data-setor'),
          solicitante: btnTl.getAttribute('data-solicitante'),
          objetivo: btnTl.getAttribute('data-objetivo')
        });
        return;
      }

      var linkPag = ev.target.closest('.gd-paginacao a');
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
        carregarLista(isNaN(pagAlvo) ? 1 : pagAlvo);
      } catch (e) {
        /* segue navegação padrão */
      }
    });
  }

  if (formAndamento) {
    formAndamento.addEventListener('submit', function (ev) {
      if (!campoDemandaId || parseInt(campoDemandaId.value || '0', 10) <= 0) {
        ev.preventDefault();
        avisar('error', 'Erro', 'Nenhum chamado selecionado para registrar andamento.');
        return;
      }
      if (!campoSituacao || campoSituacao.value.trim() === '') {
        ev.preventDefault();
        avisar('warning', 'Atenção!', 'Selecione a situação do andamento.');
        campoSituacao.focus();
        return;
      }
      if (!campoDescricao || campoDescricao.value.trim() === '') {
        ev.preventDefault();
        avisar('warning', 'Atenção!', 'Preencha a descrição do andamento.');
        campoDescricao.focus();
        return;
      }
      if (btnSalvarAndamento) {
        btnSalvarAndamento.disabled = true;
        btnSalvarAndamento.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Salvando...';
      }
    });
  }
})();