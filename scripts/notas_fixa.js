(function () {
  'use strict';

  var formNotasFixa   = document.getElementById('formNotasFixa');
  var selectUsuario   = document.getElementById('filtro_usuario');
  var selectCelula    = document.getElementById('filtro_celula');
  var selectSerie     = document.getElementById('filtro_serie');
  var selectPeriodo   = document.getElementById('filtro_periodo');
  var selectDisc      = document.getElementById('filtro_disciplina');
  var selectAno       = document.getElementById('filtro_ano');
  var selectSala      = document.getElementById('filtro_sala_id');
  var areaResultados  = document.getElementById('areaResultadosNotasFixa');
  var subtituloAno    = document.getElementById('subtituloAnoNotasFixa');
  var hiddenSala      = document.getElementById('hidden_filtro_sala_id');
  var hiddenAno       = document.getElementById('hidden_filtro_ano');
  var hiddenLimparSal = document.getElementById('limpar_filtro_sala_id');
  var hiddenLimparAno = document.getElementById('limpar_filtro_ano');

  var reqAtual  = null;
  var anoPadrao = selectAno ? String(selectAno.dataset.anoPadrao || new Date().getFullYear()) : String(new Date().getFullYear());

  window.escaparHtml = function (texto) {
    var div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
  };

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
      cancelButton: 'swal-fil-btn swal-fil-btn-cancelar'
    }
  };

  var TOAST_SWAL = {
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 2600,
    timerProgressBar: true,
    customClass: {
      popup: 'notas-toast-popup',
      title: 'notas-toast-titulo'
    }
  };

  window.alertaPadrao = function (opcoes) {
    if (typeof Swal === 'undefined') {
      window.alert((opcoes && opcoes.mensagem) || 'Aviso');
      return Promise.resolve();
    }
    var opts = opcoes || {};
    var textoMsg = opts.mensagem !== undefined ? String(opts.mensagem) : '';

    if (opts.toast === true) {
      var toastCfg = Object.assign({}, TOAST_SWAL, opts);
      toastCfg.title = opts.title || textoMsg || 'Aviso';
      if (textoMsg && opts.title && opts.title !== textoMsg) {
        toastCfg.text = textoMsg;
      }
      delete toastCfg.mensagem;
      return Swal.fire(toastCfg);
    }

    var config = Object.assign({}, BASE_SWAL, opts);
    if (opts.mensagem !== undefined) {
      config.html = '<p class="swal-fil-intro" style="text-align: left; margin: 0;">' + window.escaparHtml(textoMsg) + '</p>';
      delete config.mensagem;
    }
    return Swal.fire(config);
  };

  window.atualizarContadorSelecionados = function () {
    var totalMarcados = document.querySelectorAll('.chk-aluno-individual:checked').length;
    var contadorEl = document.getElementById('contadorSelecionados');
    if (contadorEl) {
      contadorEl.textContent = totalMarcados + ' aluno(s) selecionado(s)';
    }
  };

  window.marcarTodosAlunos = function (marcar) {
    var checkboxes = document.querySelectorAll('.chk-aluno-individual');
    checkboxes.forEach(function (chk) {
      chk.checked = !!marcar;
    });
    window.atualizarContadorSelecionados();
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
      filtro_disciplina: selectDisc    ? String(selectDisc.value || '').trim()    : '',
      filtro_ano:        selectAno     ? String(selectAno.value || '').trim()     : anoPadrao,
      filtro_sala_id:    selectSala    ? String(selectSala.value || '').trim()    : ''
    };
  }

  function filtrosCompletosParaSala(f) {
    var dados = f || lerFiltros();
    return (
      parseInt(dados.filtro_usuario || '0', 10) > 0 &&
      parseInt(dados.filtro_celula || '0', 10) > 0 &&
      parseInt(dados.filtro_serie || '0', 10) > 0 &&
      parseInt(dados.filtro_periodo || '0', 10) > 0 &&
      parseInt(dados.filtro_disciplina || '0', 10) > 0
    );
  }

  function setSelectHabilitado(selectEl, habilitado) {
    if (!selectEl) return;
    selectEl.disabled = !habilitado;
    selectEl.classList.toggle('select-disabled', !habilitado);
    var wrap = selectEl.closest('.notas-select-campo');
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
    var discOk = filtrosCompletosParaSala(dados);

    if (selectUsuario) {
      var travado = isUsuarioBloqueado();
      selectUsuario.disabled = travado;
      var wrapUsr = selectUsuario.closest('.notas-select-campo');
      if (wrapUsr) {
        wrapUsr.classList.toggle('is-locked', travado);
      }
    }

    setSelectHabilitado(selectCelula, usrOk);
    setSelectHabilitado(selectSerie, celOk);
    setSelectHabilitado(selectPeriodo, serOk);
    setSelectHabilitado(selectDisc, perOk);
    setSelectHabilitado(selectAno, discOk);
    setSelectHabilitado(selectSala, discOk);

    if (hiddenSala) hiddenSala.value = dados.filtro_sala_id || '0';
    if (hiddenAno) hiddenAno.value = dados.filtro_ano || anoPadrao;
    if (hiddenLimparSal) hiddenLimparSal.value = dados.filtro_sala_id || '0';
    if (hiddenLimparAno) hiddenLimparAno.value = dados.filtro_ano || anoPadrao;
  }

  function sincronizarOptions(selectEl, opcoes, valorAtual, textoPlaceholder, manterSemVazio) {
    if (!selectEl) return;
    var primeiroTexto = textoPlaceholder || (selectEl.options.length > 0 ? selectEl.options[0].textContent : '-- Selecione --');
    selectEl.innerHTML = '';

    if (!manterSemVazio) {
      var optVazio = document.createElement('option');
      optVazio.value = '';
      optVazio.textContent = primeiroTexto;
      selectEl.appendChild(optVazio);
    }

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
      if (manterSemVazio && selectEl.options.length > 0) {
        selectEl.selectedIndex = 0;
      } else {
        selectEl.value = '';
      }
    }
  }

  function construirUrlNotasFixa(opcoes) {
    var opts  = opcoes || {};
    var atual = lerFiltros();

    var f = {
      filtro_usuario:    opts.filtro_usuario    !== undefined ? String(opts.filtro_usuario).trim()    : atual.filtro_usuario,
      filtro_celula:     opts.filtro_celula     !== undefined ? String(opts.filtro_celula).trim()     : atual.filtro_celula,
      filtro_serie:      opts.filtro_serie      !== undefined ? String(opts.filtro_serie).trim()      : atual.filtro_serie,
      filtro_periodo:    opts.filtro_periodo    !== undefined ? String(opts.filtro_periodo).trim()    : atual.filtro_periodo,
      filtro_disciplina: opts.filtro_disciplina !== undefined ? String(opts.filtro_disciplina).trim() : atual.filtro_disciplina,
      filtro_ano:        opts.filtro_ano        !== undefined ? String(opts.filtro_ano).trim()        : atual.filtro_ano,
      filtro_sala_id:    opts.filtro_sala_id    !== undefined ? String(opts.filtro_sala_id).trim()    : atual.filtro_sala_id
    };

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'diario/notas_fixa');
    if (f.filtro_usuario)    paramsVisiveis.set('filtro_usuario', f.filtro_usuario);
    if (f.filtro_celula)     paramsVisiveis.set('filtro_celula', f.filtro_celula);
    if (f.filtro_serie)      paramsVisiveis.set('filtro_serie', f.filtro_serie);
    if (f.filtro_periodo)    paramsVisiveis.set('filtro_periodo', f.filtro_periodo);
    if (f.filtro_disciplina) paramsVisiveis.set('filtro_disciplina', f.filtro_disciplina);
    if (f.filtro_ano)        paramsVisiveis.set('filtro_ano', f.filtro_ano);
    if (f.filtro_sala_id)    paramsVisiveis.set('filtro_sala_id', f.filtro_sala_id);

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax:    'blank.php?' + paramsAjax.toString(),
      filtros:    f
    };
  }

  function atualizarBotaoLimpar(f) {
    if (!formNotasFixa) return;
    var btnLimpar = formNotasFixa.querySelector('.alunos-limpar');
    var temFiltro = !!(
      (!isUsuarioBloqueado() && f.filtro_usuario) ||
      f.filtro_celula ||
      f.filtro_serie ||
      f.filtro_periodo ||
      f.filtro_disciplina ||
      f.filtro_sala_id ||
      (f.filtro_ano && f.filtro_ano !== anoPadrao)
    );

    if (temFiltro && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=diario/notas_fixa';
      link.textContent = 'Limpar';
      var linhaInferior = formNotasFixa.querySelector('.notas-filtros-linha-inferior') || formNotasFixa;
      linhaInferior.appendChild(link);
    } else if (!temFiltro && btnLimpar) {
      btnLimpar.remove();
    }
  }

  function carregarResultadosSemPiscar(opcoes) {
    if (!areaResultados) return;
    var urls = construirUrlNotasFixa(opcoes);
    var f    = urls.filtros;

    atualizarBotaoLimpar(f);
    atualizarEstadoControles(f);

    if (subtituloAno && f.filtro_ano) {
      subtituloAno.textContent = 'Atribuição e acréscimo em lote por aluno · Ano ' + f.filtro_ano;
    }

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
        window.atualizarContadorSelecionados();

        var filtrosEfetivos = data.filtros ? Object.assign({}, f, {
          filtro_usuario:    data.filtros.filtro_usuario    !== undefined ? String(data.filtros.filtro_usuario || '')    : f.filtro_usuario,
          filtro_celula:     data.filtros.filtro_celula     !== undefined ? String(data.filtros.filtro_celula || '')     : f.filtro_celula,
          filtro_serie:      data.filtros.filtro_serie      !== undefined ? String(data.filtros.filtro_serie || '')      : f.filtro_serie,
          filtro_periodo:    data.filtros.filtro_periodo    !== undefined ? String(data.filtros.filtro_periodo || '')    : f.filtro_periodo,
          filtro_disciplina: data.filtros.filtro_disciplina !== undefined ? String(data.filtros.filtro_disciplina || '') : f.filtro_disciplina,
          filtro_ano:        data.filtros.filtro_ano        !== undefined ? String(data.filtros.filtro_ano || anoPadrao) : f.filtro_ano,
          filtro_sala_id:    data.filtros.filtro_sala_id    !== undefined ? String(data.filtros.filtro_sala_id || '')    : f.filtro_sala_id
        }) : f;

        if (data.opcoes) {
          if (selectUsuario && Array.isArray(data.opcoes.usuarios)) {
            sincronizarOptions(
              selectUsuario,
              data.opcoes.usuarios,
              filtrosEfetivos.filtro_usuario,
              '-- 1. Usuário (Professor) --',
              isUsuarioBloqueado()
            );
          }

          var usrOk  = parseInt(filtrosEfetivos.filtro_usuario || '0', 10) > 0;
          var celOk  = usrOk && parseInt(filtrosEfetivos.filtro_celula || '0', 10) > 0;
          var serOk  = celOk && parseInt(filtrosEfetivos.filtro_serie || '0', 10) > 0;
          var perOk  = serOk && parseInt(filtrosEfetivos.filtro_periodo || '0', 10) > 0;
          var discOk = filtrosCompletosParaSala(filtrosEfetivos);

          sincronizarOptions(
            selectCelula,
            data.opcoes.celulas,
            filtrosEfetivos.filtro_celula,
            usrOk ? '-- 2. Célula --' : '-- Aguardando Usuário --'
          );
          sincronizarOptions(
            selectSerie,
            data.opcoes.series,
            filtrosEfetivos.filtro_serie,
            celOk ? '-- 3. Série --' : '-- Aguardando Célula --'
          );
          sincronizarOptions(
            selectPeriodo,
            data.opcoes.periodos,
            filtrosEfetivos.filtro_periodo,
            serOk ? '-- 4. Período --' : '-- Aguardando Série --'
          );
          sincronizarOptions(
            selectDisc,
            data.opcoes.disciplinas,
            filtrosEfetivos.filtro_disciplina,
            perOk ? '-- 5. Disciplina --' : '-- Aguardando Período --'
          );
          sincronizarOptions(
            selectSala,
            data.opcoes.salas,
            filtrosEfetivos.filtro_sala_id,
            discOk ? '-- 6. Escolha a Sala --' : '-- 6. Sala Específica --'
          );

          if (selectAno && Array.isArray(data.opcoes.anos) && data.opcoes.anos.length > 0) {
            sincronizarOptions(
              selectAno,
              data.opcoes.anos,
              filtrosEfetivos.filtro_ano,
              '-- Ano --'
            );
            if (!selectAno.value) {
              selectAno.value = filtrosEfetivos.filtro_ano || anoPadrao;
            }
          }
        }

        atualizarEstadoControles(filtrosEfetivos);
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

  window.confirmarLimparNotas = function () {
    window.alertaPadrao({
      icon: 'warning',
      title: 'Excluir Notas',
      mensagem: 'Deseja realmente limpar e excluir todas as notas exibidas na tela para esta seleção?',
      showCancelButton: true,
      confirmButtonText: 'Sim, limpar tudo',
      cancelButtonText: 'Cancelar'
    }).then(function (result) {
      if (result && result.isConfirmed) {
        var formLimpar = document.getElementById('formLimparNotas');
        if (formLimpar) {
          if (typeof formLimpar.requestSubmit === 'function') {
            formLimpar.requestSubmit();
          } else {
            formLimpar.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
          }
        }
      }
    });
  };

  if (formNotasFixa) {
    formNotasFixa.addEventListener('submit', function (ev) {
      var salaVal = parseInt((hiddenSala && hiddenSala.value) || (selectSala && selectSala.value) || '0', 10);
      if (salaVal <= 0) {
        ev.preventDefault();
        window.alertaPadrao({
          icon: 'info',
          title: 'Atenção',
          mensagem: 'Selecione a sala específica para prosseguir.'
        });
        return;
      }

      var marcados = document.querySelectorAll('.chk-aluno-individual:checked').length;
      if (marcados <= 0) {
        ev.preventDefault();
        window.alertaPadrao({
          toast: true,
          icon: 'warning',
          title: 'Nenhum aluno selecionado',
          mensagem: 'Marque ao menos um aluno para aplicar a nota em lote.'
        });
        return;
      }

      var inputFixa = document.getElementById('nota_atribuir_lote');
      var inputAcr  = document.getElementById('nota_acrescer_lote');
      var vFixa = inputFixa ? String(inputFixa.value || '').replace(',', '.').trim() : '';
      var vAcr  = inputAcr  ? String(inputAcr.value || '').replace(',', '.').trim()  : '';

      if (vFixa === '' && vAcr === '') {
        ev.preventDefault();
        window.alertaPadrao({
          toast: true,
          icon: 'info',
          title: 'Informe um valor',
          mensagem: 'Preencha "Atribuir Nota" ou "Acrescer Nota" antes de gravar.'
        });
        return;
      }

      if (vFixa !== '') {
        var numFixa = parseFloat(vFixa);
        if (!isNaN(numFixa) && numFixa > 10) {
          ev.preventDefault();
          window.alertaPadrao({
            icon: 'warning',
            title: 'Nota Inválida!',
            mensagem: 'Não é permitido atribuir nota maior que 10 (informado: ' + inputFixa.value + '). Corrija antes de gravar.'
          }).then(function () {
            if (inputFixa && typeof inputFixa.focus === 'function') {
              inputFixa.focus();
              if (typeof inputFixa.select === 'function') {
                inputFixa.select();
              }
            }
          });
        }
      }
    });

    formNotasFixa.addEventListener('click', function (ev) {
      var linkLimpar = ev.target.closest('.alunos-limpar');
      if (!linkLimpar) return;
      ev.preventDefault();
      var usuarioReset = isUsuarioBloqueado() && selectUsuario ? selectUsuario.value : '';
      if (selectUsuario && !isUsuarioBloqueado()) selectUsuario.value = '';
      if (selectCelula)  selectCelula.value  = '';
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      if (selectAno)     selectAno.value     = anoPadrao;
      carregarResultadosSemPiscar({
        filtro_usuario: usuarioReset,
        filtro_celula: '',
        filtro_serie: '',
        filtro_periodo: '',
        filtro_disciplina: '',
        filtro_sala_id: '',
        filtro_ano: anoPadrao
      });
    });
  }

  if (selectUsuario) {
    selectUsuario.addEventListener('change', function () {
      if (selectCelula)  selectCelula.value  = '';
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      carregarResultadosSemPiscar({
        filtro_usuario: selectUsuario.value,
        filtro_celula: '',
        filtro_serie: '',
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

  if (selectAno) {
    selectAno.addEventListener('change', function () {
      carregarResultadosSemPiscar({
        filtro_ano: selectAno.value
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

  document.addEventListener('input', function (e) {
    if (e.target && e.target.classList && e.target.classList.contains('notas-input-lote')) {
      e.target.value = e.target.value.replace(/[^0-9.,]/g, '');
    }
  });

  document.addEventListener('DOMContentLoaded', function () {
    window.atualizarContadorSelecionados();

    if (window.swalAlertaScriptNotasFixa) {
      var scriptStr = window.swalAlertaScriptNotasFixa;
      window.swalAlertaScriptNotasFixa = '';
      try {
        (0, eval)(scriptStr);
      } catch (e) {
        console.error('Erro ao exibir alerta inicial:', e);
      }
    }
  });

  atualizarEstadoControles(lerFiltros());
})();