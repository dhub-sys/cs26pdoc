<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Auth, Settings};
$title = 'Σύνδεση – Co.In';
$logo = Settings::logo_url('logo');
$ready = Auth::configured();
require __DIR__ . '/_head.php';
?>
<?php if ($ready): ?><script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script><?php endif; ?>
</head><body class="wo-auth"><main class="wo-auth-shell">
<div class="wo-auth-brand"><?php if ($logo): ?><img src="<?php echo esc_url($logo); ?>" alt="<?php echo esc_attr(Settings::get('company')); ?>"><?php else: ?><strong><?php echo esc_html(Settings::get('company')); ?></strong><?php endif; ?></div>
<section class="wo-auth-card">
<h1>Σύνδεση</h1><p>Χρησιμοποίησε τον λογαριασμό σου για πρόσβαση στις προσφορές.</p>
<?php $msg = $message ?: ($ready ? '' : App::MESSAGES['setup']); if ($msg): ?><div class="wo-note is-bad" role="alert"><?php echo esc_html($msg); ?></div><?php endif; ?>
<form method="post" action="<?php echo esc_url(App::url(['a' => 'login'])); ?>">
<label class="wo-field"><span>Όνομα χρήστη ή email</span><input name="log" type="text" autocomplete="username" autocapitalize="none" required autofocus></label>
<label class="wo-field"><span>Κωδικός πρόσβασης</span><input name="pwd" type="password" autocomplete="current-password" required></label>
<div class="wo-extra" aria-hidden="true"><label>Άφησε αυτό το πεδίο κενό<input name="<?php echo esc_attr(Auth::HONEYPOT); ?>" type="text" tabindex="-1" autocomplete="off"></label></div>
<?php if ($ready): ?><div class="wo-turnstile"><div class="cf-turnstile" data-sitekey="<?php echo esc_attr(Settings::access()['site_key']); ?>" data-language="el" data-size="flexible" data-theme="light"></div></div><?php endif; ?>
<button class="wo-auth-btn" type="submit"<?php disabled(!$ready); ?>>Συνέχεια</button>
</form>
<div class="wo-auth-foot">Μετά τον κωδικό πρόσβασης θα σταλεί 6ψήφιος κωδικός στο email του λογαριασμού.</div>
</section></main>
<script<?php echo \WooOffers\App::nonce(); ?>>try{if(/[?&]v=/.test(location.search))sessionStorage.setItem('woNext',location.search)}catch(e){}</script>
</body></html>
