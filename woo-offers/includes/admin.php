<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** wp-admin screen: the way into the app, and only what controls access to it. */
final class Admin
{
    const PAGE = 'woo-offers';
    /** The C of the name around a coin. */
    const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M16.76 16.09A9.1 9.1 0 1 1 16.76 3.91A1.55 1.55 0 0 1 14.46 5.99A6.0 6.0 0 1 0 14.46 14.01A1.55 1.55 0 0 1 16.76 16.09Z"/><circle fill="black" cx="10" cy="10" r="2.9"/></svg>';

    private static function admin(): bool { return current_user_can('manage_options'); }

    public static function menu(): void
    {
        // Managers of the shop get the way in; the access settings are for administrators.
        $hook = add_menu_page('Co.In', 'Co.In', self::admin() ? 'manage_options' : 'manage_woocommerce', self::PAGE, [self::class, 'page'], 'data:image/svg+xml;base64,' . base64_encode(str_replace('black', '#a7aaad', self::ICON)), 56);
        add_action('admin_enqueue_scripts', static function (string $now) use ($hook): void {
            if ($now === $hook) {
                wp_enqueue_style('co-in-admin', plugins_url('assets/admin.css', WOO_OFFERS_FILE), [], VERSION);
            }
        });
    }

    public static function links(array $links): array
    {
        array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=' . self::PAGE)) . '">Ρυθμίσεις</a>');
        return $links;
    }

    public static function init(): void
    {
        Install::maybe();
        register_setting('woo_offers_access', 'woo_offers_access', ['type' => 'array', 'sanitize_callback' => [self::class, 'sanitize']]);
        register_setting('woo_offers_access', IpAllow::OPTION, ['type' => 'array', 'sanitize_callback' => [self::class, 'sanitize_ips']]);
        $none = ['list' => '', 'scope' => 'all'];
        add_action('update_option_' . IpAllow::OPTION, static fn($old, $new) => Guard::tell(Guard::ips((array) $old + $none, $new)), 10, 2);
        add_action('add_option_' . IpAllow::OPTION, static fn($name, $new) => Guard::tell(Guard::ips($none, $new)), 10, 2);
    }

    /** Not limited to the address of the one who saves: this page opens from everywhere. */
    public static function sanitize_ips($in): array
    {
        try {
            return IpAllow::clean((array) $in);
        } catch (\RuntimeException $e) {
            add_settings_error('woo_offers_access', 'ips', 'Η λίστα IP δεν άλλαξε. ' . $e->getMessage());
            return IpAllow::settings();
        }
    }

    public static function sanitize($in): array
    {
        $in = (array) $in;
        $old = Settings::access();
        $slug = sanitize_title((string) ($in['slug'] ?? '')) ?: 'offers-dashboard';
        if ($slug !== $old['slug'] && (get_page_by_path($slug) || in_array($slug, ['wp-admin', 'wp-content', 'wp-includes', 'wp-json'], true))) {
            add_settings_error('woo_offers_access', 'slug', 'Η διεύθυνση «' . $slug . '» χρησιμοποιείται ήδη από σελίδα του site.');
            $slug = $old['slug'];
        }
        $secret = trim(sanitize_text_field((string) ($in['secret_key'] ?? '')));
        return ['slug' => $slug, 'site_key' => trim(sanitize_text_field((string) ($in['site_key'] ?? ''))), 'secret_key' => $secret !== '' ? $secret : $old['secret_key'],
            'roles' => array_values(array_intersect(array_keys(wp_roles()->roles), (array) ($in['roles'] ?? []))),
            'cloudflare' => empty($in['cloudflare']) ? 0 : 1, 'wipe' => empty($in['wipe']) ? 0 : 1];
    }

    /** What to know at a glance: [title, text, good]. */
    public static function overview(): array
    {
        $ips = IpAllow::settings();
        $ran = (int) get_option('woo_offers_ran');
        $fresh = $ran > time() - 2 * HOUR_IN_SECONDS;
        return [
            ['Σύνδεση', Auth::configured() ? 'Κωδικός, Turnstile και email' : 'Κλειστή: λείπουν κλειδιά Turnstile', Auth::configured()],
            ['HTTPS', App::https() ? 'Ενεργό' : 'Το site δεν χρησιμοποιεί https', App::https()],
            ['Πρόσβαση ανά IP', $ips['list'] === '' ? 'Ανοιχτή από παντού' : 'Μόνο από τη λίστα, ' . mb_strtolower(IpAllow::SCOPES[$ips['scope']]), $ips['list'] !== '' ? true : null],
            ['Υπενθυμίσεις', $ran ? 'Τελευταίος έλεγχος ' . wp_date('d/m H:i', $ran) : 'Δεν έχουν τρέξει ακόμη', $fresh],
        ];
    }

    public static function page(): void
    {
        require WOO_OFFERS_DIR . 'templates/admin.php';
    }
}
