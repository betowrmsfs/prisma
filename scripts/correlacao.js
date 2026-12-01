/* ==========================================================================
   correlacao.js - Scripts da página de Gerenciamento de Correlação
   Local: /prisma/scripts/correlacao.js
   Usado por: /prisma/paginas/administracao/correlacao.php
   Requer: jQuery, Select2 e SweetAlert2 (Swal) carregados antes deste arquivo.
   ========================================================================== */

window.mapCorrelacoesExistentes = window.mapCorrelacoesExistentes || {};
window.avisoPesquisa = window.avisoPesquisa || null;
const mapCorrelacoesExistentes = window.mapCorrelacoesExistentes;
const avisoPesquisa = window.avisoPesquisa;

const FUNDO_ESBRANQUICADO_CORR = 'rgba(241, 245, 249, 0.72)';
const TEMPO_TOAST_CORRELACAO = 2200;

function escaparHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
}

// Configuração visual padrão de TODOS os SweetAlerts da página (sucesso, erro, aviso, confirmação).
// O estilo correspondente fica em /prisma/estilos/correlacao.css (classes swal-corr-*).
const ALERTA_CORRELACAO_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_ESBRANQUICADO_CORR,
    showClass: { popup: 'swal-corr-entrada' },
    customClass: {
        container: 'swal-corr-container',
        popup: 'swal-corr-popup',
        title: 'swal-corr-titulo',
        htmlContainer: 'swal-corr-html',
        actions: 'swal-corr-acoes',
        confirmButton: 'swal-corr-btn',
        cancelButton: 'swal-corr-btn'
    }
};

function garantirEstiloToastCorrelacao() {
    if (document.getElementById('corr-toast-estilo')) return;

    const estilo = document.createElement('style');
    estilo.id = 'corr-toast-estilo';
    estilo.textContent = [
        '.corr-toast-area {',
        '  position: fixed; top: 22px; right: 22px; z-index: 2000;',
        '  pointer-events: none;',
        '}',
        '.corr-toast {',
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
        '  animation: corr-toast-entrada 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;',
        '}',
        '.corr-toast.is-saindo {',
        '  animation: corr-toast-saida 0.35s ease-in both;',
        '}',
        '.corr-toast-icone {',
        '  position: relative; flex-shrink: 0;',
        '  width: 42px; height: 42px; border-radius: 50%;',
        '  display: flex; align-items: center; justify-content: center;',
        '  background: linear-gradient(135deg, #34d399, #059669);',
        '  color: #ffffff; font-size: 20px;',
        '  box-shadow: 0 6px 16px rgba(16,185,129,0.35);',
        '  animation: corr-toast-icone 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.15s both;',
        '}',
        '.corr-toast-icone::after {',
        '  content: ""; position: absolute; inset: -6px; border-radius: 50%;',
        '  border: 2px solid rgba(16,185,129,0.45);',
        '  animation: corr-toast-pulso 1.8s ease-out 0.6s infinite;',
        '}',
        '.corr-toast-corpo { min-width: 0; display: flex; flex-direction: column; gap: 2px; }',
        '.corr-toast-titulo {',
        '  font-size: 14px; font-weight: 600; letter-spacing: 0.01em;',
        '  color: var(--gold, #d4a94f);',
        '}',
        '.corr-toast-texto { font-size: 13px; color: var(--text-200, #e2e8f0); line-height: 1.35; }',
        '.corr-toast-barra {',
        '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
        '  background: rgba(212,169,79,0.15);',
        '}',
        '.corr-toast-progresso {',
        '  height: 100%; width: 100%; transform-origin: left center;',
        '  background: linear-gradient(90deg, var(--gold, #d4a94f), #f5d98a);',
        '  animation: corr-toast-progresso linear both;',
        '}',
        '@keyframes corr-toast-entrada {',
        '  0%   { opacity: 0; transform: translateX(48px) scale(0.94); }',
        '  60%  { opacity: 1; transform: translateX(-6px) scale(1.01); }',
        '  100% { opacity: 1; transform: translateX(0) scale(1); }',
        '}',
        '@keyframes corr-toast-saida {',
        '  to { opacity: 0; transform: translateX(48px) scale(0.96); }',
        '}',
        '@keyframes corr-toast-icone {',
        '  0%   { transform: scale(0) rotate(-40deg); }',
        '  100% { transform: scale(1) rotate(0deg); }',
        '}',
        '@keyframes corr-toast-pulso {',
        '  0%   { transform: scale(0.9); opacity: 0.9; }',
        '  100% { transform: scale(1.7); opacity: 0; }',
        '}',
        '@keyframes corr-toast-progresso {',
        '  from { transform: scaleX(1); }',
        '  to   { transform: scaleX(0); }',
        '}',
        '@media (prefers-reduced-motion: reduce) {',
        '  .corr-toast, .corr-toast.is-saindo, .corr-toast-icone, .corr-toast-icone::after,',
        '  .corr-toast-progresso { animation: none !important; }',
        '}'
    ].join('\n');

    document.head.appendChild(estilo);
}

function areaToastCorrelacao() {
    let area = document.getElementById('corr-toast-area');
    if (!area) {
        area = document.createElement('div');
        area.id = 'corr-toast-area';
        area.className = 'corr-toast-area';
        document.body.appendChild(area);
    }
    return area;
}

function mostrarToastCorrelacao(titulo, texto) {
    garantirEstiloToastCorrelacao();

    return new Promise(function (resolve) {
        const toast = document.createElement('div');
        toast.className = 'corr-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        const icone = document.createElement('div');
        icone.className = 'corr-toast-icone';
        const i = document.createElement('i');
        i.className = 'fa fa-check';
        i.setAttribute('aria-hidden', 'true');
        icone.appendChild(i);

        const corpo = document.createElement('div');
        corpo.className = 'corr-toast-corpo';
        const tituloEl = document.createElement('span');
        tituloEl.className = 'corr-toast-titulo';
        tituloEl.textContent = titulo;
        const textoEl = document.createElement('span');
        textoEl.className = 'corr-toast-texto';
        textoEl.textContent = texto;
        corpo.appendChild(tituloEl);
        corpo.appendChild(textoEl);

        const barra = document.createElement('div');
        barra.className = 'corr-toast-barra';
        const progresso = document.createElement('div');
        progresso.className = 'corr-toast-progresso';
        progresso.style.animationDuration = TEMPO_TOAST_CORRELACAO + 'ms';
        barra.appendChild(progresso);

        toast.appendChild(icone);
        toast.appendChild(corpo);
        toast.appendChild(barra);
        areaToastCorrelacao().appendChild(toast);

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

        const temporizador = setTimeout(sair, TEMPO_TOAST_CORRELACAO);
        toast.addEventListener('click', sair);
    });
}

// Exibe um SweetAlert no layout padrão.
function alertaCorrelacao(opcoes) {
    const config = Object.assign({}, ALERTA_CORRELACAO_BASE, opcoes);
    if (config.mensagem !== undefined) {
        config.html = '<p class="swal-corr-intro swal-corr-intro-unica">' + escaparHtml(String(config.mensagem)) + '</p>';
        delete config.mensagem;
    }
    return Swal.fire(config);
}

function exibirAvisoPesquisa() {
    if (!avisoPesquisa) return;

    const campoBusca = document.querySelector('input[name="filtro_busca"]');
    const focarBusca = () => {
        if (campoBusca) {
            campoBusca.focus();
            campoBusca.select();
        }
    };

    if (avisoPesquisa.tipo === 'sem_correlacao') {
        const plural = avisoPesquisa.alunos.length > 1;

        const itens = avisoPesquisa.alunos.map(a =>
            '<div class="swal-corr-item">'
            + '<span class="swal-corr-codigo">' + escaparHtml(String(a.codigo)) + '</span>'
            + '<span class="swal-corr-nome">' + escaparHtml(String(a.nome)) + '</span>'
            + '</div>'
        ).join('');

        const mais = avisoPesquisa.mais ? '<div class="swal-corr-mais">e outros alunos...</div>' : '';

        alertaCorrelacao({
            icon: 'info',
            title: 'Correlação não cadastrada',
            confirmButtonText: 'Entendi',
            html:
                '<p class="swal-corr-intro">'
                + (plural
                    ? 'Os alunos pesquisados ainda não possuem correlações cadastradas:'
                    : 'O aluno pesquisado ainda não possui correlações cadastradas:')
                + '</p>'
                + '<div class="swal-corr-lista">' + itens + mais + '</div>'
                + '<div class="swal-corr-aviso">Utilize o botão '
                + '<span class="swal-corr-destaque"><i class="fa fa-plus"></i> Novo Registro</span>'
                + ' antes para cadastrar a correlação.</div>'
        }).then(focarBusca);
    } else if (avisoPesquisa.tipo === 'nao_encontrado') {
        alertaCorrelacao({
            icon: 'warning',
            title: 'Aluno não encontrado',
            confirmButtonText: 'Entendi',
            mensagem: 'Nenhum aluno foi encontrado com o nome ou código informado.'
        }).then(focarBusca);
    }
}

// Lê a cor real de fundo do menu sidebar e aplica no botão da página atual da paginação
function sincronizarCorSidebar() {
    const seletores = ['.main-sidebar', '.left-side', 'aside.main-sidebar', '.sidebar'];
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

document.addEventListener("DOMContentLoaded", function() {
    sincronizarCorSidebar();
    exibirAvisoPesquisa();

    // Inicializa o Select2 nos selects do modal com suporte a busca integrada
    $('.select2-pesquisa').select2({
        dropdownParent: $('#modalCorrelacao'),
        width: '100%',
        placeholder: 'Selecione uma opção...',
        allowClear: true
    });
});

function abrirModalNovo() {
    const modal = document.getElementById('modalCorrelacao');
    if (modal) {
        document.getElementById('acaoModal').value = 'inserir';
        document.getElementById('id_correlacao').value = '';
        document.getElementById('tituloModal').innerHTML = '<i class="fa fa-plus-circle"></i> Novo Registro de Correlação';
        document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Cadastrar Correlação';

        // Exibe o campo de seleção de aluno e limpa os campos
        document.getElementById('grupo_aluno').style.display = 'block';
        $('#modal_aluno_id').val(null).trigger('change');
        $('#modal_parente_id').val(null).trigger('change');
        document.getElementById('modal_tipo').value = '';

        modal.style.display = 'flex';
    }
}

function abrirModalEditar(correlacaoId, parenteId, tipo) {
    const modal = document.getElementById('modalCorrelacao');
    if (modal) {
        document.getElementById('acaoModal').value = 'alterar';
        document.getElementById('id_correlacao').value = correlacaoId;
        document.getElementById('tituloModal').innerHTML = '<i class="fa fa-pencil-square-o"></i> Alterar Correlação';
        document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Salvar Alterações';

        // Oculta o campo de seleção de aluno principal na edição
        document.getElementById('grupo_aluno').style.display = 'none';

        $('#modal_parente_id').val(parenteId || '').trigger('change');
        document.getElementById('modal_tipo').value = tipo || '';

        modal.style.display = 'flex';
    }
}

function fecharModal() {
    const modal = document.getElementById('modalCorrelacao');
    if (modal) {
        modal.style.display = 'none';
    }
}

// Converte a resposta do servidor em objeto JSON, tolerando HTML/avisos antes ou depois do JSON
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

// Exclusão assíncrona com SweetAlert
function confirmarExclusao(idCorrelacao, nomeAluno) {
    alertaCorrelacao({
        title: 'Tem certeza?',
        icon: 'warning',
        html: '<p class="swal-corr-intro swal-corr-intro-unica">Deseja realmente excluir esta correlação do aluno '
            + '<strong>' + escaparHtml(String(nomeAluno)) + '</strong>?</p>',
        showCancelButton: true,
        reverseButtons: true,
        focusCancel: true,
        confirmButtonText: 'Sim, excluir!',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            fetch(`blank.php?pagina=administracao/correlacao&acao=excluir&id=${idCorrelacao}&_=${Date.now()}`, {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin'
            })
            .then(response => response.text())
            .then(texto => {
                const data = interpretarRespostaJson(texto);

                if (data && data.sucesso) {
                    alertaCorrelacao({
                        icon: 'success',
                        title: 'Excluído!',
                        mensagem: data.mensagem,
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => {
                        window.location.reload();
                    });
                } else if (data) {
                    alertaCorrelacao({
                        icon: 'error',
                        title: 'Erro',
                        mensagem: data.mensagem
                    });
                } else {
                    alertaCorrelacao({
                        icon: 'info',
                        title: 'Atualizando listagem',
                        mensagem: 'Não foi possível confirmar a resposta do servidor. A listagem será recarregada para refletir o estado atual.',
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                        window.location.reload();
                    });
                }
            })
            .catch(() => {
                alertaCorrelacao({
                    icon: 'error',
                    title: 'Erro',
                    mensagem: 'Ocorreu um erro de comunicação com o servidor.'
                });
            });
        }
    });
}

// Submissão do formulário via AJAX com validação de duplicidade e auto-correlação
document.addEventListener("DOMContentLoaded", function() {
    const formSalvar = document.getElementById("formSalvarCorrelacao");
    if (formSalvar) {
        formSalvar.onsubmit = function(e) {
            e.preventDefault();

            const acaoAtual = document.getElementById('acaoModal').value;
            const alunoId = $('#modal_aluno_id').val();
            const parenteId = $('#modal_parente_id').val();

            if (acaoAtual === 'inserir' && alunoId && parenteId) {
                if (parseInt(alunoId) === parseInt(parenteId)) {
                    alertaCorrelacao({
                        icon: 'warning',
                        title: 'Atenção',
                        mensagem: 'Um aluno não pode ser correlacionado com ele mesmo.'
                    });
                    return false;
                }

                if (mapCorrelacoesExistentes[alunoId] && mapCorrelacoesExistentes[alunoId].includes(parseInt(parenteId))) {
                    alertaCorrelacao({
                        title: 'Atenção: Correlação já existente!',
                        icon: 'warning',
                        mensagem: 'Estes alunos já possuem uma correlação cadastrada entre si. Deseja realmente gravar este registro duplicado?',
                        showCancelButton: true,
                        reverseButtons: true,
                        focusCancel: true,
                        confirmButtonText: 'Sim, desejo gravar',
                        cancelButtonText: 'Cancelar'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            enviarDadosFormulario(formSalvar);
                        }
                    });
                    return false;
                }
            }

            enviarDadosFormulario(formSalvar);
            return false;
        };
    }
});

function enviarDadosFormulario(formSalvar) {
    const formData = new FormData(formSalvar);
    const btnSubmit = formSalvar.querySelector('button[type="submit"]');
    const acaoAtual = document.getElementById('acaoModal').value;
    const textoBotaoOriginal = acaoAtual === 'inserir'
        ? '<i class="fa fa-save"></i> Cadastrar Correlação'
        : '<i class="fa fa-save"></i> Salvar Alterações';

    if (btnSubmit) {
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Salvando...';
    }

    fetch(formSalvar.action, {
        method: "POST",
        body: formData
    })
    .then(response => response.text().then(texto => { const j = interpretarRespostaJson(texto); if (!j) { throw new Error(texto); } return j; }))
    .then(data => {
        if (data.sucesso) {
            fecharModal();
            const tituloToast = acaoAtual === 'alterar' ? 'Alteração salva' : 'Cadastro realizado';
            const textoToast  = data.mensagem || (acaoAtual === 'alterar' ? 'Correlação alterada com sucesso!' : 'Nova correlação cadastrada com sucesso!');
            mostrarToastCorrelacao(tituloToast, textoToast).then(() => {
                window.location.reload();
            });
        } else {
            alertaCorrelacao({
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
        alertaCorrelacao({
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

// Fechar modal ao clicar fora da caixa
window.addEventListener('click', function(event) {
    const modal = document.getElementById('modalCorrelacao');
    if (event.target === modal) {
        fecharModal();
    }
});