// ArcNet Tracker — small, dependency-free behaviours.
(function () {
  'use strict';
  var csrf = (document.querySelector('meta[name=csrf]') || {}).content || '';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  // Selects / file inputs that save on change
  $$('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () { if (el.form) el.form.submit(); });
  });

  // Confirm before destructive forms
  $$('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.getAttribute('data-confirm'))) e.preventDefault(); });
  });

  // Close other open menus when one opens; close on outside click
  document.addEventListener('click', function (e) {
    $$('details.menu[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
  });

  // Create page: changing project reloads the form so sprint/parent lists match
  var projSel = $('[data-reload-project]');
  if (projSel) projSel.addEventListener('change', function () {
    var key = projSel.options[projSel.selectedIndex].getAttribute('data-key');
    var type = ($('#typeSel') || {}).value || 'Task';
    window.location = projSel.getAttribute('data-reload-project') + '&project=' + encodeURIComponent(key) + '&type=' + encodeURIComponent(type);
  });

  // Generate a temporary password
  $$('[data-genpw]').forEach(function (b) {
    b.addEventListener('click', function () {
      var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789', out = '', a = new Uint32Array(14);
      window.crypto.getRandomValues(a);
      for (var i = 0; i < a.length; i++) out += chars[a[i] % chars.length];
      var t = $(b.getAttribute('data-genpw')); t.value = out; t.select();
    });
  });

  // Copy issue key
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var txt = b.getAttribute('data-copy');
      if (navigator.clipboard) navigator.clipboard.writeText(txt).then(function () { var o = b.textContent; b.textContent = 'Copied'; setTimeout(function () { b.textContent = o; }, 1200); });
    });
  });

  // Focus helpers (Comment / Attach buttons)
  $$('[data-focus]').forEach(function (a) {
    a.addEventListener('click', function () { var t = $(a.getAttribute('data-focus')); if (t) setTimeout(function () { t.focus(); if (t.type === 'file') t.click(); }, 50); });
  });

  // Tabs (comments / history)
  $$('[data-tabs]').forEach(function (bar) {
    $$('button', bar).forEach(function (btn) {
      btn.addEventListener('click', function () {
        $$('button', bar).forEach(function (b) { b.classList.remove('on'); var p = document.getElementById(b.getAttribute('data-tab')); if (p) p.hidden = true; });
        btn.classList.add('on'); document.getElementById(btn.getAttribute('data-tab')).hidden = false;
      });
    });
  });

  // Edit own comment inline
  $$('[data-edit-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var body = b.closest('.c-body'); $('[data-edit]', body).hidden = false; $('[data-view]', body).hidden = true;
      $('[data-edit] textarea', body).focus();
    });
  });
  $$('[data-edit-cancel]').forEach(function (b) {
    b.addEventListener('click', function () { var body = b.closest('.c-body'); $('[data-edit]', body).hidden = true; $('[data-view]', body).hidden = false; });
  });

  // Ctrl/Cmd+Enter submits a textarea's form
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter' && e.target.tagName === 'TEXTAREA' && e.target.form) { e.preventDefault(); e.target.form.submit(); }
  });

  // Keyboard shortcuts: c = create, / = search, e = edit issue
  document.addEventListener('keydown', function (e) {
    if (e.ctrlKey || e.metaKey || e.altKey) return;
    var t = e.target.tagName; if (t === 'INPUT' || t === 'TEXTAREA' || t === 'SELECT' || e.target.isContentEditable) return;
    if (e.key === 'c' && $('#createBtn')) { window.location = $('#createBtn').href; }
    else if (e.key === '/' && $('#globalSearch')) { e.preventDefault(); $('#globalSearch').focus(); }
    else if (e.key === 'e' && $('#editBtn')) { window.location = $('#editBtn').href; }
  });

  // ------------------------------------------------ board
  var board = $('.board');
  if (!board) return;

  function refreshCounts() {
    $$('.col', board).forEach(function (col) {
      $('.count', col).textContent = $$('.cardi:not(.hide)', col).length;
    });
  }

  // filters
  var activeUids = {}, mine = false, text = '';
  var me = ($('#onlyMine') || {}).getAttribute ? $('#onlyMine').getAttribute('data-me') : '';
  function applyFilters() {
    var anyUid = Object.keys(activeUids).length > 0;
    $$('.cardi', board).forEach(function (c) {
      var uid = c.getAttribute('data-uid');
      var show = (!text || c.getAttribute('data-text').indexOf(text) !== -1)
        && (!anyUid || activeUids[uid]) && (!mine || uid === me);
      c.classList.toggle('hide', !show);
    });
    refreshCounts();
  }
  var bf = $('#boardFilter');
  if (bf) bf.addEventListener('input', function () { text = bf.value.trim().toLowerCase(); applyFilters(); });
  $$('.pf').forEach(function (b) {
    b.addEventListener('click', function () {
      var u = b.getAttribute('data-uid');
      if (activeUids[u]) delete activeUids[u]; else activeUids[u] = true;
      b.classList.toggle('on'); applyFilters();
    });
  });
  var om = $('#onlyMine');
  if (om) om.addEventListener('click', function () { mine = !mine; om.classList.toggle('on', mine); applyFilters(); });

  if (board.getAttribute('data-can-move') !== '1') return;
  var moveUrl = board.getAttribute('data-move-url');
  var dragged = null, fromCards = null, nextSib = null;

  $$('.cardi', board).forEach(function (card) {
    card.addEventListener('dragstart', function (e) {
      dragged = card; fromCards = card.parentNode; nextSib = card.nextSibling;
      card.classList.add('dragging');
      e.dataTransfer.effectAllowed = 'move';
      try { e.dataTransfer.setData('text/plain', card.getAttribute('data-id')); } catch (x) {}
    });
    card.addEventListener('dragend', function () { card.classList.remove('dragging'); $$('.col.over').forEach(function (c) { c.classList.remove('over'); }); });
  });

  $$('.col', board).forEach(function (col) {
    col.addEventListener('dragover', function (e) { if (dragged) { e.preventDefault(); col.classList.add('over'); } });
    col.addEventListener('dragleave', function (e) { if (!col.contains(e.relatedTarget)) col.classList.remove('over'); });
    col.addEventListener('drop', function (e) {
      e.preventDefault(); col.classList.remove('over');
      if (!dragged) return;
      var card = dragged; dragged = null;
      var cards = $('.cards', col);
      if (cards === fromCards) return;
      var origin = fromCards, before = nextSib;
      cards.insertBefore(card, cards.firstChild);
      card.classList.add('saving');
      refreshCounts();
      var status = col.getAttribute('data-status');
      var fd = new FormData(); fd.append('csrf', csrf); fd.append('id', card.getAttribute('data-id')); fd.append('status', status);
      fetch(moveUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
        .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Server error' }; }); })
        .then(function (res) {
          card.classList.remove('saving');
          if (!res.ok) throw new Error(res.error || 'Could not move');
          var key = $('.ikey', card); if (key) key.classList.toggle('done', status === 'Done');
        })
        .catch(function (err) {
          card.classList.remove('saving');
          origin.insertBefore(card, before && before.parentNode === origin ? before : null);
          refreshCounts();
          window.alert(err.message || 'Could not move the card.');
        });
    });
  });
})();
