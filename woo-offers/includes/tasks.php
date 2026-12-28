<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Tasks and appointments, their operators, their repetition and their history. */
final class Tasks
{
    const KINDS = ['task' => 'Εργασία', 'appointment' => 'Ραντεβού'];
    const STATUSES = ['todo' => 'Προς υλοποίηση', 'doing' => 'Σε εξέλιξη', 'waiting' => 'Σε αναμονή', 'confirmed' => 'Επιβεβαιώθηκε', 'postponed' => 'Αναβάλλεται', 'done' => 'Ολοκληρώθηκε', 'noshow' => 'Δεν προσήλθε', 'cancelled' => 'Ακυρώθηκε'];
    /** The statuses to choose from; an appointment calls some of them differently. */
    const CHOICE = [
        'task' => ['todo' => self::STATUSES['todo'], 'doing' => self::STATUSES['doing'], 'waiting' => self::STATUSES['waiting'], 'postponed' => self::STATUSES['postponed'], 'done' => self::STATUSES['done'], 'cancelled' => self::STATUSES['cancelled']],
        'appointment' => ['todo' => 'Προγραμματισμένο', 'confirmed' => self::STATUSES['confirmed'], 'postponed' => 'Αναβλήθηκε', 'done' => 'Πραγματοποιήθηκε', 'noshow' => self::STATUSES['noshow'], 'cancelled' => self::STATUSES['cancelled']],
    ];
    const CLOSED = ['done', 'cancelled', 'noshow'];
    const OPEN = "('todo','doing','waiting','confirmed','postponed')";
    const PRIORITIES = [0 => 'Χαμηλή', 1 => 'Κανονική', 2 => 'Υψηλή', 3 => 'Επείγον'];
    const REPEAT = ['day' => 'Κάθε ημέρα', 'workday' => 'Κάθε εργάσιμη (Δευ–Παρ)', 'week' => 'Κάθε εβδομάδα', 'month' => 'Κάθε μήνα', 'year' => 'Κάθε χρόνο'];
    const REMIND = [0 => 'Χωρίς υπενθύμιση', 15 => '15 λεπτά πριν', 30 => '30 λεπτά πριν', 60 => '1 ώρα πριν', 120 => '2 ώρες πριν', 1440 => '1 ημέρα πριν', 2880 => '2 ημέρες πριν', 10080 => '1 εβδομάδα πριν'];
    /** Repetitions exist as separate rows this many days ahead. */
    const AHEAD = 120;

    /** Colour of a status. */
    const TONES = ['todo' => 'todo', 'doing' => 'sent', 'waiting' => 'warn', 'confirmed' => 'sent', 'postponed' => 'later', 'done' => 'accepted', 'noshow' => 'warn', 'cancelled' => 'rejected'];

    /** True while a change is saved that its writer wants to keep quiet about. */
    private static bool $quiet = false;

    public static function is_open(array $t): bool { return !in_array($t['status'], self::CLOSED, true); }

    public static function label(array $t): string { return self::CHOICE[$t['kind'] ?? 'task'][$t['status']] ?? self::STATUSES[$t['status']]; }

    // ---- Reading ----

    /** With log, for the archive: newest first, also searches the answers, and an operator is also who answered. Filters: id, client, who (user id or 'none'), open, status, kind, q, from + to, since (of finished ones), limit. */
    public static function query(array $f): array
    {
        global $wpdb;
        $where = ['1=1'];
        $args = [];
        foreach (['id' => 't.id=%d', 'client' => 't.client_id=%d', 'doc' => 't.doc=%s', 'status' => 't.status=%s', 'kind' => 't.kind=%s', 'since' => '(t.status IN ' . self::OPEN . ' OR t.done_at>=%s)'] as $k => $sql) {
            if (!empty($f[$k])) {
                $where[] = $sql;
                $args[] = $f[$k];
            }
        }
        if (!empty($f['open'])) {
            $where[] = 't.status IN ' . self::OPEN;
        }
        if (($f['who'] ?? '') === 'none') {
            $where[] = 'NOT EXISTS (SELECT 1 FROM ' . Install::assignees() . ' a WHERE a.task_id=t.id)';
        } elseif (!empty($f['who'])) {
            $where[] = '(EXISTS (SELECT 1 FROM ' . Install::assignees() . ' a WHERE a.task_id=t.id AND a.user_id=%d)' . (empty($f['log']) ? ')' : ' OR EXISTS (SELECT 1 FROM ' . Install::comments() . " m WHERE m.task_id=t.id AND m.kind='comment' AND m.user_id=%d))");
            array_push($args, (int) $f['who'], ...(empty($f['log']) ? [] : [(int) $f['who']]));
        }
        $date = 'DATE(COALESCE(t.done_at,t.day,t.due,t.created_at))';
        if (!empty($f['log'])) {
            foreach (['after' => '>=', 'before' => '<='] as $k => $op) {
                if (!empty($f[$k])) {
                    $where[] = "$date $op %s";
                    $args[] = $f[$k];
                }
            }
        }
        if (!empty($f['from'])) {
            // Without a place in the calendar, a task shows on its deadline.
            $where[] = 'COALESCE(t.day,t.due) BETWEEN %s AND %s';
            array_push($args, $f['from'], $f['to']);
        }
        foreach (Archive::words($f['q'] ?? '') as $like) {
            $where[] = '(t.title LIKE %s OR t.description LIKE %s OR t.location LIKE %s OR t.contact_name LIKE %s OR t.contact_phone LIKE %s OR c.name LIKE %s' . (empty($f['log']) ? ')' : ' OR EXISTS (SELECT 1 FROM ' . Install::comments() . " m WHERE m.task_id=t.id AND m.kind='comment' AND m.body LIKE %s))");
            array_push($args, ...array_fill(0, empty($f['log']) ? 6 : 7, $like));
        }
        $args[] = (int) ($f['limit'] ?? 1000);
        $order = !empty($f['log']) ? "$date DESC, t.id DESC" : (in_array($f['status'] ?? '', self::CLOSED, true) ? 't.done_at DESC, t.id DESC' : 'COALESCE(t.day,t.due) IS NULL, COALESCE(t.day,t.due), t.time, t.priority DESC, t.id');
        $rows = $wpdb->get_results($wpdb->prepare('SELECT t.*, COALESCE(c.name,\'\') client FROM ' . Install::tasks() . ' t LEFT JOIN ' . Install::clients() . ' c ON c.id=t.client_id WHERE ' . implode(' AND ', $where) . " ORDER BY $order LIMIT %d", $args), ARRAY_A);
        if (!$rows) {
            return [];
        }
        $users = [];
        foreach ($wpdb->get_results('SELECT task_id, user_id FROM ' . Install::assignees() . ' WHERE task_id IN (' . implode(',', array_map('intval', array_column($rows, 'id'))) . ') ORDER BY user_id', ARRAY_A) as $a) {
            $users[$a['task_id']][] = (int) $a['user_id'];
        }
        $labels = self::doc_labels(array_unique(array_filter(array_column($rows, 'doc'))));
        return array_map(static fn($r) => self::row($r, $users[$r['id']] ?? [], $labels[$r['doc']] ?? null), $rows);
    }

    private static function row(array $r, array $users, ?array $doc): array
    {
        foreach (['id', 'client_id', 'priority', 'minutes', 'series', 'remind', 'spent', 'logged', 'reminded', 'created_by'] as $k) {
            $r[$k] = (int) $r[$k];
        }
        $r['cost'] = $r['cost'] === null ? null : (float) $r['cost'];
        $r['day'] = (string) $r['day'];
        $r['due'] = (string) $r['due'];
        $r['users'] = $users;
        $r['doc'] = $doc ? $r['doc'] : '';
        $r['doc_label'] = $doc['label'] ?? '';
        $r['doc_url'] = $doc['url'] ?? '';
        $first = min(array_filter([$r['day'], $r['due']]) ?: ['9999']);
        $r['late'] = self::is_open($r) && $first < wp_date('Y-m-d');
        return $r;
    }

    /** 'contract:12' => label, address and customer of the document. */
    private static function doc_labels(array $docs): array
    {
        global $wpdb;
        $by = $out = [];
        foreach ($docs as $d) {
            [$kind, $id] = explode(':', $d . ':');
            if (isset(Clients::DOCS[$kind]) && (int) $id) {
                $by[$kind][] = (int) $id;
            }
        }
        foreach ($by as $kind => $ids) {
            foreach ($wpdb->get_results('SELECT id, number, title, client_id FROM ' . Clients::table($kind) . ' WHERE id IN (' . implode(',', $ids) . ')', ARRAY_A) as $r) {
                $out[$kind . ':' . $r['id']] = ['label' => Clients::DOCS[$kind][0] . ' ' . $r['number'] . ($r['title'] !== '' ? ' · ' . $r['title'] : ''), 'url' => App::url(['v' => $kind, 'id' => $r['id']]), 'client' => (int) $r['client_id']];
            }
        }
        return $out;
    }

    public static function find(int $id): array
    {
        $t = $id ? self::query(['id' => $id])[0] ?? null : null;
        if (!$t) {
            throw new \RuntimeException('Η εργασία δεν υπάρχει πλέον.');
        }
        return $t;
    }

    public static function history(int $id): array
    {
        global $wpdb;
        return array_map(static fn($r) => ['id' => (int) $r['id'], 'user' => (int) $r['user_id'], 'who' => Team::get((int) $r['user_id'])['name'], 'kind' => $r['kind'], 'body' => $r['body'], 'at' => wp_date('d/m/Y H:i', get_gmt_from_date($r['created_at'], 'U'))],
            $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . Install::comments() . ' WHERE task_id=%d ORDER BY id', $id), ARRAY_A));
    }

    /** Open work for lists: of every repetition only what is due within a week, or else its next one. */
    public static function condense(array $rows): array
    {
        $week = Services::plus(7);
        $seen = [];
        return array_values(array_filter($rows, static function ($t) use ($week, &$seen) {
            if (!$t['series'] || !self::is_open($t)) {
                return true;
            }
            $keep = !isset($seen[$t['series']]) || $t['day'] <= $week;
            $seen[$t['series']] = 1;
            return $keep;
        }));
    }

    // ---- Writing ----

    public static function save(array $in): array
    {
        global $wpdb;
        $id = absint($in['id'] ?? 0);
        $old = $id ? self::find($id) : null;
        $pick = static fn(string $k, array $of, $default) => is_scalar($in[$k] ?? null) && isset($of[$in[$k]]) ? $in[$k] : $default;
        $time = is_string($in['time'] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $in['time']) ? $in['time'] : '';
        $row = ['kind' => $pick('kind', self::KINDS, 'task'), 'title' => Plans::text($in['title'] ?? ''), 'description' => Plans::long($in['description'] ?? ''), 'status' => $pick('status', self::STATUSES, $old['status'] ?? 'todo'), 'priority' => (int) $pick('priority', self::PRIORITIES, 1),
            'category' => $pick('category', Contracts::CATEGORIES, 'other'), 'place' => Plans::place($in['place'] ?? ''), 'location' => Plans::text($in['location'] ?? ''), 'contact_name' => Plans::text($in['contact_name'] ?? ''), 'contact_phone' => Plans::text($in['contact_phone'] ?? '', 60), 'day' => Packages::date($in['day'] ?? '') ?: null, 'time' => $time, 'minutes' => (int) Offer::clamp($in['minutes'] ?? 0, 0, 10080),
            'due' => Packages::date($in['due'] ?? '') ?: null, 'remind' => (int) $pick('remind', self::REMIND, 0)];
        // A task that becomes an appointment, or the reverse, starts again when its status does not exist there.
        if ($old && $old['kind'] !== $row['kind'] && !isset(self::CHOICE[$row['kind']][$row['status']])) {
            $row['status'] = 'todo';
        }
        if ($row['title'] === '') {
            throw new \RuntimeException('Συμπληρώστε τι πρέπει να γίνει.');
        }
        if (!$row['day']) {
            $row['time'] = '';
            if ($row['kind'] === 'appointment') {
                throw new \RuntimeException('Το ραντεβού χρειάζεται ημερομηνία.');
            }
            if ($row['remind'] && !$row['due']) {
                throw new \RuntimeException('Για υπενθύμιση χρειάζεται ημερομηνία ή προθεσμία.');
            }
        }
        [$row['client_id'], $row['doc']] = self::belongs($in);
        $users = array_values(array_intersect(array_map('absint', (array) ($in['users'] ?? [])), array_merge(array_keys(Team::all()), $old['users'] ?? [])));
        $rule = isset(self::REPEAT[(string) (is_scalar($in['repeat'] ?? null) ? $in['repeat'] : '')]) ? $in['repeat'] : '';
        if ($rule !== '') {
            if (!$row['day']) {
                throw new \RuntimeException('Η επανάληψη χρειάζεται ημερομηνία.');
            }
            $until = Packages::date($in['until'] ?? '');
            if ($until !== '' && $until < $row['day']) {
                throw new \RuntimeException('Η επανάληψη τελειώνει πριν από την πρώτη ημερομηνία.');
            }
            $rule = implode(':', [$rule, (int) Offer::clamp($in['every'] ?? 1, 1, 60), (int) substr($row['day'], 8), $until]);
        }
        $row['updated_at'] = $now = current_time('mysql');
        $row['done_at'] = in_array($row['status'], self::CLOSED, true) ? ($old['done_at'] ?? null ?: $now) : null;
        $following = !$old || !$old['series'] || ($in['scope'] ?? '') === 'next';
        if ($old) {
            if ($old['day'] !== (string) $row['day'] || $old['time'] !== $row['time'] || $old['due'] !== (string) $row['due'] || $old['remind'] !== $row['remind']) {
                $row['reminded'] = 0;
            }
            if (!$following) {
                self::ahead($old);
            } elseif ($old['series']) {
                self::cut($old);
            }
        }
        if ($following) {
            $row += ['rule' => $rule, 'series' => $rule !== '' ? $id : 0];
        }
        $ok = $id ? $wpdb->update(Install::tasks(), $row, ['id' => $id]) !== false : $wpdb->insert(Install::tasks(), $row + ['created_by' => get_current_user_id(), 'created_at' => $now]);
        if (!$ok) {
            throw new \RuntimeException('Η εργασία δεν αποθηκεύτηκε. Δοκιμάστε ξανά.');
        }
        $id = $id ?: (int) $wpdb->insert_id;
        self::assign($id, $users);
        if ($following && $rule !== '') {
            $wpdb->update(Install::tasks(), ['series' => $id], ['id' => $id]);
            self::extend($id);
        }
        $t = self::find($id);
        self::$quiet = isset($in['notify']) && !$in['notify'];
        self::changed($old, $t);
        self::$quiet = false;
        return $t;
    }

    /** Customer and document of a task; a document brings its customer along. */
    private static function belongs(array $in): array
    {
        $id = Clients::named($in);
        $doc = is_string($in['doc'] ?? null) ? $in['doc'] : '';
        $d = self::doc_labels([$doc])[$doc] ?? null;
        if (!$d || ($id && $d['client'] !== $id)) {
            return [$id, ''];
        }
        return [$d['client'], $doc];
    }

    private static function assign(int $id, array $users): void
    {
        global $wpdb;
        $wpdb->delete(Install::assignees(), ['task_id' => $id]);
        foreach (array_unique($users) as $u) {
            $wpdb->insert(Install::assignees(), ['task_id' => $id, 'user_id' => $u]);
        }
    }

    private static function log(int $id, string $text, string $kind = 'log'): void
    {
        global $wpdb;
        $wpdb->insert(Install::comments(), ['task_id' => $id, 'user_id' => get_current_user_id(), 'kind' => $kind, 'body' => $text, 'created_at' => current_time('mysql')]);
    }

    public static function when(array $t): string
    {
        if ($t['day'] === '') {
            return $t['due'] !== '' ? 'έως ' . Offer::dmy($t['due']) : 'χωρίς ημερομηνία';
        }
        return self::weekday($t['day']) . ' ' . Offer::dmy($t['day']) . ($t['time'] !== '' ? ', ' . $t['time'] : '');
    }

    public static function weekday(string $day): string { return ['Κυριακή', 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο'][(int) gmdate('w', strtotime($day . ' UTC'))]; }

    /** Keeps the history of a change and tells the operators it concerns. */
    private static function changed(?array $old, array $t): void
    {
        $names = static fn(array $u): string => implode(', ', array_map(static fn($i) => Team::get($i)['name'], $u)) ?: 'κανέναν';
        if ($old) {
            if ($old['status'] !== $t['status']) {
                self::log($t['id'], 'Κατάσταση: ' . self::label($t));
            }
            if ($old['users'] !== $t['users']) {
                self::log($t['id'], 'Ανάθεση σε ' . $names($t['users']));
            }
            if (self::when($old) !== self::when($t)) {
                self::log($t['id'], 'Νέος χρόνος: ' . self::when($t));
            }
        }
        $new = array_diff($t['users'], $old['users'] ?? []);
        self::notify($new, 'Νέα ανάθεση: ' . $t['title'], Team::get(get_current_user_id())['name'] . ' σού ανέθεσε:', $t);
        if ($old && self::is_open($t) && self::when($old) !== self::when($t)) {
            self::notify(array_diff($t['users'], $new), 'Αλλαγή χρόνου: ' . $t['title'], 'Άλλαξε ο χρόνος (ήταν ' . self::when($old) . '):', $t);
        }
    }

    /** Message to operators, never to the one who made the change. A failed message does not undo the work. */
    private static function notify(array $users, string $subject, string $lead, array $t): void
    {
        if (self::$quiet || !Settings::get('task_mail')) {
            return;
        }
        foreach (array_diff($users, [get_current_user_id()]) as $u) {
            self::mail($u, $subject, $lead . "\n\n" . self::text($t));
        }
    }

    public static function mail(int $user, string $subject, string $text): bool
    {
        if (!$to = Team::email($user)) {
            return false;
        }
        try {
            Mailer::send([$to], $subject, $text, ['staff' => true]);
            return true;
        } catch (\RuntimeException $e) {
            error_log('Woo Offers: message to an operator was not sent');
            return false;
        }
    }

    public static function text(array $t): string
    {
        return implode("\n", array_filter([$t['title'], 'Πότε: ' . self::when($t) . ($t['minutes'] ? ' (' . Packages::hm($t['minutes']) . ')' : ''), $t['day'] !== '' && $t['due'] !== '' ? 'Προθεσμία: ' . Offer::dmy($t['due']) : '', $t['client'] !== '' ? 'Πελάτης: ' . $t['client'] : '',
            ($with = implode(' · ', array_filter([$t['contact_name'], $t['contact_phone']]))) !== '' ? 'Με: ' . $with : '',
            $t['location'] !== '' ? 'Τοποθεσία: ' . $t['location'] : '', $t['priority'] > 1 ? 'Προτεραιότητα: ' . self::PRIORITIES[$t['priority']] : '', $t['description'] !== '' ? "\n" . $t['description'] : '', "\n" . self::url($t['id'])]));
    }

    public static function url(int $id): string { return App::url(['v' => 'calendar', 'item' => $id]); }

    /** Takes back a comment; only the one who wrote it. */
    public static function uncomment(int $id): void
    {
        global $wpdb;
        if (!$wpdb->delete(Install::comments(), ['id' => $id, 'user_id' => get_current_user_id(), 'kind' => 'comment'])) {
            throw new \RuntimeException('Το σχόλιο το διαγράφει μόνο όποιος το έγραψε.');
        }
    }

    public static function comment(array $in): array
    {
        $t = self::find(absint($in['id'] ?? 0));
        $body = Plans::long($in['body'] ?? '');
        if ($body === '') {
            throw new \RuntimeException('Το σχόλιο είναι κενό.');
        }
        self::log($t['id'], $body, 'comment');
        self::notify(array_unique(array_merge($t['users'], [$t['created_by']])), 'Σχόλιο: ' . $t['title'], Team::get(get_current_user_id())['name'] . ": \n" . $body, $t);
        return $t;
    }

    /** Postponed: with its reason and, if known, its new time. */
    public static function postpone(int $id, string $day, string $time, string $note): void
    {
        self::find($id);
        if ($day !== '') {
            self::move($id, $day, $time);
        }
        if ($note !== '') {
            self::log($id, $note, 'comment');
        }
        self::status($id, 'postponed');
    }

    public static function status(int $id, string $status): void
    {
        global $wpdb;
        $t = self::find($id);
        if (!isset(self::STATUSES[$status]) || $status === $t['status']) {
            return;
        }
        $wpdb->update(Install::tasks(), ['status' => $status, 'done_at' => in_array($status, self::CLOSED, true) ? current_time('mysql') : null, 'updated_at' => current_time('mysql')], ['id' => $id]);
        self::changed($t, self::find($id));
    }

    public static function move(int $id, string $day, string $time): void
    {
        global $wpdb;
        $t = self::find($id);
        if (Packages::date($day) === '' || !preg_match('/^(|([01]\d|2[0-3]):[0-5]\d)$/', $time)) {
            throw new \RuntimeException('Μη έγκυρη ημερομηνία.');
        }
        self::ahead($t);
        $wpdb->update(Install::tasks(), ['day' => $day, 'time' => $time, 'reminded' => 0, 'updated_at' => current_time('mysql')], ['id' => $id]);
        self::changed($t, self::find($id));
    }

    /** Status, answer and cost of a task. One that is done also takes its time and, when asked, enters it in the contract or the package it belongs to. */
    public static function finish(array $in): string
    {
        global $wpdb;
        $t = self::find(absint($in['id'] ?? 0));
        $status = is_string($in['status'] ?? null) && isset(self::STATUSES[$in['status']]) ? $in['status'] : 'done';
        $spent = (int) Offer::clamp($in['minutes'] ?? 0, 0, 100000);
        $note = Plans::long($in['note'] ?? '');
        $said = $status === 'done' && $t['kind'] === 'task' ? 'Η εργασία ολοκληρώθηκε.' : 'Αποθηκεύτηκε.';
        $label = self::label(['status' => $status] + $t);
        if ($status === 'done' && !empty($in['log']) && !$t['logged'] && self::loggable($t['doc'])) {
            [$kind, $doc] = explode(':', $t['doc']);
            $work = ['work_date' => Packages::date($in['date'] ?? '') ?: wp_date('Y-m-d'), 'title' => $t['title'], 'description' => $note, 'place' => $t['place'], 'minutes' => $spent, 'category' => $t['category'], 'status' => 'done', 'travel' => 1];
            // First the mark, so that two clicks do not enter the work twice.
            if ($wpdb->update(Install::tasks(), ['logged' => 1], ['id' => $t['id'], 'logged' => 0])) {
                try {
                    if ($kind === 'contract') {
                        Contracts::save_work($work + ['contract' => $doc]);
                    } else {
                        $p = Packages::find((int) $doc);
                        Packages::save_entry($work + ['package' => $doc, 'price' => $p ? $p['rate'] : 0]);
                    }
                } catch (\Throwable $e) {
                    $wpdb->update(Install::tasks(), ['logged' => 0], ['id' => $t['id']]);
                    throw $e;
                }
                $said = 'Ολοκληρώθηκε και καταγράφηκε στο έγγραφο.';
                self::log($t['id'], 'Καταγράφηκε στο έγγραφο: ' . $t['doc_label']);
            }
        }
        if ($note !== '') {
            self::log($t['id'], $note, 'comment');
        }
        // Whoever starts or finishes work that nobody had, has taken it on.
        if (!$t['users'] && in_array($status, ['doing', 'done'], true) && Team::get(get_current_user_id())['id']) {
            self::assign($t['id'], [get_current_user_id()]);
            self::log($t['id'], 'Ανέλαβε την εργασία');
        }
        $row = ($status === 'done' ? ['spent' => $spent] : []) + self::cost($in, $t['cost'], static fn($text) => self::log($t['id'], $text));
        if ($row) {
            $wpdb->update(Install::tasks(), $row, ['id' => $t['id']]);
        }
        self::status($t['id'], $status);
        if ($note !== '' || $status !== $t['status']) {
            $t = self::find($t['id']);
            self::notify(array_unique(array_merge($t['users'], [$t['created_by']])), ($status !== 'todo' ? $label : 'Απάντηση') . ': ' . $t['title'], Team::get(get_current_user_id())['name'] . ' – ' . $label . ($note !== '' ? ":\n" . $note : '') . ($t['cost'] !== null ? "\nΣυνολικό κόστος: " . Offer::money($t['cost']) : ''), $t);
        }
        return $said;
    }

    /** Column for the cost, when the form carries it; a change is kept in the history. Empty means no cost. */
    public static function cost(array $in, ?float $old, callable $log): array
    {
        if (!array_key_exists('cost', $in)) {
            return [];
        }
        $new = is_scalar($in['cost']) && (string) $in['cost'] !== '' ? round(Offer::clamp($in['cost'], 0, 9999999), 2) : null;
        if ($new === $old) {
            return [];
        }
        $log($new === null ? 'Αφαιρέθηκε το κόστος' : 'Κόστος: ' . Offer::money($new));
        return ['cost' => $new];
    }

    public static function loggable(string $doc): bool { return (bool) preg_match('/^(contract|package):\d+$/', $doc); }

    public static function delete(int $id, bool $following): void
    {
        global $wpdb;
        $t = self::find($id);
        if ($t['series']) {
            $following ? self::cut($t, true) : self::ahead($t);
        }
        self::trash([$id], $t['title']);
    }

    private static function trash(array $ids, string $label): void
    {
        if ($ids) {
            Trash::move('task', $label, ['tasks' => ['id', $ids], 'assignees' => ['task_id', $ids], 'comments' => ['task_id', $ids]]);
        }
    }

    private static function drop(array $ids): void
    {
        global $wpdb;
        if ($ids) {
            $in = implode(',', array_map('intval', $ids));
            $wpdb->query('DELETE FROM ' . Install::assignees() . " WHERE task_id IN ($in)");
            $wpdb->query('DELETE FROM ' . Install::comments() . " WHERE task_id IN ($in)");
            $wpdb->query('DELETE FROM ' . Install::tasks() . " WHERE id IN ($in)");
        }
    }

    // ---- Repetition. The rows of a series have rising ids; the last one is the pattern for the next. ----

    /** Before one repetition is changed on its own: another one must exist after it to carry the pattern on. */
    private static function ahead(array $t): void
    {
        global $wpdb;
        if ($t['series'] && !$wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Install::tasks() . ' WHERE series=%d AND id>%d LIMIT 1', $t['series'], $t['id'])) && !self::repeat($t)) {
            $wpdb->update(Install::tasks(), ['rule' => ''], ['series' => $t['series']]);
        }
    }

    /** Ends a series at this repetition: later ones that were not touched go away. */
    private static function cut(array $t, bool $keep = false): void
    {
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . Install::tasks() . " WHERE series=%d AND id>%d AND status='todo'", $t['series'], $t['id']));
        $keep ? self::trash($ids, $t['title'] . ' (' . count($ids) . ' επόμενες)') : self::drop($ids);
        $wpdb->update(Install::tasks(), ['rule' => ''], ['series' => $t['series']]);
    }

    public static function next_day(string $day, string $rule): string
    {
        [$freq, $n, $anchor] = explode(':', $rule . ':::');
        $n = max(1, (int) $n);
        $plus = static fn(int $d): string => gmdate('Y-m-d', strtotime($day . ' UTC') + $d * DAY_IN_SECONDS);
        switch ($freq) {
            case 'day': return $plus($n);
            case 'workday': return $plus([1, 1, 1, 1, 1, 3, 2][(int) gmdate('w', strtotime($day . ' UTC'))]);
            case 'week': return $plus(7 * $n);
            default: return Services::shift($day, $freq === 'year' ? 12 * $n : $n, (int) $anchor);
        }
    }

    /** Adds the repetition after this row; none when the series has come to its end. */
    private static function repeat(array $t): ?array
    {
        global $wpdb;
        if ($t['rule'] === '' || $t['day'] === '') {
            return null;
        }
        $until = explode(':', $t['rule'])[3] ?? '';
        $day = $t['day'];
        do { // Days that have already gone by are not filled in.
            $day = self::next_day($day, $t['rule']);
        } while ($day < wp_date('Y-m-d'));
        if ($until !== '' && $day > $until) {
            return null;
        }
        $now = current_time('mysql');
        $row = array_intersect_key($t, array_flip(['kind', 'title', 'description', 'client_id', 'doc', 'priority', 'category', 'place', 'location', 'contact_name', 'contact_phone', 'time', 'minutes', 'series', 'rule', 'remind', 'created_by']));
        $due = $t['due'] !== '' ? gmdate('Y-m-d', strtotime($day . ' UTC') + strtotime($t['due'] . ' UTC') - strtotime($t['day'] . ' UTC')) : null;
        if (!$wpdb->insert(Install::tasks(), $row + ['status' => 'todo', 'day' => $day, 'due' => $due, 'created_at' => $now, 'updated_at' => $now])) {
            return null;
        }
        $id = (int) $wpdb->insert_id;
        self::assign($id, $t['users']);
        return ['id' => $id, 'day' => $day, 'due' => (string) $due] + $t;
    }

    public static function extend(int $series): void
    {
        global $wpdb;
        $last = (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(id) FROM ' . Install::tasks() . ' WHERE series=%d', $series));
        $t = $last ? self::find($last) : null;
        for ($i = 0; $t && $i < 200 && $t['day'] < Services::plus(self::AHEAD); $i++) {
            $t = self::repeat($t);
        }
    }

    public static function extend_all(): void
    {
        global $wpdb;
        foreach ($wpdb->get_col($wpdb->prepare('SELECT t.series FROM ' . Install::tasks() . ' t JOIN (SELECT MAX(id) id FROM ' . Install::tasks() . " WHERE series>0 GROUP BY series) l ON l.id=t.id WHERE t.rule<>'' AND t.day<%s", Services::plus(self::AHEAD))) as $s) {
            self::extend((int) $s);
        }
    }

    // ---- Reminders ----

    /** Open work of the signed-in person: [today, from earlier days]. */
    public static function waiting_for_me(): array
    {
        global $wpdb;
        $today = wp_date('Y-m-d');
        $r = $wpdb->get_row($wpdb->prepare('SELECT SUM(COALESCE(LEAST(t.day,t.due),t.day,t.due)<%s) late, COUNT(*) n FROM ' . Install::tasks() . ' t JOIN ' . Install::assignees() . ' a ON a.task_id=t.id AND a.user_id=%d WHERE t.status IN ' . self::OPEN . ' AND (t.day<=%s OR t.due<=%s)', $today, get_current_user_id(), $today, $today), ARRAY_A);
        return [(int) $r['n'] - (int) $r['late'], (int) $r['late']];
    }

    private static function starts(array $t): int { return (new \DateTimeImmutable($t['day'] . ' ' . $t['time'], wp_timezone()))->getTimestamp(); }

    /** For the alerts of the open page: what starts, or has its reminder, within a day. */
    public static function alerts(): array
    {
        $out = [];
        foreach (self::query(['open' => 1, 'who' => get_current_user_id(), 'from' => Services::plus(-1), 'to' => Services::plus(9)]) as $t) {
            if ($t['day'] === '' || $t['time'] === '' || ($start = self::starts($t)) < time() - 900 || $start - $t['remind'] * 60 > time() + DAY_IN_SECONDS) {
                continue;
            }
            $out[] = ['id' => $t['id'], 'title' => $t['title'], 'kind' => self::KINDS[$t['kind']], 'start' => $start, 'remind' => $t['remind'], 'when' => $t['time'], 'url' => self::url($t['id'])];
        }
        return $out;
    }

    public static function remind(): void
    {
        global $wpdb;
        $now = time();
        foreach (self::due_soon() as $t) {
            $day = $t['day'] ?: $t['due'];
            $start = (new \DateTimeImmutable($day . ' ' . ($t['time'] ?: sprintf('%02d:00', Settings::get('digest_hour'))), wp_timezone()))->getTimestamp();
            if ($start - $t['remind'] * 60 > $now) {
                continue;
            }
            // Marked first: rather one reminder less than the same one every quarter of an hour.
            if ($wpdb->update(Install::tasks(), ['reminded' => 1], ['id' => $t['id'], 'reminded' => 0]) && $now < $start + 2 * HOUR_IN_SECONDS) {
                foreach ($t['users'] ?: [$t['created_by']] as $u) {
                    self::mail($u, 'Υπενθύμιση: ' . $t['title'], "Υπενθύμιση:\n\n" . self::text($t));
                }
            }
        }
    }

    private static function due_soon(): array
    {
        return array_filter(self::query(['open' => 1, 'from' => Services::plus(-2), 'to' => Services::plus(8)]), static fn($t) => $t['remind'] && !$t['reminded']);
    }

    /** One message each morning with the day of every operator. */
    public static function digest(): void
    {
        $today = wp_date('Y-m-d');
        $rows = array_filter(self::query(['open' => 1, 'from' => '1970-01-01', 'to' => $today]), static fn($t) => $t['users']);
        foreach (Team::all() as $u) {
            $mine = array_filter($rows, static fn($t) => in_array($u['id'], $t['users'], true));
            if (!$mine) {
                continue;
            }
            $part = static function (string $title, array $list): string {
                return $list ? $title . "\n" . implode("\n", array_map(static fn($t) => '• ' . ($t['time'] ? $t['time'] . ' ' : '') . $t['title'] . ($t['client'] !== '' ? ' – ' . $t['client'] : ''), $list)) . "\n\n" : '';
            };
            self::mail($u['id'], 'Το πρόγραμμά σου – ' . self::weekday($today) . ' ' . Offer::dmy($today), $part('Σήμερα', array_filter($mine, static fn($t) => !$t['late'])) . $part('Εκπρόθεσμες', array_filter($mine, static fn($t) => $t['late'])) . App::url(['v' => 'calendar']));
        }
    }
}
