<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Offer records: cleaning, calculation, storage. */
final class Offer
{
    const STATUSES = ['draft' => 'Πρόχειρη', 'sent' => 'Απεσταλμένη', 'accepted' => 'Αποδεκτή', 'rejected' => 'Απορρίφθηκε'];
    /** Distance between two products in the PDF, in mm, unless the line says otherwise. */
    const GAP = 9;
    const FLAGS = ['cover', 'show_images', 'show_sku', 'show_desc', 'show_links', 'show_banks', 'sum_brk', 'banks_brk'];
    /** Distance of the totals and of the bank accounts from what precedes them, in mm. */
    const GAPS = ['sum_gap', 'banks_gap'];

    public static function clamp($v, float $min, float $max): float
    {
        $v = is_numeric($v) ? (float) $v : 0.0;
        return is_finite($v) ? max($min, min($max, $v)) : $min;
    }

    public static function gap($v, float $default): float { return is_numeric($v) ? round(self::clamp($v, 0, 200), 1) : $default; }

    public static function clean_html(string $html): string
    {
        $html = wp_kses($html, ['p' => [], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 'ul' => [], 'ol' => [], 'li' => []]);
        $html = trim(force_balance_tags(mb_substr($html, 0, 20000)));
        return trim(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES, 'UTF-8'), " \t\n\r\0\x0B\u{A0}") === '' ? '' : $html;
    }

    private static function date($v, string $fallback): string
    {
        $d = \DateTime::createFromFormat('!Y-m-d', (string) $v);
        return $d && $d->format('Y-m-d') === $v ? $v : $fallback;
    }

    public static function blank(): array
    {
        $s = Settings::all();
        $o = ['id' => 0, 'number' => self::next_number(false), 'code' => '', 'offer_date' => wp_date('Y-m-d'),
            'valid_until' => $s['valid_days'] ? wp_date('Y-m-d', time() + $s['valid_days'] * DAY_IN_SECONDS) : '', 'status' => 'draft', 'title' => '',
            'customer' => ['name' => '', 'vat_no' => '', 'contact' => '', 'address' => '', 'phone' => '', 'email' => ''],
            'incl' => (int) $s['offer_incl'], 'doc_title' => $s['doc_title'], 'intro' => $s['intro'], 'payment' => $s['payment'], 'terms' => $s['terms'],
            'notes' => '', 'items' => []];
        foreach (self::FLAGS as $f) {
            $o[$f] = (int) $s[$f];
        }
        foreach (self::GAPS as $f) {
            $o[$f] = (float) $s[$f];
        }
        return $o;
    }

    /** Everything that comes from the browser passes through here, for saving and for previews. */
    public static function sanitize(array $in): array
    {
        $text = static fn($v, int $max = 191): string => mb_substr(sanitize_text_field(is_scalar($v) ? (string) $v : ''), 0, $max);
        $str = static fn($v): string => is_scalar($v) ? (string) $v : '';
        $c = (array) ($in['customer'] ?? []);
        $o = [
            'id' => absint($in['id'] ?? 0),
            'number' => $text($in['number'] ?? '', 60),
            'code' => $text($in['code'] ?? '', 60),
            'offer_date' => self::date($in['offer_date'] ?? '', wp_date('Y-m-d')),
            'valid_until' => self::date($in['valid_until'] ?? '', ''),
            'status' => isset(self::STATUSES[$str($in['status'] ?? '')]) ? $in['status'] : 'draft',
            'title' => $text($in['title'] ?? ''),
            'customer' => ['name' => $text($c['name'] ?? ''), 'vat_no' => $text($c['vat_no'] ?? '', 40), 'contact' => $text($c['contact'] ?? ''),
                'address' => $text($c['address'] ?? ''), 'phone' => $text($c['phone'] ?? '', 60), 'email' => sanitize_email($str($c['email'] ?? ''))],
            'incl' => empty($in['incl']) ? 0 : 1,
            'doc_title' => $text($in['doc_title'] ?? ''),
            'intro' => self::clean_html($str($in['intro'] ?? '')),
            'payment' => self::clean_html($str($in['payment'] ?? '')),
            'terms' => self::clean_html($str($in['terms'] ?? '')),
            'notes' => mb_substr(sanitize_textarea_field($str($in['notes'] ?? '')), 0, 5000),
            'items' => [],
        ];
        foreach (self::FLAGS as $f) {
            $o[$f] = empty($in[$f]) ? 0 : 1;
        }
        foreach (self::GAPS as $f) {
            $o[$f] = self::gap($in[$f] ?? '', 7);
        }
        foreach (array_slice((array) ($in['items'] ?? []), 0, 300) as $i) {
            $i = (array) $i;
            $pid = absint($i['pid'] ?? 0);
            $img = absint($i['img'] ?? 0);
            $o['items'][] = [
                'pid' => $pid,
                'name' => $text($i['name'] ?? '', 300),
                'sku' => $text($i['sku'] ?? '', 100),
                'desc' => self::clean_html($str($i['desc'] ?? '')),
                'note' => mb_substr(sanitize_textarea_field($str($i['note'] ?? '')), 0, 2000),
                'brk' => empty($i['brk']) ? 0 : 1,
                'gap' => self::gap($i['gap'] ?? '', self::GAP),
                'img' => $img && wp_attachment_is_image($img) ? $img : 0,
                'url' => esc_url_raw($str($i['url'] ?? ''), ['http', 'https']),
                'unit' => $text($i['unit'] ?? '', 20),
                'qty' => round(self::clamp($i['qty'] ?? 1, 0, 1000000), 3),
                'price' => round(self::clamp($i['price'] ?? 0, -10000000, 10000000), 2),
                'disc' => round(self::clamp($i['disc'] ?? 0, 0, 100), 2),
                'vat' => round(self::clamp($i['vat'] ?? 0, 0, 100), 2),
            ];
        }
        return $o;
    }

    /**
     * Totals. Lines are rounded once, in the price mode of the offer, and VAT is worked out per rate
     * on the sum, so a VAT-inclusive offer always adds up to exactly the shop prices.
     */
    public static function totals(array $o): array
    {
        $rates = []; $before = 0.0; $after = 0.0; $lines = [];
        foreach ($o['items'] as $i) {
            $full = round($i['qty'] * $i['price'], 2);
            $line = round($i['qty'] * $i['price'] * (1 - $i['disc'] / 100), 2);
            $before += $full; $after += $line; $lines[] = $line;
            $key = (string) $i['vat'];
            $rates[$key] = ($rates[$key] ?? 0) + $line;
        }
        $net = 0.0; $vat = 0.0; $by = [];
        uksort($rates, static fn($a, $b) => (float) $b <=> (float) $a);
        foreach ($rates as $rate => $sum) {
            $r = (float) $rate / 100;
            $n = $o['incl'] ? round($sum / (1 + $r), 2) : round($sum, 2);
            $v = $o['incl'] ? round($sum - $n, 2) : round($n * $r, 2);
            $net += $n; $vat += $v;
            $by[] = ['rate' => (float) $rate, 'net' => $n, 'vat' => $v];
        }
        return ['lines' => $lines, 'before' => round($before, 2), 'discount' => round($before - $after, 2), 'net' => round($net, 2), 'vat' => round($vat, 2), 'gross' => round($net + $vat, 2), 'rates' => $by];
    }

    public static function find(int $id): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::offers() . ' WHERE id=%d', $id), ARRAY_A);
        if (!$row) {
            return null;
        }
        $data = array_merge(self::blank(), (array) json_decode($row['data'], true));
        foreach (['number', 'code', 'offer_date', 'status', 'title'] as $k) {
            $data[$k] = $row[$k];
        }
        // Offers of older versions lack the newer fields of a line.
        $data['items'] = array_map(static fn($i) => (array) $i + ['note' => '', 'brk' => 0, 'gap' => self::GAP], (array) $data['items']);
        $data['id'] = (int) $row['id'];
        $data['sent_at'] = $row['sent_at'];
        return $data;
    }

    /** Next free number. With $take the counter moves forward. */
    public static function next_number(bool $take): string
    {
        global $wpdb;
        $year = wp_date('Y');
        $s = Settings::all();
        $counters = (array) get_option('woo_offers_counters', []);
        $n = (int) ($counters[$year] ?? 0);
        do {
            $n++;
            $number = strtr($s['number_format'], ['{year}' => $year, '{yy}' => substr($year, 2), '{num}' => str_pad((string) $n, $s['number_pad'], '0', STR_PAD_LEFT)]);
        } while ($wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Install::offers() . ' WHERE number=%s', $number)));
        if ($take) {
            $counters[$year] = $n;
            update_option('woo_offers_counters', $counters, false);
        }
        return $number;
    }

    /** @return array the stored offer */
    public static function save(array $o): array
    {
        global $wpdb;
        $table = Install::offers();
        if ($o['customer']['name'] === '') {
            throw new \RuntimeException('Συμπληρώστε το όνομα ή την επωνυμία του πελάτη.');
        }
        $auto = false;
        if ($o['number'] === '' || (!$o['id'] && $o['number'] === self::next_number(false))) {
            $o['number'] = self::next_number(true);
            $auto = true;
        }
        $id = $o['id'];
        $t = self::totals($o);
        $now = current_time('mysql');
        $row = ['number' => $o['number'], 'code' => $o['code'], 'offer_date' => $o['offer_date'], 'status' => $o['status'], 'customer' => $o['customer']['name'], 'email' => $o['customer']['email'],
            'title' => $o['title'], 'net' => $t['net'], 'vat' => $t['vat'], 'gross' => $t['gross'], 'updated_at' => $now];
        $data = $o;
        unset($data['id'], $data['number'], $data['code'], $data['offer_date'], $data['status'], $data['title']);
        $row['data'] = wp_json_encode($data, JSON_UNESCAPED_UNICODE);
        $taken = static fn(string $n): bool => (bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE number=%s AND id<>%d", $n, $id));
        if ($taken($row['number'])) {
            throw new \RuntimeException('Υπάρχει ήδη προσφορά με αριθμό ' . $row['number'] . '.');
        }
        if ($id) {
            if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE id=%d", $id))) {
                throw new \RuntimeException('Η προσφορά δεν υπάρχει πλέον.');
            }
            $ok = $wpdb->update($table, $row, ['id' => $id]) !== false;
        } else {
            $row += ['created_by' => get_current_user_id(), 'created_at' => $now];
            $wpdb->suppress_errors();
            $ok = $wpdb->insert($table, $row);
            // Two people saving at the same moment: the unique key refuses the second, which takes the next number.
            for ($try = 0; !$ok && $auto && $try < 5 && $taken($row['number']); $try++) {
                $row['number'] = self::next_number(true);
                $ok = $wpdb->insert($table, $row);
            }
            $wpdb->suppress_errors(false);
            $id = (int) $wpdb->insert_id;
        }
        if (!$ok) {
            throw new \RuntimeException('Η προσφορά δεν αποθηκεύτηκε. Δοκιμάστε ξανά.');
        }
        return self::find($id);
    }

    public static function duplicate(int $id): array
    {
        $o = self::find($id);
        if (!$o) {
            throw new \RuntimeException('Η προσφορά δεν υπάρχει πλέον.');
        }
        $b = self::blank();
        return self::save(self::sanitize(array_merge($o, ['id' => 0, 'number' => '', 'code' => '', 'status' => 'draft', 'offer_date' => $b['offer_date'], 'valid_until' => $b['valid_until']])));
    }

    public static function delete(int $id): void
    {
        $o = self::find($id);
        Trash::move('offer', $o ? $o['number'] . ' · ' . $o['customer']['name'] : '', ['offers' => ['id', [$id]]]);
    }

    public static function mark_sent(int $id): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('UPDATE ' . Install::offers() . " SET sent_at=%s, status=IF(status='draft','sent',status) WHERE id=%d", current_time('mysql'), $id));
    }

    public static function query(array $f): array
    {
        global $wpdb;
        $t = Install::offers();
        $where = ['1=1']; $args = [];
        if (($f['q'] ?? '') !== '') {
            $like = '%' . $wpdb->esc_like($f['q']) . '%';
            $where[] = '(number LIKE %s OR code LIKE %s OR customer LIKE %s OR title LIKE %s OR email LIKE %s)';
            array_push($args, $like, $like, $like, $like, $like);
        }
        if ($f['year'] ?? 0) {
            $where[] = 'offer_date BETWEEN %s AND %s';
            array_push($args, sprintf('%04d-01-01', $f['year']), sprintf('%04d-12-31', $f['year']));
        }
        $prep = static fn(string $sql, array $a): string => $a ? $wpdb->prepare($sql, $a) : $sql;
        $w = implode(' AND ', $where);
        $stats = [];
        foreach ($wpdb->get_results($prep("SELECT status, COUNT(*) n, SUM(gross) g, SUM(net) net FROM $t WHERE $w GROUP BY status", $args), ARRAY_A) as $r) {
            $stats[$r['status']] = ['n' => (int) $r['n'], 'g' => (float) $r['g'], 'net' => (float) $r['net']];
        }
        if (isset(self::STATUSES[$f['status'] ?? ''])) {
            $w .= ' AND status=%s';
            $args[] = $f['status'];
        }
        $per = 25;
        $total = (int) $wpdb->get_var($prep("SELECT COUNT(*) FROM $t WHERE $w", $args));
        $pages = max(1, (int) ceil($total / $per));
        $page = min($pages, max(1, (int) ($f['page'] ?? 1)));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id,number,code,offer_date,status,customer,title,net,gross FROM $t WHERE $w ORDER BY offer_date DESC, id DESC LIMIT %d OFFSET %d", array_merge($args, [$per, ($page - 1) * $per])), ARRAY_A);
        return compact('rows', 'stats', 'total', 'page', 'pages');
    }

    public static function years(): array
    {
        global $wpdb;
        $y = array_map('intval', $wpdb->get_col('SELECT DISTINCT YEAR(offer_date) FROM ' . Install::offers() . ' ORDER BY 1 DESC'));
        return array_values(array_unique(array_merge([(int) wp_date('Y')], $y)));
    }

    public static function currency(): string
    {
        return html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8');
    }

    public static function money(float $v): string { return number_format($v, 2, ',', '.') . ' ' . self::currency(); }

    public static function num(float $v): string
    {
        $s = number_format($v, 3, ',', '.');
        return rtrim(rtrim($s, '0'), ',');
    }

    public static function dmy(string $date): string
    {
        return $date !== '' ? implode('/', array_reverse(explode('-', substr($date, 0, 10)))) : '';
    }

    /** Placeholders usable in texts and emails. */
    public static function vars(array $o): array
    {
        return ['{number}' => $o['number'], '{code}' => $o['code'] ?? '', '{customer}' => $o['customer']['name'], '{company}' => Settings::get('company'), '{title}' => $o['title'],
            '{date}' => self::dmy($o['offer_date']), '{valid_until}' => self::dmy($o['valid_until']) ?: '—', '{total}' => self::money(self::totals($o)['gross'])];
    }
}
