/* Says when a task or an appointment of the signed-in person starts, or has its reminder: on every page, with a sound. */
(function () {
  'use strict';
  var h = WO.h, esc = h.esc, items = [], offset = 0, sound = null, box = null, KEY = 'woAlerts';
  // Once for each item and time, in all tabs together.
  function first(key) {
    var seen = {}; try { seen = JSON.parse(localStorage.getItem(KEY)) || {}; } catch (e) {}
    if (seen[key]) return false;
    var now = Date.now(); Object.keys(seen).forEach(function (k) { if (now - seen[k] > 8 * 864e5) delete seen[k]; }); seen[key] = now;
    try { localStorage.setItem(KEY, JSON.stringify(seen)); } catch (e) {}
    return true;
  }
  function audio() {
    var A = window.AudioContext || window.webkitAudioContext; if (!sound && A) try { sound = new A(); } catch (e) {}
    if (sound && sound.state === 'suspended') sound.resume();
    return sound;
  }
  // Browsers let a page sound only after a click or a key.
  ['pointerdown', 'keydown'].forEach(function (ev) { document.addEventListener(ev, audio, { once: true, capture: true }); });
  function chime() {
    var c = audio(); if (!c) return;
    [[880, 0], [1175, .18], [1568, .36]].forEach(function (n) {
      var o = c.createOscillator(), g = c.createGain(), t = c.currentTime + n[1];
      o.frequency.value = n[0]; g.gain.setValueAtTime(.0001, t); g.gain.exponentialRampToValueAtTime(.28, t + .02); g.gain.exponentialRampToValueAtTime(.0001, t + .55);
      o.connect(g); g.connect(c.destination); o.start(t); o.stop(t + .6);
    });
  }
  function show(it, lead) {
    if (!box) { box = document.createElement('div'); box.className = 'wo-alerts'; document.body.appendChild(box); }
    var el = document.createElement('div'); el.className = 'wo-alert'; el.setAttribute('role', 'alert');
    el.innerHTML = '<span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 9a6 6 0 1 1 12 0c0 6 2.500 7 2.500 7h-17S6 15 6 9M10 19.500a2.200 2.200 0 0 0 4 0"/></svg></span><div><small>' + esc([it.kind, it.when, lead].join(' · ')) + '</small><strong>' + esc(it.title) + '</strong><a href="' + esc(it.url) + '">Άνοιγμα</a></div><button type="button" aria-label="Κλείσιμο">×</button>';
    h.$('button', el).addEventListener('click', function () { el.remove(); });
    box.appendChild(el); chime();
    try { if (document.hidden && 'Notification' in window && Notification.permission === 'granted') { var n = new Notification(it.title, { body: [it.kind, it.when, lead].join(' · '), tag: 'wo-' + it.id }); n.onclick = function () { window.focus(); location.href = it.url; }; } } catch (e) {}
  }
  function lead(m) { return m === 1440 ? 'σε 24 ώρες' : m > 1440 ? 'σε ' + Math.round(m / 1440) + ' ημέρες' : m === 60 ? 'σε 1 ώρα' : m > 60 ? 'σε ' + m / 60 + ' ώρες' : 'σε ' + m + ' λεπτά'; }
  function tick() {
    var now = Date.now() / 1000 + offset;
    items.forEach(function (it) {
      (it.remind ? [[it.start - it.remind * 60, lead(it.remind)]] : []).concat([[it.start, 'ξεκινά τώρα']]).forEach(function (p) { if (now >= p[0] && now - p[0] < 600 && first(it.id + ':' + p[0])) show(it, p[1]); });
    });
  }
  function poll() { h.api('alerts', {}).then(function (r) { offset = r.now - Date.now() / 1000; items = r.items; tick(); }).catch(function () {}); }
  poll(); setInterval(poll, 60000); setInterval(tick, 15000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
  var bell = h.$('#wo-bell');
  if (bell) h.$('button', bell).addEventListener('click', function () {
    var say = h.$('small', bell); chime(); say.textContent = 'Αν άκουσες τον ήχο, όλα είναι έτοιμα.';
    if (!('Notification' in window) || Notification.permission === 'denied') { say.textContent += ' Οι ειδοποιήσεις του browser δεν επιτρέπονται εδώ.'; return; }
    Notification.requestPermission().then(function (p) { say.textContent += p === 'granted' ? ' Οι ειδοποιήσεις του browser είναι ενεργές.' : ' Οι ειδοποιήσεις του browser δεν ενεργοποιήθηκαν.'; });
  });
})();
