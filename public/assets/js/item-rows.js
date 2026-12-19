/* Repeating rows (service supplies, bill items): add and remove rows without reloading. */
(function () {
  'use strict';
  var box = document.querySelector('[data-item-rows]');
  var addBtn = document.querySelector('[data-add-row]');
  if (!box || !addBtn) return;
  var counter = box.querySelectorAll('[data-item-row]').length;

  function renumber(row) {
    counter++;
    row.querySelectorAll('[id]').forEach(function (el) {
      var old = el.id;
      el.id = old.replace(/-\d+$/, '-' + counter);
      var label = row.querySelector('label[for="' + old + '"]');
      if (label) label.setAttribute('for', el.id);
    });
  }

  addBtn.addEventListener('click', function () {
    var rows = box.querySelectorAll('[data-item-row]');
    var copy = rows[rows.length - 1].cloneNode(true);
    copy.querySelectorAll('input, select').forEach(function (el) {
      if (el.tagName === 'SELECT') el.selectedIndex = 0; else el.value = el.getAttribute('data-default') || '';
    });
    renumber(copy);
    box.appendChild(copy);
    var first = copy.querySelector('select, input');
    if (first) first.focus();
    box.dispatchEvent(new CustomEvent('rows-changed', { bubbles: true }));
  });

  box.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-remove-row]');
    if (!btn) return;
    var rows = box.querySelectorAll('[data-item-row]');
    var row = btn.closest('[data-item-row]');
    if (rows.length === 1) {
      row.querySelectorAll('input, select').forEach(function (el) { if (el.tagName === 'SELECT') el.selectedIndex = 0; else el.value = ''; });
    } else {
      row.remove();
    }
    addBtn.focus();
    box.dispatchEvent(new CustomEvent('rows-changed', { bubbles: true }));
  });
})();
