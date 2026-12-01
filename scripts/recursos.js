(function () {
  'use strict';

  var modal          = document.getElementById('modalRecurso');
  var form           = document.getElementById('formRecurso');
  var botaoNovo      = document.getElementById('btnNovoRecurso');
  var formFiltro     = document.getElementById('formFiltroRecursos');
  var campoBusca     = document.getElementById('campoBuscaRecurso');
  var selectTipo     = document.getElementById('filtroTipoRecurso');
  var areaResultados = document.getElementById('areaResultadosRecursos');
  var formExcluir    = document.getElementById('formExcluirRecurso');
  var campoExcluirId = document.getElementById('campoExcluirId');

  if (!modal || !form || !botaoNovo) return;

  var tituloTexto   = document.getElementById('modalRecursoTitulo');
  var campoAcao     = document.getElementById('campoAcaoRecurso');
  var campoId       = document.getElementById('campoIdRecurso');
  var campoNome     = document.getElementById('campoNomeRecurso');
  var campoTipo     = document.getElementById('campoTipoRecurso');
  var campoDesc     = document.getElementById('campoDescricaoRecurso');
  var campoImagem   = document.getElementById('campoImagemRecurso');
  var boxPreview    = document.getElementById('boxPreviewRecurso');
  var imgPreview    = document.getElementById('imgPreviewRecurso');
  var txtPreview    = document.getElementById('txtPreviewRecurso');
  var botaoGravar   = document.getElementById('btnGravarRecurso');

  var focoAnterior  = null;
  var FUNDO_CLARO   = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST   = 2400;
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
    div.textContent = texto;
    return div.innerHTML;
  }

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

  function avisar(icone, titulo, texto) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          icon: icone,
          title: titulo,
          html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
          timer: icone === 'success' ? 1600 : undefined,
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

  /* ============ Exibe mensagens vindas da sessão (após salvar/excluir) ============ */
  var flashEl = document.getElementById('flashRecursoData');
  if (flashEl) {
    var fTipo   = flashEl.dataset.tipo;
    var fTitulo = flashEl.dataset.titulo;
    var fTexto  = flashEl.dataset.texto;

    if (fTipo === 'toast') {
      mostrarToast(fTitulo, fTexto);
    } else if (fTipo === 'excluido') {
      avisar('success', fTitulo, fTexto);
    } else if (fTipo === 'erro') {
      avisar('error', fTitulo, fTexto);
    }
  }

  /* ============ Atualização dinâmica sem recarregar (filtros, busca e paginação) ============ */
  function construirUrlConsulta(opcoes) {
    var opts   = opcoes || {};
    var busca  = opts.busca !== undefined ? String(opts.busca).trim() : (campoBusca ? campoBusca.value.trim() : '');
    var tipo   = opts.tipo !== undefined ? String(opts.tipo).trim() : (selectTipo ? selectTipo.value.trim() : '');
    var pagina = parseInt(opts.p || '1', 10);
    if (isNaN(pagina) || pagina < 1) pagina = 1;

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'agendamentos/recursos');
    if (busca !== '') paramsVisiveis.set('busca', busca);
    if (tipo !== '') paramsVisiveis.set('tipo', tipo);
    if (pagina > 1) paramsVisiveis.set('p', String(pagina));

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax: 'blank.php?' + paramsAjax.toString()
    };
  }

  function atualizarBotaoLimpar(busca, tipo) {
    if (!formFiltro) return;
    var btnLimpar = formFiltro.querySelector('.alunos-limpar');
    var temFiltro = busca !== '' || tipo !== '';

    if (temFiltro && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=agendamentos/recursos';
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
    var buscaAtual = opcoes && opcoes.busca !== undefined ? String(opcoes.busca).trim() : (campoBusca ? campoBusca.value.trim() : '');
    var tipoAtual  = opcoes && opcoes.tipo !== undefined ? String(opcoes.tipo).trim() : (selectTipo ? selectTipo.value.trim() : '');

    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');
    atualizarBotaoLimpar(buscaAtual, tipoAtual);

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
        busca: campoBusca ? campoBusca.value : '',
        tipo: selectTipo ? selectTipo.value : '',
        p: 1
      });
    });

    formFiltro.addEventListener('click', function (ev) {
      var linkLimpar = ev.target.closest('.alunos-limpar');
      if (!linkLimpar) return;
      ev.preventDefault();
      clearTimeout(debounceBusca);
      if (campoBusca) campoBusca.value = '';
      if (selectTipo) selectTipo.value = '';
      carregarResultadosSemPiscar({ busca: '', tipo: '', p: 1 });
    });
  }

  if (selectTipo) {
    selectTipo.addEventListener('change', function () {
      clearTimeout(debounceBusca);
      carregarResultadosSemPiscar({
        busca: campoBusca ? campoBusca.value : '',
        tipo: selectTipo.value,
        p: 1
      });
    });
  }

  if (campoBusca) {
    campoBusca.addEventListener('input', function () {
      clearTimeout(debounceBusca);
      var valorDigitado = campoBusca.value;
      debounceBusca = setTimeout(function () {
        carregarResultadosSemPiscar({
          busca: valorDigitado,
          tipo: selectTipo ? selectTipo.value : '',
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
    tituloTexto.textContent = alterando ? 'Alterar recurso' : 'Novo recurso';

    campoNome.value = alterando ? dados.nome : '';
    campoTipo.value = alterando ? dados.tipo : '';
    campoDesc.value = alterando ? dados.descricao : '';

    if (alterando && dados.imagem) {
      imgPreview.src = dados.imagem;
      txtPreview.textContent = 'Imagem atual cadastrada';
      boxPreview.style.display = 'flex';
    } else {
      imgPreview.src = '';
      boxPreview.style.display = 'none';
    }

    abrirModal(origem);
    campoNome.focus();
  }

  botaoNovo.addEventListener('click', function () {
    abrirCadastro(null, botaoNovo);
  });

  /* Pré-visualização imediata ao selecionar nova imagem JPG */
  campoImagem.addEventListener('change', function () {
    var file = this.files && this.files[0];
    if (!file) return;
    var reader = new FileReader();
    reader.onload = function (ev) {
      imgPreview.src = ev.target.result;
      txtPreview.textContent = 'Nova imagem selecionada: ' + file.name;
      boxPreview.style.display = 'flex';
    };
    reader.readAsDataURL(file);
  });

  /* ============ Delegação de Ações nos Cards e Paginação ============ */
  if (areaResultados) {
    areaResultados.addEventListener('click', function (ev) {
      var botao = ev.target.closest('button[data-acao]');
      if (botao) {
        if (botao.dataset.acao === 'alterar') {
          abrirCadastro({
            id:        botao.dataset.id,
            nome:      botao.dataset.nome,
            tipo:      botao.dataset.tipo,
            descricao: botao.dataset.descricao,
            imagem:    botao.dataset.imagem
          }, botao);
        } else if (botao.dataset.acao === 'excluir') {
          var id   = botao.dataset.id;
          var nome = botao.dataset.nome;

          confirmar('Tem certeza?', 'O recurso "' + nome + '" será excluído permanentemente.').then(function (ok) {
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
            busca: campoBusca ? campoBusca.value : '',
            tipo: selectTipo ? selectTipo.value : '',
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
    if (campoNome.value.trim() === '') {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Informe o nome do recurso.').then(function () {
        campoNome.focus();
      });
      return;
    }

    if (campoTipo.value.trim() === '') {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione o tipo do recurso.').then(function () {
        campoTipo.focus();
      });
      return;
    }

    botaoGravar.disabled = true;
    botaoGravar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Gravando...';
  });
})();