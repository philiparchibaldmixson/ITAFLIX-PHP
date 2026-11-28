/* ITAFLIX — página do título: avaliação, comentários, denúncia, trailer, temporadas */
(function () {
  'use strict';
  const { qs, qsa, esc } = IT;
  const base = IT.cfg.base || '';

  // Temporadas
  const sel = qs('#seasonSelect');
  if (sel) sel.addEventListener('change', () => {
    qsa('.season-pane').forEach(p => (p.hidden = p.dataset.season !== sel.value));
  });

  // Trailer em modal
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-trailer-modal]');
    if (!b) return;
    const prev = document.activeElement;
    const back = document.createElement('div');
    back.className = 'modal-backdrop';
    back.innerHTML = '<div class="trailer-modal" role="dialog" aria-modal="true" aria-label="Trailer"><button class="icon-btn trailer-close" aria-label="Fechar"><svg class="icon"><use href="' + base + '/assets/img/icons.svg#x"/></svg></button></div>';
    const f = document.createElement('iframe');
    f.src = b.dataset.trailerModal + (b.dataset.trailerModal.includes('?') ? '&' : '?') + 'autoplay=1';
    f.allow = 'autoplay; encrypted-media; fullscreen'; f.allowFullscreen = true; f.title = 'Trailer';
    back.firstChild.appendChild(f);
    const close = () => { back.remove(); document.removeEventListener('keydown', onKey); prev && prev.focus(); };
    const onKey = ev => { if (ev.key === 'Escape') close(); };
    back.addEventListener('click', ev => { if (ev.target === back || ev.target.closest('.trailer-close')) close(); });
    document.addEventListener('keydown', onKey);
    document.body.appendChild(back);
    qs('.trailer-close', back).focus();
  });

  // Avaliação por estrelas
  const rb = qs('[data-rate-box]');
  if (rb) {
    const stars = qsa('.star', rb);
    const paint = n => stars.forEach((s, i) => { s.classList.toggle('on', i < n); s.setAttribute('aria-checked', i + 1 === n); });
    stars.forEach((s, i) => {
      s.addEventListener('mouseenter', () => stars.forEach((x, j) => x.classList.toggle('hover', j <= i)));
      s.addEventListener('mouseleave', () => stars.forEach(x => x.classList.remove('hover')));
      s.addEventListener('click', async () => {
        try {
          const r = await IT.api(base + '/api/rating.php', { body: { video_id: Number(rb.dataset.rateBox), stars: i + 1 } });
          paint(r.stars);
          IT.toast('Obrigado pela avaliação! Média: ' + r.avg.toFixed(1).replace('.', ',') + ' (' + r.count + ')', 'success');
        } catch (err) { IT.toast(err.message, 'error'); }
      });
    });
  }

  // Comentários
  const form = qs('#commentForm'), list = qs('#commentList'), wrap = qs('#comentarios');
  if (form && list) {
    form.addEventListener('submit', async e => {
      e.preventDefault();
      const ta = qs('textarea', form), btn = qs('button[type=submit]', form);
      const body = ta.value.trim();
      if (body.length < 2) { ta.classList.add('invalid'); return; }
      ta.classList.remove('invalid'); btn.disabled = true;
      try {
        const r = await IT.api(base + '/api/comments.php', { body: { action: 'create', video_id: Number(wrap.dataset.video), body } });
        const c = r.comment, av = qs('.avatar', form).cloneNode(true);
        const li = document.createElement('li');
        li.className = 'comment'; li.dataset.id = c.id;
        li.appendChild(av);
        const d = document.createElement('div');
        d.className = 'grow';
        d.innerHTML = '<div class="comment-head"><strong>' + esc(c.name) + '</strong><small class="muted">' + esc(c.when) + '</small></div><p></p>';
        qs('p', d).textContent = c.body;
        li.appendChild(d);
        list.prepend(li);
        const no = qs('#noComments'); if (no) no.remove();
        const cnt = qs('#commentCount'); if (cnt) cnt.textContent = '(' + qsa('.comment', list).length + ')';
        ta.value = '';
        IT.toast('Comentário publicado', 'success', 2000);
      } catch (err) { IT.toast(err.message, 'error'); }
      btn.disabled = false;
    });
  }

  // Denunciar comentário
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-report-comment]');
    if (!b) return;
    const prev = document.activeElement;
    const back = document.createElement('div');
    back.className = 'modal-backdrop';
    back.innerHTML = '<div class="modal report-modal" role="dialog" aria-modal="true" aria-labelledby="rpT"><h3 id="rpT">Denunciar comentário</h3>' +
      '<label class="label" for="rpReason">Motivo</label><select class="select" id="rpReason"><option>Ofensivo ou abusivo</option><option>Spam</option><option>Spoiler</option><option>Violação de direitos autorais</option><option>Outro</option></select>' +
      '<textarea class="textarea" id="rpDetails" rows="3" maxlength="1000" placeholder="Detalhes (opcional)"></textarea>' +
      '<div class="modal-actions"><button type="button" class="btn btn-ghost" data-x>Cancelar</button><button type="button" class="btn btn-danger" data-ok>Enviar denúncia</button></div></div>';
    const close = () => { back.remove(); prev && prev.focus(); };
    back.addEventListener('click', async ev => {
      if (ev.target === back || ev.target.closest('[data-x]')) return close();
      if (ev.target.closest('[data-ok]')) {
        try {
          const r = await IT.api(base + '/api/report.php', { body: { type: 'comment', target_id: Number(b.dataset.reportComment), reason: qs('#rpReason', back).value, details: qs('#rpDetails', back).value } });
          IT.toast(r.message, 'success');
        } catch (err) { IT.toast(err.message, 'error'); }
        close();
      }
    });
    document.body.appendChild(back);
    qs('#rpReason', back).focus();
  });
})();
