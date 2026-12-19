/* Bill form (new bill and editing an unpaid one): line amounts, subtotal, discount, total and balance shown
   before saving, a stock check per row, and visits that follow the chosen owner. The server repeats every check. */
(function () {
  'use strict';
  var form = document.querySelector('form[data-bill]');
  if (!form) return;
  var data = JSON.parse(document.getElementById('catalogue-data').textContent || '{}');
  var visits = JSON.parse((document.getElementById('appointments-data') || {}).textContent || '{}');
  var owner = form.querySelector('[data-owner]');
  var visit = form.querySelector('[data-appointment]');
  var pet = form.querySelector('[data-bill-pet]');
  var petsByOwner = JSON.parse((document.getElementById('pets-data') || {}).textContent || '{}');
  var discount = form.querySelector('[data-discount]');
  var cash = form.querySelector('[data-cash]');
  var fmt = new Intl.NumberFormat('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  var peso = function (cents) { return (cents < 0 ? '−' : '') + '₱' + fmt.format(Math.abs(cents) / 100); };
  var cents = function (v) { var n = parseFloat(String(v).replace(/,/g, '')); return isFinite(n) ? Math.round(n * 100) : 0; };
  var errorFor = function (input) { return document.getElementById(input.id + '-error'); };

  function recalc() {
    var subtotal = 0;
    var needs = {};
    form.querySelectorAll('[data-item-row]').forEach(function (row) {
      var ref = row.querySelector('[data-ref]').value;
      var qty = parseInt(row.querySelector('[data-qty]').value, 10) || 0;
      var info = data[ref];
      var line = info ? cents(info.price) * qty : 0;
      subtotal += line;
      row.querySelector('[data-line]').textContent = peso(line);
      if (info && info.stock !== undefined) needs[ref] = (needs[ref] || 0) + qty;
    });
    // Stock note on each medication row (services' supplies are checked by the server).
    form.querySelectorAll('[data-item-row]').forEach(function (row) {
      var ref = row.querySelector('[data-ref]').value;
      var note = row.querySelector('[data-note]');
      var info = data[ref];
      note.classList.remove('is-error');
      if (!info || info.stock === undefined) { note.textContent = ''; return; }
      if (needs[ref] > info.stock) {
        note.textContent = 'Only ' + info.stock + ' ' + (Number(info.stock) === 1 ? info.unit : (info.units || info.unit)) + ' in stock.';
        note.classList.add('is-error');
      } else {
        note.textContent = info.stock + ' ' + (Number(info.stock) === 1 ? info.unit : (info.units || info.unit)) + ' in stock.';
      }
    });
    var disc = cents(discount.value);
    var discErr = errorFor(discount);
    if (disc > subtotal) {
      discErr.textContent = 'The discount cannot be more than the subtotal of ' + peso(subtotal) + '.';
      discount.setAttribute('aria-invalid', 'true');
    } else if (discErr.textContent.indexOf('subtotal') !== -1) {
      discErr.textContent = '';
      discount.removeAttribute('aria-invalid');
    }
    var total = Math.max(0, subtotal - disc);
    var paid = cash ? cents(cash.value) : (parseInt(form.getAttribute('data-paid'), 10) || 0);
    var cashErr = cash && errorFor(cash);
    if (!cash) {
      /* editing a bill: no cash field */
    } else if (paid > total) {
      cashErr.textContent = 'This is more than the total of ' + peso(total) + '. Give the change back and enter ' + peso(total) + '.';
      cash.setAttribute('aria-invalid', 'true');
    } else if (cashErr.textContent.indexOf('more than the total') !== -1) {
      cashErr.textContent = '';
      cash.removeAttribute('aria-invalid');
    }
    form.querySelector('[data-subtotal]').textContent = peso(subtotal);
    form.querySelector('[data-discount-out]').textContent = peso(-disc);
    form.querySelector('[data-total]').textContent = peso(total);
    var balance = form.querySelector('[data-balance]');
    if (balance) balance.textContent = peso(Math.max(0, total - paid));
    // Editing a part-paid bill: the total cannot go below what has been paid.
    var itemsErr = document.getElementById('items-error');
    if (!cash && paid > 0 && itemsErr) {
      var msg = peso(paid) + ' has already been paid on this bill, so its total cannot go below ' + peso(paid) + '.';
      if (total < paid) { if (itemsErr.textContent.indexOf(msg) === -1) itemsErr.textContent = msg; }
      else if (itemsErr.textContent === msg) itemsErr.textContent = '';
    }
  }

  function fillVisits() {
    var list = visits[owner.value] || [];
    var keep = visit.value;
    visit.innerHTML = '';
    var none = document.createElement('option');
    none.value = '';
    none.textContent = 'Walk-in, no appointment';
    visit.appendChild(none);
    list.forEach(function (a) {
      var o = document.createElement('option');
      o.value = String(a.id);
      o.textContent = a.label;
      visit.appendChild(o);
    });
    if (list.some(function (a) { return String(a.id) === keep; })) visit.value = keep;
    fillPets();
  }

  /* The pet list follows the owner. With a visit chosen, the pet is the visit's and cannot be changed. */
  function fillPets() {
    if (!pet) return;
    var keep = pet.value;
    var list = petsByOwner[owner.value] || [];
    pet.innerHTML = '';
    var none = document.createElement('option');
    none.value = '';
    none.textContent = 'No pet named';
    pet.appendChild(none);
    list.forEach(function (p) {
      var o = document.createElement('option');
      o.value = String(p.id);
      o.textContent = p.name;
      pet.appendChild(o);
    });
    var v = (visits[owner.value] || []).filter(function (a) { return String(a.id) === visit.value; })[0];
    if (v) {
      pet.value = String(v.pet);
      pet.disabled = true;
    } else {
      pet.disabled = false;
      if (list.some(function (p) { return String(p.id) === keep; })) pet.value = keep;
    }
  }

  if (owner) owner.addEventListener('change', fillVisits);
  if (visit) visit.addEventListener('change', fillPets);
  form.addEventListener('input', recalc);
  form.addEventListener('change', recalc);
  form.addEventListener('rows-changed', recalc);
  form.addEventListener('submit', function (e) {
    var any = Array.prototype.some.call(form.querySelectorAll('[data-ref]'), function (s) { return s.value; });
    if (!any) {
      document.getElementById('items-error').textContent = 'Add at least one service or item to bill.';
      form.querySelector('[data-ref]').focus();
      e.preventDefault();
      e.stopImmediatePropagation();
    }
  }, true);
  recalc();
})();
