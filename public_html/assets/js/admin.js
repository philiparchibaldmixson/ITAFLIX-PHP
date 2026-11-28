/* ITAFLIX Admin: shell (sidebar, seleção em massa, arrastar e soltar) */
(function () {
  'use strict';
  const { qs, qsa } = IT;

  // Sidebar
  const sb = qs('#sidebar'), overlay = qs('#sidebarOverlay'), toggle = qs('#sidebarToggle');
  const isMobile = () => window.matchMedia('(max-width: 900px)').matches;
  if (toggle) toggle.addEventListener('click', () => {
    if (isMobile()) {
      sb.classList.toggle('open');
      overlay.classList.toggle('show', sb.classList.contains('open'));
    } else {
      const c = document.documentElement.classList.toggle('sb-collapsed');
      try { localStorage.setItem('itaflix-admin-collapsed', c ? '1' : '0'); } catch (e) { /* ignora */ }
    }
  });
  if (overlay) overlay.addEventListener('click', () => { sb.classList.remove('open'); overlay.classList.remove('show'); });

  // Ações em massa: <form data-bulk> com .bulk-all e .bulk-check; barra .bulk-bar com [data-count]
  qsa('form[data-bulk]').forEach(form => {
    const all = qs('.bulk-all', form), bar = qs('.bulk-bar', form), count = qs('[data-count]', form);
    const update = () => {
      const n = qsa('.bulk-check:checked', form).length;
      if (bar) bar.classList.toggle('show', n > 0);
      if (count) count.textContent = n;
      if (all) all.checked = n > 0 && n === qsa('.bulk-check', form).length;
    };
    if (all) all.addEventListener('change', () => { qsa('.bulk-check', form).forEach(c => (c.checked = all.checked)); update(); });
    form.addEventListener('change', e => { if (e.target.classList.contains('bulk-check')) update(); });
    update();
  });

  // Lista ordenável por arrastar e soltar.
  // <ul class="sortable-list" data-reorder="TIPO" data-parent="ID"> com <li class="sortable-item" data-id="..."> e .drag-handle
  qsa('.sortable-list[data-reorder]').forEach(list => {
    let dragged = null;
    const save = async () => {
      const ids = qsa('.sortable-item', list).map(li => Number(li.dataset.id));
      try {
        await IT.api(IT.cfg.base + '/api/admin-reorder.php', { body: { type: list.dataset.reorder, parent: Number(list.dataset.parent || 0), ids } });
        IT.toast('Ordem salva', 'success', 1800);
      } catch (err) { IT.toast(err.message, 'error'); }
    };
    list.addEventListener('dragstart', e => {
      const li = e.target.closest('.sortable-item');
      if (!li) return;
      dragged = li; li.classList.add('dragging');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', li.dataset.id);
    });
    list.addEventListener('dragover', e => {
      e.preventDefault();
      const over = e.target.closest('.sortable-item');
      qsa('.drag-over', list).forEach(x => x.classList.remove('drag-over'));
      if (over && over !== dragged) over.classList.add('drag-over');
    });
    list.addEventListener('drop', e => {
      e.preventDefault();
      const over = e.target.closest('.sortable-item');
      if (over && dragged && over !== dragged) {
        const items = qsa('.sortable-item', list);
        if (items.indexOf(dragged) < items.indexOf(over)) over.after(dragged); else over.before(dragged);
        save();
      }
    });
    list.addEventListener('dragend', () => {
      if (dragged) dragged.classList.remove('dragging');
      qsa('.drag-over', list).forEach(x => x.classList.remove('drag-over'));
      dragged = null;
    });
    qsa('.sortable-item', list).forEach(li => (li.draggable = true));
  });
})();
