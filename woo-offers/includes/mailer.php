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

    const FONT = 'font-family:Arial,Helvetica,sans-serif;';

    /**
     * The message as the customer sees it: logo, colour and details of the business around the text, and after the text a part made by the plugin.
     * $band: [text, colour] of a strip under the logo. Tables and inline styles, because Outlook and Gmail ignore the rest.
     */
    public static function body(string $text, string $html, array $band = []): string
    {
        $s = Settings::all();
        $e = 'esc_html';
        $logo = Settings::mail_logo();
        $head = $logo
            ? '<img src="' . esc_url($logo[0]) . '" alt="' . esc_attr($s['company']) . '" width="' . $logo[1] . '" height="' . $logo[2] . '" style="display:block;border:0;width:' . $logo[1] . 'px;height:' . $logo[2] . 'px;font-size:18px;font-weight:bold;color:#172033">'
            : '<span style="font-size:20px;font-weight:bold;color:#172033">' . $e($s['company']) . '</span>';
        $line = static fn(array $parts): string => implode(' &nbsp;·&nbsp; ', array_map($e, array_filter(array_map('trim', $parts), 'strlen')));
        $foot = implode('<br>', array_filter(['<b style="color:#344054">' . $e($s['company']) . '</b>', $line([preg_replace('/\s*\R\s*/u', ', ', $s['address'])]), $line([$s['phone'], $s['email'], $s['website']])], 'strlen'));
        $cell = static fn(string $style, string $in, string $class = ''): string => '<tr><td' . ($class ? ' class="' . $class . '"' : '') . ' style="' . self::FONT . $style . '">' . $in . '</td></tr>';
        return '<!DOCTYPE html><html lang="el"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light">'
            . '<style>@media only screen and (max-width:520px){.co-out{padding:10px 6px!important}.co-in{padding:20px 16px!important}.co-bank td.co-b{display:block!important;width:auto!important;border-top:0!important;padding:1px 12px!important}.co-bank td.co-first{border-top:1px solid #eef0f4!important;padding-top:9px!important}.co-bank td.co-last{padding-bottom:9px!important}}</style></head>'
            . '<body style="margin:0;padding:0;background:#f1f3f7"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#f1f3f7" style="background:#f1f3f7"><tr><td class="co-out" align="center" style="padding:26px 12px">'
            . '<!--[if mso]><table role="presentation" width="640" cellpadding="0" cellspacing="0"><tr><td><![endif]-->'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#ffffff" style="max-width:640px;background:#ffffff;border-radius:12px;overflow:hidden;text-align:left">'
            . $cell('padding:20px 26px;border-bottom:4px solid ' . $s['accent'], $head)
            . ($band ? $cell('padding:10px 26px;background:' . Pdf::tint($band[1], .1) . ';color:' . $band[1] . ';font-size:14px;font-weight:bold', $e($band[0])) : '')
            . $cell('padding:26px;font-size:15px;line-height:23px;color:#1f2937', self::rich($text) . $html, 'co-in')
            . $cell('padding:18px 26px;background:#f8f9fb;border-top:1px solid #e5e7eb;font-size:12px;line-height:19px;color:#667085', $foot)
            . '</table><!--[if mso]></td></tr></table><![endif]--></td></tr></table></body></html>';
    }

    /** Plain text as paragraphs. Lines that start with • become a list, **words** bold. */
    private static function rich(string $text): string
    {
        $out = '';
        foreach (preg_split('/\n\s*\n/', trim(str_replace("\r", '', $text))) as $block) {
            // Runs of list lines and of plain lines, in the order they were written.
            $runs = [];
            foreach (explode("\n", $block) as $l) {
                $l = preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', esc_html($l));
                $item = (bool) preg_match('/^\s*•\s*(.+)$/u', $l, $m);
                if (!$runs || end($runs)[0] !== $item) {
                    $runs[] = [$item, []];
                }
                // "name: state": the name stands out.
                $runs[array_key_last($runs)][1][] = $item ? '<li style="margin:0 0 6px">' . preg_replace('/^([^<]+): /u', '<b>$1</b>: ', $m[1]) . '</li>' : $l;
            }
            foreach ($runs as [$item, $lines]) {
                $out .= $item ? '<ul style="margin:0 0 16px;padding-left:20px">' . implode('', $lines) . '</ul>' : '<p style="margin:0 0 16px">' . implode('<br>', $lines) . '</p>';
            }
        }
        return $out;
    }

    /** A table with a title in the colour of the business. $rows: ready cells. */
    public static function card(string $title, string $right, int $cols, string $rows, string $class = ''): string
    {
        $s = Settings::all();
        $th = self::FONT . 'padding:9px 12px;background:' . $s['accent'] . ';color:' . $s['on_accent'] . ';font-size:13px;font-weight:bold;text-align:';
        return '<table' . ($class ? ' class="' . $class . '"' : '') . ' width="100%" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:separate;border-spacing:0;margin:20px 0 0;border:1px solid #e4e7ec;border-radius:8px;overflow:hidden"><tr><td colspan="' . ($right !== '' ? $cols - 1 : $cols) . '" style="' . $th . 'left">' . esc_html($title) . '</td>'
            . ($right !== '' ? '<td style="' . $th . 'right;white-space:nowrap">' . esc_html($right) . '</td>' : '') . '</tr>' . $rows . '</table>';
    }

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

    /** $o: files (name => content), html (after the text), band (strip under the logo), raw (whole message, in place of the text), staff (message to an operator), about (for the history: kind, doc, client). */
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
            $body = $o['raw'] ?? self::body($text, $o['html'] ?? '', $o['band'] ?? []);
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
