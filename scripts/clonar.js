(function () {
    'use strict';

    var ROTA_CLONAR = 'blank.php?pagina=diario/clonar';

    window.escaparHtml = function (texto) {
        var div = document.createElement('div');
        div.textContent = texto == null ? '' : String(texto);
        return div.innerHTML;
    };

    var BASE = {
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
            cancelButton: 'swal-fil-btn'
        }
    };

    window.alertaPadrao = function (opcoes) {
        var config = Object.assign({}, BASE, opcoes);
        if (config.mensagem !== undefined && !config.html) {
            config.html = '<p class="swal-fil-intro swal-fil-intro-unica">' + window.escaparHtml(String(config.mensagem)) + '</p>';
            delete config.mensagem;
        } else if (config.text !== undefined && !config.html) {
            config.html = '<p class="swal-fil-intro swal-fil-intro-unica">' + window.escaparHtml(String(config.text)) + '</p>';
            delete config.text;
        }
        if (window.Swal) {
            return Swal.fire(config);
        }
        var msg = config.title || 'Aviso';
        if (config.html) {
            msg += '\n' + config.html.replace(/<[^>]+>/g, '');
        }
        window.alert(msg);
        return Promise.resolve({ isConfirmed: true });
    };

    window.toastSucesso = function (opcoes) {
        var opts = typeof opcoes === 'string' ? { mensagem: opcoes } : (opcoes || {});
        var texto = opts.mensagem || opts.text || 'Operação concluída com sucesso!';
        var cfg = {
            toast: true,
            position: 'top-end',
            icon: opts.icon || 'success',
            title: opts.title || 'Sucesso!',
            html: '<p class="swal-fil-intro swal-fil-intro-unica">' + window.escaparHtml(String(texto)) + '</p>',
            showConfirmButton: false,
            timer: opts.timer || 2200,
            timerProgressBar: true,
            buttonsStyling: false,
            showClass: { popup: 'swal-fil-entrada' },
            customClass: {
                container: 'swal-fil-toast-container',
                popup: 'swal-fil-toast-popup',
                title: 'swal-fil-titulo',
                htmlContainer: 'swal-fil-html'
            }
        };
        if (window.Swal) {
            return Swal.fire(cfg);
        }
        window.alert(cfg.title + '\n' + texto);
        return Promise.resolve({ isConfirmed: true });
    };

    function limparSwal() {
        try { if (window.Swal && Swal.isVisible()) { Swal.close(); } } catch (e) {}
        document.querySelectorAll('.swal2-container').forEach(function (el) { el.remove(); });
        [document.documentElement, document.body].forEach(function (el) {
            el.classList.remove('swal2-shown', 'swal2-height-auto', 'swal2-no-backdrop', 'swal2-toast-shown');
            el.style.removeProperty('padding-right');
            el.style.removeProperty('overflow');
        });
    }

    function irPara(url, substituir) {
        limparSwal();
        if (substituir) {
            window.location.replace(url);
        } else {
            window.location.href = url;
        }
    }

    function sincronizarEstadoVisualSelects() {
        ['filtro_professor', 'filtro_ano', 'filtro_celula', 'filtro_serie', 'filtro_periodo', 'filtro_disciplina', 'filtro_sala_id'].forEach(function (id) {
            var el = document.getElementById(id);
            if (!el) return;
            var wrap = el.closest('.min-select-campo');
            if (wrap) {
                wrap.classList.toggle('is-disabled', !!el.disabled);
            }
        });
    }

    function lerFiltrosAtuais() {
        return {
            professor:  document.getElementById('filtro_professor') ? document.getElementById('filtro_professor').value : '0',
            ano:        document.getElementById('filtro_ano') ? document.getElementById('filtro_ano').value : String(new Date().getFullYear()),
            celula:     document.getElementById('filtro_celula') ? document.getElementById('filtro_celula').value : '0',
            serie:      document.getElementById('filtro_serie') ? document.getElementById('filtro_serie').value : '0',
            periodo:    document.getElementById('filtro_periodo') ? document.getElementById('filtro_periodo').value : '0',
            disciplina: document.getElementById('filtro_disciplina') ? document.getElementById('filtro_disciplina').value : '0',
            salaOrigem: document.getElementById('filtro_sala_id') ? document.getElementById('filtro_sala_id').value : '0',
            salaDest:   document.getElementById('filtro_sala_dest') ? document.getElementById('filtro_sala_dest').value : '0'
        };
    }

    function montarUrlClonar(f) {
        return ROTA_CLONAR +
            '&filtro_professor=' + encodeURIComponent(f.professor || '0') +
            '&filtro_ano=' + encodeURIComponent(f.ano || String(new Date().getFullYear())) +
            '&filtro_celula=' + encodeURIComponent(f.celula || '0') +
            '&filtro_serie=' + encodeURIComponent(f.serie || '0') +
            '&filtro_periodo=' + encodeURIComponent(f.periodo || '0') +
            '&filtro_disciplina=' + encodeURIComponent(f.disciplina || '0') +
            '&filtro_sala_id=' + encodeURIComponent(f.salaOrigem || '0') +
            '&filtro_sala_dest=' + encodeURIComponent(f.salaDest || '0');
    }

    function abrirModalPorId(id) {
        var modal = document.getElementById(id);
        if (!modal) return;
        modal.hidden = false;
        modal.removeAttribute('hidden');
        modal.classList.add('active');
        modal.style.display = 'flex';
        document.body.classList.add('aluno-modal-aberto');
    }

    function fecharModalPorId(id) {
        var modal = document.getElementById(id);
        if (!modal) return;
        modal.hidden = true;
        modal.setAttribute('hidden', '');
        modal.classList.remove('active');
        modal.style.display = 'none';
        if (!document.querySelector('.aluno-overlay.active')) {
            document.body.classList.remove('aluno-modal-aberto');
        }
    }

    window.abrirModalConteudos = function () {
        abrirModalPorId('modalConteudosMinistrados');
    };

    window.fecharModalConteudos = function () {
        fecharModalPorId('modalConteudosMinistrados');
    };

    window.abrirModalClonar = function () {
        abrirModalPorId('modalClonarConteudo');
    };

    window.fecharModalClonar = function () {
        fecharModalPorId('modalClonarConteudo');
    };

    window.abrirModalAutomatico = function () {
        abrirModalPorId('modalClonarAutomatico');
    };

    window.fecharModalAutomatico = function () {
        fecharModalPorId('modalClonarAutomatico');
    };

    window.confirmarSalaDestino = function () {
        var selDest = document.getElementById('modal_sala_destino_id');
        var salaDestId = selDest ? selDest.value : '0';

        if (!salaDestId || salaDestId === '0') {
            window.alertaPadrao({
                icon: 'warning',
                title: 'Atenção!',
                mensagem: 'Selecione uma sala de destino válida.'
            });
            return;
        }

        var f = lerFiltrosAtuais();
        f.salaDest = salaDestId;
        window.fecharModalClonar();
        irPara(montarUrlClonar(f), false);
    };

    window.executarClonagemAutomaticaDireta = function () {
        var selAuto = document.getElementById('modal_sala_destino_id_auto');
        var salaDestAutoId = selAuto ? selAuto.value : '0';

        if (!salaDestAutoId || salaDestAutoId === '0') {
            window.alertaPadrao({
                icon: 'warning',
                title: 'Atenção!',
                mensagem: 'Escolha a sua sala de destino para executar a clonagem automática.'
            });
            return;
        }

        var inputHidden = document.getElementById('input_sala_destino_id_auto');
        var formAuto = document.getElementById('formClonagemAutomatica');
        if (inputHidden && formAuto) {
            inputHidden.value = salaDestAutoId;
            window.fecharModalAutomatico();
            formAuto.submit();
        }
    };

    window.perguntarTipoClonagem = function () {
        window.alertaPadrao({
            title: 'Tipo de Clonagem',
            icon: 'question',
            html:
                '<p class="swal-fil-intro">Como deseja realizar a clonagem dos conteúdos?</p>' +
                '<div style="display: flex; flex-direction: column; gap: 10px; margin-top: 8px;">' +
                    '<button type="button" id="btnEscolhaAuto" class="swal-fil-btn" style="width: 100%; text-align: left; display: flex; align-items: center; gap: 10px;">' +
                        '<i class="ti ti-wand" aria-hidden="true"></i>' +
                        '<span><strong>Clonagem Automática</strong> — Aplica em sequência nos dias disponíveis (pulando feriados)</span>' +
                    '</button>' +
                    '<button type="button" id="btnEscolhaManual" class="swal-fil-btn" style="width: 100%; text-align: left; display: flex; align-items: center; gap: 10px;">' +
                        '<i class="ti ti-list-check" aria-hidden="true"></i>' +
                        '<span><strong>Escolha Manual</strong> — Define a ordem e escolhe os dias no destino</span>' +
                    '</button>' +
                '</div>',
            showConfirmButton: false,
            showCancelButton: true,
            cancelButtonText: 'Cancelar',
            didOpen: function (popup) {
                var btnAuto = popup.querySelector('#btnEscolhaAuto');
                var btnManual = popup.querySelector('#btnEscolhaManual');

                if (btnAuto) {
                    btnAuto.addEventListener('click', function () {
                        limparSwal();
                        window.abrirModalAutomatico();
                    });
                }

                if (btnManual) {
                    btnManual.addEventListener('click', function () {
                        limparSwal();
                        window.abrirModalClonar();
                    });
                }
            }
        });
    };

    window.toggleTodosDias = function (source) {
        var checkboxes = document.querySelectorAll('.chk-dia:not(:disabled)');
        checkboxes.forEach(function (chk) {
            var item = chk.closest('.item-checklist');
            if (item && (item.classList.contains('is-feriado') || item.classList.contains('ja-lancado'))) {
                chk.checked = false;
                return;
            }
            chk.checked = !!source.checked;
        });
    };

    function validarSelecaoManual(form) {
        var marcados = Array.from(form.querySelectorAll('.chk-dia:checked:not(:disabled)'));
        if (marcados.length === 0) {
            window.alertaPadrao({
                icon: 'warning',
                title: 'Atenção!',
                mensagem: 'Marque ao menos uma data de destino disponível na lista da direita.'
            });
            return false;
        }

        var numerosDistintos = new Set();
        form.querySelectorAll('.input-qtd-custom').forEach(function (inp) {
            var val = parseInt(inp.value, 10);
            if (!isNaN(val) && val > 0) {
                numerosDistintos.add(val);
            }
        });

        if (numerosDistintos.size === 0) {
            window.alertaPadrao({
                icon: 'warning',
                title: 'Atenção!',
                mensagem: 'Informe um número maior que 0 em ao menos um conteúdo da origem.'
            });
            return false;
        }

        if (numerosDistintos.size !== marcados.length) {
            window.alertaPadrao({
                icon: 'warning',
                title: 'Quantidades diferentes!',
                mensagem: 'Você marcou ' + marcados.length + ' data(s) no destino e informou ' + numerosDistintos.size + ' número(s) distinto(s) de conteúdo na origem. Deixe as duas quantidades iguais.'
            });
            return false;
        }

        return true;
    }

    window.aplicarFiltro = function (etapa) {
        var f = lerFiltrosAtuais();
        f.salaOrigem = '0';
        f.salaDest = '0';

        if (etapa === 'ano') {
            f.periodo = '0';
            f.disciplina = '0';
        }

        var novaUrl = montarUrlClonar(f);
        var urlFetch = novaUrl + '&_ts=' + Date.now();

        if (window.history && typeof window.history.pushState === 'function') {
            window.history.pushState({ path: novaUrl }, '', novaUrl);
        }

        fetch(urlFetch, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Cache-Control': 'no-cache, no-store, must-revalidate',
                'Pragma': 'no-cache'
            }
        })
            .then(function (response) {
                if (!response.ok) throw new Error('HTTP ' + response.status);
                return response.text();
            })
            .then(function (html) {
                var parser = new DOMParser();
                var docDom = parser.parseFromString(html, 'text/html');

                var encontrou = false;
                ['filtro_serie', 'filtro_periodo', 'filtro_disciplina', 'filtro_sala_id'].forEach(function (id) {
                    var el = docDom.getElementById(id);
                    var target = document.getElementById(id);
                    if (el && target) {
                        encontrou = true;
                        target.innerHTML = el.innerHTML;
                        target.disabled = el.hasAttribute('disabled');
                    }
                });

                if (!encontrou) {
                    irPara(novaUrl, true);
                    return;
                }

                var formClonar = document.getElementById('formClonagem');
                if (formClonar) { formClonar.action = novaUrl; }

                sincronizarEstadoVisualSelects();
            })
            .catch(function (err) {
                console.error('Erro na atualização assíncrona:', err);
                irPara(novaUrl, true);
            });
    };

    // Botão "Filtrar": recarrega a página com todos os filtros atuais para listar as salas de origem
    window.filtrarSalas = function () {
        var f = lerFiltrosAtuais();
        var faltando = [];
        if (!f.serie || f.serie === '0') faltando.push('2. Série');
        if (!f.periodo || f.periodo === '0') faltando.push('3. Período');
        if (!f.disciplina || f.disciplina === '0') faltando.push('4. Disciplina');

        if (faltando.length > 0) {
            window.alertaPadrao({
                icon: 'warning',
                title: 'Atenção!',
                mensagem: 'Para listar as salas de origem, selecione: ' + faltando.join(', ') + '.'
            });
            return;
        }

        f.salaOrigem = '0';
        f.salaDest = '0';
        irPara(montarUrlClonar(f), false);
    };

    // Remove acentos e caixa para a pesquisa de professores ("jose" encontra "José")
    function normalizarTexto(texto) {
        var s = texto == null ? '' : String(texto);
        if (typeof s.normalize === 'function') {
            s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        }
        return s.toLowerCase().trim();
    }

    // Dropdown de professores com pesquisa por nome
    function inicializarComboProfessor() {
        var combo = document.getElementById('comboProfessor');
        var hidden = document.getElementById('filtro_professor');
        var busca = document.getElementById('filtro_professor_busca');
        var lista = document.getElementById('lista_professores');
        if (!combo || !hidden || !busca || !lista) return;

        var btnLimpar = combo.querySelector('.min-prof-limpar');
        var vazio = lista.querySelector('.min-prof-vazio');
        var opcoes = Array.prototype.slice.call(lista.querySelectorAll('.min-prof-opcao'));
        var indiceAtivo = -1;

        opcoes.forEach(function (li) {
            li.setAttribute('data-busca', normalizarTexto(li.getAttribute('data-nome')));
        });

        function estaAberta() {
            return !lista.hidden;
        }

        function opcoesVisiveis() {
            return opcoes.filter(function (li) { return !li.hidden; });
        }

        function nomeSelecionado() {
            var id = hidden.value;
            if (!id || id === '0') return '';
            for (var i = 0; i < opcoes.length; i++) {
                if (opcoes[i].getAttribute('data-id') === id) {
                    return opcoes[i].getAttribute('data-nome') || '';
                }
            }
            return '';
        }

        function atualizarCampo() {
            busca.value = nomeSelecionado();
            var temProfessor = !!hidden.value && hidden.value !== '0';
            if (btnLimpar) btnLimpar.hidden = !temProfessor;
            opcoes.forEach(function (li) {
                var marcada = li.getAttribute('data-id') === (hidden.value || '0');
                li.classList.toggle('is-selecionada', marcada);
                li.setAttribute('aria-selected', marcada ? 'true' : 'false');
            });
        }

        function posicionarLista() {
            var r = combo.getBoundingClientRect();
            lista.style.minWidth = Math.max(r.width, 260) + 'px';
            var esquerda = r.left;
            var largura = lista.offsetWidth;
            if (esquerda + largura > window.innerWidth - 8) {
                esquerda = Math.max(8, window.innerWidth - largura - 8);
            }
            lista.style.left = esquerda + 'px';
            lista.style.top = (r.bottom + 4) + 'px';
        }

        function destacar(indice, rolar) {
            var visiveis = opcoesVisiveis();
            opcoes.forEach(function (li) { li.classList.remove('is-ativa'); });
            if (visiveis.length === 0) {
                indiceAtivo = -1;
                return;
            }
            if (indice < 0) indice = visiveis.length - 1;
            if (indice >= visiveis.length) indice = 0;
            indiceAtivo = indice;
            visiveis[indice].classList.add('is-ativa');
            if (rolar && typeof visiveis[indice].scrollIntoView === 'function') {
                visiveis[indice].scrollIntoView({ block: 'nearest' });
            }
        }

        function filtrar(termo) {
            var partes = normalizarTexto(termo).split(/\s+/).filter(Boolean);
            opcoes.forEach(function (li) {
                if (li.getAttribute('data-id') === '0') {
                    li.hidden = partes.length > 0;
                    return;
                }
                var alvo = li.getAttribute('data-busca') || '';
                li.hidden = !partes.every(function (parte) { return alvo.indexOf(parte) !== -1; });
            });
            if (vazio) {
                vazio.hidden = opcoesVisiveis().length > 0;
            }
            destacar(0, true);
        }

        function abrir() {
            if (estaAberta()) return;
            filtrar('');
            lista.hidden = false;
            busca.setAttribute('aria-expanded', 'true');
            posicionarLista();
            var visiveis = opcoesVisiveis();
            for (var i = 0; i < visiveis.length; i++) {
                if (visiveis[i].classList.contains('is-selecionada')) {
                    destacar(i, true);
                    break;
                }
            }
        }

        function fechar() {
            lista.hidden = true;
            busca.setAttribute('aria-expanded', 'false');
            atualizarCampo();
        }

        function selecionar(id) {
            var anterior = hidden.value || '0';
            var novoId = id || '0';
            hidden.value = novoId;
            fechar();
            if (anterior !== novoId) {
                window.aplicarFiltro('professor');
            }
        }

        busca.addEventListener('focus', function () {
            abrir();
            if (typeof busca.select === 'function') busca.select();
        });

        busca.addEventListener('click', function () {
            abrir();
        });

        busca.addEventListener('input', function () {
            if (!estaAberta()) {
                lista.hidden = false;
                busca.setAttribute('aria-expanded', 'true');
            }
            filtrar(busca.value);
            posicionarLista();
        });

        busca.addEventListener('keydown', function (ev) {
            if (ev.key === 'ArrowDown') {
                ev.preventDefault();
                if (!estaAberta()) { abrir(); return; }
                destacar(indiceAtivo + 1, true);
            } else if (ev.key === 'ArrowUp') {
                ev.preventDefault();
                if (!estaAberta()) { abrir(); return; }
                destacar(indiceAtivo - 1, true);
            } else if (ev.key === 'Enter') {
                // Enter nunca deve enviar o formulário de clonagem
                ev.preventDefault();
                if (estaAberta()) {
                    var visiveis = opcoesVisiveis();
                    if (indiceAtivo >= 0 && visiveis[indiceAtivo]) {
                        selecionar(visiveis[indiceAtivo].getAttribute('data-id'));
                    }
                }
            } else if (ev.key === 'Escape') {
                if (estaAberta()) {
                    ev.stopPropagation();
                    fechar();
                }
            } else if (ev.key === 'Tab') {
                fechar();
            }
        });

        busca.addEventListener('blur', function () {
            fechar();
        });

        // mousedown evita que o campo perca o foco antes de registrar a escolha
        lista.addEventListener('mousedown', function (ev) {
            ev.preventDefault();
            var li = ev.target.closest ? ev.target.closest('.min-prof-opcao') : null;
            if (li) {
                selecionar(li.getAttribute('data-id'));
            }
        });

        if (btnLimpar) {
            btnLimpar.addEventListener('click', function (ev) {
                ev.preventDefault();
                selecionar('0');
            });
        }

        combo.addEventListener('click', function (ev) {
            if (ev.target === busca || (btnLimpar && btnLimpar.contains(ev.target)) || lista.contains(ev.target)) return;
            busca.focus();
        });

        window.addEventListener('resize', function () {
            if (estaAberta()) posicionarLista();
        });
        window.addEventListener('scroll', function () {
            if (estaAberta()) posicionarLista();
        }, true);

        atualizarCampo();
    }

    window.aplicarFiltroSala = function (salaId) {
        var f = lerFiltrosAtuais();
        f.salaOrigem = salaId || '0';
        f.salaDest = '0';
        irPara(montarUrlClonar(f), false);
    };

    document.addEventListener('DOMContentLoaded', function () {
        sincronizarEstadoVisualSelects();
        inicializarComboProfessor();

        var formClonar = document.getElementById('formClonagem');
        if (formClonar) {
            formClonar.addEventListener('submit', function (event) {
                if (!validarSelecaoManual(formClonar)) {
                    event.preventDefault();
                }
            });
        }

        ['modalConteudosMinistrados', 'modalClonarConteudo', 'modalClonarAutomatico'].forEach(function (id) {
            var modal = document.getElementById(id);
            if (!modal) return;
            modal.addEventListener('click', function (event) {
                if (event.target === modal || event.target.closest('[data-fechar-modal]')) {
                    fecharModalPorId(id);
                }
            });
        });

        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && !document.querySelector('.swal2-container')) {
                window.fecharModalConteudos();
                window.fecharModalClonar();
                window.fecharModalAutomatico();
            }
        });

        var configEl = document.getElementById('clonar-page-config');
        if (configEl && configEl.dataset.swalConfig) {
            try {
                var cfg = JSON.parse(configEl.dataset.swalConfig);
                var redirectUrl = configEl.dataset.swalRedirect || ROTA_CLONAR;
                if (cfg.toast) {
                    window.toastSucesso(cfg).then(function () {
                        irPara(redirectUrl, true);
                    });
                } else {
                    window.alertaPadrao(cfg).then(function () {
                        irPara(redirectUrl, true);
                    });
                }
            } catch (e) {}
        }
    });
})();