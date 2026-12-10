/* PRISMA - Anulação de Questão | /prisma/scripts/anula.js */
(function () {
  'use strict';

  function el(id) { return document.getElementById(id); }

  var form          = el('formAnula');
  var selectPeriodo = el('selectPeriodo');
  var selectCelula  = el('selectCelula');
  var selectProva   = el('selectProva');
  var campoQuestao  = el('campoQuestao');
  var botaoAnular   = el('btnAnular');

  if (!form) return;

  var FUNDO_CLARO  = 'rgba(11, 29, 54, 0.78)';
  var TEMPO_TOAST  = 3500;

  var ALERTA_BASE = {
    width: 'auto',
    heightAuto: false,
    scrollbarPadding: false,
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_CLARO,
    showClass: { popup: 'swal-fil-entrada' },
    customClass: {
      container: 'swal-fil-container swal-anula',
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

  /* ============ Comunicação sem recarregar a página ============ */
  function requisitar(ajax, params, opcoes) {
    var url = 'blank.php?' + new URLSearchParams(Object.assign({ pagina: 'simulados/anula', ajax: ajax }, params));
    return fetch(url, opcoes)
      .then(function (resp) { return resp.text(); })
      .then(function (texto) {
        var achado = texto.match(/<!--JSON-->([\s\S]*?)<!--\/JSON-->/);
        if (!achado) throw new Error('Resposta inválida do servidor');
        return JSON.parse(achado[1]);
      });
  }

  /* ============ Filtros em cascata ============ */
  function limparSelect(select) {
    select.length = 1;
    select.value = '';
    select.disabled = true;
  }

  function carregarOpcoes(ajax, select) {
    var periodo = selectPeriodo.value;
    var celula = selectCelula.value;

    requisitar(ajax, { periodo: periodo, celula: celula })
      .then(function (itens) {
        if (periodo !== selectPeriodo.value || celula !== selectCelula.value) return;
        limparSelect(select);
        itens.forEach(function (item) { select.add(new Option(item.descricao, item.id)); });
        select.disabled = itens.length === 0;
        if (!itens.length) avisar('warning', 'Atenção!', 'Nenhum resultado para este filtro.');
      })
      .catch(function () { avisar('error', 'Erro!', 'Não foi possível carregar as opções.'); });
  }

  selectPeriodo.addEventListener('change', function () {
    limparSelect(selectCelula);
    limparSelect(selectProva);
    if (selectPeriodo.value) carregarOpcoes('celulas', selectCelula);
  });

  selectCelula.addEventListener('change', function () {
    limparSelect(selectProva);
    if (selectCelula.value) carregarOpcoes('provas', selectProva);
  });

  el('btnLimpar').addEventListener('click', function () {
    form.reset();
    limparSelect(selectCelula);
    limparSelect(selectProva);
  });

  /* ============ Anulação / ajuste ============ */
  function enviar() {
    botaoAnular.disabled = true;
    return requisitar('anular', {}, { method: 'POST', body: new FormData(form) })
      .catch(function () {
        return { tipo: 'erro', titulo: 'Erro!', texto: 'Não foi possível confirmar o ajuste. Confira os dados antes de repetir.' };
      })
      .then(function (r) {
        botaoAnular.disabled = false;
        return r;
      });
  }

  function mostrarResultado(r) {
    if (r.tipo === 'sucesso') {
      if (window.Swal) Swal.close();
      mostrarToast(r.titulo, r.texto);
    } else {
      avisar(r.tipo === 'erro' ? 'error' : 'warning', r.titulo, r.texto);
    }
  }

  function marcado(nome) {
    return form.querySelector('[name="' + nome + '"]:checked');
  }

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var questao = Number(campoQuestao.value);

    if (!selectProva.value || !marcado('cor') || !marcado('lingua') || !marcado('pontuacao')) {
      avisar('warning', 'Atenção!', 'Preencha todos os campos antes de aplicar o ajuste.');
      return;
    }
    if (!Number.isInteger(questao) || questao < 1 || questao > 100) {
      avisar('warning', 'Atenção!', 'Informe o número da questão, de 1 a 100.');
      return;
    }

    var texto = 'A questão Q' + questao + ' da prova "' + selectProva.options[selectProva.selectedIndex].text +
      '" (' + marcado('cor').parentNode.textContent.trim() + ', ' + marcado('lingua').parentNode.textContent.trim() +
      ') receberá ' + marcado('pontuacao').parentNode.textContent.trim() +
      ' em todas as séries. Isso não pode ser desfeito.';

    if (!window.Swal) {
      if (window.confirm('Aplicar ajuste? ' + texto)) enviar().then(mostrarResultado);
      return;
    }

    Swal.fire(Object.assign({}, ALERTA_BASE, {
      icon: 'warning',
      title: 'Aplicar ajuste?',
      text: texto,
      showCancelButton: true,
      reverseButtons: true,
      focusCancel: true,
      confirmButtonText: 'Sim, aplicar',
      showLoaderOnConfirm: true,
      allowOutsideClick: function () { return !Swal.isLoading(); },
      allowEscapeKey: function () { return !Swal.isLoading(); },
      preConfirm: enviar
    })).then(function (res) {
      if (res.isConfirmed) mostrarResultado(res.value);
    });
  });
})();