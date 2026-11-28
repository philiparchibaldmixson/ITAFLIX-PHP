/* ITAFLIX core: utilitários compartilhados (site + admin) */
(function () {
  'use strict';
  const cfg = window.ITAFLIX || {};

  const IT = {
    cfg,
    qs: (s, r = document) => r.querySelector(s),
    qsa: (s, r = document) => Array.from(r.querySelectorAll(s)),
    esc(s) {
      return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },
    debounce(fn, ms = 250) {
      let t;
      return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); };
    },
    async api(url, opts = {}) {
      const o = { method: opts.method || 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-Token': cfg.csrf || '' }, credentials: 'same-origin' };
      if (opts.body instanceof FormData) o.body = opts.body;
      else if (opts.body !== undefined) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(opts.body); }
      if (opts.signal) o.signal = opts.signal;
      if (opts.keepalive) o.keepalive = true;
      const res = await fetch(url, o);
      let data = null;
      try { data = await res.json(); } catch (e) { /* resposta sem JSON */ }
      if (!res.ok || !data || data.ok === false) {
        const err = new Error((data && data.error) || 'Falha na requisição (' + res.status + ')');
        err.status = res.status;
        throw err;
      }
      return data;
    },
    toast(msg, type = 'info', ms = 3800) {
      const wrap = IT.qs('#toasts');
      if (!wrap) return;
      const t = document.createElement('div');
      t.className = 'toast ' + type;
      t.setAttribute('role', type === 'error' ? 'alert' : 'status');
      t.textContent = msg;
      wrap.appendChild(t);
      setTimeout(() => { t.classList.add('out'); setTimeout(() => t.remove(), 320); }, ms);
    },
    confirm(message, { title = 'Confirmar ação', ok = 'Confirmar', cancel = 'Cancelar', danger = true } = {}) {
      return new Promise(resolve => {
        const prev = document.activeElement;
        const back = document.createElement('div');
        back.className = 'modal-backdrop';
        back.innerHTML = '<div class="modal" role="alertdialog" aria-modal="true" aria-labelledby="mdTitle"><h3 id="mdTitle"></h3><p class="muted"></p><div class="modal-actions"><button type="button" class="btn btn-ghost" data-r="0"></button><button type="button" class="btn ' + (danger ? 'btn-danger' : 'btn-primary') + '" data-r="1"></button></div></div>';
        back.querySelector('h3').textContent = title;
        back.querySelector('p').textContent = message;
        back.querySelector('[data-r="0"]').textContent = cancel;
        const okBtn = back.querySelector('[data-r="1"]');
        okBtn.textContent = ok;
        const close = r => { back.remove(); document.removeEventListener('keydown', onKey); if (prev && prev.focus) prev.focus(); resolve(r); };
        const onKey = e => { if (e.key === 'Escape') close(false); };
        back.addEventListener('click', e => {
          if (e.target === back) close(false);
          const b = e.target.closest('[data-r]');
          if (b) close(b.dataset.r === '1');
        });
        document.addEventListener('keydown', onKey);
        document.body.appendChild(back);
        okBtn.focus();
      });
    },
    fmtTime(s) {
      s = Math.max(0, Math.floor(s || 0));
      const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
      return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(sec).padStart(2, '0');
    },
    fmtBytes(b) {
      const u = ['B', 'KB', 'MB', 'GB']; let i = 0;
      while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; }
      return b.toFixed(i ? 1 : 0) + ' ' + u[i];
    },
  };
  window.IT = IT;

  // Tema claro/escuro
  const themeBtn = IT.qs('#themeToggle');
  if (themeBtn) themeBtn.addEventListener('click', () => {
    const next = document.documentElement.dataset.theme === 'light' ? 'dark' : 'light';
    document.documentElement.dataset.theme = next;
    try { localStorage.setItem('itaflix-theme', next); } catch (e) { /* ignora */ }
  });

  // Confirmação em formulários e links: data-confirm="mensagem"
  document.addEventListener('submit', async e => {
    const f = e.target;
    const btn = e.submitter && e.submitter.dataset.confirm ? e.submitter : (f.dataset.confirm ? f : null);
    if (!btn || f.dataset.confirmed) return;
    e.preventDefault();
    const ok = await IT.confirm(btn.dataset.confirm, { ok: btn.dataset.confirmOk || 'Confirmar' });
    if (ok) {
      f.dataset.confirmed = '1';
      if (e.submitter && e.submitter.name) {
        const h = document.createElement('input');
        h.type = 'hidden'; h.name = e.submitter.name; h.value = e.submitter.value; f.appendChild(h);
      }
      f.submit();
    }
  });
  document.addEventListener('click', async e => {
    const a = e.target.closest('a[data-confirm]');
    if (!a) return;
    e.preventDefault();
    if (await IT.confirm(a.dataset.confirm)) location.href = a.href;
  });

  // Mostrar/ocultar senha
  document.addEventListener('click', e => {
    const b = e.target.closest('.pw-toggle');
    if (!b) return;
    const input = b.parentElement.querySelector('input');
    input.type = input.type === 'password' ? 'text' : 'password';
    b.setAttribute('aria-label', input.type === 'password' ? 'Mostrar senha' : 'Ocultar senha');
  });

  // Evita duplo envio
  document.addEventListener('submit', e => {
    if (e.defaultPrevented) return;
    const b = e.target.querySelector('button[type=submit].btn-primary');
    if (b && !e.target.hasAttribute('data-no-lock')) setTimeout(() => b.classList.add('is-loading'), 0);
  });
  window.addEventListener('pageshow', () => IT.qsa('.is-loading').forEach(b => b.classList.remove('is-loading')));
})();
