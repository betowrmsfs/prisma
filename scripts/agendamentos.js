/**
 * PRISMA - Scripts de Agendamentos
 * Caminho: /prisma/scripts/agendamentos.js
 */
(function () {
  'use strict';

  var configEl       = document.getElementById('configAgendamentosData');
  var modal          = document.getElementById('modalAgendamento');
  var form           = document.getElementById('formAgendamento');
  var botaoNovo      = document.getElementById('btnNovoAgendamento');
  var containerLista = document.getElementById('containerListagemAgendamentos');
  var formFiltros    = document.getElementById('formFiltrosAgendamento');
  var formExcluir    = document.getElementById('formExcluirAgendamento');
  var campoExcluirId = document.getElementById('campoExcluirAgendamentoId');

  if (!configEl || !modal || !form || !botaoNovo || !containerLista) return;

  var config = {};
  try {
    config = JSON.parse(configEl.textContent || '{}');
  } catch (e) {
    config = {};
  }

  var tituloTexto       = document.getElementById('modalAgendamentoTitulo');
  var campoAcao         = document.getElementById('campoAcaoAgendamento');
  var campoId           = document.getElementById('campoIdAgendamento');
  var campoRecurso      = document.getElementById('campoRecursoAgendamento');
  var radiosTurno       = form.querySelectorAll('input[name="turno"]');
  var campoData         = document.getElementById('campoDataAgendamento');
  var grupoAulas        = document.getElementById('grupoAulasAgendamento');
  var blocoAdicionarDia = document.getElementById('blocoAdicionarDia');
  var btnAdicionarDia   = document.getElementById('btnAdicionarDia');
  var contadorDias      = document.getElementById('contadorDias');
  var blocoListaDias    = document.getElementById('blocoListaDias');
  var listaDias         = document.getElementById('listaDiasAgendamento');
  var campoDiasJson     = document.getElementById('campoDiasJson');
  var campoPrograma     = document.getElementById('campoProgramaAgendamento');
  var campoLink         = document.getElementById('campoLinkAgendamento');
  var campoObs          = document.getElementById('campoObservacaoAgendamento');
  var botaoGravar       = document.getElementById('btnGravarAgendamento');

  var filtroBusca       = document.getElementById('filtroBuscaAgendamento');
  var filtroData        = document.getElementById('filtroDataAgendamento');
  var filtroTurno       = document.getElementById('filtroTurnoAgendamento');
  var btnLimparFiltros  = document.getElementById('btnLimparFiltrosAgendamento');

  var LINK_PADRAO      = config.linkPadrao || 'Sem link específico';
  var HOJE             = config.hoje || '';
  var MAX_DIAS         = parseInt(config.maxDias, 10) || 5;
  var ENDPOINT_AJAX    = config.endpointAjax || 'paginas/agendamentos/agendamentos.php';
  var aulasDisponiveis = Array.isArray(config.aulas) ? config.aulas : [];
  var ocupacoes        = config.ocupacoes || {};

  var dias        = [];      // dias adicionados: [{data, turno, aulas:[{id, ordem, inicio, termino}]}]
  var modoEdicao  = false;   // true quando está alterando um agendamento existente
  var paginaAtual = parseInt(config.paginaAtual, 10) || 1;
  var abortFiltro = null;
  var timerBusca  = null;

  var focoAnterior = null;
  var FUNDO_CLARO  = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST  = 2400;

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
    div.textContent = texto;
    return div.innerHTML;
  }

  function valorRadio(lista) {
    for (var i = 0; i < lista.length; i++) {
      if (lista[i].checked) return lista[i].value;
    }
    return '';
  }

  function definirRadio(lista, valor) {
    for (var i = 0; i < lista.length; i++) {
      lista[i].checked = String(lista[i].value) === String(valor);
    }
  }

  function limparRadio(lista) {
    for (var i = 0; i < lista.length; i++) {
      lista[i].checked = false;
    }
  }

  function dataBr(iso) {
    var p = String(iso).split('-');
    return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : iso;
  }

  function aulaPorId(id) {
    for (var i = 0; i < aulasDisponiveis.length; i++) {
      if (String(aulasDisponiveis[i].id) === String(id)) return aulasDisponiveis[i];
    }
    return null;
  }

  function diaPorData(data) {
    for (var i = 0; i < dias.length; i++) {
      if (dias[i].data === data) return i;
    }
    return -1;
  }

  /* Lista de ids das aulas marcadas no seletor */
  function aulasMarcadas() {
    var marcadas = [];
    var checks = grupoAulas.querySelectorAll('input[type="checkbox"]');
    for (var i = 0; i < checks.length; i++) {
      if (checks[i].checked) marcadas.push(checks[i].value);
    }
    return marcadas;
  }

  /* ============ Aulas disponíveis conforme turno e data ============ */
  function aulasLivres(turno, data, idEditando) {
    var ocupadas = {};
    (ocupacoes[data] || []).forEach(function (o) {
      if (o.id !== idEditando) {
        ocupadas[o.aula_id] = true;
      }
    });
    return aulasDisponiveis.filter(function (a) {
      return a.turno === turno && !ocupadas[a.id];
    });
  }

  function mensagemAulas(texto) {
    grupoAulas.innerHTML = '';
    var aviso = document.createElement('span');
    aviso.className = 'agd-vazio-aulas';
    aviso.textContent = texto;
    grupoAulas.appendChild(aviso);
  }

  /* Habilita o botão "Adicionar dia" somente quando o seletor está completo e válido */
  function atualizarBotaoAdicionar() {
    if (modoEdicao) return;

    var turno          = valorRadio(radiosTurno);
    var data           = campoData.value;
    var limiteAtingido = dias.length >= MAX_DIAS;
    var pode           = !!turno && !!data && aulasMarcadas().length > 0
                         && diaPorData(data) === -1 && !limiteAtingido;

    btnAdicionarDia.disabled = !pode;

    if (limiteAtingido) {
      contadorDias.textContent = 'Limite de ' + MAX_DIAS + ' dias atingido';
    } else {
      contadorDias.textContent = dias.length + ' de ' + MAX_DIAS + ' dias na lista';
    }
  }

  function atualizarAulas(preMarcadas) {
    var turno  = valorRadio(radiosTurno);
    var data   = campoData.value;
    var idEd   = parseInt(campoId.value, 10) || 0;
    var marcar = (preMarcadas || []).map(String);

    if (!turno || !data) {
      mensagemAulas('Selecione a data e o turno para ver as aulas disponíveis.');
      atualizarBotaoAdicionar();
      return;
    }

    if (!modoEdicao && diaPorData(data) !== -1) {
      mensagemAulas('Este dia já está na lista. Remova-o da lista para escolher outras aulas.');
      atualizarBotaoAdicionar();
      return;
    }

    var livres = aulasLivres(turno, data, idEd);
    if (livres.length === 0) {
      mensagemAulas('Não há aulas disponíveis neste turno para a data escolhida.');
      atualizarBotaoAdicionar();
      return;
    }

    grupoAulas.innerHTML = '';
    livres.forEach(function (a) {
      var label = document.createElement('label');
      label.className = 'agd-opcao';

      var input = document.createElement('input');
      input.type = 'checkbox';
      if (modoEdicao) {
        input.name = 'aula_id[]';
      }
      input.value = a.id;
      if (marcar.indexOf(String(a.id)) !== -1) input.checked = true;
      input.addEventListener('change', atualizarBotaoAdicionar);

      var span = document.createElement('span');
      span.textContent = 'Aula ' + a.ordem + ' · ' + a.inicio + ' – ' + a.termino;

      label.appendChild(input);
      label.appendChild(span);
      grupoAulas.appendChild(label);
    });

    atualizarBotaoAdicionar();
  }

  /* ============ Lista de dias adicionados ============ */
  function renderDias() {
    listaDias.innerHTML = '';

    if (dias.length === 0) {
      var vazio = document.createElement('span');
      vazio.className = 'agd-vazio-aulas';
      vazio.textContent = 'Nenhum dia adicionado ainda. Escolha a data, o turno e as aulas e clique em "Adicionar dia".';
      listaDias.appendChild(vazio);
    }

    dias.forEach(function (d, idx) {
      var item = document.createElement('div');
      item.className = 'agd-dia-item';

      var info = document.createElement('div');
      info.className = 'agd-dia-info';

      var titulo = document.createElement('strong');
      titulo.textContent = dataBr(d.data) + ' · ' + d.turno;

      var detalhe = document.createElement('span');
      detalhe.textContent = d.aulas.map(function (a) {
        return 'Aula ' + a.ordem + ' (' + a.inicio + ' – ' + a.termino + ')';
      }).join(' · ');

      info.appendChild(titulo);
      info.appendChild(document.createElement('br'));
      info.appendChild(detalhe);

      var botao = document.createElement('button');
      botao.type = 'button';
      botao.className = 'agd-dia-remover';
      botao.setAttribute('data-index', String(idx));
      botao.setAttribute('aria-label', 'Remover dia da lista');
      botao.title = 'Remover dia da lista';
      botao.innerHTML = '<i class="ti ti-trash" aria-hidden="true"></i>';

      item.appendChild(info);
      item.appendChild(botao);
      listaDias.appendChild(item);
    });

    atualizarBotaoAdicionar();
  }

  /* Adiciona o dia escolhido à lista e limpa o seletor para o próximo dia */
  function adicionarDia() {
    var turno    = valorRadio(radiosTurno);
    var data     = campoData.value;
    var marcadas = aulasMarcadas();

    if (!turno || !data || marcadas.length === 0) return;

    if (dias.length >= MAX_DIAS) {
      avisar('warning', 'Atenção!', 'Você pode agendar no máximo ' + MAX_DIAS + ' dias por vez.');
      return;
    }

    if (diaPorData(data) !== -1) {
      avisar('warning', 'Atenção!', 'Este dia já está na lista.');
      return;
    }

    var aulas = marcadas
      .map(function (id) { return aulaPorId(id); })
      .filter(function (a) { return a !== null; })
      .sort(function (x, y) { return x.ordem - y.ordem; });

    dias.push({ data: data, turno: turno, aulas: aulas });
    dias.sort(function (x, y) { return x.data < y.data ? -1 : (x.data > y.data ? 1 : 0); });

    campoData.value = '';
    limparRadio(radiosTurno);
    mensagemAulas('Selecione a data e o turno para ver as aulas disponíveis.');

    renderDias();
  }

  listaDias.addEventListener('click', function (ev) {
    var botao = ev.target.closest('button[data-index]');
    if (!botao) return;

    var idx = parseInt(botao.getAttribute('data-index'), 10);
    var removido = dias.splice(idx, 1)[0];
    renderDias();

    if (removido && campoData.value === removido.data) {
      atualizarAulas(aulasMarcadas());
    }
  });

  btnAdicionarDia.addEventListener('click', adicionarDia);

  for (var r = 0; r < radiosTurno.length; r++) {
    radiosTurno[r].addEventListener('change', function () { atualizarAulas(aulasMarcadas()); });
  }
  campoData.addEventListener('change', function () { atualizarAulas(aulasMarcadas()); });

  /* ============ Toast elegante ============ */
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

    toast.innerHTML =
      '<div class="aluno-toast-icone"><i class="ti ti-check" aria-hidden="true"></i></div>' +
      '<div class="aluno-toast-corpo">' +
        '<span class="aluno-toast-titulo">' + escaparHtml(titulo) + '</span>' +
        '<span class="aluno-toast-texto">' + escaparHtml(texto) + '</span>' +
      '</div>' +
      '<div class="aluno-toast-barra"><div class="aluno-toast-progresso" style="animation-duration:' + TEMPO_TOAST + 'ms"></div></div>';

    area.appendChild(toast);

    var encerrado = false;
    function sair() {
      if (encerrado) return;
      encerrado = true;
      clearTimeout(timer);
      toast.classList.add('is-saindo');
      setTimeout(function () {
        if (toast.parentNode) toast.parentNode.removeChild(toast);
      }, 350);
    }
    var timer = setTimeout(sair, TEMPO_TOAST);
    toast.addEventListener('click', sair);
  }

  /* ============ Alertas SweetAlert2 (padrão azul PRISMA) ============ */
  function avisar(icone, titulo, texto) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        var configSwal = Object.assign({}, ALERTA_BASE, {
          icon: icone,
          title: titulo,
          html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
          timer: icone === 'success' ? 1600 : undefined,
          showConfirmButton: icone !== 'success'
        });
        Swal.fire(configSwal).then(resolve);
      } else {
        window.alert(titulo + (texto ? '\n' + texto : ''));
        resolve();
      }
    });
  }

  function confirmar(titulo, texto) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        var configSwal = Object.assign({}, ALERTA_BASE, {
          title: titulo,
          html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
          icon: 'warning',
          showCancelButton: true,
          reverseButtons: true,
          focusCancel: true,
          confirmButtonText: 'Sim, excluir',
          cancelButtonText: 'Cancelar'
        });
        Swal.fire(configSwal).then(function (res) { resolve(!!res.isConfirmed); });
      } else {
        resolve(window.confirm(titulo + '\n' + texto));
      }
    });
  }

  /* ============ Exibe mensagens vindas da sessão (fallback sem AJAX) ============ */
  var flashEl = document.getElementById('flashAgendamentoData');
  if (flashEl) {
    var fTipo   = flashEl.dataset.tipo;
    var fTitulo = flashEl.dataset.titulo;
    var fTexto  = flashEl.dataset.texto;

    if (fTipo === 'toast') {
      mostrarToast(fTitulo, fTexto);
    } else if (fTipo === 'erro') {
      avisar('error', fTitulo, fTexto);
    }
  }

  /* ============ Navegação, Filtros e Paginação sem Piscar (AJAX) ============ */
  function montarParamsConsulta(pagina) {
    var params = new URLSearchParams();
    params.set('pagina', 'agendamentos/agendamentos');
    params.set('busca', filtroBusca ? filtroBusca.value.trim() : '');
    params.set('data', filtroData ? filtroData.value.trim() : '');
    params.set('turno', filtroTurno ? filtroTurno.value.trim() : '');
    if (pagina && pagina > 1) {
      params.set('p', String(pagina));
    }
    return params;
  }

  function atualizarUrlNavegador(params) {
    if (!window.history || !window.history.pushState) return;
    var urlNova = 'blank.php?' + params.toString();
    window.history.pushState({ agdParams: params.toString() }, '', urlNova);
  }

  function carregarListagemSemRefresh(pagina, atualizarHistorico) {
    var targetPagina = pagina || 1;
    var params = montarParamsConsulta(targetPagina);

    if (abortFiltro) {
      abortFiltro.abort();
    }
    abortFiltro = new AbortController();

    var ajaxParams = new URLSearchParams(params.toString());
    ajaxParams.set('ajax', '1');

    containerLista.classList.add('is-carregando');

    return fetch(ENDPOINT_AJAX + '?' + ajaxParams.toString(), {
      method: 'GET',
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      signal: abortFiltro.signal
    })
      .then(function (res) {
        if (!res.ok) throw new Error('Falha ao atualizar listagem.');
        return res.json();
      })
      .then(function (dados) {
        if (!dados || !dados.ok) {
          throw new Error((dados && dados.texto) || 'Erro ao carregar dados.');
        }

        containerLista.innerHTML = dados.html;
        paginaAtual = dados.paginaAtual || targetPagina;

        if (dados.ocupacoes) {
          ocupacoes = dados.ocupacoes;
        }

        if (btnLimparFiltros) {
          btnLimparFiltros.hidden = !dados.temFiltroAtivo;
        }

        if (atualizarHistorico !== false) {
          atualizarUrlNavegador(params);
        }
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        // Fallback seguro caso ocorra erro de rede
        window.location.href = 'blank.php?' + params.toString();
      })
      .finally(function () {
        containerLista.classList.remove('is-carregando');
      });
  }

  if (formFiltros) {
    formFiltros.addEventListener('submit', function (ev) {
      ev.preventDefault();
      clearTimeout(timerBusca);
      carregarListagemSemRefresh(1, true);
    });
  }

  if (filtroTurno) {
    filtroTurno.addEventListener('change', function () {
      carregarListagemSemRefresh(1, true);
    });
  }

  if (filtroData) {
    filtroData.addEventListener('change', function () {
      carregarListagemSemRefresh(1, true);
    });
  }

  if (filtroBusca) {
    filtroBusca.addEventListener('input', function () {
      clearTimeout(timerBusca);
      timerBusca = setTimeout(function () {
        carregarListagemSemRefresh(1, true);
      }, 320);
    });
  }

  if (btnLimparFiltros) {
    btnLimparFiltros.addEventListener('click', function (ev) {
      ev.preventDefault();
      if (filtroBusca) filtroBusca.value = '';
      if (filtroData) filtroData.value = HOJE;
      if (filtroTurno) filtroTurno.value = '';
      carregarListagemSemRefresh(1, true);
    });
  }

  // Suporte aos botões Voltar/Avançar do navegador sem reload
  window.addEventListener('popstate', function () {
    var urlParams = new URLSearchParams(window.location.search);
    if (filtroBusca) filtroBusca.value = urlParams.get('busca') || '';
    if (filtroData) {
      filtroData.value = urlParams.has('data') ? (urlParams.get('data') || '') : HOJE;
    }
    if (filtroTurno) filtroTurno.value = urlParams.get('turno') || '';
    var p = parseInt(urlParams.get('p') || '1', 10) || 1;
    carregarListagemSemRefresh(p, false);
  });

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

  function aplicarModo(alterando) {
    modoEdicao = alterando;
    blocoAdicionarDia.hidden = alterando;
    blocoListaDias.hidden    = alterando;
  }

  function abrirCadastro(dados, origem) {
    var alterando = !!dados;

    form.reset();
    dias = [];
    aplicarModo(alterando);

    campoAcao.value         = alterando ? 'alterar' : 'inserir';
    campoId.value           = alterando ? dados.id : '0';
    tituloTexto.textContent = alterando ? 'Alterar agendamento' : 'Novo agendamento';

    campoRecurso.value  = alterando ? dados.recurso : '';
    campoData.value     = alterando ? dados.data : '';
    definirRadio(radiosTurno, alterando ? dados.turno : '');
    campoPrograma.value = alterando ? dados.programa : '';
    campoLink.value     = alterando ? (dados.link || LINK_PADRAO) : LINK_PADRAO;
    campoObs.value      = alterando ? dados.observacao : '';

    renderDias();
    atualizarAulas(alterando ? [dados.aula] : []);

    abrirModal(origem);
    campoRecurso.focus();
  }

  botaoNovo.addEventListener('click', function () {
    abrirCadastro(null, botaoNovo);
  });

  /* ============ Delegação na Área Dinâmica (Paginação, Alterar e Excluir) ============ */
  containerLista.addEventListener('click', function (ev) {
    // 1. Links de paginação sem piscar
    var linkPag = ev.target.closest('.paginacao-alunos a');
    if (linkPag) {
      ev.preventDefault();
      var itemLi = linkPag.closest('li');
      if (itemLi && (itemLi.classList.contains('disabled') || itemLi.classList.contains('active'))) {
        return;
      }
      var pagDestino = parseInt(linkPag.getAttribute('data-pagina') || '1', 10) || 1;
      carregarListagemSemRefresh(pagDestino, true);
      return;
    }

    // 2. Botões de ação dos cards (Alterar e Excluir)
    var botao = ev.target.closest('button[data-acao]');
    if (!botao) return;

    if (botao.dataset.acao === 'alterar') {
      abrirCadastro({
        id:         botao.dataset.id,
        recurso:    botao.dataset.recurso,
        turno:      botao.dataset.turno,
        data:       botao.dataset.data,
        aula:       botao.dataset.aula,
        programa:   botao.dataset.programa,
        link:       botao.dataset.link,
        observacao: botao.dataset.observacao
      }, botao);
    } else if (botao.dataset.acao === 'excluir') {
      var id      = botao.dataset.id;
      var nome    = botao.dataset.nome;
      var dia     = botao.dataset.dia;
      var horario = botao.dataset.horario;

      var pergunta = 'Deseja realmente excluir o agendamento de "' + nome + '" do dia '
                   + dia + ' (' + horario + ')? Esta ação não poderá ser desfeita.';

      confirmar('Tem certeza?', pergunta).then(function (ok) {
        if (!ok) return;

        var fd = new FormData();
        fd.append('acao_agendamento', 'excluir');
        fd.append('id', id);

        var ajaxParams = montarParamsConsulta(paginaAtual);
        ajaxParams.set('ajax', '1');

        fetch(ENDPOINT_AJAX + '?' + ajaxParams.toString(), {
          method: 'POST',
          body: fd,
          credentials: 'same-origin',
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
          .then(function (res) {
            if (!res.ok) throw new Error('Erro ao excluir agendamento.');
            return res.json();
          })
          .then(function (dados) {
            if (!dados || !dados.ok) {
              avisar('error', (dados && dados.titulo) || 'Erro!', (dados && dados.texto) || 'Não foi possível excluir.');
              return;
            }
            if (dados.html !== undefined) {
              containerLista.innerHTML = dados.html;
            }
            if (dados.ocupacoes) {
              ocupacoes = dados.ocupacoes;
            }
            if (dados.paginaAtual) {
              paginaAtual = dados.paginaAtual;
              atualizarUrlNavegador(montarParamsConsulta(paginaAtual));
            }
            mostrarToast(dados.titulo || 'Excluído!', dados.texto || 'Agendamento excluído com sucesso!');
          })
          .catch(function () {
            if (formExcluir && campoExcluirId) {
              campoExcluirId.value = id;
              formExcluir.submit();
            }
          });
      });
    }
  });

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

  /* ============ Validação e Envio Assíncrono (sem piscar) ============ */
  form.addEventListener('submit', function (ev) {
    function bloquear(mensagem, campo) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', mensagem).then(function () {
        if (campo && typeof campo.focus === 'function') campo.focus();
      });
    }

    if (campoRecurso.value.trim() === '') {
      return bloquear('Selecione o recurso.', campoRecurso);
    }

    if (modoEdicao) {
      if (valorRadio(radiosTurno) === '') {
        return bloquear('Selecione o turno.');
      }
      if (campoData.value.trim() === '') {
        return bloquear('Selecione a data.', campoData);
      }
      if (campoData.value < HOJE) {
        return bloquear('Não é possível agendar em datas passadas.', campoData);
      }
      if (aulasMarcadas().length !== 1) {
        return bloquear('Na alteração, selecione apenas uma aula.');
      }
    } else {
      if (campoData.value !== '' && valorRadio(radiosTurno) !== '' && aulasMarcadas().length > 0) {
        return bloquear('Há aulas marcadas que ainda não foram adicionadas. Clique em "Adicionar dia" ou desmarque a seleção.');
      }
      if (dias.length === 0) {
        return bloquear('Adicione pelo menos um dia com aulas à lista.');
      }

      campoDiasJson.value = JSON.stringify(dias.map(function (d) {
        return {
          data:  d.data,
          turno: d.turno,
          aulas: d.aulas.map(function (a) { return a.id; })
        };
      }));
    }

    if (campoPrograma.value.trim() === '') {
      return bloquear('Informe o programa escolhido.', campoPrograma);
    }

    if (campoLink.value.trim() === '') {
      campoLink.value = LINK_PADRAO;
    }

    ev.preventDefault();

    botaoGravar.disabled = true;
    botaoGravar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Gravando...';

    var fd = new FormData(form);
    var ajaxParams = montarParamsConsulta(paginaAtual);
    ajaxParams.set('ajax', '1');

    fetch(ENDPOINT_AJAX + '?' + ajaxParams.toString(), {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then(function (res) {
        if (!res.ok) throw new Error('Erro de comunicação com o servidor.');
        return res.json();
      })
      .then(function (dados) {
        if (!dados || !dados.ok) {
          avisar('error', (dados && dados.titulo) || 'Erro!', (dados && dados.texto) || 'Não foi possível salvar.');
          return;
        }

        if (dados.html !== undefined) {
          containerLista.innerHTML = dados.html;
        }
        if (dados.ocupacoes) {
          ocupacoes = dados.ocupacoes;
        }
        if (dados.paginaAtual) {
          paginaAtual = dados.paginaAtual;
          atualizarUrlNavegador(montarParamsConsulta(paginaAtual));
        }

        fecharModal();
        mostrarToast(dados.titulo || 'Sucesso!', dados.texto || 'Operação concluída.');
      })
      .catch(function () {
        // Fallback tradicional em caso de falha na requisição
        form.submit();
      })
      .finally(function () {
        botaoGravar.disabled = false;
        botaoGravar.innerHTML = '<i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar';
      });
  });
})();