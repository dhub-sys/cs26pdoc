<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Auth, Settings};
$title = 'Κωδικός σύνδεσης – Προσφορές';
$logo = Settings::logo_url('logo');
$u = get_userdata((int) $pending['user_id']);
$masked = $u ? preg_replace('/^(.).*(@.*)$/u', '$1••••$2', $u->user_email) : '';
$left = max(0, (int) $pending['code_expires'] - time());
$wait = max(0, Auth::RESEND_WAIT - (time() - (int) $pending['sent_at']));
require __DIR__ . '/_head.php';
?>
</head><body class="wo-auth"><main class="wo-auth-shell">
<div class="wo-auth-brand"><?php if ($logo): ?><img src="<?php echo esc_url($logo); ?>" alt="<?php echo esc_attr(Settings::get('company')); ?>"><?php else: ?><strong><?php echo esc_html(Settings::get('company')); ?></strong><?php endif; ?></div>
<section class="wo-auth-card">
<h1>Έλεγξε το email σου</h1><p>Στείλαμε έναν 6ψήφιο κωδικό στο <strong><?php echo esc_html($masked); ?></strong>. Ισχύει για 5 λεπτά.</p>
<?php if ($message): ?><div class="wo-note <?php echo $good ? 'is-good' : 'is-bad'; ?>" role="alert"><?php echo esc_html($message); ?></div><?php endif; ?>
<form id="otp-form" method="post" action="<?php echo esc_url(App::url(['a' => 'verify'])); ?>">
<div class="wo-otp" role="group" aria-label="6ψήφιος κωδικός"><?php for ($i = 1; $i <= 6; $i++): ?><input type="text" inputmode="numeric" maxlength="<?php echo $i === 1 ? 6 : 1; ?>" autocomplete="<?php echo $i === 1 ? 'one-time-code' : 'off'; ?>"<?php echo $i === 1 ? ' autofocus' : ''; ?> aria-label="Ψηφίο <?php echo $i; ?>"><?php endfor; ?></div>
<input type="hidden" name="otp">
<div class="wo-timer" data-left="<?php echo $left; ?>" data-total="<?php echo Auth::OTP_TTL; ?>"><div class="wo-timer-track"><i></i></div><div class="wo-timer-text"><span>Ο κωδικός λήγει σε</span><strong></strong></div></div>
<button class="wo-auth-btn" type="submit">Επιβεβαίωση</button>
</form>
<div class="wo-auth-links">
<form method="post" action="<?php echo esc_url(App::url(['a' => 'resend'])); ?>"><button type="submit" id="otp-resend" data-wait="<?php echo $wait; ?>">Αποστολή νέου κωδικού</button></form>
<form method="post" action="<?php echo esc_url(App::url(['a' => 'cancel'])); ?>"><button type="submit">Άλλος λογαριασμός</button></form>
</div>
</section></main>
<script src="<?php echo esc_url(App::asset('otp.js')); ?>"></script>
</body></html>
