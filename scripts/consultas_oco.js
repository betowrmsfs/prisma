/* ==========================================================
   PRISMA - Consulta / Listagem de Ocorrências
   Local: /prisma/scripts/consultas.js
   ========================================================== */
(function () {
  var REG = window.PQ_REG || {};
  var TODOS_URL = window.PQ_TODOS_URL || '';
  var LOCAL_DATA = window.PQ_LOCAL_DATA || '';
  var EMITIDO_EM = window.PQ_EMITIDO_EM || '';
  var CSS_URL = window.PQ_CSS_URL || '/prisma/estilos/consultas_oco.css';

  var ov = document.getElementById('pqOverlay');
  var folha = document.getElementById('pqFolha');
  var btnImprimir = document.getElementById('btnExecutarImpressao');
  var btnFechar = document.getElementById('btnFecharRelatorio');
  var btnTodos = document.getElementById('btnImprimirTodos');

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&')
      .replace(/</g, '<')
      .replace(/>/g, '>')
      .replace(/"/g, '"');
  }

  function montarFichaHtml(it) {
    var codTxt = it.codigo ? ' (Cód.: ' + esc(it.codigo) + ')' : '';
    var pad = esc(it.fotoPad || '/prisma/uploads/alunos/imgSemMasculino.jpg');
    var src = esc(it.foto || pad);
    return (
      '<article class="pq-ficha">' +
        '<div class="pq-ficha-cab">' +
          '<img class="pq-ficha-foto" src="' + src + '" alt="" onerror="this.onerror=null;this.src=\'' + pad + '\';">' +
          '<div>' +
            '<div class="pq-ficha-nome">' + esc(it.aluno) + codTxt + '</div>' +
            '<div class="pq-rel-sub">Registro #' + esc(it.id) + ' · Situação: ' + esc(it.situacao) + '</div>' +
          '</div>' +
        '</div>' +
        '<div class="pq-ficha-grid">' +
          '<div><b>Tipo:</b> ' + esc(it.tipo) + '</div>' +
          '<div><b>Ação:</b> ' + esc(it.acao) + '</div>' +
          '<div><b>Período:</b> ' + esc(it.periodo) + '</div>' +
          '<div><b>Data/Hora:</b> ' + esc(it.data) + '</div>' +
          '<div><b>Digitador:</b> ' + esc(it.digitador) + '</div>' +
          '<div><b>Situação:</b> ' + esc(it.situacao) + '</div>' +
        '</div>' +
        '<div class="pq-ficha-relato-lbl">Relato da ocorrência</div>' +
        '<div class="pq-ficha-relato">' + esc(it.relato) + '</div>' +
      '</article>'
    );
  }

  function montarDocumentoRelatorio(titulo, subtitulo, itens) {
    var fichas = itens.map(montarFichaHtml).join('');
    if (!fichas) {
      fichas = '<p>Nenhum registro para exibir.</p>';
    }
    return (
      '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><title>' + esc(titulo) + '</title>' +
      '<link rel="stylesheet" href="' + esc(CSS_URL) + '">' +
      '<style>' +
        'body{margin:0;padding:0;background:#fff;color:#111827;font-family:"Segoe UI",Arial,Helvetica,sans-serif;}' +
        '.pq-folha{width:100%;max-width:none;margin:0;padding:4px 0;box-shadow:none;border-radius:0;}' +
        '@media print{@page{size:A4 portrait;margin:12mm;}}' +
      '</style></head><body>' +
      '<div class="pq-folha">' +
        '<div class="pq-rel-topo">' +
          '<div><h1 class="pq-rel-titulo">' + esc(titulo) + '</h1><div class="pq-rel-sub">' + esc(subtitulo) + '</div></div>' +
          '<div class="pq-rel-meta">PRISMA · Ocorrências<br>Emitido em: ' + esc(EMITIDO_EM) + '</div>' +
        '</div>' +
        fichas +
        '<div class="pq-rel-rodape">' +
          '<span>' + esc(LOCAL_DATA) + '</span>' +
          '<span>Total de ocorrência(s): ' + itens.length + '</span>' +
        '</div>' +
      '</div></body></html>'
    );
  }

  function abrirRelatorio(titulo, subtitulo, itens) {
    if (!ov || !folha) return;
    var tempHtml = montarDocumentoRelatorio(titulo, subtitulo, itens);
    var matchBody = tempHtml.match(/<div class="pq-folha">([\s\S]*)<\/div><\/body>/);
    folha.innerHTML = matchBody ? matchBody[1] : '';
    ov.setAttribute('data-print-html', tempHtml);
    ov.classList.add('aberto');
    ov.scrollTop = 0;
  }

  function fecharRelatorio() {
    if (!ov) return;
    ov.classList.remove('aberto');
    ov.removeAttribute('data-print-html');
  }

  function imprimirHtml(htmlDoc) {
    var antigo = document.getElementById('pqPrintFrame');
    if (antigo) antigo.remove();

    var iframe = document.createElement('iframe');
    iframe.id = 'pqPrintFrame';
    iframe.setAttribute('aria-hidden', 'true');
    iframe.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden;';
    document.body.appendChild(iframe);

    var doc = iframe.contentWindow.document;
    doc.open();
    doc.write(htmlDoc);
    doc.close();

    var disparou = false;
    function acionarPrint() {
      if (disparou) return;
      disparou = true;
      setTimeout(function () {
        try {
          iframe.contentWindow.focus();
          iframe.contentWindow.print();
        } catch (e) {
          window.print();
        }
        setTimeout(function () {
          if (iframe && iframe.parentNode) iframe.parentNode.removeChild(iframe);
        }, 1500);
      }, 250);
    }

    iframe.onload = acionarPrint;
    setTimeout(acionarPrint, 600);
  }

  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest('[data-print-id]');
    if (!btn) return;
    var id = btn.getAttribute('data-print-id');
    var item = REG[id];
    if (!item) return;
    abrirRelatorio(
      'Registro de Ocorrência #' + item.id,
      'Aluno: ' + item.aluno + (item.codigo ? ' (Cód.: ' + item.codigo + ')' : ''),
      [item]
    );
  });

  if (btnTodos && TODOS_URL) {
    btnTodos.addEventListener('click', function () {
      var textoOriginal = btnTodos.innerHTML;
      btnTodos.disabled = true;
      btnTodos.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Preparando...';

      fetch(TODOS_URL, { credentials: 'same-origin' })
        .then(function (r) { return r.text(); })
        .then(function (raw) {
          var m = raw.match(/<!--JSON_START-->([\s\S]*?)<!--JSON_END-->/);
          var jsonStr = m ? m[1] : raw;
          var data = JSON.parse(jsonStr);
          if (!data || !data.ok) {
            throw new Error((data && data.erro) || 'Falha ao carregar registros.');
          }
          var itens = data.itens || [];
          abrirRelatorio(
            'Relatório de Ocorrências',
            'Registros filtrados (' + itens.length + ' ocorrência(s))',
            itens
          );
        })
        .catch(function (err) {
          alert('Não foi possível carregar todos os registros para impressão: ' + err.message);
        })
        .finally(function () {
          btnTodos.disabled = false;
          btnTodos.innerHTML = textoOriginal;
        });
    });
  }

  if (btnFechar) {
    btnFechar.addEventListener('click', fecharRelatorio);
  }

  if (ov) {
    ov.addEventListener('click', function (ev) {
      if (ev.target === ov) fecharRelatorio();
    });
  }

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && ov && ov.classList.contains('aberto')) {
      fecharRelatorio();
    }
  });

  if (btnImprimir) {
    btnImprimir.addEventListener('click', function () {
      var htmlDoc = ov ? ov.getAttribute('data-print-html') : '';
      if (htmlDoc) {
        imprimirHtml(htmlDoc);
      } else {
        window.print();
      }
    });
  }
})();