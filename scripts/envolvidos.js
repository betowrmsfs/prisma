/**
 * PRISMA - Envolvidos em Ocorrências Jurídicas
 * Local: /prisma/scripts/envolvidos.js
 */
(function () {
    'use strict';

    function lerConfiguracaoInicial() {
        var el = document.getElementById('jur-envolvidos-config');
        if (!el) return {};
        try {
            return JSON.parse(el.textContent || '{}');
        } catch (e) {
            return {};
        }
    }

    function iniciarModuloEnvolvidos() {
        var roots = document.querySelectorAll('#jurEnvolvidosRoot');
        if (!roots.length) return;
        var root = roots[roots.length - 1];

        var foucGuard = document.getElementById('jur-envolvidos-fouc-guard');
        if (foucGuard) foucGuard.remove();
        var foucStyle = document.getElementById('jur-envolvidos-fouc-style');
        if (foucStyle) foucStyle.remove();
        root.style.opacity = '1';

        var instanciaId = String(Date.now()) + '_' + String(Math.random()).slice(2, 7);
        if (typeof window.__jurEnvolvidosCleanup === 'function') {
            window.__jurEnvolvidosCleanup();
        }
        root.dataset.envInit = '1';
        root.dataset.envInst = instanciaId;

        var cfg               = lerConfiguracaoInicial();
        var ENDPOINT_ENVOLVIDO = cfg.endpoint || '/prisma/paginas/ocorrencias/envolvidos.php';
        var USUARIO_IMP       = cfg.usuarioImp || 'USUÁRIO JURÍDICO';
        var porPagina         = Number(cfg.porPagina) || 2;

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

        function popupJuridico(opcoes) {
            if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
                return Swal.fire(Object.assign({}, POPUP_JURIDICO_BASE, opcoes));
            }
            alert((opcoes.title ? opcoes.title + '\n' : '') + (opcoes.text || ''));
            return Promise.resolve();
        }

        function pegarElemento(id) {
            var lista = document.querySelectorAll('#' + id);
            return lista.length ? lista[lista.length - 1] : null;
        }

        var inputAluno      = root.querySelector('#filtro-aluno');
        var selectStatus    = root.querySelector('#filtro-status');
        var gridContainer   = root.querySelector('#grid-ocorrencias');
        var paginacaoCont   = root.querySelector('#paginacao-ocorrencias');
        var totalTxt        = root.querySelector('#total-txt');
        var totalEnvolvTxt  = root.querySelector('#total-envolvidos-txt');

        var modalEnvolvido  = pegarElemento('modal-envolvido');
        var formEnvolvido   = pegarElemento('form-envolvido');
        var campoOcorId     = pegarElemento('ocorrencia-id');
        var campoTipo       = pegarElemento('tipo-envolvido');
        var campoNome       = pegarElemento('nome-envolvido');
        var campoParent     = pegarElemento('parentesco-envolvido');
        var campoRelato     = pegarElemento('relato-envolvido');
        var campoDtDig      = pegarElemento('data-digitacao');
        var btnSalvar       = pegarElemento('btn-salvar-envolvido');
        var btnSalvarTxt    = pegarElemento('btn-salvar-txt');

        var modalTimeline   = pegarElemento('modal-timeline');
        var tlConteudo      = pegarElemento('tl-conteudo');
        var tlQtdPill       = pegarElemento('tl-qtd-pill');

        document.querySelectorAll('body > #modal-envolvido').forEach(function (el) {
            if (el !== modalEnvolvido) el.remove();
        });
        document.querySelectorAll('body > #modal-timeline').forEach(function (el) {
            if (el !== modalTimeline) el.remove();
        });

        if (modalEnvolvido && modalEnvolvido.parentElement !== document.body) {
            document.body.appendChild(modalEnvolvido);
        }
        if (modalTimeline && modalTimeline.parentElement !== document.body) {
            document.body.appendChild(modalTimeline);
        }

        var todosRegistros   = Array.isArray(cfg.registrosIniciais) ? cfg.registrosIniciais : [];
        var paginaCorrente   = Number(cfg.paginaAtual) || 1;
        var timerFiltro      = null;
        var seqReq           = 0;
        var seqTimeline      = 0;
        var cardAtivo        = null;
        var cardTimeline     = null;
        var relogioDig       = null;
        var eventosImp       = [];
        var statusVigenteImp = '';
        var ativaInstancia   = true;

        function escaparHtml(valor) {
            return String(valor == null ? '' : valor)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function classeStatus(status) {
            var s = String(status || '').trim().toUpperCase();
            if (s === 'ABERTURA / INVESTIGAÇÃO') return 'st-abertura';
            if (s === 'EM ANDAMENTO') return 'st-andamento';
            if (s === 'ENCERRADA') return 'st-encerrada';
            if (s === 'ACOMPANHAMENTO DA SITUAÇÃO') return 'st-acompanhamento';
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
            var totalEnvs   = registros.reduce(function (acc, r) {
                return acc + (parseInt(r.qtd_envolvidos, 10) || 0);
            }, 0);
            if (totalTxt) totalTxt.textContent = totalOcorrs + ' registro(s)';
            if (totalEnvolvTxt) totalEnvolvTxt.textContent = totalEnvs + ' envolvido(s)';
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
            if (campoDtDig) campoDtDig.value = agoraFormatadoBr();
            clearInterval(relogioDig);
            relogioDig = setInterval(function () {
                if (campoDtDig) campoDtDig.value = agoraFormatadoBr();
            }, 1000);
        }

        function exibirModalBackdrop(backdropEl) {
            if (!backdropEl) return;
            backdropEl.style.display = 'flex';
            backdropEl.classList.add('open');
            backdropEl.setAttribute('aria-hidden', 'false');
            atualizarEstadosCorpoModal();
        }

        function ocultarModalBackdrop(backdropEl) {
            if (!backdropEl) return;
            backdropEl.classList.remove('open');
            backdropEl.style.display = 'none';
            backdropEl.setAttribute('aria-hidden', 'true');
            atualizarEstadosCorpoModal();
        }

        function abrirModalEnvolvido(cardEl) {
            if (!cardEl || !modalEnvolvido) return;
            var d = cardEl.dataset || {};
            cardAtivo = cardEl;

            var elId   = pegarElemento('res-id');
            var elCod  = pegarElemento('res-codigo');
            var elGrav = pegarElemento('res-grav-tipo');
            var elNome = pegarElemento('res-nome');

            if (elId) elId.textContent = '#' + (d.id || '');
            if (elCod) elCod.textContent = d.codigo || '—';
            if (elGrav) elGrav.textContent = (d.gravidade || '—') + ' • ' + (d.tipo || '—');
            if (elNome) elNome.textContent = d.nome || '—';

            if (formEnvolvido) formEnvolvido.reset();
            if (campoOcorId) campoOcorId.value = d.id || '';
            iniciarRelogioDigitacao();

            exibirModalBackdrop(modalEnvolvido);
            if (campoTipo) {
                setTimeout(function () { campoTipo.focus(); }, 30);
            }
        }

        function fecharModalEnvolvido() {
            clearInterval(relogioDig);
            ocultarModalBackdrop(modalEnvolvido);
            if (formEnvolvido) formEnvolvido.reset();
            cardAtivo = null;
        }

        function fecharModalTimeline() {
            ocultarModalBackdrop(modalTimeline);
            cardTimeline = null;
        }

        function partesDataHora(txt) {
            var p = String(txt || '').trim().split(' ');
            return { data: p[0] || '—', hora: p[1] || '—' };
        }

        function montarEventosImp(envs) {
            return (Array.isArray(envs) ? envs : []).map(function (item, idx) {
                var seq = item.sequencia || (idx + 1);
                var dH  = partesDataHora(item.created_at_fmt);
                return {
                    id: item.id || seq,
                    sequencia: seq,
                    titulo: 'Envolvido #' + seq,
                    nome: item.nome || 'NÃO INFORMADO',
                    tipo: item.tipo || 'NÃO INFORMADO',
                    parentesco: item.parentesco || '',
                    data: dH.data,
                    hora: dH.hora,
                    texto: item.relato || '',
                    digitador: item.digitador || 'NÃO INFORMADO'
                };
            });
        }

        function construirTimelineHtml(dados, fallbackCard) {
            var dCd   = (fallbackCard && fallbackCard.dataset) ? fallbackCard.dataset : {};
            var ocorr = (dados && dados.ocorrencia) ? dados.ocorrencia : {};
            var envs  = (dados && Array.isArray(dados.envolvidos)) ? dados.envolvidos : [];

            var idOcorr     = ocorr.id || dCd.id || '';
            var codigoAluno = ocorr.aluno_codigo || dCd.codigo || '—';
            var nomeAluno   = ocorr.aluno_nome || dCd.nome || '—';
            var statusVig   = ocorr.status_vigente || dCd.status || '—';

            statusVigenteImp = statusVig;

            var tlId  = pegarElemento('tl-res-id');
            var tlCod = pegarElemento('tl-res-codigo');
            var tlSt  = pegarElemento('tl-res-status');
            var tlNm  = pegarElemento('tl-res-nome');

            if (tlId) tlId.textContent = '#' + idOcorr;
            if (tlCod) tlCod.textContent = codigoAluno;
            if (tlSt) tlSt.textContent = statusVig;
            if (tlNm) tlNm.textContent = nomeAluno;
            if (tlQtdPill) tlQtdPill.textContent = envs.length + ' envolvido(s)';

            eventosImp = montarEventosImp(envs);

            if (!envs.length) {
                return ''
                    + '<div class="tl-vazio">'
                    + '  <i class="fa fa-info-circle"></i>'
                    + '  Esta ocorrência ainda não possui envolvidos registrados. Utilize "Lançar envolvido" abaixo para registrar o primeiro.'
                    + '</div>';
            }

            var itens = envs.map(function (item, idx) {
                var seq    = item.sequencia || (idx + 1);
                var relato = item.relato
                    ? '<div class="tl-comentario">' + escaparHtml(item.relato) + '</div>'
                    : '<div class="tl-comentario vazio">SEM RELATO REGISTRADO.</div>';

                return ''
                    + '<div class="tl-item envolvido">'
                    + '  <div class="tl-ponto" title="Envolvido #' + seq + '">' + seq + '</div>'
                    + '  <div class="tl-cartao">'
                    + '    <div class="tl-topo">'
                    + '      <div class="tl-etapa-grupo">'
                    + '        <span class="tl-etapa-tag">' + escaparHtml(item.nome || 'NÃO INFORMADO') + '</span>'
                    + '      </div>'
                    + '      <span class="tl-data-hora"><i class="fa fa-clock-o" aria-hidden="true"></i> ' + escaparHtml(item.created_at_fmt || '—') + '</span>'
                    + '    </div>'
                    + '    <div class="tl-transicao">'
                    + '      <span class="tp-badge"><i class="fa fa-user-tag" aria-hidden="true"></i> ' + escaparHtml(item.tipo || 'NÃO INFORMADO') + '</span>'
                    + (item.parentesco ? '<span class="tp-badge tp-leve"><i class="fa fa-heart" aria-hidden="true"></i> ' + escaparHtml(item.parentesco) + '</span>' : '')
                    + '    </div>'
                    + relato
                    + '    <div class="tl-rodape">'
                    + '      <span class="tl-autor"><i class="fa fa-user-circle" aria-hidden="true"></i> DIGITADOR: ' + escaparHtml(item.digitador || 'NÃO INFORMADO') + '</span>'
                    + '      <span class="tl-rodape-dir">'
                    + '        <span>REGISTRO #' + escaparHtml(item.id || seq) + '</span>'
                    + '        <button type="button" class="btn-imprimir-envolvido" data-idx="' + idx + '" title="Imprimir este envolvido (PDF)" aria-label="Imprimir envolvido #' + seq + '"><i class="fa fa-print" aria-hidden="true"></i></button>'
                    + '      </span>'
                    + '    </div>'
                    + '  </div>'
                    + '</div>';
            }).join('');

            return '<div class="tl-container">' + itens + '</div>';
        }

        function tentarParseJson(texto) {
            if (!texto) return null;
            var limpo = String(texto).replace(/^\uFEFF/, '').trim();
            try {
                return JSON.parse(limpo);
            } catch (e1) {
                var match = limpo.match(/\{[\s\S]*\}|\[[\s\S]*\]/);
                if (match) {
                    try {
                        return JSON.parse(match[0]);
                    } catch (e2) {
                        return null;
                    }
                }
                return null;
            }
        }

        async function buscarJsonSeguro(url, paramsObj) {
            var params = new URLSearchParams(paramsObj);
            var urlsParaTentar = [];

            var sep = url.indexOf('?') >= 0 ? '&' : '?';
            urlsParaTentar.push(url + sep + params.toString());

            try {
                var urlAlt = new URL(window.location.href);
                if (urlAlt.pathname.indexOf('blank.php') >= 0 && !urlAlt.searchParams.get('pagina')) {
                    urlAlt.searchParams.set('pagina', 'ocorrencias/envolvidos');
                }
                params.forEach(function (v, k) { urlAlt.searchParams.set(k, v); });
                urlsParaTentar.push(urlAlt.toString());
            } catch (eUrl) {
            }

            var ultimoErro = new Error('Falha ao consultar dados.');
            for (var i = 0; i < urlsParaTentar.length; i++) {
                try {
                    var resp = await fetch(urlsParaTentar[i], {
                        credentials: 'same-origin',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json, text/plain, */*'
                        }
                    });
                    var texto = await resp.text();
                    var parsed = tentarParseJson(texto);
                    if (parsed !== null) {
                        return parsed;
                    }
                    ultimoErro = new Error('Resposta não-JSON (HTTP ' + resp.status + ')');
                } catch (errFetch) {
                    ultimoErro = errFetch;
                }
            }
            throw ultimoErro;
        }

        async function abrirModalTimeline(cardEl) {
            if (!cardEl || !modalTimeline) return;
            var meuSeq = ++seqTimeline;
            cardTimeline = cardEl;
            var d = cardEl.dataset || {};

            eventosImp = [];
            statusVigenteImp = '';

            var tlId  = pegarElemento('tl-res-id');
            var tlCod = pegarElemento('tl-res-codigo');
            var tlSt  = pegarElemento('tl-res-status');
            var tlNm  = pegarElemento('tl-res-nome');

            if (tlId) tlId.textContent = '#' + (d.id || '');
            if (tlCod) tlCod.textContent = d.codigo || '—';
            if (tlSt) tlSt.textContent = d.status || '—';
            if (tlNm) tlNm.textContent = d.nome || '—';
            if (tlQtdPill) tlQtdPill.textContent = 'Carregando...';

            if (tlConteudo) {
                tlConteudo.innerHTML = '<div class="tl-vazio"><i class="fa fa-spinner fa-spin"></i> Carregando envolvidos da ocorrência...</div>';
            }

            exibirModalBackdrop(modalTimeline);

            try {
                var dados = await buscarJsonSeguro(ENDPOINT_ENVOLVIDO, {
                    ajax: '1',
                    historico: '1',
                    ocorrencia: d.id
                });

                if (!ativaInstancia || meuSeq !== seqTimeline) return;

                if (dados && dados.sucesso) {
                    if (tlConteudo) tlConteudo.innerHTML = construirTimelineHtml(dados, cardEl);
                } else {
                    if (tlQtdPill) tlQtdPill.textContent = '0 envolvido(s)';
                    if (tlConteudo) {
                        tlConteudo.innerHTML = '<div class="tl-vazio"><i class="fa fa-exclamation-triangle"></i> ' + escaparHtml((dados && dados.mensagem) || 'Não foi possível carregar os envolvidos.') + '</div>';
                    }
                }
            } catch (err) {
                if (!ativaInstancia || meuSeq !== seqTimeline) return;
                if (tlQtdPill) tlQtdPill.textContent = '0 envolvido(s)';
                if (tlConteudo) {
                    tlConteudo.innerHTML = '<div class="tl-vazio"><i class="fa fa-exclamation-triangle"></i> Erro de comunicação ao carregar os envolvidos.</div>';
                }
            }
        }

        var CSS_IMP = ''
            + ':root { --navy: #12355f; --navy-2: #1d4b82; --ice: #eaf1fb; --sky: #d1eaf9; --line: #d3deee; --muted: #5d6f8c; --swoosh: #4d77b0; }'
            + '* { box-sizing: border-box; margin: 0; padding: 0; }'
            + '@page { size: A4; margin: 12mm; }'
            + 'html, body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }'
            + 'body { font-family: "Plus Jakarta Sans", system-ui, -apple-system, sans-serif; color: var(--navy); font-size: 11px; line-height: 1.5; }'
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
            + '.bloco h3 { font-size: 12px; font-weight: 800; word-break: break-word; }'
            + '.bloco .q { font-size: 9.5px; font-weight: 600; color: var(--muted); font-variant-numeric: tabular-nums; }'
            + '.st { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-top: 7px; }'
            + '.chip { padding: 2px 8px; border-radius: 999px; font-size: 8.5px; font-weight: 700; letter-spacing: .03em; background: var(--ice); color: var(--muted); border: 1px solid var(--line); }'
            + '.chip.novo { background: var(--sky); color: var(--navy); border-color: #a9cdea; }'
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

        function blocoImpEnvolvido(ev) {
            var h = '<section class="bloco">';
            h += '<h3>' + escaparHtml(ev.nome) + '</h3>';
            h += '<div class="q">' + escaparHtml(ev.data) + ' às ' + escaparHtml(ev.hora) + '</div>';
            h += '<div class="st"><span class="chip novo">' + escaparHtml(ev.tipo) + '</span>';
            if (ev.parentesco) h += '<span class="chip">' + escaparHtml(ev.parentesco) + '</span>';
            h += '</div>';
            h += '<div class="det">'
                + '<div><span>Registro</span><b>#' + escaparHtml(ev.id) + '</b></div>'
                + '<div><span>Tipo</span><b>' + escaparHtml(ev.tipo) + '</b></div>'
                + '<div><span>Parentesco</span><b>' + escaparHtml(ev.parentesco || '—') + '</b></div>'
                + '</div>';
            h += '<div class="rot">Relato</div><p class="texto">' + escaparHtml(ev.texto || 'Sem relato registrado.') + '</p>';
            h += '<div class="autor">Digitado por <b>' + escaparHtml(ev.digitador) + '</b></div>';
            return h + '</section>';
        }

        function imprimirEnvolvidosComResumo(lista, subtitulo, metaExtra) {
            if (!Array.isArray(lista) || !lista.length) {
                popupJuridico({ icon: 'info', title: 'Nada para imprimir', text: 'Não há envolvidos disponíveis para impressão.' });
                return;
            }
            var d = (cardTimeline && cardTimeline.dataset) ? cardTimeline.dataset : {};
            var meta = metaExtra || {};
            var idOcorr   = meta.id || d.id || '';
            var codAluno  = meta.codigo || d.codigo || '—';
            var gravidade = meta.gravidade || d.gravidade || '—';
            var criado    = meta.criado || d.criado || '—';
            var nomeAluno = meta.nome || d.nome || '—';
            var status    = meta.status || statusVigenteImp || d.status || '';
            var campo = function (rot) { return '<div class="campo">' + rot + ' <i></i></div>'; };

            var html = '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8">'
                + '<title>Envolvidos — Protocolo ' + escaparHtml(idOcorr) + '</title>'
                + '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">'
                + '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">'
                + '<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">'
                + '<style>' + CSS_IMP + '</style></head><body>'
                + '<header class="cab"><div class="logo"><div class="mark"><i class="fa fa-gavel"></i></div><span>Jurídico CSSG</span></div>'
                + '<div class="emit">Emitido em ' + escaparHtml(agoraFormatadoBr()) + '<br>por ' + escaparHtml(USUARIO_IMP) + '</div></header>'
                + '<div class="titulo"><h1>Envolvidos do Processo</h1><p>' + escaparHtml(subtitulo) + '</p></div>'
                + '<div class="resumo">'
                + '<div><span>Protocolo</span><b>' + escaparHtml(idOcorr || '—') + '</b></div>'
                + '<div><span>Código</span><b>' + escaparHtml(codAluno) + '</b></div>'
                + '<div><span>Gravidade</span><b>' + escaparHtml(gravidade) + '</b></div>'
                + '<div><span>Data e hora do fato</span><b>' + escaparHtml(criado) + '</b></div>'
                + '<div class="dois"><span>Aluno</span><b>' + escaparHtml(nomeAluno) + '</b></div>'
                + '<div class="dois"><span>Status vigente</span><b>' + escaparHtml(status || '—') + '</b></div>'
                + '</div>'
                + lista.map(blocoImpEnvolvido).join('')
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
            fr.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0.01;pointer-events:none;';
            document.body.appendChild(fr);

            var impresso = false;
            var dispararPrint = function () {
                if (impresso) return;
                impresso = true;
                try {
                    var win = fr.contentWindow;
                    if (!win) throw new Error('Janela de impressão indisponível');
                    win.focus();
                    win.print();
                } catch (err) {
                    try {
                        var pop = window.open('', '_blank', 'width=900,height=700');
                        if (pop) {
                            pop.document.open();
                            pop.document.write(html);
                            pop.document.close();
                            pop.focus();
                            setTimeout(function () { pop.print(); }, 250);
                            return;
                        }
                    } catch (err2) {
                    }
                    popupJuridico({ icon: 'error', title: 'Erro', text: 'Não foi possível abrir a impressão.' });
                }
            };

            try {
                var doc = fr.contentDocument || (fr.contentWindow && fr.contentWindow.document);
                if (doc) {
                    doc.open();
                    doc.write(html);
                    doc.close();
                    var prontas = (doc.fonts && doc.fonts.ready) ? doc.fonts.ready : Promise.resolve();
                    prontas.then(function () { setTimeout(dispararPrint, 120); }, function () { setTimeout(dispararPrint, 120); });
                    setTimeout(dispararPrint, 2500);
                    return;
                }
            } catch (eWrite) {
            }

            fr.onload = function () {
                setTimeout(dispararPrint, 120);
            };
            fr.srcdoc = html;
            setTimeout(dispararPrint, 2500);
        }

        function imprimirEnvolvidos(lista, subtitulo) {
            var d = (cardTimeline && cardTimeline.dataset) ? cardTimeline.dataset : {};
            imprimirEnvolvidosComResumo(lista, subtitulo, {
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

            if ((parseInt(d.envolvidos, 10) || 0) <= 0) {
                popupJuridico({
                    icon: 'info',
                    title: 'Nada para imprimir',
                    text: 'Esta ocorrência ainda não possui envolvidos registrados.'
                });
                return;
            }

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
                var dados = await buscarJsonSeguro(ENDPOINT_ENVOLVIDO, {
                    ajax: '1',
                    historico: '1',
                    ocorrencia: d.id
                });
                restaurarBotao();

                if (!dados || !dados.sucesso) {
                    popupJuridico({
                        icon: 'error',
                        title: 'Erro ao imprimir',
                        text: (dados && dados.mensagem) || 'Não foi possível carregar os dados para impressão.'
                    });
                    return;
                }

                var eventos = montarEventosImp(dados.envolvidos);
                if (!eventos.length) {
                    popupJuridico({
                        icon: 'info',
                        title: 'Nada para imprimir',
                        text: 'Esta ocorrência ainda não possui envolvidos registrados.'
                    });
                    return;
                }

                var oc = dados.ocorrencia || {};
                var n  = eventos.length;
                imprimirEnvolvidosComResumo(
                    eventos,
                    'Relatório completo — ' + n + (n === 1 ? ' envolvido' : ' envolvidos'),
                    {
                        id: oc.id || d.id || '',
                        codigo: oc.aluno_codigo || d.codigo || '',
                        gravidade: oc.gravidade || d.gravidade || '',
                        criado: oc.created_at_fmt || d.criado || '',
                        nome: oc.aluno_nome || d.nome || '',
                        status: oc.status_vigente || d.status || ''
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
                if (url.pathname.indexOf('blank.php') >= 0 && !url.searchParams.get('pagina')) {
                    url.searchParams.set('pagina', 'ocorrencias/envolvidos');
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

            if (!gridContainer) return;

            if (!registros.length) {
                gridContainer.innerHTML = '<div class="estado-vazio"><i class="fa fa-folder-open-o"></i> Nenhuma ocorrência jurídica encontrada para os filtros informados.</div>';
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
                var ultEnv    = escaparHtml(reg.ultimo_envolvido_fmt || '—');
                var usuario   = escaparHtml(reg.ultimo_usuario || '—');
                var qtd       = parseInt(reg.qtd_envolvidos, 10) || 0;
                var padrao    = fotoPadraoPorSexo(reg.aluno_sexo);
                var fotoSrc   = escaparHtml(reg.foto_url || padrao);
                var padraoEsc = escaparHtml(padrao);

                return ''
                    + '<article class="jur-ocorrencia-card" data-id="' + id + '" data-codigo="' + codigo + '" data-nome="' + nome + '" data-tipo="' + tipo + '" data-gravidade="' + escaparHtml(reg.gravidade) + '" data-status="' + status + '" data-criado="' + criado + '" data-envolvidos="' + qtd + '">'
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
                    + '        <span class="qtd-pill ' + (qtd > 0 ? 'tem' : '') + '" title="Quantidade de envolvidos">' + qtd + '</span>'
                    + '        <button type="button" class="btn-icone-acao btn-icone-visualizar btn-visualizar-envolvidos" data-tooltip="Visualizar envolvidos" aria-label="Visualizar envolvidos"><i class="fa fa-desktop" aria-hidden="true"></i></button>'
                    + '        <button type="button" class="btn-icone-acao btn-icone-imprimir-card btn-imprimir-card" data-tooltip="Imprimir envolvidos" aria-label="Imprimir envolvidos"><i class="fa fa-print" aria-hidden="true"></i></button>'
                    + '      </div>'
                    + '    </div>'
                    + '    <div class="jur-oc-datas">'
                    + '      <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-calendar-plus-o"></i> Criação:</span><span class="jur-oc-data-val">' + criado + '</span></div>'
                    + '      <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-clock-o"></i> Último envolvido:</span><span class="jur-oc-data-val">' + ultEnv + '</span></div>'
                    + '      <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-user-o"></i> Último usuário:</span><span class="jur-oc-usuario-val">' + usuario + '</span></div>'
                    + '    </div>'
                    + '  </div>'
                    + '</article>';
            }).join('');

            gridContainer.innerHTML = '<div class="jur-cards-grid">' + cardsHtml + '</div>';
            renderizarPaginacao(registros.length);
        }

        function irParaPagina(novaPagina) {
            var totalPaginas = Math.max(1, Math.ceil(todosRegistros.length / porPagina));
            paginaCorrente = Math.min(totalPaginas, Math.max(1, parseInt(novaPagina, 10) || 1));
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

            var paramsObj = { ajax: '1' };
            if (alunoVal !== '')  paramsObj.aluno = alunoVal;
            if (statusVal !== '') paramsObj.status = statusVal;

            try {
                var dados = await buscarJsonSeguro(ENDPOINT_ENVOLVIDO, paramsObj);
                if (!ativaInstancia || meuSeq !== seqReq) return;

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
                if (!ativaInstancia || meuSeq !== seqReq) return;
                todosRegistros = [];
                if (paginacaoCont) paginacaoCont.innerHTML = '';
                if (gridContainer) {
                    gridContainer.innerHTML = '<div class="estado-vazio"><i class="fa fa-exclamation-triangle"></i> Erro de comunicação ao filtrar ocorrências.</div>';
                }
            }
        }

        function limparFiltros() {
            if (inputAluno) inputAluno.value = '';
            if (selectStatus) selectStatus.value = '';
            consultarLista(true);
            if (inputAluno) inputAluno.focus();
        }

        async function salvarEnvolvido(event) {
            event.preventDefault();

            if (!campoOcorId || !campoOcorId.value.trim()) {
                popupJuridico({
                    icon: 'warning',
                    title: 'Processo não selecionado',
                    text: 'Selecione um processo válido na listagem.'
                });
                return;
            }

            var faltando = [];
            if (!campoTipo || !campoTipo.value) faltando.push('Tipo do envolvido');
            if (!campoNome || !campoNome.value.trim()) faltando.push('Nome completo do envolvido');
            if (faltando.length) {
                popupJuridico({
                    icon: 'warning',
                    title: 'Campos obrigatórios',
                    text: 'Preencha: ' + faltando.join(', ') + '.'
                }).then(function () {
                    ((!campoTipo || !campoTipo.value) ? campoTipo : campoNome)?.focus();
                });
                return;
            }

            if (btnSalvar) btnSalvar.disabled = true;
            if (btnSalvarTxt) btnSalvarTxt.textContent = 'Gravando...';

            var restaurar = function () {
                if (btnSalvar) btnSalvar.disabled = false;
                if (btnSalvarTxt) btnSalvarTxt.textContent = 'Gravar Envolvido';
            };

            try {
                var resp = await fetch(ENDPOINT_ENVOLVIDO, {
                    method: 'POST',
                    body: new FormData(formEnvolvido),
                    credentials: 'same-origin'
                });
                var texto = await resp.text();

                restaurar();

                var dados = tentarParseJson(texto);
                if (!dados) {
                    popupJuridico({
                        icon: 'error',
                        title: 'Resposta inválida do servidor (HTTP ' + resp.status + ')',
                        html: '<div style="text-align:left;font-size:12px;max-height:260px;overflow:auto;white-space:pre-wrap;">'
                            + escaparHtml(texto.slice(0, 1200)) + '</div>'
                    });
                    console.error('Resposta bruta do servidor:', texto);
                    return;
                }

                if (dados && (dados.status === 'success' || dados.sucesso)) {
                    var protocolo  = campoOcorId.value;
                    var idAlterado = parseInt(protocolo, 10) || 0;
                    var totalEnv   = parseInt(dados.total, 10) || 0;

                    todosRegistros = todosRegistros.map(function (item) {
                        if (parseInt(item.id, 10) === idAlterado) {
                            return Object.assign({}, item, {
                                qtd_envolvidos: totalEnv,
                                ultimo_envolvido_fmt: dados.created_at_fmt || item.ultimo_envolvido_fmt,
                                ultimo_usuario: USUARIO_IMP || item.ultimo_usuario
                            });
                        }
                        return item;
                    });

                    renderizarCards(todosRegistros);
                    fecharModalEnvolvido();

                    popupJuridico({
                        icon: 'success',
                        title: 'Envolvido registrado',
                        text: dados.mensagem || ('Envolvido #' + dados.id + ' gravado no protocolo ' + protocolo + ' com sucesso.')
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
        }

        function onDocClick(e) {
            if (!ativaInstancia) return;
            var target = e.target;
            if (!target || !target.closest) return;

            var btnPag = target.closest('[data-pagina]');
            if (btnPag && root.contains(btnPag) && !btnPag.disabled) {
                e.preventDefault();
                e.stopPropagation();
                irParaPagina(btnPag.getAttribute('data-pagina'));
                return;
            }

            var btnVer = target.closest('.btn-visualizar-envolvidos');
            if (btnVer && root.contains(btnVer)) {
                e.preventDefault();
                e.stopPropagation();
                var cardVis = btnVer.closest('.jur-ocorrencia-card');
                if (cardVis && cardVis.dataset && cardVis.dataset.id) {
                    abrirModalTimeline(cardVis);
                }
                return;
            }

            var btnImpCard = target.closest('.btn-imprimir-card');
            if (btnImpCard && root.contains(btnImpCard)) {
                e.preventDefault();
                e.stopPropagation();
                var cardImp = btnImpCard.closest('.jur-ocorrencia-card');
                if (cardImp && cardImp.dataset && cardImp.dataset.id) {
                    imprimirHistoricoCompletoDoCard(cardImp, btnImpCard);
                }
                return;
            }

            var btnImp = target.closest('.btn-imprimir-envolvido');
            if (btnImp && modalTimeline && modalTimeline.contains(btnImp)) {
                e.preventDefault();
                e.stopPropagation();
                var ev = eventosImp[parseInt(btnImp.dataset.idx, 10)];
                if (ev) {
                    imprimirEnvolvidos([ev], 'Envolvido #' + ev.sequencia + ' — ' + ev.nome);
                }
                return;
            }

            if (target.closest('#btn-imprimir-historico')) {
                e.preventDefault();
                e.stopPropagation();
                if (!eventosImp.length) {
                    popupJuridico({
                        icon: 'info',
                        title: 'Nada para imprimir',
                        text: 'Aguarde o carregamento dos envolvidos.'
                    });
                    return;
                }
                var n = eventosImp.length;
                imprimirEnvolvidos(eventosImp, 'Relatório completo — ' + n + (n === 1 ? ' envolvido' : ' envolvidos'));
                return;
            }

            if (target.closest('#btn-fechar-modal') || target.closest('#btn-cancelar-modal') || e.target === modalEnvolvido) {
                fecharModalEnvolvido();
                return;
            }

            if (target.closest('#btn-fechar-timeline') || target.closest('#btn-fechar-timeline-rodape') || e.target === modalTimeline) {
                fecharModalTimeline();
                return;
            }

            if (target.closest('#btn-lancar-da-timeline')) {
                e.preventDefault();
                e.stopPropagation();
                var cardAlvo = cardTimeline;
                fecharModalTimeline();
                if (cardAlvo && cardAlvo.dataset && cardAlvo.dataset.id) {
                    abrirModalEnvolvido(cardAlvo);
                }
                return;
            }

            if (target.closest('#btn-limpar-filtros')) {
                e.preventDefault();
                e.stopPropagation();
                limparFiltros();
            }
        }

        function onSubmitFiltros(e) {
            if (!ativaInstancia) return;
            if (e.target && e.target.id === 'form-filtros' && root.contains(e.target)) {
                e.preventDefault();
                clearTimeout(timerFiltro);
                consultarLista(true);
            }
        }

        function onInputFilter(e) {
            if (!ativaInstancia) return;
            if (e.target && e.target.id === 'filtro-aluno' && root.contains(e.target)) {
                clearTimeout(timerFiltro);
                timerFiltro = setTimeout(function () { consultarLista(true); }, 260);
            }
        }

        function onChangeFilter(e) {
            if (!ativaInstancia) return;
            if (e.target && e.target.id === 'filtro-status' && root.contains(e.target)) {
                clearTimeout(timerFiltro);
                consultarLista(true);
            }
        }

        function onDocMouseOver(e) {
            if (!ativaInstancia) return;
            var btn = e.target && e.target.closest ? e.target.closest('.btn-icone-acao') : null;
            if (btn && root.contains(btn)) posicionarTooltip(btn);
        }

        function onDocFocusIn(e) {
            if (!ativaInstancia) return;
            var btn = e.target && e.target.closest ? e.target.closest('.btn-icone-acao') : null;
            if (btn && root.contains(btn)) posicionarTooltip(btn);
        }

        function onKeyDown(e) {
            if (!ativaInstancia) return;
            if (e.key === 'Escape' && (typeof Swal === 'undefined' || !Swal.isVisible())) {
                if (modalEnvolvido && modalEnvolvido.classList.contains('open')) {
                    fecharModalEnvolvido();
                } else if (modalTimeline && modalTimeline.classList.contains('open')) {
                    fecharModalTimeline();
                }
            }
        }

        renderizarCards(todosRegistros);

        document.addEventListener('click', onDocClick);
        document.addEventListener('submit', onSubmitFiltros);
        document.addEventListener('input', onInputFilter);
        document.addEventListener('change', onChangeFilter);
        document.addEventListener('mouseover', onDocMouseOver);
        document.addEventListener('focusin', onDocFocusIn);
        document.addEventListener('keydown', onKeyDown);
        if (formEnvolvido) formEnvolvido.addEventListener('submit', salvarEnvolvido);

        window.__jurEnvolvidosCleanup = function () {
            ativaInstancia = false;
            clearTimeout(timerFiltro);
            clearInterval(relogioDig);
            document.removeEventListener('click', onDocClick);
            document.removeEventListener('submit', onSubmitFiltros);
            document.removeEventListener('input', onInputFilter);
            document.removeEventListener('change', onChangeFilter);
            document.removeEventListener('mouseover', onDocMouseOver);
            document.removeEventListener('focusin', onDocFocusIn);
            document.removeEventListener('keydown', onKeyDown);
            if (formEnvolvido) formEnvolvido.removeEventListener('submit', salvarEnvolvido);
            if (root) {
                delete root.dataset.envInit;
                delete root.dataset.envInst;
            }
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciarModuloEnvolvidos);
    } else {
        iniciarModuloEnvolvidos();
    }
    setTimeout(iniciarModuloEnvolvidos, 0);
    setTimeout(iniciarModuloEnvolvidos, 120);
})();