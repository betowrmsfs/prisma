/* ==========================================================
   enderecoAluno.js - Scripts da página de Endereços dos Alunos
   Local: /prisma/scripts/enderecoAluno.js
   Requer: jQuery, Select2 e SweetAlert2 (carregados pela página PHP)
   ========================================================== */
(function () {
  "use strict";

  // Mesmo caminho relativo usado pelo formulário em enderecoAluno.php
  const ENDPOINT_SALVAR = "administracao/salvar_enderecoAluno.php";
  const CDN_SWAL = "https://cdn.jsdelivr.net/npm/sweetalert2@11";

  // Classes dos alertas SweetAlert2 (definidas em enderecoAluno.css)
  const swalClasses = {
    container: "aluno-swal-container",
    popup: "aluno-swal",
    title: "aluno-swal-titulo",
    htmlContainer: "aluno-swal-corpo",
    confirmButton: "aluno-swal-botao",
    cancelButton: "aluno-swal-botao aluno-swal-cancelar"
  };

  function escaparHtml(texto) {
    return String(texto === null || texto === undefined ? "" : texto)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function formatarCep(valor) {
    const digitos = String(valor || "").replace(/\D/g, "").slice(0, 8);
    if (digitos.length > 5) {
      return digitos.slice(0, 5) + "-" + digitos.slice(5);
    }
    return digitos;
  }

  function resumoEndereco(end) {
    return [end.rua, end.numero, end.cidade].filter(Boolean).join(", ");
  }

  function lerJsonAtributo(valor, padrao) {
    try {
      const dados = JSON.parse(valor || "");
      return dados === null ? padrao : dados;
    } catch (e) {
      return padrao;
    }
  }

  function garantirSwal(callback) {
    if (typeof window.Swal !== "undefined") {
      callback(window.Swal);
      return;
    }

    const existente = document.querySelector("script[data-swal-fallback=\"1\"]");
    if (existente) {
      existente.addEventListener("load", function () {
        callback(typeof window.Swal !== "undefined" ? window.Swal : null);
      }, { once: true });
      existente.addEventListener("error", function () {
        callback(null);
      }, { once: true });
      return;
    }

    const script = document.createElement("script");
    script.src = CDN_SWAL;
    script.async = true;
    script.setAttribute("data-swal-fallback", "1");
    script.onload = function () {
      callback(typeof window.Swal !== "undefined" ? window.Swal : null);
    };
    script.onerror = function () {
      callback(null);
    };
    document.head.appendChild(script);
  }

  function inicializar() {
    const modulo = document.getElementById("moduloEnderecosAlunos");
    if (!modulo || modulo.dataset.inicializado === "1") {
      return;
    }
    modulo.dataset.inicializado = "1";

    const modal = document.getElementById("modalEndereco");
    const dialog = modal ? modal.querySelector(".endereco-dialog") : null;
    const form = document.getElementById("formEndereco");
    const btnGravar = document.getElementById("btnGravarEndereco");
    const grid = document.getElementById("gridEnderecos");

    const campoAcao = document.getElementById("campoAcao");
    const campoId = document.getElementById("campoId");
    const campoResponsavelNome = document.getElementById("campoResponsavelNome");
    const campoCep = document.getElementById("campoCep");
    const campoRua = document.getElementById("campoRua");
    const campoNumero = document.getElementById("campoNumero");
    const campoBairro = document.getElementById("campoBairro");
    const campoCidade = document.getElementById("campoCidade");
    const campoEstado = document.getElementById("campoEstado");
    const campoComplemento = document.getElementById("campoComplemento");

    function abrirModal(endereco) {
      if (!modal || !form || !endereco || !endereco.id) {
        return;
      }
      form.reset();

      // Somente alteração: o endereço pertence ao responsável vinculado ao aluno
      if (campoAcao) {
        campoAcao.value = "alterar";
      }
      if (campoId) {
        campoId.value = String(endereco.id);
      }
      if (campoResponsavelNome) {
        campoResponsavelNome.value = endereco.responsavel_nome || "";
      }
      if (campoCep) {
        campoCep.value = formatarCep(endereco.cep || "");
      }
      if (campoRua) {
        campoRua.value = endereco.rua || "";
      }
      if (campoNumero) {
        campoNumero.value = endereco.numero || "";
      }
      if (campoBairro) {
        campoBairro.value = endereco.bairro || "";
      }
      if (campoCidade) {
        campoCidade.value = endereco.cidade || "";
      }
      if (campoEstado) {
        campoEstado.value = String(endereco.estado || "").toUpperCase();
      }
      if (campoComplemento) {
        campoComplemento.value = endereco.complemento || "";
      }

      modal.hidden = false;
      modal.style.display = "flex";
      document.body.classList.add("endereco-modal-aberto");

      if (dialog) {
        dialog.focus();
      }
    }

    function fecharModal() {
      if (!modal) {
        return;
      }
      modal.hidden = true;
      modal.style.display = "";
      document.body.classList.remove("endereco-modal-aberto");
    }

    function alerta(tipo, titulo, mensagem, recarregar) {
      garantirSwal(function (Swal) {
        if (!Swal) {
          window.alert(titulo + "\n" + mensagem);
          if (recarregar) {
            window.location.reload();
          }
          return;
        }
        Swal.fire({
          icon: tipo,
          title: titulo,
          text: mensagem,
          confirmButtonText: "OK",
          buttonsStyling: false,
          customClass: swalClasses
        }).then(function () {
          if (recarregar) {
            window.location.reload();
          }
        });
      });
    }

    function visualizarEnderecos(nomeAluno, codigoAluno, enderecos) {
      if (!enderecos || enderecos.length === 0) {
        alerta("info", "Sem endereço", "Este aluno não possui endereço cadastrado.", false);
        return;
      }

      let html = "<p class=\"aluno-swal-subtitulo\">Aluno: <strong>" + escaparHtml(nomeAluno) + "</strong> · Código " + escaparHtml(codigoAluno) + "</p>";

      enderecos.forEach(function (end) {
        const logradouro = [end.rua, end.numero].filter(Boolean).join(", ") || "Não informado";
        const cidadeUf = [end.cidade, end.estado].filter(Boolean).join("/") || "Não informado";

        html +=
          "<div class=\"dados-bloco\">" +
            "<div class=\"dados-bloco-titulo\"><i class=\"fa fa-user\"></i> " + escaparHtml(end.responsavel_nome || "Responsável") + "</div>" +
            "<dl class=\"dados-lista\">" +
              "<dt>CEP</dt><dd>" + escaparHtml(formatarCep(end.cep) || "Não informado") + "</dd>" +
              "<dt>Logradouro</dt><dd>" + escaparHtml(logradouro) + "</dd>" +
              "<dt>Bairro</dt><dd>" + escaparHtml(end.bairro || "Não informado") + "</dd>" +
              "<dt>Cidade / UF</dt><dd>" + escaparHtml(cidadeUf) + "</dd>" +
              "<dt>Complemento</dt><dd>" + escaparHtml(end.complemento || "Não informado") + "</dd>" +
            "</dl>" +
          "</div>";
      });

      garantirSwal(function (Swal) {
        if (!Swal) {
          window.alert(nomeAluno + " — " + enderecos.map(resumoEndereco).join(" | "));
          return;
        }

        Swal.fire({
          title: "Endereços vinculados",
          html: html,
          confirmButtonText: "Fechar",
          buttonsStyling: false,
          customClass: swalClasses
        });
      });
    }

    if (grid) {
      grid.addEventListener("click", function (ev) {
        const btn = ev.target.closest(".btn-icon-acao");
        if (!btn || !grid.contains(btn)) {
          return;
        }
        ev.preventDefault();

        const acao = btn.getAttribute("data-acao");
        const nomeAluno = btn.getAttribute("data-nome") || "";
        const codigo = btn.getAttribute("data-codigo") || "";

        if (acao === "visualizar") {
          visualizarEnderecos(nomeAluno, codigo, lerJsonAtributo(btn.getAttribute("data-enderecos"), []));
        } else if (acao === "alterar") {
          abrirModal(lerJsonAtributo(btn.getAttribute("data-endereco"), null));
        }
      });
    }

    if (window.avisoPesquisaEndereco) {
      const aviso = window.avisoPesquisaEndereco;
      if (aviso.tipo === "sem_endereco" && Array.isArray(aviso.alunos) && aviso.alunos.length > 0) {
        let listaHtml = "<p class=\"aluno-swal-subtitulo\">Os alunos abaixo foram encontrados no cadastro, mas ainda não possuem endereço vinculado aos seus responsáveis:</p>";
        listaHtml += "<div class=\"dados-bloco\"><dl class=\"dados-lista\">";
        aviso.alunos.forEach(function (al) {
          listaHtml += "<dt>Cód. " + escaparHtml(al.codigo) + "</dt><dd>" + escaparHtml(al.nome) + "</dd>";
        });
        listaHtml += "</dl></div>";

        garantirSwal(function (Swal) {
          if (!Swal) {
            return;
          }
          Swal.fire({
            icon: "info",
            title: "Alunos sem endereço cadastrado",
            html: listaHtml,
            confirmButtonText: "Entendi",
            buttonsStyling: false,
            customClass: swalClasses
          });
        });
      } else if (aviso.tipo === "nao_encontrado") {
        garantirSwal(function (Swal) {
          if (!Swal) {
            return;
          }
          Swal.fire({
            icon: "warning",
            title: "Aluno não encontrado",
            text: "Nenhum aluno foi encontrado com o nome ou código informado.",
            confirmButtonText: "Entendi",
            buttonsStyling: false,
            customClass: swalClasses
          });
        });
      }
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", inicializar);
  } else {
    inicializar();
  }
})();