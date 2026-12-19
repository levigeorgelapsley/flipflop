/* Paws, Beaks & Hooves: shared page behaviour, on top of Bootstrap's bundled JS. */
(function () {
  'use strict';

  // ---------- Navigation drawer (phone width): Bootstrap offcanvas ----------
  // Bootstrap opens and closes it, traps focus and closes on Escape; this keeps the Menu button's state announced.
  var drawer = document.getElementById('sidebar');
  var menuBtn = document.querySelector('[data-bs-target="#sidebar"][data-bs-toggle]');
  if (drawer && menuBtn) {
    drawer.addEventListener('shown.bs.offcanvas', function () { menuBtn.setAttribute('aria-expanded', 'true'); });
    drawer.addEventListener('hidden.bs.offcanvas', function () { menuBtn.setAttribute('aria-expanded', 'false'); });
  }

  // ---------- Inline validation ----------
  function labelOf(el) {
    return el.getAttribute('data-label') || 'value';
  }

  function messageFor(el) {
    var v = el.value.trim();
    var label = labelOf(el);
    var custom = el.getAttribute('data-msg');
    if (el.required && v === '') {
      if (el.tagName === 'SELECT') return 'Choose the ' + label + '.';
      if (el.type === 'file') return 'Choose a file for the ' + label + '.';
      return 'Enter the ' + label + '.';
    }
    if (v === '') return '';
    if (el.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) return 'Enter an email address like name@example.com.';
    if (el.type === 'tel' && !/^\+?[0-9][0-9 \-()]{6,18}$/.test(v)) return 'Enter a phone number using digits, like 0917 123 4567.';
    var max = el.getAttribute('maxlength');
    if (max && v.length > +max) return 'Keep the ' + label + ' to ' + max + ' characters or fewer.';
    var minlen = el.getAttribute('minlength');
    if (minlen && v.length < +minlen) return custom || ('The ' + label + ' needs at least ' + minlen + ' characters.');
    if (el.type === 'number' || el.hasAttribute('data-money')) {
      var n = Number(v.replace(/,/g, ''));
      if (isNaN(n)) return 'Enter the ' + label + ' as a number.';
      if (el.step === '1' && Math.floor(n) !== n) return 'Enter the ' + label + ' as a whole number.';
      if (el.min !== '' && n < Number(el.min)) return 'The ' + label + ' must be at least ' + el.min + '.';
      if (el.max !== '' && n > Number(el.max)) return 'The ' + label + ' must be ' + el.max + ' or less.';
    }
    if (el.type === 'date') {
      if (el.min && v < el.min) return el.getAttribute('data-msg-min') || ('The ' + label + ' cannot be before ' + el.min + '.');
      if (el.max && v > el.max) return el.getAttribute('data-msg-max') || ('The ' + label + ' cannot be after ' + el.max + '.');
    }
    var pattern = el.getAttribute('data-pattern');
    if (pattern && !new RegExp('^(?:' + pattern + ')$').test(v)) return custom || ('The ' + label + ' is not valid.');
    var match = el.getAttribute('data-match');
    if (match) {
      var other = document.getElementById(match);
      if (other && other.value !== el.value) return 'The two passwords do not match.';
    }
    return '';
  }

  function show(el, msg) {
    var slot = document.getElementById(el.id + '-error');
    var wrap = el.closest('.field');
    if (slot) slot.textContent = msg;
    if (msg) {
      el.setAttribute('aria-invalid', 'true');
      el.classList.add('is-invalid');
      if (wrap) wrap.classList.add('has-error');
    } else {
      el.removeAttribute('aria-invalid');
      el.classList.remove('is-invalid');
      if (wrap) wrap.classList.remove('has-error');
    }
  }

  function fields(form) {
    return Array.prototype.filter.call(form.querySelectorAll('input, select, textarea'), function (el) {
      return el.id && el.type !== 'hidden' && el.type !== 'submit' && !el.disabled && document.getElementById(el.id + '-error');
    });
  }

  document.querySelectorAll('form[data-validate]').forEach(function (form) {
    form.setAttribute('novalidate', '');
    fields(form).forEach(function (el) {
      // Fields that already show a server error are re-checked as the user types.
      if (el.getAttribute('aria-invalid') === 'true') el.dataset.touched = '1';
      el.addEventListener('blur', function () {
        if (el.value.trim() !== '' || el.dataset.touched) {
          el.dataset.touched = '1';
          show(el, messageFor(el));
        }
      });
      el.addEventListener('input', function () {
        if (el.dataset.touched) show(el, messageFor(el));
      });
      el.addEventListener('change', function () {
        el.dataset.touched = '1';
        show(el, messageFor(el));
      });
    });
    form.addEventListener('submit', function (e) {
      var firstBad = null;
      fields(form).forEach(function (el) {
        el.dataset.touched = '1';
        var msg = messageFor(el);
        show(el, msg);
        if (msg && !firstBad) firstBad = el;
      });
      if (firstBad) {
        e.preventDefault();
        e.stopImmediatePropagation();
        firstBad.focus();
      }
    });
  });

  // ---------- Confirmation dialog (no browser pop-ups) ----------
  var dialog = null;
  function confirmDialog(message, actionLabel, onYes) {
    if (!dialog) {
      dialog = document.createElement('dialog');
      dialog.className = 'confirm';
      dialog.setAttribute('aria-labelledby', 'confirm-text');
      dialog.innerHTML = '<p id="confirm-text"></p><div class="form-actions">' +
        '<button type="button" class="btn btn-primary" data-yes></button>' +
        '<button type="button" class="btn btn-secondary" data-no>Go back</button></div>';
      document.body.appendChild(dialog);
      dialog.querySelector('[data-no]').addEventListener('click', function () { dialog.close(); });
    }
    dialog.querySelector('#confirm-text').textContent = message;
    var yes = dialog.querySelector('[data-yes]');
    yes.textContent = actionLabel;
    var fresh = yes.cloneNode(true);
    yes.parentNode.replaceChild(fresh, yes);
    fresh.addEventListener('click', function () { dialog.close(); onYes(); });
    dialog.showModal();
    fresh.focus();
  }

  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (form.dataset.confirmed) return;
      e.preventDefault();
      confirmDialog(form.getAttribute('data-confirm'), form.getAttribute('data-confirm-label') || 'Yes, continue', function () {
        form.dataset.confirmed = '1';
        if (form.requestSubmit) form.requestSubmit(); else form.submit();
      });
    });
  });

  // ---------- Prevent double submits ----------
  document.querySelectorAll('form').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (e.defaultPrevented) return;
      var btn = form.querySelector('button[type="submit"].btn-primary');
      if (btn) {
        setTimeout(function () { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }, 0);
      }
    });
  });
  // A page brought back from the browser's history must not keep a busy button.
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return;
    document.querySelectorAll('button[aria-busy="true"]').forEach(function (b) { b.disabled = false; b.removeAttribute('aria-busy'); });
  });

  // ---------- Focus the error summary after a failed submit ----------
  var focusMe = document.querySelector('[data-focus-on-load]');
  if (focusMe) {
    var firstInvalid = document.querySelector('[aria-invalid="true"]');
    (firstInvalid || focusMe).focus();
  }

  // ---------- Print buttons ----------
  document.querySelectorAll('[data-print]').forEach(function (b) {
    b.addEventListener('click', function () { window.print(); });
  });

  // ---------- Auto-submit filters when a select changes ----------
  document.querySelectorAll('form[data-autosubmit] select').forEach(function (s) {
    s.addEventListener('change', function () { s.form.submit(); });
  });

  // ---------- Filters toggle (phone width): the list comes first, the form opens on request ----------
  document.querySelectorAll("[data-filters-toggle]").forEach(function (btn) {
    var form = document.getElementById(btn.getAttribute("aria-controls"));
    if (!form) return;
    btn.addEventListener("click", function () {
      var open = !form.classList.contains("is-open");
      form.classList.toggle("is-open", open);
      btn.setAttribute("aria-expanded", open ? "true" : "false");
      if (open) { var first = form.querySelector("input:not([type=hidden]), select"); if (first) first.focus(); }
    });
  });

  // ---------- Scrolling tab bars: the current tab in view, a fade on any edge that hides more ----------
  document.querySelectorAll("[data-scroll-tabs]").forEach(function (bar) {
    var current = bar.querySelector("[aria-current]");
    if (current && bar.scrollWidth > bar.clientWidth) {
      bar.scrollLeft = Math.max(0, current.offsetLeft - (bar.clientWidth - current.offsetWidth) / 2);
    }
    function edges() {
      var max = bar.scrollWidth - bar.clientWidth;
      bar.classList.toggle("more-before", bar.scrollLeft > 2);
      bar.classList.toggle("more-after", bar.scrollLeft < max - 2);
    }
    edges();
    bar.addEventListener("scroll", edges, { passive: true });
    window.addEventListener("resize", edges);
  });
})();
