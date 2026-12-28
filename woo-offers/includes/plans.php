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
        return ['id' => 0, 'name' => '', 'mode' => 'prepaid', 'active' => 1, 'rate' => 0.0, 'min_cost' => 0.0, 'minutes' => 600, 'cost' => 0.0, 'months' => 12, 'min_minutes' => 15, 'step_minutes' => 15,
            'on_min_cost' => 0.0, 'on_min_minutes' => 60, 'on_rate' => 0.0, 'on_step_minutes' => 30, 'travel' => 0.0, 'travel_minutes' => 0,
            'description' => '', 'pdf_title' => '', 'section_title' => '', 'work_title' => ''];
    }

    public static function sanitize(array $in): array
    {
        $mode = isset(self::MODES[is_string($in['mode'] ?? null) ? $in['mode'] : '']) ? $in['mode'] : 'prepaid';
        $p = ['id' => absint($in['id'] ?? 0), 'name' => self::text($in['name'] ?? ''), 'mode' => $mode, 'active' => empty($in['active']) ? 0 : 1,
            'minutes' => (int) round(self::amount($in['hours'] ?? 0, 100000) * 60), 'cost' => self::amount($in['cost'] ?? 0),
            'months' => (int) Offer::clamp($in['months'] ?? 1, 1, 120),
            'description' => self::long($in['description'] ?? ''), 'pdf_title' => self::text($in['pdf_title'] ?? ''), 'section_title' => self::text($in['section_title'] ?? ''), 'work_title' => self::text($in['work_title'] ?? '')] + self::rates_in($in);
        // Only what the kind of charge uses is kept.
        if ($mode !== 'prepaid') {
            $p['minutes'] = 0;
        }
        if ($mode === 'ongoing' || $mode === 'fixed') {
            $p['cost'] = 0.0;
        }
        if ($mode === 'fixed') {
            $p['rate'] = self::amount($in['price'] ?? 0);
            $p['min_cost'] = $p['on_min_cost'] = $p['on_rate'] = $p['travel'] = 0.0;
        }
        if ($mode !== 'prepaid') {
            $p['travel_minutes'] = 0;
        }
        return $p;
    }

    const PLACES = ['remote' => 'Απομακρυσμένα', 'onsite' => 'Επιτόπου'];

    public static function place($v): string { return $v === 'onsite' ? 'onsite' : 'remote'; }

    /**
     * The charging rules: cost and minutes of the minimum charge, price per hour after it, step. First for
     * remote work, then ("on_") for work at the customer's premises, with the travel cost of a visit and
     * the travel time it takes from prepaid hours.
     */
    public static function rates_in(array $in): array
    {
        return ['min_cost' => self::amount($in['min_cost'] ?? 0), 'min_minutes' => (int) Offer::clamp($in['min_minutes'] ?? 15, 1, 1440), 'rate' => self::amount($in['rate'] ?? 0), 'step_minutes' => (int) Offer::clamp($in['step_minutes'] ?? 15, 1, 1440),
            'on_min_cost' => self::amount($in['on_min_cost'] ?? 0), 'on_min_minutes' => (int) Offer::clamp($in['on_min_minutes'] ?? 60, 1, 1440), 'on_rate' => self::amount($in['on_rate'] ?? 0), 'on_step_minutes' => (int) Offer::clamp($in['on_step_minutes'] ?? 30, 1, 1440),
            'travel' => self::amount($in['travel'] ?? 0), 'travel_minutes' => (int) Offer::clamp($in['travel_minutes'] ?? 0, 0, 1440)];
    }

    /** Records from before on-site rules existed charge both kinds of work the same. */
    public static function legacy(array $data): array
    {
        if (!isset($data['on_rate']) && isset($data['rate'])) {
            foreach (['min_cost' => 0.0, 'min_minutes' => 30, 'rate' => 0.0, 'step_minutes' => 5] as $k => $d) {
                $data['on_' . $k] = $data[$k] ?? $d;
            }
            $data['travel'] = 0.0;
            $data['travel_minutes'] = 0;
        }
        return $data;
    }

    /** The rules for a kind of work, under the plain names. Without an own price per hour, on-site work has the remote one. */
    public static function at(array $p, string $place): array
    {
        return $place === 'onsite' ? ['min_cost' => $p['on_min_cost'], 'min_minutes' => $p['on_min_minutes'], 'rate' => $p['on_rate'] > 0 ? $p['on_rate'] : $p['rate'], 'step_minutes' => $p['on_step_minutes']]
            : ['min_cost' => $p['min_cost'], 'min_minutes' => $p['min_minutes'], 'rate' => $p['rate'], 'step_minutes' => $p['step_minutes']];
    }

    /** Whether on-site work is charged in its own way. */
    public static function differs(array $p): bool { return self::at($p, 'onsite') != self::at($p, 'remote') || $p['travel'] > 0; }

    /** The rules in words: label => text. */
    public static function rules(array $p): array
    {
        if (!self::differs($p)) {
            return ['Χρέωση' => self::rates($p)];
        }
        return [self::PLACES['remote'] => self::rates($p), self::PLACES['onsite'] => self::rates(self::at($p, 'onsite'))] + ($p['travel'] > 0 ? ['Μετάβαση ανά επίσκεψη' => Offer::money($p['travel'])] : []);
    }

    private static function rules_line(array $p): string
    {
        $r = self::rules($p);
        return count($r) === 1 ? reset($r) : implode(' · ', array_map(static fn($k, $v) => mb_strtolower($k) . ': ' . $v, array_keys($r), $r));
    }

    public static function rates(array $p): string
    {
        $hour = Offer::money($p['rate']) . '/ώρα';
        return $p['min_cost'] > 0 ? 'ελάχιστη χρέωση ' . Offer::money($p['min_cost']) . ' έως ' . $p['min_minutes'] . '′' . ($p['rate'] > 0 ? ', μετά ' . $hour . ' με βήμα ' . $p['step_minutes'] . '′' : '')
            : $hour . ', ελάχιστη χρέωση ' . $p['min_minutes'] . '′, βήμα ' . $p['step_minutes'] . '′';
    }

    /** What work outside a prepaid package or subscription costs, if the plan says so. */
    public static function outside(array $p): array { return in_array($p['mode'], ['prepaid', 'subscription'], true) && $p['rate'] > 0 ? self::rules($p) : []; }

    /** Price per hour. Not rounded for prepaid hours, so that using all of them uses exactly the amount paid. */
    public static function hourly(array $p): float
    {
        return $p['mode'] === 'prepaid' ? ($p['minutes'] > 0 ? $p['cost'] * 60 / $p['minutes'] : 0.0) : (float) $p['rate'];
    }

    /** The terms in one line. */
    public static function terms(array $p): string
    {
        $steps = 'ελάχιστη χρέωση ' . $p['min_minutes'] . '′, βήμα ' . $p['step_minutes'] . '′';
        if ([$p['on_min_minutes'], $p['on_step_minutes'], $p['travel_minutes']] !== [$p['min_minutes'], $p['step_minutes'], 0]) {
            $steps .= ' (επιτόπου ' . $p['on_min_minutes'] . '′ / ' . $p['on_step_minutes'] . '′' . ($p['travel_minutes'] ? ', μετάβαση ' . $p['travel_minutes'] . '′' : '') . ')';
        }
        $out = self::outside($p) ? ' · εκτός πακέτου: ' . self::rules_line($p) : '';
        switch ($p['mode']) {
            case 'subscription':
                return $p['months'] . ($p['months'] === 1 ? ' μήνας' : ' μήνες') . ' · ' . Offer::money($p['cost']) . $out;
            case 'fixed':
                return $p['rate'] > 0 ? 'προτεινόμενη τιμή ' . Offer::money($p['rate']) : 'τιμή ανά εργασία';
            case 'ongoing':
                return self::rules_line($p);
        }
        return Offer::num($p['minutes'] / 60) . ' ώρες · ' . Offer::money($p['cost']) . ' (' . Offer::money(self::hourly($p)) . '/ώρα) · ' . $steps . $out;
    }

    private static function row(array $r): array
    {
        return array_merge(self::blank(), self::legacy((array) json_decode($r['data'], true)), ['id' => (int) $r['id'], 'name' => $r['name'], 'active' => (int) $r['active']]);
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
        if ($p['mode'] !== 'fixed' && ($p['min_cost'] > 0 || $p['on_min_cost'] > 0 || $p['on_rate'] > 0) && $p['rate'] <= 0) {
            throw new \RuntimeException('Συμπληρώστε και το κόστος ανά ώρα για τις απομακρυσμένες εργασίες.');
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
        Trash::move('plan', self::find($id)['name'] ?? '', ['plans' => ['id', [$id]]]);
    }
}
