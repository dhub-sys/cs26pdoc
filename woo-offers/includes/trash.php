<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** What was deleted, kept as it was for some time. The rows leave their tables, so lists and sums need not know about it. */
final class Trash
{
    const KEEP_DAYS = 90;
    const KINDS = ['offer' => 'Προσφορά', 'package' => 'Πακέτο', 'estimate' => 'Αίτημα', 'contract' => 'Συμβόλαιο', 'plan' => 'Πλάνο', 'client' => 'Πελάτης', 'service' => 'Υπηρεσία πελάτη', 'item' => 'Υπηρεσία καταλόγου', 'task' => 'Εργασία', 'note' => 'Σημείωση', 'entry' => 'Εργασία πακέτου', 'work' => 'Εργασία συμβολαίου'];
    const TABLES = ['offers', 'packages', 'entries', 'estimates', 'contracts', 'works', 'reports', 'plans', 'clients', 'catalog', 'services', 'reminders', 'tasks', 'assignees', 'comments', 'notes'];

    /** A row that cannot come back without another one: table => [column, table of the other, message]. */
    const NEEDS = [
        'packages' => ['plan_id', 'plans', 'το πλάνο του'], 'entries' => ['package_id', 'packages', 'το πακέτο της'], 'works' => ['contract_id', 'contracts', 'το συμβόλαιό της'],
        'services' => ['client_id', 'clients', 'τον πελάτη της'],
    ];

    private static function table(string $t): string
    {
        if (!in_array($t, self::TABLES, true)) {
            throw new \LogicException('Unknown table ' . $t);
        }
        return Install::$t();
    }

    /** @param array<string, array{0:string,1:int[]}> $sets table => [column, values]; the first table is the thing itself */
    public static function move(string $kind, string $label, array $sets): void
    {
        global $wpdb;
        $rows = [];
        foreach ($sets as $t => [$col, $ids]) {
            $ids = implode(',', array_map('intval', $ids)) ?: '0';
            $rows[$t] = $wpdb->get_results('SELECT * FROM ' . self::table($t) . " WHERE $col IN ($ids)", ARRAY_A);
        }
        if (!reset($rows)) {
            return;
        }
        $label = mb_substr(trim($label, " ·"), 0, 300);
        $json = wp_json_encode(array_filter($rows), JSON_UNESCAPED_UNICODE);
        $wpdb->query('START TRANSACTION');
        if (!$json || !$wpdb->insert(Install::trash(), ['kind' => $kind, 'label' => $label, 'data' => $json, 'user_id' => get_current_user_id(), 'ts' => time()])) {
            $wpdb->query('ROLLBACK');
            throw new \RuntimeException('Η διαγραφή δεν έγινε, γιατί δεν γράφτηκε αντίγραφο στον κάδο.');
        }
        foreach ($sets as $t => [$col, $ids]) {
            $ids = implode(',', array_map('intval', $ids)) ?: '0';
            $wpdb->query('DELETE FROM ' . self::table($t) . " WHERE $col IN ($ids)");
        }
        $wpdb->query('COMMIT');
        Log::add('delete', self::KINDS[$kind] . ': ' . $label);
    }

    private static function find(int $id): array
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::trash() . ' WHERE id=%d', $id), ARRAY_A);
        if (!$r) {
            throw new \RuntimeException('Δεν υπάρχει πλέον στον κάδο.');
        }
        return $r;
    }

    private static function exists(string $t, int $id): bool
    {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . self::table($t) . ' WHERE id=%d', $id));
    }

    public static function restore(int $id): void
    {
        global $wpdb;
        $r = self::find($id);
        $sets = (array) json_decode($r['data'], true);
        $first = array_key_first($sets);
        if (isset(self::NEEDS[$first])) {
            [$col, $other, $what] = self::NEEDS[$first];
            if (!self::exists($other, (int) $sets[$first][0][$col])) {
                throw new \RuntimeException('Επαναφέρετε πρώτα ' . $what . '.');
            }
        }
        $quiet = $wpdb->suppress_errors(true);
        $wpdb->query('START TRANSACTION');
        $ok = $wpdb->delete(Install::trash(), ['id' => $id]) === 1;
        foreach ($sets as $t => $rows) {
            foreach ($rows as $row) {
                if ($t !== 'services' && !empty($row['client_id']) && !self::exists('clients', (int) $row['client_id'])) {
                    $row['client_id'] = 0;
                }
                if ($t === 'tasks') { // The series went on without it.
                    $row = ['series' => 0, 'rule' => ''] + $row;
                }
                $ok = $ok && $wpdb->insert(self::table($t), $row);
            }
        }
        $wpdb->query($ok ? 'COMMIT' : 'ROLLBACK');
        $wpdb->suppress_errors($quiet);
        if (!$ok) {
            throw new \RuntimeException('Δεν επανήλθε: ίσως υπάρχει ήδη έγγραφο με τον ίδιο αριθμό.');
        }
        Log::add('restore', self::KINDS[$r['kind']] . ': ' . $r['label']);
    }

    public static function purge(int $id): void
    {
        global $wpdb;
        $r = self::find($id);
        $wpdb->delete(Install::trash(), ['id' => $id]);
        Log::add('purge', self::KINDS[$r['kind']] . ': ' . $r['label']);
    }

    public static function query(int $page): array
    {
        global $wpdb;
        $total = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Install::trash());
        $pages = max(1, (int) ceil($total / Log::PER_PAGE));
        $page = min($pages, max(1, $page));
        return ['rows' => $wpdb->get_results($wpdb->prepare('SELECT id,kind,label,user_id,ts FROM ' . Install::trash() . ' ORDER BY id DESC LIMIT %d OFFSET %d', Log::PER_PAGE, ($page - 1) * Log::PER_PAGE), ARRAY_A), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function clean(): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('DELETE FROM ' . Install::trash() . ' WHERE ts<%d', time() - self::KEEP_DAYS * DAY_IN_SECONDS));
    }
}
