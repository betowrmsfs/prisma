(function () {
  'use strict';

  var modal          = document.getElementById('modalConcurso');
  var form           = document.getElementById('formConcurso');
  var botaoNovo      = document.getElementById('btnNovoConcurso');
  var formFiltro     = document.getElementById('formFiltroConcursos');
  var campoBusca     = document.getElementById('campoBuscaConcurso');
  var selectAno      = document.getElementById('selectAnoConcurso');
  var selectPeriodo  = document.getElementById('selectPeriodoConcurso');
  var selectCelula   = document.getElementById('selectCelulaConcurso');
  var areaResultados = document.getElementById('areaResultadosConcursos');
  var formExcluir    = document.getElementById('formExcluirConcurso');
  var campoExcluirId = document.getElementById('campoExcluirConcursoId');

  if (!modal || !form || !botaoNovo) return;

  var tituloTexto    = document.getElementById('modalConcursoTitulo');
  var campoAcao      = document.getElementById('campoAcaoConcurso');
  var campoId        = document.getElementById('campoIdConcurso');
  var campoDescricao = document.getElementById('campoDescricaoConcurso');
  var campoAno       = document.getElementById('campoAnoConcurso');
  var campoPeriodo   = document.getElementById('campoPeriodoConcurso');
  var campoCelula    = document.getElementById('campoCelulaConcurso');
  var campoObs       = document.getElementById('campoObservacaoConcurso');
  var botaoGravar    = document.getElementById('btnGravarConcurso');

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
      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          icon: icone,
          title: titulo,
          html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
          timer: icone === 'success' ? 1500 : undefined,
          showConfirmButton: icone !== 'success'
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
  var flashEl = document.getElementById('flashConcursoData');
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

  /* ============ Filtros: busca, ano, período e célula ============ */
  function valorBusca() {
    return campoBusca ? campoBusca.value.trim() : '';
  }

  function valorAno() {
    return selectAno ? selectAno.value.trim() : '';
  }

  function valorPeriodo() {
    return selectPeriodo ? selectPeriodo.value.trim() : '';
  }

  function valorCelula() {
    return selectCelula ? selectCelula.value.trim() : '';
  }

  function construirUrlConsulta(opcoes) {
    var opts    = opcoes || {};
    var busca   = opts.busca   !== undefined ? String(opts.busca).trim()   : valorBusca();
    var ano     = opts.ano     !== undefined ? String(opts.ano).trim()     : valorAno();
    var periodo = opts.periodo !== undefined ? String(opts.periodo).trim() : valorPeriodo();
    var celula  = opts.celula  !== undefined ? String(opts.celula).trim()  : valorCelula();
    var pagina  = parseInt(opts.p || '1', 10);
    if (isNaN(pagina) || pagina < 1) pagina = 1;

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'simulados/concursos');
    if (busca !== '')   paramsVisiveis.set('busca', busca);
    if (ano !== '')     paramsVisiveis.set('ano', ano);
    if (periodo !== '') paramsVisiveis.set('periodo', periodo);
    if (celula !== '')  paramsVisiveis.set('celula', celula);
    if (pagina > 1)     paramsVisiveis.set('p', String(pagina));

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax: 'blank.php?' + paramsAjax.toString()
    };
  }

  function atualizarBotaoLimpar(busca, ano, periodo, celula) {
    if (!formFiltro) return;
    var btnLimpar = formFiltro.querySelector('.alunos-limpar');
    var temFiltro = busca !== '' || ano !== '' || periodo !== '' || celula !== '';

    if (temFiltro && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=simulados/concursos';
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

    var urls         = construirUrlConsulta(opcoes);
    var buscaAtual   = opcoes && opcoes.busca   !== undefined ? String(opcoes.busca).trim()   : valorBusca();
    var anoAtual     = opcoes && opcoes.ano     !== undefined ? String(opcoes.ano).trim()     : valorAno();
    var periodoAtual = opcoes && opcoes.periodo !== undefined ? String(opcoes.periodo).trim() : valorPeriodo();
    var celulaAtual  = opcoes && opcoes.celula  !== undefined ? String(opcoes.celula).trim()  : valorCelula();

    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');
    atualizarBotaoLimpar(buscaAtual, anoAtual, periodoAtual, celulaAtual);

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
        periodo: valorPeriodo(),
        celula: valorCelula(),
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
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectCelula) selectCelula.value = '';
      carregarResultadosSemPiscar({ busca: '', ano: '', periodo: '', celula: '', p: 1 });
    });
  }

  function dispararFiltroSelect() {
    clearTimeout(debounceBusca);
    carregarResultadosSemPiscar({
      busca: valorBusca(),
      ano: valorAno(),
      periodo: valorPeriodo(),
      celula: valorCelula(),
      p: 1
    });
  }

  if (selectAno) {
    selectAno.addEventListener('change', dispararFiltroSelect);
  }
  if (selectPeriodo) {
    selectPeriodo.addEventListener('change', dispararFiltroSelect);
  }
  if (selectCelula) {
    selectCelula.addEventListener('change', dispararFiltroSelect);
  }

  if (campoBusca) {
    campoBusca.addEventListener('input', function () {
      clearTimeout(debounceBusca);
      var valorDigitado = campoBusca.value;
      debounceBusca = setTimeout(function () {
        carregarResultadosSemPiscar({
          busca: valorDigitado,
          ano: valorAno(),
          periodo: valorPeriodo(),
          celula: valorCelula(),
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
    tituloTexto.textContent = alterando ? 'Alterar concurso' : 'Novo concurso';
    campoDescricao.value    = alterando ? dados.descricao : '';
    campoAno.value          = alterando ? dados.ano : String(new Date().getFullYear());
    campoPeriodo.value      = alterando ? dados.periodo : '';
    campoCelula.value       = alterando ? dados.celula : '';
    campoObs.value          = alterando ? dados.observacao : '';

    abrirModal(origem);
    campoDescricao.focus();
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
            descricao:  botao.dataset.descricao,
            ano:        botao.dataset.ano,
            periodo:    botao.dataset.periodo,
            celula:     botao.dataset.celula,
            observacao: botao.dataset.observacao
          }, botao);
        } else if (botao.dataset.acao === 'excluir') {
          var id        = botao.dataset.id;
          var descricao = botao.dataset.descricao;

          confirmar('Tem certeza?', 'O concurso "' + descricao + '" será excluído permanentemente.').then(function (ok) {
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
            ano: valorAno(),
            periodo: valorPeriodo(),
            celula: valorCelula(),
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
    var descricao  = campoDescricao.value.trim();
    var ano        = parseInt(campoAno.value, 10);
    var periodo    = parseInt(campoPeriodo.value, 10);
    var celula     = parseInt(campoCelula.value, 10);
    var observacao = campoObs.value.trim();

    if (descricao === '') {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Informe a descrição do concurso.').then(function () {
        campoDescricao.focus();
      });
      return;
    }

    if (descricao.length > 255) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'A descrição deve ter no máximo 255 caracteres.').then(function () {
        campoDescricao.focus();
      });
      return;
    }

    if (isNaN(ano) || ano < 1900 || ano > 2100) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Informe um ano válido (entre 1900 e 2100).').then(function () {
        campoAno.focus();
      });
      return;
    }

    if (isNaN(periodo) || periodo <= 0) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione o período do concurso.').then(function () {
        campoPeriodo.focus();
      });
      return;
    }

    if (isNaN(celula) || celula <= 0) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione a célula do concurso.').then(function () {
        campoCelula.focus();
      });
      return;
    }

    if (observacao.length > 150) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'A observação deve ter no máximo 150 caracteres.').then(function () {
        campoObs.focus();
      });
      return;
    }

    botaoGravar.disabled = true;
    botaoGravar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Gravando...';
  });
})();