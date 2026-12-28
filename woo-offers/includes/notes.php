<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Notes of a day: calls, leads, meetings. For everybody, or only for the one who wrote them and the one they were given to. */
final class Notes
{
    const KINDS = ['call' => 'Τηλεφώνημα', 'lead' => 'Ενδιαφέρον πελάτη', 'meeting' => 'Συνάντηση', 'note' => 'Σημείωση', 'other' => 'Άλλο'];

    private static function seen(): string
    {
        return sprintf('(n.private=0 OR n.user_id=%1$d OR n.assignee_id=%1$d)', get_current_user_id());
    }

    /** Kept as typed, "<" included: it is plain text and is escaped wherever it is shown. */
    private static function text($v): string
    {
        $v = is_string($v) ? str_replace("\r", '', wp_check_invalid_utf8($v)) : '';
        return trim(mb_substr((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $v), 0, 5000));
    }

    private static function editable(array $r): bool { return (int) $r['user_id'] === get_current_user_id() || App::can_configure(); }

    public static function title(array $n): string { return $n['title'] !== '' ? $n['title'] : (Archive::title($n['body']) ?: self::KINDS[$n['kind']]); }

    public static function url(array $n): string { return App::url(['v' => 'calendar', 'd' => $n['day'], 'p' => 'notes']) . '#wo-n' . $n['id']; }

    private static function query(string $where, array $args, string $order): array
    {
        global $wpdb;
        $sql = "SELECT n.*, COALESCE(c.name,'') client FROM " . Install::notes() . ' n LEFT JOIN ' . Install::clients() . ' c ON c.id=n.client_id WHERE ' . self::seen() . " AND $where ORDER BY $order";
        $rows = $wpdb->get_results($wpdb->prepare($sql, $args), ARRAY_A);
        $answers = Archive::answers('note_id', array_column($rows, 'id'));
        return array_map(static function ($r) use ($answers) {
            foreach (['id', 'user_id', 'assignee_id', 'client_id', 'private', 'pinned'] as $k) {
                $r[$k] = (int) $r[$k];
            }
            return ['kind' => isset(self::KINDS[$r['kind']]) ? $r['kind'] : 'note', 'cost' => $r['cost'] === null ? null : (float) $r['cost'], 'followup' => (string) $r['followup'], 'edit' => self::editable($r), 'answers' => $answers[$r['id']] ?? []] + $r;
        }, $rows);
    }

    /** Notes of a day: the important ones first, then the newest. */
    public static function on(string $day): array { return self::query('n.day=%s', [$day], 'n.pinned DESC, n.id DESC LIMIT 300'); }

    /** Notes of other days that ask to be taken up again on this one. */
    public static function followups(string $day): array { return self::query('n.followup=%s AND n.day<>%s', [$day, $day], 'n.id LIMIT 100'); }

    /** What others gave to the signed-in person in the last 30 days and is not closed. */
    public static function mine(): array { return self::query("n.assignee_id=%d AND n.user_id<>%d AND n.day>=%s AND n.status NOT IN ('done','cancelled')", [get_current_user_id(), get_current_user_id(), Services::plus(-30)], 'n.day DESC, n.id DESC LIMIT 15'); }

    /** Number of notes per day. */
    public static function counts(string $from, string $to): array
    {
        global $wpdb;
        return array_map('intval', array_column($wpdb->get_results($wpdb->prepare('SELECT n.day, COUNT(*) c FROM ' . Install::notes() . ' n WHERE ' . self::seen() . ' AND n.day BETWEEN %s AND %s GROUP BY n.day', $from, $to), ARRAY_A), 'c', 'day'));
    }

    private static function matching(string $q): array
    {
        $where = '1=1';
        $args = [];
        foreach (Archive::words($q) as $like) {
            $where .= ' AND (n.title LIKE %s OR n.body LIKE %s OR n.contact_name LIKE %s OR n.phone LIKE %s OR n.email LIKE %s OR EXISTS (SELECT 1 FROM ' . Install::clients() . ' k WHERE k.id=n.client_id AND k.name LIKE %s) OR EXISTS (SELECT 1 FROM ' . Install::comments() . " m WHERE m.note_id=n.id AND m.kind='comment' AND m.body LIKE %s))";
            array_push($args, ...array_fill(0, 7, $like));
        }
        return [$where, $args];
    }

    public static function search(string $q, int $limit = 60): array
    {
        [$where, $args] = self::matching($q);
        return $args ? self::query($where, array_merge($args, [$limit]), 'n.day DESC, n.id DESC LIMIT %d') : [];
    }

    /** For the archive: notes that got a status. Same filters as Tasks::query with log. */
    public static function log(array $f): array
    {
        global $wpdb;
        $date = 'DATE(COALESCE(n.done_at,n.day))';
        [$where, $args] = self::matching($f['q'] ?? '');
        $where = ["n.status<>''", self::seen(), $where];
        foreach (['after' => "$date>=%s", 'before' => "$date<=%s", 'client' => 'n.client_id=%d'] as $k => $sql) {
            if (!empty($f[$k])) {
                $where[] = $sql;
                $args[] = $f[$k];
            }
        }
        if (!empty($f['who'])) {
            $where[] = '(n.user_id=%d OR n.assignee_id=%d OR EXISTS (SELECT 1 FROM ' . Install::comments() . ' m WHERE m.note_id=n.id AND m.user_id=%d))';
            array_push($args, ...array_fill(0, 3, (int) $f['who']));
        }
        $args[] = (int) ($f['limit'] ?? 1000);
        return $wpdb->get_results($wpdb->prepare("SELECT n.*, COALESCE(c.name,'') client, $date at FROM " . Install::notes() . ' n LEFT JOIN ' . Install::clients() . ' c ON c.id=n.client_id WHERE ' . implode(' AND ', $where) . ' ORDER BY at DESC, n.id DESC LIMIT %d', $args), ARRAY_A);
    }

    public static function find(int $id): array
    {
        $r = self::query('n.id=%d', [$id], 'n.id')[0] ?? null;
        if (!$r) {
            throw new \RuntimeException('Η σημείωση δεν υπάρχει πλέον.');
        }
        return $r;
    }

    /** Status, answer and cost: from anyone who sees the note, also when only its writer may change the text. */
    public static function answer(array $in): void
    {
        global $wpdb;
        $r = self::find(absint($in['id'] ?? 0));
        $states = Tasks::CHOICE['task'];
        $status = is_string($in['status'] ?? null) && ($in['status'] === '' || isset($states[$in['status']])) ? $in['status'] : $r['status'];
        $body = self::text($in['note'] ?? '');
        $log = static fn(string $text, string $kind = 'log') => $wpdb->insert(Install::comments(), ['note_id' => $r['id'], 'user_id' => get_current_user_id(), 'kind' => $kind, 'body' => $text, 'created_at' => current_time('mysql')]);
        if ($body !== '' && !$log($body, 'comment')) {
            throw new \RuntimeException('Η απάντηση δεν αποθηκεύτηκε. Δοκιμάστε ξανά.');
        }
        $row = Tasks::cost($in, $r['cost'], $log);
        if ($status !== $r['status']) {
            $row += ['status' => $status, 'done_at' => in_array($status, Tasks::CLOSED, true) ? current_time('mysql') : null];
            $log('Κατάσταση: ' . ($states[$status] ?? 'Απλή σημείωση'));
        }
        if ($row) {
            $wpdb->update(Install::notes(), $row, ['id' => $r['id']]);
        }
        if (($body !== '' || $status !== $r['status']) && Settings::get('task_mail')) {
            $cost = $row['cost'] ?? $r['cost'];
            $text = Team::get(get_current_user_id())['name'] . ($status !== '' ? ' – ' . $states[$status] : '') . ($body !== '' ? ":\n" . $body : '') . ($cost !== null ? "\nΣυνολικό κόστος: " . Offer::money((float) $cost) : '');
            foreach (array_diff(array_unique(array_filter([$r['user_id'], $r['assignee_id']])), [get_current_user_id()]) as $u) {
                Tasks::mail($u, ($states[$status] ?? 'Απάντηση') . ': ' . self::title($r), $text . "\n\n" . self::plain($r));
            }
        }
    }

    /** A note in a message. */
    private static function plain(array $r): string
    {
        return implode("\n", array_filter([self::KINDS[$r['kind']] . ' ' . Offer::dmy($r['day']) . ($r['title'] !== '' ? ': ' . $r['title'] : ''), $r['body'], ($who = implode(' · ', array_filter([$r['contact_name'], $r['phone'], $r['email']]))) !== '' ? 'Επαφή: ' . $who : '', $r['client'] !== '' ? 'Πελάτης: ' . $r['client'] : '', $r['followup'] !== '' ? 'Follow-up: ' . Offer::dmy($r['followup']) : ''])) . "\n\n" . self::url($r);
    }

    private static function need(int $id): array
    {
        $r = self::find($id);
        if (!$r['edit']) {
            throw new \RuntimeException('Τη σημείωση την αλλάζει όποιος την έγραψε ή ένας διαχειριστής.');
        }
        return $r;
    }

    public static function save(array $in): int
    {
        global $wpdb;
        $id = absint($in['id'] ?? 0);
        $old = $id ? self::need($id) : null;
        $row = ['day' => Packages::date($in['day'] ?? ''), 'kind' => is_string($in['kind'] ?? null) && isset(self::KINDS[$in['kind']]) ? $in['kind'] : 'note', 'title' => Plans::text($in['title'] ?? ''), 'body' => self::text($in['body'] ?? ''), 'contact_name' => Plans::text($in['contact_name'] ?? ''), 'phone' => Plans::text($in['phone'] ?? '', 60), 'email' => sanitize_email(is_string($in['email'] ?? null) ? $in['email'] : ''),
            'followup' => Packages::date($in['followup'] ?? '') ?: null, 'pinned' => empty($in['pinned']) ? 0 : 1, 'private' => empty($in['private']) ? 0 : 1, 'updated_at' => current_time('mysql')];
        if ($row['day'] === '') {
            throw new \RuntimeException('Συμπληρώστε την ημέρα.');
        }
        if ($row['title'] === '' && $row['body'] === '') {
            throw new \RuntimeException('Γράψε τίτλο ή κείμενο.');
        }
        $to = absint($in['assignee_id'] ?? 0);
        $row['assignee_id'] = isset(Team::all()[$to]) || ($old && $old['assignee_id'] === $to) ? $to : 0;
        $row['client_id'] = Clients::named($in);
        if ($old && $old['user_id'] !== get_current_user_id()) {
            unset($row['private']); // Hiding somebody else's note would hide it from the one who hides it.
        }
        if (($id ? $wpdb->update(Install::notes(), $row, ['id' => $id]) : $wpdb->insert(Install::notes(), $row + ['user_id' => get_current_user_id(), 'created_at' => $row['updated_at']])) === false) {
            throw new \RuntimeException('Η σημείωση δεν αποθηκεύτηκε. Δοκιμάστε ξανά.');
        }
        $id = $id ?: (int) $wpdb->insert_id;
        if ($row['assignee_id'] && $row['assignee_id'] !== get_current_user_id() && $row['assignee_id'] !== ($old['assignee_id'] ?? 0) && !empty($in['notify']) && Settings::get('task_mail')) {
            $r = self::find($id);
            Tasks::mail($r['assignee_id'], self::KINDS[$r['kind']] . ': ' . self::title($r), Team::get(get_current_user_id())['name'] . " σού έστειλε μια σημείωση:\n\n" . self::plain($r));
        }
        return $id;
    }

    public static function delete(int $id): void
    {
        global $wpdb;
        $n = self::need($id);
        if (empty($n['private'])) {
            Trash::move('note', self::title($n), ['notes' => ['id', [$id]], 'comments' => ['note_id', [$id]]]);
            return;
        }
        // A private note leaves no copy that others could read.
        $wpdb->delete(Install::notes(), ['id' => $id]);
        $wpdb->delete(Install::comments(), ['note_id' => $id]);
    }
}
