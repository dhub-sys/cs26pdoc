<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Log, Settings, Team};
$pg = ['v' => 'log'] + array_filter(['q' => $filter['q'], 'action' => $filter['action'], 'user' => $filter['user']]); ?>
<header class="wo-head"><div><h1>Ιστορικό</h1><p>Ποιος έκανε τι μέσα στην εφαρμογή, τους τελευταίους 12 μήνες.</p></div></header>
<section class="wo-card">
<div class="wo-listbar"><p class="wo-hint">Παραλήπτες που έγραψες στις τελευταίες 24 ώρες: <?php echo Log::mails(get_current_user_id()); ?>. <?php $limit = (int) Settings::get('mail_limit'); echo $limit ? 'Όριο ανά χειριστή: ' . $limit . ' σε 24 ώρες.' : 'Δεν υπάρχει όριο ανά χειριστή.'; ?></p>
<form method="get" action="<?php echo esc_url(App::url()); ?>" class="wo-filter"><?php if (!get_option('permalink_structure')): ?><input type="hidden" name="woo_offers" value="1"><?php endif; ?><input type="hidden" name="v" value="log">
<select name="action" data-auto aria-label="Ενέργεια"><option value="">Όλες οι ενέργειες</option><?php foreach (Log::ACTIONS as $k => $l): ?><option value="<?php echo $k; ?>"<?php selected($filter['action'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select>
<select name="user" data-auto aria-label="Χειριστής"><option value="">Όλοι</option><?php foreach (Team::all() as $u): ?><option value="<?php echo $u['id']; ?>"<?php selected($filter['user'], $u['id']); ?>><?php echo esc_html($u['name']); ?></option><?php endforeach; ?></select>
<input type="search" name="q" value="<?php echo esc_attr($filter['q']); ?>" placeholder="Έγγραφο, email, IP…" aria-label="Αναζήτηση"></form></div>
<div class="wo-table"><table class="is-compact"><thead><tr><th>Πότε</th><th>Ποιος</th><th>Ενέργεια</th><th>Τι</th><th>IP</th></tr></thead><tbody>
<?php foreach ($list['rows'] as $r): ?><tr><td class="nw"><?php echo esc_html(wp_date('d/m/Y H:i', (int) $r['ts'])); ?></td><td class="nw"><?php echo esc_html(Team::get((int) $r['user_id'])['name']); ?></td><td class="nw"><span class="wo-status is-<?php echo ['delete' => 'rejected', 'purge' => 'rejected', 'settings' => 'sent', 'restore' => 'accepted'][$r['action']] ?? 'draft'; ?>"><?php echo esc_html(Log::ACTIONS[$r['action']] ?? $r['action']); ?></span></td><td><?php echo esc_html($r['label']); ?></td><td class="nw"><?php echo esc_html($r['ip']); ?></td></tr>
<?php endforeach; if (!$list['rows']): ?><tr><td colspan="5" class="wo-empty">Δεν υπάρχουν εγγραφές.</td></tr><?php endif; ?></tbody></table></div>
<?php require __DIR__ . '/_pages.php'; ?>
</section>
