/* Booking form: pets follow the owner, the estimate follows the services, and the time list shows only free times. */
(function () {
  'use strict';
  var form = document.querySelector('form[data-booking]');
  if (!form) return;
  var owner = form.querySelector('[data-owner]');
  var pet = form.querySelector('[data-pet]');
  var date = form.querySelector('[data-date]');
  var vet = form.querySelector('[data-vet]');
  var time = form.querySelector('[data-time]');
  var totalEl = form.querySelector('[data-total]');
  var minutesEl = form.querySelector('[data-minutes]');
  var timeHint = document.getElementById(time.id + '-hint');
  var pets = JSON.parse((document.getElementById('pets-data') || {}).textContent || '{}');
  var peso = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
  var minSlot = parseInt(form.dataset.slot, 10) || 30;

  function checked() { return Array.prototype.slice.call(form.querySelectorAll('input[name="services[]"]:checked')); }

  function fillPets() {
    if (!owner) return;
    var list = pets[owner.value] || [];
    var keep = pet.value;
    pet.innerHTML = '';
    var first = document.createElement('option');
    first.value = '';
    first.textContent = owner.value ? (list.length ? 'Choose the pet' : 'This owner has no pets yet') : 'Choose the owner first';
    pet.appendChild(first);
    list.forEach(function (p) {
      var o = document.createElement('option');
      o.value = String(p.id);
      o.textContent = p.name;
      pet.appendChild(o);
    });
    if (list.some(function (p) { return String(p.id) === keep; })) pet.value = keep;
    else if (list.length === 1) pet.value = String(list[0].id);   // one pet: choose it
  }

  function updateTotal() {
    var total = 0, mins = 0;
    checked().forEach(function (c) { total += parseFloat(c.dataset.price) || 0; mins += parseInt(c.dataset.duration, 10) || 0; });
    totalEl.textContent = peso.format(total).replace('PHP', '₱');
    minutesEl.textContent = String(Math.max(minSlot, mins));
    var err = document.getElementById('f-services-error');
    if (err && checked().length) err.textContent = '';
  }

  var pending = null;
  function loadSlots() {
    if (!date.value) return;
    var params = new URLSearchParams();
    params.set('date', date.value);
    if (vet && vet.value) params.set('vet', vet.value);
    if (pet && pet.value) params.set('pet', pet.value);
    if (form.dataset.exclude) params.set('exclude', form.dataset.exclude);
    checked().forEach(function (c) { params.append('services[]', c.value); });
    if (pending) pending.abort();
    pending = new AbortController();
    time.setAttribute('aria-busy', 'true');
    fetch(form.dataset.slotsUrl + '?' + params.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: pending.signal })
      .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
      .then(function (data) {
        var keep = time.value;
        time.innerHTML = '';
        var first = document.createElement('option');
        first.value = '';
        first.textContent = data.slots.length ? 'Choose a time' : 'No free times on this day';
        time.appendChild(first);
        data.slots.forEach(function (s) {
          var o = document.createElement('option');
          o.value = s.value;
          o.textContent = s.label;
          time.appendChild(o);
        });
        if (data.slots.some(function (s) { return s.value === keep; })) time.value = keep;
        if (timeHint) timeHint.textContent = data.message || ('Only free times are listed, for a visit of ' + data.length + ' minutes.');
        var err = document.getElementById(time.id + '-error');
        if (err && time.value) err.textContent = '';
      })
      .catch(function () { /* keep the list the server sent */ })
      .finally(function () { time.removeAttribute('aria-busy'); });
  }

  if (owner) owner.addEventListener('change', function () { fillPets(); loadSlots(); });
  if (pet) pet.addEventListener('change', loadSlots);
  date.addEventListener('change', loadSlots);
  if (vet) vet.addEventListener('change', loadSlots);
  form.addEventListener('change', function (e) {
    if (e.target.name === 'services[]') { updateTotal(); loadSlots(); }
  });
  form.addEventListener('submit', function (e) {
    if (!checked().length) {
      var err = document.getElementById('f-services-error');
      if (err) err.textContent = 'Choose at least one service.';
      e.preventDefault();
      e.stopImmediatePropagation();
      var box = form.querySelector('input[name="services[]"]');
      if (box) box.focus();
    }
  }, true);
  if (owner && owner.value && !pet.value) fillPets();
  updateTotal();
})();
