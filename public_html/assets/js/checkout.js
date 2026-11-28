/* ITAFLIX — checkout PIX: copiar código e acompanhar o pagamento */
(function () {
  'use strict';
  const { qs } = IT;
  const base = IT.cfg.base || '';

  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-copy]');
    if (!b) return;
    const el = qs(b.dataset.copy);
    try {
      await navigator.clipboard.writeText(el.value);
    } catch (err) {
      el.select(); document.execCommand('copy');
    }
    IT.toast('Código copiado! Cole no app do seu banco.', 'success');
  });

  const box = qs('#orderBox');
  if (!box || box.dataset.status !== 'pending') return;
  const id = box.dataset.order;
  let tries = 0;
  const poll = async () => {
    if (document.hidden && tries > 0) return setTimeout(poll, 6000);
    tries++;
    try {
      const r = await fetch(base + '/api/payment-status.php?id=' + id, { credentials: 'same-origin' });
      const d = await r.json();
      if (d.ok && d.status !== 'pending') { location.reload(); return; }
    } catch (e) { /* tenta de novo */ }
    if (tries < 400) setTimeout(poll, box.querySelector('.status-wait') ? 4000 : 15000);
  };
  setTimeout(poll, 4000);
})();
