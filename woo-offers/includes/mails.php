<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Every message that went to a customer, as it was sent. Attachments are kept by name; the document itself is in the app. */
final class Mails
{
    const KEEP_DAYS = 730;
    const PER_PAGE = 50;
    const KINDS = ['renewal' => 'Υπενθύμιση ανανέωσης', 'offer' => 'Προσφορά', 'estimate' => 'Αίτημα', 'package' => 'Πακέτο', 'contract' => 'Αναφορά συντήρησης', 'other' => 'Άλλο'];
    const STATUSES = ['sent' => 'Στάλθηκε', 'failed' => 'Απέτυχε'];

    /** $about: kind, doc (id of the document), client */
    public static function add(array $about, array $to, array $bcc, string $subject, string $html, array $files, string $error): void
    {
        global $wpdb;
        $kind = isset(self::KINDS[$about['kind'] ?? '']) ? $about['kind'] : 'other';
        $doc = (int) ($about['doc'] ?? 0);
        $client = (int) ($about['client'] ?? 0);
        $tables = ['offer' => 'offers', 'estimate' => 'estimates', 'package' => 'packages', 'contract' => 'contracts'];
        if (!$client && $doc && isset($tables[$kind])) {
            $client = (int) $wpdb->get_var($wpdb->prepare('SELECT client_id FROM ' . Install::{$tables[$kind]}() . ' WHERE id=%d', $doc));
        }
        $wpdb->insert(Install::mails(), ['ts' => time(), 'user_id' => get_current_user_id(), 'client_id' => $client, 'kind' => $kind, 'doc_id' => $doc, 'recipients' => mb_substr(implode(', ', $to), 0, 1000), 'bcc' => mb_substr(implode(', ', $bcc), 0, 500),
            'subject' => mb_substr($subject, 0, 255), 'body' => $html, 'files' => mb_substr(implode(', ', $files), 0, 500), 'status' => $error === '' ? 'sent' : 'failed', 'error' => mb_substr($error, 0, 500)]);
    }

    public static function find(int $id): array
    {
        global $wpdb;
        $m = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::mails() . ' WHERE id=%d', $id), ARRAY_A);
        if (!$m) {
            throw new \RuntimeException('Το μήνυμα δεν υπάρχει πλέον.');
        }
        return $m;
    }

    /** Filters: q, kind, status, client, page. */
    public static function query(array $f): array
    {
        global $wpdb;
        $where = '1=1';
        $args = [];
        foreach (['kind' => self::KINDS, 'status' => self::STATUSES] as $k => $known) {
            if (isset($known[$f[$k] ?? ''])) {
                $where .= " AND m.$k=%s";
                $args[] = $f[$k];
            }
        }
        if (!empty($f['client'])) {
            $where .= ' AND m.client_id=%d';
            $args[] = $f['client'];
        }
        if (($f['q'] ?? '') !== '') {
            $where .= ' AND (m.subject LIKE %s OR m.recipients LIKE %s OR c.name LIKE %s)';
            $like = '%' . $wpdb->esc_like($f['q']) . '%';
            array_push($args, $like, $like, $like);
        }
        $from = 'FROM ' . Install::mails() . ' m LEFT JOIN ' . Install::clients() . " c ON c.id=m.client_id WHERE $where";
        $total = (int) $wpdb->get_var($args ? $wpdb->prepare("SELECT COUNT(*) $from", $args) : "SELECT COUNT(*) $from");
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) ($f['page'] ?? 1)));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT m.id, m.ts, m.user_id, m.client_id, m.kind, m.doc_id, m.recipients, m.subject, m.files, m.status, m.error, c.name client $from ORDER BY m.id DESC LIMIT %d OFFSET %d", array_merge($args, [self::PER_PAGE, ($page - 1) * self::PER_PAGE])), ARRAY_A);
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** What the window of a message shows. */
    public static function show(int $id): array
    {
        $m = self::find($id);
        $facts = ['Προς' => $m['recipients'], 'Κρυφό αντίγραφο' => $m['bcc'], 'Πότε' => wp_date('d/m/Y H:i', (int) $m['ts']), 'Από' => (int) $m['user_id'] ? Team::get((int) $m['user_id'])['name'] : 'Αυτόματα', 'Συνημμένα' => $m['files'], 'Σφάλμα' => $m['error']];
        return ['id' => (int) $m['id'], 'subject' => $m['subject'], 'html' => $m['body'], 'to' => $m['recipients'], 'facts' => array_filter($facts, 'strlen'), 'again' => $m['files'] === ''];
    }

    /** Sends the same text again, to the same or to other addresses. */
    public static function again(int $id, array $to): void
    {
        $m = self::find($id);
        if ($m['files'] !== '') {
            throw new \RuntimeException('Το μήνυμα είχε συνημμένο. Στείλε το ξανά από το έγγραφο.');
        }
        Mailer::send($to, $m['subject'], '', ['raw' => $m['body'], 'about' => ['kind' => $m['kind'], 'doc' => $m['doc_id'], 'client' => $m['client_id']]]);
    }

    public static function clean(): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('DELETE FROM ' . Install::mails() . ' WHERE ts<%d', time() - self::KEEP_DAYS * DAY_IN_SECONDS));
    }
}
