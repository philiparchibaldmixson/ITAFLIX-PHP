/* ITAFLIX Admin: complementos das listas ordenáveis (botões subir/descer e arrastar somente pela alça) */
(function () {
  'use strict';
  const { qsa } = IT;

  // Pré-visualização ao vivo do texto do banner: <input data-bind-to="title"> atualiza [data-bind="title"]
  qsa('[data-bind-to]').forEach(inp => {
    const target = document.querySelector('[data-bind="' + inp.dataset.bindTo + '"]');
    if (!target) return;
    const fallback = inp.dataset.bindTo === 'title' ? 'Título do banner' : '';
    inp.addEventListener('input', () => { target.textContent = inp.value.trim() || fallback; });
  });

  qsa('.sortable-list[data-reorder]').forEach(list => {
    // Botões de mover: alternativa acessível ao arrastar e soltar
    list.addEventListener('click', async e => {
      const btn = e.target.closest('[data-move]');
      if (!btn) return;
      const li = btn.closest('.sortable-item');
      const up = Number(btn.dataset.move) < 0;
      const sib = up ? li.previousElementSibling : li.nextElementSibling;
      if (!sib) return;
      if (up) sib.before(li); else sib.after(li);
      btn.focus();
      const ids = qsa(':scope > .sortable-item', list).map(x => Number(x.dataset.id));
      try {
        await IT.api(IT.cfg.base + '/api/admin-reorder.php', { body: { type: list.dataset.reorder, parent: Number(list.dataset.parent || 0), ids } });
        IT.toast('Ordem salva', 'success', 1800);
      } catch (err) { IT.toast(err.message, 'error'); }
    });

    // Itens com campos de texto só arrastam pela alça (evita conflito com seleção de texto)
    if (list.hasAttribute('data-handle-only')) {
      qsa(':scope > .sortable-item', list).forEach(li => {
        li.draggable = false;
        const handle = li.querySelector('.drag-handle');
        if (!handle) return;
        handle.style.touchAction = 'none';
        handle.addEventListener('mousedown', () => { li.draggable = true; });
        li.addEventListener('dragend', () => { li.draggable = false; });
        document.addEventListener('mouseup', () => { if (!li.classList.contains('dragging')) li.draggable = false; });
      });
    }
  });
})();
