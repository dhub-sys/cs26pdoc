<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Settings that an intruder would go for: they need the password again, and the administrators hear about every change. */
final class Guard
{
    const KEYS = ['banks' => 'Τραπεζικοί λογαριασμοί', 'mail_from' => 'Email αποστολέα', 'mail_bcc' => 'Κρυφό αντίγραφο email', 'mail_limit' => 'Όριο αποστολών'];

    /** @return array<string, array{0:string,1:string}> name => [before, after] */
    public static function changes(array $old, array $new): array
    {
        $show = static fn($v): string => is_array($v) ? implode("\n", array_map(static fn($b) => implode(' · ', array_filter([$b['name'] ?? '', $b['iban'] ?? '', $b['beneficiary'] ?? ''], 'strlen')), $v)) : (string) $v;
        $out = [];
        foreach (self::KEYS as $k => $label) {
            if ($show($old[$k]) !== $show($new[$k])) {
                $out[$label] = [$show($old[$k]), $show($new[$k])];
            }
        }
        return $out;
    }

    public static function ips(array $old, array $new): array
    {
        $show = static fn(array $s): string => $s['list'] === '' ? '' : $s['list'] . "\n(" . IpAllow::SCOPES[$s['scope']] . ')';
        return $show($old) === $show($new) ? [] : ['Λίστα επιτρεπόμενων IP' => [$show($old), $show($new)]];
    }

    /** Administrators of the site, whoever made the change. */
    private static function administrators(): array
    {
        $to = array_merge([(string) get_option('admin_email')], array_column(get_users(['role' => 'administrator', 'number' => 20]), 'user_email'));
        return array_values(array_unique(array_filter(array_map('strtolower', $to), 'is_email')));
    }

    /** Writes the changes to the log and to the administrators. A mail that fails must not undo what was saved. */
    public static function tell(array $changes): void
    {
        if (!$changes) {
            return;
        }
        $who = wp_get_current_user();
        Log::add('settings', 'Άλλαξαν: ' . implode(', ', array_keys($changes)));
        $text = 'Ο χρήστης ' . $who->display_name . ' (' . $who->user_login . ') άλλαξε ευαίσθητες ρυθμίσεις του Co.In στις ' . wp_date('d/m/Y H:i') . ' από τη διεύθυνση ' . IpAllow::ip() . ".\n";
        foreach ($changes as $label => [$before, $after]) {
            $text .= "\n" . $label . "\nΠριν:\n" . ($before !== '' ? $before : '(κενό)') . "\nΤώρα:\n" . ($after !== '' ? $after : '(κενό)') . "\n";
        }
        $text .= "\nΑν δεν το περιμένατε, αλλάξτε τον κωδικό αυτού του χρήστη και διορθώστε τις ρυθμίσεις. Η αλλαγή κωδικού κλείνει και τις ανοιχτές συνδέσεις του.";
        try {
            Mailer::send(self::administrators(), 'Αλλαγή ρυθμίσεων ασφαλείας – ' . Settings::get('company'), $text, ['staff' => true]);
        } catch (\Throwable $e) {
            error_log('Co.In (alert): ' . $e->getMessage());
        }
    }
}
