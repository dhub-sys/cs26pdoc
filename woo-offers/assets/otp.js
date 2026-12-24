(function () {
  var form = document.getElementById('otp-form'), boxes = [].slice.call(document.querySelectorAll('.wo-otp input')), hidden = form.otp, btn = form.querySelector('button');
  var expired = false, sent = false;
  var code = function () { return boxes.map(function (b) { return b.value; }).join(''); };
  function send() { if (!sent && !expired && /^\d{6}$/.test(code())) { sent = true; hidden.value = code(); form.submit(); } }
  function fill(from, text) {
    var d = text.replace(/\D/g, '');
    for (var i = 0; i < d.length && from + i < 6; i++) boxes[from + i].value = d[i];
    boxes[Math.min(from + d.length, 5)].focus();
    send();
  }
  boxes.forEach(function (b, i) {
    b.addEventListener('input', function () { var v = b.value; b.value = ''; fill(i, v); });
    b.addEventListener('focus', function () { b.select(); });
    b.addEventListener('paste', function (e) { e.preventDefault(); fill(i, e.clipboardData.getData('text')); });
    b.addEventListener('keydown', function (e) {
      if (e.key === 'Backspace' && !b.value && i) { boxes[i - 1].value = ''; boxes[i - 1].focus(); e.preventDefault(); }
      if (e.key === 'ArrowLeft' && i) { boxes[i - 1].focus(); e.preventDefault(); }
      if (e.key === 'ArrowRight' && i < 5) { boxes[i + 1].focus(); e.preventDefault(); }
    });
  });
  form.addEventListener('submit', function (e) { e.preventDefault(); send(); });
  var t = document.querySelector('.wo-timer'), bar = t.querySelector('i'), out = t.querySelector('strong'), end = Date.now() + t.dataset.left * 1000;
  (function tick() {
    var left = Math.max(0, (end - Date.now()) / 1000), s = Math.ceil(left);
    out.textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
    bar.style.width = left / t.dataset.total * 100 + '%';
    bar.className = left <= 20 ? 'is-danger' : left <= 60 ? 'is-warn' : '';
    if (left) return setTimeout(tick, 250);
    expired = true; btn.disabled = true;
    t.querySelector('span').textContent = 'Ο κωδικός έληξε. Ζήτησε νέο.';
    boxes.forEach(function (b) { b.disabled = true; });
  })();
  var r = document.getElementById('otp-resend'), label = r.textContent, at = Date.now() + r.dataset.wait * 1000;
  (function wait() {
    var w = Math.ceil((at - Date.now()) / 1000);
    r.disabled = w > 0; r.textContent = w > 0 ? label + ' (' + w + '″)' : label;
    if (w > 0) setTimeout(wait, 500);
  })();
})();
