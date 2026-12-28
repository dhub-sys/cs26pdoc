<?php
defined('ABSPATH') || exit;
use WooOffers\{Admin, App, IpAllow, Settings, Team};
$a = Settings::access();
$ips = IpAllow::settings();
$full = current_user_can('manage_options');
$people = array_slice(Team::all(), 0, 8, true);
$check = static function (string $k, string $title, string $text) use ($a) { echo '<label class="ci-switch"><input type="checkbox" name="woo_offers_access[' . $k . ']" value="1"' . checked((int) $a[$k], 1, false) . '><i></i><span><strong>' . esc_html($title) . '</strong><small>' . esc_html($text) . '</small></span></label>'; };
?>
<div class="wrap ci"><hr class="wp-header-end">
<header class="ci-hero"><span class="ci-mark"><?php echo str_replace('black', 'currentColor', Admin::ICON); ?></span>
<div><h1>Co.In <em><?php echo esc_html(\WooOffers\VERSION); ?></em></h1><p>Προσφορές, πελάτες, συμβόλαια και πρόγραμμα εργασιών σε μία εφαρμογή.</p><code><?php echo esc_html(App::url()); ?></code></div>
<a class="ci-open" href="<?php echo esc_url(App::url()); ?>" target="_blank" rel="noopener">Άνοιγμα εφαρμογής <span aria-hidden="true">↗</span></a></header>
<?php if ($full): settings_errors('woo_offers_access'); settings_errors('general'); ?>
<ul class="ci-state"><?php foreach (Admin::overview() as [$title, $text, $good]): ?><li class="<?php echo $good === null ? 'is-plain' : ($good ? 'is-good' : 'is-bad'); ?>"><strong><?php echo esc_html($title); ?></strong><span><?php echo esc_html($text); ?></span></li><?php endforeach; ?></ul>
<?php if (IpAllow::cloudflare_off()): ?><p class="ci-note is-bad">Το site περνά από το Cloudflare και όλοι οι επισκέπτες φαίνονται με δικές του IP. Ενεργοποίησε την επιλογή «Το site είναι πίσω από Cloudflare» πιο κάτω.</p><?php endif; ?>
<form method="post" action="options.php"><?php settings_fields('woo_offers_access'); ?>
<div class="ci-grid">
<section class="ci-card"><h2>Ποιοι συνδέονται</h2><p>Οι χρήστες με αυτούς τους ρόλους βλέπουν πελάτες, έγγραφα και εργασίες. Στατιστικά και ρυθμίσεις βλέπουν μόνο διαχειριστές και διαχειριστές καταστήματος.</p>
<fieldset class="ci-roles"><legend class="screen-reader-text">Ρόλοι</legend><?php foreach (wp_roles()->get_names() as $k => $n): ?><label><input type="checkbox" name="woo_offers_access[roles][]" value="<?php echo esc_attr($k); ?>" <?php checked(in_array($k, $a['roles'], true)); ?>><span><?php echo esc_html(translate_user_role($n)); ?></span></label><?php endforeach; ?></fieldset>
<div class="ci-people"><?php foreach ($people as $u): ?><span title="<?php echo esc_attr($u['name']); ?>" style="--c:<?php echo esc_attr($u['color']); ?>"><?php echo esc_html($u['initials']); ?></span><?php endforeach; ?><small><?php $c = count(Team::all()); echo $c === 1 ? '1 χρήστης έχει πρόσβαση' : $c . ' χρήστες έχουν πρόσβαση'; ?> · <a href="<?php echo esc_url(admin_url('user-new.php')); ?>">Προσθήκη χρήστη</a></small></div></section>
<section class="ci-card"><h2>Cloudflare Turnstile</h2><p>Προστατεύει τη σελίδα σύνδεσης από αυτόματες προσπάθειες. Τα κλειδιά δημιουργούνται στο Cloudflare → Turnstile, για το domain του site.</p>
<label class="ci-field" for="wo-site"><span>Site key</span><input id="wo-site" name="woo_offers_access[site_key]" value="<?php echo esc_attr($a['site_key']); ?>" autocomplete="off" spellcheck="false"></label>
<label class="ci-field" for="wo-secret"><span>Secret key</span><input id="wo-secret" type="password" name="woo_offers_access[secret_key]" value="" placeholder="<?php echo $a['secret_key'] !== '' ? esc_attr('•••••••• (αποθηκευμένο)') : ''; ?>" autocomplete="new-password"></label></section>
<section class="ci-card"><h2>Πρόσβαση μόνο από IP</h2><p>Μία διεύθυνση ή περιοχή σε κάθε γραμμή. Κενό = από παντού. Η IP σου τώρα: <code><?php echo esc_html(IpAllow::ip()); ?></code></p>
<label class="ci-field" for="wo-ips"><span>Επιτρεπόμενες διευθύνσεις</span><textarea id="wo-ips" name="woo_offers_ips[list]" rows="4" spellcheck="false" placeholder="203.0.113.5  # γραφείο&#10;203.0.113.0/24"><?php echo esc_textarea($ips['list']); ?></textarea></label>
<label class="ci-field" for="wo-scope"><span>Ισχύει</span><select id="wo-scope" name="woo_offers_ips[scope]"><?php foreach (IpAllow::SCOPES as $k => $l): ?><option value="<?php echo $k; ?>" <?php selected($ips['scope'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label>
<p class="ci-hint">Αυτή η σελίδα ανοίγει πάντα. Αν κλειδωθείτε έξω από την εφαρμογή, αδειάστε τη λίστα εδώ.</p>
<?php if (IpAllow::proxied()): ?><p class="ci-note is-bad"><?php echo esc_html(IpAllow::PROXY_NOTE); ?></p><?php endif; ?></section>
<section class="ci-card"><h2>Εγκατάσταση</h2>
<label class="ci-field" for="wo-slug"><span>Διεύθυνση εφαρμογής</span><span class="ci-url"><b><?php echo esc_html(untrailingslashit((string) get_option('home'))); ?>/</b><input id="wo-slug" name="woo_offers_access[slug]" value="<?php echo esc_attr($a['slug']); ?>" spellcheck="false"></span></label>
<?php $check('cloudflare', 'Το site είναι πίσω από Cloudflare', 'Διαβάζει την πραγματική IP του επισκέπτη, μόνο όταν το αίτημα έρχεται από το δίκτυο του Cloudflare.'); ?>
<?php $check('wipe', 'Διαγραφή όλων των δεδομένων με την απεγκατάσταση', 'Σβήνει οριστικά πελάτες, έγγραφα, εργασίες και ρυθμίσεις όταν διαγραφεί το plugin. Άφησέ το κλειστό αν θα το ξαναεγκαταστήσεις.'); ?></section>
</div>
<div class="ci-save"><button type="submit" name="submit" id="submit" class="ci-btn">Αποθήκευση</button><small>Λογότυπα, τράπεζες, κείμενα και email ρυθμίζονται μέσα στην εφαρμογή.</small></div></form>
<?php else: ?><section class="ci-card"><p>Η σύνδεση γίνεται με τον λογαριασμό σου και έναν κωδικό που έρχεται στο email σου. Ποιοι συνδέονται και τα κλειδιά ασφαλείας τα ορίζει ο διαχειριστής του WordPress.</p></section><?php endif; ?>
</div>
