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
    var periodoId    = selectPeriodo.value.trim();
    var salaId       = selectSala.value.trim();
    var disciplinaId = selectDisciplina.value.trim();
    var professorId  = selectProfessor.value.trim();

    if (periodoId === '' || parseInt(periodoId, 10) <= 0) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione o período.').then(function () {
        selectPeriodo.focus();
      });
      return;
    }

    if (salaId === '' || parseInt(salaId, 10) <= 0) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione a sala.').then(function () {
        selectSala.focus();
      });
      return;
    }

    if (disciplinaId === '' || parseInt(disciplinaId, 10) <= 0) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione a disciplina.').then(function () {
        selectDisciplina.focus();
      });
      return;
    }

    if (professorId === '' || parseInt(professorId, 10) <= 0) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione o professor.').then(function () {
        selectProfessor.focus();
      });
      return;
    }

    botaoGravar.disabled = true;
    botaoGravar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Gravando...';
  });
})();