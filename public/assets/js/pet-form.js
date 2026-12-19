/* Pet form: suggest breeds already on file for the chosen animal type. */
(function () {
  'use strict';
  var type = document.querySelector('[data-breed-source]');
  var list = document.getElementById('breed-list');
  var dataEl = document.getElementById('breed-data');
  if (!type || !list || !dataEl) return;
  var breeds = JSON.parse(dataEl.textContent || '{}');

  function fill() {
    list.innerHTML = '';
    (breeds[type.value] || []).forEach(function (name) {
      var o = document.createElement('option');
      o.value = name;
      list.appendChild(o);
    });
  }
  type.addEventListener('change', fill);
  fill();
})();
