(function () {
    'use strict';

    function iniciarModulo() {
        const raiz = document.getElementById('prisma-timeline-modulo');
        if (!raiz) return;
        if (raiz.dataset.tlInicializado === '1') return;
        raiz.dataset.tlInicializado = '1';

        const cfg = window.PRISMA_TIMELINE_CONFIG || {};
        const ENDPOINT_TIMELINE = cfg.endpointTimeline || '/prisma/paginas/ocorrencias/timeline.php';
        const FONTES = (Array.isArray(cfg.fontes) && cfg.fontes.length) ? cfg.fontes : [
            { tipo: 'andamento',   rotulo: 'Andamento',   plural: 'Andamentos',   icone: 'fa-list-check' },
            { tipo: 'comunicacao', rotulo: 'Comunicação', plural: 'Comunicações', icone: 'fa-envelope' },
            { tipo: 'envolvido',   rotulo: 'Envolvido',   plural: 'Envolvidos',   icone: 'fa-user' },
            { tipo: 'anexo',       rotulo: 'Anexo',       plural: 'Anexos',       icone: 'fa-paperclip' }
        ];
        const DADOS_INICIAIS = cfg.dadosIniciais || {
            registros: [],
            contagens: { andamento: 0, encerrada: 0, todas: 0 }
        };
        const SITUACAO_INICIAL = cfg.situacaoInicial || 'andamento';

        const POPUP_JURIDICO_BASE = {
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

        function popupJuridico(opcoes) {
            if (typeof window.Swal === 'undefined') {
                alert((opcoes && (opcoes.text || opcoes.title)) || 'Aviso');
                return Promise.resolve();
            }
            return window.Swal.fire(Object.assign({}, POPUP_JURIDICO_BASE, opcoes));
        }

        function popupCarregando(titulo, texto) {
            if (typeof window.Swal === 'undefined') return null;
            return window.Swal.fire(Object.assign({}, POPUP_JURIDICO_BASE, {
                title: titulo,
                text: texto,
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: function () {
                    window.Swal.showLoading();
                }
            }));
        }

        function fecharPopupCarregando() {
            if (typeof window.Swal !== 'undefined' && window.Swal.isVisible()) {
                window.Swal.close();
            }
        }

        const formFiltros   = raiz.querySelector('#form-filtros');
        const inputTexto    = raiz.querySelector('#filtro-texto');
        const totalTxt      = raiz.querySelector('#total-txt');
        const segSituacao   = raiz.querySelector('#seg-situacao');
        const botoesSit     = segSituacao ? Array.from(segSituacao.querySelectorAll('button')) : [];
        const listaEl       = raiz.querySelector('#pq-lista');
        const paginacaoEl   = raiz.querySelector('#paginacao');
        const cardNoteEl    = raiz.querySelector('#card-note');
        const cardResultado = raiz.querySelector('#card-resultado');

        const modalTimeline = raiz.querySelector('#modal-timeline');
        const tlConteudo    = raiz.querySelector('#tl-conteudo');
        const tlQtdPill     = raiz.querySelector('#tl-qtd-pill');
        const segVisao      = raiz.querySelector('#seg-visao');
        const segFiltroTipo = raiz.querySelector('#seg-filtro-tipo');
        const btnPdfModal   = raiz.querySelector('#btn-pdf-modal');
        const btnImpModal   = raiz.querySelector('#btn-imprimir-modal');

        const POR_PAGINA = 2;
        let situacaoAtual   = SITUACAO_INICIAL;
        let timerFiltro     = null;
        let seqReq          = 0;
        let seqTimeline     = 0;
        let relAtual        = null;
        let visaoAtual      = 'timeline';
        let filtroTipoAtual = 'todos';
        let gerandoPdf      = false;
        let registrosAtuais  = [];
        let paginaAtualLista = 1;

        const TIPOS_TL = {
            abertura:    { rot: 'Abertura',     plural: 'Abertura',     icone: 'fa-folder-open' },
            envolvido:   { rot: 'Envolvido',    plural: 'Envolvidos',   icone: 'fa-user' },
            comunicacao: { rot: 'Comunicação',  plural: 'Comunicações', icone: 'fa-envelope' },
            andamento:   { rot: 'Andamento',    plural: 'Andamentos',   icone: 'fa-list-check' },
            anexo:       { rot: 'Anexo',        plural: 'Anexos',       icone: 'fa-paperclip' },
            conclusao:   { rot: 'Conclusão',    plural: 'Conclusão',    icone: 'fa-flag-checkered' }
        };

        function escaparHtml(valor) {
            return String(valor ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        const esc = escaparHtml;

        function pluralJs(n, um, varios) {
            return n + ' ' + (n === 1 ? um : varios);
        }

        function classeStatus(status, encerrada) {
            const s = String(status || '').trim().toUpperCase();
            if (encerrada || s === 'ENCERRADA') return 'st-encerrada';
            if (s === 'ABERTURA / INVESTIGAÇÃO') return 'st-abertura';
            if (s === 'ACOMPANHAMENTO DA SITUAÇÃO') return 'st-acompanhamento';
            if (s === 'EM ANDAMENTO') return 'st-andamento';
            return s === '' ? 'st-outro' : 'st-andamento';
        }

        function classeGravidade(gravidade) {
            const g = String(gravidade || '').trim().toUpperCase();
            if (g === 'BAIXA') return 'gr-baixa';
            if (g === 'ALTA') return 'gr-alta';
            if (g === 'CRÍTICA' || g === 'CRITICA') return 'gr-critica';
            return 'gr-media';
        }

        function iconeGravidade(gravidade) {
            const g = String(gravidade || '').trim().toUpperCase();
            if (g === 'BAIXA') return 'fa-circle-info';
            if (g === 'ALTA') return 'fa-triangle-exclamation';
            if (g === 'CRÍTICA' || g === 'CRITICA') return 'fa-shield-halved';
            if (g === 'MÉDIA' || g === 'MEDIA') return 'fa-circle-exclamation';
            return 'fa-circle';
        }

        function classeGravRel(gravidade) {
            return classeGravidade(gravidade).replace('gr-', 'g-');
        }

        function posicionarTooltip(el) {
            const rect = el.getBoundingClientRect();
            const x = Math.min(window.innerWidth - 110, Math.max(110, rect.left + rect.width / 2));
            const y = Math.max(36, rect.top - 8);
            el.style.setProperty('--tip-x', x + 'px');
            el.style.setProperty('--tip-y', y + 'px');
        }

        function atualizarEstadosCorpoModal() {
            const algumAberto = document.querySelector('.jur-modal-backdrop.open');
            document.body.classList.toggle('modal-aberto', Boolean(algumAberto));
        }

        function quandoTxt(i) {
            return i.data ? i.data + (i.hora ? ' às ' + i.hora : '') : 'Sem data';
        }

        function obterCssRelatorio() {
            const styleEl = document.getElementById('css-rel');
            if (styleEl && styleEl.textContent && styleEl.textContent.trim() !== '') {
                return styleEl.textContent;
            }
            return '.rel { --navy: #12355f; --navy-2: #1d4b82; --ice: #eaf1fb; --sky: #d1eaf9; --line: #d3deee; --muted: #5d6f8c; } .rel, .rel * { box-sizing: border-box; } .rel { width: 190mm; font-family: "Plus Jakarta Sans", system-ui, sans-serif; font-size: 11px; line-height: 1.5; color: var(--navy); background: #fff; }';
        }

        function atualizarContagens(c) {
            if (!c) return;
            ['andamento', 'encerrada', 'todas'].forEach(function (k) {
                const el = raiz.querySelector('#n-' + k);
                if (el) el.textContent = parseInt(c[k], 10) || 0;
            });
        }

        function marcarSituacao() {
            botoesSit.forEach(function (b) {
                const ativo = b.dataset.sit === situacaoAtual;
                b.classList.toggle('ativo', ativo);
                b.setAttribute('aria-selected', ativo ? 'true' : 'false');
            });
        }

        function atualizarUrlRota() {
            try {
                const url = new URL(window.location.href);
                if (url.pathname.endsWith('/blank.php') && !url.searchParams.get('pagina')) {
                    url.searchParams.set('pagina', 'ocorrencias/timeline');
                }
                const q = inputTexto ? inputTexto.value.trim() : '';
                if (q !== '') {
                    url.searchParams.set('q', q);
                } else {
                    url.searchParams.delete('q');
                }
                url.searchParams.set('situacao', situacaoAtual);
                window.history.replaceState({}, '', url.toString());
            } catch (e) {
            }
        }

        function mensagemVazia() {
            if (inputTexto && inputTexto.value.trim() !== '') return 'Nenhum processo corresponde ao filtro.';
            if (situacaoAtual === 'encerrada') return 'Nenhuma ocorrência encerrada.';
            if (situacaoAtual === 'andamento') return 'Nenhuma ocorrência em andamento.';
            return 'Nenhum processo cadastrado.';
        }

        function htmlMinis(qtd) {
            const q = qtd || {};
            return FONTES.map(function (f) {
                const n = parseInt(q[f.tipo], 10) || 0;
                return '<span class="reg-mini ' + (n > 0 ? 'tem' : '') + '" title="' + esc(f.plural) + '"><i class="fa-solid ' + esc(f.icone) + '" aria-hidden="true"></i>' + n + '</span>';
            }).join('');
        }

        function htmlCard(reg) {
            const id     = esc(reg.id);
            const grav   = String(reg.gravidade || '').toUpperCase();
            const status = reg.status || 'NÃO INFORMADO';
            const sitTxt = reg.encerrada ? 'ENCERRADA' : 'EM ANDAMENTO';
            const sitCls = reg.encerrada ? 'st-encerrada' : 'st-andamento';
            const sitIco = reg.encerrada ? 'fa-circle-check' : 'fa-hourglass-half';

            return ''
                + '<article class="jur-ocorrencia-card pq-item" data-id="' + id + '"'
                + ' data-codigo="' + esc(reg.codigo) + '" data-nome="' + esc(reg.nome) + '" data-data="' + esc(reg.data) + '"'
                + ' data-gravidade="' + esc(grav) + '" data-status="' + esc(status) + '" data-situacao="' + esc(sitTxt) + '">'
                + '<header class="jur-oc-card-header" title="Ocorrência ' + id + '">'
                + '<div class="jur-oc-tipo-header"><i class="fa-solid fa-folder-open" aria-hidden="true"></i><span>Ocorrência #' + id + '</span></div>'
                + '<span class="badge-pill ' + classeGravidade(grav) + '" title="Gravidade"><i class="fa-solid ' + iconeGravidade(grav) + '" aria-hidden="true"></i> ' + esc(grav || 'NÃO INFORMADA') + '</span>'
                + '</header>'
                + '<div class="jur-oc-card-body">'
                + '<div class="jur-oc-topo-foto">'
                + '<div class="jur-foto-moldura"><img src="' + esc(reg.foto) + '" alt="Foto de ' + esc(reg.nome) + '" loading="lazy" data-pad="' + esc(reg.fotoPad) + '" onerror="this.onerror=null;this.src=this.dataset.pad;"></div>'
                + '<div class="jur-oc-resumo-aluno">'
                + '<span class="jur-oc-rotulo-mini">Código do Aluno</span>'
                + '<span class="jur-oc-codigo-destaque">' + esc(reg.codigo || '—') + '</span>'
                + '<span class="jur-oc-rotulo-mini" style="margin-top:4px;">Aluno</span>'
                + '<span class="jur-oc-nome-destaque">' + esc(reg.nome || '—') + '</span>'
                + '</div></div>'
                + '<div class="jur-oc-badges">'
                + '<span class="badge-pill ' + classeStatus(status, reg.encerrada) + '" title="Status"><i class="fa-solid fa-info-circle" aria-hidden="true"></i> ' + esc(status) + '</span>'
                + '<span class="badge-pill ' + sitCls + '" title="Situação"><i class="fa-solid ' + sitIco + '" aria-hidden="true"></i> ' + sitTxt + '</span>'
                + '</div>'
                + '<div class="jur-oc-datas">'
                + '<div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-calendar"></i> Data do fato:</span><span class="jur-oc-data-val">' + esc(reg.data) + '</span></div>'
                + '<div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-list-ol"></i> Registros:</span><span class="jur-oc-regs">' + htmlMinis(reg.qtd) + '</span></div>'
                + '</div>'
                + '<div class="pq-acoes">'
                + '<button type="button" class="btn-prisma btn-prisma-primary btn-ver-timeline btn-icone-acao" data-tooltip="Abrir linha do tempo" aria-label="Abrir linha do tempo"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Linha do tempo</button>'
                + '<button type="button" class="btn-prisma btn-prisma-ghost btn-baixar-pdf btn-icone-acao" data-tooltip="Baixar PDF do relatório" aria-label="Baixar PDF do relatório"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i> Baixar PDF</button>'
                + '</div></div></article>';
        }

        function renderizarPaginacao(totalPaginas, total, ini, qtdPagina) {
            if (!paginacaoEl || total === 0) {
                if (paginacaoEl) paginacaoEl.innerHTML = '';
                return;
            }
            const atual = paginaAtualLista;
            const fim   = ini + qtdPagina;

            let botoes = '';
            if (totalPaginas > 1) {
                let lis = '<li class="' + (atual <= 1 ? 'disabled' : '') + '"><button type="button" data-pagina="' + Math.max(1, atual - 1) + '" ' + (atual <= 1 ? 'disabled' : '') + '><i class="fa fa-chevron-left"></i> Anterior</button></li>';
                for (let p = 1; p <= totalPaginas; p++) {
                    lis += '<li class="' + (p === atual ? 'active' : '') + '"><button type="button" data-pagina="' + p + '">' + p + '</button></li>';
                }
                lis += '<li class="' + (atual >= totalPaginas ? 'disabled' : '') + '"><button type="button" data-pagina="' + Math.min(totalPaginas, atual + 1) + '" ' + (atual >= totalPaginas ? 'disabled' : '') + '>Próxima <i class="fa fa-chevron-right"></i></button></li>';
                botoes = '<ul class="pagination-azul">' + lis + '</ul>';
            }

            paginacaoEl.innerHTML = '<div class="paginacao-container"><div class="paginacao-info">Exibindo <strong>' + (ini + 1) + '–' + fim + '</strong> de <strong>' + total + '</strong> registro(s) · Página <strong>' + atual + '</strong> de <strong>' + totalPaginas + '</strong></div>' + botoes + '</div>';
        }

        function renderizarPagina() {
            if (!listaEl) return;
            const total = registrosAtuais.length;

            if (!total) {
                if (cardNoteEl) cardNoteEl.textContent = 'Nenhum registro para os critérios informados.';
                if (paginacaoEl) paginacaoEl.innerHTML = '';
                listaEl.innerHTML = '<div class="oco-empty-state"><i class="fa-regular fa-folder-open"></i><p>' + esc(mensagemVazia()) + '</p><span>Revise os critérios informados e tente novamente.</span></div>';
                return;
            }

            const totalPaginas = Math.max(1, Math.ceil(total / POR_PAGINA));
            paginaAtualLista = Math.min(Math.max(1, paginaAtualLista), totalPaginas);
            const ini   = (paginaAtualLista - 1) * POR_PAGINA;
            const fatia = registrosAtuais.slice(ini, ini + POR_PAGINA);

            listaEl.innerHTML = '<div class="jur-cards-grid">' + fatia.map(htmlCard).join('') + '</div>';
            if (cardNoteEl) {
                cardNoteEl.textContent = total + ' ocorrência(s) · página ' + paginaAtualLista + ' de ' + totalPaginas + ' (até ' + POR_PAGINA + ' por página)';
            }
            renderizarPaginacao(totalPaginas, total, ini, fatia.length);
        }

        function renderizarTabela(registros) {
            registrosAtuais  = Array.isArray(registros) ? registros : [];
            paginaAtualLista = 1;
            if (totalTxt) totalTxt.textContent = registrosAtuais.length + ' registro(s)';
            renderizarPagina();
        }

        function renderizarErroTabela(msg) {
            registrosAtuais = [];
            if (totalTxt) totalTxt.textContent = '0 registro(s)';
            if (cardNoteEl) cardNoteEl.textContent = '';
            if (paginacaoEl) paginacaoEl.innerHTML = '';
            if (listaEl) {
                listaEl.innerHTML = '<div class="pq-aviso pq-erro"><i class="fa-solid fa-triangle-exclamation"></i> ' + esc(msg) + '</div>';
            }
        }

        async function consultarLista() {
            const meuSeq = ++seqReq;
            atualizarUrlRota();

            const params = new URLSearchParams();
            params.set('ajax', '1');
            params.set('situacao', situacaoAtual);
            if (inputTexto && inputTexto.value.trim() !== '') {
                params.set('q', inputTexto.value.trim());
            }

            try {
                const resp = await fetch(ENDPOINT_TIMELINE + '?' + params.toString(), { credentials: 'same-origin' });
                const dados = await resp.json();
                if (meuSeq !== seqReq) return;

                if (dados && dados.sucesso && Array.isArray(dados.registros)) {
                    atualizarContagens(dados.contagens);
                    renderizarTabela(dados.registros);
                } else {
                    renderizarErroTabela((dados && dados.mensagem) || 'Não foi possível carregar os registros.');
                }
            } catch (err) {
                if (meuSeq !== seqReq) return;
                renderizarErroTabela('Erro de comunicação ao filtrar ocorrências.');
            }
        }

        function escolherSituacao(s) {
            situacaoAtual = s;
            marcarSituacao();
            clearTimeout(timerFiltro);
            consultarLista();
        }

        function limparFiltros() {
            if (inputTexto) inputTexto.value = '';
            clearTimeout(timerFiltro);
            consultarLista();
            if (inputTexto) inputTexto.focus();
        }

        async function obterRelatorio(id) {
            const params = new URLSearchParams({ ajax: '1', relatorio: '1', ocorrencia: id });
            let dados;
            try {
                const resp = await fetch(ENDPOINT_TIMELINE + '?' + params.toString(), { credentials: 'same-origin' });
                dados = await resp.json();
            } catch (err) {
                throw new Error('Erro de comunicação ao carregar a ocorrência.');
            }
            if (!dados || !dados.sucesso || !dados.relatorio) {
                throw new Error((dados && dados.mensagem) || 'Não foi possível carregar a ocorrência.');
            }
            return dados.relatorio;
        }

        function kvConclusao(rel) {
            const co = rel.conclusao;
            const kv = [['Status final', co.status || 'NÃO INFORMADO']];
            if (co.encerrada) {
                kv.push(['Data do encerramento', co.data || '—']);
                kv.push(['Encerrado por', co.autor || '—']);
            } else {
                kv.push(['Último andamento', co.ultimo ? quandoTxt(co.ultimo) : '—']);
                kv.push(['Último registro por', (co.ultimo && co.ultimo.autor) || '—']);
            }
            kv.push([co.encerrada ? 'Tempo de tramitação' : 'Tempo em aberto', co.tempoTxt || co.diasTxt]);
            kv.push(['Período dos registros', rel.periodo.txt]);
            kv.push(['Total de registros', String(rel.total)]);
            return kv;
        }

        function tlKv(campos) {
            if (!campos || !campos.length) return '';
            return '<div class="tl-kv">' + campos.map(function (c) {
                return '<div><span>' + esc(c[0]) + '</span><b>' + esc(c[1]) + '</b></div>';
            }).join('') + '</div>';
        }

        function tlTextos(rot, texto, longos) {
            let h = '';
            if (texto) h += '<div class="tl-rot">' + esc(rot) + '</div><div class="tl-comentario">' + esc(texto) + '</div>';
            (longos || []).forEach(function (l) {
                h += '<div class="tl-rot">' + esc(l[0]) + '</div><div class="tl-comentario">' + esc(l[1]) + '</div>';
            });
            return h;
        }

        function tlItem(tipo, ponto, dataTxt, titulo, badges, corpo, rodape, extraClasse) {
            const meta = TIPOS_TL[tipo];
            return '<div class="tl-item t-' + tipo + (extraClasse ? ' ' + extraClasse : '') + '" data-tipo="' + tipo + '">'
                + '<div class="tl-ponto" title="' + esc(meta.rot) + '"><i class="fa-solid ' + meta.icone + '" aria-hidden="true"></i></div>'
                + '<div class="tl-cartao">'
                + '<div class="tl-topo"><span class="tl-etapa-tag">' + esc(titulo) + '</span><span class="tl-data-hora"><i class="fa-regular fa-clock" aria-hidden="true"></i> ' + esc(dataTxt || 'Sem data') + '</span></div>'
                + '<div class="tl-transicao">' + badges + '</div>'
                + corpo
                + '<div class="tl-rodape">' + rodape + '</div>'
                + '</div></div>';
        }

        function tagTipo(tipo, texto) {
            const meta = TIPOS_TL[tipo];
            return '<span class="badge-pill tag-' + tipo + '"><i class="fa-solid ' + meta.icone + '" aria-hidden="true"></i> ' + esc(texto || meta.rot) + '</span>';
        }

        function tlRodapeAutor(rotulo, autor, registro) {
            return '<span class="tl-autor"><i class="fa-solid fa-circle-user" aria-hidden="true"></i> ' + esc(rotulo) + ': ' + esc(autor || 'NÃO INFORMADO') + '</span>'
                + (registro ? '<span>' + esc(registro) + '</span>' : '');
        }

        function tlCartaoAbertura(rel) {
            const oc = rel.oc;
            const kv = [
                ['Data e hora do fato', oc.dataFato || '—'],
                ['Registrado por', oc.registradoPor || 'NÃO INFORMADO'],
                ['Status de abertura', oc.statusAbertura || '—']
            ].concat(oc.campos || []);

            const badges = tagTipo('abertura', 'Abertura da ocorrência')
                + (oc.gravidade ? '<span class="badge-pill ' + classeGravidade(oc.gravidade) + '"><i class="fa-solid ' + iconeGravidade(oc.gravidade) + '" aria-hidden="true"></i> ' + esc(String(oc.gravidade).toUpperCase()) + '</span>' : '');

            const corpo = tlKv(kv)
                + ((oc.texto || (oc.longos && oc.longos.length))
                    ? tlTextos(oc.textoRot || 'Relato', oc.texto, oc.longos)
                    : '<div class="tl-comentario vazio">SEM RELATO REGISTRADO.</div>');

            return tlItem('abertura', 0, oc.registradoEm || oc.dataFato, 'Abertura da ocorrência — Protocolo nº ' + oc.id, badges, corpo,
                tlRodapeAutor('Registrado por', oc.registradoPor, 'PROTOCOLO #' + oc.id));
        }

        function tlCartaoRegistro(tipo, it, idx, total) {
            const meta = TIPOS_TL[tipo];
            const registro = meta.rot.toUpperCase() + ' ' + (idx + 1) + ' DE ' + total + ' · REGISTRO #' + it.id;

            if (tipo === 'anexo') {
                const arq = it.arquivo || {};
                const extras = [];
                if (it.texto) extras.push(it.texto);
                (it.campos || []).concat(it.longos || []).forEach(function (c) {
                    extras.push(c[0] + ': ' + c[1]);
                });

                const badges = tagTipo('anexo', 'Anexo')
                    + (arq.ext ? '<span class="tp-badge tp-leve">' + esc(arq.ext) + '</span>' : '')
                    + (arq.tamanho ? '<span class="tp-badge tp-leve"><i class="fa-solid fa-weight-hanging" aria-hidden="true"></i> ' + esc(arq.tamanho) + '</span>' : '')
                    + (arq.existe === false ? '<span class="badge-pill gr-critica">Arquivo não encontrado no servidor</span>' : '');

                const botoes = (arq.ver ? '<a class="btn-prisma btn-prisma-light sm" href="' + esc(arq.ver) + '" target="_blank" rel="noopener"><i class="fa-solid fa-eye" aria-hidden="true"></i> Abrir</a>' : '')
                    + (arq.baixar ? '<a class="btn-prisma btn-prisma-primary sm" href="' + esc(arq.baixar) + '"><i class="fa-solid fa-download" aria-hidden="true"></i> Baixar</a>' : '');

                const corpo = '<div class="tl-arquivo"><i class="fa-solid ' + esc(arq.icone || 'fa-file') + '" aria-hidden="true"></i><div class="nome-arq">' + esc(it.titulo) + (extras.length ? '<small>' + esc(extras.join(' · ')) + '</small>' : '') + '</div>' + (botoes ? '<div class="acoes-arq">' + botoes + '</div>' : '') + '</div>';
                return tlItem(tipo, 0, quandoTxt(it), it.titulo, badges, corpo, tlRodapeAutor('Enviado por', it.autor, registro));
            }

            const badges = (tipo === 'andamento')
                ? (tagTipo('andamento', it.fim ? 'Encerramento' : 'Andamento') + (it.status ? '<span class="badge-pill ' + classeStatus(it.status, it.fim) + '">' + esc(it.status.toUpperCase()) + '</span>' : ''))
                : tagTipo(tipo);

            const textoRot = it.textoRot || (tipo === 'comunicacao' ? 'Conteúdo' : tipo === 'andamento' ? 'Descrição' : 'Relato');
            const corpo = tlKv(it.campos)
                + ((it.texto || (it.longos && it.longos.length))
                    ? tlTextos(textoRot, it.texto, it.longos)
                    : '<div class="tl-comentario vazio">SEM TEXTO REGISTRADO.</div>');

            return tlItem(tipo, 0, quandoTxt(it), it.titulo, badges, corpo, tlRodapeAutor('Registrado por', it.autor, registro));
        }

        function tlCartaoConclusao(rel) {
            const co = rel.conclusao;
            const badges = tagTipo('conclusao', co.encerrada ? 'Ocorrência encerrada' : 'Ocorrência em andamento')
                + '<span class="badge-pill ' + classeStatus(co.status, co.encerrada) + '">' + esc(co.status || 'NÃO INFORMADO') + '</span>';

            let corpo = tlKv(kvConclusao(rel));
            if (co.encerrada) {
                corpo += tlTextos(co.textoRot ? 'Parecer de encerramento (' + co.textoRot + ')' : 'Parecer de encerramento', co.texto, co.longos);
            } else if (co.ultimo && (co.ultimo.texto || (co.ultimo.longos && co.ultimo.longos.length))) {
                corpo += tlTextos('Última providência registrada', co.ultimo.texto, co.ultimo.longos);
            }
            corpo += '<div class="tl-rot">Fechamento do relatório</div><p class="tl-fechamento">' + esc(co.fechamento) + '</p>';

            const dataTxt = co.encerrada ? (co.data || '') : 'Emitido em ' + rel.emitido;
            const titulo  = co.encerrada ? 'Conclusão e fechamento' : 'Situação atual do processo';
            const rodape  = tlRodapeAutor(co.encerrada ? 'Encerrado por' : 'Emitente', co.encerrada ? (co.autor || '—') : rel.emitente, '');

            return tlItem('conclusao', 0, dataTxt, titulo, badges, corpo, rodape, co.encerrada ? '' : 'aberta');
        }

        function contagemPorTipo(rel) {
            const c = { todos: rel.total, abertura: 1, conclusao: 1 };
            FONTES.forEach(function (f) {
                c[f.tipo] = (rel.contagem && rel.contagem[f.tipo]) || 0;
            });
            return c;
        }

        function montarFiltroTipo(rel) {
            if (!segFiltroTipo) return;
            const c = contagemPorTipo(rel);
            const ordem = ['todos', 'abertura', 'envolvido', 'comunicacao', 'andamento', 'anexo', 'conclusao'];
            segFiltroTipo.innerHTML = ordem.map(function (t) {
                const rot = t === 'todos' ? 'Todos' : TIPOS_TL[t].plural;
                const ico = t === 'todos' ? 'fa-layer-group' : TIPOS_TL[t].icone;
                const n   = t === 'todos' ? (rel.total + 1) : (c[t] || 0);
                return '<button type="button" data-tipo="' + t + '" class="' + (t === filtroTipoAtual ? 'ativo' : '') + '" role="tab" title="' + esc(rot) + '"><i class="fa-solid ' + ico + '" aria-hidden="true"></i> ' + esc(rot) + ' <span class="n">' + n + '</span></button>';
            }).join('');
        }

        function construirTimelineHtml(rel) {
            const c = contagemPorTipo(rel);
            const resumo = '<div class="tl-resumo-contagem">'
                + FONTES.map(function (f) {
                    return '<div><i class="fa-solid ' + esc(f.icone) + '" aria-hidden="true"></i><p><b>' + (c[f.tipo] || 0) + '</b><span>' + esc(f.plural) + '</span></p></div>';
                }).join('')
                + '<div><i class="fa-solid fa-calendar-days" aria-hidden="true"></i><p><b>' + (rel.conclusao.dias === null ? '—' : rel.conclusao.dias) + '</b><span>Dias de tramitação</span></p></div></div>';

            const partes = [tlCartaoAbertura(rel)];
            rel.ordem.forEach(function (par) {
                const tipo = par[0];
                const idx = par[1];
                const lista = rel.itens[tipo] || [];
                if (lista[idx]) partes.push(tlCartaoRegistro(tipo, lista[idx], idx, lista.length));
            });
            partes.push(tlCartaoConclusao(rel));

            return resumo + '<div class="tl-container" id="tl-lista">' + partes.join('') + '</div><div id="tl-sem-itens"></div>';
        }

        function aplicarFiltroTipo() {
            if (!tlConteudo) return;
            const itens = tlConteudo.querySelectorAll('.tl-item');
            let visiveis = 0;
            itens.forEach(function (el) {
                const ok = filtroTipoAtual === 'todos' || el.dataset.tipo === filtroTipoAtual;
                el.hidden = !ok;
                if (ok) visiveis++;
            });
            const aviso = raiz.querySelector('#tl-sem-itens');
            if (aviso) {
                aviso.innerHTML = visiveis ? '' : '<div class="tl-vazio"><i class="fa-regular fa-folder-open"></i> Nenhum registro deste tipo nesta ocorrência.</div>';
            }
            if (segFiltroTipo) {
                segFiltroTipo.querySelectorAll('button').forEach(function (b) {
                    b.classList.toggle('ativo', b.dataset.tipo === filtroTipoAtual);
                });
            }
        }

        function relCampos(campos) {
            if (!campos || !campos.length) return '';
            return '<div class="kv">' + campos.map(function (c) {
                return '<div><span>' + esc(c[0]) + '</span><b>' + esc(c[1]) + '</b></div>';
            }).join('') + '</div>';
        }

        function relTextos(rot, texto, longos) {
            let h = '';
            if (texto) h += '<div class="txt-rot">' + esc(rot) + '</div><div class="txt">' + esc(texto) + '</div>';
            (longos || []).forEach(function (l) {
                h += '<div class="txt-rot">' + esc(l[0]) + '</div><div class="txt">' + esc(l[1]) + '</div>';
            });
            return h;
        }

        function chaveCampoRel(rotulo) {
            return String(rotulo || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toUpperCase();
        }

        function relCamposComunicacao(campos, longos) {
            const todos = (campos || []).concat(longos || []);
            if (!todos.length) return '';
            const detalhes = [];
            const demais = [];
            todos.forEach(function (c) {
                const chave = chaveCampoRel(c[0]);
                if (chave === 'DETALHE' || chave === 'DETALHES') detalhes.push(c);
                else demais.push(c);
            });
            let h = '';
            if (demais.length || detalhes.length) {
                h += '<div class="kv comunicacao-kv">'
                    + demais.map(function (c) { return '<div><span>' + esc(c[0]) + '</span><b>' + esc(c[1]) + '</b></div>'; }).join('')
                    + detalhes.map(function (c) { return '<div class="comunicacao-detalhes-titulo"><span>' + esc(c[0]) + '</span></div>'; }).join('')
                    + '</div>';
            }
            detalhes.forEach(function (c) {
                h += '<div class="comunicacao-detalhes"><div class="txt">' + esc(c[1]) + '</div></div>';
            });
            return h;
        }

        function relCamposAndamento(campos, longos) {
            const todos = (campos || []).concat(longos || []);
            if (!todos.length) return '';
            const statusAnterior = [];
            const demais = [];
            todos.forEach(function (c) {
                if (chaveCampoRel(c[0]) === 'STATUS ANTERIOR') statusAnterior.push(c);
                else demais.push(c);
            });
            let h = '';
            statusAnterior.forEach(function (c) {
                h += '<div class="status-anterior-rel"><span>' + esc(c[0]) + '</span><b>' + esc(c[1]) + '</b></div>';
            });
            if (demais.length) {
                h += '<div class="kv">' + demais.map(function (c) { return '<div><span>' + esc(c[0]) + '</span><b>' + esc(c[1]) + '</b></div>'; }).join('') + '</div>';
            }
            return h;
        }

        function relSecaoCab(num, titulo, sub, cont) {
            return '<div class="sec-h"><span class="num">' + num + '</span><div><h2>' + esc(titulo) + '</h2><small>' + esc(sub) + '</small></div><span class="cont">' + esc(cont) + '</span></div>';
        }

        function htmlRelatorio(rel, paraTela) {
            const oc = rel.oc, it = rel.itens, cn = rel.contagem, co = rel.conclusao;
            const tela = function (h) { return paraTela ? h : ''; };
            const aluno  = oc.aluno || 'ALUNO NÃO INFORMADO';
            const status = oc.status || 'NÃO INFORMADO';
            const gIco   = iconeGravidade(oc.gravidade);
            const gCls   = classeGravRel(oc.gravidade);

            let h = '<article class="rel">';
            h += '<header class="cab"><div class="marca"><span class="mk"><i class="fa-solid fa-scale-balanced"></i></span><div><b>Jurídico CSSG</b><span class="sb">Relatório completo da ocorrência</span></div></div><div class="meta"><b>Protocolo nº ' + esc(oc.id) + '</b>Emitido em ' + esc(rel.emitido) + '<br>por ' + esc(rel.emitente) + '</div></header>';
            h += '<div class="capa"><div><small>RELATÓRIO DA OCORRÊNCIA</small><h1>' + esc(aluno) + '</h1><div class="sub">' + (oc.codigo ? 'Código ' + esc(oc.codigo) + ' · ' : '') + 'Fato em ' + esc(oc.dataFato || 'data não informada') + ' · Gravidade ' + esc(oc.gravidade || 'não informada') + '</div></div><div class="dir"><span class="lb">STATUS VIGENTE</span><b>' + esc(status) + '</b><span class="sit ' + (oc.encerrada ? 'enc' : 'and') + '">' + esc(oc.situacao) + '</span></div></div>';
            h += '<div class="resumo"><div><i class="fa-solid fa-user"></i><p><b>' + (cn.envolvido || 0) + '</b><span>Envolvidos</span></p></div><div><i class="fa-solid fa-envelope"></i><p><b>' + (cn.comunicacao || 0) + '</b><span>Comunicações</span></p></div><div><i class="fa-solid fa-list-check"></i><p><b>' + (cn.andamento || 0) + '</b><span>Andamentos</span></p></div><div><i class="fa-solid fa-paperclip"></i><p><b>' + (cn.anexo || 0) + '</b><span>Anexos</span></p></div><div><i class="fa-solid fa-calendar-days"></i><p><b>' + (co.dias === null ? '—' : co.dias) + '</b><span>Dias de tramitação</span></p></div></div>';
            h += tela('<nav class="sumario" aria-label="Seções do relatório"><a data-sec="abertura"><b>1</b> Abertura</a><a data-sec="envolvidos"><b>2</b> Envolvidos</a><a data-sec="comunicacoes"><b>3</b> Comunicações</a><a data-sec="andamentos"><b>4</b> Andamentos</a><a data-sec="anexos"><b>5</b> Anexos</a><a data-sec="conclusao"><b>6</b> Conclusão</a></nav>');

            h += '<section class="sec s-abertura" id="rel-sec-abertura">' + relSecaoCab(1, 'Abertura da ocorrência', 'Dados do registro inicial e relato do fato', 'Protocolo ' + oc.id)
                + '<div class="dados"><div class="l2"><span>Aluno</span><b>' + esc(oc.aluno || 'NÃO INFORMADO') + '</b></div><div><span>Código</span><b>' + esc(oc.codigo || '—') + '</b></div><div><span>Gravidade</span><b>' + (oc.gravidade ? '<span class="grav ' + gCls + '"><i class="fa-solid ' + gIco + '"></i>' + esc(oc.gravidade) + '</span>' : '—') + '</b></div><div><span>Data e hora do fato</span><b>' + esc(oc.dataFato || '—') + '</b></div><div><span>Registrado por</span><b>' + esc(oc.registradoPor) + '</b></div><div><span>Registrado em</span><b>' + esc(oc.registradoEm || '—') + '</b></div><div><span>Status de abertura</span><b>' + esc(oc.statusAbertura || '—') + '</b></div>'
                + (oc.campos || []).map(function (c) { return '<div><span>' + esc(c[0]) + '</span><b>' + esc(c[1]) + '</b></div>'; }).join('') + '</div>'
                + relTextos(oc.textoRot || 'Relato', oc.texto, oc.longos) + '</section>';

            h += '<section class="sec s-envolvido" id="rel-sec-envolvidos">' + relSecaoCab(2, 'Envolvidos', 'Dados de cada envolvido e respectivos relatos', pluralJs(cn.envolvido || 0, 'registro', 'registros'));
            if (!it.envolvido.length) h += '<div class="vazio">Nenhum envolvido registrado nesta ocorrência.</div>';
            it.envolvido.forEach(function (ev, i) {
                h += '<div class="item"><div class="item-h"><span class="av">' + esc(ev.iniciais) + '</span><div class="t"><h3>' + esc(ev.titulo) + '</h3><div class="sub">Envolvido ' + (i + 1) + ' de ' + cn.envolvido + ' · Registro nº ' + esc(ev.id) + ' · ' + esc(quandoTxt(ev)) + '</div></div><span class="tag">Envolvido</span></div>'
                    + relCampos(ev.campos) + relTextos(ev.textoRot || 'Relato', ev.texto, ev.longos) + '<div class="aut">Registrado por <b>' + esc(ev.autor) + '</b></div></div>';
            });
            h += '</section>';

            h += '<section class="sec s-comunicacao" id="rel-sec-comunicacoes">' + relSecaoCab(3, 'Comunicações', 'Relação dos comunicados com todos os campos registrados', pluralJs(cn.comunicacao || 0, 'registro', 'registros'));
            if (!it.comunicacao.length) h += '<div class="vazio">Nenhuma comunicação registrada nesta ocorrência.</div>';
            it.comunicacao.forEach(function (cm, i) {
                h += '<div class="item"><div class="item-h"><span class="ic"><i class="fa-solid fa-envelope"></i></span><div class="t"><h3>' + esc(cm.titulo) + '</h3><div class="sub">Comunicação ' + (i + 1) + ' de ' + cn.comunicacao + ' · Registro nº ' + esc(cm.id) + ' · ' + esc(quandoTxt(cm)) + '</div></div><span class="tag">Comunicação</span></div>'
                    + relCamposComunicacao(cm.campos, cm.longos) + relTextos(cm.textoRot || 'Conteúdo', cm.texto, []) + '<div class="aut">Registrado por <b>' + esc(cm.autor) + '</b></div></div>';
            });
            h += '</section>';

            h += '<section class="sec s-andamento" id="rel-sec-andamentos">' + relSecaoCab(4, 'Andamentos', 'Histórico de status e providências, em ordem cronológica', pluralJs(cn.andamento || 0, 'registro', 'registros'));
            if (!it.andamento.length) h += '<div class="vazio">Nenhum andamento registrado nesta ocorrência.</div>';
            it.andamento.forEach(function (an) {
                h += '<div class="and' + (an.fim ? ' fim' : '') + '"><div class="qd"><b>' + esc(an.data || 'SEM DATA') + '</b><span>' + esc(an.hora) + '</span></div><span class="pt"></span><div class="item"><div class="item-h"><div class="t"><h3>' + esc(an.titulo) + '</h3><div class="sub">Andamento nº ' + esc(an.id) + '<span class="qd-m"> · ' + esc(quandoTxt(an)) + '</span></div></div><span class="tag">' + (an.fim ? 'Encerramento' : 'Andamento') + '</span></div>'
                    + relCamposAndamento(an.campos, an.longos) + relTextos(an.textoRot || 'Comentário', an.texto, []) + '<div class="aut">Registrado por <b>' + esc(an.autor) + '</b></div></div></div>';
            });
            h += '</section>';

            h += '<section class="sec s-anexo" id="rel-sec-anexos">' + relSecaoCab(5, 'Anexos', 'Arquivos vinculados à ocorrência', pluralJs(cn.anexo || 0, 'arquivo', 'arquivos'));
            if (!it.anexo.length) {
                h += '<div class="vazio">Nenhum arquivo anexado a esta ocorrência.</div>';
            } else {
                h += '<div class="rel-folha-scroll"><table class="tab"><thead><tr><th>Nº</th><th>Arquivo</th><th>Tipo</th><th>Tamanho</th><th>Enviado em</th><th>Enviado por</th>' + tela('<th></th>') + '</tr></thead><tbody>';
                it.anexo.forEach(function (ax) {
                    const arq = ax.arquivo || {};
                    const extras = [];
                    if (ax.texto) extras.push(ax.texto);
                    (ax.campos || []).concat(ax.longos || []).forEach(function (c) { extras.push(c[0] + ': ' + c[1]); });
                    const acoes = tela('<td><div class="acoes-arq">' + (arq.ver ? '<a class="ver" href="' + esc(arq.ver) + '" target="_blank" rel="noopener"><i class="fa-solid fa-eye"></i> Abrir</a>' : '') + (arq.baixar ? '<a class="bx" href="' + esc(arq.baixar) + '"><i class="fa-solid fa-download"></i> Baixar</a>' : '') + '</div></td>');
                    h += '<tr><td class="n">' + esc(ax.id) + '</td><td><div class="arq"><i class="fa-solid ' + esc(arq.icone || 'fa-file') + '"></i><div><b>' + esc(ax.titulo) + '</b>' + (extras.length ? '<small>' + esc(extras.join('\n')) + '</small>' : '') + (arq.existe ? '' : '<span class="falta">Arquivo não encontrado no servidor</span>') + '</div></div></td><td>' + (arq.ext ? '<span class="ext">' + esc(arq.ext) + '</span>' : '—') + '</td><td class="nw">' + esc(arq.tamanho || '—') + '</td><td class="nw">' + esc(ax.data ? ax.data + ' ' + ax.hora : '—') + '</td><td>' + esc(ax.autor) + '</td>' + acoes + '</tr>';
                });
                h += '</tbody></table></div>';
            }
            h += '</section>';

            h += '<section class="sec s-conclusao' + (co.encerrada ? '' : ' aberta') + '" id="rel-sec-conclusao">' + relSecaoCab(6, 'Conclusão e fechamento', 'Situação final e encerramento do processo', oc.situacao)
                + '<div class="conc"><div class="conc-h"><i class="fa-solid ' + (co.encerrada ? 'fa-circle-check' : 'fa-hourglass-half') + '"></i><div><b>' + (co.encerrada ? 'Ocorrência encerrada' : 'Ocorrência em andamento') + '</b><span>' + (co.encerrada ? 'Processo concluído conforme o andamento de encerramento abaixo' : 'Não há registro de encerramento até a emissão deste relatório') + '</span></div></div><div class="conc-b">' + relCampos(kvConclusao(rel));

            if (co.encerrada) {
                h += relTextos(co.textoRot ? 'Parecer de encerramento (' + co.textoRot + ')' : 'Parecer de encerramento', co.texto, co.longos);
            } else if (co.ultimo && (co.ultimo.texto || (co.ultimo.longos && co.ultimo.longos.length))) {
                h += relTextos('Última providência registrada', co.ultimo.texto, co.ultimo.longos);
            }

            h += '<div class="txt-rot">Fechamento do relatório</div><p class="fech">' + esc(co.fechamento) + '</p>'
                + '<div class="assin assinatura-representante"><div class="bloco"><b>Representante da escola</b><div class="campo">Nome:<i></i></div><div class="campo">Cargo:<i></i></div><div class="campo">Data:<i></i></div></div></div>'
                + '</div></div></section>';

            h += '<div class="rod">Documento gerado pelo sistema Jurídico CSSG em ' + esc(rel.emitido) + '. Os anexos citados podem ser consultados no sistema.</div>';
            return h + '</article>';
        }

        function preencherResumoModal(oc) {
            const map = {
                'tl-res-id': '#' + oc.id,
                'tl-res-codigo': oc.codigo || '—',
                'tl-res-gravidade': (oc.gravidade || '—').toUpperCase(),
                'tl-res-fato': oc.dataFato || '—',
                'tl-res-status': oc.status || 'NÃO INFORMADO',
                'tl-res-situacao': oc.situacao,
                'tl-res-nome': oc.aluno || '—'
            };
            Object.keys(map).forEach(function (id) {
                const el = raiz.querySelector('#' + id);
                if (el) el.textContent = map[id];
            });
        }

        function renderizarVisao() {
            if (!relAtual || !tlConteudo) return;
            if (segVisao) {
                segVisao.querySelectorAll('button').forEach(function (b) {
                    b.classList.toggle('ativo', b.dataset.visao === visaoAtual);
                });
            }
            if (segFiltroTipo) {
                segFiltroTipo.style.display = visaoAtual === 'timeline' ? '' : 'none';
            }
            if (visaoAtual === 'timeline') {
                tlConteudo.innerHTML = construirTimelineHtml(relAtual);
                montarFiltroTipo(relAtual);
                aplicarFiltroTipo();
            } else {
                tlConteudo.innerHTML = '<div class="rel-folha"><div class="rel-folha-scroll">' + htmlRelatorio(relAtual, true) + '</div></div>';
            }
        }

        async function abrirModalTimeline(tr) {
            if (!modalTimeline || !tlConteudo) return;
            const meuSeq = ++seqTimeline;
            const id = tr.dataset.id;

            relAtual = null;
            visaoAtual = 'timeline';
            filtroTipoAtual = 'todos';
            if (segFiltroTipo) segFiltroTipo.innerHTML = '';

            preencherResumoModal({
                id: id,
                codigo: tr.dataset.codigo || '',
                gravidade: tr.dataset.gravidade || '',
                dataFato: tr.dataset.data || '',
                status: tr.dataset.status || '',
                situacao: tr.dataset.situacao || '—',
                aluno: tr.dataset.nome || ''
            });
            if (tlQtdPill) tlQtdPill.textContent = 'Carregando...';
            if (segVisao) {
                segVisao.querySelectorAll('button').forEach(function (b) {
                    b.classList.toggle('ativo', b.dataset.visao === 'timeline');
                });
            }

            tlConteudo.innerHTML = '<div class="tl-vazio"><i class="fa-solid fa-spinner fa-spin"></i> Carregando a linha do tempo da ocorrência...</div>';
            modalTimeline.classList.add('open');
            modalTimeline.setAttribute('aria-hidden', 'false');
            atualizarEstadosCorpoModal();

            try {
                const rel = await obterRelatorio(id);
                if (meuSeq !== seqTimeline) return;
                relAtual = rel;
                preencherResumoModal(rel.oc);
                if (tlQtdPill) tlQtdPill.textContent = pluralJs(rel.total, 'registro', 'registros');
                renderizarVisao();
            } catch (err) {
                if (meuSeq !== seqTimeline) return;
                if (tlQtdPill) tlQtdPill.textContent = '0 registro(s)';
                tlConteudo.innerHTML = '<div class="tl-vazio"><i class="fa-solid fa-triangle-exclamation"></i> ' + esc(err.message || 'Não foi possível carregar a ocorrência.') + '</div>';
            }
        }

        function fecharModalTimeline() {
            if (!modalTimeline) return;
            seqTimeline++;
            modalTimeline.classList.remove('open');
            modalTimeline.setAttribute('aria-hidden', 'true');
            atualizarEstadosCorpoModal();
            relAtual = null;
        }

        function imprimirRelatorio(rel) {
            const cssRel = obterCssRelatorio();
            const cssImp = '@page { size: A4; margin: 12mm; } html, body { -webkit-print-color-adjust: exact; print-color-adjust: exact; background: #fff; } body { margin: 0; } .rel { width: 100% !important; } .rel .item, .rel .and, .rel .dados, .rel .resumo, .rel .conc, .rel .assin, .rel .tab tr { break-inside: avoid; page-break-inside: avoid; } .rel .sec-h { break-after: avoid; page-break-after: avoid; }';
            const html = '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8">'
                + '<title>Relatório — Protocolo ' + esc(rel.oc.id) + '</title>'
                + '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">'
                + '<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">'
                + '<style>' + cssRel + cssImp + '</style></head><body>'
                + htmlRelatorio(rel, false)
                + '</body></html>';

            const antigo = document.getElementById('frame-impressao');
            if (antigo) antigo.remove();
            const fr = document.createElement('iframe');
            fr.id = 'frame-impressao';
            fr.setAttribute('aria-hidden', 'true');
            fr.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden;';
            let impresso = false;
            const imprimir = function () {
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
                const w = fr.contentWindow;
                const prontas = (w.document.fonts && w.document.fonts.ready) ? w.document.fonts.ready : Promise.resolve();
                prontas.then(imprimir, imprimir);
            };
            fr.srcdoc = html;
            document.body.appendChild(fr);
            setTimeout(imprimir, 4000);
        }

        async function gerarPdf(rel) {
            if (typeof window.html2pdf === 'undefined') {
                throw new Error('O gerador de PDF não foi carregado neste navegador. Use o botão Imprimir e escolha "Salvar como PDF".');
            }
            const host = document.createElement('div');
            host.style.cssText = 'position:absolute;left:-10000px;top:0;width:190mm;background:#ffffff;';
            host.innerHTML = htmlRelatorio(rel, false);
            document.body.appendChild(host);

            const arquivo = 'relatorio_protocolo_' + rel.oc.id + '.pdf';
            const protocolo = rel.oc.id;

            try {
                if (document.fonts && document.fonts.ready) {
                    await document.fonts.ready;
                }
                const opt = {
                    margin: [12, 10, 15, 10],
                    filename: arquivo,
                    image: { type: 'jpeg', quality: 0.96 },
                    html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff', scrollY: 0 },
                    jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
                    pagebreak: { mode: ['css', 'legacy'], avoid: ['.cab', '.capa', '.resumo', '.dados', '.item', '.and', '.sec-h', '.tab tr', '.conc-h', '.kv', '.fech', '.assin'] }
                };
                await window.html2pdf().set(opt).from(host.firstElementChild).toPdf().get('pdf').then(function (pdf) {
                    const n = pdf.internal.getNumberOfPages();
                    const w = pdf.internal.pageSize.getWidth();
                    const hgt = pdf.internal.pageSize.getHeight();
                    for (let i = 1; i <= n; i++) {
                        pdf.setPage(i);
                        pdf.setFontSize(8);
                        pdf.setTextColor(93, 111, 140);
                        pdf.text('Jurídico CSSG  |  Relatório do protocolo ' + protocolo, 10, hgt - 7);
                        pdf.text('Página ' + i + ' de ' + n, w - 10, hgt - 7, { align: 'right' });
                    }
                }).save();
            } finally {
                host.remove();
            }
            return arquivo;
        }

        async function executarPdf(rel) {
            if (gerandoPdf) return;
            gerandoPdf = true;
            if (btnPdfModal) btnPdfModal.disabled = true;
            popupCarregando('Gerando PDF', 'Aguarde enquanto o relatório é montado...');

            try {
                const arquivo = await gerarPdf(rel);
                fecharPopupCarregando();
                popupJuridico({ icon: 'success', title: 'PDF gerado', text: 'Confira o arquivo ' + arquivo + ' na pasta de downloads.' });
            } catch (err) {
                fecharPopupCarregando();
                popupJuridico({ icon: 'error', title: 'Não foi possível gerar o PDF', text: (err && err.message) || 'Use o botão Imprimir e escolha "Salvar como PDF".' });
            } finally {
                gerandoPdf = false;
                if (btnPdfModal) btnPdfModal.disabled = false;
            }
        }

        async function baixarPdfDaLinha(tr) {
            if (gerandoPdf) return;
            popupCarregando('Preparando relatório', 'Reunindo os registros da ocorrência...');
            let rel;
            try {
                rel = await obterRelatorio(tr.dataset.id);
            } catch (err) {
                fecharPopupCarregando();
                popupJuridico({ icon: 'error', title: 'Erro ao carregar', text: err.message });
                return;
            }
            fecharPopupCarregando();
            await executarPdf(rel);
        }

        if (formFiltros) {
            formFiltros.addEventListener('submit', function (e) {
                e.preventDefault();
                clearTimeout(timerFiltro);
                consultarLista();
            });
        }

        if (inputTexto) {
            inputTexto.addEventListener('input', function () {
                clearTimeout(timerFiltro);
                timerFiltro = setTimeout(consultarLista, 260);
            });
        }

        botoesSit.forEach(function (b) {
            b.addEventListener('click', function () {
                escolherSituacao(b.dataset.sit);
            });
        });

        const btnLimpar = raiz.querySelector('#btn-limpar');
        if (btnLimpar) {
            btnLimpar.addEventListener('click', limparFiltros);
        }

        if (listaEl) {
            ['mouseover', 'focusin'].forEach(function (ev) {
                listaEl.addEventListener(ev, function (e) {
                    const btn = e.target.closest('.btn-icone-acao');
                    if (btn) posicionarTooltip(btn);
                });
            });

            listaEl.addEventListener('click', function (e) {
                const tr = e.target.closest('.pq-item');
                if (!tr || !tr.dataset || !tr.dataset.id) return;

                if (e.target.closest('.btn-ver-timeline')) {
                    abrirModalTimeline(tr);
                } else if (e.target.closest('.btn-baixar-pdf')) {
                    baixarPdfDaLinha(tr);
                }
            });
        }

        if (segVisao) {
            segVisao.addEventListener('click', function (e) {
                const b = e.target.closest('button[data-visao]');
                if (!b || !relAtual) return;
                visaoAtual = b.dataset.visao;
                renderizarVisao();
            });
        }

        if (segFiltroTipo) {
            segFiltroTipo.addEventListener('click', function (e) {
                const b = e.target.closest('button[data-tipo]');
                if (!b) return;
                filtroTipoAtual = b.dataset.tipo;
                aplicarFiltroTipo();
            });
        }

        if (tlConteudo) {
            tlConteudo.addEventListener('click', function (e) {
                const a = e.target.closest('.sumario a[data-sec]');
                if (!a) return;
                e.preventDefault();
                const alvo = raiz.querySelector('#rel-sec-' + a.dataset.sec);
                if (alvo) alvo.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        }

        if (btnImpModal) {
            btnImpModal.addEventListener('click', function () {
                if (!relAtual) {
                    popupJuridico({ icon: 'info', title: 'Nada para imprimir', text: 'Aguarde o carregamento da ocorrência.' });
                    return;
                }
                imprimirRelatorio(relAtual);
            });
        }

        if (btnPdfModal) {
            btnPdfModal.addEventListener('click', function () {
                if (!relAtual) {
                    popupJuridico({ icon: 'info', title: 'Nada para gerar', text: 'Aguarde o carregamento da ocorrência.' });
                    return;
                }
                executarPdf(relAtual);
            });
        }

        const btnFecharTopo = raiz.querySelector('#btn-fechar-timeline');
        const btnFecharRodape = raiz.querySelector('#btn-fechar-timeline-rodape');
        if (btnFecharTopo) btnFecharTopo.addEventListener('click', fecharModalTimeline);
        if (btnFecharRodape) btnFecharRodape.addEventListener('click', fecharModalTimeline);

        if (modalTimeline) {
            modalTimeline.addEventListener('click', function (e) {
                if (e.target === modalTimeline) {
                    fecharModalTimeline();
                }
            });
        }

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && (typeof window.Swal === 'undefined' || !window.Swal.isVisible()) && modalTimeline && modalTimeline.classList.contains('open')) {
                fecharModalTimeline();
            }
        });

        if (paginacaoEl) {
            paginacaoEl.addEventListener('click', function (e) {
                const botao = e.target.closest('button[data-pagina]');
                if (!botao || botao.disabled) return;
                const destino = parseInt(botao.dataset.pagina, 10) || 1;
                if (destino === paginaAtualLista) return;
                paginaAtualLista = destino;
                renderizarPagina();
                if (cardResultado) {
                    cardResultado.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        }

        window.addEventListener('popstate', function () {
            const urlAtual = new URL(window.location.href);
            const novaSit = urlAtual.searchParams.get('situacao');
            if (novaSit && ['andamento', 'encerrada', 'todas'].includes(novaSit)) {
                situacaoAtual = novaSit;
                marcarSituacao();
            }
            if (inputTexto && urlAtual.searchParams.has('q')) {
                inputTexto.value = urlAtual.searchParams.get('q') || '';
            }
            consultarLista();
        });

        marcarSituacao();
        if (Array.isArray(DADOS_INICIAIS.registros) && DADOS_INICIAIS.registros.length > 0) {
            renderizarTabela(DADOS_INICIAIS.registros);
        } else {
            consultarLista();
        }
    }

    window.initPrismaTimeline = iniciarModulo;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciarModulo);
    } else {
        iniciarModulo();
    }
})();