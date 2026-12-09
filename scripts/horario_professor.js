(function () {
  'use strict';

  var modal          = document.getElementById('modalHorarioProfessor');
  var form           = document.getElementById('formHorarioProfessor');
  var botaoNovo      = document.getElementById('btnNovoHorarioProfessor');
  var formFiltro     = document.getElementById('formFiltroHorarioProfessor');
  var campoBusca     = document.getElementById('campoBuscaHorarioProfessor');
  var selectTurnoF   = document.getElementById('selectTurnoFiltroHorarioProfessor');
  var campoDiaF      = document.getElementById('campoDiaFiltroHorarioProfessor');
  var areaResultados = document.getElementById('areaResultadosHorarioProfessor');
  var formExcluir    = document.getElementById('formExcluirHorarioProfessor');
  var campoExcluirId = document.getElementById('campoExcluirHorarioProfessorId');

  if (!modal || !form || !botaoNovo) return;

  var URL_BASE         = 'blank.php?pagina=diario/horario_professor';
  var tituloTexto      = document.getElementById('modalHorarioProfessorTitulo');
  var campoAcao        = document.getElementById('campoAcaoHorarioProfessor');
  var campoId          = document.getElementById('campoIdHorarioProfessor');
  var campoCombJson    = document.getElementById('campoCombinacoesJsonHorarioProfessor');
  var campoBuscaProf   = document.getElementById('campoBuscaProfessorHorarioProfessor');
  var listaProfessores = document.getElementById('listaProfessoresHorarioProfessor');
  var selectSala       = document.getElementById('selectSalaHorarioProfessor');
  var selectTurno      = document.getElementById('selectTurnoHorarioProfessor');
  var selectSit        = document.getElementById('selectSituacaoHorarioProfessor');
  var blocoInserir     = document.getElementById('blocoInserirHorarioProfessor');
  var blocoAlterar     = document.getElementById('blocoAlterarHorarioProfessor');
  var selectPeriodo    = document.getElementById('selectPeriodoHorarioProfessor');
  var selectAulaNum    = document.getElementById('selectAulaNumHorarioProfessor');
  var selectDiaSem     = document.getElementById('selectDiaSemanaHorarioProfessor');
  var btnAddComb       = document.getElementById('btnAdicionarCombinacaoHorarioProfessor');
  var listaComb        = document.getElementById('listaCombinacoesHorarioProfessor');
  var campoAula        = document.getElementById('campoAulaHorarioProfessor');
  var campoDia         = document.getElementById('campoDiaHorarioProfessor');
  var botaoGravar      = document.getElementById('btnGravarHorarioProfessor');

  var focoAnterior     = null;
  var FUNDO_CLARO      = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST      = 2200;
  var reqAtual         = null;
  var debounceBusca    = null;
  var debounceProf     = null;
  var tokenProf        = 0;
  var tokenSalas       = 0;
  var professorId      = 0;

  /* Usuário logado é professor: pesquisa desativada, só as suas salas (vem do PHP) */
  var profFixoId       = parseInt(modal.getAttribute('data-prof-fixo-id'), 10) || 0;
  var profFixoNome     = modal.getAttribute('data-prof-fixo-nome') || '';
  var TXT_SEM_PROF     = profFixoId > 0
    ? 'Selecione a sala...'
    : 'Pesquise e selecione um professor acima...';
  var combinacoes      = [];

  var NOMES_DIA = {
    1: 'Segunda-feira', 2: 'Terça-feira', 3: 'Quarta-feira', 4: 'Quinta-feira', 5: 'Sexta-feira'
  };
  var NOMES_AULA = {
    1: '1ª Aula', 2: '2ª Aula', 3: '3ª Aula', 4: '4ª Aula', 5: '5ª Aula', 6: '6ª Aula'
  };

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
  var flashEl = document.getElementById('flashHorarioProfessorData');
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

  /* ============ Filtros: busca, turno e dia (YYYY-MM-DD) ============ */
  function valorBusca() {
    return campoBusca ? campoBusca.value.trim() : '';
  }

  function valorTurno() {
    return selectTurnoF ? selectTurnoF.value : '';
  }

  function valorDia() {
    return campoDiaF ? campoDiaF.value.trim() : '';
  }

  function construirUrlConsulta(opcoes) {
    var opts   = opcoes || {};
    var busca  = opts.busca !== undefined ? String(opts.busca).trim() : valorBusca();
    var turno  = opts.turno !== undefined ? String(opts.turno).trim() : valorTurno();
    var dia    = opts.dia   !== undefined ? String(opts.dia).trim()   : valorDia();
    var pagina = parseInt(opts.p || '1', 10);
    if (isNaN(pagina) || pagina < 1) pagina = 1;

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'diario/horario_professor');
    if (busca !== '') paramsVisiveis.set('busca', busca);
    if (turno !== '') paramsVisiveis.set('turno', turno);
    if (dia !== '')   paramsVisiveis.set('dia', dia);
    if (pagina > 1)   paramsVisiveis.set('p', String(pagina));

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax: 'blank.php?' + paramsAjax.toString()
    };
  }

  function atualizarBotaoLimpar(busca, turno, dia) {
    if (!formFiltro) return;
    var btnLimpar = formFiltro.querySelector('.alunos-limpar');
    var temFiltro = busca !== '' || turno !== '' || dia !== '';

    if (temFiltro && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = URL_BASE;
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
    var buscaAtual = opcoes && opcoes.busca !== undefined ? String(opcoes.busca).trim() : valorBusca();
    var turnoAtual = opcoes && opcoes.turno !== undefined ? String(opcoes.turno).trim() : valorTurno();
    var diaAtual   = opcoes && opcoes.dia   !== undefined ? String(opcoes.dia).trim()   : valorDia();

    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');
    atualizarBotaoLimpar(buscaAtual, turnoAtual, diaAtual);

    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState(null, '', urls.urlVisivel);
    }

    fetch(urls.urlAjax, {
      method: 'GET',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      signal: controller ? controller.signal : undefined
    })
      .then(lerRespostaJson)
      .then(function (res) {
        var data = res.data;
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
        turno: valorTurno(),
        dia: valorDia(),
        p: 1
      });
    });

    formFiltro.addEventListener('click', function (ev) {
      var linkLimpar = ev.target.closest('.alunos-limpar');
      if (!linkLimpar) return;
      ev.preventDefault();
      clearTimeout(debounceBusca);
      if (campoBusca) campoBusca.value = '';
      if (selectTurnoF) selectTurnoF.value = '';
      if (campoDiaF) campoDiaF.value = '';
      carregarResultadosSemPiscar({ busca: '', turno: '', dia: '', p: 1 });
    });
  }

  /* Trocar turno ou dia atualiza a listagem na hora */
  if (selectTurnoF) {
    selectTurnoF.addEventListener('change', function () {
      clearTimeout(debounceBusca);
      carregarResultadosSemPiscar({
        busca: valorBusca(),
        turno: selectTurnoF.value,
        dia: valorDia(),
        p: 1
      });
    });
  }

  if (campoDiaF) {
    campoDiaF.addEventListener('change', function () {
      clearTimeout(debounceBusca);
      carregarResultadosSemPiscar({
        busca: valorBusca(),
        turno: valorTurno(),
        dia: campoDiaF.value,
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
          turno: valorTurno(),
          dia: valorDia(),
          p: 1
        });
      }, 220);
    });
  }

  /* ============ Leitura segura das respostas AJAX ============ */
  /* Lê como texto e tenta converter em JSON. Se a resposta não for JSON,
     devolve um trecho limpo dela para aparecer na mensagem e no console. */
  function lerRespostaJson(resp) {
    return resp.text().then(function (txt) {
      var data = null;
      var bruto = String(txt || '');
      var ini = bruto.indexOf('<!--HP_JSON_INI-->');
      var fim = bruto.lastIndexOf('<!--HP_JSON_FIM-->');
      if (ini !== -1 && fim > ini) {
        bruto = bruto.substring(ini + 18, fim);
      }
      try {
        data = JSON.parse(bruto);
      } catch (e) {
        data = null;
      }

      var trecho = String(txt || '')
        .replace(/<[^>]+>/g, ' ')
        .replace(/\s+/g, ' ')
        .trim()
        .slice(0, 160);

      if (!data) {
        console.error('Resposta não-JSON do servidor (HTTP ' + resp.status + '):', String(txt || '').slice(0, 2000));
      }

      return { ok: resp.ok, status: resp.status, data: data, trecho: trecho };
    });
  }

  /* ============ Pesquisa de professor no modal (parte do nome) ============ */
  function mostrarMensagemProfessores(texto, classeExtra) {
    listaProfessores.innerHTML = '';
    var div = document.createElement('div');
    div.className = 'hp-prof-vazio' + (classeExtra ? ' ' + classeExtra : '');
    div.textContent = texto;
    listaProfessores.appendChild(div);
    listaProfessores.hidden = false;
  }

  function fecharListaProfessores() {
    listaProfessores.innerHTML = '';
    listaProfessores.hidden = true;
  }

  function renderizarListaProfessores(itens, mensagem) {
    listaProfessores.innerHTML = '';

    if (!itens.length) {
      mostrarMensagemProfessores(mensagem || 'Nenhum professor encontrado.');
      return;
    }

    itens.forEach(function (item) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'hp-prof-item';
      btn.setAttribute('data-id', String(item.id));
      btn.setAttribute('data-nome', item.nome);
      btn.textContent = item.nome;
      listaProfessores.appendChild(btn);
    });
    listaProfessores.hidden = false;
  }

  function pesquisarProfessores(termo) {
    if (termo.length < 2) {
      fecharListaProfessores();
      return;
    }

    var token = ++tokenProf;
    mostrarMensagemProfessores('Pesquisando...');

    fetch(URL_BASE + '&ajax_professores=1&q=' + encodeURIComponent(termo), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      cache: 'no-store',
      credentials: 'same-origin'
    })
      .then(lerRespostaJson)
      .then(function (res) {
        if (token !== tokenProf) return;
        if (campoBuscaProf.value.trim() !== termo) return;

        if (!res.data) {
          mostrarMensagemProfessores(
            'Resposta inválida do servidor (HTTP ' + res.status + '): ' + res.trecho,
            'hp-prof-erro'
          );
          return;
        }

        if (res.data.sucesso !== true) {
          mostrarMensagemProfessores(res.data.erro || 'Não foi possível pesquisar os professores.', 'hp-prof-erro');
          return;
        }

        renderizarListaProfessores(res.data.itens || [], res.data.mensagem || '');
      })
      .catch(function (err) {
        if (token !== tokenProf) return;
        console.error('Falha na pesquisa de professores:', err);
        mostrarMensagemProfessores('Erro de conexão ao pesquisar professores.', 'hp-prof-erro');
      });
  }

  /* ============ Salas/disciplinas do professor ============ */
  function carregarSalasDoProfessor(idProf, salaPreSelecionada) {
    var token = ++tokenSalas;
    selectSala.innerHTML = '';
    var carregando = document.createElement('option');
    carregando.value = '';
    carregando.textContent = 'Carregando salas...';
    selectSala.appendChild(carregando);

    fetch(URL_BASE + '&ajax_salas=1&professor_id=' + encodeURIComponent(idProf), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      cache: 'no-store',
      credentials: 'same-origin'
    })
      .then(lerRespostaJson)
      .then(function (res) {
        if (token !== tokenSalas) return;

        selectSala.innerHTML = '';

        if (!res.data || res.data.sucesso !== true) {
          var erroOpt = document.createElement('option');
          erroOpt.value = '';
          erroOpt.textContent = res.data && res.data.erro
            ? res.data.erro
            : 'Não foi possível carregar as salas';
          selectSala.appendChild(erroOpt);
          return;
        }

        var itens = res.data.itens || [];

        if (!itens.length) {
          var vazio = document.createElement('option');
          vazio.value = '';
          vazio.textContent = res.data.mensagem || 'Nenhuma sala vinculada a este professor';
          selectSala.appendChild(vazio);
          return;
        }

        var placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Selecione...';
        selectSala.appendChild(placeholder);

        itens.forEach(function (item) {
          var opt = document.createElement('option');
          opt.value = String(item.id);
          opt.textContent = item.label;
          opt.setAttribute('data-periodo', String(item.periodo_id));
          opt.setAttribute('data-turno', item.turno || '');
          selectSala.appendChild(opt);
        });

        if (salaPreSelecionada) {
          selectSala.value = String(salaPreSelecionada);
        } else if (itens.length === 1) {
          /* Só uma opção: já seleciona e preenche período e turno */
          selectSala.value = String(itens[0].id);
          selectSala.dispatchEvent(new Event('change'));
        }
      })
      .catch(function (err) {
        if (token !== tokenSalas) return;
        console.error('Falha ao carregar salas:', err);
        selectSala.innerHTML = '';
        var erroOpt = document.createElement('option');
        erroOpt.value = '';
        erroOpt.textContent = 'Erro de conexão ao carregar as salas';
        selectSala.appendChild(erroOpt);
      });
  }

  function selecionarProfessor(id, nome) {
    professorId = parseInt(id, 10);
    campoBuscaProf.value = nome;
    fecharListaProfessores();
    carregarSalasDoProfessor(professorId, null);
  }

  campoBuscaProf.addEventListener('input', function () {
    if (profFixoId > 0) return;
    clearTimeout(debounceProf);
    professorId = 0;
    selectSala.innerHTML = '<option value="">' + TXT_SEM_PROF + '</option>';
    var termo = campoBuscaProf.value.trim();
    debounceProf = setTimeout(function () {
      pesquisarProfessores(termo);
    }, 250);
  });

  /* Enter no campo de professor não deve enviar o formulário */
  campoBuscaProf.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter') {
      ev.preventDefault();
    }
  });

  listaProfessores.addEventListener('click', function (ev) {
    var btn = ev.target.closest('button[data-id]');
    if (!btn) return;
    selecionarProfessor(btn.getAttribute('data-id'), btn.getAttribute('data-nome'));
  });

  /* Clique fora fecha a lista de professores */
  document.addEventListener('mousedown', function (ev) {
    if (!listaProfessores.hidden && !ev.target.closest('.hp-prof-wrap')) {
      fecharListaProfessores();
    }
  });

  /* Ao escolher a sala/disciplina, preenche período e turno (se vazio) */
  selectSala.addEventListener('change', function () {
    var opt = selectSala.options[selectSala.selectedIndex];
    if (!opt || !opt.value) return;

    var periodo = opt.getAttribute('data-periodo');
    if (periodo && selectPeriodo) {
      selectPeriodo.value = periodo;
    }

    var turnoSala = opt.getAttribute('data-turno');
    if (turnoSala && !selectTurno.value) {
      selectTurno.value = turnoSala;
    }
  });

  /* ============ Lista de combinações (aula + dia da semana) ============ */
  function renderizarCombinacoes() {
    listaComb.innerHTML = '';

    if (combinacoes.length === 0) {
      var vazio = document.createElement('span');
      vazio.className = 'hp-vazio';
      vazio.textContent = 'Nenhuma aula adicionada ainda.';
      listaComb.appendChild(vazio);
    } else {
      combinacoes.forEach(function (item, indice) {
        var chip = document.createElement('span');
        chip.className = 'hp-chip';
        chip.appendChild(document.createTextNode(NOMES_DIA[item.dia_semana] + ' · ' + NOMES_AULA[item.aula_numero]));

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.setAttribute('aria-label', 'Remover combinação');
        btn.setAttribute('data-indice', String(indice));
        btn.textContent = '×';

        chip.appendChild(btn);
        listaComb.appendChild(chip);
      });
    }

    campoCombJson.value = JSON.stringify(combinacoes);
  }

  function adicionarCombinacao() {
    var diaSemana = parseInt(selectDiaSem.value, 10);
    var aulaNum   = parseInt(selectAulaNum.value, 10);

    if (isNaN(aulaNum) || isNaN(diaSemana)) {
      avisar('warning', 'Atenção!', 'Selecione a aula e o dia da semana antes de adicionar.');
      return;
    }

    var duplicada = combinacoes.some(function (c) {
      return c.dia_semana === diaSemana && c.aula_numero === aulaNum;
    });
    if (duplicada) {
      avisar('warning', 'Atenção!', 'Esta combinação de dia e aula já foi adicionada.');
      return;
    }

    combinacoes.push({ dia_semana: diaSemana, aula_numero: aulaNum });
    combinacoes.sort(function (a, b) {
      return a.dia_semana - b.dia_semana || a.aula_numero - b.aula_numero;
    });

    selectAulaNum.value = '';
    selectDiaSem.value  = '';
    renderizarCombinacoes();
  }

  if (btnAddComb) {
    btnAddComb.addEventListener('click', adicionarCombinacao);
  }

  if (listaComb) {
    listaComb.addEventListener('click', function (ev) {
      var btn = ev.target.closest('button[data-indice]');
      if (!btn) return;
      combinacoes.splice(parseInt(btn.getAttribute('data-indice'), 10), 1);
      renderizarCombinacoes();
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
    fecharListaProfessores();
    if (focoAnterior && typeof focoAnterior.focus === 'function') {
      focoAnterior.focus();
    }
  }

  function abrirCadastro(dados, origem) {
    var alterando = !!dados;

    form.reset();
    combinacoes = [];
    renderizarCombinacoes();
    fecharListaProfessores();
    professorId = 0;
    selectSala.innerHTML = '<option value="">' + TXT_SEM_PROF + '</option>';

    /* Professor logado: campo travado; demais usuários: pesquisa liberada */
    campoBuscaProf.readOnly = profFixoId > 0;

    campoAcao.value         = alterando ? 'alterar' : 'inserir_periodo';
    campoId.value           = alterando ? dados.id : '0';
    tituloTexto.textContent = alterando ? 'Alterar horário' : 'Novo horário';

    blocoInserir.hidden = alterando;
    blocoAlterar.hidden = !alterando;

    if (alterando) {
      campoBuscaProf.value = dados.professor_nome || '';
      professorId = parseInt(dados.professor_id, 10) || 0;
      if (professorId > 0) {
        carregarSalasDoProfessor(professorId, dados.sdp_id);
      }
      selectTurno.value = dados.turno || '';
      selectSit.value   = dados.situacao || 'Ativo';
      campoAula.value   = dados.aula || '';
      campoDia.value    = dados.dia || '';
    } else {
      selectTurno.value = valorTurno() || '';
      selectSit.value   = 'Ativo';

      if (profFixoId > 0) {
        /* Professor logado: já preenche o nome e as suas salas no dropdown */
        campoBuscaProf.value = profFixoNome;
        professorId = profFixoId;
        carregarSalasDoProfessor(profFixoId, null);
      } else {
        campoBuscaProf.value = '';
      }
    }

    abrirModal(origem);
    if (profFixoId > 0) {
      selectSala.focus();
    } else {
      campoBuscaProf.focus();
    }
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
            id:             botao.dataset.id,
            sdp_id:         botao.dataset.sdp_id,
            professor_id:   botao.dataset.professor_id,
            professor_nome: botao.dataset.professor_nome,
            aula:           botao.dataset.aula,
            turno:          botao.dataset.turno,
            dia:            botao.dataset.dia,
            situacao:       botao.dataset.situacao
          }, botao);
        } else if (botao.dataset.acao === 'excluir') {
          var id    = botao.dataset.id;
          var label = botao.dataset.descricao || ('Registro #' + id);

          confirmar('Tem certeza?', 'O horário "' + label + '" será excluído permanentemente.').then(function (ok) {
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
            turno: valorTurno(),
            dia: valorDia(),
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
  function validarBase() {
    var salaId   = selectSala.value.trim();
    var turno    = selectTurno.value.trim();
    var situacao = selectSit.value.trim();

    if (professorId <= 0) {
      return { campo: campoBuscaProf, msg: 'Pesquise e selecione o professor.' };
    }
    if (salaId === '' || parseInt(salaId, 10) <= 0) {
      return { campo: selectSala, msg: 'Selecione a sala do professor.' };
    }
    if (turno === '') {
      return { campo: selectTurno, msg: 'Selecione o turno do horário.' };
    }
    if (situacao === '') {
      return { campo: selectSit, msg: 'Selecione a situação do horário.' };
    }
    return null;
  }

  form.addEventListener('submit', function (ev) {
    var erro = validarBase();

    if (!erro && campoAcao.value === 'inserir_periodo') {
      if (selectPeriodo.value.trim() === '') {
        erro = { campo: selectPeriodo, msg: 'Selecione o período letivo.' };
      } else if (combinacoes.length === 0) {
        erro = { campo: selectAulaNum, msg: 'Adicione ao menos uma aula com seu dia da semana.' };
      }
    }

    if (!erro && campoAcao.value === 'alterar') {
      var aula = campoAula.value.trim();
      var dia  = campoDia.value.trim();

      if (aula === '') {
        erro = { campo: campoAula, msg: 'Informe a aula do horário.' };
      } else if (aula.length > 30) {
        erro = { campo: campoAula, msg: 'O campo aula deve ter no máximo 30 caracteres.' };
      } else if (!/^\d{4}-\d{2}-\d{2}$/.test(dia)) {
        erro = { campo: campoDia, msg: 'Informe uma data válida para o dia do horário.' };
      }
    }

    if (erro) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', erro.msg).then(function () {
        erro.campo.focus();
      });
      return;
    }

    botaoGravar.disabled = true;
    botaoGravar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Gravar...';
  });
})();