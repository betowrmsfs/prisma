(function () {
  'use strict';

  var formImportar    = document.getElementById('formImportarNotas');
  var selectUsuario   = document.getElementById('filtro_usuario');
  var selectCelula    = document.getElementById('filtro_celula');
  var selectSerie     = document.getElementById('filtro_serie');
  var selectPeriodo   = document.getElementById('filtro_periodo');
  var selectDisc      = document.getElementById('filtro_disciplina');
  var selectAno       = document.getElementById('filtro_ano');
  var selectSala      = document.getElementById('filtro_sala_id');
  var areaResultados  = document.getElementById('areaResultadosImportar');
  var subtituloAno    = document.getElementById('subtituloAnoImportar');

  var reqAtual  = null;
  var anoPadrao = selectAno ? String(selectAno.dataset.anoPadrao || new Date().getFullYear()) : String(new Date().getFullYear());

  window.escaparHtml = function (texto) {
    var div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
  };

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
      cancelButton: 'swal-fil-btn swal-fil-btn-cancelar'
    }
  };

  window.alertaPadrao = function (opcoes) {
    if (typeof Swal === 'undefined') {
      window.alert((opcoes && opcoes.mensagem) || 'Aviso');
      return Promise.resolve();
    }
    var config = Object.assign({}, BASE_SWAL, opcoes || {});
    if (config.mensagem !== undefined) {
      config.html = '<p class="swal-fil-intro" style="text-align: left; margin: 0;">' + window.escaparHtml(String(config.mensagem)) + '</p>';
      delete config.mensagem;
    }
    return Swal.fire(config);
  };

  function isUsuarioBloqueado() {
    return !!(selectUsuario && selectUsuario.classList.contains('select-locked'));
  }

  function lerFiltros() {
    return {
      filtro_usuario:    selectUsuario ? String(selectUsuario.value || '').trim() : '',
      filtro_celula:     selectCelula  ? String(selectCelula.value || '').trim()  : '',
      filtro_serie:      selectSerie   ? String(selectSerie.value || '').trim()   : '',
      filtro_periodo:    selectPeriodo ? String(selectPeriodo.value || '').trim() : '',
      filtro_disciplina: selectDisc    ? String(selectDisc.value || '').trim()    : '',
      filtro_ano:        selectAno     ? String(selectAno.value || '').trim()     : anoPadrao,
      filtro_sala_id:    selectSala    ? String(selectSala.value || '').trim()    : ''
    };
  }

  function filtrosCompletosParaSala(f) {
    var dados = f || lerFiltros();
    return (
      parseInt(dados.filtro_usuario || '0', 10) > 0 &&
      parseInt(dados.filtro_celula || '0', 10) > 0 &&
      parseInt(dados.filtro_serie || '0', 10) > 0 &&
      parseInt(dados.filtro_periodo || '0', 10) > 0 &&
      parseInt(dados.filtro_disciplina || '0', 10) > 0
    );
  }

  function setSelectHabilitado(selectEl, habilitado) {
    if (!selectEl) return;
    selectEl.disabled = !habilitado;
    selectEl.classList.toggle('select-disabled', !habilitado);
    var wrap = selectEl.closest('.importar-select-campo');
    if (wrap) {
      wrap.classList.toggle('is-disabled', !habilitado);
    }
  }

  function atualizarEstadoControles(f) {
    var dados  = f || lerFiltros();
    var usrOk  = parseInt(dados.filtro_usuario || '0', 10) > 0;
    var celOk  = usrOk && parseInt(dados.filtro_celula || '0', 10) > 0;
    var serOk  = celOk && parseInt(dados.filtro_serie || '0', 10) > 0;
    var perOk  = serOk && parseInt(dados.filtro_periodo || '0', 10) > 0;
    var discOk = filtrosCompletosParaSala(dados);

    if (selectUsuario) {
      var travado = isUsuarioBloqueado();
      selectUsuario.disabled = travado;
      var wrapUsr = selectUsuario.closest('.importar-select-campo');
      if (wrapUsr) {
        wrapUsr.classList.toggle('is-locked', travado);
      }
    }

    setSelectHabilitado(selectCelula, usrOk);
    setSelectHabilitado(selectSerie, celOk);
    setSelectHabilitado(selectPeriodo, serOk);
    setSelectHabilitado(selectDisc, perOk);
    setSelectHabilitado(selectAno, discOk);
    setSelectHabilitado(selectSala, discOk);
  }

  function sincronizarOptions(selectEl, opcoes, valorAtual, textoPlaceholder, manterSemVazio) {
    if (!selectEl) return;
    var primeiroTexto = textoPlaceholder || (selectEl.options.length > 0 ? selectEl.options[0].textContent : '-- Selecione --');
    selectEl.innerHTML = '';

    if (!manterSemVazio) {
      var optVazio = document.createElement('option');
      optVazio.value = '';
      optVazio.textContent = primeiroTexto;
      selectEl.appendChild(optVazio);
    }

    var encontrado = false;
    (opcoes || []).forEach(function (item) {
      var opt = document.createElement('option');
      opt.value = String(item.id);
      opt.textContent = String(item.label);
      if (valorAtual !== '' && String(item.id) === String(valorAtual)) {
        opt.selected = true;
        encontrado = true;
      }
      selectEl.appendChild(opt);
    });

    if (!encontrado) {
      if (manterSemVazio && selectEl.options.length > 0) {
        selectEl.selectedIndex = 0;
      } else {
        selectEl.value = '';
      }
    }
  }

  function construirUrlImportarNotas(opcoes) {
    var opts  = opcoes || {};
    var atual = lerFiltros();

    var f = {
      filtro_usuario:    opts.filtro_usuario    !== undefined ? String(opts.filtro_usuario).trim()    : atual.filtro_usuario,
      filtro_celula:     opts.filtro_celula     !== undefined ? String(opts.filtro_celula).trim()     : atual.filtro_celula,
      filtro_serie:      opts.filtro_serie      !== undefined ? String(opts.filtro_serie).trim()      : atual.filtro_serie,
      filtro_periodo:    opts.filtro_periodo    !== undefined ? String(opts.filtro_periodo).trim()    : atual.filtro_periodo,
      filtro_disciplina: opts.filtro_disciplina !== undefined ? String(opts.filtro_disciplina).trim() : atual.filtro_disciplina,
      filtro_ano:        opts.filtro_ano        !== undefined ? String(opts.filtro_ano).trim()        : atual.filtro_ano,
      filtro_sala_id:    opts.filtro_sala_id    !== undefined ? String(opts.filtro_sala_id).trim()    : atual.filtro_sala_id
    };

    var paramsVisiveis = new URLSearchParams();
    paramsVisiveis.set('pagina', 'diario/importar_notas');
    if (f.filtro_usuario)    paramsVisiveis.set('filtro_usuario', f.filtro_usuario);
    if (f.filtro_celula)     paramsVisiveis.set('filtro_celula', f.filtro_celula);
    if (f.filtro_serie)      paramsVisiveis.set('filtro_serie', f.filtro_serie);
    if (f.filtro_periodo)    paramsVisiveis.set('filtro_periodo', f.filtro_periodo);
    if (f.filtro_disciplina) paramsVisiveis.set('filtro_disciplina', f.filtro_disciplina);
    if (f.filtro_ano)        paramsVisiveis.set('filtro_ano', f.filtro_ano);
    if (f.filtro_sala_id)    paramsVisiveis.set('filtro_sala_id', f.filtro_sala_id);

    var paramsAjax = new URLSearchParams(paramsVisiveis.toString());
    paramsAjax.set('ajax', '1');

    return {
      urlVisivel: 'blank.php?' + paramsVisiveis.toString(),
      urlAjax:    'blank.php?' + paramsAjax.toString(),
      filtros:    f
    };
  }

  function atualizarBotaoLimpar(f) {
    if (!formImportar) return;
    var btnLimpar = formImportar.querySelector('.alunos-limpar');
    var temFiltro = !!(
      (!isUsuarioBloqueado() && f.filtro_usuario) ||
      f.filtro_celula ||
      f.filtro_serie ||
      f.filtro_periodo ||
      f.filtro_disciplina ||
      f.filtro_sala_id ||
      (f.filtro_ano && f.filtro_ano !== anoPadrao)
    );

    if (temFiltro && !btnLimpar) {
      var link = document.createElement('a');
      link.className = 'btn-ghost alunos-limpar';
      link.href = 'blank.php?pagina=diario/importar_notas';
      link.textContent = 'Limpar';
      var linhaInferior = formImportar.querySelector('.importar-filtros-linha-inferior') || formImportar;
      linhaInferior.appendChild(link);
    } else if (!temFiltro && btnLimpar) {
      btnLimpar.remove();
    }
  }

  function carregarResultadosSemPiscar(opcoes) {
    if (!areaResultados) return;
    var urls = construirUrlImportarNotas(opcoes);
    var f    = urls.filtros;

    atualizarBotaoLimpar(f);
    atualizarEstadoControles(f);

    if (subtituloAno && f.filtro_ano) {
      subtituloAno.textContent = 'Importação em lote por sala, disciplina e aluno · Ano ' + f.filtro_ano;
    }

    if (typeof window.fetch !== 'function') {
      window.location.href = urls.urlVisivel;
      return;
    }

    if (reqAtual && typeof reqAtual.abort === 'function') {
      reqAtual.abort();
    }
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    reqAtual = controller;

    areaResultados.classList.add('is-atualizando');

    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState(null, '', urls.urlVisivel);
    }

    fetch(urls.urlAjax, {
      method: 'GET',
      credentials: 'same-origin',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      signal: controller ? controller.signal : undefined
    })
      .then(function (resp) {
        if (!resp.ok) throw new Error('Falha na consulta: HTTP ' + resp.status);
        return resp.text();
      })
      .then(function (rawText) {
        var data = null;
        try {
          data = JSON.parse(rawText);
        } catch (parseErr) {
          throw new Error('Resposta AJAX inválida');
        }

        if (!data || data.sucesso !== true || typeof data.html !== 'string') {
          window.location.href = urls.urlVisivel;
          return;
        }

        areaResultados.innerHTML = data.html;

        var filtrosEfetivos = data.filtros ? Object.assign({}, f, {
          filtro_usuario:    data.filtros.filtro_usuario    !== undefined ? String(data.filtros.filtro_usuario || '')    : f.filtro_usuario,
          filtro_celula:     data.filtros.filtro_celula     !== undefined ? String(data.filtros.filtro_celula || '')     : f.filtro_celula,
          filtro_serie:      data.filtros.filtro_serie      !== undefined ? String(data.filtros.filtro_serie || '')      : f.filtro_serie,
          filtro_periodo:    data.filtros.filtro_periodo    !== undefined ? String(data.filtros.filtro_periodo || '')    : f.filtro_periodo,
          filtro_disciplina: data.filtros.filtro_disciplina !== undefined ? String(data.filtros.filtro_disciplina || '') : f.filtro_disciplina,
          filtro_ano:        data.filtros.filtro_ano        !== undefined ? String(data.filtros.filtro_ano || anoPadrao) : f.filtro_ano,
          filtro_sala_id:    data.filtros.filtro_sala_id    !== undefined ? String(data.filtros.filtro_sala_id || '')    : f.filtro_sala_id
        }) : f;

        if (data.opcoes) {
          if (selectUsuario && Array.isArray(data.opcoes.usuarios)) {
            sincronizarOptions(
              selectUsuario,
              data.opcoes.usuarios,
              filtrosEfetivos.filtro_usuario,
              '-- 1. Usuário (Professor) --',
              isUsuarioBloqueado()
            );
          }

          var usrOk  = parseInt(filtrosEfetivos.filtro_usuario || '0', 10) > 0;
          var celOk  = usrOk && parseInt(filtrosEfetivos.filtro_celula || '0', 10) > 0;
          var serOk  = celOk && parseInt(filtrosEfetivos.filtro_serie || '0', 10) > 0;
          var perOk  = serOk && parseInt(filtrosEfetivos.filtro_periodo || '0', 10) > 0;
          var discOk = filtrosCompletosParaSala(filtrosEfetivos);

          sincronizarOptions(
            selectCelula,
            data.opcoes.celulas,
            filtrosEfetivos.filtro_celula,
            usrOk ? '-- 2. Célula --' : '-- Aguardando Usuário --'
          );
          sincronizarOptions(
            selectSerie,
            data.opcoes.series,
            filtrosEfetivos.filtro_serie,
            celOk ? '-- 3. Série --' : '-- Aguardando Célula --'
          );
          sincronizarOptions(
            selectPeriodo,
            data.opcoes.periodos,
            filtrosEfetivos.filtro_periodo,
            serOk ? '-- 4. Período --' : '-- Aguardando Série --'
          );
          sincronizarOptions(
            selectDisc,
            data.opcoes.disciplinas,
            filtrosEfetivos.filtro_disciplina,
            perOk ? '-- 5. Disciplina --' : '-- Aguardando Período --'
          );
          sincronizarOptions(
            selectSala,
            data.opcoes.salas,
            filtrosEfetivos.filtro_sala_id,
            discOk ? '-- 6. Escolha a Sala --' : '-- 6. Sala Específica --'
          );

          if (selectAno && Array.isArray(data.opcoes.anos) && data.opcoes.anos.length > 0) {
            sincronizarOptions(
              selectAno,
              data.opcoes.anos,
              filtrosEfetivos.filtro_ano,
              '-- Ano --'
            );
            if (!selectAno.value) {
              selectAno.value = filtrosEfetivos.filtro_ano || anoPadrao;
            }
          }
        }

        atualizarEstadoControles(filtrosEfetivos);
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

  function itemAlunoDiag(item, mostrarMotivo) {
    var nome = window.escaparHtml(item.nome || '(sem nome)');
    var id   = window.escaparHtml(String(item.id ?? ''));
    var nota = (item.nota !== '' && item.nota !== null && item.nota !== undefined)
      ? ' · Nota: <b>' + window.escaparHtml(String(item.nota)) + '</b>'
      : '';
    var motivo = (mostrarMotivo && item.motivo)
      ? ' — <span style="color:#64748b;">' + window.escaparHtml(item.motivo) + '</span>'
      : '';
    return '<li><b>' + nome + '</b> (ID ' + id + ')' + nota +
           ' <span style="color:#94a3b8;">[linha ' + window.escaparHtml(String(item.linha)) + ']</span>' +
           motivo + '</li>';
  }

  function secaoAlunosDiag(titulo, itens, cor, mostrarMotivo) {
    if (!itens || itens.length === 0) return '';
    return '<div class="importar-diag-secao">' +
      '<p class="importar-diag-secao-titulo" style="color:' + cor + ';">' +
        window.escaparHtml(titulo) + ' (' + itens.length + ')' +
      '</p>' +
      '<ul class="importar-diag-lista">' +
        itens.map(function (i) { return itemAlunoDiag(i, mostrarMotivo); }).join('') +
      '</ul>' +
    '</div>';
  }

  function montarHtmlDiagnostico(res) {
    var d = res.diagnostico || {};
    var html = '<p class="swal-fil-intro" style="text-align:left; margin:0;">' +
               window.escaparHtml(res.mensagem || '') + '</p>';

    if (d.linhas_de_dados !== undefined) {
      html += '<div class="importar-diag-resumo">' +
        '<div><b>Linhas de dados no TXT:</b> ' + (d.linhas_de_dados ?? 0) + '</div>' +
        '<div><b>Alunos vinculados à sala:</b> ' + (d.alunos_na_sala ?? 0) + '</div>' +
        '<div style="color:#15803d;"><b>Importados:</b> ' + (d.total_importados ?? 0) + '</div>' +
        '<div style="color:#b91c1c;"><b>Não importados:</b> ' + (d.total_nao_importados ?? 0) + '</div>' +
      '</div>';
    }

    if (d.detalhe_tecnico) {
      html += '<div style="margin-top:10px; padding:10px 12px; border-radius:6px; background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; font-size:12px; font-family:monospace; white-space:pre-wrap; word-break:break-word; max-height:220px; overflow:auto;">' +
        window.escaparHtml(String(d.detalhe_tecnico)) +
      '</div>';
    }

    html += secaoAlunosDiag('Notas importadas com sucesso', d.importados, '#15803d', false);
    html += secaoAlunosDiag('Não importados — nota já existente', d.ja_existentes, '#b45309', true);
    html += secaoAlunosDiag('Não importados — aluno não vinculado à sala', d.nao_vinculados, '#b91c1c', true);
    html += secaoAlunosDiag('Não importados — nota inválida ou maior que 10', d.notas_invalidas, '#b91c1c', true);
    html += secaoAlunosDiag('Não importados — sem nota (MÉDIA vazia)', d.sem_nota, '#b91c1c', true);

    return html;
  }

  function extrairTextoBrutoServidor(htmlOuTexto) {
    var limpo = String(htmlOuTexto || '').trim();
    if (!limpo) return '(O servidor retornou uma resposta completamente vazia.)';
    // Remove tags HTML caso o PHP tenha impresso <br /> ou <b>Fatal error</b>
    var tmp = document.createElement('div');
    tmp.innerHTML = limpo;
    var textoPuro = (tmp.textContent || tmp.innerText || limpo).trim();
    if (textoPuro.length > 1800) {
      textoPuro = textoPuro.substring(0, 1800) + '\n... [resposta truncada]';
    }
    return textoPuro;
  }

  function exibirModalErroServidor(urlChamada, statusHttp, textoBruto) {
    var detalhe = extrairTextoBrutoServidor(textoBruto);
    var htmlErro =
      '<p style="margin:0 0 10px 0; font-size:13.5px; color:#374151; line-height:1.45;">' +
        'O servidor não retornou uma resposta válida ao processar a importação. Veja o diagnóstico técnico abaixo:' +
      '</p>' +
      '<div style="margin-bottom:8px; padding:8px 10px; border-radius:6px; background:#f1f5f9; border:1px solid #cbd5e1; font-size:12px; color:#1e293b;">' +
        '<div><b>Status HTTP:</b> ' + window.escaparHtml(String(statusHttp)) + '</div>' +
        '<div style="word-break:break-all;"><b>Endpoint:</b> ' + window.escaparHtml(String(urlChamada)) + '</div>' +
      '</div>' +
      '<div style="padding:10px 12px; border-radius:6px; background:#0f172a; color:#f8fafc; font-family:Consolas, Monaco, monospace; font-size:12px; line-height:1.45; white-space:pre-wrap; word-break:break-word; max-height:260px; overflow-y:auto; border:1px solid #334155;">' +
        window.escaparHtml(detalhe) +
      '</div>';

    window.alertaPadrao({
      icon: 'error',
      title: 'Detalhes do Erro na Importação',
      html: htmlErro,
      confirmButtonText: 'Fechar'
    });
  }

  function enviarArquivoImportacao(file) {
    var f = lerFiltros();
    var formData = new FormData();
    formData.append('arquivo_txt', file);
    formData.append('filtro_usuario', f.filtro_usuario);
    formData.append('filtro_sala_id', f.filtro_sala_id);
    formData.append('filtro_ano', f.filtro_ano);

    window.alertaPadrao({
      title: 'Processando Importação...',
      html: '<p class="swal-fil-intro" style="margin:0;">Lendo o arquivo TXT e validando os vínculos da sala, aguarde.</p>',
      allowOutsideClick: false,
      showConfirmButton: false,
      didOpen: function () {
        if (typeof Swal !== 'undefined') Swal.showLoading();
      }
    });

    var baseDir = window.location.pathname.replace(/[^\/]*$/, '');
    var urlAcao = baseDir + 'paginas/diario/importar_notas_acao.php';
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var timeout = setTimeout(function () {
      if (controller) controller.abort();
    }, 60000);

    fetch(urlAcao, {
      method: 'POST',
      credentials: 'same-origin',
      body: formData,
      signal: controller ? controller.signal : undefined
    })
      .then(function (response) {
        return response.text().then(function (texto) {
          return { status: response.status, texto: texto };
        });
      })
      .then(function (resp) {
        clearTimeout(timeout);
        var res = null;
        try {
          res = JSON.parse(resp.texto);
        } catch (e) {
          exibirModalErroServidor(urlAcao, resp.status, resp.texto);
          return;
        }

        var d = res.diagnostico || {};
        var semPendencias = res.sucesso && (d.total_nao_importados === 0);

        if (semPendencias) {
          window.alertaPadrao({
            icon: 'success',
            title: 'Sucesso!',
            mensagem: res.mensagem || 'Notas importadas com sucesso!',
            timer: 2500,
            showConfirmButton: false
          }).then(function () {
            carregarResultadosSemPiscar({});
          });
        } else if (res.sucesso) {
          window.alertaPadrao({
            icon: 'success',
            title: 'Importação Concluída!',
            html: montarHtmlDiagnostico(res),
            confirmButtonText: 'OK'
          }).then(function () {
            carregarResultadosSemPiscar({});
          });
        } else {
          window.alertaPadrao({
            icon: 'warning',
            title: 'Não Foi Possível Importar',
            html: montarHtmlDiagnostico(res),
            confirmButtonText: 'OK'
          });
        }
      })
      .catch(function (error) {
        clearTimeout(timeout);
        var msg = (error && error.name === 'AbortError')
          ? 'O servidor demorou demais para responder (tempo limite de 60 segundos).'
          : ((error && error.message) || 'Não foi possível processar a requisição ao servidor.');
        window.alertaPadrao({
          icon: 'error',
          title: 'Erro de Comunicação',
          mensagem: msg
        });
      });
  }

  window.abrirModalImportacao = function () {
    var f = lerFiltros();
    if (parseInt(f.filtro_sala_id || '0', 10) <= 0) {
      window.alertaPadrao({
        icon: 'info',
        title: 'Atenção',
        mensagem: 'Selecione a sala específica para prosseguir com a importação.'
      });
      return;
    }

    window.alertaPadrao({
      title: 'Importar Arquivo de Notas (TXT)',
      html:
        '<form id="formModalImportacao" enctype="multipart/form-data" style="text-align: left; margin-top: 6px;">' +
          '<p style="margin: 0; font-size: 13.5px; color: #374151; line-height: 1.45;">' +
            'Selecione o arquivo <b>.txt</b> separado por <b>tabulação</b>, contendo os cabeçalhos ' +
            '<b>ALUNO</b> (código/ID do aluno) e <b>MÉDIA</b> na primeira linha.' +
          '</p>' +
          '<div class="importar-modal-file-wrap">' +
            '<input type="file" name="arquivo_txt" id="arquivo_txt" accept=".txt,text/plain" required>' +
          '</div>' +
        '</form>',
      showCancelButton: true,
      confirmButtonText: 'Importar Notas',
      cancelButtonText: 'Cancelar',
      focusConfirm: false,
      preConfirm: function () {
        var inputArquivo = document.getElementById('arquivo_txt');
        if (!inputArquivo || !inputArquivo.files || inputArquivo.files.length === 0) {
          if (typeof Swal !== 'undefined') {
            Swal.showValidationMessage('Por favor, selecione um arquivo .txt');
          }
          return false;
        }
        return inputArquivo.files[0];
      }
    }).then(function (result) {
      if (result && result.isConfirmed && result.value) {
        enviarArquivoImportacao(result.value);
      }
    });
  };

  if (formImportar) {
    formImportar.addEventListener('submit', function (ev) {
      ev.preventDefault();
      window.abrirModalImportacao();
    });

    formImportar.addEventListener('click', function (ev) {
      var linkLimpar = ev.target.closest('.alunos-limpar');
      if (!linkLimpar) return;
      ev.preventDefault();
      var usuarioReset = isUsuarioBloqueado() && selectUsuario ? selectUsuario.value : '';
      if (selectUsuario && !isUsuarioBloqueado()) selectUsuario.value = '';
      if (selectCelula)  selectCelula.value  = '';
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      if (selectAno)     selectAno.value     = anoPadrao;
      carregarResultadosSemPiscar({
        filtro_usuario: usuarioReset,
        filtro_celula: '',
        filtro_serie: '',
        filtro_periodo: '',
        filtro_disciplina: '',
        filtro_sala_id: '',
        filtro_ano: anoPadrao
      });
    });
  }

  if (selectUsuario) {
    selectUsuario.addEventListener('change', function () {
      if (selectCelula)  selectCelula.value  = '';
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      carregarResultadosSemPiscar({
        filtro_usuario: selectUsuario.value,
        filtro_celula: '',
        filtro_serie: '',
        filtro_periodo: '',
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectCelula) {
    selectCelula.addEventListener('change', function () {
      if (selectSerie)   selectSerie.value   = '';
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      carregarResultadosSemPiscar({
        filtro_celula: selectCelula.value,
        filtro_serie: '',
        filtro_periodo: '',
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectSerie) {
    selectSerie.addEventListener('change', function () {
      if (selectPeriodo) selectPeriodo.value = '';
      if (selectDisc)    selectDisc.value    = '';
      if (selectSala)    selectSala.value    = '';
      carregarResultadosSemPiscar({
        filtro_serie: selectSerie.value,
        filtro_periodo: '',
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectPeriodo) {
    selectPeriodo.addEventListener('change', function () {
      if (selectDisc) selectDisc.value = '';
      if (selectSala) selectSala.value = '';
      carregarResultadosSemPiscar({
        filtro_periodo: selectPeriodo.value,
        filtro_disciplina: '',
        filtro_sala_id: ''
      });
    });
  }

  if (selectDisc) {
    selectDisc.addEventListener('change', function () {
      if (selectSala) selectSala.value = '';
      carregarResultadosSemPiscar({
        filtro_disciplina: selectDisc.value,
        filtro_sala_id: ''
      });
    });
  }

  if (selectAno) {
    selectAno.addEventListener('change', function () {
      carregarResultadosSemPiscar({
        filtro_ano: selectAno.value
      });
    });
  }

  if (selectSala) {
    selectSala.addEventListener('change', function () {
      carregarResultadosSemPiscar({
        filtro_sala_id: selectSala.value
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    if (window.swalAlertaScriptImport) {
      var scriptStr = window.swalAlertaScriptImport;
      window.swalAlertaScriptImport = '';
      try {
        (0, eval)(scriptStr);
      } catch (e) {
        console.error('Erro ao exibir alerta inicial:', e);
      }
    }
  });

  atualizarEstadoControles(lerFiltros());
})();