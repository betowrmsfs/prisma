/* ==========================================================
   PRISMA - Listagem de Ocorrências Jurídicas
   Local: /prisma/scripts/listarGraves.js
   ========================================================== */
(function () {
    function inicializar() {
        const root = document.getElementById('jurGravesRoot');
        if (!root) return;

        const cfg = window.JUR_GRAVES_CFG || {};
        const endpointListar = cfg.endpointListar || '/prisma/paginas/ocorrencias/listarGraves.php';
        const porPagina      = parseInt(cfg.porPagina, 10) || 2;

        const formFiltros     = root.querySelector('#form-filtros');
        const inputAluno      = root.querySelector('#filtro-aluno');
        const selectStatus    = root.querySelector('#filtro-status');
        const btnLimpar       = root.querySelector('#btn-limpar-filtros');
        const gridContainer = root.querySelector('#grid-ocorrencias');
        const paginacaoCont = root.querySelector('#paginacao-ocorrencias');
        const totalTxt        = root.querySelector('#total-txt');

        let todosRegistros = Array.isArray(cfg.registrosIniciais) ? cfg.registrosIniciais.slice() : [];
        let paginaCorrente = parseInt(cfg.paginaAtual, 10) || 1;
        let timerFiltro    = null;
        let seqReq         = 0;

        function escaparHtml(valor) {
            return String(valor ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function classeStatus(status) {
            const s = String(status || '').trim().toUpperCase();
            if (s === 'ABERTURA / INVESTIGAÇÃO') return 'st-abertura';
            if (s === 'ACOMPANHAMENTO DA SITUAÇÃO') return 'st-andamento';
            if (s === 'ENCERRADA') return 'st-encerrada';
            return 'st-outro';
        }

        function classeGravidade(gravidade) {
            const g = String(gravidade || '').trim().toUpperCase();
            if (g === 'BAIXA') return 'gr-baixa';
            if (g === 'ALTA') return 'gr-alta';
            if (g === 'CRÍTICA' || g === 'CRITICA') return 'gr-critica';
            return 'gr-media';
        }

        function fotoPadraoPorSexo(sexo) {
            const sx = String(sexo || '').trim().toUpperCase();
            if (sx === 'F' || sx === 'FEMININO' || sx === 'FEM') {
                return '/prisma/uploads/alunos/imgSemFeminino.jpg';
            }
            return '/prisma/uploads/alunos/imgSemMasculino.jpg';
        }

        function atualizarUrlRota(alunoVal, statusVal, paginaVal) {
            try {
                const url = new URL(window.location.href);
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

            const totalPaginas = Math.max(1, Math.ceil(total / porPagina));
            if (paginaCorrente > totalPaginas) {
                paginaCorrente = totalPaginas;
            }

            const inicio = (paginaCorrente - 1) * porPagina + 1;
            const fim    = Math.min(total, paginaCorrente * porPagina);

            let botoesPaginas = '';
            for (let p = 1; p <= totalPaginas; p++) {
                botoesPaginas += `
                    <li class="${p === paginaCorrente ? 'active' : ''}">
                        <button type="button" data-pagina="${p}">${p}</button>
                    </li>
                `;
            }

            paginacaoCont.innerHTML = `
                <div class="paginacao-container">
                    <div class="paginacao-info">
                        Exibindo <strong>${inicio}–${fim}</strong> de <strong>${total}</strong> ocorrência(s) · Página <strong>${paginaCorrente}</strong> de <strong>${totalPaginas}</strong>
                    </div>
                    ${totalPaginas > 1 ? `
                        <ul class="pagination-azul">
                            <li class="${paginaCorrente <= 1 ? 'disabled' : ''}">
                                <button type="button" data-pagina="${Math.max(1, paginaCorrente - 1)}" ${paginaCorrente <= 1 ? 'disabled' : ''}>
                                    <i class="fa fa-chevron-left"></i> Anterior
                                </button>
                            </li>
                            ${botoesPaginas}
                            <li class="${paginaCorrente >= totalPaginas ? 'disabled' : ''}">
                                <button type="button" data-pagina="${Math.min(totalPaginas, paginaCorrente + 1)}" ${paginaCorrente >= totalPaginas ? 'disabled' : ''}>
                                    Próxima <i class="fa fa-chevron-right"></i>
                                </button>
                            </li>
                        </ul>
                    ` : ''}
                </div>
            `;
        }

        function renderizarCards(registros) {
            if (totalTxt) {
                totalTxt.textContent = registros.length + ' registro(s)';
            }

            if (!gridContainer) return;

            if (!registros.length) {
                gridContainer.innerHTML = `
                    <div class="estado-vazio">
                        <i class="fa fa-folder-open-o"></i>
                        Nenhuma ocorrência jurídica encontrada para os filtros informados.
                    </div>
                `;
                if (paginacaoCont) paginacaoCont.innerHTML = '';
                return;
            }

            const totalPaginas = Math.max(1, Math.ceil(registros.length / porPagina));
            if (paginaCorrente > totalPaginas) {
                paginaCorrente = totalPaginas;
            }

            const offset = (paginaCorrente - 1) * porPagina;
            const fatia  = registros.slice(offset, offset + porPagina);

            const cardsHtml = fatia.map(reg => {
                const codigo    = escaparHtml(reg.aluno_codigo || '—');
                const nome      = escaparHtml(reg.aluno_nome || '—');
                const tipo      = escaparHtml(reg.tipo_descricao || 'NÃO INFORMADO');
                const gravRaw   = String(reg.gravidade || '').trim().toUpperCase();
                const grav      = escaparHtml(gravRaw !== '' ? gravRaw : 'NÃO INFORMADA');
                const status    = escaparHtml(String(reg.status || '').trim() !== '' ? reg.status : 'NÃO INFORMADO');
                const criado    = escaparHtml(reg.created_at_fmt || '—');
                const modif     = escaparHtml(reg.ultima_modificacao_fmt || '—');
                const usuario   = escaparHtml(reg.ultimo_usuario || '—');
                const padrao    = fotoPadraoPorSexo(reg.aluno_sexo);
                const fotoSrc   = escaparHtml(reg.foto_url || padrao);
                const padraoEsc = escaparHtml(padrao);

                return `
                    <article class="jur-ocorrencia-card">
                        <header class="jur-oc-card-header" title="${tipo}">
                            <div class="jur-oc-tipo-header">
                                <i class="fa fa-tag"></i>
                                <span>${tipo}</span>
                            </div>
                            <span class="badge-pill ${classeGravidade(reg.gravidade)}" title="Gravidade">
                                <i class="fa fa-exclamation-circle"></i>
                                ${grav}
                            </span>
                        </header>

                        <div class="jur-oc-card-body">
                            <div class="jur-oc-topo-foto">
                                <div class="jur-foto-moldura">
                                    <img
                                        src="${fotoSrc}"
                                        alt="Foto de ${nome}"
                                        loading="lazy"
                                        onerror="this.onerror=null;this.src='${padraoEsc}';"
                                    >
                                </div>
                                <div class="jur-oc-resumo-aluno">
                                    <span class="jur-oc-rotulo-mini">Código do Aluno</span>
                                    <span class="jur-oc-codigo-destaque">${codigo}</span>
                                    <span class="jur-oc-rotulo-mini" style="margin-top:4px;">Aluno</span>
                                    <span class="jur-oc-nome-destaque">${nome}</span>
                                </div>
                            </div>

                            <div class="jur-oc-badges">
                                <span class="badge-pill ${classeStatus(reg.status)}" title="Status">
                                    <i class="fa fa-info-circle"></i>
                                    ${status}
                                </span>
                            </div>

                            <div class="jur-oc-datas">
                                <div class="jur-oc-data-linha">
                                    <span class="jur-oc-data-lbl"><i class="fa fa-calendar-plus-o"></i> Criação:</span>
                                    <span class="jur-oc-data-val">${criado}</span>
                                </div>
                                <div class="jur-oc-data-linha">
                                    <span class="jur-oc-data-lbl"><i class="fa fa-clock-o"></i> Modificação:</span>
                                    <span class="jur-oc-data-val">${modif}</span>
                                </div>
                                <div class="jur-oc-data-linha">
                                    <span class="jur-oc-data-lbl"><i class="fa fa-user-o"></i> Último usuário:</span>
                                    <span class="jur-oc-usuario-val">${usuario}</span>
                                </div>
                            </div>
                        </div>
                    </article>
                `;
            }).join('');

            gridContainer.innerHTML = `<div class="jur-cards-grid">${cardsHtml}</div>`;
            renderizarPaginacao(registros.length);
        }

        function irParaPagina(novaPagina) {
            const totalPaginas = Math.max(1, Math.ceil(todosRegistros.length / porPagina));
            const p = Math.min(totalPaginas, Math.max(1, parseInt(novaPagina, 10) || 1));
            paginaCorrente = p;
            const alunoVal  = inputAluno ? inputAluno.value.trim() : '';
            const statusVal = selectStatus ? selectStatus.value.trim() : '';
            atualizarUrlRota(alunoVal, statusVal, paginaCorrente);
            renderizarCards(todosRegistros);
        }

        async function consultarLista(resetarPagina = true) {
            if (resetarPagina) {
                paginaCorrente = 1;
            }
            const meuSeq    = ++seqReq;
            const alunoVal  = inputAluno ? inputAluno.value.trim() : '';
            const statusVal = selectStatus ? selectStatus.value.trim() : '';

            atualizarUrlRota(alunoVal, statusVal, paginaCorrente);

            const params = new URLSearchParams();
            params.set('ajax', '1');
            if (alunoVal !== '') params.set('aluno', alunoVal);
            if (statusVal !== '') params.set('status', statusVal);

            try {
                let resp = await fetch(endpointListar + '?' + params.toString(), {
                    credentials: 'same-origin'
                });

                const textoResp = await resp.text();
                let dados = null;
                try {
                    dados = JSON.parse(textoResp);
                } catch (eJson) {
                    const urlAtual = new URL(window.location.href);
                    if (urlAtual.pathname.endsWith('/blank.php') && !urlAtual.searchParams.get('pagina')) {
                        urlAtual.searchParams.set('pagina', 'ocorrencias/listarGraves');
                    }
                    params.forEach((v, k) => urlAtual.searchParams.set(k, v));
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
                        gridContainer.innerHTML = `
                            <div class="estado-vazio">
                                <i class="fa fa-exclamation-triangle"></i>
                                ${escaparHtml((dados && dados.mensagem) || 'Não foi possível carregar os registros.')}
                            </div>
                        `;
                    }
                }
            } catch (err) {
                if (meuSeq !== seqReq) return;
                todosRegistros = [];
                if (paginacaoCont) paginacaoCont.innerHTML = '';
                if (gridContainer) {
                    gridContainer.innerHTML = `
                        <div class="estado-vazio">
                            <i class="fa fa-exclamation-triangle"></i>
                            Erro de comunicação ao filtrar ocorrências.
                        </div>
                    `;
                }
            }
        }

        if (root.dataset.jurBound !== '1') {
            root.dataset.jurBound = '1';

            root.addEventListener('click', function (event) {
                const botao = event.target.closest('#paginacao-ocorrencias button[data-pagina]');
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
                    timerFiltro = setTimeout(() => consultarLista(true), 260);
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