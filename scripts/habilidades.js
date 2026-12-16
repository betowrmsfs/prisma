/* PRISMA - Cadastro de Habilidades | /prisma/scripts/habilidades.js */
(function () {
  'use strict';

  function el(id) { return document.getElementById(id); }

  var form        = el('formHabilidade');
  var inpId       = el('habId');
  var selComp     = el('habCompetencia');
  var inpCodigo   = el('habCodigo');
  var inpDesc     = el('habDescricao');
  var inpRec      = el('habRecomendacao');
  var btnLimpar   = el('btnLimparHab');
  var selFiltroD  = el('filtroHabDisciplina');
  var selFiltroC  = el('filtroHabCompetencia');
  var inpFiltroB  = el('filtroHabBusca');
  var corpoTabela = el('corpoHabilidades');

  if (!form || !selComp || !inpCodigo || !inpDesc || !corpoTabela) return;

  function escaparHtml(texto) {
    var div = document.createElement('div');
    div.textContent = texto == null ? '' : String(texto);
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
      '</div>';
    area.appendChild(toast);
    setTimeout(function () {
      toast.classList.add('is-saindo');
      setTimeout(function () { if (toast.parentNode) toast.parentNode.removeChild(toast); }, 350);
    }, 3200);
  }

  function avisar(icone, titulo, texto) {
    if (window.Swal) {
      return Swal.fire({
        icon: icone,
        title: titulo,
        text: texto,
        confirmButtonText: 'OK'
      });
    }
    window.alert(titulo + (texto ? '\n' + texto : ''));
    return Promise.resolve();
  }

  function requisitar(ajax, params, opcoes) {
    var url = 'blank.php?' + new URLSearchParams(Object.assign({ pagina: 'simulados/habilidades', ajax: ajax }, params));
    return fetch(url, Object.assign({ cache: 'no-store', credentials: 'same-origin' }, opcoes || {}))
      .then(function (r) { return r.text(); })
      .then(function (texto) {
        var achado = texto.match(/<!--JSON-->([\s\S]*?)<!--\/JSON-->/);
        if (!achado) throw new Error('Resposta inválida do servidor');
        return JSON.parse(achado[1]);
      });
  }

  function limparFormulario() {
    if (inpId) inpId.value = '';
    selComp.value = '';
    inpCodigo.value = '';
    inpDesc.value = '';
    if (inpRec) inpRec.value = '';
    inpCodigo.focus();
  }

  function renderizarHabilidades(itens) {
    if (!Array.isArray(itens) || !itens.length) {
      corpoTabela.innerHTML = '<tr><td colspan="6" class="card-note">Nenhuma habilidade encontrada para o filtro informado.</td></tr>';
      return;
    }

    corpoTabela.innerHTML = itens.map(function (hb) {
      var rotDisc = ((hb.cod_disciplina || '') + ' ' + (hb.nome_disciplina || '')).trim();
      if (!rotDisc) rotDisc = 'Disciplina #' + (hb.disciplina || '');
      var recTexto = (hb.recomendacao_estudo || '').trim();

      return (
        '<tr' +
        ' data-id="' + escaparHtml(hb.id) + '"' +
        ' data-competencia="' + escaparHtml(hb.competencia_id) + '"' +
        ' data-codigo="' + escaparHtml(hb.codigo) + '"' +
        ' data-descricao="' + escaparHtml(hb.descricao) + '"' +
        ' data-recomendacao="' + escaparHtml(recTexto) + '">' +
        '<td><strong>' + escaparHtml(hb.codigo) + '</strong></td>' +
        '<td><strong>' + escaparHtml(hb.cod_competencia) + '</strong>: ' + escaparHtml(hb.competencia_desc) +
        '<br><span class="card-note">' + escaparHtml(rotDisc) + '</span></td>' +
        '<td>' + escaparHtml(hb.descricao) + '</td>' +
        '<td>' + escaparHtml(recTexto !== '' ? recTexto : '—') + '</td>' +
        '<td>' + escaparHtml(hb.qtd_questoes || 0) + '</td>' +
        '<td>' +
        '<button type="button" class="aluno-acao-btn editar btn-editar-hab" aria-label="Editar habilidade" title="Editar"><i class="ti ti-pencil" aria-hidden="true"></i></button>' +
        '<button type="button" class="aluno-acao-btn excluir btn-excluir-hab" aria-label="Excluir habilidade" title="Excluir"><i class="ti ti-trash" aria-hidden="true"></i></button>' +
        '</td>' +
        '</tr>'
      );
    }).join('');
  }

  function atualizarLista() {
    requisitar('listar', {
      disciplina_id: selFiltroD ? selFiltroD.value : '',
      competencia_id: selFiltroC ? selFiltroC.value : '',
      busca: inpFiltroB ? inpFiltroB.value.trim() : ''
    })
      .then(renderizarHabilidades)
      .catch(function () { avisar('error', 'Erro!', 'Não foi possível carregar as habilidades.'); });
  }

  function filtrarOpcoesCompetenciaPorDisciplina() {
    if (!selFiltroD || !selFiltroC) return;
    var discSel = selFiltroD.value;
    Array.prototype.forEach.call(selFiltroC.options, function (opt) {
      if (!opt.value) {
        opt.hidden = false;
        return;
      }
      var optDisc = opt.getAttribute('data-disciplina') || '';
      opt.hidden = discSel !== '' && optDisc !== discSel;
    });
    if (selFiltroC.selectedOptions.length && selFiltroC.selectedOptions[0].hidden) {
      selFiltroC.value = '';
    }
  }

  if (btnLimpar) {
    btnLimpar.addEventListener('click', limparFormulario);
  }

  if (selFiltroD) {
    selFiltroD.addEventListener('change', function () {
      filtrarOpcoesCompetenciaPorDisciplina();
      atualizarLista();
    });
  }

  if (selFiltroC) {
    selFiltroC.addEventListener('change', atualizarLista);
  }

  if (inpFiltroB) {
    var timerBusca = null;
    inpFiltroB.addEventListener('input', function () {
      clearTimeout(timerBusca);
      timerBusca = setTimeout(atualizarLista, 220);
    });
  }

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();

    if (!selComp.value) {
      avisar('warning', 'Atenção!', 'Selecione a competência.');
      return;
    }
    if (!inpCodigo.value.trim()) {
      avisar('warning', 'Atenção!', 'Informe o código da habilidade.');
      return;
    }
    if (!inpDesc.value.trim()) {
      avisar('warning', 'Atenção!', 'Informe a descrição da habilidade.');
      return;
    }

    var fd = new FormData(form);
    fd.set('filtro_disciplina', selFiltroD ? selFiltroD.value : '');
    fd.set('filtro_competencia', selFiltroC ? selFiltroC.value : '');
    fd.set('filtro_busca', inpFiltroB ? inpFiltroB.value.trim() : '');

    requisitar('salvar', {}, { method: 'POST', body: fd })
      .then(function (r) {
        if (r.tipo !== 'sucesso') {
          return avisar('warning', r.titulo || 'Atenção!', r.texto || '');
        }
        if (Array.isArray(r.itens)) {
          renderizarHabilidades(r.itens);
        } else {
          atualizarLista();
        }
        limparFormulario();
        mostrarToast(r.titulo, r.texto);
      })
      .catch(function () { avisar('error', 'Erro!', 'Falha ao salvar a habilidade.'); });
  });

  corpoTabela.addEventListener('click', function (ev) {
    var btnEditar = ev.target.closest('.btn-editar-hab');
    if (btnEditar) {
      var tr = btnEditar.closest('tr');
      if (!tr) return;
      if (inpId) inpId.value = tr.getAttribute('data-id') || '';
      selComp.value = tr.getAttribute('data-competencia') || '';
      inpCodigo.value = tr.getAttribute('data-codigo') || '';
      inpDesc.value = tr.getAttribute('data-descricao') || '';
      if (inpRec) inpRec.value = tr.getAttribute('data-recomendacao') || '';
      inpCodigo.focus();
      window.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }

    var btnExcluir = ev.target.closest('.btn-excluir-hab');
    if (btnExcluir) {
      var linha = btnExcluir.closest('tr');
      var id = linha ? linha.getAttribute('data-id') : '';
      if (!id) return;

      var executarExclusao = function () {
        var fd = new FormData();
        fd.append('id', id);
        fd.append('filtro_disciplina', selFiltroD ? selFiltroD.value : '');
        fd.append('filtro_competencia', selFiltroC ? selFiltroC.value : '');
        fd.append('filtro_busca', inpFiltroB ? inpFiltroB.value.trim() : '');

        requisitar('excluir', {}, { method: 'POST', body: fd })
          .then(function (r) {
            if (r.tipo !== 'sucesso') {
              return avisar('warning', r.titulo || 'Atenção!', r.texto || '');
            }
            if (Array.isArray(r.itens)) {
              renderizarHabilidades(r.itens);
            } else {
              atualizarLista();
            }
            if (inpId && inpId.value === id) {
              limparFormulario();
            }
            mostrarToast(r.titulo, r.texto);
          })
          .catch(function () { avisar('error', 'Erro!', 'Falha ao excluir a habilidade.'); });
      };

      if (window.Swal) {
        Swal.fire({
          icon: 'question',
          title: 'Confirmar exclusão?',
          text: 'Deseja realmente excluir esta habilidade?',
          showCancelButton: true,
          confirmButtonText: 'Sim, excluir',
          cancelButtonText: 'Cancelar'
        }).then(function (res) {
          if (res.isConfirmed) executarExclusao();
        });
      } else if (window.confirm('Deseja realmente excluir esta habilidade?')) {
        executarExclusao();
      }
    }
  });
})();