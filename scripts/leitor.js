(function () {
  'use strict';

  var inputDir      = document.getElementById('dirLeitor');
  var labelDir      = document.getElementById('btnEscolherPastaLeitor');
  var infoEl        = document.getElementById('infoLeitor');
  var selectSep     = document.getElementById('sepLeitor');
  var switchArq     = document.getElementById('switchArqLeitor');
  var labelResp     = document.getElementById('labelArqRespostas');
  var labelGab      = document.getElementById('labelArqGabaritos');
  var botaoGo       = document.getElementById('goLeitor');
  var botaoDl       = document.getElementById('dlLeitor');
  var saidaEl       = document.getElementById('outLeitor');
  var selectCelula  = document.getElementById('celulaLeitor');
  var selectSerie   = document.getElementById('serieLeitor');

  if (!inputDir || !botaoGo || !saidaEl || !selectCelula || !selectSerie) return;

  var files       = [];
  var lastText    = '';
  var FUNDO_CLARO = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST = 2200;
  var series      = [];
  var lendo       = false;

  try {
    series = JSON.parse(selectSerie.getAttribute('data-series') || '[]');
  } catch (e) {
    series = [];
  }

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

  function obterNomeArquivo() {
    return (switchArq && switchArq.checked) ? 'gabaritos.txt' : 'respostas.txt';
  }

  function atualizarVisualSwitch() {
    var ehGabarito = !!(switchArq && switchArq.checked);
    if (labelResp) labelResp.classList.toggle('is-ativa', !ehGabarito);
    if (labelGab) labelGab.classList.toggle('is-ativa', ehGabarito);
  }

  if (switchArq) {
    switchArq.addEventListener('change', atualizarVisualSwitch);
    atualizarVisualSwitch();
  }

  if (labelResp && switchArq) {
    labelResp.addEventListener('click', function () {
      if (switchArq.disabled) return;
      switchArq.checked = false;
      atualizarVisualSwitch();
    });
  }

  if (labelGab && switchArq) {
    labelGab.addEventListener('click', function () {
      if (switchArq.disabled) return;
      switchArq.checked = true;
      atualizarVisualSwitch();
    });
  }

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

  function avisar(icone, titulo, htmlCorpo) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          icon: icone,
          title: titulo,
          html: htmlCorpo
        });
        Swal.fire(config).then(resolve);
      } else {
        window.alert(titulo);
        resolve();
      }
    });
  }

  function definirBotaoDesabilitado(el, desabilitado) {
    if (!el) return;
    el.disabled = !!desabilitado;
    el.classList.toggle('is-disabled', !!desabilitado);
    if (el.tagName === 'LABEL') {
      el.setAttribute('aria-disabled', desabilitado ? 'true' : 'false');
    }
  }

  /* ============ CÉLULA / SÉRIE ============ */
  function obterSerieSelecionada() {
    var id = selectSerie.value;
    if (!id) return null;
    for (var i = 0; i < series.length; i++) {
      if (String(series[i].id) === id) return series[i];
    }
    return null;
  }

  function atualizarBotaoLeitura() {
    definirBotaoDesabilitado(botaoGo, lendo || !files.length || !obterSerieSelecionada());
  }

  function filtrarSeries() {
    var celula = selectCelula.value;
    var filtradas = series.filter(function (s) {
      return celula !== '' && String(s.celula) === celula;
    });
    var textoPadrao = !celula
      ? 'Selecione primeiro a célula'
      : (filtradas.length ? 'Selecione a série' : 'Nenhuma série nesta célula');

    selectSerie.innerHTML = '';
    selectSerie.add(new Option(textoPadrao, ''));
    filtradas.forEach(function (s) {
      selectSerie.add(new Option(s.descricao, s.id));
    });
    selectSerie.disabled = !filtradas.length;
    atualizarBotaoLeitura();
  }

  selectCelula.addEventListener('change', filtrarSeries);
  selectSerie.addEventListener('change', atualizarBotaoLeitura);
  filtrarSeries();

  /* ============ CONFIGURAÇÃO / NÚCLEO DE LEITURA ============ */
  // Coordenadas calibradas num espaço normalizado de 2000x3000, ancorado nas 4 marcas redondas dos cantos.
  var P = { thr: 120, markThr: 170, fillMin: 0.5, R: 13 };
  var OFFS = [-6, -3, 0, 3, 6];
  var DISC = [];
  for (var dy0 = -P.R; dy0 <= P.R; dy0 += 2) {
    for (var dx0 = -P.R; dx0 <= P.R; dx0 += 2) {
      if (dx0 * dx0 + dy0 * dy0 <= P.R * P.R) DISC.push([dx0, dy0]);
    }
  }

  function findMarks(g, W, H) {
    var s = W / 2480;
    var rw = Math.round(W * 0.18);
    var rh = Math.round(H * 0.12);
    var regs = [[0, 0], [W - rw, 0], [W - rw, H - rh], [0, H - rh]]; // TL, TR, BR, BL

    return regs.map(function (reg) {
      var x0 = reg[0];
      var y0 = reg[1];
      var m = new Uint8Array(rw * rh);

      for (var y = 0; y < rh; y++) {
        for (var x = 0; x < rw; x++) {
          if (g[(y0 + y) * W + x0 + x] < P.markThr) m[y * rw + x] = 1;
        }
      }

      var best = null;
      var st = [];

      for (var i = 0; i < m.length; i++) {
        if (m[i] !== 1) continue;
        var a = 0, sx = 0, sy = 0, x1 = 1e9, x2 = -1, y1 = 1e9, y2 = -1;
        m[i] = 2;
        st.push(i);

        while (st.length) {
          var p = st.pop();
          var px = p % rw;
          var py = (p - px) / rw;
          a++;
          sx += px;
          sy += py;
          if (px < x1) x1 = px;
          if (px > x2) x2 = px;
          if (py < y1) y1 = py;
          if (py > y2) y2 = py;
          if (px > 0 && m[p - 1] === 1) { m[p - 1] = 2; st.push(p - 1); }
          if (px < rw - 1 && m[p + 1] === 1) { m[p + 1] = 2; st.push(p + 1); }
          if (py > 0 && m[p - rw] === 1) { m[p - rw] = 2; st.push(p - rw); }
          if (py < rh - 1 && m[p + rw] === 1) { m[p + rw] = 2; st.push(p + rw); }
        }

        var w = x2 - x1 + 1;
        var h = y2 - y1 + 1;
        var ratio = a / (w * h);

        if (
          w > 55 * s && w < 110 * s &&
          h > 55 * s && h < 110 * s &&
          Math.abs(w - h) < 15 * s &&
          a > 1500 * s * s && a < 7500 * s * s &&
          ratio > 0.3 && ratio < 0.9
        ) {
          if (!best || a > best.a) {
            best = { a: a, x: x0 + sx / a, y: y0 + sy / a };
          }
        }
      }

      if (!best) throw new Error('marca de canto não encontrada');
      return [best.x, best.y];
    });
  }

  function homography(src) {
    var D = [[0, 0], [2000, 0], [2000, 3000], [0, 3000]];
    var A = [];

    for (var i = 0; i < 4; i++) {
      var X = D[i][0], Y = D[i][1];
      var x = src[i][0], y = src[i][1];
      A.push([X, Y, 1, 0, 0, 0, -x * X, -x * Y, x]);
      A.push([0, 0, 0, X, Y, 1, -y * X, -y * Y, y]);
    }

    for (var c = 0; c < 8; c++) {
      var p = c;
      for (var r = c + 1; r < 8; r++) {
        if (Math.abs(A[r][c]) > Math.abs(A[p][c])) p = r;
      }
      var tmp = A[c];
      A[c] = A[p];
      A[p] = tmp;

      for (var r2 = 0; r2 < 8; r2++) {
        if (r2 === c) continue;
        var f = A[r2][c] / A[c][c];
        for (var k = c; k < 9; k++) A[r2][k] -= f * A[c][k];
      }
    }

    return A.map(function (row, idx) {
      return row[8] / row[idx];
    });
  }

  function makeReader(g, W, H, h) {
    var px = function (X, Y) {
      var d = h[6] * X + h[7] * Y + 1;
      var xi = Math.round((h[0] * X + h[1] * Y + h[2]) / d);
      var yi = Math.round((h[3] * X + h[4] * Y + h[5]) / d);
      return (xi < 0 || yi < 0 || xi >= W || yi >= H) ? 255 : g[yi * W + xi];
    };

    var fill = function (cx, cy) {
      var best = 0;
      for (var iy = 0; iy < OFFS.length; iy++) {
        for (var ix = 0; ix < OFFS.length; ix++) {
          var oy = OFFS[iy];
          var ox = OFFS[ix];
          var d = 0;
          for (var id = 0; id < DISC.length; id++) {
            var dx = DISC[id][0];
            var dy = DISC[id][1];
            if (px(cx + ox + dx, cy + oy + dy) < P.thr) d++;
          }
          if (d / DISC.length > best) best = d / DISC.length;
        }
      }
      return best;
    };

    return { px: px, fill: fill };
  }

  function pick(fs) {
    var m = [];
    fs.forEach(function (f, i) {
      if (f > P.fillMin) m.push(i);
    });
    return m.length === 1 ? m[0] : -1;
  }

  function analyze(g, W, H) {
    var r = makeReader(g, W, H, homography(findMarks(g, W, H)));
    var row = function (x0, y, step, n) {
      var arr = [];
      for (var k = 0; k < n; k++) arr.push(r.fill(x0 + k * step, y));
      return pick(arr);
    };

    var ra = '';
    for (var i = 0; i < 8; i++) {
      var v = row(12.5, 435.2 + i * 86.6, 76.54, 10);
      ra += v < 0 ? '?' : v;
    }

    var cor = ['1', '2', '3'][pick([836, 914, 992].map(function (x) { return r.fill(x, 937); }))] || '0';
    var lingua = ['1', '2', '3'][pick([1547, 1623, 1700].map(function (x) { return r.fill(x, 937); }))] || '0';

    var ans = [];
    [212, 564, 917, 1308.6, 1662.7].forEach(function (x0) {
      for (var q = 0; q < 15; q++) {
        var av = row(x0, 1823.5 + q * 61.2, 55, 5);
        ans.push(av < 0 ? '0' : 'ABCDE'[av]);
      }
    });

    return { ra: ra, cor: cor, lingua: lingua, ans: ans };
  }

  async function loadGray(file) {
    var bmp = await createImageBitmap(file);
    var c = document.createElement('canvas');
    c.width = bmp.width;
    c.height = bmp.height;
    var ctx = c.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(bmp, 0, 0);
    bmp.close();

    var d = ctx.getImageData(0, 0, c.width, c.height).data;
    var g = new Uint8Array(c.width * c.height);
    for (var i = 0, j = 0; j < g.length; i += 4, j++) {
      g[j] = (d[i] * 299 + d[i + 1] * 587 + d[i + 2] * 114) / 1000;
    }
    return { g: g, W: c.width, H: c.height };
  }

  function download(text, nomeArquivo) {
    var arquivoFinal = nomeArquivo || obterNomeArquivo();
    var blob = new Blob(['\uFEFF' + text], { type: 'text/plain;charset=utf-8' });
    var url = URL.createObjectURL(blob);
    var a = document.createElement('a');
    a.href = url;
    a.download = arquivoFinal;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(function () { URL.revokeObjectURL(url); }, 2000);
  }

  /* ============ EVENTOS DA INTERFACE ============ */
  inputDir.addEventListener('change', function (e) {
    var lista = Array.prototype.slice.call(e.target.files || []);
    files = lista
      .filter(function (f) { return /\.(png|jpe?g|bmp|webp)$/i.test(f.name); })
      .sort(function (a, b) {
        return a.name.localeCompare(b.name, undefined, { numeric: true });
      });

    if (infoEl) {
      infoEl.textContent = files.length
        ? files.length + ' imagem(ns) encontrada(s).'
        : 'Nenhuma imagem encontrada na pasta.';
    }
    atualizarBotaoLeitura();
  });

  if (botaoDl) {
    botaoDl.addEventListener('click', function () {
      if (!lastText) return;
      var nomeArquivo = obterNomeArquivo();
      download(lastText, nomeArquivo);
      mostrarToast('Download iniciado', 'Arquivo ' + nomeArquivo + ' baixado novamente.');
    });
  }

  botaoGo.addEventListener('click', async function () {
    var serieEscolhida = obterSerieSelecionada();
    if (!files.length || !serieEscolhida) return;

    var sep = selectSep && selectSep.value === '\\t' ? '\t' : (selectSep ? selectSep.value : ';');
    var nomeArquivo = obterNomeArquivo();
    // Coluna SERIE do TXT: value do dropdown (id da série)
    var serie = selectSerie.value;
    var n = files.length;
    var cabecalho = ['COR', 'LINGUA'];
    for (var k = 0; k < 100; k++) cabecalho.push('Q' + (k + 1));
    cabecalho.push('SERIE', 'RA');

    var lines = [cabecalho.join(sep)];
    var ok = 0;
    var bad = 0;
    var t0 = Date.now();

    lendo = true;
    atualizarBotaoLeitura();
    selectCelula.disabled = true;
    selectSerie.disabled = true;
    definirBotaoDesabilitado(labelDir, true);
    definirBotaoDesabilitado(botaoDl, true);
    if (switchArq) switchArq.disabled = true;
    saidaEl.value = '';

    var htmlProgresso =
      '<div id="scLeitor" class="leitor-progresso-contador">0 / ' + n + '</div>' +
      '<progress id="sbLeitor" class="leitor-progresso-barra" max="' + n + '" value="0"></progress>' +
      '<div id="sfLeitor" class="leitor-progresso-arquivo"></div>' +
      '<div id="stLeitor" class="leitor-progresso-tempo"></div>';

    if (window.Swal) {
      Swal.fire(Object.assign({}, ALERTA_BASE, {
        title: 'Lendo cartões…',
        allowOutsideClick: false,
        allowEscapeKey: false,
        showConfirmButton: false,
        html: htmlProgresso
      }));
    }

    for (var i = 0; i < n; i++) {
      var sf = document.getElementById('sfLeitor');
      if (sf) sf.textContent = 'Lendo: ' + files[i].name;

      await new Promise(function (resolve) { setTimeout(resolve, 20); });

      try {
        var imgData = await loadGray(files[i]);
        var a = analyze(imgData.g, imgData.W, imgData.H);
        var q = a.ans.slice();
        while (q.length < 100) q.push('0');
        lines.push([a.cor, a.lingua].concat(q, [serie, a.ra]).join(sep));
        ok++;
      } catch (e) {
        lines.push(['ERRO_LEITURA', files[i].name, e && e.message ? e.message : 'erro'].join(sep));
        bad++;
      }

      var sc = document.getElementById('scLeitor');
      var sb = document.getElementById('sbLeitor');
      var st = document.getElementById('stLeitor');
      if (sc) sc.textContent = (i + 1) + ' / ' + n;
      if (sb) sb.value = i + 1;
      if (st) st.textContent = 'Tempo: ' + Math.round((Date.now() - t0) / 1000) + 's';

      saidaEl.value = lines.join('\n');
    }

    if (window.Swal && Swal.isVisible()) {
      Swal.close();
    }

    lastText = lines.join('\r\n');
    download(lastText, nomeArquivo);

    definirBotaoDesabilitado(botaoDl, false);
    lendo = false;
    selectCelula.disabled = false;
    selectSerie.disabled = false;
    atualizarBotaoLeitura();
    definirBotaoDesabilitado(labelDir, false);
    if (switchArq) switchArq.disabled = false;

    var resumoHtml =
      '<p class="swal-fil-intro swal-fil-intro-unica">' +
      '<strong>' + escaparHtml(ok) + '</strong> lido(s) com sucesso' +
      (bad ? '<br><strong>' + escaparHtml(bad) + '</strong> com erro (linha marcada ERRO_LEITURA)' : '') +
      '<br>Arquivo <strong>' + escaparHtml(nomeArquivo) + '</strong> gerado.' +
      '</p>';

    await avisar(bad ? 'warning' : 'success', 'Leitura concluída', resumoHtml);
  });
})();