(function () {
  // Stop double taps from sending two requests.
  document.querySelectorAll('form[data-busy]').forEach(function (form) {
    form.addEventListener('submit', function () {
      var button = form.querySelector('.btn');
      button.dataset.label = button.textContent;
      button.textContent = form.dataset.busy;
      button.disabled = true;
    });
  });
  // The browser's Back button can restore the page with the button still disabled.
  window.addEventListener('pageshow', function (event) {
    if (!event.persisted) return;
    document.querySelectorAll('.btn[disabled]').forEach(function (button) {
      button.disabled = false;
      button.textContent = button.dataset.label;
    });
  });

  // Ask before cancelling a shop.
  var modal = document.getElementById('cancel-modal');
  if (modal) {
    var chosen = null;
    var yes = modal.querySelector('[data-yes]');
    document.querySelectorAll('form[data-cancel]').forEach(function (form) {
      form.addEventListener('submit', function (event) {
        event.preventDefault();
        chosen = form;
        modal.querySelector('h2 span').textContent = form.dataset.cancel;
        modal.showModal();
      });
    });
    yes.addEventListener('click', function () {
      yes.dataset.label = yes.textContent;
      yes.textContent = 'Cancelling';
      yes.disabled = true;
      chosen.submit(); // does not fire the submit event again
    });
    modal.querySelector('[data-close]').addEventListener('click', function () { if (!yes.disabled) modal.close(); });
    // A click on the modal element itself is a click on the backdrop.
    modal.addEventListener('click', function (event) { if (event.target === modal && !yes.disabled) modal.close(); });
    // Once the request is sent, closing would wrongly suggest it was stopped.
    modal.addEventListener('cancel', function (event) { if (yes.disabled) event.preventDefault(); });
    window.addEventListener('pageshow', function (event) { if (event.persisted) modal.close(); });
  }

  // On a phone the chosen tab can be off the right edge.
  var tab = document.querySelector('.tabs [aria-current]');
  if (tab) tab.parentNode.scrollLeft = tab.offsetLeft - tab.parentNode.offsetLeft - 20;

  // The From and To boxes only matter for "Choose dates".
  var period = document.getElementById('period');
  if (period) {
    var showDates = function () {
      document.querySelectorAll('[data-dates]').forEach(function (label) {
        label.hidden = period.value !== 'dates';
        label.querySelector('input').disabled = label.hidden;
      });
    };
    period.addEventListener('change', showDates);
    window.addEventListener('pageshow', showDates);
    showDates();
  }

  // Waiting for the payment: check until Hubtel's result arrives.
  var waiting = document.querySelector('[data-poll]');
  if (waiting) {
    var started = Date.now();
    var check = function () {
      fetch(waiting.dataset.poll, { headers: { Accept: 'application/json' }, cache: 'no-store' })
        .then(function (response) { return response.json(); })
        .then(function (data) {
          if (data.status && data.status !== 'processing') { window.location.reload(); return; }
          again();
        })
        .catch(again);
    };
    var again = function () {
      var elapsed = Date.now() - started;
      if (elapsed > 120000) document.getElementById('slow').hidden = false;
      window.setTimeout(check, elapsed > 120000 ? 15000 : 4000);
    };
    again();
  }
})();
