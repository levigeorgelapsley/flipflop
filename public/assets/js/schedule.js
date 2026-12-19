/* Schedule: check every 30 seconds whether appointments changed, and offer to show the latest. */
(function () {
  'use strict';
  var box = document.querySelector('[data-schedule-stamp]');
  if (!box) return;
  var stamp = box.dataset.scheduleStamp;
  function check() {
    if (document.hidden) return;
    fetch(box.dataset.stampUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) { if (d && d.stamp !== stamp) box.hidden = false; })
      .catch(function () {});
  }
  box.querySelector('[data-reload]').addEventListener('click', function () { location.reload(); });
  setInterval(check, 30000);
  document.addEventListener('visibilitychange', check);
  window.__scheduleCheck = check;   // lets the browser tests run a check without waiting
})();
