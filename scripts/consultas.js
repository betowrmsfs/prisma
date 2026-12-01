/* PRISMA - Scripts da Consulta de Ocorrências
 * Local: /prisma/scripts/consultas.js
 */

(function () {
  var listaAtual = [];

  function esc(v) {
    return String(v == null ? '' : v)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function cssRelatorio() {
    var href = window.PQ_CSS_URL || '/prisma/estilos/consultas.css';
    var links = Array.prototype.slice.call(document.querySelectorAll('link[rel="stylesheet"]'));
    var rules = [];

    links.forEach(function (lnk) {
      if (!lnk.href || lnk.href.indexOf('consultas.css') === -1) return;
      try {
        if (lnk.sheet && lnk.sheet.cssRules) {
          Array.prototype.slice.call(lnk.sheet.cssRules).forEach(function (r) {
            rules.push(r.cssText);
          });
        }
      } catch (e) {}
    });

    if (rules.length > 0) {
      return rules.join('\n');
    }
    return '@import url("' + esc(href) + '");';
  }

  function extrairJsonMarcado(txt) {
    var ini = txt.indexOf('<!--JSON_START-->');
    var fim = txt.indexOf('<!--JSON_END-->');
    var alvo = (ini !== -1 && fim !== -1 && fim > ini)
      ? txt.slice(ini + '<!--JSON_START-->'.length, fim).trim()
      : txt.trim();
    return JSON.parse(alvo);
  }

  function blocoAssinaturaEFooter() {
    var localData = window.PQ_LOCAL_DATA || '';
    var emitidoEm = window.PQ_EMITIDO_EM || '';
    return '' +
      '<div class="pqr-assina">' +
        '<div class="pqr-linha">Ciente - Responsável</div>' +
        '<div class="pqr-local">' + esc(localData) + '</div>' +
      '</div>' +
      '<div class="pqr-foot"><span>Documento emitido pelo sistema PRISMA</span><span>Emitido em ' + esc(emitidoEm) + '</span></div>';
  }

  function htmlRelatorioIndividual(r) {
    var cod = r.codigo ? 'Código: ' + esc(r.codigo) : '';
    return '' +
      '<div class="pqr-paper">' +
        '<div class="pqr-head">' +
          '<div><div class="pqr-brand">PRISMA</div><div class="pqr-sub">Registro de Ocorrência Escolar</div></div>' +
          '<div class="pqr-num">Registro nº<b>' + esc(r.id) + '</b></div>' +
        '</div>' +
        '<div class="pqr-body">' +
          '<h1 class="pqr-titulo">Relatório de Ocorrência</h1>' +
          '<div class="pqr-aluno">' +
            '<img class="pqr-foto" src="' + esc(r.foto) + '" alt="Foto do aluno" onerror="this.onerror=null;this.src=\'' + esc(r.fotoPad) + '\';">' +
            '<div><div class="pqr-aluno-nome">' + esc(r.aluno) + '</div><div class="pqr-aluno-cod">' + cod + '</div></div>' +
          '</div>' +
          '<div class="pqr-sec">Dados da ocorrência</div>' +
          '<div class="pqr-grid">' +
            '<div class="pqr-campo"><small>Tipo</small><span>' + esc(r.tipo) + '</span></div>' +
            '<div class="pqr-campo"><small>Ação</small><span>' + esc(r.acao) + '</span></div>' +
            '<div class="pqr-campo"><small>Período</small><span>' + esc(r.periodo) + '</span></div>' +
            '<div class="pqr-campo"><small>Data / Hora</small><span>' + esc(r.data) + '</span></div>' +
            '<div class="pqr-campo"><small>Registrado por</small><span>' + esc(r.digitador) + '</span></div>' +
            '<div class="pqr-campo"><small>Situação</small><span>' + esc(r.situacao) + '</span></div>' +
          '</div>' +
          '<div class="pqr-sec">Relato</div>' +
          '<div class="pqr-relato">' + esc(r.relato) + '</div>' +
          blocoAssinaturaEFooter() +
        '</div>' +
      '</div>';
  }

  function htmlRelatorioLote(itens) {
    var primeiro = itens[0] || {};
    var cod = primeiro.codigo ? 'Código: ' + esc(primeiro.codigo) : '';

    var ocorrenciasHtml = itens.map(function (r, idx) {
      return '' +
        '<div class="pqr-oco-bloco">' +
          '<div class="pqr-oco-topo">' +
            '<div class="pqr-oco-tag">Ocorrência ' + (idx + 1) + ' de ' + itens.length + ' — <b>Registro nº ' + esc(r.id) + '</b></div>' +
          '</div>' +
          '<div class="pqr-grid">' +
            '<div class="pqr-campo"><small>Tipo</small><span>' + esc(r.tipo) + '</span></div>' +
            '<div class="pqr-campo"><small>Ação</small><span>' + esc(r.acao) + '</span></div>' +
            '<div class="pqr-campo"><small>Período</small><span>' + esc(r.periodo) + '</span></div>' +
            '<div class="pqr-campo"><small>Data / Hora</small><span>' + esc(r.data) + '</span></div>' +
            '<div class="pqr-campo"><small>Registrado por</small><span>' + esc(r.digitador) + '</span></div>' +
            '<div class="pqr-campo"><small>Situação</small><span>' + esc(r.situacao) + '</span></div>' +
          '</div>' +
          '<div class="pqr-sec">Relato</div>' +
          '<div class="pqr-relato">' + esc(r.relato) + '</div>' +
        '</div>';
    }).join('');

    return '' +
      '<div class="pqr-paper">' +
        '<div class="pqr-head">' +
          '<div><div class="pqr-brand">PRISMA</div><div class="pqr-sub">Registro de Ocorrências Escolares</div></div>' +
          '<div class="pqr-num">Total de ocorrências<b>' + itens.length + '</b></div>' +
        '</div>' +
        '<div class="pqr-body">' +
          '<h1 class="pqr-titulo">Relatório Consolidado de Ocorrências</h1>' +
          '<div class="pqr-aluno">' +
            '<img class="pqr-foto" src="' + esc(primeiro.foto) + '" alt="Foto do aluno" onerror="this.onerror=null;this.src=\'' + esc(primeiro.fotoPad) + '\';">' +
            '<div><div class="pqr-aluno-nome">' + esc(primeiro.aluno) + '</div><div class="pqr-aluno-cod">' + cod + '</div></div>' +
          '</div>' +
          ocorrenciasHtml +
          blocoAssinaturaEFooter() +
        '</div>' +
      '</div>';
  }

  function renderizarItensRelatorio(itens) {
    if (!itens || itens.length === 0) return '';
    return itens.length === 1 ? htmlRelatorioIndividual(itens[0]) : htmlRelatorioLote(itens);
  }

  function abrirOverlay(itens, titulo) {
    listaAtual = itens;
    var ov = document.getElementById('pqOverlay');
    var folha = document.getElementById('pqFolha');
    var tit = document.getElementById('pqOvTitulo');
    if (!ov || !folha) return;
    if (tit) tit.innerHTML = '<i class="fa fa-file-pdf-o"></i> ' + esc(titulo);
    folha.innerHTML = renderizarItensRelatorio(itens);
    ov.classList.add('aberto');
    document.body.style.overflow = 'hidden';
  }

  function fecharRelatorio() {
    var ov = document.getElementById('pqOverlay');
    if (ov) ov.classList.remove('aberto');
    document.body.style.overflow = '';
  }

  function previewIndividual(id) {
    var r = (window.PQ_REG || {})[id];
    if (!r) {
      alert('Registro #' + id + ' não encontrado para impressão.');
      return;
    }
    abrirOverlay([r], 'Pré-visualização do relatório — Registro #' + r.id);
  }

  function previewTodos() {
    var btn = document.getElementById('btnImprimirTodos');
    var htmlOriginal = btn ? btn.innerHTML : '';
    if (btn) {
      btn.disabled = true;
      btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Carregando...';
    }

    fetch(window.PQ_TODOS_URL, {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    })
      .then(function (resp) {
        return resp.text().then(function (txt) {
          try {
            return { status: resp.status, json: extrairJsonMarcado(txt), raw: txt };
          } catch (e) {
            return { status: resp.status, json: null, raw: txt };
          }
        });
      })
      .then(function (res) {
        if (!res.json || !res.json.ok || !Array.isArray(res.json.itens)) {
          var detalhe = (res.json && res.json.erro)
            ? res.json.erro
            : ('Resposta inválida do servidor (HTTP ' + res.status + ').');
          alert('Não foi possível carregar todas as ocorrências: ' + detalhe);
          return;
        }
        if (res.json.itens.length === 0) {
          alert('Nenhuma ocorrência encontrada para impressão.');
          return;
        }
        abrirOverlay(res.json.itens, 'Pré-visualização do relatório — ' + res.json.itens.length + ' ocorrência(s)');
      })
      .catch(function (err) {
        alert('Erro de rede ao carregar todas as ocorrências: ' + (err && err.message ? err.message : 'falha desconhecida'));
      })
      .finally(function () {
        if (btn) {
          btn.disabled = false;
          btn.innerHTML = htmlOriginal;
        }
      });
  }

  function imprimirRelatorio() {
    if (!listaAtual || listaAtual.length === 0) return;
    var tituloDoc = listaAtual.length === 1
      ? 'Ocorrência #' + listaAtual[0].id
      : 'Ocorrências (' + listaAtual.length + ' registros)';

    var f = document.createElement('iframe');
    f.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
    document.body.appendChild(f);

    var d = f.contentWindow.document;
    d.open();
    d.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + esc(tituloDoc) + '</title>' +
            '<style>' + cssRelatorio() + '@page{size:A4;margin:10mm}html,body{margin:0;background:#fff}.pq-folha{gap:0;max-width:none;}</style>' +
            '</head><body><div class="pq-folha">' + renderizarItensRelatorio(listaAtual) + '</div></body></html>');
    d.close();

    var imgs = Array.prototype.slice.call(d.images || []);
    var pendentes = imgs.filter(function (i) { return !i.complete; }).length;
    var impresso = false;

    function imprimir() {
      if (impresso) return;
      impresso = true;
      try { f.contentWindow.focus(); f.contentWindow.print(); } catch (e) {}
      setTimeout(function () { if (f.parentNode) f.parentNode.removeChild(f); }, 2000);
    }

    if (pendentes === 0) {
      setTimeout(imprimir, 250);
    } else {
      imgs.forEach(function (i) {
        if (!i.complete) {
          i.addEventListener('load',  function () { if (--pendentes <= 0) imprimir(); });
          i.addEventListener('error', function () { if (--pendentes <= 0) imprimir(); });
        }
      });
      setTimeout(imprimir, 2500);
    }
  }

  document.addEventListener('click', function (ev) {
    var btnPrint = ev.target.closest ? ev.target.closest('[data-print-id]') : null;
    if (btnPrint) {
      ev.preventDefault();
      var id = parseInt(btnPrint.getAttribute('data-print-id'), 10);
      if (!isNaN(id)) previewIndividual(id);
      return;
    }

    var btnTodos = ev.target.closest ? ev.target.closest('#btnImprimirTodos') : null;
    if (btnTodos) {
      ev.preventDefault();
      previewTodos();
      return;
    }

    if (ev.target.closest && ev.target.closest('#btnExecutarImpressao')) {
      ev.preventDefault();
      imprimirRelatorio();
      return;
    }

    if (ev.target.closest && ev.target.closest('#btnFecharRelatorio')) {
      ev.preventDefault();
      fecharRelatorio();
      return;
    }

    if (ev.target && ev.target.id === 'pqOverlay') {
      fecharRelatorio();
    }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') fecharRelatorio();
  });

  window.pqPreviewRelatorio = previewIndividual;
  window.pqPreviewTodos = previewTodos;
  window.pqFecharRelatorio = fecharRelatorio;
  window.pqImprimirRelatorio = imprimirRelatorio;
})();