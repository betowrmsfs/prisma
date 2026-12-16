(function () {
  'use strict';

  var areaResultados = document.getElementById('areaResultadosConsultaAndamento');
  var filtroEncerrados = document.getElementById('filtroEncerrados');
  var filtroFrente = document.getElementById('filtroFrente');
  var filtroUsuario = document.getElementById('filtroUsuario');
  var filtroDataAbertura = document.getElementById('filtroDataAbertura');
  var filtroDemanda = document.getElementById('filtroDemanda');
  var btnLimparFiltros = document.getElementById('btnLimparFiltros');

  var modalTimeline = document.getElementById('modalTimelineAndamentos');
  var tituloTimelineEl = document.getElementById('tituloTimelineModal');
  var resumoTimelineEl = document.getElementById('resumoTimelineModal');
  var corpoTimelineEl = document.getElementById('corpoTimelineModal');
  var btnFecharTimeline = document.getElementById('btnFecharModalTimeline');
  var btnFecharTimelineRodape = document.getElementById('btnFecharTimelineRodape');
  var btnImprimirTimelinePdf = document.getElementById('btnImprimirTimelinePdf');

  var demandaTimelineAtual = null;
  var TEMPO_TOAST = 2400;
  var reqAtual = null;
  var timerBusca = null;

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
        '<div class="ca-timeline-vazio">Nenhum andamento registrado para este chamado até o momento.</div>';
    } else {
      var itensHtml = listaAndamentos.map(function (item, idx) {
        var sitUpper = String(item.situacao || '').toUpperCase().trim();
        var slug = slugSituacao(sitUpper);
        var classesItem = 'ca-timeline-item';
        if (idx === 0) classesItem += ' is-atual';
        if (sitUpper === 'ENCERRADO') classesItem += ' is-encerrado';

        return (
          '<div class="' + classesItem + '">' +
            '<span class="ca-timeline-ponto" aria-hidden="true"></span>' +
            '<div class="ca-timeline-cabecalho">' +
              '<span class="ca-pill ca-sit-' + escaparHtml(slug) + '">' + escaparHtml(sitUpper) + '</span>' +
              '<span class="ca-timeline-data">' +
                '<i class="ti ti-calendar-time" aria-hidden="true"></i>' +
                escaparHtml(item.data_formatada || item.dtaAndamentto || '-') +
              '</span>' +
            '</div>' +
            '<div class="ca-timeline-meta">' +
              '<span><i class="ti ti-user" aria-hidden="true"></i><strong>Responsável:</strong> ' +
                escaparHtml(item.usuario_nome || ('#' + item.usuario)) +
              '</span>' +
              (idx === 0 ? '<span><i class="ti ti-pin" aria-hidden="true"></i>Última atualização</span>' : '') +
            '</div>' +
            '<p class="ca-timeline-desc">' + escaparHtml(item.descricao) + '</p>' +
          '</div>'
        );
      }).join('');

      corpoTimelineEl.innerHTML = '<div class="ca-timeline">' + itensHtml + '</div>';
    }

    modalTimeline.classList.add('is-aberto');
    modalTimeline.setAttribute('aria-hidden', 'false');
  }

  function exportarTimelinePdf() {
    if (!demandaTimelineAtual) return;

    var jspdfNs = window.jspdf || {};
    var JsPDF = jspdfNs.jsPDF;
    if (!JsPDF) {
      window.alert('Biblioteca jsPDF não carregada para exportar o PDF.');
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
      fecharModalTimeline();
    }
  });

  function construirUrls(pagina) {
    var pag = parseInt(pagina || '1', 10);
    if (isNaN(pag) || pag < 1) pag = 1;

    var enc = filtroEncerrados ? filtroEncerrados.value : 'NAO_ENCERRADOS';
    var frt = filtroFrente ? filtroFrente.value : '';
    var usr = filtroUsuario ? filtroUsuario.value : '';
    var dtA = filtroDataAbertura ? filtroDataAbertura.value.trim() : '';
    var dmd = filtroDemanda ? filtroDemanda.value.trim() : '';

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'marketing/consultaAndamento');
    if (enc && enc !== 'NAO_ENCERRADOS') paramsVisiveis.set('filtro_encerrados', enc);
    if (frt) paramsVisiveis.set('frente', frt);
    if (usr) paramsVisiveis.set('usuario', usr);
    if (dtA) paramsVisiveis.set('data_abertura', dtA);
    if (dmd) paramsVisiveis.set('demanda', dmd);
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
          var novaArea = doc.getElementById('areaResultadosConsultaAndamento');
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

  if (filtroUsuario) {
    filtroUsuario.addEventListener('change', function () {
      carregarLista(1);
    });
  }

  if (filtroDataAbertura) {
    filtroDataAbertura.addEventListener('change', function () {
      carregarLista(1);
    });
  }

  if (filtroDemanda) {
    filtroDemanda.addEventListener('input', function () {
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
      if (filtroUsuario) filtroUsuario.value = '';
      if (filtroDataAbertura) filtroDataAbertura.value = '';
      if (filtroDemanda) filtroDemanda.value = '';
      carregarLista(1);
    });
  }

  if (areaResultados) {
    areaResultados.addEventListener('click', function (ev) {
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

      var linkPag = ev.target.closest('.ca-paginacao a');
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
})();