/* ==========================================================
   PRISMA - Comportamento do layout (menu em árvore e filtro)
   Local: /prisma/js/dash.js
   ========================================================== */

document.addEventListener('DOMContentLoaded', function () {
  const menu       = document.getElementById('menu');
  const menuFilter = document.getElementById('menuFilter');
  if (!menu || !menuFilter) return;

  // Abre os ramos que contêm o item ativo
  const ativo = menu.querySelector('a.menu-item.is-active');
  if (ativo) {
    let el = ativo.parentElement;
    while (el && el !== menu) {
      if (el.classList.contains('menu-branch')) el.classList.add('menu-open');
      el = el.parentElement;
    }
  }

  // Cliques: itens com submenu abrem/fecham (sanfona); folhas navegam normalmente
  menu.addEventListener('click', function (e) {
    const pai = e.target.closest('.menu-parent');
    if (pai) {
      e.preventDefault();
      const ramo = pai.parentElement;
      ramo.parentElement.querySelectorAll(':scope > .menu-branch').forEach(function (r) {
        if (r !== ramo) r.classList.remove('menu-open');
      });
      ramo.classList.toggle('menu-open');
      return;
    }

    const folha = e.target.closest('a.menu-item');
    if (folha) {
      menu.querySelectorAll('.menu-item.is-active').forEach(function (i) {
        i.classList.remove('is-active');
      });
      folha.classList.add('is-active');
    }
  });

  // Filtro do menu: mostra folhas que combinam e ramos que contêm algo visível
  menuFilter.addEventListener('input', aplicarFiltro);

  function aplicarFiltro() {
    const termo = menuFilter.value.trim().toLowerCase();

    // 1) Folhas
    menu.querySelectorAll('a.menu-item').forEach(function (a) {
      a.classList.toggle('is-hidden', !(a.dataset.label || '').includes(termo));
    });

    // 2) Ramos, do mais profundo para o mais raso
    const ramos = Array.from(menu.querySelectorAll('.menu-branch')).reverse();
    ramos.forEach(function (ramo) {
      const pai   = ramo.querySelector(':scope > .menu-parent');
      const sub   = ramo.querySelector(':scope > .menu-sub');
      const filhoVisivel = Array.from(sub.children).some(function (el) {
        return !el.classList.contains('is-hidden');
      });
      const mostra = !termo || (pai.dataset.label || '').includes(termo) || filhoVisivel;

      ramo.classList.toggle('is-hidden', !mostra);
      if (termo && mostra) ramo.classList.add('menu-open');
    });
  }
});