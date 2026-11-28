/* ITAFLIX — player customizado (HTML5 + hls.js) */
(function () {
  'use strict';
  const root = document.getElementById('player');
  if (!root) return;
  const cfg = JSON.parse(root.dataset.config);
  const base = IT.cfg.base || '';
  const $ = id => document.getElementById(id);
  const v = $('video'), seek = $('seek'), played = $('seekPlayed'), buffer = $('seekBuffer'), thumb = $('seekThumb'), tip = $('seekTip');
  const timeEl = $('time'), spinner = $('spinner'), errBox = $('playerError'), flashEl = $('flash');
  const volEl = $('vol');
  let hls = null, idleTimer = null, lastSave = 0, dragging = false, nextTimer = null, nextDismissed = false, resumed = false;

  const fmt = IT.fmtTime;
  const dur = () => (isFinite(v.duration) ? v.duration : 0);

  // ---------- Fonte ----------
  function showError(msg) { errBox.textContent = msg; errBox.hidden = false; spinner.hidden = true; }
  function initSource() {
    if (cfg.mode === 'hls') {
      if (window.Hls && Hls.isSupported()) {
        hls = new Hls({ maxBufferLength: 40, enableWorker: true });
        hls.loadSource(cfg.src);
        hls.attachMedia(v);
        hls.on(Hls.Events.MANIFEST_PARSED, () => buildQuality());
        hls.on(Hls.Events.ERROR, (e, d) => {
          if (!d.fatal) return;
          if (d.type === Hls.ErrorTypes.NETWORK_ERROR) hls.startLoad();
          else if (d.type === Hls.ErrorTypes.MEDIA_ERROR) hls.recoverMediaError();
          else showError('Não foi possível carregar o vídeo.');
        });
      } else if (v.canPlayType('application/vnd.apple.mpegurl')) {
        v.src = cfg.src;
      } else showError('Seu navegador não suporta este formato de vídeo.');
    } else {
      v.src = cfg.src;
    }
    (cfg.subs || []).forEach((s, i) => {
      const t = document.createElement('track');
      t.kind = 'subtitles'; t.label = s.label; t.srclang = (s.lang || 'pt').slice(0, 2); t.src = s.src;
      v.appendChild(t);
      t.addEventListener('load', () => { if (v.textTracks[i]) v.textTracks[i].mode = v.textTracks[i].mode === 'showing' ? 'showing' : 'disabled'; });
    });
    buildSubs();
    buildSpeed();
    try { v.volume = parseFloat(localStorage.getItem('itaflix-vol') ?? '1'); v.muted = localStorage.getItem('itaflix-muted') === '1'; } catch (e) { /* ignora */ }
    volEl.value = v.muted ? 0 : v.volume;
    root.classList.toggle('muted', v.muted || v.volume === 0);
  }

  // ---------- Reprodução ----------
  function toggle() { v.paused ? v.play().catch(() => { }) : v.pause(); }
  function flash(txt) { flashEl.textContent = txt; flashEl.classList.remove('show'); void flashEl.offsetWidth; flashEl.classList.add('show'); }
  function skip(s) { v.currentTime = Math.min(Math.max(0, v.currentTime + s), dur() || v.currentTime + s); flash((s > 0 ? '+' : '') + s + 's'); }
  function setVol(x) {
    v.volume = Math.min(1, Math.max(0, x)); v.muted = v.volume === 0;
    volEl.value = v.volume; flash(Math.round(v.volume * 100) + '%');
  }

  v.addEventListener('loadedmetadata', () => {
    if (!resumed) {
      resumed = true;
      if (cfg.start > 0 && cfg.start < dur() - 10) { v.currentTime = cfg.start; flash('Retomando em ' + fmt(cfg.start)); }
    }
    update();
  });
  v.addEventListener('play', () => { root.classList.add('playing'); resetIdle(); });
  v.addEventListener('pause', () => { root.classList.remove('playing'); root.classList.remove('idle'); save(true); });
  v.addEventListener('waiting', () => { spinner.hidden = false; });
  ['playing', 'canplay', 'seeked'].forEach(ev => v.addEventListener(ev, () => { spinner.hidden = true; }));
  v.addEventListener('error', () => { if (cfg.mode !== 'hls') showError('Não foi possível reproduzir este vídeo. Verifique sua conexão ou tente novamente mais tarde.'); });
  v.addEventListener('timeupdate', () => { update(); introCheck(); if (Date.now() - lastSave > 10000) save(); });
  v.addEventListener('progress', updateBuffer);
  v.addEventListener('volumechange', () => {
    root.classList.toggle('muted', v.muted || v.volume === 0);
    volEl.value = v.muted ? 0 : v.volume;
    try { localStorage.setItem('itaflix-vol', v.volume); localStorage.setItem('itaflix-muted', v.muted ? '1' : '0'); } catch (e) { /* ignora */ }
  });
  v.addEventListener('ratechange', () => { $('btnSpeed').textContent = v.playbackRate + 'x'; });
  v.addEventListener('ended', () => {
    save(true, true);
    if (cfg.next) startNext(); else root.classList.remove('playing');
  });

  function update() {
    const d = dur(), t = v.currentTime;
    const pct = d ? (t / d) * 100 : 0;
    played.style.width = pct + '%';
    thumb.style.left = pct + '%';
    seek.setAttribute('aria-valuenow', Math.round(pct));
    seek.setAttribute('aria-valuetext', fmt(t) + ' de ' + fmt(d));
    timeEl.textContent = fmt(t) + ' / ' + fmt(d);
  }
  function updateBuffer() {
    const d = dur();
    if (!d || !v.buffered.length) return;
    buffer.style.width = (v.buffered.end(v.buffered.length - 1) / d) * 100 + '%';
  }

  // ---------- Barra de progresso ----------
  function ratioFromEvent(e) {
    const r = seek.getBoundingClientRect();
    return Math.min(1, Math.max(0, (e.clientX - r.left) / r.width));
  }
  seek.addEventListener('pointerdown', e => {
    dragging = true; seek.classList.add('drag'); seek.setPointerCapture(e.pointerId);
    const r = ratioFromEvent(e); played.style.width = r * 100 + '%'; thumb.style.left = r * 100 + '%';
  });
  seek.addEventListener('pointermove', e => {
    const r = ratioFromEvent(e);
    tip.hidden = false; tip.style.left = r * 100 + '%'; tip.textContent = fmt(r * dur());
    if (dragging) { played.style.width = r * 100 + '%'; thumb.style.left = r * 100 + '%'; }
  });
  seek.addEventListener('pointerup', e => {
    if (!dragging) return;
    dragging = false; seek.classList.remove('drag');
    if (dur()) v.currentTime = ratioFromEvent(e) * dur();
  });
  seek.addEventListener('pointerleave', () => { tip.hidden = true; });
  seek.addEventListener('keydown', e => {
    if (e.key === 'ArrowLeft') { e.preventDefault(); e.stopPropagation(); skip(-5); }
    if (e.key === 'ArrowRight') { e.preventDefault(); e.stopPropagation(); skip(5); }
  });

  // ---------- Menus ----------
  function closeMenus(except) {
    document.querySelectorAll('.menu').forEach(m => { if (m !== except) m.hidden = true; });
  }
  function bindMenu(btnId, menuId) {
    const b = $(btnId), m = $(menuId);
    b.addEventListener('click', e => { e.stopPropagation(); const open = m.hidden; closeMenus(m); m.hidden = !open; });
    return m;
  }
  document.addEventListener('click', () => closeMenus());
  function fillMenu(m, items, current, onPick) {
    m.innerHTML = '';
    items.forEach(it => {
      const b = document.createElement('button');
      b.type = 'button'; b.textContent = it.label;
      if (it.value === current) b.className = 'sel';
      b.addEventListener('click', e => { e.stopPropagation(); onPick(it.value); closeMenus(); fillMenu(m, items, it.value, onPick); });
      m.appendChild(b);
    });
  }
  const speedMenu = bindMenu('btnSpeed', 'menuSpeed');
  function buildSpeed() {
    fillMenu(speedMenu, [0.5, 0.75, 1, 1.25, 1.5, 2].map(x => ({ label: x === 1 ? 'Normal' : x + 'x', value: x })), 1, x => { v.playbackRate = x; });
  }
  const subsMenu = bindMenu('btnSubs', 'menuSubs');
  function buildSubs() {
    if (!(cfg.subs || []).length) return;
    const items = [{ label: 'Desativadas', value: -1 }].concat(cfg.subs.map((s, i) => ({ label: s.label, value: i })));
    const pick = val => { Array.from(v.textTracks).forEach((t, i) => { t.mode = i === val ? 'showing' : 'disabled'; }); try { localStorage.setItem('itaflix-sub', val); } catch (e) { /* ignora */ } };
    let saved = -1; try { saved = parseInt(localStorage.getItem('itaflix-sub') ?? '-1', 10); } catch (e) { /* ignora */ }
    if (saved >= cfg.subs.length) saved = -1;
    setTimeout(() => pick(saved), 300);
    fillMenu(subsMenu, items, saved, pick);
    window.__toggleSubs = () => {
      const tracks = Array.from(v.textTracks), on = tracks.findIndex(t => t.mode === 'showing');
      const nv = on >= 0 ? -1 : 0; pick(nv); fillMenu(subsMenu, items, nv, pick); flash(nv < 0 ? 'Legendas desativadas' : 'Legendas ativadas');
    };
  }
  const qMenu = bindMenu('btnQuality', 'menuQuality');
  function buildQuality() {
    if (!hls || !hls.levels || hls.levels.length < 2) return;
    $('menuQualityWrap').hidden = false;
    const items = [{ label: 'Automática', value: -1 }].concat(hls.levels.map((l, i) => ({ label: (l.height ? l.height + 'p' : Math.round(l.bitrate / 1000) + ' kbps'), value: i })).reverse());
    fillMenu(qMenu, items, -1, val => { hls.currentLevel = val; });
  }

  // ---------- Botões ----------
  $('btnPlay').addEventListener('click', toggle);
  $('bigPlay').addEventListener('click', toggle);
  $('btnBack10').addEventListener('click', () => skip(-10));
  $('btnFwd10').addEventListener('click', () => skip(10));
  $('btnMute').addEventListener('click', () => { v.muted = !v.muted; if (!v.muted && v.volume === 0) v.volume = 0.5; });
  volEl.addEventListener('input', () => { v.volume = parseFloat(volEl.value); v.muted = v.volume === 0; });
  const pip = $('btnPip');
  if (!document.pictureInPictureEnabled) pip.hidden = true;
  pip.addEventListener('click', async () => {
    try { document.pictureInPictureElement ? await document.exitPictureInPicture() : await v.requestPictureInPicture(); } catch (e) { /* ignora */ }
  });
  function fullscreen() {
    if (document.fullscreenElement) return document.exitFullscreen();
    if (root.requestFullscreen) root.requestFullscreen().catch(() => { });
    else if (v.webkitEnterFullscreen) v.webkitEnterFullscreen();
  }
  $('btnFull').addEventListener('click', fullscreen);
  v.addEventListener('click', () => { if (!matchMedia('(pointer: coarse)').matches) toggle(); });
  v.addEventListener('dblclick', e => { e.preventDefault(); fullscreen(); });
  if ($('btnNext')) $('btnNext').addEventListener('click', () => { save(true, true); location.href = cfg.next; });

  // Toque: duplo toque nas laterais pula 10s; toque simples mostra/oculta controles
  let lastTap = 0;
  v.addEventListener('touchend', e => {
    const now = Date.now(), r = root.getBoundingClientRect(), x = e.changedTouches[0].clientX - r.left;
    if (now - lastTap < 320) {
      e.preventDefault();
      if (x < r.width * 0.35) skip(-10); else if (x > r.width * 0.65) skip(10); else toggle();
    } else if (root.classList.contains('idle')) root.classList.remove('idle');
    else if (root.classList.contains('playing')) root.classList.add('idle');
    lastTap = now;
  });

  // ---------- Controles automáticos ----------
  function resetIdle() {
    root.classList.remove('idle');
    clearTimeout(idleTimer);
    idleTimer = setTimeout(() => { if (!v.paused && !document.querySelector('.menu:not([hidden])')) root.classList.add('idle'); }, 3000);
  }
  ['mousemove', 'keydown', 'pointerdown'].forEach(ev => root.addEventListener(ev, resetIdle));

  // ---------- Atalhos ----------
  document.addEventListener('keydown', e => {
    if (/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName) && document.activeElement !== volEl) return;
    if (e.ctrlKey || e.metaKey || e.altKey) return;
    const k = e.key;
    if (k === ' ' || k === 'k' || k === 'K') { if (document.activeElement.tagName === 'BUTTON') return; e.preventDefault(); toggle(); }
    else if (k === 'ArrowLeft' || k === 'j') { e.preventDefault(); skip(-10); }
    else if (k === 'ArrowRight' || k === 'l') { e.preventDefault(); skip(10); }
    else if (k === 'ArrowUp') { e.preventDefault(); setVol(v.volume + 0.1); }
    else if (k === 'ArrowDown') { e.preventDefault(); setVol(v.volume - 0.1); }
    else if (k === 'f' || k === 'F') { e.preventDefault(); fullscreen(); }
    else if (k === 'm' || k === 'M') { e.preventDefault(); v.muted = !v.muted; flash(v.muted ? 'Mudo' : 'Som ativado'); }
    else if ((k === 'c' || k === 'C') && window.__toggleSubs) { e.preventDefault(); window.__toggleSubs(); }
    else if (/^[0-9]$/.test(k) && dur()) { v.currentTime = dur() * (Number(k) / 10); }
    resetIdle();
  });

  // ---------- Pular abertura ----------
  const skipBtn = $('skipIntro');
  function introCheck() {
    if (cfg.introStart == null || cfg.introEnd == null) return;
    const t = v.currentTime, inIntro = t >= cfg.introStart && t < cfg.introEnd - 1;
    skipBtn.hidden = !inIntro;
  }
  skipBtn.addEventListener('click', () => { v.currentTime = cfg.introEnd; skipBtn.hidden = true; });

  // ---------- Próximo episódio ----------
  function startNext() {
    if (nextDismissed || !cfg.next) return;
    const box = $('nextEp'); let n = 8;
    $('nextEpTitle').textContent = cfg.nextTitle || 'Próximo episódio';
    box.hidden = false;
    const tick = () => { $('nextCount').textContent = '(' + n + ')'; if (n-- <= 0) { location.href = cfg.next; return; } nextTimer = setTimeout(tick, 1000); };
    tick();
  }
  $('nextNow').addEventListener('click', () => { location.href = cfg.next; });
  $('nextCancel').addEventListener('click', () => { clearTimeout(nextTimer); nextDismissed = true; $('nextEp').hidden = true; });

  // ---------- Salvar progresso (a cada 10 s, ao pausar, sair ou terminar) ----------
  function save(force, completed) {
    const t = Math.floor(v.currentTime), d = Math.floor(dur());
    if (!force && Date.now() - lastSave < 9000) return;
    if (t < 3 && !completed) return;
    lastSave = Date.now();
    IT.api(base + '/api/progress.php', { body: { video_id: cfg.videoId, episode_id: cfg.episodeId, position: t, duration: d, completed: !!completed }, keepalive: true }).catch(() => { });
  }
  document.addEventListener('visibilitychange', () => { if (document.hidden) save(true); });
  window.addEventListener('pagehide', () => save(true));

  initSource();
  update();
})();
