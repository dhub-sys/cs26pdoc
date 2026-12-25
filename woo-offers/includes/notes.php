<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Notes of a day in the calendar: for everybody, or only for the one who wrote them. */
final class Notes
{
    private static function seen(): string
    {
        global $wpdb;
        return $wpdb->prepare('(private=0 OR user_id=%d)', get_current_user_id());
    }

    /** Kept as typed, "<" included: it is plain text and is escaped wherever it is shown. */
    private static function text($v): string
    {
        $v = is_string($v) ? str_replace("\r", '', wp_check_invalid_utf8($v)) : '';
        return trim(mb_substr((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $v), 0, 5000));
    }

    private static function editable(array $r): bool { return (int) $r['user_id'] === get_current_user_id() || App::can_configure(); }

    public static function between(string $from, string $to): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . Install::notes() . ' WHERE day BETWEEN %s AND %s AND ' . self::seen() . ' ORDER BY day, id LIMIT 1000', $from, $to), ARRAY_A);
        return self::rows($rows);
    }

    private static function rows(array $rows): array
    {
        $answers = Archive::answers('note_id', array_column($rows, 'id'));
        return array_map(static fn($r) => ['id' => (int) $r['id'], 'day' => $r['day'], 'body' => $r['body'], 'private' => (int) $r['private'], 'edit' => self::editable($r), 'status' => $r['status'], 'cost' => $r['cost'] === null ? null : (float) $r['cost'], 'answers' => $answers[$r['id']] ?? [], 'who' => array_diff_key(Team::get((int) $r['user_id']), ['email' => 1])], $rows);
    }

    /** For the archive: notes that got a status. Same filters as Tasks::query with log. */
    public static function log(array $f): array
    {
        global $wpdb;
        $date = 'DATE(COALESCE(n.done_at,n.day))';
        $where = ["n.status<>''", str_replace(['private', 'user_id'], ['n.private', 'n.user_id'], self::seen())];
        $args = [];
        foreach (['after' => '>=', 'before' => '<='] as $k => $op) {
            if (!empty($f[$k])) {
                $where[] = "$date $op %s";
                $args[] = $f[$k];
            }
        }
        if (!empty($f['who'])) {
            $where[] = '(n.user_id=%d OR EXISTS (SELECT 1 FROM ' . Install::comments() . ' m WHERE m.note_id=n.id AND m.user_id=%d))';
            array_push($args, (int) $f['who'], (int) $f['who']);
        }
        if (($f['q'] ?? '') !== '') {
            $like = '%' . $wpdb->esc_like($f['q']) . '%';
            $where[] = '(n.body LIKE %s OR EXISTS (SELECT 1 FROM ' . Install::comments() . " m WHERE m.note_id=n.id AND m.kind='comment' AND m.body LIKE %s))";
            array_push($args, $like, $like);
        }
        $args[] = (int) ($f['limit'] ?? 1000);
        return $wpdb->get_results($wpdb->prepare("SELECT n.*, $date at FROM " . Install::notes() . ' n WHERE ' . implode(' AND ', $where) . " ORDER BY at DESC, n.id DESC LIMIT %d", $args), ARRAY_A);
    }

    public static function find(int $id): array
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::notes() . ' WHERE id=%d AND ' . self::seen(), $id), ARRAY_A);
        if (!$r) {
            throw new \RuntimeException('Η σημείωση δεν υπάρχει πλέον.');
        }
        return $r;
    }

    public static function get(int $id): array { return self::rows([self::find($id)])[0]; }

    /** Status, answer and cost: from anyone who sees the note, also when only its writer may change the text. */
    public static function answer(array $in): void
    {
        global $wpdb;
        $r = self::find(absint($in['id'] ?? 0));
        $status = is_string($in['status'] ?? null) && ($in['status'] === '' || isset(Tasks::STATUSES[$in['status']])) ? $in['status'] : $r['status'];
        $body = self::text($in['note'] ?? '');
        $log = static fn(string $text, string $kind = 'log') => $wpdb->insert(Install::comments(), ['note_id' => $r['id'], 'user_id' => get_current_user_id(), 'kind' => $kind, 'body' => $text, 'created_at' => current_time('mysql')]);
        if ($body !== '' && !$log($body, 'comment')) {
            throw new \RuntimeException('Η απάντηση δεν αποθηκεύτηκε. Δοκιμάστε ξανά.');
        }
        $row = Tasks::cost($in, $r['cost'] === null ? null : (float) $r['cost'], $log);
        if ($status !== $r['status']) {
            $row += ['status' => $status, 'done_at' => in_array($status, ['done', 'cancelled'], true) ? current_time('mysql') : null];
            $log('Κατάσταση: ' . (Tasks::STATUSES[$status] ?? 'Απλή σημείωση'));
        }
        if ($row) {
            $wpdb->update(Install::notes(), $row, ['id' => $r['id']]);
        }
        if (($body !== '' || $status !== $r['status']) && (int) $r['user_id'] !== get_current_user_id() && Settings::get('task_mail')) {
            $title = Archive::title($r['body']);
            $cost = $row['cost'] ?? $r['cost'];
            Tasks::mail((int) $r['user_id'], (Tasks::STATUSES[$status] ?? 'Απάντηση') . ': ' . $title, Team::get(get_current_user_id())['name'] . ($status !== '' ? ' – ' . Tasks::STATUSES[$status] : '') . ($body !== '' ? ":\n" . $body : '') . ($cost !== null ? "\nΣυνολικό κόστος: " . Offer::money((float) $cost) : '') . "\n\nΣημείωση: " . $r['body'] . "\n\n" . App::url(['v' => 'calendar', 'd' => $r['day'], 'p' => 'notes']));
        }
    }

    private static function need(int $id): array
    {
        $r = self::find($id);
        if (!self::editable($r)) {
            throw new \RuntimeException('Τη σημείωση την αλλάζει όποιος την έγραψε ή ένας διαχειριστής.');
        }
        return $r;
    }

    /** Returns the id: the page saves while one writes, and has to know which note goes on. */
    public static function save(array $in): int
    {
        global $wpdb;
        $row = ['day' => Packages::date($in['day'] ?? ''), 'body' => self::text($in['body'] ?? ''), 'private' => empty($in['private']) ? 0 : 1, 'updated_at' => current_time('mysql')];
        if ($row['day'] === '' || $row['body'] === '') {
            throw new \RuntimeException('Γράψε πρώτα τη σημείωση.');
        }
        $id = absint($in['id'] ?? 0);
        $old = $id ? self::need($id) : null;
        if ($old && (int) $old['user_id'] !== get_current_user_id()) {
            unset($row['private']); // Hiding somebody else's note would hide it from the one who hides it.
        }
        if (($id ? $wpdb->update(Install::notes(), $row, ['id' => $id]) : $wpdb->insert(Install::notes(), $row + ['user_id' => get_current_user_id(), 'created_at' => $row['updated_at']])) === false) {
            throw new \RuntimeException('Η σημείωση δεν αποθηκεύτηκε. Δοκιμάστε ξανά.');
        }
        return $id ?: (int) $wpdb->insert_id;
    }

    public static function delete(int $id): void
    {
        global $wpdb;
        self::need($id);
        $wpdb->delete(Install::notes(), ['id' => $id]);
        $wpdb->delete(Install::comments(), ['note_id' => $id]);
    }

    public static function search(string $like): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT day, body FROM ' . Install::notes() . ' WHERE body LIKE %s AND ' . self::seen() . ' ORDER BY day DESC LIMIT 5', $like), ARRAY_A);
    }
}
