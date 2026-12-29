(function () {
    function inicializar() {
        const root = document.getElementById('jurAberturaRoot');
        if (!root) return;

        const cfg = window.JUR_ABERTURA_CFG || {};
        const endpointAbertura = cfg.endpointAbertura || '/prisma/paginas/ocorrencias/abertura.php';

        const popupsBase = {
            width: 'auto',
            confirmButtonText: 'OK',
            cancelButtonText: 'Cancelar',
            buttonsStyling: false,
            backdrop: 'rgba(241, 245, 249, 0.72)',
            customClass: {
                container: 'swal-fil-container',
                popup: 'swal-fil-popup',
                title: 'swal-fil-titulo',
                htmlContainer: 'swal-fil-html',
                actions: 'swal2-actions',
                confirmButton: 'swal-fil-btn',
                cancelButton: 'swal-fil-btn'
            }
        };

        function popupJuridico(opcoes) {
            if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
                return Swal.fire(Object.assign({}, popupsBase, opcoes));
            }
            const texto = opcoes.text || opcoes.title || '';
            alert(texto);
            return Promise.resolve({ isConfirmed: true });
        }

        const formOcorrencia = root.querySelector('#form-ocorrencia');
        const btnReiniciar   = root.querySelector('#btn-reiniciar-form');
        const buscaInput     = root.querySelector('#busca-aluno');
        const alunoHidden    = root.querySelector('#aluno');
        const resultadosBox  = root.querySelector('#resultados');
        const searchWrap     = root.querySelector('#search');
        const selCelula      = root.querySelector('#celula');
        const fotoBox        = root.querySelector('#foto-box');
        const fotoImg        = root.querySelector('#foto-aluno');
        const fotoLegenda    = root.querySelector('#foto-legenda');
        const btnLimparAluno = root.querySelector('#limpar-aluno');

        let timerBusca  = null;
        let itensBusca  = [];
        let indiceAtivo = -1;
        let seqBusca    = 0;

        function getEnvolvido() {
            const checked = formOcorrencia && formOcorrencia.querySelector('input[name="envolvido"]:checked');
            return checked && checked.value === 'Funcionário' ? 'Funcionário' : 'Aluno';
        }

        function limparFoto() {
            if (!fotoBox || !fotoImg || !fotoLegenda) return;
            fotoBox.classList.remove('has-img');
            fotoImg.removeAttribute('src');
            fotoLegenda.textContent = 'Selecione um aluno para visualizar a foto.';
        }

        function mostrarFoto(codigo, nome) {
            if (!fotoBox || !fotoImg || !fotoLegenda) return;
            fotoBox.classList.remove('has-img');
            const codLimpo = encodeURIComponent(String(codigo || '').trim());
            fotoImg.src = '/prisma/uploads/alunos/' + codLimpo + '.jpg?_=' + Date.now();
            fotoLegenda.textContent = (codigo ? '#' + codigo + ' — ' : '') + (nome || 'Aluno selecionado');
        }

        function fecharResultados() {
            if (!resultadosBox) return;
            resultadosBox.classList.remove('open');
            indiceAtivo = -1;
        }

        function escolherAluno(item) {
            if (alunoHidden) alunoHidden.value = item.id;
            if (buscaInput) {
                buscaInput.value = ((item.codigo ? item.codigo + ' — ' : '') + String(item.nome || '')).toUpperCase();
            }
            if (searchWrap) searchWrap.classList.add('has');
            mostrarFoto(item.codigo, item.nome);

            if (selCelula) {
                if (item.celula_id) {
                    if (![...selCelula.options].some(opt => String(opt.value) === String(item.celula_id))) {
                        selCelula.add(new Option(String(item.celula || '').toUpperCase(), item.celula_id));
                    }
                    selCelula.value = String(item.celula_id);
                } else {
                    selCelula.value = '';
                }
            }
            fecharResultados();
        }

        function limparAluno() {
            if (alunoHidden) alunoHidden.value = '';
            if (buscaInput) buscaInput.value = '';
            if (selCelula) selCelula.value = '';
            limparFoto();
            if (searchWrap) searchWrap.classList.remove('has');
            fecharResultados();
            if (buscaInput) buscaInput.focus();
        }

        function desenharResultados() {
            if (!resultadosBox) return;
            resultadosBox.innerHTML = '';
            if (!itensBusca.length) {
                resultadosBox.innerHTML = '<div class="vazio">Nenhum aluno encontrado.</div>';
                resultadosBox.classList.add('open');
                return;
            }

            itensBusca.forEach(item => {
                const btn = document.createElement('button');
                btn.type = 'button';

                const b = document.createElement('b');
                b.textContent = String(item.codigo || '').toUpperCase();

                const span = document.createElement('span');
                span.textContent = ' — ' + String(item.nome || '').toUpperCase();

                const small = document.createElement('small');
                if (item.celula_erro) {
                    console.error('Erro ao buscar célula do aluno ' + item.id + ':', item.celula_erro);
                    small.textContent = 'Erro ao consultar célula (' + String(item.celula_erro) + ')';
                } else {
                    small.textContent = item.celula ? 'Célula: ' + item.celula : 'Sem célula vinculada';
                }

                btn.appendChild(b);
                btn.appendChild(span);
                btn.appendChild(small);
                btn.addEventListener('click', () => escolherAluno(item));
                resultadosBox.appendChild(btn);
            });

            resultadosBox.classList.add('open');
        }

        async function consultarAlunosEndpoint(url, termo) {
            const resp = await fetch(url + (url.includes('?') ? '&' : '?') + 'buscar_aluno=' + encodeURIComponent(termo), {
                credentials: 'same-origin'
            });
            const texto = await resp.text();
            if (!resp.ok) {
                throw new Error('HTTP ' + resp.status + ': ' + texto.slice(0, 180));
            }
            return JSON.parse(texto);
        }

        function agoraLocal() {
            const d = new Date();
            const pad = n => String(n).padStart(2, '0');
            return d.getFullYear() + '-'
                + pad(d.getMonth() + 1) + '-'
                + pad(d.getDate()) + 'T'
                + pad(d.getHours()) + ':'
                + pad(d.getMinutes()) + ':'
                + pad(d.getSeconds());
        }

        function reiniciarFormulario() {
            if (!formOcorrencia) return;
            formOcorrencia.reset();
            if (alunoHidden) alunoHidden.value = '';
            if (selCelula) selCelula.value = '';
            limparFoto();
            if (searchWrap) searchWrap.classList.remove('has');
            fecharResultados();
            if (formOcorrencia.envolvido) formOcorrencia.envolvido.value = 'Aluno';
            if (formOcorrencia.gravidade) formOcorrencia.gravidade.value = 'Média';
            if (formOcorrencia.dtaFato) formOcorrencia.dtaFato.value = agoraLocal();
        }

        function salvar(event) {
            if (event) event.preventDefault();
            if (!formOcorrencia) return;

            const btn    = root.querySelector('#submit-btn');
            const btnTxt = root.querySelector('#submit-btn-txt');

            const faltando = [];
            if (!formOcorrencia.aluno || !formOcorrencia.aluno.value.trim()) {
                faltando.push('Aluno (selecione na lista)');
            }
            if (!formOcorrencia.dtaFato || !formOcorrencia.dtaFato.value.trim()) {
                faltando.push('Data e hora do fato');
            }
            if (!formOcorrencia.relatoFatos || !formOcorrencia.relatoFatos.value.trim()) {
                faltando.push('Relato dos fatos');
            }

            if (faltando.length) {
                popupJuridico({
                    icon: 'warning',
                    title: 'Campos obrigatórios',
                    text: 'Preencha: ' + faltando.join(', ') + '.'
                });
                return;
            }

            if (btn) btn.disabled = true;
            if (btnTxt) btnTxt.textContent = 'Salvando...';

            const restaurarBotao = () => {
                if (btn) btn.disabled = false;
                if (btnTxt) btnTxt.textContent = 'Registrar Ocorrência';
            };

            const formData = new FormData(formOcorrencia);
            formData.set('envolvido', getEnvolvido());
            if (selCelula && selCelula.value !== '') {
                formData.set('celula', selCelula.value);
            }

            fetch(endpointAbertura, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
            .then(r => r.text())
            .then(texto => {
                let data = null;
                try {
                    data = JSON.parse(texto);
                } catch (e) {
                    throw new Error(texto);
                }

                restaurarBotao();

                if (data && (data.status === 'success' || data.sucesso)) {
                    popupJuridico({
                        icon: 'success',
                        title: 'Ocorrência registrada',
                        text: data.message || data.mensagem || ('Protocolo nº ' + data.id + ' aberto com sucesso.'),
                        showConfirmButton: true,
                        confirmButtonText: 'Fechar',
                        showCancelButton: false
                    }).then(() => {
                        reiniciarFormulario();
                    });
                } else {
                    popupJuridico({
                        icon: 'error',
                        title: 'Não foi possível registrar',
                        text: (data && (data.message || data.mensagem)) || 'Verifique os dados e tente novamente.'
                    });
                }
            })
            .catch(() => {
                restaurarBotao();
                popupJuridico({
                    icon: 'error',
                    title: 'Erro de comunicação',
                    text: 'Ocorreu um erro ao comunicar com o servidor.'
                });
            });
        }

        window.reiniciarFormulario = reiniciarFormulario;
        window.salvar = salvar;

        if (root.dataset.jurAberturaBound !== '1') {
            root.dataset.jurAberturaBound = '1';

            if (fotoImg && fotoBox) {
                fotoImg.addEventListener('load', () => {
                    fotoBox.classList.add('has-img');
                });
                fotoImg.addEventListener('error', () => {
                    limparFoto();
                });
            }

            if (buscaInput) {
                buscaInput.addEventListener('input', () => {
                    if (alunoHidden) alunoHidden.value = '';
                    if (selCelula) selCelula.value = '';
                    limparFoto();
                    if (searchWrap) searchWrap.classList.remove('has');
                    clearTimeout(timerBusca);

                    const termo = buscaInput.value.trim().toUpperCase();
                    if (termo.length < 2) {
                        fecharResultados();
                        return;
                    }

                    timerBusca = setTimeout(async () => {
                        const meuSeq = ++seqBusca;
                        try {
                            let dados = null;
                            try {
                                dados = await consultarAlunosEndpoint(endpointAbertura, termo);
                            } catch (errPrimario) {
                                const urlAtual = window.location.pathname + window.location.search;
                                dados = await consultarAlunosEndpoint(urlAtual, termo);
                            }

                            if (meuSeq !== seqBusca || !resultadosBox) return;
                            if (!Array.isArray(dados)) {
                                resultadosBox.innerHTML = '<div class="vazio">Erro ao buscar alunos: ' + (dados && dados.detalhe ? String(dados.detalhe) : 'resposta inválida') + '</div>';
                                resultadosBox.classList.add('open');
                                return;
                            }
                            itensBusca = dados;
                            indiceAtivo = -1;
                            desenharResultados();
                        } catch (err) {
                            if (meuSeq !== seqBusca || !resultadosBox) return;
                            console.error('Erro de comunicação ao buscar aluno:', err);
                            resultadosBox.innerHTML = '<div class="vazio">Erro de comunicação ao buscar aluno (' + String(err.message || err) + ').</div>';
                            resultadosBox.classList.add('open');
                        }
                    }, 250);
                });

                buscaInput.addEventListener('keydown', e => {
                    if (!resultadosBox) return;
                    const botoes = resultadosBox.querySelectorAll('button');
                    if (!resultadosBox.classList.contains('open') || !botoes.length) return;

                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        indiceAtivo = (indiceAtivo + 1) % botoes.length;
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        indiceAtivo = (indiceAtivo - 1 + botoes.length) % botoes.length;
                    } else if (e.key === 'Enter') {
                        if (indiceAtivo >= 0) {
                            e.preventDefault();
                            escolherAluno(itensBusca[indiceAtivo]);
                        }
                        return;
                    } else if (e.key === 'Escape') {
                        fecharResultados();
                        return;
                    } else {
                        return;
                    }

                    botoes.forEach((b, i) => b.classList.toggle('on', i === indiceAtivo));
                });
            }

            document.addEventListener('click', e => {
                if (searchWrap && !searchWrap.contains(e.target)) {
                    fecharResultados();
                }
            });

            if (btnLimparAluno) {
                btnLimparAluno.addEventListener('click', limparAluno);
            }

            if (btnReiniciar) {
                btnReiniciar.addEventListener('click', reiniciarFormulario);
            }

            if (formOcorrencia) {
                formOcorrencia.addEventListener('submit', salvar);
            }

            // Orientação exibida ao carregar o formulário (uma única vez)
            popupJuridico({
                icon: 'info',
                iconColor: '#D4A94F',
                title: 'Orientação Importante',
                text: 'Eventuais provas documentais, imagens, vídeos ou outros elementos relacionados à ocorrência deverão ser inseridos na pasta específica do procedimento no Google Drive, cujo link de acesso será disponibilizado pela Assessoria Jurídica após a abertura do procedimento.',
                confirmButtonText: 'Entendi',
                allowOutsideClick: false,
                allowEscapeKey: false
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', inicializar);
    } else {
        inicializar();
    }
})();