<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Customer packages: a copy of a plan's terms plus the work done on it. */
final class Packages
{
    const STATUSES = ['active' => 'Ενεργό', 'completed' => 'Ολοκληρωμένο'];
    /** Copied from the plan when the package is made; later changes of the plan do not touch it. */
    const TERMS = ['mode', 'rate', 'min_cost', 'minutes', 'cost', 'months', 'min_minutes', 'step_minutes', 'on_min_cost', 'on_min_minutes', 'on_rate', 'on_step_minutes', 'travel', 'travel_minutes'];

    public static function blank(): array
    {
        $p = Plans::blank();
        return ['id' => 0, 'number' => self::next_number(), 'plan_id' => 0, 'plan_name' => '', 'status' => 'active', 'start_date' => wp_date('Y-m-d'), 'title' => '', 'description' => '', 'covers' => '',
            'customer' => ['name' => '', 'vat_no' => '', 'contact' => '', 'address' => '', 'phone' => '', 'email' => ''],
            'vat_rate' => (float) Settings::get('vat_rate'), 'cover' => (int) Settings::get('cover'), 'notes' => '', 'pdf_title' => '', 'section_title' => '', 'work_title' => '', 'sent_at' => null]
            + array_intersect_key($p, array_flip(self::TERMS));
    }

    public static function sanitize(array $in): array
    {
        $c = (array) ($in['customer'] ?? []);
        return ['id' => absint($in['id'] ?? 0), 'number' => Plans::text($in['number'] ?? '', 60), 'plan_id' => absint($in['plan_id'] ?? 0),
            'status' => ($in['status'] ?? '') === 'completed' ? 'completed' : 'active', 'start_date' => self::date($in['start_date'] ?? '') ?: wp_date('Y-m-d'),
            'title' => Plans::text($in['title'] ?? ''), 'description' => Plans::long($in['description'] ?? ''), 'covers' => Plans::text($in['covers'] ?? '', 500),
            'customer' => self::customer($c),
            'vat_rate' => Plans::amount($in['vat_rate'] ?? 0, 100), 'cover' => empty($in['cover']) ? 0 : 1, 'notes' => Plans::long($in['notes'] ?? '')];
    }

    public static function customer(array $c): array
    {
        return ['name' => Plans::text($c['name'] ?? ''), 'vat_no' => Plans::text($c['vat_no'] ?? '', 40), 'contact' => Plans::text($c['contact'] ?? ''),
            'address' => Plans::text($c['address'] ?? ''), 'phone' => Plans::text($c['phone'] ?? '', 60), 'email' => sanitize_email(is_string($c['email'] ?? null) ? $c['email'] : '')];
    }

    public static function date($v): string
    {
        $v = is_string($v) ? $v : '';
        $d = \DateTime::createFromFormat('!Y-m-d', $v);
        return $d && $d->format('Y-m-d') === $v ? $v : '';
    }

    /**
     * What an amount of work costs; $visit adds the travel of an on-site visit.
     * @return array{0:int,1:int,2:float} real minutes, charged minutes, cost
     */
    public static function charge(array $p, int $minutes, float $price, string $place = 'remote', bool $visit = false): array
    {
        $minutes = (int) Offer::clamp($minutes, 0, 100000);
        if ($p['mode'] === 'subscription') {
            return [$minutes, 0, 0.0];
        }
        if ($p['mode'] === 'fixed') {
            return [$minutes, $minutes, $price];
        }
        if ($minutes < 1) {
            throw new \RuntimeException('Συμπληρώστε τη διάρκεια σε λεπτά.');
        }
        // Prepaid time is worth what was paid for it; its own rates are for work outside the package.
        $rules = Plans::at($p, $place);
        $visit = $visit && $place === 'onsite';
        if ($p['mode'] === 'prepaid') {
            $billable = self::price($minutes, $rules)[0] + ($visit ? $p['travel_minutes'] : 0);
            return [$minutes, $billable, round($billable / 60 * Plans::hourly($p), 2)];
        }
        [$billable, $cost] = self::price($minutes, $rules);
        return [$minutes, $billable, round($cost + ($visit ? $p['travel'] : 0), 2)];
    }

    /** Whether a visit adds something in this package. */
    public static function has_travel(array $p): bool { return ($p['mode'] === 'ongoing' && $p['travel'] > 0) || ($p['mode'] === 'prepaid' && $p['travel_minutes'] > 0); }

    /** Minimum charge, then steps of the hourly price. @return array{0:int,1:float} charged minutes, cost */
    public static function price(int $minutes, array $r): array
    {
        $min = max(1, (int) $r['min_minutes']);
        $step = max(1, (int) $r['step_minutes']);
        $billable = $minutes <= $min ? $min : $min + (int) ceil(($minutes - $min) / $step) * $step;
        return [$billable, round($r['min_cost'] > 0 ? $r['min_cost'] + ($billable - $min) / 60 * $r['rate'] : $billable / 60 * $r['rate'], 2)];
    }

    public static function summary(array $p, array $entries): array
    {
        $used = array_sum(array_column($entries, 'billable'));
        $spent = round(array_sum(array_column($entries, 'cost')), 2);
        $net = in_array($p['mode'], ['ongoing', 'fixed'], true) ? $spent : (float) $p['cost'];
        $vat = round($net * $p['vat_rate'] / 100, 2);
        return ['count' => count($entries), 'actual' => array_sum(array_column($entries, 'actual')), 'used' => $used, 'spent' => $spent,
            'left' => $p['minutes'] - $used, 'left_money' => round($p['cost'] - $spent, 2), 'net' => $net, 'vat' => $vat, 'gross' => round($net + $vat, 2)];
    }

    public static function hm(int $m): string { return sprintf('%s%02d:%02d', $m < 0 ? '-' : '', intdiv(abs($m), 60), abs($m) % 60); }

    /** End of a subscription; a month without that day ends on its last one. */
    public static function ends(array $p): string
    {
        if ($p['mode'] !== 'subscription') {
            return '';
        }
        [$y, $m, $d] = array_map('intval', explode('-', $p['start_date']));
        $m += $p['months'] - 1;
        $y += intdiv($m, 12);
        $m = $m % 12 + 1;
        return sprintf('%04d-%02d-%02d', $y, $m, min($d, (int) date('t', mktime(0, 0, 0, $m, 1, $y))));
    }

    public static function next_number(): string { return self::next(Install::packages(), 'ΠΑΚ-'); }

    public static function next(string $table, string $prefix): string
    {
        global $wpdb;
        $prefix .= wp_date('Y') . '-';
        $last = 0;
        foreach ($wpdb->get_col($wpdb->prepare("SELECT number FROM $table WHERE number LIKE %s", $wpdb->esc_like($prefix) . '%')) as $n) {
            $last = max($last, (int) mb_substr($n, mb_strlen($prefix)));
        }
        return $prefix . str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    private static function row(array $r): array
    {
        $p = array_merge(self::blank(), Plans::legacy((array) json_decode($r['data'], true)));
        foreach (['number', 'status', 'title', 'start_date', 'sent_at'] as $k) {
            $p[$k] = $r[$k];
        }
        $p['id'] = (int) $r['id'];
        $p['plan_id'] = (int) $r['plan_id'];
        return $p;
    }

    public static function find(int $id): ?array
    {
        global $wpdb;
        $r = $id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::packages() . ' WHERE id=%d', $id), ARRAY_A) : null;
        return $r ? self::row($r) : null;
    }

    public static function save(array $p): int
    {
        if ($p['customer']['name'] === '') {
            throw new \RuntimeException('Συμπληρώστε το όνομα ή την επωνυμία του πελάτη.');
        }
        $old = $p['id'] ? self::find($p['id']) : null;
        if ($p['id'] && !$old) {
            throw new \RuntimeException('Το πακέτο δεν υπάρχει πλέον.');
        }
        if ($old && $old['plan_id'] === $p['plan_id']) {
            $p += array_intersect_key($old, array_flip(array_merge(self::TERMS, ['plan_name', 'pdf_title', 'section_title', 'work_title'])));
        } else {
            if ($old && self::entries($old['id'])) {
                throw new \RuntimeException('Το πλάνο δεν αλλάζει όταν υπάρχουν καταχωρισμένες εργασίες.');
            }
            $plan = Plans::find($p['plan_id']);
            if (!$plan) {
                throw new \RuntimeException('Επιλέξτε πλάνο.');
            }
            $p += array_intersect_key($plan, array_flip(array_merge(self::TERMS, ['pdf_title', 'section_title', 'work_title']))) + ['plan_name' => $plan['name']];
            // An untouched description follows the plan.
            if ($p['description'] === '' || ($old && $p['description'] === $old['description'])) {
                $p['description'] = $plan['description'];
            }
        }
        $data = $p;
        unset($data['id'], $data['number'], $data['plan_id'], $data['status'], $data['title'], $data['start_date']);
        $row = ['number' => $p['number'], 'plan_id' => $p['plan_id'], 'customer' => $p['customer']['name'], 'title' => $p['title'], 'status' => $p['status'], 'start_date' => $p['start_date'],
            'mode' => $p['mode'], 'cost' => $p['cost'], 'minutes' => $p['minutes'], 'data' => wp_json_encode($data, JSON_UNESCAPED_UNICODE)];
        return self::store(Install::packages(), $row, $p['id'], [self::class, 'next_number'], 'πακέτο');
    }

    /** Inserts or updates a numbered record. A suggested number that was taken meanwhile gives way to the next one. */
    public static function store(string $table, array $row, int $id, callable $next, string $what): int
    {
        global $wpdb;
        $auto = $row['number'] === '' || (!$id && $row['number'] === $next());
        if ($row['number'] === '') {
            $row['number'] = $next();
        }
        $row['updated_at'] = current_time('mysql');
        $taken = static fn(string $n): bool => (bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE number=%s AND id<>%d", $n, $id));
        if ($taken($row['number'])) {
            throw new \RuntimeException('Υπάρχει ήδη ' . $what . ' με αριθμό ' . $row['number'] . '.');
        }
        if ($id) {
            $ok = $wpdb->update($table, $row, ['id' => $id]) !== false;
        } else {
            $row += ['created_by' => get_current_user_id(), 'created_at' => $row['updated_at']];
            $wpdb->suppress_errors();
            $ok = $wpdb->insert($table, $row);
            for ($try = 0; !$ok && $auto && $try < 5 && $taken($row['number']); $try++) {
                $row['number'] = $next();
                $ok = $wpdb->insert($table, $row);
            }
            $wpdb->suppress_errors(false);
        }
        if (!$ok) {
            throw new \RuntimeException('Η αποθήκευση δεν ολοκληρώθηκε. Δοκιμάστε ξανά.');
        }
        return $id ?: (int) $wpdb->insert_id;
    }

    public static function delete(int $id): void
    {
        $p = self::find($id);
        Trash::move('package', $p ? $p['number'] . ' · ' . $p['customer']['name'] : '', ['packages' => ['id', [$id]], 'entries' => ['package_id', [$id]]]);
    }

    public static function mark_sent(int $id): void
    {
        global $wpdb;
        $wpdb->update(Install::packages(), ['sent_at' => current_time('mysql')], ['id' => $id]);
    }

    public static function entries(int $package): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT id,work_date,place,travel,title,description,actual,billable,cost FROM ' . Install::entries() . ' WHERE package_id=%d ORDER BY work_date, id', $package), ARRAY_A);
        return array_map(static fn($r) => ['id' => (int) $r['id'], 'travel' => (int) $r['travel'], 'actual' => (int) $r['actual'], 'billable' => (int) $r['billable'], 'cost' => (float) $r['cost']] + $r, $rows);
    }

    /** Adds or changes a piece of work; time and cost always come from the terms of the package. */
    public static function save_entry(array $in): array
    {
        global $wpdb;
        $p = self::find(absint($in['package'] ?? 0));
        if (!$p) {
            throw new \RuntimeException('Το πακέτο δεν υπάρχει πλέον.');
        }
        $title = Plans::text($in['title'] ?? '');
        $date = self::date($in['work_date'] ?? '');
        if ($title === '' || $date === '') {
            throw new \RuntimeException('Συμπληρώστε ημερομηνία και αίτημα / εργασία.');
        }
        $place = Plans::place($in['place'] ?? '');
        $visit = $place === 'onsite' && !empty($in['travel']) && self::has_travel($p);
        [$actual, $billable, $cost] = self::charge($p, absint($in['minutes'] ?? 0), Plans::amount($in['price'] ?? 0), $place, $visit);
        $row = ['work_date' => $date, 'place' => $place, 'travel' => (int) $visit, 'title' => $title, 'description' => Plans::long($in['description'] ?? ''), 'actual' => $actual, 'billable' => $billable, 'cost' => $cost];
        $id = absint($in['id'] ?? 0);
        if ($id) {
            if (!$wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Install::entries() . ' WHERE id=%d AND package_id=%d', $id, $p['id']))) {
                throw new \RuntimeException('Η εργασία δεν υπάρχει πλέον.');
            }
            $ok = $wpdb->update(Install::entries(), $row, ['id' => $id]) !== false;
        } else {
            $ok = $wpdb->insert(Install::entries(), $row + ['package_id' => $p['id'], 'created_at' => current_time('mysql')]);
        }
        if (!$ok) {
            throw new \RuntimeException('Η εργασία δεν αποθηκεύτηκε. Δοκιμάστε ξανά.');
        }
        return $p;
    }

    public static function delete_entry(int $package, int $id): array
    {
        global $wpdb;
        $p = self::find($package);
        if (!$p) {
            throw new \RuntimeException('Το πακέτο δεν υπάρχει πλέον.');
        }
        $title = $wpdb->get_var($wpdb->prepare('SELECT title FROM ' . Install::entries() . ' WHERE id=%d AND package_id=%d', $id, $package));
        if ($title !== null) {
            Trash::move('entry', $p['number'] . ' · ' . $title, ['entries' => ['id', [$id]]]);
        }
        return $p;
    }

    public static function query(array $f): array
    {
        global $wpdb;
        $where = '1=1';
        $args = [];
        if ($f['q'] !== '') {
            $like = '%' . $wpdb->esc_like($f['q']) . '%';
            $where = '(p.number LIKE %s OR p.customer LIKE %s OR p.title LIKE %s)';
            $args = [$like, $like, $like];
        }
        if ($f['year']) {
            $where .= ' AND p.start_date BETWEEN %s AND %s';
            array_push($args, sprintf('%04d-01-01', $f['year']), sprintf('%04d-12-31', $f['year']));
        }
        $prep = static fn(string $sql, array $a): string => $a ? $wpdb->prepare($sql, $a) : $sql;
        $sums = '(SELECT package_id, SUM(billable) used, SUM(cost) spent FROM ' . Install::entries() . ' GROUP BY package_id) e';
        $net = "IF(p.mode IN ('ongoing','fixed'), COALESCE(e.spent,0), p.cost)";
        $from = Install::packages() . " p LEFT JOIN $sums ON e.package_id=p.id";
        $stats = [];
        foreach ($wpdb->get_results($prep("SELECT p.status, COUNT(*) n, SUM($net) net FROM $from WHERE $where GROUP BY p.status", $args), ARRAY_A) as $r) {
            $stats[$r['status']] = ['n' => (int) $r['n'], 'net' => (float) $r['net']];
        }
        if (isset(self::STATUSES[$f['status']])) {
            $where .= ' AND p.status=%s';
            $args[] = $f['status'];
        }
        $per = 25;
        $total = (int) $wpdb->get_var($prep("SELECT COUNT(*) FROM $from WHERE $where", $args));
        $pages = max(1, (int) ceil($total / $per));
        $page = min($pages, max(1, $f['page']));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT p.*, COALESCE(e.used,0) used, $net net FROM $from WHERE $where ORDER BY p.start_date DESC, p.id DESC LIMIT %d OFFSET %d", array_merge($args, [$per, ($page - 1) * $per])), ARRAY_A);
        $rows = array_map(static fn($r) => self::row($r) + ['used' => (int) $r['used'], 'net' => (float) $r['net']], $rows);
        return compact('rows', 'stats', 'total', 'page', 'pages');
    }

    public static function years(): array
    {
        global $wpdb;
        return array_values(array_unique(array_merge([(int) wp_date('Y')], array_map('intval', $wpdb->get_col('SELECT DISTINCT YEAR(start_date) FROM ' . Install::packages() . ' ORDER BY 1 DESC')))));
    }
}
