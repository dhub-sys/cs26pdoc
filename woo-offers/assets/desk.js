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
    $('#wo-history').hidden = !task; $$('[data-tk=delete],[data-tk=done]', taskForm).forEach(function (b) { b.hidden = !task || (b.dataset.tk === 'done' && ['done', 'cancelled'].indexOf(task.status) >= 0); });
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
  function askDone(t) {
    var log = t.loggable && !t.logged; doneForm.reset();
    set(doneForm, { id: t.id, minutes: t.spent || t.minutes || '', date: t.day && t.day < WO.today ? t.day : WO.today, log: log ? 1 : 0 });
    $('.wo-lead', doneBox).textContent = t.title + (t.client ? ' · ' + t.client : ''); $('#wo-log-in').hidden = !log; $('#wo-log-in span').textContent = 'Καταγραφή του χρόνου στο: ' + t.doc_label; doneBox.showModal(); doneForm.elements.minutes.focus();
  }
  doneForm.addEventListener('submit', function (e) { e.preventDefault(); var d = collect(doneForm); if (d.log && $('#wo-log-in').hidden) d.log = 0; busy(e.submitter, api('task_done', d)).then(function (r) { doneBox.close(); if (taskBox.open) taskBox.close(); toast(r.said); refresh(); }).catch(fail); });
  var tk = {
    done: function (b) { var id = +T.id.value; busy(b, changed ? saveTask() : Promise.resolve()).then(function () { return api('task_get', { id: id }); }).then(function (r) { changed = false; r.task.loggable = r.loggable; askDone(r.task); }).catch(fail); },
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
      return busy(b, api('task_get', { id: id })).then(function (r) { r.task.loggable = r.loggable; askDone(r.task); }).catch(fail);
    }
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
        if (s.dataset.status === 'done') return api('task_get', { id: +c.dataset.id }).then(function (r) { r.task.loggable = r.loggable; askDone(r.task); }).catch(fail);
        api('task_status', { id: +c.dataset.id, status: s.dataset.status }).then(refresh).catch(fail);
      });
    });
  })();

  // ---- Calendar -------------------------------------------------------------------------------
  var cal = $('#wo-cal');
  if (cal) (function () {
    var body = $('#wo-cal-body'), who = $('#wo-cal-who'), exp = $('#wo-cal-exp'), PX = 46, HM = function (t) { return +t.slice(0, 2) * 60 + +t.slice(3); }, hm = function (m) { return ('0' + Math.floor(m / 60)).slice(-2) + ':' + ('0' + m % 60).slice(-2); };
    var saved = {}; try { saved = JSON.parse(localStorage.getItem('woCal')) || {}; } catch (e) {}
    var view = saved.view || 'day', date = $('#wo-cal-date'), draft = { kind: 'note', text: '', time: '', private: false }, focus = query.has('note'), notes = [], at = /^\d{4}-\d\d-\d\d$/.test(query.get('d') || '') ? query.get('d') : WO.today, held = null, seq = 0, more = false;
    if (query.get('d') || focus) view = 'day';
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
    var pencil = function (n) { return '<button type="button" class="wo-ev is-note" data-goto="' + n.day + '" title="' + esc(n.body) + '">✎ ' + esc(n.body.split('\n')[0]) + '</button>'; };
    // The page of one day: what is written down on the left, the hours on the right.
    function drawDay(r, by, ex, grid) {
      var face = function (u) { return '<i style="--c:' + u.color + '" title="' + esc(u.name) + '">' + esc(u.initials) + '</i>'; }, b = bounds()[0], strip = '', mine = by[at] || [], k = draft.kind;
      var row = function (t) {
        var done = t.status === 'done', small = [t.kind === 'appointment' ? 'Ραντεβού' : '', t.client, t.location].filter(Boolean).join(' · ');
        return '<li data-id="' + t.id + '"' + (done ? ' class="is-done"' : '') + '><button type="button" class="wo-tick" data-tick="' + (done ? 'open' : 'done') + '" aria-label="' + esc((done ? 'Άνοιγμα ξανά: ' : 'Ολοκλήρωση: ') + t.title) + '"><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></button><button type="button" class="wo-task-main" data-open><strong>' + esc(t.title) + '</strong>' + (small ? '<small>' + esc(small) + '</small>' : '') + '</button><span class="wo-task-tags">' + (t.priority > 1 ? '<span class="wo-status is-' + (t.priority > 2 ? 'rejected">Επείγον' : 'warn">Υψηλή') + '</span>' : '') + '</span><span class="wo-task-when' + (t.late ? ' is-late' : '') + '">' + (t.late && (t.day || t.due) !== at ? dmy(t.day || t.due) : t.day ? t.time : 'προθεσμία') + '</span><span class="wo-faces">' + (t.users.map(function (u) { return team[u] ? face(team[u]) : ''; }).join('') || '<i class="is-none" title="Χωρίς ανάθεση">?</i>') + '</span></li>';
      };
      for (var i = 0; i < 7; i++) { var d = plus(b, i), n = (by[d] || []).length + r.notes.filter(function (x) { return x.day === d; }).length; strip += '<button type="button" data-goto="' + d + '" data-day="' + d + '" class="' + (d === at ? 'is-active' : '') + (d === WO.today ? ' is-now' : '') + '"' + (d === at ? ' aria-current="date"' : '') + '><small>' + DAYS[wd(d)].slice(0, 3) + '</small><strong>' + +d.slice(8) + '</strong><em>' + (n || '') + '</em></button>'; }
      notes = r.notes;
      var own = notes.filter(function (x) { return x.day === at; }), late = at === WO.today ? r.late : [], head = function (t, n) { return '<h3>' + t + (n ? ' <b>' + n + '</b>' : '') + '</h3>'; };
      body.innerHTML = '<div class="wo-strip">' + strip + '</div><div class="wo-dayview"><div class="wo-daypage"><form class="wo-quick"><div class="wo-seg">' + [['note', 'Σημείωση'], ['task', 'Εργασία'], ['appointment', 'Ραντεβού']].map(function (x) { return '<button type="button" data-quick="' + x[0] + '"' + (x[0] === k ? ' class="is-active"' : '') + ' aria-pressed="' + (x[0] === k) + '">' + x[1] + '</button>'; }).join('') + '</div><textarea rows="' + (k === 'note' ? 3 : 1) + '" maxlength="' + (k === 'note' ? 5000 : 191) + '" aria-label="Νέα καταγραφή" placeholder="' + { note: 'Γράψε μια σημείωση για αυτή την ημέρα…', task: 'Τι πρέπει να γίνει;', appointment: 'Με ποιον ή για τι είναι το ραντεβού;' }[k] + '">' + esc(draft.text) + '</textarea><div class="wo-quick-foot">' + (k === 'note' ? '<label class="wo-check"><input type="checkbox"' + (draft.private ? ' checked' : '') + '><span>Μόνο για μένα</span></label>' : '<label class="wo-inline">Ώρα <input type="time" step="300" value="' + draft.time + '"></label><button type="button" class="wo-btn is-small" data-quick="more">Περισσότερα πεδία</button>') + '<button type="submit" class="wo-btn is-primary">Προσθήκη</button></div></form>'
        + head('Σημειώσεις', own.length) + (own.map(function (x) { return '<article class="wo-notecard" style="--c:' + x.who.color + '"' + (x.edit ? ' data-notecard="' + x.id + '" tabindex="0" role="button"' : '') + '><p>' + esc(x.body) + '</p><small>' + esc(x.who.name) + (x.private ? ' · μόνο για μένα' : '') + '</small></article>'; }).join('') || '<p class="wo-hint">Καμία σημείωση για αυτή την ημέρα.</p>')
        + head('Εργασίες και ραντεβού', mine.length) + (mine.length ? '<ul class="wo-tasks">' + mine.map(row).join('') + '</ul>' : '<p class="wo-hint">Δεν υπάρχει κάτι προγραμματισμένο.</p>')
        + (late.length ? '<div class="is-behind">' + head('Εκπρόθεσμες', late.length) + '<ul class="wo-tasks">' + late.map(row).join('') + '</ul></div>' : '') + (ex[at] ? head('Λήξεις υπηρεσιών', ex[at].length) + ex[at].map(expiry).join('') : '') + '</div><div>' + grid + '</div></div>';
      if (focus) { focus = false; var f = $('.wo-quick textarea', body); f.focus(); f.selectionStart = f.value.length; }
    }
    function draw(r) {
      var by = {}, ex = {}, b = bounds(), d;
      r.tasks.forEach(function (t) { var k = t.day || t.due; (by[k] = by[k] || []).push(t); }); r.expiries.forEach(function (x) { (ex[x.day] = ex[x.day] || []).push(x); });
      var cls = function (d) { return (d === WO.today ? ' is-today' : '') + (wd(d) % 6 ? '' : ' is-weekend'); }, h = '';
      if (view === 'month') {
        h = '<div class="wo-month-grid"><div class="wo-dows">' + [1, 2, 3, 4, 5, 6, 0].map(function (i) { return '<span>' + (innerWidth < 761 ? DAYS[i].slice(0, 3) : DAYS[i]) + '</span>'; }).join('') + '</div><div class="wo-days">';
        for (d = b[0]; d <= b[1]; d = plus(d, 1)) {
          var all = (by[d] || []).map(function (t) { return chip(t); }).concat((ex[d] || []).map(expiry)), max = all.length > 4 ? 3 : 4, jot = r.notes.filter(function (n) { return n.day === d; });
          h += '<div class="wo-day' + cls(d) + (d.slice(0, 7) !== at.slice(0, 7) ? ' is-out' : '') + '" data-day="' + d + '"><button type="button" class="wo-daynum" data-goto="' + d + '" title="Άνοιγμα ημέρας">' + +d.slice(8) + '</button>' + (jot.length ? '<button type="button" class="wo-jot" data-goto="' + d + '" title="' + esc(jot.map(function (n) { return n.body; }).join('\n\n')) + '" aria-label="' + jot.length + (jot.length > 1 ? ' σημειώσεις' : ' σημείωση') + '">✎ ' + jot.length + '</button>' : '') + all.slice(0, max).join('') + (all.length > max ? '<button type="button" class="wo-moreday" data-goto="' + d + '">+' + (all.length - max) + ' ακόμη</button>' : '') + '</div>';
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
    function load() {
      var b = bounds(), n = ++seq; try { localStorage.setItem('woCal', JSON.stringify({ view: view, who: who.value, exp: exp.checked })); } catch (e) {}
      date.value = at; $('h2', cal).textContent = view === 'day' ? DAYS[wd(at)] + ' ' + dmy(at) : view === 'week' ? +b[0].slice(8) + (b[0].slice(0, 7) !== b[1].slice(0, 7) ? '/' + +b[0].slice(5, 7) : '') + ' – ' + +b[1].slice(8) + '/' + +b[1].slice(5, 7) + '/' + b[1].slice(0, 4) : MONTHS[+at.slice(5, 7) - 1] + ' ' + at.slice(0, 4);
      $$('[data-view]', cal).forEach(function (x) { x.classList.toggle('is-active', x.dataset.view === view); x.setAttribute('aria-pressed', String(x.dataset.view === view)); });
      body.classList.add('is-loading');
      return api('tasks_range', { from: b[0], to: b[1], who: who.value, expiries: exp.checked ? 1 : 0, late: view === 'day' && at === WO.today ? 1 : 0 }).then(function (r) { if (n === seq) draw(r); }).catch(fail).finally(function () { if (n === seq) body.classList.remove('is-loading'); });
    }
    // A quick entry that was finished in the full window is no longer a draft.
    refresh = function () { if (more) { more = false; draft.text = draft.time = ''; } return load(); };
    var timeAt = function (col, y) { return hm(Math.max(0, Math.min(1425, Math.round((+col.dataset.lo + y / PX * 60) / 15) * 15))); };
    cal.addEventListener('click', function (e) {
      var b = e.target.closest('button,a'); more = false;
      if (b && b.dataset.cal) { var n = +b.dataset.cal; if (!n) at = WO.today; else if (view === 'day') at = plus(at, n); else if (view === 'week') at = plus(at, 7 * n); else at = iso(Date.UTC(+at.slice(0, 4), +at.slice(5, 7) - 1 + n, 1)); return load(); }
      if (b && b.dataset.view) { saved.view = view = b.dataset.view; return load(); }
      if (b && b.dataset.goto) { at = b.dataset.goto; view = 'day'; return load(); }
      if (b && b.dataset.quick) {
        if (b.dataset.quick === 'more') { openTask(Object.assign({ kind: draft.kind, title: draft.text.trim(), day: at, time: draft.time }, team[who.value] ? { users: [+who.value] } : {})); more = true; return; }
        draft.kind = b.dataset.quick; focus = true; return load();
      }
      var card = e.target.closest('[data-notecard]'); if (card) return editNote(card.dataset.notecard);
      if (b && b.dataset.id) return loadTask(b.dataset.id);
      var c = !b && e.target.closest('.wo-day,.wo-daycol,.is-all [data-day]'); if (!c) return;
      if (c.dataset.lo) { var y = e.clientY - c.getBoundingClientRect().top; openTask({ kind: 'appointment', day: c.dataset.day, time: hm(Math.floor((+c.dataset.lo + y / PX * 60) / 30) * 30) }); } else openTask({ kind: 'task', day: c.dataset.day });
    });
    // Quick entry of the day. What is being written survives a change of day.
    body.addEventListener('input', function (e) { var f = e.target.closest('.wo-quick'); if (!f) return; draft.text = $('textarea', f).value; var t = $('[type=time]', f), c = $('[type=checkbox]', f); if (t) draft.time = t.value; if (c) draft.private = c.checked; });
    body.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && e.target.matches('.wo-quick textarea') && (e.ctrlKey || e.metaKey || (draft.kind !== 'note' && !e.shiftKey))) { e.preventDefault(); e.target.form.requestSubmit(); }
      if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('[data-notecard]')) { e.preventDefault(); editNote(e.target.dataset.notecard); }
    });
    body.addEventListener('submit', function (e) {
      e.preventDefault(); var text = draft.text.trim(), k = draft.kind; if (!text) return $('.wo-quick textarea', body).focus();
      busy($('.wo-quick [type=submit]', body), k === 'note' ? api('note_save', { day: at, body: text, private: draft.private ? 1 : 0 }) : api('task_save', { kind: k, title: text, day: at, time: draft.time, minutes: k === 'appointment' ? 60 : 0, users: who.value === 'none' ? [] : [team[who.value] ? +who.value : WO.me] })).then(function () { draft.text = draft.time = ''; focus = true; load(); }).catch(fail);
    });
    var noteBox = $('#wo-note'), noteForm = $('form', noteBox);
    var editNote = function (id) { set(noteForm, notes.filter(function (n) { return n.id === +id; })[0]); noteBox.showModal(); };
    noteForm.addEventListener('submit', function (e) { e.preventDefault(); busy(e.submitter, api('note_save', collect(noteForm))).then(function () { noteBox.close(); toast('Αποθηκεύτηκε.'); load(); }).catch(fail); });
    noteBox.addEventListener('click', function (e) {
      var b = e.target.closest('[data-note]'); if (!b) return; var f = noteForm.elements;
      if (b.dataset.note === 'delete') { if (confirm('Να διαγραφεί η σημείωση;')) busy(b, api('note_delete', { id: +f.id.value })).then(function () { noteBox.close(); toast('Διαγράφηκε.'); load(); }).catch(fail); return; }
      var lines = f.body.value.trim().split('\n'); noteBox.close(); openTask({ kind: 'task', title: lines[0].slice(0, 191), description: lines[0].length > 191 ? f.body.value : lines.slice(1).join('\n').trim(), day: f.day.value });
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
  if (query.get('task') || query.get('new') || query.get('note')) { query.delete('task'); query.delete('new'); query.delete('note'); window.history.replaceState(null, '', location.pathname + '?' + query + location.hash); }
})();
