<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Figures and lists of the first page. */
final class Overview
{
    /** A prepaid package is listed when this share of its hours, or less, is left. */
    const LOW = .2;
    /** A subscription is listed this many days before it ends. */
    const DAYS = 30;

    public static function data(int $year): array
    {
        global $wpdb;
        $packages = Packages::query(['q' => '', 'status' => '', 'year' => $year, 'page' => 1])['stats'];
        return [
            'year' => $year,
            'years' => self::years(),
            'offers' => self::stats(Install::offers(), 'offer_date', $year),
            'estimates' => self::stats(Install::estimates(), 'estimate_date', $year),
            'packages_net' => array_sum(array_column($packages, 'net')),
            'packages_n' => array_sum(array_column($packages, 'n')),
            'active' => (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Install::packages() . " WHERE status='active'"),
            'contracts' => Contracts::active(),
            'last' => $last = Contracts::shift(wp_date('Y-m'), -1),
            'unsent' => Contracts::unsent($last),
            'attention' => self::attention(),
            'recent' => self::recent($year),
            'today' => Tasks::query(['open' => 1, 'who' => get_current_user_id(), 'from' => '1970-01-01', 'to' => wp_date('Y-m-d')]),
            'unassigned' => count(Tasks::condense(Tasks::query(['open' => 1, 'who' => 'none']))),
            'renewals' => Services::query(['status' => 'active', 'from' => '1970-01-01', 'to' => Services::plus(self::DAYS)]),
        ];
    }

    private static function between(string $column, int $year): string
    {
        return $year ? sprintf("%s BETWEEN '%04d-01-01' AND '%04d-12-31'", $column, $year, $year) : '1=1';
    }

    private static function stats(string $table, string $date, int $year): array
    {
        global $wpdb;
        $out = array_fill_keys(array_keys(Estimates::STATUSES), ['n' => 0, 'gross' => 0.0]);
        foreach ($wpdb->get_results("SELECT status, COUNT(*) n, SUM(gross) gross FROM $table WHERE " . self::between($date, $year) . ' GROUP BY status', ARRAY_A) as $r) {
            $out[$r['status']] = ['n' => (int) $r['n'], 'gross' => (float) $r['gross']];
        }
        return $out;
    }

    private static function years(): array
    {
        global $wpdb;
        $y = array_merge(Offer::years(), Packages::years(), array_map('intval', $wpdb->get_col('SELECT DISTINCT YEAR(estimate_date) FROM ' . Install::estimates())));
        $y = array_values(array_unique(array_map('intval', $y)));
        rsort($y);
        return $y;
    }

    /** Active packages of any year that run out: few hours left, or a subscription about to end. */
    private static function attention(): array
    {
        global $wpdb;
        $out = [];
        $rows = $wpdb->get_results('SELECT p.id, p.number, p.customer, p.mode, p.start_date, p.minutes, p.data, COALESCE(e.used,0) used FROM ' . Install::packages() . ' p LEFT JOIN (SELECT package_id, SUM(billable) used FROM ' . Install::entries() . " GROUP BY package_id) e ON e.package_id=p.id WHERE p.status='active' AND p.mode IN ('prepaid','subscription')", ARRAY_A);
        $today = wp_date('Y-m-d');
        foreach ($rows as $r) {
            if ($r['mode'] === 'prepaid') {
                $left = (int) $r['minutes'] - (int) $r['used'];
                if ($left > $r['minutes'] * self::LOW) {
                    continue;
                }
                $r['bad'] = $left <= 0;
                $r['note'] = $left < 0 ? 'Υπέρβαση ' . Packages::hm(-$left) : ($left === 0 ? 'Εξαντλήθηκε' : 'Υπόλοιπο ' . Packages::hm($left));
                $r['sort'] = $left / max(1, (int) $r['minutes']);
            } else {
                $end = Packages::ends(['mode' => $r['mode'], 'start_date' => $r['start_date'], 'months' => (int) (json_decode($r['data'], true)['months'] ?? 0)]);
                $days = (int) round((strtotime($end) - strtotime($today)) / DAY_IN_SECONDS);
                if ($days > self::DAYS) {
                    continue;
                }
                $r['bad'] = $days < 0;
                $r['note'] = ($days < 0 ? 'Έληξε ' : 'Λήγει ') . Offer::dmy($end);
                $r['sort'] = $days / self::DAYS;
            }
            unset($r['data']);
            $out[] = $r;
        }
        usort($out, static fn($a, $b) => $a['sort'] <=> $b['sort']);
        return $out;
    }

    /** The eight documents changed last, of every kind. */
    private static function recent(int $year): array
    {
        global $wpdb;
        $out = [];
        foreach (['offer' => ['Προσφορά', Install::offers(), 'offer_date'], 'package' => ['Πακέτο', Install::packages(), 'start_date'], 'estimate' => ['Αίτημα', Install::estimates(), 'estimate_date']] as $view => [$label, $table, $date]) {
            foreach ($wpdb->get_results("SELECT id, number, customer, title, status, updated_at FROM $table WHERE " . self::between($date, $year) . ' ORDER BY updated_at DESC, id DESC LIMIT 8', ARRAY_A) as $r) {
                $out[] = $r + ['view' => $view, 'label' => $label];
            }
        }
        usort($out, static fn($a, $b) => strcmp($b['updated_at'], $a['updated_at']));
        return array_slice($out, 0, 8);
    }
}
