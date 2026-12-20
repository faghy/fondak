/* Fondak · © Serafino Christian · GPL-2.0-or-later */
(function () {
  'use strict';
  var root = document.documentElement;
  var $ = function (sel, el) { return (el || document).querySelector(sel); };
  var $$ = function (sel, el) { return Array.prototype.slice.call((el || document).querySelectorAll(sel)); };
  var on = function (el, ev, fn) { if (el) el.addEventListener(ev, fn); };

  // Theme: auto → light → dark.
  var media = matchMedia('(prefers-color-scheme: dark)');
  function applyTheme(pref) {
    root.dataset.pref = pref;
    root.dataset.theme = pref === 'dark' || (pref === 'auto' && media.matches) ? 'dark' : 'light';
    try { localStorage.setItem('fondak-theme', pref); } catch (e) {}
  }
  $$('[data-theme-toggle]').forEach(function (btn) {
    on(btn, 'click', function () {
      var next = { auto: 'light', light: 'dark', dark: 'auto' };
      applyTheme(next[root.dataset.pref] || 'auto');
    });
  });
  on(media, 'change', function () { if (root.dataset.pref === 'auto') applyTheme('auto'); });

  // Sidebar on small screens.
  var side = $('#sidebar');
  $$('[data-toggle="sidebar"]').forEach(function (btn) {
    on(btn, 'click', function (e) { e.stopPropagation(); side.classList.toggle('open'); });
  });
  on(document, 'click', function (e) {
    if (side && side.classList.contains('open') && !side.contains(e.target)) side.classList.remove('open');
    $$('details.site[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; });
  });

  // Sidebar filter.
  on($('[data-tree-filter]'), 'input', function (e) {
    var q = e.target.value.trim().toLowerCase();
    $$('.tree details').forEach(function (group) {
      var shown = 0;
      $$('li', group).forEach(function (li) {
        var match = !q || li.textContent.toLowerCase().indexOf(q) !== -1;
        li.classList.toggle('hidden', !match);
        if (match) shown++;
      });
      group.classList.toggle('hidden', q !== '' && shown === 0);
      if (q) group.open = shown > 0;
    });
  });

  $$('[data-autosubmit]').forEach(function (el) {
    on(el, 'change', function () { el.form.requestSubmit ? el.form.requestSubmit() : el.form.submit(); });
  });

  // Confirmation for destructive actions: <button data-confirm="…">.
  var dialog = $('#confirm');
  $$('[data-confirm]').forEach(function (btn) {
    btn.disabled = btn.hasAttribute('data-needs-selection');
    on(btn, 'click', function (e) {
      if (btn.dataset.confirmed) { delete btn.dataset.confirmed; return; }
      e.preventDefault();
      $('[data-confirm-text]', dialog).textContent = btn.dataset.confirm;
      dialog.returnValue = '';
      dialog.showModal();
      dialog.onclose = function () {
        if (dialog.returnValue === 'ok') { btn.dataset.confirmed = '1'; btn.click(); }
      };
    });
  });
  if (!dialog) $$('[data-confirm]').forEach(function (b) { b.disabled = true; });

  // Row selection in the grid.
  var all = $('[data-check-all]');
  function selection() {
    var boxes = $$('input[name="keys[]"]');
    var n = boxes.filter(function (b) { return b.checked; }).length;
    $$('[data-needs-selection]').forEach(function (b) { b.disabled = n === 0; });
    $$('[data-selected-count]').forEach(function (s) { s.textContent = n; });
    if (all) all.checked = n > 0 && n === boxes.length;
  }
  on(all, 'change', function () {
    $$('input[name="keys[]"]').forEach(function (b) { b.checked = all.checked; });
    selection();
  });
  $$('input[name="keys[]"]').forEach(function (b) { on(b, 'change', selection); });
  if ($('[data-needs-selection]')) selection();

  // Row form: NULL and DEFAULT disable the value.
  $$('[data-null], [data-default]').forEach(function (box) {
    var field = $('#' + box.dataset.for);
    function sync() {
      var off = $$('[data-for="' + box.dataset.for + '"]').some(function (b) { return b.checked; });
      if (field) field.disabled = off;
    }
    on(box, 'change', sync);
    sync();
  });

  // SQL editor: Ctrl/⌘+Enter runs, Tab indents, history refills.
  var editor = $('[data-sql-editor]');
  on(editor, 'keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
      e.preventDefault();
      editor.form.requestSubmit ? editor.form.requestSubmit() : editor.form.submit();
    } else if (e.key === 'Tab' && !e.shiftKey && !e.altKey) {
      e.preventDefault();
      var s = editor.selectionStart;
      editor.setRangeText('    ', s, editor.selectionEnd, 'end');
    }
  });
  $$('[data-sql]').forEach(function (b) {
    on(b, 'click', function () { editor.value = b.dataset.sql; editor.focus(); });
  });
})();
