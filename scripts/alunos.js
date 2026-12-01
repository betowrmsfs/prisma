/* ==========================================================
   PRISMA - Listagem em cards, cadastro, exclusão e dados por seção
   Local: /prisma/scripts/alunos.js
   Salvar/excluir: paginas/administracao/salvar_alunos.php
   Dados:          paginas/administracao/dados_aluno.php
   Documentos:     paginas/administracao/ver_documento.php (abre em nova aba)
   Mensagens:      toast elegante para inclusão/alteração; SweetAlert2 em azul PRISMA para erros e exclusão
   ========================================================== */
(function () {
  'use strict';

  var modal     = document.getElementById('modalAluno');
  var form      = document.getElementById('formAluno');
  var botaoNovo = document.getElementById('btnNovoAluno');
  var grade     = document.getElementById('gridAlunos');

  if (!modal || !form || !botaoNovo) return;

  var tituloTexto   = document.getElementById('modalAlunoTitulo');
  var campoAcao     = document.getElementById('campoAcao');
  var campoId       = document.getElementById('campoId');
  var campoCodigo   = document.getElementById('campoCodigo');
  var campoNome     = document.getElementById('campoNome');
  var campoSexo     = document.getElementById('campoSexo');
  var campoSituacao = document.getElementById('campoSituacao');
  var botaoGravar   = document.getElementById('btnGravarAluno');

  var focoAnterior = null;

  /* Mesmo fundo claro e translúcido usado pelo modal de cadastro */
  var FUNDO_CLARO = 'rgba(241, 245, 249, 0.72)';

  /* Tempo em que o toast permanece visível antes da atualização da página (ms) */
  var TEMPO_TOAST = 2200;

  var ALERTA_ALUNO_BASE = {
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
   * Pasta da página atual (ex.: https://servidor/prisma/).
   * Todas as chamadas usam esta base, para que as URLs fiquem sempre completas e válidas.
   */
  var PAGINA_BASE = window.location.href.split('?')[0].replace(/[^\/]*$/, '');
  var URL_DADOS   = PAGINA_BASE + 'paginas/administracao/dados_aluno.php';
  var URL_SALVAR  = PAGINA_BASE + 'paginas/administracao/salvar_alunos.php';

  function escaparHtml(texto) {
    var div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
  }

  /* Aplica nos botões de exclusão do card a mesma cor vermelha do card de responsáveis */
  function aplicarEstiloLixeiraResponsavel() {
    var botoesExcluir = document.querySelectorAll('.aluno-acao-btn[data-acao="excluir"], .aluno-acao-btn.excluir');
    botoesExcluir.forEach(function (botao) {
      botao.classList.add('excluir');
      botao.style.color = '#dc2626';
      var icone = botao.querySelector('i');
      if (icone) {
        icone.style.color = '#dc2626';
      }
    });
  }

  aplicarEstiloLixeiraResponsavel();

  /* ============ Requisições ============ */

  /** Lê a resposta como texto e converte em JSON; mostra o trecho recebido se não for JSON */
  function lerJson(resposta) {
    return resposta.text().then(function (texto) {
      try {
        return JSON.parse(texto);
      } catch (e) {
        var trecho = String(texto).replace(/\s+/g, ' ').slice(0, 160);
        throw new Error('Resposta inválida do servidor (HTTP ' + resposta.status + '): ' + trecho);
      }
    });
  }

  /* ============ Toast elegante (inclusão e alteração) ============ */

  /** Injeta uma única vez os estilos e animações do toast */
  function garantirEstiloToast() {
    if (document.getElementById('aluno-toast-estilo')) return;

    var estilo = document.createElement('style');
    estilo.id = 'aluno-toast-estilo';
    estilo.textContent = [
      '.aluno-toast-area {',
      '  position: fixed; top: 22px; right: 22px; z-index: 2000;',
      '  pointer-events: none;',
      '}',
      '.aluno-toast {',
      '  position: relative; overflow: hidden;',
      '  width: 320px; max-width: calc(100vw - 44px);',
      '  display: flex; align-items: center; gap: 14px;',
      '  padding: 14px 16px 18px 18px;',
      '  border-radius: 14px;',
      '  background: var(--bg-700, #132c4e);',
      '  color: var(--text-100, #f1f5f9);',
      '  border: 0.5px solid var(--line-strong, rgba(255,255,255,0.12));',
      '  border-left: 4px solid var(--gold, #d4a94f);',
      '  box-shadow: 0 18px 40px rgba(15, 23, 42, 0.32), 0 0 0 1px rgba(212,169,79,0.12);',
      '  pointer-events: auto; cursor: pointer;',
      '  animation: aluno-toast-entrada 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;',
      '}',
      '.aluno-toast.is-saindo {',
      '  animation: aluno-toast-saida 0.35s ease-in both;',
      '}',
      '.aluno-toast-icone {',
      '  position: relative; flex-shrink: 0;',
      '  width: 42px; height: 42px; border-radius: 50%;',
      '  display: flex; align-items: center; justify-content: center;',
      '  background: linear-gradient(135deg, #34d399, #059669);',
      '  color: #ffffff; font-size: 22px;',
      '  box-shadow: 0 6px 16px rgba(16,185,129,0.35);',
      '  animation: aluno-toast-icone 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.15s both;',
      '}',
      '.aluno-toast-icone::after {',
      '  content: ""; position: absolute; inset: -6px; border-radius: 50%;',
      '  border: 2px solid rgba(16,185,129,0.45);',
      '  animation: aluno-toast-pulso 1.8s ease-out 0.6s infinite;',
      '}',
      '.aluno-toast-corpo { min-width: 0; display: flex; flex-direction: column; gap: 2px; }',
      '.aluno-toast-titulo {',
      '  font-size: 14px; font-weight: 600; letter-spacing: 0.01em;',
      '  color: var(--gold, #d4a94f);',
      '}',
      '.aluno-toast-texto { font-size: 13px; color: var(--text-200, #e2e8f0); line-height: 1.35; }',
      '.aluno-toast-barra {',
      '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
      '  background: rgba(212,169,79,0.15);',
      '}',
      '.aluno-toast-progresso {',
      '  height: 100%; width: 100%; transform-origin: left center;',
      '  background: linear-gradient(90deg, var(--gold, #d4a94f), #f5d98a);',
      '  animation: aluno-toast-progresso linear both;',
      '}',
      '@keyframes aluno-toast-entrada {',
      '  0%   { opacity: 0; transform: translateX(48px) scale(0.94); }',
      '  60%  { opacity: 1; transform: translateX(-6px) scale(1.01); }',
      '  100% { opacity: 1; transform: translateX(0) scale(1); }',
      '}',
      '@keyframes aluno-toast-saida {',
      '  to { opacity: 0; transform: translateX(48px) scale(0.96); }',
      '}',
      '@keyframes aluno-toast-icone {',
      '  0%   { transform: scale(0) rotate(-40deg); }',
      '  100% { transform: scale(1) rotate(0deg); }',
      '}',
      '@keyframes aluno-toast-pulso {',
      '  0%   { transform: scale(0.9); opacity: 0.9; }',
      '  100% { transform: scale(1.7); opacity: 0; }',
      '}',
      '@keyframes aluno-toast-progresso {',
      '  from { transform: scaleX(1); }',
      '  to   { transform: scaleX(0); }',
      '}',
      '@media (prefers-reduced-motion: reduce) {',
      '  .aluno-toast, .aluno-toast.is-saindo, .aluno-toast-icone, .aluno-toast-icone::after,',
      '  .aluno-toast-progresso { animation: none !important; }',
      '}'
    ].join('\n');

    document.head.appendChild(estilo);
  }

  /** Área fixa onde os toasts aparecem (criada uma única vez) */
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

  /**
   * Mostra o toast de sucesso.
   * Retorna uma Promise que resolve quando o toast sai da tela.
   */
  function mostrarToast(titulo, texto) {
    garantirEstiloToast();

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

      var temporizador = setTimeout(sair, TEMPO_TOAST);

      /* Clique fecha o toast antes do tempo */
      toast.addEventListener('click', sair);
    });
  }

  /* ============ Mensagens (SweetAlert2 no padrão azul PRISMA) ============ */
  function avisar(icone, titulo, texto) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        var config = Object.assign({}, ALERTA_ALUNO_BASE, {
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
        var config = Object.assign({}, ALERTA_ALUNO_BASE, {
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

  /* ============ Controle do modal de cadastro ============ */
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

  /* ============ Cadastro / alteração ============ */
  function abrirCadastro(dados, origem) {
    var alterando = !!dados;

    form.reset();
    campoAcao.value   = alterando ? 'alterar' : 'inserir';
    campoId.value     = alterando ? dados.id : '0';
    tituloTexto.textContent = alterando ? 'Alterar aluno' : 'Novo aluno';

    campoCodigo.value   = alterando ? dados.codigo : '';
    campoNome.value     = alterando ? dados.nome : '';
    campoSexo.value     = alterando ? dados.sexo : 'Não informado';
    campoSituacao.value = alterando ? dados.situacao : 'ATIVO';

    abrirModal(origem);
    campoNome.focus();
  }

  botaoNovo.addEventListener('click', function () {
    abrirCadastro(null, botaoNovo);
  });

  /* ============ Dados por seção (SweetAlert2) ============ */

  /** Cria um elemento com texto seguro (sem interpretar HTML) */
  function criar(tag, classe, texto) {
    var el = document.createElement(tag);
    if (classe) el.className = classe;
    if (texto !== undefined) el.textContent = texto;
    return el;
  }

  /** Mensagem de estado (carregando, vazio, erro) dentro do popup */
  function criarMensagem(texto, icone) {
    var box = criar('div', 'dados-mensagem');
    var i = criar('i', 'ti ' + (icone || 'ti-database-off'));
    i.setAttribute('aria-hidden', 'true');
    box.appendChild(i);
    box.appendChild(document.createTextNode(texto));
    return box;
  }

  /** Abre o arquivo em nova aba (caminho relativo ao site, vindo do servidor) */
  function abrirArquivo(caminhoRelativo) {
    var janela = window.open(PAGINA_BASE + caminhoRelativo, '_blank');
    if (janela) {
      try { janela.opener = null; } catch (e) { /* navegadores antigos */ }
    }
  }

  /** Botão "Visualizar" com ícone de olho */
  function criarBotaoVisualizar(caminhoRelativo) {
    var botao = criar('button', 'dados-arquivo-btn');
    botao.type = 'button';
    botao.style.flexShrink = '0';

    var i = criar('i', 'ti ti-eye');
    i.setAttribute('aria-hidden', 'true');

    botao.appendChild(i);
    botao.appendChild(criar('span', null, 'Visualizar'));

    botao.addEventListener('click', function () {
      abrirArquivo(caminhoRelativo);
    });

    return botao;
  }

  /** Procura um campo pelo rótulo exibido */
  function buscarCampo(registro, rotulo) {
    var encontrado = null;
    registro.campos.some(function (campo) {
      if (campo.rotulo === rotulo) {
        encontrado = campo;
        return true;
      }
      return false;
    });
    return encontrado;
  }

  /** Procura o primeiro campo de arquivo (botão Visualizar) do registro */
  function buscarArquivo(registro) {
    var encontrado = null;
    registro.campos.some(function (campo) {
      if (campo.tipo === 'arquivo' && campo.url) {
        encontrado = campo;
        return true;
      }
      return false;
    });
    return encontrado;
  }

  /** Estilo comum da linha horizontal (tipo, nome ou botão na mesma linha) */
  function estiloLinha(el) {
    el.style.display    = 'flex';
    el.style.alignItems = 'center';
    el.style.gap        = '12px';
  }

  /**
   * Documento: tipo (tabela documentos) e botão "Visualizar" na mesma linha.
   */
  function criarBlocoDocumento(registro, campoArquivo) {
    var campoTipo = buscarCampo(registro, 'Tipo');

    var bloco = criar('div', 'dados-bloco');
    estiloLinha(bloco);
    bloco.style.justifyContent = 'space-between';

    var tipo = criar('div', null, campoTipo ? campoTipo.valor : 'Documento');
    tipo.style.color      = 'var(--text-100)';
    tipo.style.fontSize   = '13px';
    tipo.style.fontWeight = '500';
    tipo.style.minWidth   = '0';
    tipo.style.wordBreak  = 'break-word';

    bloco.appendChild(tipo);
    bloco.appendChild(criarBotaoVisualizar(campoArquivo.url));

    return bloco;
  }

  /**
   * Filiação: tipo de parentesco (tabela filiacao) seguido do nome do responsável
   * (tabela responsaveis), na mesma linha.
   */
  function criarBlocoFiliacao(registro) {
    var campoTipo        = buscarCampo(registro, 'Tipo');
    var campoResponsavel = buscarCampo(registro, 'Responsável');

    var bloco = criar('div', 'dados-bloco');
    estiloLinha(bloco);

    var tipo = criar('span', null, campoTipo ? campoTipo.valor : '—');
    tipo.style.color      = 'var(--text-100)';
    tipo.style.fontSize   = '13px';
    tipo.style.fontWeight = '500';
    tipo.style.flexShrink = '0';

    var nome = criar('span', null, campoResponsavel ? campoResponsavel.valor : '—');
    nome.style.color     = 'var(--text-300)';
    nome.style.fontSize  = '13px';
    nome.style.minWidth  = '0';
    nome.style.wordBreak = 'break-word';

    bloco.appendChild(tipo);
    bloco.appendChild(nome);

    return bloco;
  }

  /** Monta o conteúdo do popup com os registros já tratados pelo servidor */
  function montarConteudo(r, nomeAluno, secao) {
    var raiz = criar('div');
    raiz.appendChild(criar('div', 'aluno-swal-subtitulo', 'Aluno: ' + nomeAluno));

    if (!r.sucesso) {
      raiz.appendChild(criarMensagem(r.mensagem || 'Não foi possível carregar os dados.', 'ti-alert-triangle'));
      if (r.detalhe) {
        raiz.appendChild(criar('div', 'aluno-swal-subtitulo', 'Detalhe técnico: ' + r.detalhe));
      }
      return raiz;
    }

    if (!r.registros || r.registros.length === 0) {
      raiz.appendChild(criarMensagem('Nenhum registro encontrado para este aluno.'));
      return raiz;
    }

    r.registros.forEach(function (registro) {
      // Documentos: tipo e botão lado a lado
      var campoArquivo = buscarArquivo(registro);
      if (campoArquivo) {
        raiz.appendChild(criarBlocoDocumento(registro, campoArquivo));
        return;
      }

      // Filiação: tipo e nome do responsável lado a lado
      if (secao === 'filiacao') {
        raiz.appendChild(criarBlocoFiliacao(registro));
        return;
      }

      // Demais seções: lista de rótulo e valor
      var bloco = criar('div', 'dados-bloco');
      var lista = criar('dl', 'dados-lista');

      registro.campos.forEach(function (campo) {
        lista.appendChild(criar('dt', null, campo.rotulo));
        lista.appendChild(criar('dd', null, campo.valor));
      });

      bloco.appendChild(lista);
      raiz.appendChild(bloco);
    });

    return raiz;
  }

  function abrirDados(botao) {
    if (!window.Swal) {
      window.alert('Não foi possível exibir os dados: biblioteca de alertas não carregada.');
      return;
    }

    var secao   = botao.dataset.secao;
    var idAluno = botao.dataset.id;
    var titulo  = botao.dataset.titulo;
    var card    = botao.closest('.aluno-card');
    var nomeEl  = card ? card.querySelector('.aluno-card-nome') : null;
    var nome    = nomeEl ? nomeEl.textContent : '';

    var url = URL_DADOS
            + '?secao=' + encodeURIComponent(secao)
            + '&id='    + encodeURIComponent(idAluno);

    Swal.fire({
      title: titulo,
      html: criarMensagem('Carregando dados…', 'ti-loader-2'),
      width: 640,
      showConfirmButton: true,
      confirmButtonText: 'Fechar',
      allowOutsideClick: true,
      backdrop: FUNDO_CLARO,
      customClass: {
        container:     'aluno-swal-container',
        popup:         'aluno-swal',
        title:         'aluno-swal-titulo',
        htmlContainer: 'aluno-swal-corpo',
        confirmButton: 'aluno-swal-botao'
      },
      didOpen: function () {
        fetch(url, { credentials: 'same-origin' })
          .then(lerJson)
          .then(function (r) {
            var corpo = Swal.getHtmlContainer();
            if (!corpo) return;
            corpo.textContent = '';
            corpo.appendChild(montarConteudo(r, nome, secao));
          })
          .catch(function (erro) {
            console.error('PRISMA dados do aluno:', erro);
            var corpo = Swal.getHtmlContainer();
            if (!corpo) return;
            corpo.textContent = '';
            corpo.appendChild(criarMensagem('Ocorreu um erro ao carregar os dados.', 'ti-alert-triangle'));
            corpo.appendChild(criar('div', 'aluno-swal-subtitulo',
              'Detalhe: ' + (erro && erro.message ? erro.message : String(erro))));
            corpo.appendChild(criar('div', 'aluno-swal-subtitulo', 'Endereço: ' + url));
          });
      }
    });
  }

  /* ============ Exclusão ============ */
  function excluirAluno(botao) {
    var id   = botao.dataset.id;
    var nome = botao.dataset.nome;

    confirmar('Tem certeza?', 'O aluno "' + nome + '" será excluído permanentemente.').then(function (ok) {
      if (!ok) return;

      var dados = new FormData();
      dados.append('acao', 'excluir');
      dados.append('id', id);

      fetch(URL_SALVAR, {
        method: 'POST',
        credentials: 'same-origin',
        body: dados
      })
        .then(lerJson)
        .then(function (r) {
          if (r.sucesso) {
            return avisar('success', 'Excluído!', r.mensagem).then(function () {
              window.location.reload();
            });
          }
          return avisar('error', 'Erro!', r.mensagem || 'Não foi possível excluir o aluno.');
        })
        .catch(function (erro) {
          console.error('PRISMA excluir aluno:', erro);
          return avisar('error', 'Erro!', 'Ocorreu um erro na requisição.');
        });
    });
  }

  /* ============ Eventos da grade (delegação) ============ */
  if (grade) {
    grade.addEventListener('click', function (ev) {
      var botao = ev.target.closest('button');
      if (!botao) return;

      if (botao.dataset.secao) {
        abrirDados(botao);
        return;
      }

      switch (botao.dataset.acao) {
        case 'alterar':
          abrirCadastro({
            id:       botao.dataset.id,
            codigo:   botao.dataset.codigo,
            nome:     botao.dataset.nome,
            sexo:     botao.dataset.sexo,
            situacao: botao.dataset.situacao
          }, botao);
          break;
        case 'excluir':
          excluirAluno(botao);
          break;
      }
    });
  }

  /* ============ Fechamento do modal de cadastro ============ */
  modal.addEventListener('mousedown', function (ev) {
    if (ev.target === modal || ev.target.closest('[data-fechar]')) fecharModal();
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape' || document.querySelector('.swal2-container')) return;
    if (!modal.hidden) fecharModal();
  });

  /* ============ Envio do cadastro (inclusão e alteração) ============ */
  form.addEventListener('submit', function (ev) {
    ev.preventDefault();

    if (campoNome.value.trim() === '') {
      avisar('warning', 'Informe o nome do aluno.').then(function () {
        campoNome.focus();
      });
      return;
    }

    // Define a mensagem antes do envio, conforme a operação escolhida
    var eraAlteracao = campoAcao.value === 'alterar';

    botaoGravar.disabled = true;

    fetch(URL_SALVAR, {
      method: 'POST',
      credentials: 'same-origin',
      body: new FormData(form)
    })
      .then(lerJson)
      .then(function (r) {
        if (r.sucesso) {
          fecharModal();
          var titulo = eraAlteracao ? 'Alteração salva' : 'Cadastro realizado';
          var texto  = eraAlteracao ? 'Aluno alterado com sucesso!' : 'Aluno inserido com sucesso!';
          return mostrarToast(titulo, texto).then(function () {
            window.location.reload();
          });
        }
        return avisar('error', 'Erro!', r.mensagem || 'Não foi possível salvar o aluno.');
      })
      .catch(function (erro) {
        console.error('PRISMA salvar aluno:', erro);
        return avisar('error', 'Erro!', 'Ocorreu um erro na requisição.');
      })
      .then(function () {
        botaoGravar.disabled = false;
      });
  });
})();