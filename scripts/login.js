/* ==========================================================
   PRISMA - Comportamento da tela de login
   Local: /prisma/scripts/login.js
   ========================================================== */

// Aplica o tema salvo antes da renderização da tela
(function () {
  try {
    var t = localStorage.getItem('brynvel-theme');
    if (t) document.documentElement.dataset.theme = t;
  } catch (e) {}
})();

document.addEventListener('DOMContentLoaded', function () {
  const profilesEl   = document.getElementById('profiles');
  const profileBtns  = document.querySelectorAll('.profile-btn');
  const navWrap      = document.getElementById('profilesNav');
  const navUp        = document.getElementById('navUp');
  const navDown      = document.getElementById('navDown');
  const form         = document.getElementById('loginForm');
  const cargoInput   = document.getElementById('cargo_id');
  const emailInput   = document.getElementById('email');
  const senhaInput   = document.getElementById('senha');
  const profileError = document.getElementById('profileError');
  const emailError   = document.getElementById('emailError');
  const senhaError   = document.getElementById('senhaError');
  const statusEl     = document.getElementById('status');
  const submitBtn    = document.getElementById('submitBtn');
  const togglePass   = document.getElementById('togglePass');
  const hintBtn      = document.getElementById('passwordHintBtn');
  const hintBox      = document.getElementById('passwordHint');
  const hintText     = document.getElementById('passwordHintText');

  /* ---------- Seleção de função ---------- */
  function selecionarFuncao(btn) {
    profileBtns.forEach(b => b.setAttribute('aria-checked', 'false'));
    btn.setAttribute('aria-checked', 'true');
    cargoInput.value = btn.dataset.id;
    profileError.textContent = '';
    statusEl.textContent = '';
  }

  profileBtns.forEach(btn => btn.addEventListener('click', () => selecionarFuncao(btn)));

  /* ---------- Navegação vertical (3 por linha, 3 linhas visíveis) ---------- */
  function atualizarNavegacao() {
    const precisaNav = profilesEl.scrollHeight > profilesEl.clientHeight + 2;
    navWrap.hidden = !precisaNav;
    if (!precisaNav) return;
    navUp.disabled   = profilesEl.scrollTop <= 0;
    navDown.disabled = profilesEl.scrollTop + profilesEl.clientHeight >= profilesEl.scrollHeight - 2;
  }

  function rolar(direcao) {
    const passo = profileBtns[0] ? profileBtns[0].offsetHeight + 8 : 54;
    profilesEl.scrollBy({ top: direcao * passo * 3, behavior: 'smooth' });
  }

  navUp.addEventListener('click', () => rolar(-1));
  navDown.addEventListener('click', () => rolar(1));
  profilesEl.addEventListener('scroll', atualizarNavegacao);
  window.addEventListener('resize', atualizarNavegacao);
  atualizarNavegacao();

  /* ---------- Mostrar/ocultar senha ---------- */
  togglePass.addEventListener('click', () => {
    const oculta = senhaInput.type === 'password';
    senhaInput.type = oculta ? 'text' : 'password';
    togglePass.querySelector('i').className = oculta ? 'ti ti-eye-off' : 'ti ti-eye';
  });

  /* ---------- Dica de senha (busca na tabela usuarios, coluna dica) ---------- */
  hintBtn.addEventListener('click', async () => {
    // Fecha se já estiver aberta
    if (!hintBox.hidden) {
      hintBox.hidden = true;
      hintBtn.setAttribute('aria-expanded', 'false');
      return;
    }

    const email = emailInput.value.trim();
    if (!email || !/^\S+@\S+\.\S+$/.test(email)) {
      emailError.textContent = 'Informe seu e-mail para visualizar a dica.';
      emailInput.focus();
      return;
    }

    emailError.textContent = '';
    hintText.textContent = 'Carregando dica...';
    hintBox.hidden = false;
    hintBtn.setAttribute('aria-expanded', 'true');

    try {
      const dados = new FormData();
      dados.append('acao', 'dica');
      dados.append('email', email);

      const resposta = await fetch('login.php', {
        method: 'POST',
        body: dados,
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        credentials: 'same-origin'
      });
      const json = await resposta.json();

      hintText.textContent = json.status === 'success'
        ? json.dica
        : (json.message || 'Não foi possível carregar a dica.');
    } catch (erro) {
      hintText.textContent = 'Não foi possível comunicar com o servidor.';
    }
  });

  /* ---------- Limpeza de erros ao digitar ---------- */
  emailInput.addEventListener('input', () => emailError.textContent = '');
  senhaInput.addEventListener('input', () => senhaError.textContent = '');

  /* ---------- Envio do login ---------- */
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    profileError.textContent = '';
    emailError.textContent = '';
    senhaError.textContent = '';
    statusEl.textContent = '';
    statusEl.style.color = 'var(--fg-soft)';

    let valido = true;

    if (!cargoInput.value) {
      profileError.textContent = 'Selecione uma função de acesso.';
      valido = false;
    }

    const email = emailInput.value.trim();
    if (!email) {
      emailError.textContent = 'Informe seu e-mail.';
      valido = false;
    } else if (!/^\S+@\S+\.\S+$/.test(email)) {
      emailError.textContent = 'Informe um e-mail válido.';
      valido = false;
    }

    if (!senhaInput.value) {
      senhaError.textContent = 'Informe sua senha.';
      valido = false;
    }

    if (!valido) return;

    submitBtn.disabled = true;
    statusEl.textContent = 'Verificando credenciais...';

    try {
      const resposta = await fetch('login.php', {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        credentials: 'same-origin'
      });

      const dados = await resposta.json();

      if (dados.status === 'success') {
        statusEl.textContent = dados.message || 'Autenticado com sucesso!';
        window.location.href = dados.redirect || '/prisma/dash.php';
        return;
      }

      statusEl.textContent = dados.message || 'Falha ao autenticar.';
      statusEl.style.color = 'var(--err)';
    } catch (erro) {
      statusEl.textContent = 'Não foi possível comunicar com o servidor.';
      statusEl.style.color = 'var(--err)';
    } finally {
      submitBtn.disabled = false;
    }
  });
});