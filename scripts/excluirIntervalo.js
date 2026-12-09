(function () {
  'use strict';

  var formFiltro     = document.getElementById('formFiltrosExc');
  var areaResultados = document.getElementById('areaResultadosExc');
  var barraTopo      = document.getElementById('excToolbarTopo');
  var btnExcluir     = document.getElementById('btnExcluirDados');

  if (!formFiltro || !areaResultados) return;

  /* Caminho base da página, sem a duplicação /prisma/prisma/ */
  var CAMINHO_PAGINA = (function () {
    var caminho = String(window.location.pathname || '/prisma/blank.php');
    return caminho.replace(/(\/prisma)(?:\/prisma)+(?=\/)/g, '$1');
  })();

  /* Se a página abriu com /prisma/prisma/, corrige a URL imediatamente */
  if (CAMINHO_PAGINA !== window.location.pathname) {
    window.location.replace(CAMINHO_PAGINA + window.location.search + window.location.hash);
    return;
  }

  var anoPadrao    = parseInt(formFiltro.dataset.anoPadrao || String(new Date().getFullYear()), 10) || new Date().getFullYear();
  var URL_ENDPOINT = CAMINHO_PAGINA + '?pagina=diario/excluirIntervalo';
  var reqAtual     = null;
  var TEMPO_TOAST  = 2600;

  var HTML_BOTAO_EXCLUIR = '<i class="ti ti-trash" aria-hidden="true"></i><span>Excluir dados</span>';

  /* ============ Alertas e toast no padrão SweetAlert adotado (swal-fil) ============ */
  var ALERTA_BASE = {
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

  function escaparHtml(texto) {
    var div = document.createElement('div');
    div.textContent = texto == null ? '' : String(texto);
    return div.innerHTML;
  }

  function avisar(icone, titulo, texto) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          icon: icone,
          title: titulo,
          html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>'
        });
        Swal.fire(config).then(resolve);
      } else {
        window.alert(titulo + (texto ? '\n' + texto : ''));
        resolve();
      }
    });
  }

  function toastSucesso(titulo, texto) {
    if (window.Swal) {
      return Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: titulo,
        html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
        showConfirmButton: false,
        timer: TEMPO_TOAST,
        timerProgressBar: true,
        buttonsStyling: false,
        showClass: { popup: 'swal-fil-entrada' },
        customClass: {
          container: 'swal-fil-toast-container',
          popup: 'swal-fil-toast-popup',
          title: 'swal-fil-titulo',
          htmlContainer: 'swal-fil-html'
        }
      });
    }
    window.alert(titulo + '\n' + texto);
    return Promise.resolve();
  }

  function confirmarExclusao(titulo, html) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          title: titulo,
          html: html,
          icon: 'warning',
          showCancelButton: true,
          reverseButtons: true,
          focusCancel: true,
          confirmButtonText: 'Sim, excluir!',
          cancelButtonText: 'Cancelar'
        });
        Swal.fire(config).then(function (res) { resolve(!!res.isConfirmed); });
      } else {
        resolve(window.confirm(titulo));
      }
    });
  }

  /* ============ Leitura segura das respostas AJAX ============ */
  function lerRespostaJson(resp) {
    return resp.text().then(function (txt) {
      var bruto = String(txt || '');
      var ini = bruto.indexOf('<!--HP_JSON_INI-->');
      var fim = bruto.lastIndexOf('<!--HP_JSON_FIM-->');
      if (ini !== -1 && fim > ini) {
        bruto = bruto.substring(ini + 18, fim);
      }
      var data = null;
      try {
        data = JSON.parse(bruto);
      } catch (e) {
        data = null;
        console.error('Resposta não-JSON do servidor (HTTP ' + resp.status + '):', String(txt || '').slice(0, 2000));
      }
      return { ok: resp.ok, status: resp.status, data: data };
    });
  }

  /* ============ Filtros: ano, professor, período, disciplina, sala, turno e data ============ */
  var CAMPOS_FILTRO = [
    'filtro_ano',
    'filtro_professor',
    'filtro_periodo',
    'filtro_disciplina',
    'filtro_sala',
    'filtro_turno',
    'filtro_data'
  ];

  function lerFiltros() {
    var f = {};
    CAMPOS_FILTRO.forEach(function (nome) {
      var el = formFiltro.elements[nome];
      f[nome] = el ? String(el.value).trim() : '';
    });
    if (!formFiltro.elements.filtro_ano) f.filtro_ano = String(anoPadrao);
    return f;
  }

  function filtrosPadrao() {
    var f = {};
    CAMPOS_FILTRO.forEach(function (nome) { f[nome] = ''; });
    f.filtro_ano = String(anoPadrao);
    return f;
  }

  function temFiltro(f) {
    return f.filtro_professor !== '' || f.filtro_periodo !== '' || f.filtro_disciplina !== '' ||
           f.filtro_sala !== '' || f.filtro_turno !== '' || f.filtro_data !== '' ||
           (f.filtro_ano !== '' && f.filtro_ano !== String(anoPadrao));
  }

  function paginaAtual() {
    try {
      var p = parseInt(new URLSearchParams(window.location.search).get('p') || '1', 10);
      return isNaN(p) || p < 1 ? 1 : p;
    } catch (e) {
      return 1;
    }
  }

  /** Parâmetros de filtro (sempre inclui filtro_ano, mesmo vazio = "Todos os anos"). */
  function parametrosFiltros(f) {
    var params = new URLSearchParams();
    params.set('filtro_ano', f.filtro_ano);
    ['filtro_professor', 'filtro_periodo', 'filtro_disciplina', 'filtro_sala', 'filtro_turno', 'filtro_data'].forEach(function (nome) {
      if (f[nome] !== '') params.set(nome, f[nome]);
    });
    return params;
  }

  function construirUrlConsulta(f, pagina) {
    var p = parseInt(pagina || '1', 10);
    if (isNaN(p) || p < 1) p = 1;

    var visiveis = new URLSearchParams();
    visiveis.set('pagina', 'diario/excluirIntervalo');
    parametrosFiltros(f).forEach(function (valor, chave) { visiveis.set(chave, valor); });
    if (p > 1) visiveis.set('p', String(p));

    var ajax = new URLSearchParams(visiveis.toString());
    ajax.set('ajax', '1');

    return {
      urlVisivel: CAMINHO_PAGINA + '?' + visiveis.toString(),
      urlAjax: CAMINHO_PAGINA + '?' + ajax.toString()
    };
  }

  function atualizarBotaoLimpar(f) {
    if (!barraTopo) return;
    var btnLimpar = barraTopo.querySelector('.alunos-limpar');
    var ativo = temFiltro(f);

    if (ativo && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = URL_ENDPOINT;
      link.innerHTML = '<i class="ti ti-eraser" aria-hidden="true"></i>Limpar';
      barraTopo.appendChild(link);
    } else if (!ativo && btnLimpar) {
      btnLimpar.remove();
    }
  }

  function carregarResultadosSemPiscar(filtros, pagina) {
    var f = filtros || lerFiltros();
    var urls = construirUrlConsulta(f, pagina);

    if (typeof window.fetch !== 'function') {
      window.location.href = urls.urlVisivel;
      return Promise.resolve();
    }

    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');
    atualizarBotaoLimpar(f);

    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState(null, '', urls.urlVisivel);
    }

    return fetch(urls.urlAjax, {
      method: 'GET',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      cache: 'no-store',
      credentials: 'same-origin',
      signal: controller ? controller.signal : undefined
    })
      .then(lerRespostaJson)
      .then(function (res) {
        var data = res.data;
        if (!data || data.sucesso !== true || typeof data.html !== 'string') {
          window.location.href = urls.urlVisivel;
          return;
        }
        areaResultados.innerHTML = data.html;
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        window.location.href = urls.urlVisivel;
      })
      .finally(function () {
        if (reqAtual === controller) {
          reqAtual = null;
          areaResultados.classList.remove('is-atualizando');
        }
      });
  }

  formFiltro.addEventListener('submit', function (ev) {
    ev.preventDefault();
    carregarResultadosSemPiscar(lerFiltros(), 1);
  });

  CAMPOS_FILTRO.forEach(function (nome) {
    var campo = formFiltro.elements[nome];
    if (!campo) return;
    campo.addEventListener('change', function () {
      carregarResultadosSemPiscar(lerFiltros(), 1);
    });
  });

  if (barraTopo) {
    barraTopo.addEventListener('click', function (ev) {
      var linkLimpar = ev.target.closest('.alunos-limpar');
      if (!linkLimpar) return;
      ev.preventDefault();
      var padrao = filtrosPadrao();
      CAMPOS_FILTRO.forEach(function (nome) {
        var el = formFiltro.elements[nome];
        if (el) el.value = padrao[nome];
      });
      carregarResultadosSemPiscar(padrao, 1);
    });
  }

  /* ============ Paginação dos cards ============ */
  areaResultados.addEventListener('click', function (ev) {
    var linkPag = ev.target.closest('.paginacao-alunos a');
    if (!linkPag) return;

    var liPai = linkPag.closest('li');
    if (liPai && (liPai.classList.contains('disabled') || liPai.classList.contains('active'))) {
      ev.preventDefault();
      return;
    }
    try {
      var urlObj  = new URL(linkPag.href, window.location.origin);
      var pagAlvo = parseInt(urlObj.searchParams.get('p') || '1', 10);
      ev.preventDefault();
      carregarResultadosSemPiscar(lerFiltros(), isNaN(pagAlvo) ? 1 : pagAlvo);
    } catch (e) {
      /* deixa seguir se URL inválida */
    }
  });

  /* ============ Excluir dados: prévia -> confirmação -> exclusão ============ */
  function formatarDataBr(iso) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(iso || ''));
    return m ? (m[3] + '/' + m[2] + '/' + m[1]) : String(iso || '');
  }

  function rotuloDoCampo(nome, padrao) {
    var el = formFiltro.elements[nome];
    if (!el || String(el.value).trim() === '') return padrao;
    if (el.tagName === 'SELECT') {
      var opcao = el.options[el.selectedIndex];
      return opcao ? String(opcao.text).replace(/\s+/g, ' ').trim() : padrao;
    }
    return String(el.value).trim();
  }

  function linhaResumo(rotulo, valor) {
    return '<li><span>' + escaparHtml(rotulo) + '</span><strong>' + escaparHtml(valor) + '</strong></li>';
  }

  function montarResumoConfirmacao(f, previa) {
    var linhas = '';
    if (formFiltro.elements.filtro_professor) {
      linhas += linhaResumo('Professor', rotuloDoCampo('filtro_professor', 'Todos os professores'));
    }
    linhas += linhaResumo('Ano', rotuloDoCampo('filtro_ano', 'Todos os anos'));
    linhas += linhaResumo('Período', rotuloDoCampo('filtro_periodo', 'Todos os períodos'));
    linhas += linhaResumo('Disciplina', rotuloDoCampo('filtro_disciplina', 'Todas as disciplinas'));
    linhas += linhaResumo('Sala', rotuloDoCampo('filtro_sala', 'Todas as salas'));
    linhas += linhaResumo('Turno', rotuloDoCampo('filtro_turno', 'Todos os turnos'));
    linhas += linhaResumo('A partir de', formatarDataBr(f.filtro_data));

    return '' +
      '<p class="swal-fil-intro">Você está prestes a excluir <strong>permanentemente</strong> os dados abaixo:</p>' +
      '<ul class="exc-resumo-lista">' + linhas + '</ul>' +
      '<div class="exc-resumo-totais">' +
        '<div class="exc-resumo-total">' +
          '<i class="ti ti-calendar-time" aria-hidden="true"></i>' +
          '<span><strong>' + escaparHtml(previa.total_horarios) + '</strong> horário(s) em <strong>' + escaparHtml(previa.total_vinculos) + '</strong> vínculo(s) de sala</span>' +
        '</div>' +
        '<div class="exc-resumo-total">' +
          '<i class="ti ti-notes" aria-hidden="true"></i>' +
          '<span><strong>' + escaparHtml(previa.total_ministrados) + '</strong> conteúdo(s) ministrado(s)</span>' +
        '</div>' +
      '</div>' +
      '<p class="exc-resumo-aviso"><i class="ti ti-alert-triangle" aria-hidden="true"></i>Esta ação não poderá ser desfeita.</p>';
  }

  function definirBotaoOcupado(ocupado, texto) {
    if (!btnExcluir) return;
    btnExcluir.disabled = !!ocupado;
    btnExcluir.innerHTML = ocupado
      ? '<i class="ti ti-loader-2 exc-girando" aria-hidden="true"></i><span>' + escaparHtml(texto || 'Aguarde...') + '</span>'
      : HTML_BOTAO_EXCLUIR;
  }

  function executarExclusao(f) {
    var dados = new FormData();
    dados.append('acao_excluir_intervalo', '1');
    dados.append('ajax', '1');
    parametrosFiltros(f).forEach(function (valor, chave) { dados.append(chave, valor); });

    definirBotaoOcupado(true, 'Excluindo...');

    return fetch(URL_ENDPOINT, {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      body: dados
    })
      .then(lerRespostaJson)
      .then(function (res) {
        var data = res.data;
        if (data && data.sucesso) {
          carregarResultadosSemPiscar(lerFiltros(), paginaAtual());
          return toastSucesso(data.titulo || 'Dados excluídos!', data.mensagem || 'Exclusão concluída com sucesso!');
        }
        var tituloErro = (data && data.titulo) ? data.titulo : 'Erro!';
        var msgErro = (data && data.mensagem) ? data.mensagem : 'Não foi possível excluir os dados.';
        return avisar('error', tituloErro, msgErro);
      })
      .catch(function (erro) {
        console.error('PRISMA excluir intervalo:', erro);
        return avisar('error', 'Erro!', 'Ocorreu um erro na requisição.');
      })
      .finally(function () {
        definirBotaoOcupado(false);
      });
  }

  function iniciarExclusao() {
    var f = lerFiltros();

    if (f.filtro_data === '') {
      avisar('warning', 'Atenção!', 'Selecione no calendário a data inicial. Somente os dias a partir dela serão excluídos.').then(function () {
        var campoData = formFiltro.elements.filtro_data;
        if (campoData && typeof campoData.focus === 'function') campoData.focus();
      });
      return;
    }

    definirBotaoOcupado(true, 'Verificando...');

    var parametros = parametrosFiltros(f);
    parametros.set('pagina', 'diario/excluirIntervalo');
    parametros.set('ajax', 'previa');

    fetch(CAMINHO_PAGINA + '?' + parametros.toString(), {
      method: 'GET',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      cache: 'no-store',
      credentials: 'same-origin'
    })
      .then(lerRespostaJson)
      .then(function (res) {
        var data = res.data;
        definirBotaoOcupado(false);

        if (!data || !data.sucesso) {
          var msg = (data && data.mensagem) ? data.mensagem : 'Não foi possível verificar os dados a excluir.';
          return avisar('error', (data && data.titulo) ? data.titulo : 'Erro!', msg);
        }

        if (Number(data.total_horarios) === 0 && Number(data.total_ministrados) === 0) {
          return avisar('info', 'Nada a excluir', 'Nenhum registro foi encontrado a partir de ' + formatarDataBr(f.filtro_data) + ' para os parâmetros informados.');
        }

        return confirmarExclusao('Excluir dados?', montarResumoConfirmacao(f, data)).then(function (ok) {
          if (!ok) return null;
          return executarExclusao(f);
        });
      })
      .catch(function (erro) {
        console.error('PRISMA prévia da exclusão:', erro);
        definirBotaoOcupado(false);
        return avisar('error', 'Erro!', 'Ocorreu um erro na requisição.');
      });
  }

  if (btnExcluir) {
    btnExcluir.addEventListener('click', iniciarExclusao);
  }
})();