/* Customers, renewals, schedule, search and charts. Uses the helpers of app.js. */
(function () {
  'use strict';
  var H = WO.h, $ = H.$, $$ = H.$$, esc = H.esc, num = H.num, money = H.money, api = H.api, busy = H.busy, toast = H.toast, fail = H.fail, link = H.link, touch = H.touch, clean = H.clean, collect = H.collect;
  var query = new URLSearchParams(location.search);
  var reload = function () { clean(); location.reload(); };
  var team = {}; WO.team.forEach(function (u) { team[u.id] = u; });
  var fold = function (s) { return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/ς/g, 'σ'); };
  /* Dates as yyyy-mm-dd, counted in UTC so that daylight saving never moves a day. */
  var ms = function (d) { return Date.parse(d + 'T00:00:00Z'); }, iso = function (t) { return new Date(t).toISOString().slice(0, 10); }, DAY = 864e5;
  var plus = function (d, n) { return iso(ms(d) + n * DAY); }, dmy = function (d) { return d ? d.split('-').reverse().join('/') : ''; };
  var MONTHS = ['Ιανουάριος', 'Φεβρουάριος', 'Μάρτιος', 'Απρίλιος', 'Μάιος', 'Ιούνιος', 'Ιούλιος', 'Αύγουστος', 'Σεπτέμβριος', 'Οκτώβριος', 'Νοέμβριος', 'Δεκέμβριος'], DAYS = ['Κυριακή', 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο'];
  var wd = function (d) { return new Date(ms(d)).getUTCDay(); }, monday = function (d) { return plus(d, -((wd(d) + 6) % 7)); };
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
  function taskShape() {
    var app = T.kind.value === 'appointment', next = !(task && task.series) || T.scope.value === 'next', r = T.repeat.value;
    $$('[data-only]', taskForm).forEach(function (el) { el.hidden = app; }); T.day.required = app || !!r;
    $('#wo-repeat').hidden = !next; $$('[data-repeat]', taskForm).forEach(function (el, i) { el.hidden = !r || (i === 0 && r === 'workday'); }); $('#wo-every').textContent = UNIT[r] || '';
    $('.wo-dialog-bar strong', taskBox).textContent = (task ? '' : app ? 'Νέο ' : 'Νέα ') + (app ? (task ? 'Ραντεβού' : 'ραντεβού') : (task ? 'Εργασία' : 'εργασία'));
  }
  function docs(client, now, label) {
    var f = T.doc, fill = function (items) { if (now && !items.some(function (d) { return d.v === now; })) items = [{ v: now, t: label || now }].concat(items); f.innerHTML = '<option value="">— Κανένα —</option>' + items.map(function (d) { return '<option value="' + esc(d.v) + '">' + esc(d.t) + '</option>'; }).join(''); f.value = now || ''; };
    fill([]); if (+client) api('client_docs', { id: +client }).then(function (r) { if (+T.client_id.value === +client) { now = f.value; fill(r.items); } }).catch(function () {});
  }
  function history(list) { $('#wo-history ol').innerHTML = list.map(function (h) { return '<li class="is-' + esc(h.kind) + '"><small>' + esc(h.at + ' · ' + h.who) + '</small>' + esc(h.body).replace(/\n/g, '<br>') + '</li>'; }).join(''); }
  function openTask(d) {
    task = d.id ? d : null; taskForm.reset();
    var rule = (d.rule || '').split(':');
    set(taskForm, Object.assign({ id: '', client_id: 0, priority: 1, category: 'other', status: 'todo', remind: 0, place: 'remote', minutes: d.kind === 'appointment' ? 60 : '' }, d, { minutes: d.minutes || (d.kind === 'appointment' && !task ? 60 : ''), repeat: rule[0] || '', every: rule[1] || 1, until: rule[3] || '', scope: 'one' }));
    T.kind.value = d.kind || 'task';
    if (task && task.priority === 0) T.priority.value = '0';
    var users = d.users || [WO.me];
    // Someone who left keeps the old task, until it is given to somebody else.
    $$('[data-gone]', taskForm).forEach(function (x) { x.remove(); });
    users.forEach(function (u) { if (!team[u]) { var l = document.createElement('label'); l.dataset.gone = 1; l.innerHTML = '<input type="checkbox" value="' + u + '"><span><i class="is-none">–</i>Πρώην χρήστης</span>'; $('#wo-people').appendChild(l); } });
    $$('#wo-people input').forEach(function (i) { i.checked = users.indexOf(+i.value) >= 0; });
    docs(d.client_id, d.doc, d.doc_label); $('#wo-scope').hidden = !(task && task.series);
    $('#wo-history').hidden = !task; $$('[data-tk=delete],[data-tk=done]', taskForm).forEach(function (b) { b.hidden = !task; });
    var a = $('#wo-task-doc'); a.hidden = !(task && task.doc_url); if (task) a.href = task.doc_url || '#';
    $('#wo-task-by').textContent = task ? 'από ' + (d.by || '') : ''; changed = false; taskShape(); taskBox.showModal(); if (!task) T.title.focus(); $('.wo-dialog-body', taskBox).scrollTop = 0;
  }
  function loadTask(id) { return api('task_get', { id: +id }).then(function (r) { r.task.by = r.by; r.task.loggable = r.loggable; openTask(r.task); history(r.history); }).catch(fail); }
  taskForm.addEventListener('input', function (e) { if (e.target.id !== 'wo-comment') changed = true; taskShape(); });
  taskForm.addEventListener('change', taskShape);
  T.client.addEventListener('client', function (e) { changed = true; docs(e.detail.id); if (!T.location.value && T.place.value === 'onsite') T.location.value = e.detail.address; });
  T.client.addEventListener('input', function () { docs(0); });
  function saveTask() { var d = collect(taskForm); d.users = $$('#wo-people input:checked').map(function (i) { return +i.value; }); return api('task_save', d); }
  taskForm.addEventListener('submit', function (e) { e.preventDefault(); busy(e.submitter, saveTask()).then(function () { taskBox.close(); toast('Αποθηκεύτηκε.'); refresh(); }).catch(fail); });
  // Enter in the comment must not save the window.
  $('#wo-comment').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); $('[data-tk=comment]').click(); } });
  taskBox.addEventListener('cancel', function (e) { if (changed && !confirm('Οι αλλαγές δεν έχουν αποθηκευτεί. Να κλείσει;')) e.preventDefault(); });
  var doneBox = $('#wo-done'), doneForm = $('form', doneBox);
  // The same window answers a task or a note. A task that is done also takes its time.
  var STATES = {}, TONES = {}, about = 'task'; $$('.wo-states input', doneBox).forEach(function (i) { STATES[i.value] = i.nextElementSibling.textContent; TONES[i.value] = i.nextElementSibling.className; });
  var state = function (s, empty) { return '<button type="button" class="' + (s ? TONES[s] : 'wo-status is-none') + '" data-answer title="Κατάσταση και απάντηση">' + esc(s ? STATES[s] : empty || STATES.todo) + '</button>'; };
  var replies = function (list) { return list.map(function (a) { return '<li><small>' + esc(a.who + ' · ' + a.at) + '</small>' + esc(a.body).replace(/\n/g, '<br>') + '</li>'; }).join(''); };
  var doneShape = function () { var on = about === 'task' && doneForm.elements.status.value === 'done'; $('[data-when-done]', doneForm).hidden = !on; doneForm.elements.date.disabled = !on; $('#wo-log-in').hidden = !on || !doneForm.dataset.log; };
  doneForm.addEventListener('change', doneShape);
  function answer(type, id, status) {
    return type === 'note' ? api('note_get', { id: +id }).then(function (r) { var n = r.note; about = 'note'; openAnswer({ id: n.id, title: n.body.split('\n')[0], client: '', cost: n.cost }, n.answers, status === undefined ? n.status || 'done' : status); })
      : api('task_get', { id: +id }).then(function (r) { r.task.loggable = r.loggable; about = 'task'; openAnswer(r.task, r.history.filter(function (h) { return h.kind === 'comment'; }), status === undefined ? r.task.status : status); });
  }
  function openAnswer(t, answers, status) {
    var log = t.loggable && !t.logged; doneForm.reset(); doneForm.dataset.log = log ? 1 : ''; $('#wo-answers').innerHTML = replies(answers); $('[data-plain]', doneForm).hidden = about === 'task';
    set(doneForm, { id: t.id, minutes: t.spent || t.minutes || '', cost: t.cost === null || t.cost === undefined ? '' : t.cost, date: t.day && t.day < WO.today ? t.day : WO.today, log: log ? 1 : 0 });
    $('.wo-lead', doneBox).textContent = t.title + (t.client ? ' · ' + t.client : ''); $('#wo-log-in span').textContent = 'Καταγραφή του χρόνου στο: ' + t.doc_label; doneForm.elements.status.value = status; doneShape(); doneBox.showModal(); doneForm.elements.note.focus();
  }
  doneForm.addEventListener('submit', function (e) { e.preventDefault(); var d = collect(doneForm); if (d.log && $('#wo-log-in').hidden) d.log = 0; busy(e.submitter, api(about === 'note' ? 'note_answer' : 'task_done', d)).then(function (r) { doneBox.close(); if (taskBox.open) taskBox.close(); toast(r.said); refresh(); }).catch(fail); });
  var tk = {
    done: function (b) { var id = +T.id.value; busy(b, changed ? saveTask() : Promise.resolve()).then(function () { var open = ['done', 'cancelled'].indexOf(task.status) < 0; changed = false; return answer('task', id, open ? 'done' : undefined); }).catch(fail); },
    comment: function (b) { var f = $('#wo-comment'); if (f.value.trim()) busy(b, api('task_comment', { id: task.id, body: f.value })).then(function (r) { f.value = ''; history(r.history); }).catch(fail); },
    delete: function (b) { if (task.series) $('#wo-scope-ask').showModal(); else if (confirm('Να διαγραφεί οριστικά;')) tk.drop(b, ''); },
    one: function (b) { tk.drop(b, 'one'); }, next: function (b) { tk.drop(b, 'next'); },
    drop: function (b, scope) { busy(b, api('task_delete', { id: task.id, scope: scope })).then(function () { $('#wo-scope-ask').close(); taskBox.close(); toast('Διαγράφηκε.'); refresh(); }).catch(fail); }
  };
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-tk]'); if (b) return tk[b.dataset.tk](b);
    b = e.target.closest('[data-task]'); if (b) return openTask(JSON.parse(b.dataset.task));
    b = e.target.closest('[data-tick]'); if (b) {
      var id = +b.closest('[data-id]').dataset.id;
      if (b.dataset.tick === 'open') return busy(b, api('task_status', { id: id, status: 'todo' })).then(refresh).catch(fail);
      return busy(b, answer('task', id, 'done')).catch(fail);
    }
    b = e.target.closest('[data-answer]'); if (b) { var it = b.closest('[data-id]'); if (+it.dataset.id) busy(b, answer(it.dataset.type || 'task', it.dataset.id)).catch(fail); return; }
    b = e.target.closest('.wo-log [data-open]'); if (b) return loadTask(b.closest('[data-id]').dataset.id);
    b = e.target.closest('.wo-tasks [data-open]'); if (b) return loadTask(b.closest('[data-id]').dataset.id);
    b = e.target.closest('.wo-board [data-id]'); if (b) loadTask(b.dataset.id);
  });
  var board = $('.wo-board');
  if (board) (function () {
    var held = null;
    board.addEventListener('keydown', function (e) { var c = e.target.closest('[data-id]'); if (c && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); loadTask(c.dataset.id); } });
    board.addEventListener('dragstart', function (e) { held = e.target.closest('[data-id]'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', held.dataset.id); });
    $$('[data-status]', board).forEach(function (s) {
      s.addEventListener('dragover', function (e) { if (held) { e.preventDefault(); s.classList.add('is-over'); } }); s.addEventListener('dragleave', function (e) { if (!s.contains(e.relatedTarget)) s.classList.remove('is-over'); });
      s.addEventListener('drop', function (e) {
        e.preventDefault(); s.classList.remove('is-over'); var c = held; held = null; if (!c || c.parentNode === s) return;
        if (s.dataset.status === 'done') return answer('task', c.dataset.id, 'done').catch(fail);
        api('task_status', { id: +c.dataset.id, status: s.dataset.status }).then(refresh).catch(fail);
      });
    });
  })();

  // ---- Calendar -------------------------------------------------------------------------------
  var cal = $('#wo-cal');
  if (cal) (function () {
    var body = $('#wo-cal-body'), who = $('#wo-cal-who'), exp = $('#wo-cal-exp'), PX = 46, HM = function (t) { return +t.slice(0, 2) * 60 + +t.slice(3); }, hm = function (m) { return ('0' + Math.floor(m / 60)).slice(-2) + ':' + ('0' + m % 60).slice(-2); };
    var saved = {}; try { saved = JSON.parse(localStorage.getItem('woCal')) || {}; } catch (e) {}
    var view = saved.view || 'day', date = $('#wo-cal-date'), page = query.has('note') || query.get('p') === 'notes' ? 'notes' : query.get('d') ? 'hours' : saved.page || 'hours', focus = query.has('note'), pop = $('#wo-cal-pop'), spot = {}, at = /^\d{4}-\d\d-\d\d$/.test(query.get('d') || '') ? query.get('d') : WO.today, held = null, seq = 0;
    if (query.get('d') || query.get('p') || focus) view = 'day';
    if (saved.who && $('option[value="' + CSS.escape(saved.who) + '"]', who)) who.value = saved.who;
    if (saved.exp === false) exp.checked = false;
    var bounds = function () {
      if (view === 'week' || view === 'day') { var m = monday(at); return [m, plus(m, 6)]; }
      var first = at.slice(0, 8) + '01', last = iso(Date.UTC(+at.slice(0, 4), +at.slice(5, 7), 0));
      return view === 'list' ? [first, last] : [monday(first), plus(monday(last), 6)];
    };
    var chip = function (t, style) {
      var u = team[t.users[0]], cls = 'wo-ev' + (t.kind === 'appointment' ? ' is-app' : '') + (t.status === 'done' ? ' is-done' : '') + (t.late ? ' is-late' : '') + (u ? '' : ' is-none');
      var names = t.users.map(function (x) { return team[x] ? team[x].name : ''; }).filter(Boolean).join(', ') || 'χωρίς ανάθεση', time = t.day ? t.time : '';
      return '<button type="button" class="' + cls + '" draggable="true" data-id="' + t.id + '" style="--c:' + (u ? u.color : '#98a2b3') + (style || '') + '" title="' + esc([time, t.title, t.client, t.location, names].filter(Boolean).join(' · ')) + '">' + (time ? '<time>' + time + '</time> ' : t.day ? '' : '<time>έως</time> ') + '<b>' + esc(t.title) + '</b>' + (t.client ? ' <span>' + esc(t.client) + '</span>' : '') + '</button>';
    };
    var expiry = function (x) { return '<a class="wo-ev is-exp" href="' + esc(x.url) + '" title="Λήξη υπηρεσίας · ' + esc(x.title + ' · ' + x.client) + '"><time>λήξη</time> <b>' + esc(x.title) + '</b> <span>' + esc(x.client) + '</span></a>'; };
    var pencil = function (n) { return '<button type="button" class="wo-ev is-note" data-goto-page="notes" data-goto="' + n.day + '" title="' + esc(n.body) + '">✎ ' + esc(n.body.split('\n')[0]) + '</button>'; };
    // One day has two pages: the hours, and a ruled page to write on.
    var face = function (u) { return '<i style="--c:' + u.color + '" title="' + esc(u.name) + '">' + esc(u.initials) + '</i>'; };
    var row = function (t) {
      var done = t.status === 'done', small = [t.kind === 'appointment' ? 'Ραντεβού' : '', t.client, t.location].filter(Boolean).join(' · ');
      return '<li data-id="' + t.id + '"' + (done ? ' class="is-done"' : '') + '><button type="button" class="wo-tick" data-tick="' + (done ? 'open' : 'done') + '" aria-label="' + esc((done ? 'Άνοιγμα ξανά: ' : 'Ολοκλήρωση: ') + t.title) + '"><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></button><button type="button" class="wo-task-main" data-open><strong>' + esc(t.title) + '</strong>' + (small ? '<small>' + esc(small) + '</small>' : '') + '</button><span class="wo-task-tags">' + (t.priority > 1 ? '<span class="wo-status is-' + (t.priority > 2 ? 'rejected">Επείγον' : 'warn">Υψηλή') + '</span>' : '') + state(t.status) + '</span><span class="wo-task-when' + (t.late ? ' is-late' : '') + '">' + (t.late && (t.day || t.due) !== at ? dmy(t.day || t.due) : t.day ? t.time : 'προθεσμία') + '</span><span class="wo-faces">' + (t.users.map(function (u) { return team[u] ? face(team[u]) : ''; }).join('') || '<i class="is-none" title="Χωρίς ανάθεση">?</i>') + '</span></li>';
    };
    function drawDay(r, by, ex, grid) {
      var b = bounds()[0], strip = '', own = r.notes.filter(function (x) { return x.day === at; }), mine = by[at] || [], free = mine.filter(function (t) { return !t.day || !t.time; }), late = at === WO.today ? r.late : [], num = function (n) { return n ? ' <b>' + n + '</b>' : ''; };
      for (var i = 0; i < 7; i++) { var d = plus(b, i), n = (by[d] || []).length + r.notes.filter(function (x) { return x.day === d; }).length; strip += '<button type="button" data-goto="' + d + '" data-day="' + d + '" class="' + (d === at ? 'is-active' : '') + (d === WO.today ? ' is-now' : '') + '"' + (d === at ? ' aria-current="date"' : '') + '><small>' + DAYS[wd(d)].slice(0, 3) + '</small><strong>' + +d.slice(8) + '</strong><em>' + (n || '') + '</em></button>'; }
      var h = '<div class="wo-strip">' + strip + '</div><div class="wo-daybar"><div class="wo-daytabs" role="tablist">' + [['hours', 'Ωριαίο', mine.length], ['notes', 'Σημειώσεις', own.length]].map(function (x) { return '<button type="button" role="tab" data-page="' + x[0] + '" aria-selected="' + (x[0] === page) + '">' + x[1] + num(x[2]) + '</button>'; }).join('') + '</div>' + (page === 'hours' ? '<button type="button" class="wo-btn is-primary wo-plus" data-plus aria-haspopup="menu" aria-label="Νέα εργασία ή ραντεβού" title="Νέα εργασία ή ραντεβού"><svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg></button>' : '<span class="wo-saved" role="status"></span>') + '</div>';
      if (page === 'hours') h += (late.length ? '<details class="wo-behind"><summary>Εκπρόθεσμες' + num(late.length) + '</summary><ul class="wo-tasks">' + late.map(row).join('') + '</ul></details>' : '') + (free.length || ex[at] ? '<div class="wo-allday"><h3>Χωρίς ώρα</h3>' + (free.length ? '<ul class="wo-tasks">' + free.map(row).join('') + '</ul>' : '') + (ex[at] || []).map(expiry).join('') + '</div>' : '') + grid;
      else h += '<div class="wo-paper"></div>';
      body.innerHTML = h;
      if (page === 'notes') { var paper = $('.wo-paper', body); own.forEach(function (n) { paper.appendChild(entry(n)); }); paper.appendChild(entry(null)); fit(); if (focus) $('.wo-entry:last-child textarea', paper).focus(); }
      focus = false;
    }

    // Notes are written on the page itself and are saved while one writes.
    var pages = [], said = function (t, bad) { var x = $('.wo-saved', body); if (x) { x.textContent = t; x.classList.toggle('is-bad', !!bad); } };
    var grow = function (t) { t.style.height = 'auto'; t.style.height = Math.max(34, t.scrollHeight) + 'px'; }, fit = function () { $$('.wo-paper textarea', body).forEach(grow); };
    function entry(n) {
      var el = document.createElement('article'), day = at; el.className = 'wo-entry'; el.style.setProperty('--c', n ? n.who.color : 'transparent');
      var end = n && (n.answers.length || n.cost !== null) ? '<ol class="wo-answers">' + replies(n.answers) + (n.cost !== null ? '<li class="is-cost">Συνολικό κόστος: <strong>' + money(n.cost) + '</strong></li>' : '') + '</ol>' : '', chip = '<span class="wo-chip">' + state(n ? n.status : '', 'Απάντηση') + '</span>';
      el.dataset.type = 'note'; el.dataset.id = n ? n.id : 0; if (n && n.status) el.classList.add('is-' + n.status);
      if (n && !n.edit) { el.innerHTML = '<p>' + esc(n.body) + '</p><footer><span class="wo-by">' + esc(n.who.name) + '</span>' + chip + '</footer>' + end; return el; }
      var mine = !n || n.who.id === WO.me, st = { id: n ? n.id : 0, last: n ? n.body : '', hide: n ? n.private : 0, busy: null, timer: 0, bad: false, gone: false };
      el.innerHTML = '<textarea rows="1" maxlength="5000" aria-label="' + (n ? 'Σημείωση' : 'Νέα σημείωση') + '" placeholder="' + (n ? '' : 'Γράψε εδώ…') + '"></textarea><footer><span class="wo-by"></span>' + chip + '<button type="button" data-n="task" title="Νέα εργασία από αυτή τη σημείωση">→ Εργασία</button>' + (mine ? '<button type="button" data-n="hide"></button>' : '') + '<button type="button" data-n="delete" aria-label="Διαγραφή σημείωσης" title="Διαγραφή">×</button></footer>' + end;
      var t = $('textarea', el), foot = $('footer', el); t.value = st.last;
      var look = function () { el.classList.toggle('is-new', !st.id); $('span', foot).textContent = n && !mine ? n.who.name : ''; var h = $('[data-n=hide]', foot); if (h) { h.textContent = st.hide ? 'Μόνο εγώ' : 'Όλοι'; h.title = st.hide ? 'Τη βλέπεις μόνο εσύ. Πάτησε για να τη βλέπουν όλοι.' : 'Τη βλέπουν όλοι οι χειριστές. Πάτησε για να τη βλέπεις μόνο εσύ.'; h.setAttribute('aria-pressed', String(!!st.hide)); h.classList.toggle('is-on', !!st.hide); } };
      st.dirty = function () { return !st.gone && !!t.value.trim() && t.value.trim() !== st.last; };
      st.save = function (force) {
        clearTimeout(st.timer);
        if (st.busy) return st.busy.then(function () { return st.save(force); });
        if (st.gone || !(st.dirty() || (force && st.id))) return Promise.resolve();
        var text = t.value.trim() || st.last, first = !st.id; said('Αποθήκευση…');
        st.busy = api('note_save', { id: st.id, day: day, body: text, private: st.hide ? 1 : 0 }).then(function (r) {
          st.id = el.dataset.id = r.id; st.last = text; st.bad = false; st.busy = null; said('Αποθηκεύτηκε'); look();
          if (first) { el.style.setProperty('--c', team[WO.me] ? team[WO.me].color : 'var(--p)'); t.placeholder = ''; if (el.isConnected) el.parentNode.appendChild(entry(null)); }
        }, function (e) { st.busy = null; st.bad = true; said('Δεν αποθηκεύτηκε', true); throw e; });
        return st.busy;
      };
      st.drop = function () {
        clearTimeout(st.timer); st.gone = true;
        return (st.busy ? st.busy.catch(function () {}) : Promise.resolve()).then(function () { return st.id ? api('note_delete', { id: st.id }) : null; }).then(function () { if (st.id) el.remove(); said('Διαγράφηκε'); }).catch(function (e) { st.gone = false; t.value = t.value.trim() ? t.value : st.last; grow(t); fail(e); });
      };
      t.addEventListener('input', function () { grow(t); clearTimeout(st.timer); st.timer = setTimeout(function () { st.save().catch(fail); }, 900); });
      // Rubbing out everything and leaving takes the note away.
      t.addEventListener('blur', function () { if (st.gone) return; if (st.id && !t.value.trim()) st.drop(); else st.save().catch(fail); });
      foot.addEventListener('mousedown', function (e) { e.preventDefault(); });
      foot.addEventListener('click', function (e) {
        var k = (e.target.closest('[data-n]') || { dataset: {} }).dataset.n;
        if (k === 'hide') { st.hide = st.hide ? 0 : 1; look(); st.save(true).catch(function (x) { st.hide = st.hide ? 0 : 1; look(); fail(x); }); }
        if (k === 'delete' && confirm('Να διαγραφεί η σημείωση;')) st.drop();
        if (k === 'task') st.save().then(function () { var text = t.value.trim(), lines = text.split('\n'); if (text) openTask({ kind: 'task', title: lines[0].slice(0, 191), description: lines[0].length > 191 ? text : lines.slice(1).join('\n').trim(), day: day }); }).catch(fail);
      });
      look(); pages.push(st); return el;
    }
    // Nothing leaves the screen before it is saved.
    var flush = function () { return Promise.all(pages.map(function (x) { return x.busy || x.dirty() ? x.save() : null; })); };
    addEventListener('pagehide', function () { flush().catch(function () {}); });
    addEventListener('beforeunload', function (e) { if (pages.some(function (x) { return x.dirty() && (x.bad || x.busy); })) e.preventDefault(); });
    addEventListener('resize', fit);

    // The choice between a task and an appointment, at the button or at the hour that was pressed.
    var ask = function (x, y, d) { spot = d; pop.from = scrollY; pop.hidden = false; pop.style.left = Math.max(8, Math.min(x, innerWidth - pop.offsetWidth - 8)) + 'px'; pop.style.top = Math.max(8, Math.min(y, innerHeight - pop.offsetHeight - 8)) + 'px'; $('button', pop).focus({ preventScroll: true }); };
    var unask = function () { pop.hidden = true; };
    pop.addEventListener('click', function (e) { var b = e.target.closest('[data-kind]'); if (!b) return; unask(); openTask(Object.assign({ kind: b.dataset.kind }, spot, team[who.value] ? { users: [+who.value] } : {})); });
    pop.addEventListener('keydown', function (e) { var a = $$('button', pop); if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); a[a[0] === document.activeElement ? 1 : 0].focus(); } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') unask(); });
    document.addEventListener('mousedown', function (e) { if (!pop.contains(e.target)) unask(); });
    addEventListener('scroll', function () { if (Math.abs(scrollY - pop.from) > 30) unask(); });
    function draw(r) {
      var by = {}, ex = {}, b = bounds(), d;
      r.tasks.forEach(function (t) { var k = t.day || t.due; (by[k] = by[k] || []).push(t); }); r.expiries.forEach(function (x) { (ex[x.day] = ex[x.day] || []).push(x); });
      var cls = function (d) { return (d === WO.today ? ' is-today' : '') + (wd(d) % 6 ? '' : ' is-weekend'); }, h = '';
      if (view === 'month') {
        h = '<div class="wo-month-grid"><div class="wo-dows">' + [1, 2, 3, 4, 5, 6, 0].map(function (i) { return '<span>' + (innerWidth < 761 ? DAYS[i].slice(0, 3) : DAYS[i]) + '</span>'; }).join('') + '</div><div class="wo-days">';
        for (d = b[0]; d <= b[1]; d = plus(d, 1)) {
          var all = (by[d] || []).map(function (t) { return chip(t); }).concat((ex[d] || []).map(expiry)), max = all.length > 4 ? 3 : 4, jot = r.notes.filter(function (n) { return n.day === d; });
          h += '<div class="wo-day' + cls(d) + (d.slice(0, 7) !== at.slice(0, 7) ? ' is-out' : '') + '" data-day="' + d + '"><button type="button" class="wo-daynum" data-goto="' + d + '" title="Άνοιγμα ημέρας">' + +d.slice(8) + '</button>' + (jot.length ? '<button type="button" class="wo-jot" data-goto-page="notes" data-goto="' + d + '" title="' + esc(jot.map(function (n) { return n.body; }).join('\n\n')) + '" aria-label="' + jot.length + (jot.length > 1 ? ' σημειώσεις' : ' σημείωση') + '">✎ ' + jot.length + '</button>' : '') + all.slice(0, max).join('') + (all.length > max ? '<button type="button" class="wo-moreday" data-goto="' + d + '">+' + (all.length - max) + ' ακόμη</button>' : '') + '</div>';
        }
        h += '</div></div>';
      } else if (view === 'week' || view === 'day') {
        var one = view === 'day', lo = 7 * 60, hi = 20 * 60, days = one ? [at] : [0, 1, 2, 3, 4, 5, 6].map(function (i) { return plus(b[0], i); });
        r.tasks.forEach(function (t) { if (days.indexOf(t.day) >= 0 && t.time) { lo = Math.min(lo, Math.floor(HM(t.time) / 60) * 60); hi = Math.max(hi, Math.min(1440, Math.ceil((HM(t.time) + Math.max(30, t.minutes)) / 60) * 60)); } });
        h = one ? '<div class="wo-week is-one">' : '<div class="wo-week"><div class="wo-week-row is-head"><span></span>' + days.map(function (d) { return '<div class="' + cls(d) + '"><button type="button" data-goto="' + d + '" title="Άνοιγμα ημέρας"><small>' + DAYS[wd(d)] + '</small><strong>' + +d.slice(8) + '</strong></button></div>'; }).join('') + '</div><div class="wo-week-row is-all"><span>όλη μέρα</span>' + days.map(function (d) { return '<div class="' + cls(d) + '" data-day="' + d + '">' + (by[d] || []).filter(function (t) { return !t.day || !t.time; }).map(function (t) { return chip(t); }).concat((ex[d] || []).map(expiry), r.notes.filter(function (n) { return n.day === d; }).map(pencil)).join('') + '</div>'; }).join('') + '</div>';
        h += '<div class="wo-week-row is-grid" style="height:' + (hi - lo) / 60 * PX + 'px"><div class="wo-hours">'; for (var m = lo; m < hi; m += 60) h += '<span style="top:' + (m - lo) / 60 * PX + 'px">' + hm(m) + '</span>'; h += '</div>';
        days.forEach(function (d) {
          var list = (by[d] || []).filter(function (t) { return t.day && t.time; }).map(function (t) { var s = HM(t.time); return { t: t, s: s, e: Math.min(1440, s + Math.max(30, t.minutes)) }; }), group = [], end = 0;
          // Items at the same time share the width of the day.
          var close = function () { var lanes = []; group.forEach(function (x) { var i = 0; while (lanes[i] > x.s) i++; lanes[i] = x.e; x.i = i; }); group.forEach(function (x) { x.n = lanes.length; }); group = []; };
          list.forEach(function (x) { if (group.length && x.s >= end) { close(); end = 0; } group.push(x); end = Math.max(end, x.e); }); close();
          h += '<div class="wo-daycol' + cls(d) + '" data-day="' + d + '" data-lo="' + lo + '" style="background-size:100% ' + PX + 'px">' + list.map(function (x) { return chip(x.t, ';top:' + (x.s - lo) / 60 * PX + 'px;height:' + ((x.e - x.s) / 60 * PX - 2) + 'px;left:' + x.i * 100 / x.n + '%;width:calc(' + 100 / x.n + '% - 3px)'); }).join('');
          if (d === WO.today) { var now = new Date(), n = now.getHours() * 60 + now.getMinutes(); if (n > lo && n < hi) h += '<i class="wo-now" style="top:' + (n - lo) / 60 * PX + 'px"></i>'; }
          h += '</div>';
        });
        h += '</div></div>'; if (one) return drawDay(r, by, ex, h);
      } else {
        for (d = b[0]; d <= b[1]; d = plus(d, 1)) if (by[d] || ex[d] || d === WO.today || r.notes.some(function (n) { return n.day === d; })) h += '<section class="wo-agenda' + cls(d) + '" data-day="' + d + '"><h3>' + DAYS[wd(d)] + ' ' + +d.slice(8) + '<small>' + (d === WO.today ? 'σήμερα' : '') + '</small></h3><div>' + ((by[d] || []).map(function (t) { return chip(t); }).concat((ex[d] || []).map(expiry), r.notes.filter(function (n) { return n.day === d; }).map(pencil)).join('') || '<p class="wo-hint">Τίποτα για σήμερα.</p>') + '</div></section>';
        h = h || '<p class="wo-empty">Δεν υπάρχει κάτι σε αυτόν τον μήνα.</p>';
      }
      body.innerHTML = h;
    }
    function load() { return flush().then(show).catch(function (e) { focus = false; fail(e); }); }
    function show() {
      pages = []; unask(); $('#wo-cal-new').hidden = view === 'day'; [who, exp.closest('label'), $('.wo-legend', cal)].forEach(function (x) { x.hidden = view === 'day' && page === 'notes'; });
      var b = bounds(), n = ++seq; try { localStorage.setItem('woCal', JSON.stringify({ view: view, page: page, who: who.value, exp: exp.checked })); } catch (e) {}
      date.value = at; $('h2', cal).textContent = view === 'day' ? DAYS[wd(at)] + ' ' + dmy(at) : view === 'week' ? +b[0].slice(8) + (b[0].slice(0, 7) !== b[1].slice(0, 7) ? '/' + +b[0].slice(5, 7) : '') + ' – ' + +b[1].slice(8) + '/' + +b[1].slice(5, 7) + '/' + b[1].slice(0, 4) : MONTHS[+at.slice(5, 7) - 1] + ' ' + at.slice(0, 4);
      $$('[data-view]', cal).forEach(function (x) { x.classList.toggle('is-active', x.dataset.view === view); x.setAttribute('aria-pressed', String(x.dataset.view === view)); });
      body.classList.add('is-loading');
      return api('tasks_range', { from: b[0], to: b[1], who: who.value, expiries: exp.checked ? 1 : 0, late: view === 'day' && at === WO.today ? 1 : 0 }).then(function (r) { if (n === seq) draw(r); }).catch(fail).finally(function () { if (n === seq) body.classList.remove('is-loading'); });
    }
    refresh = load;
    var timeAt = function (col, y) { return hm(Math.max(0, Math.min(1425, Math.round((+col.dataset.lo + y / PX * 60) / 15) * 15))); };
    cal.addEventListener('click', function (e) {
      var b = e.target.closest('button,a');
      if (b && b.dataset.cal) { var n = +b.dataset.cal; if (!n) at = WO.today; else if (view === 'day') at = plus(at, n); else if (view === 'week') at = plus(at, 7 * n); else at = iso(Date.UTC(+at.slice(0, 4), +at.slice(5, 7) - 1 + n, 1)); return load(); }
      if (b && b.dataset.view) { saved.view = view = b.dataset.view; return load(); }
      if (b && b.dataset.goto) { at = b.dataset.goto; page = b.dataset.gotoPage || (view === 'day' ? page : 'hours'); view = 'day'; return load(); }
      if (b && b.dataset.page) { page = b.dataset.page; focus = page === 'notes' && innerWidth > 900; return load(); }
      if (b && 'plus' in b.dataset) { var q = b.getBoundingClientRect(); return ask(q.right - 270, q.bottom + 6, { day: at }); }
      if (e.target.matches('.wo-paper')) return $('.wo-entry:last-child textarea', body).focus();
      if (b && b.dataset.id) return loadTask(b.dataset.id);
      var c = !b && e.target.closest('.wo-day,.wo-daycol,.is-all [data-day]'); if (!c) return;
      if (c.dataset.lo) { var y = e.clientY - c.getBoundingClientRect().top; ask(e.clientX, e.clientY, { day: c.dataset.day, time: hm(Math.min(1410, Math.floor((+c.dataset.lo + y / PX * 60) / 30) * 30)) }); } else openTask({ kind: 'task', day: c.dataset.day });
    });
    date.addEventListener('change', function () { if (date.value) { at = date.value; load(); } });
    who.addEventListener('change', load); exp.addEventListener('change', load);
    body.addEventListener('dragstart', function (e) { var b = e.target.closest('[data-id]'); if (!b) return e.preventDefault(); held = { id: +b.dataset.id, y: e.clientY - b.getBoundingClientRect().top, time: ($('time', b) || {}).textContent || '' }; if (!/^\d\d:/.test(held.time)) { held.time = ''; held.y = 0; } e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', b.dataset.id); });
    body.addEventListener('dragover', function (e) { var c = held && e.target.closest('[data-day]'); $$('.is-over', body).forEach(function (x) { if (x !== c) x.classList.remove('is-over'); }); if (c) { e.preventDefault(); c.classList.add('is-over'); } });
    body.addEventListener('dragend', function () { held = null; $$('.is-over', body).forEach(function (x) { x.classList.remove('is-over'); }); });
    body.addEventListener('drop', function (e) {
      var c = held && e.target.closest('[data-day]'); if (!c) return; e.preventDefault();
      // In the month the time stays; in the week it follows the place; above the hours it is a whole day.
      var time = c.dataset.lo ? timeAt(c, e.clientY - held.y - c.getBoundingClientRect().top) : view === 'week' ? '' : held.time;
      api('task_move', { id: held.id, day: c.dataset.day, time: time }).then(function () { toast('Μεταφέρθηκε στις ' + dmy(c.dataset.day) + (time ? ', ' + time : '') + '.'); load(); }).catch(function (x) { fail(x); load(); }); held = null;
    });
    load();
  })();

  // ---- Services and renewals ------------------------------------------------------------------
  if (WO.svc) (function () {
    var S = WO.svc, edit = $('#wo-service'), ef = $('form', edit), E = ef.elements, pay = $('#wo-pay'), pf = $('form', pay), rem = $('#wo-remind'), rf = $('form', rem), gross = function (n) { return H.round(n * (1 + S.vat / 100)); };
    var sum = function () { $('#wo-svc-gross').textContent = E.price.value ? money(gross(num(E.price.value))) + ' με ΦΠΑ' : ''; };
    var shift = function (d, n) { var y = +d.slice(0, 4), m = +d.slice(5, 7) - 1 + n, last = new Date(Date.UTC(y, m + 1, 0)).getUTCDate(); return iso(Date.UTC(y, m, Math.min(last, +d.slice(8)))); };
    var openEdit = function (s) { ef.reset(); set(ef, s || { id: '', client_id: S.client ? S.client.id : 0, client: S.client ? S.client.name : '', catalog_id: 0, months: 12, auto_remind: 1, status: 'active', start_date: WO.today, expiry_date: shift(WO.today, 12) }); E.client.closest('label').hidden = !!S.client; $('[data-svc=delete]', ef).hidden = !s; sum(); edit.showModal(); (s || !S.client ? E.client : E.catalog_id).focus(); };
    E.price.addEventListener('input', sum);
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
      delete: function (b) { if (confirm('Να διαγραφεί οριστικά η υπηρεσία;')) busy(b, api('service_delete', { id: +E.id.value })).then(reload).catch(fail); },
      pay: function (b, s) { pf.reset(); pf.elements.amount.disabled = false; $('.wo-lead', pay).textContent = s.client + ' · ' + s.name + (s.label ? ' · ' + s.label : '') + ' · λήξη ' + s.dmy; set(pf, { id: s.id, expiry: s.expiry_date, paid_on: WO.today, amount: s.gross, new_expiry: s.next }); pay.showModal(); },
      remind: function (b, s) {
        // Other services of the customer can go in the same message; those that end within a month are already in.
        var rows = $$('[data-service]').map(function (r) { return JSON.parse(r.dataset.service); }).filter(function (x) { return x.client_id === s.client_id && x.status === 'active' || x.id === s.id; });
        $('#wo-remind-list').innerHTML = rows.map(function (x) { return '<label class="wo-check"><input type="checkbox" value="' + x.id + '"' + (x.id === s.id || Math.abs(ms(x.expiry_date) - ms(s.expiry_date)) <= 30 * DAY ? ' checked' : '') + '><span>' + esc(x.name + (x.label ? ' · ' + x.label : '')) + '</span></label>'; }).join('');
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
      if (k === 'delete') { if (confirm('Να διαγραφεί οριστικά;')) busy(b, api('item_delete', { id: +f.elements.id.value })).then(reload).catch(fail); return; }
      f.reset(); set(f, k === 'edit' ? JSON.parse(b.closest('[data-row]').dataset.row) : { id: '', months: 12, active: 1 }); $('[data-item=delete]', f).hidden = k !== 'edit'; item.showModal(); f.elements.name.focus();
    });
    f.addEventListener('submit', function (e) { e.preventDefault(); busy(e.submitter, api('item_save', collect(f))).then(reload).catch(fail); });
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
    var del = $('#wo-client-delete'); if (del) del.addEventListener('click', function () { if (confirm('Να διαγραφεί οριστικά ο πελάτης;')) busy(del, api('client_delete', { id: +clientForm.dataset.id })).then(function (r) { clean(); location.href = r.url; }).catch(fail); });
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

  // Links of emails and of the creation menu open their window at once; a reload should not open it again.
  if (query.get('task')) loadTask(query.get('task')); else if (query.get('new') === 'task' || query.get('new') === 'appointment') openTask({ kind: query.get('new') });
  if (query.get('task') || query.get('new') || query.get('note') || query.get('p')) { query.delete('task'); query.delete('new'); query.delete('note'); query.delete('p'); window.history.replaceState(null, '', location.pathname + '?' + query + location.hash); }
})();
