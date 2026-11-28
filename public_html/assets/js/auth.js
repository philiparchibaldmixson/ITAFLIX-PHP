/* ITAFLIX — validação de formulários (front) e medidor de senha */
(function () {
  'use strict';
  const { qs, qsa } = IT;

  function score(pw) {
    let s = 0;
    if (pw.length >= 8) s++;
    if (pw.length >= 12) s++;
    if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) s++;
    if (/\d/.test(pw)) s++;
    if (/[^A-Za-z0-9]/.test(pw)) s++;
    return Math.min(4, s);
  }
  qsa('[data-pw-meter]').forEach(inp => {
    const bar = qs(inp.dataset.pwMeter + ' span');
    const colors = ['#ef4444', '#ef4444', '#f59e0b', '#84cc16', '#22c55e'];
    inp.addEventListener('input', () => {
      const s = inp.value ? score(inp.value) : 0;
      bar.style.width = (s * 25) + '%';
      bar.style.background = colors[s];
    });
  });

  function setError(el, msg) {
    let e = el.closest('.field') && qs('.field-error', el.closest('.field'));
    el.classList.toggle('invalid', !!msg);
    el.setAttribute('aria-invalid', msg ? 'true' : 'false');
    if (!el.closest('.field')) return;
    if (msg) {
      if (!e) { e = document.createElement('div'); e.className = 'field-error'; e.setAttribute('role', 'alert'); el.closest('.field').appendChild(e); }
      e.textContent = msg;
    } else if (e) e.remove();
  }
  function validate(el) {
    let msg = '';
    const v = el.value;
    if (el.required && !v.trim() && el.type !== 'checkbox') msg = 'Campo obrigatório.';
    else if (el.type === 'checkbox' && el.required && !el.checked) msg = 'Necessário aceitar para continuar.';
    else if (el.type === 'email' && v && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) msg = 'Informe um e-mail válido.';
    else if (el.minLength > 0 && v && v.length < el.minLength) msg = 'Mínimo de ' + el.minLength + ' caracteres.';
    else if (el.dataset.pwMeter && v && (!/[A-Za-z]/.test(v) || !/\d/.test(v))) msg = 'Use letras e números.';
    else if (el.dataset.match && v !== qs(el.dataset.match).value) msg = 'As senhas não conferem.';
    setError(el, msg);
    return !msg;
  }
  qsa('form[data-validate]').forEach(f => {
    const fields = () => qsa('input:not([type=hidden]):not([type=checkbox]):not(.hp-field input), textarea, input[type=checkbox][required]', f).filter(x => !x.closest('.hp-field'));
    f.addEventListener('blur', e => { if (e.target.matches('input,textarea') && e.target.value) validate(e.target); }, true);
    f.addEventListener('input', e => { if (e.target.classList.contains('invalid')) validate(e.target); });
    f.addEventListener('submit', e => {
      let ok = true, first = null;
      fields().forEach(x => { if (!validate(x)) { ok = false; first = first || x; } });
      if (!ok) { e.preventDefault(); first.focus(); qsa('.is-loading', f).forEach(b => b.classList.remove('is-loading')); }
    });
  });
})();
