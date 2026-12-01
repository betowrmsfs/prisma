/* ==========================================================================
   saude.js - Scripts da página de Saúde dos Alunos
   Local: /prisma/scripts/saude.js
   - Alergia: Sim habilita "Qual alergia" para digitação;
     Não preenche "Não possui alergia" e desabilita o campo
   - Controlada: independente de Alergia, sempre habilitada
   - Toast de sucesso e popups SweetAlert2 em azul escuro
   Requer: jQuery, Select2 e SweetAlert2 (Swal) carregados antes deste arquivo.
   ========================================================================== */

window.avisoPesquisa = window.avisoPesquisa || null;
const avisoPesquisa = window.avisoPesquisa;

const FUNDO_ESBRANQUICADO_SAU = 'rgba(241, 245, 249, 0.72)';
const TEMPO_TOAST_SAUDE = 2200;
const URL_LISTAGEM_SAUDE = '/prisma/blank.php?pagina=administracao/saude';
const LIMITE_QUAL_ALERGIA = 200;
const LIMITE_REMEDIOS = 200;
const LIMITE_NECESSIDADES = 2000;
const TEXTO_SEM_ALERGIA = 'Não possui alergia';

function escaparHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
}

/* ---------- Toast ---------- */
function areaToastSaude() {
    let area = document.getElementById('sau-toast-area');
    if (!area) {
        area = document.createElement('div');
        area.id = 'sau-toast-area';
        area.className = 'sau-toast-area';
        document.body.appendChild(area);
    }
    return area;
}

function mostrarToastSaude(titulo, texto) {
    return new Promise(function (resolve) {
        const toast = document.createElement('div');
        toast.className = 'sau-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        const icone = document.createElement('div');
        icone.className = 'sau-toast-icone';
        const i = document.createElement('i');
        i.className = 'fa fa-check';
        i.setAttribute('aria-hidden', 'true');
        icone.appendChild(i);

        const corpo = document.createElement('div');
        corpo.className = 'sau-toast-corpo';
        const tituloEl = document.createElement('span');
        tituloEl.className = 'sau-toast-titulo';
        tituloEl.textContent = titulo;
        const textoEl = document.createElement('span');
        textoEl.className = 'sau-toast-texto';
        textoEl.textContent = texto;
        corpo.appendChild(tituloEl);
        corpo.appendChild(textoEl);

        const barra = document.createElement('div');
        barra.className = 'sau-toast-barra';
        const progresso = document.createElement('div');
        progresso.className = 'sau-toast-progresso';
        progresso.style.animationDuration = TEMPO_TOAST_SAUDE + 'ms';
        barra.appendChild(progresso);

        toast.appendChild(icone);
        toast.appendChild(corpo);
        toast.appendChild(barra);
        areaToastSaude().appendChild(toast);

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

        const temporizador = setTimeout(sair, TEMPO_TOAST_SAUDE);
        toast.addEventListener('click', sair);
    });
}

function recarregarListagemSaude() {
    if (window.location.pathname.endsWith('/blank.php') && window.location.search.indexOf('pagina=administracao/saude') !== -1) {
        window.location.reload();
        return;
    }
    window.location.href = URL_LISTAGEM_SAUDE;
}

/* ---------- SweetAlert2 ---------- */
const ALERTA_SAUDE_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_ESBRANQUICADO_SAU,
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

function alertaSaude(opcoes) {
    const config = Object.assign({}, ALERTA_SAUDE_BASE, opcoes);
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

        alertaSaude({
            icon: 'info',
            title: 'Registro de saúde não encontrado',
            confirmButtonText: 'Entendi',
            html:
                '<p class="swal-fil-intro">'
                + (plural
                    ? 'Os alunos pesquisados ainda não possuem registro de saúde cadastrado:'
                    : 'O aluno pesquisado ainda não possui registro de saúde cadastrado:')
                + '</p>'
                + '<div class="swal-fil-lista">' + itens + mais + '</div>'
                + '<div class="swal-fil-aviso">Utilize o botão '
                + '<span class="swal-fil-destaque"><i class="fa fa-plus"></i> Novo Registro</span>'
                + ' para cadastrar os dados de saúde.</div>'
        }).then(focarBusca);
    } else if (avisoPesquisa.tipo === 'nao_encontrado') {
        alertaSaude({
            icon: 'warning',
            title: 'Aluno não encontrado',
            confirmButtonText: 'Entendi',
            mensagem: 'Nenhum aluno foi encontrado com o nome ou código informado.'
        }).then(focarBusca);
    }
}

/* ---------- Radiobuttons Sim / Não ---------- */
function normalizarSimNao(valor) {
    const limpa = String(valor || '').trim().toLowerCase();
    if (limpa === 'sim' || limpa === 's' || limpa === '1' || limpa === 'true') return 'Sim';
    if (limpa === 'nao' || limpa === 'não' || limpa === 'n' || limpa === '0' || limpa === 'false') return 'Não';
    return '';
}

function definirRadioSimNao(nomeGrupo, valor) {
    const normalizado = normalizarSimNao(valor);
    document.querySelectorAll('input[name="' + nomeGrupo + '"]').forEach(function (radio) {
        radio.checked = (radio.value === normalizado);
    });
}

function obterRadioSimNao(nomeGrupo) {
    const selecionado = document.querySelector('input[name="' + nomeGrupo + '"]:checked');
    return selecionado ? normalizarSimNao(selecionado.value) : '';
}

/*
 * Qual alergia depende somente de Alergia:
 *  - Sim: habilitado e vazio para digitação
 *  - Não: preenchido com "Não possui alergia" e desabilitado
 *  - Nada marcado: vazio e desabilitado
 */
function atualizarCampoQualAlergia() {
    const alergia = obterRadioSimNao('alergia');
    const campo = document.getElementById('modal_qual_alergia');
    const grupo = document.getElementById('grupo_qual_alergia');

    if (alergia === 'Sim') {
        campo.disabled = false;
        if (campo.value === TEXTO_SEM_ALERGIA) {
            campo.value = '';
        }
    } else if (alergia === 'Não') {
        campo.disabled = true;
        campo.value = TEXTO_SEM_ALERGIA;
    } else {
        campo.disabled = true;
        campo.value = '';
    }

    grupo.classList.toggle('sau-desabilitado', alergia !== 'Sim');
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

/* ---------- Inicialização ---------- */
document.addEventListener('DOMContentLoaded', function () {
    sincronizarCorSidebar();
    exibirAvisoPesquisa();

    if (typeof window.jQuery !== 'undefined' && typeof $.fn.select2 !== 'undefined') {
        $('.select2-pesquisa').select2({
            dropdownParent: $('#modalSaude'),
            width: '100%',
            placeholder: 'Selecione ou pesquise o aluno...',
            allowClear: true
        });
    }

    document.querySelectorAll('input[name="alergia"]').forEach(function (radio) {
        radio.addEventListener('change', atualizarCampoQualAlergia);
    });

    const campoQual = document.getElementById('modal_qual_alergia');
    if (campoQual) {
        campoQual.setAttribute('maxlength', String(LIMITE_QUAL_ALERGIA));
    }
    const campoRemedios = document.getElementById('modal_remedios');
    if (campoRemedios) {
        campoRemedios.setAttribute('maxlength', String(LIMITE_REMEDIOS));
    }
    const campoNecessidades = document.getElementById('modal_necessidades');
    if (campoNecessidades) {
        campoNecessidades.setAttribute('maxlength', String(LIMITE_NECESSIDADES));
    }

    const formSalvar = document.getElementById('formSalvarSaude');
    if (formSalvar) {
        formSalvar.onsubmit = function (e) {
            e.preventDefault();

            const acaoAtual = document.getElementById('acaoModal').value;
            const alunoId = acaoAtual === 'inserir'
                ? (typeof window.jQuery !== 'undefined' ? $('#modal_aluno_id').val() : document.getElementById('modal_aluno_id').value)
                : '';
            const alergia = obterRadioSimNao('alergia');
            const qualAlergia = document.getElementById('modal_qual_alergia').value.trim();
            const controlada = obterRadioSimNao('controlada');

            if (acaoAtual === 'inserir' && (!alunoId || parseInt(alunoId, 10) <= 0)) {
                alertaSaude({ icon: 'warning', title: 'Atenção', mensagem: 'Selecione o aluno para o cadastro.' });
                return false;
            }

            if (alergia !== 'Sim' && alergia !== 'Não') {
                alertaSaude({ icon: 'warning', title: 'Atenção', mensagem: 'Selecione "Sim" ou "Não" para o campo Alergia.' });
                return false;
            }

            if (alergia === 'Sim' && !qualAlergia) {
                alertaSaude({ icon: 'warning', title: 'Atenção', mensagem: 'Informe qual é a alergia.' });
                return false;
            }

            if (controlada !== 'Sim' && controlada !== 'Não') {
                alertaSaude({ icon: 'warning', title: 'Atenção', mensagem: 'Selecione "Sim" ou "Não" para o campo Controlada.' });
                return false;
            }

            enviarDadosFormulario(formSalvar);
            return false;
        };
    }
});

/* ---------- Modal ---------- */
function abrirModalNovo() {
    const modal = document.getElementById('modalSaude');
    if (!modal) return;

    document.getElementById('acaoModal').value = 'inserir';
    document.getElementById('id_saude').value = '';
    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-plus-circle"></i> Novo Registro de Saúde';
    document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Cadastrar Registro';

    document.getElementById('grupo_aluno_select').style.display = 'block';
    document.getElementById('grupo_aluno_texto').style.display = 'none';

    if (typeof window.jQuery !== 'undefined') {
        $('#modal_aluno_id').val(null).trigger('change');
    } else {
        document.getElementById('modal_aluno_id').value = '';
    }

    definirRadioSimNao('alergia', '');
    definirRadioSimNao('controlada', '');
    document.getElementById('modal_qual_alergia').value = '';
    document.getElementById('modal_remedios').value = '';
    document.getElementById('modal_necessidades').value = '';
    atualizarCampoQualAlergia();

    modal.style.display = 'flex';
}

function abrirModalEditar(idSaude, alunoId, nomeAluno, codigoAluno, alergia, qualAlergia, controlada, remedios, necessidades) {
    const modal = document.getElementById('modalSaude');
    if (!modal) return;

    document.getElementById('acaoModal').value = 'alterar';
    document.getElementById('id_saude').value = idSaude;
    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-pencil-square-o"></i> Alterar Registro de Saúde';
    document.getElementById('btnSalvarModal').innerHTML = '<i class="fa fa-save"></i> Salvar Alterações';

    document.getElementById('grupo_aluno_select').style.display = 'none';
    document.getElementById('grupo_aluno_texto').style.display = 'block';

    const rotuloAluno = (codigoAluno ? codigoAluno + ' - ' : '') + (nomeAluno || '');
    document.getElementById('texto_aluno_edicao').textContent = rotuloAluno;

    definirRadioSimNao('alergia', alergia);
    document.getElementById('modal_qual_alergia').value = qualAlergia || '';
    definirRadioSimNao('controlada', controlada);
    document.getElementById('modal_remedios').value = remedios || '';
    document.getElementById('modal_necessidades').value = necessidades || '';
    atualizarCampoQualAlergia();

    modal.style.display = 'flex';
}

function fecharModal() {
    const modal = document.getElementById('modalSaude');
    if (modal) modal.style.display = 'none';
}

window.addEventListener('click', function (event) {
    const modal = document.getElementById('modalSaude');
    if (event.target === modal) fecharModal();
});

/* ---------- Comunicação com o servidor ---------- */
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

function confirmarExclusao(idSaude, nomeAluno) {
    alertaSaude({
        title: 'Tem certeza?',
        icon: 'warning',
        html: '<p class="swal-fil-intro swal-fil-intro-unica">Deseja realmente excluir o registro de saúde do aluno '
            + '<strong>' + escaparHtml(String(nomeAluno)) + '</strong>?</p>',
        showCancelButton: true,
        reverseButtons: true,
        focusCancel: true,
        confirmButtonText: 'Sim, excluir!',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (!result.isConfirmed) return;

        fetch(`/prisma/blank.php?pagina=administracao/saude&acao=excluir&id=${encodeURIComponent(idSaude)}&_=${Date.now()}`, {
            method: 'GET',
            cache: 'no-store',
            credentials: 'same-origin'
        })
        .then(response => response.text())
        .then(texto => {
            const data = interpretarRespostaJson(texto);

            if (data && data.sucesso) {
                mostrarToastSaude('Exclusão concluída', data.mensagem || 'Registro de saúde excluído com sucesso!')
                    .then(() => recarregarListagemSaude());
            } else if (data) {
                alertaSaude({ icon: 'error', title: 'Erro', mensagem: data.mensagem });
            } else {
                alertaSaude({
                    icon: 'info',
                    title: 'Atualizando listagem',
                    mensagem: 'Não foi possível confirmar a resposta do servidor. A listagem será recarregada.',
                    timer: 2000,
                    showConfirmButton: false
                }).then(() => recarregarListagemSaude());
            }
        })
        .catch(() => {
            alertaSaude({ icon: 'error', title: 'Erro', mensagem: 'Ocorreu um erro de comunicação com o servidor.' });
        });
    });
}

function enviarDadosFormulario(formSalvar) {
    const formData = new FormData(formSalvar);
    const btnSubmit = formSalvar.querySelector('button[type="submit"]');
    const acaoAtual = document.getElementById('acaoModal').value;
    const eraAlteracao = acaoAtual === 'alterar';
    const textoBotaoOriginal = eraAlteracao
        ? '<i class="fa fa-save"></i> Salvar Alterações'
        : '<i class="fa fa-save"></i> Cadastrar Registro';

    if (btnSubmit) {
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Salvando...';
    }

    fetch(formSalvar.action, { method: 'POST', body: formData })
        .then(response => response.text().then(texto => {
            const j = interpretarRespostaJson(texto);
            if (!j) throw new Error(texto);
            return j;
        }))
        .then(data => {
            if (data.sucesso) {
                fecharModal();
                const tituloToast = eraAlteracao ? 'Alteração salva' : 'Cadastro realizado';
                const textoToast = data.mensagem || (eraAlteracao
                    ? 'Registro de saúde alterado com sucesso!'
                    : 'Registro de saúde cadastrado com sucesso!');
                mostrarToastSaude(tituloToast, textoToast).then(() => recarregarListagemSaude());
            } else {
                alertaSaude({ icon: 'error', title: 'Atenção', mensagem: data.mensagem });
                if (btnSubmit) {
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = textoBotaoOriginal;
                }
            }
        })
        .catch(() => {
            alertaSaude({ icon: 'error', title: 'Erro Crítico', mensagem: 'Ocorreu um erro ao enviar os dados.' });
            if (btnSubmit) {
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = textoBotaoOriginal;
            }
        });
}