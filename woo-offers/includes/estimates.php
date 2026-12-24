<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Direct requests of customers, for work that no package or subscription covers: what was asked, and the cost estimate sent before the work. */
final class Estimates
{
    const STATUSES = ['draft' => 'Νέο', 'sent' => 'Στάλθηκε εκτίμηση', 'accepted' => 'Εγκρίθηκε', 'rejected' => 'Απορρίφθηκε', 'done' => 'Ολοκληρώθηκε'];
    const CHANNELS = ['phone' => 'Τηλέφωνο', 'email' => 'Email', 'onsite' => 'Επιτόπου', 'chat' => 'Μήνυμα / chat', 'other' => 'Άλλο'];
    const RATES = ['min_cost' => 'floatval', 'min_minutes' => 'intval', 'rate' => 'floatval', 'step_minutes' => 'intval', 'on_min_cost' => 'floatval', 'on_min_minutes' => 'intval', 'on_rate' => 'floatval', 'on_step_minutes' => 'intval', 'travel' => 'floatval'];

    public static function blank(?array $plan = null): array
    {
        $s = Settings::all();
        $e = ['id' => 0, 'number' => self::next_number(), 'status' => 'draft', 'estimate_date' => wp_date('Y-m-d'), 'valid_until' => $s['valid_days'] ? wp_date('Y-m-d', time() + $s['valid_days'] * DAY_IN_SECONDS) : '',
            'title' => '', 'doc_title' => $s['est_title'], 'intro' => '', 'terms' => $s['est_terms'], 'notes' => '', 'package_id' => 0, 'package' => '', 'plan_id' => 0, 'plan' => '',
            'technician' => wp_get_current_user()->display_name, 'channel' => 'phone', 'payment' => $s['payment'],
            'customer' => ['name' => '', 'vat_no' => '', 'contact' => '', 'address' => '', 'phone' => '', 'email' => ''],
            'vat_rate' => (float) $s['vat_rate'], 'cover' => 0, 'show_banks' => 1, 'items' => [], 'visits' => 0, 'sent_at' => null] + self::default_rates();
        if (!$plan) {
            return $e;
        }
        $from = self::from_plan($plan);
        if ($from['price'] !== null) {
            $e['items'] = [['title' => '', 'description' => '', 'place' => 'remote', 'minutes' => 0, 'price' => $from['price'], 'billable' => 0, 'cost' => $from['price']]];
        }
        return array_merge($e, array_diff_key($from, ['price' => 1]));
    }

    private static function default_rates(): array
    {
        $s = Settings::all();
        $out = [];
        foreach (self::RATES as $k => $type) {
            $out[$k] = $type($s['est_' . $k]);
        }
        return $out;
    }

    /** Plans that requests are charged by: work paid as it comes, not taken from a package or a subscription. */
    public static function direct(array $plan): bool { return in_array($plan['mode'], ['ongoing', 'fixed'], true); }

    /** What a request takes from its plan. A plan with a fixed price suggests it for the first job. */
    public static function from_plan(array $plan): array
    {
        return ['plan_id' => $plan['id'], 'plan' => $plan['name'], 'price' => $plan['mode'] === 'fixed' && $plan['rate'] > 0 ? $plan['rate'] : null]
            + ($plan['mode'] === 'ongoing' ? array_intersect_key($plan, self::RATES) : self::default_rates());
    }

    /** Customers known from packages, contracts and older requests, the latest details of each. */
    public static function customers(): array
    {
        global $wpdb;
        $out = [];
        foreach ([Install::packages(), Install::contracts(), Install::estimates()] as $t) {
            foreach ($wpdb->get_results("SELECT customer, updated_at, data FROM $t ORDER BY updated_at DESC LIMIT 1000", ARRAY_A) as $r) {
                $c = json_decode($r['data'], true)['customer'] ?? null;
                if ($c && (!isset($out[$r['customer']]) || $out[$r['customer']]['at'] < $r['updated_at'])) {
                    $out[$r['customer']] = ['at' => $r['updated_at'], 'customer' => $c];
                }
            }
        }
        ksort($out);
        return array_values(array_column($out, 'customer'));
    }

    public static function sanitize(array $in): array
    {
        $c = (array) ($in['customer'] ?? []);
        $p = Plans::find(absint($in['plan_id'] ?? 0));
        $e = ['id' => absint($in['id'] ?? 0), 'number' => Plans::text($in['number'] ?? '', 60), 'status' => is_string($in['status'] ?? null) && isset(self::STATUSES[$in['status']]) ? $in['status'] : 'draft',
            'estimate_date' => Packages::date($in['estimate_date'] ?? '') ?: wp_date('Y-m-d'), 'valid_until' => Packages::date($in['valid_until'] ?? ''),
            'title' => Plans::text($in['title'] ?? ''), 'doc_title' => Plans::text($in['doc_title'] ?? ''), 'intro' => Plans::long($in['intro'] ?? ''), 'terms' => Plans::long($in['terms'] ?? ''), 'notes' => Plans::long($in['notes'] ?? ''),
            'plan_id' => $p ? $p['id'] : 0, 'plan' => $p ? $p['name'] : '',
            'technician' => Plans::text($in['technician'] ?? ''), 'channel' => is_string($in['channel'] ?? null) && isset(self::CHANNELS[$in['channel']]) ? $in['channel'] : 'other', 'payment' => Offer::clean_html(is_string($in['payment'] ?? null) ? $in['payment'] : ''),
            'customer' => Packages::customer($c), 'vat_rate' => Plans::amount($in['vat_rate'] ?? 0, 100), 'cover' => empty($in['cover']) ? 0 : 1, 'show_banks' => empty($in['show_banks']) ? 0 : 1, 'items' => [], 'visits' => (int) Offer::clamp($in['visits'] ?? 0, 0, 100)] + array_intersect_key(Plans::rates_in($in), self::RATES);
        foreach (array_slice((array) ($in['items'] ?? []), 0, 200) as $i) {
            $i = (array) $i;
            $price = $i['price'] ?? '';
            $line = ['title' => Plans::text($i['title'] ?? ''), 'place' => Plans::place($i['place'] ?? ''), 'description' => Plans::long($i['description'] ?? ''), 'minutes' => (int) Offer::clamp($i['minutes'] ?? 0, 0, 100000),
                'price' => is_scalar($price) && trim((string) $price) !== '' ? Plans::amount($price) : null];
            if ($line['title'] === '' && !$line['minutes'] && $line['price'] === null) {
                continue;
            }
            // A typed price replaces the calculation by time.
            [$line['billable'], $line['cost']] = $line['price'] !== null ? [$line['minutes'], $line['price']] : ($line['minutes'] ? Packages::price($line['minutes'], Plans::at($e, $line['place'])) : [0, 0.0]);
            $e['items'][] = $line;
        }
        return $e;
    }

    public static function totals(array $e): array
    {
        $net = round(array_sum(array_column($e['items'], 'cost')) + $e['visits'] * $e['travel'], 2);
        $vat = round($net * $e['vat_rate'] / 100, 2);
        return ['minutes' => (int) array_sum(array_column($e['items'], 'billable')), 'net' => $net, 'vat' => $vat, 'gross' => round($net + $vat, 2)];
    }

    public static function next_number(): string { return Packages::next(Install::estimates(), 'ΑΙΤ-'); }

    private static function row(array $r): array
    {
        $data = (array) json_decode($r['data'], true);
        // Estimates from before the requests had neither of these.
        $e = array_merge(self::blank(), isset($data['channel']) ? [] : ['technician' => '', 'channel' => 'other', 'payment' => ''], Plans::legacy($data));
        $e['items'] = array_map(static fn($i) => $i + ['place' => 'remote'], $e['items']);
        foreach (['number', 'status', 'title', 'estimate_date', 'sent_at'] as $k) {
            $e[$k] = $r[$k];
        }
        return ['id' => (int) $r['id'], 'net' => (float) $r['net'], 'gross' => (float) $r['gross']] + $e;
    }

    public static function find(int $id): ?array
    {
        global $wpdb;
        $r = $id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::estimates() . ' WHERE id=%d', $id), ARRAY_A) : null;
        return $r ? self::row($r) : null;
    }

    public static function save(array $e): int
    {
        if ($e['customer']['name'] === '') {
            throw new \RuntimeException('Συμπληρώστε το όνομα ή την επωνυμία του πελάτη.');
        }
        if ($e['title'] === '' && $e['intro'] === '' && !$e['items']) {
            throw new \RuntimeException('Γράψτε τι ζήτησε ο πελάτης.');
        }
        if ($e['id']) {
            $old = self::find($e['id']);
            if (!$old) {
                throw new \RuntimeException('Το αίτημα δεν υπάρχει πλέον.');
            }
            $e += array_intersect_key($old, ['package_id' => 1, 'package' => 1]);
            // A plan deleted since then stays by name.
            if (!$e['plan_id'] && $old['plan_id'] && !Plans::find($old['plan_id'])) {
                $e['plan'] = $old['plan'];
            }
        }
        $t = self::totals($e);
        $data = $e;
        unset($data['id'], $data['number'], $data['status'], $data['title'], $data['estimate_date']);
        $row = ['number' => $e['number'], 'customer' => $e['customer']['name'], 'title' => $e['title'], 'status' => $e['status'], 'estimate_date' => $e['estimate_date'],
            'net' => $t['net'], 'gross' => $t['gross'], 'data' => wp_json_encode($data, JSON_UNESCAPED_UNICODE)];
        return Packages::store(Install::estimates(), $row, $e['id'], [self::class, 'next_number'], 'αίτημα');
    }

    /** A request can be saved while it is still being written down; its estimate goes out only when complete. */
    public static function ready(?array $e): array
    {
        if (!$e) {
            throw new \RuntimeException('Το αίτημα δεν βρέθηκε.');
        }
        if (!$e['items']) {
            throw new \RuntimeException('Προσθέστε πρώτα τις εργασίες με τον χρόνο ή την τιμή τους.');
        }
        foreach ($e['items'] as $n => $i) {
            if ($i['title'] === '') {
                throw new \RuntimeException('Συμπληρώστε τίτλο στην εργασία ' . ($n + 1) . '.');
            }
            $rules = Plans::at($e, $i['place']);
            if ($i['price'] === null && ($i['minutes'] < 1 || ($rules['rate'] <= 0 && $rules['min_cost'] <= 0))) {
                throw new \RuntimeException($i['minutes'] < 1 ? 'Συμπληρώστε χρόνο ή τιμή στην εργασία «' . $i['title'] . '».' : 'Συμπληρώστε το κόστος ανά ώρα ή γράψτε τιμή στις εργασίες.');
            }
        }
        return $e;
    }

    public static function open(): int
    {
        global $wpdb;
        return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Install::estimates() . " WHERE status IN ('draft','sent','accepted')");
    }

    public static function delete(int $id): void
    {
        global $wpdb;
        $wpdb->delete(Install::estimates(), ['id' => $id]);
    }

    public static function mark_sent(int $id): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('UPDATE ' . Install::estimates() . " SET sent_at=%s, status=IF(status='draft','sent',status) WHERE id=%d", current_time('mysql'), $id));
    }

    public static function query(array $f): array
    {
        global $wpdb;
        $where = '1=1';
        $args = [];
        if ($f['q'] !== '') {
            $like = '%' . $wpdb->esc_like($f['q']) . '%';
            $where = '(number LIKE %s OR customer LIKE %s OR title LIKE %s)';
            $args = [$like, $like, $like];
        }
        $prep = static fn(string $sql, array $a): string => $a ? $wpdb->prepare($sql, $a) : $sql;
        $stats = [];
        foreach ($wpdb->get_results($prep('SELECT status, COUNT(*) n, SUM(net) net FROM ' . Install::estimates() . " WHERE $where GROUP BY status", $args), ARRAY_A) as $r) {
            $stats[$r['status']] = ['n' => (int) $r['n'], 'net' => (float) $r['net']];
        }
        if (isset(self::STATUSES[$f['status']])) {
            $where .= ' AND status=%s';
            $args[] = $f['status'];
        }
        $per = 25;
        $total = (int) $wpdb->get_var($prep('SELECT COUNT(*) FROM ' . Install::estimates() . " WHERE $where", $args));
        $pages = max(1, (int) ceil($total / $per));
        $page = min($pages, max(1, $f['page']));
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . Install::estimates() . " WHERE $where ORDER BY estimate_date DESC, id DESC LIMIT %d OFFSET %d", array_merge($args, [$per, ($page - 1) * $per])), ARRAY_A);
        return ['rows' => array_map([self::class, 'row'], $rows), 'stats' => $stats, 'page' => $page, 'pages' => $pages];
    }
}
