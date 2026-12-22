/* ==========================================================================
   documentos.js - Scripts da página de Gerenciamento de Documentos
   Local: /prisma/scripts/documentos.js
   Padrão de animações de sucesso (toast com barra de progresso) e fundo
   esbranquicado iguais ao padrão PRISMA.
   Requer: jQuery, Select2 e SweetAlert2 (Swal) carregados antes deste arquivo.
   ========================================================================== */

window.avisoPesquisa = window.avisoPesquisa || null;
const avisoPesquisa = window.avisoPesquisa;

const FUNDO_ESBRANQUICADO_DOC = 'rgba(241, 245, 249, 0.72)';
const TEMPO_TOAST_DOCUMENTO = 2200;

function escaparHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
}

function garantirEstiloToastDocumento() {
    if (document.getElementById('doc-toast-estilo')) return;

    const estilo = document.createElement('style');
    estilo.id = 'doc-toast-estilo';
    estilo.textContent = [
        '.doc-toast-area {',
        '  position: fixed; top: 22px; right: 22px; z-index: 2000;',
        '  pointer-events: none;',
        '}',
        '.doc-toast {',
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
        '  animation: doc-toast-entrada 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;',
        '}',
        '.doc-toast.is-saindo {',
        '  animation: doc-toast-saida 0.35s ease-in both;',
        '}',
        '.doc-toast-icone {',
        '  position: relative; flex-shrink: 0;',
        '  width: 42px; height: 42px; border-radius: 50%;',
        '  display: flex; align-items: center; justify-content: center;',
        '  background: linear-gradient(135deg, #34d399, #059669);',
        '  color: #ffffff; font-size: 20px;',
        '  box-shadow: 0 6px 16px rgba(16,185,129,0.35);',
        '  animation: doc-toast-icone 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.15s both;',
        '}',
        '.doc-toast-icone::after {',
        '  content: ""; position: absolute; inset: -6px; border-radius: 50%;',
        '  border: 2px solid rgba(16,185,129,0.45);',
        '  animation: doc-toast-pulso 1.8s ease-out 0.6s infinite;',
        '}',
        '.doc-toast-corpo { min-width: 0; display: flex; flex-direction: column; gap: 2px; }',
        '.doc-toast-titulo {',
        '  font-size: 14px; font-weight: 600; letter-spacing: 0.01em;',
        '  color: var(--gold, #d4a94f);',
        '}',
        '.doc-toast-texto { font-size: 13px; color: var(--text-200, #e2e8f0); line-height: 1.35; }',
        '.doc-toast-barra {',
        '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
        '  background: rgba(212,169,79,0.15);',
        '}',
        '.doc-toast-progresso {',
        '  height: 100%; width: 100%; transform-origin: left center;',
        '  background: linear-gradient(90deg, var(--gold, #d4a94f), #f5d98a);',
        '  animation: doc-toast-progresso linear both;',
        '}',
        '@keyframes doc-toast-entrada {',
        '  0%   { opacity: 0; transform: translateX(48px) scale(0.94); }',
        '  60%  { opacity: 1; transform: translateX(-6px) scale(1.01); }',
        '  100% { opacity: 1; transform: translateX(0) scale(1); }',
        '}',
        '@keyframes doc-toast-saida {',
        '  to { opacity: 0; transform: translateX(48px) scale(0.96); }',
        '}',
        '@keyframes doc-toast-icone {',
        '  0%   { transform: scale(0) rotate(-40deg); }',
        '  100% { transform: scale(1) rotate(0deg); }',
        '}',
        '@keyframes doc-toast-pulso {',
        '  0%   { transform: scale(0.9); opacity: 0.9; }',
        '  100% { transform: scale(1.7); opacity: 0; }',
        '}',
        '@keyframes doc-toast-progresso {',
        '  from { transform: scaleX(1); }',
        '  to   { transform: scaleX(0); }',
        '}',
        '@media (prefers-reduced-motion: reduce) {',
        '  .doc-toast, .doc-toast.is-saindo, .doc-toast-icone, .doc-toast-icone::after,',
        '  .doc-toast-progresso { animation: none !important; }',
        '}'
    ].join('\n');

    document.head.appendChild(estilo);
}

function areaToastDocumento() {
    let area = document.getElementById('doc-toast-area');
    if (!area) {
        area = document.createElement('div');
        area.id = 'doc-toast-area';
        area.className = 'doc-toast-area';
        document.body.appendChild(area);
    }
    return area;
}

function mostrarToastDocumento(titulo, texto) {
    garantirEstiloToastDocumento();

    return new Promise(function (resolve) {
        const toast = document.createElement('div');
        toast.className = 'doc-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        const icone = document.createElement('div');
        icone.className = 'doc-toast-icone';
        const i = document.createElement('i');
        i.className = 'fa fa-check';
        i.setAttribute('aria-hidden', 'true');
        icone.appendChild(i);

        const corpo = document.createElement('div');
        corpo.className = 'doc-toast-corpo';
        const tituloEl = document.createElement('span');
        tituloEl.className = 'doc-toast-titulo';
        tituloEl.textContent = titulo;
        const textoEl = document.createElement('span');
        textoEl.className = 'doc-toast-texto';
        textoEl.textContent = texto;
        corpo.appendChild(tituloEl);
        corpo.appendChild(textoEl);

        const barra = document.createElement('div');
        barra.className = 'doc-toast-barra';
        const progresso = document.createElement('div');
        progresso.className = 'doc-toast-progresso';
        progresso.style.animationDuration = TEMPO_TOAST_DOCUMENTO + 'ms';
        barra.appendChild(progresso);

        toast.appendChild(icone);
        toast.appendChild(corpo);
        toast.appendChild(barra);
        areaToastDocumento().appendChild(toast);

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

        const temporizador = setTimeout(sair, TEMPO_TOAST_DOCUMENTO);
        toast.addEventListener('click', sair);
    });
}

const ALERTA_FILIACAO_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_ESBRANQUICADO_DOC,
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

    if (avisoPesquisa.tipo === 'sem_documento') {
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
            title: 'Documento não cadastrado',
            confirmButtonText: 'Entendi',
            html:
                '<p class="swal-fil-intro">'
                + (plural
                    ? 'Os alunos pesquisados ainda não possuem documento cadastrado:'
                    : 'O aluno pesquisado ainda não possui documento cadastrado:')
                + '</p>'
                + '<div class="swal-fil-lista">' + itens + mais + '</div>'
                + '<div class="swal-fil-aviso">Utilize o botão '
                + '<span class="swal-fil-destaque"><i class="fa fa-plus"></i> Novo Registro</span>'
                + ' antes para fazer o registro do documento.</div>'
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

document.addEventListener("DOMContentLoaded", function() {
    sincronizarCorSidebar();
    exibirAvisoPesquisa();

    if (typeof window.jQuery !== 'undefined' && typeof $.fn.select2 !== 'undefined') {
        $('.select2-pesquisa').select2({
            dropdownParent: $('#modalDocumento'),
            width: '100%',
            placeholder: 'Selecione ou pesquise o aluno...',
            allowClear: true
        });
    }
});

function abrirModalNovo() {
    const modal = document.getElementById('modalDocumento');
    if (modal) {
        document.getElementById('acaoModal').value = 'inserir';
        document.getElementById('id_documento').value = '';
        document.getElementById('tituloModal').innerHTML = '<i class="fa fa-plus-circle"></i> Novo Registro de Documento';
        document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Cadastrar Documento';

        document.getElementById('grupo_aluno').style.display = 'block';
        if (typeof window.jQuery !== 'undefined') {
            $('#modal_aluno_id').val(null).trigger('change');
        } else {
            document.getElementById('modal_aluno_id').value = '';
        }
        document.getElementById('modal_tipo').value = '';
        document.getElementById('modal_arquivo').value = '';

        modal.style.display = 'flex';
    }
}

function abrirModalEditar(documentoId, tipo) {
    const modal = document.getElementById('modalDocumento');
    if (modal) {
        document.getElementById('acaoModal').value = 'alterar';
        document.getElementById('id_documento').value = documentoId;
        document.getElementById('tituloModal').innerHTML = '<i class="fa fa-pencil-square-o"></i> Alterar Documento';
        document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Salvar Alterações';

        document.getElementById('grupo_aluno').style.display = 'none';
        document.getElementById('modal_tipo').value = tipo || '';
        document.getElementById('modal_arquivo').value = '';

        modal.style.display = 'flex';
    }
}

function fecharModal() {
    const modal = document.getElementById('modalDocumento');
    if (modal) {
        modal.style.display = 'none';
    }
}

function abrirModalVisualizar(url, tipo) {
    const modal = document.getElementById('modalVisualizar');
    if (!modal) return;

    const area = document.getElementById('conteudoVisualizar');
    const extensao = url.split('?')[0].split('.').pop().toLowerCase();
    let elemento;

    if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'].includes(extensao)) {
        elemento = document.createElement('img');
        elemento.src = url;
        elemento.alt = tipo;
    } else if (['pdf', 'txt'].includes(extensao)) {
        elemento = document.createElement('iframe');
        elemento.src = url;
        elemento.title = tipo;
    } else {
        elemento = document.createElement('p');
        elemento.textContent = 'Este formato não pode ser exibido aqui. Use o botão "Abrir em nova aba".';
    }

    area.innerHTML = '';
    area.appendChild(elemento);
    document.getElementById('tituloVisualizar').textContent = tipo;
    document.getElementById('linkNovaAba').href = url;
    modal.style.display = 'flex';
}

function fecharModalVisualizar() {
    const modal = document.getElementById('modalVisualizar');
    if (modal) {
        modal.style.display = 'none';
        document.getElementById('conteudoVisualizar').innerHTML = '';
    }
}

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        fecharModalVisualizar();
    }
});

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

function confirmarExclusao(idDocumento, nomeAluno) {
    alertaFiliacao({
        title: 'Tem certeza?',
        icon: 'warning',
        html: '<p class="swal-fil-intro swal-fil-intro-unica">Deseja realmente excluir este registro de documento do aluno '
            + '<strong>' + escaparHtml(String(nomeAluno)) + '</strong>?</p>',
        showCancelButton: true,
        reverseButtons: true,
        focusCancel: true,
        confirmButtonText: 'Sim, excluir!',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            fetch(`blank.php?pagina=administracao/documentos&acao=excluir&id=${idDocumento}&_=${Date.now()}`, {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin'
            })
            .then(response => response.text())
            .then(texto => {
                const data = interpretarRespostaJson(texto);

                if (data && data.sucesso) {
                    mostrarToastDocumento(
                        'Exclusão concluída',
                        data.mensagem || 'Documento excluído com sucesso!'
                    ).then(() => {
                        window.location.reload();
                    });
                } else if (data) {
                    alertaFiliacao({
                        icon: 'error',
                        title: 'Erro',
                        mensagem: data.mensagem
                    });
                } else {
                    alertaFiliacao({
                        icon: 'info',
                        title: 'Atualizando listagem',
                        mensagem: 'Não foi possível confirmar a resposta do servidor. A listagem será recarregada.',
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

document.addEventListener("DOMContentLoaded", function() {
    const formSalvar = document.getElementById("formSalvarDocumento");
    if (formSalvar) {
        formSalvar.onsubmit = function(e) {
            e.preventDefault();
            enviarDadosFormulario(formSalvar);
            return false;
        };
    }
});

function enviarDadosFormulario(formSalvar) {
    const formData = new FormData(formSalvar);
    const btnSubmit = formSalvar.querySelector('button[type="submit"]');
    const acaoAtual = document.getElementById('acaoModal').value;
    const eraAlteracao = acaoAtual === 'alterar';
    const textoBotaoOriginal = acaoAtual === 'inserir'
        ? '<i class="fa fa-save"></i> Cadastrar Documento'
        : '<i class="fa fa-save"></i> Salvar Alterações';

    if (btnSubmit) {
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Salvando...';
    }

    fetch(formSalvar.action, {
        method: "POST",
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.sucesso) {
            fecharModal();
            const tituloToast = eraAlteracao ? 'Alteração salva' : 'Cadastro realizado';
            const textoToast  = data.mensagem || (eraAlteracao ? 'Documento alterado com sucesso!' : 'Documento inserido com sucesso!');
            mostrarToastDocumento(tituloToast, textoToast).then(() => {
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

window.addEventListener('click', function(event) {
    const modal = document.getElementById('modalDocumento');
    if (event.target === modal) {
        fecharModal();
    }
    if (event.target === document.getElementById('modalVisualizar')) {
        fecharModalVisualizar();
    }
});