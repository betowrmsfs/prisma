(function () {
    'use strict';

    var POPUP_JURIDICO_BASE = {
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
            confirmButton: 'swal-jur-btn'
        }
    };

    var STATUS_ATUAL_OPCOES = [
        'EM ANDAMENTO',
        'AGUARDANDO PARECER JURÍDICO'
    ];

    function popupJuridico(opcoes) {
        if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
            return Swal.fire(Object.assign({}, POPUP_JURIDICO_BASE, opcoes));
        }
        alert((opcoes.title ? opcoes.title + '\n' : '') + (opcoes.text || ''));
        return Promise.resolve();
    }

    function limparModaisDuplicados(manterIdModal, manterIdTimeline) {
        var modaisAnd = document.querySelectorAll('#modal-andamento');
        for (var i = 0; i < modaisAnd.length; i++) {
            if (modaisAnd[i] !== manterIdModal) {
                modaisAnd[i].remove();
            }
        }
        var modaisTl = document.querySelectorAll('#modal-timeline');
        for (var j = 0; j < modaisTl.length; j++) {
            if (modaisTl[j] !== manterIdTimeline) {
                modaisTl[j].remove();
            }
        }
    }

    function inicializarAndamentoJuridico() {
        try {
            var root = document.getElementById('jurAndamentoRoot');
            if (!root) return;

            if (root.dataset.jurInicializado === '1') return;

            if (typeof window.__jurAndamentoCleanup === 'function') {
                try {
                    window.__jurAndamentoCleanup();
                } catch (eClean) {
                }
            }

            root.dataset.jurInicializado = '1';

            var ENDPOINT_ANDAMENTO = root.dataset.endpoint || '/prisma/paginas/ocorrencias/andamento.php';
            var STATUS_ATUAL_FIXO  = String(root.dataset.statusAtual || 'AGUARDANDO PARECER JURÍDICO').toUpperCase();
            var USUARIO_IMP        = root.dataset.usuarioImp || 'USUÁRIO JURÍDICO';
            var USUARIO_ID         = parseInt(root.dataset.usuarioId || '0', 10) || 0;
            var porPagina          = Math.max(1, parseInt(root.dataset.porPagina || '2', 10) || 2);

            var estadoScriptEl = root.querySelector('#jurAndamentoEstadoInicial') || document.getElementById('jurAndamentoEstadoInicial');
            var estadoInicial  = { registros: [], paginaAtual: 1 };
            if (estadoScriptEl && estadoScriptEl.textContent) {
                try {
                    estadoInicial = JSON.parse(estadoScriptEl.textContent);
                } catch (eEstado) {
                    estadoInicial = { registros: [], paginaAtual: 1 };
                }
            }

            var formFiltros        = root.querySelector('#form-filtros');
            var inputAluno         = root.querySelector('#filtro-aluno');
            var selectStatus       = root.querySelector('#filtro-status');
            var btnLimparFiltros   = root.querySelector('#btn-limpar-filtros');
            var gridContainer      = root.querySelector('#grid-ocorrencias');
            var paginacaoCont      = root.querySelector('#paginacao-ocorrencias');
            var totalTxt           = root.querySelector('#total-txt');
            var totalAndamentosTxt = root.querySelector('#total-andamentos-txt');

            var todosModaisAnd = document.querySelectorAll('#modal-andamento');
            var modalBackdrop  = todosModaisAnd.length ? todosModaisAnd[todosModaisAnd.length - 1] : null;

            var todosModaisTl = document.querySelectorAll('#modal-timeline');
            var modalTimeline = todosModaisTl.length ? todosModaisTl[todosModaisTl.length - 1] : null;

            limparModaisDuplicados(modalBackdrop, modalTimeline);

            var formAndamento    = modalBackdrop ? modalBackdrop.querySelector('#form-andamento') : document.getElementById('form-andamento');
            var campoOcorId      = modalBackdrop ? modalBackdrop.querySelector('#ocorrencia-id') : document.getElementById('ocorrencia-id');
            var campoStAnt       = modalBackdrop ? modalBackdrop.querySelector('#status-anterior') : document.getElementById('status-anterior');
            var selectStAtu      = modalBackdrop ? modalBackdrop.querySelector('#status-atual') : document.getElementById('status-atual');
            var campoDtDig       = modalBackdrop ? modalBackdrop.querySelector('#data-digitacao') : document.getElementById('data-digitacao');
            var campoComent      = modalBackdrop ? modalBackdrop.querySelector('#comentario') : document.getElementById('comentario');
            var btnSalvar        = modalBackdrop ? modalBackdrop.querySelector('#btn-salvar-andamento') : document.getElementById('btn-salvar-andamento');
            var btnSalvarTxt     = modalBackdrop ? modalBackdrop.querySelector('#btn-salvar-txt') : document.getElementById('btn-salvar-txt');

            var tlConteudo       = modalTimeline ? modalTimeline.querySelector('#tl-conteudo') : document.getElementById('tl-conteudo');
            var tlQtdPill        = modalTimeline ? modalTimeline.querySelector('#tl-qtd-pill') : document.getElementById('tl-qtd-pill');

            if (modalBackdrop && modalBackdrop.parentElement !== document.body) {
                document.body.appendChild(modalBackdrop);
            }
            if (modalTimeline && modalTimeline.parentElement !== document.body) {
                document.body.appendChild(modalTimeline);
            }

            var todosRegistros   = Array.isArray(estadoInicial.registros) ? estadoInicial.registros : [];
            var paginaCorrente   = Math.max(1, parseInt(estadoInicial.paginaAtual || '1', 10) || 1);
            var timerFiltro      = null;
            var seqReq           = 0;
            var seqTimeline      = 0;
            var cardAtivo        = null;
            var cardTimeline     = null;
            var relogioDig       = null;
            var eventosImp       = [];
            var andamentosAtuais = [];
            var statusVigenteImp = '';

            function escaparHtml(valor) {
                return String(valor == null ? '' : valor)
                    .replace(/&/g, '\u0026amp;')
                    .replace(/</g, '\u0026lt;')
                    .replace(/>/g, '\u0026gt;')
                    .replace(/"/g, '\u0026quot;')
                    .replace(/'/g, '\u0026#39;');
            }

            function definirStatusAtualDropdown(valor) {
                if (!selectStAtu) return;
                var alvo = String(valor || '').trim().toUpperCase();
                if (STATUS_ATUAL_OPCOES.indexOf(alvo) === -1) {
                    alvo = STATUS_ATUAL_OPCOES.indexOf(STATUS_ATUAL_FIXO) !== -1
                        ? STATUS_ATUAL_FIXO
                        : 'EM ANDAMENTO';
                }
                selectStAtu.value = alvo;
            }

            function classeStatus(status) {
                var s = String(status || '').trim().toUpperCase();
                if (s === 'ABERTURA' || s === 'ABERTURA / INVESTIGAÇÃO') return 'st-abertura';
                if (s === 'EM ANDAMENTO') return 'st-andamento';
                if (s === 'ENCERRADA') return 'st-encerrada';
                if (s === 'AGUARDANDO PARECER JURÍDICO' || s === 'ACOMPANHAMENTO DA SITUAÇÃO') return 'st-acompanhamento';
                return 'st-outro';
            }

            function classeGravidade(gravidade) {
                var g = String(gravidade || '').trim().toUpperCase();
                if (g === 'BAIXA') return 'gr-baixa';
                if (g === 'ALTA') return 'gr-alta';
                if (g === 'CRÍTICA' || g === 'CRITICA') return 'gr-critica';
                return 'gr-media';
            }

            function fotoPadraoPorSexo(sexo) {
                var sx = String(sexo || '').trim().toUpperCase();
                if (sx === 'F' || sx === 'FEMININO' || sx === 'FEM') {
                    return '/prisma/uploads/alunos/imgSemFeminino.jpg';
                }
                return '/prisma/uploads/alunos/imgSemMasculino.jpg';
            }

            function atualizarTotaisTopo(registros) {
                var totalOcorrs = registros.length;
                var totalAnds   = registros.reduce(function (acc, r) {
                    return acc + (parseInt(r.qtd_andamentos, 10) || 0);
                }, 0);
                if (totalTxt) totalTxt.textContent = totalOcorrs + ' registro(s)';
                if (totalAndamentosTxt) totalAndamentosTxt.textContent = totalAnds + ' andamento(s)';
            }

            function posicionarTooltip(el) {
                var rect = el.getBoundingClientRect();
                var x = Math.min(window.innerWidth - 110, Math.max(110, rect.left + rect.width / 2));
                var y = Math.max(36, rect.top - 8);
                el.style.setProperty('--tip-x', x + 'px');
                el.style.setProperty('--tip-y', y + 'px');
            }

            function atualizarEstadosCorpoModal() {
                var algumAberto = document.querySelector('.jur-modal-backdrop.open');
                document.body.classList.toggle('modal-aberto', Boolean(algumAberto));
            }

            function agoraFormatadoBr() {
                var d = new Date();
                var p = function (n) { return String(n).padStart(2, '0'); };
                return p(d.getDate()) + '/' + p(d.getMonth() + 1) + '/' + d.getFullYear()
                    + ' ' + p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds());
            }

            function iniciarRelogioDigitacao() {
                if (!campoDtDig) return;
                campoDtDig.value = agoraFormatadoBr();
                clearInterval(relogioDig);
                relogioDig = setInterval(function () {
                    campoDtDig.value = agoraFormatadoBr();
                }, 1000);
            }

            function abrirModalAndamento(cardEl) {
                if (!cardEl || !modalBackdrop) return;
                var d = cardEl.dataset || {};
                cardAtivo = cardEl;

                var elId = modalBackdrop.querySelector('#res-id');
                var elCod = modalBackdrop.querySelector('#res-codigo');
                var elGravTipo = modalBackdrop.querySelector('#res-grav-tipo');
                var elNome = modalBackdrop.querySelector('#res-nome');

                if (elId) elId.textContent = '#' + (d.id || '');
                if (elCod) elCod.textContent = d.codigo || '—';
                if (elGravTipo) elGravTipo.textContent = (d.gravidade || '—') + ' • ' + (d.tipo || '—');
                if (elNome) elNome.textContent = d.nome || '—';

                if (formAndamento) formAndamento.reset();
                if (campoOcorId) campoOcorId.value = d.id || '';
                if (campoStAnt) campoStAnt.value = String(d.status || '').toUpperCase();
                definirStatusAtualDropdown(d.status);
                iniciarRelogioDigitacao();

                modalBackdrop.classList.add('open');
                modalBackdrop.setAttribute('aria-hidden', 'false');
                atualizarEstadosCorpoModal();
                setTimeout(function () {
                    if (campoComent) campoComent.focus();
                }, 40);
            }

            function fecharModalAndamento() {
                clearInterval(relogioDig);
                if (modalBackdrop) {
                    modalBackdrop.classList.remove('open');
                    modalBackdrop.setAttribute('aria-hidden', 'true');
                }
                atualizarEstadosCorpoModal();
                if (formAndamento) formAndamento.reset();
                cardAtivo = null;
            }

            function fecharModalTimeline() {
                if (modalTimeline) {
                    modalTimeline.classList.remove('open');
                    modalTimeline.setAttribute('aria-hidden', 'true');
                }
                atualizarEstadosCorpoModal();
                cardTimeline = null;
            }

            function partesDataHora(txt) {
                var p = String(txt || '').trim().split(' ');
                return { data: p[0] || '—', hora: p[1] || '—' };
            }

            function montarDadosHistorico(dados, fallbackCard) {
                var dCd   = (fallbackCard && fallbackCard.dataset) ? fallbackCard.dataset : {};
                var ocorr = (dados && dados.ocorrencia) ? dados.ocorrencia : {};
                var ands  = (dados && Array.isArray(dados.andamentos)) ? dados.andamentos : [];

                var idOcorr       = ocorr.id || dCd.id || '';
                var codigoAluno   = ocorr.aluno_codigo || dCd.codigo || '—';
                var nomeAluno     = ocorr.aluno_nome || dCd.nome || '—';
                var tipoDesc      = ocorr.tipo_descricao || dCd.tipo || 'NÃO INFORMADO';
                var gravidade     = ocorr.gravidade || dCd.gravidade || '—';
                var statusInicial = ocorr.status_inicial || dCd.status || 'ABERTURA / INVESTIGAÇÃO';
                var statusVigente = ocorr.status_vigente || dCd.status || statusInicial;
                var criadoFmt     = ocorr.created_at_fmt || dCd.criado || '—';

                var relatoAbertura = ocorr.relato_abertura
                    ? ocorr.relato_abertura
                    : ('OCORRÊNCIA REGISTRADA PARA ' + nomeAluno + ' (' + tipoDesc + ' • GRAVIDADE ' + gravidade + ').');

                var dAbertura = partesDataHora(criadoFmt);
                var eventos = [{
                    tipo: 'abertura',
                    titulo: 'Abertura da Ocorrência',
                    data: dAbertura.data,
                    hora: dAbertura.hora,
                    status_de: '',
                    status_para: statusInicial,
                    detalhes: [
                        { rotulo: 'Tipo', valor: tipoDesc },
                        { rotulo: 'Gravidade', valor: gravidade }
                    ],
                    texto: relatoAbertura,
                    rotulo: 'Relato de abertura',
                    acao: 'Protocolo',
                    autor: '#' + idOcorr
                }];

                ands.forEach(function (item, idx) {
                    var seq = item.sequencia || (idx + 1);
                    var dH  = partesDataHora(item.created_at_fmt);
                    eventos.push({
                        tipo: 'andamento',
                        titulo: 'Andamento #' + seq,
                        data: dH.data,
                        hora: dH.hora,
                        status_de: item.status_anterior || '',
                        status_para: item.status_atual || '',
                        detalhes: [
                            { rotulo: 'Registro', valor: '#' + (item.id || seq) },
                            { rotulo: 'Digitador', valor: item.digitador || 'NÃO INFORMADO' }
                        ],
                        texto: item.comentario || '',
                        rotulo: 'Comentário',
                        acao: 'Digitado por',
                        autor: item.digitador || 'NÃO INFORMADO'
                    });
                });

                return {
                    idOcorr: idOcorr,
                    codigoAluno: codigoAluno,
                    nomeAluno: nomeAluno,
                    tipoDesc: tipoDesc,
                    gravidade: gravidade,
                    statusInicial: statusInicial,
                    statusVigente: statusVigente,
                    criadoFmt: criadoFmt,
                    relatoAbertura: relatoAbertura,
                    ands: ands,
                    eventos: eventos
                };
            }

            async function buscarHistoricoOcorrencia(idOcorr) {
                var params = new URLSearchParams({
                    ajax: '1',
                    historico: '1',
                    ocorrencia: idOcorr
                });

                var resp = await fetch(ENDPOINT_ANDAMENTO + '?' + params.toString(), {
                    credentials: 'same-origin'
                });

                var texto = await resp.text();
                try {
                    return JSON.parse(texto);
                } catch (eParse) {
                    var urlAtual = new URL(window.location.href);
                    if (urlAtual.pathname.endsWith('/blank.php') && !urlAtual.searchParams.get('pagina')) {
                        urlAtual.searchParams.set('pagina', 'ocorrencias/andamento');
                    }
                    params.forEach(function (v, k) { urlAtual.searchParams.set(k, v); });
                    var resp2 = await fetch(urlAtual.toString(), { credentials: 'same-origin' });
                    return await resp2.json();
                }
            }

            function construirTimelineHtml(dados, fallbackCard) {
                var info = montarDadosHistorico(dados, fallbackCard);
                var idOcorr        = info.idOcorr;
                var codigoAluno    = info.codigoAluno;
                var nomeAluno      = info.nomeAluno;
                var tipoDesc       = info.tipoDesc;
                var statusInicial  = info.statusInicial;
                var statusVigente  = info.statusVigente;
                var criadoFmt      = info.criadoFmt;
                var relatoAbertura = info.relatoAbertura;
                var ands           = info.ands;
                var eventos        = info.eventos;

                statusVigenteImp = statusVigente;
                eventosImp = eventos;
                andamentosAtuais = ands.slice();

                if (modalTimeline) {
                    var tlId = modalTimeline.querySelector('#tl-res-id');
                    var tlCod = modalTimeline.querySelector('#tl-res-codigo');
                    var tlSt = modalTimeline.querySelector('#tl-res-status');
                    var tlNm = modalTimeline.querySelector('#tl-res-nome');
                    if (tlId) tlId.textContent = '#' + idOcorr;
                    if (tlCod) tlCod.textContent = codigoAluno;
                    if (tlSt) tlSt.textContent = statusVigente;
                    if (tlNm) tlNm.textContent = nomeAluno;
                }
                if (tlQtdPill) tlQtdPill.textContent = ands.length + ' andamento(s)';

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
                    + '    <div class="tl-comentario">' + escaparHtml(relatoAbertura) + '</div>'
                    + '    <div class="tl-rodape">'
                    + '      <span class="tl-autor"><i class="fa fa-folder-open" aria-hidden="true"></i> PROTOCOLO #' + escaparHtml(idOcorr) + ' • ' + escaparHtml(tipoDesc) + '</span>'
                    + '      <span>INÍCIO DO REGISTRO</span>'
                    + '    </div>'
                    + '  </div>'
                    + '</div>';

                var htmlAndamentos = ands.map(function (item, idx) {
                    var stAnt  = item.status_anterior || '—';
                    var stAtu  = item.status_atual || '—';
                    var seq    = item.sequencia || (idx + 1);
                    var idxImp = idx + 1;
                    var idAnd  = parseInt(item.id, 10) || 0;

                    return ''
                        + '<div class="tl-item andamento" data-andamento-id="' + idAnd + '">'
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
                        + '    <div class="tl-edit-slot"></div>'
                        + '    <div class="tl-rodape">'
                        + '      <span class="tl-autor"><i class="fa fa-user-circle" aria-hidden="true"></i> DIGITADOR: ' + escaparHtml(item.digitador || 'NÃO INFORMADO') + '</span>'
                        + '      <span class="tl-rodape-dir">'
                        + '        <span>REGISTRO #' + escaparHtml(idAnd || seq) + '</span>'
                        + '        <button type="button" class="btn-editar-andamento" data-andamento-id="' + idAnd + '" data-idx="' + idx + '" title="Alterar comentário" aria-label="Alterar comentário do andamento #' + seq + '">'
                        + '          <i class="fa fa-pencil" aria-hidden="true"></i>'
                        + '        </button>'
                        + '        <button type="button" class="btn-imprimir-andamento" data-idx="' + idxImp + '" title="Imprimir este andamento (PDF)" aria-label="Imprimir andamento #' + seq + '">'
                        + '          <i class="fa fa-print" aria-hidden="true"></i>'
                        + '        </button>'
                        + '      </span>'
                        + '    </div>'
                        + '  </div>'
                        + '</div>';
                }).join('');

                var avisoSemAndamentos = !ands.length
                    ? '<div class="tl-vazio"><i class="fa fa-info-circle"></i> Esta ocorrência possui apenas o registro inicial de abertura e ainda não recebeu andamentos. Utilize "Lançar andamento" abaixo para registrar o primeiro.</div>'
                    : '';

                return '<div class="tl-container">' + htmlAbertura + htmlAndamentos + '</div>' + avisoSemAndamentos;
            }

            function renderizarTimeline(dados, fallbackCard) {
                if (tlConteudo) tlConteudo.innerHTML = construirTimelineHtml(dados, fallbackCard);
            }

            function abrirEditorComentario(itemEl, andamentoId, idx) {
                if (!itemEl || !andamentoId) return;
                var slot = itemEl.querySelector('.tl-edit-slot');
                if (!slot) return;

                if (slot.querySelector('.tl-edit-box')) {
                    var taExistente = slot.querySelector('.tl-edit-textarea');
                    if (taExistente) taExistente.focus();
                    return;
                }

                var reg = andamentosAtuais[idx] || {};
                var textoAtual = reg.comentario || (itemEl.querySelector('.tl-comentario') ? itemEl.querySelector('.tl-comentario').textContent : '');

                slot.innerHTML = ''
                    + '<div class="tl-edit-box" style="width:100%;">'
                    + '  <textarea class="tl-edit-textarea" style="width:100%;" maxlength="4000" aria-label="Editar comentário">' + escaparHtml(textoAtual) + '</textarea>'
                    + '  <div class="tl-edit-acoes">'
                    + '    <button type="button" class="btn-prisma btn-prisma-light tl-btn-cancelar-ed">Cancelar</button>'
                    + '    <button type="button" class="btn-prisma btn-prisma-primary tl-btn-salvar-ed"><i class="fa fa-save"></i> Salvar comentário</button>'
                    + '  </div>'
                    + '</div>';

                var ta = slot.querySelector('.tl-edit-textarea');
                if (ta) {
                    ta.focus();
                    ta.setSelectionRange(ta.value.length, ta.value.length);
                }
            }

            async function salvarComentarioEditado(itemEl, andamentoId, idx) {
                if (!itemEl || !andamentoId) return;
                var slot = itemEl.querySelector('.tl-edit-slot');
                var ta = slot ? slot.querySelector('.tl-edit-textarea') : null;
                var btnSave = slot ? slot.querySelector('.tl-btn-salvar-ed') : null;
                if (!ta) return;

                var novoComentario = ta.value.trim();
                if (!novoComentario) {
                    popupJuridico({
                        icon: 'warning',
                        title: 'Comentário obrigatório',
                        text: 'Informe o comentário antes de salvar.'
                    }).then(function () { ta.focus(); });
                    return;
                }

                if (btnSave) {
                    btnSave.disabled = true;
                    btnSave.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Salvando...';
                }

                var formData = new FormData();
                formData.set('acao', 'editar_andamento');
                formData.set('andamento_id', String(andamentoId));
                formData.set('comentario', novoComentario);

                try {
                    var resp = await fetch(ENDPOINT_ANDAMENTO, {
                        method: 'POST',
                        body: formData,
                        credentials: 'same-origin'
                    });
                    var texto = await resp.text();
                    var dados = null;
                    try {
                        dados = JSON.parse(texto);
                    } catch (eJson) {
                        throw new Error(texto);
                    }

                    if (dados && (dados.status === 'success' || dados.sucesso)) {
                        var comentFinal = dados.comentario || novoComentario.toUpperCase();
                        var autorFinal  = dados.digitador || USUARIO_IMP;
                        var ocorrId     = parseInt(dados.ocorrencia_id || (cardTimeline && cardTimeline.dataset.id) || '0', 10);

                        if (andamentosAtuais[idx]) {
                            andamentosAtuais[idx].comentario = comentFinal;
                            andamentosAtuais[idx].digitador  = autorFinal;
                            if (dados.digitador_id) {
                                andamentosAtuais[idx].digitador_id = parseInt(dados.digitador_id, 10);
                            }
                        }

                        var divComent = itemEl.querySelector('.tl-comentario');
                        if (divComent) divComent.textContent = comentFinal;

                        var spanAutor = itemEl.querySelector('.tl-autor');
                        if (spanAutor) {
                            spanAutor.innerHTML = '<i class="fa fa-user-circle" aria-hidden="true"></i> DIGITADOR: ' + escaparHtml(autorFinal);
                        }

                        if (eventosImp[idx + 1]) {
                            eventosImp[idx + 1].texto = comentFinal;
                            eventosImp[idx + 1].autor = autorFinal;
                        }

                        todosRegistros = todosRegistros.map(function (r) {
                            if (parseInt(r.id, 10) === ocorrId) {
                                return Object.assign({}, r, {
                                    ultima_modificacao_fmt: dados.ultima_modificacao_fmt || r.ultima_modificacao_fmt,
                                    ultimo_usuario: autorFinal
                                });
                            }
                            return r;
                        });
                        renderizarCards(todosRegistros);

                        if (slot) slot.innerHTML = '';

                        popupJuridico({
                            icon: 'success',
                            title: 'Comentário atualizado',
                            text: dados.mensagem || 'Comentário alterado com sucesso.'
                        });
                    } else {
                        if (btnSave) {
                            btnSave.disabled = false;
                            btnSave.innerHTML = '<i class="fa fa-save"></i> Salvar comentário';
                        }
                        popupJuridico({
                            icon: 'error',
                            title: 'Não foi possível alterar',
                            text: (dados && (dados.mensagem || dados.message)) || 'Verifique os dados e tente novamente.'
                        });
                    }
                } catch (err) {
                    if (btnSave) {
                        btnSave.disabled = false;
                        btnSave.innerHTML = '<i class="fa fa-save"></i> Salvar comentário';
                    }
                    popupJuridico({
                        icon: 'error',
                        title: 'Erro de comunicação',
                        text: 'Ocorreu um erro ao salvar o comentário.'
                    });
                }
            }

            async function abrirModalTimeline(cardEl) {
                if (!cardEl || !modalTimeline) return;
                var meuSeq = ++seqTimeline;
                cardTimeline = cardEl;
                var d = cardEl.dataset || {};

                eventosImp = [];
                andamentosAtuais = [];
                statusVigenteImp = '';

                var tlId = modalTimeline.querySelector('#tl-res-id');
                var tlCod = modalTimeline.querySelector('#tl-res-codigo');
                var tlSt = modalTimeline.querySelector('#tl-res-status');
                var tlNm = modalTimeline.querySelector('#tl-res-nome');
                if (tlId) tlId.textContent = '#' + (d.id || '');
                if (tlCod) tlCod.textContent = d.codigo || '—';
                if (tlSt) tlSt.textContent = d.status || '—';
                if (tlNm) tlNm.textContent = d.nome || '—';
                if (tlQtdPill) tlQtdPill.textContent = 'Carregando...';

                if (tlConteudo) {
                    tlConteudo.innerHTML = '<div class="tl-vazio"><i class="fa fa-spinner fa-spin"></i> Carregando linha do tempo da abertura e andamentos...</div>';
                }

                modalTimeline.classList.add('open');
                modalTimeline.setAttribute('aria-hidden', 'false');
                atualizarEstadosCorpoModal();

                try {
                    var dados = await buscarHistoricoOcorrencia(d.id);
                    if (meuSeq !== seqTimeline) return;

                    if (dados && dados.sucesso) {
                        renderizarTimeline(dados, cardEl);
                    } else {
                        if (tlQtdPill) tlQtdPill.textContent = '0 andamento(s)';
                        renderizarTimeline({ ocorrencia: null, andamentos: [] }, cardEl);
                    }
                } catch (err) {
                    if (meuSeq !== seqTimeline) return;
                    if (tlQtdPill) tlQtdPill.textContent = '0 andamento(s)';
                    renderizarTimeline({ ocorrencia: null, andamentos: [] }, cardEl);
                }
            }

            function escHtml(s) {
                var map = {
                    '&': '\u0026amp;',
                    '<': '\u0026lt;',
                    '>': '\u0026gt;',
                    '"': '\u0026quot;',
                    "'": '\u0026#39;'
                };
                return String(s == null ? '' : s).replace(/[&<>"']/g, function (ch) { return map[ch]; });
            }

            var CSS_IMP = ''
                + ':root { --navy: #12355f; --navy-2: #1d4b82; --ice: #eaf1fb; --sky: #d1eaf9; --line: #d3deee; --muted: #5d6f8c; --swoosh: #4d77b0; }'
                + '* { box-sizing: border-box; margin: 0; padding: 0; }'
                + '@page { size: A4; margin: 12mm; }'
                + 'html, body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }'
                + 'body { font-family: "Plus Jakarta Sans", system-ui, sans-serif; color: var(--navy); font-size: 11px; line-height: 1.5; }'
                + '.cab { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; border-radius: 14px; background: var(--navy); color: #fff; }'
                + '.logo { display: flex; align-items: center; gap: 10px; font-weight: 800; font-size: 15px; }'
                + '.mark { width: 34px; height: 34px; border-radius: 10px; background: #fff; display: grid; place-items: center; color: var(--navy); font-size: 15px; }'
                + '.emit { text-align: right; font-size: 9px; color: #d6e2f5; line-height: 1.4; }'
                + '.titulo { margin: 14px 0 10px; }'
                + '.titulo h1 { font-size: 18px; font-weight: 800; letter-spacing: -.01em; }'
                + '.titulo p { margin-top: 2px; color: var(--muted); font-size: 10.5px; font-weight: 600; }'
                + '.resumo { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px 12px; padding: 10px 12px; margin-bottom: 14px; border-radius: 12px; background: var(--ice); border: 1px solid var(--line); }'
                + '.resumo span, .det span { display: block; font-size: 7.5px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }'
                + '.resumo b, .det b { font-size: 10.5px; text-transform: uppercase; word-break: break-word; }'
                + '.resumo .dois { grid-column: span 2; }'
                + '.bloco { border: 1px solid var(--line); border-left: 4px solid var(--swoosh); border-radius: 12px; padding: 10px 12px; margin-bottom: 10px; break-inside: avoid; page-break-inside: avoid; }'
                + '.bloco.abertura { border-left-color: var(--navy); }'
                + '.bloco h3 { font-size: 12px; font-weight: 800; }'
                + '.bloco .q { font-size: 9.5px; font-weight: 600; color: var(--muted); font-variant-numeric: tabular-nums; }'
                + '.st { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-top: 7px; }'
                + '.chip { padding: 2px 8px; border-radius: 999px; font-size: 8.5px; font-weight: 700; letter-spacing: .03em; background: var(--ice); color: var(--muted); border: 1px solid var(--line); }'
                + '.chip.novo { background: var(--sky); color: var(--navy); border-color: #a9cdea; }'
                + '.seta { color: var(--swoosh); font-weight: 800; font-size: 10px; }'
                + '.det { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px 12px; margin-top: 8px; padding: 8px 10px; border-radius: 10px; background: var(--ice); }'
                + '.rot { margin-top: 8px; font-size: 7.5px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }'
                + '.texto { margin-top: 2px; padding-left: 8px; border-left: 3px solid var(--sky); font-size: 10.5px; line-height: 1.55; white-space: pre-wrap; word-break: break-word; }'
                + '.autor { margin-top: 8px; padding-top: 6px; border-top: 1px solid var(--ice); font-size: 9.5px; color: var(--muted); }'
                + '.autor b { color: var(--navy); }'
                + '.ass { display: grid; grid-template-columns: 1fr 1fr; gap: 32px; margin-top: 34px; break-inside: avoid; page-break-inside: avoid; }'
                + '.ass .espaco { height: 62px; border-bottom: 1.5px solid var(--navy); }'
                + '.ass .papel { margin-top: 5px; font-size: 10.5px; font-weight: 800; letter-spacing: .03em; text-transform: uppercase; }'
                + '.ass .campo { display: flex; align-items: flex-end; gap: 6px; margin-top: 12px; font-size: 9px; color: var(--muted); }'
                + '.ass .campo i { flex: 1; height: 12px; border-bottom: 1px solid var(--muted); }'
                + '.rodape { margin-top: 20px; text-align: center; font-size: 8.5px; color: var(--muted); }';

            function blocoImp(ev) {
                var h = '<section class="bloco' + (ev.tipo === 'abertura' ? ' abertura' : '') + '">';
                h += '<h3>' + escHtml(ev.titulo) + '</h3>';
                h += '<div class="q">' + escHtml(ev.data) + ' às ' + escHtml(ev.hora) + '</div>';
                if (ev.status_para || ev.status_de) {
                    h += '<div class="st">';
                    if (ev.status_de) h += '<span class="chip">' + escHtml(ev.status_de) + '</span><span class="seta">→</span>';
                    if (ev.status_para) h += '<span class="chip novo">' + escHtml(ev.status_para) + '</span>';
                    h += '</div>';
                }
                if (ev.detalhes && ev.detalhes.length) {
                    h += '<div class="det">' + ev.detalhes.map(function (x) {
                        return '<div><span>' + escHtml(x.rotulo) + '</span><b>' + escHtml(x.valor || '—') + '</b></div>';
                    }).join('') + '</div>';
                }
                if (ev.texto) h += '<div class="rot">' + escHtml(ev.rotulo) + '</div><p class="texto">' + escHtml(ev.texto) + '</p>';
                h += '<div class="autor">' + escHtml(ev.acao) + ' <b>' + escHtml(ev.autor) + '</b></div>';
                return h + '</section>';
            }

            function imprimirEventosComResumo(lista, subtitulo, resumo) {
                if (!lista.length) return;
                var campo = function (rot) { return '<div class="campo">' + rot + ' <i></i></div>'; };
                var html = '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8">'
                    + '<title>Andamento — Protocolo ' + escHtml(resumo.id) + '</title>'
                    + '<link rel="stylesheet" href="[https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css](https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css)">'
                    + '<link href="[https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap](https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap)" rel="stylesheet">'
                    + '<style>' + CSS_IMP + '</style></head><body>'
                    + '<header class="cab"><div class="logo"><div class="mark"><i class="fa-solid fa-scale-balanced"></i></div><span>Jurídico CSSG</span></div>'
                    + '<div class="emit">Emitido em ' + escHtml(agoraFormatadoBr()) + '<br>por ' + escHtml(USUARIO_IMP) + '</div></header>'
                    + '<div class="titulo"><h1>Andamento de Processo</h1><p>' + escHtml(subtitulo) + '</p></div>'
                    + '<div class="resumo">'
                    + '<div><span>Protocolo</span><b>' + escHtml(resumo.id) + '</b></div>'
                    + '<div><span>Código</span><b>' + escHtml(resumo.codigo) + '</b></div>'
                    + '<div><span>Gravidade</span><b>' + escHtml(resumo.gravidade) + '</b></div>'
                    + '<div><span>Data e hora do fato</span><b>' + escHtml(resumo.criado) + '</b></div>'
                    + '<div class="dois"><span>Aluno</span><b>' + escHtml(resumo.nome) + '</b></div>'
                    + '<div class="dois"><span>Status atual</span><b>' + escHtml(resumo.status) + '</b></div>'
                    + '</div>'
                    + lista.map(blocoImp).join('')
                    + '<div class="ass">'
                    + '<div><div class="espaco"></div><div class="papel">Representante da escola</div>' + campo('Nome:') + campo('Cargo:') + campo('Data:') + '</div>'
                    + '<div><div class="espaco"></div><div class="papel">Pessoa que compareceu</div>' + campo('Nome:') + campo('Documento:') + campo('Data:') + '</div>'
                    + '</div>'
                    + '<div class="rodape">© 2026 Tecnologia da Informação CSSG. Todos os direitos reservados.</div>'
                    + '</body></html>';

                var antigo = document.getElementById('frame-impressao');
                if (antigo) antigo.remove();
                var fr = document.createElement('iframe');
                fr.id = 'frame-impressao';
                fr.setAttribute('aria-hidden', 'true');
                fr.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden;';
                var impresso = false;
                var imprimir = function () {
                    if (impresso) return;
                    impresso = true;
                    try {
                        fr.contentWindow.focus();
                        fr.contentWindow.print();
                    } catch (err) {
                        popupJuridico({ icon: 'error', title: 'Erro', text: 'Não foi possível abrir a impressão.' });
                    }
                };
                fr.onload = function () {
                    var w = fr.contentWindow;
                    var prontas = (w && w.document && w.document.fonts && w.document.fonts.ready) ? w.document.fonts.ready : Promise.resolve();
                    prontas.then(imprimir, imprimir);
                };
                fr.srcdoc = html;
                document.body.appendChild(fr);
                setTimeout(imprimir, 4000);
            }

            function imprimirEventos(lista, subtitulo) {
                var d = cardTimeline ? cardTimeline.dataset : {};
                imprimirEventosComResumo(lista, subtitulo, {
                    id: d.id || '',
                    codigo: d.codigo || '',
                    gravidade: d.gravidade || '',
                    criado: d.criado || '',
                    nome: d.nome || '',
                    status: statusVigenteImp || d.status || ''
                });
            }

            async function imprimirHistoricoCompletoDoCard(cardEl, btnEl) {
                if (!cardEl || !cardEl.dataset || !cardEl.dataset.id) return;
                var d = cardEl.dataset;
                var iconeOriginal = btnEl ? btnEl.innerHTML : '';

                if (btnEl) {
                    btnEl.disabled = true;
                    btnEl.innerHTML = '<i class="fa fa-spinner fa-spin" aria-hidden="true"></i>';
                }

                var restaurarBotao = function () {
                    if (btnEl) {
                        btnEl.disabled = false;
                        btnEl.innerHTML = iconeOriginal;
                    }
                };

                try {
                    var dados = null;
                    try {
                        dados = await buscarHistoricoOcorrencia(d.id);
                    } catch (eFetch) {
                        dados = null;
                    }

                    var info = montarDadosHistorico(
                        (dados && dados.sucesso) ? dados : { ocorrencia: null, andamentos: [] },
                        cardEl
                    );
                    var n = info.ands.length;

                    restaurarBotao();
                    imprimirEventosComResumo(
                        info.eventos,
                        'Histórico completo — abertura e ' + n + (n === 1 ? ' andamento' : ' andamentos'),
                        {
                            id: info.idOcorr || d.id || '',
                            codigo: info.codigoAluno || d.codigo || '',
                            gravidade: info.gravidade || d.gravidade || '',
                            criado: info.criadoFmt || d.criado || '',
                            nome: info.nomeAluno || d.nome || '',
                            status: info.statusVigente || d.status || ''
                        }
                    );
                } catch (err) {
                    restaurarBotao();
                    popupJuridico({
                        icon: 'error',
                        title: 'Erro ao imprimir',
                        text: 'Não foi possível carregar os dados para impressão.'
                    });
                }
            }

            function atualizarUrlRota(alunoVal, statusVal, paginaVal) {
                try {
                    var url = new URL(window.location.href);
                    if (url.pathname.endsWith('/blank.php') && !url.searchParams.get('pagina')) {
                        url.searchParams.set('pagina', 'ocorrencias/andamento');
                    }
                    if (alunoVal !== '') {
                        url.searchParams.set('aluno', alunoVal);
                    } else {
                        url.searchParams.delete('aluno');
                    }
                    if (statusVal !== '') {
                        url.searchParams.set('status', statusVal);
                    } else {
                        url.searchParams.delete('status');
                    }
                    if (paginaVal > 1) {
                        url.searchParams.set('pagina_num', String(paginaVal));
                    } else {
                        url.searchParams.delete('pagina_num');
                    }
                    window.history.replaceState({}, '', url.toString());
                } catch (e) {
                }
            }

            function renderizarPaginacao(total) {
                if (!total || !paginacaoCont) {
                    if (paginacaoCont) paginacaoCont.innerHTML = '';
                    return;
                }

                var totalPaginas = Math.max(1, Math.ceil(total / porPagina));
                if (paginaCorrente > totalPaginas) {
                    paginaCorrente = totalPaginas;
                }

                var inicio = (paginaCorrente - 1) * porPagina + 1;
                var fim    = Math.min(total, paginaCorrente * porPagina);

                var botoesPaginas = '';
                for (var p = 1; p <= totalPaginas; p++) {
                    botoesPaginas += ''
                        + '<li class="' + (p === paginaCorrente ? 'active' : '') + '">'
                        + '  <button type="button" data-pagina="' + p + '">' + p + '</button>'
                        + '</li>';
                }

                paginacaoCont.innerHTML = ''
                    + '<div class="paginacao-container">'
                    + '  <div class="paginacao-info">Exibindo <strong>' + inicio + '–' + fim + '</strong> de <strong>' + total + '</strong> ocorrência(s) · Página <strong>' + paginaCorrente + '</strong> de <strong>' + totalPaginas + '</strong></div>'
                    + (totalPaginas > 1
                        ? '<ul class="pagination-azul">'
                            + '<li class="' + (paginaCorrente <= 1 ? 'disabled' : '') + '"><button type="button" data-pagina="' + Math.max(1, paginaCorrente - 1) + '" ' + (paginaCorrente <= 1 ? 'disabled' : '') + '><i class="fa fa-chevron-left"></i> Anterior</button></li>'
                            + botoesPaginas
                            + '<li class="' + (paginaCorrente >= totalPaginas ? 'disabled' : '') + '"><button type="button" data-pagina="' + Math.min(totalPaginas, paginaCorrente + 1) + '" ' + (paginaCorrente >= totalPaginas ? 'disabled' : '') + '>Próxima <i class="fa fa-chevron-right"></i></button></li>'
                        + '</ul>'
                        : '')
                    + '</div>';
            }

            function renderizarCards(registros) {
                atualizarTotaisTopo(registros);

                if (!registros.length) {
                    if (gridContainer) {
                        gridContainer.innerHTML = '<div class="estado-vazio"><i class="fa fa-folder-open-o"></i> Nenhuma ocorrência jurídica encontrada para os filtros informados.</div>';
                    }
                    if (paginacaoCont) paginacaoCont.innerHTML = '';
                    return;
                }

                var totalPaginas = Math.max(1, Math.ceil(registros.length / porPagina));
                if (paginaCorrente > totalPaginas) {
                    paginaCorrente = totalPaginas;
                }

                var offset = (paginaCorrente - 1) * porPagina;
                var fatia  = registros.slice(offset, offset + porPagina);

                var cardsHtml = fatia.map(function (reg) {
                    var id        = escaparHtml(reg.id);
                    var codigo    = escaparHtml(reg.aluno_codigo || '—');
                    var nome      = escaparHtml(reg.aluno_nome || '—');
                    var tipo      = escaparHtml(reg.tipo_descricao || 'NÃO INFORMADO');
                    var gravRaw   = String(reg.gravidade || '').trim().toUpperCase();
                    var grav      = escaparHtml(gravRaw !== '' ? gravRaw : 'NÃO INFORMADA');
                    var status    = escaparHtml(String(reg.status || '').trim() !== '' ? reg.status : 'NÃO INFORMADO');
                    var criado    = escaparHtml(reg.created_at_fmt || '—');
                    var modif     = escaparHtml(reg.ultima_modificacao_fmt || '—');
                    var usuario   = escaparHtml(reg.ultimo_usuario || '—');
                    var qtd       = parseInt(reg.qtd_andamentos, 10) || 0;
                    var padrao    = fotoPadraoPorSexo(reg.aluno_sexo);
                    var fotoSrc   = escaparHtml(reg.foto_url || padrao);
                    var padraoEsc = escaparHtml(padrao);

                    return ''
                        + '<article class="jur-ocorrencia-card" data-id="' + id + '" data-codigo="' + codigo + '" data-nome="' + nome + '" data-tipo="' + tipo + '" data-gravidade="' + escaparHtml(reg.gravidade) + '" data-status="' + status + '" data-criado="' + criado + '" data-andamentos="' + qtd + '">'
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
                        + '      </div>'
                        + '    </div>'
                        + '    <div class="jur-oc-badges">'
                        + '      <span class="badge-pill ' + classeStatus(reg.status) + ' card-status-badge" title="Status"><i class="fa fa-info-circle"></i> ' + status + '</span>'
                        + '      <div class="jur-oc-acoes-card">'
                        + '        <span class="qtd-pill ' + (qtd > 0 ? 'tem' : '') + '" title="Quantidade de andamentos">' + qtd + '</span>'
                        + '        <button type="button" class="btn-icone-acao btn-icone-visualizar btn-visualizar-andamentos" data-tooltip="Visualizar andamentos" aria-label="Visualizar andamentos"><i class="fa fa-desktop" aria-hidden="true"></i></button>'
                        + '        <button type="button" class="btn-icone-acao btn-icone-imprimir-card btn-imprimir-card" data-tooltip="Imprimir abertura e andamentos" aria-label="Imprimir abertura e andamentos"><i class="fa fa-print" aria-hidden="true"></i></button>'
                        + '      </div>'
                        + '    </div>'
                        + '    <div class="jur-oc-datas">'
                        + '      <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-calendar-plus-o"></i> Criação:</span><span class="jur-oc-data-val">' + criado + '</span></div>'
                        + '      <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-clock-o"></i> Modificação:</span><span class="jur-oc-data-val">' + modif + '</span></div>'
                        + '      <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-user-o"></i> Último usuário:</span><span class="jur-oc-usuario-val">' + usuario + '</span></div>'
                        + '    </div>'
                        + '  </div>'
                        + '</article>';
                }).join('');

                if (gridContainer) {
                    gridContainer.innerHTML = '<div class="jur-cards-grid">' + cardsHtml + '</div>';
                }
                renderizarPaginacao(registros.length);
            }

            function irParaPagina(novaPagina) {
                var totalPaginas = Math.max(1, Math.ceil(todosRegistros.length / porPagina));
                var p = Math.min(totalPaginas, Math.max(1, parseInt(novaPagina, 10) || 1));
                paginaCorrente = p;
                var alunoVal  = inputAluno ? inputAluno.value.trim() : '';
                var statusVal = selectStatus ? selectStatus.value.trim() : '';
                atualizarUrlRota(alunoVal, statusVal, paginaCorrente);
                renderizarCards(todosRegistros);
            }

            async function consultarLista(resetarPagina) {
                if (resetarPagina !== false) {
                    paginaCorrente = 1;
                }
                var meuSeq    = ++seqReq;
                var alunoVal  = inputAluno ? inputAluno.value.trim() : '';
                var statusVal = selectStatus ? selectStatus.value.trim() : '';

                atualizarUrlRota(alunoVal, statusVal, paginaCorrente);

                var params = new URLSearchParams();
                params.set('ajax', '1');
                if (alunoVal !== '') params.set('aluno', alunoVal);
                if (statusVal !== '') params.set('status', statusVal);

                try {
                    var resp = await fetch(ENDPOINT_ANDAMENTO + '?' + params.toString(), {
                        credentials: 'same-origin'
                    });

                    if (!resp.ok) {
                        var urlAtual = new URL(window.location.href);
                        if (urlAtual.pathname.endsWith('/blank.php') && !urlAtual.searchParams.get('pagina')) {
                            urlAtual.searchParams.set('pagina', 'ocorrencias/andamento');
                        }
                        params.forEach(function (v, k) { urlAtual.searchParams.set(k, v); });
                        resp = await fetch(urlAtual.toString(), { credentials: 'same-origin' });
                    }

                    var dados = await resp.json();
                    if (meuSeq !== seqReq) return;

                    if (dados && dados.sucesso && Array.isArray(dados.registros)) {
                        todosRegistros = dados.registros;
                        renderizarCards(todosRegistros);
                    } else {
                        todosRegistros = [];
                        if (paginacaoCont) paginacaoCont.innerHTML = '';
                        if (gridContainer) {
                            gridContainer.innerHTML = '<div class="estado-vazio"><i class="fa fa-exclamation-triangle"></i> ' + escaparHtml((dados && dados.mensagem) || 'Não foi possível carregar os registros.') + '</div>';
                        }
                    }
                } catch (err) {
                    if (meuSeq !== seqReq) return;
                    todosRegistros = [];
                    if (paginacaoCont) paginacaoCont.innerHTML = '';
                    if (gridContainer) {
                        gridContainer.innerHTML = '<div class="estado-vazio"><i class="fa fa-exclamation-triangle"></i> Erro de comunicação ao filtrar ocorrências.</div>';
                    }
                }
            }

            function onSubmitFiltros(event) {
                if (event) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                clearTimeout(timerFiltro);
                consultarLista(true);
                return false;
            }

            function onLimparFiltros() {
                if (inputAluno) inputAluno.value = '';
                if (selectStatus) selectStatus.value = '';
                consultarLista(true);
                if (inputAluno) inputAluno.focus();
            }

            async function onSalvarAndamento(event) {
                if (event) {
                    event.preventDefault();
                    event.stopPropagation();
                }

                if (!campoOcorId || !campoOcorId.value.trim()) {
                    popupJuridico({
                        icon: 'warning',
                        title: 'Ocorrência não selecionada',
                        text: 'Selecione uma ocorrência válida na listagem.'
                    });
                    return false;
                }

                var statusEscolhido = selectStAtu ? String(selectStAtu.value || '').trim().toUpperCase() : '';
                if (!statusEscolhido || STATUS_ATUAL_OPCOES.indexOf(statusEscolhido) === -1) {
                    popupJuridico({
                        icon: 'warning',
                        title: 'Status atual obrigatório',
                        text: 'Selecione EM ANDAMENTO ou AGUARDANDO PARECER JURÍDICO antes de gravar.'
                    }).then(function () { if (selectStAtu) selectStAtu.focus(); });
                    return false;
                }

                if (!campoComent || !campoComent.value.trim()) {
                    popupJuridico({
                        icon: 'warning',
                        title: 'Comentário obrigatório',
                        text: 'Preencha o comentário do andamento antes de gravar.'
                    }).then(function () { if (campoComent) campoComent.focus(); });
                    return false;
                }

                if (btnSalvar) btnSalvar.disabled = true;
                if (btnSalvarTxt) btnSalvarTxt.textContent = 'Gravando...';

                var restaurar = function () {
                    if (btnSalvar) btnSalvar.disabled = false;
                    if (btnSalvarTxt) btnSalvarTxt.textContent = 'Gravar Andamento';
                };

                var formData = new FormData(formAndamento);
                formData.set('status_anterior', campoStAnt ? campoStAnt.value : '');
                formData.set('status_atual', statusEscolhido);

                try {
                    var resp = await fetch(ENDPOINT_ANDAMENTO, {
                        method: 'POST',
                        body: formData,
                        credentials: 'same-origin'
                    });
                    var texto = await resp.text();
                    var dados = null;
                    try {
                        dados = JSON.parse(texto);
                    } catch (eJson) {
                        throw new Error(texto);
                    }

                    restaurar();

                    if (dados && (dados.status === 'success' || dados.sucesso)) {
                        var novoStatus = String(dados.status_atual || statusEscolhido).toUpperCase();
                        var idAlterado = parseInt(campoOcorId.value, 10) || 0;

                        todosRegistros = todosRegistros.map(function (item) {
                            if (parseInt(item.id, 10) === idAlterado) {
                                var novaQtd = (parseInt(item.qtd_andamentos, 10) || 0) + 1;
                                return Object.assign({}, item, {
                                    status: novoStatus,
                                    qtd_andamentos: novaQtd,
                                    ultima_modificacao_fmt: dados.created_at_fmt || item.ultima_modificacao_fmt,
                                    ultimo_usuario: USUARIO_IMP || item.ultimo_usuario
                                });
                            }
                            return item;
                        });

                        renderizarCards(todosRegistros);
                        fecharModalAndamento();

                        popupJuridico({
                            icon: 'success',
                            title: 'Andamento registrado',
                            text: dados.mensagem || ('Andamento #' + dados.id + ' gravado com sucesso.')
                        });
                    } else {
                        popupJuridico({
                            icon: 'error',
                            title: 'Não foi possível gravar',
                            text: (dados && (dados.mensagem || dados.message)) || 'Verifique os dados e tente novamente.'
                        });
                    }
                } catch (err) {
                    restaurar();
                    popupJuridico({
                        icon: 'error',
                        title: 'Erro de comunicação',
                        text: 'Ocorreu um erro ao comunicar com o servidor.'
                    });
                }

                return false;
            }

            function onRootClick(e) {
                var target = e.target;
                var btnPag = target && target.closest ? target.closest('#paginacao-ocorrencias button[data-pagina], .paginacao-container button[data-pagina]') : null;
                if (btnPag && !btnPag.disabled) {
                    e.preventDefault();
                    e.stopPropagation();
                    irParaPagina(btnPag.getAttribute('data-pagina'));
                    return;
                }

                var btnVis = target && target.closest ? target.closest('.btn-visualizar-andamentos') : null;
                if (btnVis) {
                    e.preventDefault();
                    e.stopPropagation();
                    var cardVis = btnVis.closest('.jur-ocorrencia-card');
                    if (cardVis) abrirModalTimeline(cardVis);
                    return;
                }

                var btnImp = target && target.closest ? target.closest('.btn-imprimir-card') : null;
                if (btnImp) {
                    e.preventDefault();
                    e.stopPropagation();
                    var cardImp = btnImp.closest('.jur-ocorrencia-card');
                    if (cardImp) imprimirHistoricoCompletoDoCard(cardImp, btnImp);
                    return;
                }

                var cardClicado = target && target.closest ? target.closest('.jur-ocorrencia-card') : null;
                if (cardClicado) {
                    abrirModalAndamento(cardClicado);
                }
            }

            function onInputAluno() {
                clearTimeout(timerFiltro);
                timerFiltro = setTimeout(function () { consultarLista(true); }, 260);
            }

            function onChangeStatus() {
                clearTimeout(timerFiltro);
                consultarLista(true);
            }

            function onDocMouseOver(e) {
                var btn = e.target && e.target.closest ? e.target.closest('#jurAndamentoRoot .btn-icone-acao') : null;
                if (btn) posicionarTooltip(btn);
            }

            function onDocFocusIn(e) {
                var btn = e.target && e.target.closest ? e.target.closest('#jurAndamentoRoot .btn-icone-acao') : null;
                if (btn) posicionarTooltip(btn);
            }

            function onTlClick(e) {
                var target = e.target;

                var btnEditar = target && target.closest ? target.closest('.btn-editar-andamento') : null;
                if (btnEditar) {
                    var itemEd = btnEditar.closest('.tl-item.andamento');
                    var idAnd  = parseInt(btnEditar.dataset.andamentoId || '0', 10) || 0;
                    var idxEd  = parseInt(btnEditar.dataset.idx || '0', 10) || 0;
                    abrirEditorComentario(itemEd, idAnd, idxEd);
                    return;
                }

                var btnCancelarEd = target && target.closest ? target.closest('.tl-btn-cancelar-ed') : null;
                if (btnCancelarEd) {
                    var slotCanc = btnCancelarEd.closest('.tl-edit-slot');
                    if (slotCanc) slotCanc.innerHTML = '';
                    return;
                }

                var btnSalvarEd = target && target.closest ? target.closest('.tl-btn-salvar-ed') : null;
                if (btnSalvarEd) {
                    var itemSal = btnSalvarEd.closest('.tl-item.andamento');
                    var idSal   = itemSal ? (parseInt(itemSal.dataset.andamentoId || '0', 10) || 0) : 0;
                    var btnRef  = itemSal ? itemSal.querySelector('.btn-editar-andamento') : null;
                    var idxSal  = btnRef ? (parseInt(btnRef.dataset.idx || '0', 10) || 0) : 0;
                    salvarComentarioEditado(itemSal, idSal, idxSal);
                    return;
                }

                var btnImp = target && target.closest ? target.closest('.btn-imprimir-andamento') : null;
                if (!btnImp) return;
                var idx = parseInt(btnImp.dataset.idx, 10);
                var ev = eventosImp[idx];
                if (ev) {
                    imprimirEventos([ev], ev.titulo + ' — Protocolo #' + (cardTimeline ? cardTimeline.dataset.id : ''));
                }
            }

            function onImpHistClick() {
                if (!eventosImp.length) {
                    popupJuridico({
                        icon: 'info',
                        title: 'Nada para imprimir',
                        text: 'Aguarde o carregamento do histórico.'
                    });
                    return;
                }
                var n = eventosImp.filter(function (x) { return x.tipo === 'andamento'; }).length;
                imprimirEventos(eventosImp, 'Histórico completo — abertura e ' + n + (n === 1 ? ' andamento' : ' andamentos'));
            }

            function onLancarTlClick() {
                var cardAlvo = cardTimeline;
                fecharModalTimeline();
                if (cardAlvo && cardAlvo.dataset && cardAlvo.dataset.id) {
                    abrirModalAndamento(cardAlvo);
                }
            }

            function onBackdropClick(e) {
                if (e.target === modalBackdrop) fecharModalAndamento();
            }

            function onTimelineBackdropClick(e) {
                if (e.target === modalTimeline) fecharModalTimeline();
            }

            function onKeyDown(e) {
                if (e.key === 'Escape' && (typeof Swal === 'undefined' || !Swal.isVisible())) {
                    if (modalBackdrop && modalBackdrop.classList.contains('open')) {
                        fecharModalAndamento();
                    } else if (modalTimeline && modalTimeline.classList.contains('open')) {
                        fecharModalTimeline();
                    }
                }
            }

            root.addEventListener('click', onRootClick);
            if (formFiltros) formFiltros.addEventListener('submit', onSubmitFiltros);
            if (inputAluno) inputAluno.addEventListener('input', onInputAluno);
            if (selectStatus) selectStatus.addEventListener('change', onChangeStatus);
            if (btnLimparFiltros) btnLimparFiltros.addEventListener('click', onLimparFiltros);
            if (formAndamento) formAndamento.addEventListener('submit', onSalvarAndamento);

            document.addEventListener('mouseover', onDocMouseOver);
            document.addEventListener('focusin', onDocFocusIn);
            document.addEventListener('keydown', onKeyDown);

            if (tlConteudo) tlConteudo.addEventListener('click', onTlClick);

            var btnImpHist = modalTimeline ? modalTimeline.querySelector('#btn-imprimir-historico') : document.getElementById('btn-imprimir-historico');
            if (btnImpHist) btnImpHist.addEventListener('click', onImpHistClick);

            var btnFecharModal = modalBackdrop ? modalBackdrop.querySelector('#btn-fechar-modal') : document.getElementById('btn-fechar-modal');
            if (btnFecharModal) btnFecharModal.addEventListener('click', fecharModalAndamento);

            var btnCancelarModal = modalBackdrop ? modalBackdrop.querySelector('#btn-cancelar-modal') : document.getElementById('btn-cancelar-modal');
            if (btnCancelarModal) btnCancelarModal.addEventListener('click', fecharModalAndamento);

            var btnFecharTl = modalTimeline ? modalTimeline.querySelector('#btn-fechar-timeline') : document.getElementById('btn-fechar-timeline');
            if (btnFecharTl) btnFecharTl.addEventListener('click', fecharModalTimeline);

            var btnFecharTlRodape = modalTimeline ? modalTimeline.querySelector('#btn-fechar-timeline-rodape') : document.getElementById('btn-fechar-timeline-rodape');
            if (btnFecharTlRodape) btnFecharTlRodape.addEventListener('click', fecharModalTimeline);

            var btnLancarTl = modalTimeline ? modalTimeline.querySelector('#btn-lancar-da-timeline') : document.getElementById('btn-lancar-da-timeline');
            if (btnLancarTl) btnLancarTl.addEventListener('click', onLancarTlClick);

            if (modalBackdrop) modalBackdrop.addEventListener('click', onBackdropClick);
            if (modalTimeline) modalTimeline.addEventListener('click', onTimelineBackdropClick);

            window.__jurAndamentoCleanup = function () {
                clearTimeout(timerFiltro);
                clearInterval(relogioDig);
                if (root && root.dataset) delete root.dataset.jurInicializado;
                if (root) root.removeEventListener('click', onRootClick);
                if (formFiltros) formFiltros.removeEventListener('submit', onSubmitFiltros);
                if (inputAluno) inputAluno.removeEventListener('input', onInputAluno);
                if (selectStatus) selectStatus.removeEventListener('change', onChangeStatus);
                if (btnLimparFiltros) btnLimparFiltros.removeEventListener('click', onLimparFiltros);
                if (formAndamento) formAndamento.removeEventListener('submit', onSalvarAndamento);
                document.removeEventListener('mouseover', onDocMouseOver);
                document.removeEventListener('focusin', onDocFocusIn);
                document.removeEventListener('keydown', onKeyDown);
                if (tlConteudo) tlConteudo.removeEventListener('click', onTlClick);
                if (btnImpHist) btnImpHist.removeEventListener('click', onImpHistClick);
                if (btnFecharModal) btnFecharModal.removeEventListener('click', fecharModalAndamento);
                if (btnCancelarModal) btnCancelarModal.removeEventListener('click', fecharModalAndamento);
                if (btnFecharTl) btnFecharTl.removeEventListener('click', fecharModalTimeline);
                if (btnFecharTlRodape) btnFecharTlRodape.removeEventListener('click', fecharModalTimeline);
                if (btnLancarTl) btnLancarTl.removeEventListener('click', onLancarTlClick);
                if (modalBackdrop) modalBackdrop.removeEventListener('click', onBackdropClick);
                if (modalTimeline) modalTimeline.removeEventListener('click', onTimelineBackdropClick);
                if (modalBackdrop && modalBackdrop.parentElement === document.body) modalBackdrop.remove();
                if (modalTimeline && modalTimeline.parentElement === document.body) modalTimeline.remove();
                document.body.classList.remove('modal-aberto');
            };

            if (typeof console !== 'undefined' && console.log) {
                console.log('[PRISMA Andamento] Inicializado com sucesso (v8-select-status-atual, usuario_id=' + USUARIO_ID + ').');
            }
        } catch (errInit) {
            if (typeof console !== 'undefined' && console.error) {
                console.error('[PRISMA Andamento] Falha ao inicializar:', errInit);
            }
        }
    }

    window.__jurAndamentoInit = inicializarAndamentoJuridico;

    if (!window.__jurAndamentoObserver && typeof MutationObserver !== 'undefined') {
        window.__jurAndamentoObserver = new MutationObserver(function () {
            var root = document.getElementById('jurAndamentoRoot');
            if (!root && typeof window.__jurAndamentoCleanup === 'function') {
                window.__jurAndamentoCleanup();
                return;
            }
            if (root && root.dataset.jurInicializado !== '1') {
                inicializarAndamentoJuridico();
            }
        });
        if (document.body) {
            window.__jurAndamentoObserver.observe(document.body, { childList: true, subtree: true });
        } else {
            document.addEventListener('DOMContentLoaded', function () {
                if (document.body) {
                    window.__jurAndamentoObserver.observe(document.body, { childList: true, subtree: true });
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', inicializarAndamentoJuridico);
    } else {
        inicializarAndamentoJuridico();
    }
})();