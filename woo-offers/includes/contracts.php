<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Monthly maintenance contracts: the work of every month and the report the customer gets for it. */
final class Contracts
{
    const STATUSES = ['active' => 'Ενεργό', 'ended' => 'Έληξε'];
    /** key => [label, icon of Pdf::ICONS] */
    const CATEGORIES = [
        'updates' => ['Ενημερώσεις', 'refresh'], 'backup' => ['Αντίγραφα ασφαλείας', 'database'], 'security' => ['Ασφάλεια', 'shield'], 'monitor' => ['Έλεγχος & παρακολούθηση', 'pulse'],
        'hardware' => ['Εξοπλισμός & δίκτυο', 'server'], 'support' => ['Υποστήριξη χρηστών', 'user'], 'web' => ['Λογισμικό, άδειες & email', 'globe'], 'other' => ['Λοιπές εργασίες', 'tool'],
    ];
    const WORK = ['planned' => 'Εκκρεμεί', 'done' => 'Ολοκληρώθηκε', 'action' => 'Χρειάζεται ενέργεια'];
    const MONTHS = ['Ιανουάριος', 'Φεβρουάριος', 'Μάρτιος', 'Απρίλιος', 'Μάιος', 'Ιούνιος', 'Ιούλιος', 'Αύγουστος', 'Σεπτέμβριος', 'Οκτώβριος', 'Νοέμβριος', 'Δεκέμβριος'];
    const ROUTINE = [['updates', 'Ενημερώσεις λειτουργικών συστημάτων και εφαρμογών'], ['backup', 'Έλεγχος αντιγράφων ασφαλείας'], ['security', 'Έλεγχος antivirus και firewall'], ['monitor', 'Έλεγχος υγείας δίσκων και ελεύθερου χώρου'], ['hardware', 'Έλεγχος δικτύου και εξοπλισμού']];

    public static function blank(): array
    {
        return ['id' => 0, 'number' => self::next_number(), 'status' => 'active', 'start_date' => wp_date('Y-m-d'), 'title' => '', 'fee' => 0.0, 'covers' => '', 'notes' => '', 'show_time' => 0, 'cover' => (int) Settings::get('cover'),
            'customer' => ['name' => '', 'vat_no' => '', 'contact' => '', 'address' => '', 'phone' => '', 'email' => ''],
            'routine' => array_map(static fn($r) => ['category' => $r[0], 'title' => $r[1], 'place' => 'remote'], self::ROUTINE)];
    }

    public static function sanitize(array $in): array
    {
        $c = ['id' => absint($in['id'] ?? 0), 'number' => Plans::text($in['number'] ?? '', 60), 'status' => ($in['status'] ?? '') === 'ended' ? 'ended' : 'active',
            'start_date' => Packages::date($in['start_date'] ?? '') ?: wp_date('Y-m-d'), 'title' => Plans::text($in['title'] ?? ''), 'fee' => Plans::amount($in['fee'] ?? 0), 'covers' => Plans::long($in['covers'] ?? ''), 'notes' => Plans::long($in['notes'] ?? ''),
            'show_time' => empty($in['show_time']) ? 0 : 1, 'cover' => empty($in['cover']) ? 0 : 1, 'customer' => Packages::customer((array) ($in['customer'] ?? [])), 'routine' => []];
        foreach (array_slice((array) ($in['routine'] ?? []), 0, 100) as $r) {
            $r = (array) $r;
            if (($title = Plans::text($r['title'] ?? '')) !== '') {
                $c['routine'][] = ['category' => self::category($r['category'] ?? ''), 'title' => $title, 'place' => Plans::place($r['place'] ?? '')];
            }
        }
        return $c;
    }

    private static function category($v): string { return is_string($v) && isset(self::CATEGORIES[$v]) ? $v : 'other'; }

    public static function next_number(): string { return Packages::next(Install::contracts(), 'ΣΥΜ-'); }

    // ---- Months, as "2026-12" ----

    public static function month($v): string { return is_string($v) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $v) ? $v : wp_date('Y-m'); }

    public static function shift(string $month, int $by): string { return gmdate('Y-m', gmmktime(0, 0, 0, (int) substr($month, 5) + $by, 1, (int) substr($month, 0, 4))); }

    public static function month_name(string $month): string { return self::MONTHS[(int) substr($month, 5) - 1] . ' ' . substr($month, 0, 4); }

    /** "τον Δεκέμβριο 2026" */
    public static function in_month(string $month): string { return 'τον ' . mb_substr(self::MONTHS[(int) substr($month, 5) - 1], 0, -1) . ' ' . substr($month, 0, 4); }

    /** Today, or the day of the month nearest to it. */
    public static function day(string $month): string
    {
        $today = wp_date('Y-m-d');
        $now = substr($today, 0, 7);
        return $month === $now ? $today : ($month > $now ? $month . '-01' : $month . '-' . gmdate('t', gmmktime(0, 0, 0, (int) substr($month, 5), 1, (int) substr($month, 0, 4))));
    }

    // ---- Contracts ----

    private static function row(array $r): array
    {
        $c = array_merge(self::blank(), (array) json_decode($r['data'], true));
        foreach (['number', 'status', 'title', 'start_date'] as $k) {
            $c[$k] = $r[$k];
        }
        return ['id' => (int) $r['id'], 'fee' => (float) $r['fee']] + $c;
    }

    public static function find(int $id): ?array
    {
        global $wpdb;
        $r = $id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::contracts() . ' WHERE id=%d', $id), ARRAY_A) : null;
        return $r ? self::row($r) : null;
    }

    private static function need($id): array
    {
        $c = self::find(absint($id));
        if (!$c) {
            throw new \RuntimeException('Το συμβόλαιο δεν υπάρχει πλέον.');
        }
        return $c;
    }

    public static function save(array $c): int
    {
        if ($c['customer']['name'] === '') {
            throw new \RuntimeException('Συμπληρώστε το όνομα ή την επωνυμία του πελάτη.');
        }
        if ($c['id']) {
            self::need($c['id']);
        }
        $data = array_intersect_key($c, array_flip(['covers', 'notes', 'show_time', 'cover', 'customer', 'routine']));
        $row = array_intersect_key($c, array_flip(['number', 'status', 'title', 'start_date', 'fee'])) + ['customer' => $c['customer']['name'], 'data' => wp_json_encode($data, JSON_UNESCAPED_UNICODE)];
        return Packages::store(Install::contracts(), $row, $c['id'], [self::class, 'next_number'], 'συμβόλαιο');
    }

    public static function delete(int $id): void
    {
        $c = self::find($id);
        Trash::move('contract', $c ? $c['number'] . ' · ' . $c['customer']['name'] : '', ['contracts' => ['id', [$id]], 'works' => ['contract_id', [$id]], 'reports' => ['contract_id', [$id]]]);
    }

    /** Contracts with the state of a month: number of finished work, whether its report was sent. */
    public static function query(array $f, string $month): array
    {
        global $wpdb;
        $where = '1=1';
        $args = [];
        if ($f['q'] !== '') {
            $like = '%' . $wpdb->esc_like($f['q']) . '%';
            $where = '(c.number LIKE %s OR c.customer LIKE %s OR c.title LIKE %s)';
            $args = [$like, $like, $like];
        }
        $prep = static fn(string $sql, array $a): string => $a ? $wpdb->prepare($sql, $a) : $sql;
        $from = Install::contracts() . ' c';
        $stats = [];
        foreach ($wpdb->get_results($prep("SELECT c.status, COUNT(*) n, SUM(c.fee) fee FROM $from WHERE $where GROUP BY c.status", $args), ARRAY_A) as $r) {
            $stats[$r['status']] = ['n' => (int) $r['n'], 'fee' => (float) $r['fee']];
        }
        if (isset(self::STATUSES[$f['status']])) {
            $where .= ' AND c.status=%s';
            $args[] = $f['status'];
        }
        $per = 25;
        $pages = max(1, (int) ceil((int) $wpdb->get_var($prep("SELECT COUNT(*) FROM $from WHERE $where", $args)) / $per));
        $page = min($pages, max(1, $f['page']));
        $sql = 'SELECT c.*, (SELECT COUNT(*) FROM ' . Install::works() . " w WHERE w.contract_id=c.id AND w.status<>'planned' AND w.work_date BETWEEN %s AND %s) works, (SELECT r.sent_at FROM " . Install::reports() . " r WHERE r.contract_id=c.id AND r.month=%s) sent FROM $from WHERE $where ORDER BY c.status, c.customer, c.id LIMIT %d OFFSET %d";
        $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge([$month . '-01', $month . '-31', $month], $args, [$per, ($page - 1) * $per])), ARRAY_A);
        $rows = array_map(static fn($r) => self::row($r) + ['works' => (int) $r['works'], 'sent' => $r['sent']], $rows);
        return compact('rows', 'stats', 'page', 'pages');
    }

    /** Active contracts that ran in a month whose report has not been sent. */
    public static function unsent(string $month): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT c.id, c.number, c.customer FROM ' . Install::contracts() . ' c LEFT JOIN ' . Install::reports() . " r ON r.contract_id=c.id AND r.month=%s WHERE c.status='active' AND c.start_date<=%s AND r.sent_at IS NULL ORDER BY c.customer", $month, $month . '-31'), ARRAY_A);
    }

    public static function active(): array
    {
        global $wpdb;
        $r = $wpdb->get_row('SELECT COUNT(*) n, COALESCE(SUM(fee),0) fee FROM ' . Install::contracts() . " WHERE status='active'", ARRAY_A);
        return ['n' => (int) $r['n'], 'fee' => (float) $r['fee']];
    }

    // ---- Work ----

    public static function works(int $contract, string $month): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT id,work_date,category,place,status,title,description,minutes FROM ' . Install::works() . ' WHERE contract_id=%d AND work_date BETWEEN %s AND %s ORDER BY work_date, id', $contract, $month . '-01', $month . '-31'), ARRAY_A);
        return array_map(static fn($r) => ['id' => (int) $r['id'], 'minutes' => (int) $r['minutes']] + $r, $rows);
    }

    /** What the report shows and the figures above it: planned work is left out. */
    public static function summary(array $works): array
    {
        $out = array_filter($works, static fn($w) => $w['status'] !== 'planned');
        $visits = array_unique(array_column(array_filter($out, static fn($w) => $w['place'] === 'onsite'), 'work_date'));
        return ['works' => array_values($out), 'count' => count($out), 'planned' => count($works) - count($out), 'action' => count(array_filter($out, static fn($w) => $w['status'] === 'action')),
            'visits' => count($visits), 'minutes' => (int) array_sum(array_column($out, 'minutes'))];
    }

    public static function save_work(array $in): array
    {
        global $wpdb;
        $c = self::need($in['contract'] ?? 0);
        $row = ['work_date' => Packages::date($in['work_date'] ?? ''), 'category' => self::category($in['category'] ?? ''), 'place' => Plans::place($in['place'] ?? ''), 'status' => is_string($in['status'] ?? null) && isset(self::WORK[$in['status']]) ? $in['status'] : 'done',
            'title' => Plans::text($in['title'] ?? ''), 'description' => Plans::long($in['description'] ?? ''), 'minutes' => (int) Offer::clamp($in['minutes'] ?? 0, 0, 100000)];
        if ($row['title'] === '' || $row['work_date'] === '') {
            throw new \RuntimeException('Συμπληρώστε ημερομηνία και εργασία.');
        }
        self::write($c['id'], $row, absint($in['id'] ?? 0));
        return $c;
    }

    private static function write(int $contract, array $row, int $id = 0): void
    {
        global $wpdb;
        if ($id) {
            if (!$wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Install::works() . ' WHERE id=%d AND contract_id=%d', $id, $contract))) {
                throw new \RuntimeException('Η εργασία δεν υπάρχει πλέον.');
            }
            $ok = $wpdb->update(Install::works(), $row, ['id' => $id]) !== false;
        } else {
            $ok = $wpdb->insert(Install::works(), $row + ['contract_id' => $contract, 'created_at' => current_time('mysql')]);
        }
        if (!$ok) {
            throw new \RuntimeException('Η εργασία δεν αποθηκεύτηκε. Δοκιμάστε ξανά.');
        }
    }

    /** Ticks off planned work. In the running month it gets today's date. */
    public static function finish(array $in): array
    {
        $c = self::need($in['contract'] ?? 0);
        $month = self::month($in['month'] ?? '');
        self::write($c['id'], ['status' => 'done'] + ($month === wp_date('Y-m') ? ['work_date' => wp_date('Y-m-d')] : []), absint($in['id'] ?? 0));
        return $c;
    }

    public static function delete_work(array $in): array
    {
        global $wpdb;
        $c = self::need($in['contract'] ?? 0);
        $id = absint($in['id'] ?? 0);
        $title = $wpdb->get_var($wpdb->prepare('SELECT title FROM ' . Install::works() . ' WHERE id=%d AND contract_id=%d', $id, $c['id']));
        if ($title !== null) {
            Trash::move('work', $c['number'] . ' · ' . $title, ['works' => ['id', [$id]]]);
        }
        return $c;
    }

    /** Adds the standing work of the contract to a month, as planned; what is there already is skipped. */
    public static function add_routine(array $in): array
    {
        $c = self::need($in['contract'] ?? 0);
        $month = self::month($in['month'] ?? '');
        $have = array_column(self::works($c['id'], $month), 'title');
        $new = array_filter($c['routine'], static fn($r) => !in_array($r['title'], $have, true));
        if (!$new) {
            throw new \RuntimeException($c['routine'] ? 'Οι πάγιες εργασίες υπάρχουν ήδη σε αυτόν τον μήνα.' : 'Το συμβόλαιο δεν έχει πάγιες εργασίες. Προσθέστε τις πιο κάτω και αποθηκεύστε.');
        }
        foreach ($new as $r) {
            self::write($c['id'], $r + ['work_date' => self::day($month), 'status' => 'planned', 'description' => '', 'minutes' => 0]);
        }
        return $c;
    }

    // ---- Report of a month ----

    public static function report(int $contract, string $month): array
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT summary, next, sent_at FROM ' . Install::reports() . ' WHERE contract_id=%d AND month=%s', $contract, $month), ARRAY_A) ?: ['summary' => '', 'next' => '', 'sent_at' => null];
    }

    public static function save_report(array $in): void
    {
        $c = self::need($in['contract'] ?? 0);
        self::put($c['id'], self::month($in['month'] ?? ''), ['summary' => Plans::long($in['summary'] ?? ''), 'next' => Plans::long($in['next'] ?? '')]);
    }

    public static function mark_sent(int $contract, string $month): void { self::put($contract, $month, ['sent_at' => current_time('mysql')]); }

    private static function put(int $contract, string $month, array $values): void
    {
        global $wpdb;
        $t = Install::reports();
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $t (contract_id, month, summary, next) VALUES (%d, %s, '', '')", $contract, $month));
        if ($wpdb->update($t, $values, ['contract_id' => $contract, 'month' => $month]) === false) {
            throw new \RuntimeException('Η αποθήκευση δεν ολοκληρώθηκε. Δοκιμάστε ξανά.');
        }
    }
}
