(function () {
  'use strict';

  var modal            = document.getElementById('modalSalaDiscProf');
  var form             = document.getElementById('formSalaDiscProf');
  var botaoNovo        = document.getElementById('btnNovoSalaDiscProf');
  var formFiltro       = document.getElementById('formFiltroSalaDiscProf');
  var campoBusca       = document.getElementById('campoBuscaSalaDiscProf');
  var selectPeriodoF   = document.getElementById('selectPeriodoFiltroSalaDiscProf');
  var selectProfessorF = document.getElementById('selectProfessorFiltroSalaDiscProf');
  var areaResultados   = document.getElementById('areaResultadosSalaDiscProf');
  var formExcluir      = document.getElementById('formExcluirSalaDiscProf');
  var campoExcluirId   = document.getElementById('campoExcluirSalaDiscProfId');

  if (!modal || !form || !botaoNovo) return;

  var tituloTexto      = document.getElementById('modalSalaDiscProfTitulo');
  var campoAcao        = document.getElementById('campoAcaoSalaDiscProf');
  var campoId          = document.getElementById('campoIdSalaDiscProf');
  var selectPeriodo    = document.getElementById('selectPeriodoSalaDiscProf');
  var selectSala       = document.getElementById('selectSalaSalaDiscProf');
  var selectDisciplina = document.getElementById('selectDisciplinaSalaDiscProf');
  var selectProfessor  = document.getElementById('selectProfessorSalaDiscProf');
  var botaoGravar      = document.getElementById('btnGravarSalaDiscProf');
  var botaoAdicionar   = document.getElementById('btnAdicionarLista');
  var botaoLimparLista = document.getElementById('btnLimparLista');
  var listaLoteEl      = document.getElementById('listaLote');
  var listaLoteVazia   = document.getElementById('listaLoteVazia');
  var contadorLote     = document.getElementById('contadorLote');
  var campoItensLote   = document.getElementById('campoItensLote');
  var itensLote        = [];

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

  function confirmar(titulo, texto, rotuloConfirmar) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          title: titulo,
          html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
          icon: 'warning',
          showCancelButton: true,
          reverseButtons: true,
          focusCancel: true,
          confirmButtonText: rotuloConfirmar || 'Sim, excluir',
          cancelButtonText: 'Cancelar'
        });
        Swal.fire(config).then(function (res) { resolve(!!res.isConfirmed); });
      } else {
        resolve(window.confirm(titulo + '\n' + texto));
      }
    });
  }

  /* ============ Mensagens vindas da sessão (após salvar/excluir) ============ */
  var flashEl = document.getElementById('flashSalaDiscProfData');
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

  /* ============ Filtros: busca, período e professor ============ */
  function valorBusca() {
    return campoBusca ? campoBusca.value.trim() : '';
  }

  function valorPeriodo() {
    return selectPeriodoF ? selectPeriodoF.value : '';
  }

  function valorProfessor() {
    return selectProfessorF ? selectProfessorF.value : '';
  }

  function construirUrlConsulta(opcoes) {
    var opts      = opcoes || {};
    var busca     = opts.busca     !== undefined ? String(opts.busca).trim()     : valorBusca();
    var periodo   = opts.periodo   !== undefined ? String(opts.periodo).trim()   : valorPeriodo();
    var professor = opts.professor !== undefined ? String(opts.professor).trim() : valorProfessor();
    var pagina    = parseInt(opts.p || '1', 10);
    if (isNaN(pagina) || pagina < 1) pagina = 1;

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'diario/sala_disc_prof');
    if (busca !== '')     paramsVisiveis.set('busca', busca);
    if (periodo !== '')   paramsVisiveis.set('periodo', periodo);
    if (professor !== '') paramsVisiveis.set('professor', professor);
    if (pagina > 1)       paramsVisiveis.set('p', String(pagina));

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax: 'blank.php?' + paramsAjax.toString()
    };
  }

  function atualizarBotaoLimpar(busca, periodo, professor) {
    if (!formFiltro) return;
    var btnLimpar = formFiltro.querySelector('.alunos-limpar');
    var temFiltro = busca !== '' || periodo !== '' || professor !== '';

    if (temFiltro && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=diario/sala_disc_prof';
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
    var buscaAtual     = opcoes && opcoes.busca     !== undefined ? String(opcoes.busca).trim()     : valorBusca();
    var periodoAtual   = opcoes && opcoes.periodo   !== undefined ? String(opcoes.periodo).trim()   : valorPeriodo();
    var professorAtual = opcoes && opcoes.professor !== undefined ? String(opcoes.professor).trim() : valorProfessor();

    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');
    atualizarBotaoLimpar(buscaAtual, periodoAtual, professorAtual);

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
        professor: valorProfessor(),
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
      if (selectProfessorF) selectProfessorF.value = '';
      carregarResultadosSemPiscar({ busca: '', periodo: '', professor: '', p: 1 });
    });
  }

  /* Trocar período ou professor atualiza a listagem na hora */
  if (selectPeriodoF) {
    selectPeriodoF.addEventListener('change', function () {
      clearTimeout(debounceBusca);
      carregarResultadosSemPiscar({
        busca: valorBusca(),
        periodo: selectPeriodoF.value,
        professor: valorProfessor(),
        p: 1
      });
    });
  }

  if (selectProfessorF) {
    selectProfessorF.addEventListener('change', function () {
      clearTimeout(debounceBusca);
      carregarResultadosSemPiscar({
        busca: valorBusca(),
        periodo: valorPeriodo(),
        professor: selectProfessorF.value,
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
          professor: valorProfessor(),
          p: 1
        });
      }, 220);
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
    tituloTexto.textContent = alterando ? 'Alterar vínculo' : 'Novo vínculo';
    selectPeriodo.value     = alterando ? (dados.periodo || '') : (valorPeriodo() || '');
    selectSala.value        = alterando ? (dados.sala || '') : '';
    selectDisciplina.value  = alterando ? (dados.disciplina || '') : '';
    selectProfessor.value   = alterando ? (dados.professor || '') : (valorProfessor() || '');

    itensLote = [];
    resetarCascata();
    if (alterando) marcarSalaUnica(dados.sala);
    renderizarLote();
    modal.classList.toggle('sdp-modo-edicao', alterando);
    atualizarRotuloGravar();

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
            sala:       botao.dataset.sala,
            disciplina: botao.dataset.disciplina,
            professor:  botao.dataset.professor
          }, botao);
        } else if (botao.dataset.acao === 'excluir') {
          var id    = botao.dataset.id;
          var label = botao.dataset.descricao || ('Registro #' + id);

          confirmar('Tem certeza?', 'O vínculo "' + label + '" será excluído permanentemente.').then(function (ok) {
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
            professor: valorProfessor(),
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
      tentarFechar();
    }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape' || document.querySelector('.swal2-container')) return;
    if (painelSalasAberto()) {
      fecharPainelSalas();
      return;
    }
    if (!modal.hidden) {
      tentarFechar();
    }
  });

  /* ============ Lista temporária (gravação em lote) ============ */
  var selectCelula      = document.getElementById('selectCelulaSalaDiscProf');
  var selectSerie       = document.getElementById('selectSerieSalaDiscProf');
  var dadosSeriesEl     = document.getElementById('dadosSeriesSalaDiscProf');
  var listaSalasLote    = document.getElementById('listaSalasLote');
  var salasVazio        = document.getElementById('salasVazioSalaDiscProf');
  var resumoSalas       = document.getElementById('resumoSalas');
  var btnSalasDropdown  = document.getElementById('btnSalasDropdown');
  var painelSalas       = document.getElementById('painelSalas');
  var multiSalas        = document.getElementById('multiSalas');
  var cabLote           = document.getElementById('cabLote');
  var seriesDados       = [];

  try {
    seriesDados = JSON.parse((dadosSeriesEl && dadosSeriesEl.getAttribute('data-series')) || '[]');
  } catch (e) {
    seriesDados = [];
  }

  function modoLoteAtivo() {
    return campoAcao.value === 'inserir';
  }

  function textoSelecionado(select) {
    var opt = select.options[select.selectedIndex];
    return opt ? opt.text.replace(/\s+/g, ' ').trim() : '';
  }

  /* Código/sigla exibido na área temporária: data-codigo da opção; se vazio, usa o id */
  function codigoSelecionado(select) {
    var opt = select.options[select.selectedIndex];
    var cod = opt ? (opt.getAttribute('data-codigo') || '').trim() : '';
    return cod !== '' ? cod : ('#' + select.value);
  }

  function atualizarRotuloGravar() {
    if (!botaoGravar) return;
    var qtd = modoLoteAtivo() ? itensLote.length : 0;
    botaoGravar.innerHTML = '<i class="ti ti-device-floppy" aria-hidden="true"></i>' +
      (qtd > 0 ? 'Gravar (' + qtd + ')' : 'Gravar');
  }

  /* ----- Cascata: célula -> série -> salas ----- */
  function popularSeries(celulaId, serieSelecionada) {
    if (!selectSerie) return;
    var lista = celulaId
      ? seriesDados.filter(function (s) { return String(s.celula) === String(celulaId); })
      : [];

    selectSerie.innerHTML = '';
    var ph = document.createElement('option');
    ph.value = '';
    ph.textContent = !celulaId
      ? 'Selecione a célula primeiro...'
      : (lista.length ? 'Selecione a série...' : 'Nenhuma série nesta célula');
    selectSerie.appendChild(ph);

    lista.forEach(function (s) {
      var opt = document.createElement('option');
      opt.value = String(s.id);
      opt.textContent = s.descricao;
      selectSerie.appendChild(opt);
    });

    selectSerie.disabled = !celulaId || lista.length === 0;
    selectSerie.value = serieSelecionada ? String(serieSelecionada) : '';
  }

  /* Mostra somente as salas da série escolhida */
  function filtrarSalasPorSerie(serieId) {
    var id = serieId ? String(serieId) : '';
    var visiveis = 0;

    if (listaSalasLote) {
      listaSalasLote.querySelectorAll('.sdp-sala-op').forEach(function (linha) {
        var mostrar = id !== '' && linha.getAttribute('data-serie') === id;
        linha.hidden = !mostrar;
        if (mostrar) visiveis++;
      });
    }
    if (salasVazio) salasVazio.hidden = !(id !== '' && visiveis === 0);
    if (btnSalasDropdown) btnSalasDropdown.disabled = (id === '');
    atualizarResumoSalas();
  }

  /* ----- Dropdown de salas com checkbox (uma sala por linha) ----- */
  function salasMarcadas() {
    return listaSalasLote
      ? Array.prototype.slice.call(listaSalasLote.querySelectorAll('.chk-sala-lote:checked'))
      : [];
  }

  function criarEl(tag, classe, texto) {
    var el = document.createElement(tag);
    if (classe) el.className = classe;
    if (texto != null) el.textContent = texto;
    return el;
  }

  /* Botão fechado: mostra só as salas marcadas usando a mesma classe de fonte dos selects */
  function atualizarResumoSalas() {
    if (!resumoSalas) return;
    var marcadas = salasMarcadas();
    var n = marcadas.length;

    if (listaSalasLote) {
      listaSalasLote.querySelectorAll('.sdp-sala-op').forEach(function (linha) {
        var chk = linha.querySelector('.chk-sala-lote');
        linha.classList.toggle('is-marcada', !!(chk && chk.checked));
      });
    }

    resumoSalas.innerHTML = '';
    resumoSalas.title = '';

    if (n === 0) {
      var vazio = btnSalasDropdown && btnSalasDropdown.disabled
        ? 'Selecione a série primeiro...'
        : (modoLoteAtivo() ? 'Selecione as salas...' : 'Selecione a sala...');
      resumoSalas.textContent = vazio;
      resumoSalas.classList.add('is-vazio');
      return;
    }

    resumoSalas.classList.remove('is-vazio');
    marcadas.slice(0, 3).forEach(function (chk) {
      var g = (chk.getAttribute('data-gstp') || '').trim();
      resumoSalas.appendChild(criarEl('span', 'aluno-input sdp-chip', g !== '' ? g : ('#' + chk.value)));
    });
    if (n > 3) {
      resumoSalas.appendChild(criarEl('span', 'aluno-input sdp-chip sdp-chip-mais', '+' + (n - 3)));
    }
    if (n > 1) {
      resumoSalas.appendChild(criarEl('span', 'aluno-input sdp-chip-total', n + ' salas'));
    }
    resumoSalas.title = marcadas.map(function (chk) {
      return (chk.getAttribute('data-rotulo') || '').trim();
    }).join('\n');
  }

  function painelSalasAberto() {
    return !!painelSalas && !painelSalas.hidden;
  }

  function abrirPainelSalas() {
    if (!painelSalas || painelSalasAberto() || (btnSalasDropdown && btnSalasDropdown.disabled)) return;
    painelSalas.hidden = false;
    btnSalasDropdown.setAttribute('aria-expanded', 'true');
    if (typeof painelSalas.scrollIntoView === 'function') {
      painelSalas.scrollIntoView({ block: 'nearest' });
    }
  }

  function fecharPainelSalas() {
    if (!painelSalas || painelSalas.hidden) return;
    painelSalas.hidden = true;
    btnSalasDropdown.setAttribute('aria-expanded', 'false');
  }

  function desmarcarSalas() {
    if (listaSalasLote) {
      listaSalasLote.querySelectorAll('.chk-sala-lote').forEach(function (chk) { chk.checked = false; });
    }
    if (selectSala) selectSala.value = '';
    atualizarResumoSalas();
  }

  function resetarCascata() {
    fecharPainelSalas();
    if (selectCelula) selectCelula.value = '';
    popularSeries('');
    desmarcarSalas();
    filtrarSalasPorSerie('');
  }

  /* Alteração: posiciona célula e série a partir da sala do registro e marca essa sala */
  function marcarSalaUnica(idSala) {
    var alvo = String(idSala || '');
    var chk = listaSalasLote ? listaSalasLote.querySelector('.chk-sala-lote[value="' + alvo + '"]') : null;
    if (!chk) return;

    var serieId = chk.parentNode.getAttribute('data-serie') || '';
    var serie = seriesDados.filter(function (s) { return String(s.id) === serieId; })[0];
    var celulaId = serie ? String(serie.celula) : '';

    if (selectCelula) selectCelula.value = celulaId;
    popularSeries(celulaId, serieId);
    filtrarSalasPorSerie(serieId);

    chk.checked = true;
    selectSala.value = alvo;
    atualizarResumoSalas();
  }

  if (selectCelula) {
    selectCelula.addEventListener('change', function () {
      fecharPainelSalas();
      popularSeries(selectCelula.value);
      desmarcarSalas();
      filtrarSalasPorSerie('');
    });
  }

  if (selectSerie) {
    selectSerie.addEventListener('change', function () {
      fecharPainelSalas();
      desmarcarSalas();
      filtrarSalasPorSerie(selectSerie.value);
    });
  }

  if (btnSalasDropdown) {
    btnSalasDropdown.addEventListener('click', function () {
      if (painelSalasAberto()) {
        fecharPainelSalas();
      } else {
        abrirPainelSalas();
      }
    });
  }

  /* Clicar fora do dropdown fecha o painel */
  document.addEventListener('mousedown', function (ev) {
    if (painelSalasAberto() && multiSalas && !multiSalas.contains(ev.target)) {
      fecharPainelSalas();
    }
  });

  if (listaSalasLote) {
    /* Clicar em qualquer ponto da linha marca/desmarca a sala */
    listaSalasLote.addEventListener('click', function (ev) {
      var linha = ev.target.closest('.sdp-sala-op');
      if (!linha || (ev.target.classList && ev.target.classList.contains('chk-sala-lote'))) return;
      var chk = linha.querySelector('.chk-sala-lote');
      if (!chk) return;
      chk.checked = !chk.checked;
      chk.dispatchEvent(new Event('change', { bubbles: true }));
    });

    listaSalasLote.addEventListener('change', function (ev) {
      var alvo = ev.target;
      /* Alteração aceita uma sala só: marcar uma desmarca as outras e fecha o painel */
      if (!modoLoteAtivo()) {
        if (alvo.checked) {
          listaSalasLote.querySelectorAll('.chk-sala-lote').forEach(function (chk) {
            if (chk !== alvo) chk.checked = false;
          });
        }
        var marcada = salasMarcadas()[0];
        selectSala.value = marcada ? marcada.value : '';
        fecharPainelSalas();
      }
      atualizarResumoSalas();
    });
  }

  /* ----- Área temporária: gstp - primeiro e último nome do professor - sigla da disciplina + exclusão ----- */
  function renderizarLote() {
    if (!listaLoteEl) return;
    listaLoteEl.innerHTML = '';

    itensLote.forEach(function (item, i) {
      var resumoLinha = item.salaGstp + ' - ' + item.professorTxt + ' - ' + item.disciplinaCod;
      var linha = document.createElement('div');
      linha.className = 'aluno-input sdp-lote-item';
      linha.title = item.salaTxt + ' | ' + item.professorTxt + ' | ' + item.disciplinaTxt + ' | ' + item.periodoTxt;
      linha.innerHTML =
        '<span class="sdp-lote-cel">' + escaparHtml(resumoLinha) + '</span>' +
        '<button type="button" class="sdp-lote-remover" data-remover="' + i + '" ' +
          'title="Remover" aria-label="Remover">' +
          '<i class="ti ti-trash" aria-hidden="true"></i>' +
        '</button>';
      listaLoteEl.appendChild(linha);
    });

    if (contadorLote)   contadorLote.textContent = String(itensLote.length);
    if (listaLoteVazia) listaLoteVazia.hidden = itensLote.length > 0;
    if (cabLote)        cabLote.hidden = true;
    listaLoteEl.hidden = itensLote.length === 0;
    if (botaoLimparLista) botaoLimparLista.hidden = itensLote.length === 0;
    atualizarRotuloGravar();
  }

  function selecaoValida(select) {
    var v = select.value.trim();
    return v !== '' && parseInt(v, 10) > 0;
  }

  /* modoLote=true: exige ao menos uma sala marcada; false (alteração): exige a sala escolhida */
  function validarCampos(modoLote) {
    function falha(msg, foco) {
      avisar('warning', 'Atenção!', msg).then(function () { if (foco) foco.focus(); });
      return false;
    }

    if (!selecaoValida(selectPeriodo)) return falha('Selecione o período.', selectPeriodo);
    if (!selecaoValida(selectCelula))  return falha('Selecione a célula.', selectCelula);
    if (!selecaoValida(selectSerie))   return falha('Selecione a série.', selectSerie);

    if (modoLote) {
      if (salasMarcadas().length === 0) return falha('Marque ao menos uma sala.', btnSalasDropdown);
    } else if (!selecaoValida(selectSala)) {
      return falha('Selecione a sala.', btnSalasDropdown);
    }

    if (!selecaoValida(selectDisciplina)) return falha('Selecione a disciplina.', selectDisciplina);
    if (!selecaoValida(selectProfessor))  return falha('Selecione o professor.', selectProfessor);
    return true;
  }

  /* Adiciona UMA linha por sala marcada, com o período, a disciplina e o professor escolhidos.
     Retorna a quantidade adicionada. */
  function adicionarAoLote(silencioso) {
    if (!validarCampos(true)) return 0;

    var base = {
      periodo:       selectPeriodo.value.trim(),
      disciplina:    selectDisciplina.value.trim(),
      professor:     selectProfessor.value.trim(),
      periodoTxt:    textoSelecionado(selectPeriodo),
      disciplinaTxt: textoSelecionado(selectDisciplina),
      professorTxt:  textoSelecionado(selectProfessor),
      disciplinaCod: codigoSelecionado(selectDisciplina),
      professorCod:  codigoSelecionado(selectProfessor)
    };

    var adicionadas = 0;
    var ignoradas   = 0;

    salasMarcadas().forEach(function (chk) {
      var gstp = (chk.getAttribute('data-gstp') || '').trim();
      var novo = Object.assign({}, base, {
        sala:     chk.value.trim(),
        salaGstp: gstp !== '' ? gstp : ('#' + chk.value),
        salaTxt:  (chk.getAttribute('data-rotulo') || '').trim()
      });

      var repetido = itensLote.some(function (it) {
        return it.periodo === novo.periodo && it.sala === novo.sala &&
               it.disciplina === novo.disciplina && it.professor === novo.professor;
      });

      if (repetido) {
        ignoradas++;
      } else {
        itensLote.push(novo);
        adicionadas++;
      }
    });

    if (adicionadas === 0) {
      if (!silencioso) {
        avisar('warning', 'Atenção!', 'As salas marcadas já estão na lista para esta disciplina e professor.');
      }
      return 0;
    }

    renderizarLote();

    /* Mantém período, célula, série e professor; limpa salas e disciplina para o próximo bloco */
    fecharPainelSalas();
    desmarcarSalas();
    selectDisciplina.value = '';

    if (ignoradas > 0 && !silencioso) {
      mostrarToast('Lista atualizada', adicionadas + ' adicionada(s); ' + ignoradas + ' já estava(m) na lista.');
    }
    selectDisciplina.focus();
    return adicionadas;
  }

  if (botaoAdicionar) {
    botaoAdicionar.addEventListener('click', function () { adicionarAoLote(false); });
  }

  if (listaLoteEl) {
    listaLoteEl.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-remover]');
      if (!btn) return;
      var pos = parseInt(btn.getAttribute('data-remover'), 10);
      if (!isNaN(pos) && pos >= 0 && pos < itensLote.length) {
        itensLote.splice(pos, 1);
        renderizarLote();
      }
    });
  }

  if (botaoLimparLista) {
    botaoLimparLista.addEventListener('click', function () {
      if (itensLote.length === 0) return;
      confirmar('Limpar lista?', 'Todos os ' + itensLote.length + ' vínculos adicionados serão removidos da lista.', 'Sim, limpar')
        .then(function (ok) {
          if (!ok) return;
          itensLote = [];
          renderizarLote();
        });
    });
  }

  /* Enter em um select não envia o formulário */
  form.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter' && ev.target && ev.target.tagName === 'SELECT') {
      ev.preventDefault();
    }
  });

  /* Fechar o modal pedindo confirmação se houver itens ainda não gravados */
  function tentarFechar() {
    if (modoLoteAtivo() && itensLote.length > 0) {
      confirmar('Descartar lista?', 'Há ' + itensLote.length + ' vínculo(s) na lista que ainda não foram gravados. Deseja fechar e descartá-los?', 'Sim, descartar')
        .then(function (ok) {
          if (ok) fecharModal();
        });
      return;
    }
    fecharModal();
  }

  /* ============ Validação e envio ============ */
  form.addEventListener('submit', function (ev) {
    /* Alteração de um único vínculo: fluxo original */
    if (!modoLoteAtivo()) {
      if (!validarCampos(false)) {
        ev.preventDefault();
        return;
      }
      botaoGravar.disabled = true;
      botaoGravar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Gravando...';
      return;
    }

    /* Cadastro em lote: exige que o usuário tenha inserido ao menos um item na lista */
    if (itensLote.length === 0) {
      ev.preventDefault();
      mostrarToast('Atenção!', 'Você deve inserir as seleções na lista antes de gravar.');
      return;
    }

    campoAcao.value = 'inserir_lote';
    campoItensLote.value = JSON.stringify(itensLote.map(function (it) {
      return { periodo: it.periodo, sala: it.sala, disciplina: it.disciplina, professor: it.professor };
    }));

    botaoGravar.disabled = true;
    botaoGravar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Gravando...';
  });
})();