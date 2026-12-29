<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Business settings (edited inside the app) and access settings (edited in wp-admin only). */
final class Settings
{
    const LOGOS = ['logo' => 'Λογότυπο επιχείρησης (PDF & σύνδεση)', 'sidebar_logo' => 'Λογότυπο μενού εφαρμογής', 'signature' => 'Σφραγίδα / υπογραφή', 'watermark' => 'Υδατογράφημα'];

    private static ?array $cache = null;

    public static function defaults(): array
    {
        return [
            'company' => get_bloginfo('name'), 'activity' => '', 'address' => '', 'vat_no' => '', 'phone' => '',
            'email' => get_option('admin_email'), 'website' => (string) preg_replace('#^https?://#', '', untrailingslashit(home_url())),
            'logo' => '', 'sidebar_logo' => '', 'sidebar_white' => 1, 'signature' => '', 'watermark' => '', 'watermark_opacity' => 7,
            'logo_mm' => 24, 'accent' => '#1d4ed8', 'on_accent' => '#ffffff',
            'banks' => [],
            'vat_rate' => 24, 'price_mode' => 'auto', 'offer_incl' => 1,
            'pull_short' => 1, 'pull_attributes' => 1, 'pull_long' => 0,
            'number_format' => '{year}-{num}', 'number_pad' => 3, 'valid_days' => 30,
            'cover' => 1, 'cover_style' => 'slant', 'mail_from' => '', 'mail_from_name' => '', 'mail_limit' => 60, 'mail_bcc' => '', 'show_images' => 1, 'show_sku' => 1, 'show_desc' => 1, 'show_links' => 0, 'show_banks' => 1,
            'sum_brk' => 0, 'sum_gap' => 7, 'banks_brk' => 0, 'banks_gap' => 7,
            'spec_cols' => 2, 'spec_style' => 'divider', 'spec_size' => 'small',
            'doc_title' => 'Οικονομική προσφορά', 'intro' => '', 'footer' => '',
            'payment' => '', 'terms' => '<p>Η προσφορά ισχύει έως την ημερομηνία που αναγράφεται και για τις ποσότητες που περιλαμβάνει.</p>',
            'renew_auto' => 0, 'renew_days' => '30, 15, 7, 1, 0, -2', 'renew_hour' => 9, 'renew_subject' => 'Ανανέωση υπηρεσιών – {company}',
            'renew_body' => "Αγαπητέ/ή {customer},\n\nσας υπενθυμίζουμε την ανανέωση των υπηρεσιών σας:\n\n{status}\n\nΑν έχετε ήδη εξοφλήσει, παρακαλούμε αγνοήστε αυτό το μήνυμα.\n\n{company}",
            'renew_phrase' => 'λήγει σε {days}, στις {date}',
            'renew_subject_today' => 'Λήγει σήμερα: {services} – {company}', 'renew_phrase_today' => 'λήγει σήμερα, {date}',
            'renew_body_today' => "Αγαπητέ/ή {customer},\n\nσας ενημερώνουμε για τη λήξη των υπηρεσιών σας:\n\n{status}\n\nΓια να συνεχίσετε χωρίς διακοπή, παρακαλούμε προχωρήστε σήμερα στην ανανέωση.\n\nΑν έχετε ήδη εξοφλήσει, παρακαλούμε αγνοήστε αυτό το μήνυμα.\n\n{company}",
            'renew_subject_after' => 'Έχει λήξει: {services} – {company}', 'renew_phrase_after' => 'έχει λήξει από τις {date}',
            'renew_body_after' => "Αγαπητέ/ή {customer},\n\nσας ενημερώνουμε για τη λήξη των υπηρεσιών σας:\n\n{status}\n\n{expired}\n\nΑν έχετε ήδη πραγματοποιήσει την πληρωμή, παρακαλούμε επικοινωνήστε μαζί μας.\n\n{company}",
            'renew_expired' => 'Χωρίς ανανέωση, το λογισμικό σταματά να λαμβάνει ενημερώσεις και υποστήριξη και μπορεί να πάψει να λειτουργεί.',
            'task_mail' => 1, 'task_digest' => 0, 'digest_hour' => 8,
            'est_title' => 'Εκτίμηση κόστους', 'est_min_cost' => 0, 'est_min_minutes' => 15, 'est_rate' => 0, 'est_step_minutes' => 15,
            'est_on_min_cost' => 0, 'est_on_min_minutes' => 60, 'est_on_rate' => 0, 'est_on_step_minutes' => 30, 'est_travel' => 0,
            'est_terms' => 'Το παρόν αποτελεί πρώτη εκτίμηση κόστους. Αν κατά την εκτέλεση χρειαστούν πρόσθετες εργασίες, θα ενημερωθείτε πριν από οποιαδήποτε επιπλέον χρέωση.',
            'mail_subject' => 'Προσφορά {number} – {company}',
            'mail_body' => "Αγαπητέ/ή {customer},\n\nσας αποστέλλουμε συνημμένη την προσφορά {number}, συνολικής αξίας {total}.\nΗ προσφορά ισχύει έως {valid_until}.\n\nΕίμαστε στη διάθεσή σας για οποιαδήποτε διευκρίνιση.\n\n{company}",
        ];
    }

    public static function all(): array
    {
        return self::$cache ??= array_merge(self::defaults(), (array) get_option('woo_offers_settings', []));
    }

    public static function get(string $key) { return self::all()[$key] ?? null; }

    private static function store(array $s): void
    {
        update_option('woo_offers_settings', $s, false);
        self::$cache = null;
    }

    /** What saving this would store. */
    public static function draft(array $in): array { return self::sanitize($in); }

    public static function save(array $in): void { self::store(self::sanitize($in)); }

    /** The one text of versions before 2.5: when nobody changed it, the new one takes its place. */
    public static function renew_texts(): void
    {
        $s = (array) get_option('woo_offers_settings', []);
        if (str_replace("\r", '', trim((string) ($s['renew_body'] ?? ''))) === "Αγαπητέ/ή {customer},\n\nσας υπενθυμίζουμε την ανανέωση των παρακάτω υπηρεσιών σας.\n\nΑν έχετε ήδη εξοφλήσει, παρακαλούμε αγνοήστε αυτό το μήνυμα.\n\n{company}") {
            unset($s['renew_body']);
            self::store($s);
        }
    }

    /** Uses unsaved settings for the rest of this request. */
    public static function preview(array $in): void { self::$cache = self::sanitize($in); }

    private static function sanitize(array $in): array
    {
        $s = self::all();
        $text = static fn(string $k): string => sanitize_text_field((string) ($in[$k] ?? ''));
        foreach (['company', 'activity', 'vat_no', 'phone', 'website', 'doc_title', 'footer', 'mail_subject', 'est_title', 'renew_subject'] as $k) {
            $s[$k] = $text($k);
        }
        $s['email'] = sanitize_email((string) ($in['email'] ?? ''));
        $from = trim((string) ($in['mail_from'] ?? ''));
        if ($from !== '' && !is_email($from)) {
            throw new \RuntimeException('Το email αποστολέα δεν είναι έγκυρο.');
        }
        $s['mail_from'] = sanitize_email($from);
        $s['mail_limit'] = (int) Offer::clamp($in['mail_limit'] ?? $s['mail_limit'], 0, 5000);
        $s['mail_from_name'] = self::plain_name($text('mail_from_name'));
        if (isset($in['mail_bcc'])) {
            $bcc = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $in['mail_bcc'])), 'strlen')));
            if (count($bcc) > 3 || count(array_filter($bcc, 'is_email')) !== count($bcc)) {
                throw new \RuntimeException('Το email για το κρυφό αντίγραφο δεν είναι έγκυρο. Γράψε έως 3, χωρισμένα με κόμμα.');
            }
            $s['mail_bcc'] = implode(', ', $bcc);
        }
        // Texts of the reminders: an empty one goes back to the text of the plugin.
        foreach (['renew_phrase', 'renew_subject_today', 'renew_phrase_today', 'renew_body_today', 'renew_subject_after', 'renew_phrase_after', 'renew_body_after', 'renew_expired'] as $k) {
            if (isset($in[$k])) {
                $s[$k] = trim(strpos($k, 'body') ? sanitize_textarea_field((string) $in[$k]) : $text($k)) ?: self::defaults()[$k];
            }
        }
        $s['renew_days'] = implode(', ', Services::days($in['renew_days'] ?? ''));
        foreach (['renew_hour', 'digest_hour'] as $k) {
            $s[$k] = (int) Offer::clamp($in[$k] ?? 9, 0, 23);
        }
        $rates = [];
        foreach (array_keys(Estimates::RATES) as $k) {
            if (isset($in['est_' . $k])) {
                $rates[$k] = $in['est_' . $k];
            }
        }
        foreach (array_intersect_key(Plans::rates_in($rates), Estimates::RATES) as $k => $v) {
            $s['est_' . $k] = $v;
        }
        $s['cover_style'] = isset(Cover::STYLES[$in['cover_style'] ?? '']) ? $in['cover_style'] : 'slant';
        foreach (['address', 'mail_body', 'est_terms', 'renew_body'] as $k) {
            $s[$k] = sanitize_textarea_field((string) ($in[$k] ?? ''));
        }
        foreach (['renew_subject', 'renew_body'] as $k) {
            $s[$k] = $s[$k] !== '' ? $s[$k] : self::defaults()[$k];
        }
        foreach (['intro', 'payment', 'terms'] as $k) {
            $s[$k] = Offer::clean_html((string) ($in[$k] ?? ''));
        }
        foreach (['sidebar_white', 'pull_short', 'pull_attributes', 'pull_long', 'offer_incl', 'cover', 'show_images', 'show_sku', 'show_desc', 'show_links', 'show_banks', 'sum_brk', 'banks_brk', 'renew_auto', 'task_mail', 'task_digest'] as $k) {
            $s[$k] = empty($in[$k]) ? 0 : 1;
        }
        foreach (Offer::GAPS as $k) {
            $s[$k] = Offer::gap($in[$k] ?? '', 7);
        }
        $s['accent'] = sanitize_hex_color((string) ($in['accent'] ?? '')) ?: '#1d4ed8';
        $s['on_accent'] = sanitize_hex_color((string) ($in['on_accent'] ?? '')) ?: '#ffffff';
        $s['logo_mm'] = Offer::clamp($in['logo_mm'] ?? 24, 8, 45);
        $s['watermark_opacity'] = Offer::clamp($in['watermark_opacity'] ?? 7, 1, 40);
        $s['vat_rate'] = Offer::clamp($in['vat_rate'] ?? 24, 0, 100);
        $s['valid_days'] = (int) Offer::clamp($in['valid_days'] ?? 30, 0, 730);
        $s['number_pad'] = (int) Offer::clamp($in['number_pad'] ?? 3, 1, 8);
        $s['price_mode'] = in_array($in['price_mode'] ?? '', ['auto', 'incl', 'excl'], true) ? $in['price_mode'] : 'auto';
        $s['spec_cols'] = (int) Offer::clamp($in['spec_cols'] ?? 2, 1, 3);
        $s['spec_style'] = in_array($in['spec_style'] ?? '', ['bullet', 'square', 'divider'], true) ? $in['spec_style'] : 'divider';
        $s['spec_size'] = ($in['spec_size'] ?? '') === 'large' ? 'large' : 'small';
        $format = $text('number_format');
        $s['number_format'] = strpos($format, '{num}') !== false ? mb_substr($format, 0, 40) : '{year}-{num}';
        $s['banks'] = [];
        foreach (array_slice((array) ($in['banks'] ?? []), 0, 20) as $b) {
            $row = ['name' => sanitize_text_field((string) ($b['name'] ?? '')), 'iban' => strtoupper(sanitize_text_field((string) ($b['iban'] ?? ''))), 'beneficiary' => sanitize_text_field((string) ($b['beneficiary'] ?? ''))];
            if ($row['name'] !== '' || $row['iban'] !== '') {
                $s['banks'][] = $row;
            }
        }
        return $s;
    }

    /** Stores an uploaded logo. SVG is refused on purpose. */
    public static function upload(string $key, array $file): string
    {
        if (!isset(self::LOGOS[$key])) {
            throw new \RuntimeException('Άγνωστο είδος εικόνας.');
        }
        if (($file['size'] ?? 0) > 3 * MB_IN_BYTES) {
            throw new \RuntimeException('Η εικόνα ξεπερνά τα 3 MB.');
        }
        if ($key === 'signature') {
            return self::upload_signature($file);
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $up = wp_handle_upload($file, ['test_form' => false, 'mimes' => ['png' => 'image/png', 'jpg|jpeg' => 'image/jpeg', 'webp' => 'image/webp']]);
        if (!empty($up['error']) || empty($up['file'])) {
            throw new \RuntimeException('Η εικόνα δεν ανέβηκε. Επιτρέπονται αρχεία PNG, JPG και WebP.');
        }
        if (!@getimagesize($up['file'])) {
            wp_delete_file($up['file']);
            throw new \RuntimeException('Το αρχείο δεν είναι έγκυρη εικόνα.');
        }
        self::set_logo($key, ltrim(substr($up['file'], strlen(wp_get_upload_dir()['basedir'])), '/\\'));
        return self::logo_url($key);
    }

    // ---- The signature is kept in the database: a file in the uploads folder can be opened by anyone who finds its name. ----

    const SIGNATURE = 'woo_offers_signature';

    public static function signature(): string
    {
        return self::get('signature') === 'private' ? (string) base64_decode((string) get_option(self::SIGNATURE, '')) : '';
    }

    private static function keep_signature(string $bin): bool
    {
        $b64 = base64_encode($bin);
        update_option(self::SIGNATURE, $b64, false);
        wp_cache_delete(self::SIGNATURE, 'options');
        if (get_option(self::SIGNATURE) !== $b64) {
            return false;
        }
        self::store(['signature' => 'private'] + self::all());
        return true;
    }

    private static function upload_signature(array $file): string
    {
        $tmp = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        $info = $tmp !== '' && empty($file['error']) && is_uploaded_file($tmp) ? @getimagesize($tmp) : false;
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw new \RuntimeException('Η εικόνα δεν ανέβηκε. Επιτρέπονται αρχεία PNG, JPG και WebP.');
        }
        if ($file['size'] > MB_IN_BYTES) {
            throw new \RuntimeException('Η εικόνα της υπογραφής πρέπει να είναι έως 1 MB.');
        }
        if (!self::keep_signature((string) file_get_contents($tmp))) {
            throw new \RuntimeException('Η βάση δεδομένων δεν δέχτηκε την εικόνα. Δοκιμάστε μικρότερο αρχείο.');
        }
        return self::logo_url('signature');
    }

    /** Versions before 2.4 had it in the uploads folder. The file goes only after the copy is read back. */
    public static function hide_signature(): void
    {
        $path = self::logo_path('signature');
        if ($path !== '' && ($bin = (string) @file_get_contents($path)) !== '' && self::keep_signature($bin)) {
            wp_delete_file($path);
        }
    }

    public static function set_logo(string $key, string $relative): void
    {
        if (!isset(self::LOGOS[$key])) {
            return;
        }
        if ($key === 'signature') {
            delete_option(self::SIGNATURE);
        }
        $old = self::logo_path($key);
        $s = self::all();
        $s[$key] = $relative;
        self::store($s);
        if ($old !== '') {
            wp_delete_file($old);
            wp_delete_file($old . self::MAIL_COPY);
        }
    }

    const MAIL_COPY = '-mail.png';

    /** Logo for the emails: [address, width, height] or nothing. Outlook does not show WebP and big files load slowly, so a small PNG copy is made next to the original. */
    public static function mail_logo(): array
    {
        $path = self::logo_path('logo');
        $size = $path !== '' ? @getimagesize($path) : false;
        if (!$size || !$size[0] || !$size[1]) {
            return [];
        }
        $url = self::logo_url('logo');
        if ($size[2] === IMAGETYPE_WEBP || $size[1] > 120 || $size[0] > 480) {
            $copy = $path . self::MAIL_COPY;
            if (!is_file($copy)) {
                $img = wp_get_image_editor($path);
                if (!is_wp_error($img)) {
                    $img->resize(480, 112);
                    $img->save($copy, 'image/png');
                }
            }
            if (is_file($copy)) {
                $url .= self::MAIL_COPY;
            } elseif ($size[2] === IMAGETYPE_WEBP) {
                return [];
            }
        }
        // At most 56 high and 240 wide; the copy is twice that, for sharp screens.
        $k = min(1, 56 / $size[1], 240 / $size[0]);
        return [$url, max(1, (int) round($size[0] * $k)), max(1, (int) round($size[1] * $k))];
    }

    public static function logo_url(string $key): string
    {
        $rel = (string) self::get($key);
        if ($key === 'signature' && $rel === 'private') {
            $bin = self::signature();
            $info = $bin !== '' ? @getimagesizefromstring($bin) : false;
            return $info ? 'data:' . $info['mime'] . ';base64,' . base64_encode($bin) : '';
        }
        return $rel !== '' ? set_url_scheme(wp_get_upload_dir()['baseurl'] . '/' . str_replace('\\', '/', $rel)) : '';
    }

    public static function logo_path(string $key): string
    {
        $rel = (string) self::get($key);
        $path = $rel !== '' ? wp_get_upload_dir()['basedir'] . '/' . $rel : '';
        return $path !== '' && is_file($path) ? $path : '';
    }

    /** Without the characters that have a meaning in a mail header. */
    private static function plain_name(string $v): string { return trim(preg_replace('/[<>",\s]+/u', ' ', $v)); }

    /** Sender shown to customers: [address, name]; an empty address leaves the choice to WordPress. */
    public static function sender(): array
    {
        $s = self::all();
        return [$s['mail_from'], $s['mail_from_name'] !== '' ? $s['mail_from_name'] : self::plain_name($s['company'])];
    }

    /** Whether the prices typed in WooCommerce include VAT. */
    public static function shop_incl(): bool
    {
        $mode = self::get('price_mode');
        if ($mode !== 'auto') {
            return $mode === 'incl';
        }
        return wc_tax_enabled() ? wc_prices_include_tax() : true;
    }

    public static function access(): array
    {
        return array_merge(['slug' => 'offers-dashboard', 'roles' => ['administrator', 'shop_manager', Install::OPERATOR], 'site_key' => '', 'secret_key' => '', 'cloudflare' => 0, 'wipe' => 0], (array) get_option('woo_offers_access', []));
    }
}
