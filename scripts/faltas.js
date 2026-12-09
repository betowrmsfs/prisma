(function () {
  'use strict';

  var areaFaltas = document.getElementById('areaFaltas');
  if (!areaFaltas) return;

  var FUNDO_CLARO = 'rgba(241, 245, 249, 0.72)';
  var TEMPO_TOAST = 2200;
  var reqAtual    = null;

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

  function escaparHtml(texto) {
    var div = document.createElement('div');
    div.textContent = texto == null ? '' : String(texto);
    return div.innerHTML;
  }

  /* ============ Toast padrão PRISMA ============ */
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

  /* ============ Alertas e confirmação (SweetAlert padrão PRISMA) ============ */
  function avisar(icone, titulo, texto) {
    return new Promise(function (resolve) {
      if (icone === 'success') {
        mostrarToast(titulo, texto).then(resolve);
        return;
      }

      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          icon: icone,
          title: titulo,
          html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
          showConfirmButton: true
        });
        Swal.fire(config).then(resolve);
      } else {
        window.alert(titulo + (texto ? '\n' + texto : ''));
        resolve();
      }
    });
  }

  function confirmar(titulo, texto) {
    return new Promise(function (resolve) {
      if (window.Swal) {
        var config = Object.assign({}, ALERTA_BASE, {
          title: titulo,
          html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
          icon: 'question',
          showCancelButton: true,
          reverseButtons: true,
          focusCancel: true,
          confirmButtonText: 'Sim, excluir',
          cancelButtonText: 'Cancelar'
        });
        Swal.fire(config).then(function (res) { resolve(!!res.isConfirmed); });
      } else {
        resolve(window.confirm(titulo + '\n' + texto));
      }
    });
  }

  /* ============ Mensagens vindas da sessão (fallback sem AJAX) ============ */
  var flashEl = document.getElementById('flashFaltasData');
  if (flashEl) {
    var fTipo   = flashEl.dataset.tipo;
    var fTitulo = flashEl.dataset.titulo;
    var fTexto  = flashEl.dataset.texto;

    if (fTipo === 'toast') {
      mostrarToast(fTitulo, fTexto);
    } else if (fTipo === 'erro') {
      avisar('error', fTitulo, fTexto);
    } else if (fTipo === 'aviso') {
      avisar('warning', fTitulo, fTexto);
    }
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

  /* ============ Filtros em cascata ============ */
  function valorCampo(id, padrao) {
    var el = document.getElementById(id);
    return el ? String(el.value || '').trim() : padrao;
  }

  function lerFiltros() {
    return {
      filtro_professor:  valorCampo('filtro_professor', '0'),
      filtro_celula:     valorCampo('filtro_celula', '0'),
      filtro_serie:      valorCampo('filtro_serie', '0'),
      filtro_periodo:    valorCampo('filtro_periodo', '0'),
      filtro_disciplina: valorCampo('filtro_disciplina', '0'),
      filtro_sala_id:    valorCampo('filtro_sala_id', '0'),
      filtro_turno:      valorCampo('filtro_turno', ''),
      filtro_data_aula:  valorCampo('filtro_data_aula', '')
    };
  }

  /* Reinicia as etapas seguintes à etapa alterada */
  function aplicarReinicioEtapa(f, etapa) {
    if (etapa === 'professor') {
      f.filtro_disciplina = '0';
      f.filtro_sala_id    = '0';
      f.filtro_turno      = '';
      f.filtro_data_aula  = '';
    } else if (etapa === 'celula') {
      f.filtro_serie      = '0';
      f.filtro_periodo    = '0';
      f.filtro_disciplina = '0';
      f.filtro_sala_id    = '0';
      f.filtro_turno      = '';
      f.filtro_data_aula  = '';
    } else if (etapa === 'serie') {
      f.filtro_periodo    = '0';
      f.filtro_disciplina = '0';
      f.filtro_sala_id    = '0';
      f.filtro_turno      = '';
      f.filtro_data_aula  = '';
    } else if (etapa === 'periodo') {
      f.filtro_disciplina = '0';
      f.filtro_sala_id    = '0';
      f.filtro_turno      = '';
      f.filtro_data_aula  = '';
    } else if (etapa === 'disciplina') {
      f.filtro_sala_id    = '0';
      f.filtro_turno      = '';
      f.filtro_data_aula  = '';
    } else if (etapa === 'sala') {
      f.filtro_turno      = '';
      f.filtro_data_aula  = '';
    } else if (etapa === 'turno') {
      f.filtro_data_aula  = '';
    }
    return f;
  }

  function filtrosVazios() {
    return {
      filtro_professor:  '0',
      filtro_celula:     '0',
      filtro_serie:      '0',
      filtro_periodo:    '0',
      filtro_disciplina: '0',
      filtro_sala_id:    '0',
      filtro_turno:      '',
      filtro_data_aula:  ''
    };
  }

  function construirUrlConsulta(f) {
    var visiveis = new URLSearchParams();
    visiveis.set('pagina', 'diario/faltas');
    ['filtro_professor', 'filtro_celula', 'filtro_serie', 'filtro_periodo', 'filtro_disciplina', 'filtro_sala_id'].forEach(function (nome) {
      if (f[nome] && f[nome] !== '0') visiveis.set(nome, f[nome]);
    });
    if (f.filtro_turno)     visiveis.set('filtro_turno', f.filtro_turno);
    if (f.filtro_data_aula) visiveis.set('filtro_data_aula', f.filtro_data_aula);

    var ajax = new URLSearchParams(visiveis.toString());
    ajax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + visiveis.toString(),
      urlAjax:    'blank.php?' + ajax.toString()
    };
  }

  function carregarResultadosSemPiscar(filtros) {
    var f    = filtros || lerFiltros();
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

    areaFaltas.classList.add('is-atualizando');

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
        areaFaltas.innerHTML = data.html;
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        window.location.href = urls.urlVisivel;
      })
      .finally(function () {
        if (reqAtual === controller) {
          reqAtual = null;
          areaFaltas.classList.remove('is-atualizando');
        }
      });
  }

  function aplicarFiltro(etapa) {
    carregarResultadosSemPiscar(aplicarReinicioEtapa(lerFiltros(), etapa));
  }

  /* Data pura (yyyy-mm-dd) a partir do valor "Aula - yyyy-mm-dd" do seletor de aula/dia */
  function dataPuraSelecionada() {
    var selectEl    = document.getElementById('filtro_data_aula');
    var hiddenInput = document.getElementById('input_data_aula_hidden');
    var valor       = (selectEl && selectEl.value) ? selectEl.value : (hiddenInput ? hiddenInput.value : '');
    if (valor.indexOf(' - ') !== -1) {
      var partes = valor.split(' - ');
      return partes[partes.length - 1].trim();
    }
    return valor;
  }

  function enviarAcao(dados) {
    var f    = lerFiltros();
    var urls = construirUrlConsulta(f);

    return fetch(urls.urlVisivel, {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      body: dados
    }).then(lerRespostaJson);
  }

  /* ============ Eventos delegados na área da página ============ */
  areaFaltas.addEventListener('change', function (ev) {
    var campo = ev.target;
    if (!campo || !campo.dataset || !campo.dataset.etapa) return;
    aplicarFiltro(campo.dataset.etapa);
  });

  areaFaltas.addEventListener('click', function (ev) {
    var linkLimpar = ev.target.closest('.alunos-limpar');
    if (linkLimpar) {
      ev.preventDefault();
      carregarResultadosSemPiscar(filtrosVazios());
      return;
    }

    var btnAviso = ev.target.closest('[data-acao="aviso-incompleto"]');
    if (btnAviso) {
      ev.preventDefault();
      avisar('info', 'Atenção!', 'Conclua a seleção de todos os filtros, escolha a sala e o dia da aula para prosseguir.');
      return;
    }

    var btnExcluir = ev.target.closest('[data-acao="excluir-falta"]');
    if (btnExcluir) {
      ev.preventDefault();
      var alunoId   = btnExcluir.dataset.alunoId;
      var alunoNome = btnExcluir.dataset.alunoNome || ('Aluno #' + alunoId);

      confirmar(
        'Excluir Falta',
        'Deseja realmente excluir a falta registrada para o aluno(a) "' + alunoNome + '"?'
      ).then(function (ok) {
        if (!ok) return;

        var f     = lerFiltros();
        var dados = new FormData();
        dados.append('acao_excluir_falta', '1');
        dados.append('excluir_aluno_id', alunoId);
        dados.append('filtro_professor', f.filtro_professor);
        dados.append('filtro_sala_id', f.filtro_sala_id);
        dados.append('filtro_periodo', f.filtro_periodo);
        dados.append('filtro_disciplina', f.filtro_disciplina);
        dados.append('filtro_data_aula', dataPuraSelecionada());
        dados.append('ajax', '1');

        enviarAcao(dados)
          .then(function (res) {
            var data = res.data;
            if (data && data.sucesso) {
              carregarResultadosSemPiscar(lerFiltros());
              return mostrarToast(data.titulo || 'Falta Excluída!', data.mensagem || 'A falta do aluno foi excluída com sucesso.');
            }
            return avisar('error', (data && data.titulo) || 'Erro!', (data && data.mensagem) || 'Não foi possível excluir a falta.');
          })
          .catch(function (erro) {
            console.error('PRISMA excluir falta:', erro);
            return avisar('error', 'Erro!', 'Ocorreu um erro na requisição.');
          });
      });
    }
  });

  /* ============ Validação e gravação assíncrona com Toast padrão ============ */
  areaFaltas.addEventListener('submit', function (ev) {
    var form = ev.target.closest('#formFaltas');
    if (!form) return;
    ev.preventDefault();

    var marcados = form.querySelectorAll('.fal-check:checked:not(:disabled)').length;
    if (marcados === 0) {
      avisar('warning', 'Atenção!', 'Marque ao menos um aluno para lançar a falta.');
      return;
    }

    var hiddenData = document.getElementById('input_data_aula_hidden');
    if (hiddenData) {
      hiddenData.value = dataPuraSelecionada();
    }

    var botaoSalvar = document.getElementById('btnSalvarFaltas');
    if (botaoSalvar) {
      botaoSalvar.disabled = true;
      botaoSalvar.innerHTML = '<i class="ti ti-loader-2" aria-hidden="true"></i>Gravando...';
    }

    var dados = new FormData(form);
    dados.append('ajax', '1');

    enviarAcao(dados)
      .then(function (res) {
        var data = res.data;
        if (data && data.sucesso) {
          carregarResultadosSemPiscar(lerFiltros());
          return mostrarToast(data.titulo || 'Faltas salvas', data.mensagem || 'Faltas salvas com sucesso!');
        }
        var tipoAlerta = (data && data.tipo === 'aviso') ? 'warning' : 'error';
        return avisar(tipoAlerta, (data && data.titulo) || 'Erro!', (data && data.mensagem) || 'Não foi possível salvar as faltas.');
      })
      .catch(function (err) {
        console.error('PRISMA salvar faltas:', err);
        return avisar('error', 'Erro!', 'Ocorreu um erro na requisição.');
      })
      .finally(function () {
        var btn = document.getElementById('btnSalvarFaltas');
        if (btn) {
          btn.disabled = false;
          btn.innerHTML = '<i class="ti ti-device-floppy" aria-hidden="true"></i>Salvar Faltas';
        }
      });
  });
})();