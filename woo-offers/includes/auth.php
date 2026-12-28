<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/**
 * Sign-in of the app, separate from the WordPress login:
 * honeypot + Turnstile + password, then a 6-digit code by email, then an own session cookie.
 */
final class Auth
{
    const OTP_TTL = 300;
    const OTP_TRIES = 5;
    const RESEND_WAIT = 60;
    const PENDING_TTL = 900;
    const SESSION_TTL = 43200;
    const WINDOW = 900;
    const HONEYPOT = 'contact_preference';
    const C_SESSION = 'woo_offers_session';
    const C_PENDING = 'woo_offers_otp';

    private static string $token = '';

    // ---- Storage -------------------------------------------------------------------------------

    private static function row(string $kind, string $raw): ?array
    {
        global $wpdb;
        if (!preg_match('/^[a-f0-9]{64}$/', $raw)) {
            return null;
        }
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Install::auth() . ' WHERE kind=%s AND token=%s AND expires>%d', $kind, hash('sha256', $raw), time()), ARRAY_A);
    }

    private static function insert(string $kind, string $token, int $user, int $ttl, string $data = ''): void
    {
        global $wpdb;
        $wpdb->insert(Install::auth(), ['kind' => $kind, 'token' => $token, 'user_id' => $user, 'data' => $data, 'expires' => time() + $ttl]);
    }

    private static function drop(int $id): bool
    {
        global $wpdb;
        return $wpdb->delete(Install::auth(), ['id' => $id]) === 1;
    }

    private static function cookie(string $name, string $value, int $expires): void
    {
        setcookie($name, $value, ['expires' => $expires, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN ?: '', 'secure' => is_ssl() || App::https(), 'httponly' => true, 'samesite' => 'Lax']);
    }

    private static function read(string $name): string
    {
        return is_string($_COOKIE[$name] ?? null) ? $_COOKIE[$name] : '';
    }

    // ---- Counters ------------------------------------------------------------------------------

    private static function hit(string $what, int $ttl = self::WINDOW): void { self::insert('hit', hash('sha256', $what), 0, $ttl); }

    private static function hits(string $what): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Install::auth() . " WHERE kind='hit' AND token=%s AND expires>%d", hash('sha256', $what), time()));
    }

    // ---- Step 1: password ----------------------------------------------------------------------

    public static function configured(): bool
    {
        $a = Settings::access();
        return $a['site_key'] !== '' && $a['secret_key'] !== '';
    }

    public static function allowed(\WP_User $u): bool
    {
        return (bool) array_intersect(Settings::access()['roles'], $u->roles);
    }

    private static function turnstile(string $response): bool
    {
        if ($response === '' || strlen($response) > 2048) {
            return false;
        }
        $r = wp_remote_post('https://challenges.cloudflare.com/turnstile/v0/siteverify', ['timeout' => 10, 'body' => ['secret' => Settings::access()['secret_key'], 'response' => $response]]);
        if (is_wp_error($r)) {
            return false;
        }
        $body = json_decode(wp_remote_retrieve_body($r), true);
        return ($body['success'] ?? false) === true;
    }

    /** Security plugins count failures through this action of WordPress. */
    private static function failed(string $login, $result): void
    {
        do_action('wp_login_failed', $login, is_wp_error($result) ? $result : new \WP_Error('woo_offers_refused', 'Co.In: sign-in refused.'));
    }

    /** The password once more, before a sensitive change by the signed-in person. */
    public static function confirm(string $pass): void
    {
        $user = wp_get_current_user();
        $key = 'confirm:' . $user->ID;
        if (self::hits($key) >= 5) {
            throw new \RuntimeException('Έγιναν πολλές προσπάθειες. Δοκίμασε ξανά σε 15 λεπτά.');
        }
        if (!wp_check_password($pass, $user->user_pass, $user->ID)) {
            self::hit($key);
            throw new \RuntimeException('Ο κωδικός πρόσβασης δεν είναι σωστός.');
        }
    }

    /** @return string '' on success, else a message code */
    public static function login(array $post): string
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('DELETE FROM ' . Install::auth() . ' WHERE expires<%d', time()));
        $login = mb_substr(trim((string) ($post['log'] ?? '')), 0, 200);
        $pass = (string) ($post['pwd'] ?? '');
        $ip = 'ip:' . IpAllow::network();
        // Counted per account, however its name is typed: WordPress reads "user<x>" and the email as the same user.
        $known = $login !== '' ? get_user_by('login', $login) ?: (is_email($login) ? get_user_by('email', $login) : false) : false;
        $name = 'login:' . ($known ? $known->ID : mb_strtolower(sanitize_user($login)));
        if (!self::configured()) {
            return 'setup';
        }
        if (self::hits($ip) >= 20 || self::hits($name) >= 10) {
            return 'locked';
        }
        // Honeypot: people never see this field. Bots get the same answer as a wrong password.
        if (($post[self::HONEYPOT] ?? '') !== '') {
            self::hit($ip);
            self::failed($login, null);
            return 'bad';
        }
        if (!self::turnstile((string) ($post['cf-turnstile-response'] ?? ''))) {
            self::hit($ip); // Each check is a call to Cloudflare.
            return 'human';
        }
        // Core password checks only: no WordPress session is opened here.
        $user = $login !== '' && $pass !== '' ? wp_authenticate_username_password(null, $login, $pass) : null;
        if (!$user instanceof \WP_User && is_email($login)) {
            $user = wp_authenticate_email_password(null, $login, $pass);
        }
        if (!$user instanceof \WP_User || !self::allowed($user)) {
            self::hit($ip);
            self::hit($name);
            self::failed($login, $user);
            return 'bad';
        }
        if (!IpAllow::allowed($user)) {
            return 'ip';
        }
        $raw = bin2hex(random_bytes(32));
        self::insert('pending', hash('sha256', $raw), $user->ID, self::PENDING_TTL);
        self::cookie(self::C_PENDING, $raw, 0);
        return self::send_code(self::row('pending', $raw), $user);
    }

    // ---- Step 2: code --------------------------------------------------------------------------

    public static function pending(): ?array { return self::row('pending', self::read(self::C_PENDING)); }

    private static function code_hash(array $row, string $code): string
    {
        return hash_hmac('sha256', $row['token'] . '|' . $code, wp_salt('auth'));
    }

    private static function send_code(array $row, \WP_User $user): string
    {
        global $wpdb;
        if (self::hits('sent:' . $user->ID) >= 10) {
            return 'locked';
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $wpdb->update(Install::auth(), ['data' => self::code_hash($row, $code), 'attempts' => 0, 'sent_at' => time(), 'code_expires' => time() + self::OTP_TTL], ['id' => $row['id']]);
        self::hit('sent:' . $user->ID, HOUR_IN_SECONDS);
        $company = Settings::get('company');
        $body = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;padding:28px;border:1px solid #e5e9f0;border-radius:16px;color:#172033">'
            . '<h2 style="margin:0 0 10px">Κωδικός σύνδεσης</h2><p>Ο κωδικός σου για το Co.In της «' . esc_html($company) . '» είναι:</p>'
            . '<div style="font-size:34px;font-weight:700;letter-spacing:9px;margin:22px 0;color:#1d4ed8">' . $code . '</div>'
            . '<p>Ισχύει για 5 λεπτά και χρησιμοποιείται μία φορά.</p>'
            . '<p style="color:#667085;font-size:13px">Αν δεν προσπάθησες εσύ να συνδεθείς, κάποιος γνωρίζει τον κωδικό πρόσβασής σου: άλλαξέ τον.</p></div>';
        return wp_mail($user->user_email, 'Κωδικός σύνδεσης – ' . $company, $body, ['Content-Type: text/html; charset=UTF-8']) ? '' : 'mail';
    }

    public static function resend(): string
    {
        $row = self::pending();
        $user = $row ? get_userdata((int) $row['user_id']) : null;
        if (!$user) {
            return 'expired';
        }
        return time() - (int) $row['sent_at'] < self::RESEND_WAIT ? 'wait' : self::send_code($row, $user);
    }

    public static function verify(string $code): string
    {
        global $wpdb;
        $row = self::pending();
        if (!$row) {
            return 'expired';
        }
        $uid = (int) $row['user_id'];
        if (self::hits('otp:' . $uid) >= 15) {
            return 'locked';
        }
        // The attempt is counted before the comparison and in one statement, so parallel guesses cannot slip through.
        $counted = $wpdb->query($wpdb->prepare('UPDATE ' . Install::auth() . " SET attempts=attempts+1 WHERE id=%d AND attempts<%d AND code_expires>%d AND data<>''", $row['id'], self::OTP_TRIES, time()));
        if (!$counted) {
            return 'code_expired';
        }
        if (!preg_match('/^\d{6}$/', $code) || !hash_equals($row['data'], self::code_hash($row, $code))) {
            self::hit('otp:' . $uid);
            return 'code';
        }
        $user = get_userdata($uid);
        if (!self::drop((int) $row['id']) || !$user || !self::allowed($user)) {
            return 'expired';
        }
        $raw = bin2hex(random_bytes(32));
        self::insert('session', hash('sha256', $raw), $uid, self::SESSION_TTL, self::fingerprint($user));
        self::cookie(self::C_SESSION, $raw, time() + self::SESSION_TTL);
        self::cookie(self::C_PENDING, '', 1);
        Log::add('login', 'Σύνδεση στην εφαρμογή', 1, $uid);
        return '';
    }

    public static function cancel(): void
    {
        if ($row = self::pending()) {
            self::drop((int) $row['id']);
        }
        self::cookie(self::C_PENDING, '', 1);
    }

    // ---- Session -------------------------------------------------------------------------------

    /** Changing the password signs the user out everywhere. */
    private static function fingerprint(\WP_User $u): string { return hash_hmac('sha256', $u->user_pass, wp_salt('auth')); }

    public static function user(): ?\WP_User
    {
        $raw = self::read(self::C_SESSION);
        $row = self::row('session', $raw);
        $user = $row ? get_userdata((int) $row['user_id']) : null;
        if (!$user || !self::allowed($user) || !hash_equals($row['data'], self::fingerprint($user))) {
            return null;
        }
        self::$token = $raw;
        return $user;
    }

    public static function csrf(): string { return hash_hmac('sha256', 'csrf', self::$token); }

    public static function check_csrf(string $given): bool { return self::$token !== '' && hash_equals(self::csrf(), $given); }

    /** "Log out everywhere" of the WordPress profile closes the app too. */
    public static function end_all(): void
    {
        global $wpdb;
        $id = absint($_POST['user_id'] ?? 0);
        if ($id && current_user_can('edit_user', $id) && wp_verify_nonce(is_string($_POST['nonce'] ?? null) ? sanitize_key($_POST['nonce']) : '', 'update-user_' . $id)) {
            $wpdb->query($wpdb->prepare('DELETE FROM ' . Install::auth() . " WHERE user_id=%d AND kind IN ('session','pending')", $id));
        }
    }

    public static function logout(): void
    {
        if ($row = self::row('session', self::read(self::C_SESSION))) {
            self::drop((int) $row['id']);
        }
        self::cookie(self::C_SESSION, '', 1);
    }
}
