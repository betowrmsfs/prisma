(function () {
  'use strict';

  var form           = document.getElementById('formExcluirRespostas');
  var selectPeriodo  = document.getElementById('selectPeriodoId');
  var selectCelula   = document.getElementById('selectCelulaId');
  var selectConcurso = document.getElementById('selectConcursoId');
  var selectSerie    = document.getElementById('selectSerieId');
  var campoDestino   = document.getElementById('campoDestinoExclusao');
  var botaoLimpar    = document.getElementById('btnLimparRespostas');
  var botaoExcluir   = document.getElementById('btnExcluirRespostas');

  if (!form || !selectPeriodo || !selectCelula || !selectConcurso || !selectSerie || !campoDestino) return;

  var configEl         = document.getElementById('configExcluiRespostas');
  var endpointBase     = (configEl && configEl.dataset.endpoint) ? configEl.dataset.endpoint : 'excluiRespostas.php';
  var initialPeriodoId = (configEl && configEl.dataset.periodo) ? configEl.dataset.periodo : '';
  var initialCelulaId  = (configEl && configEl.dataset.celula) ? configEl.dataset.celula : '';
  var initialProvaId   = (configEl && configEl.dataset.prova) ? configEl.dataset.prova : '';

  var FUNDO_AZUL    = 'rgba(3, 25, 34, 0.72)';
  var TEMPO_TOAST    = 2400;
  var reqCelulas     = null;
  var reqConcursos   = null;

  var ALERTA_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_AZUL,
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

  function mostrarToast(titulo, texto, variante) {
    return new Promise(function (resolve) {
      var toast = document.createElement('div');
      toast.className = 'aluno-toast';
      toast.setAttribute('role', 'status');
      toast.setAttribute('aria-live', 'polite');

      var icone = document.createElement('div');
      icone.className = 'aluno-toast-icone' + (variante === 'aviso' ? ' is-aviso' : '');
      var i = document.createElement('i');
      i.className = variante === 'aviso' ? 'ti ti-alert-triangle' : 'ti ti-check';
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

  function escolherAlvoExclusao(alvoInicial) {
    return new Promise(function (resolve) {
      var selecionado = alvoInicial === 'gabaritos' ? 'gabaritos' : 'respostas';

      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          title: 'O que deseja excluir?',
          icon: 'question',
          showCancelButton: true,
          reverseButtons: true,
          focusCancel: true,
          confirmButtonText: 'Continuar',
          cancelButtonText: 'Cancelar',
          html:
            '<p class="swal-fil-intro">Escolha se os registros correspondentes aos filtros devem ser removidos de <strong>Gabaritos</strong> (tabela <strong>gabaritos</strong>) ou de <strong>Respostas</strong> (tabela <strong>respostas</strong>):</p>' +
            '<div class="swal-escolha-tabela" id="swalOpcoesTabela">' +
              '<label class="swal-opcao-tabela">' +
                '<input type="radio" name="swal_alvo_tabela" value="gabaritos"' + (selecionado === 'gabaritos' ? ' checked' : '') + '>' +
                '<span class="swal-opcao-texto">' +
                  '<span class="swal-opcao-titulo">Gabaritos</span>' +
                  '<span class="swal-opcao-desc">Apaga os registros da tabela <strong>gabaritos</strong></span>' +
                '</span>' +
              '</label>' +
              '<label class="swal-opcao-tabela">' +
                '<input type="radio" name="swal_alvo_tabela" value="respostas"' + (selecionado === 'respostas' ? ' checked' : '') + '>' +
                '<span class="swal-opcao-texto">' +
                  '<span class="swal-opcao-titulo">Respostas</span>' +
                  '<span class="swal-opcao-desc">Apaga os registros da tabela <strong>respostas</strong></span>' +
                '</span>' +
              '</label>' +
            '</div>',
          preConfirm: function () {
            var marcado = document.querySelector('input[name="swal_alvo_tabela"]:checked');
            return marcado ? marcado.value : selecionado;
          }
        });

        Swal.fire(config).then(function (res) {
          resolve(res.isConfirmed ? (res.value || selecionado) : null);
        });
      } else {
        var respGabarito = window.confirm('Deseja excluir GABARITOS? (OK = Gabaritos, Cancelar = Respostas)');
        resolve(respGabarito ? 'gabaritos' : 'respostas');
      }
    });
  }

  function confirmarExclusaoFinal(alvo, resumo) {
    return new Promise(function (resolve) {
      var ehGabarito = alvo === 'gabaritos';
      var nomeAlvo = ehGabarito ? 'Gabaritos' : 'Respostas';
      var nomeTabela = ehGabarito ? 'gabaritos' : 'respostas';

      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          title: 'Tem certeza?',
          html:
            '<p class="swal-fil-intro swal-fil-intro-unica">' +
            'Esta ação excluirá permanentemente os registros de <strong>' + escaparHtml(nomeAlvo) + '</strong> ' +
            'na tabela <strong>' + escaparHtml(nomeTabela) + '</strong> para:' +
            '<br><br>' + escaparHtml(resumo) +
            '</p>',
          icon: 'warning',
          showCancelButton: true,
          reverseButtons: true,
          focusCancel: true,
          confirmButtonText: 'Sim, excluir',
          cancelButtonText: 'Cancelar',
          customClass: Object.assign({}, ALERTA_BASE.customClass, {
            popup: 'swal-fil-popup swal-fil-perigo'
          })
        });
        Swal.fire(config).then(function (res) { resolve(!!res.isConfirmed); });
      } else {
        resolve(window.confirm('Tem certeza que deseja excluir de ' + nomeTabela + '?\n' + resumo));
      }
    });
  }

  function mostrarProcessando(alvo) {
    if (!window.Swal) return;
    var nomeTabela = alvo === 'gabaritos' ? 'gabaritos' : 'respostas';
    Swal.fire(Object.assign({}, ALERTA_BASE, {
      title: 'Excluindo registros...',
      html: '<p class="swal-fil-intro swal-fil-intro-unica">Aguarde enquanto os registros são removidos da tabela <strong>' + escaparHtml(nomeTabela) + '</strong>.</p>',
      showConfirmButton: false,
      allowOutsideClick: false,
      allowEscapeKey: false
    }));
  }

  function atualizarEstadoSelect(selectEl, desabilitado) {
    selectEl.disabled = !!desabilitado;
    var wrap = selectEl.closest('.excl-resp-select-wrap');
    if (wrap) {
      wrap.classList.toggle('is-disabled', !!desabilitado);
    }
  }

  function montarUrlAjax(paramsObj) {
    var separador = endpointBase.indexOf('?') !== -1 ? '&' : '?';
    var qs = new URLSearchParams(paramsObj);
    return endpointBase + separador + qs.toString();
  }

  function extrairJsonSeguro(textoBruto) {
    var limpo = String(textoBruto || '').replace(/^\uFEFF/, '').trim();
    try {
      return JSON.parse(limpo);
    } catch (e1) {
      var inicioArray = limpo.indexOf('[');
      var fimArray = limpo.lastIndexOf(']');
      if (inicioArray !== -1 && fimArray > inicioArray) {
        try {
          return JSON.parse(limpo.slice(inicioArray, fimArray + 1));
        } catch (e2) {}
      }
      var inicioObj = limpo.indexOf('{');
      var fimObj = limpo.lastIndexOf('}');
      if (inicioObj !== -1 && fimObj > inicioObj) {
        try {
          return JSON.parse(limpo.slice(inicioObj, fimObj + 1));
        } catch (e3) {}
      }
      throw e1;
    }
  }

  function consultarJson(url, signal) {
    return fetch(url, {
      method: 'GET',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      signal: signal
    }).then(function (resp) {
      return resp.text().then(function (textoBruto) {
        var dados = null;
        try {
          dados = extrairJsonSeguro(textoBruto);
        } catch (parseErr) {
          var trecho = String(textoBruto || '').replace(/\s+/g, ' ').trim().slice(0, 140);
          throw new Error('Resposta inválida do servidor (' + resp.status + ')' + (trecho ? ': ' + trecho : '.'));
        }
        if (!resp.ok || (dados && dados.erro)) {
          throw new Error((dados && dados.mensagem) || ('Erro HTTP ' + resp.status));
        }
        return dados;
      });
    });
  }

  function resetarConcursos(mensagem) {
    selectConcurso.innerHTML = '<option value="">' + escaparHtml(mensagem || 'Selecione primeiro a célula...') + '</option>';
    selectConcurso.value = '';
    atualizarEstadoSelect(selectConcurso, true);
  }

  function resetarCelulas(mensagem) {
    selectCelula.innerHTML = '<option value="">' + escaparHtml(mensagem || 'Selecione primeiro o período...') + '</option>';
    selectCelula.value = '';
    atualizarEstadoSelect(selectCelula, true);
    resetarConcursos('Selecione primeiro a célula...');
  }

  function carregarCelulas(periodoId, selectedCelula, selectedProva) {
    if (reqCelulas && typeof reqCelulas.abort === 'function') {
      reqCelulas.abort();
    }

    if (!periodoId) {
      resetarCelulas('Selecione primeiro o período...');
      return;
    }

    selectCelula.innerHTML = '<option value="">Carregando células...</option>';
    atualizarEstadoSelect(selectCelula, true);
    resetarConcursos('Aguardando seleção da célula...');

    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqCelulas = controller;

    consultarJson(
      montarUrlAjax({ ajax_celulas: '1', periodo_id: periodoId }),
      controller ? controller.signal : undefined
    )
      .then(function (data) {
        var html = '<option value="">Selecione a célula...</option>';
        if (Array.isArray(data) && data.length > 0) {
          data.forEach(function (celula) {
            var isSel = String(celula.id) === String(selectedCelula) ? ' selected' : '';
            html += '<option value="' + escaparHtml(celula.id) + '"' + isSel + '>' + escaparHtml(celula.descricao) + '</option>';
          });
          selectCelula.innerHTML = html;
          atualizarEstadoSelect(selectCelula, false);

          if (selectedCelula) {
            carregarConcursos(periodoId, selectedCelula, selectedProva || '');
          }
        } else {
          selectCelula.innerHTML = '<option value="">Nenhuma célula encontrada para o período</option>';
          atualizarEstadoSelect(selectCelula, true);
          resetarConcursos('Nenhuma prova disponível');
        }
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        console.error('Erro ao carregar células:', err);
        selectCelula.innerHTML = '<option value="">Erro ao carregar células</option>';
        atualizarEstadoSelect(selectCelula, true);
        resetarConcursos('Selecione primeiro a célula...');
        avisar('error', 'Erro ao buscar células', err && err.message ? err.message : 'Não foi possível montar a lista de células.');
      })
      .finally(function () {
        if (reqCelulas === controller) reqCelulas = null;
      });
  }

  function carregarConcursos(periodoId, celulaId, selectedProva) {
    if (reqConcursos && typeof reqConcursos.abort === 'function') {
      reqConcursos.abort();
    }

    if (!periodoId || !celulaId) {
      resetarConcursos('Selecione primeiro a célula...');
      return;
    }

    selectConcurso.innerHTML = '<option value="">Carregando provas...</option>';
    atualizarEstadoSelect(selectConcurso, true);

    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqConcursos = controller;

    consultarJson(
      montarUrlAjax({ ajax_concursos: '1', periodo_id: periodoId, celula_id: celulaId }),
      controller ? controller.signal : undefined
    )
      .then(function (data) {
        var html = '<option value="">Selecione a prova...</option>';
        if (Array.isArray(data) && data.length > 0) {
          data.forEach(function (concurso) {
            var isSel = String(concurso.id) === String(selectedProva) ? ' selected' : '';
            html += '<option value="' + escaparHtml(concurso.id) + '"' + isSel + '>' + escaparHtml(concurso.descricao) + '</option>';
          });
          selectConcurso.innerHTML = html;
          atualizarEstadoSelect(selectConcurso, false);
        } else {
          selectConcurso.innerHTML = '<option value="">Nenhuma prova encontrada</option>';
          atualizarEstadoSelect(selectConcurso, true);
        }
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        console.error('Erro ao carregar provas:', err);
        selectConcurso.innerHTML = '<option value="">Erro ao carregar provas</option>';
        atualizarEstadoSelect(selectConcurso, true);
        avisar('error', 'Erro ao buscar provas', err && err.message ? err.message : 'Não foi possível montar a lista de provas.');
      })
      .finally(function () {
        if (reqConcursos === controller) reqConcursos = null;
      });
  }

  /* ============ Mensagens vindas da sessão (PRG) ============ */
  var flashEl = document.getElementById('flashExcluiRespostasData');
  if (flashEl) {
    var fTipo   = flashEl.dataset.tipo;
    var fTitulo = flashEl.dataset.titulo;
    var fTexto  = flashEl.dataset.texto;

    if (fTipo === 'toast') {
      mostrarToast(fTitulo, fTexto, 'sucesso');
    } else if (fTipo === 'aviso') {
      mostrarToast(fTitulo, fTexto, 'aviso');
    } else if (fTipo === 'erro') {
      avisar('error', fTitulo, fTexto);
    }
  }

  /* ============ Eventos da cascata ============ */
  selectPeriodo.addEventListener('change', function () {
    carregarCelulas(this.value, '', '');
  });

  selectCelula.addEventListener('change', function () {
    carregarConcursos(selectPeriodo.value, this.value, '');
  });

  if (botaoLimpar) {
    botaoLimpar.addEventListener('click', function () {
      form.reset();
      campoDestino.value = 'respostas';
      resetarCelulas('Selecione primeiro o período...');
      selectPeriodo.focus();
    });
  }

  /* ============ Fluxo de Escolha do Alvo, Confirmação e Envio ============ */
  form.addEventListener('submit', function (ev) {
    ev.preventDefault();

    if (!selectPeriodo.value) {
      avisar('warning', 'Atenção!', 'Selecione o período antes de continuar.').then(function () {
        selectPeriodo.focus();
      });
      return;
    }

    if (!selectCelula.value || selectCelula.disabled) {
      avisar('warning', 'Atenção!', 'Selecione a célula antes de continuar.').then(function () {
        selectCelula.focus();
      });
      return;
    }

    if (!selectConcurso.value || selectConcurso.disabled) {
      avisar('warning', 'Atenção!', 'Selecione a prova (concurso) antes de continuar.').then(function () {
        selectConcurso.focus();
      });
      return;
    }

    if (!selectSerie.value) {
      avisar('warning', 'Atenção!', 'Selecione a série antes de continuar.').then(function () {
        selectSerie.focus();
      });
      return;
    }

    var textoPeriodo = selectPeriodo.options[selectPeriodo.selectedIndex] ? selectPeriodo.options[selectPeriodo.selectedIndex].text : selectPeriodo.value;
    var textoCelula  = selectCelula.options[selectCelula.selectedIndex] ? selectCelula.options[selectCelula.selectedIndex].text : selectCelula.value;
    var textoProva   = selectConcurso.options[selectConcurso.selectedIndex] ? selectConcurso.options[selectConcurso.selectedIndex].text : selectConcurso.value;
    var textoSerie   = selectSerie.options[selectSerie.selectedIndex] ? selectSerie.options[selectSerie.selectedIndex].text : selectSerie.value;

    var resumo = 'Período: ' + textoPeriodo + ' · Célula: ' + textoCelula + ' · Prova: ' + textoProva + ' · Série: ' + textoSerie;

    escolherAlvoExclusao(campoDestino.value || 'respostas').then(function (alvoEscolhido) {
      if (!alvoEscolhido) return;
      campoDestino.value = alvoEscolhido;

      confirmarExclusaoFinal(alvoEscolhido, resumo).then(function (ok) {
        if (!ok) return;
        if (botaoExcluir) {
          botaoExcluir.disabled = true;
          botaoExcluir.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Excluindo...';
        }
        mostrarProcessando(alvoEscolhido);
        form.submit();
      });
    });
  });

  /* ============ Reidratação inicial ============ */
  if (initialPeriodoId) {
    carregarCelulas(initialPeriodoId, initialCelulaId, initialProvaId);
  } else {
    resetarCelulas('Selecione primeiro o período...');
  }
})();