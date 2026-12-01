/* ==========================================================================
   filiacao.js - Scripts da página de Gerenciamento de Filiação
   Local: /prisma/scripts/filiacao.js
   Usado por: /prisma/administracao/filiacao.php
   Requer: jQuery, Select2 e SweetAlert2 (Swal) carregados antes deste arquivo.
   ========================================================================== */

// Dados vindos do PHP (definidos em filiacao.php antes do carregamento deste arquivo):
//   window.mapFiliacoesExistentes -> mapa alunoId => [representanteId, ...] para validar duplicidade
//   window.avisoPesquisa          -> aviso da pesquisa (aluno sem filiação / não encontrado) ou null
window.mapFiliacoesExistentes = window.mapFiliacoesExistentes || {};
window.avisoPesquisa = window.avisoPesquisa || null;
const mapFiliacoesExistentes = window.mapFiliacoesExistentes;
const avisoPesquisa = window.avisoPesquisa;

const FUNDO_ESBRANQUICADO_FIL = 'rgba(241, 245, 249, 0.72)';
const TEMPO_TOAST_FILIACAO = 2200;

function escaparHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
}

// Configuração visual padrão de TODOS os SweetAlerts da página (sucesso, erro, aviso, confirmação).
// O estilo correspondente fica em /prisma/estilos/filiacao.css (classes swal-fil-*).
const ALERTA_FILIACAO_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_ESBRANQUICADO_FIL,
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

function garantirEstiloToastFiliacao() {
    if (document.getElementById('fil-toast-estilo')) return;

    const estilo = document.createElement('style');
    estilo.id = 'fil-toast-estilo';
    estilo.textContent = [
        '.fil-toast-area {',
        '  position: fixed; top: 22px; right: 22px; z-index: 2000;',
        '  pointer-events: none;',
        '}',
        '.fil-toast {',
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
        '  animation: fil-toast-entrada 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;',
        '}',
        '.fil-toast.is-saindo {',
        '  animation: fil-toast-saida 0.35s ease-in both;',
        '}',
        '.fil-toast-icone {',
        '  position: relative; flex-shrink: 0;',
        '  width: 42px; height: 42px; border-radius: 50%;',
        '  display: flex; align-items: center; justify-content: center;',
        '  background: linear-gradient(135deg, #34d399, #059669);',
        '  color: #ffffff; font-size: 20px;',
        '  box-shadow: 0 6px 16px rgba(16,185,129,0.35);',
        '  animation: fil-toast-icone 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.15s both;',
        '}',
        '.fil-toast-icone::after {',
        '  content: ""; position: absolute; inset: -6px; border-radius: 50%;',
        '  border: 2px solid rgba(16,185,129,0.45);',
        '  animation: fil-toast-pulso 1.8s ease-out 0.6s infinite;',
        '}',
        '.fil-toast-corpo { min-width: 0; display: flex; flex-direction: column; gap: 2px; }',
        '.fil-toast-titulo {',
        '  font-size: 14px; font-weight: 600; letter-spacing: 0.01em;',
        '  color: var(--gold, #d4a94f);',
        '}',
        '.fil-toast-texto { font-size: 13px; color: var(--text-200, #e2e8f0); line-height: 1.35; }',
        '.fil-toast-barra {',
        '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
        '  background: rgba(212,169,79,0.15);',
        '}',
        '.fil-toast-progresso {',
        '  height: 100%; width: 100%; transform-origin: left center;',
        '  background: linear-gradient(90deg, var(--gold, #d4a94f), #f5d98a);',
        '  animation: fil-toast-progresso linear both;',
        '}',
        '@keyframes fil-toast-entrada {',
        '  0%   { opacity: 0; transform: translateX(48px) scale(0.94); }',
        '  60%  { opacity: 1; transform: translateX(-6px) scale(1.01); }',
        '  100% { opacity: 1; transform: translateX(0) scale(1); }',
        '}',
        '@keyframes fil-toast-saida {',
        '  to { opacity: 0; transform: translateX(48px) scale(0.96); }',
        '}',
        '@keyframes fil-toast-icone {',
        '  0%   { transform: scale(0) rotate(-40deg); }',
        '  100% { transform: scale(1) rotate(0deg); }',
        '}',
        '@keyframes fil-toast-pulso {',
        '  0%   { transform: scale(0.9); opacity: 0.9; }',
        '  100% { transform: scale(1.7); opacity: 0; }',
        '}',
        '@keyframes fil-toast-progresso {',
        '  from { transform: scaleX(1); }',
        '  to   { transform: scaleX(0); }',
        '}',
        '@media (prefers-reduced-motion: reduce) {',
        '  .fil-toast, .fil-toast.is-saindo, .fil-toast-icone, .fil-toast-icone::after,',
        '  .fil-toast-progresso { animation: none !important; }',
        '}'
    ].join('\n');

    document.head.appendChild(estilo);
}

function areaToastFiliacao() {
    let area = document.getElementById('fil-toast-area');
    if (!area) {
        area = document.createElement('div');
        area.id = 'fil-toast-area';
        area.className = 'fil-toast-area';
        document.body.appendChild(area);
    }
    return area;
}

function mostrarToastFiliacao(titulo, texto) {
    garantirEstiloToastFiliacao();

    return new Promise(function (resolve) {
        const toast = document.createElement('div');
        toast.className = 'fil-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        const icone = document.createElement('div');
        icone.className = 'fil-toast-icone';
        const i = document.createElement('i');
        i.className = 'fa fa-check';
        i.setAttribute('aria-hidden', 'true');
        icone.appendChild(i);

        const corpo = document.createElement('div');
        corpo.className = 'fil-toast-corpo';
        const tituloEl = document.createElement('span');
        tituloEl.className = 'fil-toast-titulo';
        tituloEl.textContent = titulo;
        const textoEl = document.createElement('span');
        textoEl.className = 'fil-toast-texto';
        textoEl.textContent = texto;
        corpo.appendChild(tituloEl);
        corpo.appendChild(textoEl);

        const barra = document.createElement('div');
        barra.className = 'fil-toast-barra';
        const progresso = document.createElement('div');
        progresso.className = 'fil-toast-progresso';
        progresso.style.animationDuration = TEMPO_TOAST_FILIACAO + 'ms';
        barra.appendChild(progresso);

        toast.appendChild(icone);
        toast.appendChild(corpo);
        toast.appendChild(barra);
        areaToastFiliacao().appendChild(toast);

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

        const temporizador = setTimeout(sair, TEMPO_TOAST_FILIACAO);
        toast.addEventListener('click', sair);
    });
}

// Exibe um SweetAlert no layout padrão.
// Use "mensagem" (texto simples, já escapado aqui) ou "html" (conteúdo próprio, escape por conta de quem chama).
function alertaFiliacao(opcoes) {
    const config = Object.assign({}, ALERTA_FILIACAO_BASE, opcoes);
    if (config.mensagem !== undefined) {
        config.html = '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(config.mensagem)) + '</p>';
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

    if (avisoPesquisa.tipo === 'sem_filiacao') {
        const plural = avisoPesquisa.alunos.length > 1;

        const itens = avisoPesquisa.alunos.map(a =>
            '<div class="swal-fil-item">'
            + '<span class="swal-fil-codigo">' + escaparHtml(String(a.codigo)) + '</span>'
            + '<span class="swal-fil-nome">' + escaparHtml(String(a.nome)) + '</span>'
            + '</div>'
        ).join('');

        const mais = avisoPesquisa.mais ? '<div class="swal-fil-mais">e outros alunos...</div>' : '';

        alertaFiliacao({
            icon: 'info',
            title: 'Filiação não cadastrada',
            confirmButtonText: 'Entendi',
            html:
                '<p class="swal-fil-intro">'
                + (plural
                    ? 'Os alunos pesquisados ainda não possuem filiação cadastrada:'
                    : 'O aluno pesquisado ainda não possui filiação cadastrada:')
                + '</p>'
                + '<div class="swal-fil-lista">' + itens + mais + '</div>'
                + '<div class="swal-fil-aviso">Utilize o botão '
                + '<span class="swal-fil-destaque"><i class="fa fa-plus"></i> Novo Registro</span>'
                + ' antes para fazer o registro da filiação.</div>'
        }).then(focarBusca);
    } else if (avisoPesquisa.tipo === 'nao_encontrado') {
        alertaFiliacao({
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
        dropdownParent: $('#modalFiliacao'),
        width: '100%',
        placeholder: 'Selecione uma opção...',
        allowClear: true
    });
});

function abrirModalNovo() {
    const modal = document.getElementById('modalFiliacao');
    if (modal) {
        document.getElementById('acaoModal').value = 'inserir';
        document.getElementById('id_filiacao').value = '';
        document.getElementById('tituloModal').innerHTML = '<i class="fa fa-plus-circle"></i> Novo Registro de Filiação';
        document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Cadastrar Filiação';

        // Exibe o campo de seleção de aluno e limpa os selects deixando em branco
        document.getElementById('grupo_aluno').style.display = 'block';
        $('#modal_aluno_id').val(null).trigger('change');
        $('#modal_representante_id').val(null).trigger('change');
        document.getElementById('modal_tipo').value = '';

        modal.style.display = 'flex';
    }
}

function abrirModalEditar(filiacaoId, tipo, representanteId) {
    const modal = document.getElementById('modalFiliacao');
    if (modal) {
        document.getElementById('acaoModal').value = 'alterar';
        document.getElementById('id_filiacao').value = filiacaoId;
        document.getElementById('tituloModal').innerHTML = '<i class="fa fa-pencil-square-o"></i> Alterar Filiação';
        document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Salvar Alterações';

        // Oculta o campo de seleção de aluno na edição
        document.getElementById('grupo_aluno').style.display = 'none';

        document.getElementById('modal_tipo').value = tipo || '';
        $('#modal_representante_id').val(representanteId || '').trigger('change');

        modal.style.display = 'flex';
    }
}

function fecharModal() {
    const modal = document.getElementById('modalFiliacao');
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
function confirmarExclusao(idFiliacao, nomeAluno) {
    alertaFiliacao({
        title: 'Tem certeza?',
        icon: 'warning',
        html: '<p class="swal-fil-intro swal-fil-intro-unica">Deseja realmente excluir este registro de filiação do aluno '
            + '<strong>' + escaparHtml(String(nomeAluno)) + '</strong>?</p>',
        showCancelButton: true,
        reverseButtons: true,
        focusCancel: true,
        confirmButtonText: 'Sim, excluir!',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            fetch(`blank.php?pagina=administracao/filiacao&acao=excluir&id=${idFiliacao}&_=${Date.now()}`, {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin'
            })
            .then(response => response.text())
            .then(texto => {
                const data = interpretarRespostaJson(texto);

                if (data && data.sucesso) {
                    alertaFiliacao({
                        icon: 'success',
                        title: 'Excluído!',
                        mensagem: data.mensagem,
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => {
                        window.location.reload();
                    });
                } else if (data) {
                    alertaFiliacao({
                        icon: 'error',
                        title: 'Erro',
                        mensagem: data.mensagem
                    });
                } else {
                    // Resposta ilegível: a exclusão pode ter sido executada, então recarrega a listagem
                    alertaFiliacao({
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
                alertaFiliacao({
                    icon: 'error',
                    title: 'Erro',
                    mensagem: 'Ocorreu um erro de comunicação com o servidor.'
                });
            });
        }
    });
}

// Submissão do formulário via AJAX com validação de duplicidade
document.addEventListener("DOMContentLoaded", function() {
    const formSalvar = document.getElementById("formSalvarFiliacao");
    if (formSalvar) {
        formSalvar.onsubmit = function(e) {
            e.preventDefault();

            const acaoAtual = document.getElementById('acaoModal').value;
            const alunoId = $('#modal_aluno_id').val();
            const representanteId = $('#modal_representante_id').val();

            // Verificação de duplicidade no modo de Inclusão
            if (acaoAtual === 'inserir' && alunoId && representanteId) {
                if (mapFiliacoesExistentes[alunoId] && mapFiliacoesExistentes[alunoId].includes(parseInt(representanteId))) {
                    alertaFiliacao({
                        title: 'Atenção: Filiação já existente!',
                        icon: 'warning',
                        mensagem: 'Este responsável já está vinculado a este aluno. Deseja realmente gravar este registro duplicado?',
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
        ? '<i class="fa fa-save"></i> Cadastrar Filiação'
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
            const textoToast  = data.mensagem || (acaoAtual === 'alterar' ? 'Registro de filiação alterado com sucesso!' : 'Novo registro de filiação cadastrado com sucesso!');
            mostrarToastFiliacao(tituloToast, textoToast).then(() => {
                window.location.reload();
            });
        } else {
            alertaFiliacao({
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
        alertaFiliacao({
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
    const modal = document.getElementById('modalFiliacao');
    if (event.target === modal) {
        fecharModal();
    }
});