/* Dashboard: refresh the figures every minute while the page is open (Table 12: real-time updates). */
(function () {
  'use strict';
  var box = document.querySelector('[data-live-metrics]');
  if (!box) return;
  var src = box.getAttribute('data-src');

  function refresh() {
    if (document.hidden) return;
    fetch(src, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) {
        var type = r.headers.get('Content-Type') || '';
        if (!r.ok || type.indexOf('application/json') === -1) throw new Error('not signed in');
        return r.json();
      })
      .then(function (data) {
        Object.keys(data).forEach(function (key) {
          document.querySelectorAll('[data-metric="' + key + '"]').forEach(function (el) {
            if (el.textContent !== data[key]) el.textContent = data[key];
          });
        });
      })
      .catch(function () { /* keep the figures already shown; the next page load will sign in again */ });
  }

  setInterval(refresh, 60000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
})();
