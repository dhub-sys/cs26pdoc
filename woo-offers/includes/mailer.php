<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Outgoing email. Messages to customers carry the sender of the settings; those to operators the one of WordPress. */
final class Mailer
{
    /** Up to five addresses, separated by commas. */
    public static function addresses($list): array
    {
        $to = array_values(array_filter(array_map('sanitize_email', array_slice(explode(',', is_string($list) ? $list : ''), 0, 5))));
        if (!$to) {
            throw new \RuntimeException('Συμπληρώστε έγκυρο email παραλήπτη.');
        }
        return $to;
    }

    /** The message as the customer sees it: the text, and after it a part made by the plugin. */
    public static function body(string $text, string $html): string { return '<div style="font-family:Arial,sans-serif;font-size:15px;line-height:1.6;color:#172033">' . nl2br(esc_html($text)) . $html . '</div>'; }

    /** Writes the message to the log first, so that messages sent at the same moment cannot pass the limit together. */
    private static function count(array $to, string $subject): int
    {
        $entry = Log::add('mail', implode(', ', $to) . ' · ' . $subject, count($to));
        $user = get_current_user_id();
        $limit = (int) Settings::get('mail_limit');
        if ($user && $limit && Log::mails($user) > $limit) {
            Log::drop($entry);
            throw new \RuntimeException('Έφτασες το όριο των ' . $limit . ' παραληπτών σε 24 ώρες. Ο διαχειριστής το αλλάζει στις Ρυθμίσεις → Email.');
        }
        return $entry;
    }

    /** $o: files (name => content), html (after the text), raw (whole message, in place of the text), staff (message to an operator), about (for the history: kind, doc, client). */
    public static function send(array $to, string $subject, string $text, array $o = []): void
    {
        $dir = '';
        $files = [];
        $mailer = null;
        $entry = empty($o['staff']) ? self::count($to, $subject) : 0;
        $ok = false;
        $error = '';
        $body = '';
        $bcc = empty($o['staff']) ? array_values(array_diff(array_filter(array_map('trim', explode(',', (string) Settings::get('mail_bcc')))), $to)) : [];
        $note = static function ($e) use (&$error): void {
            $error = $e instanceof \WP_Error ? $e->get_error_message() : '';
        };
        [$from, $name] = empty($o['staff']) ? Settings::sender() : ['', ''];
        $as_from = static fn() => $from;
        $as_name = static fn() => $name;
        // Bounces, and with them the SPF check, belong to the domain of the sender. A mail server set by an SMTP plugin decides for itself.
        $envelope = static function ($m) use ($from, &$mailer): void {
            if (in_array($m->Mailer, ['mail', 'sendmail'], true) && $m->Sender === '') {
                $m->Sender = $from;
                $mailer = $m;
            }
        };
        try {
            if (!empty($o['files'])) {
                // An own random folder keeps a readable attachment name with every mailer plugin.
                $dir = trailingslashit(get_temp_dir()) . 'wo-' . bin2hex(random_bytes(12));
                if (!mkdir($dir, 0700)) {
                    throw new \RuntimeException('Δεν ήταν δυνατή η δημιουργία του συνημμένου.');
                }
                foreach ($o['files'] as $file => $content) {
                    file_put_contents($files[] = $dir . '/' . $file, $content);
                }
            }
            $headers = ['Content-Type: text/html; charset=UTF-8'];
            if (empty($o['staff']) && $reply = is_email($from) ?: is_email(Settings::get('email'))) {
                $headers[] = 'Reply-To: ' . $reply;
            }
            if ($bcc) {
                $headers[] = 'Bcc: ' . implode(', ', $bcc);
            }
            // Last in line, so that the chosen sender also wins over the default one of a mailer plugin; for this message only.
            if ($from !== '') {
                add_filter('wp_mail_from', $as_from, PHP_INT_MAX);
                add_filter('wp_mail_from_name', $as_name, PHP_INT_MAX);
                add_action('phpmailer_init', $envelope, PHP_INT_MAX);
            }
            $body = $o['raw'] ?? self::body($text, $o['html'] ?? '');
            add_action('wp_mail_failed', $note);
            $ok = wp_mail($to, $subject, $body, $headers, $files);
        } finally {
            remove_action('wp_mail_failed', $note);
            remove_filter('wp_mail_from', $as_from, PHP_INT_MAX);
            remove_filter('wp_mail_from_name', $as_name, PHP_INT_MAX);
            remove_action('phpmailer_init', $envelope, PHP_INT_MAX);
            if ($mailer) {
                $mailer->Sender = ''; // WordPress keeps the same mailer for the next email.
            }
            array_map('unlink', array_filter($files, 'is_file'));
            if ($dir !== '' && is_dir($dir)) {
                rmdir($dir);
            }
            if ($entry && !$ok) {
                Log::drop($entry);
            }
            if ($body !== '' && empty($o['staff'])) {
                Mails::add($o['about'] ?? [], $to, $bcc, $subject, $body, array_keys($o['files'] ?? []), $ok ? '' : ($error ?: 'Ο διακομιστής email δεν δέχτηκε το μήνυμα.'));
            }
        }
        if (!$ok) {
            throw new \RuntimeException('Το email δεν στάλθηκε. Ελέγξτε τις ρυθμίσεις email του site.');
        }
    }
}
