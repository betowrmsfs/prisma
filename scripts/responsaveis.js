// ==========================================================================
// responsaveis.js - Página de Gerenciamento de Responsáveis (PRISMA)
// Local: /prisma/scripts/responsaveis.js
// Mensagens de sucesso/erro e fundo esbranquicado iguais à página de Usuários.
// ==========================================================================

const FUNDO_ESBRANQUICADO_RESP = 'rgba(241, 245, 249, 0.72)';
const TEMPO_TOAST_RESPONSAVEL = 2200;

function escaparHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
}

function resolverUrlActionResponsavel(actionAttr) {
    const caminho = String(actionAttr || 'paginas/administracao/salvar_responsavel.php').trim();
    if (/^https?:\/\//i.test(caminho) || caminho.startsWith('/')) {
        return caminho;
    }
    const base = window.location.href.split('?')[0].replace(/[^\/]*$/, '');
    return base + caminho.replace(/^\.?\//, '');
}

function garantirEstiloToastResponsavel() {
    if (document.getElementById('resp-toast-estilo')) return;

    const estilo = document.createElement('style');
    estilo.id = 'resp-toast-estilo';
    estilo.textContent = [
        '.resp-toast-area {',
        '  position: fixed; top: 22px; right: 22px; z-index: 2000;',
        '  pointer-events: none;',
        '}',
        '.resp-toast {',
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
        '  animation: resp-toast-entrada 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;',
        '}',
        '.resp-toast.is-saindo {',
        '  animation: resp-toast-saida 0.35s ease-in both;',
        '}',
        '.resp-toast-icone {',
        '  position: relative; flex-shrink: 0;',
        '  width: 42px; height: 42px; border-radius: 50%;',
        '  display: flex; align-items: center; justify-content: center;',
        '  background: linear-gradient(135deg, #34d399, #059669);',
        '  color: #ffffff; font-size: 20px;',
        '  box-shadow: 0 6px 16px rgba(16,185,129,0.35);',
        '  animation: resp-toast-icone 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.15s both;',
        '}',
        '.resp-toast-icone::after {',
        '  content: ""; position: absolute; inset: -6px; border-radius: 50%;',
        '  border: 2px solid rgba(16,185,129,0.45);',
        '  animation: resp-toast-pulso 1.8s ease-out 0.6s infinite;',
        '}',
        '.resp-toast-corpo { min-width: 0; display: flex; flex-direction: column; gap: 2px; }',
        '.resp-toast-titulo {',
        '  font-size: 14px; font-weight: 600; letter-spacing: 0.01em;',
        '  color: var(--gold, #d4a94f);',
        '}',
        '.resp-toast-texto { font-size: 13px; color: var(--text-200, #e2e8f0); line-height: 1.35; }',
        '.resp-toast-barra {',
        '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
        '  background: rgba(212,169,79,0.15);',
        '}',
        '.resp-toast-progresso {',
        '  height: 100%; width: 100%; transform-origin: left center;',
        '  background: linear-gradient(90deg, var(--gold, #d4a94f), #f5d98a);',
        '  animation: resp-toast-progresso linear both;',
        '}',
        '@keyframes resp-toast-entrada {',
        '  0%   { opacity: 0; transform: translateX(48px) scale(0.94); }',
        '  60%  { opacity: 1; transform: translateX(-6px) scale(1.01); }',
        '  100% { opacity: 1; transform: translateX(0) scale(1); }',
        '}',
        '@keyframes resp-toast-saida {',
        '  to { opacity: 0; transform: translateX(48px) scale(0.96); }',
        '}',
        '@keyframes resp-toast-icone {',
        '  0%   { transform: scale(0) rotate(-40deg); }',
        '  100% { transform: scale(1) rotate(0deg); }',
        '}',
        '@keyframes resp-toast-pulso {',
        '  0%   { transform: scale(0.9); opacity: 0.9; }',
        '  100% { transform: scale(1.7); opacity: 0; }',
        '}',
        '@keyframes resp-toast-progresso {',
        '  from { transform: scaleX(1); }',
        '  to   { transform: scaleX(0); }',
        '}',
        '@media (prefers-reduced-motion: reduce) {',
        '  .resp-toast, .resp-toast.is-saindo, .resp-toast-icone, .resp-toast-icone::after,',
        '  .resp-toast-progresso { animation: none !important; }',
        '}'
    ].join('\n');

    document.head.appendChild(estilo);
}

function areaToastResponsavel() {
    let area = document.getElementById('resp-toast-area');
    if (!area) {
        area = document.createElement('div');
        area.id = 'resp-toast-area';
        area.className = 'resp-toast-area';
        document.body.appendChild(area);
    }
    return area;
}

function mostrarToastResponsavel(titulo, texto) {
    garantirEstiloToastResponsavel();

    return new Promise(function (resolve) {
        const toast = document.createElement('div');
        toast.className = 'resp-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        const icone = document.createElement('div');
        icone.className = 'resp-toast-icone';
        const i = document.createElement('i');
        i.className = 'fa fa-check';
        i.setAttribute('aria-hidden', 'true');
        icone.appendChild(i);

        const corpo = document.createElement('div');
        corpo.className = 'resp-toast-corpo';
        const tituloEl = document.createElement('span');
        tituloEl.className = 'resp-toast-titulo';
        tituloEl.textContent = titulo;
        const textoEl = document.createElement('span');
        textoEl.className = 'resp-toast-texto';
        textoEl.textContent = texto;
        corpo.appendChild(tituloEl);
        corpo.appendChild(textoEl);

        const barra = document.createElement('div');
        barra.className = 'resp-toast-barra';
        const progresso = document.createElement('div');
        progresso.className = 'resp-toast-progresso';
        progresso.style.animationDuration = TEMPO_TOAST_RESPONSAVEL + 'ms';
        barra.appendChild(progresso);

        toast.appendChild(icone);
        toast.appendChild(corpo);
        toast.appendChild(barra);
        areaToastResponsavel().appendChild(toast);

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

        const temporizador = setTimeout(sair, TEMPO_TOAST_RESPONSAVEL);
        toast.addEventListener('click', sair);
    });
}

function avisarResponsavel(icone, titulo, texto) {
    return new Promise(function (resolve) {
        if (window.Swal) {
            Swal.fire({
                icon: icone,
                title: titulo,
                text: texto || '',
                timer: icone === 'success' ? 1500 : undefined,
                showConfirmButton: icone !== 'success',
                confirmButtonColor: '#33445f',
                backdrop: FUNDO_ESBRANQUICADO_RESP,
                customClass: { container: 'swal-fil-container', popup: 'swal-fil-popup' }
            }).then(resolve);
        } else {
            window.alert(titulo + (texto ? '\n' + texto : ''));
            resolve();
        }
    });
}

function confirmarResponsavel(titulo, texto) {
    return new Promise(function (resolve) {
        if (window.Swal) {
            Swal.fire({
                title: titulo,
                text: texto,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#33445f',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Sim, excluir',
                cancelButtonText: 'Cancelar',
                backdrop: FUNDO_ESBRANQUICADO_RESP,
                customClass: { container: 'swal-fil-container', popup: 'swal-fil-popup' }
            }).then(function (res) {
                resolve(!!res.isConfirmed);
            });
        } else {
            resolve(window.confirm(titulo + '\n' + texto));
        }
    });
}

const ALERTA_PADRAO_BASE = {
    width: 'auto',
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancelar',
    buttonsStyling: false,
    backdrop: FUNDO_ESBRANQUICADO_RESP,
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

function alertaPadrao(opcoes) {
    const config = Object.assign({}, ALERTA_PADRAO_BASE, opcoes);
    if (config.mensagem !== undefined) {
        config.html = '<p class="swal-fil-intro swal-fil-intro-unica">' + escaparHtml(String(config.mensagem)) + '</p>';
        delete config.mensagem;
    }
    return Swal.fire(config);
}

// Aviso da pesquisa: nenhum responsável encontrado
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
        avisarResponsavel(
            'warning',
            'Responsável não encontrado',
            'Nenhum responsável foi encontrado com o nome informado.'
        ).then(focarBusca);
    }
}

document.addEventListener('DOMContentLoaded', exibirAvisoPesquisa);

// Função para exibir o endereço do responsável via SweetAlert (no padrão azul PRISMA)
function verificarEndereco(nomeResponsavel, endereco) {
    if (typeof alertaPadrao === 'function') {
        if (endereco && endereco.id) {
            let htmlEndereco = `
                <div class="resp-endereco-box">
                    <p class="swal-fil-intro">Endereço cadastrado para <strong>${escaparHtml(String(nomeResponsavel))}</strong>:</p>
                    <ul class="resp-endereco-lista">`;

            if (endereco.cep) {
                htmlEndereco += `<li><i class="fa fa-envelope-o" style="width: 20px;"></i> <strong>CEP:</strong> ${escaparHtml(endereco.cep)}</li>`;
            }

            htmlEndereco += `
                        <li><i class="fa fa-road" style="width: 20px;"></i> <strong>Rua:</strong> ${escaparHtml(endereco.rua || '')}, ${escaparHtml(endereco.numero || '')}</li>`;

            if (endereco.complemento) {
                htmlEndereco += `<li><i class="fa fa-info-circle" style="width: 20px;"></i> <strong>Complemento:</strong> ${escaparHtml(endereco.complemento)}</li>`;
            }

            htmlEndereco += `
                        <li><i class="fa fa-building-o" style="width: 20px;"></i> <strong>Bairro:</strong> ${escaparHtml(endereco.bairro || '')}</li>
                        <li><i class="fa fa-map-marker" style="width: 20px;"></i> <strong>Cidade/Estado:</strong> ${escaparHtml(endereco.cidade || '')} - ${escaparHtml(endereco.estado || '')}</li>
                    </ul>
                </div>`;

            alertaPadrao({
                icon: 'info',
                title: 'Dados do Endereço',
                confirmButtonText: 'Fechar',
                html: htmlEndereco
            });
        } else {
            alertaPadrao({
                icon: 'info',
                title: 'Endereço',
                confirmButtonText: 'Fechar',
                html: '<p class="swal-fil-intro swal-fil-intro-unica">Ainda não há dados de endereço cadastrados para o responsável '
                    + '<span class="swal-fil-destaque">' + escaparHtml(String(nomeResponsavel)) + '</span>.</p>'
            });
        }
    }
}

// Máscara e validação do telefone no formato (xx) x xxxx-xxxx
document.addEventListener('DOMContentLoaded', function() {
    const inputTelefone = document.getElementById('modal_telefone');
    if (inputTelefone) {
        inputTelefone.setAttribute('maxlength', '16');

        inputTelefone.addEventListener('input', function(e) {
            let valor = e.target.value.replace(/\D/g, '');
            if (valor.length > 11) {
                valor = valor.substring(0, 11);
            }

            let formatado = '';
            if (valor.length > 0) {
                formatado = '(' + valor.substring(0, 2);
            }
            if (valor.length >= 3) {
                formatado += ') ' + valor.substring(2, 3);
            }
            if (valor.length >= 4) {
                formatado += ' ' + valor.substring(3, 7);
            }
            if (valor.length >= 8) {
                formatado += '-' + valor.substring(7, 11);
            }

            e.target.value = formatado;
        });
    }
});

// Funções para controle do Modal de Inserção e Edição de Responsáveis
function abrirModalNovo() {
    document.getElementById('acaoModal').value = 'inserir';
    document.getElementById('id_responsavel').value = '';
    document.getElementById('foto_atual').value = '';
    document.getElementById('modal_nome').value = '';
    document.getElementById('modal_email').value = '';
    document.getElementById('modal_telefone').value = '';
    if (document.getElementById('modal_foto_arquivo')) {
        document.getElementById('modal_foto_arquivo').value = '';
    }
    document.getElementById('modal_foto_url').value = '';

    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-user-plus"></i> Novo Responsável';
    document.getElementById('modalNovoResponsavel').style.display = 'flex';
}

function abrirModalEditar(id, nome, email, telefone, foto) {
    document.getElementById('acaoModal').value = 'alterar';
    document.getElementById('id_responsavel').value = id;
    document.getElementById('foto_atual').value = foto || '';
    document.getElementById('modal_nome').value = nome || '';
    document.getElementById('modal_email').value = email || '';
    document.getElementById('modal_telefone').value = telefone || '';

    if (document.getElementById('modal_foto_arquivo')) {
        document.getElementById('modal_foto_arquivo').value = '';
    }
    document.getElementById('modal_foto_url').value = foto || '';

    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-pencil-square-o"></i> Alterar Responsável';
    document.getElementById('modalNovoResponsavel').style.display = 'flex';
}

function fecharModalNovo() {
    document.getElementById('modalNovoResponsavel').style.display = 'none';
}

// Fechar modal ao clicar fora da caixa
window.addEventListener('click', function(event) {
    const modal = document.getElementById('modalNovoResponsavel');
    if (event.target === modal) {
        fecharModalNovo();
    }
});

// Exclusão assíncrona com mensagens no padrão de Usuários/Alunos
function confirmarExclusao(idResponsavel, nomeResponsavel) {
    confirmarResponsavel(
        'Tem certeza?',
        'O responsável "' + String(nomeResponsavel) + '" será excluído permanentemente.'
    ).then(function (ok) {
        if (!ok) return;

        fetch(`blank.php?pagina=administracao/responsaveis&acao=excluir&id=${encodeURIComponent(idResponsavel)}`, {
            method: 'GET'
        })
        .then(response => response.json())
        .then(data => {
            if (data.sucesso) {
                return avisarResponsavel('success', 'Excluído!', data.mensagem).then(() => {
                    window.location.reload();
                });
            }
            return avisarResponsavel('error', 'Erro!', data.mensagem || 'Não foi possível excluir o responsável.');
        })
        .catch(() => {
            return avisarResponsavel('error', 'Erro!', 'Ocorreu um erro de comunicação com o servidor.');
        });
    });
}

// Submissão do formulário de responsáveis via AJAX sem refresh
document.addEventListener("DOMContentLoaded", function() {
    const formSalvar = document.getElementById("formSalvarResponsavel");
    if (formSalvar) {
        formSalvar.onsubmit = function(e) {
            e.preventDefault();

            const eraAlteracao = document.getElementById('acaoModal').value === 'alterar';
            const formData = new FormData(formSalvar);
            const btnSubmit = formSalvar.querySelector('button[type="submit"]');
            const textoBotaoOriginal = '<i class="fa fa-save"></i> Gravar Responsável';
            const urlDestino = resolverUrlActionResponsavel(formSalvar.getAttribute('action'));

            if (btnSubmit) {
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Salvando...';
            }

            fetch(urlDestino, {
                method: "POST",
                credentials: "same-origin",
                body: formData
            })
            .then(response => response.text().then(texto => ({ status: response.status, texto: texto })))
            .then(({ status, texto }) => {
                let data;
                try {
                    data = JSON.parse(texto);
                } catch (erroJson) {
                    console.error('Resposta do salvar_responsavel.php (status ' + status + '):', texto);
                    throw new Error('Resposta inesperada do servidor (HTTP ' + status + ').');
                }

                if (data.sucesso) {
                    fecharModalNovo();
                    const tituloToast = eraAlteracao ? 'Alteração salva' : 'Cadastro realizado';
                    const textoToast  = data.mensagem || (eraAlteracao ? 'Responsável alterado com sucesso!' : 'Responsável inserido com sucesso!');
                    return mostrarToastResponsavel(tituloToast, textoToast).then(() => {
                        window.location.reload();
                    });
                }

                return avisarResponsavel('error', 'Erro!', data.mensagem || 'Não foi possível salvar os dados.').then(() => {
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.innerHTML = textoBotaoOriginal;
                    }
                });
            })
            .catch((erro) => {
                console.error('Erro ao gravar responsável:', erro);
                return avisarResponsavel('error', 'Erro!', erro.message || 'Ocorreu um erro ao enviar os dados.').then(() => {
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.innerHTML = textoBotaoOriginal;
                    }
                });
            });

            return false;
        };
    }
});