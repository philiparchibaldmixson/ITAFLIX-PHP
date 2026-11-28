/* ITAFLIX — hero rotativo com trailer mudo em autoplay */
(function () {
  'use strict';
  const hero = IT.qs('#hero');
  if (!hero) return;
  const slides = IT.qsa('.hero-slide', hero), dots = IT.qsa('.hero-dot', hero);
  const INTERVAL = 9000;
  let cur = 0, timer = null, trailerTimer = null, paused = false;
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const saveData = navigator.connection && navigator.connection.saveData;

  function stopTrailer(s) {
    const t = IT.qs('.hero-trailer', s);
    if (t) { t.classList.remove('on'); t.innerHTML = ''; }
  }
  function startTrailer(s) {
    const id = s.dataset.trailer;
    if (!id || reduce || saveData || matchMedia('(max-width: 700px)').matches) return;
    clearTimeout(trailerTimer);
    trailerTimer = setTimeout(() => {
      if (!s.classList.contains('active') || paused) return;
      const t = IT.qs('.hero-trailer', s);
      const f = document.createElement('iframe');
      f.src = 'https://www.youtube-nocookie.com/embed/' + id + '?autoplay=1&mute=1&controls=0&loop=1&playlist=' + id + '&modestbranding=1&rel=0&playsinline=1&disablekb=1';
      f.allow = 'autoplay; encrypted-media';
      f.tabIndex = -1; f.setAttribute('aria-hidden', 'true'); f.title = 'Trailer';
      f.addEventListener('load', () => setTimeout(() => t.classList.add('on'), 900));
      t.appendChild(f);
    }, 2200);
  }
  function go(i) {
    if (i === cur) return;
    stopTrailer(slides[cur]);
    slides[cur].classList.remove('active'); slides[cur].setAttribute('aria-hidden', 'true');
    if (dots[cur]) dots[cur].classList.remove('active');
    cur = (i + slides.length) % slides.length;
    slides[cur].classList.add('active'); slides[cur].removeAttribute('aria-hidden');
    if (dots[cur]) { dots[cur].classList.remove('active'); void dots[cur].offsetWidth; dots[cur].classList.add('active'); }
    startTrailer(slides[cur]);
    schedule();
  }
  function schedule() {
    clearTimeout(timer);
    if (slides.length < 2 || reduce) return;
    timer = setTimeout(() => { if (!paused && !document.hidden) go(cur + 1); else schedule(); }, INTERVAL + (slides[cur].dataset.trailer ? 6000 : 0));
  }
  dots.forEach(d => d.addEventListener('click', () => go(Number(d.dataset.go))));
  hero.addEventListener('mouseenter', () => { paused = true; });
  hero.addEventListener('mouseleave', () => { paused = false; });
  hero.addEventListener('focusin', () => { paused = true; });
  hero.addEventListener('focusout', () => { paused = false; });
  let sx = 0;
  hero.addEventListener('touchstart', e => { sx = e.touches[0].clientX; }, { passive: true });
  hero.addEventListener('touchend', e => { const dx = e.changedTouches[0].clientX - sx; if (Math.abs(dx) > 60) go(cur + (dx < 0 ? 1 : -1)); }, { passive: true });
  startTrailer(slides[0]);
  schedule();
})();
