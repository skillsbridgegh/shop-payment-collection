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

  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });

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
