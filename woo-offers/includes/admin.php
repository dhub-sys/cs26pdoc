<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** wp-admin screen: only what controls access to the app. */
final class Admin
{
    public static function menu(): void
    {
        add_submenu_page('woocommerce', 'Προσφορές PDF', 'Προσφορές PDF', 'manage_options', 'woo-offers', [self::class, 'page']);
    }

    public static function links(array $links): array
    {
        array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=woo-offers')) . '">Ρυθμίσεις</a>');
        return $links;
    }

    public static function init(): void
    {
        Install::maybe();
        register_setting('woo_offers_access', 'woo_offers_access', ['type' => 'array', 'sanitize_callback' => [self::class, 'sanitize']]);
        register_setting('woo_offers_access', IpAllow::OPTION, ['type' => 'array', 'sanitize_callback' => [self::class, 'sanitize_ips']]);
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
            'roles' => array_values(array_intersect(array_keys(wp_roles()->roles), (array) ($in['roles'] ?? [])))];
    }

    public static function page(): void
    {
        $a = Settings::access();
        $ips = IpAllow::settings();
        ?>
<div class="wrap"><h1>Προσφορές PDF</h1>
<?php settings_errors('woo_offers_access'); ?>
<?php if (!Auth::configured()): ?><div class="notice notice-warning"><p>Συμπληρώστε τα κλειδιά Turnstile. Μέχρι τότε η σύνδεση στην εφαρμογή παραμένει κλειστή.</p></div><?php endif; ?>
<p><a class="button button-primary" href="<?php echo esc_url(App::url()); ?>" target="_blank" rel="noopener">Άνοιγμα εφαρμογής</a> <code><?php echo esc_html(App::url()); ?></code></p>
<form method="post" action="options.php"><?php settings_fields('woo_offers_access'); ?>
<table class="form-table" role="presentation">
<tr><th><label for="wo-slug">Διεύθυνση εφαρμογής</label></th><td><code><?php echo esc_html(untrailingslashit(get_option('home'))); ?>/</code><input id="wo-slug" name="woo_offers_access[slug]" value="<?php echo esc_attr($a['slug']); ?>" class="regular-text"></td></tr>
<tr><th>Ποιοι συνδέονται</th><td><fieldset><?php foreach (wp_roles()->get_names() as $k => $n): ?><label><input type="checkbox" name="woo_offers_access[roles][]" value="<?php echo esc_attr($k); ?>" <?php checked(in_array($k, $a['roles'], true)); ?>> <?php echo esc_html(translate_user_role($n)); ?></label><br><?php endforeach; ?></fieldset><p class="description">Όσοι έχουν αυτούς τους ρόλους είναι οι χειριστές: βλέπουν πελάτες, έγγραφα και εργασίες. Στατιστικά και ρυθμίσεις βλέπουν μόνο διαχειριστές και διαχειριστές καταστήματος.</p></td></tr>
<tr><th><label for="wo-site">Turnstile site key</label></th><td><input id="wo-site" name="woo_offers_access[site_key]" value="<?php echo esc_attr($a['site_key']); ?>" class="regular-text" autocomplete="off"></td></tr>
<tr><th><label for="wo-secret">Turnstile secret key</label></th><td><input id="wo-secret" type="password" name="woo_offers_access[secret_key]" value="" placeholder="<?php echo $a['secret_key'] !== '' ? esc_attr('•••••••• (αποθηκευμένο)') : ''; ?>" class="regular-text" autocomplete="new-password"><p class="description">Τα κλειδιά δημιουργούνται στο Cloudflare → Turnstile, για το domain του site.</p></td></tr>
<tr><th><label for="wo-ips">Πρόσβαση μόνο από IP</label></th><td><textarea id="wo-ips" name="woo_offers_ips[list]" rows="5" class="large-text code" style="max-width:25em"><?php echo esc_textarea($ips['list']); ?></textarea><br><select name="woo_offers_ips[scope]" aria-label="Για ποιους ισχύει η λίστα IP"><?php foreach (IpAllow::SCOPES as $k => $l): ?><option value="<?php echo $k; ?>" <?php selected($ips['scope'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select><p class="description">Μία διεύθυνση ή περιοχή ανά γραμμή, π.χ. 203.0.113.5 ή 203.0.113.0/24. Κενό = από παντού. Η IP σου τώρα: <code><?php echo esc_html(IpAllow::ip()); ?></code>. Αυτή η σελίδα ανοίγει πάντα, οπότε αν κλειδωθείτε έξω από την εφαρμογή, αδειάστε τη λίστα εδώ.</p><?php if (IpAllow::proxied()): ?><p class="description"><strong><?php echo esc_html(IpAllow::PROXY_NOTE); ?></strong></p><?php endif; ?></td></tr>
</table><?php submit_button(); ?></form></div>
        <?php
    }
}
