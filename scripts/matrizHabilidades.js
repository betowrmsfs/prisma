/* PRISMA - Cadastro da Matriz de Habilidades | /prisma/scripts/matrizHabilidades.js */
(function () {
  'use strict';

  function el(id) { return document.getElementById(id); }

  var form        = el('formMatrizQuestao');
  var selPeriodo  = el('mhPeriodo');
  var selCelula   = el('mhCelula');
  var selProva    = el('mhProva');
  var selSerie    = el('mhSerie');
  var selHab      = el('mhHabilidade');
  var corpoLista  = el('corpoMatrizSalva');
  var modalComp   = el('modalCompetencia');
  var modalHab    = el('modalHabilidade');

  if (!form || !selPeriodo || !selCelula || !selProva || !selSerie || !corpoLista) return;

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
      return Swal.fire({ icon: icone, title: titulo, text: texto, confirmButtonText: 'OK' });
    }
    window.alert(titulo + (texto ? '\n' + texto : ''));
    return Promise.resolve();
  }

  function requisitar(ajax, params, opcoes) {
    var url = 'blank.php?' + new URLSearchParams(Object.assign({ pagina: 'simulados/matrizHabilidades', ajax: ajax }, params));
    return fetch(url, Object.assign({ cache: 'no-store', credentials: 'same-origin' }, opcoes || {}))
      .then(function (r) { return r.text(); })
      .then(function (texto) {
        var achado = texto.match(/<!--JSON-->([\s\S]*?)<!--\/JSON-->/);
        if (!achado) throw new Error('Resposta inválida do servidor');
        return JSON.parse(achado[1]);
      });
  }

  function limparSelect(select) {
    select.length = 1;
    select.value = '';
    select.disabled = true;
  }

  function carregarSelect(ajax, params, select) {
    return requisitar(ajax, params).then(function (itens) {
      limparSelect(select);
      (itens || []).forEach(function (item) {
        select.add(new Option(item.descricao, item.id));
      });
      select.disabled = select.length <= 1;
    });
  }

  function recorteAtual() {
    var corEl = form.querySelector('[name="cor"]:checked');
    var linguaEl = form.querySelector('[name="lingua"]:checked');
    return {
      prova: selProva.value,
      serie: selSerie.value,
      cor: corEl ? corEl.value : '',
      lingua: linguaEl ? linguaEl.value : ''
    };
  }

  function renderizarListaMatriz(itens) {
    if (!Array.isArray(itens) || !itens.length) {
      corpoLista.innerHTML = '<tr><td colspan="6" class="card-note">Nenhuma questão cadastrada para este recorte.</td></tr>';
      return;
    }
    corpoLista.innerHTML = itens.map(function (it) {
      return (
        '<tr>' +
        '<td><strong>Q' + escaparHtml(it.numero_questao) + '</strong></td>' +
        '<td><strong>' + escaparHtml(it.gabarito) + '</strong></td>' +
        '<td>' + escaparHtml(it.dificuldade) + '</td>' +
        '<td><strong>' + escaparHtml(it.cod_habilidade) + '</strong>: ' + escaparHtml(it.habilidade_desc) +
        ' <span class="card-note">(' + escaparHtml(it.cod_competencia) + ')</span></td>' +
        '<td>' + escaparHtml(it.qtd_distratores || 0) + '</td>' +
        '<td><button type="button" class="aluno-acao-btn excluir btn-excluir-mh" data-id="' + escaparHtml(it.id) + '" aria-label="Excluir questão"><i class="ti ti-trash" aria-hidden="true"></i></button></td>' +
        '</tr>'
      );
    }).join('');
  }

  function atualizarListaMatriz() {
    var rec = recorteAtual();
    if (!rec.prova || !rec.serie || !rec.cor || !rec.lingua) {
      corpoLista.innerHTML = '<tr><td colspan="6" class="card-note">Selecione prova, série, caderno e língua para listar as questões cadastradas.</td></tr>';
      return;
    }
    requisitar('listar_matriz', rec)
      .then(renderizarListaMatriz)
      .catch(function () { avisar('error', 'Erro!', 'Não foi possível carregar as questões da matriz.'); });
  }

  selPeriodo.addEventListener('change', function () {
    limparSelect(selCelula);
    limparSelect(selProva);
    limparSelect(selSerie);
    atualizarListaMatriz();
    if (selPeriodo.value) {
      carregarSelect('celulas', { periodo: selPeriodo.value }, selCelula);
    }
  });

  selCelula.addEventListener('change', function () {
    limparSelect(selProva);
    limparSelect(selSerie);
    atualizarListaMatriz();
    if (selCelula.value) {
      carregarSelect('provas', { periodo: selPeriodo.value, celula: selCelula.value }, selProva);
      carregarSelect('series', { celula: selCelula.value }, selSerie);
    }
  });

  selProva.addEventListener('change', atualizarListaMatriz);
  selSerie.addEventListener('change', atualizarListaMatriz);
  Array.prototype.forEach.call(form.querySelectorAll('[name="cor"], [name="lingua"]'), function (r) {
    r.addEventListener('change', atualizarListaMatriz);
  });

  function abrirModal(m) {
    if (!m) return;
    m.hidden = false;
    document.body.classList.add('aluno-modal-aberto');
  }

  function fecharModal(m) {
    if (!m || m.hidden) return;
    m.hidden = true;
    document.body.classList.remove('aluno-modal-aberto');
  }

  if (el('btnAbrirNovaComp')) el('btnAbrirNovaComp').addEventListener('click', function () { abrirModal(modalComp); });
  if (el('btnAbrirNovaHab')) el('btnAbrirNovaHab').addEventListener('click', function () { abrirModal(modalHab); });

  [modalComp, modalHab].forEach(function (m) {
    if (!m) return;
    m.addEventListener('click', function (ev) {
      if (ev.target === m || ev.target.closest('[data-fechar]')) fecharModal(m);
    });
  });

  if (el('btnSalvarComp')) {
    el('btnSalvarComp').addEventListener('click', function () {
      var fd = new FormData();
      fd.append('disciplina_id', el('compDisciplina').value);
      fd.append('codigo', el('compCodigo').value);
      fd.append('descricao', el('compDescricao').value);
      requisitar('salvar_competencia', {}, { method: 'POST', body: fd })
        .then(function (r) {
          if (r.tipo !== 'sucesso') return avisar('warning', r.titulo || 'Atenção!', r.texto || '');
          var selComp = el('habCompetencia');
          if (selComp && r.id) selComp.add(new Option(r.rotulo, r.id), selComp.options[1] || null);
          if (selComp && r.id) selComp.value = String(r.id);
          el('compCodigo').value = '';
          el('compDescricao').value = '';
          fecharModal(modalComp);
          mostrarToast(r.titulo, r.texto);
        })
        .catch(function () { avisar('error', 'Erro!', 'Falha ao salvar competência.'); });
    });
  }

  if (el('btnSalvarHab')) {
    el('btnSalvarHab').addEventListener('click', function () {
      var fd = new FormData();
      fd.append('competencia_id', el('habCompetencia').value);
      fd.append('codigo', el('habCodigo').value);
      fd.append('descricao', el('habDescricao').value);
      fd.append('recomendacao_estudo', el('habRecomendacao').value);
      requisitar('salvar_habilidade', {}, { method: 'POST', body: fd })
        .then(function (r) {
          if (r.tipo !== 'sucesso') return avisar('warning', r.titulo || 'Atenção!', r.texto || '');
          if (selHab && r.id) {
            selHab.add(new Option(r.rotulo, r.id), selHab.options[1] || null);
            selHab.value = String(r.id);
          }
          el('habCodigo').value = '';
          el('habDescricao').value = '';
          el('habRecomendacao').value = '';
          fecharModal(modalHab);
          mostrarToast(r.titulo, r.texto);
        })
        .catch(function () { avisar('error', 'Erro!', 'Falha ao salvar habilidade.'); });
    });
  }

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var rec = recorteAtual();
    var distratores = [];
    Array.prototype.forEach.call(form.querySelectorAll('#tabelaDistratores tbody tr'), function (tr) {
      var alt = tr.getAttribute('data-alt');
      var diag = tr.querySelector('.mh-diag').value.trim();
      var interv = tr.querySelector('.mh-interv').value.trim();
      if (diag || interv) {
        distratores.push({ alternativa: alt, diagnostico_erro: diag, intervencao: interv });
      }
    });

    var fd = new FormData(form);
    fd.set('prova', rec.prova);
    fd.set('serie', rec.serie);
    fd.set('cor', rec.cor);
    fd.set('lingua', rec.lingua);
    fd.set('distratores_json', JSON.stringify(distratores));

    requisitar('salvar_questao', {}, { method: 'POST', body: fd })
      .then(function (r) {
        if (r.tipo !== 'sucesso') return avisar('warning', r.titulo || 'Atenção!', r.texto || '');
        renderizarListaMatriz(r.itens || []);
        el('mhNumeroQuestao').value = '';
        Array.prototype.forEach.call(form.querySelectorAll('.mh-diag, .mh-interv'), function (inp) { inp.value = ''; });
        mostrarToast(r.titulo, r.texto);
      })
      .catch(function () { avisar('error', 'Erro!', 'Falha ao salvar questão na matriz.'); });
  });

  corpoLista.addEventListener('click', function (ev) {
    var btn = ev.target.closest('.btn-excluir-mh');
    if (!btn) return;
    var id = btn.getAttribute('data-id');
    var fd = new FormData();
    fd.append('id', id);
    requisitar('excluir_questao', {}, { method: 'POST', body: fd })
      .then(function (r) {
        if (r.tipo !== 'sucesso') return avisar('warning', r.titulo || 'Atenção!', r.texto || '');
        mostrarToast(r.titulo, r.texto);
        atualizarListaMatriz();
      })
      .catch(function () { avisar('error', 'Erro!', 'Falha ao excluir questão.'); });
  });
})();