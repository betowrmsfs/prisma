/* ==========================================================
   PRISMA - Sininho e modal de notificações (avisos)
   Local: /prisma/js/avisos.js
   Não depende de jQuery nem do modal do Bootstrap.
   ========================================================== */

(function () {
  'use strict';

  var overlay = document.getElementById('modalAvisos');
  var sino    = document.getElementById('bell-link');
  if (!overlay || !sino) return;

  var dialogo     = overlay.querySelector('.aviso-dialog');
  var lista       = document.getElementById('lista-avisos-ul');
  var focoAnterior = null;

  /* ---------- utilidades ---------- */

  function postar(dados) {
    return fetch(window.location.href, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      body: new URLSearchParams(dados)
    }).then(function (r) { return r.json(); });
  }

  function mensagem(icone, titulo, texto) {
    if (window.Swal) {
      Swal.fire({ icon: icone, title: titulo, text: texto || '', timer: icone === 'success' ? 1500 : undefined,
                  showConfirmButton: icone !== 'success', confirmButtonColor: '#33445f' });
    } else {
      window.alert(titulo + (texto ? '\n' + texto : ''));
    }
  }

  function mostrarVazio() {
    if (lista.querySelector('.aviso-item')) return;
    if (lista.querySelector('.aviso-vazio')) return;
    var li = document.createElement('li');
    li.className = 'aviso-vazio';
    li.innerHTML = '<i class="ti ti-circle-check" aria-hidden="true"></i>Nenhum aviso novo disponível';
    lista.appendChild(li);
  }

  /* ---------- abrir / fechar ---------- */

  function aberto() { return !overlay.hidden; }

  function abrir() {
    if (aberto()) return;
    focoAnterior = document.activeElement;
    overlay.hidden = false;
    document.body.classList.add('aviso-aberto');
    sino.setAttribute('aria-expanded', 'true');
    dialogo.focus();

    // Ao abrir, os avisos passam a constar como lidos e o sininho para de chamar atenção
    var tinhaNaoLidos = !!document.getElementById('bell-badge');
    sino.classList.remove('vibrating');
    var badge = document.getElementById('bell-badge');
    if (badge) badge.remove();

    if (tinhaNaoLidos) {
      postar({ acao: 'marcar_lidos' }).catch(function () { /* silencioso */ });
    }
  }

  function fechar() {
    if (!aberto()) return;
    overlay.hidden = true;
    document.body.classList.remove('aviso-aberto');
    sino.setAttribute('aria-expanded', 'false');
    if (focoAnterior && typeof focoAnterior.focus === 'function') focoAnterior.focus();
  }

  sino.addEventListener('click', function (ev) {
    ev.preventDefault();
    abrir();
  });
  sino.addEventListener('mouseenter', function () { sino.classList.remove('vibrating'); });

  overlay.addEventListener('mousedown', function (ev) {
    // clique fora da caixa ou nos botões "Fechar"
    if (ev.target === overlay || ev.target.closest('[data-fechar]')) fechar();
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && aberto() && !document.querySelector('.swal2-container')) fechar();
  });

  /* ---------- editar / excluir (somente autor) ---------- */

  function entrarEdicao(item)  { item.classList.add('is-editing');
                                 var campo = item.querySelector('.aviso-edit-titulo'); if (campo) campo.focus(); }
  function sairEdicao(item)    { item.classList.remove('is-editing'); }

  function salvar(item) {
    var campoTitulo   = item.querySelector('.aviso-edit-titulo');
    var campoMensagem = item.querySelector('.aviso-edit-mensagem');
    var titulo        = campoTitulo.value.trim();

    if (!titulo) {
      mensagem('warning', 'Informe o título do aviso.');
      campoTitulo.focus();
      return;
    }

    postar({ acao: 'editar_aviso', aviso_id: item.dataset.id, titulo: titulo, mensagem: campoMensagem.value })
      .then(function (r) {
        if (r.status === 'sucesso') {
          item.querySelector('.aviso-titulo-text').textContent   = r.titulo;
          item.querySelector('.aviso-mensagem-text').textContent = r.mensagem;
          campoTitulo.value   = r.titulo;
          campoMensagem.value = r.mensagem;
          sairEdicao(item);
          mensagem('success', 'Atualizado!', 'O aviso foi alterado com sucesso.');
        } else {
          mensagem('error', 'Erro!', r.mensagem || 'Não foi possível alterar o aviso.');
        }
      })
      .catch(function () { mensagem('error', 'Erro!', 'Ocorreu um erro na requisição.'); });
  }

  function excluir(item) {
    function executar() {
      postar({ acao: 'excluir_aviso', aviso_id: item.dataset.id })
        .then(function (r) {
          if (r.status === 'sucesso') {
            item.remove();
            mostrarVazio();
            mensagem('success', 'Excluído!', 'O aviso foi removido com sucesso.');
          } else {
            mensagem('error', 'Erro!', r.mensagem || 'Não foi possível excluir o aviso.');
          }
        })
        .catch(function () { mensagem('error', 'Erro!', 'Ocorreu um erro na requisição.'); });
    }

    if (window.Swal) {
      Swal.fire({
        title: 'Tem certeza?',
        text: 'Esta ação excluirá o aviso permanentemente!',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#33445f',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Sim, excluir!',
        cancelButtonText: 'Cancelar'
      }).then(function (res) { if (res.isConfirmed) executar(); });
    } else if (window.confirm('Esta ação excluirá o aviso permanentemente. Continuar?')) {
      executar();
    }
  }

  lista.addEventListener('click', function (ev) {
    var botao = ev.target.closest('[data-aviso-acao]');
    if (!botao) return;
    var item = botao.closest('.aviso-item');
    if (!item) return;

    switch (botao.dataset.avisoAcao) {
      case 'editar':   entrarEdicao(item); break;
      case 'cancelar': sairEdicao(item);   break;
      case 'salvar':   salvar(item);       break;
      case 'excluir':  excluir(item);      break;
    }
  });
})();