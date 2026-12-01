(function (global) {
    'use strict';

    var estado = {
        renderToken: '',
        endpoint: '/prisma/paginas/ocorrencias/encerramento.php',
        statusEncerrado: 'ENCERRADA',
        statusAcompanh: 'ACOMPANHAMENTO DA SITUAÇÃO',
        porPagina: 2,
        todosRegistros: [],
        registrosFiltrados: [],
        paginaCorrente: 1,
        timerFiltro: null,
        seqReq: 0,
        seqTimeline: 0,
        relogioEnc: null,
        idTimeline: 0,
        enviando: false,
        listenersRegistrados: false
    };

    function normalizarTexto(s) {
        var str = String(s == null ? '' : s);
        if (typeof str.normalize === 'function') {
            str = str.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        }
        return str.toUpperCase().replace(/\s+/g, ' ').trim();
    }

    function escaparHtml(valor) {
        return String(valor == null ? '' : valor)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function obterRoot() {
        var lista = document.querySelectorAll('#jurEncerramentoRoot');
        return lista.length ? lista[lista.length - 1] : null;
    }

    function obterModalEnc() {
        if (estado.renderToken) {
            var m = document.querySelector('#modal-encerramento[data-render="' + estado.renderToken + '"]');
            if (m) return m;
        }
        return document.getElementById('modal-encerramento');
    }

    function obterModalTl() {
        if (estado.renderToken) {
            var m = document.querySelector('#modal-timeline-encerramento[data-render="' + estado.renderToken + '"]');
            if (m) return m;
        }
        return document.getElementById('modal-timeline-encerramento');
    }

    function encEl(nome) {
        var m = obterModalEnc();
        return m ? m.querySelector('[data-enc="' + nome + '"]') : null;
    }

    function tlEl(nome) {
        var m = obterModalTl();
        return m ? m.querySelector('[data-tl="' + nome + '"]') : null;
    }

    function lerConfiguracao(root) {
        var cfgEl = root ? root.querySelector('#jur-encerramento-config') : null;
        if (!cfgEl) cfgEl = document.getElementById('jur-encerramento-config');
        if (!cfgEl) return {};
        try {
            return JSON.parse(cfgEl.textContent || '{}');
        } catch (e) {
            return {};
        }
    }

    function montarUrlEndpoint(endpointBase, paramsObj) {
        var baseUrl = endpointBase || '/prisma/paginas/ocorrencias/encerramento.php';
        var url = new URL(baseUrl, global.location.origin);
        Object.keys(paramsObj).forEach(function (chave) {
            var val = paramsObj[chave];
            if (val !== undefined && val !== null && String(val) !== '') {
                url.searchParams.set(chave, String(val));
            }
        });
        return url;
    }

    async function requisitarJson(endpointBase, paramsObj) {
        var urlDireta = montarUrlEndpoint(endpointBase, paramsObj);
        try {
            var resp = await fetch(urlDireta.toString(), {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            var texto = await resp.text();
            if (texto && texto.trim().charAt(0) === '{') {
                return JSON.parse(texto);
            }
        } catch (e) {
        }

        var urlAtual = new URL(global.location.href);
        if (urlAtual.pathname.endsWith('/blank.php') && !urlAtual.searchParams.get('pagina')) {
            urlAtual.searchParams.set('pagina', 'ocorrencias/encerramento');
        }
        Object.keys(paramsObj).forEach(function (chave) {
            var val = paramsObj[chave];
            if (val !== undefined && val !== null && String(val) !== '') {
                urlAtual.searchParams.set(chave, String(val));
            } else {
                urlAtual.searchParams.delete(chave);
            }
        });

        var respBlank = await fetch(urlAtual.toString(), {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        var textoBlank = await respBlank.text();
        return JSON.parse(textoBlank);
    }

    function popupJuridico(opcoes) {
        var base = {
            width: 'auto',
            confirmButtonText: 'Fechar',
            buttonsStyling: false,
            backdrop: 'rgba(241, 245, 249, 0.72)',
            customClass: {
                container: 'swal-jur-container',
                popup: 'swal-jur-popup',
                title: 'swal-jur-titulo',
                htmlContainer: 'swal-jur-html',
                actions: 'swal2-actions',
                confirmButton: 'swal-jur-btn',
                cancelButton: 'swal-jur-btn-light'
            }
        };
        if (typeof global.Swal !== 'undefined' && typeof global.Swal.fire === 'function') {
            return global.Swal.fire(Object.assign({}, base, opcoes));
        }
        if (opcoes.showCancelButton) {
            var txt = (opcoes.title ? opcoes.title + '\n' : '') + String(opcoes.text || opcoes.html || '').replace(/<[^>]+>/g, '');
            return Promise.resolve({ isConfirmed: global.confirm(txt) });
        }
        global.alert((opcoes.title ? opcoes.title + '\n' : '') + (opcoes.text || ''));
        return Promise.resolve({ isConfirmed: true });
    }

    function classeStatus(status) {
        var s = String(status || '').trim().toUpperCase();
        if (s === 'ABERTURA / INVESTIGAÇÃO') return 'st-abertura';
        if (s === 'EM ANDAMENTO') return 'st-andamento';
        if (s === estado.statusAcompanh) return 'st-acompanhamento';
        if (normalizarTexto(s).indexOf('ENCERRAD') === 0) return 'st-encerrada';
        return 'st-outro';
    }

    function classeGravidade(gravidade) {
        var g = normalizarTexto(gravidade);
        if (g === 'BAIXA') return 'gr-baixa';
        if (g === 'ALTA') return 'gr-alta';
        if (g === 'CRITICA') return 'gr-critica';
        return 'gr-media';
    }

    function fotoPadraoPorSexo(sexo) {
        var sx = String(sexo || '').trim().toUpperCase();
        if (sx === 'F' || sx === 'FEMININO' || sx === 'FEM') {
            return '/prisma/uploads/alunos/imgSemFeminino.jpg';
        }
        return '/prisma/uploads/alunos/imgSemMasculino.jpg';
    }

    function registroPorId(id) {
        var alvo = parseInt(id, 10) || 0;
        for (var i = 0; i < estado.todosRegistros.length; i++) {
            if (parseInt(estado.todosRegistros[i].id, 10) === alvo) {
                return estado.todosRegistros[i];
            }
        }
        return null;
    }

    function atualizarTotaisTopo(registros) {
        var root = obterRoot();
        if (!root) return;
        var totalAnds = registros.reduce(function (acc, r) {
            return acc + (parseInt(r.qtd_andamentos, 10) || 0);
        }, 0);
        var totalTxt = root.querySelector('#enc-total-txt');
        var totalAndTxt = root.querySelector('#enc-total-andamentos-txt');
        if (totalTxt) totalTxt.textContent = registros.length + ' em aberto';
        if (totalAndTxt) totalAndTxt.textContent = totalAnds + ' andamento(s)';
    }

    function posicionarTooltip(el) {
        var rect = el.getBoundingClientRect();
        var x = Math.min(global.innerWidth - 110, Math.max(110, rect.left + rect.width / 2));
        var y = Math.max(36, rect.top - 8);
        el.style.setProperty('--tip-x', x + 'px');
        el.style.setProperty('--tip-y', y + 'px');
    }

    function atualizarEstadosCorpoModal() {
        var algumAberto = document.querySelector('.jur-modal-backdrop.open');
        document.body.classList.toggle('modal-aberto', Boolean(algumAberto));
    }

    function abrirBackdrop(el) {
        if (!el) return;
        if (el.parentElement !== document.body) {
            document.body.appendChild(el);
        }
        el.style.display = 'flex';
        el.classList.add('open');
        el.setAttribute('aria-hidden', 'false');
        atualizarEstadosCorpoModal();
    }

    function fecharBackdrop(el) {
        if (!el) return;
        el.classList.remove('open');
        el.style.display = 'none';
        el.setAttribute('aria-hidden', 'true');
        atualizarEstadosCorpoModal();
    }

    function agoraFormatadoBr() {
        var d = new Date();
        var p = function (n) { return String(n).padStart(2, '0'); };
        return p(d.getDate()) + '/' + p(d.getMonth() + 1) + '/' + d.getFullYear()
            + ' ' + p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds());
    }

    function iniciarRelogio() {
        var campoDtEnc = encEl('data-encerramento');
        if (campoDtEnc) campoDtEnc.value = agoraFormatadoBr();
        clearInterval(estado.relogioEnc);
        estado.relogioEnc = setInterval(function () {
            var dt = encEl('data-encerramento');
            if (dt) dt.value = agoraFormatadoBr();
        }, 1000);
    }

    function aplicarFiltrosLocais(lista) {
        var root = obterRoot();
        var inputAluno = root ? root.querySelector('#enc-filtro-aluno') : null;
        var inputSituacao = root ? root.querySelector('#enc-filtro-situacao') : null;
        var selectGravidade = root ? root.querySelector('#enc-filtro-gravidade') : null;

        var termoAluno = normalizarTexto(inputAluno ? inputAluno.value : '');
        var termoSit   = normalizarTexto(inputSituacao ? inputSituacao.value : '');
        var gravSel    = normalizarTexto(selectGravidade ? selectGravidade.value : '');

        return lista.filter(function (item) {
            if (termoAluno !== '') {
                var cod  = normalizarTexto(item.aluno_codigo);
                var nome = normalizarTexto(item.aluno_nome);
                var prot = String(item.id || '');
                var bateAluno = cod.indexOf(termoAluno) !== -1
                    || nome.indexOf(termoAluno) !== -1
                    || prot === termoAluno;
                if (!bateAluno) return false;
            }

            if (termoSit !== '') {
                var stAtual = normalizarTexto(item.status);
                var tipo    = normalizarTexto(item.tipo_descricao);
                if (stAtual.indexOf(termoSit) === -1 && tipo.indexOf(termoSit) === -1) {
                    return false;
                }
            }

            if (gravSel !== '') {
                var gravItem = normalizarTexto(item.gravidade);
                if (gravItem !== gravSel) return false;
            }

            return true;
        });
    }

    function abrirModalEncerrar(reg) {
        if (!reg) return;
        var modalEnc = obterModalEnc();
        if (!modalEnc) return;

        var grav = String(reg.gravidade || '').toUpperCase() || 'NÃO INFORMADA';
        var qtd  = parseInt(reg.qtd_andamentos, 10) || 0;

        if (encEl('res-id')) encEl('res-id').textContent = '#' + reg.id;
        if (encEl('res-codigo')) encEl('res-codigo').textContent = reg.aluno_codigo || '—';
        if (encEl('res-fato')) encEl('res-fato').textContent = reg.data_fato_fmt || '—';
        if (encEl('res-grav-tipo')) encEl('res-grav-tipo').textContent = grav + ' • ' + (reg.tipo_descricao || 'NÃO INFORMADO');
        if (encEl('res-qtd')) encEl('res-qtd').textContent = qtd + ' andamento(s)';
        if (encEl('res-usuario')) encEl('res-usuario').textContent = reg.ultimo_usuario || '—';
        if (encEl('res-nome')) encEl('res-nome').textContent = reg.aluno_nome || '—';

        var formEnc = encEl('form');
        if (formEnc) formEnc.reset();
        if (encEl('ocorrencia-id')) encEl('ocorrencia-id').value = reg.id;
        if (encEl('status-anterior')) encEl('status-anterior').value = String(reg.status || 'NÃO INFORMADO').toUpperCase();
        iniciarRelogio();

        abrirBackdrop(modalEnc);
        setTimeout(function () {
            var relato = encEl('relato');
            if (relato) relato.focus();
        }, 40);
    }

    function fecharModalEncerrar() {
        if (estado.enviando) return;
        clearInterval(estado.relogioEnc);
        fecharBackdrop(obterModalEnc());
        var formEnc = encEl('form');
        if (formEnc) formEnc.reset();
    }

    function estadoBotaoSalvar(gravando) {
        var btnSalvar = encEl('btn-salvar');
        var btnSalvarTxt = encEl('btn-salvar-txt');
        var btnSalvarIco = encEl('btn-salvar-ico');
        if (btnSalvar) btnSalvar.disabled = gravando;
        if (btnSalvarTxt) btnSalvarTxt.textContent = gravando ? 'Encerrando...' : 'Encerrar Ocorrência';
        if (btnSalvarIco) btnSalvarIco.className = gravando ? 'fa fa-spinner fa-spin' : 'fa fa-lock';
    }

    async function gravarEncerramento(protocolo) {
        estado.enviando = true;
        estadoBotaoSalvar(true);

        var fim = function () {
            estado.enviando = false;
            estadoBotaoSalvar(false);
        };

        try {
            var formEnc = encEl('form');
            var resp = await fetch(estado.endpoint, {
                method: 'POST',
                body: formEnc ? new FormData(formEnc) : null,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            var texto = await resp.text();
            var dados = JSON.parse(texto);

            fim();

            if (dados && (dados.status === 'success' || dados.sucesso)) {
                var idEncerrado = parseInt(protocolo, 10) || 0;
                var root = obterRoot();
                var card = root ? root.querySelector('.jur-ocorrencia-card[data-id="' + idEncerrado + '"]') : null;

                estado.todosRegistros = estado.todosRegistros.filter(function (item) {
                    return parseInt(item.id, 10) !== idEncerrado;
                });
                estado.registrosFiltrados = aplicarFiltrosLocais(estado.todosRegistros);

                var totalPaginasPos = Math.max(1, Math.ceil(estado.registrosFiltrados.length / estado.porPagina));
                if (estado.paginaCorrente > totalPaginasPos) {
                    estado.paginaCorrente = totalPaginasPos;
                }

                fecharModalEncerrar();

                var redesenhar = function () {
                    atualizarUrlRota(estado.paginaCorrente);
                    renderizarCards(estado.registrosFiltrados);
                };

                if (card) {
                    card.classList.add('saindo');
                    setTimeout(redesenhar, 260);
                } else {
                    redesenhar();
                }

                popupJuridico({
                    icon: 'success',
                    title: 'Ocorrência encerrada',
                    text: 'Protocolo #' + protocolo + ' encerrado em ' + (dados.created_at_fmt || agoraFormatadoBr()) + ' (andamento nº ' + dados.id + ').'
                });
            } else {
                popupJuridico({
                    icon: 'error',
                    title: 'Não foi possível encerrar',
                    text: (dados && (dados.mensagem || dados.message)) || 'Verifique os dados e tente novamente.'
                });
            }
        } catch (err) {
            fim();
            popupJuridico({
                icon: 'error',
                title: 'Erro de comunicação',
                text: 'Ocorreu um erro ao comunicar com o servidor.'
            });
        }
    }

    function processarSubmitEncerramento() {
        if (estado.enviando) return;
        var campoOcorId = encEl('ocorrencia-id');
        var campoRelato = encEl('relato');

        if (!campoOcorId || !campoOcorId.value.trim()) {
            popupJuridico({
                icon: 'warning',
                title: 'Ocorrência não selecionada',
                text: 'Selecione uma ocorrência válida na listagem.'
            });
            return;
        }

        if (!campoRelato || !campoRelato.value.trim()) {
            popupJuridico({
                icon: 'warning',
                title: 'Relato obrigatório',
                text: 'Digite o relato do encerramento antes de confirmar.'
            }).then(function () {
                var r = encEl('relato');
                if (r) r.focus();
            });
            return;
        }

        var protocolo = campoOcorId.value;
        popupJuridico({
            icon: 'question',
            title: 'Encerrar a ocorrência?',
            html: 'O protocolo <b>#' + escaparHtml(protocolo) + '</b> passará para o status <b>' + escaparHtml(estado.statusEncerrado) + '</b> e sairá desta listagem.',
            showCancelButton: true,
            confirmButtonText: 'Sim, encerrar',
            cancelButtonText: 'Voltar',
            reverseButtons: true,
            focusCancel: true
        }).then(function (r) {
            if (r && r.isConfirmed) gravarEncerramento(protocolo);
        });
    }

    function fecharModalTimeline() {
        fecharBackdrop(obterModalTl());
        estado.idTimeline = 0;
    }

    function construirTimelineHtml(dados, reg) {
        var ocorr = (dados && dados.ocorrencia) ? dados.ocorrencia : {};
        var ands  = (dados && Array.isArray(dados.andamentos)) ? dados.andamentos : [];
        reg = reg || {};

        var idOcorr       = ocorr.id || reg.id || '';
        var codigoAluno   = ocorr.aluno_codigo || reg.aluno_codigo || '—';
        var nomeAluno     = ocorr.aluno_nome || reg.aluno_nome || '—';
        var tipoDesc      = ocorr.tipo_descricao || reg.tipo_descricao || 'NÃO INFORMADO';
        var gravidade     = ocorr.gravidade || String(reg.gravidade || '').toUpperCase() || '—';
        var statusInicial = ocorr.status_inicial || reg.status || 'ABERTURA / INVESTIGAÇÃO';
        var statusVigente = ocorr.status_vigente || reg.status || statusInicial;
        var criadoFmt     = ocorr.created_at_fmt || reg.created_at_fmt || '—';
        var relato        = ocorr.relato_abertura
            ? ocorr.relato_abertura
            : ('OCORRÊNCIA REGISTRADA PARA ' + nomeAluno + ' (' + tipoDesc + ' • GRAVIDADE ' + gravidade + ').');

        if (tlEl('res-id')) tlEl('res-id').textContent = '#' + idOcorr;
        if (tlEl('res-codigo')) tlEl('res-codigo').textContent = codigoAluno;
        if (tlEl('res-status')) tlEl('res-status').textContent = statusVigente;
        if (tlEl('res-nome')) tlEl('res-nome').textContent = nomeAluno;
        if (tlEl('qtd')) tlEl('qtd').textContent = ands.length + ' andamento(s)';

        var htmlAbertura = ''
            + '<div class="tl-item abertura">'
            + '  <div class="tl-ponto" title="Abertura da ocorrência"><i class="fa fa-flag" aria-hidden="true"></i></div>'
            + '  <div class="tl-cartao">'
            + '    <div class="tl-topo">'
            + '      <div class="tl-etapa-grupo">'
            + '        <span class="tl-etapa-tag">Abertura da Ocorrência</span>'
            + '        <span class="badge-pill ' + classeStatus(statusInicial) + '">' + escaparHtml(statusInicial) + '</span>'
            + '      </div>'
            + '      <span class="tl-data-hora"><i class="fa fa-calendar-check-o" aria-hidden="true"></i> ' + escaparHtml(criadoFmt) + '</span>'
            + '    </div>'
            + '    <div class="tl-comentario">' + escaparHtml(relato) + '</div>'
            + '    <div class="tl-rodape">'
            + '      <span class="tl-autor"><i class="fa fa-folder-open" aria-hidden="true"></i> PROTOCOLO #' + escaparHtml(idOcorr) + ' • ' + escaparHtml(tipoDesc) + '</span>'
            + '      <span>INÍCIO DO REGISTRO</span>'
            + '    </div>'
            + '  </div>'
            + '</div>';

        var htmlAndamentos = ands.map(function (item, idx) {
            var stAnt = item.status_anterior || '—';
            var stAtu = item.status_atual || '—';
            var seq   = item.sequencia || (idx + 1);
            return ''
                + '<div class="tl-item andamento">'
                + '  <div class="tl-ponto" title="Andamento #' + seq + '">' + seq + '</div>'
                + '  <div class="tl-cartao">'
                + '    <div class="tl-topo">'
                + '      <div class="tl-etapa-grupo"><span class="tl-etapa-tag">Andamento #' + seq + '</span></div>'
                + '      <span class="tl-data-hora"><i class="fa fa-clock-o" aria-hidden="true"></i> ' + escaparHtml(item.created_at_fmt || '—') + '</span>'
                + '    </div>'
                + '    <div class="tl-transicao">'
                + '      <span class="badge-pill ' + classeStatus(stAnt) + '">' + escaparHtml(stAnt) + '</span>'
                + '      <i class="fa fa-long-arrow-right tl-seta" aria-hidden="true"></i>'
                + '      <span class="badge-pill ' + classeStatus(stAtu) + '">' + escaparHtml(stAtu) + '</span>'
                + '    </div>'
                + '    <div class="tl-comentario">' + escaparHtml(item.comentario || '') + '</div>'
                + '    <div class="tl-rodape">'
                + '      <span class="tl-autor"><i class="fa fa-user-circle" aria-hidden="true"></i> DIGITADOR: ' + escaparHtml(item.digitador || 'NÃO INFORMADO') + '</span>'
                + '      <span>REGISTRO #' + escaparHtml(item.id || seq) + '</span>'
                + '    </div>'
                + '  </div>'
                + '</div>';
        }).join('');

        var aviso = !ands.length
            ? '<div class="tl-vazio"><i class="fa fa-info-circle"></i> Esta ocorrência possui apenas o registro inicial de abertura e ainda não recebeu andamentos.</div>'
            : '';

        return '<div class="tl-container">' + htmlAbertura + htmlAndamentos + '</div>' + aviso;
    }

    async function abrirModalTimeline(reg) {
        if (!reg) return;
        var modalTl = obterModalTl();
        if (!modalTl) return;

        var meuSeq = ++estado.seqTimeline;
        estado.idTimeline = parseInt(reg.id, 10) || 0;

        if (tlEl('res-id')) tlEl('res-id').textContent = '#' + reg.id;
        if (tlEl('res-codigo')) tlEl('res-codigo').textContent = reg.aluno_codigo || '—';
        if (tlEl('res-status')) tlEl('res-status').textContent = reg.status || '—';
        if (tlEl('res-nome')) tlEl('res-nome').textContent = reg.aluno_nome || '—';
        if (tlEl('qtd')) tlEl('qtd').textContent = 'Carregando...';
        if (tlEl('conteudo')) {
            tlEl('conteudo').innerHTML = '<div class="tl-vazio"><i class="fa fa-spinner fa-spin"></i> Carregando linha do tempo da abertura e andamentos...</div>';
        }

        abrirBackdrop(modalTl);

        try {
            var dados = await requisitarJson(estado.endpoint, {
                ajax: '1',
                historico: '1',
                ocorrencia: reg.id
            });
            if (meuSeq !== estado.seqTimeline) return;
            if (tlEl('conteudo')) {
                tlEl('conteudo').innerHTML = construirTimelineHtml((dados && dados.sucesso) ? dados : null, reg);
            }
        } catch (err) {
            if (meuSeq !== estado.seqTimeline) return;
            if (tlEl('conteudo')) {
                tlEl('conteudo').innerHTML = construirTimelineHtml(null, reg);
            }
        }
    }

    function atualizarUrlRota(paginaVal) {
        var root = obterRoot();
        var inputAluno = root ? root.querySelector('#enc-filtro-aluno') : null;
        var inputSituacao = root ? root.querySelector('#enc-filtro-situacao') : null;
        var selectGravidade = root ? root.querySelector('#enc-filtro-gravidade') : null;

        var alunoVal = inputAluno ? inputAluno.value.trim() : '';
        var sitVal   = inputSituacao ? inputSituacao.value.trim() : '';
        var gravVal  = selectGravidade ? selectGravidade.value : '';

        try {
            var url = new URL(global.location.href);
            if (url.pathname.endsWith('/blank.php') && !url.searchParams.get('pagina')) {
                url.searchParams.set('pagina', 'ocorrencias/encerramento');
            }
            if (alunoVal !== '') url.searchParams.set('aluno', alunoVal); else url.searchParams.delete('aluno');
            if (sitVal !== '') url.searchParams.set('situacao', sitVal); else url.searchParams.delete('situacao');
            if (gravVal !== '') url.searchParams.set('gravidade', gravVal); else url.searchParams.delete('gravidade');
            if (paginaVal > 1) url.searchParams.set('pagina_num', String(paginaVal)); else url.searchParams.delete('pagina_num');
            global.history.replaceState({}, '', url.toString());
        } catch (e) {
        }
    }

    function renderizarPaginacao(total) {
        var root = obterRoot();
        var paginacaoCont = root ? root.querySelector('#enc-paginacao-ocorrencias') : null;
        if (!paginacaoCont) return;
        if (!total) {
            paginacaoCont.innerHTML = '';
            return;
        }

        var totalPaginas = Math.max(1, Math.ceil(total / estado.porPagina));
        if (estado.paginaCorrente > totalPaginas) estado.paginaCorrente = totalPaginas;
        if (estado.paginaCorrente < 1) estado.paginaCorrente = 1;

        var inicio = (estado.paginaCorrente - 1) * estado.porPagina + 1;
        var fim    = Math.min(total, estado.paginaCorrente * estado.porPagina);

        var botoes = '';
        for (var p = 1; p <= totalPaginas; p++) {
            botoes += '<li class="' + (p === estado.paginaCorrente ? 'active' : '') + '"><button type="button" data-pagina="' + p + '">' + p + '</button></li>';
        }

        paginacaoCont.innerHTML = ''
            + '<div class="paginacao-container">'
            + '  <div class="paginacao-info">Exibindo <strong>' + inicio + '–' + fim + '</strong> de <strong>' + total + '</strong> ocorrência(s) em aberto · Página <strong>' + estado.paginaCorrente + '</strong> de <strong>' + totalPaginas + '</strong></div>'
            + (totalPaginas > 1
                ? '<ul class="pagination-azul">'
                    + '<li class="' + (estado.paginaCorrente <= 1 ? 'disabled' : '') + '"><button type="button" data-pagina="' + Math.max(1, estado.paginaCorrente - 1) + '" ' + (estado.paginaCorrente <= 1 ? 'disabled' : '') + '><i class="fa fa-chevron-left"></i> Anterior</button></li>'
                    + botoes
                    + '<li class="' + (estado.paginaCorrente >= totalPaginas ? 'disabled' : '') + '"><button type="button" data-pagina="' + Math.min(totalPaginas, estado.paginaCorrente + 1) + '" ' + (estado.paginaCorrente >= totalPaginas ? 'disabled' : '') + '>Próxima <i class="fa fa-chevron-right"></i></button></li>'
                + '</ul>'
                : '')
            + '</div>';
    }

    function htmlCard(reg) {
        var id        = escaparHtml(reg.id);
        var codigo    = escaparHtml(reg.aluno_codigo || '—');
        var nome      = escaparHtml(reg.aluno_nome || '—');
        var tipo      = escaparHtml(reg.tipo_descricao || 'NÃO INFORMADO');
        var gravRaw   = String(reg.gravidade || '').trim().toUpperCase();
        var grav      = escaparHtml(gravRaw !== '' ? gravRaw : 'NÃO INFORMADA');
        var status    = escaparHtml(String(reg.status || '').trim() !== '' ? reg.status : 'NÃO INFORMADO');
        var fato      = escaparHtml(reg.data_fato_fmt || '—');
        var criado    = escaparHtml(reg.created_at_fmt || '—');
        var modif     = escaparHtml(reg.ultima_modificacao_fmt || '—');
        var usuario   = escaparHtml(reg.ultimo_usuario || '—');
        var qtd       = parseInt(reg.qtd_andamentos, 10) || 0;
        var padrao    = fotoPadraoPorSexo(reg.aluno_sexo);
        var fotoSrc   = escaparHtml(reg.foto_url || padrao);
        var padraoEsc = escaparHtml(padrao);

        return ''
            + '<article class="jur-ocorrencia-card" data-id="' + id + '">'
            + '  <header class="jur-oc-card-header" title="' + tipo + '">'
            + '    <div class="jur-oc-tipo-header"><i class="fa fa-tag"></i> <span>' + tipo + '</span></div>'
            + '    <span class="badge-pill ' + classeGravidade(reg.gravidade) + '" title="Gravidade"><i class="fa fa-exclamation-circle"></i> ' + grav + '</span>'
            + '  </header>'
            + '  <div class="jur-oc-card-body">'
            + '    <div class="jur-oc-topo-foto">'
            + '      <div class="jur-foto-moldura"><img src="' + fotoSrc + '" alt="Foto de ' + nome + '" loading="lazy" onerror="this.onerror=null;this.src=\'' + padraoEsc + '\';"></div>'
            + '      <div class="jur-oc-resumo-aluno">'
            + '        <span class="jur-oc-rotulo-mini">Código do Aluno</span>'
            + '        <span class="jur-oc-codigo-destaque">' + codigo + '</span>'
            + '        <span class="jur-oc-rotulo-mini" style="margin-top:4px;">Aluno</span>'
            + '        <span class="jur-oc-nome-destaque">' + nome + '</span>'
            + '        <span class="jur-oc-protocolo"><i class="fa fa-hashtag"></i> PROTOCOLO ' + id + '</span>'
            + '      </div>'
            + '    </div>'
            + '    <div class="jur-oc-badges">'
            + '      <span class="badge-pill ' + classeStatus(reg.status) + '" title="Situação / Status atual"><i class="fa fa-info-circle"></i> ' + status + '</span>'
            + '      <div class="jur-oc-acoes-card">'
            + '        <span class="qtd-pill ' + (qtd > 0 ? 'tem' : '') + '" title="Quantidade de andamentos">' + qtd + '</span>'
            + '        <button type="button" class="btn-icone-acao btn-icone-visualizar btn-enc-timeline" data-tooltip="Visualizar andamentos" aria-label="Visualizar andamentos"><i class="fa fa-history" aria-hidden="true"></i></button>'
            + '        <button type="button" class="btn-icone-acao btn-icone-encerrar btn-enc-encerrar" data-tooltip="Encerrar ocorrência" aria-label="Encerrar ocorrência"><i class="fa fa-lock" aria-hidden="true"></i> Encerrar</button>'
            + '      </div>'
            + '    </div>'
            + '    <div class="jur-oc-datas">'
            + '      <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-calendar"></i> Data do fato:</span><span class="jur-oc-data-val">' + fato + '</span></div>'
            + '      <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-calendar-plus-o"></i> Criação:</span><span class="jur-oc-data-val">' + criado + '</span></div>'
            + '      <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-clock-o"></i> Modificação:</span><span class="jur-oc-data-val">' + modif + '</span></div>'
            + '      <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-user-o"></i> Último usuário:</span><span class="jur-oc-usuario-val">' + usuario + '</span></div>'
            + '    </div>'
            + '  </div>'
            + '</article>';
    }

    function renderizarCards(registros) {
        var root = obterRoot();
        var gridContainer = root ? root.querySelector('#enc-grid-ocorrencias') : null;
        atualizarTotaisTopo(registros);
        if (!gridContainer) return;

        if (!registros.length) {
            var inputAluno = root ? root.querySelector('#enc-filtro-aluno') : null;
            var inputSituacao = root ? root.querySelector('#enc-filtro-situacao') : null;
            var selectGravidade = root ? root.querySelector('#enc-filtro-gravidade') : null;
            var temFiltro = (inputAluno && inputAluno.value.trim() !== '')
                || (inputSituacao && inputSituacao.value.trim() !== '')
                || (selectGravidade && selectGravidade.value !== '');
            gridContainer.innerHTML = '<div class="estado-vazio"><i class="fa fa-folder-open-o"></i> '
                + (temFiltro ? 'Nenhuma ocorrência em aberto corresponde aos filtros informados.' : 'Nenhuma ocorrência em aberto para encerrar.')
                + '</div>';
            renderizarPaginacao(0);
            return;
        }

        var totalPaginas = Math.max(1, Math.ceil(registros.length / estado.porPagina));
        if (estado.paginaCorrente > totalPaginas) estado.paginaCorrente = totalPaginas;
        if (estado.paginaCorrente < 1) estado.paginaCorrente = 1;

        var offset = (estado.paginaCorrente - 1) * estado.porPagina;
        var fatia  = registros.slice(offset, offset + estado.porPagina);

        gridContainer.innerHTML = '<div class="jur-cards-grid">' + fatia.map(htmlCard).join('') + '</div>';
        renderizarPaginacao(registros.length);
    }

    function irParaPagina(novaPagina) {
        var totalPaginas = Math.max(1, Math.ceil(estado.registrosFiltrados.length / estado.porPagina));
        estado.paginaCorrente = Math.min(totalPaginas, Math.max(1, parseInt(novaPagina, 10) || 1));
        atualizarUrlRota(estado.paginaCorrente);
        renderizarCards(estado.registrosFiltrados);
    }

    async function consultarLista(resetarPagina) {
        if (resetarPagina !== false) estado.paginaCorrente = 1;
        var meuSeq = ++estado.seqReq;
        var root = obterRoot();
        var inputAluno = root ? root.querySelector('#enc-filtro-aluno') : null;
        var inputSituacao = root ? root.querySelector('#enc-filtro-situacao') : null;
        var selectGravidade = root ? root.querySelector('#enc-filtro-gravidade') : null;

        var alunoVal = inputAluno ? inputAluno.value.trim() : '';
        var sitVal   = inputSituacao ? inputSituacao.value.trim() : '';
        var gravVal  = selectGravidade ? selectGravidade.value : '';

        atualizarUrlRota(estado.paginaCorrente);
        estado.registrosFiltrados = aplicarFiltrosLocais(estado.todosRegistros);
        renderizarCards(estado.registrosFiltrados);

        try {
            var dados = await requisitarJson(estado.endpoint, {
                ajax: '1',
                aluno: alunoVal,
                situacao: sitVal,
                gravidade: gravVal
            });
            if (meuSeq !== estado.seqReq) return;

            if (dados && dados.sucesso && Array.isArray(dados.registros)) {
                estado.todosRegistros = dados.registros;
                estado.registrosFiltrados = aplicarFiltrosLocais(estado.todosRegistros);
                renderizarCards(estado.registrosFiltrados);
            }
        } catch (err) {
            if (meuSeq !== estado.seqReq) return;
            renderizarCards(estado.registrosFiltrados);
        }
    }

    function limparFiltros() {
        var root = obterRoot();
        if (!root) return;
        var inputAluno = root.querySelector('#enc-filtro-aluno');
        var inputSituacao = root.querySelector('#enc-filtro-situacao');
        var selectGravidade = root.querySelector('#enc-filtro-gravidade');
        if (inputAluno) inputAluno.value = '';
        if (inputSituacao) inputSituacao.value = '';
        if (selectGravidade) selectGravidade.value = '';
        clearTimeout(estado.timerFiltro);
        consultarLista(true);
        if (inputAluno) inputAluno.focus();
    }

    function registrarListenersGlobais() {
        if (estado.listenersRegistrados) return;
        estado.listenersRegistrados = true;

        document.addEventListener('click', function (e) {
            var target = e.target;
            if (!target || !target.closest) return;

            var root = obterRoot();

            if (root && root.contains(target)) {
                if (target.closest('#enc-btn-limpar-filtros')) {
                    e.preventDefault();
                    e.stopPropagation();
                    limparFiltros();
                    return;
                }

                var btnPag = target.closest('#enc-paginacao-ocorrencias button[data-pagina]');
                if (btnPag && !btnPag.disabled) {
                    e.preventDefault();
                    e.stopPropagation();
                    irParaPagina(btnPag.getAttribute('data-pagina'));
                    return;
                }

                var card = target.closest('.jur-ocorrencia-card');
                if (card) {
                    var reg = registroPorId(card.getAttribute('data-id'));
                    if (!reg) return;

                    if (target.closest('.btn-enc-timeline')) {
                        e.preventDefault();
                        e.stopPropagation();
                        abrirModalTimeline(reg);
                        return;
                    }

                    if (target.closest('.btn-enc-encerrar')) {
                        e.preventDefault();
                        e.stopPropagation();
                        abrirModalEncerrar(reg);
                    }
                }
                return;
            }

            var modalEnc = obterModalEnc();
            if (modalEnc && modalEnc.contains(target)) {
                if (e.target === modalEnc || target.closest('[data-enc-fechar]')) {
                    e.preventDefault();
                    fecharModalEncerrar();
                }
                return;
            }

            var modalTl = obterModalTl();
            if (modalTl && modalTl.contains(target)) {
                if (e.target === modalTl || target.closest('[data-tl-fechar]')) {
                    e.preventDefault();
                    fecharModalTimeline();
                    return;
                }
                if (target.closest('[data-tl="btn-encerrar"]')) {
                    e.preventDefault();
                    var regTl = registroPorId(estado.idTimeline);
                    fecharModalTimeline();
                    if (regTl) {
                        abrirModalEncerrar(regTl);
                    } else {
                        popupJuridico({
                            icon: 'info',
                            title: 'Ocorrência indisponível',
                            text: 'Esta ocorrência não está mais na listagem de ocorrências em aberto.'
                        });
                    }
                }
            }
        }, true);

        document.addEventListener('input', function (e) {
            var root = obterRoot();
            if (!root || !e.target || !e.target.closest) return;
            if (e.target.closest('#enc-filtro-aluno') || e.target.closest('#enc-filtro-situacao')) {
                estado.paginaCorrente = 1;
                estado.registrosFiltrados = aplicarFiltrosLocais(estado.todosRegistros);
                renderizarCards(estado.registrosFiltrados);
                clearTimeout(estado.timerFiltro);
                estado.timerFiltro = setTimeout(function () { consultarLista(true); }, 280);
            }
        }, true);

        document.addEventListener('change', function (e) {
            var root = obterRoot();
            if (!root || !e.target || !e.target.closest) return;
            if (e.target.closest('#enc-filtro-gravidade')) {
                clearTimeout(estado.timerFiltro);
                consultarLista(true);
            }
        }, true);

        document.addEventListener('submit', function (e) {
            var target = e.target;
            if (!target || !target.closest) return;
            var root = obterRoot();
            if (root && target.closest('#enc-form-filtros')) {
                e.preventDefault();
                e.stopPropagation();
                clearTimeout(estado.timerFiltro);
                consultarLista(true);
                return;
            }
            var modalEnc = obterModalEnc();
            if (modalEnc && target.closest('[data-enc="form"]')) {
                e.preventDefault();
                e.stopPropagation();
                processarSubmitEncerramento();
            }
        }, true);

        document.addEventListener('mouseover', function (e) {
            var root = obterRoot();
            if (!root || !e.target || !e.target.closest) return;
            var btn = e.target.closest('#jurEncerramentoRoot .btn-icone-acao');
            if (btn && root.contains(btn)) posicionarTooltip(btn);
        });

        document.addEventListener('focusin', function (e) {
            var root = obterRoot();
            if (!root || !e.target || !e.target.closest) return;
            var btn = e.target.closest('#jurEncerramentoRoot .btn-icone-acao');
            if (btn && root.contains(btn)) posicionarTooltip(btn);
        });

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            if (typeof global.Swal !== 'undefined' && global.Swal.isVisible && global.Swal.isVisible()) return;
            var modalEnc = obterModalEnc();
            var modalTl  = obterModalTl();
            if (modalEnc && modalEnc.classList.contains('open')) {
                fecharModalEncerrar();
            } else if (modalTl && modalTl.classList.contains('open')) {
                fecharModalTimeline();
            }
        });
    }

    function iniciarModuloEncerramento() {
        registrarListenersGlobais();

        var root = obterRoot();
        if (!root) return;

        var cfg = lerConfiguracao(root);
        estado.renderToken     = cfg.renderToken || root.getAttribute('data-render') || String(Date.now());
        estado.endpoint        = cfg.endpoint || '/prisma/paginas/ocorrencias/encerramento.php';
        estado.statusEncerrado = cfg.statusEncerrado || 'ENCERRADA';
        estado.porPagina       = Math.max(1, Number(cfg.porPagina) || 2);
        estado.todosRegistros  = Array.isArray(cfg.registrosIniciais) ? cfg.registrosIniciais.slice() : [];
        estado.paginaCorrente  = Math.max(1, Number(cfg.paginaAtual) || 1);

        document.querySelectorAll('#modal-encerramento').forEach(function (el) {
            if (el.getAttribute('data-render') !== estado.renderToken) el.remove();
        });
        document.querySelectorAll('#modal-timeline-encerramento').forEach(function (el) {
            if (el.getAttribute('data-render') !== estado.renderToken) el.remove();
        });

        var modalEnc = obterModalEnc();
        var modalTl  = obterModalTl();
        if (modalEnc && modalEnc.parentElement !== document.body) document.body.appendChild(modalEnc);
        if (modalTl && modalTl.parentElement !== document.body) document.body.appendChild(modalTl);

        estado.registrosFiltrados = aplicarFiltrosLocais(estado.todosRegistros);
        renderizarCards(estado.registrosFiltrados);
    }

    global.__jurEncerramentoInit = iniciarModuloEncerramento;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciarModuloEncerramento);
    } else {
        iniciarModuloEncerramento();
    }
    setTimeout(iniciarModuloEncerramento, 0);
    setTimeout(iniciarModuloEncerramento, 150);
})(window);