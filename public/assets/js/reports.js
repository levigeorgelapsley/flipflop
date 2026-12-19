(function () {
  'use strict';
  var from = document.getElementById('f-from');
  var to = document.getElementById('f-to');
  if (!from || !to) return;
  function sync() {
    if (from.value) to.min = from.value; else to.removeAttribute('min');
    if (to.dataset.touched) to.dispatchEvent(new Event('input'));
  }
  from.addEventListener('input', sync);
  from.addEventListener('change', sync);
})();
