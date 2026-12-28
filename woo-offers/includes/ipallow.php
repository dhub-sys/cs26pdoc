<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/**
 * Entry only from set IP addresses. The list is edited in the app and in wp-admin, which is never limited:
 * whoever is locked out empties it there.
 */
final class IpAllow
{
    const OPTION = 'woo_offers_ips';
    const SCOPES = ['all' => 'Για όλους', 'operators' => 'Μόνο για τους χειριστές'];

    /** @return array{list:string,scope:string} */
    public static function settings(): array
    {
        $s = (array) get_option(self::OPTION, []);
        return ['list' => is_string($s['list'] ?? null) ? $s['list'] : '', 'scope' => ($s['scope'] ?? '') === 'operators' ? 'operators' : 'all'];
    }

    /** Networks of Cloudflare (cloudflare.com/ips). Only these are believed about who the visitor is. */
    const CLOUDFLARE = "173.245.48.0/20\n103.21.244.0/22\n103.22.200.0/22\n103.31.4.0/22\n141.101.64.0/18\n108.162.192.0/18\n190.93.240.0/20\n188.114.96.0/20\n197.234.240.0/22\n198.41.128.0/17\n162.158.0.0/15\n104.16.0.0/13\n104.24.0.0/14\n172.64.0.0/13\n131.0.72.0/22\n2400:cb00::/32\n2606:4700::/32\n2803:f800::/32\n2405:b500::/32\n2405:8100::/32\n2a06:98c0::/29\n2c0f:f248::/32";

    public static function ip(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (Settings::access()['cloudflare'] && self::match($ip, self::CLOUDFLARE)) {
            $real = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
            $ip = self::binary($real) !== null ? $real : $ip;
        }
        // For any other proxy that does not restore the visitor address.
        return (string) apply_filters('woo_offers_client_ip', $ip);
    }

    /** What one visitor holds: an IPv4 address, or a whole /64 in IPv6. */
    public static function network(): string
    {
        $bin = self::binary(self::ip());
        return $bin !== null && strlen($bin) === 16 ? bin2hex(substr($bin, 0, 8)) . '/64' : ($bin === null ? '' : (string) inet_ntop($bin));
    }

    /** Requests come through Cloudflare and the setting for it is off. */
    public static function cloudflare_off(): bool
    {
        return !Settings::access()['cloudflare'] && isset($_SERVER['HTTP_CF_CONNECTING_IP']) && self::match((string) ($_SERVER['REMOTE_ADDR'] ?? ''), self::CLOUDFLARE);
    }

    /** One address or range on each line; what follows # is a comment. */
    private static function lines(string $list): array
    {
        return array_values(array_unique(array_filter(array_map(static fn($l) => trim((string) preg_replace('/#.*$/s', '', $l)), preg_split('/\R/', $list) ?: []), 'strlen')));
    }

    /** @return array{0:string,1:int}|null Binary address and length of the prefix. */
    private static function parse(string $rule): ?array
    {
        [$net, $bits] = array_pad(explode('/', $rule, 2), 2, null);
        $bin = self::binary($net);
        if ($bin === null || ($bits !== null && !preg_match('/^\d{1,3}$/', $bits))) {
            return null;
        }
        $max = strlen($bin) * 8;
        $bits = $bits === null ? $max : (int) $bits;
        return $bits >= 1 && $bits <= $max ? [$bin, $bits] : null;
    }

    /** An IPv4 address that arrives as ::ffff:1.2.3.4 counts as IPv4. */
    private static function binary(string $ip): ?string
    {
        $bin = filter_var($ip, FILTER_VALIDATE_IP) ? (string) inet_pton($ip) : '';
        $bin = strlen($bin) === 16 && strncmp($bin, str_repeat("\0", 10) . "\xff\xff", 12) === 0 ? substr($bin, 12) : $bin;
        return $bin === '' ? null : $bin;
    }

    public static function match(string $ip, string $list): bool
    {
        $bin = self::binary($ip);
        foreach ($bin === null ? [] : self::lines($list) as $line) {
            $rule = self::parse($line);
            if (!$rule || strlen($rule[0]) !== strlen($bin)) {
                continue;
            }
            [$net, $bits] = $rule;
            $full = intdiv($bits, 8);
            $mask = 0xff << (8 - $bits % 8) & 0xff;
            if (strncmp($bin, $net, $full) === 0 && ($bits % 8 === 0 || (ord($bin[$full]) & $mask) === (ord($net[$full]) & $mask))) {
                return true;
            }
        }
        return false;
    }

    /** Whether this address may use the app; without a user, whether it may see the sign-in page. */
    public static function allowed(?\WP_User $user): bool
    {
        $s = self::settings();
        if (!self::lines($s['list']) || ($s['scope'] === 'operators' && (!$user || user_can($user, 'manage_woocommerce')))) {
            return true;
        }
        return self::match(self::ip(), $s['list']);
    }

    /** Checks what was typed. In the app a list that locks out the one who saves it is refused. */
    public static function clean(array $in, bool $keep_in = false): array
    {
        $list = trim(mb_substr(sanitize_textarea_field(is_string($in['list'] ?? null) ? $in['list'] : ''), 0, 4000));
        $s = ['list' => $list, 'scope' => ($in['scope'] ?? '') === 'operators' ? 'operators' : 'all'];
        $bad = array_filter(self::lines($list), static fn($l) => !self::parse($l));
        if ($bad) {
            throw new \RuntimeException('Δεν είναι διεύθυνση ή περιοχή IP: ' . implode(', ', array_slice($bad, 0, 5)));
        }
        if ($keep_in && $s['scope'] === 'all' && self::lines($list) && !self::match(self::ip(), $list)) {
            throw new \RuntimeException('Η λίστα IP δεν περιέχει τη δική σου διεύθυνση (' . self::ip() . ') και θα έμενες έξω. Πρόσθεσέ την και αποθήκευσε ξανά.');
        }
        return $s;
    }

    /** The site seems to be behind a proxy, so that all visitors may arrive with one address. */
    public static function proxied(): bool
    {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP'] as $h) {
            $first = trim(explode(',', (string) ($_SERVER[$h] ?? ''))[0]);
            if ($first !== '' && self::binary($first) !== self::binary(self::ip())) {
                return true;
            }
        }
        return false;
    }

    const PROXY_NOTE = 'Το site φαίνεται να είναι πίσω από proxy ή CDN (π.χ. Cloudflare). Ίσως όλοι οι επισκέπτες να έρχονται με την ίδια IP, οπότε η λίστα δεν θα τους ξεχωρίζει. Έλεγξε ότι η διεύθυνση που φαίνεται εδώ είναι όντως η δική σου πριν τη χρησιμοποιήσεις. Για το Cloudflare υπάρχει επιλογή στο wp-admin → Co.In.';
}
