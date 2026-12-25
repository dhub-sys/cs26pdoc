<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Figures of the statistics page. Payments include VAT; so do the totals of offers. */
final class Stats
{
    const SHORT = ['Ιαν', 'Φεβ', 'Μαρ', 'Απρ', 'Μάι', 'Ιουν', 'Ιουλ', 'Αυγ', 'Σεπ', 'Οκτ', 'Νοε', 'Δεκ'];

    public static function years(): array
    {
        global $wpdb;
        $y = array_merge([(int) wp_date('Y')], $wpdb->get_col('SELECT DISTINCT YEAR(paid_on) FROM ' . Install::renewals()), $wpdb->get_col('SELECT DISTINCT YEAR(offer_date) FROM ' . Install::offers()), $wpdb->get_col('SELECT DISTINCT YEAR(done_at) FROM ' . Install::tasks() . ' WHERE done_at IS NOT NULL'));
        $y = array_values(array_unique(array_filter(array_map('intval', $y))));
        rsort($y);
        return $y;
    }

    /** Twelve sums, one for each month. */
    private static function months(string $table, string $date, string $sum, int $year, string $where = '1=1'): array
    {
        global $wpdb;
        $out = array_fill(1, 12, 0.0);
        foreach ($wpdb->get_results($wpdb->prepare("SELECT MONTH($date) m, SUM($sum) s FROM $table WHERE $where AND $date BETWEEN %s AND %s GROUP BY 1", "$year-01-01", "$year-12-31 23:59:59"), ARRAY_A) as $r) {
            $out[(int) $r['m']] = round((float) $r['s'], 2);
        }
        return array_values($out);
    }

    public static function data(int $year): array
    {
        global $wpdb;
        $r = Install::renewals();
        $o = Install::offers();
        $t = Install::tasks();
        $now = (int) wp_date('Y');
        $between = $wpdb->prepare('BETWEEN %s AND %s', "$year-01-01", "$year-12-31 23:59:59");
        $paid = self::months($r, 'paid_on', 'amount', $year);
        $before = self::months($r, 'paid_on', 'amount', $year - 1);
        // The running year against the same days of the last one.
        $same = $year === $now ? (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM $r WHERE paid_on BETWEEN %s AND %s", ($year - 1) . '-01-01', Services::shift(wp_date('Y-m-d'), -12))) : array_sum($before);
        $offers = array_column($wpdb->get_results("SELECT status, COUNT(*) n, SUM(gross) g FROM $o WHERE offer_date $between GROUP BY status", ARRAY_A), null, 'status');
        $acc = (int) ($offers['accepted']['n'] ?? 0);
        $rej = (int) ($offers['rejected']['n'] ?? 0);
        $contracts = Contracts::active();
        $yearly = $wpdb->get_row('SELECT COUNT(*) n, COALESCE(SUM(price*12/months),0) v FROM ' . Install::services() . " WHERE status='active'", ARRAY_A);
        $work = $wpdb->get_row("SELECT COUNT(*) n, COALESCE(SUM(spent),0) m FROM $t WHERE status='done' AND done_at $between", ARRAY_A);
        // Past payments make the years; the last eight at most.
        $years = $wpdb->get_results("SELECT YEAR(paid_on) y, SUM(amount) s FROM $r GROUP BY 1 ORDER BY 1 DESC LIMIT 8", ARRAY_A);
        $years = array_reverse($years);
        $next = [];
        for ($i = 0, $m = wp_date('Y-m'); $i < 12; $i++) {
            $next[Contracts::shift($m, $i)] = 0.0;
        }
        $counts = array_fill_keys(array_keys($next), 0);
        foreach ($wpdb->get_results($wpdb->prepare("SELECT DATE_FORMAT(expiry_date,'%%Y-%%m') m, price FROM " . Install::services() . " WHERE status='active' AND expiry_date BETWEEN %s AND %s", key($next) . '-01', array_key_last($next) . '-31'), ARRAY_A) as $x) {
            $next[$x['m']] += Services::gross((float) $x['price']);
            $counts[$x['m']]++;
        }
        $hours = [];
        foreach ($wpdb->get_results('SELECT a.user_id u, COUNT(*) n, SUM(t.spent) m FROM ' . Install::assignees() . " a JOIN $t t ON t.id=a.task_id WHERE t.status='done' AND t.done_at $between GROUP BY 1 ORDER BY n DESC LIMIT 12", ARRAY_A) as $x) {
            $hours[] = ['name' => Team::get((int) $x['u'])['name'], 'n' => (int) $x['n'], 'm' => (int) $x['m']];
        }
        $svc = $wpdb->get_results("SELECT name, SUM(amount) s, COUNT(*) n FROM $r WHERE paid_on $between AND free=0 GROUP BY name ORDER BY s DESC LIMIT 10", ARRAY_A);
        $top = $wpdb->get_results("SELECT c.name, SUM(r.amount) s, COUNT(*) n FROM $r r JOIN " . Install::clients() . " c ON c.id=r.client_id WHERE r.paid_on $between AND r.free=0 GROUP BY c.id, c.name ORDER BY s DESC LIMIT 10", ARRAY_A);
        $won = self::months($o, 'offer_date', 'gross', $year, "status='accepted'");
        $blue = '#257de0';
        $list = static fn(array $rows, string $k = 's'): array => array_map('floatval', array_column($rows, $k));
        $times = static fn(array $rows): array => array_map(static fn($x) => $x['n'] . ((int) $x['n'] === 1 ? ' πληρωμή' : ' πληρωμές'), $rows);
        $eur = Offer::currency();
        return [
            'tiles' => [
                ['Εισπράξεις ανανεώσεων ' . $year, Offer::money(array_sum($paid)), self::versus(array_sum($paid), $same, $year === $now ? 'ίδιο διάστημα ' . ($year - 1) : (string) ($year - 1))],
                ['Ετήσια αξία υπηρεσιών', Offer::money((float) $yearly['v']), $yearly['n'] . ' ενεργές · προ ΦΠΑ'],
                ['Συντήρηση ανά μήνα', Offer::money($contracts['fee']), $contracts['n'] . ' ενεργά συμβόλαια · προ ΦΠΑ'],
                ['Αποδεκτές προσφορές ' . $year, Offer::money((float) ($offers['accepted']['g'] ?? 0)), $acc + $rej ? round($acc * 100 / ($acc + $rej)) . '% των ' . ($acc + $rej) . ' που απαντήθηκαν' : 'καμία απάντηση ακόμη'],
                ['Ολοκληρωμένες εργασίες ' . $year, (string) $work['n'], Packages::hm((int) $work['m']) . ' ώρες'],
            ],
            'charts' => [
                ['Εισπράξεις ανά μήνα', 'Πληρωμές υπηρεσιών, με ΦΠΑ.', ['type' => 'line', 'unit' => $eur, 'labels' => self::SHORT, 'series' => [['name' => (string) $year, 'color' => $blue, 'values' => $year === $now ? array_slice($paid, 0, (int) wp_date('n')) : $paid], ['name' => (string) ($year - 1), 'color' => '#98a2b3', 'values' => $before]]], 'is-wide'],
                ['Λήξεις επόμενων 12 μηνών', 'Αξία ενεργών υπηρεσιών που λήγουν, με ΦΠΑ.', ['type' => 'bar', 'unit' => $eur, 'labels' => array_map(static fn($m) => self::SHORT[(int) substr($m, 5) - 1] . ' ' . substr($m, 2, 2), array_keys($next)), 'series' => [['name' => 'Αξία', 'color' => $blue, 'values' => array_values($next), 'notes' => array_map(static fn($n) => $n . ($n === 1 ? ' υπηρεσία' : ' υπηρεσίες'), array_values($counts))]]], ''],
                ['Εισπράξεις ανά έτος', 'Πληρωμές υπηρεσιών, με ΦΠΑ.', ['type' => 'bar', 'unit' => $eur, 'labels' => array_column($years, 'y'), 'series' => [['name' => 'Εισπράξεις', 'color' => $blue, 'values' => $list($years)]]], ''],
                ['Εισπράξεις ανά υπηρεσία', 'Έτος ' . $year . ', με ΦΠΑ.', ['type' => 'hbar', 'unit' => $eur, 'labels' => array_column($svc, 'name'), 'series' => [['name' => 'Εισπράξεις', 'color' => $blue, 'values' => $list($svc), 'notes' => $times($svc)]]], ''],
                ['Πελάτες με τις μεγαλύτερες πληρωμές', 'Έτος ' . $year . ', με ΦΠΑ.', ['type' => 'hbar', 'unit' => $eur, 'labels' => array_column($top, 'name'), 'series' => [['name' => 'Εισπράξεις', 'color' => $blue, 'values' => $list($top), 'notes' => $times($top)]]], ''],
                ['Αποδεκτές προσφορές ανά μήνα', 'Με την ημερομηνία της προσφοράς, με ΦΠΑ.', ['type' => 'bar', 'unit' => $eur, 'labels' => self::SHORT, 'series' => [['name' => 'Αποδεκτές', 'color' => $blue, 'values' => $won]]], ''],
                ['Ολοκληρωμένες εργασίες ανά χειριστή', 'Έτος ' . $year . '. Μια εργασία με δύο χειριστές μετρά και στους δύο.', ['type' => 'hbar', 'unit' => '', 'labels' => array_column($hours, 'name'), 'series' => [['name' => 'Εργασίες', 'color' => $blue, 'values' => $list($hours, 'n'), 'notes' => array_map(static fn($x) => Packages::hm($x['m']) . ' ώρες', $hours)]]], ''],
            ],
        ];
    }

    private static function versus(float $a, float $b, string $what): string
    {
        if ($b <= 0) {
            return 'με ΦΠΑ · χωρίς στοιχεία για ' . $what;
        }
        $d = (int) round(($a - $b) * 100 / $b);
        return ($d > 0 ? '▲ +' . $d . '%' : ($d < 0 ? '▼ ' . $d . '%' : 'ίδιες')) . ' από ' . $what . ' (' . Offer::money($b) . ')';
    }
}
