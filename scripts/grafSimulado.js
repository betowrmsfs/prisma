/* ==========================================================================
   PRISMA - Scripts do Gráfico de Notas do Simulado
   Caminho: /prisma/scripts/grafSimulado.js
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
  var gradeDivisoes = null;
  var selectDisciplina = document.getElementById('selectDisciplinaId');

  if (!form || !selectPeriodo || !selectCelula || !selectConcurso || !selectSerie || !selectSala || !selectDisciplina) {
    return;
  }

  var cfg = window.__PONTUACAO_CONFIG__ || {};
  var endpointAjax = cfg.endpointAjax || 'blank.php?pagina=simulados/grafSimulado';
  var disciplinaAtiva = selectDisciplina.value || cfg.disciplinaSelecionada || '';

  selectDisciplina.addEventListener('change', function () {
    disciplinaAtiva = this.value || '';
  });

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

  function resetarConcurso() {
    selectConcurso.innerHTML = '<option value="">Selecione primeiro a célula...</option>';
    selectConcurso.disabled = true;
    renderizarDivisoes([], '');
  }

  function resetarSeries() {
    selectSerie.innerHTML = '<option value="">Selecione primeiro a célula...</option>';
    selectSerie.disabled = true;
  }

  function resetarSalas() {
    selectSala.innerHTML = '<option value="">Selecione primeiro a célula...</option>';
    selectSala.disabled = true;
  }

  function formatarValor(num) {
    return Number(num || 0).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 2 });
  }

  // Preenche o dropdown de disciplinas com as divisões do concurso sem perder a seleção
  function renderizarDivisoes(divisoes, disciplinaPrevia) {
    var alvo = (typeof disciplinaPrevia === 'string' && disciplinaPrevia !== '')
      ? disciplinaPrevia
      : (selectDisciplina.value || disciplinaAtiva || '');

    var codigos = [];
    (divisoes || []).forEach(function (d) {
      if (d && d.codigo && codigos.indexOf(d.codigo) === -1) {
        codigos.push(d.codigo);
      }
    });

    if (codigos.length === 0 && selectDisciplina.options.length > 1) {
      for (var i = 0; i < selectDisciplina.options.length; i++) {
        var valOpt = selectDisciplina.options[i].value;
        if (valOpt && valOpt !== '__media__' && codigos.indexOf(valOpt) === -1) {
          codigos.push(valOpt);
        }
      }
    }

    selectDisciplina.innerHTML = '';
    var vazio = new Option(codigos.length ? 'Selecione a disciplina...' : 'Selecione primeiro o concurso...', '');
    selectDisciplina.add(vazio);

    if (codigos.length) {
      var optMedia = new Option('Média Geral', '__media__');
      if (alvo === '__media__') {
        optMedia.selected = true;
      }
      selectDisciplina.add(optMedia);
    }

    codigos.forEach(function (c) {
      var opt = new Option(c, c);
      if (alvo === c) {
        opt.selected = true;
      }
      selectDisciplina.add(opt);
    });

    selectDisciplina.disabled = codigos.length === 0;
    if (alvo !== '') {
      selectDisciplina.value = alvo;
      disciplinaAtiva = selectDisciplina.value || alvo;
    }
  }

  function carregarDivisoes(concursoId, disciplinaPrevia) {
    var idNum = parseInt(concursoId || '0', 10);
    if (!idNum) {
      renderizarDivisoes([], disciplinaPrevia);
      return;
    }

    if (gradeDivisoes) {
      gradeDivisoes.innerHTML = '<p class="card-note">Carregando divisões da prova...</p>';
    }

    consultarAjax({ acao_ajax: 'divisoes', concurso_id: idNum })
      .then(function (data) {
        if (!data.sucesso) {
          renderizarDivisoes([], disciplinaPrevia);
          return;
        }
        renderizarDivisoes(data.divisoes || [], disciplinaPrevia);
      })
      .catch(function (err) {
        console.error('grafSimulado - divisoes:', err);
        renderizarDivisoes([], disciplinaPrevia);
      });
  }

  function carregarConcursos(periodoId, celulaId, concursoPrevio, disciplinaPrevia) {
    var pId = parseInt(periodoId || '0', 10);
    var cId = parseInt(celulaId || '0', 10);
    if (!pId || !cId) {
      resetarConcurso();
      return;
    }

    selectConcurso.innerHTML = '<option value="">Carregando concursos...</option>';
    selectConcurso.disabled = true;

    consultarAjax({ acao_ajax: 'concursos', periodo_id: pId, celula_id: cId })
      .then(function (data) {
        selectConcurso.innerHTML = '';
        var optVazio = document.createElement('option');
        optVazio.value = '';
        if (!data.sucesso || !Array.isArray(data.concursos) || data.concursos.length === 0) {
          optVazio.textContent = 'Nenhum concurso encontrado';
          selectConcurso.appendChild(optVazio);
          renderizarDivisoes([], '');
          return;
        }

        optVazio.textContent = 'Selecione o concurso...';
        selectConcurso.appendChild(optVazio);

        var selecionadoId = '';
        data.concursos.forEach(function (co) {
          var opt = document.createElement('option');
          opt.value = String(co.id);
          opt.textContent = (co.rotulo || co.descricao || ('Concurso #' + co.id)) + ' (#' + co.id + ')';
          if (concursoPrevio && String(co.id) === String(concursoPrevio)) {
            opt.selected = true;
            selecionadoId = String(co.id);
          }
          selectConcurso.appendChild(opt);
        });

        selectConcurso.disabled = false;
        if (selecionadoId !== '') {
          carregarDivisoes(selecionadoId, disciplinaPrevia);
        } else {
          renderizarDivisoes([], disciplinaPrevia);
        }
      })
      .catch(function (err) {
        console.error('grafSimulado - concursos:', err);
        selectConcurso.innerHTML = '<option value="">Erro ao carregar concursos</option>';
        renderizarDivisoes([], disciplinaPrevia);
      });
  }

  function carregarSeries(celulaId, seriePrevia) {
    var cId = parseInt(celulaId || '0', 10);
    if (!cId) {
      resetarSeries();
      return;
    }

    selectSerie.innerHTML = '<option value="">Carregando séries...</option>';
    selectSerie.disabled = true;

    consultarAjax({ acao_ajax: 'series', celula_id: cId })
      .then(function (data) {
        selectSerie.innerHTML = '';

        var optPadrao = document.createElement('option');
        optPadrao.value = '';
        optPadrao.textContent = 'Todas as séries da célula...';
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
        console.error('grafSimulado - series:', err);
        selectSerie.innerHTML = '<option value="">Erro ao carregar séries</option>';
      });
  }

  function carregarSalas(celulaId, salaPrevia) {
    var cId = parseInt(celulaId || '0', 10);
    if (!cId) {
      resetarSalas();
      return;
    }

    selectSala.innerHTML = '<option value="">Carregando salas...</option>';
    selectSala.disabled = true;

    consultarAjax({ acao_ajax: 'salas', celula_id: cId })
      .then(function (data) {
        selectSala.innerHTML = '';

        var optPadrao = document.createElement('option');
        optPadrao.value = '';
        optPadrao.textContent = 'Selecione a sala...';
        selectSala.appendChild(optPadrao);

        var optTodas = document.createElement('option');
        optTodas.value = '__TODAS__';
        optTodas.textContent = 'TODAS AS SALAS';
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
        if (salaPrevia && salaPrevia !== '__TODAS__') {
          selectSala.value = String(salaPrevia);
        }
      })
      .catch(function (err) {
        console.error('grafSimulado - salas:', err);
        selectSala.innerHTML = '<option value="">Erro ao carregar salas</option>';
      });
  }

  function carregarCelulas(periodoId, celulaPrevia, concursoPrevia, seriePrevia, salaPrevia, disciplinaPrevia) {
    var pId = parseInt(periodoId || '0', 10);
    if (!pId) {
      selectCelula.innerHTML = '<option value="">Selecione primeiro o período...</option>';
      selectCelula.disabled = true;
      resetarConcurso();
      resetarSeries();
      resetarSalas();
      return;
    }

    selectCelula.innerHTML = '<option value="">Carregando células...</option>';
    selectCelula.disabled = true;

    consultarAjax({ acao_ajax: 'celulas', periodo_id: pId })
      .then(function (data) {
        selectCelula.innerHTML = '';
        var optVazio = document.createElement('option');
        optVazio.value = '';

        if (!data.sucesso || !Array.isArray(data.celulas) || data.celulas.length === 0) {
          optVazio.textContent = 'Nenhuma célula encontrada para este período';
          selectCelula.appendChild(optVazio);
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
          carregarConcursos(pId, celulaAtiva, concursoPrevia, disciplinaPrevia);
          carregarSeries(celulaAtiva, seriePrevia);
          carregarSalas(celulaAtiva, salaPrevia);
        } else {
          resetarConcurso();
          resetarSeries();
          resetarSalas();
        }
      })
      .catch(function (err) {
        console.error('grafSimulado - celulas:', err);
        selectCelula.innerHTML = '<option value="">Erro ao carregar células</option>';
        resetarConcurso();
        resetarSeries();
        resetarSalas();
      });
  }

  selectPeriodo.addEventListener('change', function () {
    disciplinaAtiva = '';
    resetarConcurso();
    resetarSeries();
    resetarSalas();
    carregarCelulas(this.value, '', '', '', '', '');
  });

  selectCelula.addEventListener('change', function () {
    disciplinaAtiva = '';
    carregarConcursos(selectPeriodo.value, this.value, '', '');
    carregarSeries(this.value, '');
    carregarSalas(this.value, '');
  });

  selectConcurso.addEventListener('change', function () {
    carregarDivisoes(this.value, selectDisciplina.value || disciplinaAtiva);
  });

  if (selectPeriodo.value) {
    if (selectCelula.options.length <= 1) {
      carregarCelulas(
        selectPeriodo.value,
        cfg.celulaSelecionada || '',
        cfg.concursoSelecionado || '',
        cfg.serieSelecionada || '',
        cfg.salaSelecionada || '',
        disciplinaAtiva
      );
    } else if (selectCelula.value) {
      carregarConcursos(selectPeriodo.value, selectCelula.value, cfg.concursoSelecionado || '', disciplinaAtiva);
      if (selectSerie.options.length <= 1) {
        carregarSeries(selectCelula.value, cfg.serieSelecionada || '');
      }
      if (selectSala.options.length <= 2) {
        carregarSalas(selectCelula.value, cfg.salaSelecionada || '');
      }
    }
  } else if (selectConcurso.value && selectDisciplina.options.length > 1) {
    renderizarDivisoes([], disciplinaAtiva);
  }

  function criar(classe, texto) {
    var el = document.createElement('div');
    el.className = classe;
    if (texto !== undefined) el.textContent = texto;
    return el;
  }

  function desenharGrafico() {
    var alvo = document.getElementById('graficoNotas');
    if (!alvo) return;

    var dados = cfg.dados || [];
    if (!dados.length) {
      alvo.appendChild(criar('card-note', 'Nenhum registro encontrado para os filtros selecionados.'));
      return;
    }

    // Ordem alfabética pelo nome (respeita acentos); nomes iguais, pelo RA
    dados = dados.slice().sort(function (a, b) {
      return String(a.nome).localeCompare(String(b.nome), 'pt-BR', { sensitivity: 'base' }) ||
        String(a.ra).localeCompare(String(b.ra), 'pt-BR', { numeric: true });
    });

    var ehMediaGeral = cfg.disciplinaSelecionada === '__media__';
    var maximo = Number(cfg.notaMaxima) || Math.max.apply(null, dados.map(function (d) { return d.nota; })) || 1;

    // Média do gráfico = soma das notas exibidas / número de alunos
    var soma = dados.reduce(function (total, d) { return total + Number(d.nota); }, 0);
    var media = soma / dados.length;
    var todasAsSalas = cfg.salaSelecionada === '__TODAS__';
    var salaFiltrada = Boolean(cfg.salaSelecionada && !todasAsSalas);
    var rotuloMedia = salaFiltrada ? 'Média da sala' : 'Média das salas';
    var posicaoMedia = Math.min(100, Math.max(0, media / maximo * 100)) + '%';

    // Compara com 2 casas decimais, as mesmas exibidas na tela: 1 acima, 0 na média, -1 abaixo
    function situacao(nota) {
      var diferenca = Math.round(nota * 100) - Math.round(media * 100);
      return diferenca > 0 ? 1 : (diferenca < 0 ? -1 : 0);
    }

    // Escala de notas (repetida no topo e no fim da lista)
    function criarEscala() {
      var escala = criar('grafico-escala');
      var guia = criar('grafico-guia');
      [0, 0.25, 0.5, 0.75, 1].forEach(function (f) {
        var marca = criar('grafico-marca', formatarValor(maximo * f));
        marca.style.left = (f * 100) + '%';
        guia.appendChild(marca);
      });
      escala.appendChild(guia);
      return escala;
    }

    // Valor da média nas pontas da linha
    function criarPontaMedia() {
      var ponta = criar('grafico-ponta');
      var guia = criar('grafico-guia');
      var etiqueta = criar('grafico-media-valor', formatarValor(media));
      etiqueta.style.left = posicaoMedia;
      etiqueta.title = rotuloMedia + ': ' + formatarValor(media);
      guia.appendChild(etiqueta);
      ponta.appendChild(guia);
      return ponta;
    }

    // Quando TODAS AS SALAS está selecionado, classifica todos juntos em um ranking único geral;
    // quando uma sala específica está selecionada, classifica dentro dessa sala.
    var posicoes = todasAsSalas ? classificarGeral(dados) : classificarPorSala(dados);
    var mostrarSalaNoRotulo = !todasAsSalas && Object.keys(posicoes).length > 1;

    var corpo = criar('grafico-corpo');

    dados.forEach(function (d) {
      var notaChave = Math.round(d.nota * 100);
      var lugar = todasAsSalas ? posicoes[notaChave] : posicoes[d.sala][notaChave];
      var classificacao = lugar + 'º lugar';
      var classePodio = (lugar === 1 || lugar === 2 || lugar === 3) ? (' podio-' + lugar) : '';
      var rotuloNota = ehMediaGeral ? 'Média' : 'Nota';
      var extraDisciplinas = ehMediaGeral && d.qtdDisciplinas ? (' · ' + d.qtdDisciplinas + ' disc.') : '';
      var sufixoRank = todasAsSalas ? ' (geral)' : (mostrarSalaNoRotulo ? ' (' + d.sala + ')' : '');
      var descricao = 'RA ' + d.ra + ' · ' + d.nome + ' · ' + classificacao + sufixoRank + ' · ' +
        rotuloNota + ' ' + formatarValor(d.nota) + extraDisciplinas + ' · ' + d.acertos + '/' + cfg.totalQuestoes + ' acertos';

      var linhaAluno = criar('grafico-linha' + (situacao(d.nota) > 0 ? ' acima' : '') + classePodio);
      linhaAluno.title = descricao;
      linhaAluno.setAttribute('role', 'img');
      linhaAluno.setAttribute('aria-label', descricao);

      var rotulo = criar('grafico-rotulo');
      rotulo.appendChild(criar('grafico-ra', d.ra));
      rotulo.appendChild(criar('grafico-nome', String(d.nome || '').trim().split(/\s+/)[0]));

      // Em "TODAS AS SALAS", exibe a posição geral única entre todos os alunos; em sala única, exibe a posição na sala
      rotulo.appendChild(criar('grafico-posicao', classificacao + (mostrarSalaNoRotulo ? ' · ' + d.sala : '')));

      var trilho = criar('grafico-trilho');
      var barra = criar('grafico-barra');
      barra.style.width = Math.min(100, Math.max(0, d.nota / maximo * 100)) + '%';
      trilho.appendChild(barra);

      linhaAluno.appendChild(rotulo);
      linhaAluno.appendChild(trilho);
      linhaAluno.appendChild(criar('grafico-valor', formatarValor(d.nota)));
      corpo.appendChild(linhaAluno);
    });

    var guiaLinha = criar('grafico-guia grafico-guia-media');
    var linhaMedia = criar('grafico-media-linha');
    linhaMedia.style.left = posicaoMedia;
    guiaLinha.appendChild(linhaMedia);
    corpo.appendChild(guiaLinha);

    var plot = criar('grafico-plot');
    plot.appendChild(criarEscala());
    plot.appendChild(criarPontaMedia());
    plot.appendChild(corpo);
    plot.appendChild(criarPontaMedia());
    plot.appendChild(criarEscala());

    alvo.appendChild(plot);
    alvo.appendChild(montarResumo(dados, situacao, rotuloMedia, media));

    var legenda = criar('grafico-legenda', rotuloMedia + ': ' + formatarValor(media) +
      ' · Barras claras: acima da média · Barras fortes: na média ou abaixo · Destaque: 1º, 2º e 3º lugares');
    alvo.parentNode.insertBefore(legenda, alvo);
  }

  // Classificação geral única entre todos os alunos (independentemente da sala):
  // maior nota/média = 1º lugar, segunda maior = 2º lugar, terceira maior = 3º lugar (notas iguais empatam)
  function classificarGeral(dados) {
    var notasUnicas = [];
    dados.forEach(function (d) {
      var nota = Math.round(d.nota * 100);
      if (notasUnicas.indexOf(nota) === -1) notasUnicas.push(nota);
    });

    var ranking = {};
    notasUnicas
      .sort(function (a, b) { return b - a; })
      .forEach(function (nota, i) { ranking[nota] = i + 1; });
    return ranking;
  }

  // Posição dentro de cada sala: notas iguais repetem o lugar e a seguinte é a próxima (1º, 2º, 2º, 3º)
  // Retorna { sala: { notaEmCentesimos: posição } }
  function classificarPorSala(dados) {
    var salas = Object.create(null);
    dados.forEach(function (d) {
      var notas = salas[d.sala] || (salas[d.sala] = []);
      var nota = Math.round(d.nota * 100);
      if (notas.indexOf(nota) === -1) notas.push(nota);
    });

    var posicoes = Object.create(null);
    Object.keys(salas).forEach(function (sala) {
      posicoes[sala] = {};
      salas[sala]
        .sort(function (a, b) { return b - a; })
        .forEach(function (nota, i) { posicoes[sala][nota] = i + 1; });
    });
    return posicoes;
  }

  // Percentuais com 1 casa que sempre somam 100% (método das maiores sobras)
  function percentuais(quantidades, total) {
    var exatos = quantidades.map(function (q) { return q * 1000 / total; });
    var partes = exatos.map(Math.floor);
    var falta = 1000 - partes.reduce(function (a, b) { return a + b; }, 0);

    exatos
      .map(function (v, i) { return { i: i, sobra: v - partes[i] }; })
      .sort(function (a, b) { return b.sobra - a.sobra; })
      .slice(0, falta)
      .forEach(function (item) { partes[item.i]++; });

    return partes.map(function (p) {
      return (p / 10).toLocaleString('pt-BR', { minimumFractionDigits: 1 }) + '%';
    });
  }

  function montarResumo(dados, situacao, rotuloMedia, media) {
    var grupos = [
      { chave: 1, classe: 'acima', titulo: 'Acima da média' },
      { chave: 0, classe: 'na-media', titulo: 'Exatamente na média' },
      { chave: -1, classe: 'abaixo', titulo: 'Abaixo da média' }
    ];
    var quantidades = grupos.map(function (g) {
      return dados.filter(function (d) { return situacao(d.nota) === g.chave; }).length;
    });
    var textos = percentuais(quantidades, dados.length);

    var card = criar('grafico-resumo');
    card.appendChild(criar('resumo-titulo', rotuloMedia));
    card.appendChild(criar('resumo-media', formatarValor(media)));

    grupos.forEach(function (g, i) {
      var item = criar('resumo-item ' + g.classe);
      item.appendChild(criar('resumo-rotulo', g.titulo));
      item.appendChild(criar('resumo-percentual', textos[i]));
      item.appendChild(criar('resumo-quantidade', quantidades[i] + ' de ' + dados.length + ' aluno(s)'));
      card.appendChild(item);
    });

    return card;
  }

  desenharGrafico();
})();
