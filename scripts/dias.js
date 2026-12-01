(function () {
  'use strict';

  var modal          = document.getElementById('modalDiaEspecifico');
  var form           = document.getElementById('formInserirDiaEspecifico');
  var formFiltro     = document.getElementById('formFiltrosDias');
  var areaResultados = document.getElementById('areaResultadosDias');

  if (!modal || !form) return;

  var campoVinculo = document.getElementById('card_vinculo');
  var infoContexto = document.getElementById('info_sala_disciplina');
  var campoData    = document.getElementById('card_dia');
  var campoAula    = document.getElementById('card_aula');
  var campoTurno   = document.getElementById('card_turno');
  var campoSit     = document.getElementById('card_situacao');
  var botaoGravar  = document.getElementById('btnGravarDiaEspecifico');

  var anoPadrao    = parseInt(
    (formFiltro && formFiltro.dataset.anoPadrao) || String(new Date().getFullYear()),
    10
  ) || new Date().getFullYear();
  var focoAnterior = null;
  var FUNDO_CLARO  = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST  = 2200;
  var reqAtual     = null;
  var URL_ENDPOINT = modal.getAttribute('data-endpoint') || 'blank.php?pagina=diario/dias';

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
          confirmButtonText: 'Sim, excluir!',
          cancelButtonText: 'Cancelar'
        });
        Swal.fire(config).then(function (res) { resolve(!!res.isConfirmed); });
      } else {
        resolve(window.confirm(titulo + '\n' + texto));
      }
    });
  }

  /* ============ Mensagens vindas da sessão (fallback sem AJAX) ============ */
  var flashEl = document.getElementById('flashDiasData');
  if (flashEl) {
    var fTipo   = flashEl.dataset.tipo;
    var fTitulo = flashEl.dataset.titulo;
    var fTexto  = flashEl.dataset.texto;

    if (fTipo === 'toast') {
      mostrarToast(fTitulo, fTexto);
    } else if (fTipo === 'erro') {
      avisar('error', fTitulo, fTexto);
    } else if (fTipo === 'aviso') {
      avisar('warning', fTitulo, fTexto);
    }
  }

  /* ============ Leitura segura das respostas AJAX ============ */
  function lerRespostaJson(resp) {
    return resp.text().then(function (txt) {
      var bruto = String(txt || '');
      var ini = bruto.indexOf('<!--HP_JSON_INI-->');
      var fim = bruto.lastIndexOf('<!--HP_JSON_FIM-->');
      if (ini !== -1 && fim > ini) {
        bruto = bruto.substring(ini + 18, fim);
      }
      var data = null;
      try {
        data = JSON.parse(bruto);
      } catch (e) {
        data = null;
        console.error('Resposta não-JSON do servidor (HTTP ' + resp.status + '):', String(txt || '').slice(0, 2000));
      }
      return { ok: resp.ok, status: resp.status, data: data };
    });
  }

  /* ============ Filtros: ano, professor, período, disciplina, sala e turno ============ */
  var CAMPOS_FILTRO = [
    'filtro_ano',
    'filtro_professor',
    'filtro_periodo',
    'filtro_disciplina',
    'filtro_sala',
    'filtro_turno'
  ];

  function lerFiltros() {
    var f = {};
    CAMPOS_FILTRO.forEach(function (nome) {
      var el = formFiltro ? formFiltro.elements[nome] : null;
      f[nome] = el ? String(el.value).trim() : '';
    });
    if (!formFiltro || !formFiltro.elements.filtro_ano) f.filtro_ano = String(anoPadrao);
    return f;
  }

  function filtrosPadrao() {
    var f = {};
    CAMPOS_FILTRO.forEach(function (nome) { f[nome] = ''; });
    f.filtro_ano = String(anoPadrao);
    return f;
  }

  function temFiltro(f) {
    return f.filtro_professor !== '' || f.filtro_periodo !== '' || f.filtro_disciplina !== '' ||
           f.filtro_sala !== '' || f.filtro_turno !== '' ||
           (f.filtro_ano !== '' && f.filtro_ano !== String(anoPadrao));
  }

  function paginaAtual() {
    try {
      var p = parseInt(new URLSearchParams(window.location.search).get('p') || '1', 10);
      return isNaN(p) || p < 1 ? 1 : p;
    } catch (e) {
      return 1;
    }
  }

  function construirUrlConsulta(f, pagina) {
    var p = parseInt(pagina || '1', 10);
    if (isNaN(p) || p < 1) p = 1;

    var visiveis = new URLSearchParams();
    visiveis.set('pagina', 'diario/dias');
    visiveis.set('filtro_ano', f.filtro_ano);
    ['filtro_professor', 'filtro_periodo', 'filtro_disciplina', 'filtro_sala', 'filtro_turno'].forEach(function (nome) {
      if (f[nome] !== '') visiveis.set(nome, f[nome]);
    });
    if (p > 1) visiveis.set('p', String(p));

    var ajax = new URLSearchParams(visiveis.toString());
    ajax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + visiveis.toString(),
      urlAjax: 'blank.php?' + ajax.toString()
    };
  }

  function atualizarBotaoLimpar(f) {
    if (!formFiltro) return;
    var btnLimpar = formFiltro.querySelector('.alunos-limpar');
    var ativo = temFiltro(f);

    if (ativo && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=diario/dias';
      link.textContent = 'Limpar';
      formFiltro.appendChild(link);
    } else if (!ativo && btnLimpar) {
      btnLimpar.remove();
    }
  }

  function carregarResultadosSemPiscar(filtros, pagina) {
    var f = filtros || lerFiltros();
    var urls = construirUrlConsulta(f, pagina);

    if (!areaResultados || typeof window.fetch !== 'function') {
      window.location.href = urls.urlVisivel;
      return Promise.resolve();
    }

    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');
    atualizarBotaoLimpar(f);

    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState(null, '', urls.urlVisivel);
    }

    return fetch(urls.urlAjax, {
      method: 'GET',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      cache: 'no-store',
      credentials: 'same-origin',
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
      carregarResultadosSemPiscar(lerFiltros(), 1);
    });

    formFiltro.addEventListener('click', function (ev) {
      var linkLimpar = ev.target.closest('.alunos-limpar');
      if (!linkLimpar) return;
      ev.preventDefault();
      var padrao = filtrosPadrao();
      CAMPOS_FILTRO.forEach(function (nome) {
        var el = formFiltro.elements[nome];
        if (el) el.value = padrao[nome];
      });
      carregarResultadosSemPiscar(padrao, 1);
    });

    CAMPOS_FILTRO.forEach(function (nome) {
      var sel = formFiltro.elements[nome];
      if (!sel) return;
      sel.addEventListener('change', function () {
        carregarResultadosSemPiscar(lerFiltros(), 1);
      });
    });
  }

  /* ============ Controle do Modal de Inserção de Dia ============ */
  function abrirModalDia(dados, origem) {
    focoAnterior = origem || document.activeElement;
    form.reset();

    campoVinculo.value = dados.vinculo || '';
    campoData.value    = '';
    campoData.min      = dados.inicio || '';
    campoData.max      = dados.fim || '';
    campoAula.value    = '';
    campoTurno.value   = dados.turno || '';
    if (campoTurno.value !== (dados.turno || '')) campoTurno.value = '';
    campoSit.value     = 'Ativo';

    if (botaoGravar) {
      botaoGravar.disabled = false;
      botaoGravar.innerHTML = '<i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar';
    }

    if (infoContexto) {
      infoContexto.textContent = dados.descricao || '';
    }

    modal.hidden = false;
    document.body.classList.add('aluno-modal-aberto');
    campoData.focus();
  }

  function fecharModalDia() {
    if (modal.hidden) return;
    modal.hidden = true;
    document.body.classList.remove('aluno-modal-aberto');
    if (focoAnterior && typeof focoAnterior.focus === 'function') {
      focoAnterior.focus();
    }
  }

  /* ============ Exclusão assíncrona com Toast padrão ============ */
  function excluirDia(idDia, labelDia) {
    confirmar('Deseja excluir?', 'O registro "' + labelDia + '" será removido permanentemente.').then(function (ok) {
      if (!ok) return;

      var dados = new FormData();
      dados.append('acao_dias', 'excluir');
      dados.append('id', idDia);
      dados.append('ajax', '1');

      fetch(URL_ENDPOINT, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: dados
      })
        .then(lerRespostaJson)
        .then(function (res) {
          var data = res.data;
          if (data && data.sucesso) {
            carregarResultadosSemPiscar(lerFiltros(), paginaAtual());
            return mostrarToast(data.titulo || 'Excluído!', data.mensagem || 'Horário excluído com sucesso!');
          }
          var erroMsg = (data && data.mensagem) ? data.mensagem : 'Não foi possível excluir o horário.';
          return avisar('error', 'Erro!', erroMsg);
        })
        .catch(function (erro) {
          console.error('PRISMA excluir dia:', erro);
          return avisar('error', 'Erro!', 'Ocorreu um erro na requisição.');
        });
    });
  }

  /* ============ Ações nos cards e paginação ============ */
  if (areaResultados) {
    areaResultados.addEventListener('click', function (ev) {
      var btnInserir = ev.target.closest('button[data-acao="inserir_dia"]');
      if (btnInserir) {
        abrirModalDia({
          vinculo:   btnInserir.dataset.vinculo,
          turno:     btnInserir.dataset.turno,
          inicio:    btnInserir.dataset.inicio,
          fim:       btnInserir.dataset.fim,
          descricao: btnInserir.dataset.descricao
        }, btnInserir);
        return;
      }

      var btnExcluirDia = ev.target.closest('button[data-acao="excluir_dia"]');
      if (btnExcluirDia) {
        var idDia    = btnExcluirDia.dataset.id;
        var labelDia = btnExcluirDia.dataset.descricao || ('Aula #' + idDia);
        excluirDia(idDia, labelDia);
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
          var urlObj  = new URL(linkPag.href, window.location.origin);
          var pagAlvo = parseInt(urlObj.searchParams.get('p') || '1', 10);
          ev.preventDefault();
          carregarResultadosSemPiscar(lerFiltros(), isNaN(pagAlvo) ? 1 : pagAlvo);
        } catch (e) {
          /* deixa seguir se URL inválida */
        }
      }
    });
  }

  /* ============ Fechamento do Modal ============ */
  modal.addEventListener('mousedown', function (ev) {
    if (ev.target === modal || ev.target.closest('[data-fechar]')) {
      fecharModalDia();
    }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape' || document.querySelector('.swal2-container')) return;
    if (!modal.hidden) {
      fecharModalDia();
    }
  });

  /* ============ Validação e gravação assíncrona com Toast padrão ============ */
  form.addEventListener('submit', function (ev) {
    ev.preventDefault();

    var vinculoVal = parseInt(campoVinculo.value || '0', 10);
    var erro = null;

    if (vinculoVal <= 0) {
      erro = { campo: null, msg: 'Vínculo de professor, sala e disciplina inválido.' };
    } else if (campoData.value.trim() === '') {
      erro = { campo: campoData, msg: 'Selecione a data para inserir.' };
    } else if (campoAula.value.trim() === '') {
      erro = { campo: campoAula, msg: 'Selecione a aula.' };
    } else if (campoTurno.value.trim() === '') {
      erro = { campo: campoTurno, msg: 'Selecione o turno.' };
    } else if (campoSit.value.trim() === '') {
      erro = { campo: campoSit, msg: 'Selecione a situação.' };
    }

    if (erro) {
      avisar('warning', 'Atenção!', erro.msg).then(function () {
        if (erro.campo) erro.campo.focus();
      });
      return;
    }

    if (botaoGravar) {
      botaoGravar.disabled = true;
      botaoGravar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Gravando...';
    }

    var dados = new FormData(form);
    dados.append('ajax', '1');

    fetch(URL_ENDPOINT, {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      body: dados
    })
      .then(lerRespostaJson)
      .then(function (res) {
        var data = res.data;
        if (data && data.sucesso) {
          fecharModalDia();
          carregarResultadosSemPiscar(lerFiltros(), paginaAtual());
          return mostrarToast(
            data.titulo || 'Dia cadastrado',
            data.mensagem || 'Dia gravado com sucesso!'
          );
        }

        var tipoAlerta = (data && data.tipo === 'aviso') ? 'warning' : 'error';
        var tituloAlerta = (data && data.titulo) ? data.titulo : (tipoAlerta === 'warning' ? 'Atenção!' : 'Erro!');
        var erroMsg = (data && data.mensagem) ? data.mensagem : 'Não foi possível gravar o dia.';
        return avisar(tipoAlerta, tituloAlerta, erroMsg);
      })
      .catch(function (err) {
        console.error('PRISMA salvar dia:', err);
        return avisar('error', 'Erro!', 'Ocorreu um erro na requisição.');
      })
      .finally(function () {
        if (botaoGravar) {
          botaoGravar.disabled = false;
          botaoGravar.innerHTML = '<i class="ti ti-device-floppy" aria-hidden="true"></i>Gravar';
        }
      });
  });
})();