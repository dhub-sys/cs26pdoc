/* Customers, renewals, schedule, search and charts. Uses the helpers of app.js. */
(function () {
  'use strict';
  var H = WO.h, $ = H.$, $$ = H.$$, esc = H.esc, num = H.num, money = H.money, api = H.api, busy = H.busy, toast = H.toast, fail = H.fail, touch = H.touch, clean = H.clean, collect = H.collect;
  var query = new URLSearchParams(location.search);
  // Loads the page again where it stood; what happened is said on the new one.
  var reload = function (text) { clean(); try { sessionStorage.setItem('woKept', JSON.stringify({ y: scrollY, text: typeof text === 'string' ? text : '' })); } catch (e) {} location.reload(); };
  var kept = null; try { kept = JSON.parse(sessionStorage.getItem('woKept')); sessionStorage.removeItem('woKept'); } catch (e) {} if (kept) { scrollTo(0, kept.y); if (kept.text) toast(kept.text); }
  var team = {}; WO.team.forEach(function (u) { team[u.id] = u; });
  var fold = function (s) { return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/ς/g, 'σ'); };
  /* Dates as yyyy-mm-dd, counted in UTC so that daylight saving never moves a day. */
  var ms = function (d) { return Date.parse(d + 'T00:00:00Z'); }, iso = function (t) { return new Date(t).toISOString().slice(0, 10); };
  var dmy = function (d) { return d ? d.split('-').reverse().join('/') : ''; };
  var set = function (form, d) { Object.keys(d).forEach(function (k) { var f = form.elements[k]; if (!f || !f.type) return; if (f.type === 'checkbox') f.checked = !!+d[k]; else f.value = d[k] == null ? '' : d[k]; }); };
  var debounce = function (fn, t) { var h; return function () { var a = arguments, me = this; clearTimeout(h); h = setTimeout(function () { fn.apply(me, a); }, t); }; };

  // ---- Fields that find a customer ------------------------------------------------------------
  $$('[data-client],[name="customer.name"]').forEach(function (el) {
    var form = el.form, doc = el.name === 'customer.name', box = document.createElement('div'), seq = 0, items = [], at = -1;
    box.className = 'wo-suggest'; box.hidden = true; box.setAttribute('role', 'listbox'); el.parentNode.classList.add('has-suggest'); el.after(box);
    el.setAttribute('autocomplete', 'off'); el.setAttribute('role', 'combobox'); el.setAttribute('aria-expanded', 'false');
    var show = function (on) { box.hidden = !on; el.setAttribute('aria-expanded', String(on)); at = -1; };
    var pick = function (c) {
      el.value = c.name; form.elements.client_id.value = c.id; show(false);
      if (doc) { Object.keys(c).forEach(function (k) { var f = form.elements['customer.' + k]; if (f) f.value = c[k]; }); touch(); }
      el.dispatchEvent(new CustomEvent('client', { detail: c }));
    };
    var ask = debounce(function () {
      var n = ++seq, q = el.value.trim(); if (!q) { show(false); return; }
      api('client_find', { q: q }).then(function (r) {
        if (n !== seq || document.activeElement !== el) return; items = r.items;
        box.innerHTML = items.map(function (c, i) { return '<div role="option" data-n="' + i + '"><strong>' + esc(c.name) + '</strong><small>' + esc([c.vat_no, c.contact, c.phone].filter(Boolean).join(' · ')) + '</small></div>'; }).join(''); show(items.length > 0);
      }).catch(function () {});
    }, 180);
    el.addEventListener('input', function () { form.elements.client_id.value = 0; ask(); });
    el.addEventListener('blur', function () { seq++; show(false); });
    el.addEventListener('keydown', function (e) {
      if (box.hidden) return; var o = $$('[role=option]', box);
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); at = (at + (e.key === 'ArrowDown' ? 1 : -1) + o.length) % o.length; o.forEach(function (x, i) { x.classList.toggle('is-on', i === at); }); }
      else if (e.key === 'Enter' && at >= 0) { e.preventDefault(); pick(items[at]); }
      else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); show(false); }
    });
    box.addEventListener('mousedown', function (e) { e.preventDefault(); var o = e.target.closest('[role=option]'); if (o) pick(items[+o.dataset.n]); });
  });

  // ---- Search and creation --------------------------------------------------------------------
  (function () {
    var d = $('#wo-cmd'), input = $('input', d), list = $('#wo-cmd-list'), onlyNew = false, shown = [], at = 0, seq = 0;
    var draw = function (items) {
      shown = items; at = 0; var g = '';
      list.innerHTML = items.map(function (c, i) { var h = c.g !== g ? '<h3>' + esc(c.g) + '</h3>' : ''; g = c.g; return h + '<a role="option" id="wo-cmd-' + i + '" data-n="' + i + '" href="' + esc(c.u) + '"><strong>' + esc(c.t) + '</strong><small>' + esc(c.h || '') + '</small></a>'; }).join('') || '<p class="wo-empty">Δεν βρέθηκε κάτι.</p>';
      mark();
    };
    var mark = function () { $$('[role=option]', list).forEach(function (o, i) { o.classList.toggle('is-on', i === at); o.setAttribute('aria-selected', String(i === at)); if (i === at) { o.scrollIntoView({ block: 'nearest' }); input.setAttribute('aria-activedescendant', o.id); } }); };
    var local = function () {
      var q = fold(input.value.trim()), words = q.split(/\s+/);
      return WO.commands.filter(function (c) { if (!q) return onlyNew ? c.g === 'Δημιουργία' : true; var t = fold(c.t + ' ' + (c.h || '')); return words.every(function (w) { return t.indexOf(w) >= 0; }); });
    };
    var remote = debounce(function () {
      var q = input.value.trim(), n = ++seq; if (q.length < 2) return;
      api('lookup', { q: q }).then(function (r) { if (n === seq && d.open) draw(r.items.concat(local())); }).catch(fail);
    }, 200);
    var open = function (isNew) { if (d.open) return; onlyNew = isNew; input.value = ''; d.showModal(); document.documentElement.classList.remove('is-open'); draw(local()); input.focus(); };
    var go = function (i, e) {
      var c = shown[i]; if (!c) return;
      if (c.task && !(e && (e.ctrlKey || e.metaKey))) { if (e) e.preventDefault(); d.close(); openTask(c.task); return; }
      if (!e || e.type !== 'click') { d.close(); location.href = c.u; }
    };
    input.addEventListener('input', function () { seq++; draw(local()); remote(); });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (shown.length) at = (at + (e.key === 'ArrowDown' ? 1 : -1) + shown.length) % shown.length; mark(); }
      else if (e.key === 'Enter') { e.preventDefault(); go(at); }
    });
    list.addEventListener('click', function (e) { var o = e.target.closest('[role=option]'); if (o) go(+o.dataset.n, e); });
    $('#wo-new').addEventListener('click', function () { open(true); }); $('#wo-find').addEventListener('click', function () { open(false); });
    document.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && e.code === 'KeyK') { e.preventDefault(); if (!$$('dialog').some(function (x) { return x.open; })) open(false); } });
  })();

  // ---- Tasks and appointments -----------------------------------------------------------------
  var taskBox = $('#wo-task'), taskForm = $('form', taskBox), T = taskForm.elements, task = null, changed = false, refresh = reload;
  var UNIT = { day: 'ημέρες', week: 'εβδομάδες', month: 'μήνες', year: 'χρόνια' };
  var toMin = function (t) { return +t.slice(0, 2) * 60 + +t.slice(3, 5); }, toTime = function (m) { m = (m % 1440 + 1440) % 1440; return ('0' + Math.floor(m / 60)).slice(-2) + ':' + ('0' + m % 60).slice(-2); };
  function taskShape() {
    var app = T.kind.value === 'appointment', next = !(task && task.series) || T.scope.value === 'next', r = T.repeat.value;
    $$('[data-only]', taskForm).forEach(function (el) { el.hidden = el.dataset.only !== T.kind.value; }); T.day.required = app || !!r || !!T.time.value;
    $('#wo-repeat').hidden = !next; $$('[data-repeat]', taskForm).forEach(function (el, i) { el.hidden = !r || (i === 0 && r === 'workday'); }); $('#wo-every').textContent = UNIT[r] || '';
    $('.wo-dialog-bar strong', taskBox).textContent = task ? 'Επεξεργασία' : app ? 'Νέο ραντεβού' : 'Νέα εργασία';
  }
  // The server keeps a duration; the window shows from and to. Without a choice it is one hour.
  function until(d) { T.end.value = T.time.value && +T.minutes.value ? toTime(toMin(T.time.value) + +T.minutes.value) : ''; }
  T.time.addEventListener('change', function () { if (T.time.value && !+T.minutes.value) T.minutes.value = 60; until(); });
  T.end.addEventListener('change', function () { if (T.end.value && T.time.value) { var m = toMin(T.end.value) - toMin(T.time.value); T.minutes.value = m > 0 ? m : m + 1440; } else if (!T.end.value) T.minutes.value = ''; });
  function docs(client, now, label) {
    var f = T.doc, fill = function (items) { if (now && !items.some(function (d) { return d.v === now; })) items = [{ v: now, t: label || now }].concat(items); f.innerHTML = '<option value="">— Κανένα —</option>' + items.map(function (d) { return '<option value="' + esc(d.v) + '">' + esc(d.t) + '</option>'; }).join(''); f.value = now || ''; };
    fill([]); if (+client) api('client_docs', { id: +client }).then(function (r) { if (+T.client_id.value === +client) { now = f.value; fill(r.items); } }).catch(function () {});
  }
  function openTask(d) {
    task = d.id ? d : null; taskForm.reset();
    var rule = (d.rule || '').split(':');
    set(taskForm, Object.assign({ id: '', client_id: 0, priority: 1, category: 'other', remind: 0, place: 'remote', notify: 1 }, d, { minutes: d.minutes || (d.time ? 60 : ''), repeat: rule[0] || '', every: rule[1] || 1, until: rule[3] || '', scope: 'one' }));
    T.kind.value = d.kind || 'task'; until();
    if (task && task.priority === 0) T.priority.value = '0';
    var users = d.users || [WO.me];
    // Someone who left keeps the old task, until it is given to somebody else.
    $$('[data-gone]', taskForm).forEach(function (x) { x.remove(); });
    users.forEach(function (u) { if (!team[u]) { var l = document.createElement('label'); l.dataset.gone = 1; l.innerHTML = '<input type="checkbox" value="' + u + '"><span><i class="is-none">–</i>Πρώην χρήστης</span>'; $('#wo-people').appendChild(l); } });
    $$('#wo-people input').forEach(function (i) { i.checked = users.indexOf(+i.value) >= 0; });
    docs(d.client_id, d.doc, d.doc_label); $('#wo-scope').hidden = !(task && task.series);
    $('#wo-more').open = !!(d.doc || d.due || d.rule || d.place === 'onsite' || (d.category && d.category !== 'other'));
    changed = false; taskShape(); taskBox.showModal(); if (!task && !matchMedia('(pointer:coarse)').matches) T.title.focus(); $('.wo-dialog-body', taskBox).scrollTop = 0;
  }
  taskForm.addEventListener('input', function () { changed = true; taskShape(); });
  taskForm.addEventListener('change', taskShape);
  T.client.addEventListener('client', function (e) { changed = true; docs(e.detail.id); if (!T.location.value && (T.place.value === 'onsite' || T.kind.value === 'appointment')) T.location.value = e.detail.address; });
  T.client.addEventListener('input', function () { docs(0); });
  // A field inside the folded part that is not valid has to be seen.
  $('#wo-more').addEventListener('invalid', function () { this.open = true; }, true);
  taskForm.addEventListener('submit', function (e) { e.preventDefault(); var d = collect(taskForm); d.users = $$('#wo-people input:checked').map(function (i) { return +i.value; }); busy(e.submitter, api('task_save', d)).then(function () { changed = false; taskBox.close(); refresh('Αποθηκεύτηκε.'); }).catch(fail); });
  taskBox.addEventListener('cancel', function (e) { if (changed && !confirm('Οι αλλαγές δεν έχουν αποθηκευτεί. Να κλείσει;')) e.preventDefault(); });
  var doneBox = $('#wo-done'), doneForm = $('form', doneBox);
  // The same window answers a task, an appointment or a note. Work that is done also takes its time.
  var about = 'task', boxes = $$('.wo-states input', doneBox);
  var replies = function (list) { return list.map(function (a) { return '<li><small>' + esc(a.who + ' · ' + a.at) + '</small>' + esc(a.body).replace(/\n/g, '<br>') + '</li>'; }).join(''); };
  var doneShape = function () { var on = about !== 'note' && doneForm.elements.status.value === 'done'; $('[data-when-done]', doneForm).hidden = !on; doneForm.elements.date.disabled = !on; $('#wo-log-in').hidden = !on || !doneForm.dataset.log; };
  doneForm.addEventListener('change', doneShape);
  function answer(type, id, status) {
    return type === 'note' ? api('note_get', { id: +id }).then(function (r) { var n = r.note; about = 'note'; openAnswer({ id: n.id, title: n.name, client: '', cost: n.cost }, n.answers, status === undefined ? n.status || 'done' : status); })
      : api('task_get', { id: +id }).then(function (r) { r.task.loggable = r.loggable; about = r.task.kind; openAnswer(r.task, r.history.filter(function (h) { return h.kind === 'comment'; }), status === undefined ? r.task.status : status); });
  }
  function openAnswer(t, answers, status) {
    var log = t.loggable && !t.logged, names = WO.states[about === 'appointment' ? 'appointment' : 'task']; doneForm.reset(); doneForm.dataset.log = log ? 1 : ''; $('#wo-answers').innerHTML = replies(answers);
    // A status of the other kind stays in the list only while it is the present one.
    boxes.forEach(function (i) { i.parentNode.hidden = i.value ? !names[i.value] && i.value !== status : about !== 'note'; if (i.value) i.nextElementSibling.textContent = names[i.value] || WO.states.all[i.value]; });
    set(doneForm, { id: t.id, minutes: t.spent || t.minutes || '', cost: t.cost === null || t.cost === undefined ? '' : t.cost, date: t.day && t.day < WO.today ? t.day : WO.today, log: log ? 1 : 0 });
    $('.wo-lead', doneBox).textContent = t.title + (t.client ? ' · ' + t.client : ''); $('#wo-log-in span').textContent = 'Καταγραφή του χρόνου στο: ' + t.doc_label; doneForm.elements.status.value = status; doneShape(); doneBox.showModal(); doneForm.elements.note.focus();
  }
  doneForm.addEventListener('submit', function (e) { e.preventDefault(); var d = collect(doneForm); if (d.log && $('#wo-log-in').hidden) d.log = 0; busy(e.submitter, api(about === 'note' ? 'note_answer' : 'task_done', d)).then(function (r) { doneBox.close(); refresh(r.said); }).catch(fail); });
  // Deletes a task; of a repetition it asks how much.
  var dropping = null, drop = function (b, scope) { busy(b, api('task_delete', { id: dropping.id, scope: scope })).then(function () { location.href = dropping.to; }).catch(fail); };
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-tk]'); if (b) return drop(b, b.dataset.tk);
    b = e.target.closest('[data-task]'); if (b) return openTask(JSON.parse(b.dataset.task));
    b = e.target.closest('[data-tick]'); if (b) {
      var id = +b.closest('[data-id]').dataset.id;
      if (b.dataset.tick === 'open') return busy(b, api('task_status', { id: id, status: 'todo' })).then(function () { refresh(); }).catch(fail);
      return busy(b, answer('task', id, 'done')).catch(fail);
    }
    b = e.target.closest('[data-answer]'); if (b) { var it = b.closest('[data-id]'); return busy(b, answer(it.dataset.type || 'task', it.dataset.id)).catch(fail); }
    b = e.target.closest('.wo-board [data-id]'); if (b && !e.target.closest('a')) $('a', b).click();
  });
  var board = $('.wo-board');
  if (board) (function () {
    var held = null;
    board.addEventListener('dragstart', function (e) { held = e.target.closest('[data-id]'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', held.dataset.id); });
    $$('[data-status]', board).forEach(function (s) {
      s.addEventListener('dragover', function (e) { if (held) { e.preventDefault(); s.classList.add('is-over'); } }); s.addEventListener('dragleave', function (e) { if (!s.contains(e.relatedTarget)) s.classList.remove('is-over'); });
      s.addEventListener('drop', function (e) {
        e.preventDefault(); s.classList.remove('is-over'); var c = held; held = null; if (!c || c.parentNode === s) return;
        if (s.dataset.status === 'done') return answer('task', c.dataset.id, 'done').catch(fail);
        api('task_status', { id: +c.dataset.id, status: s.dataset.status }).then(function () { refresh(); }).catch(fail);
      });
    });
  })();

  // ---- Calendar -------------------------------------------------------------------------------
  var plan = $('.wo-pl');
  if (plan) (function () {
    var day = plan.dataset.day, mode = plan.dataset.mode, who = $('.wo-pl-who select'), move = function (d) { return api('task_move', d); };
    var fresh = function (kind, d) { openTask(Object.assign({ kind: kind }, d, who && team[who.value] ? { users: [+who.value] } : {})); };
    if (who) who.addEventListener('change', function () { who.form.submit(); });
    // A date that is typed is complete only when the field is left or Enter is pressed; one that is picked, at once.
    var date = $('.wo-pl-arrows [type=date]'), typed = false;
    if (date) {
      var leave = function () { if (date.value && date.value !== date.defaultValue) date.form.submit(); };
      date.addEventListener('keydown', function (e) { typed = true; if (e.key === 'Enter') { e.preventDefault(); leave(); } }); date.addEventListener('pointerdown', function () { typed = false; });
      date.addEventListener('change', function () { if (!typed) leave(); }); date.addEventListener('blur', leave);
    }
    var status = function (b, d) { var it = b.closest('[data-id]'); d.id = +it.dataset.id; return busy(b, api('task_status', d)).then(function () { refresh('Αποθηκεύτηκε.'); }).catch(fail); };
    plan.addEventListener('click', function (e) {
      var b = e.target.closest('[data-pl]'), t = e.target; if (b) return fresh(b.dataset.pl, { day: day });
      b = t.closest('[data-st]'); if (b) return b.dataset.st === 'done' ? busy(b, answer('task', b.closest('[data-id]').dataset.id, 'done')).catch(fail) : status(b, { status: b.dataset.st });
      b = t.closest('[data-edit]'); if (b) return busy(b, api('task_get', { id: +b.closest('[data-id]').dataset.id })).then(function (r) { openTask(r.task); }).catch(fail);
      b = t.closest('[data-delete]'); if (b) return busy(b, api('task_get', { id: +b.closest('[data-id]').dataset.id })).then(function (r) { dropping = { id: r.task.id, to: b.dataset.delete }; if (r.task.series) $('#wo-scope-ask').showModal(); else if (confirm('Να διαγραφεί, μαζί με τα σχόλια; Μένει 90 ημέρες στον κάδο.')) drop(b, ''); }).catch(fail);
      b = t.closest('[data-uncomment]'); if (b) { if (confirm('Να διαγραφεί το σχόλιο;')) busy(b, api('comment_delete', { id: +b.dataset.uncomment })).then(function () { refresh(); }).catch(fail); return; }
      if (t.matches('[data-slot]')) return fresh('task', { day: day, time: t.dataset.slot });
      // On a phone a day of the month has only its numbers, so it opens.
      b = t.closest('[data-cell]'); if (b && !t.closest('a')) { if (innerWidth < 761) location.href = $('.wo-pl-num', b).href; else fresh('task', { day: b.dataset.cell }); }
    });
    document.addEventListener('click', function (e) { $$('.wo-pl-menu[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; }); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') $$('.wo-pl-menu[open]').forEach(function (d) { d.open = false; $('summary', d).focus(); }); });
    plan.addEventListener('submit', function (e) { var f = e.target; if (f.closest('.wo-pl-later')) { e.preventDefault(); if (f.elements.time.value && !f.elements.day.value) f.elements.day.value = day; status(e.submitter || f, Object.assign(collect(f), { status: 'postponed' })); } });
    var say = $('#wo-say'); if (say) say.addEventListener('submit', function (e) { e.preventDefault(); busy(e.submitter, api('task_comment', { id: +say.dataset.id, body: say.elements.body.value })).then(function () { say.reset(); refresh(); }).catch(fail); });

    // Drag to another hour, to a day of the week, or in the month.
    var held = null, over = function (x) { $$('.is-over', plan).forEach(function (o) { if (o !== x) o.classList.remove('is-over'); }); if (x) x.classList.add('is-over'); }, spot = function (e) { return held && e.target.closest('[data-slot],[data-drop]'); };
    plan.addEventListener('dragstart', function (e) { var c = e.target.closest && e.target.closest('[data-id]'); if (!c || mode === 'notes') return; held = c; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', c.dataset.id); });
    plan.addEventListener('dragover', function (e) { var x = spot(e); if (held) over(x); if (x) e.preventDefault(); });
    plan.addEventListener('dragend', function () { held = null; over(null); });
    plan.addEventListener('drop', function (e) {
      var x = spot(e); if (!x) return; e.preventDefault(); var c = held, hour = 'slot' in x.dataset; held = null; over(null);
      if (x.contains(c) || x.dataset.drop === day && mode === 'day') return;
      move({ id: +c.dataset.id, day: hour ? day : x.dataset.drop, time: hour ? x.dataset.slot : c.dataset.time }).then(function () { refresh('Μεταφέρθηκε' + (hour ? x.dataset.slot ? ' στις ' + x.dataset.slot : '' : ' στις ' + dmy(x.dataset.drop)) + '.'); }).catch(fail);
    });

    // Notes: their window, and what can be done with one.
    var box = $('#wo-note');
    if (box) (function () {
      var f = $('form', box), N = f.elements, touched = false;
      var open = function (d) { f.reset(); set(f, Object.assign({ id: '', client_id: 0, assignee_id: 0, day: day, notify: 1 }, d)); N.kind.value = d.kind; N.private.closest('label').hidden = !!d.id && !d.own; $('strong', box).textContent = d.id ? 'Επεξεργασία σημείωσης' : 'Νέα σημείωση'; touched = false; box.showModal(); if (!matchMedia('(pointer:coarse)').matches) N.title.focus(); };
      f.addEventListener('input', function () { touched = true; });
      N.client.addEventListener('client', function (e) { touched = true; if (!N.phone.value) N.phone.value = e.detail.phone || ''; if (!N.email.value) N.email.value = e.detail.email || ''; });
      box.addEventListener('cancel', function (e) { if (touched && !confirm('Οι αλλαγές δεν έχουν αποθηκευτεί. Να κλείσει;')) e.preventDefault(); });
      f.addEventListener('submit', function (e) { e.preventDefault(); busy(e.submitter, api('note_save', collect(f))).then(function () { touched = false; box.close(); refresh('Αποθηκεύτηκε.'); }).catch(fail); });
      plan.addEventListener('click', function (e) {
        var b = e.target.closest('[data-pl-note]'); if (b) return open({ kind: b.dataset.plNote }); if (e.target.matches('[data-write]')) return open({ kind: 'note' });
        b = e.target.closest('[data-n]'); if (!b) return; var n = JSON.parse(b.closest('[data-note]').dataset.note), k = b.dataset.n;
        if (k === 'edit') open(n);
        if (k === 'task') openTask({ kind: 'task', day: day, title: (n.title || n.body.split('\n')[0]).slice(0, 191), description: [n.title || n.body.split('\n')[0].length > 191 ? n.body : n.body.split('\n').slice(1).join('\n').trim(), [n.contact_name, n.phone, n.email].filter(Boolean).join(' · ')].filter(Boolean).join('\n\n'), client_id: n.client_id, client: n.client, contact_name: n.contact_name, contact_phone: n.phone });
        if (k === 'delete' && confirm('Να διαγραφεί η σημείωση;')) busy(b, api('note_delete', { id: n.id })).then(function () { refresh('Διαγράφηκε.'); }).catch(fail);
      });
      if (query.get('note')) open({ kind: $('[name=kind][value="' + CSS.escape(query.get('note')) + '"]', f) ? query.get('note') : 'note' });
    })();
    // Opens where one is needed: at the present hour, unless the page only comes back after a change.
    var now = $('.wo-pl-row.is-now'); if (now && !kept && !location.hash) scrollTo(0, Math.max(0, now.getBoundingClientRect().top + scrollY - innerHeight * .55));
  })();

  // ---- Services and renewals ------------------------------------------------------------------
  if (WO.svc) (function () {
    var S = WO.svc, edit = $('#wo-service'), ef = $('form', edit), E = ef.elements, pay = $('#wo-pay'), pf = $('form', pay), rem = $('#wo-remind'), rf = $('form', rem), gross = function (n) { return H.round(n * (1 + S.vat / 100)); };
    var sum = function () { $('#wo-svc-gross').textContent = E.price.value ? (+E.qty.value > 1 ? +E.qty.value + ' × ' + money(num(E.price.value)) + ' = ' + money(H.round(+E.qty.value * num(E.price.value))) + ' προ ΦΠΑ · ' : '') + money(gross(H.round((+E.qty.value || 1) * num(E.price.value)))) + ' με ΦΠΑ' : ''; };
    var shift = function (d, n) { var y = +d.slice(0, 4), m = +d.slice(5, 7) - 1 + n, last = new Date(Date.UTC(y, m + 1, 0)).getUTCDate(); return iso(Date.UTC(y, m, Math.min(last, +d.slice(8)))); };
    var openEdit = function (s) { ef.reset(); set(ef, s || { id: '', client_id: S.client ? S.client.id : 0, client: S.client ? S.client.name : '', catalog_id: 0, qty: 1, months: 12, auto_remind: 1, status: 'active', start_date: WO.today, expiry_date: shift(WO.today, 12) }); E.client.closest('label').hidden = !!S.client; $('[data-svc=delete]', ef).hidden = !s; sum(); edit.showModal(); (s || !S.client ? E.client : E.catalog_id).focus(); };
    E.price.addEventListener('input', sum); E.qty.addEventListener('input', sum);
    E.catalog_id.addEventListener('change', function () { var k = S.catalog.filter(function (x) { return x.id === +E.catalog_id.value; })[0]; if (!k) return; E.name.value = k.name; E.price.value = k.price; E.months.value = k.months; if (E.start_date.value && !E.id.value) E.expiry_date.value = shift(E.start_date.value, k.months); sum(); });
    [E.start_date, E.months].forEach(function (f) { f.addEventListener('change', function () { if (!E.id.value && E.start_date.value && +E.months.value) E.expiry_date.value = shift(E.start_date.value, +E.months.value); }); });
    ef.addEventListener('submit', function (e) { e.preventDefault(); busy(e.submitter, api('service_save', collect(ef))).then(reload).catch(fail); });
    pf.addEventListener('submit', function (e) { e.preventDefault(); busy(e.submitter, api('service_pay', collect(pf))).then(reload).catch(fail); });
    pf.elements.free.addEventListener('change', function () { pf.elements.amount.disabled = this.checked; });
    var message = function () { var ids = $$('#wo-remind-list input:checked').map(function (i) { return +i.value; }); return ids.length ? api('service_message', { ids: ids }).then(function (r) { set(rf, r); return r; }) : Promise.reject(new Error('Διάλεξε τουλάχιστον μία υπηρεσία.')); };
    $('#wo-remind-list').addEventListener('change', function () { message().catch(fail); });
    rf.addEventListener('submit', function (e) { e.preventDefault(); var d = collect(rf); d.ids = $$('#wo-remind-list input:checked').map(function (i) { return +i.value; }); busy(e.submitter, api('service_remind', d)).then(reload).catch(fail); });
    var act = {
      new: function () { openEdit(null); }, edit: function (b, s) { openEdit(s); },
      delete: function (b) { if (confirm('Να διαγραφεί η υπηρεσία; Μένει 90 ημέρες στον κάδο.')) busy(b, api('service_delete', { id: +E.id.value })).then(reload).catch(fail); },
      pay: function (b, s) { pf.reset(); pf.elements.amount.disabled = false; $('.wo-lead', pay).textContent = s.client + ' · ' + s.name + (s.qty > 1 ? ' × ' + s.qty : '') + (s.label ? ' · ' + s.label : '') + ' · λήξη ' + s.dmy; set(pf, { id: s.id, expiry: s.expiry_date, paid_on: WO.today, amount: s.gross, new_expiry: s.next }); pay.showModal(); },
      remind: function (b, s) {
        // Other services of the customer can go in the same message; those that end within a month are already in.
        var rows = $$('[data-service]').map(function (r) { return JSON.parse(r.dataset.service); }).filter(function (x) { return x.client_id === s.client_id && x.status === 'active' || x.id === s.id; });
        $('#wo-remind-list').innerHTML = rows.map(function (x) { return '<label class="wo-check"><input type="checkbox" value="' + x.id + '"' + (x.id === s.id || Math.abs(ms(x.expiry_date) - ms(s.expiry_date)) <= 30 * 864e5 ? ' checked' : '') + '><span>' + esc(x.name + (x.qty > 1 ? ' × ' + x.qty : '') + (x.label ? ' · ' + x.label : '')) + '</span></label>'; }).join('');
        busy(b, message()).then(function () { rem.showModal(); }).catch(fail);
      }
    };
    document.addEventListener('click', function (e) { var b = e.target.closest('[data-svc]'), r = b && b.closest('[data-service]'); if (b) act[b.dataset.svc](b, r && JSON.parse(r.dataset.service)); b = e.target.closest('[data-undo]'); if (b && confirm('Να αναιρεθεί η πληρωμή; Η λήξη γυρίζει στην προηγούμενη.')) busy(b, api('payment_undo', { id: +b.dataset.undo })).then(reload).catch(fail); });
    if (query.get('new') === 'service') openEdit(null);
  })();
  var item = $('#wo-item');
  if (item) (function () {
    var f = $('form', item);
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-item]'), k = b && b.dataset.item; if (!b) return;
      if (k === 'delete') { if (confirm('Να διαγραφεί; Μένει 90 ημέρες στον κάδο.')) busy(b, api('item_delete', { id: +f.elements.id.value })).then(reload).catch(fail); return; }
      f.reset(); set(f, k === 'edit' ? JSON.parse(b.closest('[data-row]').dataset.row) : { id: '', months: 12, active: 1 }); $('[data-item=delete]', f).hidden = k !== 'edit'; item.showModal(); f.elements.name.focus();
    });
    f.addEventListener('submit', function (e) { e.preventDefault(); busy(e.submitter, api('item_save', collect(f))).then(reload).catch(fail); });
  })();

  // ---- Sent messages ---------------------------------------------------------------------------
  var mail = $('#wo-mail-view');
  if (mail) (function () {
    var again = $('form', mail), id = 0;
    var show = function (r) {
      id = r.id || 0; $('strong', mail).textContent = r.subject; $('iframe', mail).srcdoc = r.html;
      $('dl', mail).innerHTML = Object.keys(r.facts).map(function (k) { return '<div><dt>' + esc(k) + '</dt><dd>' + esc(r.facts[k]) + '</dd></div>'; }).join('');
      again.hidden = !r.again; again.elements.to.value = r.to || ''; mail.showModal();
    };
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-mail]'); if (b) busy(b, api('mail_get', { id: +b.dataset.mail })).then(show).catch(fail);
      b = e.target.closest('[data-renew]'); if (b) busy(b, api('renew_preview', Object.assign(collect($('#wo-settings')), { state: b.dataset.renew }))).then(show).catch(fail);
    });
    again.addEventListener('submit', function (e) { e.preventDefault(); if (confirm('Να σταλεί ξανά το μήνυμα στο ' + again.elements.to.value + ';')) busy(e.submitter, api('mail_again', { id: id, to: again.elements.to.value })).then(function () { reload('Στάλθηκε.'); }).catch(fail); });
  })();

  // ---- Customer card --------------------------------------------------------------------------
  var panels = $('[data-panels]');
  if (panels) (function () {
    var show = function () { var k = location.hash.slice(1); if (!$('[data-panel="' + CSS.escape(k) + '"]')) k = 'summary'; $$('[data-panel]').forEach(function (p) { p.hidden = p.dataset.panel !== k; }); $$('[data-tab]').forEach(function (t) { var on = t.dataset.tab === k; t.classList.toggle('is-active', on); t.setAttribute('aria-selected', String(on)); }); };
    panels.addEventListener('click', function (e) { var t = e.target.closest('[data-tab]'); if (t) { e.preventDefault(); window.history.replaceState(null, '', '#' + t.dataset.tab); show(); } }); window.addEventListener('hashchange', show); show();
  })();
  var clientForm = $('#wo-client');
  if (clientForm) (function () {
    clientForm.addEventListener('input', touch);
    clientForm.addEventListener('submit', function (e) { e.preventDefault(); var d = collect(clientForm); d.id = +clientForm.dataset.id; busy(e.submitter, api('client_save', d)).then(function (r) { clean(); toast('Αποθηκεύτηκε.'); if (d.id) reload(); else location.href = r.url; }).catch(fail); });
    var del = $('#wo-client-delete'); if (del) del.addEventListener('click', function () { if (confirm('Να διαγραφεί ο πελάτης; Μένει 90 ημέρες στον κάδο.')) busy(del, api('client_delete', { id: +clientForm.dataset.id })).then(function (r) { clean(); location.href = r.url; }).catch(fail); });
  })();

  // ---- Charts ---------------------------------------------------------------------------------
  $$('[data-chart]').forEach(function (el) {
    var C = JSON.parse(el.dataset.chart), S = C.series, money0 = function (v) { return C.unit ? money(v) : String(v); }, short = function (v) { return v >= 1000 ? String(H.round(v / 1000)).replace('.', ',') + ' χιλ.' : String(v).replace('.', ','); };
    var top = Math.max.apply(null, S.map(function (s) { return Math.max.apply(null, s.values); })), plot = document.createElement('div'), tip = document.createElement('div'); plot.className = 'wo-plot'; tip.className = 'wo-tip'; tip.hidden = true;
    var step = Math.pow(10, Math.floor(Math.log10(top / 4))); [1, 2, 2.5, 5, 10].some(function (k) { if (step * k * 4 >= top) { step *= k; return true; } return false; }); if (!C.unit) step = Math.max(1, Math.ceil(step)); var max = step * Math.ceil(top / step);
    if (S.length > 1) el.insertAdjacentHTML('beforeend', '<div class="wo-legend">' + S.map(function (s) { return '<span><i style="--c:' + s.color + '"></i>' + esc(s.name) + '</span>'; }).join('') + '</div>');
    el.appendChild(plot);
    el.insertAdjacentHTML('beforeend', '<details class="wo-data"><summary>Πίνακας</summary><div class="wo-table"><table><thead><tr><th></th>' + S.map(function (s) { return '<th class="r">' + esc(s.name) + '</th>'; }).join('') + '</tr></thead><tbody>' + C.labels.map(function (l, i) { return '<tr><td>' + esc(l) + '</td>' + S.map(function (s) { return '<td class="r nw">' + (s.values[i] == null ? '—' : esc(money0(s.values[i]))) + '</td>'; }).join('') + '</tr>'; }).join('') + '</tbody></table></div></details>');
    if (C.type === 'hbar') { plot.innerHTML = C.labels.map(function (l, i) { var v = S[0].values[i]; return '<div class="wo-hbar"><span>' + esc(l) + '</span><strong>' + esc(money0(v)) + (S[0].notes ? ' <small>' + esc(S[0].notes[i]) + '</small>' : '') + '</strong><i style="width:' + Math.max(.5, v * 100 / top) + '%"></i></div>'; }).join(''); return; }
    var width = 0, L = 62, R = 14, TOP = 12, Hh = 236, B = 26;
    var draw = function () {
      var w = plot.clientWidth; if (!w || w === width) return; width = w; var n = C.labels.length, iw = w - L - R, ih = Hh - TOP - B, y = function (v) { return TOP + ih - v / max * ih; }, slot = iw / n, x = function (i) { return L + slot * (i + .5); }, h = '';
      for (var v = 0; v <= max + step / 2; v += step) h += '<line class="' + (v ? 'g' : 'b') + '" x1="' + L + '" x2="' + (w - R) + '" y1="' + y(v) + '" y2="' + y(v) + '"/><text x="' + (L - 9) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + short(H.round(v)) + '</text>';
      var every = Math.ceil(n * 44 / iw); C.labels.forEach(function (l, i) { if (i % every === 0) h += '<text x="' + x(i) + '" y="' + (Hh - 7) + '" text-anchor="middle">' + esc(l) + '</text>'; });
      if (C.type === 'bar') { var bw = Math.min(34, slot * .62); S[0].values.forEach(function (v, i) { if (!v) return; var t = y(v), r = Math.min(4, y(0) - t), a = x(i) - bw / 2; h += '<path class="m" data-i="' + i + '" fill="' + S[0].color + '" d="M' + a + ' ' + y(0) + 'V' + (t + r) + 'q0 ' + -r + ' ' + r + ' ' + -r + 'h' + (bw - 2 * r) + 'q' + r + ' 0 ' + r + ' ' + r + 'V' + y(0) + 'z"/>'; }); }
      else { h += '<line class="c" y1="' + TOP + '" y2="' + y(0) + '" hidden/>'; S.slice().reverse().forEach(function (s) { h += '<polyline stroke="' + s.color + '" points="' + s.values.map(function (v, i) { return x(i) + ',' + y(v); }).join(' ') + '"/>'; if (s === S[0]) s.values.forEach(function (v, i) { h += '<circle cx="' + x(i) + '" cy="' + y(v) + '" r="4" fill="' + s.color + '"/>'; }); }); }
      plot.innerHTML = '<svg viewBox="0 0 ' + w + ' ' + Hh + '" width="' + w + '" height="' + Hh + '">' + h + '</svg>'; plot.appendChild(tip);
      plot.onpointermove = plot.onpointerdown = function (e) {
        var i = Math.floor((e.clientX - plot.getBoundingClientRect().left - L) / slot); if (i < 0 || i >= n) return hide();
        tip.innerHTML = '<strong>' + esc(C.labels[i]) + '</strong>' + S.map(function (s) { return s.values[i] == null ? '' : '<span><i style="--c:' + s.color + '"></i>' + (S.length > 1 ? esc(s.name) + ': ' : '') + '<b>' + esc(money0(s.values[i])) + '</b></span>' + (s.notes ? '<small>' + esc(s.notes[i]) + '</small>' : ''); }).join('');
        tip.hidden = false; tip.style.left = Math.max(tip.offsetWidth / 2, Math.min(w - tip.offsetWidth / 2, x(i))) + 'px'; var c = $('line.c', plot); if (c) { c.removeAttribute('hidden'); c.setAttribute('x1', x(i)); c.setAttribute('x2', x(i)); } $$('.m', plot).forEach(function (m) { m.classList.toggle('is-dim', +m.dataset.i !== i); });
      };
      plot.onpointerleave = hide;
    };
    var hide = function () { tip.hidden = true; var c = $('line.c', plot); if (c) c.setAttribute('hidden', ''); $$('.m', plot).forEach(function (m) { m.classList.remove('is-dim'); }); };
    new ResizeObserver(draw).observe(plot); draw();
  });

  // Links of the creation menu open their window at once; a reload should not open it again.
  if (query.get('new') === 'task' || query.get('new') === 'appointment') openTask({ kind: query.get('new') });
  if (query.get('new') || query.get('note')) { query.delete('new'); query.delete('note'); window.history.replaceState(null, '', location.pathname + '?' + query + location.hash); }
})();
