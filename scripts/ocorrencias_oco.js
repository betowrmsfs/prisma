/* ==========================================================
   PRISMA - Gerenciamento de Ocorrências
   Local: /prisma/scripts/ocorrencias_oco.js
   ========================================================== */
(function () {
  var inputBusca = document.getElementById('pesquisaAlunoInput');
  var container  = document.getElementById('listaAlunosContainer');
  if (!inputBusca || !container) return;

  inputBusca.addEventListener('input', function () {
    var termo = (inputBusca.value || '').trim().toLowerCase();
    container.style.display = termo === '' ? 'none' : '';
    var itens = container.querySelectorAll('.oco-aluno-item');
    itens.forEach(function (item) {
      var buscaItem = (item.getAttribute('data-busca') || '').toLowerCase();
      item.style.display = (termo === '' || buscaItem.indexOf(termo) !== -1) ? '' : 'none';
    });
  });
})();