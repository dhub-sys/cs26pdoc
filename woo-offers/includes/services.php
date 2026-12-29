<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Services of customers that are renewed: software licences, subscriptions. Prices are net, payments include VAT. */
final class Services
{
    const STATUSES = ['active' => 'Ενεργή', 'paused' => 'Σε παύση', 'ended' => 'Έληξε οριστικά'];
    const PERIODS = [1 => 'κάθε μήνα', 3 => 'κάθε 3 μήνες', 6 => 'κάθε 6 μήνες', 12 => 'κάθε χρόνο', 24 => 'κάθε 2 χρόνια', 36 => 'κάθε 3 χρόνια'];
    const WINDOWS = ['month' => 'Τρέχων μήνας', '30' => 'Επόμενες 30 ημέρες', '60' => 'Επόμενες 60 ημέρες', '90' => 'Επόμενες 90 ημέρες', '-30' => 'Προηγούμενες 30 ημέρες', '-90' => 'Προηγούμενες 90 ημέρες', 'year' => 'Τρέχον έτος', 'all' => 'Όλες οι υπηρεσίες'];

    /** Days before the expiry on which a reminder goes out; negative ones come after it. */
    public static function days($v): array
    {
        $d = preg_match_all('/-?\d{1,3}/', is_string($v) ? $v : '', $m) ? array_values(array_unique(array_map(static fn($x) => max(-90, min(365, (int) $x)), $m[0]))) : [];
        rsort($d);
        return array_slice($d, 0, 10);
    }

    public static function period(int $m): string { return self::PERIODS[$m] ?? 'κάθε ' . $m . ' μήνες'; }

    public static function gross(float $net): float { return round($net * (1 + Settings::get('vat_rate') / 100), 2); }

    /** Price of all the pieces, net and for one period. */
    public static function net(array $s): float { return round((float) $s['price'] * max(1, (int) ($s['qty'] ?? 1)), 2); }

    /** The same with VAT. */
    public static function total(array $s): float { return self::gross(self::net($s)); }

    public static function title(array $s): string { return $s['name'] . ((int) ($s['qty'] ?? 1) > 1 ? ' × ' . (int) $s['qty'] : '') . ($s['label'] !== '' ? ' · ' . $s['label'] : ''); }

    /** The same day some months later, or the last one of a shorter month. $day is the day to aim for. */
    public static function shift(string $date, int $months, int $day = 0): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        $t = gmmktime(0, 0, 0, $m + $months, 1, $y);
        return gmdate('Y-m-', $t) . sprintf('%02d', min($day ?: $d, (int) gmdate('t', $t)));
    }

    /** Today, some days later or earlier. */
    public static function plus(int $days): string { return gmdate('Y-m-d', strtotime(wp_date('Y-m-d') . ' UTC') + $days * DAY_IN_SECONDS); }

    public static function left(string $date): int { return (int) round((strtotime($date . ' UTC') - strtotime(wp_date('Y-m-d') . ' UTC')) / DAY_IN_SECONDS); }

    /** [text, class] of the time that is left. */
    public static function due(array $s): array
    {
        if ($s['status'] !== 'active') {
            return [self::STATUSES[$s['status']], 'draft'];
        }
        $d = self::left($s['expiry_date']);
        return $d < 0 ? ['έληξε πριν ' . -$d . (-$d === 1 ? ' ημέρα' : ' ημέρες'), 'rejected'] : ($d === 0 ? ['λήγει σήμερα', 'rejected'] : ['σε ' . $d . ($d === 1 ? ' ημέρα' : ' ημέρες'), $d <= 30 ? 'warn' : 'accepted']);
    }

    // ---- Catalogue ----

    public static function catalog(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results('SELECT k.*, (SELECT COUNT(*) FROM ' . Install::services() . " s WHERE s.catalog_id=k.id AND s.status='active') used FROM " . Install::catalog() . ' k ORDER BY k.active DESC, k.name', ARRAY_A);
        return array_map(static fn($r) => ['id' => (int) $r['id'], 'price' => (float) $r['price'], 'months' => (int) $r['months'], 'active' => (int) $r['active'], 'used' => (int) $r['used']] + $r, $rows);
    }

    public static function save_item(array $in): void
    {
        global $wpdb;
        $row = ['name' => Plans::text($in['name'] ?? ''), 'description' => Plans::long($in['description'] ?? ''), 'price' => Plans::amount($in['price'] ?? 0), 'months' => (int) Offer::clamp($in['months'] ?? 12, 1, 120),
            'remind' => implode(', ', self::days($in['remind'] ?? '')), 'expired_text' => mb_substr(Plans::long($in['expired_text'] ?? ''), 0, 1000), 'active' => empty($in['active']) ? 0 : 1];
        if ($row['name'] === '') {
            throw new \RuntimeException('Συμπληρώστε το όνομα της υπηρεσίας.');
        }
        $id = absint($in['id'] ?? 0);
        if (($id ? $wpdb->update(Install::catalog(), $row, ['id' => $id]) : $wpdb->insert(Install::catalog(), $row + ['created_at' => current_time('mysql')])) === false) {
            throw new \RuntimeException('Η υπηρεσία δεν αποθηκεύτηκε. Δοκιμάστε ξανά.');
        }
    }

    public static function delete_item(int $id): void
    {
        global $wpdb;
        if ($wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Install::services() . ' WHERE catalog_id=%d LIMIT 1', $id))) {
            throw new \RuntimeException('Η υπηρεσία χρησιμοποιείται από πελάτες. Αντί για διαγραφή, κάντε τη μη διαθέσιμη.');
        }
        Trash::move('item', (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . Install::catalog() . ' WHERE id=%d', $id)), ['catalog' => ['id', [$id]]]);
    }

    // ---- Services of customers ----

    private static function row(array $r): array
    {
        return ['id' => (int) $r['id'], 'client_id' => (int) $r['client_id'], 'catalog_id' => (int) $r['catalog_id'], 'price' => (float) $r['price'], 'qty' => (int) $r['qty'], 'months' => (int) $r['months'], 'auto_remind' => (int) $r['auto_remind'], 'start_date' => (string) $r['start_date']] + $r;
    }

    /** Filters: client, status, from / to of the expiry, q, id. */
    public static function query(array $f): array
    {
        global $wpdb;
        $where = ['1=1'];
        $args = [];
        foreach (['client' => 's.client_id=%d', 'id' => 's.id=%d', 'status' => 's.status=%s', 'from' => 's.expiry_date>=%s', 'to' => 's.expiry_date<=%s'] as $k => $sql) {
            if (!empty($f[$k])) {
                $where[] = $sql;
                $args[] = $f[$k];
            }
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = '(s.name LIKE %s OR s.label LIKE %s OR c.name LIKE %s)';
            $like = '%' . $wpdb->esc_like($f['q']) . '%';
            array_push($args, $like, $like, $like);
        }
        $sql = 'SELECT s.*, c.name client, c.email, c.contact, c.status client_status, (SELECT MAX(r.sent_at) FROM ' . Install::reminders() . ' r WHERE r.service_id=s.id AND r.expiry_date=s.expiry_date) reminded FROM ' . Install::services() . ' s JOIN ' . Install::clients() . ' c ON c.id=s.client_id WHERE ' . implode(' AND ', $where) . " ORDER BY s.status='ended', s.expiry_date, s.id LIMIT 1000";
        return array_map([self::class, 'row'], $wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql, ARRAY_A));
    }

    public static function find(int $id): array
    {
        $s = $id ? self::query(['id' => $id])[0] ?? null : null;
        if (!$s) {
            throw new \RuntimeException('Η υπηρεσία δεν υπάρχει πλέον.');
        }
        return $s;
    }

    public static function save(array $in): void
    {
        global $wpdb;
        $id = absint($in['id'] ?? 0);
        $old = $id ? self::find($id) : null;
        $client = Clients::find(absint($in['client_id'] ?? 0));
        $row = ['client_id' => $client && ($client['name'] === Plans::text($in['client'] ?? '') || ($in['client'] ?? '') === '') ? $client['id'] : Clients::match(['name' => $in['client'] ?? '']),
            'catalog_id' => absint($in['catalog_id'] ?? 0), 'name' => Plans::text($in['name'] ?? ''), 'label' => Plans::text($in['label'] ?? ''), 'price' => Plans::amount($in['price'] ?? 0), 'qty' => (int) Offer::clamp($in['qty'] ?? $old['qty'] ?? 1, 1, 100000), 'months' => (int) Offer::clamp($in['months'] ?? 12, 1, 120),
            'start_date' => Packages::date($in['start_date'] ?? '') ?: null, 'expiry_date' => Packages::date($in['expiry_date'] ?? ''), 'remind' => implode(', ', self::days($in['remind'] ?? '')), 'auto_remind' => empty($in['auto_remind']) ? 0 : 1,
            'status' => is_string($in['status'] ?? null) && isset(self::STATUSES[$in['status']]) ? $in['status'] : 'active', 'notes' => Plans::long($in['notes'] ?? ''), 'updated_at' => current_time('mysql')];
        if (!$row['client_id'] || $row['name'] === '' || $row['expiry_date'] === '') {
            throw new \RuntimeException('Συμπληρώστε πελάτη, υπηρεσία και ημερομηνία λήξης.');
        }
        if (($old ? $wpdb->update(Install::services(), $row, ['id' => $id]) : $wpdb->insert(Install::services(), $row + ['created_at' => $row['updated_at']])) === false) {
            throw new \RuntimeException('Η υπηρεσία δεν αποθηκεύτηκε. Δοκιμάστε ξανά.');
        }
    }

    public static function delete(int $id): void
    {
        global $wpdb;
        if ($wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Install::renewals() . ' WHERE service_id=%d LIMIT 1', $id))) {
            throw new \RuntimeException('Η υπηρεσία έχει πληρωμές, που μετρούν στα στατιστικά. Αντί για διαγραφή, αλλάξτε την κατάσταση σε «Έληξε οριστικά».');
        }
        $s = $wpdb->get_row($wpdb->prepare('SELECT s.name, c.name client FROM ' . Install::services() . ' s LEFT JOIN ' . Install::clients() . ' c ON c.id=s.client_id WHERE s.id=%d', $id), ARRAY_A);
        Trash::move('service', $s ? $s['name'] . ' · ' . $s['client'] : '', ['services' => ['id', [$id]], 'reminders' => ['service_id', [$id]]]);
    }

    /** End of the next period. The day of the start date is kept, so that 31 January does not end up on the 28th for ever. */
    public static function next(array $s): string
    {
        $start = (int) substr($s['start_date'], 8);
        $last = (int) gmdate('t', strtotime($s['expiry_date'] . ' UTC'));
        $day = (int) substr($s['expiry_date'], 8);
        return self::shift($s['expiry_date'], $s['months'], $day === $last && $start > $day ? $start : 0);
    }

    /** Records a payment and moves the expiry by one period, also when it was paid late. */
    public static function pay(array $in): void
    {
        global $wpdb;
        $s = self::find(absint($in['id'] ?? 0));
        $new = Packages::date($in['new_expiry'] ?? '');
        $on = Packages::date($in['paid_on'] ?? '');
        if ($new === '' || $on === '') {
            throw new \RuntimeException('Συμπληρώστε ημερομηνία πληρωμής και νέα λήξη.');
        }
        if ($new <= $s['expiry_date']) {
            throw new \RuntimeException('Η νέα λήξη πρέπει να είναι μετά τις ' . Offer::dmy($s['expiry_date']) . '.');
        }
        // The expiry in the condition: a double click or a second operator does not renew twice.
        if (!$wpdb->update(Install::services(), ['expiry_date' => $new, 'status' => 'active', 'updated_at' => current_time('mysql')], ['id' => $s['id'], 'expiry_date' => Packages::date($in['expiry'] ?? '')])) {
            throw new \RuntimeException('Η υπηρεσία άλλαξε στο μεταξύ. Ανανέωσε τη σελίδα και έλεγξε τη λήξη της.');
        }
        $free = !empty($in['free']);
        $ok = $wpdb->insert(Install::renewals(), ['service_id' => $s['id'], 'client_id' => $s['client_id'], 'name' => $s['name'], 'qty' => $s['qty'], 'old_expiry' => $s['expiry_date'], 'old_status' => $s['status'], 'new_expiry' => $new, 'paid_on' => $on,
            'amount' => $free ? 0 : Plans::amount($in['amount'] ?? 0), 'free' => (int) $free, 'note' => Plans::text($in['note'] ?? '', 500), 'created_by' => get_current_user_id(), 'created_at' => current_time('mysql')]);
        if (!$ok) {
            $wpdb->update(Install::services(), ['expiry_date' => $s['expiry_date'], 'status' => $s['status']], ['id' => $s['id']]);
            throw new \RuntimeException('Η πληρωμή δεν καταχωρίστηκε. Δοκιμάστε ξανά.');
        }
    }

    /** Takes back the last payment of a service, as long as its expiry was not changed after it. */
    public static function undo(int $id): void
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::renewals() . ' WHERE id=%d', $id), ARRAY_A);
        if (!$r) {
            throw new \RuntimeException('Η πληρωμή δεν υπάρχει πλέον.');
        }
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT MAX(id) FROM ' . Install::renewals() . ' WHERE service_id=%d', $r['service_id'])) !== $id) {
            throw new \RuntimeException('Αναιρείται μόνο η τελευταία πληρωμή της υπηρεσίας.');
        }
        if (!$wpdb->update(Install::services(), ['expiry_date' => $r['old_expiry'], 'status' => $r['old_status']], ['id' => $r['service_id'], 'expiry_date' => $r['new_expiry']])) {
            throw new \RuntimeException('Η λήξη της υπηρεσίας άλλαξε μετά την πληρωμή. Διορθώστε την από την επεξεργασία της υπηρεσίας.');
        }
        $wpdb->delete(Install::renewals(), ['id' => $id]);
        Log::add('undo', $r['name'] . ' · ' . Offer::money((float) $r['amount']) . ' της ' . Offer::dmy($r['paid_on']));
    }

    public static function payments(int $client, int $limit = 100): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT r.*, s.label, r.id=(SELECT MAX(x.id) FROM ' . Install::renewals() . ' x WHERE x.service_id=r.service_id) last FROM ' . Install::renewals() . ' r LEFT JOIN ' . Install::services() . ' s ON s.id=r.service_id WHERE r.client_id=%d ORDER BY r.paid_on DESC, r.id DESC LIMIT %d', $client, $limit), ARRAY_A);
    }

    /** First and last day of a period of the list. */
    public static function window(string $w): array
    {
        $today = wp_date('Y-m-d');
        if ($w === 'year') {
            return [substr($today, 0, 4) . '-01-01', substr($today, 0, 4) . '-12-31'];
        }
        if (is_numeric($w)) {
            return $w > 0 ? [$today, self::plus($w - 1)] : [self::plus((int) $w), self::plus(-1)];
        }
        return $w === 'all' ? ['1970-01-01', '2999-12-31'] : [substr($today, 0, 8) . '01', gmdate('Y-m-t', strtotime($today . ' UTC'))];
    }

    /** Renewals that fall due in a period: paid, still to pay and overdue add up to all of them. With $late, also what is overdue from before. */
    public static function figures(string $from, string $to, bool $late = false): array
    {
        global $wpdb;
        $today = wp_date('Y-m-d');
        $p = $wpdb->get_row($wpdb->prepare('SELECT COUNT(*) n, COALESCE(SUM(amount),0) sum FROM ' . Install::renewals() . ' WHERE free=0 AND old_expiry BETWEEN %s AND %s', $from, $to), ARRAY_A);
        $out = ['paid' => ['n' => (int) $p['n'], 'sum' => (float) $p['sum']], 'due' => ['n' => 0, 'sum' => 0.0], 'over' => ['n' => 0, 'sum' => 0.0]];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT price, qty, expiry_date FROM ' . Install::services() . " WHERE status='active' AND expiry_date BETWEEN %s AND %s", $late ? '1970-01-01' : $from, $to), ARRAY_A) as $r) {
            $k = $r['expiry_date'] < $today ? 'over' : 'due';
            $out[$k]['n']++;
            $out[$k]['sum'] += self::total($r);
        }
        return $out;
    }

    // ---- Reminders ----

    const STATES = ['before' => 'Πριν από τη λήξη', 'today' => 'Την ημέρα της λήξης', 'after' => 'Μετά τη λήξη'];

    /** Where a service stands today; the texts of the reminders follow it. */
    public static function state(array $s): string
    {
        $d = self::left($s['expiry_date']);
        return $d < 0 ? 'after' : ($d === 0 ? 'today' : 'before');
    }

    /** "λήγει σήμερα", "έχει λήξει από τις …": as written in the settings. */
    private static function phrase(array $s): string
    {
        $state = self::state($s);
        $d = abs(self::left($s['expiry_date']));
        return strtr(Settings::get('renew_phrase' . ($state === 'before' ? '' : '_' . $state)), ['{date}' => Offer::dmy($s['expiry_date']), '{days}' => $d . ($d === 1 ? ' ημέρα' : ' ημέρες')]);
    }

    /** Subject and text of a reminder; the table of the services and the banks follow the text. The most urgent service chooses the message. */
    public static function message(array $services): array
    {
        global $wpdb;
        $states = array_map([self::class, 'state'], $services);
        $state = in_array('after', $states, true) ? 'after' : (in_array('today', $states, true) ? 'today' : 'before');
        $urgent = array_values(array_filter($services, static fn($s) => self::state($s) === $state));
        $names = static fn(array $list): string => implode(', ', array_map([self::class, 'title'], $list));
        $own = array_column($wpdb->get_results('SELECT id, expired_text FROM ' . Install::catalog() . " WHERE expired_text<>''", ARRAY_A), 'expired_text', 'id');
        $expired = $state === 'after' ? array_unique(array_map(static fn($s) => $own[$s['catalog_id']] ?? Settings::get('renew_expired'), $urgent)) : [];
        $vars = ['{customer}' => $services[0]['contact'] ?: $services[0]['client'], '{company}' => Settings::get('company'), '{date}' => Offer::dmy($urgent[0]['expiry_date'])];
        $k = $state === 'before' ? '' : '_' . $state;
        $text = strtr(Settings::get('renew_body' . $k), $vars + ['{services}' => $names($services), '{status}' => implode("\n", array_map(static fn($s) => '• ' . self::title($s) . ': ' . self::phrase($s), $services)), '{expired}' => implode("\n\n", $expired)]);
        return [strtr(Settings::get('renew_subject' . $k), $vars + ['{services}' => $names($urgent)]), trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $text)))];
    }

    /** A made-up message for the settings, with their unsaved texts. */
    public static function sample(string $state): array
    {
        $day = self::plus(['today' => 0, 'after' => -2][$state] ?? 7);
        $s = ['client' => 'Παράδειγμα ΑΕ', 'contact' => 'Μαρία Παπαδοπούλου', 'catalog_id' => 0, 'expiry_date' => $day, 'months' => 12];
        $list = [$s + ['name' => 'Antivirus Software License', 'label' => '', 'price' => 25.0, 'qty' => 5], $s + ['name' => 'MS Office License', 'label' => 'λογιστήριο', 'price' => 120.0, 'qty' => 1]];
        [$subject, $text] = self::message($list);
        return ['subject' => $subject, 'html' => Mailer::body($text, self::html($list), self::band($list)), 'facts' => ['Προς' => 'πελάτης (παράδειγμα)', 'Κρυφό αντίγραφο' => Settings::get('mail_bcc') ?: 'κανένα']];
    }

    /** Strip under the logo of the email: what it is about, at a glance. */
    private static function band(array $services): array
    {
        $states = array_map([self::class, 'state'], $services);
        return in_array('after', $states, true) ? ['Έχει λήξει', '#b42318'] : (in_array('today', $states, true) ? ['Λήγει σήμερα', '#b54708'] : ['Υπενθύμιση ανανέωσης', Settings::get('accent')]);
    }

    private static function html(array $services): string
    {
        $td = Mailer::FONT . 'padding:9px 12px;border-top:1px solid #eef0f4;font-size:13px;line-height:19px;color:#1f2937;vertical-align:top;text-align:';
        $small = '<br><span style="color:#667085;font-size:12px">';
        $row = static fn(string $l, string $r, string $x = ''): string => '<tr><td style="' . $td . 'left;' . $x . '">' . $l . '</td><td style="' . $td . 'right;white-space:nowrap;' . $x . '">' . $r . '</td></tr>';
        $rows = '';
        $net = $gross = 0.0;
        foreach ($services as $s) {
            $net += $n = self::net($s);
            $gross += self::total($s);
            $state = self::state($s);
            $rows .= $row('<b>' . esc_html(self::title(['qty' => 1] + $s)) . '</b>' . ($s['qty'] > 1 ? $small . $s['qty'] . ' × ' . esc_html(Offer::money($s['price'])) . '</span>' : '')
                . $small . 'λήξη ' . Offer::dmy($s['expiry_date']) . ' · ανανέωση ' . esc_html(self::period($s['months'])) . '</span>'
                . ($state === 'before' ? '' : '<br><b style="font-size:12px;color:' . ($state === 'today' ? '#b54708">λήγει σήμερα' : '#b42318">έχει λήξει') . '</b>'), esc_html(Offer::money($n)));
        }
        $grey = 'color:#475467;';
        $sum = 'font-weight:bold;font-size:15px;background:' . Pdf::tint(Settings::get('accent'), .1) . ';';
        $rows .= $row('Σύνολο προ ΦΠΑ', esc_html(Offer::money($net)), $grey) . $row('ΦΠΑ ' . esc_html(Offer::num((float) Settings::get('vat_rate'))) . '%', esc_html(Offer::money(round($gross - $net, 2))), $grey) . $row('Σύνολο', esc_html(Offer::money($gross)), $sum);
        $h = Mailer::card('Οικονομική σύνοψη', 'Αξία προ ΦΠΑ', 2, $rows);
        if ($banks = Settings::get('banks')) {
            $rows = '';
            foreach ($banks as $b) {
                $rows .= '<tr><td class="co-b co-first" style="' . $td . 'left;font-weight:bold">' . esc_html($b['name']) . '</td><td class="co-b" style="' . $td . 'left;white-space:nowrap">' . esc_html(trim(chunk_split(preg_replace('/\s+/', '', $b['iban']), 4, ' '))) . '</td><td class="co-b co-last" style="' . $td . 'left;color:#475467">' . esc_html($b['beneficiary']) . '</td></tr>';
            }
            $h .= Mailer::card('Τραπεζικοί λογαριασμοί', '', 3, $rows, 'co-bank');
        }
        return $h;
    }

    /** Sends one message for services of the same customer and keeps what was sent. $offsets: service id => reminder day. */
    public static function remind(array $services, array $to, string $subject, string $text, array $offsets = []): void
    {
        global $wpdb;
        Mailer::send($to, $subject, $text, ['html' => self::html($services), 'band' => self::band($services), 'about' => ['kind' => 'renewal', 'client' => $services[0]['client_id']]]);
        foreach ($services as $s) {
            $wpdb->query($wpdb->prepare('INSERT INTO ' . Install::reminders() . ' (service_id, expiry_date, offset_days, email, sent_at) VALUES (%d,%s,%d,%s,%s) ON DUPLICATE KEY UPDATE sent_at=VALUES(sent_at), email=VALUES(email)', $s['id'], $s['expiry_date'], $offsets[$s['id']] ?? self::left($s['expiry_date']), mb_substr(implode(', ', $to), 0, 191), current_time('mysql')));
        }
    }

    /** Services whose reminder day is today, or was in the last days and got missed; per customer. @return array<int, array{0: array, 1: array}> */
    public static function pending(): array
    {
        global $wpdb;
        $defaults = self::days(Settings::get('renew_days'));
        $catalog = array_column($wpdb->get_results('SELECT id, remind FROM ' . Install::catalog(), ARRAY_A), 'remind', 'id');
        $out = [];
        foreach (self::query(['status' => 'active']) as $s) {
            if (!$s['auto_remind'] || $s['client_status'] !== 'active' || !is_email($s['email'])) {
                continue;
            }
            $left = self::left($s['expiry_date']);
            $days = array_filter(self::days($s['remind']) ?: self::days($catalog[$s['catalog_id']] ?? '') ?: $defaults, static fn($d) => $d >= $left && $d - $left <= 2);
            if (!$days) {
                continue;
            }
            $day = min($days);
            // Nothing when a reminder for this expiry went out since that day, by hand too.
            $since = gmdate('Y-m-d', strtotime($s['expiry_date'] . ' UTC') - $day * DAY_IN_SECONDS);
            if ($s['reminded'] && substr($s['reminded'], 0, 10) >= $since) {
                continue;
            }
            $out[$s['client_id']][0][] = $s;
            $out[$s['client_id']][1][$s['id']] = $day;
        }
        return $out;
    }
}
