/* PRISMA - Corretor de Provas | /prisma/scripts/corrigir.js */
(function () {
  'use strict';

  function el(id) { return document.getElementById(id); }

  var form            = el('formCorrigir');
  var selectPeriodo   = el('selectPeriodo');
  var selectCelula    = el('selectCelula');
  var selectProva     = el('selectProva');
  var switchTipo      = el('switchTipo');
  var botaoCorrigir   = el('btnCorrigir');
  var botaoConfigurar = el('btnConfigurar');
  var modal           = el('modalMultiplas');
  var lista           = el('listaMultiplas');

  if (!form || !modal) return;

  var FUNDO_CLARO  = 'rgba(11, 29, 54, 0.78)';
  var TEMPO_TOAST  = 3500;
  var focoAnterior = null;
  var multiplas    = {};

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
      container: 'swal-fil-container swal-corrigir',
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
    var url = 'blank.php?' + new URLSearchParams(Object.assign({ pagina: 'simulados/corrigir', ajax: ajax }, params));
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

  switchTipo.addEventListener('change', function () {
    botaoConfigurar.hidden = !switchTipo.checked;
    if (switchTipo.checked) abrirModal();
  });

  function contarMultiplas() {
    el('qtdMultiplas').textContent = Object.keys(multiplas).length;
  }

  el('btnLimpar').addEventListener('click', function () {
    form.reset();
    limparSelect(selectCelula);
    limparSelect(selectProva);
    botaoConfigurar.hidden = true;
    multiplas = {};
    contarMultiplas();
  });

  /* ============ Modal: várias respostas por questão ============ */
  function adicionarLinha(numero, marcadas) {
    var linha = document.createElement('div');
    linha.className = 'corrigir-linha';

    var campo = document.createElement('input');
    campo.type = 'number';
    campo.className = 'aluno-input';
    campo.min = 1;
    campo.max = 100;
    campo.placeholder = 'Nº';
    campo.setAttribute('aria-label', 'Número da questão');
    campo.value = numero || '';
    linha.appendChild(campo);

    var grupo = document.createElement('div');
    grupo.className = 'corrigir-letras';
    ['A', 'B', 'C', 'D', 'E'].forEach(function (letra) {
      var botao = document.createElement('button');
      botao.type = 'button';
      botao.textContent = letra;
      botao.setAttribute('aria-pressed', String((marcadas || []).indexOf(letra) >= 0));
      botao.addEventListener('click', function () {
        botao.setAttribute('aria-pressed', String(botao.getAttribute('aria-pressed') !== 'true'));
      });
      grupo.appendChild(botao);
    });
    linha.appendChild(grupo);

    var remover = document.createElement('button');
    remover.type = 'button';
    remover.className = 'aluno-acao-btn excluir';
    remover.setAttribute('aria-label', 'Remover questão');
    remover.innerHTML = '<i class="ti ti-trash" aria-hidden="true"></i>';
    remover.addEventListener('click', function () { linha.remove(); });
    linha.appendChild(remover);

    lista.appendChild(linha);
    return campo;
  }

  function abrirModal() {
    focoAnterior = document.activeElement;
    lista.innerHTML = '';
    Object.keys(multiplas).forEach(function (n) { adicionarLinha(n, multiplas[n]); });
    if (!lista.children.length) adicionarLinha();
    modal.hidden = false;
    document.body.classList.add('aluno-modal-aberto');
    lista.querySelector('input').focus();
  }

  function fecharModal() {
    if (modal.hidden) return;
    modal.hidden = true;
    document.body.classList.remove('aluno-modal-aberto');
    if (focoAnterior) focoAnterior.focus();
  }

  botaoConfigurar.addEventListener('click', abrirModal);
  el('btnAddQuestao').addEventListener('click', function () { adicionarLinha().focus(); });

  modal.addEventListener('click', function (ev) {
    if (ev.target === modal || ev.target.closest('[data-fechar]')) fecharModal();
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && !document.querySelector('.swal2-container')) fecharModal();
  });

  el('btnSalvarMultiplas').addEventListener('click', function () {
    var novas = {};
    var erro = '';

    Array.prototype.forEach.call(lista.children, function (linha) {
      var texto = linha.querySelector('input').value;
      var numero = Number(texto);
      var letras = Array.prototype.map.call(
        linha.querySelectorAll('[aria-pressed="true"]'),
        function (b) { return b.textContent; }
      );
      if (!texto && !letras.length) return; // linha em branco é ignorada

      if (!Number.isInteger(numero) || numero < 1 || numero > 100) {
        erro = 'Informe o número da questão, de 1 a 100.';
      } else if (!letras.length) {
        erro = 'Marque as respostas corretas da questão ' + numero + '.';
      } else {
        /* a mesma questão em duas linhas: as respostas são somadas */
        novas[numero] = Array.from(new Set((novas[numero] || []).concat(letras))).sort();
      }
    });

    if (erro) {
      avisar('warning', 'Atenção!', erro);
      return;
    }
    multiplas = novas;
    contarMultiplas();
    fecharModal();
    if (Object.keys(novas).length) mostrarToast('Pronto!', 'Respostas aplicadas.');
  });

  /* ============ Correção ============ */
  function enviar() {
    var dados = new FormData(form);
    dados.set('multiplas', JSON.stringify(multiplas));
    botaoCorrigir.disabled = true;
    return requisitar('corrigir', {}, { method: 'POST', body: dados })
      .catch(function () {
        return { tipo: 'erro', titulo: 'Erro!', texto: 'Não foi possível confirmar a correção. Confira os dados antes de repetir.' };
      })
      .then(function (r) {
        botaoCorrigir.disabled = false;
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

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var faltando = Array.prototype.some.call(form.querySelectorAll('select'), function (s) { return !s.value; });
    if (faltando || !form.querySelector('[name="cor"]:checked') || !form.querySelector('[name="lingua"]:checked')) {
      avisar('warning', 'Atenção!', 'Preencha todos os campos antes de corrigir.');
      return;
    }

    var texto = 'As letras serão substituídas por 0 ou 1 e isso não pode ser desfeito.';
    if (switchTipo.checked) {
      var numeros = Object.keys(multiplas);
      if (!numeros.length) {
        abrirModal();
        return;
      }
      texto = 'Várias respostas: ' + numeros.map(function (n) {
        return 'Q' + n + ' (' + multiplas[n].join(', ') + ')';
      }).join('; ') + '. ' + texto;
    }

    if (!window.Swal) {
      if (window.confirm('Corrigir provas? ' + texto)) enviar().then(mostrarResultado);
      return;
    }

    /* o mesmo popup mostra o carregamento, sem fechar e abrir outro */
    Swal.fire(Object.assign({}, ALERTA_BASE, {
      icon: 'warning',
      title: 'Corrigir provas?',
      text: texto,
      showCancelButton: true,
      reverseButtons: true,
      focusCancel: true,
      confirmButtonText: 'Sim, corrigir',
      showLoaderOnConfirm: true,
      allowOutsideClick: function () { return !Swal.isLoading(); },
      allowEscapeKey: function () { return !Swal.isLoading(); },
      preConfirm: enviar
    })).then(function (res) {
      if (res.isConfirmed) mostrarResultado(res.value);
    });
  });
})();