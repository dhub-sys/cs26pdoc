<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Customers. Documents keep their own copy of the details and point to the customer they belong to. */
final class Clients
{
    const STATUSES = ['active' => 'Ενεργός', 'inactive' => 'Ανενεργός'];
    const FIELDS = ['name', 'vat_no', 'contact', 'address', 'phone', 'email'];
    /** view => [label, date column, statuses] */
    const DOCS = ['offer' => ['Προσφορά', 'offer_date', Offer::STATUSES], 'package' => ['Πακέτο', 'start_date', Packages::STATUSES], 'estimate' => ['Αίτημα', 'estimate_date', Estimates::STATUSES], 'contract' => ['Συμβόλαιο', 'start_date', Contracts::STATUSES]];

    public static function table(string $kind): string
    {
        return ['offer' => Install::offers(), 'package' => Install::packages(), 'estimate' => Install::estimates(), 'contract' => Install::contracts()][$kind];
    }

    public static function blank(): array { return array_fill_keys(self::FIELDS, '') + ['id' => 0, 'status' => 'active', 'notes' => '']; }

    public static function find(int $id): ?array
    {
        global $wpdb;
        $r = $id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::clients() . ' WHERE id=%d', $id), ARRAY_A) : null;
        return $r ? ['id' => (int) $r['id']] + $r : null;
    }

    public static function save(array $in): int
    {
        global $wpdb;
        $c = Packages::customer($in);
        $id = absint($in['id'] ?? 0);
        if ($c['name'] === '') {
            throw new \RuntimeException('Συμπληρώστε το όνομα ή την επωνυμία του πελάτη.');
        }
        if ($id && !self::find($id)) {
            throw new \RuntimeException('Ο πελάτης δεν υπάρχει πλέον.');
        }
        if ($c['vat_no'] !== '' && $name = $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . Install::clients() . ' WHERE vat_no=%s AND id<>%d', $c['vat_no'], $id))) {
            throw new \RuntimeException('Υπάρχει ήδη πελάτης με αυτό το ΑΦΜ: ' . $name . '.');
        }
        return self::write($c + ['status' => ($in['status'] ?? '') === 'inactive' ? 'inactive' : 'active', 'notes' => Plans::long($in['notes'] ?? '')], $id);
    }

    private static function write(array $row, int $id = 0): int
    {
        global $wpdb;
        $row['updated_at'] = current_time('mysql');
        $ok = $id ? $wpdb->update(Install::clients(), $row, ['id' => $id]) !== false : $wpdb->insert(Install::clients(), $row + ['notes' => '', 'created_at' => $row['updated_at']]);
        if (!$ok) {
            throw new \RuntimeException('Ο πελάτης δεν αποθηκεύτηκε. Δοκιμάστε ξανά.');
        }
        return $id ?: (int) $wpdb->insert_id;
    }

    public static function delete(int $id): void
    {
        global $wpdb;
        if (self::docs($id, 1) || Services::query(['client' => $id]) || $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Install::tasks() . ' WHERE client_id=%d LIMIT 1', $id)) || $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Install::renewals() . ' WHERE client_id=%d LIMIT 1', $id))) {
            throw new \RuntimeException('Ο πελάτης έχει έγγραφα, υπηρεσίες ή εργασίες. Αντί για διαγραφή, κάντε τον ανενεργό.');
        }
        $wpdb->update(Install::notes(), ['client_id' => 0], ['client_id' => $id]);
        Trash::move('client', self::find($id)['name'] ?? '', ['clients' => ['id', [$id]]]);
    }

    /** The customer with these details: same VAT number, else same name. A new one is added when there is none. */
    /** The customer that a form names: the one that was picked, or else found or created by its name. */
    public static function named(array $in): int
    {
        $c = self::find(absint($in['client_id'] ?? 0));
        $name = Plans::text($in['client'] ?? '');
        return $name === '' ? 0 : ($c && $c['name'] === $name ? $c['id'] : self::match(['name' => $name]));
    }

    public static function match(array $c): int
    {
        global $wpdb;
        $c = Packages::customer($c);
        if ($c['name'] === '') {
            return 0;
        }
        $row = $c['vat_no'] !== '' ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::clients() . ' WHERE vat_no=%s ORDER BY id LIMIT 1', $c['vat_no']), ARRAY_A) : null;
        // Two companies may share a name, but not with different VAT numbers.
        $row = $row ?: $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::clients() . " WHERE name=%s AND (vat_no='' OR %s='') ORDER BY id LIMIT 1", $c['name'], $c['vat_no']), ARRAY_A);
        if (!$row) {
            return self::write($c);
        }
        self::fill($row, $c);
        return (int) $row['id'];
    }

    /** Details that were missing are taken over; what is there stays. */
    private static function fill(array $row, array $c): void
    {
        $new = array_filter($c, static fn($v, $k) => $v !== '' && $row[$k] === '', ARRAY_FILTER_USE_BOTH);
        if ($new) {
            self::write($new, (int) $row['id']);
        }
    }

    /** Saves a document and connects it with its customer. $save returns the document or its id. */
    public static function linked(string $kind, array $in, callable $save)
    {
        global $wpdb;
        $t = self::table($kind);
        $old = $wpdb->get_row($wpdb->prepare("SELECT client_id, customer FROM $t WHERE id=%d", absint($in['id'] ?? 0)), ARRAY_A);
        $saved = $save();
        $id = is_array($saved) ? $saved['id'] : $saved;
        $c = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT data FROM $t WHERE id=%d", $id)), true)['customer'];
        $client = self::find(absint($in['client_id'] ?? 0));
        if ($client && ($client['name'] === $c['name'] || ($c['vat_no'] !== '' && $client['vat_no'] === $c['vat_no']))) {
            self::fill($client, $c);
            $to = $client['id'];
        } elseif ($old && $old['client_id'] && $old['customer'] === $c['name'] && self::find((int) $old['client_id'])) {
            $to = (int) $old['client_id']; // Also when the customer was renamed in the meantime.
        } else {
            $to = self::match($c);
        }
        $wpdb->update($t, ['client_id' => $to], ['id' => $id]);
        return $saved;
    }

    /** Customers out of the documents made before there was a list of them. */
    public static function import(): void
    {
        global $wpdb;
        foreach (array_keys(self::DOCS) as $kind) {
            $t = self::table($kind);
            foreach ($wpdb->get_results("SELECT id, data FROM $t WHERE client_id=0 ORDER BY id DESC", ARRAY_A) as $r) {
                if ($to = self::match((array) (json_decode($r['data'], true)['customer'] ?? []))) {
                    $wpdb->update($t, ['client_id' => $to], ['id' => $r['id']]);
                }
            }
        }
    }

    /** Documents of a customer, newest first. */
    public static function docs(int $id, int $limit = 100): array
    {
        global $wpdb;
        $out = [];
        foreach (self::DOCS as $kind => [$label, $date, $statuses]) {
            foreach ($wpdb->get_results($wpdb->prepare('SELECT id, number, title, status, ' . $date . ' day FROM ' . self::table($kind) . " WHERE client_id=%d ORDER BY $date DESC, id DESC LIMIT %d", $id, $limit), ARRAY_A) as $r) {
                $out[] = $r + ['view' => $kind, 'label' => $label, 'state' => $statuses[$r['status']] ?? $r['status']];
            }
        }
        usort($out, static fn($a, $b) => strcmp($b['day'], $a['day']));
        return array_slice($out, 0, $limit);
    }

    public static function query(array $f): array
    {
        global $wpdb;
        $where = '1=1';
        $args = [];
        if ($f['q'] !== '') {
            $like = '%' . $wpdb->esc_like($f['q']) . '%';
            $where = '(c.name LIKE %s OR c.vat_no LIKE %s OR c.contact LIKE %s OR c.email LIKE %s OR c.phone LIKE %s)';
            $args = [$like, $like, $like, $like, $like];
        }
        $prep = static fn(string $sql, array $a): string => $a ? $wpdb->prepare($sql, $a) : $sql;
        $from = Install::clients() . ' c';
        $stats = array_map('intval', array_column($wpdb->get_results($prep("SELECT c.status, COUNT(*) n FROM $from WHERE $where GROUP BY c.status", $args), ARRAY_A), 'n', 'status')) + ['active' => 0, 'inactive' => 0];
        if (isset(self::STATUSES[$f['status']])) {
            $where .= ' AND c.status=%s';
            $args[] = $f['status'];
        }
        $per = 30;
        $pages = max(1, (int) ceil((int) $wpdb->get_var($prep("SELECT COUNT(*) FROM $from WHERE $where", $args)) / $per));
        $page = min($pages, max(1, $f['page']));
        $sql = 'SELECT c.*, (SELECT COUNT(*) FROM ' . Install::services() . " s WHERE s.client_id=c.id AND s.status='active') services, (SELECT MIN(s.expiry_date) FROM " . Install::services() . " s WHERE s.client_id=c.id AND s.status='active') next, (SELECT COUNT(*) FROM " . Install::tasks() . " t WHERE t.client_id=c.id AND t.status IN ('todo','doing','waiting') AND (t.day IS NULL OR t.day<=%s)) tasks FROM $from WHERE $where ORDER BY c.name, c.id LIMIT %d OFFSET %d";
        $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge([wp_date('Y-m-d', time() + 30 * DAY_IN_SECONDS)], $args, [$per, ($page - 1) * $per])), ARRAY_A);
        return compact('rows', 'stats', 'page', 'pages');
    }

    /** Short list for the fields that pick a customer. */
    public static function suggest(string $q, int $limit = 8): array
    {
        global $wpdb;
        $like = '%' . $wpdb->esc_like($q) . '%';
        $rows = $wpdb->get_results($wpdb->prepare('SELECT id, ' . implode(',', self::FIELDS) . ' FROM ' . Install::clients() . " WHERE status='active' AND (name LIKE %s OR vat_no LIKE %s OR contact LIKE %s OR email LIKE %s OR phone LIKE %s) ORDER BY name LIKE %s DESC, name LIMIT %d", $like, $like, $like, $like, $like, $wpdb->esc_like($q) . '%', $limit), ARRAY_A);
        return array_map(static fn($r) => ['id' => (int) $r['id']] + $r, $rows);
    }

    /** Starting values of a task that belongs to a document. */
    public static function task(string $kind, int $id, string $number, string $title): array
    {
        global $wpdb;
        $c = self::find((int) $wpdb->get_var($wpdb->prepare('SELECT client_id FROM ' . self::table($kind) . ' WHERE id=%d', $id)));
        return ['kind' => 'task', 'title' => $kind === 'estimate' ? $title : '', 'client_id' => $c['id'] ?? 0, 'client' => $c['name'] ?? '', 'doc' => $kind . ':' . $id, 'doc_label' => self::DOCS[$kind][0] . ' ' . $number];
    }

    /** Search of the whole app: customers, documents and open work. */
    public static function lookup(string $q): array
    {
        global $wpdb;
        $out = array_map(static fn($c) => ['g' => 'Πελάτες', 't' => $c['name'], 'h' => implode(' · ', array_filter([$c['contact'], $c['phone']])), 'u' => App::url(['v' => 'client', 'id' => $c['id']])], self::suggest($q, 6));
        $like = '%' . $wpdb->esc_like($q) . '%';
        foreach ($wpdb->get_results($wpdb->prepare('SELECT s.id, s.name, s.label, s.client_id, c.name client FROM ' . Install::services() . ' s JOIN ' . Install::clients() . ' c ON c.id=s.client_id WHERE s.name LIKE %s OR s.label LIKE %s ORDER BY s.expiry_date LIMIT 5', $like, $like), ARRAY_A) as $r) {
            $out[] = ['g' => 'Υπηρεσίες', 't' => $r['label'] !== '' ? $r['name'] . ' · ' . $r['label'] : $r['name'], 'h' => $r['client'], 'u' => App::url(['v' => 'client', 'id' => $r['client_id']])];
        }
        foreach ($wpdb->get_results($wpdb->prepare('SELECT id, title, day FROM ' . Install::tasks() . " WHERE title LIKE %s AND status IN " . Tasks::OPEN . ' ORDER BY day IS NULL, day LIMIT 5', $like), ARRAY_A) as $r) {
            $out[] = ['g' => 'Εργασίες', 't' => $r['title'], 'h' => Offer::dmy((string) $r['day']), 'u' => Tasks::url((int) $r['id'])];
        }
        foreach (Notes::search($q, 5) as $r) {
            $out[] = ['g' => 'Σημειώσεις', 't' => mb_strimwidth(Notes::title($r), 0, 70, '…'), 'h' => Offer::dmy($r['day']), 'u' => Notes::url($r)];
        }
        foreach (self::DOCS as $kind => [$label, $date]) {
            foreach ($wpdb->get_results($wpdb->prepare('SELECT id, number, customer, title FROM ' . self::table($kind) . " WHERE number LIKE %s OR customer LIKE %s OR title LIKE %s ORDER BY $date DESC, id DESC LIMIT 4", $like, $like, $like), ARRAY_A) as $r) {
                $out[] = ['g' => 'Έγγραφα', 't' => $label . ' ' . $r['number'], 'h' => implode(' · ', array_filter([$r['customer'], $r['title']])), 'u' => App::url(['v' => $kind, 'id' => $r['id']])];
            }
        }
        return $out;
    }
}
