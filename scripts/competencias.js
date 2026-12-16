/* PRISMA - Cadastro de Competências | /prisma/scripts/competencias.js */
(function () {
  'use strict';

  function el(id) { return document.getElementById(id); }

  var form        = el('formCompetencia');
  var inpId       = el('compId');
  var selDisc     = el('compDisciplina');
  var inpCodigo   = el('compCodigo');
  var inpDesc     = el('compDescricao');
  var btnLimpar   = el('btnLimparComp');
  var selFiltroD  = el('filtroCompDisciplina');
  var inpFiltroB  = el('filtroCompBusca');
  var corpoTabela = el('corpoCompetencias');

  if (!form || !selDisc || !inpCodigo || !inpDesc || !corpoTabela) return;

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
    var url = 'blank.php?' + new URLSearchParams(Object.assign({ pagina: 'simulados/competencias', ajax: ajax }, params));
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
    selDisc.value = '';
    inpCodigo.value = '';
    inpDesc.value = '';
    inpCodigo.focus();
  }

  function renderizarCompetencias(itens) {
    if (!Array.isArray(itens) || !itens.length) {
      corpoTabela.innerHTML = '<tr><td colspan="5" class="card-note">Nenhuma competência encontrada para o filtro informado.</td></tr>';
      return;
    }

    corpoTabela.innerHTML = itens.map(function (cp) {
      var rotDisc = ((cp.cod_disciplina || '') + ' ' + (cp.nome_disciplina || '')).trim();
      if (!rotDisc) rotDisc = 'Disciplina #' + (cp.disciplina || '');

      return (
        '<tr' +
        ' data-id="' + escaparHtml(cp.id) + '"' +
        ' data-disciplina="' + escaparHtml(cp.disciplina) + '"' +
        ' data-codigo="' + escaparHtml(cp.codigo) + '"' +
        ' data-descricao="' + escaparHtml(cp.descricao) + '">' +
        '<td><strong>' + escaparHtml(cp.codigo) + '</strong></td>' +
        '<td>' + escaparHtml(rotDisc) + '</td>' +
        '<td>' + escaparHtml(cp.descricao) + '</td>' +
        '<td>' + escaparHtml(cp.qtd_habilidades || 0) + '</td>' +
        '<td>' +
        '<button type="button" class="aluno-acao-btn editar btn-editar-comp" aria-label="Editar competência" title="Editar"><i class="ti ti-pencil" aria-hidden="true"></i></button>' +
        '<button type="button" class="aluno-acao-btn excluir btn-excluir-comp" aria-label="Excluir competência" title="Excluir"><i class="ti ti-trash" aria-hidden="true"></i></button>' +
        '</td>' +
        '</tr>'
      );
    }).join('');
  }

  function atualizarLista() {
    requisitar('listar', {
      disciplina_id: selFiltroD ? selFiltroD.value : '',
      busca: inpFiltroB ? inpFiltroB.value.trim() : ''
    })
      .then(renderizarCompetencias)
      .catch(function () { avisar('error', 'Erro!', 'Não foi possível carregar as competências.'); });
  }

  if (btnLimpar) {
    btnLimpar.addEventListener('click', limparFormulario);
  }

  if (selFiltroD) {
    selFiltroD.addEventListener('change', atualizarLista);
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

    if (!selDisc.value) {
      avisar('warning', 'Atenção!', 'Selecione a disciplina.');
      return;
    }
    if (!inpCodigo.value.trim()) {
      avisar('warning', 'Atenção!', 'Informe o código da competência.');
      return;
    }
    if (!inpDesc.value.trim()) {
      avisar('warning', 'Atenção!', 'Informe a descrição da competência.');
      return;
    }

    var fd = new FormData(form);
    fd.set('filtro_disciplina', selFiltroD ? selFiltroD.value : '');
    fd.set('filtro_busca', inpFiltroB ? inpFiltroB.value.trim() : '');

    requisitar('salvar', {}, { method: 'POST', body: fd })
      .then(function (r) {
        if (r.tipo !== 'sucesso') {
          return avisar('warning', r.titulo || 'Atenção!', r.texto || '');
        }
        if (Array.isArray(r.itens)) {
          renderizarCompetencias(r.itens);
        } else {
          atualizarLista();
        }
        limparFormulario();
        mostrarToast(r.titulo, r.texto);
      })
      .catch(function () { avisar('error', 'Erro!', 'Falha ao salvar a competência.'); });
  });

  corpoTabela.addEventListener('click', function (ev) {
    var btnEditar = ev.target.closest('.btn-editar-comp');
    if (btnEditar) {
      var tr = btnEditar.closest('tr');
      if (!tr) return;
      if (inpId) inpId.value = tr.getAttribute('data-id') || '';
      selDisc.value = tr.getAttribute('data-disciplina') || '';
      inpCodigo.value = tr.getAttribute('data-codigo') || '';
      inpDesc.value = tr.getAttribute('data-descricao') || '';
      inpCodigo.focus();
      window.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }

    var btnExcluir = ev.target.closest('.btn-excluir-comp');
    if (btnExcluir) {
      var linha = btnExcluir.closest('tr');
      var id = linha ? linha.getAttribute('data-id') : '';
      if (!id) return;

      var executarExclusao = function () {
        var fd = new FormData();
        fd.append('id', id);
        fd.append('filtro_disciplina', selFiltroD ? selFiltroD.value : '');
        fd.append('filtro_busca', inpFiltroB ? inpFiltroB.value.trim() : '');

        requisitar('excluir', {}, { method: 'POST', body: fd })
          .then(function (r) {
            if (r.tipo !== 'sucesso') {
              return avisar('warning', r.titulo || 'Atenção!', r.texto || '');
            }
            if (Array.isArray(r.itens)) {
              renderizarCompetencias(r.itens);
            } else {
              atualizarLista();
            }
            if (inpId && inpId.value === id) {
              limparFormulario();
            }
            mostrarToast(r.titulo, r.texto);
          })
          .catch(function () { avisar('error', 'Erro!', 'Falha ao excluir a competência.'); });
      };

      if (window.Swal) {
        Swal.fire({
          icon: 'question',
          title: 'Confirmar exclusão?',
          text: 'Deseja realmente excluir esta competência?',
          showCancelButton: true,
          confirmButtonText: 'Sim, excluir',
          cancelButtonText: 'Cancelar'
        }).then(function (res) {
          if (res.isConfirmed) executarExclusao();
        });
      } else if (window.confirm('Deseja realmente excluir esta competência?')) {
        executarExclusao();
      }
    }
  });
})();