/* ITAFLIX — comportamento global do site */
(function () {
  'use strict';
  const { qs, qsa, esc } = IT;
  const base = IT.cfg.base || '';

  // Navbar: fundo ao rolar
  const nav = qs('#navbar');
  const onScroll = () => nav && nav.classList.toggle('scrolled', window.scrollY > 30);
  onScroll();
  window.addEventListener('scroll', onScroll, { passive: true });

  // Menu mobile
  const toggle = qs('#navToggle'), menu = qs('#navMenu');
  if (toggle && menu) {
    toggle.addEventListener('click', () => {
      const open = menu.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open);
      document.body.style.overflow = open ? 'hidden' : '';
    });
  }

  // Dropdowns
  qsa('.nav-dropdown').forEach(dd => {
    const btn = qs('button', dd);
    btn.addEventListener('click', e => {
      e.stopPropagation();
      qsa('.nav-dropdown.open').forEach(o => o !== dd && o.classList.remove('open'));
      const open = dd.classList.toggle('open');
      btn.setAttribute('aria-expanded', open);
    });
    dd.addEventListener('mouseenter', () => { if (matchMedia('(hover:hover) and (min-width:901px)').matches) { dd.classList.add('open'); } });
    dd.addEventListener('mouseleave', () => { if (matchMedia('(hover:hover) and (min-width:901px)').matches) { dd.classList.remove('open'); } });
  });
  document.addEventListener('click', () => qsa('.nav-dropdown.open').forEach(o => o.classList.remove('open')));
  document.addEventListener('keydown', e => { if (e.key === 'Escape') qsa('.nav-dropdown.open').forEach(o => o.classList.remove('open')); });

  // Busca com autocomplete (debounce)
  const box = qs('#searchBox'), input = qs('#searchInput'), sug = qs('#searchSuggest');
  if (box && input) {
    const open = () => { box.classList.add('open'); input.focus(); };
    qs('#searchToggle').addEventListener('click', () => {
      if (!box.classList.contains('open')) open();
      else if (input.value.trim()) box.submit();
      else box.classList.remove('open');
    });
    let ctrl, sel = -1;
    const render = data => {
      if (!data.items.length) { sug.innerHTML = '<div class="suggest-empty">Nenhum resultado</div>'; sug.hidden = false; return; }
      sug.innerHTML = data.items.map(i =>
        '<a class="suggest-item" role="option" href="' + esc(i.url) + '"><img src="' + esc(i.poster) + '" alt="" loading="lazy"><span><strong>' + esc(i.title) + '</strong><small>' +
        esc(i.kind === 'series' ? 'Série' : 'Filme') + (i.year ? ' · ' + i.year : '') + ' · ' + esc(i.age) + '</small></span></a>').join('') +
        '<a class="suggest-all" href="' + esc(data.all) + '">Ver todos os resultados</a>';
      sug.hidden = false; sel = -1;
    };
    const search = IT.debounce(async () => {
      const q = input.value.trim();
      if (q.length < 2) { sug.hidden = true; return; }
      if (ctrl) ctrl.abort();
      ctrl = new AbortController();
      try {
        const r = await fetch(base + '/api/search.php?q=' + encodeURIComponent(q), { signal: ctrl.signal, credentials: 'same-origin' });
        render(await r.json());
      } catch (e) { /* cancelado */ }
    }, 250);
    input.addEventListener('input', search);
    input.addEventListener('keydown', e => {
      const items = qsa('.suggest-item', sug);
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        if (!items.length) return;
        e.preventDefault();
        sel = (sel + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        items.forEach((it, i) => it.classList.toggle('sel', i === sel));
      } else if (e.key === 'Enter' && sel >= 0) { e.preventDefault(); items[sel].click(); }
      else if (e.key === 'Escape') { sug.hidden = true; box.classList.remove('open'); }
    });
    document.addEventListener('click', e => { if (!box.contains(e.target)) { sug.hidden = true; if (!input.value) box.classList.remove('open'); } });
    document.addEventListener('keydown', e => {
      if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) { e.preventDefault(); open(); }
    });
  }

  // Minha Lista (botões .fav-btn)
  document.addEventListener('click', async e => {
    const b = e.target.closest('.fav-btn');
    if (!b) return;
    e.preventDefault();
    if (!IT.cfg.loggedIn) { location.href = base + '/login.php?next=' + encodeURIComponent(location.pathname + location.search); return; }
    if (b.dataset.busy) return;
    b.dataset.busy = '1';
    try {
      const r = await IT.api(base + '/api/favorites.php', { body: { video_id: Number(b.dataset.fav) } });
      qsa('.fav-btn[data-fav="' + b.dataset.fav + '"]').forEach(x => {
        x.classList.toggle('active', r.active);
        x.setAttribute('aria-pressed', r.active);
        const use = x.querySelector('use');
        if (use) use.setAttribute('href', use.getAttribute('href').replace(/#.*/, r.active ? '#check' : '#plus'));
      });
      IT.toast(r.message, 'success', 2200);
    } catch (err) {
      IT.toast(err.message, 'error');
    } finally { delete b.dataset.busy; }
  });

  // Carrosséis: setas
  qsa('.carousel').forEach(c => {
    const track = qs('.track', c), prev = qs('.prev', c), next = qs('.next', c);
    const upd = () => {
      prev.disabled = track.scrollLeft < 8;
      next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 8;
    };
    prev.addEventListener('click', () => track.scrollBy({ left: -track.clientWidth * 0.85, behavior: 'smooth' }));
    next.addEventListener('click', () => track.scrollBy({ left: track.clientWidth * 0.85, behavior: 'smooth' }));
    track.addEventListener('scroll', upd, { passive: true });
    window.addEventListener('resize', upd);
    upd();
  });

  // Selects com envio automático
  qsa('select[data-autosubmit]').forEach(s => s.addEventListener('change', () => s.form.submit()));

  // PWA
  if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    window.addEventListener('load', () => navigator.serviceWorker.register(base + '/sw.js', { scope: base + '/' }).catch(() => { }));
  }
})();
