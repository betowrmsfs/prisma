(function () {
  'use strict';

  var inputPdf        = document.getElementById('inputPdfGerar');
  var labelPdf        = document.getElementById('btnEscolherPdfGerar');
  var infoArquivoEl   = document.getElementById('infoArquivoGerar');
  var formAreaEl      = document.getElementById('areaFormularioGerar');
  var arquivoAtivoEl  = document.getElementById('arquivoAtivoGerar');
  var botaoIniciar    = document.getElementById('btnIniciarGerar');
  var botaoLimpar     = document.getElementById('btnLimparConsoleGerar');
  var consoleEl       = document.getElementById('consoleGerar');
  var statusEl        = document.getElementById('statusGerar');

  if (!inputPdf || !botaoIniciar || !consoleEl) return;

  var arquivoSalvoNome = '';
  var FUNDO_CLARO      = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST      = 2600;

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

  function obterEndpointGerar() {
    var attr = botaoIniciar.getAttribute('data-endpoint');
    if (attr && attr.trim() !== '') {
      return attr.trim();
    }
    var scripts = document.getElementsByTagName('script');
    for (var i = scripts.length - 1; i >= 0; i--) {
      var src = scripts[i].getAttribute('src') || '';
      if (src.indexOf('scripts/gerar.js') !== -1) {
        return src.replace(/scripts\/gerar\.js.*$/, 'paginas/simulados/gerar.php');
      }
    }
    return '/prisma/paginas/simulados/gerar.php';
  }

  function montarUrl(paramsObj) {
    var base = obterEndpointGerar();
    var partes = [];
    for (var chave in paramsObj) {
      if (Object.prototype.hasOwnProperty.call(paramsObj, chave)) {
        partes.push(encodeURIComponent(chave) + '=' + encodeURIComponent(paramsObj[chave]));
      }
    }
    if (!partes.length) return base;
    return base + (base.indexOf('?') === -1 ? '?' : '&') + partes.join('&');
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

  function avisar(icone, titulo, htmlCorpo) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        Swal.fire(Object.assign({}, ALERTA_BASE, {
          icon: icone,
          title: titulo,
          html: htmlCorpo
        })).then(resolve);
      } else {
        window.alert(titulo);
        resolve();
      }
    });
  }

  function definirBotaoDesabilitado(el, desabilitado) {
    if (!el) return;
    el.disabled = !!desabilitado;
    el.classList.toggle('is-disabled', !!desabilitado);
    if (el.tagName === 'LABEL') {
      el.setAttribute('aria-disabled', desabilitado ? 'true' : 'false');
    }
  }

  function definirStatus(texto) {
    if (statusEl) statusEl.textContent = texto;
  }

  function definirFormularioLiberado(liberado) {
    if (formAreaEl) {
      formAreaEl.classList.toggle('gerar-formulario-bloqueado', !liberado);
      formAreaEl.classList.toggle('gerar-formulario-liberado', !!liberado);
    }
    definirBotaoDesabilitado(botaoIniciar, !liberado);
    definirBotaoDesabilitado(botaoLimpar, !liberado);
  }

  function extrairHtmlLog(htmlBruto) {
    var temp = document.createElement('div');
    temp.innerHTML = htmlBruto;
    var containerLog = temp.querySelector('#gerarLogSaida');
    return containerLog ? containerLog.innerHTML : htmlBruto;
  }

  definirFormularioLiberado(false);

  inputPdf.addEventListener('change', async function (e) {
    var lista = e.target.files || [];
    var arq = lista.length ? lista[0] : null;

    if (!arq) {
      arquivoSalvoNome = '';
      if (infoArquivoEl) infoArquivoEl.textContent = 'Nenhum PDF selecionado.';
      if (arquivoAtivoEl) arquivoAtivoEl.textContent = 'Nenhum arquivo gravado';
      definirFormularioLiberado(false);
      return;
    }

    var ehPdf = /\.pdf$/i.test(arq.name) || arq.type === 'application/pdf';
    if (!ehPdf) {
      inputPdf.value = '';
      arquivoSalvoNome = '';
      if (infoArquivoEl) infoArquivoEl.textContent = 'Selecione um arquivo com extensão .pdf.';
      if (arquivoAtivoEl) arquivoAtivoEl.textContent = 'Nenhum arquivo gravado';
      definirFormularioLiberado(false);
      await avisar('warning', 'Arquivo inválido', 'Por favor, selecione um arquivo com extensão <strong>.pdf</strong>.');
      return;
    }

    if (infoArquivoEl) infoArquivoEl.textContent = 'Gravando ' + arq.name + '...';
    definirBotaoDesabilitado(labelPdf, true);
    definirStatus('Gravando PDF na pasta...');

    var urlUpload = montarUrl({ acao: 'gravar_pdf' });
    var formData = new FormData();
    formData.append('pdf_cartao', arq);

    try {
      var resp = await fetch(urlUpload, {
        method: 'POST',
        body: formData,
        cache: 'no-store'
      });

      var textoResp = await resp.text();
      var dados = null;
      try {
        dados = JSON.parse(textoResp);
      } catch (eJson) {
        throw new Error('Resposta inesperada do servidor (HTTP ' + resp.status + ') em ' + urlUpload);
      }

      if (!resp.ok || !dados || !dados.ok) {
        throw new Error((dados && dados.mensagem) || ('Falha ao gravar PDF (HTTP ' + resp.status + ')'));
      }

      arquivoSalvoNome = dados.arquivo;
      if (infoArquivoEl) infoArquivoEl.textContent = 'Arquivo gravado: ' + arquivoSalvoNome;
      if (arquivoAtivoEl) arquivoAtivoEl.textContent = arquivoSalvoNome;
      definirFormularioLiberado(true);
      definirStatus('Pronto para processar');
      consoleEl.innerHTML = '<span class="gerar-console-vazio">Arquivo <strong>' + arquivoSalvoNome + '</strong> gravado em pdfs_originais/. Clique em "2. Iniciar processamento".</span>';
      await mostrarToast('PDF gravado', 'Arquivo ' + arquivoSalvoNome + ' salvo com sucesso.');
    } catch (erro) {
      arquivoSalvoNome = '';
      inputPdf.value = '';
      if (infoArquivoEl) infoArquivoEl.textContent = 'Falha ao gravar o PDF.';
      if (arquivoAtivoEl) arquivoAtivoEl.textContent = 'Nenhum arquivo gravado';
      definirFormularioLiberado(false);
      definirStatus('Aguardando PDF');
      await avisar('error', 'Erro ao gravar PDF', erro && erro.message ? erro.message : 'Não foi possível gravar o arquivo.');
    } finally {
      definirBotaoDesabilitado(labelPdf, false);
    }
  });

  if (botaoLimpar) {
    botaoLimpar.addEventListener('click', function () {
      if (!arquivoSalvoNome) return;
      consoleEl.innerHTML = '<span class="gerar-console-vazio">Console limpo. Clique em "2. Iniciar processamento" para executar novamente.</span>';
      definirStatus('Pronto para processar');
      mostrarToast('Console limpo', 'O log de saída foi limpo.');
    });
  }

  botaoIniciar.addEventListener('click', async function () {
    if (!arquivoSalvoNome) {
      await avisar('warning', 'PDF obrigatório', 'Selecione e grave um arquivo <strong>.pdf</strong> antes de iniciar.');
      return;
    }

    var urlExecucao = montarUrl({ executar: '1', arquivo: arquivoSalvoNome });

    definirBotaoDesabilitado(botaoIniciar, true);
    definirBotaoDesabilitado(botaoLimpar, true);
    definirBotaoDesabilitado(labelPdf, true);
    definirStatus('Processando PDF...');
    consoleEl.innerHTML = '<h3>Iniciando processamento dos gabaritos...</h3>';

    if (window.Swal) {
      Swal.fire(Object.assign({}, ALERTA_BASE, {
        title: 'Processando gabaritos…',
        allowOutsideClick: false,
        allowEscapeKey: false,
        showConfirmButton: false,
        html:
          '<div class="gerar-progresso-contador">Em andamento</div>' +
          '<progress class="gerar-progresso-barra"></progress>' +
          '<div class="gerar-progresso-detalhe">Extraindo dados do PDF e preenchendo marcações…</div>'
      }));
    }

    try {
      var resposta = await fetch(urlExecucao, {
        method: 'POST',
        cache: 'no-store',
        headers: {
          'X-Requested-With': 'XMLHttpRequest'
        }
      });

      if (!resposta.ok) {
        throw new Error('Falha HTTP ' + resposta.status + ' em ' + urlExecucao);
      }

      var textoResposta = await resposta.text();
      consoleEl.innerHTML = extrairHtmlLog(textoResposta);
      consoleEl.scrollTop = consoleEl.scrollHeight;
      definirStatus('Processamento concluído');

      if (window.Swal && Swal.isVisible()) {
        Swal.close();
      }

      await mostrarToast('Processamento concluído', 'Listagem gerada para ' + arquivoSalvoNome + '.');
    } catch (erro) {
      var msgErro = erro && erro.message ? erro.message : 'Erro inesperado ao processar.';
      consoleEl.innerHTML += '<br><span style="color:#f5d98a;">Erro: ' + msgErro + '</span>';
      definirStatus('Erro no processamento');

      if (window.Swal && Swal.isVisible()) {
        Swal.close();
      }

      await avisar('error', 'Erro no processamento', msgErro);
    } finally {
      definirBotaoDesabilitado(botaoIniciar, false);
      definirBotaoDesabilitado(botaoLimpar, false);
      definirBotaoDesabilitado(labelPdf, false);
    }
  });
})();