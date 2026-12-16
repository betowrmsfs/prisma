/* PRISMA - Relatório de Habilidades e Competências | /prisma/scripts/relatorioHabilidades.js */
(function () {
  'use strict';

  function el(id) { return document.getElementById(id); }

  var form        = el('formRelHab');
  var selPeriodo  = el('rhPeriodo');
  var selCelula   = el('rhCelula');
  var selProva    = el('rhProva');
  var selSerie    = el('rhSerie');
  var selAluno    = el('rhAluno');
  var btnLimpar   = el('btnLimparRelHab');

  if (!form || !selPeriodo || !selCelula || !selProva || !selSerie || !selAluno) return;

  function avisar(icone, titulo, texto) {
    if (window.Swal) {
      Swal.fire({
        icon: icone,
        title: titulo,
        text: texto,
        confirmButtonText: 'OK'
      });
    } else {
      window.alert(titulo + (texto ? '\n' + texto : ''));
    }
  }

  var flash = el('flashRelHab');
  if (flash) {
    avisar(flash.dataset.tipo || 'warning', flash.dataset.titulo || 'Atenção!', flash.dataset.texto || '');
  }

  function limparSelect(select) {
    select.length = 1;
    select.value = '';
    select.disabled = true;
  }

  function requisitar(ajax, params) {
    var url = 'blank.php?' + new URLSearchParams(Object.assign({ pagina: 'simulados/relatorioHabilidades', ajax: ajax }, params));
    return fetch(url, { cache: 'no-store', credentials: 'same-origin' })
      .then(function (resp) { return resp.text(); })
      .then(function (texto) {
        var achado = texto.match(/<!--JSON-->([\s\S]*?)<!--\/JSON-->/);
        if (!achado) throw new Error('Resposta inválida do servidor');
        return JSON.parse(achado[1]);
      });
  }

  function carregarSelect(ajax, params, select, montarRotulo) {
    requisitar(ajax, params)
      .then(function (itens) {
        limparSelect(select);
        (itens || []).forEach(function (item) {
          select.add(new Option(montarRotulo(item), item.id != null ? item.id : item.ra));
        });
        select.disabled = select.length <= 1;
      })
      .catch(function () {
        avisar('error', 'Erro!', 'Não foi possível carregar as opções.');
      });
  }

  function atualizarAlunos() {
    limparSelect(selAluno);
    var corEl = form.querySelector('[name="cor"]:checked');
    var linguaEl = form.querySelector('[name="lingua"]:checked');
    var prova = selProva.value;
    var serie = selSerie.value;
    var cor = corEl ? corEl.value : '';
    var lingua = linguaEl ? linguaEl.value : '';

    if (prova && serie && cor && lingua) {
      carregarSelect(
        'alunos',
        { prova: prova, serie: serie, cor: cor, lingua: lingua },
        selAluno,
        function (item) { return (item.nome || 'Aluno') + ' (' + item.ra + ')'; }
      );
    }
  }

  selPeriodo.addEventListener('change', function () {
    limparSelect(selCelula);
    limparSelect(selProva);
    limparSelect(selSerie);
    limparSelect(selAluno);
    if (selPeriodo.value) {
      carregarSelect('celulas', { periodo: selPeriodo.value }, selCelula, function (item) { return item.descricao; });
    }
  });

  selCelula.addEventListener('change', function () {
    limparSelect(selProva);
    limparSelect(selSerie);
    limparSelect(selAluno);
    if (selCelula.value) {
      carregarSelect('provas', { periodo: selPeriodo.value, celula: selCelula.value }, selProva, function (item) { return item.descricao; });
      carregarSelect('series', { celula: selCelula.value }, selSerie, function (item) { return item.descricao; });
    }
  });

  selProva.addEventListener('change', atualizarAlunos);
  selSerie.addEventListener('change', atualizarAlunos);

  Array.prototype.forEach.call(form.querySelectorAll('[name="cor"], [name="lingua"]'), function (radio) {
    radio.addEventListener('change', atualizarAlunos);
  });

  if (btnLimpar) {
    btnLimpar.addEventListener('click', function () {
      form.reset();
      limparSelect(selCelula);
      limparSelect(selProva);
      limparSelect(selSerie);
      limparSelect(selAluno);
    });
  }

  form.addEventListener('submit', function (ev) {
    var corEl = form.querySelector('[name="cor"]:checked');
    var linguaEl = form.querySelector('[name="lingua"]:checked');
    if (!selPeriodo.value || !selCelula.value || !selProva.value || !selSerie.value || !corEl || !linguaEl || !selAluno.value) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Preencha período, célula, prova, série, cor, língua e aluno antes de gerar o relatório.');
    }
  });
})();