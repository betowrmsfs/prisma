(function () {
  'use strict';

  var form              = document.getElementById('formImportar');
  var campoTipoImport   = document.getElementById('campoTipoImportacao');
  var btnAlterarTipo    = document.getElementById('btnAlterarTipoImportacao');
  var badgeTabela       = document.getElementById('badgeTabelaDestino');
  var textoDestinoSub   = document.getElementById('textoDestinoSubtitulo');
  var labelSerie        = document.getElementById('labelSerieImportacao');
  var selectSerie       = document.getElementById('selectSerieId');
  var ajudaSerie        = document.getElementById('ajudaSerieImportacao');
  var btnSubmitImportar = document.getElementById('btnSubmitImportar');
  var selectPeriodoId   = document.getElementById('selectPeriodoId');
  var selectCelulaId    = document.getElementById('selectCelulaId');
  var selectConcursoId  = document.getElementById('selectConcursoId');
  var inputArquivoTxt   = document.getElementById('arquivo_txt');
  var configEl          = document.getElementById('configImportarData');
  var flashEl           = document.getElementById('flashImportarData');

  if (!form || !campoTipoImport) return;

  var TEMPO_TOAST = 2400;
  var urlBaseAjax      = (configEl && configEl.dataset.urlBase) ? configEl.dataset.urlBase : 'blank.php?pagina=simulados/importar';
  var initialPeriodoId = configEl ? (configEl.dataset.periodo || '') : '';
  var initialCelulaId  = configEl ? (configEl.dataset.celula  || '') : '';
  var initialProvaId   = configEl ? (configEl.dataset.prova   || '') : '';
  var initialSerieId   = configEl ? (configEl.dataset.serie   || '') : '';
  var pediuEscolhaTipo = configEl ? (configEl.dataset.pedirEscolha === '1') : false;
  var promessaSwal     = null;
  var estadoSerie      = 'sem-celula';
  var pedidoSerie      = 0;

  var SWAL_BASE = {
    buttonsStyling: false,
    showClass: { popup: 'swal-fil-entrada' },
    customClass: {
      container: 'prisma-swal-backdrop',
      popup: 'prisma-swal-popup',
      title: 'prisma-swal-titulo',
      htmlContainer: 'prisma-swal-html',
      confirmButton: 'prisma-swal-confirm',
      cancelButton: 'prisma-swal-cancel'
    }
  };

  function garantirSwal() {
    if (window.Swal) {
      return Promise.resolve(window.Swal);
    }
    if (promessaSwal) {
      return promessaSwal;
    }

    promessaSwal = new Promise(function (resolve) {
      var scriptExistente = document.querySelector('script[data-prisma-swal="1"]');
      if (scriptExistente) {
        scriptExistente.addEventListener('load', function () { resolve(window.Swal || null); });
        scriptExistente.addEventListener('error', function () { resolve(null); });
        return;
      }

      var script = document.createElement('script');
      script.src = 'https://cdn.jsdelivr.net/npm/sweetalert2@11';
      script.async = true;
      script.setAttribute('data-prisma-swal', '1');
      script.onload = function () {
        resolve(window.Swal || null);
      };
      script.onerror = function () {
        resolve(null);
      };
      document.head.appendChild(script);
    });

    return promessaSwal;
  }

  function escaparHtml(texto) {
    var div = document.createElement('div');
    div.textContent = texto == null ? '' : String(texto);
    return div.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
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

  function avisar(icone, titulo, texto) {
    return garantirSwal().then(function (SwalLib) {
      if (SwalLib) {
        return SwalLib.fire(Object.assign({}, SWAL_BASE, {
          icon: icone,
          title: titulo,
          html: '<p style="margin:0;">' + escaparHtml(String(texto || '')) + '</p>',
          confirmButtonText: 'OK'
        }));
      }
      window.alert(titulo + (texto ? '\n' + texto : ''));
    });
  }

  function aplicarModoImportacao(tipo) {
    var ehRespostas = (tipo === 'respostas');
    var modoNormalizado = ehRespostas ? 'respostas' : 'gabaritos';
    campoTipoImport.value = modoNormalizado;

    if (badgeTabela) {
      badgeTabela.innerHTML = '<i class="ti ti-database" aria-hidden="true"></i> Destino: ' +
        (ehRespostas ? 'respostas (Alunos)' : 'gabaritos');
    }

    if (textoDestinoSub) {
      if (ehRespostas) {
        textoDestinoSub.innerHTML =
          'Selecione os parâmetros, a série e o arquivo <b>.txt</b> para importar respostas de alunos na tabela <b>respostas</b>.';
      } else {
        textoDestinoSub.innerHTML =
          'Selecione os parâmetros e o arquivo <b>.txt</b> para importar gabaritos na tabela <b>gabaritos</b>.';
      }
    }

    if (selectSerie) {
      if (ehRespostas) {
        selectSerie.required = true;
        if (labelSerie) {
          labelSerie.innerHTML = '<i class="ti ti-school" aria-hidden="true"></i> Série *';
        }
        if (ajudaSerie) {
          ajudaSerie.textContent = 'Obrigatória para gravação na tabela respostas.';
        }
      } else {
        selectSerie.required = false;
        if (labelSerie) {
          labelSerie.innerHTML = '<i class="ti ti-school" aria-hidden="true"></i> Série (Opcional)';
        }
        if (ajudaSerie) {
          ajudaSerie.textContent = 'Opcional: se vazio, utiliza a série do arquivo TXT.';
        }
      }
    }

    atualizarTextoSerie();

    if (btnSubmitImportar) {
      btnSubmitImportar.innerHTML = ehRespostas
        ? '<i class="ti ti-cloud-upload" aria-hidden="true"></i> Importar Respostas para o Banco'
        : '<i class="ti ti-cloud-upload" aria-hidden="true"></i> Importar Gabaritos para o Banco';
    }
  }

  function abrirSeletorTipoImportacao(tipoAtual) {
    var selecionado = (tipoAtual === 'respostas') ? 'respostas' : 'gabaritos';

    return garantirSwal().then(function (SwalLib) {
      if (!SwalLib) {
        var resp = window.confirm('OK = Gabaritos (tabela gabaritos) | Cancelar = Respostas de alunos (tabela respostas)');
        var escolhido = resp ? 'gabaritos' : 'respostas';
        aplicarModoImportacao(escolhido);
        return escolhido;
      }

      var htmlEscolha =
        '<p style="margin:0 0 10px;color:#cbd5e1;">Escolha qual tabela receberá os dados do arquivo <strong>.txt</strong>:</p>' +
        '<div class="imp-escolha-grid" id="impEscolhaGrid">' +
          '<div class="imp-escolha-card ' + (selecionado === 'gabaritos' ? 'is-selecionado' : '') + '" data-tipo="gabaritos" tabindex="0" role="button">' +
            '<div class="imp-escolha-topo">' +
              '<span><i class="ti ti-file-check" aria-hidden="true"></i> Gabaritos</span>' +
              '<i class="ti ti-circle-check" aria-hidden="true"></i>' +
            '</div>' +
            '<p class="imp-escolha-desc">Importa o gabarito oficial vinculado à prova selecionada.</p>' +
            '<span class="imp-escolha-tabela">Tabela: gabaritos</span>' +
          '</div>' +
          '<div class="imp-escolha-card ' + (selecionado === 'respostas' ? 'is-selecionado' : '') + '" data-tipo="respostas" tabindex="0" role="button">' +
            '<div class="imp-escolha-topo">' +
              '<span><i class="ti ti-users-group" aria-hidden="true"></i> Respostas de Alunos</span>' +
              '<i class="ti ti-circle-check" aria-hidden="true"></i>' +
            '</div>' +
            '<p class="imp-escolha-desc">Importa os cartões/respostas dos alunos com prova e série.</p>' +
            '<span class="imp-escolha-tabela">Tabela: respostas</span>' +
          '</div>' +
        '</div>';

      return SwalLib.fire(Object.assign({}, SWAL_BASE, {
        title: 'O que você deseja importar?',
        html: htmlEscolha,
        confirmButtonText: 'Confirmar escolha',
        cancelButtonText: 'Manter atual',
        showCancelButton: true,
        didOpen: function (popup) {
          var cards = popup.querySelectorAll('.imp-escolha-card');
          cards.forEach(function (card) {
            function ativar() {
              selecionado = card.dataset.tipo === 'respostas' ? 'respostas' : 'gabaritos';
              cards.forEach(function (c) {
                c.classList.toggle('is-selecionado', c === card);
              });
            }
            card.addEventListener('click', ativar);
            card.addEventListener('keydown', function (ev) {
              if (ev.key === 'Enter' || ev.key === ' ') {
                ev.preventDefault();
                ativar();
              }
            });
          });
        },
        preConfirm: function () {
          return selecionado;
        }
      })).then(function (res) {
        var finalTipo = res.isConfirmed && res.value ? res.value : selecionado;
        aplicarModoImportacao(finalTipo);
        return finalTipo;
      });
    });
  }

  function resolverUrlAjax(queryParams) {
    var sep = urlBaseAjax.indexOf('?') === -1 ? '?' : '&';
    return urlBaseAjax + sep + queryParams;
  }

  function extrairJson(texto) {
    var MARCA_INI = '@@PRISMA_JSON_INI@@';
    var MARCA_FIM = '@@PRISMA_JSON_FIM@@';
    var posIni = texto.indexOf(MARCA_INI);
    var posFim = texto.lastIndexOf(MARCA_FIM);

    /* Caminho principal: JSON entre marcadores (ignora qualquer HTML ao redor) */
    if (posIni !== -1 && posFim !== -1 && posFim > posIni) {
      return JSON.parse(texto.slice(posIni + MARCA_INI.length, posFim));
    }

    /* Plano B: procura o primeiro [ ou { e tenta interpretar dali em diante */
    var inicioJson = texto.indexOf('[');
    var inicioObj  = texto.indexOf('{');
    var inicio = -1;

    if (inicioJson !== -1 && inicioObj !== -1) {
      inicio = Math.min(inicioJson, inicioObj);
    } else {
      inicio = Math.max(inicioJson, inicioObj);
    }

    if (inicio === -1) {
      throw new Error('Resposta sem JSON válido');
    }

    return JSON.parse(texto.slice(inicio));
  }

  function buscarJsonSeguro(url) {
    return fetch(url, {
      method: 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {
        'X-Requested-With': 'XMLHttpRequest'
      }
    }).then(function (resp) {
      return resp.text().then(function (texto) {
        var dados;
        try {
          dados = extrairJson(texto);
        } catch (errParse) {
          if (!resp.ok) {
            throw new Error('HTTP ' + resp.status);
          }
          throw errParse;
        }

        if (dados && dados.erro) {
          throw new Error(dados.mensagem || 'Erro no servidor');
        }
        if (!resp.ok) {
          throw new Error('HTTP ' + resp.status);
        }
        return dados;
      });
    });
  }

  /* Texto da primeira opção do dropdown de séries, conforme o modo e o estado */
  function atualizarTextoSerie() {
    if (!selectSerie || !selectSerie.options.length || selectSerie.options[0].value !== '') return;

    var textos = {
      'carregando': 'Carregando séries...',
      'erro': 'Erro ao carregar séries',
      'vazio': 'Nenhuma série encontrada',
      'sem-celula': 'Selecione primeiro a célula...',
      'pronto': 'Selecione a série...'
    };
    var texto = textos[estadoSerie];

    if (campoTipoImport.value !== 'respostas' && (estadoSerie === 'sem-celula' || estadoSerie === 'pronto')) {
      texto = 'Usar do arquivo TXT';
    }
    selectSerie.options[0].textContent = texto;
  }

  function redefinirSeries(estado) {
    if (!selectSerie) return;
    estadoSerie = estado;
    selectSerie.innerHTML = '<option value=""></option>';
    selectSerie.disabled = true;
    atualizarTextoSerie();
  }

  function carregarSeries(celulaId, selectedSerie) {
    if (!selectSerie) return;

    /* Descarta respostas atrasadas de uma célula escolhida anteriormente */
    var pedido = ++pedidoSerie;

    if (!celulaId) {
      redefinirSeries('sem-celula');
      return;
    }

    redefinirSeries('carregando');

    buscarJsonSeguro(resolverUrlAjax('ajax_series=1&celula_id=' + encodeURIComponent(celulaId)))
      .then(function (data) {
        if (pedido !== pedidoSerie) return;

        if (!Array.isArray(data) || data.length === 0) {
          redefinirSeries('vazio');
          return;
        }

        redefinirSeries('pronto');
        data.forEach(function (serie) {
          var selecionada = String(serie.id) === String(selectedSerie);
          selectSerie.add(new Option(serie.descricao, serie.id, selecionada, selecionada));
        });
        selectSerie.disabled = false;
      })
      .catch(function (err) {
        if (pedido !== pedidoSerie) return;
        console.error('Erro ao buscar séries:', err);
        redefinirSeries('erro');
        avisar('error', 'Erro ao carregar séries', err && err.message ? err.message : 'Falha desconhecida.');
      });
  }

  function carregarCelulas(periodoId, selectedCelula) {
    if (!selectCelulaId || !selectConcursoId) return;

    /* Ao trocar o período, as séries aguardam a escolha da célula */
    carregarSeries('', '');

    if (!periodoId) {
      selectCelulaId.innerHTML = '<option value="">Selecione primeiro o período...</option>';
      selectCelulaId.disabled = true;
      selectConcursoId.innerHTML = '<option value="">Selecione primeiro a célula...</option>';
      selectConcursoId.disabled = true;
      return;
    }

    selectCelulaId.innerHTML = '<option value="">Carregando células...</option>';
    selectCelulaId.disabled = true;

    buscarJsonSeguro(resolverUrlAjax('ajax_celulas=1&periodo_id=' + encodeURIComponent(periodoId)))
      .then(function (data) {
        var optionsHtml = '<option value="">Selecione a célula...</option>';
        if (Array.isArray(data) && data.length > 0) {
          data.forEach(function (celula) {
            var isSel = String(celula.id) === String(selectedCelula) ? 'selected' : '';
            optionsHtml += '<option value="' + escaparHtml(celula.id) + '" ' + isSel + '>' +
              escaparHtml(celula.descricao) + '</option>';
          });
          selectCelulaId.disabled = false;
        } else {
          optionsHtml = '<option value="">Nenhuma célula encontrada</option>';
          selectCelulaId.disabled = true;
        }
        selectCelulaId.innerHTML = optionsHtml;

        if (selectedCelula) {
          carregarConcursos(periodoId, selectedCelula, initialProvaId);
          carregarSeries(selectedCelula, initialSerieId);
        } else {
          selectConcursoId.innerHTML = '<option value="">Selecione primeiro a célula...</option>';
          selectConcursoId.disabled = true;
        }
      })
      .catch(function (err) {
        console.error('Erro ao buscar células:', err);
        selectCelulaId.innerHTML = '<option value="">Erro ao carregar células</option>';
        selectCelulaId.disabled = false;
        avisar('error', 'Erro ao carregar células', err && err.message ? err.message : 'Falha desconhecida.');
      });
  }

  function carregarConcursos(periodoId, celulaId, selectedProva) {
    if (!selectConcursoId) return;

    if (!periodoId || !celulaId) {
      selectConcursoId.innerHTML = '<option value="">Selecione primeiro a célula...</option>';
      selectConcursoId.disabled = true;
      return;
    }

    selectConcursoId.innerHTML = '<option value="">Carregando concursos...</option>';
    selectConcursoId.disabled = true;

    buscarJsonSeguro(resolverUrlAjax(
      'ajax_concursos=1&periodo_id=' + encodeURIComponent(periodoId) +
      '&celula_id=' + encodeURIComponent(celulaId)
    ))
      .then(function (data) {
        var optionsHtml = '<option value="">Selecione a prova...</option>';
        if (Array.isArray(data) && data.length > 0) {
          data.forEach(function (concurso) {
            var isSel = String(concurso.id) === String(selectedProva) ? 'selected' : '';
            optionsHtml += '<option value="' + escaparHtml(concurso.id) + '" ' + isSel + '>' +
              escaparHtml(concurso.descricao) + '</option>';
          });
          selectConcursoId.disabled = false;
        } else {
          optionsHtml = '<option value="">Nenhuma prova encontrada</option>';
          selectConcursoId.disabled = true;
        }
        selectConcursoId.innerHTML = optionsHtml;
      })
      .catch(function (err) {
        console.error('Erro ao buscar concursos:', err);
        selectConcursoId.innerHTML = '<option value="">Erro ao carregar concursos</option>';
        selectConcursoId.disabled = false;
        avisar('error', 'Erro ao carregar concursos', err && err.message ? err.message : 'Falha desconhecida.');
      });
  }

  /* Inicialização do modo e filtros em cascata */
  aplicarModoImportacao(campoTipoImport.value);
  garantirSwal();

  if (initialPeriodoId) {
    carregarCelulas(initialPeriodoId, initialCelulaId);
  }

  if (selectPeriodoId) {
    selectPeriodoId.addEventListener('change', function () {
      carregarCelulas(this.value, '');
    });
  }

  if (selectCelulaId) {
    selectCelulaId.addEventListener('change', function () {
      carregarConcursos(selectPeriodoId ? selectPeriodoId.value : '', this.value, '');
      carregarSeries(this.value, '');
    });
  }

  if (btnAlterarTipo) {
    btnAlterarTipo.addEventListener('click', function () {
      abrirSeletorTipoImportacao(campoTipoImport.value);
    });
  }

  /* Exibe mensagem de retorno (Toast de sucesso ou Modal de aviso/erro) */
  if (flashEl) {
    var fTipo   = flashEl.dataset.tipo || '';
    var fTitulo = flashEl.dataset.titulo || '';
    var fTexto  = flashEl.dataset.texto || '';

    if (fTipo === 'toast' || fTipo === 'success') {
      mostrarToast(fTitulo || 'Importação concluída', fTexto).then(function () {
        if (pediuEscolhaTipo) {
          abrirSeletorTipoImportacao(campoTipoImport.value);
        }
      });
    } else if (fTipo === 'warning') {
      avisar('warning', fTitulo || 'Atenção!', fTexto);
    } else if (fTipo === 'error' || fTipo === 'erro') {
      avisar('error', fTitulo || 'Erro!', fTexto);
    }
  } else if (pediuEscolhaTipo) {
    abrirSeletorTipoImportacao(campoTipoImport.value);
  }

  /* Validação e modal de carregamento azul + dourado durante envio */
  form.addEventListener('submit', function (ev) {
    var tipoVal    = campoTipoImport.value;
    var periodoVal = selectPeriodoId ? selectPeriodoId.value.trim() : '';
    var celulaVal  = selectCelulaId ? selectCelulaId.value.trim() : '';
    var provaVal   = selectConcursoId ? selectConcursoId.value.trim() : '';
    var serieVal   = selectSerie ? selectSerie.value.trim() : '';
    var temArquivo = inputArquivoTxt && inputArquivoTxt.files && inputArquivoTxt.files.length > 0;

    if (tipoVal !== 'gabaritos' && tipoVal !== 'respostas') {
      ev.preventDefault();
      abrirSeletorTipoImportacao('gabaritos');
      return;
    }

    if (!periodoVal) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione o período antes de importar.').then(function () {
        if (selectPeriodoId) selectPeriodoId.focus();
      });
      return;
    }

    if (!celulaVal) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione a célula antes de importar.').then(function () {
        if (selectCelulaId) selectCelulaId.focus();
      });
      return;
    }

    if (!provaVal) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione a prova (concurso) antes de importar.').then(function () {
        if (selectConcursoId) selectConcursoId.focus();
      });
      return;
    }

    if (tipoVal === 'respostas' && !serieVal) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione a série para importar as respostas dos alunos.').then(function () {
        if (selectSerie) selectSerie.focus();
      });
      return;
    }

    if (!temArquivo) {
      ev.preventDefault();
      avisar('warning', 'Atenção!', 'Selecione o arquivo .txt formatado para importação.').then(function () {
        if (inputArquivoTxt) inputArquivoTxt.focus();
      });
      return;
    }

    if (btnSubmitImportar) {
      btnSubmitImportar.disabled = true;
      btnSubmitImportar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i> Importando...';
    }

    if (window.Swal) {
      Swal.fire(Object.assign({}, SWAL_BASE, {
        title: tipoVal === 'respostas' ? 'Importando respostas...' : 'Importando gabaritos...',
        html: '<p style="margin:0;">Gravando registros na tabela <strong>' +
          (tipoVal === 'respostas' ? 'respostas' : 'gabaritos') +
          '</strong>. Aguarde.</p><div class="imp-spinner-dourado" aria-hidden="true"></div>',
        showConfirmButton: false,
        allowOutsideClick: false,
        allowEscapeKey: false
      }));
    }
  });
})();