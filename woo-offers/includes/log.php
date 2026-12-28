<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Who did what in the app: sign-ins, saved and deleted documents, messages to customers, sensitive settings. */
final class Log
{
    const KEEP_DAYS = 365;
    const PER_PAGE = 50;
    const ACTIONS = ['login' => 'Σύνδεση', 'save' => 'Αποθήκευση', 'mail' => 'Email σε πελάτη', 'delete' => 'Διαγραφή', 'restore' => 'Επαναφορά', 'purge' => 'Οριστική διαγραφή', 'settings' => 'Ρυθμίσεις', 'undo' => 'Αναίρεση πληρωμής'];

    /** What a saved form is called: action of the router => name. */
    const SAVES = ['save' => 'Προσφορά', 'duplicate' => 'Αντίγραφο προσφοράς', 'package_save' => 'Πακέτο', 'estimate_save' => 'Αίτημα', 'contract_save' => 'Συμβόλαιο', 'plan_save' => 'Πλάνο', 'client_save' => 'Πελάτης', 'service_save' => 'Υπηρεσία πελάτη', 'service_pay' => 'Πληρωμή υπηρεσίας', 'item_save' => 'Υπηρεσία καταλόγου'];

    public static function add(string $action, string $label, int $n = 1, ?int $user = null): int
    {
        global $wpdb;
        $wpdb->insert(Install::log(), ['user_id' => $user ?? get_current_user_id(), 'ip' => wp_doing_cron() ? '' : mb_substr(IpAllow::ip(), 0, 45), 'action' => $action, 'label' => mb_substr($label, 0, 500), 'n' => $n, 'ts' => time()]);
        return (int) $wpdb->insert_id;
    }

    public static function drop(int $id): void
    {
        global $wpdb;
        $wpdb->delete(Install::log(), ['id' => $id]);
    }

    /** A form that was saved. */
    public static function saved(string $action, array $in): void
    {
        $text = static fn($v): string => is_string($v) ? sanitize_text_field($v) : '';
        $about = array_filter([$text($in['number'] ?? ''), $text($in['name'] ?? '') ?: $text($in['title'] ?? '') ?: $text($in['label'] ?? ''), $text($in['customer']['name'] ?? '')], 'strlen');
        if (!$about && $id = absint($in['id'] ?? 0)) {
            $about = ['#' . $id];
        }
        self::add('save', self::SAVES[$action] . ($about ? ': ' . implode(' · ', $about) : ''));
    }

    /** Addresses this person wrote to in the last 24 hours. */
    public static function mails(int $user): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT SUM(n) FROM ' . Install::log() . " WHERE user_id=%d AND action='mail' AND ts>%d", $user, time() - DAY_IN_SECONDS));
    }

    public static function query(array $f): array
    {
        global $wpdb;
        $where = '1=1';
        $args = [];
        if (isset(self::ACTIONS[$f['action']])) {
            $where .= ' AND action=%s';
            $args[] = $f['action'];
        }
        if ($f['user']) {
            $where .= ' AND user_id=%d';
            $args[] = $f['user'];
        }
        if ($f['q'] !== '') {
            $where .= ' AND (label LIKE %s OR ip LIKE %s)';
            $like = '%' . $wpdb->esc_like($f['q']) . '%';
            array_push($args, $like, $like);
        }
        $from = 'FROM ' . Install::log() . " WHERE $where";
        $total = (int) $wpdb->get_var($args ? $wpdb->prepare("SELECT COUNT(*) $from", $args) : "SELECT COUNT(*) $from");
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, $f['page']));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * $from ORDER BY id DESC LIMIT %d OFFSET %d", array_merge($args, [self::PER_PAGE, ($page - 1) * self::PER_PAGE])), ARRAY_A);
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function clean(): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('DELETE FROM ' . Install::log() . ' WHERE ts<%d', time() - self::KEEP_DAYS * DAY_IN_SECONDS));
    }
}
