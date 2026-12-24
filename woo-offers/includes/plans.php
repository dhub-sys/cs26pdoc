<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Support plans: the models (hours, price, charging rules) that packages are made from. */
final class Plans
{
    const MODES = ['prepaid' => 'Προπληρωμένο', 'ongoing' => 'Ongoing (ωριαία χρέωση)', 'subscription' => 'Συνδρομητικό', 'fixed' => 'Σταθερή τιμή ανά εργασία'];

    public static function amount($v, float $max = 10000000): float
    {
        return round(Offer::clamp(is_string($v) ? str_replace(',', '.', trim($v)) : $v, 0, $max), 2);
    }

    public static function long($v): string { return mb_substr(sanitize_textarea_field(is_scalar($v) ? (string) $v : ''), 0, 5000); }

    public static function text($v, int $max = 191): string { return mb_substr(sanitize_text_field(is_scalar($v) ? (string) $v : ''), 0, $max); }

    public static function blank(): array
    {
        return ['id' => 0, 'name' => '', 'mode' => 'prepaid', 'active' => 1, 'rate' => 0.0, 'minutes' => 600, 'cost' => 0.0, 'months' => 12, 'min_minutes' => 30, 'step_minutes' => 5,
            'description' => '', 'pdf_title' => '', 'section_title' => '', 'work_title' => ''];
    }

    public static function sanitize(array $in): array
    {
        $mode = isset(self::MODES[is_string($in['mode'] ?? null) ? $in['mode'] : '']) ? $in['mode'] : 'prepaid';
        $p = ['id' => absint($in['id'] ?? 0), 'name' => self::text($in['name'] ?? ''), 'mode' => $mode, 'active' => empty($in['active']) ? 0 : 1,
            'rate' => self::amount($in['rate'] ?? 0), 'minutes' => (int) round(self::amount($in['hours'] ?? 0, 100000) * 60), 'cost' => self::amount($in['cost'] ?? 0),
            'months' => (int) Offer::clamp($in['months'] ?? 1, 1, 120), 'min_minutes' => (int) Offer::clamp($in['min_minutes'] ?? 30, 1, 1440), 'step_minutes' => (int) Offer::clamp($in['step_minutes'] ?? 5, 1, 1440),
            'description' => self::long($in['description'] ?? ''), 'pdf_title' => self::text($in['pdf_title'] ?? ''), 'section_title' => self::text($in['section_title'] ?? ''), 'work_title' => self::text($in['work_title'] ?? '')];
        // Only what the kind of charge uses is kept.
        if ($mode !== 'prepaid') {
            $p['minutes'] = 0;
        }
        if ($mode === 'ongoing' || $mode === 'fixed') {
            $p['cost'] = 0.0;
        } else {
            $p['rate'] = 0.0;
        }
        return $p;
    }

    /** Price per hour. Not rounded for prepaid hours, so that using all of them uses exactly the amount paid. */
    public static function hourly(array $p): float
    {
        return $p['mode'] === 'prepaid' ? ($p['minutes'] > 0 ? $p['cost'] * 60 / $p['minutes'] : 0.0) : (float) $p['rate'];
    }

    /** The terms in one line. */
    public static function terms(array $p): string
    {
        $steps = 'ελάχιστη χρέωση ' . $p['min_minutes'] . '′, βήμα ' . $p['step_minutes'] . '′';
        switch ($p['mode']) {
            case 'subscription':
                return $p['months'] . ($p['months'] === 1 ? ' μήνας' : ' μήνες') . ' · ' . Offer::money($p['cost']);
            case 'fixed':
                return $p['rate'] > 0 ? 'προτεινόμενη τιμή ' . Offer::money($p['rate']) : 'τιμή ανά εργασία';
            case 'ongoing':
                return Offer::money($p['rate']) . '/ώρα · ' . $steps;
        }
        return Offer::num($p['minutes'] / 60) . ' ώρες · ' . Offer::money($p['cost']) . ' (' . Offer::money(self::hourly($p)) . '/ώρα) · ' . $steps;
    }

    private static function row(array $r): array
    {
        return array_merge(self::blank(), (array) json_decode($r['data'], true), ['id' => (int) $r['id'], 'name' => $r['name'], 'active' => (int) $r['active']]);
    }

    /** @return array every plan with the number of its packages in "used" */
    public static function all(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results('SELECT p.*, (SELECT COUNT(*) FROM ' . Install::packages() . ' k WHERE k.plan_id=p.id) used FROM ' . Install::plans() . ' p ORDER BY p.active DESC, p.name', ARRAY_A);
        return array_map(static fn($r) => self::row($r) + ['used' => (int) $r['used']], $rows);
    }

    public static function find(int $id): ?array
    {
        global $wpdb;
        $r = $id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::plans() . ' WHERE id=%d', $id), ARRAY_A) : null;
        return $r ? self::row($r) : null;
    }

    public static function save(array $p): int
    {
        global $wpdb;
        if ($p['name'] === '') {
            throw new \RuntimeException('Συμπληρώστε το όνομα του πλάνου.');
        }
        if ($p['mode'] === 'prepaid' && $p['minutes'] < 1) {
            throw new \RuntimeException('Συμπληρώστε τις ώρες του προπληρωμένου πλάνου.');
        }
        if ($p['mode'] === 'ongoing' && $p['rate'] <= 0) {
            throw new \RuntimeException('Συμπληρώστε την τιμή ανά ώρα.');
        }
        $data = $p;
        unset($data['id'], $data['name'], $data['active']);
        $row = ['name' => $p['name'], 'active' => $p['active'], 'data' => wp_json_encode($data, JSON_UNESCAPED_UNICODE)];
        if ($p['id']) {
            if (!self::find($p['id'])) {
                throw new \RuntimeException('Το πλάνο δεν υπάρχει πλέον.');
            }
            $ok = $wpdb->update(Install::plans(), $row, ['id' => $p['id']]) !== false;
        } else {
            $ok = $wpdb->insert(Install::plans(), $row + ['created_at' => current_time('mysql')]);
        }
        if (!$ok) {
            throw new \RuntimeException('Το πλάνο δεν αποθηκεύτηκε. Δοκιμάστε ξανά.');
        }
        return $p['id'] ?: (int) $wpdb->insert_id;
    }

    public static function delete(int $id): void
    {
        global $wpdb;
        if ($wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Install::packages() . ' WHERE plan_id=%d LIMIT 1', $id))) {
            throw new \RuntimeException('Το πλάνο χρησιμοποιείται από πακέτα και δεν διαγράφεται. Μπορείτε να το απενεργοποιήσετε.');
        }
        $wpdb->delete(Install::plans(), ['id' => $id]);
    }
}
