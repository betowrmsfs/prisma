(function () {
  'use strict';

  var formFiltro     = document.getElementById('formFiltrosMdp');
  var areaResultados = document.getElementById('areaResultadosMdp');
  var barraTopo      = document.getElementById('mdpToolbarTopo');
  var btnAlterar     = document.getElementById('btnAlterarProfessor');
  var campoBuscaProf = document.getElementById('buscaProfessorNovo');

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
  var URL_ENDPOINT = CAMINHO_PAGINA + '?pagina=diario/mudarProfessor';
  var reqAtual     = null;
  var TEMPO_TOAST  = 2600;

  var HTML_BOTAO_ALTERAR = '<i class="ti ti-user-check" aria-hidden="true"></i><span>Alterar professor</span>';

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

  function confirmarAlteracao(titulo, html) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          title: titulo,
          html: html,
          icon: 'question',
          showCancelButton: true,
          reverseButtons: true,
          focusCancel: true,
          confirmButtonText: 'Sim, alterar!',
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

  /* ============ Parâmetros: ano, professor atual, período, disciplina, sala ============ */
  var CAMPOS_FILTRO = [
    'filtro_ano',
    'filtro_professor',
    'filtro_periodo',
    'filtro_disciplina',
    'filtro_sala'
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
           f.filtro_sala !== '' || (f.filtro_ano !== '' && f.filtro_ano !== String(anoPadrao));
  }

  /**
   * Verifica se todos os parâmetros necessários foram escolhidos.
   * Quando o professor logado é bloqueado (ele mesmo é professor), o campo filtro_professor
   * já vem fixado pelo servidor no hidden/estado da página.
   */
  function todosParametrosEscolhidos(f) {
    var temProf = !formFiltro.elements.filtro_professor || f.filtro_professor !== '';
    return f.filtro_ano !== '' &&
           temProf &&
           f.filtro_periodo !== '' &&
           f.filtro_disciplina !== '' &&
           f.filtro_sala !== '';
  }

  function lerProfessorSelecionado() {
    var marcado = areaResultados.querySelector('input[name="novo_professor"]:checked');
    if (!marcado) return null;
    var label = marcado.closest('.mdp-radio-item');
    var nomeEl = label ? label.querySelector('.mdp-prof-nome') : null;
    return {
      id: String(marcado.value || '').trim(),
      nome: nomeEl ? String(nomeEl.textContent || '').trim() : ''
    };
  }

  function atualizarEstadoBotao() {
    if (!btnAlterar) return;
    var f = lerFiltros();
    var profNovo = lerProfessorSelecionado();
    btnAlterar.disabled = !(todosParametrosEscolhidos(f) && profNovo && profNovo.id !== '');
  }

  function sincronizarDestaqueRadios() {
    var itens = areaResultados.querySelectorAll('.mdp-radio-item');
    itens.forEach(function (item) {
      var radio = item.querySelector('input[type="radio"][name="novo_professor"]');
      item.classList.toggle('is-selecionado', !!(radio && radio.checked));
    });
  }

  function filtrarListaProfessores() {
    var campoBusca = areaResultados.querySelector('#buscaProfessorNovo');
    var lista = areaResultados.querySelector('#listaProfessoresRadio');
    if (!campoBusca || !lista) return;

    var termo = String(campoBusca.value || '').toLowerCase().trim();
    var itens = lista.querySelectorAll('.mdp-radio-item');
    var visiveis = 0;

    itens.forEach(function (item) {
      var buscaTexto = String(item.getAttribute('data-busca') || item.textContent || '').toLowerCase();
      var corresponde = termo === '' || buscaTexto.indexOf(termo) !== -1;
      item.style.display = corresponde ? '' : 'none';
      if (corresponde) visiveis++;
    });

    var vazio = lista.querySelector('.mdp-lista-vazia');
    if (visiveis === 0) {
      if (!vazio) {
        vazio = document.createElement('div');
        vazio.className = 'mdp-lista-vazia';
        vazio.textContent = 'Nenhum professor encontrado para o filtro digitado.';
        lista.appendChild(vazio);
      }
    } else if (vazio) {
      vazio.remove();
    }
  }

  function parametrosFiltros(f) {
    var params = new URLSearchParams();
    params.set('filtro_ano', f.filtro_ano);
    ['filtro_professor', 'filtro_periodo', 'filtro_disciplina', 'filtro_sala'].forEach(function (nome) {
      if (f[nome] !== '') params.set(nome, f[nome]);
    });
    return params;
  }

  function construirUrlConsulta(f) {
    var visiveis = new URLSearchParams();
    visiveis.set('pagina', 'diario/mudarProfessor');
    parametrosFiltros(f).forEach(function (valor, chave) { visiveis.set(chave, valor); });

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

  function carregarResultadosSemPiscar(filtros) {
    var f = filtros || lerFiltros();
    var urls = construirUrlConsulta(f);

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
    atualizarEstadoBotao();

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
        sincronizarDestaqueRadios();
        atualizarEstadoBotao();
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
    carregarResultadosSemPiscar(lerFiltros());
  });

  CAMPOS_FILTRO.forEach(function (nome) {
    var campo = formFiltro.elements[nome];
    if (!campo) return;
    campo.addEventListener('change', function () {
      carregarResultadosSemPiscar(lerFiltros());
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
      carregarResultadosSemPiscar(padrao);
    });
  }

  /* Eventos delegados na área da lista de professores */
  areaResultados.addEventListener('change', function (ev) {
    if (ev.target && ev.target.matches('input[type="radio"][name="novo_professor"]')) {
      sincronizarDestaqueRadios();
      atualizarEstadoBotao();
    }
  });

  areaResultados.addEventListener('input', function (ev) {
    if (ev.target && ev.target.id === 'buscaProfessorNovo') {
      filtrarListaProfessores();
    }
  });

  if (campoBuscaProf) {
    campoBuscaProf.addEventListener('input', filtrarListaProfessores);
  }

  /* ============ Alterar professor: confirmação -> update em sala_disc_prof ============ */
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

  function montarResumoConfirmacao(f, profNovo) {
    var linhas = '';
    linhas += linhaResumo('Ano', rotuloDoCampo('filtro_ano', '-'));
    if (formFiltro.elements.filtro_professor) {
      linhas += linhaResumo('Professor atual', rotuloDoCampo('filtro_professor', '-'));
    }
    linhas += linhaResumo('Período', rotuloDoCampo('filtro_periodo', '-'));
    linhas += linhaResumo('Disciplina', rotuloDoCampo('filtro_disciplina', '-'));
    linhas += linhaResumo('Sala', rotuloDoCampo('filtro_sala', '-'));

    return '' +
      '<p class="swal-fil-intro">Confirme a atualização do campo <strong>professor</strong> na tabela <strong>sala_disc_prof</strong>:</p>' +
      '<ul class="mdp-resumo-lista">' + linhas + '</ul>' +
      '<div class="mdp-resumo-destaque">' +
        '<i class="ti ti-user-check" aria-hidden="true"></i>' +
        '<span>Novo professor: <strong>' + escaparHtml(profNovo.nome) + '</strong> (código #' + escaparHtml(profNovo.id) + ')</span>' +
      '</div>' +
      '<p class="mdp-resumo-aviso"><i class="ti ti-info-circle" aria-hidden="true"></i>Nenhum registro será excluído; apenas a coluna professor será atualizada.</p>';
  }

  function definirBotaoOcupado(ocupado, texto) {
    if (!btnAlterar) return;
    if (ocupado) {
      btnAlterar.disabled = true;
      btnAlterar.innerHTML = '<i class="ti ti-loader-2 mdp-girando" aria-hidden="true"></i><span>' + escaparHtml(texto || 'Aguarde...') + '</span>';
    } else {
      btnAlterar.innerHTML = HTML_BOTAO_ALTERAR;
      atualizarEstadoBotao();
    }
  }

  function executarAlteracao(f, profNovo) {
    var dados = new FormData();
    dados.append('acao_mudar_professor', '1');
    dados.append('novo_professor', profNovo.id);
    dados.append('ajax', '1');
    parametrosFiltros(f).forEach(function (valor, chave) { dados.append(chave, valor); });

    definirBotaoOcupado(true, 'Atualizando...');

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
          /* Atualiza o filtro do professor para o novo professor, se o select existir */
          if (formFiltro.elements.filtro_professor) {
            formFiltro.elements.filtro_professor.value = profNovo.id;
          }
          carregarResultadosSemPiscar(lerFiltros());
          return toastSucesso(data.titulo || 'Professor alterado!', data.mensagem || 'Registro atualizado com sucesso.');
        }
        var tituloErro = (data && data.titulo) ? data.titulo : 'Erro!';
        var msgErro = (data && data.mensagem) ? data.mensagem : 'Não foi possível alterar o professor.';
        return avisar('error', tituloErro, msgErro);
      })
      .catch(function (erro) {
        console.error('PRISMA mudar professor:', erro);
        return avisar('error', 'Erro!', 'Ocorreu um erro na requisição.');
      })
      .finally(function () {
        definirBotaoOcupado(false);
      });
  }

  function iniciarAlteracao() {
    var f = lerFiltros();

    if (!todosParametrosEscolhidos(f)) {
      avisar('warning', 'Atenção!', 'Escolha todos os parâmetros (ano, professor, período, disciplina e sala) antes de alterar.');
      return;
    }

    var profNovo = lerProfessorSelecionado();
    if (!profNovo || profNovo.id === '') {
      avisar('warning', 'Atenção!', 'Selecione na lista um professor para substituir na coluna professor.');
      return;
    }

    confirmarAlteracao('Alterar professor?', montarResumoConfirmacao(f, profNovo)).then(function (ok) {
      if (!ok) return;
      executarAlteracao(f, profNovo);
    });
  }

  if (btnAlterar) {
    btnAlterar.addEventListener('click', iniciarAlteracao);
  }

  sincronizarDestaqueRadios();
  atualizarEstadoBotao();
})();