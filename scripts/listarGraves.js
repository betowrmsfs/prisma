/* ==========================================================
   PRISMA - Listagem de Ocorrências Jurídicas
   Local: /prisma/scripts/listarGraves.js
   ========================================================== */
(function () {
    'use strict';

    function inicializar() {
        var root = document.getElementById('jurGravesRoot');
        if (!root) return;

        var cfg = window.JUR_GRAVES_CFG || {};
        var endpointListar = cfg.endpointListar || '/prisma/paginas/ocorrencias/listarGraves.php';
        var porPagina      = parseInt(cfg.porPagina, 10) || 2;

        var formFiltros     = root.querySelector('#form-filtros');
        var inputAluno      = root.querySelector('#filtro-aluno');
        var selectStatus    = root.querySelector('#filtro-status');
        var btnLimpar       = root.querySelector('#btn-limpar-filtros');
        var gridContainer = root.querySelector('#grid-ocorrencias');
        var paginacaoCont = root.querySelector('#paginacao-ocorrencias');
        var totalTxt        = root.querySelector('#total-txt');

        /* Modal no DOM (mesmo padrão de disciplinas.js) */
        var modal         = document.getElementById('modalOcorrencia');
        var formModal     = document.getElementById('formOcorrencia');
        var modalIdBadge  = document.getElementById('modalOcorrenciaId');
        var campoAcao     = document.getElementById('campoAcaoOcorrencia');
        var campoId       = document.getElementById('campoIdOcorrencia');
        var radioAluno    = document.getElementById('campoEnvolvidoAluno');
        var radioFunc     = document.getElementById('campoEnvolvidoFuncionario');
        var campoGrav     = document.getElementById('campoGravidadeOcorrencia');
        var campoLocal    = document.getElementById('campoLocalOcorrencia');
        var campoRelato   = document.getElementById('campoRelatoOcorrencia');
        var btnGravar     = document.getElementById('btnGravarOcorrencia');

        var todosRegistros = Array.isArray(cfg.registrosIniciais) ? cfg.registrosIniciais.slice() : [];
        var paginaCorrente = parseInt(cfg.paginaAtual, 10) || 1;
        var timerFiltro    = null;
        var seqReq         = 0;
        var focoAnterior   = null;

       function escaparHtml(valor) {
            return String(valor == null ? '' : valor)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function normalizarEnvolvido(valor) {
            var v = String(valor || '').trim().toLowerCase();
            return (v === 'funcionario' || v === 'funcionário') ? 'Funcionário' : 'Aluno';
        }

        function normalizarGravidade(valor) {
            var v = String(valor || '').trim().toLowerCase();
            if (v === 'baixa') return 'Baixa';
            if (v === 'alta') return 'Alta';
            if (v === 'crítica' || v === 'critica') return 'Crítica';
            return 'Média';
        }

        function classeStatus(status) {
            var s = String(status || '').trim().toUpperCase();
            if (s === 'ABERTURA' || s === 'ABERTURA / INVESTIGAÇÃO') return 'st-abertura';
            if (s === 'EM ANDAMENTO') return 'st-andamento';
            if (s === 'ENCERRADA') return 'st-encerrada';
            if (s === 'AGUARDANDO PARECER JURÍDICO' || s === 'AGUARDANDO DECISÃO JURÍDICA') return 'st-acompanhamento';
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

        function mostrarToast(mensagem, erro) {
            var area = document.getElementById('jurToastArea');
            if (!area) {
                area = document.createElement('div');
                area.id = 'jurToastArea';
                area.className = 'jur-toast-area';
                document.body.appendChild(area);
            }
            var toast = document.createElement('div');
            toast.className = 'jur-toast';
            toast.setAttribute('role', 'status');
            if (erro) {
                toast.style.borderLeftColor = '#ef4444';
            }
            toast.innerHTML = '<i class="fa ' + (erro ? 'fa-exclamation-triangle' : 'fa-check-circle') + '" style="color:' + (erro ? '#fca5a5' : '#d4a94f') + ';"></i><span>' + escaparHtml(mensagem) + '</span>';
            area.appendChild(toast);

            var remover = function () {
                if (toast.parentNode) toast.parentNode.removeChild(toast);
            };
            var timer = setTimeout(remover, 2600);
            toast.addEventListener('click', function () {
                clearTimeout(timer);
                remover();
            });
        }

        function avisar(icone, titulo, texto) {
            if (window.Swal && typeof window.Swal.fire === 'function') {
                return window.Swal.fire({
                    icon: icone,
                    title: titulo,
                    text: texto,
                    confirmButtonText: 'OK'
                });
            }
            window.alert(titulo + (texto ? '\n' + texto : ''));
            return Promise.resolve();
        }

        function atualizarUrlRota(alunoVal, statusVal, paginaVal) {
            try {
                var url = new URL(window.location.href);
                if (url.pathname.endsWith('/blank.php') && !url.searchParams.get('pagina')) {
                    url.searchParams.set('pagina', 'ocorrencias/listarGraves');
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
            if (!paginacaoCont) return;
            if (!total) {
                paginacaoCont.innerHTML = '';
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
                botoesPaginas += '<li class="' + (p === paginaCorrente ? 'active' : '') + '">' +
                    '<button type="button" data-pagina="' + p + '">' + p + '</button>' +
                    '</li>';
            }

            paginacaoCont.innerHTML =
                '<div class="paginacao-container">' +
                    '<div class="paginacao-info">' +
                        'Exibindo <strong>' + inicio + '–' + fim + '</strong> de <strong>' + total + '</strong> ocorrência(s) · Página <strong>' + paginaCorrente + '</strong> de <strong>' + totalPaginas + '</strong>' +
                    '</div>' +
                    (totalPaginas > 1
                        ? '<ul class="pagination-azul">' +
                            '<li class="' + (paginaCorrente <= 1 ? 'disabled' : '') + '">' +
                                '<button type="button" data-pagina="' + Math.max(1, paginaCorrente - 1) + '" ' + (paginaCorrente <= 1 ? 'disabled' : '') + '>' +
                                    '<i class="fa fa-chevron-left"></i> Anterior' +
                                '</button>' +
                            '</li>' +
                            botoesPaginas +
                            '<li class="' + (paginaCorrente >= totalPaginas ? 'disabled' : '') + '">' +
                                '<button type="button" data-pagina="' + Math.min(totalPaginas, paginaCorrente + 1) + '" ' + (paginaCorrente >= totalPaginas ? 'disabled' : '') + '>' +
                                    'Próxima <i class="fa fa-chevron-right"></i>' +
                                '</button>' +
                            '</li>' +
                          '</ul>'
                        : '') +
                '</div>';
        }

        function renderizarCards(registros) {
            if (totalTxt) {
                totalTxt.textContent = registros.length + ' registro(s)';
            }

            if (!gridContainer) return;

            if (!registros.length) {
                gridContainer.innerHTML =
                    '<div class="estado-vazio">' +
                        '<i class="fa fa-folder-open-o"></i>' +
                        'Nenhuma ocorrência jurídica encontrada para os filtros informados.' +
                    '</div>';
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
                var idReg     = parseInt(reg.id, 10) || 0;
                var envolvido = escaparHtml(normalizarEnvolvido(reg.envolvido));
                var codigo    = escaparHtml(reg.aluno_codigo || '—');
                var nome      = escaparHtml(reg.aluno_nome || '—');
                var tipo      = escaparHtml(reg.tipo_descricao || 'NÃO INFORMADO');
                var gravRaw   = String(reg.gravidade || '').trim().toUpperCase();
                var grav      = escaparHtml(gravRaw !== '' ? gravRaw : 'NÃO INFORMADA');
                var status    = escaparHtml(String(reg.status || '').trim() !== '' ? reg.status : 'NÃO INFORMADO');
                var criado    = escaparHtml(reg.created_at_fmt || '—');
                var modif     = escaparHtml(reg.ultima_modificacao_fmt || '—');
                var usuario   = escaparHtml(reg.ultimo_usuario || '—');
                var padrao    = fotoPadraoPorSexo(reg.aluno_sexo);
                var fotoSrc   = escaparHtml(reg.foto_url || padrao);
                var padraoEsc = escaparHtml(padrao);

                return '<article class="jur-ocorrencia-card" data-id="' + idReg + '">' +
                    '<header class="jur-oc-card-header" title="' + tipo + '">' +
                        '<div class="jur-oc-tipo-header">' +
                            '<i class="fa fa-tag"></i>' +
                            '<span>' + tipo + '</span>' +
                        '</div>' +
                        '<div class="jur-oc-header-acoes">' +
                            '<span class="badge-pill ' + classeGravidade(reg.gravidade) + '" title="Gravidade">' +
                                '<i class="fa fa-exclamation-circle"></i>' +
                                grav +
                            '</span>' +
                            '<button type="button" class="jur-btn-editar" data-acao="alterar" data-id="' + idReg + '" title="Alterar dados da ocorrência" aria-label="Alterar dados da ocorrência #' + idReg + '">' +
                                '<i class="fa fa-pencil"></i>' +
                            '</button>' +
                        '</div>' +
                    '</header>' +
                    '<div class="jur-oc-card-body">' +
                        '<div class="jur-oc-topo-foto">' +
                            '<div class="jur-foto-moldura">' +
                                '<img src="' + fotoSrc + '" alt="Foto de ' + nome + '" loading="lazy" onerror="this.onerror=null;this.src=\'' + padraoEsc + '\';">' +
                            '</div>' +
                            '<div class="jur-oc-resumo-aluno">' +
                                '<span class="jur-oc-rotulo-mini">Código do Aluno</span>' +
                                '<span class="jur-oc-codigo-destaque">' + codigo + '</span>' +
                                '<span class="jur-oc-rotulo-mini" style="margin-top:4px;">' + envolvido + '</span>' +
                                '<span class="jur-oc-nome-destaque">' + nome + '</span>' +
                            '</div>' +
                        '</div>' +
                        '<div class="jur-oc-badges">' +
                            '<span class="badge-pill ' + classeStatus(reg.status) + '" title="Status">' +
                                '<i class="fa fa-info-circle"></i>' +
                                status +
                            '</span>' +
                        '</div>' +
                        '<div class="jur-oc-datas">' +
                            '<div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-calendar-plus-o"></i> Criação:</span><span class="jur-oc-data-val">' + criado + '</span></div>' +
                            '<div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-clock-o"></i> Modificação:</span><span class="jur-oc-data-val">' + modif + '</span></div>' +
                            '<div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-user-o"></i> Último usuário:</span><span class="jur-oc-usuario-val">' + usuario + '</span></div>' +
                        '</div>' +
                    '</div>' +
                '</article>';
            }).join('');

            gridContainer.innerHTML = '<div class="jur-cards-grid">' + cardsHtml + '</div>';
            renderizarPaginacao(registros.length);
        }

        /* ============ Controle do Modal (mesmo padrão de disciplinas.js) ============ */
        function abrirModal(origem) {
            if (!modal) return;
            focoAnterior = origem || document.activeElement;
            modal.hidden = false;
            document.body.classList.add('jur-modal-aberto');
        }

        function fecharModal() {
            if (!modal || modal.hidden) return;
            modal.hidden = true;
            document.body.classList.remove('jur-modal-aberto');
            if (focoAnterior && typeof focoAnterior.focus === 'function') {
                focoAnterior.focus();
            }
        }

        function abrirAlteracao(idOcorrencia, origem) {
            var idNum = parseInt(idOcorrencia, 10) || 0;
            var reg = todosRegistros.find(function (item) {
                return (parseInt(item.id, 10) || 0) === idNum;
            });
            if (!reg || !modal || !formModal) {
                avisar('error', 'Registro não encontrado', 'Não foi possível localizar os dados da ocorrência.');
                return;
            }

            var env = normalizarEnvolvido(reg.envolvido);
            var gr  = normalizarGravidade(reg.gravidade);

            formModal.reset();
            if (campoAcao) campoAcao.value = 'editar_ocorrencia';
            if (campoId) campoId.value = String(idNum);
            if (modalIdBadge) modalIdBadge.textContent = '#' + idNum;
            if (radioAluno) radioAluno.checked = (env === 'Aluno');
            if (radioFunc) radioFunc.checked = (env === 'Funcionário');
            if (campoGrav) campoGrav.value = gr;
            if (campoLocal) campoLocal.value = reg.localFato || '';
            if (campoRelato) campoRelato.value = reg.relatoFatos || '';

            abrirModal(origem);
            if (campoGrav) campoGrav.focus();
        }

        if (modal) {
            modal.addEventListener('mousedown', function (ev) {
                if (ev.target === modal || ev.target.closest('[data-fechar]')) {
                    fecharModal();
                }
            });
        }

        document.addEventListener('keydown', function (ev) {
            if (ev.key !== 'Escape' || document.querySelector('.swal2-container')) return;
            if (modal && !modal.hidden) {
                fecharModal();
            }
        });

        if (formModal) {
            formModal.addEventListener('submit', async function (ev) {
                ev.preventDefault();

                var idNum = campoId ? (parseInt(campoId.value, 10) || 0) : 0;
                var envolvido = (radioFunc && radioFunc.checked) ? 'Funcionário' : 'Aluno';
                var gravidade = campoGrav ? normalizarGravidade(campoGrav.value) : 'Média';
                var localFato = campoLocal ? campoLocal.value.trim() : '';
                var relatoFatos = campoRelato ? campoRelato.value.trim() : '';

                if (idNum <= 0) {
                    await avisar('warning', 'Atenção!', 'ID da ocorrência inválido.');
                    return;
                }
                if (relatoFatos === '') {
                    await avisar('warning', 'Atenção!', 'Informe o relato dos fatos.');
                    if (campoRelato) campoRelato.focus();
                    return;
                }

                var payload = new URLSearchParams();
                payload.set('acao', 'editar_ocorrencia');
                payload.set('id', String(idNum));
                payload.set('envolvido', envolvido);
                payload.set('gravidade', gravidade);
                payload.set('localFato', localFato);
                payload.set('relatoFatos', relatoFatos);
                if (inputAluno && inputAluno.value.trim() !== '') {
                    payload.set('filtro_aluno', inputAluno.value.trim());
                }
                if (selectStatus && selectStatus.value.trim() !== '') {
                    payload.set('filtro_status', selectStatus.value.trim());
                }

                if (btnGravar) {
                    btnGravar.disabled = true;
                    btnGravar.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Gravando...';
                }

                try {
                    var resp = await fetch(endpointListar, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                        body: payload.toString()
                    });

                    var textoResp = await resp.text();
                    var dados = null;
                    try {
                        dados = JSON.parse(textoResp);
                    } catch (eJson) {
                        var urlAtual = new URL(window.location.href);
                        if (urlAtual.pathname.endsWith('/blank.php') && !urlAtual.searchParams.get('pagina')) {
                            urlAtual.searchParams.set('pagina', 'ocorrencias/listarGraves');
                        }
                        resp = await fetch(urlAtual.toString(), {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                            body: payload.toString()
                        });
                        dados = await resp.json();
                    }

                    if (dados && dados.sucesso) {
                        if (Array.isArray(dados.registros)) {
                            todosRegistros = dados.registros;
                        } else if (dados.registro) {
                            todosRegistros = todosRegistros.map(function (item) {
                                return (parseInt(item.id, 10) || 0) === idNum ? dados.registro : item;
                            });
                        }
                        renderizarCards(todosRegistros);
                        fecharModal();
                        mostrarToast(dados.mensagem || 'Ocorrência atualizada com sucesso.', false);
                    } else {
                        await avisar('error', 'Não foi possível gravar', (dados && dados.mensagem) || 'Erro ao alterar a ocorrência.');
                    }
                } catch (err) {
                    await avisar('error', 'Erro de comunicação', 'Não foi possível salvar as alterações.');
                } finally {
                    if (btnGravar) {
                        btnGravar.disabled = false;
                        btnGravar.innerHTML = '<i class="fa fa-check"></i> Gravar';
                    }
                }
            });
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
                var resp = await fetch(endpointListar + '?' + params.toString(), {
                    credentials: 'same-origin'
                });

                var textoResp = await resp.text();
                var dados = null;
                try {
                    dados = JSON.parse(textoResp);
                } catch (eJson) {
                    var urlAtual = new URL(window.location.href);
                    if (urlAtual.pathname.endsWith('/blank.php') && !urlAtual.searchParams.get('pagina')) {
                        urlAtual.searchParams.set('pagina', 'ocorrencias/listarGraves');
                    }
                    params.forEach(function (v, k) { urlAtual.searchParams.set(k, v); });
                    resp = await fetch(urlAtual.toString(), { credentials: 'same-origin' });
                    dados = await resp.json();
                }

                if (meuSeq !== seqReq) return;

                if (dados && dados.sucesso && Array.isArray(dados.registros)) {
                    todosRegistros = dados.registros;
                    renderizarCards(todosRegistros);
                } else {
                    todosRegistros = [];
                    if (paginacaoCont) paginacaoCont.innerHTML = '';
                    if (gridContainer) {
                        gridContainer.innerHTML =
                            '<div class="estado-vazio">' +
                                '<i class="fa fa-exclamation-triangle"></i>' +
                                escaparHtml((dados && dados.mensagem) || 'Não foi possível carregar os registros.') +
                            '</div>';
                    }
                }
            } catch (err) {
                if (meuSeq !== seqReq) return;
                todosRegistros = [];
                if (paginacaoCont) paginacaoCont.innerHTML = '';
                if (gridContainer) {
                    gridContainer.innerHTML =
                        '<div class="estado-vazio">' +
                            '<i class="fa fa-exclamation-triangle"></i>' +
                            'Erro de comunicação ao filtrar ocorrências.' +
                        '</div>';
                }
            }
        }

        if (root.dataset.jurBound !== '1') {
            root.dataset.jurBound = '1';

            root.addEventListener('click', function (event) {
                var btnEditar = event.target.closest('button[data-acao="alterar"]');
                if (btnEditar) {
                    event.preventDefault();
                    event.stopPropagation();
                    abrirAlteracao(btnEditar.getAttribute('data-id'), btnEditar);
                    return;
                }

                var botao = event.target.closest('#paginacao-ocorrencias button[data-pagina]');
                if (!botao || botao.disabled) return;
                event.preventDefault();
                event.stopPropagation();
                irParaPagina(botao.getAttribute('data-pagina'));
            });

            if (btnLimpar) {
                btnLimpar.addEventListener('click', function (event) {
                    event.preventDefault();
                    if (inputAluno) inputAluno.value = '';
                    if (selectStatus) {
                        selectStatus.value = '';
                        selectStatus.dispatchEvent(new Event('change', { bubbles: false }));
                    }
                    consultarLista(true);
                    if (inputAluno) inputAluno.focus();
                });
            }

            if (formFiltros) {
                formFiltros.addEventListener('submit', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    clearTimeout(timerFiltro);
                    consultarLista(true);
                });
            }

            if (inputAluno) {
                inputAluno.addEventListener('input', function () {
                    clearTimeout(timerFiltro);
                    timerFiltro = setTimeout(function () { consultarLista(true); }, 260);
                });
            }

            if (selectStatus) {
                selectStatus.addEventListener('change', function () {
                    clearTimeout(timerFiltro);
                    consultarLista(true);
                });
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', inicializar);
    } else {
        inicializar();
    }
})();