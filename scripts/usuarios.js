// ==========================================================================
// usuarios.js - Página de Gerenciamento de Usuários (PRISMA)
// Local: /prisma/scripts/usuarios.js
// Mensagens de sucesso/erro e modais em azul escuro iguais a Responsáveis.
// ==========================================================================

const FUNDO_ESBRANQUICADO = 'rgba(241, 245, 249, 0.72)';
const TEMPO_TOAST_USUARIO = 2200;

const ALERTA_USR_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_ESBRANQUICADO,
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

function escaparHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
}

function garantirEstiloToastUsuario() {
    if (document.getElementById('usr-toast-estilo')) return;

    const estilo = document.createElement('style');
    estilo.id = 'usr-toast-estilo';
    estilo.textContent = [
        '.usr-toast-area {',
        '  position: fixed; top: 22px; right: 22px; z-index: 2000;',
        '  pointer-events: none;',
        '}',
        '.usr-toast {',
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
        '  animation: usr-toast-entrada 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;',
        '}',
        '.usr-toast.is-saindo {',
        '  animation: usr-toast-saida 0.35s ease-in both;',
        '}',
        '.usr-toast-icone {',
        '  position: relative; flex-shrink: 0;',
        '  width: 42px; height: 42px; border-radius: 50%;',
        '  display: flex; align-items: center; justify-content: center;',
        '  background: linear-gradient(135deg, #34d399, #059669);',
        '  color: #ffffff; font-size: 20px;',
        '  box-shadow: 0 6px 16px rgba(16,185,129,0.35);',
        '  animation: usr-toast-icone 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.15s both;',
        '}',
        '.usr-toast-icone::after {',
        '  content: ""; position: absolute; inset: -6px; border-radius: 50%;',
        '  border: 2px solid rgba(16,185,129,0.45);',
        '  animation: usr-toast-pulso 1.8s ease-out 0.6s infinite;',
        '}',
        '.usr-toast-corpo { min-width: 0; display: flex; flex-direction: column; gap: 2px; }',
        '.usr-toast-titulo {',
        '  font-size: 14px; font-weight: 600; letter-spacing: 0.01em;',
        '  color: var(--gold, #d4a94f);',
        '}',
        '.usr-toast-texto { font-size: 13px; color: var(--text-200, #e2e8f0); line-height: 1.35; }',
        '.usr-toast-barra {',
        '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
        '  background: rgba(212,169,79,0.15);',
        '}',
        '.usr-toast-progresso {',
        '  height: 100%; width: 100%; transform-origin: left center;',
        '  background: linear-gradient(90deg, var(--gold, #d4a94f), #f5d98a);',
        '  animation: usr-toast-progresso linear both;',
        '}',
        '@keyframes usr-toast-entrada {',
        '  0%   { opacity: 0; transform: translateX(48px) scale(0.94); }',
        '  60%  { opacity: 1; transform: translateX(-6px) scale(1.01); }',
        '  100% { opacity: 1; transform: translateX(0) scale(1); }',
        '}',
        '@keyframes usr-toast-saida {',
        '  to { opacity: 0; transform: translateX(48px) scale(0.96); }',
        '}',
        '@keyframes usr-toast-icone {',
        '  0%   { transform: scale(0) rotate(-40deg); }',
        '  100% { transform: scale(1) rotate(0deg); }',
        '}',
        '@keyframes usr-toast-pulso {',
        '  0%   { transform: scale(0.9); opacity: 0.9; }',
        '  100% { transform: scale(1.7); opacity: 0; }',
        '}',
        '@keyframes usr-toast-progresso {',
        '  from { transform: scaleX(1); }',
        '  to   { transform: scaleX(0); }',
        '}',
        '@media (prefers-reduced-motion: reduce) {',
        '  .usr-toast, .usr-toast.is-saindo, .usr-toast-icone, .usr-toast-icone::after,',
        '  .usr-toast-progresso { animation: none !important; }',
        '}'
    ].join('\n');

    document.head.appendChild(estilo);
}

function areaToastUsuario() {
    let area = document.getElementById('usr-toast-area');
    if (!area) {
        area = document.createElement('div');
        area.id = 'usr-toast-area';
        area.className = 'usr-toast-area';
        document.body.appendChild(area);
    }
    return area;
}

function mostrarToastUsuario(titulo, texto) {
    garantirEstiloToastUsuario();

    return new Promise(function (resolve) {
        const toast = document.createElement('div');
        toast.className = 'usr-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        const icone = document.createElement('div');
        icone.className = 'usr-toast-icone';
        const i = document.createElement('i');
        i.className = 'fa fa-check';
        i.setAttribute('aria-hidden', 'true');
        icone.appendChild(i);

        const corpo = document.createElement('div');
        corpo.className = 'usr-toast-corpo';
        const tituloEl = document.createElement('span');
        tituloEl.className = 'usr-toast-titulo';
        tituloEl.textContent = titulo;
        const textoEl = document.createElement('span');
        textoEl.className = 'usr-toast-texto';
        textoEl.textContent = texto;
        corpo.appendChild(tituloEl);
        corpo.appendChild(textoEl);

        const barra = document.createElement('div');
        barra.className = 'usr-toast-barra';
        const progresso = document.createElement('div');
        progresso.className = 'usr-toast-progresso';
        progresso.style.animationDuration = TEMPO_TOAST_USUARIO + 'ms';
        barra.appendChild(progresso);

        toast.appendChild(icone);
        toast.appendChild(corpo);
        toast.appendChild(barra);
        areaToastUsuario().appendChild(toast);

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

        const temporizador = setTimeout(sair, TEMPO_TOAST_USUARIO);
        toast.addEventListener('click', sair);
    });
}

function avisarUsuario(icone, titulo, texto) {
    return new Promise(function (resolve) {
        if (window.Swal) {
            const config = Object.assign({}, ALERTA_USR_BASE, {
                icon: icone,
                title: titulo,
                html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
                timer: icone === 'success' ? 1500 : undefined,
                showConfirmButton: icone !== 'success'
            });
            Swal.fire(config).then(resolve);
        } else {
            window.alert(titulo + (texto ? '\n' + texto : ''));
            resolve();
        }
    });
}

function confirmarUsuario(titulo, texto) {
    return new Promise(function (resolve) {
        if (window.Swal) {
            const config = Object.assign({}, ALERTA_USR_BASE, {
                title: titulo,
                html: '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(texto || '')) + '</p>',
                icon: 'warning',
                showCancelButton: true,
                reverseButtons: true,
                focusCancel: true,
                confirmButtonText: 'Sim, excluir',
                cancelButtonText: 'Cancelar'
            });
            Swal.fire(config).then(function (res) {
                resolve(!!res.isConfirmed);
            });
        } else {
            resolve(window.confirm(titulo + '\n' + texto));
        }
    });
}

// Aviso da pesquisa: nenhum usuário encontrado
function exibirAvisoPesquisa() {
    const aviso = window.avisoPesquisa;
    if (!aviso) return;

    const campoBusca = document.querySelector('input[name="filtro_nome"]');
    const focarBusca = function () {
        if (campoBusca) {
            campoBusca.focus();
            campoBusca.select();
        }
    };

    if (aviso.tipo === 'nao_encontrado') {
        avisarUsuario(
            'warning',
            'Usuário não encontrado',
            'Nenhum usuário foi encontrado com os critérios informados.'
        ).then(focarBusca);
    }
}

// Máscara do celular no formato (65) 9 xxxx-xxxx
function aplicarMascaraCelular(input) {
    const prefixo = '(65) 9 ';
    let valor = input.value;

    if (!valor.startsWith(prefixo)) {
        input.value = prefixo;
        return;
    }

    let resto = valor.substring(prefixo.length).replace(/\D/g, '');
    if (resto.length > 9) {
        resto = resto.substring(0, 9);
    }
    if (resto.length > 5) {
        resto = resto.substring(0, 5) + '-' + resto.substring(5, 9);
    }

    input.value = prefixo + resto;
}

document.addEventListener('DOMContentLoaded', function () {
    exibirAvisoPesquisa();

    const campoCelular = document.getElementById('modal_celular');
    if (campoCelular) {
        campoCelular.setAttribute('maxlength', '20');
        campoCelular.addEventListener('input', function () {
            aplicarMascaraCelular(campoCelular);
        });
    }
});

// Controle do modal de inserção e alteração
function abrirModalNovo() {
    document.getElementById('acaoModal').value = 'inserir';
    document.getElementById('id_usuario').value = '';
    document.getElementById('foto_atual').value = '';
    document.getElementById('modal_codigo').value = '';
    document.getElementById('modal_nome').value = '';
    document.getElementById('modal_email').value = '';
    document.getElementById('modal_celular').value = '(65) 9 ';
    document.getElementById('modal_senha').value = '';
    document.getElementById('modal_cargo').value = '';
    document.getElementById('modal_ativo').value = 'ATIVO';
    document.getElementById('modal_foto_arquivo').value = '';
    document.getElementById('modal_foto_url').value = '';

    document.getElementById('grupoSenha').style.display = 'block';
    document.getElementById('modal_senha').required = false;
    document.getElementById('labelSenhaDica').textContent = '(padrão se vazio: 123456)';

    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-user-plus"></i> Novo Usuário';
    document.getElementById('modalNovoUsuario').style.display = 'flex';
}

function abrirModalEditar(id, codigo, nome, email, celular, foto, cargo, ativo) {
    document.getElementById('acaoModal').value = 'alterar';
    document.getElementById('id_usuario').value = id;
    document.getElementById('foto_atual').value = foto || '';
    document.getElementById('modal_codigo').value = codigo || '';
    document.getElementById('modal_nome').value = nome || '';
    document.getElementById('modal_email').value = email || '';
    document.getElementById('modal_celular').value = (celular && celular.trim() !== '') ? celular : '(65) 9 ';
    document.getElementById('modal_senha').value = '';
    document.getElementById('modal_cargo').value = String(cargo || '');
    document.getElementById('modal_ativo').value = String(ativo || 'ATIVO').trim().toUpperCase();
    document.getElementById('modal_foto_arquivo').value = '';
    document.getElementById('modal_foto_url').value = foto || '';

    document.getElementById('grupoSenha').style.display = 'block';
    document.getElementById('labelSenhaDica').textContent = '(deixe em branco para manter a senha atual)';

    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-pencil-square-o"></i> Alterar Usuário';
    document.getElementById('modalNovoUsuario').style.display = 'flex';
}

function fecharModalNovo() {
    document.getElementById('modalNovoUsuario').style.display = 'none';
}

// Fecha o modal ao clicar fora da caixa
window.addEventListener('click', function (event) {
    const modal = document.getElementById('modalNovoUsuario');
    if (event.target === modal) {
        fecharModalNovo();
    }
});

// Exclusão com confirmação no mesmo padrão de Responsáveis
function confirmarExclusao(idUsuario, nomeUsuario) {
    confirmarUsuario(
        'Tem certeza?',
        'O usuário "' + String(nomeUsuario) + '" será excluído permanentemente.'
    ).then(function (ok) {
        if (!ok) return;

        fetch('blank.php?pagina=administracao/usuarios&acao=excluir&id=' + encodeURIComponent(idUsuario), {
            method: 'GET'
        })
        .then(response => response.json())
        .then(data => {
            if (data.sucesso) {
                return avisarUsuario('success', 'Excluído!', data.mensagem).then(function () {
                    window.location.reload();
                });
            }
            return avisarUsuario('error', 'Erro!', data.mensagem || 'Não foi possível excluir o usuário.');
        })
        .catch(() => {
            return avisarUsuario('error', 'Erro!', 'Ocorreu um erro de comunicação com o servidor.');
        });
    });
}

// Envio do formulário de usuários via AJAX, sem recarregar a página a cada tentativa
document.addEventListener('DOMContentLoaded', function () {
    const formSalvar = document.getElementById('formSalvarUsuario');
    if (!formSalvar) return;

    formSalvar.onsubmit = function (e) {
        e.preventDefault();

        const eraAlteracao = document.getElementById('acaoModal').value === 'alterar';
        const formData = new FormData(formSalvar);
        const btnSubmit = formSalvar.querySelector('button[type="submit"]');
        const textoBotaoOriginal = '<i class="fa fa-save"></i> Gravar Usuário';

        if (btnSubmit) {
            btnSubmit.disabled = true;
            btnSubmit.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Salvando...';
        }

        fetch(formSalvar.action, {
            method: 'POST',
            body: formData
        })
        .then(response => response.text().then(texto => ({ status: response.status, texto: texto })))
        .then(({ status, texto }) => {
            let data;
            try {
                data = JSON.parse(texto);
            } catch (erroJson) {
                console.error('Resposta do salvar_usuario.php (status ' + status + '):', texto);
                throw new Error('Resposta inesperada do servidor (HTTP ' + status + '). Veja o console do navegador.');
            }

            if (data.sucesso) {
                fecharModalNovo();
                const tituloToast = eraAlteracao ? 'Alteração salva' : 'Cadastro realizado';
                const textoToast  = data.mensagem || (eraAlteracao ? 'Usuário alterado com sucesso!' : 'Usuário inserido com sucesso!');
                return mostrarToastUsuario(tituloToast, textoToast).then(() => {
                    window.location.reload();
                });
            }

            return avisarUsuario('error', 'Erro!', data.mensagem || 'Não foi possível salvar os dados.').then(() => {
                if (btnSubmit) {
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = textoBotaoOriginal;
                }
            });
        })
        .catch((erro) => {
            console.error('Erro ao gravar usuário:', erro);
            return avisarUsuario('error', 'Erro!', erro.message || 'Ocorreu um erro ao enviar os dados.').then(() => {
                if (btnSubmit) {
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = textoBotaoOriginal;
                }
            });
        });

        return false;
    };
});