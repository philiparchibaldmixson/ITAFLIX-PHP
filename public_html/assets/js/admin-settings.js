/* ITAFLIX Admin: configurações (pré-visualização ao vivo, cópia, contadores) */
(function () {
  'use strict';
  const { qs, qsa } = IT;
  const preview = qs('#themePreview');

  const setVar = (name, value) => { if (preview) preview.style.setProperty(name, value); };

  // Seletor de cor + campo hexadecimal sincronizados
  qsa('input[type=color][data-pv]').forEach(color => {
    const hex = qs('input[data-hex-for="' + color.id + '"]');
    color.addEventListener('input', () => {
      if (hex) hex.value = color.value.toUpperCase();
      setVar(color.dataset.pv, color.value);
    });
    if (hex) hex.addEventListener('input', () => {
      let v = hex.value.trim();
      if (v && v[0] !== '#') v = '#' + v;
      const ok = /^#[0-9a-fA-F]{6}$/.test(v);
      hex.classList.toggle('invalid', !ok && v.length > 0);
      if (ok) { color.value = v.toLowerCase(); setVar(color.dataset.pv, v); }
    });
  });

  const theme = qs('select[data-pv-theme]');
  if (theme && preview) theme.addEventListener('change', () => { preview.dataset.theme = theme.value === 'light' ? 'light' : 'dark'; });

  // Pré-visualização das imagens escolhidas
  qsa('input[type=file][data-preview-img]').forEach(input => {
    input.addEventListener('change', () => {
      const img = qs(input.dataset.previewImg);
      const file = input.files && input.files[0];
      if (!img || !file || !/^image\//.test(file.type)) return;
      if (img.dataset.blob) URL.revokeObjectURL(img.dataset.blob);
      img.dataset.blob = URL.createObjectURL(file);
      img.src = img.dataset.blob;
      img.classList.remove('hidden');
      if (input.id === 'logo') { const t = qs('#pvLogoText'); if (t) t.classList.add('hidden'); }
    });
  });

  // Copiar para a área de transferência
  qsa('[data-copy]').forEach(btn => {
    btn.addEventListener('click', async () => {
      const src = qs(btn.dataset.copy);
      if (!src) return;
      const text = src.value !== undefined ? src.value : src.textContent;
      try {
        await navigator.clipboard.writeText(text);
      } catch (e) {
        src.select();
        document.execCommand('copy');
      }
      IT.toast('Copiado!', 'success', 1800);
    });
  });

  // Contador de caracteres
  qsa('textarea[data-count]').forEach(ta => {
    const out = qs(ta.dataset.count);
    if (out) ta.addEventListener('input', () => { out.textContent = ta.value.length; });
  });
})();
