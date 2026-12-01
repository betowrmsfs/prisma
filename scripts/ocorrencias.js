/* ==========================================================================
   ocorrencias.js - Scripts da página de Gerenciamento de Ocorrências
   Local: /prisma/scripts/ocorrencias.js
   - Cadastro individual ou múltiplo de alunos na tabela registros
   - Alteração com registro na tabela log_registros e situacao = 'ALTERADO'
   - Toast de sucesso com barra de progresso e popups SweetAlert2 em azul escuro
   Requer: jQuery, Select2 e SweetAlert2 (Swal) carregados antes deste arquivo.
   ========================================================================== */

window.avisoPesquisaOco = window.avisoPesquisaOco || null;
const avisoPesquisaOco = window.avisoPesquisaOco;

const FUNDO_ESBRANQUICADO_OCO = 'rgba(241, 245, 249, 0.72)';
const TEMPO_TOAST_OCORRENCIAS = 2200;
const URL_LISTAGEM_OCORRENCIAS = '/prisma/blank.php?pagina=ocorrencias/ocorrencias';

function escaparHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
}

function garantirEstiloToastOcorrencias() {
    if (document.getElementById('oco-toast-estilo')) return;

    const estilo = document.createElement('style');
    estilo.id = 'oco-toast-estilo';
    estilo.textContent = [
        '.oco-toast-area {',
        '  position: fixed; top: 22px; right: 22px; z-index: 2000;',
        '  pointer-events: none;',
        '}',
        '.oco-toast {',
        '  position: relative; overflow: hidden;',
        '  width: 320px; max-width: calc(100vw - 44px);',
        '  display: flex; align-items: center; gap: 14px;',
        '  padding: 14px 16px 18px 18px;',
        '  border-radius: 14px;',
        '  background: var(--bg-700, #132c4e);',
        '  color: var(--text-100, #f1f5f9);',
        '  border: 0.5px solid var(--line-strong, rgba(255,255,255,0.12));',
        '  border-left: 4px solid var(--gold, #d4a94f);',
        '  box-shadow: 0 18px 40px rgba(15, 23, 42, 0.32), 0 0 0 1px rgba(212,169,79,0.12);',
        '  pointer-events: auto; cursor: pointer;',
        '  animation: oco-toast-entrada 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;',
        '}',
        '.oco-toast.is-saindo {',
        '  animation: oco-toast-saida 0.35s ease-in both;',
        '}',
        '.oco-toast-icone {',
        '  position: relative; flex-shrink: 0;',
        '  width: 42px; height: 42px; border-radius: 50%;',
        '  display: flex; align-items: center; justify-content: center;',
        '  background: linear-gradient(135deg, #34d399, #059669);',
        '  color: #ffffff; font-size: 20px;',
        '  box-shadow: 0 6px 16px rgba(16,185,129,0.35);',
        '  animation: oco-toast-icone 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.15s both;',
        '}',
        '.oco-toast-icone::after {',
        '  content: ""; position: absolute; inset: -6px; border-radius: 50%;',
        '  border: 2px solid rgba(16,185,129,0.45);',
        '  animation: oco-toast-pulso 1.8s ease-out 0.6s infinite;',
        '}',
        '.oco-toast-corpo { min-width: 0; display: flex; flex-direction: column; gap: 2px; }',
        '.oco-toast-titulo {',
        '  font-size: 14px; font-weight: 600; letter-spacing: 0.01em;',
        '  color: var(--gold, #d4a94f);',
        '}',
        '.oco-toast-texto { font-size: 13px; color: var(--text-200, #e2e8f0); line-height: 1.35; }',
        '.oco-toast-barra {',
        '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
        '  background: rgba(212,169,79,0.15);',
        '}',
        '.oco-toast-progresso {',
        '  height: 100%; width: 100%; transform-origin: left center;',
        '  background: linear-gradient(90deg, var(--gold, #d4a94f), #f5d98a);',
        '  animation: oco-toast-progresso linear both;',
        '}',
        '@keyframes oco-toast-entrada {',
        '  0%   { opacity: 0; transform: translateX(48px) scale(0.94); }',
        '  60%  { opacity: 1; transform: translateX(-6px) scale(1.01); }',
        '  100% { opacity: 1; transform: translateX(0) scale(1); }',
        '}',
        '@keyframes oco-toast-saida {',
        '  to { opacity: 0; transform: translateX(48px) scale(0.96); }',
        '}',
        '@keyframes oco-toast-icone {',
        '  0%   { transform: scale(0) rotate(-40deg); }',
        '  100% { transform: scale(1) rotate(0deg); }',
        '}',
        '@keyframes oco-toast-pulso {',
        '  0%   { transform: scale(0.9); opacity: 0.9; }',
        '  100% { transform: scale(1.7); opacity: 0; }',
        '}',
        '@keyframes oco-toast-progresso {',
        '  from { transform: scaleX(1); }',
        '  to   { transform: scaleX(0); }',
        '}',
        '@media (prefers-reduced-motion: reduce) {',
        '  .oco-toast, .oco-toast.is-saindo, .oco-toast-icone, .oco-toast-icone::after,',
        '  .oco-toast-progresso { animation: none !important; }',
        '}'
    ].join('\n');

    document.head.appendChild(estilo);
}

function areaToastOcorrencias() {
    let area = document.getElementById('oco-toast-area');
    if (!area) {
        area = document.createElement('div');
        area.id = 'oco-toast-area';
        area.className = 'oco-toast-area';
        document.body.appendChild(area);
    }
    return area;
}

function mostrarToastOcorrencias(titulo, texto) {
    garantirEstiloToastOcorrencias();

    return new Promise(function (resolve) {
        const toast = document.createElement('div');
        toast.className = 'oco-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        const icone = document.createElement('div');
        icone.className = 'oco-toast-icone';
        const i = document.createElement('i');
        i.className = 'fa fa-check';
        i.setAttribute('aria-hidden', 'true');
        icone.appendChild(i);

        const corpo = document.createElement('div');
        corpo.className = 'oco-toast-corpo';
        const tituloEl = document.createElement('span');
        tituloEl.className = 'oco-toast-titulo';
        tituloEl.textContent = titulo;
        const textoEl = document.createElement('span');
        textoEl.className = 'oco-toast-texto';
        textoEl.textContent = texto;
        corpo.appendChild(tituloEl);
        corpo.appendChild(textoEl);

        const barra = document.createElement('div');
        barra.className = 'oco-toast-barra';
        const progresso = document.createElement('div');
        progresso.className = 'oco-toast-progresso';
        progresso.style.animationDuration = TEMPO_TOAST_OCORRENCIAS + 'ms';
        barra.appendChild(progresso);

        toast.appendChild(icone);
        toast.appendChild(corpo);
        toast.appendChild(barra);
        areaToastOcorrencias().appendChild(toast);

        let encerrado = false;

        function sair() {
            if (encerrado) return;
            encerrado = true;
            clearTimeout(temporizador);
            toast.classList.add('is-saindo');
            setTimeout(function () {
                if (toast.parentNode) toast.parentNode.removeChild(toast);
                resolve();
            }, 350);
        }

        const temporizador = setTimeout(sair, TEMPO_TOAST_OCORRENCIAS);
        toast.addEventListener('click', sair);
    });
}

function recarregarListagemOcorrencias() {
    if (window.location.pathname.endsWith('/blank.php') && window.location.search.indexOf('pagina=ocorrencias/ocorrencias') !== -1) {
        window.location.reload();
        return;
    }
    window.location.href = URL_LISTAGEM_OCORRENCIAS;
}

const ALERTA_OCORRENCIA_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_ESBRANQUICADO_OCO,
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

function alertaOcorrencia(opcoes) {
    const config = Object.assign({}, ALERTA_OCORRENCIA_BASE, opcoes);
    if (config.mensagem !== undefined) {
        config.html = '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(config.mensagem)) + '</p>';
        delete config.mensagem;
    }
    return Swal.fire(config);
}

function exibirAvisoPesquisaOco() {
    if (!avisoPesquisaOco) return;

    const campoBusca = document.querySelector('input[name="filtro_busca"]');
    const focarBusca = () => {
        if (campoBusca) {
            campoBusca.focus();
            campoBusca.select();
        }
    };

    if (avisoPesquisaOco.tipo === 'sem_registro') {
        const plural = avisoPesquisaOco.alunos.length > 1;

        const itens = avisoPesquisaOco.alunos.map(a =>
            '<div class="swal-fil-item">'
            + '<span class="swal-fil-codigo">' + escaparHtml(String(a.codigo)) + '</span>'
            + '<span class="swal-fil-nome">' + escaparHtml(String(a.nome)) + '</span>'
            + '</div>'
        ).join('');

        const mais = avisoPesquisaOco.mais ? '<div class="swal-fil-mais">e outros alunos...</div>' : '';

        alertaOcorrencia({
            icon: 'info',
            title: 'Ocorrência não encontrada',
            confirmButtonText: 'Entendi',
            html:
                '<p class="swal-fil-intro">'
                + (plural
                    ? 'Os alunos pesquisados não possuem ocorrências ativas cadastradas:'
                    : 'O aluno pesquisado não possui ocorrências ativas cadastradas:')
                + '</p>'
                + '<div class="swal-fil-lista">' + itens + mais + '</div>'
                + '<div class="swal-fil-aviso">Utilize o botão '
                + '<span class="swal-fil-destaque"><i class="fa fa-plus"></i> Novo Registro</span>'
                + ' para registrar uma ocorrência.</div>'
        }).then(focarBusca);
    } else if (avisoPesquisaOco.tipo === 'nao_encontrado') {
        alertaOcorrencia({
            icon: 'warning',
            title: 'Registro não encontrado',
            confirmButtonText: 'Entendi',
            mensagem: 'Nenhuma ocorrência ou aluno foi encontrado com o critério informado.'
        }).then(focarBusca);
    }
}

function sincronizarCorSidebar() {
    const seletores = ['.main-sidebar', '.left-side', 'aside.main-sidebar', '.sidebar', 'aside'];
    for (let i = 0; i < seletores.length; i++) {
        const el = document.querySelector(seletores[i]);
        if (!el) continue;
        const cor = window.getComputedStyle(el).backgroundColor;
        if (cor && cor !== 'transparent' && cor !== 'rgba(0, 0, 0, 0)') {
            document.documentElement.style.setProperty('--cor-sidebar', cor);
            return;
        }
    }
}

function obterDataHoraAtualInput() {
    const agora = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    return agora.getFullYear() + '-'
        + pad(agora.getMonth() + 1) + '-'
        + pad(agora.getDate()) + 'T'
        + pad(agora.getHours()) + ':'
        + pad(agora.getMinutes());
}

function filtrarAlunosDropdown() {
    const input = document.getElementById('pesquisaAlunoInput');
    const termo = input ? input.value.toLowerCase().trim() : '';
    const container = document.getElementById('listaAlunosContainer');
    const itens = document.querySelectorAll('#listaAlunosContainer .oco-aluno-item');

    // Sem texto digitado, a lista permanece oculta
    if (!termo) {
        if (container) container.style.display = 'none';
        itens.forEach(item => { item.style.display = 'none'; });
        return;
    }

    // Com texto, a lista aparece e mostra somente os alunos que correspondem
    if (container) container.style.display = 'block';
    itens.forEach(item => {
        const stringBusca = (item.getAttribute('data-busca') || '').toLowerCase();
        item.style.display = stringBusca.includes(termo) ? 'block' : 'none';
    });
}

function atualizarAlunosSelecionados() {
    const containerSelecionados = document.getElementById('containerAlunosSelecionados');
    if (!containerSelecionados) return;

    const checkboxes = document.querySelectorAll('#listaAlunosContainer input[name="alunos[]"]:checked');
    containerSelecionados.innerHTML = '';

    if (checkboxes.length === 0) {
        containerSelecionados.innerHTML = '<span class="oco-nenhum-aluno" id="nenhumAlunoTexto">Nenhum aluno selecionado.</span>';
        return;
    }

    checkboxes.forEach(chk => {
        const alunoId = chk.value;
        const alunoLabel = chk.getAttribute('data-label') || '';

        const badge = document.createElement('div');
        badge.className = 'oco-badge-aluno';

        const spanTexto = document.createElement('span');
        spanTexto.textContent = alunoLabel;

        const spanRemover = document.createElement('span');
        spanRemover.className = 'oco-remover-aluno';
        spanRemover.title = 'Remover';
        spanRemover.setAttribute('aria-label', 'Remover aluno');
        spanRemover.textContent = '×';
        spanRemover.onclick = function () {
            removerAlunoSelecionado(alunoId);
        };

        badge.appendChild(spanTexto);
        badge.appendChild(spanRemover);
        containerSelecionados.appendChild(badge);
    });
}

function removerAlunoSelecionado(id) {
    const checkbox = document.querySelector('#listaAlunosContainer input[name="alunos[]"][value="' + id + '"]');
    if (checkbox) {
        checkbox.checked = false;
        atualizarAlunosSelecionados();
    }
}

document.addEventListener('DOMContentLoaded', function () {
    sincronizarCorSidebar();
    exibirAvisoPesquisaOco();

    const formSalvar = document.getElementById('formSalvarOcorrencia');
    if (formSalvar) {
        formSalvar.onsubmit = function (e) {
            e.preventDefault();

            const acaoAtual = document.getElementById('acaoModal').value;
            const tipo = document.getElementById('modal_tipo').value;
            const acaoId = document.getElementById('modal_acao').value;
            const periodo = document.getElementById('modal_periodo').value;
            const dtaoco = document.getElementById('modal_dtaoco').value.trim();
            const relato = document.getElementById('modal_relato').value.trim();

            if (acaoAtual === 'inserir') {
                const selecionados = document.querySelectorAll('#listaAlunosContainer input[name="alunos[]"]:checked');
                if (selecionados.length === 0) {
                    alertaOcorrencia({
                        icon: 'warning',
                        title: 'Atenção',
                        mensagem: 'Selecione ao menos um aluno para registrar a ocorrência.'
                    });
                    return false;
                }
            } else {
                const idAlunoEdicao = parseInt(document.getElementById('id_aluno_edicao').value || '0', 10);
                if (idAlunoEdicao <= 0) {
                    alertaOcorrencia({
                        icon: 'warning',
                        title: 'Atenção',
                        mensagem: 'Aluno inválido para alteração.'
                    });
                    return false;
                }
            }

            if (!tipo || parseInt(tipo, 10) <= 0) {
                alertaOcorrencia({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Selecione o tipo de ocorrência.'
                });
                return false;
            }

            if (!acaoId || parseInt(acaoId, 10) <= 0) {
                alertaOcorrencia({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Selecione a ação da ocorrência.'
                });
                return false;
            }

            if (!periodo || parseInt(periodo, 10) <= 0) {
                alertaOcorrencia({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Selecione o período da ocorrência.'
                });
                return false;
            }

            if (!dtaoco) {
                alertaOcorrencia({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Informe a data e hora da ocorrência.'
                });
                return false;
            }

            if (!relato) {
                alertaOcorrencia({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Preencha o relato da ocorrência.'
                });
                return false;
            }

            enviarDadosFormularioOcorrencia(formSalvar);
            return false;
        };
    }
});

function abrirModalNovo() {
    const modal = document.getElementById('modalOcorrencia');
    if (!modal) return;

    document.getElementById('acaoModal').value = 'inserir';
    document.getElementById('id_ocorrencia').value = '';
    document.getElementById('id_aluno_edicao').value = '';
    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-plus-circle"></i> Novo Registro de Ocorrência';
    document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Cadastrar Registro';

    document.getElementById('grupo_aluno_cadastro').style.display = 'block';
    document.getElementById('grupo_aluno_texto').style.display = 'none';

    const buscaInput = document.getElementById('pesquisaAlunoInput');
    if (buscaInput) {
        buscaInput.value = '';
    }
    filtrarAlunosDropdown();

    document.querySelectorAll('#listaAlunosContainer input[name="alunos[]"]').forEach(chk => {
        chk.checked = false;
    });
    atualizarAlunosSelecionados();

    document.getElementById('modal_tipo').value = '';
    document.getElementById('modal_acao').value = '';
    document.getElementById('modal_periodo').value = '';
    document.getElementById('modal_dtaoco').value = obterDataHoraAtualInput();
    document.getElementById('modal_relato').value = '';

    modal.style.display = 'flex';
}

function abrirModalEditar(idOcorrencia, alunoId, nomeAluno, codigoAluno, tipoId, acaoId, periodoId, dtaoco, relato) {
    const modal = document.getElementById('modalOcorrencia');
    if (!modal) return;

    document.getElementById('acaoModal').value = 'alterar';
    document.getElementById('id_ocorrencia').value = idOcorrencia;
    document.getElementById('id_aluno_edicao').value = alunoId || '';
    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-pencil-square-o"></i> Alterar Registro de Ocorrência';
    document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Salvar Alterações';

    document.getElementById('grupo_aluno_cadastro').style.display = 'none';
    document.getElementById('grupo_aluno_texto').style.display = 'block';

    const rotuloAluno = (codigoAluno ? codigoAluno + ' - ' : '') + (nomeAluno || '');
    document.getElementById('texto_aluno_edicao').textContent = rotuloAluno;

    document.getElementById('modal_tipo').value = tipoId || '';
    document.getElementById('modal_acao').value = acaoId || '';
    document.getElementById('modal_periodo').value = periodoId || '';

    if (dtaoco) {
        document.getElementById('modal_dtaoco').value = String(dtaoco).replace(' ', 'T').substring(0, 16);
    } else {
        document.getElementById('modal_dtaoco').value = obterDataHoraAtualInput();
    }

    document.getElementById('modal_relato').value = relato || '';

    modal.style.display = 'flex';
}

function fecharModal() {
    const modal = document.getElementById('modalOcorrencia');
    if (modal) {
        modal.style.display = 'none';
    }
}

function abrirModalEstatisticas() {
    const modal = document.getElementById('modalEstatisticas');
    if (modal) {
        modal.style.display = 'flex';
    }
}

function fecharModalEstatisticas() {
    const modal = document.getElementById('modalEstatisticas');
    if (modal) {
        modal.style.display = 'none';
    }
}

function interpretarRespostaJson(texto) {
    try {
        return JSON.parse(texto);
    } catch (e) {}

    const inicio = texto.lastIndexOf('{"sucesso"');
    if (inicio !== -1) {
        const fim = texto.lastIndexOf('}');
        if (fim > inicio) {
            try {
                return JSON.parse(texto.substring(inicio, fim + 1));
            } catch (e) {}
        }
    }
    return null;
}

function confirmarExclusao(idOcorrencia, nomeAluno, tipoDescricao, dataHoraBr) {
    alertaOcorrencia({
        title: 'Tem certeza?',
        icon: 'warning',
        html: '<p class="swal-fil-intro swal-fil-intro-unica">Deseja realmente excluir esta ocorrência?<br><br>'
            + '<strong>Aluno:</strong> ' + escaparHtml(String(nomeAluno)) + '<br>'
            + '<strong>Tipo:</strong> ' + escaparHtml(String(tipoDescricao)) + '<br>'
            + '<strong>Data/Hora:</strong> ' + escaparHtml(String(dataHoraBr)) + '</p>',
        showCancelButton: true,
        reverseButtons: true,
        focusCancel: true,
        confirmButtonText: 'Sim, excluir!',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            fetch(`/prisma/blank.php?pagina=ocorrencias/ocorrencias&acao=excluir&id=${encodeURIComponent(idOcorrencia)}&_=${Date.now()}`, {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin'
            })
            .then(response => response.text())
            .then(texto => {
                const data = interpretarRespostaJson(texto);

                if (data && data.sucesso) {
                    mostrarToastOcorrencias(
                        'Exclusão concluída',
                        data.mensagem || 'Ocorrência excluída com sucesso!'
                    ).then(() => {
                        recarregarListagemOcorrencias();
                    });
                } else if (data) {
                    alertaOcorrencia({
                        icon: 'error',
                        title: 'Erro',
                        mensagem: data.mensagem
                    });
                } else {
                    alertaOcorrencia({
                        icon: 'info',
                        title: 'Atualizando listagem',
                        mensagem: 'Não foi possível confirmar a resposta do servidor. A listagem será recarregada.',
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                        recarregarListagemOcorrencias();
                    });
                }
            })
            .catch(() => {
                alertaOcorrencia({
                    icon: 'error',
                    title: 'Erro',
                    mensagem: 'Ocorreu um erro de comunicação com o servidor.'
                });
            });
        }
    });
}

function enviarDadosFormularioOcorrencia(formSalvar) {
    const formData = new FormData(formSalvar);
    const btnSubmit = formSalvar.querySelector('button[type="submit"]');
    const acaoAtual = document.getElementById('acaoModal').value;
    const eraAlteracao = acaoAtual === 'alterar';
    const textoBotaoOriginal = acaoAtual === 'inserir'
        ? '<i class="fa fa-save"></i> Cadastrar Registro'
        : '<i class="fa fa-save"></i> Salvar Alterações';

    if (btnSubmit) {
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Salvando...';
    }

    fetch(formSalvar.action, {
        method: 'POST',
        body: formData,
        credentials: 'same-origin'
    })
    .then(response => response.text().then(texto => {
        const j = interpretarRespostaJson(texto);
        if (!j) {
            throw new Error(texto);
        }
        return j;
    }))
    .then(data => {
        if (data.sucesso) {
            fecharModal();
            const tituloToast = eraAlteracao ? 'Alteração salva' : 'Cadastro realizado';
            const textoToast = data.mensagem || (eraAlteracao ? 'Ocorrência alterada com sucesso!' : 'Ocorrência cadastrada com sucesso!');
            mostrarToastOcorrencias(tituloToast, textoToast).then(() => {
                recarregarListagemOcorrencias();
            });
        } else {
            alertaOcorrencia({
                icon: 'error',
                title: 'Atenção',
                mensagem: data.mensagem
            });
            if (btnSubmit) {
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = textoBotaoOriginal;
            }
        }
    })
    .catch(() => {
        alertaOcorrencia({
            icon: 'error',
            title: 'Erro Crítico',
            mensagem: 'Ocorreu um erro ao enviar os dados.'
        });
        if (btnSubmit) {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = textoBotaoOriginal;
        }
    });
}

window.addEventListener('click', function (event) {
    const modalOco = document.getElementById('modalOcorrencia');
    const modalEst = document.getElementById('modalEstatisticas');
    if (event.target === modalOco) {
        fecharModal();
    }
    if (event.target === modalEst) {
        fecharModalEstatisticas();
    }
});