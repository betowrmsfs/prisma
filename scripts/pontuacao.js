/* ==========================================================================
   PRISMA - Scripts de Relatório de Pontuação
   Caminho: /prisma/scripts/pontuacao.js
   ========================================================================== */
(function () {
  'use strict';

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

  var flashEl = document.getElementById('flashPontuacaoData');
  if (flashEl) {
    if (flashEl.dataset.tipo === 'toast') {
      mostrarToast(flashEl.dataset.titulo || 'Sucesso!', flashEl.dataset.texto || '');
    } else if (flashEl.dataset.tipo === 'error' || flashEl.dataset.tipo === 'erro') {
      avisar('error', flashEl.dataset.titulo || 'Erro!', flashEl.dataset.texto || '');
    }
  }

  var form = document.getElementById('formPontuacaoGeral');
  var selectPeriodo = document.getElementById('selectPeriodoId');
  var selectCelula = document.getElementById('selectCelulaId');
  var selectConcurso = document.getElementById('selectConcursoId');
  var selectSerie = document.getElementById('selectSerieId');
  var selectSala = document.getElementById('selectSalaId');
  var gradeDivisoes = document.getElementById('gradeDivisoesResumo');

  if (!form || !selectPeriodo || !selectCelula || !selectConcurso || !selectSerie || !selectSala) {
    return;
  }

  var cfg = window.__PONTUACAO_CONFIG__ || {};
  var endpointAjax = cfg.endpointAjax || 'blank.php?pagina=simulados/pontuacao';

  function montarUrlAjax(paramsObj) {
    var sep = endpointAjax.indexOf('?') === -1 ? '?' : '&';
    var partes = [];
    Object.keys(paramsObj).forEach(function (k) {
      partes.push(encodeURIComponent(k) + '=' + encodeURIComponent(paramsObj[k]));
    });
    return endpointAjax + sep + partes.join('&');
  }

  // Localiza o JSON mesmo que o servidor envie HTML antes dele
  function extrairJson(texto) {
    var inicio = texto.lastIndexOf('{"sucesso":');
    if (inicio === -1) {
      throw new Error('O servidor não devolveu uma resposta válida. Verifique se a sessão expirou ou se há erro no log do PHP.');
    }
    return JSON.parse(texto.slice(inicio).trim());
  }

  function consultarAjax(paramsObj) {
    return fetch(montarUrlAjax(paramsObj), {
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
      .then(extrairJson);
  }

  function setPlaceholderSelect(selectEl, texto, desabilitar) {
    selectEl.innerHTML = '';
    var opt = document.createElement('option');
    opt.value = '';
    opt.textContent = texto;
    selectEl.appendChild(opt);
    selectEl.disabled = !!desabilitar;
  }

  function resetarCelula() {
    setPlaceholderSelect(selectCelula, 'Aguardando período...', true);
  }

  function resetarConcurso() {
    setPlaceholderSelect(selectConcurso, 'Aguardando período e célula...', true);
    renderizarDivisoes([]);
  }

  function resetarSeries() {
    setPlaceholderSelect(selectSerie, 'Aguardando célula...', true);
  }

  function resetarSalas() {
    setPlaceholderSelect(selectSala, 'Aguardando célula...', true);
  }

  function formatarValor(num) {
    var v = Number(num || 0);
    if (Math.abs(v - Math.round(v)) < 0.00001) {
      return v.toFixed(1).replace('.', ',');
    }
    return String(Number(v.toFixed(2))).replace('.', ',');
  }

  function renderizarDivisoes(divisoes) {
    if (!gradeDivisoes) return;
    gradeDivisoes.innerHTML = '';

    if (!Array.isArray(divisoes) || divisoes.length === 0) {
      var p = document.createElement('p');
      p.className = 'card-note';
      p.textContent = 'Nenhuma divisão encontrada na tabela divisoes para esta prova.';
      gradeDivisoes.appendChild(p);
      return;
    }

    divisoes.forEach(function (d) {
      var chip = document.createElement('div');
      chip.className = 'divisao-chip';

      var codEl = document.createElement('span');
      codEl.className = 'divisao-codigo';
      codEl.textContent = d.codigo || '';

      var infoEl = document.createElement('span');
      infoEl.className = 'divisao-info';
      infoEl.appendChild(document.createTextNode('Q' + d.questaoInicial + ' a Q' + d.questaoFinal + ' · Valor/Q: '));

      var strong = document.createElement('strong');
      strong.textContent = formatarValor(d.valor);
      infoEl.appendChild(strong);

      chip.appendChild(codEl);
      chip.appendChild(infoEl);
      gradeDivisoes.appendChild(chip);
    });
  }

  function carregarDivisoes(concursoId) {
    var idNum = parseInt(concursoId || '0', 10);
    if (!idNum) {
      renderizarDivisoes([]);
      return;
    }

    if (gradeDivisoes) {
      gradeDivisoes.innerHTML = '<p class="card-note">Carregando divisões da prova...</p>';
    }

    consultarAjax({ acao_ajax: 'divisoes', concurso_id: idNum })
      .then(function (data) {
        if (!data.sucesso) {
          renderizarDivisoes([]);
          return;
        }
        renderizarDivisoes(data.divisoes || []);
      })
      .catch(function (err) {
        console.error('pontuacao - divisoes:', err);
        renderizarDivisoes([]);
      });
  }

  /**
   * Carrega as provas (concursos) filtradas por `periodo_id` e `celula_id`.
   */
  function carregarConcursos(periodoId, celulaId, concursoPrevio) {
    var pId = parseInt(periodoId || '0', 10);
    var cId = parseInt(celulaId || '0', 10);
    if (!pId || !cId) {
      resetarConcurso();
      return;
    }

    setPlaceholderSelect(selectConcurso, 'Carregando provas...', true);

    consultarAjax({ acao_ajax: 'concursos', periodo_id: pId, celula_id: cId })
      .then(function (data) {
        selectConcurso.innerHTML = '';
        var optVazio = document.createElement('option');
        optVazio.value = '';
        if (!data.sucesso || !Array.isArray(data.concursos) || data.concursos.length === 0) {
          optVazio.textContent = 'Nenhuma prova encontrada';
          selectConcurso.appendChild(optVazio);
          selectConcurso.disabled = true;
          renderizarDivisoes([]);
          return;
        }

        optVazio.textContent = 'Selecione a prova...';
        selectConcurso.appendChild(optVazio);

        var selecionadoId = '';
        data.concursos.forEach(function (co) {
          var opt = document.createElement('option');
          opt.value = String(co.id);
          opt.textContent = (co.rotulo || co.descricao || ('Prova #' + co.id)) + ' (#' + co.id + ')';
          if (concursoPrevio && String(co.id) === String(concursoPrevio)) {
            opt.selected = true;
            selecionadoId = String(co.id);
          }
          selectConcurso.appendChild(opt);
        });

        selectConcurso.disabled = false;
        if (selecionadoId !== '') {
          carregarDivisoes(selecionadoId);
        } else {
          renderizarDivisoes([]);
        }
      })
      .catch(function (err) {
        console.error('pontuacao - concursos:', err);
        setPlaceholderSelect(selectConcurso, 'Erro ao carregar provas', true);
        renderizarDivisoes([]);
      });
  }

  function carregarSeries(celulaId, seriePrevia) {
    var cId = parseInt(celulaId || '0', 10);
    if (!cId) {
      resetarSeries();
      return;
    }

    setPlaceholderSelect(selectSerie, 'Carregando séries...', true);

    consultarAjax({ acao_ajax: 'series', celula_id: cId })
      .then(function (data) {
        selectSerie.innerHTML = '';

        var optPadrao = document.createElement('option');
        optPadrao.value = '';
        optPadrao.textContent = 'Todas as séries...';
        selectSerie.appendChild(optPadrao);

        var seriesLista = (data && data.sucesso && Array.isArray(data.series)) ? data.series : [];
        seriesLista.forEach(function (sr) {
          var opt = document.createElement('option');
          opt.value = String(sr.id);
          opt.textContent = sr.descricao || ('Série #' + sr.id);
          if (seriePrevia && String(sr.id) === String(seriePrevia)) {
            opt.selected = true;
          }
          selectSerie.appendChild(opt);
        });

        selectSerie.disabled = false;
      })
      .catch(function (err) {
        console.error('pontuacao - series:', err);
        setPlaceholderSelect(selectSerie, 'Erro ao carregar séries', true);
      });
  }

  function carregarSalas(celulaId, salaPrevia) {
    var cId = parseInt(celulaId || '0', 10);
    if (!cId) {
      resetarSalas();
      return;
    }

    setPlaceholderSelect(selectSala, 'Carregando turmas...', true);

    consultarAjax({ acao_ajax: 'salas', celula_id: cId })
      .then(function (data) {
        selectSala.innerHTML = '';

        var optPadrao = document.createElement('option');
        optPadrao.value = '';
        optPadrao.textContent = 'Selecione a turma...';
        selectSala.appendChild(optPadrao);

        var optTodas = document.createElement('option');
        optTodas.value = '__TODAS__';
        optTodas.textContent = 'TRAZER TODAS AS TURMAS';
        if (salaPrevia === '__TODAS__') {
          optTodas.selected = true;
        }
        selectSala.appendChild(optTodas);

        var salas = (data && data.sucesso && Array.isArray(data.salas)) ? data.salas : [];
        salas.forEach(function (sala) {
          var opt = document.createElement('option');
          opt.value = String(sala.id);
          opt.textContent = sala.gstp;
          if (salaPrevia && salaPrevia !== '__TODAS__' && String(sala.id) === String(salaPrevia)) {
            opt.selected = true;
          }
          selectSala.appendChild(opt);
        });

        selectSala.disabled = false;
      })
      .catch(function (err) {
        console.error('pontuacao - salas:', err);
        setPlaceholderSelect(selectSala, 'Erro ao carregar turmas', true);
      });
  }

  function carregarCelulas(periodoId, celulaPrevia, concursoPrevia, seriePrevia, salaPrevia) {
    var pId = parseInt(periodoId || '0', 10);
    if (!pId) {
      resetarCelula();
      resetarConcurso();
      resetarSeries();
      resetarSalas();
      return;
    }

    setPlaceholderSelect(selectCelula, 'Carregando células...', true);

    consultarAjax({ acao_ajax: 'celulas', periodo_id: pId })
      .then(function (data) {
        selectCelula.innerHTML = '';
        var optVazio = document.createElement('option');
        optVazio.value = '';

        if (!data.sucesso || !Array.isArray(data.celulas) || data.celulas.length === 0) {
          optVazio.textContent = 'Nenhuma célula para este período';
          selectCelula.appendChild(optVazio);
          selectCelula.disabled = true;
          resetarConcurso();
          resetarSeries();
          resetarSalas();
          return;
        }

        optVazio.textContent = 'Selecione a célula...';
        selectCelula.appendChild(optVazio);

        var celulaAtiva = '';
        data.celulas.forEach(function (cel) {
          var opt = document.createElement('option');
          opt.value = String(cel.id);
          opt.textContent = cel.descricao;
          if (celulaPrevia && String(cel.id) === String(celulaPrevia)) {
            opt.selected = true;
            celulaAtiva = String(cel.id);
          }
          selectCelula.appendChild(opt);
        });

        selectCelula.disabled = false;
        if (celulaAtiva !== '') {
          carregarConcursos(pId, celulaAtiva, concursoPrevia);
          carregarSeries(celulaAtiva, seriePrevia);
          carregarSalas(celulaAtiva, salaPrevia);
        } else {
          resetarConcurso();
          resetarSeries();
          resetarSalas();
        }
      })
      .catch(function (err) {
        console.error('pontuacao - celulas:', err);
        setPlaceholderSelect(selectCelula, 'Erro ao carregar células', true);
        resetarConcurso();
        resetarSeries();
        resetarSalas();
      });
  }

  selectPeriodo.addEventListener('change', function () {
    resetarConcurso();
    resetarSeries();
    resetarSalas();
    carregarCelulas(this.value, '', '', '', '');
  });

  selectCelula.addEventListener('change', function () {
    if (!this.value) {
      resetarConcurso();
      resetarSeries();
      resetarSalas();
      return;
    }
    carregarConcursos(selectPeriodo.value, this.value, '');
    carregarSeries(this.value, '');
    carregarSalas(this.value, '');
  });

  selectConcurso.addEventListener('change', function () {
    carregarDivisoes(this.value);
  });

  if (selectPeriodo.value) {
    if (selectCelula.options.length <= 1) {
      carregarCelulas(
        selectPeriodo.value,
        cfg.celulaSelecionada || '',
        cfg.concursoSelecionado || '',
        cfg.serieSelecionada || '',
        cfg.salaSelecionada || ''
      );
    } else if (selectCelula.value) {
      carregarConcursos(selectPeriodo.value, selectCelula.value, cfg.concursoSelecionado || '');
      if (selectSerie.options.length <= 1) {
        carregarSeries(selectCelula.value, cfg.serieSelecionada || '');
      }
      if (selectSala.options.length <= 2) {
        carregarSalas(selectCelula.value, cfg.salaSelecionada || '');
      }
    }
  }

  function baixarArquivo(base64, nome, mime) {
    var binario = window.atob(base64);
    var bytes = new Uint8Array(binario.length);
    for (var i = 0; i < binario.length; i++) {
      bytes[i] = binario.charCodeAt(i);
    }

    var url = URL.createObjectURL(new Blob([bytes], { type: mime }));
    var link = document.createElement('a');
    link.href = url;
    link.download = nome;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);

    setTimeout(function () {
      URL.revokeObjectURL(url);
    }, 1000);
  }

  var OPCOES_RELATORIO = [
    { valor: 'somente_nota', icone: 'ti-award', titulo: 'Somente a nota', texto: 'Nota por disciplina e nota total' },
    { valor: 'somente_pontos', icone: 'ti-target', titulo: 'Somente os pontos', texto: 'Acertos por disciplina e total de pontos' },
    { valor: 'completo', icone: 'ti-list-details', titulo: 'Nota e pontos', texto: 'Acertos e notas no mesmo relatório' }
  ];

  function criarElemento(tag, classe, texto) {
    var el = document.createElement(tag);
    if (classe) el.className = classe;
    if (texto) el.textContent = texto;
    return el;
  }

  function abrirModalRelatorio(formato, aoEscolher) {
    var focoAnterior = document.activeElement;
    var fundo = criarElemento('div', 'pt-modal-fundo');
    var modal = criarElemento('div', 'pt-modal');
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-labelledby', 'ptModalTitulo');

    var titulo = criarElemento('h3', 'pt-modal-titulo', 'Baixar ' + formato);
    titulo.id = 'ptModalTitulo';
    modal.appendChild(titulo);
    modal.appendChild(criarElemento('p', 'pt-modal-texto', 'O que você deseja incluir no relatório?'));

    function fechar() {
      document.removeEventListener('keydown', aoTeclar);
      document.body.removeChild(fundo);
      if (focoAnterior) focoAnterior.focus();
    }

    function aoTeclar(ev) {
      if (ev.key === 'Escape') {
        fechar();
        return;
      }
      if (ev.key !== 'Tab') return;
      var botoes = modal.querySelectorAll('button');
      var primeiro = botoes[0];
      var ultimo = botoes[botoes.length - 1];
      if (ev.shiftKey && document.activeElement === primeiro) {
        ev.preventDefault();
        ultimo.focus();
      } else if (!ev.shiftKey && document.activeElement === ultimo) {
        ev.preventDefault();
        primeiro.focus();
      }
    }

    OPCOES_RELATORIO.forEach(function (op) {
      var botao = criarElemento('button', 'pt-modal-opcao');
      botao.type = 'button';

      var icone = criarElemento('i', 'ti ' + op.icone);
      icone.setAttribute('aria-hidden', 'true');

      var textos = criarElemento('span', 'pt-modal-opcao-textos');
      textos.appendChild(criarElemento('strong', '', op.titulo));
      textos.appendChild(criarElemento('small', '', op.texto));

      botao.appendChild(icone);
      botao.appendChild(textos);
      botao.addEventListener('click', function () {
        fechar();
        aoEscolher(op.valor);
      });
      modal.appendChild(botao);
    });

    var cancelar = criarElemento('button', 'pt-modal-cancelar', 'Cancelar');
    cancelar.type = 'button';
    cancelar.addEventListener('click', fechar);
    modal.appendChild(cancelar);

    fundo.appendChild(modal);
    fundo.addEventListener('click', function (ev) {
      if (ev.target === fundo) fechar();
    });
    document.addEventListener('keydown', aoTeclar);
    document.body.appendChild(fundo);
    modal.querySelector('button').focus();
  }

  function submeterExportacao(nomeCampoAcao, botao, tipoExibicao) {
    var dados = new FormData(form);
    dados.append(nomeCampoAcao, '1');
    dados.append('tipo_exibicao', tipoExibicao);

    var htmlOriginal = botao.innerHTML;
    botao.disabled = true;
    botao.textContent = 'Gerando...';

    function restaurarBotao() {
      botao.disabled = false;
      botao.innerHTML = htmlOriginal;
    }

    fetch(form.getAttribute('action') || endpointAjax, {
      method: 'POST',
      body: dados,
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      cache: 'no-store',
      credentials: 'same-origin'
    })
      .then(function (r) {
        if (!r.ok) {
          throw new Error('Falha ao gerar o arquivo (HTTP ' + r.status + ').');
        }
        return r.text();
      })
      .then(extrairJson)
      .then(function (data) {
        if (!data.sucesso) {
          throw new Error(data.mensagem || 'Não foi possível gerar o arquivo.');
        }
        baixarArquivo(data.conteudo, data.nome, data.mime);
        restaurarBotao();
        mostrarToast('Sucesso!', 'Download iniciado: ' + data.nome);
      })
      .catch(function (err) {
        console.error('pontuacao - exportar:', err);
        restaurarBotao();
        avisar('error', 'Erro!', err.message);
      });
  }

  var btnExcel = document.getElementById('btnExportarExcel');
  var btnPdf = document.getElementById('btnExportarPdf');

  if (btnExcel) {
    btnExcel.addEventListener('click', function () {
      abrirModalRelatorio('Excel', function (tipo) {
        submeterExportacao('gerar_excel', btnExcel, tipo);
      });
    });
  }

  if (btnPdf) {
    btnPdf.addEventListener('click', function () {
      abrirModalRelatorio('PDF', function (tipo) {
        submeterExportacao('gerar_pdf', btnPdf, tipo);
      });
    });
  }
})();