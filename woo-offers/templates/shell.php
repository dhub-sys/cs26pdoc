<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Auth, Offer, Settings};
$title = ['offers' => 'Προσφορές', 'offer' => 'Προσφορά ' . ($offer['number'] ?? ''), 'settings' => 'Ρυθμίσεις', 'packages' => 'Πακέτα', 'package' => 'Πακέτο ' . ($package['number'] ?? ''), 'estimates' => 'Εκτιμήσεις κόστους', 'estimate' => 'Εκτίμηση ' . ($estimate['number'] ?? ''), 'plans' => 'Πλάνα', 'plan' => 'Πλάνο'][$view] . ' – ' . Settings::get('company');
$logo = Settings::logo_url('sidebar_logo');
$white = (bool) Settings::get('sidebar_white');
if (!$logo) { $logo = Settings::logo_url('logo'); $white = true; }
$initials = mb_strtoupper(mb_substr($user->display_name, 0, 1) . mb_substr((string) (preg_split('/\s+/u', $user->display_name)[1] ?? ''), 0, 1));
$menu = [
    'offers' => ['Προσφορές', App::url(), '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h4"/>'],
    'offer' => ['Νέα προσφορά', App::url(['v' => 'offer']), '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>'],
    'packages' => ['Πακέτα', App::url(['v' => 'packages']), '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/>'],
    'estimates' => ['Εκτιμήσεις', App::url(['v' => 'estimates']), '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8M8 12h.01M12 12h.01M16 12h.01M8 16h.01M12 16h.01M16 16h.01"/>'],
    'plans' => ['Πλάνα', App::url(['v' => 'plans']), '<path d="M12 4l9 4.5-9 4.5-9-4.5z"/><path d="M3 13l9 4.5 9-4.5"/>'],
];
if (App::can_configure()) $menu['settings'] = ['Ρυθμίσεις', App::url(['v' => 'settings']), '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>'];
require __DIR__ . '/_head.php';
?>
<script>try{if(localStorage.getItem('woSidebar')==='1')document.documentElement.classList.add('is-slim')}catch(e){}
window.WO=<?php echo wp_json_encode(['url' => App::url(), 'token' => Auth::csrf(), 'currency' => Offer::currency()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;</script>
<script src="<?php echo esc_url(App::asset('app.js')); ?>" defer></script>
</head><body>
<div class="wo-layout">
<aside class="wo-side">
 <div class="wo-side-head"><span class="wo-side-brand"><?php if ($logo): ?><img src="<?php echo esc_url($logo); ?>" alt="<?php echo esc_attr(Settings::get('company')); ?>"<?php echo $white ? ' class="is-white"' : ''; ?>><?php else: ?><strong><?php echo esc_html(Settings::get('company')); ?></strong><?php endif; ?></span>
 <button type="button" class="wo-burger" id="wo-burger" aria-label="Σύμπτυξη ή ανάπτυξη μενού"><svg viewBox="0 0 24 24"><path d="M4 7h16M10 12h10M4 17h16"/></svg></button></div>
 <nav><?php foreach ($menu as $k => [$label, $href, $icon]): ?><a href="<?php echo esc_url($href); ?>" title="<?php echo esc_attr($label); ?>"<?php echo $nav === $k ? ' class="is-active" aria-current="page"' : ''; ?>><svg viewBox="0 0 24 24"><?php echo $icon; ?></svg><span><?php echo esc_html($label); ?></span></a><?php endforeach; ?></nav>
 <div class="wo-side-user"><span class="wo-avatar"><?php echo esc_html($initials); ?></span><span class="wo-user-text"><strong><?php echo esc_html($user->display_name); ?></strong><small><?php echo esc_html($user->user_email); ?></small></span>
 <form method="post" action="<?php echo esc_url(App::url(['a' => 'logout'])); ?>"><input type="hidden" name="token" value="<?php echo esc_attr(Auth::csrf()); ?>"><button title="Αποσύνδεση" aria-label="Αποσύνδεση"><svg viewBox="0 0 24 24"><path d="M9 20H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h4M16 16l4-4-4-4M20 12H9"/></svg></button></form></div>
</aside>
<main class="wo-main"><?php require __DIR__ . '/' . $view . '.php'; ?></main>
</div>
<div class="wo-toast" id="wo-toast" role="status" aria-live="polite"></div>
</body></html>
