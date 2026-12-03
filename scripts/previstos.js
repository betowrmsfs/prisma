(function () {
  'use strict';

  var modal          = document.getElementById('modalPrevisto');
  var form           = document.getElementById('formPrevisto');
  var botaoNovo      = document.getElementById('btnNovoPrevisto');
  var formFiltro     = document.getElementById('formFiltroPrevistos');
  var selectProfessor = document.getElementById('selectProfessorPrevisto'); /* só existe para quem não é professor */
  var selectAno      = document.getElementById('selectAnoPrevisto');
  var selectCelula   = document.getElementById('selectCelulaPrevisto');
  var selectSerie    = document.getElementById('selectSeriePrevisto');
  var selectPeriodo  = document.getElementById('selectPeriodoPrevisto');
  var selectDisc     = document.getElementById('selectDisciplinaPrevisto');
  var areaResultados = document.getElementById('areaResultadosPrevistos');
  var formExcluir    = document.getElementById('formExcluirPrevisto');
  var campoExcluirId = document.getElementById('campoExcluirPrevistoId');

  if (!modal || !form || !botaoNovo) return;

  var tituloTexto    = document.getElementById('modalPrevistoTitulo');
  var subtituloAno   = document.getElementById('subtituloAnoPrevisto');
  var campoAcao      = document.getElementById('campoAcaoPrevisto');
  var campoId        = document.getElementById('campoIdPrevisto');
  var campoAno       = document.getElementById('campoAnoPrevisto');
  var campoConteudo  = document.getElementById('campoConteudoPrevisto');
  var botaoGravar    = document.getElementById('btnGravarPrevisto');

  var focoAnterior = null;
  var FUNDO_CLARO  = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST  = 2200;
  var reqAtual     = null;
  var anoPadrao    = selectAno ? String(selectAno.dataset.anoPadrao || new Date().getFullYear()) : String(new Date().getFullYear());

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
  var flashEl = document.getElementById('flashPrevistoData');
  if (flashEl) {
    var fTipo   = flashEl.dataset.tipo;
    var fTitulo = flashEl.dataset.titulo;
    var fTexto  = flashEl.dataset.texto;

    if (fTipo === 'toast' || fTipo === 'excluido') {
      mostrarToast(fTitulo, fTexto);
    } else if (fTipo === 'erro') {
      avisar('error', fTitulo, fTexto);
    } else if (fTipo === 'aviso') {
      avisar('warning', fTitulo, fTexto);
    }
  }

  /* ============ Filtros em cascata ============ */
  function lerFiltros() {
    return {
      filtro_professor:  selectProfessor ? String(selectProfessor.value || '').trim() : '',
      filtro_ano:        selectAno     ? String(selectAno.value || '').trim()     : anoPadrao,
      filtro_celula:     selectCelula  ? String(selectCelula.value || '').trim()  : '',
      filtro_serie:      selectSerie   ? String(selectSerie.value || '').trim()   : '',
      filtro_periodo:    selectPeriodo ? String(selectPeriodo.value || '').trim() : '',
      filtro_disciplina: selectDisc    ? String(selectDisc.value || '').trim()    : ''
    };
  }

  function filtrosCompletosParaCadastro(f) {
    var dados = f || lerFiltros();
    return (
      (!selectProfessor || parseInt(dados.filtro_professor || '0', 10) > 0) &&
      parseInt(dados.filtro_ano || '0', 10) > 0 &&
      parseInt(dados.filtro_celula || '0', 10) > 0 &&
      parseInt(dados.filtro_serie || '0', 10) > 0 &&
      parseInt(dados.filtro_periodo || '0', 10) > 0 &&
      parseInt(dados.filtro_disciplina || '0', 10) > 0
    );
  }

  function atualizarEstadoBotaoNovo(f) {
    if (filtrosCompletosParaCadastro(f)) {
      botaoNovo.classList.remove('is-desabilitado');
      botaoNovo.setAttribute('aria-disabled', 'false');
    } else {
      botaoNovo.classList.add('is-desabilitado');
      botaoNovo.setAttribute('aria-disabled', 'true');
    }
  }

  function sincronizarOptions(selectEl, opcoes, valorAtual) {
    if (!selectEl) return;
    var primeiroTexto = selectEl.options.length > 0 ? selectEl.options[0].textContent : '-- Selecione --';
    selectEl.innerHTML = '';

    var optVazio = document.createElement('option');
    optVazio.value = '';
    optVazio.textContent = primeiroTexto;
    selectEl.appendChild(optVazio);

    (opcoes || []).forEach(function (item) {
      var opt = document.createElement('option');
      opt.value = String(item.id);
      opt.textContent = String(item.label);
      if (String(item.id) === String(valorAtual)) {
        opt.selected = true;
      }
      selectEl.appendChild(opt);
    });
  }

  function atualizarActionFormModal(f) {
    var params = new URLSearchParams();
    params.set('pagina', 'diario/previstos');
    if (f.filtro_professor)  params.set('filtro_professor', f.filtro_professor);
    if (f.filtro_ano)        params.set('filtro_ano', f.filtro_ano);
    if (f.filtro_celula)     params.set('filtro_celula', f.filtro_celula);
    if (f.filtro_serie)      params.set('filtro_serie', f.filtro_serie);
    if (f.filtro_periodo)    params.set('filtro_periodo', f.filtro_periodo);
    if (f.filtro_disciplina) params.set('filtro_disciplina', f.filtro_disciplina);
    var actionUrl = 'blank.php?' + params.toString();

    if (form) form.setAttribute('action', actionUrl);
    if (formExcluir) formExcluir.setAttribute('action', actionUrl);
  }

  function construirUrlConsulta(opcoes) {
    var opts = opcoes || {};
    var atual = lerFiltros();
    var f = {
      filtro_professor:  opts.filtro_professor  !== undefined ? String(opts.filtro_professor).trim()  : atual.filtro_professor,
      filtro_ano:        opts.filtro_ano        !== undefined ? String(opts.filtro_ano).trim()        : atual.filtro_ano,
      filtro_celula:     opts.filtro_celula     !== undefined ? String(opts.filtro_celula).trim()     : atual.filtro_celula,
      filtro_serie:      opts.filtro_serie      !== undefined ? String(opts.filtro_serie).trim()      : atual.filtro_serie,
      filtro_periodo:    opts.filtro_periodo    !== undefined ? String(opts.filtro_periodo).trim()    : atual.filtro_periodo,
      filtro_disciplina: opts.filtro_disciplina !== undefined ? String(opts.filtro_disciplina).trim() : atual.filtro_disciplina
    };
    var pagina = parseInt(opts.p || '1', 10);
    if (isNaN(pagina) || pagina < 1) pagina = 1;

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'diario/previstos');
    if (f.filtro_professor)  paramsVisiveis.set('filtro_professor', f.filtro_professor);
    if (f.filtro_ano)        paramsVisiveis.set('filtro_ano', f.filtro_ano);
    if (f.filtro_celula)     paramsVisiveis.set('filtro_celula', f.filtro_celula);
    if (f.filtro_serie)      paramsVisiveis.set('filtro_serie', f.filtro_serie);
    if (f.filtro_periodo)    paramsVisiveis.set('filtro_periodo', f.filtro_periodo);
    if (f.filtro_disciplina) paramsVisiveis.set('filtro_disciplina', f.filtro_disciplina);
    if (pagina > 1)          paramsVisiveis.set('p', String(pagina));

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax: 'blank.php?' + paramsAjax.toString(),
      filtros: f
    };
  }

  function atualizarBotaoLimpar(f) {
    if (!formFiltro) return;
    var btnLimpar = formFiltro.querySelector('.alunos-limpar');
    var temFiltro = !!(
      f.filtro_professor ||
      (f.filtro_ano && f.filtro_ano !== anoPadrao) ||
      f.filtro_celula ||
      f.filtro_serie ||
      f.filtro_periodo ||
      f.filtro_disciplina
    );

    if (temFiltro && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=diario/previstos';
      link.textContent = 'Limpar';
      formFiltro.appendChild(link);
    } else if (!temFiltro && btnLimpar) {
      btnLimpar.remove();
    }
  }

  function carregarResultadosSemPiscar(opcoes) {
    var urls = construirUrlConsulta(opcoes);
    var f = urls.filtros;

    atualizarBotaoLimpar(f);
    atualizarEstadoBotaoNovo(f);
    atualizarActionFormModal(f);

    if (subtituloAno && f.filtro_ano) {
      subtituloAno.textContent = 'Planejamento de aulas · Ano ' + f.filtro_ano;
    }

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

        if (data.opcoes) {
          sincronizarOptions(selectSerie, data.opcoes.series, f.filtro_serie);
          sincronizarOptions(selectPeriodo, data.opcoes.periodos, f.filtro_periodo);
          sincronizarOptions(selectDisc, data.opcoes.disciplinas, f.filtro_disciplina);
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

  if (formFiltro) {
    formFiltro.addEventListener('submit', function (ev) {
      ev.preventDefault();
      carregarResultadosSemPiscar({ p: 1 });
    });

    formFiltro.addEventListener('click', function (ev) {
      var linkLimpar = ev.target.closest('.alunos-limpar');
      if (!linkLimpar) return;
      ev.preventDefault();
      if (selectProfessor) selectProfessor.value = '';
      if (selectAno)     selectAno.value     = anoPadrao;
      if (selectCelula)  selectCelula.value  = '';
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      carregarResultadosSemPiscar({
        filtro_professor: '',
        filtro_ano: anoPadrao,
        filtro_celula: '',
        filtro_serie: '',
        filtro_periodo: '',
        filtro_disciplina: '',
        p: 1
      });
    });
  }

  /* Professor escolhido (somente para quem não é professor): recarrega períodos e disciplinas dele */
  if (selectProfessor) {
    selectProfessor.addEventListener('change', function () {
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      carregarResultadosSemPiscar({
        filtro_professor: selectProfessor.value,
        filtro_periodo: '',
        filtro_disciplina: '',
        p: 1
      });
    });
  }

  if (selectAno) {
    selectAno.addEventListener('change', function () {
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      carregarResultadosSemPiscar({
        filtro_ano: selectAno.value,
        filtro_periodo: '',
        filtro_disciplina: '',
        p: 1
      });
    });
  }

  if (selectCelula) {
    selectCelula.addEventListener('change', function () {
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      carregarResultadosSemPiscar({
        filtro_celula: selectCelula.value,
        filtro_serie: '',
        filtro_periodo: '',
        filtro_disciplina: '',
        p: 1
      });
    });
  }

  if (selectSerie) {
    selectSerie.addEventListener('change', function () {
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      carregarResultadosSemPiscar({
        filtro_serie: selectSerie.value,
        filtro_periodo: '',
        filtro_disciplina: '',
        p: 1
      });
    });
  }

  if (selectPeriodo) {
    selectPeriodo.addEventListener('change', function () {
      if (selectDisc) selectDisc.value = '';
      carregarResultadosSemPiscar({
        filtro_periodo: selectPeriodo.value,
        filtro_disciplina: '',
        p: 1
      });
    });
  }

  if (selectDisc) {
    selectDisc.addEventListener('change', function () {
      carregarResultadosSemPiscar({
        filtro_disciplina: selectDisc.value,
        p: 1
      });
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
    var alterando = !!(dados && dados.id);
    var f = lerFiltros();

    if (!alterando && !filtrosCompletosParaCadastro(f)) {
      avisar(
        'info',
        'Filtros incompletos',
        'Selecione ' + (selectProfessor ? 'Professor, ' : '') + 'Ano, Célula, Série, Período e Disciplina para cadastrar um conteúdo previsto.'
      );
      return;
    }

    form.reset();
    if (botaoGravar) {
      botaoGravar.disabled = false;
      botaoGravar.innerHTML = '<i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar';
    }

    var anoRegistro = alterando && dados.ano ? String(dados.ano) : (f.filtro_ano || anoPadrao);

    if (campoAcao)     campoAcao.value       = alterando ? 'alterar' : 'inserir';
    if (campoId)       campoId.value         = alterando ? String(dados.id || '0') : '0';
    if (campoAno)      campoAno.value        = anoRegistro;
    if (tituloTexto)   tituloTexto.textContent = alterando ? 'Alterar conteúdo previsto' : 'Novo conteúdo previsto';
    if (campoConteudo) campoConteudo.value   = alterando ? String(dados.conteudo == null ? '' : dados.conteudo) : '';

    abrirModal(origem);
    if (campoConteudo && typeof campoConteudo.focus === 'function') {
      campoConteudo.focus();
    }
  }

  botaoNovo.addEventListener('click', function (ev) {
    ev.preventDefault();
    abrirCadastro(null, botaoNovo);
  });

  atualizarEstadoBotaoNovo(lerFiltros());

  /* ============ Ações nos cards e paginação ============ */
  if (areaResultados) {
    areaResultados.addEventListener('click', function (ev) {
      var botao = ev.target.closest('button[data-acao], [data-acao]');
      if (botao && areaResultados.contains(botao)) {
        if (botao.dataset.acao === 'alterar') {
          ev.preventDefault();
          abrirCadastro({
            id:       botao.dataset.id,
            ano:      botao.dataset.ano,
            conteudo: botao.dataset.conteudo
          }, botao);
          return;
        }
        if (botao.dataset.acao === 'excluir') {
          ev.preventDefault();
          var id    = botao.dataset.id;
          var label = botao.dataset.descricao || ('Registro #' + id);

          confirmar('Tem certeza?', 'O conteúdo previsto "' + label + '" será excluído permanentemente.').then(function (ok) {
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
    var f = lerFiltros();
    var anoVal   = campoAno ? parseInt(campoAno.value || '0', 10) : 0;
    var conteudo = campoConteudo ? campoConteudo.value.trim() : '';

    if (!filtrosCompletosParaCadastro(f)) {
      ev.preventDefault();
      avisar(
        'warning',
        'Atenção!',
        'Selecione ' + (selectProfessor ? 'Professor, ' : '') + 'Ano, Célula, Série, Período e Disciplina nos filtros antes de gravar.'
      );
      return;
    }

    if (isNaN(anoVal) || anoVal < 2000 || anoVal > 2100) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Informe um ano letivo válido.').then(function () {
        if (campoAno) campoAno.focus();
      });
      return;
    }

    if (conteudo === '') {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Informe o conteúdo previsto.').then(function () {
        if (campoConteudo) campoConteudo.focus();
      });
      return;
    }

    if (botaoGravar) {
      botaoGravar.disabled = true;
      botaoGravar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Gravando...';
    }
  });
})();