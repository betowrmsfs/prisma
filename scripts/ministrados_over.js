(function () {
    'use strict';

    var ROTA_PAGINA = 'blank.php?pagina=diario/ministrados_over';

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
        if (config.mensagem !== undefined) {
            config.html = '<p class="swal-fil-intro swal-fil-intro-unica">' + window.escaparHtml(String(config.mensagem)) + '</p>';
            delete config.mensagem;
        }
        if (window.Swal) {
            return Swal.fire(config);
        }
        window.alert((config.title || 'Aviso') + (config.html ? '\n' + config.html.replace(/<[^>]+>/g, '') : ''));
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
        var ids = ['filtro_professor', 'filtro_ano', 'filtro_celula', 'filtro_serie', 'filtro_periodo', 'filtro_disciplina', 'filtro_sala_id'];
        ids.forEach(function (id) {
            var el = document.getElementById(id);
            if (!el) return;
            var wrap = el.closest('.min-select-campo');
            if (wrap) {
                wrap.classList.toggle('is-disabled', !!el.disabled);
            }
        });
    }

    function dataBloqueada(elementoDestino) {
        if (!elementoDestino) return true;
        if (elementoDestino.dataset.bloqueado === '1' || elementoDestino.dataset.feriado === '1') {
            return true;
        }
        if (
            !elementoDestino.classList.contains('drop-zone') ||
            elementoDestino.classList.contains('is-feriado') ||
            elementoDestino.classList.contains('ja-lancado')
        ) {
            return true;
        }
        return false;
    }

    window.abrirModalConteudos = function () {
        var modal = document.getElementById('modalConteudosMinistrados');
        if (modal) {
            modal.hidden = false;
            modal.removeAttribute('hidden');
            modal.classList.add('active');
            modal.style.display = 'flex';
            document.body.classList.add('aluno-modal-aberto');
        }
    };

    window.fecharModalConteudos = function () {
        var modal = document.getElementById('modalConteudosMinistrados');
        if (modal) {
            modal.hidden = true;
            modal.setAttribute('hidden', '');
            modal.classList.remove('active');
            modal.style.display = 'none';
            document.body.classList.remove('aluno-modal-aberto');
        }
    };

    window.iniciarArraste = function (event) {
        var card = event.target.closest('.card-conteudo') || event.target;
        event.dataTransfer.setData('text/plain', card.dataset.previstoId || '');
        event.dataTransfer.setData('text/conteudo', card.dataset.conteudoTexto || '');
    };

    window.permitirDrop = function (event) {
        var cardData = event.currentTarget && event.currentTarget.classList
            ? event.currentTarget
            : (event.target && event.target.closest ? event.target.closest('.card-data') : null);
        if (dataBloqueada(cardData)) {
            return;
        }
        event.preventDefault();
    };

    window.entrarDrop = function (event) {
        var cardData = event.currentTarget;
        if (dataBloqueada(cardData)) {
            return;
        }
        event.preventDefault();
        cardData.classList.add('drag-over');
    };

    window.sairDrop = function (event) {
        var cardData = event.currentTarget;
        if (cardData) {
            cardData.classList.remove('drag-over');
        }
    };

    window.soltarConteudo = function (event, elementoDestino) {
        event.preventDefault();
        if (!elementoDestino) return;
        elementoDestino.classList.remove('drag-over');

        if (dataBloqueada(elementoDestino)) {
            var ehFeriado = elementoDestino.dataset.feriado === '1' || elementoDestino.classList.contains('is-feriado');
            window.alertaPadrao({
                icon: 'warning',
                title: ehFeriado ? 'Feriado' : 'Data indisponível',
                mensagem: ehFeriado
                    ? 'Esta data é feriado e não pode receber conteúdo.'
                    : 'Esta data não está disponível para receber conteúdo.',
                timer: 1800,
                showConfirmButton: false
            });
            return;
        }

        var previstoId = event.dataTransfer.getData('text/plain');
        var conteudoTexto = event.dataTransfer.getData('text/conteudo');
        var horarioId = elementoDestino.dataset.horarioId;

        if (!previstoId || !horarioId) return;

        var containerSlot = elementoDestino.querySelector('.container-vinculo-slot');
        if (!containerSlot) return;

        var jaExiste = containerSlot.querySelector('input[value="' + previstoId.replace(/"/g, '') + '"]');
        if (jaExiste) {
            window.alertaPadrao({
                icon: 'info',
                title: 'Aviso',
                mensagem: 'Este conteúdo já foi adicionado a esta data.',
                timer: 1500,
                showConfirmButton: false
            });
            return;
        }

        var slotDiv = document.createElement('div');
        slotDiv.className = 'slot-conteudo-atribuido';
        slotDiv.innerHTML =
            '<span class="slot-conteudo-texto"><i class="ti ti-check" aria-hidden="true"></i> ' + window.escaparHtml(conteudoTexto) + '</span>' +
            '<button type="button" class="btn-remover-slot" onclick="removerVinculo(this)" title="Remover"><i class="ti ti-x" aria-hidden="true"></i></button>' +
            '<input type="hidden" name="associacao_dia_conteudo[' + window.escaparHtml(horarioId) + '][]" value="' + window.escaparHtml(previstoId) + '">';

        containerSlot.appendChild(slotDiv);
    };

    window.removerVinculo = function (botao) {
        var slot = botao && botao.closest ? botao.closest('.slot-conteudo-atribuido') : null;
        if (slot) {
            slot.remove();
        }
    };

    function lerValoresFiltro() {
        return {
            professor:  document.getElementById('filtro_professor') ? document.getElementById('filtro_professor').value : '0',
            ano:        document.getElementById('filtro_ano') ? document.getElementById('filtro_ano').value : String(new Date().getFullYear()),
            celula:     document.getElementById('filtro_celula') ? document.getElementById('filtro_celula').value : '0',
            serie:      document.getElementById('filtro_serie') ? document.getElementById('filtro_serie').value : '0',
            periodo:    document.getElementById('filtro_periodo') ? document.getElementById('filtro_periodo').value : '0',
            disciplina: document.getElementById('filtro_disciplina') ? document.getElementById('filtro_disciplina').value : '0',
            sala:       document.getElementById('filtro_sala_id') ? document.getElementById('filtro_sala_id').value : '0'
        };
    }

    function montarUrl(v, extras) {
        var url = ROTA_PAGINA +
            '&filtro_professor=' + encodeURIComponent(v.professor || '0') +
            '&filtro_ano=' + encodeURIComponent(v.ano || String(new Date().getFullYear())) +
            '&filtro_celula=' + encodeURIComponent(v.celula || '0') +
            '&filtro_serie=' + encodeURIComponent(v.serie || '0') +
            '&filtro_periodo=' + encodeURIComponent(v.periodo || '0') +
            '&filtro_disciplina=' + encodeURIComponent(v.disciplina || '0') +
            '&filtro_sala_id=' + encodeURIComponent(v.sala || '0');
        return url + (extras || '');
    }

    window.confirmarExclusaoMinistrado = function (idMinistrado) {
        window.alertaPadrao({
            title: 'Deseja excluir?',
            icon: 'warning',
            mensagem: 'Este conteúdo lançado será removido permanentemente e a data será liberada.',
            showCancelButton: true,
            reverseButtons: true,
            focusCancel: true,
            confirmButtonText: 'Sim, excluir!',
            cancelButtonText: 'Cancelar'
        }).then(function (result) {
            if (result && result.isConfirmed) {
                var v = lerValoresFiltro();
                var urlDel = montarUrl(
                    v,
                    '&acao_excluir_ministrado=1&id_excluir_min=' + encodeURIComponent(idMinistrado)
                );
                irPara(urlDel, false);
            }
        });
    };

    window.aplicarFiltro = function (etapa) {
        var v = lerValoresFiltro();

        if (etapa === 'professor') { v.sala = '0'; }
        else if (etapa === 'ano') { v.periodo = '0'; v.disciplina = '0'; v.sala = '0'; }
        else if (etapa === 'celula') { v.sala = '0'; }
        else if (etapa === 'serie') { v.sala = '0'; }
        else if (etapa === 'periodo') { v.sala = '0'; }
        else if (etapa === 'disciplina') { v.sala = '0'; }

        var novaUrl = montarUrl(v, '');
        var urlFetch = novaUrl + '&_ts=' + Date.now();

        if (window.history && typeof window.history.pushState === 'function') {
            window.history.pushState({ path: novaUrl }, '', novaUrl);
        }

        var overlay = document.getElementById('loading-overlay');
        if (overlay) { overlay.style.display = 'flex'; }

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
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.text();
            })
            .then(function (html) {
                var parser = new DOMParser();
                var docDom = parser.parseFromString(html, 'text/html');

                var encontrouSelects = false;
                ['filtro_serie', 'filtro_periodo', 'filtro_disciplina', 'filtro_sala_id'].forEach(function (id) {
                    var el = docDom.getElementById(id);
                    var target = document.getElementById(id);
                    if (el && target) {
                        encontrouSelects = true;
                        target.innerHTML = el.innerHTML;
                        target.disabled = el.hasAttribute('disabled');
                    }
                });

                var novoGrid = docDom.querySelector('.min-paineis-grid');
                var atualGrid = document.querySelector('.min-paineis-grid');
                if (novoGrid && atualGrid) {
                    atualGrid.innerHTML = novoGrid.innerHTML;
                }

                if (!encontrouSelects) {
                    irPara(novaUrl, true);
                    return;
                }

                var formAtribuicao = document.getElementById('formAtribuicao');
                if (formAtribuicao) { formAtribuicao.action = novaUrl; }

                var inputSalaHidden = formAtribuicao ? formAtribuicao.querySelector('input[name="filtro_sala_id"]') : null;
                if (inputSalaHidden) { inputSalaHidden.value = '0'; }

                sincronizarEstadoVisualSelects();
                if (overlay) { overlay.style.display = 'none'; }
            })
            .catch(function (error) {
                console.error('Erro na atualização assíncrona:', error);
                irPara(novaUrl, true);
            });
    };

    window.aplicarFiltroSala = function (salaId) {
        var v = lerValoresFiltro();
        v.sala = salaId || '0';
        var novaUrl = montarUrl(v, '');

        var overlay = document.getElementById('loading-overlay');
        if (overlay) { overlay.style.display = 'flex'; }

        irPara(novaUrl, false);
    };

    document.addEventListener('DOMContentLoaded', function () {
        sincronizarEstadoVisualSelects();

        var modal = document.getElementById('modalConteudosMinistrados');
        if (modal) {
            modal.addEventListener('click', function (event) {
                if (event.target === modal || event.target.closest('[data-fechar-modal]')) {
                    window.fecharModalConteudos();
                }
            });
        }

        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && !document.querySelector('.swal2-container')) {
                window.fecharModalConteudos();
            }
        });

        var configEl = document.getElementById('ministrados-page-config');
        if (configEl && configEl.dataset.swalConfig) {
            try {
                var swalCfg = JSON.parse(configEl.dataset.swalConfig);
                var redirectUrl = configEl.dataset.swalRedirect || '';
                window.alertaPadrao(swalCfg).then(function () {
                    if (redirectUrl) {
                        irPara(redirectUrl, true);
                    }
                });
            } catch (e) {}
        }

        var urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('abrir_modal') === '1') {
            window.abrirModalConteudos();
        }
    });
})();
