/* ==========================================================
   PRISMA - Ocorrências > Tipos de Ocorrências
   Local: /prisma/scripts/tipos.js
   ========================================================== */
(function () {
  'use strict';

  var modal          = document.getElementById('modalOc');
  var form           = document.getElementById('formOc');
  var botaoNovo      = document.getElementById('btnNovoOc');
  var tituloTexto    = document.getElementById('modalOcTitulo');
  var campoAcao      = document.getElementById('campoAcaoOc');
  var campoId        = document.getElementById('campoIdOc');
  var campoDescricao = document.getElementById('campoDescricaoOc');
  var campoImagem    = document.getElementById('campoImagemOc');
  var boxPreview     = document.getElementById('boxPreviewOc');
  var imgPreview     = document.getElementById('imgPreviewOc');
  var txtPreview     = document.getElementById('txtPreviewOc');
  var botaoGravar    = document.getElementById('btnGravarOc');

  if (!modal || !form || !botaoNovo) return;

  var focoAnterior = null;
  var FUNDO_CLARO  = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST  = 2200;
  var URL_ENDPOINT = modal.getAttribute('data-endpoint') || 'paginas/ocorrencias/tipos.php';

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

  function interpretarResposta(resposta) {
    return resposta.text().then(function (texto) {
      try {
        return { okHttp: resposta.ok, json: JSON.parse(texto), raw: texto };
      } catch (e) {
        return { okHttp: resposta.ok, json: null, raw: texto };
      }
    });
  }

  function areaToast() {
    var area = document.getElementById('oc-toast-area');
    if (!area) {
      area = document.createElement('div');
      area.id = 'oc-toast-area';
      area.className = 'oc-toast-area';
      document.body.appendChild(area);
    }
    return area;
  }

  function mostrarToast(titulo, texto) {
    return new Promise(function (resolve) {
      var toast = document.createElement('div');
      toast.className = 'oc-toast';
      toast.setAttribute('role', 'status');
      toast.setAttribute('aria-live', 'polite');

      var icone = document.createElement('div');
      icone.className = 'oc-toast-icone';
      var i = document.createElement('i');
      i.className = 'ti ti-check';
      i.setAttribute('aria-hidden', 'true');
      icone.appendChild(i);

      var corpo = document.createElement('div');
      corpo.className = 'oc-toast-corpo';
      var tituloEl = document.createElement('span');
      tituloEl.className = 'oc-toast-titulo';
      tituloEl.textContent = titulo;
      var textoEl = document.createElement('span');
      textoEl.className = 'oc-toast-texto';
      textoEl.textContent = texto;
      corpo.appendChild(tituloEl);
      corpo.appendChild(textoEl);

      var barra = document.createElement('div');
      barra.className = 'oc-toast-barra';
      var progresso = document.createElement('div');
      progresso.className = 'oc-toast-progresso';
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
          confirmButtonText: 'Sim, excluir',
          cancelButtonText: 'Cancelar'
        });
        Swal.fire(config).then(function (res) { resolve(!!res.isConfirmed); });
      } else {
        resolve(window.confirm(titulo + '\n' + texto));
      }
    });
  }

  function abrirModal(origem) {
    focoAnterior = origem || document.activeElement;
    modal.hidden = false;
    document.body.classList.add('oc-modal-aberto');
  }

  function fecharModal() {
    if (modal.hidden) return;
    modal.hidden = true;
    document.body.classList.remove('oc-modal-aberto');
    if (focoAnterior && typeof focoAnterior.focus === 'function') {
      focoAnterior.focus();
    }
  }

  function abrirCadastro(dados, origem) {
    var alterando = !!dados;

    form.reset();
    campoAcao.value         = alterando ? 'editar' : 'cadastrar';
    campoId.value           = alterando ? dados.id : '0';
    tituloTexto.textContent = alterando ? 'Alterar tipo' : 'Novo tipo';
    campoDescricao.value    = alterando ? dados.descricao : '';

    if (alterando && dados.imagem) {
      imgPreview.src = dados.imagem;
      txtPreview.textContent = 'Imagem atual cadastrada';
      boxPreview.style.display = 'flex';
    } else {
      imgPreview.src = '';
      boxPreview.style.display = 'none';
    }

    abrirModal(origem);
    campoDescricao.focus();
  }

  botaoNovo.addEventListener('click', function () {
    abrirCadastro(null, botaoNovo);
  });

  if (campoImagem) {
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
  }

  function excluirRegistro(botao) {
    var id        = botao.dataset.id;
    var descricao = botao.dataset.descricao;

    confirmar('Tem certeza?', 'O tipo "' + descricao + '" será excluído permanentemente.').then(function (ok) {
      if (!ok) return;

      var dados = new FormData();
      dados.append('action', 'excluir');
      dados.append('id', id);

      fetch(URL_ENDPOINT, { method: 'POST', credentials: 'same-origin', body: dados })
        .then(interpretarResposta)
        .then(function (res) {
          var htmlRetornado = typeof res.raw === 'string' && res.raw.indexOf('<!DOCTYPE html>') !== -1;
          if ((res.json && res.json.sucesso) || (res.okHttp && htmlRetornado)) {
            var msg = (res.json && res.json.mensagem) ? res.json.mensagem : 'Tipo excluído com sucesso!';
            return avisar('success', 'Excluído!', msg).then(function () {
              window.location.reload();
            });
          }
          var erroMsg = (res.json && res.json.mensagem) ? res.json.mensagem : 'Não foi possível excluir o tipo.';
          return avisar('error', 'Erro!', erroMsg);
        })
        .catch(function (erro) {
          console.error('PRISMA excluir tipo:', erro);
          return avisar('error', 'Erro!', 'Ocorreu um erro na requisição.');
        });
    });
  }

  document.addEventListener('click', function (ev) {
    var botao = ev.target.closest('[data-acao]');
    if (!botao) return;

    if (botao.dataset.acao === 'alterar') {
      abrirCadastro({
        id:        botao.dataset.id,
        descricao: botao.dataset.descricao,
        imagem:    botao.dataset.imagem
      }, botao);
    } else if (botao.dataset.acao === 'excluir') {
      excluirRegistro(botao);
    }
  });

  modal.addEventListener('mousedown', function (ev) {
    if (ev.target === modal || ev.target.closest('[data-fechar]')) fecharModal();
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape' || document.querySelector('.swal2-container')) return;
    if (!modal.hidden) fecharModal();
  });

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();

    if (campoDescricao.value.trim() === '') {
      avisar('warning', 'Atenção', 'Informe a descrição do tipo.').then(function () {
        campoDescricao.focus();
      });
      return;
    }

    var eraAlteracao = campoAcao.value === 'editar';
    botaoGravar.disabled = true;

    fetch(URL_ENDPOINT, {
      method: 'POST',
      credentials: 'same-origin',
      body: new FormData(form)
    })
      .then(interpretarResposta)
      .then(function (res) {
        var htmlRetornado = typeof res.raw === 'string' && res.raw.indexOf('<!DOCTYPE html>') !== -1;

        if ((res.json && res.json.sucesso) || (res.okHttp && htmlRetornado)) {
          fecharModal();
          var titulo = eraAlteracao ? 'Alteração salva' : 'Cadastro realizado';
          var msg = (res.json && res.json.mensagem)
            ? res.json.mensagem
            : (eraAlteracao ? 'Tipo atualizado com sucesso!' : 'Tipo cadastrado com sucesso!');
          return mostrarToast(titulo, msg).then(function () {
            window.location.reload();
          });
        }

        var erroMsg = (res.json && res.json.mensagem)
          ? res.json.mensagem
          : 'Não foi possível salvar o tipo.';
        return avisar('error', 'Erro!', erroMsg);
      })
      .catch(function (erro) {
        console.error('PRISMA salvar tipo:', erro);
        return avisar('error', 'Erro!', 'Ocorreu um erro na requisição.');
      })
      .then(function () {
        botaoGravar.disabled = false;
      });
  });
})();