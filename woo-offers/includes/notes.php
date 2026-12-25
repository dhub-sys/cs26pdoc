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
        return array_map(static fn($r) => ['id' => (int) $r['id'], 'day' => $r['day'], 'body' => $r['body'], 'private' => (int) $r['private'], 'edit' => self::editable($r), 'who' => array_diff_key(Team::get((int) $r['user_id']), ['email' => 1])], $rows);
    }

    private static function need(int $id): array
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::notes() . ' WHERE id=%d AND ' . self::seen(), $id), ARRAY_A);
        if (!$r) {
            throw new \RuntimeException('Η σημείωση δεν υπάρχει πλέον.');
        }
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
    }

    public static function search(string $like): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT day, body FROM ' . Install::notes() . ' WHERE body LIKE %s AND ' . self::seen() . ' ORDER BY day DESC LIMIT 5', $like), ARRAY_A);
    }
}
