/* ==========================================================================
   geral.js - Scripts da página de Gerenciamento Geral de Alunos
   Local: /prisma/scripts/geral.js
   - Celular formatado no padrão (xx) x xxxx-xxxx aceitando somente números
   - Familiar e Pais restritos a "Sim" ou "Não" via radiobuttons
   - Toast de sucesso com barra de progresso e popups SweetAlert2 em azul escuro
   Requer: jQuery, Select2 e SweetAlert2 (Swal) carregados antes deste arquivo.
   ========================================================================== */

window.avisoPesquisa = window.avisoPesquisa || null;
const avisoPesquisa = window.avisoPesquisa;

const FUNDO_ESBRANQUICADO_GER = 'rgba(241, 245, 249, 0.72)';
const TEMPO_TOAST_GERAL = 2200;
const URL_LISTAGEM_GERAL = '/prisma/blank.php?pagina=administracao/geral';

function escaparHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
}

function garantirEstiloToastGeral() {
    if (document.getElementById('ger-toast-estilo')) return;

    const estilo = document.createElement('style');
    estilo.id = 'ger-toast-estilo';
    estilo.textContent = [
        '.ger-toast-area {',
        '  position: fixed; top: 22px; right: 22px; z-index: 2000;',
        '  pointer-events: none;',
        '}',
        '.ger-toast {',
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
        '  animation: ger-toast-entrada 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;',
        '}',
        '.ger-toast.is-saindo {',
        '  animation: ger-toast-saida 0.35s ease-in both;',
        '}',
        '.ger-toast-icone {',
        '  position: relative; flex-shrink: 0;',
        '  width: 42px; height: 42px; border-radius: 50%;',
        '  display: flex; align-items: center; justify-content: center;',
        '  background: linear-gradient(135deg, #34d399, #059669);',
        '  color: #ffffff; font-size: 20px;',
        '  box-shadow: 0 6px 16px rgba(16,185,129,0.35);',
        '  animation: ger-toast-icone 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.15s both;',
        '}',
        '.ger-toast-icone::after {',
        '  content: ""; position: absolute; inset: -6px; border-radius: 50%;',
        '  border: 2px solid rgba(16,185,129,0.45);',
        '  animation: ger-toast-pulso 1.8s ease-out 0.6s infinite;',
        '}',
        '.ger-toast-corpo { min-width: 0; display: flex; flex-direction: column; gap: 2px; }',
        '.ger-toast-titulo {',
        '  font-size: 14px; font-weight: 600; letter-spacing: 0.01em;',
        '  color: var(--gold, #d4a94f);',
        '}',
        '.ger-toast-texto { font-size: 13px; color: var(--text-200, #e2e8f0); line-height: 1.35; }',
        '.ger-toast-barra {',
        '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
        '  background: rgba(212,169,79,0.15);',
        '}',
        '.ger-toast-progresso {',
        '  height: 100%; width: 100%; transform-origin: left center;',
        '  background: linear-gradient(90deg, var(--gold, #d4a94f), #f5d98a);',
        '  animation: ger-toast-progresso linear both;',
        '}',
        '@keyframes ger-toast-entrada {',
        '  0%   { opacity: 0; transform: translateX(48px) scale(0.94); }',
        '  60%  { opacity: 1; transform: translateX(-6px) scale(1.01); }',
        '  100% { opacity: 1; transform: translateX(0) scale(1); }',
        '}',
        '@keyframes ger-toast-saida {',
        '  to { opacity: 0; transform: translateX(48px) scale(0.96); }',
        '}',
        '@keyframes ger-toast-icone {',
        '  0%   { transform: scale(0) rotate(-40deg); }',
        '  100% { transform: scale(1) rotate(0deg); }',
        '}',
        '@keyframes ger-toast-pulso {',
        '  0%   { transform: scale(0.9); opacity: 0.9; }',
        '  100% { transform: scale(1.7); opacity: 0; }',
        '}',
        '@keyframes ger-toast-progresso {',
        '  from { transform: scaleX(1); }',
        '  to   { transform: scaleX(0); }',
        '}',
        '@media (prefers-reduced-motion: reduce) {',
        '  .ger-toast, .ger-toast.is-saindo, .ger-toast-icone, .ger-toast-icone::after,',
        '  .ger-toast-progresso { animation: none !important; }',
        '}'
    ].join('\n');

    document.head.appendChild(estilo);
}

function areaToastGeral() {
    let area = document.getElementById('ger-toast-area');
    if (!area) {
        area = document.createElement('div');
        area.id = 'ger-toast-area';
        area.className = 'ger-toast-area';
        document.body.appendChild(area);
    }
    return area;
}

function mostrarToastGeral(titulo, texto) {
    garantirEstiloToastGeral();

    return new Promise(function (resolve) {
        const toast = document.createElement('div');
        toast.className = 'ger-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        const icone = document.createElement('div');
        icone.className = 'ger-toast-icone';
        const i = document.createElement('i');
        i.className = 'fa fa-check';
        i.setAttribute('aria-hidden', 'true');
        icone.appendChild(i);

        const corpo = document.createElement('div');
        corpo.className = 'ger-toast-corpo';
        const tituloEl = document.createElement('span');
        tituloEl.className = 'ger-toast-titulo';
        tituloEl.textContent = titulo;
        const textoEl = document.createElement('span');
        textoEl.className = 'ger-toast-texto';
        textoEl.textContent = texto;
        corpo.appendChild(tituloEl);
        corpo.appendChild(textoEl);

        const barra = document.createElement('div');
        barra.className = 'ger-toast-barra';
        const progresso = document.createElement('div');
        progresso.className = 'ger-toast-progresso';
        progresso.style.animationDuration = TEMPO_TOAST_GERAL + 'ms';
        barra.appendChild(progresso);

        toast.appendChild(icone);
        toast.appendChild(corpo);
        toast.appendChild(barra);
        areaToastGeral().appendChild(toast);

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

        const temporizador = setTimeout(sair, TEMPO_TOAST_GERAL);
        toast.addEventListener('click', sair);
    });
}

function recarregarListagemGeral() {
    if (window.location.pathname.endsWith('/blank.php') && window.location.search.indexOf('pagina=administracao/geral') !== -1) {
        window.location.reload();
        return;
    }
    window.location.href = URL_LISTAGEM_GERAL;
}

const ALERTA_GERAL_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_ESBRANQUICADO_GER,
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

function alertaGeral(opcoes) {
    const config = Object.assign({}, ALERTA_GERAL_BASE, opcoes);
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

    if (avisoPesquisa.tipo === 'sem_registro') {
        const plural = avisoPesquisa.alunos.length > 1;

        const itens = avisoPesquisa.alunos.map(a =>
            '<div class="swal-fil-item">'
            + '<span class="swal-fil-codigo">' + escaparHtml(String(a.codigo)) + '</span>'
            + '<span class="swal-fil-nome">' + escaparHtml(String(a.nome)) + '</span>'
            + '</div>'
        ).join('');

        const mais = avisoPesquisa.mais ? '<div class="swal-fil-mais">e outros alunos...</div>' : '';

        alertaGeral({
            icon: 'info',
            title: 'Cadastro geral não encontrado',
            confirmButtonText: 'Entendi',
            html:
                '<p class="swal-fil-intro">'
                + (plural
                    ? 'Os alunos pesquisados ainda não possuem registro geral cadastrado:'
                    : 'O aluno pesquisado ainda não possui registro geral cadastrado:')
                + '</p>'
                + '<div class="swal-fil-lista">' + itens + mais + '</div>'
                + '<div class="swal-fil-aviso">Utilize o botão '
                + '<span class="swal-fil-destaque"><i class="fa fa-plus"></i> Novo Registro</span>'
                + ' para cadastrar os dados gerais.</div>'
        }).then(focarBusca);
    } else if (avisoPesquisa.tipo === 'nao_encontrado') {
        alertaGeral({
            icon: 'warning',
            title: 'Aluno não encontrado',
            confirmButtonText: 'Entendi',
            mensagem: 'Nenhum aluno foi encontrado com o nome ou código informado.'
        }).then(focarBusca);
    }
}

function formatarCelularGeral(valor) {
    const digitos = String(valor || '').replace(/\D/g, '').substring(0, 11);
    if (digitos.length === 0) return '';
    if (digitos.length <= 2) return '(' + digitos;
    if (digitos.length === 3) return '(' + digitos.slice(0, 2) + ') ' + digitos.slice(2);
    if (digitos.length <= 7) {
        return '(' + digitos.slice(0, 2) + ') ' + digitos.slice(2, 3) + ' ' + digitos.slice(3);
    }
    return '(' + digitos.slice(0, 2) + ') ' + digitos.slice(2, 3) + ' ' + digitos.slice(3, 7) + '-' + digitos.slice(7);
}

function aplicarMascaraCelularGeral(input) {
    if (!input) return;
    const formatado = formatarCelularGeral(input.value);
    if (input.value !== formatado) {
        input.value = formatado;
    }
}

function normalizarSimNao(valor) {
    const limpa = String(valor || '').trim().toLowerCase();
    if (limpa === 'sim' || limpa === 's' || limpa === '1' || limpa === 'true') {
        return 'Sim';
    }
    if (limpa === 'nao' || limpa === 'não' || limpa === 'n' || limpa === '0' || limpa === 'false') {
        return 'Não';
    }
    return '';
}

function definirRadioSimNao(nomeGrupo, valor) {
    const normalizado = normalizarSimNao(valor);
    const radios = document.querySelectorAll('input[name="' + nomeGrupo + '"]');
    radios.forEach(function (radio) {
        radio.checked = (radio.value === normalizado);
    });
}

function obterRadioSimNao(nomeGrupo) {
    const selecionado = document.querySelector('input[name="' + nomeGrupo + '"]:checked');
    if (!selecionado) return '';
    return normalizarSimNao(selecionado.value);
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

document.addEventListener('DOMContentLoaded', function () {
    sincronizarCorSidebar();
    exibirAvisoPesquisa();

    if (typeof window.jQuery !== 'undefined' && typeof $.fn.select2 !== 'undefined') {
        $('.select2-pesquisa').select2({
            dropdownParent: $('#modalGeral'),
            width: '100%',
            placeholder: 'Selecione ou pesquise o aluno...',
            allowClear: true
        });
    }

    const campoCelular = document.getElementById('modal_celular');
    if (campoCelular) {
        campoCelular.setAttribute('maxlength', '16');
        campoCelular.addEventListener('keydown', function (e) {
            if (
                e.ctrlKey || e.metaKey || e.altKey ||
                ['Backspace', 'Delete', 'Tab', 'Escape', 'Enter', 'ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)
            ) {
                return;
            }
            if (!/^\d$/.test(e.key)) {
                e.preventDefault();
            }
        });
        campoCelular.addEventListener('input', function () {
            aplicarMascaraCelularGeral(campoCelular);
        });
        campoCelular.addEventListener('paste', function () {
            setTimeout(function () {
                aplicarMascaraCelularGeral(campoCelular);
            }, 0);
        });
    }

    const campoEntrou = document.getElementById('modal_entrou');
    if (campoEntrou) {
        campoEntrou.addEventListener('keydown', function (e) {
            if (
                e.ctrlKey || e.metaKey || e.altKey ||
                ['Backspace', 'Delete', 'Tab', 'Escape', 'Enter', 'ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)
            ) {
                return;
            }
            if (!/^\d$/.test(e.key)) {
                e.preventDefault();
            }
        });
        campoEntrou.addEventListener('input', function () {
            campoEntrou.value = campoEntrou.value.replace(/\D/g, '').substring(0, 4);
        });
    }

    const formSalvar = document.getElementById('formSalvarGeral');
    if (formSalvar) {
        formSalvar.onsubmit = function (e) {
            e.preventDefault();

            const acaoAtual = document.getElementById('acaoModal').value;
            const alunoId = acaoAtual === 'inserir'
                ? (typeof window.jQuery !== 'undefined' ? $('#modal_aluno_id').val() : document.getElementById('modal_aluno_id').value)
                : document.getElementById('id_aluno_edicao').value;
            const nascimento = document.getElementById('modal_nascimento').value;
            const entrou = document.getElementById('modal_entrou').value.trim();
            const familiar = obterRadioSimNao('familiar');
            const pais = obterRadioSimNao('pais');
            const celular = formatarCelularGeral(document.getElementById('modal_celular').value);
            const email = document.getElementById('modal_email').value.trim();

            if (acaoAtual === 'inserir' && (!alunoId || parseInt(alunoId, 10) <= 0)) {
                alertaGeral({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Selecione o aluno para o cadastro.'
                });
                return false;
            }

            if (!nascimento) {
                alertaGeral({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Informe a data de nascimento.'
                });
                return false;
            }

            if (!entrou || !/^\d{1,4}$/.test(entrou)) {
                alertaGeral({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Informe o ano/valor inteiro do campo "Entrou" (somente números).'
                });
                return false;
            }

            if (familiar !== 'Sim' && familiar !== 'Não') {
                alertaGeral({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Selecione "Sim" ou "Não" para o campo Familiar.'
                });
                return false;
            }

            if (pais !== 'Sim' && pais !== 'Não') {
                alertaGeral({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Selecione "Sim" ou "Não" para o campo Pais.'
                });
                return false;
            }

            const digitosCelular = celular.replace(/\D/g, '');
            if (digitosCelular.length !== 11) {
                alertaGeral({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Informe um celular válido com 11 dígitos no formato (xx) x xxxx-xxxx.'
                });
                return false;
            }

            if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                alertaGeral({
                    icon: 'warning',
                    title: 'Atenção',
                    mensagem: 'Informe um e-mail válido.'
                });
                return false;
            }

            document.getElementById('modal_celular').value = celular;
            enviarDadosFormulario(formSalvar);
            return false;
        };
    }
});

function abrirModalNovo() {
    const modal = document.getElementById('modalGeral');
    if (!modal) return;

    document.getElementById('acaoModal').value = 'inserir';
    document.getElementById('id_geral').value = '';
    document.getElementById('id_aluno_edicao').value = '';
    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-plus-circle"></i> Novo Registro Geral';
    document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Cadastrar Registro';

    document.getElementById('grupo_aluno_select').style.display = 'block';
    document.getElementById('grupo_aluno_texto').style.display = 'none';

    if (typeof window.jQuery !== 'undefined') {
        $('#modal_aluno_id').val(null).trigger('change');
    } else {
        document.getElementById('modal_aluno_id').value = '';
    }

    document.getElementById('modal_nascimento').value = '';
    document.getElementById('modal_entrou').value = '';
    definirRadioSimNao('familiar', '');
    definirRadioSimNao('pais', '');
    document.getElementById('modal_celular').value = '';
    document.getElementById('modal_email').value = '';

    modal.style.display = 'flex';
}

function abrirModalEditar(idGeral, alunoId, nomeAluno, codigoAluno, nascimento, entrou, familiar, pais, celular, email) {
    const modal = document.getElementById('modalGeral');
    if (!modal) return;

    document.getElementById('acaoModal').value = 'alterar';
    document.getElementById('id_geral').value = idGeral;
    document.getElementById('id_aluno_edicao').value = alunoId || '';
    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-pencil-square-o"></i> Alterar Registro Geral';
    document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Salvar Alterações';

    document.getElementById('grupo_aluno_select').style.display = 'none';
    document.getElementById('grupo_aluno_texto').style.display = 'block';

    const rotuloAluno = (codigoAluno ? codigoAluno + ' - ' : '') + (nomeAluno || '');
    document.getElementById('texto_aluno_edicao').textContent = rotuloAluno;

    document.getElementById('modal_nascimento').value = nascimento || '';
    document.getElementById('modal_entrou').value = (entrou !== null && entrou !== undefined) ? String(entrou).replace(/\D/g, '') : '';
    definirRadioSimNao('familiar', familiar);
    definirRadioSimNao('pais', pais);
    document.getElementById('modal_celular').value = formatarCelularGeral(celular || '');
    document.getElementById('modal_email').value = email || '';

    modal.style.display = 'flex';
}

function fecharModal() {
    const modal = document.getElementById('modalGeral');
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

function confirmarExclusao(idGeral, nomeAluno) {
    alertaGeral({
        title: 'Tem certeza?',
        icon: 'warning',
        html: '<p class="swal-fil-intro swal-fil-intro-unica">Deseja realmente excluir o registro geral do aluno '
            + '<strong>' + escaparHtml(String(nomeAluno)) + '</strong>?</p>',
        showCancelButton: true,
        reverseButtons: true,
        focusCancel: true,
        confirmButtonText: 'Sim, excluir!',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            fetch(`/prisma/blank.php?pagina=administracao/geral&acao=excluir&id=${encodeURIComponent(idGeral)}&_=${Date.now()}`, {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin'
            })
            .then(response => response.text())
            .then(texto => {
                const data = interpretarRespostaJson(texto);

                if (data && data.sucesso) {
                    mostrarToastGeral(
                        'Exclusão concluída',
                        data.mensagem || 'Registro geral excluído com sucesso!'
                    ).then(() => {
                        recarregarListagemGeral();
                    });
                } else if (data) {
                    alertaGeral({
                        icon: 'error',
                        title: 'Erro',
                        mensagem: data.mensagem
                    });
                } else {
                    alertaGeral({
                        icon: 'info',
                        title: 'Atualizando listagem',
                        mensagem: 'Não foi possível confirmar a resposta do servidor. A listagem será recarregada.',
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                        recarregarListagemGeral();
                    });
                }
            })
            .catch(() => {
                alertaGeral({
                    icon: 'error',
                    title: 'Erro',
                    mensagem: 'Ocorreu um erro de comunicação com o servidor.'
                });
            });
        }
    });
}

function enviarDadosFormulario(formSalvar) {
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
        body: formData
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
            const textoToast = data.mensagem || (eraAlteracao ? 'Registro geral alterado com sucesso!' : 'Registro geral cadastrado com sucesso!');
            mostrarToastGeral(tituloToast, textoToast).then(() => {
                recarregarListagemGeral();
            });
        } else {
            alertaGeral({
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
        alertaGeral({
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
    const modal = document.getElementById('modalGeral');
    if (event.target === modal) {
        fecharModal();
    }
});