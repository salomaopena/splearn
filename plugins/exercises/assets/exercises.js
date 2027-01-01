/* Code exercises (plugin "exercises").
   The student's code runs only in this browser, never on the server:
   - JavaScript: a Web Worker created inside a sandboxed iframe (opaque origin: no cookies, no access to the site),
     stopped after 3 s;
   - Python: Pyodide (Python compiled to WebAssembly) in the same kind of worker, stopped after 10 s;
   - HTML/CSS: a sandboxed preview iframe; the tests run inside it after the page loads.
   The page then shows which tests passed and, on "Submit", sends the code and those results to the server.
   window.SPExercises.run(lang, code, tests, previewFrame) is also used by the editor ("Test with the solution"). */
(function () {
  'use strict';
  var PYODIDE = 'https://cdn.jsdelivr.net/pyodide/v0.27.7/full/';
  var JS_LIMIT = 3000, PY_LIMIT = 10000, HTML_LIMIT = 5000;

  /* ===================== Code that runs inside the sandbox (turned into text) ===================== */

  // One run of JavaScript. Tests are evaluated in the scope of the student's code.
  function jsWorker() {
    function fmt(v) {
      if (typeof v === 'string') return v;
      try { var s = JSON.stringify(v); return s === undefined ? String(v) : s; } catch (x) { return String(v); }
    }
    function norm(s) { return String(s).replace(/\r\n?/g, '\n').split('\n').map(function (l) { return l.replace(/\s+$/, ''); }).join('\n').replace(/^\n+|\n+$/g, ''); }
    self.onmessage = function (e) {
      var d = e.data, out = [], size = 0, run = null, error = null;
      function log() {
        var line = Array.prototype.map.call(arguments, fmt).join(' ');
        size += line.length + 1;
        if (size <= 20000) out.push(line);
      }
      var con = { log: log, info: log, warn: log, error: log, debug: log, table: log };
      try {
        run = new Function('console', d.code + '\n;return function (__sp_t) { return eval(__sp_t); };')(con);
      } catch (err) {
        error = err && err.name ? err.name + ': ' + err.message : String(err);
      }
      var stdout = out.join('\n');
      var results = d.tests.map(function (t) {
        if (t.type === 'output') return { ok: !error && norm(stdout) === norm(t.expect) };
        if (!run) return { ok: false };
        try {
          var v = run(t.code);
          return v === true ? { ok: true } : { ok: false, got: fmt(v).slice(0, 200) };
        } catch (err) {
          return { ok: false, err: (err && err.name ? err.name + ': ' + err.message : String(err)).slice(0, 200) };
        }
      });
      postMessage({ out: stdout, error: error, results: results });
    };
  }

  // Python: loads Pyodide once and keeps it for the next runs (each run gets a fresh namespace).
  function pyWorker(base) {
    var HARNESS = [
      'import sys, io, json, traceback',
      'def __sp_norm(s):',
      '    return "\\n".join(l.rstrip() for l in str(s).replace("\\r\\n", "\\n").replace("\\r", "\\n").split("\\n")).strip("\\n")',
      'def __sp_run(code, tests):',
      '    tests = json.loads(tests)',
      '    buf, ns, err, line = io.StringIO(), {"__name__": "__main__"}, None, None',
      '    old_out, old_in = sys.stdout, sys.stdin',
      '    sys.stdout, sys.stdin = buf, io.StringIO("")',
      '    try:',
      '        exec(compile(code, "main.py", "exec"), ns)',
      '    except BaseException as e:',
      '        if isinstance(e, SyntaxError):',
      '            line = e.lineno',
      '        else:',
      '            for f in traceback.extract_tb(e.__traceback__):',
      '                if f.filename == "main.py":',
      '                    line = f.lineno',
      '        err = type(e).__name__ + ": " + str(e)',
      '    finally:',
      '        sys.stdout, sys.stdin = old_out, old_in',
      '    out, res = buf.getvalue(), []',
      '    for t in tests:',
      '        if t["type"] == "output":',
      '            res.append({"ok": err is None and __sp_norm(out) == __sp_norm(t["expect"])})',
      '            continue',
      '        try:',
      '            sys.stdout = io.StringIO()',
      '            v = eval(t["code"], ns)',
      '            res.append({"ok": True} if v is True else {"ok": False, "got": repr(v)[:200]})',
      '        except BaseException as e:',
      '            res.append({"ok": False, "err": (type(e).__name__ + ": " + str(e))[:200]})',
      '        finally:',
      '            sys.stdout = old_out',
      '    return json.dumps({"out": out[:20000], "error": err, "line": line, "results": res})'
    ].join('\n');
    importScripts(base + 'pyodide.js');
    var ready = self.loadPyodide({ indexURL: base }).then(function (py) {
      py.runPython(HARNESS);
      postMessage({ ready: true });
      return py;
    }, function (err) { postMessage({ fatal: String(err) }); throw err; });
    self.onmessage = function (e) {
      ready.then(function (py) {
        var fn = py.globals.get('__sp_run');
        var json = fn(e.data.code, JSON.stringify(e.data.tests));
        fn.destroy();
        postMessage(JSON.parse(json));
      });
    };
  }

  // The hidden runner page: receives jobs from this page and answers with the results.
  function runnerMain(base, jsSrc, pySrc, jsLimit, pyLimit) {
    var top = window.parent;
    function reply(id, msg) { msg.id = id; top.postMessage(msg, '*'); }
    function worker(src) {
      var u = URL.createObjectURL(new Blob([src], { type: 'text/javascript' }));
      var w = new Worker(u);
      URL.revokeObjectURL(u);
      return w;
    }
    function runJs(id, d) {
      var w = worker(jsSrc);
      var timer = setTimeout(function () { w.terminate(); reply(id, { timeout: true, results: [] }); }, jsLimit);
      w.onmessage = function (e) { clearTimeout(timer); w.terminate(); reply(id, e.data); };
      w.onerror = function (e) { e.preventDefault(); clearTimeout(timer); w.terminate(); reply(id, { error: e.message, results: [] }); };
      w.postMessage({ code: d.code, tests: d.tests });
    }
    var py = null, state = 'none', queue = [], cur = null;
    function pyFail(msg) {
      state = 'none';
      if (py) py.terminate();
      py = null;
      var all = (cur ? [cur] : []).concat(queue);
      if (cur) clearTimeout(cur.timer);
      cur = null; queue = [];
      all.forEach(function (j) { reply(j.id, { fatal: true, error: msg, results: [] }); });
    }
    function pyStart() {
      state = 'loading';
      reply(0, { loading: true });
      py = worker('(' + pySrc + ')(' + JSON.stringify(base) + ')');
      py.onerror = function (e) { e.preventDefault(); pyFail(e.message || 'Python'); };
      py.onmessage = function (e) {
        var m = e.data;
        if (m.ready) { state = 'ready'; reply(0, { ready: true }); next(); return; }
        if (m.fatal) { pyFail(m.fatal); return; }
        if (!cur) return;
        clearTimeout(cur.timer);
        var id = cur.id;
        cur = null;
        reply(id, m);
        next();
      };
    }
    function next() {
      if (state !== 'ready' || cur || !queue.length) return;
      cur = queue.shift();
      cur.timer = setTimeout(function () {
        var id = cur.id;
        cur = null;
        py.terminate(); py = null; state = 'none';      // a stuck loop: the next run loads Python again
        reply(id, { timeout: true, results: [] });
        if (queue.length) pyStart();
      }, pyLimit);
      py.postMessage({ code: cur.code, tests: cur.tests });
    }
    window.addEventListener('message', function (e) {
      if (e.source !== top || !e.data) return;
      var d = e.data;
      if (d.warm) { if (state === 'none') pyStart(); return; }
      if (d.lang === 'js') runJs(d.id, d);
      else if (d.lang === 'python') { queue.push({ id: d.id, code: d.code, tests: d.tests }); if (state === 'none') pyStart(); else next(); }
    });
    reply(0, { hello: true });
  }

  // Injected at the end of an HTML exercise: runs the tests once the page has loaded.
  function htmlProbe(cfg) {
    var me = document.currentScript;
    if (me) me.remove();
    function fmt(v) { try { var s = JSON.stringify(v); return s === undefined ? String(v) : s; } catch (x) { return String(v); } }
    function go() {
      var $ = function (s) { return document.querySelector(s); };
      var $$ = function (s) { return Array.prototype.slice.call(document.querySelectorAll(s)); };
      var text = function (s) { var el = $(s); return el ? el.textContent.replace(/\s+/g, ' ').trim() : null; };
      var css = function (s, p) { var el = $(s); return el ? getComputedStyle(el).getPropertyValue(p).trim() : null; };
      var attr = function (s, a) { var el = $(s); return el ? el.getAttribute(a) : null; };
      var count = function (s) { return document.querySelectorAll(s).length; };
      var results = cfg.tests.map(function (t) {
        try {
          var v = new Function('$', '$$', 'text', 'css', 'attr', 'count', 'return (' + t.code + '\n);')($, $$, text, css, attr, count);
          return v === true ? { ok: true } : { ok: false, got: fmt(v).slice(0, 200) };
        } catch (err) {
          return { ok: false, err: (err && err.name ? err.name + ': ' + err.message : String(err)).slice(0, 200) };
        }
      });
      parent.postMessage({ nonce: cfg.nonce, results: results }, '*');
    }
    if (document.readyState === 'complete') go(); else window.addEventListener('load', go);
  }

  /* ===================== This page's side ===================== */

  // JSON inside an HTML <script>: "<" never appears, so "</script>" cannot end it early.
  function safeJson(v) { return JSON.stringify(v).replace(/</g, '\\u003c'); }

  var frame = null, frameReady = false, waiting = [], jobs = {}, seq = 0, listeners = [];
  function runnerFrame() {
    if (frame) return;
    var src = '(' + runnerMain + ')(' + [JSON.stringify(PYODIDE), JSON.stringify('(' + jsWorker + ')()'), JSON.stringify(String(pyWorker)), JS_LIMIT, PY_LIMIT].join(',') + ');';
    frame = document.createElement('iframe');
    frame.setAttribute('sandbox', 'allow-scripts');
    frame.setAttribute('aria-hidden', 'true');
    frame.tabIndex = -1;
    frame.hidden = true;
    frame.srcdoc = '<!DOCTYPE html><meta charset="utf-8"><script>' + src.replace(/<\/script/gi, '<\\/script') + '<\/script>';
    document.body.appendChild(frame);
  }
  function post(msg) {
    runnerFrame();
    if (frameReady) frame.contentWindow.postMessage(msg, '*'); else waiting.push(msg);
  }
  window.addEventListener('message', function (e) {
    if (!frame || e.source !== frame.contentWindow || !e.data) return;
    var m = e.data;
    if (m.hello) { frameReady = true; waiting.splice(0).forEach(post); return; }
    if (m.loading || m.ready) { listeners.forEach(function (f) { f(m.loading ? 'loading' : 'ready'); }); return; }
    var job = jobs[m.id];
    if (job) { delete jobs[m.id]; job(m); }
  });

  function runHtml(code, tests, preview) {
    return new Promise(function (resolve) {
      var nonce = Math.random().toString(36).slice(2) + Date.now().toString(36);
      var timer = setTimeout(function () { done({ timeout: true, results: [] }); }, HTML_LIMIT);
      function onMsg(e) { if (e.source === preview.contentWindow && e.data && e.data.nonce === nonce) done(e.data); }
      function done(r) { clearTimeout(timer); window.removeEventListener('message', onMsg); resolve(r); }
      window.addEventListener('message', onMsg);
      preview.srcdoc = code + '\n<script>(' + htmlProbe + ')(' + safeJson({ nonce: nonce, tests: tests }) + ');<\/script>';
    });
  }

  var SP = window.SPExercises = {
    run: function (lang, code, tests, preview) {
      if (lang === 'html') return runHtml(code, tests, preview);
      return new Promise(function (resolve) {
        var id = ++seq;
        jobs[id] = resolve;
        post({ id: id, lang: lang, code: code, tests: tests });
      });
    },
    warm: function () { post({ warm: true }); },
    onPython: function (f) { listeners.push(f); },
    preview: function (preview, code) { preview.srcdoc = code; },
    parseTests: function (text, lang) {       // the same rules as exercises_parse_tests() in lib.php
      var tests = [];
      String(text).split(/\r\n|\r|\n/).forEach(function (line) {
        line = line.trim();
        if (!line || line.charAt(0) === '#') return;
        var i = line.indexOf('::');
        if (i > 0 && line.slice(i + 2).trim()) { tests.push({ name: line.slice(0, i).trim(), type: 'expr', code: line.slice(i + 2).trim() }); return; }
        i = line.indexOf('=>');
        if (i > 0 && lang !== 'html' && line.slice(i + 2).trim()) tests.push({ name: line.slice(0, i).trim(), type: 'output', expect: line.slice(i + 2).trim().replace(/\\n/g, '\n') });
      });
      return tests;
    }
  };

  /* ---------- Shared view: marks each test as passed or failed ---------- */
  function fill(t, vars) { return String(t || '').replace(/:(\w+)/g, function (m, k) { return vars && k in vars ? vars[k] : m; }); }
  SP.showResults = function (list, tests, r, i18n) {
    var items = list.querySelectorAll('.ex-test'), right = 0;
    Array.prototype.forEach.call(items, function (li, i) {
      var res = (r.results || [])[i] || { ok: false }, t = tests[i] || {}, msg = '';
      if (res.ok) right++;
      li.classList.toggle('is-ok', !!res.ok);
      li.classList.toggle('is-fail', !res.ok);
      li.querySelector('.ex-test__icon').className = 'bi ex-test__icon ' + (res.ok ? 'bi-check-circle-fill' : 'bi-x-circle-fill');
      li.querySelector('.ex-test__sr').textContent = ' (' + (res.ok ? i18n.pass : i18n.fail) + ')';
      if (!res.ok && !r.timeout && !r.fatal) {
        if (res.err) msg = res.err;
        else if (res.got !== undefined) msg = /^false$/i.test(res.got) ? fill(i18n.condition, { v: t.code }) : fill(i18n.got, { v: res.got });
        else if (t.type === 'output') msg = fill(i18n.expected, { v: t.expect.replace(/\n/g, '⏎') });
      }
      li.querySelector('.ex-test__msg').textContent = msg;
    });
    return { right: right, total: items.length };
  };
  SP.clearResults = function (list) {
    Array.prototype.forEach.call(list.querySelectorAll('.ex-test'), function (li) {
      li.classList.remove('is-ok', 'is-fail');
      li.querySelector('.ex-test__icon').className = 'bi ex-test__icon bi-circle';
      li.querySelector('.ex-test__sr').textContent = '';
      li.querySelector('.ex-test__msg').textContent = '';
    });
  };
  SP.summary = function (r, score, i18n) {
    if (r.fatal) return { cls: 'is-fail', text: i18n.python_fail };
    if (r.timeout) return { cls: 'is-fail', text: i18n.timeout };
    if (score.total && score.right === score.total) return { cls: 'is-ok', text: i18n.all_pass };
    return { cls: 'is-fail', text: fill(i18n.some_fail, { n: score.right, t: score.total }) };
  };

  /* ---------- Editor keys: Tab indents, Enter keeps the indentation, Ctrl+Enter runs, Esc then Tab leaves ---------- */
  function type(area, text) {
    area.focus();
    if (!document.execCommand || !document.execCommand('insertText', false, text)) {     // keeps undo (Ctrl+Z) where supported
      area.setRangeText(text, area.selectionStart, area.selectionEnd, 'end');
      area.dispatchEvent(new Event('input', { bubbles: true }));
    }
  }
  SP.editor = function (area, unit, onRun) {
    var leave = false;
    area.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { leave = true; return; }
      if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); onRun(); return; }
      var u = typeof unit === 'function' ? unit() : unit;
      if (e.key === 'Tab' && !leave && !e.ctrlKey && !e.altKey && !e.metaKey) {
        e.preventDefault();
        var v = area.value, s = area.selectionStart, en = area.selectionEnd;
        if (s === en && !e.shiftKey) { type(area, u); return; }
        var from = v.lastIndexOf('\n', s - 1) + 1, block = v.slice(from, en);
        var lines = block.split('\n'), changed = lines.map(function (l) {
          if (!e.shiftKey) return l ? u + l : l;
          return l.replace(new RegExp('^( {1,' + u.length + '}|\\t)'), '');
        }).join('\n');
        area.setSelectionRange(from, en);
        type(area, changed);
        area.setSelectionRange(from, from + changed.length);
        return;
      }
      leave = false;
      if (e.key === 'Enter' && !e.shiftKey && !e.altKey) {
        var pos = area.selectionStart, start = area.value.lastIndexOf('\n', pos - 1) + 1;
        var line = area.value.slice(start, pos), ind = line.match(/^[ \t]*/)[0];
        if (/[:{[(]\s*$/.test(line)) ind += u;
        e.preventDefault();
        type(area, '\n' + ind);
      }
    });
  };

  /* ===================== Student page ===================== */
  function studentPage() {
    var dataEl = document.getElementById('exData');
    if (!dataEl) return;
    var d = JSON.parse(dataEl.textContent), i18n = d.i18n;
    var area = document.getElementById('exCode'), list = document.getElementById('exTests');
    var runBtn = document.getElementById('exRun'), sendBtn = document.getElementById('exSubmit');
    var status = document.getElementById('exStatus'), saved = document.getElementById('exSaved');
    var out = document.getElementById('exConsole'), preview = document.getElementById('exPreview');
    var unit = d.lang === 'python' ? '    ' : '  ', busy = false, timer = null;

    function store(v) { try { if (v === null) localStorage.removeItem(d.store); else localStorage.setItem(d.store, v); return true; } catch (x) { return false; } }
    var draft = null;
    try { draft = localStorage.getItem(d.store); } catch (x) { /* private mode */ }
    area.value = draft !== null ? draft : (d.last !== null ? d.last : d.starter);

    function say(text, cls) { status.className = 'ex-editor__status ' + (cls || ''); status.textContent = text; }
    function busyOn(on) { busy = on; runBtn.disabled = sendBtn.disabled = on; }
    function livePreview() { if (preview) SP.preview(preview, area.value); }
    livePreview();

    area.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        if (store(area.value)) saved.textContent = i18n.draft_saved;
        livePreview();
      }, 600);
    });
    if (d.lang === 'python') {
      area.addEventListener('focus', function () { SP.warm(); }, { once: true });
      SP.onPython(function (s) { if (busy) say(s === 'loading' ? i18n.loading_python : i18n.running); });
    }

    function showOut(r) {
      if (!out) return;
      out.textContent = '';
      if (r.out) out.appendChild(document.createTextNode(r.out));
      var note = r.timeout ? i18n.timeout : (r.error ? r.error + (r.line ? ' (' + fill(i18n.line, { n: r.line }) + ')' : '') : '');
      if (note) {
        var s = document.createElement('span');
        s.className = 'ex-console__err';
        s.textContent = (r.out ? '\n' : '') + note;
        out.appendChild(s);
      }
      if (!r.out && !note) { var m = document.createElement('span'); m.className = 'text-body-secondary'; m.textContent = i18n.no_output; out.appendChild(m); }
    }

    /* Exam mode: paste and drop are blocked; blocked attempts, times the page lost focus and characters typed are
       reported to the server. Hints for the teacher, not proof. */
    var explain = document.getElementById('exExplain');
    var seen = { pastes: 0, leaves: 0, typed: 0 }, away = false, asking = false;
    function send(body, keepalive) {
      var meta = document.querySelector('meta[name="csrf"]');
      body.csrf = meta ? meta.content : '';
      return fetch(d.submit, {
        method: 'POST', credentials: 'same-origin', keepalive: !!keepalive,
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(body)
      });
    }
    function take() { var s = seen; seen = { pastes: 0, leaves: 0, typed: 0 }; return s; }
    function report() {
      if (!seen.pastes && !seen.leaves && !seen.typed) return;
      var s = take();
      var back = function () { seen.pastes += s.pastes; seen.leaves += s.leaves; seen.typed += s.typed; };
      send({ seen: s }, true).then(function (res) { if (!res.ok) back(); }, back);
    }
    function left() {
      if (away || asking) return;
      away = true;
      seen.leaves++;
      report();
    }
    function watch(el) {
      var block = function (e) { e.preventDefault(); seen.pastes++; say(i18n.paste_blocked, 'is-fail'); report(); };
      el.addEventListener('paste', block);
      el.addEventListener('drop', block);
      el.addEventListener('beforeinput', function (e) {          // menus and other ways of pasting that skip "paste"
        if (/^insertFrom/.test(e.inputType)) block(e);
      });
    }
    if (d.exam) {
      watch(area);
      watch(explain);
      area.addEventListener('input', function (e) {
        if (e.inputType === 'insertLineBreak' || e.inputType === 'insertParagraph') seen.typed++;
        else if (/^insert/.test(e.inputType || '') && e.data) seen.typed += e.data.length;
      });
      document.addEventListener('visibilitychange', function () { if (document.hidden) left(); else away = false; });
      window.addEventListener('blur', function () {             // another window; focus moving to our own frames does not count
        setTimeout(function () { if (!document.hasFocus()) left(); }, 100);
      });
      window.addEventListener('focus', function () { away = false; });
      window.addEventListener('pagehide', report);
      setInterval(report, 15000);
    }

    function go(submit) {
      if (busy) return;
      var code = area.value;
      if (submit && explain && explain.value.trim().length < d.explain) {
        say(i18n.explain_short, 'is-fail');
        explain.focus();
        return;
      }
      if (new Blob([code]).size > d.max) { say(i18n.too_long, 'is-fail'); return; }
      busyOn(true);
      say(i18n.running, 'is-busy');
      SP.clearResults(list);
      SP.run(d.lang, code, d.tests, preview).then(function (r) {
        showOut(r);
        var score = SP.showResults(list, d.tests, r, i18n), sum = SP.summary(r, score, i18n);
        say(sum.text, sum.cls);
        if (!submit || r.fatal) { busyOn(false); return; }
        var body = { code: code, results: (r.results || []).map(function (x) { return !!x.ok; }) };
        if (d.exam) { body.explanation = explain.value; body.seen = take(); }
        return send(body).then(function (res) {
          return res.json().then(function (j) { return { status: res.status, j: j }; });
        }).then(function (a) {
          busyOn(false);
          if (a.status !== 200) { say(a.j.error || i18n.save_fail, 'is-fail'); return; }
          store(code);
          say(a.j.first ? i18n.saved_first : (a.j.passed ? i18n.saved_pass : fill(i18n.saved_ok, { n: a.j.score })), a.j.passed ? 'is-ok' : 'is-fail');
          if (a.j.passed) {
            var st = document.getElementById('exState');
            st.innerHTML = '';
            var b = document.createElement('span');
            b.className = 'status status--ok';
            b.innerHTML = '<i class="bi bi-check-circle" aria-hidden="true"></i>';
            b.appendChild(document.createTextNode(i18n.done));
            st.appendChild(b);
          }
          if (a.j.solution) {
            document.getElementById('exSolutionCode').textContent = a.j.solution;
            document.getElementById('exSolution').hidden = false;
          }
        });
      }).catch(function () { busyOn(false); say(i18n.save_fail, 'is-fail'); });
    }

    SP.editor(area, unit, function () { go(false); });
    runBtn.addEventListener('click', function () { go(false); });
    sendBtn.addEventListener('click', function () { go(true); });
    document.getElementById('exReset').addEventListener('click', function () {
      asking = true;
      var yes = window.confirm(this.getAttribute('data-confirm-text'));
      asking = false;
      if (!yes) return;
      area.value = d.starter;
      store(d.starter);
      livePreview();
      SP.clearResults(list);
      area.focus();
    });
  }

  /* ===================== Editor page: "Test with the solution" ===================== */
  function editPage() {
    var btn = document.getElementById('exTry');
    if (!btn) return;
    var i18n = JSON.parse(document.getElementById('exI18n').textContent);
    var lang = document.getElementById('f-lang'), sol = document.getElementById('f-solution'), starter = document.getElementById('f-starter');
    var testsEl = document.getElementById('f-tests'), list = document.getElementById('exTests'), status = document.getElementById('exStatus');
    var preview = document.getElementById('exPreview');
    var unit = function () { return lang.value === 'python' ? '    ' : '  '; };
    [sol, starter].forEach(function (el) { SP.editor(el, unit, function () { btn.click(); }); });
    function syncPreview() { preview.parentNode.hidden = lang.value !== 'html'; }
    lang.addEventListener('change', syncPreview);
    syncPreview();
    btn.addEventListener('click', function () {
      var tests = SP.parseTests(testsEl.value, lang.value), code = sol.value.trim() ? sol.value : starter.value;
      list.innerHTML = '';
      tests.forEach(function (t, i) {
        var li = document.createElement('li');
        li.className = 'ex-test';
        li.innerHTML = '<i class="bi bi-circle ex-test__icon" aria-hidden="true"></i><span class="ex-test__name"></span><span class="visually-hidden ex-test__sr"></span><span class="ex-test__msg"></span>';
        li.querySelector('.ex-test__name').textContent = t.name;
        list.appendChild(li);
      });
      if (!tests.length) { status.className = 'ex-editor__status is-fail'; status.textContent = i18n.no_tests; return; }
      btn.disabled = true;
      status.className = 'ex-editor__status is-busy';
      status.textContent = lang.value === 'python' ? i18n.loading_python : i18n.running;
      SP.run(lang.value, code, tests, preview).then(function (r) {
        btn.disabled = false;
        var score = SP.showResults(list, tests, r, i18n), sum = SP.summary(r, score, i18n);
        status.className = 'ex-editor__status ' + sum.cls;
        status.textContent = (sol.value.trim() ? '' : i18n.with_starter + ' ') + sum.text + (r.error ? ' — ' + r.error : '');
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () { studentPage(); editPage(); });
})();
