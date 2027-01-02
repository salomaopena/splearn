/* Course editor (pages/course-edit.php). The editor works without this file; it only adds comfort:
 * - warns before leaving with unsaved changes;
 * - deleting asks first (buttons with data-confirm, handled in app.js);
 * - keeps the scroll position after "add / move / delete" (the page reloads after each one);
 * - suggests the folder name (slug) from the title when creating a course;
 * - opens another course when the selector changes;
 * - shows the answer fields that match the question type in quizzes. */
(() => {
  'use strict';
  const SCROLL_KEY = 'sp.editor.scroll';

  // Course selector in the header.
  document.querySelectorAll('[data-autosubmit]').forEach(el => el.addEventListener('change', () => el.form.submit()));

  // Slug from the title (only until the slug is edited by hand).
  const slug = document.querySelector('[data-slug-from]');
  if (slug) {
    const source = document.getElementById(slug.dataset.slugFrom);
    let touched = slug.value !== '';
    slug.addEventListener('input', () => { touched = true; });
    source?.addEventListener('input', () => {
      if (touched) return;
      slug.value = source.value.normalize('NFD').replace(/[̀-ͯ]/g, '')
        .toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60);
    });
  }

  const form = document.getElementById('ed-form');
  if (!form) return;

  // Quiz questions: the fields shown depend on the type (CSS reads data-type).
  form.addEventListener('change', e => {
    if (e.target.matches('[data-qtype]')) e.target.closest('.ed-q').dataset.type = e.target.value;
  });
  // Course cover: choosing a picture sends it, unless it is too big for the server.
  form.addEventListener('change', e => {
    const input = e.target;
    if (!input.dataset.autosend || !input.files.length) return;
    if (input.files[0].size > +input.dataset.max) {
      input.value = '';
      window.alert(input.dataset.maxText);
      return;
    }
    form.requestSubmit?.(document.getElementById(input.dataset.autosend));
  });
  const state = document.getElementById('ed-state');
  let dirty = form.dataset.dirty === '1';
  let submitting = false;

  const markDirty = () => {
    if (dirty) return;
    dirty = true;
    state.textContent = state.dataset.unsaved;
    state.classList.add('is-dirty');
  };
  if (dirty) state.classList.add('is-dirty');
  form.addEventListener('input', markDirty);
  form.addEventListener('change', e => { if (e.target.type !== 'file') markDirty(); });

  form.addEventListener('submit', e => {
    const btn = e.submitter;                     // data-confirm is asked by app.js before this runs
    const fileId = btn?.dataset.needsFile;
    if (fileId && !document.getElementById(fileId).files.length) {
      e.preventDefault();
      document.getElementById(fileId).click();
      return;
    }
    submitting = true;
    if (btn && btn.value !== 'save') {
      sessionStorage.setItem(SCROLL_KEY, JSON.stringify({ path: location.pathname + location.search, y: window.scrollY }));
    }
  });

  window.addEventListener('beforeunload', e => {
    if (dirty && !submitting) {
      e.preventDefault();
      e.returnValue = '';
    }
  });

  // Errors: bring them into view. Otherwise restore the scroll position of the last structural action.
  const errors = document.getElementById('ed-errors');
  if (errors) {
    errors.focus();
    sessionStorage.removeItem(SCROLL_KEY);
    return;
  }
  try {
    const saved = JSON.parse(sessionStorage.getItem(SCROLL_KEY) || 'null');
    sessionStorage.removeItem(SCROLL_KEY);
    if (saved && saved.path === location.pathname + location.search) {
      window.scrollTo(0, saved.y);
    }
  } catch { /* nothing to restore */ }
})();
