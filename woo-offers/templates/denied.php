<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Auth, IpAllow, Settings};
$title = 'Δεν επιτρέπεται η πρόσβαση';
require __DIR__ . '/_head.php';
?>
</head><body class="wo-auth"><main class="wo-auth-shell">
<div class="wo-auth-brand"><strong><?php echo esc_html(Settings::get('company')); ?></strong></div>
<section class="wo-auth-card">
<h1>Δεν επιτρέπεται η πρόσβαση από εδώ</h1><p>Η εφαρμογή ανοίγει μόνο από συγκεκριμένες διευθύνσεις IP. Αν πρέπει να έχεις πρόσβαση, δώσε στον διαχειριστή τη διεύθυνσή σου:</p>
<p><code><?php echo esc_html(IpAllow::ip()); ?></code></p>
<?php if ($user): ?><form method="post" action="<?php echo esc_url(App::url(['a' => 'logout'])); ?>"><input type="hidden" name="token" value="<?php echo esc_attr(Auth::csrf()); ?>"><button class="wo-auth-btn">Αποσύνδεση</button></form><?php endif; ?>
</section></main></body></html>
