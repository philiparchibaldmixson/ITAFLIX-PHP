/* ITAFLIX Admin: formulários de vídeo/episódio (abas de fonte, uploader, prévia de imagens, slug, campos por tipo/status) */
(function () {
  'use strict';
  const { qs, qsa } = IT;

  // Abas de fonte do vídeo + upload em partes
  qsa('[data-source-box]').forEach(box => {
    const typeInput = qs('[data-source-type]', box);
    const tabs = qsa('.source-tabs [data-tab]', box);
    const panes = qsa('.source-pane', box);
    const select = name => {
      typeInput.value = name;
      tabs.forEach(t => {
        const on = t.dataset.tab === name;
        t.classList.toggle('active', on);
        t.setAttribute('aria-selected', on ? 'true' : 'false');
        t.tabIndex = on ? 0 : -1;
      });
      panes.forEach(p => p.classList.toggle('active', p.dataset.pane === name));
    };
    tabs.forEach((t, i) => {
      t.addEventListener('click', () => select(t.dataset.tab));
      t.addEventListener('keydown', e => {
        if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
        const n = tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
        n.focus(); select(n.dataset.tab);
      });
    });
    select(typeInput.value || 'file');
    const up = qs('[data-uploader]', box);
    if (up && window.ItaUploader) ItaUploader.mount(up, { input: qs('[data-uploader-value]', up) });
  });

  // Prévia de imagens
  qsa('input[type=file][data-preview]').forEach(inp => {
    const img = qs(inp.dataset.preview);
    if (!img) return;
    let url = null;
    inp.addEventListener('change', () => {
      if (url) { URL.revokeObjectURL(url); url = null; }
      const f = inp.files[0];
      if (f && /^image\//.test(f.type)) { url = URL.createObjectURL(f); img.src = url; }
      else img.src = img.dataset.default || img.src;
    });
  });

  // Slug automático a partir do título (enquanto o slug não for editado à mão)
  const slugify = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 120);
  qsa('[data-slug]').forEach(slugInput => {
    const form = slugInput.closest('form');
    const src = qs('[data-slug-source]', form);
    if (!src) return;
    src.addEventListener('input', () => { if (slugInput.dataset.auto === '1') slugInput.value = slugify(src.value); });
    slugInput.addEventListener('input', () => { slugInput.dataset.auto = slugInput.value.trim() === '' ? '1' : '0'; });
  });

  // Campos por tipo (filme/série) e por status (agendado)
  qsa('form[data-video-form]').forEach(form => {
    const kinds = qsa('[data-kind]', form);
    const kindNow = () => {
      const checked = kinds.find(k => k.type === 'radio' && k.checked);
      return checked ? checked.value : (kinds[0] ? kinds[0].value : 'movie');
    };
    const status = qs('[data-status]', form);
    const apply = () => {
      const k = kindNow();
      qsa('[data-only-kind]', form).forEach(n => { n.hidden = n.dataset.onlyKind !== k; });
      if (status) qsa('[data-show-status]', form).forEach(n => { n.hidden = n.dataset.showStatus !== status.value; });
    };
    kinds.forEach(k => k.addEventListener('change', apply));
    if (status) status.addEventListener('change', apply);
    apply();
  });
})();
