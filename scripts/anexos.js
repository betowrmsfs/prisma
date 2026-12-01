/**
 * PRISMA - Anexos de Ocorrências Jurídicas
 * Local: /prisma/scripts/anexos.js
 */
(function () {
    'use strict';

    function lerConfiguracaoInicial() {
        var el = document.getElementById('jur-anexos-config');
        if (!el) return {};
        try {
            return JSON.parse(el.textContent || '{}');
        } catch (e) {
            return {};
        }
    }

    function iniciarModuloAnexos() {
        var root = document.getElementById('jurAnexosRoot');
        if (!root) return;

        var foucGuard = document.getElementById('jur-anexos-fouc-guard');
        if (foucGuard) foucGuard.remove();
        root.style.opacity = '1';

        if (root.dataset.anxInit === '1') return;

        if (typeof window.__jurAnexosCleanup === 'function') {
            window.__jurAnexosCleanup();
        }
        root.dataset.anxInit = '1';

        var cfg                  = lerConfiguracaoInicial();
        var ENDPOINT_ANEXO       = cfg.endpoint || '/prisma/paginas/ocorrencias/anexos.php';
        var USUARIO_IMP          = cfg.usuarioImp || 'USUÁRIO JURÍDICO';
        var EXTENSOES_PERMITIDAS = Array.isArray(cfg.extensoesPermitidas) ? cfg.extensoesPermitidas : [];
        var LIMITE_BYTES         = Number(cfg.limiteBytes) || (20 * 1024 * 1024);
        var LIMITE_TXT           = cfg.limiteTxt || '20 MB';
        var porPagina            = Number(cfg.porPagina) || 2;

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

        var inputAluno     = root.querySelector('#filtro-aluno');
        var selectStatus   = root.querySelector('#filtro-status');
        var gridContainer  = root.querySelector('#grid-ocorrencias');
        var paginacaoCont  = root.querySelector('#paginacao-ocorrencias');
        var totalTxt       = root.querySelector('#total-txt');
        var totalAnexosTxt = root.querySelector('#total-anexos-txt');

        var modalAnexo     = document.getElementById('modal-anexo');
        var formAnexo      = document.getElementById('form-anexo');
        var campoOcorId    = document.getElementById('ocorrencia-id');
        var campoDescr     = document.getElementById('descricao-anexo');
        var campoCont      = document.getElementById('descricao-contador');
        var campoDtDig     = document.getElementById('data-digitacao');
        var dropArea       = document.getElementById('anexo-drop');
        var inputArquivo   = document.getElementById('anexo-arquivo');
        var boxSel         = document.getElementById('anexo-sel');
        var progBox        = document.getElementById('anexo-prog');
        var progBar        = document.getElementById('anexo-prog-bar');
        var btnSalvar      = document.getElementById('btn-salvar-anexo');
        var btnSalvarTxt   = document.getElementById('btn-salvar-txt');

        var modalTimeline  = document.getElementById('modal-timeline');
        var tlConteudo     = document.getElementById('tl-conteudo');
        var tlQtdPill      = document.getElementById('tl-qtd-pill');

        document.querySelectorAll('body > #modal-anexo').forEach(function (el) {
            if (el !== modalAnexo) el.remove();
        });
        document.querySelectorAll('body > #modal-timeline').forEach(function (el) {
            if (el !== modalTimeline) el.remove();
        });

        if (modalAnexo && modalAnexo.parentElement !== document.body) {
            document.body.appendChild(modalAnexo);
        }
        if (modalTimeline && modalTimeline.parentElement !== document.body) {
            document.body.appendChild(modalTimeline);
        }

        var todosRegistros   = Array.isArray(cfg.registrosIniciais) ? cfg.registrosIniciais : [];
        var paginaCorrente   = Number(cfg.paginaAtual) || 1;
        var timerFiltro      = null;
        var seqReq           = 0;
        var seqTimeline      = 0;
        var cardTimeline     = null;
        var relogioDig       = null;
        var anexosImp        = [];
        var statusVigenteImp = '';
        var arquivoAtual     = null;
        var envioXhr         = null;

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
            var totalAnxs   = registros.reduce(function (acc, r) {
                return acc + (parseInt(r.qtd_anexos, 10) || 0);
            }, 0);
            if (totalTxt) totalTxt.textContent = totalOcorrs + ' registro(s)';
            if (totalAnexosTxt) totalAnexosTxt.textContent = totalAnxs + ' anexo(s)';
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

        function extDe(nome) {
            var i = String(nome || '').lastIndexOf('.');
            return i >= 0 ? String(nome).slice(i + 1).toLowerCase() : '';
        }

        function iconeExt(ext) {
            if (ext === 'pdf') return 'fa-file-pdf-o';
            if (['doc', 'docx', 'odt'].indexOf(ext) >= 0) return 'fa-file-word-o';
            if (['xls', 'xlsx'].indexOf(ext) >= 0) return 'fa-file-excel-o';
            if (['jpg', 'jpeg', 'png', 'webp'].indexOf(ext) >= 0) return 'fa-file-image-o';
            if (ext === 'txt') return 'fa-file-text-o';
            if (ext === 'mp3') return 'fa-file-audio-o';
            if (ext === 'mp4') return 'fa-file-video-o';
            return 'fa-file-o';
        }

        function fmtBytesJs(b) {
            if (b < 1024) return b + ' B';
            var u = ['KB', 'MB', 'GB'];
            var v = b, i = -1;
            do { v /= 1024; i++; } while (v >= 1024 && i < 2);
            return v.toFixed(v < 10 ? 1 : 0).replace('.', ',') + ' ' + u[i];
        }

        function definirArquivo(f) {
            if (!f) return;
            var ext = extDe(f.name);
            if (EXTENSOES_PERMITIDAS.indexOf(ext) < 0) {
                popupJuridico({
                    icon: 'warning',
                    title: 'Tipo não permitido',
                    text: 'Envie um arquivo ' + EXTENSOES_PERMITIDAS.map(function (x) { return x.toUpperCase(); }).join(', ') + '.'
                });
                return;
            }
            if (f.size <= 0) {
                popupJuridico({ icon: 'warning', title: 'Arquivo vazio', text: 'O arquivo selecionado não tem conteúdo.' });
                return;
            }
            if (f.size > LIMITE_BYTES) {
                popupJuridico({
                    icon: 'warning',
                    title: 'Arquivo muito grande',
                    text: 'O arquivo tem ' + fmtBytesJs(f.size) + '; o limite é ' + LIMITE_TXT + '.'
                });
                return;
            }
            arquivoAtual = f;
            document.getElementById('arq-nome').textContent = f.name;
            document.getElementById('arq-tam').textContent  = fmtBytesJs(f.size) + ' · ' + ext.toUpperCase();
            document.getElementById('arq-ico').innerHTML    = '<i class="fa ' + iconeExt(ext) + '"></i>';
            dropArea.hidden = true;
            boxSel.hidden   = false;
        }

        function limparArquivo() {
            arquivoAtual = null;
            if (inputArquivo) inputArquivo.value = '';
            if (boxSel) boxSel.hidden = true;
            if (dropArea) dropArea.hidden = false;
            if (progBox) progBox.hidden = true;
            if (progBar) progBar.style.width = '0';
        }

        function abrirModalAnexo(cardEl) {
            if (!cardEl || !modalAnexo) return;
            var d = cardEl.dataset || {};

            document.getElementById('res-id').textContent = '#' + (d.id || '');
            document.getElementById('res-codigo').textContent = d.codigo || '—';
            document.getElementById('res-grav-tipo').textContent = (d.gravidade || '—') + ' • ' + (d.tipo || '—');
            document.getElementById('res-nome').textContent = d.nome || '—';

            if (formAnexo) formAnexo.reset();
            limparArquivo();
            if (campoCont) campoCont.textContent = '0';
            if (campoOcorId) campoOcorId.value = d.id || '';
            iniciarRelogioDigitacao();

            modalAnexo.classList.add('open');
            modalAnexo.setAttribute('aria-hidden', 'false');
            atualizarEstadosCorpoModal();
            if (dropArea) dropArea.focus();
        }

        function fecharModalAnexo() {
            if (envioXhr) return;
            clearInterval(relogioDig);
            if (modalAnexo) {
                modalAnexo.classList.remove('open');
                modalAnexo.setAttribute('aria-hidden', 'true');
            }
            atualizarEstadosCorpoModal();
            if (formAnexo) formAnexo.reset();
            limparArquivo();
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

        function mapearAnexosImpressao(lista) {
            return (Array.isArray(lista) ? lista : []).map(function (item, idx) {
                var seq = item.sequencia || (idx + 1);
                var dH  = partesDataHora(item.created_at_fmt);
                return {
                    id: item.id || seq,
                    sequencia: seq,
                    nome: item.nome || 'SEM NOME',
                    ext: item.ext || '',
                    tamanho: item.tamanho || '',
                    existe: Boolean(item.existe),
                    data: dH.data,
                    hora: dH.hora,
                    descricao: item.descricao || '',
                    autor: item.autor || 'NÃO INFORMADO'
                };
            });
        }

        function construirTimelineHtml(dados, fallbackCard) {
            var dCd   = (fallbackCard && fallbackCard.dataset) ? fallbackCard.dataset : {};
            var ocorr = (dados && dados.ocorrencia) ? dados.ocorrencia : {};
            var lista = (dados && Array.isArray(dados.anexos)) ? dados.anexos : [];
            var resu  = (dados && dados.resumo) ? dados.resumo : {};

            var idOcorr     = ocorr.id || dCd.id || '';
            var codigoAluno = ocorr.aluno_codigo || dCd.codigo || '—';
            var nomeAluno   = ocorr.aluno_nome || dCd.nome || '—';
            var statusVig   = ocorr.status_vigente || dCd.status || '—';

            statusVigenteImp = statusVig;

            document.getElementById('tl-res-id').textContent     = '#' + idOcorr;
            document.getElementById('tl-res-codigo').textContent = codigoAluno;
            document.getElementById('tl-res-status').textContent = statusVig;
            document.getElementById('tl-res-nome').textContent   = nomeAluno;
            tlQtdPill.textContent = lista.length + ' anexo(s)' + (resu.tamanho ? ' · ' + resu.tamanho : '');

            anexosImp = mapearAnexosImpressao(lista);

            if (!lista.length) {
                return ''
                    + '<div class="tl-vazio">'
                    + '  <i class="fa fa-info-circle"></i>'
                    + '  Esta ocorrência ainda não possui anexos registrados. Utilize "Novo anexo" abaixo para enviar o primeiro arquivo.'
                    + '</div>';
            }

            var itens = lista.map(function (item, idx) {
                var seq     = item.sequencia || (idx + 1);
                var detalhe = item.descricao
                    ? '<div class="tl-comentario">' + escaparHtml(item.descricao) + '</div>'
                    : '<div class="tl-comentario vazio">SEM DESCRIÇÃO REGISTRADA.</div>';

                var btnVer = item.ver
                    ? '<a class="btn-acao-anexo" href="' + escaparHtml(item.ver) + '" target="_blank" rel="noopener" title="Abrir anexo #' + seq + '" aria-label="Abrir anexo #' + seq + '"><i class="fa fa-eye" aria-hidden="true"></i></a>'
                    : '';
                var btnBaixar = item.baixar
                    ? '<a class="btn-acao-anexo" href="' + escaparHtml(item.baixar) + '" title="Baixar anexo #' + seq + '" aria-label="Baixar anexo #' + seq + '"><i class="fa fa-download" aria-hidden="true"></i></a>'
                    : '';
                var btnImp = ''
                    + '<button type="button" class="btn-acao-anexo btn-imprimir-anexo" data-idx="' + idx + '" title="Imprimir relatório deste anexo (PDF)" aria-label="Imprimir anexo #' + seq + '">'
                    + '  <i class="fa fa-print" aria-hidden="true"></i>'
                    + '</button>';

                return ''
                    + '<div class="tl-item">'
                    + '  <div class="tl-ponto" title="Anexo #' + seq + '">' + seq + '</div>'
                    + '  <div class="tl-cartao">'
                    + '    <div class="tl-topo">'
                    + '      <span class="tl-etapa-tag"><i class="fa ' + iconeExt(item.ext) + '" aria-hidden="true"></i> ' + escaparHtml(item.nome) + '</span>'
                    + '      <span class="tl-data-hora"><i class="fa fa-desktop" aria-hidden="true"></i> ' + escaparHtml(item.created_at_fmt || '—') + '</span>'
                    + '    </div>'
                    + '    <div class="tl-transicao">'
                    + (item.ext ? '<span class="tp-badge"><i class="fa ' + iconeExt(item.ext) + '" aria-hidden="true"></i> ' + escaparHtml(item.ext) + '</span>' : '')
                    + (item.tamanho ? '<span class="tp-badge tp-leve"><i class="fa fa-hdd-o" aria-hidden="true"></i> ' + escaparHtml(item.tamanho) + '</span>' : '')
                    + (!item.existe ? '<span class="tp-badge tp-alerta"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> Arquivo não encontrado</span>' : '')
                    + '    </div>'
                    + detalhe
                    + '    <div class="tl-rodape">'
                    + '      <span class="tl-autor"><i class="fa fa-user-circle-o" aria-hidden="true"></i> ENVIADO POR: ' + escaparHtml(item.autor || 'NÃO INFORMADO') + '</span>'
                    + '      <span class="tl-rodape-dir">'
                    + '        <span>REGISTRO #' + escaparHtml(item.id || seq) + '</span>'
                    + btnVer + btnBaixar + btnImp
                    + '      </span>'
                    + '    </div>'
                    + '  </div>'
                    + '</div>';
            }).join('');

            return '<div class="tl-container">' + itens + '</div>';
        }

        async function buscarJsonSeguro(url, paramsObj) {
            var params = new URLSearchParams(paramsObj);
            try {
                var resp = await fetch(url + '?' + params.toString(), {
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                var texto = await resp.text();
                return JSON.parse(texto);
            } catch (e) {
                var urlAlt = new URL(window.location.href);
                if (urlAlt.pathname.indexOf('blank.php') >= 0 && !urlAlt.searchParams.get('pagina')) {
                    urlAlt.searchParams.set('pagina', 'ocorrencias/anexo');
                }
                params.forEach(function (v, k) { urlAlt.searchParams.set(k, v); });
                var resp2 = await fetch(urlAlt.toString(), {
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                var texto2 = await resp2.text();
                return JSON.parse(texto2);
            }
        }

        async function abrirModalTimeline(cardEl) {
            if (!cardEl || !modalTimeline) return;
            var meuSeq = ++seqTimeline;
            cardTimeline = cardEl;
            var d = cardEl.dataset || {};

            anexosImp = [];
            statusVigenteImp = '';

            document.getElementById('tl-res-id').textContent     = '#' + (d.id || '');
            document.getElementById('tl-res-codigo').textContent = d.codigo || '—';
            document.getElementById('tl-res-status').textContent = d.status || '—';
            document.getElementById('tl-res-nome').textContent   = d.nome || '—';
            tlQtdPill.textContent = 'Carregando...';

            tlConteudo.innerHTML = '<div class="tl-vazio"><i class="fa fa-spinner fa-spin"></i> Carregando anexos da ocorrência...</div>';

            modalTimeline.classList.add('open');
            modalTimeline.setAttribute('aria-hidden', 'false');
            atualizarEstadosCorpoModal();

            try {
                var dados = await buscarJsonSeguro(ENDPOINT_ANEXO, {
                    ajax: '1',
                    historico: '1',
                    ocorrencia: d.id
                });

                if (meuSeq !== seqTimeline) return;

                if (dados && dados.sucesso) {
                    tlConteudo.innerHTML = construirTimelineHtml(dados, cardEl);
                } else {
                    tlQtdPill.textContent = '0 anexo(s)';
                    tlConteudo.innerHTML = '<div class="tl-vazio"><i class="fa fa-exclamation-triangle"></i> ' + escaparHtml((dados && dados.mensagem) || 'Não foi possível carregar os anexos.') + '</div>';
                }
            } catch (err) {
                if (meuSeq !== seqTimeline) return;
                tlQtdPill.textContent = '0 anexo(s)';
                tlConteudo.innerHTML = '<div class="tl-vazio"><i class="fa fa-exclamation-triangle"></i> Erro de comunicação ao carregar os anexos.</div>';
            }
        }

        async function imprimirCardDireto(cardEl) {
            if (!cardEl || !cardEl.dataset || !cardEl.dataset.id) return;
            var d = cardEl.dataset;

            if ((parseInt(d.anexos, 10) || 0) <= 0) {
                popupJuridico({ icon: 'info', title: 'Nada para imprimir', text: 'Não há anexos disponíveis para impressão.' });
                return;
            }

            try {
                var dados = await buscarJsonSeguro(ENDPOINT_ANEXO, {
                    ajax: '1',
                    historico: '1',
                    ocorrencia: d.id
                });

                if (!dados || !dados.sucesso) {
                    popupJuridico({
                        icon: 'error',
                        title: 'Erro ao consultar anexos',
                        text: (dados && dados.mensagem) || 'Não foi possível obter os anexos para impressão.'
                    });
                    return;
                }

                var listaImp = mapearAnexosImpressao(dados.anexos);
                if (!listaImp.length) {
                    popupJuridico({ icon: 'info', title: 'Nada para imprimir', text: 'Não há anexos disponíveis para impressão.' });
                    return;
                }

                var ocorrDados = dados.ocorrencia || {};
                var n = listaImp.length;
                imprimirAnexos(listaImp, 'Relatório completo — ' + n + (n === 1 ? ' anexo' : ' anexos'), {
                    id: ocorrDados.id || d.id || '',
                    codigo: ocorrDados.aluno_codigo || d.codigo || '',
                    gravidade: ocorrDados.gravidade || d.gravidade || '',
                    criado: ocorrDados.created_at_fmt || d.criado || '',
                    nome: ocorrDados.aluno_nome || d.nome || '',
                    status: ocorrDados.status_vigente || d.status || ''
                });
            } catch (err) {
                popupJuridico({ icon: 'error', title: 'Erro', text: 'Não foi possível carregar os anexos para impressão.' });
            }
        }

        function escHtml(s) {
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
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

        function blocoImpAnexo(ev) {
            var h = '<section class="bloco">';
            h += '<h3>' + escHtml(ev.nome) + '</h3>';
            h += '<div class="q">' + escHtml(ev.data) + ' às ' + escHtml(ev.hora) + '</div>';
            h += '<div class="st">';
            if (ev.ext) h += '<span class="chip novo">' + escHtml(ev.ext.toUpperCase()) + '</span>';
            if (ev.tamanho) h += '<span class="chip">' + escHtml(ev.tamanho) + '</span>';
            if (!ev.existe) h += '<span class="chip">ARQUIVO NÃO ENCONTRADO</span>';
            h += '</div>';
            h += '<div class="det">'
                + '<div><span>Registro</span><b>#' + escHtml(ev.id) + '</b></div>'
                + '<div><span>Tipo</span><b>' + escHtml(ev.ext ? ev.ext.toUpperCase() : '—') + '</b></div>'
                + '<div><span>Tamanho</span><b>' + escHtml(ev.tamanho || '—') + '</b></div>'
                + '</div>';
            h += '<div class="rot">Descrição do anexo</div><p class="texto">' + escHtml(ev.descricao || 'Sem descrição registrada.') + '</p>';
            h += '<div class="autor">Enviado por <b>' + escHtml(ev.autor) + '</b></div>';
            return h + '</section>';
        }

        function imprimirAnexos(lista, subtitulo, metaExtra) {
            if (!Array.isArray(lista) || !lista.length) {
                popupJuridico({ icon: 'info', title: 'Nada para imprimir', text: 'Não há anexos disponíveis para impressão.' });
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
                + '<title>Anexos — Protocolo ' + escHtml(idOcorr) + '</title>'
                + '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">'
                + '<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">'
                + '<style>' + CSS_IMP + '</style></head><body>'
                + '<header class="cab"><div class="logo"><div class="mark"><i class="fa fa-gavel"></i></div><span>Jurídico CSSG</span></div>'
                + '<div class="emit">Emitido em ' + escHtml(agoraFormatadoBr()) + '<br>por ' + escHtml(USUARIO_IMP) + '</div></header>'
                + '<div class="titulo"><h1>Anexos do Processo</h1><p>' + escHtml(subtitulo) + '</p></div>'
                + '<div class="resumo">'
                + '<div><span>Protocolo</span><b>' + escHtml(idOcorr || '—') + '</b></div>'
                + '<div><span>Código</span><b>' + escHtml(codAluno) + '</b></div>'
                + '<div><span>Gravidade</span><b>' + escHtml(gravidade) + '</b></div>'
                + '<div><span>Data e hora do fato</span><b>' + escHtml(criado) + '</b></div>'
                + '<div class="dois"><span>Aluno</span><b>' + escHtml(nomeAluno) + '</b></div>'
                + '<div class="dois"><span>Status vigente</span><b>' + escHtml(status || '—') + '</b></div>'
                + '</div>'
                + lista.map(blocoImpAnexo).join('')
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

        function atualizarUrlRota(alunoVal, statusVal, paginaVal) {
            try {
                var url = new URL(window.location.href);
                if (url.pathname.indexOf('blank.php') >= 0 && !url.searchParams.get('pagina')) {
                    url.searchParams.set('pagina', 'ocorrencias/anexo');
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
                var modif     = escaparHtml(reg.ultima_modificacao_fmt || '—');
                var usuario   = escaparHtml(reg.ultimo_usuario || '—');
                var qtd       = parseInt(reg.qtd_anexos, 10) || 0;
                var padrao    = fotoPadraoPorSexo(reg.aluno_sexo);
                var fotoSrc   = escaparHtml(reg.foto_url || padrao);
                var padraoEsc = escaparHtml(padrao);

                return ''
                    + '<article class="jur-ocorrencia-card" data-id="' + id + '" data-codigo="' + codigo + '" data-nome="' + nome + '" data-tipo="' + tipo + '" data-gravidade="' + escaparHtml(reg.gravidade) + '" data-status="' + status + '" data-criado="' + criado + '" data-anexos="' + qtd + '">'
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
                    + '      <span class="badge-pill ' + classeStatus(reg.status) + '" title="Status"><i class="fa fa-info-circle"></i> ' + status + '</span>'
                    + '      <div class="jur-oc-acoes-card">'
                    + '        <span class="qtd-pill ' + (qtd > 0 ? 'tem' : '') + '" title="Quantidade de anexos">' + qtd + '</span>'
                    + '        <button type="button" class="btn-icone-acao btn-icone-visualizar btn-visualizar-anexos" data-tooltip="Visualizar anexos" aria-label="Visualizar anexos"><i class="fa fa-clock-o" aria-hidden="true"></i></button>'
                    + '        <button type="button" class="btn-icone-acao btn-icone-imprimir-card btn-imprimir-card" data-tooltip="Imprimir relatório (PDF)" aria-label="Imprimir relatório (PDF)"><i class="fa fa-print" aria-hidden="true"></i></button>'
                    + '      </div>'
                    + '    </div>'
                    + '    <div class="jur-oc-datas">'
                    + '      <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-calendar-plus-o"></i> Criação:</span><span class="jur-oc-data-val">' + criado + '</span></div>'
                    + '      <div class="jur-oc-data-linha"><span class="jur-oc-data-lbl"><i class="fa fa-clock-o"></i> Último anexo:</span><span class="jur-oc-data-val">' + modif + '</span></div>'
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

            if (gridContainer) {
                gridContainer.classList.add('carregando');
            }

            var paramsObj = { ajax: '1' };
            if (alunoVal !== '') paramsObj.aluno = alunoVal;
            if (statusVal !== '') paramsObj.status = statusVal;

            try {
                var dados = await buscarJsonSeguro(ENDPOINT_ANEXO, paramsObj);
                if (meuSeq !== seqReq) return;

                if (gridContainer) {
                    gridContainer.classList.remove('carregando');
                }

                if (dados && dados.sucesso && Array.isArray(dados.registros)) {
                    todosRegistros = dados.registros;
                    renderizarCards(todosRegistros);
                } else {
                    todosRegistros = [];
                    if (paginacaoCont) paginacaoCont.innerHTML = '';
                    gridContainer.innerHTML = '<div class="estado-vazio"><i class="fa fa-exclamation-triangle"></i> ' + escaparHtml((dados && dados.mensagem) || 'Não foi possível carregar os registros.') + '</div>';
                }
            } catch (err) {
                if (meuSeq !== seqReq) return;
                if (gridContainer) {
                    gridContainer.classList.remove('carregando');
                }
                todosRegistros = [];
                if (paginacaoCont) paginacaoCont.innerHTML = '';
                gridContainer.innerHTML = '<div class="estado-vazio"><i class="fa fa-exclamation-triangle"></i> Erro de comunicação ao filtrar ocorrências.</div>';
            }
        }

        function limparFiltros() {
            if (inputAluno) inputAluno.value = '';
            if (selectStatus) selectStatus.value = '';
            consultarLista(true);
            if (inputAluno) inputAluno.focus();
        }

        function salvarAnexo(event) {
            event.preventDefault();
            if (envioXhr) return;

            if (!campoOcorId.value.trim()) {
                popupJuridico({ icon: 'warning', title: 'Processo não selecionado', text: 'Selecione um processo válido na listagem.' });
                return;
            }
            if (!arquivoAtual) {
                popupJuridico({ icon: 'warning', title: 'Campo obrigatório', text: 'Selecione o arquivo que será anexado.' }).then(function () { dropArea.focus(); });
                return;
            }

            var fd = new FormData();
            fd.append('ocorrencia', campoOcorId.value);
            fd.append('descricao', campoDescr.value);
            fd.append('arquivo', arquivoAtual, arquivoAtual.name);

            btnSalvar.disabled = true;
            btnSalvarTxt.textContent = 'Gravando...';
            progBox.hidden = false;
            progBar.style.width = '0';

            var restaurar = function () {
                envioXhr = null;
                btnSalvar.disabled = false;
                btnSalvarTxt.textContent = 'Gravar Anexo';
            };
            var falhou = function (msg) {
                restaurar();
                progBox.hidden = true;
                popupJuridico({ icon: 'error', title: 'Não foi possível anexar', text: msg });
            };

            var xhr = new XMLHttpRequest();
            envioXhr = xhr;
            xhr.open('POST', ENDPOINT_ANEXO);
            xhr.upload.addEventListener('progress', function (ev) {
                if (ev.lengthComputable) progBar.style.width = Math.round(ev.loaded / ev.total * 100) + '%';
            });
            xhr.addEventListener('load', function () {
                var dados = null;
                try { dados = JSON.parse(xhr.responseText); } catch (e) { dados = null; }
                if (!dados) { falhou('O servidor não retornou uma resposta válida (HTTP ' + xhr.status + ').'); return; }
                if (!(dados.status === 'success' || dados.sucesso)) { falhou(dados.mensagem || dados.message || 'Tente novamente.'); return; }

                var protocolo = parseInt(campoOcorId.value, 10) || 0;
                var total = parseInt(dados.total, 10) || 0;

                todosRegistros = todosRegistros.map(function (item) {
                    if (parseInt(item.id, 10) === protocolo) {
                        return Object.assign({}, item, {
                            qtd_anexos: total,
                            ultima_modificacao_fmt: dados.created_at_fmt || item.ultima_modificacao_fmt,
                            ultimo_usuario: USUARIO_IMP || item.ultimo_usuario
                        });
                    }
                    return item;
                });

                renderizarCards(todosRegistros);
                restaurar();
                fecharModalAnexo();
                popupJuridico({
                    icon: 'success',
                    title: 'Anexo registrado',
                    text: dados.mensagem || ('Anexo #' + dados.id + ' (' + dados.nome + ') gravado no protocolo #' + protocolo + ' com sucesso.')
                });
            });
            xhr.addEventListener('error', function () { falhou('Ocorreu um erro ao comunicar com o servidor.'); });
            xhr.addEventListener('abort', function () { falhou('O envio foi cancelado.'); });
            xhr.send(fd);
        }

        function navegarSemRefresh(href) {
            if (!href) return;
            if (typeof window.carregarPagina === 'function') {
                window.carregarPagina(href);
                return;
            }
            var linkSidebar = document.querySelector('.sidebar-menu a[href="' + href + '"], nav a[href="' + href + '"]');
            if (linkSidebar) {
                linkSidebar.click();
                return;
            }
            window.location.href = href;
        }

        function onDocClick(e) {
            var target = e.target;
            if (!target || !target.closest) return;

            var linkNav = target.closest('#jurAnexosRoot .jur-path-bar a[data-spa-nav]');
            if (linkNav) {
                e.preventDefault();
                navegarSemRefresh(linkNav.getAttribute('href'));
                return;
            }

            var btnPag = target.closest('#jurAnexosRoot [data-pagina]');
            if (btnPag && !btnPag.disabled) {
                e.preventDefault();
                irParaPagina(btnPag.getAttribute('data-pagina'));
                return;
            }

            var btnVer = target.closest('#jurAnexosRoot .btn-visualizar-anexos');
            if (btnVer) {
                e.preventDefault();
                var cardVis = btnVer.closest('.jur-ocorrencia-card');
                if (cardVis && cardVis.dataset && cardVis.dataset.id) {
                    abrirModalTimeline(cardVis);
                }
                return;
            }

            var btnImpCard = target.closest('#jurAnexosRoot .btn-imprimir-card');
            if (btnImpCard) {
                e.preventDefault();
                var cardImp = btnImpCard.closest('.jur-ocorrencia-card');
                if (cardImp && cardImp.dataset && cardImp.dataset.id) {
                    imprimirCardDireto(cardImp);
                }
                return;
            }

            var btnNovo = target.closest('#jurAnexosRoot .btn-novo-anexo-card');
            if (btnNovo) {
                e.preventDefault();
                var cardNovo = btnNovo.closest('.jur-ocorrencia-card');
                if (cardNovo && cardNovo.dataset && cardNovo.dataset.id) {
                    abrirModalAnexo(cardNovo);
                }
                return;
            }

            var btnImp = target.closest('#modal-timeline .btn-imprimir-anexo');
            if (btnImp) {
                e.preventDefault();
                var idx = parseInt(btnImp.getAttribute('data-idx'), 10);
                var ev = anexosImp[idx];
                if (ev) {
                    imprimirAnexos([ev], 'Anexo #' + ev.sequencia + ' — ' + ev.nome);
                }
                return;
            }

            if (target.closest('#btn-imprimir-historico')) {
                e.preventDefault();
                var n = anexosImp.length;
                imprimirAnexos(anexosImp, 'Relatório completo — ' + n + (n === 1 ? ' anexo' : ' anexos'));
                return;
            }

            if (target.closest('#btn-fechar-modal') || target.closest('#btn-cancelar-modal') || e.target === modalAnexo) {
                fecharModalAnexo();
                return;
            }

            if (target.closest('#btn-fechar-timeline') || target.closest('#btn-fechar-timeline-rodape') || e.target === modalTimeline) {
                fecharModalTimeline();
                return;
            }

            if (target.closest('#btn-novo-da-timeline')) {
                e.preventDefault();
                var cardAlvo = cardTimeline;
                fecharModalTimeline();
                if (cardAlvo && cardAlvo.dataset && cardAlvo.dataset.id) {
                    abrirModalAnexo(cardAlvo);
                }
                return;
            }

            if (target.closest('#btn-limpar-filtros')) {
                e.preventDefault();
                limparFiltros();
            }
        }

        function onSubmitFiltros(e) {
            if (e.target && e.target.id === 'form-filtros') {
                e.preventDefault();
                clearTimeout(timerFiltro);
                consultarLista(true);
            }
        }

        function onInputFilter(e) {
            if (e.target && e.target.id === 'filtro-aluno') {
                clearTimeout(timerFiltro);
                timerFiltro = setTimeout(function () { consultarLista(true); }, 260);
            }
            if (e.target && e.target.id === 'descricao-anexo' && campoCont) {
                campoCont.textContent = e.target.value.length;
            }
        }

        function onChangeFilter(e) {
            if (e.target && e.target.id === 'filtro-status') {
                clearTimeout(timerFiltro);
                consultarLista(true);
            }
        }

        function onDocMouseOver(e) {
            var btn = e.target && e.target.closest ? e.target.closest('#jurAnexosRoot .btn-icone-acao') : null;
            if (btn) posicionarTooltip(btn);
        }

        function onDocFocusIn(e) {
            var btn = e.target && e.target.closest ? e.target.closest('#jurAnexosRoot .btn-icone-acao') : null;
            if (btn) posicionarTooltip(btn);
        }

        function onDropClick() {
            if (inputArquivo) inputArquivo.click();
        }

        function onDropKeyDown(e) {
            if ((e.key === 'Enter' || e.key === ' ') && inputArquivo) {
                e.preventDefault();
                inputArquivo.click();
            }
        }

        function onArqChange() {
            if (inputArquivo && inputArquivo.files && inputArquivo.files[0]) {
                definirArquivo(inputArquivo.files[0]);
            }
        }

        function onArqTirar() {
            if (!envioXhr) limparArquivo();
        }

        function onDropDragOver(e) {
            e.preventDefault();
            if (dropArea) dropArea.classList.add('arrastando');
        }

        function onDropDragLeave(e) {
            e.preventDefault();
            if (dropArea) dropArea.classList.remove('arrastando');
        }

        function onDropDrop(e) {
            e.preventDefault();
            if (dropArea) dropArea.classList.remove('arrastando');
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                definirArquivo(e.dataTransfer.files[0]);
            }
        }

        function onWinDrag(e) {
            e.preventDefault();
        }

        function onKeyDown(e) {
            if (e.key === 'Escape' && (typeof Swal === 'undefined' || !Swal.isVisible())) {
                if (modalAnexo && modalAnexo.classList.contains('open')) {
                    fecharModalAnexo();
                } else if (modalTimeline && modalTimeline.classList.contains('open')) {
                    fecharModalTimeline();
                }
            }
        }

        if (!gridContainer || !gridContainer.querySelector('.jur-cards-grid')) {
            renderizarCards(todosRegistros);
        }

        document.addEventListener('click', onDocClick);
        document.addEventListener('submit', onSubmitFiltros);
        document.addEventListener('input', onInputFilter);
        document.addEventListener('change', onChangeFilter);
        document.addEventListener('mouseover', onDocMouseOver);
        document.addEventListener('focusin', onDocFocusIn);
        document.addEventListener('keydown', onKeyDown);

        if (dropArea) {
            dropArea.addEventListener('click', onDropClick);
            dropArea.addEventListener('keydown', onDropKeyDown);
            dropArea.addEventListener('dragenter', onDropDragOver);
            dropArea.addEventListener('dragover', onDropDragOver);
            dropArea.addEventListener('dragleave', onDropDragLeave);
            dropArea.addEventListener('drop', onDropDrop);
        }

        if (inputArquivo) inputArquivo.addEventListener('change', onArqChange);
        var btnTirar = document.getElementById('arq-tirar');
        if (btnTirar) btnTirar.addEventListener('click', onArqTirar);

        window.addEventListener('dragover', onWinDrag);
        window.addEventListener('drop', onWinDrag);
        if (formAnexo) formAnexo.addEventListener('submit', salvarAnexo);

        window.__jurAnexosCleanup = function () {
            clearTimeout(timerFiltro);
            clearInterval(relogioDig);
            document.removeEventListener('click', onDocClick);
            document.removeEventListener('submit', onSubmitFiltros);
            document.removeEventListener('input', onInputFilter);
            document.removeEventListener('change', onChangeFilter);
            document.removeEventListener('mouseover', onDocMouseOver);
            document.removeEventListener('focusin', onDocFocusIn);
            document.removeEventListener('keydown', onKeyDown);
            if (dropArea) {
                dropArea.removeEventListener('click', onDropClick);
                dropArea.removeEventListener('keydown', onDropKeyDown);
                dropArea.removeEventListener('dragenter', onDropDragOver);
                dropArea.removeEventListener('dragover', onDropDragOver);
                dropArea.removeEventListener('dragleave', onDropDragLeave);
                dropArea.removeEventListener('drop', onDropDrop);
            }
            if (inputArquivo) inputArquivo.removeEventListener('change', onArqChange);
            if (btnTirar) btnTirar.removeEventListener('click', onArqTirar);
            window.removeEventListener('dragover', onWinDrag);
            window.removeEventListener('drop', onWinDrag);
            if (formAnexo) formAnexo.removeEventListener('submit', salvarAnexo);
            if (root) delete root.dataset.anxInit;
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciarModuloAnexos);
    } else {
        iniciarModuloAnexos();
    }
    setTimeout(iniciarModuloAnexos, 0);
})();