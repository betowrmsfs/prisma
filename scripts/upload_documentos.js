(function () {
  'use strict';

  var form = document.getElementById('formUploadDocumento');
  if (!form) return;

  var blocoBuscaAluno  = document.getElementById('blocoBuscaAlunoUpload');
  var campoBuscaAluno  = document.getElementById('campoBuscaAlunoUpload');
  var resultadoBusca   = document.getElementById('resultadoBuscaAlunoUpload');
  var blocoSelecionado = document.getElementById('alunoSelecionadoUpload');
  var textoSelecionado = document.getElementById('textoAlunoSelecionadoUpload');
  var btnTrocarAluno   = document.getElementById('btnTrocarAlunoUpload');
  var campoAlunoId     = document.getElementById('campoAlunoIdUpload');
  var camposDocumento  = document.getElementById('camposDocumentoUpload');
  var selectDocumento  = document.getElementById('selectDocumentoUpload');
  var selectLocal      = document.getElementById('selectLocalUpload');
  var campoPasta       = document.getElementById('campoPastaUpload');
  var listaPastas      = document.getElementById('listaPastasUpload');
  var wrapperPasta     = document.getElementById('campoPastaWrapperUpload');
  var campoNome        = document.getElementById('campoNomeArquivoUpload');
  var campoArquivo     = document.getElementById('campoArquivoUpload');
  var textoArquivo     = document.getElementById('textoArquivoUpload');
  var btnLimpar        = document.getElementById('btnLimparFormUpload');
  var btnGravar        = document.getElementById('btnGravarUpload');

  var badgeDocs        = document.getElementById('badgeDocsAlunoUpload');
  var totalDocs        = document.getElementById('totalDocsAlunoUpload');
  var modalDocs        = document.getElementById('modalDocsAlunoUpload');
  var modalDialogo     = modalDocs ? modalDocs.querySelector('.aluno-dialog') : null;
  var modalNome        = document.getElementById('modalDocsAlunoNome');
  var modalContagem    = document.getElementById('modalDocsAlunoContagem');
  var modalLista       = document.getElementById('modalDocsAlunoLista');

  var FUNDO_CLARO   = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST   = 2200;
  var TAMANHO_MAX   = 20 * 1024 * 1024;
  var ENDPOINT_AJAX = '/prisma/paginas/secretaria/upload_documentos.php';

  var reqAluno      = null;
  var reqPasta      = null;
  var reqTotal      = null;
  var reqDocs       = null;
  var debounceAluno = null;
  var debouncePasta = null;
  var itensAlunos   = [];
  var pastasAtuais  = [];
  var focoAnterior  = null;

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

  /*
   * Mostra ou oculta um elemento. Altera o atributo hidden E o style.display,
   * porque o atributo hidden (presente no HTML) tem prioridade sobre um display vazio.
   */
  function mostrar(elemento, visivel) {
    if (!elemento) return;
    elemento.hidden = !visivel;
    elemento.style.display = visivel ? '' : 'none';
  }

  function escaparHtml(texto) {
    var div = document.createElement('div');
    div.textContent = texto == null ? '' : String(texto);
    return div.innerHTML;
  }

  function montarUrl(params) {
    var p = new URLSearchParams(params || {});
    p.set('ajax', '1');
    return ENDPOINT_AJAX + '?' + p.toString();
  }

  /* Lê a resposta como texto e converte em JSON. Se não for JSON, informa o início do conteúdo recebido. */
  function lerJson(resposta) {
    return resposta.text().then(function (texto) {
      try {
        return JSON.parse(texto);
      } catch (erro) {
        var trecho = String(texto || '')
          .replace(/<[^>]*>/g, ' ')
          .replace(/\s+/g, ' ')
          .trim()
          .slice(0, 160);
        return {
          sucesso: false,
          titulo: 'Erro!',
          mensagem: 'Resposta inválida do servidor' + (trecho ? ': ' + trecho : '.')
        };
      }
    });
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

  function avisarCampo(texto, campo) {
    avisar('warning', 'Atenção!', texto).then(function () {
      if (campo && typeof campo.focus === 'function') campo.focus();
    });
  }

  /* ============ Busca de aluno (código ou parte do nome) ============ */
  function esconderResultadosAluno() {
    mostrar(resultadoBusca, false);
    resultadoBusca.innerHTML = '';
    itensAlunos = [];
  }

  function renderizarAlunos(itens) {
    itensAlunos = itens;
    mostrar(resultadoBusca, true);

    if (!itens.length) {
      resultadoBusca.innerHTML = '<div class="upl-vazio">Nenhum aluno encontrado.</div>';
      return;
    }

    resultadoBusca.innerHTML = itens.map(function (aluno, indice) {
      return '<button type="button" class="upl-item-aluno" data-indice="' + indice + '">' +
               '<span class="upl-item-codigo">' + escaparHtml(aluno.codigo) + '</span>' +
               '<span class="upl-item-nome">' + escaparHtml(aluno.nome) + '</span>' +
               '<span class="upl-item-sexo">' + escaparHtml(aluno.sexo || '') + '</span>' +
             '</button>';
    }).join('');
  }

  function buscarAlunos(termo) {
    var q = termo.trim();
    if (reqAluno) reqAluno.abort();

    if (q === '') {
      esconderResultadosAluno();
      return;
    }

    var controle = new AbortController();
    reqAluno = controle;

    mostrar(resultadoBusca, true);
    resultadoBusca.innerHTML = '<div class="upl-vazio">Buscando...</div>';

    fetch(montarUrl({ acao: 'alunos', q: q }), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      signal: controle.signal
    })
      .then(lerJson)
      .then(function (dados) {
        if (reqAluno !== controle) return;
        if (!dados || dados.sucesso !== true) {
          throw new Error((dados && dados.mensagem) || 'Falha na busca');
        }
        renderizarAlunos(dados.itens || []);
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        mostrar(resultadoBusca, true);
        resultadoBusca.innerHTML = '<div class="upl-vazio">' +
          escaparHtml((err && err.message) || 'Não foi possível realizar a busca.') +
        '</div>';
      });
  }

  /* ============ Badge com o total de documentos do aluno ============ */
  function atualizarBadgeDocs(alunoId) {
    if (!alunoId) {
      mostrar(badgeDocs, false);
      return;
    }

    if (reqTotal) reqTotal.abort();
    var controle = new AbortController();
    reqTotal = controle;

    fetch(montarUrl({ acao: 'totalDocumentosAluno', alunoId: alunoId }), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      signal: controle.signal
    })
      .then(lerJson)
      .then(function (dados) {
        if (reqTotal !== controle) return;
        if (String(campoAlunoId.value) !== String(alunoId)) return;
        if (!dados || dados.sucesso !== true) return;

        totalDocs.textContent = String(dados.total || 0);
        mostrar(badgeDocs, true);
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        mostrar(badgeDocs, false);
      });
  }

  /* ============ Modal com a lista de documentos do aluno ============ */
  function modalDocsAberto() {
    return !!modalDocs && !modalDocs.hidden;
  }

  function abrirModalDocs() {
    if (!campoAlunoId.value || !modalDocs) return;

    focoAnterior = document.activeElement;
    modalLista.innerHTML = '<div class="upl-modal-vazio"><i class="ti ti-loader-2" aria-hidden="true"></i>Carregando documentos...</div>';
    modalContagem.textContent = '';
    mostrar(modalDocs, true);
    document.body.classList.add('aluno-modal-aberto');
    if (modalDialogo) modalDialogo.focus();

    if (reqDocs) reqDocs.abort();
    var controle = new AbortController();
    reqDocs = controle;
    var alunoId = campoAlunoId.value;

    fetch(montarUrl({ acao: 'documentosAluno', alunoId: alunoId }), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      signal: controle.signal
    })
      .then(lerJson)
      .then(function (dados) {
        if (reqDocs !== controle) return;
        if (!dados || dados.sucesso !== true) {
          throw new Error((dados && dados.mensagem) || 'Não foi possível carregar os documentos.');
        }
        renderizarDocs(dados.itens || []);
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        modalLista.innerHTML = '<div class="upl-modal-vazio"><i class="ti ti-alert-circle" aria-hidden="true"></i>' +
          escaparHtml((err && err.message) || 'Não foi possível carregar os documentos.') + '</div>';
      });
  }

  function renderizarDocs(itens) {
    var qtd = itens.length;
    modalContagem.textContent = qtd === 1 ? '1 documento cadastrado' : qtd + ' documentos cadastrados';

    if (!qtd) {
      modalLista.innerHTML = '<div class="upl-modal-vazio"><i class="ti ti-folder-off" aria-hidden="true"></i>Nenhum documento cadastrado para este aluno.</div>';
      return;
    }

    modalLista.innerHTML = itens.map(function (item) {
      return '<div class="upl-doc-item">' +
               '<div class="upl-doc-titulo">' + escaparHtml(item.documento || 'Documento não identificado') + '</div>' +
               '<div class="upl-doc-linha">' +
                 '<span><i class="ti ti-archive" aria-hidden="true"></i>' + escaparHtml(item.local || '-') + '</span>' +
                 '<span><i class="ti ti-folder" aria-hidden="true"></i>' + escaparHtml(item.pasta || '-') + '</span>' +
                 '<span><i class="ti ti-calendar" aria-hidden="true"></i>' + escaparHtml(item.dataUpload || '-') + '</span>' +
               '</div>' +
               '<div class="upl-doc-arquivo"><i class="ti ti-file" aria-hidden="true"></i> ' + escaparHtml(item.nomeArquivo || '-') + '</div>' +
             '</div>';
    }).join('');
  }

  function fecharModalDocs() {
    if (!modalDocsAberto()) return;
    if (reqDocs) reqDocs.abort();
    mostrar(modalDocs, false);
    document.body.classList.remove('aluno-modal-aberto');
    if (focoAnterior && typeof focoAnterior.focus === 'function') focoAnterior.focus();
  }

  if (badgeDocs) {
    badgeDocs.addEventListener('click', abrirModalDocs);
  }

  if (modalDocs) {
    modalDocs.addEventListener('mousedown', function (ev) {
      if (ev.target === modalDocs || ev.target.closest('[data-fechar]')) fecharModalDocs();
    });
  }

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && modalDocsAberto() && !document.querySelector('.swal2-container')) {
      fecharModalDocs();
    }
  });

  function selecionarAluno(aluno) {
    campoAlunoId.value = aluno.id;
    textoSelecionado.textContent = aluno.codigo + ' - ' + aluno.nome;
    if (modalNome) modalNome.textContent = aluno.codigo + ' · ' + aluno.nome;

    mostrar(blocoSelecionado, true);
    mostrar(blocoBuscaAluno, false);

    campoBuscaAluno.value = '';
    esconderResultadosAluno();

    resetarCamposDocumento();
    camposDocumento.disabled = false;
    btnGravar.disabled = false;

    totalDocs.textContent = '0';
    mostrar(badgeDocs, false);
    atualizarBadgeDocs(aluno.id);
  }

  function trocarAluno() {
    campoAlunoId.value = '';
    textoSelecionado.textContent = '';

    mostrar(blocoSelecionado, false);
    mostrar(blocoBuscaAluno, true);
    mostrar(badgeDocs, false);
    fecharModalDocs();

    esconderResultadosAluno();
    resetarCamposDocumento();
    camposDocumento.disabled = true;
    btnGravar.disabled = true;
    campoBuscaAluno.focus();
  }

  resultadoBusca.addEventListener('click', function (ev) {
    var item = ev.target.closest('.upl-item-aluno');
    if (!item) return;
    var aluno = itensAlunos[parseInt(item.dataset.indice, 10)];
    if (aluno) selecionarAluno(aluno);
  });

  campoBuscaAluno.addEventListener('input', function () {
    clearTimeout(debounceAluno);
    var valor = campoBuscaAluno.value;
    debounceAluno = setTimeout(function () {
      buscarAlunos(valor);
    }, 220);
  });

  btnTrocarAluno.addEventListener('click', trocarAluno);
  btnLimpar.addEventListener('click', trocarAluno);

  /* ============ Sugestões de pasta do aluno ============ */
  function esconderPastas() {
    mostrar(listaPastas, false);
    listaPastas.innerHTML = '';
    pastasAtuais = [];
  }

  function buscarPastas(termo) {
    var alunoId = campoAlunoId.value;
    if (!alunoId) {
      esconderPastas();
      return;
    }

    if (reqPasta) reqPasta.abort();
    var controle = new AbortController();
    reqPasta = controle;

    fetch(montarUrl({ acao: 'pastas', alunoId: alunoId, q: termo.trim() }), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      signal: controle.signal
    })
      .then(lerJson)
      .then(function (dados) {
        if (reqPasta !== controle) return;
        var itens = (dados && dados.itens) || [];
        if (!itens.length) {
          esconderPastas();
          return;
        }
        pastasAtuais = itens;
        listaPastas.innerHTML = itens.map(function (pasta, indice) {
          return '<button type="button" class="upl-item-pasta" data-indice="' + indice + '">' +
                   escaparHtml(pasta) +
                 '</button>';
        }).join('');
        mostrar(listaPastas, true);
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        esconderPastas();
      });
  }

  campoPasta.addEventListener('focus', function () {
    buscarPastas(campoPasta.value);
  });

  campoPasta.addEventListener('input', function () {
    clearTimeout(debouncePasta);
    var valor = campoPasta.value;
    debouncePasta = setTimeout(function () {
      buscarPastas(valor);
    }, 200);
  });

  campoPasta.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') esconderPastas();
  });

  listaPastas.addEventListener('click', function (ev) {
    var item = ev.target.closest('.upl-item-pasta');
    if (!item) return;
    campoPasta.value = pastasAtuais[parseInt(item.dataset.indice, 10)] || '';
    esconderPastas();
    campoPasta.focus();
  });

  document.addEventListener('click', function (ev) {
    if (wrapperPasta && !wrapperPasta.contains(ev.target)) esconderPastas();
  });

  /* ============ Arquivo ============ */
  campoArquivo.addEventListener('change', function () {
    var arquivo = campoArquivo.files && campoArquivo.files[0];
    if (!arquivo) {
      textoArquivo.textContent = 'Nenhum arquivo selecionado';
      return;
    }
    if (arquivo.size > TAMANHO_MAX) {
      campoArquivo.value = '';
      textoArquivo.textContent = 'Nenhum arquivo selecionado';
      avisar('warning', 'Atenção!', 'O arquivo deve ter no máximo 20 MB.');
      return;
    }
    textoArquivo.textContent = arquivo.name;
  });

  /* ============ Limpeza e envio ============ */
  function resetarCamposDocumento() {
    selectDocumento.value = '';
    selectLocal.value = '';
    campoPasta.value = '';
    campoNome.value = '';
    campoArquivo.value = '';
    textoArquivo.textContent = 'Nenhum arquivo selecionado';
    esconderPastas();
  }

  function enviarFormulario() {
    var conteudoOriginal = btnGravar.innerHTML;
    btnGravar.disabled = true;
    btnGravar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Enviando...';

    fetch(montarUrl({}), {
      method: 'POST',
      credentials: 'same-origin',
      body: new FormData(form),
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then(lerJson)
      .then(function (dados) {
        if (dados && dados.sucesso === true) {
          mostrarToast(
            dados.titulo || 'Cadastro realizado',
            dados.mensagem || 'Arquivo enviado com sucesso!'
          );
          resetarCamposDocumento();
          atualizarBadgeDocs(campoAlunoId.value);
        } else {
          avisar('error', (dados && dados.titulo) || 'Erro!', (dados && dados.mensagem) || 'Não foi possível enviar o arquivo.');
        }
      })
      .catch(function () {
        avisar('error', 'Erro!', 'Não foi possível enviar o arquivo. Verifique sua conexão.');
      })
      .finally(function () {
        btnGravar.innerHTML = conteudoOriginal;
        btnGravar.disabled = !campoAlunoId.value;
      });
  }

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();

    var pasta   = campoPasta.value.trim();
    var nome    = campoNome.value.trim();
    var arquivo = campoArquivo.files && campoArquivo.files[0];

    if (!campoAlunoId.value) {
      avisarCampo('Selecione um aluno antes de continuar.', null);
      return;
    }
    if (!selectDocumento.value) {
      avisarCampo('Selecione o tipo de documento.', selectDocumento);
      return;
    }
    if (!selectLocal.value) {
      avisarCampo('Selecione o local de armazenamento.', selectLocal);
      return;
    }
    if (pasta === '') {
      avisarCampo('Informe a pasta.', campoPasta);
      return;
    }
    if (pasta.length > 100) {
      avisarCampo('A pasta deve ter no máximo 100 caracteres.', campoPasta);
      return;
    }
    if (nome === '') {
      avisarCampo('Informe o nome do arquivo.', campoNome);
      return;
    }
    if (nome.length > 120) {
      avisarCampo('O nome do arquivo deve ter no máximo 120 caracteres.', campoNome);
      return;
    }
    if (!arquivo) {
      avisar('warning', 'Atenção!', 'Selecione um arquivo para enviar.');
      return;
    }

    enviarFormulario();
  });

  /* ============ Estado inicial ============ */
  mostrar(resultadoBusca, false);
  mostrar(blocoSelecionado, false);
  mostrar(listaPastas, false);
  mostrar(badgeDocs, false);
  mostrar(modalDocs, false);
  btnGravar.disabled = true;
})();