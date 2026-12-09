(function () {
  'use strict';

  var app = document.getElementById('cmApp');
  if (!app) return;

  var URL_AJAX  = app.getAttribute('data-ajax') || '';
  var URL_FOTOS = app.getAttribute('data-fotos') || '';
  var PAGINA    = app.getAttribute('data-pagina') || 'geral/carometro';

  var salas = [];
  try {
    salas = JSON.parse(document.getElementById('cmDadosSalas').textContent || '[]');
  } catch (e) {
    salas = [];
  }

  var selectCelula = document.getElementById('f_celula');
  var selectSala   = document.getElementById('f_sala');
  var grid         = document.getElementById('lista_alunos');
  var estado       = document.getElementById('cmEstado');
  var badgeTotal   = document.getElementById('cmBadgeTotal');
  var badgeInat    = document.getElementById('cmBadgeInativos');
  var reqAtual     = null;

  /* ======================================================================
     Toast e modal padrão PRISMA
     ====================================================================== */
  function escaparHtml(texto) {
    var div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
  }

  var ToastPrisma = typeof Swal !== 'undefined' ? Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 2600,
    timerProgressBar: true,
    background: '#132c4e',
    color: '#f1f5f9',
    didOpen: function (toast) {
      toast.addEventListener('mouseenter', Swal.stopTimer);
      toast.addEventListener('mouseleave', Swal.resumeTimer);
    }
  }) : null;

  function notificarToast(icon, title) {
    if (ToastPrisma) {
      ToastPrisma.fire({ icon: icon || 'info', title: title || '' });
    }
  }

  var BASE_SWAL = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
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

  function alertaPadrao(opcoes) {
    if (typeof Swal === 'undefined') {
      window.alert((opcoes && opcoes.mensagem) || 'Aviso');
      return Promise.resolve();
    }
    var config = Object.assign({}, BASE_SWAL, opcoes || {});
    if (config.mensagem !== undefined) {
      config.html = '<p style="text-align: left; margin: 0;">' + escaparHtml(String(config.mensagem)) + '</p>';
      delete config.mensagem;
    }
    return Swal.fire(config);
  }

  /* ======================================================================
     Utilitários de DOM (texto sempre via textContent: sem risco de injeção)
     ====================================================================== */
  function el(tag, classe, texto) {
    var n = document.createElement(tag);
    if (classe) n.className = classe;
    if (texto !== undefined && texto !== null) n.textContent = texto;
    return n;
  }

  function icone(nome) {
    var i = document.createElement('i');
    i.className = 'ti ti-' + nome;
    i.setAttribute('aria-hidden', 'true');
    return i;
  }

  function mostrarEstado(tipo, icon, mensagem) {
    estado.className = 'cm-estado' + (tipo ? ' is-' + tipo : '');
    estado.textContent = '';
    estado.appendChild(icone(icon));
    estado.appendChild(document.createTextNode(mensagem));
    estado.style.display = 'block';
  }

  function ocultarEstado() {
    estado.style.display = 'none';
  }

  function atualizarContadores(total, inativos) {
    badgeTotal.textContent = total + (total === 1 ? ' aluno' : ' alunos');
    if (inativos > 0) {
      badgeInat.textContent = inativos + (inativos === 1 ? ' inativo' : ' inativos');
      badgeInat.style.display = '';
    } else {
      badgeInat.style.display = 'none';
    }
  }

  /* ======================================================================
     Filtros
     ====================================================================== */
  function setHabilitado(selectEl, habilitado) {
    selectEl.disabled = !habilitado;
    selectEl.classList.toggle('select-disabled', !habilitado);
    var wrap = selectEl.closest('.cm-select-campo');
    if (wrap) wrap.classList.toggle('is-disabled', !habilitado);
  }

  function atualizarBotaoLimpar() {
    var btn = document.getElementById('btnLimparFiltrosCm');
    if (!btn) return;
    var temFiltro = !!(selectCelula.value || selectSala.value);
    btn.classList.toggle('is-oculto', !temFiltro);
    if (temFiltro) {
      btn.removeAttribute('aria-hidden');
      btn.removeAttribute('tabindex');
    } else {
      btn.setAttribute('aria-hidden', 'true');
      btn.setAttribute('tabindex', '-1');
    }
  }

  function atualizarUrl() {
    if (!window.history || typeof window.history.replaceState !== 'function') return;
    var p = new URLSearchParams();
    p.set('pagina', PAGINA);
    if (selectCelula.value) p.set('filtro_celula', selectCelula.value);
    if (selectSala.value)   p.set('filtro_sala_id', selectSala.value);
    window.history.replaceState(null, '', 'blank.php?' + p.toString());
  }

  function rotuloSala(s) {
    return s.gstp + (s.turno ? ' — Turno: ' + s.turno : '');
  }

  function popularSalas(celulaId) {
    var frag = document.createDocumentFragment();
    var primeira = document.createElement('option');
    primeira.value = '';
    primeira.textContent = celulaId ? '-- 2. Sala / GSTP --' : '-- Aguardando Célula --';
    frag.appendChild(primeira);

    if (celulaId) {
      salas.filter(function (s) { return String(s.celula) === String(celulaId); })
        .forEach(function (s) {
          var opt = document.createElement('option');
          opt.value = String(s.id);
          opt.textContent = rotuloSala(s);
          frag.appendChild(opt);
        });
    }

    selectSala.innerHTML = '';
    selectSala.appendChild(frag);
    selectSala.value = '';
    setHabilitado(selectSala, !!celulaId);
  }

  function resetarLista() {
    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
      reqAtual = null;
    }
    grid.textContent = '';
    atualizarContadores(0, 0);
    mostrarEstado('', 'users', 'Selecione uma Célula e uma Sala acima para carregar a lista de alunos.');
  }

  selectCelula.addEventListener('change', function () {
    popularSalas(this.value);
    resetarLista();
    atualizarBotaoLimpar();
    atualizarUrl();
  });

  selectSala.addEventListener('change', function () {
    atualizarBotaoLimpar();
    atualizarUrl();
    if (!this.value) {
      resetarLista();
      return;
    }
    carregarAlunos(this.value, true);
  });

  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest('#btnLimparFiltrosCm');
    if (!btn) return;
    ev.preventDefault();
    selectCelula.value = '';
    popularSalas('');
    resetarLista();
    atualizarBotaoLimpar();
    atualizarUrl();
    notificarToast('info', 'Filtros redefinidos.');
  });

  /* ======================================================================
     Foto ampliada (modal)
     ====================================================================== */
  function ampliarFoto(nome, src) {
    if (typeof Swal === 'undefined') return;
    var moldura = el('div', 'cm-zoom-moldura');
    var img = document.createElement('img');
    img.alt = nome;
    img.src = src;
    moldura.appendChild(img);

    Swal.fire(Object.assign({}, BASE_SWAL, {
      title: nome,
      html: moldura,
      showConfirmButton: true,
      confirmButtonText: 'Fechar'
    }));
  }

  /* ======================================================================
     Cards
     ====================================================================== */
  function linhaInfo(icon, texto, titulo) {
    var linha = el('div', 'cm-info');
    linha.title = titulo || texto;
    linha.appendChild(icone(icon));
    linha.appendChild(el('span', '', texto));
    return linha;
  }

  function situacaoAtiva(a) {
    var s = String(a.SITUACAO === null || a.SITUACAO === undefined || a.SITUACAO === '' ? 'ATIVO' : a.SITUACAO).trim().toUpperCase();
    return (s === 'ATIVO' || s === '1');
  }

  function formatarNascimento(valor) {
    var txt = valor ? String(valor).trim() : '';
    if (!txt || txt === '00/00/0000' || txt === '0000-00-00') {
      return 'N/A';
    }
    if (/^\d{2}\/\d{2}\/\d{4}$/.test(txt)) {
      return txt;
    }
    var matchIso = /^(\d{4})-(\d{2})-(\d{2})/.exec(txt);
    if (matchIso) {
      return matchIso[3] + '/' + matchIso[2] + '/' + matchIso[1];
    }
    return txt;
  }

  function obterNomeAluno(a) {
    var candidatos = [a.NOME, a.nome, a.aluno_nome];
    for (var i = 0; i < candidatos.length; i++) {
      if (candidatos[i] !== null && candidatos[i] !== undefined && String(candidatos[i]).trim() !== '') {
        return String(candidatos[i]).trim();
      }
    }
    return 'Sem Nome';
  }

  function criarCard(a) {
    var codigo     = a.CODIGO ? String(a.CODIGO).trim() : '';
    var nome       = obterNomeAluno(a);
    var nascimento = formatarNascimento(a.NASCIMENTO);
    var celular    = a.CELULAR && String(a.CELULAR).trim() ? String(a.CELULAR).trim() : 'N/A';
    var email      = a.EMAIL && String(a.EMAIL).trim() ? String(a.EMAIL).trim() : 'N/A';
    var ativo      = situacaoAtiva(a);

    var srcFoto = codigo ? URL_FOTOS + encodeURIComponent(codigo) + '.jpg' : '';
    var avatar  = 'https://ui-avatars.com/api/?name=' + encodeURIComponent(nome) + '&background=132c4e&color=fff&size=256';

    var card = el('article', 'cm-card' + (ativo ? '' : ' is-inativo'));

    /* Cabeçalho azul com o nome completo */
    var topo = el('div', 'cm-card-topo');
    topo.title = nome;
    topo.appendChild(icone('user'));
    topo.appendChild(el('span', 'cm-card-nome', nome));
    card.appendChild(topo);

    /* Corpo */
    var corpo = el('div', 'cm-card-corpo');

    var moldura = el('div', 'cm-foto-moldura');
    moldura.title = 'Clique para ampliar';
    var passe = el('div', 'cm-foto-passe');
    var foto = el('div', 'cm-foto');
    var img = document.createElement('img');
    img.alt = nome;
    img.loading = 'lazy';
    img.onerror = function () {
      this.onerror = null;
      this.src = avatar;
    };
    img.src = srcFoto || avatar;
    foto.appendChild(img);
    passe.appendChild(foto);
    moldura.appendChild(passe);
    moldura.addEventListener('click', function () {
      ampliarFoto(nome, img.currentSrc || img.src);
    });
    corpo.appendChild(moldura);

    corpo.appendChild(linhaInfo('barcode', 'Cód: ' + (codigo || 'N/A'), 'Código: ' + (codigo || 'N/A')));
    corpo.appendChild(linhaInfo('calendar', 'Nasc.: ' + nascimento, 'Nascimento: ' + nascimento));
    corpo.appendChild(linhaInfo('phone', celular, 'Celular: ' + celular));
    corpo.appendChild(linhaInfo('mail', email, 'E-mail: ' + email));

    var statusBox = el('div', 'cm-card-status');
    var chip = el('span', 'cm-status ' + (ativo ? 'is-ativo' : 'is-inativo'));
    chip.appendChild(icone(ativo ? 'circle-check' : 'circle-x'));
    chip.appendChild(document.createTextNode(ativo ? 'Ativo' : 'Inativo'));
    statusBox.appendChild(chip);
    corpo.appendChild(statusBox);

    card.appendChild(corpo);
    return card;
  }

  /* ======================================================================
     Busca dos alunos da sala
     ====================================================================== */
  function carregarAlunos(salaId, avisar) {
    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    grid.textContent = '';
    atualizarContadores(0, 0);
    mostrarEstado('carregando', 'loader-2', 'Carregando alunos...');

    var url = URL_AJAX + (URL_AJAX.indexOf('?') === -1 ? '?' : '&') + 'sala_id=' + encodeURIComponent(salaId);

    fetch(url, {
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      signal: controller ? controller.signal : undefined
    })
      .then(function (resp) {
        return resp.text().then(function (texto) {
          var dados;
          try {
            dados = JSON.parse(texto);
          } catch (e) {
            console.error('Resposta não-JSON de ' + url + ':', texto.substring(0, 500));
            throw new Error('Resposta inválida do servidor.');
          }
          if (resp.status === 401) {
            var erroSessao = new Error(dados.error || 'Sessão expirada.');
            erroSessao.sessao = true;
            throw erroSessao;
          }
          return dados;
        });
      })
      .then(function (data) {
        if (selectSala.value !== String(salaId)) return;

        var alunos = Array.isArray(data.alunos) ? data.alunos : [];

        if (!alunos.length) {
          atualizarContadores(0, 0);
          mostrarEstado('aviso', 'info-circle', 'Nenhum aluno encontrado para a sala selecionada.');
          return;
        }

        var frag = document.createDocumentFragment();
        var inativos = 0;
        alunos.forEach(function (a) {
          if (!situacaoAtiva(a)) inativos++;
          frag.appendChild(criarCard(a));
        });

        grid.textContent = '';
        grid.appendChild(frag);
        ocultarEstado();
        atualizarContadores(alunos.length, inativos);

        if (avisar) {
          notificarToast('success', alunos.length + (alunos.length === 1 ? ' aluno carregado!' : ' alunos carregados!'));
        }
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        console.error('Erro ao carregar lista de alunos:', err);
        grid.textContent = '';
        atualizarContadores(0, 0);
        mostrarEstado('erro', 'alert-triangle', 'Ocorreu um erro ao carregar os dados. Tente novamente.');
        alertaPadrao({
          icon: 'error',
          title: err && err.sessao ? 'Sessão expirada' : 'Erro ao carregar alunos',
          mensagem: err && err.sessao
            ? 'Sua sessão expirou. Faça login novamente para visualizar os alunos.'
            : 'Não foi possível carregar a lista de alunos desta sala. Tente novamente.'
        });
      })
      .finally(function () {
        if (reqAtual === controller) {
          reqAtual = null;
        }
      });
  }

  /* Estado inicial (ex.: página atualizada com sala já selecionada na URL) */
  setHabilitado(selectSala, !!selectCelula.value);
  atualizarBotaoLimpar();
  if (selectSala.value) {
    carregarAlunos(selectSala.value, false);
  }
})();