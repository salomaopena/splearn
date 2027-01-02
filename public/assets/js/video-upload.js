/* Video uploads in the course editor: sends the file in small pieces to api/video-upload.php.
 * - works on hosting with a small upload limit, and shows the progress;
 * - when the connection drops it waits and continues; choosing the same file again later also continues;
 * - at the end fills in the address, type and duration of the video. The course still has to be saved. */
(() => {
  'use strict';
  const dataEl = document.getElementById('videoUploadData');
  const form = document.getElementById('ed-form');
  if (!dataEl || !form || !window.fetch || !window.FormData) return;
  const cfg = JSON.parse(dataEl.textContent);
  const L = cfg.i18n;
  const csrf = form.querySelector('[name="csrf"]').value;
  const active = new Set();

  const clock = s => {
    s = Math.round(s);
    const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = String(s % 60).padStart(2, '0');
    return h ? `${h}:${String(m).padStart(2, '0')}:${x}` : `${m}:${x}`;
  };
  const mb = b => (b / 1048576).toLocaleString(document.documentElement.lang, { maximumFractionDigits: b < 1048576 * 100 ? 1 : 0 });

  /** Duration in seconds; refuses files without a picture this browser can play (e.g. an unsupported codec). */
  const inspect = file => new Promise((resolve, reject) => {
    const v = document.createElement('video');
    const url = URL.createObjectURL(file);
    const end = (fn, value) => { clearTimeout(timer); v.removeAttribute('src'); URL.revokeObjectURL(url); fn(value); };
    const timer = setTimeout(() => end(resolve, 0), 15000);          // slow disk: the teacher types the duration
    v.preload = 'metadata';
    v.onloadedmetadata = () => (v.videoWidth ? end(resolve, isFinite(v.duration) ? v.duration : 0) : end(reject, new Error(L.codec)));
    v.onerror = () => end(reject, new Error(L.codec));
    v.src = url;
  });

  const wait = (ms, signal) => new Promise((resolve, reject) => {
    const done = () => { clearTimeout(timer); window.removeEventListener('online', done); resolve(); };
    const timer = setTimeout(done, ms);
    window.addEventListener('online', done);
    signal.addEventListener('abort', () => { clearTimeout(timer); window.removeEventListener('online', done); reject(new DOMException('', 'AbortError')); }, { once: true });
  });

  /** Sends the whole file; resolves with the server's last answer. */
  async function send(file, signal, onProgress, onWaiting) {
    let offset = null;                                               // null = ask the server how much it has
    let piece = cfg.piece;
    let failures = 0;
    for (;;) {
      const body = new FormData();
      for (const [k, v] of Object.entries({ csrf, course: cfg.course, name: file.name, size: file.size, modified: file.lastModified })) body.append(k, v);
      if (offset !== null) {
        body.append('offset', offset);
        body.append('piece', file.slice(offset, offset + piece), 'piece');
      }
      let res, json;
      try {
        res = await fetch(cfg.url, { method: 'POST', credentials: 'same-origin', body, signal });
        json = await res.json().catch(() => ({}));
      } catch (err) {
        if (err.name === 'AbortError') throw err;
        res = null;                                                  // no connection
      }
      if (res && res.ok && json.ok) {
        failures = 0;
        offset = json.offset;
        onProgress(offset);
        if (json.file) return json;
      } else if (res && res.status === 409 && Number.isInteger(json.offset)) {
        offset = json.offset;
      } else if (res && res.status === 413 && piece > 65536) {       // the web server accepts less than PHP
        piece = Math.max(65536, Math.floor(piece / 2));
      } else if (res && (res.status < 500 || json.message)) {
        throw new Error(json.message || L.failed);
      } else {
        failures++;
        if (res && failures > 8) throw new Error(L.failed);          // the server answers, but always with an error
        onWaiting();
        offset = null;
        await wait(Math.min(30000, 1000 * 2 ** failures), signal);
      }
    }
  }

  form.querySelectorAll('[data-video-upload]').forEach(box => {
    const field = name => form.elements[`videos[${box.dataset.videoUpload}][${name}]`];
    const input = box.querySelector('input[type="file"]');
    const choose = input.closest('label');
    const cancel = box.querySelector('[data-cancel]');
    const bar = box.querySelector('[data-bar]');
    const status = box.querySelector('[data-status]');
    const say = (text, bad) => { status.textContent = text; status.classList.toggle('is-bad', !!bad); };
    let control = null;
    box.hidden = false;

    cancel.addEventListener('click', () => control?.abort());

    input.addEventListener('change', async () => {
      const file = input.files[0];
      input.value = '';
      if (!file) return;
      if (!/\.(mp4|m4v|webm)$/i.test(file.name)) return say(L.type, true);
      if (!file.size || file.size > cfg.max) return say(L.size, true);

      control = new AbortController();
      active.add(box);
      choose.hidden = true;
      cancel.hidden = bar.hidden = false;
      const show = sent => {
        const pct = Math.floor(sent / file.size * 100);
        bar.setAttribute('aria-valuenow', pct);
        bar.firstElementChild.style.width = pct + '%';
        say(L.sending.replace(':pct', pct).replace(':sent', mb(sent)).replace(':size', mb(file.size)));
      };
      try {
        show(0);
        const seconds = await inspect(file);
        const res = await send(file, control.signal, show, () => say(L.waiting));
        field('src').value = res.file;
        field('type').value = res.type;
        if (seconds) field('duration').value = clock(seconds);
        field('src').dispatchEvent(new Event('input', { bubbles: true }));       // "unsaved changes"
        say(L.done.replace(':name', res.file));
      } catch (err) {
        say(err.name === 'AbortError' ? L.cancelled : err.message, err.name !== 'AbortError');
      }
      active.delete(box);
      choose.hidden = false;
      cancel.hidden = bar.hidden = true;
    });
  });

  // Every button of the form reloads the page, which would stop the upload.
  form.addEventListener('submit', e => {
    if (!active.size) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    const box = [...active][0];
    box.scrollIntoView({ block: 'center' });
    window.alert(L.busy);
  }, true);
  window.addEventListener('beforeunload', e => {
    if (active.size) { e.preventDefault(); e.returnValue = ''; }
  });
})();
