<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Charge documents: a first estimate for work that no prepaid package or subscription covers. */
final class Estimates
{
    const RATES = ['min_cost', 'min_minutes', 'rate', 'step_minutes'];

    public static function blank(?array $package = null): array
    {
        $s = Settings::all();
        $e = ['id' => 0, 'number' => self::next_number(), 'status' => 'draft', 'estimate_date' => wp_date('Y-m-d'), 'valid_until' => $s['valid_days'] ? wp_date('Y-m-d', time() + $s['valid_days'] * DAY_IN_SECONDS) : '',
            'title' => '', 'doc_title' => $s['est_title'], 'intro' => '', 'terms' => $s['est_terms'], 'notes' => '', 'package_id' => 0, 'package' => '',
            'customer' => ['name' => '', 'vat_no' => '', 'contact' => '', 'address' => '', 'phone' => '', 'email' => ''],
            'vat_rate' => (float) $s['vat_rate'], 'cover' => 0, 'show_banks' => 0, 'items' => [], 'sent_at' => null] + self::default_rates();
        return $package ? array_merge($e, self::from_package($package)) : $e;
    }

    private static function default_rates(): array
    {
        $s = Settings::all();
        return ['min_cost' => (float) $s['est_min_cost'], 'min_minutes' => (int) $s['est_min_minutes'], 'rate' => (float) $s['est_rate'], 'step_minutes' => (int) $s['est_step_minutes']];
    }

    /** Customer and rates of a package; without rates of its own, those its plan has now, or else the general ones. */
    public static function from_package(array $p, ?array $plan = null): array
    {
        $rates = self::default_rates();
        foreach ([$p, $plan ?? Plans::find($p['plan_id'])] as $from) {
            if ($from && $from['mode'] !== 'fixed' && $from['rate'] > 0) {
                $rates = array_intersect_key($from, $rates);
                break;
            }
        }
        return ['package_id' => $p['id'], 'package' => $p['number'] . ' · ' . ($p['title'] ?: $p['plan_name']), 'customer' => $p['customer'], 'vat_rate' => $p['vat_rate']] + $rates;
    }

    public static function sanitize(array $in): array
    {
        $c = (array) ($in['customer'] ?? []);
        $p = absint($in['package_id'] ?? 0) ? Packages::find(absint($in['package_id'])) : null;
        $e = ['id' => absint($in['id'] ?? 0), 'number' => Plans::text($in['number'] ?? '', 60), 'status' => isset(Offer::STATUSES[$in['status'] ?? '']) ? $in['status'] : 'draft',
            'estimate_date' => Packages::date($in['estimate_date'] ?? '') ?: wp_date('Y-m-d'), 'valid_until' => Packages::date($in['valid_until'] ?? ''),
            'title' => Plans::text($in['title'] ?? ''), 'doc_title' => Plans::text($in['doc_title'] ?? ''), 'intro' => Plans::long($in['intro'] ?? ''), 'terms' => Plans::long($in['terms'] ?? ''), 'notes' => Plans::long($in['notes'] ?? ''),
            'package_id' => $p ? $p['id'] : 0, 'package' => $p ? $p['number'] . ' · ' . ($p['title'] ?: $p['plan_name']) : '',
            'customer' => Packages::customer($c), 'vat_rate' => Plans::amount($in['vat_rate'] ?? 0, 100), 'cover' => empty($in['cover']) ? 0 : 1, 'show_banks' => empty($in['show_banks']) ? 0 : 1, 'items' => []] + Plans::rates_in($in);
        foreach (array_slice((array) ($in['items'] ?? []), 0, 200) as $i) {
            $i = (array) $i;
            $price = $i['price'] ?? '';
            $line = ['title' => Plans::text($i['title'] ?? ''), 'description' => Plans::long($i['description'] ?? ''), 'minutes' => (int) Offer::clamp($i['minutes'] ?? 0, 0, 100000),
                'price' => is_scalar($price) && trim((string) $price) !== '' ? Plans::amount($price) : null];
            if ($line['title'] === '' && !$line['minutes'] && $line['price'] === null) {
                continue;
            }
            // A typed price replaces the calculation by time.
            [$line['billable'], $line['cost']] = $line['price'] !== null ? [$line['minutes'], $line['price']] : ($line['minutes'] ? Packages::price($line['minutes'], $e) : [0, 0.0]);
            $e['items'][] = $line;
        }
        return $e;
    }

    public static function totals(array $e): array
    {
        $net = round(array_sum(array_column($e['items'], 'cost')), 2);
        $vat = round($net * $e['vat_rate'] / 100, 2);
        return ['minutes' => (int) array_sum(array_column($e['items'], 'billable')), 'net' => $net, 'vat' => $vat, 'gross' => round($net + $vat, 2)];
    }

    public static function next_number(): string { return Packages::next(Install::estimates(), 'ΕΚΤ-'); }

    private static function row(array $r): array
    {
        $e = array_merge(self::blank(), (array) json_decode($r['data'], true));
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
        if (!$e['items']) {
            throw new \RuntimeException('Προσθέστε τουλάχιστον μία εργασία.');
        }
        foreach ($e['items'] as $n => $i) {
            if ($i['title'] === '') {
                throw new \RuntimeException('Συμπληρώστε τίτλο στην εργασία ' . ($n + 1) . '.');
            }
            if ($i['price'] === null && ($i['minutes'] < 1 || ($e['rate'] <= 0 && $e['min_cost'] <= 0))) {
                throw new \RuntimeException($i['minutes'] < 1 ? 'Συμπληρώστε χρόνο ή τιμή στην εργασία «' . $i['title'] . '».' : 'Συμπληρώστε το κόστος ανά ώρα ή γράψτε τιμή στις εργασίες.');
            }
        }
        if ($e['id'] && !self::find($e['id'])) {
            throw new \RuntimeException('Η εκτίμηση δεν υπάρχει πλέον.');
        }
        $t = self::totals($e);
        $data = $e;
        unset($data['id'], $data['number'], $data['status'], $data['title'], $data['estimate_date']);
        $row = ['number' => $e['number'], 'customer' => $e['customer']['name'], 'title' => $e['title'], 'status' => $e['status'], 'estimate_date' => $e['estimate_date'],
            'net' => $t['net'], 'gross' => $t['gross'], 'data' => wp_json_encode($data, JSON_UNESCAPED_UNICODE)];
        return Packages::store(Install::estimates(), $row, $e['id'], [self::class, 'next_number'], 'εκτίμηση');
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
        if (isset(Offer::STATUSES[$f['status']])) {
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
