/* ITAFLIX: upload de vídeo em partes (pausar, retomar, cancelar, retry com backoff)
 * Uso: ItaUploader.mount(elemento, { input: '#campo-hidden', onDone(file, size) {}, onReset() {} })
 * O elemento pode ter data-current="arquivo.mp4" para exibir um arquivo já enviado.
 */
(function () {
  'use strict';
  const CHUNK = 1572864;
  const MAX_SIZE = 4 * 1024 * 1024 * 1024;
  const MAX_TRIES = 5;
  const WORKERS = 3;
  const API = () => (window.IT && IT.cfg ? IT.cfg.base : '') + '/api/upload.php';

  const sleep = (ms, signal) => new Promise((res, rej) => {
    const t = setTimeout(res, ms);
    if (signal) signal.addEventListener('abort', () => { clearTimeout(t); rej(new DOMException('Abortado', 'AbortError')); }, { once: true });
  });
  const isAbort = e => e && e.name === 'AbortError';
  const fmtBytes = b => (window.IT ? IT.fmtBytes(b) : b + ' B');
  const fmtTime = s => (window.IT ? IT.fmtTime(s) : String(s));

  function el(tag, attrs, html) {
    const n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(k => n.setAttribute(k, attrs[k]));
    if (html) n.innerHTML = html;
    return n;
  }
  function svg(name) {
    return '<svg class="icon" aria-hidden="true" focusable="false"><use href="' + IT.cfg.base + '/assets/img/icons.svg#' + name + '"/></svg>';
  }

  function mount(root, opts) {
    opts = opts || {};
    const input = typeof opts.input === 'string' ? document.querySelector(opts.input) : (opts.input || root.querySelector('[data-uploader-value]'));
    root.classList.add('uploader');
    Array.from(root.childNodes).forEach(n => { if (n !== input) n.remove(); });

    const drop = el('div', { class: 'dropzone', tabindex: '0', role: 'button', 'aria-label': 'Selecionar arquivo de vídeo' },
      svg('upload') + '<p style="margin:.4em 0 0"><strong>Arraste o vídeo aqui</strong> ou clique para selecionar</p>' +
      '<p class="muted" style="margin:0;font-size:.82rem">MP4 ou WebM · até 4 GB · envio em partes, com retomada</p>');
    const picker = el('input', { type: 'file', accept: '.mp4,.webm,video/mp4,video/webm', hidden: '' });
    const prog = el('div', { class: 'upload-progress' });
    prog.innerHTML =
      '<div class="upload-file"><strong data-name></strong> <span class="muted" data-size></span></div>' +
      '<div class="bar" role="progressbar" aria-label="Progresso do envio" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span></span></div>' +
      '<div class="upload-meta"><span data-pct>0%</span><span data-speed></span><span data-eta></span></div>' +
      '<div class="upload-controls">' +
      '<button type="button" class="btn btn-soft btn-sm" data-act="pause">' + svg('pause') + ' Pausar</button>' +
      '<button type="button" class="btn btn-soft btn-sm" data-act="resume" hidden>' + svg('play') + ' Retomar</button>' +
      '<button type="button" class="btn btn-ghost btn-sm" data-act="cancel">' + svg('x') + ' Cancelar</button></div>' +
      '<p class="field-hint" data-msg role="status" aria-live="polite"></p>';
    const done = el('div', { class: 'upload-done', hidden: '' });
    done.innerHTML = '<span class="badge badge-success">' + svg('check-circle') + ' Enviado</span> <strong data-file></strong> <span class="muted" data-fsize></span> ' +
      '<button type="button" class="btn btn-ghost btn-sm" data-act="replace">Trocar arquivo</button>';
    root.append(drop, picker, prog, done);

    const $ = s => root.querySelector(s);
    const bar = $('.bar'), barFill = $('.bar > span');
    const ui = {
      name: $('[data-name]'), size: $('[data-size]'), pct: $('[data-pct]'), speed: $('[data-speed]'), eta: $('[data-eta]'), msg: $('[data-msg]'),
      pause: $('[data-act=pause]'), resume: $('[data-act=resume]'), cancel: $('[data-act=cancel]'),
    };

    let st = null; // estado do envio atual
    const setMsg = (t, err) => { ui.msg.textContent = t || ''; ui.msg.style.color = err ? 'var(--danger)' : ''; };

    function showDone(file, size, label) {
      drop.hidden = true; prog.classList.remove('show'); done.hidden = false;
      $('[data-file]').textContent = label || file;
      $('[data-fsize]').textContent = size ? '(' + fmtBytes(size) + ')' : '';
    }
    function showIdle() {
      drop.hidden = false; prog.classList.remove('show'); done.hidden = true;
    }
    function render() {
      if (!st) return;
      const pct = Math.min(100, Math.floor((st.bytes / st.file.size) * 100));
      barFill.style.width = pct + '%';
      bar.setAttribute('aria-valuenow', String(pct));
      ui.pct.textContent = pct + '%';
      const now = Date.now();
      st.samples = st.samples.filter(s => now - s[0] < 8000);
      let speed = 0;
      if (st.samples.length > 1) {
        const a = st.samples[0], b = st.samples[st.samples.length - 1];
        speed = b[0] > a[0] ? (b[1] - a[1]) / ((b[0] - a[0]) / 1000) : 0;
      }
      const active = st.state === 'uploading';
      ui.speed.textContent = active && speed > 0 ? fmtBytes(speed) + '/s' : '';
      ui.eta.textContent = active && speed > 0 ? 'Restante: ' + fmtTime((st.file.size - st.bytes) / speed) : '';
      ui.pause.hidden = st.state !== 'uploading';
      ui.resume.hidden = !(st.state === 'paused' || st.state === 'error');
      ui.resume.lastChild.textContent = st.state === 'error' ? ' Tentar novamente' : ' Retomar';
      ui.cancel.hidden = st.state === 'finishing';
    }

    async function postChunk(index, signal) {
      const start = index * CHUNK;
      const fd = new FormData();
      fd.append('action', 'chunk');
      fd.append('upload_id', st.id);
      fd.append('index', String(index));
      fd.append('chunk', st.file.slice(start, Math.min(start + CHUNK, st.file.size)), 'chunk.bin');
      const res = await fetch(API(), {
        method: 'POST', body: fd, credentials: 'same-origin', signal,
        headers: { 'X-CSRF-Token': (IT.cfg && IT.cfg.csrf) || '', 'Accept': 'application/json' },
      });
      let data = null;
      try { data = await res.json(); } catch (e) { /* sem JSON */ }
      if (!res.ok || !data || data.ok === false) {
        const err = new Error((data && data.error) || 'Falha no envio (' + res.status + ')');
        err.status = res.status;
        throw err;
      }
    }

    const retryable = e => !e.status || e.status >= 500 || e.status === 408 || e.status === 429;

    async function sendWithRetry(index, signal) {
      for (let attempt = 1; ; attempt++) {
        try {
          await postChunk(index, signal);
          return;
        } catch (e) {
          if (isAbort(e) || signal.aborted) throw e;
          if (!retryable(e) || attempt >= MAX_TRIES) throw e;
          setMsg('Falha de conexão. Nova tentativa ' + (attempt + 1) + ' de ' + MAX_TRIES + '…');
          await sleep(Math.min(16000, 1000 * Math.pow(2, attempt - 1)) + Math.random() * 400, signal);
        }
      }
    }

    function chunkLen(i) { return Math.min(CHUNK, st.file.size - i * CHUNK); }

    async function run() {
      const s = st;
      s.state = 'uploading';
      s.ctrl = new AbortController();
      const signal = s.ctrl.signal;
      setMsg('');
      try {
        const status = await IT.api(API(), { body: { action: 'status', upload_id: s.id }, signal });
        const have = new Set(status.received);
        s.bytes = 0;
        have.forEach(i => { s.bytes += chunkLen(i); });
        s.samples = [[Date.now(), s.bytes]];
        const queue = [];
        for (let i = 0; i < s.total; i++) if (!have.has(i)) queue.push(i);
        render();
        let failure = null;
        const worker = async () => {
          while (queue.length && !failure && !signal.aborted) {
            const i = queue.shift();
            try {
              await sendWithRetry(i, signal);
              s.bytes += chunkLen(i);
              s.samples.push([Date.now(), s.bytes]);
              render();
            } catch (e) {
              if (!isAbort(e) && !failure) failure = e;
              return;
            }
          }
        };
        const timer = setInterval(render, 500);
        try {
          await Promise.all(Array.from({ length: Math.min(WORKERS, Math.max(1, queue.length)) }, worker));
        } finally { clearInterval(timer); }
        if (s !== st || signal.aborted) return;
        if (failure) throw failure;

        s.state = 'finishing';
        setMsg('Finalizando e validando o arquivo no servidor… isso pode levar alguns instantes.');
        render();
        const r = await IT.api(API(), { body: { action: 'finish', upload_id: s.id } });
        if (s !== st) return;
        if (input) input.value = r.file;
        showDone(r.file, r.size, s.file.name);
        st = null;
        window.removeEventListener('beforeunload', warn);
        if (opts.onDone) opts.onDone(r.file, r.size);
      } catch (e) {
        if (s !== st || isAbort(e)) return;
        const fatal = e.status === 404 || e.status === 401 || e.status === 419 || e.status === 403;
        s.state = 'error';
        setMsg((e.message || 'Falha no envio.') + (fatal ? '' : ' Clique em "Tentar novamente" para continuar de onde parou.'), true);
        if (fatal) s.state = 'dead';
        render();
      }
    }

    const warn = e => { if (st && (st.state === 'uploading' || st.state === 'finishing')) { e.preventDefault(); e.returnValue = ''; } };

    async function start(file) {
      const ext = (file.name.split('.').pop() || '').toLowerCase();
      if (ext !== 'mp4' && ext !== 'webm') { IT.toast('Formato não suportado. Envie um arquivo .mp4 ou .webm.', 'error'); return; }
      if (file.size < 1 || file.size > MAX_SIZE) { IT.toast('O arquivo deve ter no máximo 4 GB.', 'error'); return; }
      drop.hidden = true;
      prog.classList.add('show');
      ui.name.textContent = file.name;
      ui.size.textContent = '(' + fmtBytes(file.size) + ')';
      setMsg('Preparando envio…');
      const total = Math.ceil(file.size / CHUNK);
      st = { file, total, bytes: 0, samples: [], state: 'init', id: null };
      const s = st;
      render();
      try {
        const r = await IT.api(API(), { body: { action: 'init', filename: file.name, size: file.size, total_chunks: total, kind: 'video' } });
        if (r.chunk_size !== CHUNK) throw new Error('Configuração de envio incompatível com o servidor.');
        s.id = r.upload_id;
      } catch (e) {
        if (s === st) { st = null; showIdle(); IT.toast(e.message, 'error'); }
        return;
      }
      window.addEventListener('beforeunload', warn);
      run();
    }

    function pause() {
      if (!st || st.state !== 'uploading') return;
      st.state = 'paused';
      st.ctrl.abort();
      setMsg('Envio pausado.');
      render();
    }
    function resume() {
      if (!st || (st.state !== 'paused' && st.state !== 'error')) return;
      run();
    }
    async function cancel() {
      if (!st) return;
      if (!(await IT.confirm('Cancelar o envio? O progresso será descartado.', { ok: 'Cancelar envio', cancel: 'Continuar enviando' }))) return;
      const s = st;
      if (!s) return;
      st = null;
      if (s.ctrl) s.ctrl.abort();
      window.removeEventListener('beforeunload', warn);
      if (s.id) IT.api(API(), { body: { action: 'abort', upload_id: s.id } }).catch(() => {});
      showIdle();
      picker.value = '';
    }
    function reset() {
      if (input) input.value = '';
      picker.value = '';
      showIdle();
      if (opts.onReset) opts.onReset();
    }

    drop.addEventListener('click', () => picker.click());
    drop.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); picker.click(); } });
    ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('drag'); }));
    ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('drag'); }));
    drop.addEventListener('drop', e => { const f = e.dataTransfer && e.dataTransfer.files[0]; if (f) start(f); });
    picker.addEventListener('change', () => { if (picker.files[0]) start(picker.files[0]); });
    ui.pause.addEventListener('click', pause);
    ui.resume.addEventListener('click', resume);
    ui.cancel.addEventListener('click', cancel);
    $('[data-act=replace]').addEventListener('click', reset);

    const current = root.dataset.current || (input && input.value) || '';
    if (current) showDone(current, 0, current);

    return { reset, pause, resume, cancel, get value() { return input ? input.value : ''; } };
  }

  window.ItaUploader = { mount };
})();
