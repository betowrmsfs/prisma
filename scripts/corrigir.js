(function () {
  'use strict';

  function el(id) { return document.getElementById(id); }

  var form            = el('formCorrigir');
  var selectPeriodo   = el('selectPeriodo');
  var selectCelula    = el('selectCelula');
  var selectProva     = el('selectProva');
  var selectSerie     = el('selectSerie');
  var switchTipo      = el('switchTipo');
  var botaoCorrigir   = el('btnCorrigir');
  var botaoConfigurar = el('btnConfigurar');
  var botaoLimpar     = el('btnLimpar');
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
    if (!select) return;
    select.length = 1;
    select.value = '';
    select.disabled = true;
  }

  function carregarOpcoes(ajax, select) {
    var periodo = selectPeriodo ? selectPeriodo.value : '';
    var celula = selectCelula ? selectCelula.value : '';

    if (ajax === 'provas' && (!periodo || !celula)) {
      limparSelect(select);
      return;
    }

    requisitar(ajax, { periodo: periodo, celula: celula })
      .then(function (itens) {
        if ((selectPeriodo && periodo !== selectPeriodo.value) || (selectCelula && celula !== selectCelula.value)) return;
        limparSelect(select);
        itens.forEach(function (item) { select.add(new Option(item.descricao, item.id)); });
        select.disabled = itens.length === 0;
        if (!itens.length) avisar('warning', 'Atenção!', 'Nenhum resultado para este filtro.');
      })
      .catch(function () { avisar('error', 'Erro!', 'Não foi possível carregar as opções.'); });
  }

  if (selectPeriodo) {
    selectPeriodo.addEventListener('change', function () {
      limparSelect(selectCelula);
      limparSelect(selectProva);
      limparSelect(selectSerie);
      if (selectPeriodo.value) carregarOpcoes('celulas', selectCelula);
    });
  }

  if (selectCelula) {
    selectCelula.addEventListener('change', function () {
      limparSelect(selectProva);
      limparSelect(selectSerie);
      if (selectCelula.value) {
        if (selectPeriodo && selectPeriodo.value) carregarOpcoes('provas', selectProva);
        carregarOpcoes('series', selectSerie);
      }
    });
  }

  if (switchTipo) {
    switchTipo.addEventListener('change', function () {
      if (botaoConfigurar) botaoConfigurar.hidden = !switchTipo.checked;
      if (switchTipo.checked) abrirModal();
    });
  }

  function contarMultiplas() {
    var qtd = el('qtdMultiplas');
    if (qtd) qtd.textContent = Object.keys(multiplas).length;
  }

  if (botaoLimpar) {
    botaoLimpar.addEventListener('click', function () {
      form.reset();
      limparSelect(selectCelula);
      limparSelect(selectProva);
      limparSelect(selectSerie);
      if (botaoConfigurar) botaoConfigurar.hidden = true;
      multiplas = {};
      contarMultiplas();
    });
  }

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

  if (botaoConfigurar) botaoConfigurar.addEventListener('click', abrirModal);
  if (el('btnAddQuestao')) el('btnAddQuestao').addEventListener('click', function () { adicionarLinha().focus(); });

  modal.addEventListener('click', function (ev) {
    if (ev.target === modal || ev.target.closest('[data-fechar]')) fecharModal();
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && !document.querySelector('.swal2-container')) fecharModal();
  });

  if (el('btnSalvarMultiplas')) {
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
  }

  /* ============ Correção ============ */
  function textoSelect(select) {
    if (!select || !select.value) return '';
    var opt = select.options[select.selectedIndex];
    return opt ? opt.textContent.trim() : select.value;
  }

  function textoRadio(radio) {
    if (!radio || !radio.parentElement) return radio ? radio.value : '';
    return radio.parentElement.textContent.trim();
  }

  function obterParametrosSelecionados() {
    var corMarcada = form.querySelector('[name="cor"]:checked');
    var linguaMarcada = form.querySelector('[name="lingua"]:checked');
    return {
      periodo: selectPeriodo ? selectPeriodo.value : '',
      periodoTexto: textoSelect(selectPeriodo),
      celula: selectCelula ? selectCelula.value : '',
      celulaTexto: textoSelect(selectCelula),
      prova: selectProva ? selectProva.value : '',
      provaTexto: textoSelect(selectProva),
      serie: selectSerie ? selectSerie.value : '',
      serieTexto: textoSelect(selectSerie),
      cor: corMarcada ? corMarcada.value : '',
      corTexto: textoRadio(corMarcada),
      lingua: linguaMarcada ? linguaMarcada.value : '',
      linguaTexto: textoRadio(linguaMarcada)
    };
  }

  function montarResumoHtml(params, numerosMultiplas) {
    var itens = [
      ['Período', params.periodoTexto + ' (' + params.periodo + ')'],
      ['Célula', params.celulaTexto + ' (' + params.celula + ')'],
      ['Prova', params.provaTexto + ' (' + params.prova + ')'],
      ['Série', params.serieTexto + ' (' + params.serie + ')'],
      ['Cor / Caderno', params.corTexto + ' (' + params.cor + ')'],
      ['Língua', params.linguaTexto + ' (' + params.lingua + ')']
    ];

    var linhas = itens.map(function (par) {
      return '<li><strong>' + escaparHtml(par[0]) + ':</strong> ' + escaparHtml(par[1]) + '</li>';
    }).join('');

    var extraMultiplas = '';
    if (numerosMultiplas && numerosMultiplas.length) {
      var descMultiplas = numerosMultiplas.map(function (n) {
        return 'Q' + n + ' (' + multiplas[n].join(', ') + ')';
      }).join('; ');
      extraMultiplas = '<p class="swal-fil-intro"><strong>Várias respostas:</strong> ' + escaparHtml(descMultiplas) + '</p>';
    }

    return (
      '<div class="swal-fil-intro">' +
      '<p>Confira os parâmetros selecionados antes de confirmar:</p>' +
      '<ul style="text-align:left;margin:8px 0 10px 18px;padding:0;list-style:disc;">' + linhas + '</ul>' +
      extraMultiplas +
      '<p>As letras serão substituídas por 0 ou 1 e isso não pode ser desfeito.</p>' +
      '</div>'
    );
  }

  function montarResumoTexto(params, numerosMultiplas) {
    var partes = [
      'Período: ' + params.periodoTexto + ' (' + params.periodo + ')',
      'Célula: ' + params.celulaTexto + ' (' + params.celula + ')',
      'Prova: ' + params.provaTexto + ' (' + params.prova + ')',
      'Série: ' + params.serieTexto + ' (' + params.serie + ')',
      'Cor / Caderno: ' + params.corTexto + ' (' + params.cor + ')',
      'Língua: ' + params.linguaTexto + ' (' + params.lingua + ')'
    ];
    if (numerosMultiplas && numerosMultiplas.length) {
      partes.push('Várias respostas: ' + numerosMultiplas.map(function (n) {
        return 'Q' + n + ' (' + multiplas[n].join(', ') + ')';
      }).join('; '));
    }
    partes.push('As letras serão substituídas por 0 ou 1 e isso não pode ser desfeito.');
    return partes.join('\n');
  }

  function enviar() {
    var params = obterParametrosSelecionados();
    var dados = new FormData(form);
    dados.set('periodo', params.periodo);
    dados.set('celula', params.celula);
    dados.set('prova', params.prova);
    dados.set('serie', params.serie);
    dados.set('cor', params.cor);
    dados.set('lingua', params.lingua);
    dados.set('multiplas', JSON.stringify(multiplas));
    if (botaoCorrigir) botaoCorrigir.disabled = true;
    return requisitar('corrigir', {}, { method: 'POST', body: dados })
      .catch(function () {
        return { tipo: 'erro', titulo: 'Erro!', texto: 'Não foi possível confirmar a correção. Confira os dados antes de repetir.' };
      })
      .then(function (r) {
        if (botaoCorrigir) botaoCorrigir.disabled = false;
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
    var params = obterParametrosSelecionados();
    var faltando = !params.periodo || !params.celula || !params.prova || !params.serie || !params.cor || !params.lingua;
    if (faltando) {
      avisar('warning', 'Atenção!', 'Selecione período, célula, prova, série, cor e língua antes de corrigir.');
      return;
    }

    var numerosMultiplas = [];
    if (switchTipo && switchTipo.checked) {
      numerosMultiplas = Object.keys(multiplas);
      if (!numerosMultiplas.length) {
        abrirModal();
        return;
      }
    }

    var htmlResumo = montarResumoHtml(params, numerosMultiplas);
    var textoResumo = montarResumoTexto(params, numerosMultiplas);

    if (!window.Swal) {
      if (window.confirm('Corrigir provas?\n\n' + textoResumo)) enviar().then(mostrarResultado);
      return;
    }

    /* o mesmo popup mostra o carregamento, sem fechar e abrir outro */
    Swal.fire(Object.assign({}, ALERTA_BASE, {
      icon: 'warning',
      title: 'Corrigir provas?',
      html: htmlResumo,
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