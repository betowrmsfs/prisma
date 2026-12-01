// ==========================================================================
// endereco.js - Página de Gerenciamento de Endereços (PRISMA)
// Local: /prisma/scripts/endereco.js
// Mensagens de sucesso/erro, fundo esbranquicado e modais azuis iguais
// ao padrão aplicado em Responsáveis e Usuários.
// ==========================================================================

const FUNDO_ESBRANQUICADO_END = 'rgba(241, 245, 249, 0.72)';
const TEMPO_TOAST_ENDERECO = 2200;

function escaparHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto;
    return div.innerHTML;
}

function resolverUrlActionEndereco(actionAttr) {
    const caminho = String(actionAttr || 'paginas/administracao/salvar_endereco.php').trim();
    if (/^https?:\/\//i.test(caminho) || caminho.startsWith('/')) {
        return caminho;
    }
    const base = window.location.href.split('?')[0].replace(/[^\/]*$/, '');
    return base + caminho.replace(/^\.?\//, '');
}

function garantirEstiloToastEndereco() {
    if (document.getElementById('end-toast-estilo')) return;

    const estilo = document.createElement('style');
    estilo.id = 'end-toast-estilo';
    estilo.textContent = [
        '.end-toast-area {',
        '  position: fixed; top: 22px; right: 22px; z-index: 2000;',
        '  pointer-events: none;',
        '}',
        '.end-toast {',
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
        '  animation: end-toast-entrada 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;',
        '}',
        '.end-toast.is-saindo {',
        '  animation: end-toast-saida 0.35s ease-in both;',
        '}',
        '.end-toast-icone {',
        '  position: relative; flex-shrink: 0;',
        '  width: 42px; height: 42px; border-radius: 50%;',
        '  display: flex; align-items: center; justify-content: center;',
        '  background: linear-gradient(135deg, #34d399, #059669);',
        '  color: #ffffff; font-size: 20px;',
        '  box-shadow: 0 6px 16px rgba(16,185,129,0.35);',
        '  animation: end-toast-icone 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.15s both;',
        '}',
        '.end-toast-icone::after {',
        '  content: ""; position: absolute; inset: -6px; border-radius: 50%;',
        '  border: 2px solid rgba(16,185,129,0.45);',
        '  animation: end-toast-pulso 1.8s ease-out 0.6s infinite;',
        '}',
        '.end-toast-corpo { min-width: 0; display: flex; flex-direction: column; gap: 2px; }',
        '.end-toast-titulo {',
        '  font-size: 14px; font-weight: 600; letter-spacing: 0.01em;',
        '  color: var(--gold, #d4a94f);',
        '}',
        '.end-toast-texto { font-size: 13px; color: var(--text-200, #e2e8f0); line-height: 1.35; }',
        '.end-toast-barra {',
        '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
        '  background: rgba(212,169,79,0.15);',
        '}',
        '.end-toast-progresso {',
        '  height: 100%; width: 100%; transform-origin: left center;',
        '  background: linear-gradient(90deg, var(--gold, #d4a94f), #f5d98a);',
        '  animation: end-toast-progresso linear both;',
        '}',
        '@keyframes end-toast-entrada {',
        '  0%   { opacity: 0; transform: translateX(48px) scale(0.94); }',
        '  60%  { opacity: 1; transform: translateX(-6px) scale(1.01); }',
        '  100% { opacity: 1; transform: translateX(0) scale(1); }',
        '}',
        '@keyframes end-toast-saida {',
        '  to { opacity: 0; transform: translateX(48px) scale(0.96); }',
        '}',
        '@keyframes end-toast-icone {',
        '  0%   { transform: scale(0) rotate(-40deg); }',
        '  100% { transform: scale(1) rotate(0deg); }',
        '}',
        '@keyframes end-toast-pulso {',
        '  0%   { transform: scale(0.9); opacity: 0.9; }',
        '  100% { transform: scale(1.7); opacity: 0; }',
        '}',
        '@keyframes end-toast-progresso {',
        '  from { transform: scaleX(1); }',
        '  to   { transform: scaleX(0); }',
        '}',
        '@media (prefers-reduced-motion: reduce) {',
        '  .end-toast, .end-toast.is-saindo, .end-toast-icone, .end-toast-icone::after,',
        '  .end-toast-progresso { animation: none !important; }',
        '}'
    ].join('\n');

    document.head.appendChild(estilo);
}

function areaToastEndereco() {
    let area = document.getElementById('end-toast-area');
    if (!area) {
        area = document.createElement('div');
        area.id = 'end-toast-area';
        area.className = 'end-toast-area';
        document.body.appendChild(area);
    }
    return area;
}

function mostrarToastEndereco(titulo, texto) {
    garantirEstiloToastEndereco();

    return new Promise(function (resolve) {
        const toast = document.createElement('div');
        toast.className = 'end-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        const icone = document.createElement('div');
        icone.className = 'end-toast-icone';
        const i = document.createElement('i');
        i.className = 'fa fa-check';
        i.setAttribute('aria-hidden', 'true');
        icone.appendChild(i);

        const corpo = document.createElement('div');
        corpo.className = 'end-toast-corpo';
        const tituloEl = document.createElement('span');
        tituloEl.className = 'end-toast-titulo';
        tituloEl.textContent = titulo;
        const textoEl = document.createElement('span');
        textoEl.className = 'end-toast-texto';
        textoEl.textContent = texto;
        corpo.appendChild(tituloEl);
        corpo.appendChild(textoEl);

        const barra = document.createElement('div');
        barra.className = 'end-toast-barra';
        const progresso = document.createElement('div');
        progresso.className = 'end-toast-progresso';
        progresso.style.animationDuration = TEMPO_TOAST_ENDERECO + 'ms';
        barra.appendChild(progresso);

        toast.appendChild(icone);
        toast.appendChild(corpo);
        toast.appendChild(barra);
        areaToastEndereco().appendChild(toast);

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

        const temporizador = setTimeout(sair, TEMPO_TOAST_ENDERECO);
        toast.addEventListener('click', sair);
    });
}

function avisarEndereco(icone, titulo, texto) {
    return new Promise(function (resolve) {
        if (window.Swal) {
            Swal.fire({
                icon: icone,
                title: titulo,
                text: texto || '',
                timer: icone === 'success' ? 1500 : undefined,
                showConfirmButton: icone !== 'success',
                confirmButtonColor: '#33445f',
                backdrop: FUNDO_ESBRANQUICADO_END,
                customClass: { container: 'swal-fil-container', popup: 'swal-fil-popup' }
            }).then(resolve);
        } else {
            window.alert(titulo + (texto ? '\n' + texto : ''));
            resolve();
        }
    });
}

function confirmarEndereco(titulo, texto) {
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
                backdrop: FUNDO_ESBRANQUICADO_END,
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
    backdrop: FUNDO_ESBRANQUICADO_END,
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

// Aviso da pesquisa: nenhum endereço encontrado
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
        avisarEndereco(
            'warning',
            'Endereço não encontrado',
            'Nenhum endereço foi encontrado com os critérios informados.'
        ).then(focarBusca);
    }
}

document.addEventListener('DOMContentLoaded', exibirAvisoPesquisa);

// Função para exibir o endereço completo do responsável via SweetAlert (no padrão azul PRISMA)
function verificarEndereco(nomeResponsavel, endereco) {
    if (typeof alertaPadrao === 'function') {
        if (endereco && endereco.id) {
            let htmlEndereco = `
                <div class="end-detalhes-box">
                    <p class="swal-fil-intro">Endereço cadastrado para <strong>${escaparHtml(String(nomeResponsavel))}</strong>:</p>
                    <ul class="end-detalhes-lista">`;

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
        }
    }
}

// Máscara e validação do CEP no formato 00000-000
document.addEventListener('DOMContentLoaded', function() {
    const inputCep = document.getElementById('modal_cep');
    if (inputCep) {
        inputCep.setAttribute('maxlength', '9');

        inputCep.addEventListener('input', function(e) {
            let valor = e.target.value.replace(/\D/g, '');
            if (valor.length > 8) {
                valor = valor.substring(0, 8);
            }

            let formatado = '';
            if (valor.length > 0) {
                formatado = valor.substring(0, 5);
            }
            if (valor.length >= 6) {
                formatado += '-' + valor.substring(5, 8);
            }

            e.target.value = formatado;
        });
    }
});

// Funções para controle do Modal de Inserção e Edição de Endereços
function abrirModalNovo() {
    document.getElementById('acaoModal').value = 'inserir';
    document.getElementById('id_endereco').value = '';
    document.getElementById('modal_responsavelId').value = '';
    document.getElementById('modal_cep').value = '';
    document.getElementById('modal_rua').value = '';
    document.getElementById('modal_numero').value = '';
    document.getElementById('modal_bairro').value = '';
    document.getElementById('modal_cidade').value = '';
    document.getElementById('modal_estado').value = '';
    document.getElementById('modal_complemento').value = '';

    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-map-marker"></i> Novo Endereço';
    document.getElementById('modalNovoEndereco').style.display = 'flex';
}

function abrirModalEditar(id, responsavelId, cep, rua, numero, bairro, cidade, estado, complemento) {
    document.getElementById('acaoModal').value = 'alterar';
    document.getElementById('id_endereco').value = id;
    document.getElementById('modal_responsavelId').value = responsavelId || '';
    document.getElementById('modal_cep').value = cep || '';
    document.getElementById('modal_rua').value = rua || '';
    document.getElementById('modal_numero').value = numero || '';
    document.getElementById('modal_bairro').value = bairro || '';
    document.getElementById('modal_cidade').value = cidade || '';
    document.getElementById('modal_estado').value = estado || '';
    document.getElementById('modal_complemento').value = complemento || '';

    document.getElementById('tituloModal').innerHTML = '<i class="fa fa-pencil-square-o"></i> Alterar Endereço';
    document.getElementById('modalNovoEndereco').style.display = 'flex';
}

function fecharModalNovo() {
    document.getElementById('modalNovoEndereco').style.display = 'none';
}

// Fechar modal ao clicar fora da caixa
window.addEventListener('click', function(event) {
    const modal = document.getElementById('modalNovoEndereco');
    if (event.target === modal) {
        fecharModalNovo();
    }
});

// Exclusão assíncrona com mensagens no padrão de Responsáveis/Usuários
function confirmarExclusao(idEndereco, nomeResponsavel) {
    confirmarEndereco(
        'Tem certeza?',
        'O endereço vinculado a "' + String(nomeResponsavel) + '" será excluído permanentemente.'
    ).then(function (ok) {
        if (!ok) return;

        fetch(`blank.php?pagina=administracao/endereco&acao=excluir&id=${encodeURIComponent(idEndereco)}`, {
            method: 'GET'
        })
        .then(response => response.json())
        .then(data => {
            if (data.sucesso) {
                return avisarEndereco('success', 'Excluído!', data.mensagem).then(() => {
                    window.location.reload();
                });
            }
            return avisarEndereco('error', 'Erro!', data.mensagem || 'Não foi possível excluir o endereço.');
        })
        .catch(() => {
            return avisarEndereco('error', 'Erro!', 'Ocorreu um erro de comunicação com o servidor.');
        });
    });
}

// Submissão do formulário de endereços via AJAX sem refresh
document.addEventListener("DOMContentLoaded", function() {
    const formSalvar = document.getElementById("formSalvarEndereco");
    if (formSalvar) {
        formSalvar.onsubmit = function(e) {
            e.preventDefault();

            const eraAlteracao = document.getElementById('acaoModal').value === 'alterar';
            const formData = new FormData(formSalvar);
            const btnSubmit = formSalvar.querySelector('button[type="submit"]');
            const textoBotaoOriginal = '<i class="fa fa-save"></i> Gravar Endereço';
            const urlDestino = resolverUrlActionEndereco(formSalvar.getAttribute('action'));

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
                    console.error('Resposta do salvar_endereco.php (status ' + status + '):', texto);
                    throw new Error('Resposta inesperada do servidor (HTTP ' + status + ').');
                }

                if (data.sucesso) {
                    fecharModalNovo();
                    const tituloToast = eraAlteracao ? 'Alteração salva' : 'Cadastro realizado';
                    const textoToast  = data.mensagem || (eraAlteracao ? 'Endereço alterado com sucesso!' : 'Endereço inserido com sucesso!');
                    return mostrarToastEndereco(tituloToast, textoToast).then(() => {
                        window.location.reload();
                    });
                }

                return avisarEndereco('error', 'Erro!', data.mensagem || 'Não foi possível salvar os dados.').then(() => {
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.innerHTML = textoBotaoOriginal;
                    }
                });
            })
            .catch((erro) => {
                console.error('Erro ao gravar endereço:', erro);
                return avisarEndereco('error', 'Erro!', erro.message || 'Ocorreu um erro ao enviar os dados.').then(() => {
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

// ==========================================================================
// Controle do Modal Clonar Endereço (Select2, Pré-visualização e AJAX)
// ==========================================================================
function inicializarSelect2Clonar() {
    if (window.jQuery && jQuery.fn.select2) {
        jQuery('#clone_origem_id').select2({
            dropdownParent: jQuery('#modalClonarEndereco'),
            placeholder: 'Digite para pesquisar o responsável de origem...',
            allowClear: true,
            width: '100%'
        }).off('change.clone').on('change.clone', function () {
            exibirDadosEnderecoOrigem(this.value);
        });

        jQuery('#clone_destino_id').select2({
            dropdownParent: jQuery('#modalClonarEndereco'),
            placeholder: 'Digite para pesquisar o responsável de destino...',
            allowClear: true,
            width: '100%'
        });
    }
}

function abrirModalClonar() {
    const modal = document.getElementById('modalClonarEndereco');
    if (!modal) return;

    document.getElementById('formClonarEndereco').reset();
    document.getElementById('previewEnderecoOrigem').style.display = 'none';

    modal.style.display = 'flex';
    inicializarSelect2Clonar();

    if (window.jQuery && jQuery.fn.select2) {
        jQuery('#clone_origem_id').val('').trigger('change');
        jQuery('#clone_destino_id').val('').trigger('change');
    }
}

function fecharModalClonar() {
    const modal = document.getElementById('modalClonarEndereco');
    if (modal) {
        modal.style.display = 'none';
    }
}

function exibirDadosEnderecoOrigem(responsavelId) {
    const box = document.getElementById('previewEnderecoOrigem');
    const dados = (window.enderecosOrigemMap && window.enderecosOrigemMap[responsavelId]) ? window.enderecosOrigemMap[responsavelId] : null;

    if (!dados) {
        box.style.display = 'none';
        return;
    }

    document.getElementById('prev_cep').textContent         = dados.cep || 'Não informado';
    document.getElementById('prev_rua').textContent         = dados.rua || 'Não informado';
    document.getElementById('prev_numero').textContent      = dados.numero || 'S/N';
    document.getElementById('prev_bairro').textContent      = dados.bairro || 'Não informado';
    document.getElementById('prev_cidade').textContent      = dados.cidade || 'Não informado';
    document.getElementById('prev_estado').textContent      = dados.estado || '-';
    document.getElementById('prev_complemento').textContent = dados.complemento || 'Nenhum';

    box.style.display = 'block';
}

document.addEventListener('DOMContentLoaded', function () {
    const formClonar = document.getElementById('formClonarEndereco');
    if (formClonar) {
        formClonar.addEventListener('submit', function (e) {
            e.preventDefault();

            const origemId = document.getElementById('clone_origem_id').value;
            const destinoId = document.getElementById('clone_destino_id').value;
            const btnSubmit = formClonar.querySelector('button[type="submit"]');
            const textoBotaoOriginal = '<i class="fa fa-save"></i> Gravar';
            const urlDestino = resolverUrlActionEndereco(formClonar.getAttribute('action'));

            if (!origemId || !destinoId) {
                avisarEndereco(
                    'warning',
                    'Atenção!',
                    'Selecione o responsável de origem e o responsável de destino.'
                );
                return;
            }

            if (btnSubmit) {
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Clonando...';
            }

            const formData = new FormData(formClonar);

            fetch(urlDestino, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData
            })
            .then(resp => resp.text().then(texto => ({ status: resp.status, texto: texto })))
            .then(({ status, texto }) => {
                let data;
                try {
                    data = JSON.parse(texto);
                } catch (erroJson) {
                    console.error('Resposta do salvar_endereco.php (status ' + status + '):', texto);
                    throw new Error('Resposta inesperada do servidor (HTTP ' + status + ').');
                }

                if (data.sucesso) {
                    fecharModalClonar();
                    return mostrarToastEndereco(
                        'Clonagem concluída',
                        data.mensagem || 'Endereço clonado com sucesso!'
                    ).then(() => {
                        window.location.reload();
                    });
                }

                return avisarEndereco('error', 'Erro!', data.mensagem || 'Não foi possível clonar o endereço.').then(() => {
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.innerHTML = textoBotaoOriginal;
                    }
                });
            })
            .catch((erro) => {
                console.error('Erro ao clonar endereço:', erro);
                return avisarEndereco('error', 'Erro!', erro.message || 'Falha na comunicação com o servidor.').then(() => {
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.innerHTML = textoBotaoOriginal;
                    }
                });
            });
        });
    }

    // Fechar modal de clone ao clicar fora da caixa
    window.addEventListener('click', function (event) {
        const modalClonar = document.getElementById('modalClonarEndereco');
        if (event.target === modalClonar) {
            fecharModalClonar();
        }
    });
});