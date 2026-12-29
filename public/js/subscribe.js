(function () {
  var form = document.getElementById('subscribe-form');
  var shop = document.getElementById('shop_name');
  var phone = document.getElementById('phone');
  var momo = document.getElementById('momo_number');
  var signName = document.getElementById('sign-name');
  var signTel = document.getElementById('sign-tel');
  var chosenByHand = !!form.querySelector('[name=channel]:checked');

  // The first digits usually give the network away. Numbers can be ported, so a manual choice always wins.
  var networks = { '024': 'mtn_gh_rec', '025': 'mtn_gh_rec', '053': 'mtn_gh_rec', '054': 'mtn_gh_rec', '055': 'mtn_gh_rec', '059': 'mtn_gh_rec', '020': 'vodafone_gh_rec', '050': 'vodafone_gh_rec' };

  function digits(value) {
    var d = value.replace(/\D/g, '');
    if (d.indexOf('233') === 0 && d.length > 10) d = '0' + d.slice(3);
    return d;
  }
  function pretty(value) {
    var d = digits(value);
    return d.length === 10 ? d.slice(0, 3) + ' ' + d.slice(3, 6) + ' ' + d.slice(6) : value.trim();
  }
  function paintSign() {
    var name = shop.value.trim();
    signName.textContent = name || 'Your shop name';
    signName.classList.toggle('long', name.length > 22);
    signName.classList.toggle('longer', name.length > 40);
    signTel.textContent = 'Tel: ' + (pretty(phone.value) || '0XX XXX XXXX');
  }
  function guessNetwork() {
    var match = networks[digits(momo.value).slice(0, 3)];
    if (match && !chosenByHand) form.querySelector('[value=' + match + ']').checked = true;
  }

  shop.addEventListener('input', paintSign);
  phone.addEventListener('input', paintSign);
  momo.addEventListener('input', guessNetwork);
  [phone, momo].forEach(function (input) {
    input.addEventListener('blur', function () { input.value = pretty(input.value); });
  });
  form.querySelectorAll('[name=channel]').forEach(function (radio) {
    radio.addEventListener('change', function () { chosenByHand = true; });
  });

  var same = document.getElementById('same-number');
  same.hidden = false;
  same.addEventListener('click', function () {
    if (!phone.value.trim()) { phone.focus(); return; }
    momo.value = pretty(phone.value);
    guessNetwork();
  });

  paintSign();
})();
