(function () {
  'use strict';
  var WO = window.WO, $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); };
  // Same rounding as PHP round(): half away from zero, ignoring binary noise.
  var round = function (v, d) { var f = Math.pow(10, d === undefined ? 2 : d); var x = Number((Math.abs(v) * f).toFixed(6)); return (v < 0 ? -1 : 1) * Math.round(x) / f || 0; };
  var money = function (v) { return v.toLocaleString('el-GR', { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: 'always' }) + ' ' + WO.currency; };
  // The same rule as Packages::price(): minimum charge, then steps of the hourly price. Returns charged minutes and cost.
  var charged = function (m, r) { var min = Math.max(1, Math.floor(r.min_minutes)), step = Math.max(1, Math.floor(r.step_minutes)), b = m <= min ? min : min + Math.ceil((m - min) / step) * step; return [b, round(r.min_cost > 0 ? r.min_cost + (b - min) / 60 * r.rate : b / 60 * r.rate)]; };
  var rulesAt = function (t, place) { return place === 'onsite' ? { min_cost: t.on_min_cost, min_minutes: t.on_min_minutes, rate: t.on_rate > 0 ? t.on_rate : t.rate, step_minutes: t.on_step_minutes } : t; };
  var num = function (v) { var n = parseFloat(String(v).replace(',', '.')); return isFinite(n) ? n : 0; };

  // Wide screens: the sidebar shrinks to its icons. Narrow screens: it slides in over the page.
  var root = document.documentElement, burger = $('#wo-burger'), menu = $('#wo-menu');
  var aria = function () { burger.setAttribute('aria-expanded', String(!root.classList.contains('is-slim'))); };
  burger.addEventListener('click', function () { root.classList.add('is-anim'); var c = root.classList.toggle('is-slim'); try { localStorage.setItem('woSidebar', c ? '1' : '0'); } catch (e) {} aria(); });
  aria();
  var drawer = function (on) { root.classList.toggle('is-open', on); menu.setAttribute('aria-expanded', String(on)); };
  menu.addEventListener('click', function () { drawer(!root.classList.contains('is-open')); });
  $('#wo-shade').addEventListener('click', function () { drawer(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && root.classList.contains('is-open')) { drawer(false); menu.focus(); } });
  window.addEventListener('pageshow', function (e) { if (e.persisted) drawer(false); });

  var toastTimer;
  function toast(text, bad) { var t = $('#wo-toast'); t.textContent = text; t.className = 'wo-toast is-on' + (bad ? ' is-bad' : ''); clearTimeout(toastTimer); toastTimer = setTimeout(function () { t.className = 'wo-toast'; }, bad ? 7000 : 3000); }
  var link = function (q) { return WO.url + (WO.url.indexOf('?') < 0 ? '?' : '&') + q; };
  function api(action, body, raw) {
    var form = body instanceof FormData, headers = { 'X-WO-Token': WO.token };
    if (!form) headers['Content-Type'] = 'application/json';
    return fetch(link('a=' + action), { method: 'POST', credentials: 'same-origin', headers: headers, body: form ? body : JSON.stringify(body || {}) }).then(function (r) {
      if (raw && r.ok) return r.blob();
      return r.json().catch(function () { throw new Error('Ο διακομιστής δεν απάντησε σωστά. Δοκιμάστε ξανά.'); }).then(function (d) { if (!r.ok) { var x = new Error(d.error || 'Σφάλμα.'); x.confirm = d.confirm; throw x; } return d; });
    });
  }
  var fail = function (e) { toast(e.message === 'Failed to fetch' ? 'Δεν υπάρχει σύνδεση με τον διακομιστή.' : e.message, true); };
  function busy(btn, promise) { if (btn) btn.disabled = true; return promise.finally(function () { if (btn) btn.disabled = false; }); }

  // Filters of lists apply at once.
  document.addEventListener('change', function (e) { if (e.target.matches('[data-auto]')) e.target.form.submit(); });

  // Unsaved changes
  var dirty = false;
  function touch() { if (dirty) return; dirty = true; var d = $('#wo-dirty'); if (d) { d.dataset.old = d.textContent; d.textContent = '● Υπάρχουν αλλαγές που δεν έχουν αποθηκευτεί'; d.classList.add('is-dirty'); } }
  function clean() { dirty = false; var d = $('#wo-dirty'); if (d && d.dataset.old) { d.textContent = d.dataset.old; d.classList.remove('is-dirty'); } }
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

  // Small text editor: bold, italic, lists. The server keeps only these tags.
  function rich(ta) {
    var box = document.createElement('div'), area = document.createElement('div'), bar = document.createElement('div');
    box.className = 'wo-rich'; bar.className = 'wo-rich-bar'; area.className = 'wo-rich-area'; area.contentEditable = 'true';
    area.setAttribute('role', 'textbox'); area.setAttribute('aria-multiline', 'true');
    [['bold', '<b>B</b>', 'Έντονα'], ['italic', '<i>I</i>', 'Πλάγια'], ['insertUnorderedList', '•≡', 'Λίστα'], ['insertOrderedList', '1≡', 'Αριθμημένη λίστα']].forEach(function (c) {
      var b = document.createElement('button'); b.type = 'button'; b.innerHTML = c[1]; b.title = c[2]; b.setAttribute('aria-label', c[2]);
      b.addEventListener('mousedown', function (e) { e.preventDefault(); });
      b.addEventListener('click', function () { area.focus(); document.execCommand(c[0]); sync(); });
      bar.appendChild(b);
    });
    // Parsed in an inert document and rebuilt from allowed tags, so nothing in it can run.
    (function copy(from, to) {
      [].forEach.call(from.childNodes, function (n) {
        if (n.nodeType === 3) to.appendChild(document.createTextNode(n.data));
        else if (n.nodeType === 1) { var t = /^(P|BR|STRONG|B|EM|I|U|UL|OL|LI)$/.test(n.nodeName) ? to.appendChild(document.createElement(n.nodeName)) : to; copy(n, t); }
      });
    })(new DOMParser().parseFromString(ta.value, 'text/html').body, area);
    function sync() { ta.value = area.innerHTML.replace(/<(\/?)div>/g, '<$1p>'); ta.dispatchEvent(new Event('input', { bubbles: true })); }
    area.addEventListener('input', function (e) { e.stopPropagation(); sync(); });
    area.addEventListener('focus', function () { document.execCommand('defaultParagraphSeparator', false, 'p'); });
    area.addEventListener('paste', function (e) { e.preventDefault(); document.execCommand('insertText', false, e.clipboardData.getData('text/plain')); });
    ta.hidden = true; ta.parentNode.insertBefore(box, ta); box.appendChild(bar); box.appendChild(area); box.appendChild(ta);
  }
  $$('textarea[data-rich]').forEach(rich);

  $$('dialog').forEach(function (d) { d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('[data-close]')) d.close(); }); });

  function collect(form) {
    var out = {};
    $$('[name]', form).forEach(function (el) {
      if (el.closest('#wo-items,#wo-banks') || (el.type === 'radio' && !el.checked)) return;
      var v = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value, p = el.name.split('.');
      if (p.length > 1) (out[p[0]] = out[p[0]] || {})[p[1]] = v; else out[p[0]] = v;
    });
    return out;
  }

  // ---- Offer editor ---------------------------------------------------------------------------
  var offerForm = $('#wo-offer');
  if (offerForm) (function () {
    var O = WO.offer, items = O.items, list = $('#wo-items'), incl = offerForm.elements.incl, mode = incl.value === '1';
    var svgGrip = '<svg viewBox="0 0 24 24"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg>';
    var svgBin = '<svg viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>';

    function row(it) {
      var el = document.createElement('div'); el.className = 'wo-item'; el._it = it;
      var f = function (k, label, attr) { return '<label class="wo-field is-' + k + '"><span>' + label + '</span><input data-f="' + k + '" value="' + esc(it[k]) + '" ' + (attr || '') + '></label>'; };
      var n = 'type="number" step="any" min="0" inputmode="decimal"';
      el.innerHTML = '<div class="wo-item-main"><button type="button" class="wo-grip" title="Σύρετε ή χρησιμοποιήστε τα βελάκια για αλλαγή σειράς" aria-label="Αλλαγή σειράς">' + svgGrip + '</button>'
        + '<span class="wo-thumb">' + (it.thumb ? '<img src="' + esc(it.thumb) + '" alt="" loading="lazy">' : '') + '</span>'
        + f('name', 'Προϊόν' + (it.sku ? ' · ' + esc(it.sku) : '')) + f('qty', 'Ποσότητα', n) + f('price', 'Τιμή ' + esc(WO.currency), 'type="number" step="0.01" inputmode="decimal"') + f('disc', 'Έκπτωση %', n + ' max="100"') + f('vat', 'ΦΠΑ %', n + ' max="100"')
        + '<div class="wo-line"><span>Σύνολο</span><strong></strong></div><button type="button" class="wo-iconbtn" data-del title="Αφαίρεση" aria-label="Αφαίρεση">' + svgBin + '</button></div>'
        + '<label class="wo-field wo-item-note"><span>Σημειώσεις προϊόντος</span><textarea data-f="note" rows="2" maxlength="2000" placeholder="Προαιρετικά: επιπλέον πληροφορία που δεν υπάρχει στο site. Εμφανίζεται στο PDF.">' + esc(it.note || '') + '</textarea></label>'
        + '<div class="wo-item-place"><label class="wo-check"><input type="checkbox" data-f="brk"' + (+it.brk ? ' checked' : '') + '><span>Σε νέα σελίδα στο PDF</span></label><label class="wo-gap"><span>Απόσταση από το προηγούμενο (mm)</span><input type="number" min="0" max="200" step="1" data-f="gap" value="' + esc(it.gap == null ? 9 : it.gap) + '"' + (+it.brk ? ' disabled' : '') + '></label></div>'
        + '<details class="wo-item-more"><summary>Περιγραφή και λεπτομέρειες</summary><div class="wo-grid">' + f('sku', 'Κωδικός') + f('unit', 'Μονάδα (π.χ. τεμ., μ²)') + '</div><textarea data-f="desc">' + esc(it.desc) + '</textarea></details>';
      $('details', el).addEventListener('toggle', function () { var t = $('[data-f=desc]', el); if (!t.hidden) rich(t); }, { once: true });
      return el;
    }
    function add(it) { items.push(it); list.appendChild(row(it)); }
    function redraw() { list.innerHTML = ''; items.forEach(function (it) { list.appendChild(row(it)); }); calc(); }

    function calc() {
      var before = 0, after = 0, rates = {}, net = 0, vat = 0;
      $$('.wo-item', list).forEach(function (el) {
        var it = el._it, q = round(num(it.qty), 3), p = round(num(it.price)), d = round(Math.min(100, Math.max(0, num(it.disc)))), r = round(Math.min(100, Math.max(0, num(it.vat))));
        var line = round(q * p * (1 - d / 100));
        before += round(q * p); after += line; rates[r] = (rates[r] || 0) + line;
        $('.wo-line strong', el).textContent = money(line);
      });
      var html = '', rowHtml = function (l, v, c) { return '<div' + (c ? ' class="' + c + '"' : '') + '><span>' + l + '</span><strong>' + v + '</strong></div>'; }, disc = round(before - after);
      if (disc > 0) html += rowHtml('Αρχική αξία', money(round(before))) + rowHtml('Έκπτωση', '-' + money(disc));
      var vats = '';
      Object.keys(rates).sort(function (a, b) { return b - a; }).forEach(function (r) {
        var s = round(rates[r]), n = mode ? round(s / (1 + r / 100)) : s, v = mode ? round(s - n) : round(n * r / 100);
        net += n; vat += v; vats += rowHtml('ΦΠΑ ' + r.replace('.', ',') + '%', money(v));
      });
      $('#wo-totals').innerHTML = html + rowHtml('Καθαρή αξία', money(round(net))) + vats + rowHtml('Τελικό σύνολο', money(round(net + vat)), 'is-grand');
      list.classList.toggle('is-empty', !items.length);
      return round(net + vat);
    }
    var convert = function (price, vat, from, to) { return from === to ? price : round(to ? price * (1 + vat / 100) : price / (1 + vat / 100)); };

    function data() { var d = collect(offerForm); d.id = O.id; d.incl = mode ? 1 : 0; d.items = items; return d; }

    list.addEventListener('input', function (e) { var el = e.target.closest('.wo-item'), k = e.target.dataset.f; if (el && k) { el._it[k] = k === 'brk' ? +e.target.checked : e.target.value; if (k === 'brk') $('[data-f=gap]', el).disabled = e.target.checked; calc(); } });
    list.addEventListener('click', function (e) {
      if (!e.target.closest('[data-del]')) return;
      var el = e.target.closest('.wo-item'); items.splice(items.indexOf(el._it), 1); el.remove(); touch(); calc();
    });
    // Reordering with pointer or arrow keys
    var reorder = function () { items.length = 0; $$('.wo-item', list).forEach(function (el) { items.push(el._it); }); touch(); };
    list.addEventListener('keydown', function (e) {
      if (!e.target.closest('.wo-grip') || !/^Arrow(Up|Down)$/.test(e.key)) return;
      e.preventDefault(); var el = e.target.closest('.wo-item'), o = e.key === 'ArrowUp' ? el.previousElementSibling : el.nextElementSibling;
      if (o) { list.insertBefore(el, e.key === 'ArrowUp' ? o : o.nextSibling); e.target.closest('.wo-grip').focus(); reorder(); }
    });
    list.addEventListener('pointerdown', function (e) {
      var g = e.target.closest('.wo-grip'); if (!g) return;
      e.preventDefault(); var el = g.closest('.wo-item'); el.classList.add('is-drag'); g.setPointerCapture(e.pointerId);
      var move = function (ev) {
        var p = el.previousElementSibling, n = el.nextElementSibling, b;
        if (p && (b = p.getBoundingClientRect()) && ev.clientY < b.top + b.height / 2) list.insertBefore(el, p);
        else if (n && (b = n.getBoundingClientRect()) && ev.clientY > b.top + b.height / 2) list.insertBefore(n, el);
        else return;
        try { g.setPointerCapture(ev.pointerId); } catch (x) {}
      };
      var up = function () { document.removeEventListener('pointermove', move); document.removeEventListener('pointerup', up); document.removeEventListener('pointercancel', up); el.classList.remove('is-drag'); reorder(); };
      document.addEventListener('pointermove', move); document.addEventListener('pointerup', up); document.addEventListener('pointercancel', up);
    });

    incl.addEventListener('change', function () {
      var to = incl.value === '1';
      items.forEach(function (it) { it.price = convert(num(it.price), num(it.vat), mode, to); });
      mode = to; redraw();
    });
    offerForm.addEventListener('input', touch); offerForm.addEventListener('change', touch);
    offerForm.addEventListener('submit', function (e) {
      e.preventDefault();
      busy(e.submitter, api('save', data())).then(function (r) {
        clean();
        if (!O.id) { location.replace(link('v=offer&id=' + r.id)); return; }
        toast('Η προσφορά αποθηκεύτηκε.');
        offerForm.elements.number.value = r.number; $('h1').textContent = 'Προσφορά ' + r.number;
      }).catch(fail);
    });

    // Product picker
    var picker = $('#wo-picker'), results = $('#wo-results'), q = $('#wo-q'), cat = $('#wo-cat'), page = 1, seq = 0, timer, picked = 0;
    function resultRow(p, child) {
      return '<div class="wo-result' + (child ? ' is-child' : '') + '"><span class="wo-thumb">' + (p.thumb ? '<img src="' + esc(p.thumb) + '" alt="" loading="lazy">' : '') + '</span><div><strong>' + esc(p.name) + '</strong><small>' + esc(p.sku || '') + (p.stock ? '' : ' <em>Εξαντλημένο</em>') + '</small></div>'
        + '<span class="wo-price">' + (p.regular ? '<del>' + money(p.regular) + '</del> ' : '') + (p.variable ? 'από ' : '') + money(p.price) + '</span>'
        + '<button type="button" class="wo-btn is-small ' + (p.variable ? '' : 'is-soft') + '" data-' + (p.variable ? 'open' : 'add') + '="' + p.id + '">' + (p.variable ? 'Παραλλαγές' : '＋ Προσθήκη') + '</button></div>';
    }
    function search(more) {
      var my = ++seq; page = more ? page + 1 : 1;
      if (!more) results.classList.add('is-loading');
      api('search', { q: q.value, cat: +cat.value, page: page }).then(function (r) {
        if (my !== seq) return;
        var html = r.items.map(function (p) { return resultRow(p); }).join('') + (r.more ? '<button type="button" class="wo-btn wo-more" data-more>Περισσότερα</button>' : '');
        var old = $('[data-more]', results); if (old) old.remove();
        if (more) results.insertAdjacentHTML('beforeend', html); else { results.innerHTML = html || '<p class="wo-empty">Δεν βρέθηκαν προϊόντα.</p>'; results.scrollTop = 0; }
      }).catch(function (e) { if (my === seq) fail(e); }).finally(function () { if (my === seq) results.classList.remove('is-loading'); });
    }
    q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 250); });
    cat.addEventListener('change', function () { search(); });
    results.addEventListener('click', function (e) {
      var b = e.target.closest('button'); if (!b) return;
      if ('more' in b.dataset) return search(true);
      if (b.dataset.open) return busy(b, api('variations', { id: +b.dataset.open })).then(function (r) { b.closest('.wo-result').insertAdjacentHTML('afterend', r.items.map(function (p) { return resultRow(p, true); }).join('') || '<p class="wo-empty">Δεν υπάρχουν διαθέσιμες παραλλαγές.</p>'); b.remove(); }).catch(fail);
      busy(b, api('lines', { ids: [+b.dataset.add] })).then(function (r) {
        var it = r.items[0]; if (!it) throw new Error('Το προϊόν δεν είναι διαθέσιμο.');
        it.price = convert(it.price, it.vat, r.incl, mode); add(it); touch(); calc();
        picked++; $('#wo-picked').textContent = picked + (picked === 1 ? ' προστέθηκε' : ' προστέθηκαν'); b.textContent = '✓ Προστέθηκε';
      }).catch(fail);
    });

    var act = {
      pick: function () { picked = 0; $('#wo-picked').textContent = ''; picker.showModal(); q.focus(); search(); },
      blank: function () { add({ pid: 0, name: '', sku: '', desc: '', note: '', img: 0, url: '', unit: '', qty: 1, price: 0, disc: 0, vat: O.vat }); touch(); calc(); $('.wo-item:last-child [data-f=name]', list).focus(); },
      discount: function () { var v = prompt('Έκπτωση % σε όλες τις γραμμές:', '10'); if (v === null) return; v = Math.min(100, Math.max(0, num(v))); items.forEach(function (it) { it.disc = v; }); touch(); redraw(); },
      refresh: function (b) {
        var ids = items.map(function (i) { return +i.pid; }).filter(Boolean); if (!ids.length) return toast('Δεν υπάρχουν προϊόντα του καταστήματος στην προσφορά.');
        busy(b, api('lines', { ids: ids })).then(function (r) {
          var by = {}, changed = 0, gone = 0; r.items.forEach(function (i) { by[i.pid] = i; });
          items.forEach(function (it) { if (!+it.pid) return; var n = by[it.pid]; if (!n) { gone++; return; } var p = convert(n.price, n.vat, r.incl, mode); if (num(it.price) !== p || num(it.vat) !== n.vat) { it.price = p; it.vat = n.vat; changed++; } });
          if (changed) { touch(); redraw(); }
          toast((changed ? 'Άλλαξαν οι τιμές σε ' + changed + (changed === 1 ? ' γραμμή.' : ' γραμμές.') : 'Οι τιμές είναι ήδη ενημερωμένες.') + (gone ? ' ' + gone + ' δεν υπάρχουν πλέον στο κατάστημα.' : ''));
        }).catch(fail);
      },
      preview: function (b) {
        var d = $('#wo-preview'), f = $('iframe', d); f.hidden = true; d.showModal();
        busy(b, api('preview', data(), true)).then(function (blob) { if (f._url) URL.revokeObjectURL(f._url); f._url = URL.createObjectURL(blob); f.src = f._url; f.hidden = false; }).catch(function (e) { d.close(); fail(e); });
      },
      pdf: function () { if (dirty) return toast('Αποθηκεύστε πρώτα τις αλλαγές.', true); location.href = link('a=pdf&dl=1&id=' + O.id); },
      mail: function () {
        if (dirty) return toast('Αποθηκεύστε πρώτα τις αλλαγές.', true);
        var d = $('#wo-mail'), f = $('form', d), v = collect(offerForm), day = function (x) { return x ? x.split('-').reverse().join('/') : '—'; };
        var map = { '{number}': v.number, '{code}': v.code, '{customer}': v.customer.name, '{company}': O.company, '{title}': v.title, '{date}': day(v.offer_date), '{valid_until}': day(v.valid_until), '{total}': money(calc()) };
        var fillIn = function (s) { return s.replace(/\{\w+\}/g, function (k) { return k in map ? map[k] : k; }); };
        f.elements.to.value = v.customer.email; f.elements.subject.value = fillIn(O.mail.subject); f.elements.body.value = fillIn(O.mail.body); d.showModal();
      },
      duplicate: function (b) { if (dirty) return toast('Αποθηκεύστε πρώτα τις αλλαγές.', true); busy(b, api('duplicate', { id: O.id })).then(function (r) { location.href = r.url; }).catch(fail); },
      delete: function (b) { if (confirm('Να διαγραφεί η προσφορά; Μένει 90 ημέρες στον κάδο.')) busy(b, api('delete', { id: O.id })).then(function (r) { clean(); location.href = r.url; }).catch(fail); }
    };
    document.addEventListener('click', function (e) { var b = e.target.closest('[data-act]'); if (b) act[b.dataset.act](b); });
    $('#wo-mail form').addEventListener('submit', function (e) {
      e.preventDefault(); var f = e.target;
      busy(e.submitter, api('send', { id: O.id, to: f.elements.to.value, subject: f.elements.subject.value, body: f.elements.body.value })).then(function () { $('#wo-mail').close(); toast('Η προσφορά στάλθηκε.'); if (offerForm.elements.status.value === 'draft') offerForm.elements.status.value = 'sent'; }).catch(fail);
    });
    redraw();
  })();

  // ---- Plans and packages ----------------------------------------------------------------------
  var planForm = $('#wo-plan'), packForm = $('#wo-package');
  [planForm, packForm].forEach(function (f) { if (f) { f.addEventListener('input', touch); f.addEventListener('change', touch); } });
  if (planForm) (function () {
    var show = function () { $$('[data-modes]', planForm).forEach(function (el) { el.hidden = el.dataset.modes.split(' ').indexOf(planForm.elements.mode.value) < 0; }); };
    planForm.elements.mode.addEventListener('change', show); show();
    planForm.addEventListener('submit', function (e) { e.preventDefault(); var d = collect(planForm); d.id = +planForm.dataset.id; busy(e.submitter, api('plan_save', d)).then(function (r) { clean(); location.href = r.url; }).catch(fail); });
    var del = $('#wo-plan-delete');
    if (del) del.addEventListener('click', function () { if (confirm('Να διαγραφεί το πλάνο; Μένει 90 ημέρες στον κάδο.')) busy(del, api('plan_delete', { id: +planForm.dataset.id })).then(function (r) { clean(); location.href = r.url; }).catch(fail); });
  })();
  if (packForm) (function () {
    var P = WO.pack, T = P.terms, entryBox = $('#wo-entry'), entry = entryBox && $('form', entryBox);
    packForm.addEventListener('submit', function (e) { e.preventDefault(); var d = collect(packForm); d.id = P.id; busy(e.submitter, api('package_save', d)).then(function (r) { clean(); location.href = r.url; }).catch(fail); });
    if (!P.id) return;
    // The same rule as Packages::charge(); the server's result is the one that is kept.
    function charge() {
      var m = Math.floor(num(entry.elements.minutes.value)), out = $('#wo-charge');
      if (T.mode === 'subscription') out.textContent = 'Περιλαμβάνεται στη συνδρομή.';
      else if (T.mode === 'fixed') out.textContent = '';
      else {
        var place = entry.elements.place.value, x = charged(m, rulesAt(T, place)), visit = travel && place === 'onsite' && entry.elements.travel.checked;
        if (T.mode === 'prepaid') { x[0] += visit ? T.travel_minutes : 0; x[1] = x[0] / 60 * T.hourly; } else if (visit) x[1] += T.travel;
        out.textContent = m > 0 ? 'Χρέωση: ' + x[0] + '′ · ' + money(round(x[1])) + ' προ ΦΠΑ' : '';
      }
    }
    var timed = T.mode === 'prepaid' || T.mode === 'ongoing', travel = $('#wo-travel');
    if (entry) entry.elements.place.addEventListener('change', function () {
      // An untouched duration follows the minimum of the kind of work.
      var m = entry.elements.minutes, on = this.value === 'onsite', was = on ? T.min_minutes : T.on_min_minutes;
      if (timed && !entry.elements.id.value && num(m.value) === was) m.value = on ? T.on_min_minutes : T.min_minutes;
      if (travel) { travel.hidden = !on; entry.elements.travel.checked = on; } charge();
    });
    function open(d) {
      var f = entry.elements; $('#wo-entry-title').textContent = d ? 'Επεξεργασία εργασίας' : 'Νέα εργασία';
      f.id.value = d ? d.id : ''; f.work_date.value = d ? d.work_date : P.today; f.title.value = d ? d.title : ''; f.description.value = d ? d.description : '';
      f.place.value = d ? d.place : 'remote'; if (travel) { travel.hidden = f.place.value !== 'onsite'; f.travel.checked = !!(d && d.travel); }
      f.minutes.value = d ? d.actual : (timed ? T.min_minutes : 0); if (f.price) f.price.value = d ? d.cost : T.rate || '';
      charge(); entryBox.showModal(); f.title.focus();
    }
    entry.addEventListener('input', charge);
    function refresh(r) { $('#wo-work').innerHTML = r.html; }
    entry.addEventListener('submit', function (e) {
      e.preventDefault(); var d = collect(entry), first = !$('[data-entry]'); d.package = P.id;
      busy(e.submitter, api('entry_save', d)).then(function (r) { refresh(r); entryBox.close(); toast('Η εργασία αποθηκεύτηκε.'); if (first && !dirty) location.reload(); }).catch(fail);
    });
    var act = {
      entry: function () { open(null); },
      edit: function (b) { open(JSON.parse(b.closest('tr').dataset.entry)); },
      remove: function (b) { if (confirm('Να διαγραφεί η εργασία;')) busy(b, api('entry_delete', { package: P.id, id: JSON.parse(b.closest('tr').dataset.entry).id })).then(refresh).catch(fail); },
      pdf: function () { if (dirty) return toast('Αποθηκεύστε πρώτα τις αλλαγές.', true); location.href = link('a=package_pdf&dl=1&id=' + P.id); },
      mail: function () { if (dirty) return toast('Αποθηκεύστε πρώτα τις αλλαγές.', true); var d = $('#wo-mail'), f = $('form', d).elements; f.to.value = P.mail.to; f.subject.value = P.mail.subject; f.body.value = P.mail.body; d.showModal(); },
      delete: function (b) { if (confirm('Να διαγραφεί το πακέτο με όλες τις εργασίες του; Μένει 90 ημέρες στον κάδο.')) busy(b, api('package_delete', { id: P.id })).then(function (r) { clean(); location.href = r.url; }).catch(fail); }
    };
    document.addEventListener('click', function (e) { var b = e.target.closest('[data-pack]'); if (b) act[b.dataset.pack](b); });
    $('#wo-mail form').addEventListener('submit', function (e) { e.preventDefault(); var f = e.target.elements; busy(e.submitter, api('package_send', { id: P.id, to: f.to.value, subject: f.subject.value, body: f.body.value })).then(function () { $('#wo-mail').close(); toast('Η αναφορά στάλθηκε.'); }).catch(fail); });
  })();

  // ---- Cost estimates --------------------------------------------------------------------------
  var estForm = $('#wo-estimate');
  if (estForm) (function () {
    var E = WO.est, list = $('#wo-est-items');
    var val = function (n) { return num(estForm.elements[n].value); };
    var RATES = ['min_cost', 'min_minutes', 'rate', 'step_minutes', 'on_min_cost', 'on_min_minutes', 'on_rate', 'on_step_minutes', 'travel'];
    var price = function (m, place) { var t = {}; RATES.forEach(function (k) { t[k] = val(k); }); return charged(m, rulesAt(t, place)); };
    var hm = function (m) { return ('0' + Math.floor(m / 60)).slice(-2) + ':' + ('0' + m % 60).slice(-2); };
    var add = function (i) {
      var d = document.createElement('div'); d.className = 'wo-est-item';
      d.innerHTML = '<label class="wo-field is-title"><span>Εργασία</span><input data-i="title" maxlength="191" value="' + esc(i.title) + '"></label><label class="wo-field"><span>Τρόπος</span><select data-i="place"><option value="remote">Remote</option><option value="onsite"' + (i.place === 'onsite' ? ' selected' : '') + '>On-site</option></select></label><label class="wo-field"><span>Χρόνος (λεπτά)</span><input data-i="minutes" type="number" min="0" max="100000" step="1" value="' + esc(i.minutes || '') + '"></label><label class="wo-field"><span>Τιμή (προαιρετική)</span><input data-i="price" type="number" min="0" step="0.01" inputmode="decimal" placeholder="αυτόματα" value="' + esc(i.price) + '"></label><div class="wo-est-cost"><small></small><strong></strong></div><button type="button" class="wo-iconbtn" title="Αφαίρεση" aria-label="Αφαίρεση εργασίας"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button><label class="wo-field is-desc"><span>Περιγραφή</span><textarea data-i="description" rows="2">' + esc(i.description) + '</textarea></label>';
      $('button', d).addEventListener('click', function () { d.remove(); touch(); draw(); }); list.appendChild(d); return d;
    };
    var read = function (d) { var o = {}; $$('[data-i]', d).forEach(function (i) { o[i.dataset.i] = i.value; }); return o; };
    function draw() {
      var net = 0, time = 0;
      $$('.wo-est-item', list).forEach(function (d) {
        var i = read(d), m = Math.floor(num(i.minutes)), x = i.price !== '' ? [m, round(num(i.price))] : m > 0 ? price(m, i.place) : [0, 0];
        net += x[1]; time += x[0]; $('.wo-est-cost small', d).textContent = x[0] ? 'χρέωση ' + hm(x[0]) : ''; $('.wo-est-cost strong', d).textContent = money(x[1]);
      });
      var travel = round(Math.floor(val('visits')) * val('travel')); net = round(net + travel); var vat = round(net * val('vat_rate') / 100);
      $('#wo-est-sum').innerHTML = [['Χρόνος', hm(time)]].concat(travel ? [['Μετάβαση', money(travel)]] : [], [['Καθαρή αξία', money(net)], ['ΦΠΑ', money(vat)], ['Σύνολο', money(round(net + vat))]]).map(function (r) { return '<div><span>' + r[0] + '</span><strong>' + esc(r[1]) + '</strong></div>'; }).join('');
    }
    (E.items.length ? E.items : [{}]).forEach(add); draw();
    estForm.addEventListener('input', function () { touch(); draw(); }); estForm.addEventListener('change', touch);
    // The first on-site job means a visit.
    list.addEventListener('change', function (e) { var v = estForm.elements.visits; if (e.target.dataset.i === 'place' && e.target.value === 'onsite' && !num(v.value)) v.value = 1; draw(); });
    estForm.elements.plan_id.addEventListener('change', function () {
      var p = E.plans[this.value]; if (!p) return;
      RATES.forEach(function (k) { estForm.elements[k].value = p[k]; });
      // A fixed price goes to a job that has neither time nor price yet.
      $$('.wo-est-item', list).forEach(function (d) { var f = $('[data-i=price]', d); if (p.price !== null && !f.value && !$('[data-i=minutes]', d).value) f.value = p.price; });
      draw();
    });
    estForm.addEventListener('submit', function (e) { e.preventDefault(); var d = collect(estForm); d.id = E.id; d.items = $$('.wo-est-item', list).map(read); busy(e.submitter, api('estimate_save', d)).then(function (r) { clean(); location.href = r.url; }).catch(fail); });
    var act = {
      add: function () { $('input', add({})).focus(); touch(); },
      pdf: function () { if (dirty) return toast('Αποθηκεύστε πρώτα τις αλλαγές.', true); if (!E.items.length) return toast('Προσθέστε πρώτα τις εργασίες με τον χρόνο ή την τιμή τους.', true); location.href = link('a=estimate_pdf&dl=1&id=' + E.id); },
      mail: function () { if (dirty) return toast('Αποθηκεύστε πρώτα τις αλλαγές.', true); if (!E.items.length) return toast('Προσθέστε πρώτα τις εργασίες με τον χρόνο ή την τιμή τους.', true); var d = $('#wo-mail'), f = $('form', d).elements; f.to.value = E.mail.to; f.subject.value = E.mail.subject; f.body.value = E.mail.body; d.showModal(); },
      delete: function (b) { if (confirm('Να διαγραφεί το αίτημα; Μένει 90 ημέρες στον κάδο.')) busy(b, api('estimate_delete', { id: E.id })).then(function (r) { clean(); location.href = r.url; }).catch(fail); }
    };
    document.addEventListener('click', function (e) { var b = e.target.closest('[data-est]'); if (b) act[b.dataset.est](b); });
    if (E.id) $('#wo-mail form').addEventListener('submit', function (e) { e.preventDefault(); var f = e.target.elements; busy(e.submitter, api('estimate_send', { id: E.id, to: f.to.value, subject: f.subject.value, body: f.body.value })).then(function () { $('#wo-mail').close(); toast('Η εκτίμηση στάλθηκε.'); if (estForm.elements.status.value === 'draft') estForm.elements.status.value = 'sent'; }).catch(fail); });
  })();

  // ---- Maintenance contracts -------------------------------------------------------------------
  var conForm = $('#wo-contract');
  if (conForm) (function () {
    var C = WO.con, list = $('#wo-routine'), workBox = $('#wo-workbox'), notes = $('#wo-report'), saving = Promise.resolve(), typed = false;
    var addRow = function (r) {
      var d = document.createElement('div'); d.className = 'wo-routine';
      d.innerHTML = '<label class="wo-field"><span>Εργασία</span><input data-i="title" maxlength="191" value="' + esc(r.title) + '"></label><label class="wo-field"><span>Κατηγορία</span><select data-i="category">' + Object.keys(C.categories).map(function (k) { return '<option value="' + k + '"' + (k === r.category ? ' selected' : '') + '>' + esc(C.categories[k]) + '</option>'; }).join('') + '</select></label><label class="wo-field"><span>Τρόπος</span><select data-i="place"><option value="remote">Remote</option><option value="onsite"' + (r.place === 'onsite' ? ' selected' : '') + '>On-site</option></select></label><button type="button" class="wo-iconbtn" title="Αφαίρεση" aria-label="Αφαίρεση πάγιας εργασίας"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button>';
      $('button', d).addEventListener('click', function () { d.remove(); touch(); }); list.appendChild(d); return d;
    };
    C.routine.forEach(addRow);
    conForm.addEventListener('input', touch); conForm.addEventListener('change', touch);
    conForm.addEventListener('submit', function (e) {
      e.preventDefault(); var d = collect(conForm); d.id = C.id; d.month = C.month;
      d.routine = $$('.wo-routine', list).map(function (r) { var o = {}; $$('[data-i]', r).forEach(function (i) { o[i.dataset.i] = i.value; }); return o; });
      busy(e.submitter, keep().then(function () { return api('contract_save', d); })).then(function (r) { clean(); location.href = r.url; }).catch(fail);
    });
    // The texts of the month save themselves; everything that uses them waits for that.
    function keep() {
      if (!typed) return saving;
      typed = false;
      var d = { contract: C.id, month: C.month, summary: $('[name=summary]', notes).value, next: $('[name=next]', notes).value };
      saving = saving.catch(function () {}).then(function () { return api('contract_report', d); });
      saving.catch(function () { typed = true; });
      return saving;
    }
    if (notes) {
      notes.addEventListener('input', function () { typed = true; });
      notes.addEventListener('change', function () { keep().then(function () { toast('Τα κείμενα αποθηκεύτηκαν.'); }).catch(fail); });
      window.addEventListener('beforeunload', function (e) { if (typed) { e.preventDefault(); e.returnValue = ''; } });
    }
    var show = function (r) { $('#wo-monthly').innerHTML = r.html; };
    var work = function (b) { return JSON.parse(b.closest('tr').dataset.work); };
    var send = function (b, action, d) { d.contract = C.id; d.month = C.month; return busy(b, api(action, d)).then(show); };
    function open(w) {
      var f = $('form', workBox).elements; $('#wo-work-title').textContent = w ? 'Επεξεργασία εργασίας' : 'Νέα εργασία';
      w = w || { id: '', title: '', work_date: C.day, category: 'updates', place: 'remote', status: 'done', minutes: '', description: '' };
      ['id', 'title', 'work_date', 'category', 'place', 'status', 'description'].forEach(function (k) { f[k].value = w[k]; }); f.minutes.value = w.minutes || '';
      workBox.showModal(); f.title.focus();
    }
    if (workBox) $('form', workBox).addEventListener('submit', function (e) {
      e.preventDefault(); var d = collect(e.target);
      send(e.submitter, 'work_save', d).then(function () { workBox.close(); toast(d.work_date.slice(0, 7) === C.month ? 'Η εργασία αποθηκεύτηκε.' : 'Η εργασία μπήκε στον μήνα ' + d.work_date.slice(5, 7) + '/' + d.work_date.slice(0, 4) + '.'); }).catch(fail);
    });
    var act = {
      add: function () { $('input', addRow({ category: 'updates' })).focus(); touch(); },
      work: function () { open(null); },
      edit: function (b) { open(work(b)); },
      done: function (b) { send(b, 'work_done', { id: work(b).id }).catch(fail); },
      remove: function (b) { if (confirm('Να διαγραφεί η εργασία;')) send(b, 'work_delete', { id: work(b).id }).catch(fail); },
      routine: function (b) { if (dirty) return toast('Αποθηκεύστε πρώτα τις αλλαγές.', true); send(b, 'contract_routine', {}).then(function () { toast('Οι πάγιες εργασίες προστέθηκαν ως εκκρεμείς.'); }).catch(fail); },
      pdf: function () { if (dirty) return toast('Αποθηκεύστε πρώτα τις αλλαγές.', true); keep().then(function () { location.href = link('a=contract_pdf&dl=1&id=' + C.id + '&m=' + C.month); }).catch(fail); },
      mail: function () {
        if (dirty) return toast('Αποθηκεύστε πρώτα τις αλλαγές.', true);
        var k = $('#wo-monthly .wo-kpis').dataset, d = $('#wo-mail'), f = $('form', d).elements, note = $('#wo-mail-planned');
        if (!+k.count) return toast('Δεν υπάρχουν ολοκληρωμένες εργασίες σε αυτόν τον μήνα.', true);
        note.hidden = !+k.planned; note.textContent = +k.planned === 1 ? 'Μία εργασία εκκρεμεί και δεν θα εμφανιστεί στην αναφορά.' : k.planned + ' εργασίες εκκρεμούν και δεν θα εμφανιστούν στην αναφορά.';
        f.to.value = C.mail.to; f.subject.value = C.mail.subject; f.body.value = C.mail.body; d.showModal();
      },
      delete: function (b) { if (confirm('Να διαγραφεί το συμβόλαιο με όλες τις εργασίες του; Μένει 90 ημέρες στον κάδο.')) busy(b, api('contract_delete', { id: C.id })).then(function (r) { clean(); typed = false; location.href = r.url; }).catch(fail); }
    };
    document.addEventListener('click', function (e) { var b = e.target.closest('[data-con]'); if (b) act[b.dataset.con](b); });
    if (C.id) $('#wo-mail form').addEventListener('submit', function (e) {
      e.preventDefault(); var f = e.target.elements;
      busy(e.submitter, keep().then(function () { return api('contract_send', { id: C.id, month: C.month, to: f.to.value, subject: f.subject.value, body: f.body.value }); })).then(function (r) { $('#wo-mail').close(); toast('Η αναφορά στάλθηκε.'); var s = $('#wo-sent'); s.textContent = r.sent; s.classList.add('is-accepted'); }).catch(fail);
    });
  })();

  // ---- Settings -------------------------------------------------------------------------------
  var setForm = $('#wo-settings');
  if (setForm) (function () {
    var show = function () { var k = location.hash.slice(1); if (!$('[data-panel="' + CSS.escape(k) + '"]')) k = 'company'; $$('[data-panel]').forEach(function (p) { p.hidden = p.dataset.panel !== k; }); $$('[data-tab]').forEach(function (t) { t.classList.toggle('is-active', t.dataset.tab === k); t.setAttribute('aria-selected', t.dataset.tab === k); }); };
    $$('[data-tab]').forEach(function (t) { t.addEventListener('click', function (e) { e.preventDefault(); history.replaceState(null, '', '#' + t.dataset.tab); show(); }); });
    window.addEventListener('hashchange', show); show();
    var banks = $('#wo-banks');
    var addBank = function (b) {
      var d = document.createElement('div'); d.className = 'wo-bank';
      d.innerHTML = [['name', 'Τράπεζα'], ['iban', 'IBAN'], ['beneficiary', 'Δικαιούχος']].map(function (f) { return '<label class="wo-field"><span>' + f[1] + '</span><input data-b="' + f[0] + '" value="' + esc(b[f[0]]) + '"></label>'; }).join('') + '<button type="button" class="wo-btn is-small is-danger">Αφαίρεση</button>';
      $('button', d).addEventListener('click', function () { d.remove(); touch(); }); banks.appendChild(d); return d;
    };
    WO.banks.forEach(addBank);
    $('#wo-bank-add').addEventListener('click', function () { $('input', addBank({})).focus(); touch(); });
    $$('[data-logo]').forEach(function (el) {
      var file = $('input[type=file]', el), img = $('img', el);
      file.addEventListener('change', function (e) {
        e.stopPropagation(); if (!file.files[0]) return;
        var fd = new FormData(); fd.append('kind', el.dataset.logo); fd.append('file', file.files[0]);
        busy(file, api('upload', fd)).then(function (r) { img.src = r.url; el.classList.add('has-image'); toast('Η εικόνα αποθηκεύτηκε.'); }).catch(fail).finally(function () { file.value = ''; });
      });
      file.addEventListener('input', function (e) { e.stopPropagation(); });
      $('[data-remove-logo]', el).addEventListener('click', function (e) { if (confirm('Να αφαιρεθεί η εικόνα;')) busy(e.target, api('remove_logo', { kind: el.dataset.logo })).then(function () { img.removeAttribute('src'); el.classList.remove('has-image'); }).catch(fail); });
    });
    setForm.addEventListener('input', touch); setForm.addEventListener('change', touch);
    var values = function () { var d = collect(setForm); d.banks = $$('.wo-bank', banks).map(function (b) { var o = {}; $$('[data-b]', b).forEach(function (i) { o[i.dataset.b] = i.value; }); return o; }); return d; };
    WO.settings = values;
    if ($('#wo-ip-add')) $('#wo-ip-add').addEventListener('click', function (e) {
      var f = setForm.elements.ip_list, ip = e.target.dataset.ip;
      if (f.value.split('\n').some(function (l) { return l.replace(/#.*/, '').trim() === ip; })) { toast('Υπάρχει ήδη στη λίστα.'); return; }
      f.value = (f.value.trim() ? f.value.trim() + '\n' : '') + ip; touch();
    });
    // Cover thumbnails follow the colours as they are picked.
    var covers = $('.wo-covers'), tint = function (c) { return '#' + [1, 3, 5].map(function (i) { return ('0' + Math.round(255 - (255 - parseInt(c.substr(i, 2), 16)) * 0.22).toString(16)).slice(-2); }).join(''); };
    var paint = function () { var a = setForm.elements.accent.value; covers.style.setProperty('--c-a', a); covers.style.setProperty('--c-t', tint(a)); covers.style.setProperty('--c-o', setForm.elements.on_accent.value); };
    setForm.elements.accent.addEventListener('input', paint); setForm.elements.on_accent.addEventListener('input', paint);
    $('#wo-cover-view').addEventListener('click', function (e) {
      var d = $('#wo-preview'), f = $('iframe', d); f.hidden = true; d.showModal();
      busy(e.target, api('cover', values(), true)).then(function (blob) { if (f._url) URL.revokeObjectURL(f._url); f._url = URL.createObjectURL(blob); f.src = f._url; f.hidden = false; }).catch(function (x) { d.close(); fail(x); });
    });
    // Sensitive changes are saved after the password is typed once more.
    var box = $('#wo-confirm'), pass = $('input', box), pending = null;
    var ask = function (what, d, done) { pending = [d, done]; $('[data-what]', box).textContent = what.join(', '); pass.value = ''; $('[data-bad]', box).hidden = true; box.showModal(); pass.focus(); };
    $('form', box).addEventListener('submit', function (e) {
      e.preventDefault(); if (!pending) return;
      busy($('[type=submit]', box), api('settings', Object.assign({}, pending[0], { password: pass.value }))).then(function () { var done = pending[1]; pending = null; pass.value = ''; box.close(); done(); }).catch(function (x) { var bad = $('[data-bad]', box); bad.textContent = x.message; bad.hidden = false; pass.select(); });
    });
    setForm.addEventListener('submit', function (e) {
      e.preventDefault(); var btn = e.submitter, d = values(), done = function () { clean(); toast('Οι ρυθμίσεις αποθηκεύτηκαν.'); };
      busy(btn, api('settings', d)).then(done).catch(function (x) { if (x.confirm) ask(x.confirm, d, done); else fail(x); });
    });
  })();
  if ($('#wo-trash')) $('#wo-trash').addEventListener('click', function (e) {
    var b = e.target.closest('[data-trash]'), k = b && b.dataset.trash;
    if (!b || (k === 'purge' && !confirm('Να διαγραφεί οριστικά; Δεν επανέρχεται.'))) return;
    busy(b, api('trash_' + k, { id: +b.dataset.id })).then(function () { b.closest('tr').remove(); toast(k === 'restore' ? 'Επανήλθε στη θέση του.' : 'Διαγράφηκε οριστικά.'); }).catch(fail);
  });
  // For desk.js, which loads after this file.
  WO.h = { $: $, $$: $$, esc: esc, num: num, round: round, money: money, api: api, busy: busy, toast: toast, fail: fail, link: link, touch: touch, clean: clean, collect: collect };
})();
