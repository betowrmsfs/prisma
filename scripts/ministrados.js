(function () {
  'use strict';

  var formFiltro        = document.getElementById('formFiltroMinistrados');
  var selectAno         = document.getElementById('selectAnoMinistrado');
  var selectCelula      = document.getElementById('selectCelulaMinistrado');
  var selectSerie       = document.getElementById('selectSerieMinistrado');
  var selectPeriodo     = document.getElementById('selectPeriodoMinistrado');
  var selectDisc        = document.getElementById('selectDisciplinaMinistrado');
  var selectSala        = document.getElementById('selectSalaMinistrado');
  var btnVerLancados    = document.getElementById('btnVerConteudosLancados');
  var areaResultados    = document.getElementById('areaResultadosMinistrados');
  var areaModalConteudo = document.getElementById('areaModalConteudosMinistrados');
  var modal             = document.getElementById('modalConteudosMinistrados');
  var formExcluir       = document.getElementById('formExcluirMinistrado');
  var campoExcluirId    = document.getElementById('campoExcluirMinistradoId');
  var campoExcluirSala  = document.getElementById('campoExcluirMinistradoSala');
  var subtituloAno      = document.getElementById('subtituloAnoMinistrado');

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

  /* ============ Controle do Modal ============ */
  function abrirModal(origem) {
    if (!modal) return;
    focoAnterior = origem || document.activeElement;
    modal.hidden = false;
    modal.removeAttribute('hidden');
    document.body.classList.add('aluno-modal-aberto');
  }

  function fecharModal() {
    if (!modal || modal.hidden) return;
    modal.hidden = true;
    modal.setAttribute('hidden', '');
    document.body.classList.remove('aluno-modal-aberto');
    if (focoAnterior && typeof focoAnterior.focus === 'function') {
      focoAnterior.focus();
    }
  }

  /* ============ Mensagens vindas da sessão (após salvar/excluir) ============ */
  var flashEl = document.getElementById('flashMinistradoData');
  if (flashEl) {
    var fTipo    = flashEl.dataset.tipo;
    var fTitulo  = flashEl.dataset.titulo;
    var fTexto   = flashEl.dataset.texto;
    var fReabrir = flashEl.dataset.reabrirModal === '1';

    if (fReabrir) {
      abrirModal(btnVerLancados);
    }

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
      filtro_ano:        selectAno     ? String(selectAno.value || '').trim()     : anoPadrao,
      filtro_celula:     selectCelula  ? String(selectCelula.value || '').trim()  : '',
      filtro_serie:      selectSerie   ? String(selectSerie.value || '').trim()   : '',
      filtro_periodo:    selectPeriodo ? String(selectPeriodo.value || '').trim() : '',
      filtro_disciplina: selectDisc    ? String(selectDisc.value || '').trim()    : '',
      filtro_sala_id:    selectSala    ? String(selectSala.value || '').trim()    : ''
    };
  }

  function filtrosCompletosParaSala(f) {
    var dados = f || lerFiltros();
    return (
      parseInt(dados.filtro_ano || '0', 10) > 0 &&
      parseInt(dados.filtro_celula || '0', 10) > 0 &&
      parseInt(dados.filtro_serie || '0', 10) > 0 &&
      parseInt(dados.filtro_periodo || '0', 10) > 0 &&
      parseInt(dados.filtro_disciplina || '0', 10) > 0
    );
  }

  function setSelectHabilitado(selectEl, habilitado) {
    if (!selectEl) return;
    selectEl.disabled = !habilitado;
    var wrap = selectEl.closest('.min-select-campo');
    if (wrap) {
      wrap.classList.toggle('is-disabled', !habilitado);
    }
  }

  function atualizarEstadoControles(f) {
    var dados  = f || lerFiltros();
    var celOk  = parseInt(dados.filtro_celula || '0', 10) > 0;
    var serOk  = celOk && parseInt(dados.filtro_serie || '0', 10) > 0;
    var perOk  = serOk && parseInt(dados.filtro_periodo || '0', 10) > 0;
    var discOk = filtrosCompletosParaSala(dados);
    var salaOk = discOk && parseInt(dados.filtro_sala_id || '0', 10) > 0;

    setSelectHabilitado(selectSerie, celOk);
    setSelectHabilitado(selectPeriodo, serOk);
    setSelectHabilitado(selectDisc, perOk);
    setSelectHabilitado(selectSala, discOk);

    if (btnVerLancados) {
      btnVerLancados.classList.toggle('is-desabilitado', !salaOk);
      btnVerLancados.setAttribute('aria-disabled', salaOk ? 'false' : 'true');
    }
  }

  function sincronizarOptions(selectEl, opcoes, valorAtual, textoPlaceholder) {
    if (!selectEl) return;
    var primeiroTexto = textoPlaceholder || (selectEl.options.length > 0 ? selectEl.options[0].textContent : '-- Selecione --');
    selectEl.innerHTML = '';

    var optVazio = document.createElement('option');
    optVazio.value = '';
    optVazio.textContent = primeiroTexto;
    selectEl.appendChild(optVazio);

    var encontrado = false;
    (opcoes || []).forEach(function (item) {
      var opt = document.createElement('option');
      opt.value = String(item.id);
      opt.textContent = String(item.label);
      if (valorAtual !== '' && String(item.id) === String(valorAtual)) {
        opt.selected = true;
        encontrado = true;
      }
      selectEl.appendChild(opt);
    });

    if (!encontrado) {
      selectEl.value = '';
    }
  }

  function construirUrlConsulta(opcoes) {
    var opts = opcoes || {};
    var atual = lerFiltros();
    var f = {
      filtro_ano:        opts.filtro_ano        !== undefined ? String(opts.filtro_ano).trim()        : atual.filtro_ano,
      filtro_celula:     opts.filtro_celula     !== undefined ? String(opts.filtro_celula).trim()     : atual.filtro_celula,
      filtro_serie:      opts.filtro_serie      !== undefined ? String(opts.filtro_serie).trim()      : atual.filtro_serie,
      filtro_periodo:    opts.filtro_periodo    !== undefined ? String(opts.filtro_periodo).trim()    : atual.filtro_periodo,
      filtro_disciplina: opts.filtro_disciplina !== undefined ? String(opts.filtro_disciplina).trim() : atual.filtro_disciplina,
      filtro_sala_id:    opts.filtro_sala_id    !== undefined ? String(opts.filtro_sala_id).trim()    : atual.filtro_sala_id
    };

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'diario/ministrados');
    if (f.filtro_ano)        paramsVisiveis.set('filtro_ano', f.filtro_ano);
    if (f.filtro_celula)     paramsVisiveis.set('filtro_celula', f.filtro_celula);
    if (f.filtro_serie)      paramsVisiveis.set('filtro_serie', f.filtro_serie);
    if (f.filtro_periodo)    paramsVisiveis.set('filtro_periodo', f.filtro_periodo);
    if (f.filtro_disciplina) paramsVisiveis.set('filtro_disciplina', f.filtro_disciplina);
    if (f.filtro_sala_id)    paramsVisiveis.set('filtro_sala_id', f.filtro_sala_id);

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax: 'blank.php?' + paramsAjax.toString(),
      filtros: f
    };
  }

  function atualizarActionsForms(urlVisivel, f) {
    var formAtrib = document.getElementById('formAtribuicao');
    if (formAtrib) {
      formAtrib.setAttribute('action', urlVisivel);
    }
    if (formExcluir) {
      formExcluir.setAttribute('action', urlVisivel);
    }
    if (campoExcluirSala) {
      campoExcluirSala.value = f.filtro_sala_id || '0';
    }
  }

  function atualizarBotaoLimpar(f) {
    if (!formFiltro) return;
    var btnLimpar = formFiltro.querySelector('.alunos-limpar');
    var temFiltro = !!(
      (f.filtro_ano && f.filtro_ano !== anoPadrao) ||
      f.filtro_celula ||
      f.filtro_serie ||
      f.filtro_periodo ||
      f.filtro_disciplina ||
      f.filtro_sala_id
    );

    if (temFiltro && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=diario/ministrados';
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
    atualizarEstadoControles(f);
    atualizarActionsForms(urls.urlVisivel, f);

    if (subtituloAno && f.filtro_ano) {
      subtituloAno.textContent = 'Vínculo de horários e conteúdos por sala · Ano ' + f.filtro_ano;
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
      credentials: 'same-origin',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      signal: controller ? controller.signal : undefined
    })
      .then(function (resp) {
        if (!resp.ok) throw new Error('Falha na consulta: HTTP ' + resp.status);
        return resp.text();
      })
      .then(function (rawText) {
        var data = null;
        try {
          data = JSON.parse(rawText);
        } catch (parseErr) {
          throw new Error('Resposta AJAX inválida');
        }

        if (!data || data.sucesso !== true || typeof data.html !== 'string') {
          window.location.href = urls.urlVisivel;
          return;
        }

        areaResultados.innerHTML = data.html;

        if (areaModalConteudo && typeof data.html_modal === 'string') {
          areaModalConteudo.innerHTML = data.html_modal;
        }

        var filtrosEfetivos = data.filtros ? Object.assign({}, f, {
          filtro_serie:      data.filtros.filtro_serie      !== undefined ? String(data.filtros.filtro_serie || '')      : f.filtro_serie,
          filtro_periodo:    data.filtros.filtro_periodo    !== undefined ? String(data.filtros.filtro_periodo || '')    : f.filtro_periodo,
          filtro_disciplina: data.filtros.filtro_disciplina !== undefined ? String(data.filtros.filtro_disciplina || '') : f.filtro_disciplina,
          filtro_sala_id:    data.filtros.filtro_sala_id    !== undefined ? String(data.filtros.filtro_sala_id || '')    : f.filtro_sala_id
        }) : f;

        if (data.opcoes) {
          var celOk  = parseInt(filtrosEfetivos.filtro_celula || '0', 10) > 0;
          var serOk  = celOk && parseInt(filtrosEfetivos.filtro_serie || '0', 10) > 0;
          var perOk  = serOk && parseInt(filtrosEfetivos.filtro_periodo || '0', 10) > 0;
          var discOk = filtrosCompletosParaSala(filtrosEfetivos);

          sincronizarOptions(
            selectSerie,
            data.opcoes.series,
            filtrosEfetivos.filtro_serie,
            celOk ? '-- Série --' : '-- Aguardando Célula --'
          );
          sincronizarOptions(
            selectPeriodo,
            data.opcoes.periodos,
            filtrosEfetivos.filtro_periodo,
            serOk ? '-- Período --' : '-- Aguardando Série --'
          );
          sincronizarOptions(
            selectDisc,
            data.opcoes.disciplinas,
            filtrosEfetivos.filtro_disciplina,
            perOk ? '-- Disciplina --' : '-- Aguardando Período --'
          );
          sincronizarOptions(
            selectSala,
            data.opcoes.salas,
            filtrosEfetivos.filtro_sala_id,
            discOk ? '-- Escolha uma Sala para carregar os horários --' : '-- Conclua os filtros acima para carregar as salas --'
          );
        }

        atualizarEstadoControles(filtrosEfetivos);
        atualizarActionsForms(urls.urlVisivel, filtrosEfetivos);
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
      carregarResultadosSemPiscar();
    });

    formFiltro.addEventListener('click', function (ev) {
      var linkLimpar = ev.target.closest('.alunos-limpar');
      if (!linkLimpar) return;
      ev.preventDefault();
      if (selectAno)     selectAno.value     = anoPadrao;
      if (selectCelula)  selectCelula.value  = '';
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      carregarResultadosSemPiscar({
        filtro_ano: anoPadrao,
        filtro_celula: '',
        filtro_serie: '',
        filtro_periodo: '',
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectAno) {
    selectAno.addEventListener('change', function () {
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      carregarResultadosSemPiscar({
        filtro_ano: selectAno.value,
        filtro_periodo: '',
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectCelula) {
    selectCelula.addEventListener('change', function () {
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      carregarResultadosSemPiscar({
        filtro_celula: selectCelula.value,
        filtro_serie: '',
        filtro_periodo: '',
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectSerie) {
    selectSerie.addEventListener('change', function () {
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      carregarResultadosSemPiscar({
        filtro_serie: selectSerie.value,
        filtro_periodo: '',
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectPeriodo) {
    selectPeriodo.addEventListener('change', function () {
      if (selectDisc) selectDisc.value = '';
      if (selectSala) selectSala.value = '';
      carregarResultadosSemPiscar({
        filtro_periodo: selectPeriodo.value,
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectDisc) {
    selectDisc.addEventListener('change', function () {
      if (selectSala) selectSala.value = '';
      carregarResultadosSemPiscar({
        filtro_disciplina: selectDisc.value,
        filtro_sala_id: ''
      });
    });
  }

  if (selectSala) {
    selectSala.addEventListener('change', function () {
      carregarResultadosSemPiscar({
        filtro_sala_id: selectSala.value
      });
    });
  }

  /* ============ Botão Ver Conteúdos Lançados ============ */
  if (btnVerLancados) {
    btnVerLancados.addEventListener('click', function (ev) {
      ev.preventDefault();
      var f = lerFiltros();
      if (parseInt(f.filtro_sala_id || '0', 10) <= 0) {
        avisar('info', 'Atenção!', 'Selecione uma sala válida para visualizar os conteúdos lançados.');
        return;
      }
      abrirModal(btnVerLancados);
    });
  }

  atualizarEstadoControles(lerFiltros());

  /* ============ Interações na área de resultados (delegação de eventos) ============ */
  if (areaResultados) {
    areaResultados.addEventListener('change', function (ev) {
      if (ev.target && ev.target.id === 'selecionar_todos_dias') {
        var marcado = !!ev.target.checked;
        areaResultados.querySelectorAll('.chk-dia:not(:disabled)').forEach(function (chk) {
          chk.checked = marcado;
        });
      }
    });

    areaResultados.addEventListener('click', function (ev) {
      var btnAviso = ev.target.closest('[data-acao="aviso-incompleto"]');
      if (btnAviso) {
        ev.preventDefault();
        avisar('info', 'Atenção!', 'Conclua a seleção de todos os filtros e escolha uma sala para prosseguir.');
      }
    });

    areaResultados.addEventListener('submit', function (ev) {
      var formAtrib = ev.target.closest('#formAtribuicao');
      if (!formAtrib) return;

      var datas = formAtrib.querySelectorAll('.chk-dia:checked:not(:disabled)').length;
      var numeros = {};
      formAtrib.querySelectorAll('.min-input-qtd').forEach(function (inp) {
        var n = parseInt(inp.value, 10);
        if (n > 0) {
          numeros[n] = true;
        }
      });
      var qtdNumeros = Object.keys(numeros).length;

      if (datas === 0 || qtdNumeros === 0 || datas !== qtdNumeros) {
        ev.preventDefault();
        var msg = (datas === 0)
          ? 'Marque ao menos uma data na lista da esquerda.'
          : (qtdNumeros === 0)
            ? 'Informe um número maior que 0 em ao menos um conteúdo.'
            : 'Você marcou ' + datas + ' data(s), mas usou ' + qtdNumeros + ' número(s) distinto(s). Os dois precisam ser iguais.';
        avisar('warning', 'Atenção!', msg);
        return;
      }

      var btnSalvar = formAtrib.querySelector('#btnSalvarAtribuicao');
      if (btnSalvar) {
        btnSalvar.disabled = true;
        btnSalvar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Gravando...';
      }
    });
  }

  /* ============ Fechamento e Exclusão dentro do Modal ============ */
  if (modal) {
    modal.addEventListener('mousedown', function (ev) {
      if (ev.target === modal || ev.target.closest('[data-fechar]')) {
        fecharModal();
      }
    });

    modal.addEventListener('click', function (ev) {
      var btnExcluir = ev.target.closest('[data-acao="excluir-ministrado"]');
      if (!btnExcluir) return;
      ev.preventDefault();

      var id   = btnExcluir.dataset.id;
      var data = btnExcluir.dataset.data || '--/--/----';

      confirmar(
        'Excluir Conteúdo?',
        'Deseja realmente excluir o conteúdo ministrado do dia ' + data + '? Esta data voltará a ficar disponível para lançamento.'
      ).then(function (ok) {
        if (!ok) return;
        if (campoExcluirId) campoExcluirId.value = id;
        if (campoExcluirSala) campoExcluirSala.value = lerFiltros().filtro_sala_id || '0';
        if (formExcluir) formExcluir.submit();
      });
    });
  }

  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape' || document.querySelector('.swal2-container')) return;
    if (modal && !modal.hidden) {
      fecharModal();
    }
  });
})();