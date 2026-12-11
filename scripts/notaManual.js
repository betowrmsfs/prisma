/* ==========================================================================
   PRISMA - Scripts de Lançamento Manual de Respostas / Notas
   Caminho: /prisma/scripts/notaManual.js
   ========================================================================== */
(function () {
  'use strict';

  var MAPA_COR_LEGADO = {
    'CADERNO 1 / AMARELO': '1',
    'AMARELO': '1',
    'CADERNO 2 / AZUL - VERDE': '2',
    'AZUL': '2',
    'VERDE': '2',
    'AZUL - VERDE': '2',
    'CADERNO 3 / ROSA': '3',
    'ROSA': '3'
  };

  var MAPA_LINGUA_LEGADO = {
    '1 - INGLÊS': '1',
    '1 - INGLES': '1',
    'INGLÊS': '1',
    'INGLES': '1',
    '2 - ESPANHOL': '2',
    'ESPANHOL': '2',
    '3 - SEM LÍNGUA': '3',
    '3 - SEM LINGUA': '3',
    'SEM LÍNGUA': '3',
    'SEM LINGUA': '3'
  };

  function normalizarSelectValor(val, mapaLegado) {
    if (val === undefined || val === null) return '';
    var s = String(val).trim();
    if (s === '1' || s === '2' || s === '3') return s;
    var upper = s.toUpperCase();
    return mapaLegado[upper] || '';
  }

  function normalizarNumeroSerie(val) {
    if (val === undefined || val === null) return '';
    var m = String(val).trim().match(/(\d+)/);
    return m ? String(parseInt(m[1], 10)) : '';
  }

  function normalizarBit(val) {
    return String(val).trim() === '1' ? '1' : '0';
  }

  function aplicarEstadoVisualQuestao(inp) {
    if (!inp) return;
    var ehUm = inp.value === '1';
    inp.classList.toggle('is-ativo', ehUm);
  }

  var gradeQ = document.getElementById('gradeQuestoes');
  if (gradeQ) {
    for (var i = 1; i <= 100; i++) {
      var box = document.createElement('div');
      box.className = 'q-box';

      var lbl = document.createElement('label');
      lbl.htmlFor = 'Q' + i;
      lbl.textContent = 'Q' + i;

      var inp = document.createElement('input');
      inp.type = 'text';
      inp.name = 'Q' + i;
      inp.id = 'Q' + i;
      inp.maxLength = 1;
      inp.inputMode = 'numeric';
      inp.autocomplete = 'off';
      inp.value = '0';
      aplicarEstadoVisualQuestao(inp);

      inp.addEventListener('click', function (ev) {
        var el = ev.currentTarget;
        el.value = el.value === '1' ? '0' : '1';
        aplicarEstadoVisualQuestao(el);
      });

      inp.addEventListener('keydown', function (ev) {
        var teclasPermitidas = [
          '0', '1',
          'Backspace', 'Delete', 'Tab', 'Escape', 'Enter',
          'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown',
          'Home', 'End'
        ];
        if (ev.ctrlKey || ev.metaKey || ev.altKey) {
          if (ev.key.toLowerCase() === 'a') return;
          ev.preventDefault();
          return;
        }
        if (teclasPermitidas.indexOf(ev.key) === -1) {
          ev.preventDefault();
        }
      });

      inp.addEventListener('input', function (ev) {
        var el = ev.currentTarget;
        var limpo = String(el.value || '').replace(/[^01]/g, '');
        if (limpo.length > 1) {
          limpo = limpo.slice(-1);
        }
        el.value = limpo === '1' ? '1' : '0';
        aplicarEstadoVisualQuestao(el);
      });

      box.appendChild(lbl);
      box.appendChild(inp);
      gradeQ.appendChild(box);
    }
  }

  function zerarTodasQuestoes() {
    for (var q = 1; q <= 100; q++) {
      var el = document.getElementById('Q' + q);
      if (el) {
        el.value = '0';
        aplicarEstadoVisualQuestao(el);
      }
    }
  }

  var TEMPO_TOAST = 2400;
  var ALERTA_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: 'rgba(241, 245, 249, 0.72)',
    customClass: {
      popup: 'swal-fil-popup',
      title: 'swal-fil-titulo',
      confirmButton: 'swal-fil-btn',
      cancelButton: 'swal-fil-btn'
    }
  };

  function mostrarToast(titulo, texto) {
    var area = document.getElementById('aluno-toast-area');
    if (!area) {
      area = document.createElement('div');
      area.id = 'aluno-toast-area';
      area.className = 'aluno-toast-area';
      document.body.appendChild(area);
    }

    var toast = document.createElement('div');
    toast.className = 'aluno-toast';
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');

    var icone = document.createElement('div');
    icone.className = 'aluno-toast-icone';
    var iEl = document.createElement('i');
    iEl.className = 'ti ti-check';
    iEl.setAttribute('aria-hidden', 'true');
    icone.appendChild(iEl);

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
    area.appendChild(toast);

    var encerrado = false;

    function sair() {
      if (encerrado) return;
      encerrado = true;
      toast.classList.add('is-saindo');

      setTimeout(function () {
        if (toast.parentNode) {
          toast.parentNode.removeChild(toast);
        }
      }, 350);
    }

    var timer = setTimeout(sair, TEMPO_TOAST);

    toast.addEventListener('click', function () {
      clearTimeout(timer);
      sair();
    });
  }

  function avisar(icone, titulo, texto) {
    if (window.Swal) {
      return Swal.fire(Object.assign({}, ALERTA_BASE, {
        icon: icone,
        title: titulo,
        text: texto
      }));
    }

    window.alert(titulo + (texto ? '\n' + texto : ''));
    return Promise.resolve();
  }

  function confirmar(titulo, texto) {
    if (window.Swal) {
      return Swal.fire(Object.assign({}, ALERTA_BASE, {
        icon: 'warning',
        title: titulo,
        text: texto,
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonText: 'Sim, excluir'
      })).then(function (r) {
        return !!r.isConfirmed;
      });
    }

    return Promise.resolve(window.confirm(titulo + '\n' + texto));
  }

  var flashEl = document.getElementById('flashRespostasData');

  if (flashEl) {
    if (flashEl.dataset.tipo === 'toast') {
      mostrarToast(
        flashEl.dataset.titulo || '',
        flashEl.dataset.texto || ''
      );
    } else if (flashEl.dataset.tipo === 'erro') {
      avisar(
        'error',
        flashEl.dataset.titulo || 'Erro!',
        flashEl.dataset.texto || ''
      );
    }
  }

  function obterEndpointAjax() {
    if (window.__NOTA_MANUAL_CONFIG__ && window.__NOTA_MANUAL_CONFIG__.endpointAjax) {
      return window.__NOTA_MANUAL_CONFIG__.endpointAjax;
    }
    return 'blank.php?pagina=simulados/notaManual';
  }

  function consultarJsonAjax(params) {
    var endpointAjax = obterEndpointAjax();
    var sep = endpointAjax.indexOf('?') === -1 ? '?' : '&';
    var qs = new URLSearchParams(params);
    var url = endpointAjax + sep + qs.toString();

    return fetch(url, {
      method: 'GET',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      cache: 'no-store',
      credentials: 'same-origin'
    })
      .then(function (r) {
        if (!r.ok) {
          throw new Error('Falha na consulta (HTTP ' + r.status + ').');
        }
        return r.text();
      })
      .then(function (texto) {
        var correspondencia = texto.match(/\{\s*"sucesso"\s*:[\s\S]*\}\s*$/);
        if (!correspondencia) {
          throw new Error('Resposta inválida do servidor.');
        }
        return JSON.parse(correspondencia[0]);
      });
  }

  function preencherSelectSeries(selectEl, itens, placeholder, selecionado) {
    if (!selectEl) return;
    selectEl.innerHTML = '';
    selectEl.add(new Option(placeholder, ''));
    if (Array.isArray(itens)) {
      itens.forEach(function (item) {
        var val = String(item.value != null ? item.value : item.id);
        var opt = new Option(String(item.label || val), val);
        if (selecionado !== '' && String(selecionado) === val) {
          opt.selected = true;
        }
        selectEl.add(opt);
      });
    }
  }

  function preencherSelectProvas(selectEl, itens, placeholder, selecionado) {
    if (!selectEl) return;
    selectEl.innerHTML = '';
    selectEl.add(new Option(placeholder, ''));
    if (Array.isArray(itens)) {
      itens.forEach(function (item) {
        var val = String(item.id);
        var rotulo = String(item.nome || ('Prova #' + val)) + ' (#' + val + ')';
        var opt = new Option(rotulo, val);
        if (selecionado !== '' && String(selecionado) === val) {
          opt.selected = true;
        }
        selectEl.add(opt);
      });
    }
  }

  function carregarSeriesCascata(celulaId, selectEl, placeholderVazio, selecionado) {
    if (!selectEl) return Promise.resolve();
    var cel = String(celulaId || '').trim();
    if (!cel) {
      preencherSelectSeries(selectEl, [], placeholderVazio, '');
      return Promise.resolve();
    }

    selectEl.innerHTML = '';
    selectEl.add(new Option('Carregando séries...', ''));

    return consultarJsonAjax({ acao_ajax: 'series', celula: cel })
      .then(function (data) {
        if (!data || !data.sucesso) {
          preencherSelectSeries(selectEl, [], placeholderVazio, '');
          return;
        }
        preencherSelectSeries(selectEl, data.series || [], placeholderVazio, selecionado || '');
      })
      .catch(function () {
        preencherSelectSeries(selectEl, [], placeholderVazio, '');
      });
  }

  function carregarProvasCascata(periodoId, celulaId, selectEl, placeholderVazio, selecionado) {
    if (!selectEl) return Promise.resolve();
    var per = String(periodoId || '').trim();
    var cel = String(celulaId || '').trim();
    if (!per || !cel) {
      preencherSelectProvas(selectEl, [], placeholderVazio, '');
      return Promise.resolve();
    }

    selectEl.innerHTML = '';
    selectEl.add(new Option('Carregando provas...', ''));

    return consultarJsonAjax({ acao_ajax: 'provas', periodo: per, celula: cel })
      .then(function (data) {
        if (!data || !data.sucesso) {
          preencherSelectProvas(selectEl, [], placeholderVazio, '');
          return;
        }
        preencherSelectProvas(selectEl, data.provas || [], placeholderVazio, selecionado || '');
      })
      .catch(function () {
        preencherSelectProvas(selectEl, [], placeholderVazio, '');
      });
  }

  /* ============ Cascata na barra de pesquisa ============ */
  var filtroPeriodo = document.getElementById('filtroPeriodo');
  var filtroCelula  = document.getElementById('filtroCelula');
  var filtroSerie   = document.getElementById('filtroSerie');
  var filtroProva   = document.getElementById('filtroProva');
  var cfgInicial    = window.__NOTA_MANUAL_CONFIG__ || {};

  if (filtroPeriodo) {
    filtroPeriodo.addEventListener('change', function () {
      carregarProvasCascata(
        filtroPeriodo.value,
        filtroCelula ? filtroCelula.value : '',
        filtroProva,
        'Todas as provas',
        ''
      );
    });
  }

  if (filtroCelula) {
    filtroCelula.addEventListener('change', function () {
      carregarSeriesCascata(filtroCelula.value, filtroSerie, 'Todas as séries', '');
      carregarProvasCascata(
        filtroPeriodo ? filtroPeriodo.value : '',
        filtroCelula.value,
        filtroProva,
        'Todas as provas',
        ''
      );
    });
  }

  if (filtroCelula && filtroCelula.value) {
    carregarSeriesCascata(filtroCelula.value, filtroSerie, 'Todas as séries', cfgInicial.filtroSerieSelecionada || '');
  }
  if (filtroPeriodo && filtroCelula && filtroPeriodo.value && filtroCelula.value) {
    carregarProvasCascata(filtroPeriodo.value, filtroCelula.value, filtroProva, 'Todas as provas', cfgInicial.filtroProvaSelecionada || '');
  }

  /* ============ Modal CRUD e cascata no modal ============ */
  var modal = document.getElementById('modalResposta');
  var form = document.getElementById('formResposta');

  if (!modal || !form) return;

  var campoPeriodo = document.getElementById('campoPeriodo');
  var campoCelula  = document.getElementById('campoCelula');
  var campoSerie   = document.getElementById('campoSerie');
  var campoProva   = document.getElementById('campoProva');

  if (campoPeriodo) {
    campoPeriodo.addEventListener('change', function () {
      carregarProvasCascata(
        campoPeriodo.value,
        campoCelula ? campoCelula.value : '',
        campoProva,
        'Selecione',
        ''
      );
    });
  }

  if (campoCelula) {
    campoCelula.addEventListener('change', function () {
      carregarSeriesCascata(campoCelula.value, campoSerie, 'Selecione', '');
      carregarProvasCascata(
        campoPeriodo ? campoPeriodo.value : '',
        campoCelula.value,
        campoProva,
        'Selecione',
        ''
      );
    });
  }

  function preencherAluno(nome) {
    var elNome = document.getElementById('campoAlunoNome');
    if (elNome) elNome.value = nome || '';
  }

  function abrirModal(dados) {
    form.reset();
    zerarTodasQuestoes();

    var sugestoes = document.getElementById('sugestoesAlunoModal');
    if (sugestoes) sugestoes.innerHTML = '';

    preencherSelectSeries(campoSerie, [], 'Selecione', '');
    preencherSelectProvas(campoProva, [], 'Selecione', '');

    var edit = !!dados;

    document.getElementById('campoAcaoResposta').value =
      edit ? 'alterar' : 'inserir';

    document.getElementById('campoIdResposta').value =
      edit ? dados.ID : '0';

    document.getElementById('modalRespostaTitulo').textContent =
      edit
        ? ('Alterar resposta #' + dados.ID)
        : 'Nova resposta / nota individual';

    if (edit) {
      document.getElementById('campoRA').value = dados.RA || '';
      var serieNorm = normalizarNumeroSerie(dados.SERIE);
      var provaVal  = dados.prova ? String(dados.prova) : '';
      var perVal    = dados.periodo_id ? String(dados.periodo_id) : (filtroPeriodo ? filtroPeriodo.value : '');
      var celVal    = dados.celula_id ? String(dados.celula_id) : (filtroCelula ? filtroCelula.value : '');

      if (campoPeriodo && perVal) campoPeriodo.value = perVal;
      if (campoCelula && celVal) campoCelula.value = celVal;

      if (celVal) {
        carregarSeriesCascata(celVal, campoSerie, 'Selecione', serieNorm);
      }
      if (perVal && celVal) {
        carregarProvasCascata(perVal, celVal, campoProva, 'Selecione', provaVal);
      }

      document.getElementById('campoCor').value =
        normalizarSelectValor(dados.COR, MAPA_COR_LEGADO);
      document.getElementById('campoLingua').value =
        normalizarSelectValor(dados.LINGUA, MAPA_LINGUA_LEGADO);

      preencherAluno(dados.aluno_nome);

      for (var q = 1; q <= 100; q++) {
        var el = document.getElementById('Q' + q);
        if (el) {
          el.value = normalizarBit(dados['Q' + q]);
          aplicarEstadoVisualQuestao(el);
        }
      }
    } else {
      var perPadrao = filtroPeriodo ? filtroPeriodo.value : '';
      var celPadrao = filtroCelula ? filtroCelula.value : '';
      var serPadrao = filtroSerie ? filtroSerie.value : '';
      var prvPadrao = filtroProva ? filtroProva.value : '';

      if (campoPeriodo && perPadrao) campoPeriodo.value = perPadrao;
      if (campoCelula && celPadrao) campoCelula.value = celPadrao;

      if (celPadrao) {
        carregarSeriesCascata(celPadrao, campoSerie, 'Selecione', serPadrao);
      }
      if (perPadrao && celPadrao) {
        carregarProvasCascata(perPadrao, celPadrao, campoProva, 'Selecione', prvPadrao);
      }
    }

    modal.hidden = false;

    var buscaInput = document.getElementById('inputBuscaAlunoModal');
    if (buscaInput) buscaInput.focus();
  }

  function fecharModal() {
    modal.hidden = true;
  }

  var btnNova = document.getElementById('btnNovaResposta');
  var btnFechar = document.getElementById('btnFecharModal');
  var btnCancelar = document.getElementById('btnCancelarModal');
  var btnLimparQ = document.getElementById('btnLimparQuestoes');

  if (btnNova) {
    btnNova.addEventListener('click', function () {
      abrirModal(null);
    });
  }

  if (btnFechar) {
    btnFechar.addEventListener('click', fecharModal);
  }

  if (btnCancelar) {
    btnCancelar.addEventListener('click', fecharModal);
  }

  if (btnLimparQ) {
    btnLimparQ.addEventListener('click', function () {
      zerarTodasQuestoes();
    });
  }

  document.querySelectorAll('.btn-editar').forEach(function (btn) {
    btn.addEventListener('click', function () {
      try {
        abrirModal(JSON.parse(btn.dataset.registro));
      } catch (e) {
        avisar(
          'error',
          'Erro!',
          'Não foi possível carregar os dados do registro.'
        );
      }
    });
  });

  document.querySelectorAll('.btn-excluir').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = btn.dataset.id;
      var ra = btn.dataset.ra;

      confirmar(
        'Tem certeza?',
        'Excluir o registro #' + id + ' (RA: ' + ra + ')?'
      ).then(function (ok) {
        if (!ok) return;

        document.getElementById('campoExcluirRespostaId').value = id;
        document.getElementById('formExcluirResposta').submit();
      });
    });
  });

  var seqBuscaAluno = 0;

  function executarBuscaAluno(termo, exigirNaoVazio) {
    var box = document.getElementById('sugestoesAlunoModal');
    if (!box) return;

    var q = String(termo || '').trim();

    if (q === '') {
      box.innerHTML = '';
      if (exigirNaoVazio) {
        avisar(
          'warning',
          'Atenção!',
          'Digite o código/RA ou parte do nome do aluno.'
        );
      }
      return;
    }

    var requisicaoAtual = ++seqBuscaAluno;

    consultarJsonAjax({ acao_ajax: 'buscar_aluno', q: q })
      .then(function (data) {
        if (requisicaoAtual !== seqBuscaAluno) return;

        if (!data.sucesso) {
          if (exigirNaoVazio) {
            avisar('error', 'Erro!', data.mensagem);
          }
          return;
        }

        box.innerHTML = '';

        if (!data.alunos || data.alunos.length === 0) {
          var span = document.createElement('span');
          span.className = 'busca-aluno-vazio';
          span.textContent =
            'Nenhum aluno encontrado; você pode digitar o código/RA manualmente.';

          box.appendChild(span);
          return;
        }

        data.alunos.forEach(function (a) {
          var chip = document.createElement('button');

          chip.type = 'button';
          chip.className = 'chip-aluno';
          chip.textContent = a.codigo + ' — ' + a.nome;

          chip.addEventListener('click', function () {
            document.getElementById('campoRA').value = a.codigo || '';
            preencherAluno(a.nome);
          });

          box.appendChild(chip);
        });
      })
      .catch(function (erro) {
        if (requisicaoAtual !== seqBuscaAluno) return;
        console.error('notaManual - busca AJAX:', erro);

        if (exigirNaoVazio) {
          avisar(
            'error',
            'Erro!',
            'Falha ao consultar alunos. Verifique a conexão, o endereço AJAX e o log de erros do PHP.'
          );
        }
      });
  }

  var campoRA = document.getElementById('campoRA');
  if (campoRA) {
    campoRA.addEventListener('input', function () {
      preencherAluno('');
    });
  }

  var btnBuscarAluno = document.getElementById('btnBuscarAlunoModal');
  var inputBuscaAluno = document.getElementById('inputBuscaAlunoModal');
  var timerDigitacao = null;

  if (btnBuscarAluno) {
    btnBuscarAluno.addEventListener('click', function () {
      clearTimeout(timerDigitacao);
      executarBuscaAluno(inputBuscaAluno ? inputBuscaAluno.value : '', true);
    });
  }

  if (inputBuscaAluno) {
    inputBuscaAluno.addEventListener('input', function () {
      clearTimeout(timerDigitacao);
      var valorAtual = inputBuscaAluno.value;
      timerDigitacao = setTimeout(function () {
        executarBuscaAluno(valorAtual, false);
      }, 220);
    });

    inputBuscaAluno.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter') {
        ev.preventDefault();
        clearTimeout(timerDigitacao);
        executarBuscaAluno(inputBuscaAluno.value, true);
      }
    });
  }
})();