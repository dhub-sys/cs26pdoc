<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Planner, Services, Tasks};
[$lo, $hi] = Planner::HOURS;
$rows = array_fill_keys(range($lo, $hi), []);
$free = [];
foreach ($P['items'] as $t) {
    if ($t['day'] === '' || $t['time'] === '') $free[] = $t;
    else $rows[max($lo, min($hi, (int) substr($t['time'], 0, 2)))][] = $t;
}
$card = static function (array $t) use ($P, $to, $chip, $states, $faces) {
    $meta = [];
    foreach ([['firm', $t['client']], ['person', $t['kind'] === 'appointment' ? $t['contact_name'] : ''], ['pin', $t['location'] ?: ($t['place'] === 'onsite' ? 'Επιτόπου' : '')], ['talk', ($c = count($P['answers'][$t['id']] ?? [])) ? (string) $c : ''], ['bell', $t['remind'] && Tasks::is_open($t) ? Tasks::REMIND[$t['remind']] : ''], ['again', $t['series'] ? 'Επαναλαμβάνεται' : '']] as [$k, $v]) {
        if ($v !== '') $meta[] = '<span>' . Planner::icon($k) . esc_html($v) . '</span>';
    } ?>
<article class="wo-pl-card is-<?php echo $t['kind'] . (Tasks::is_open($t) ? '' : ' is-closed') . ($t['priority'] > 1 ? ' is-high' : ''); ?>" id="wo-t<?php echo $t['id']; ?>" data-id="<?php echo $t['id']; ?>" data-time="<?php echo esc_attr($t['day'] !== '' ? $t['time'] : ''); ?>" draggable="true"><div class="wo-pl-card-main"><div class="wo-pl-card-top"><span class="wo-pl-time"><?php echo esc_html(Planner::hours($t)); ?></span><span><?php echo esc_html(Tasks::KINDS[$t['kind']]); ?></span><?php if ($t['priority'] > 1): ?><span class="wo-pl-prio">● <?php echo esc_html(Tasks::PRIORITIES[$t['priority']]); ?></span><?php endif; ?></div>
<a class="wo-pl-title" href="<?php echo $to(['item' => $t['id']]); ?>" draggable="false"><?php echo esc_html($t['title']); ?></a><?php if ($meta): ?><div class="wo-pl-meta"><?php echo implode('', $meta); ?></div><?php endif; ?></div>
<div class="wo-pl-card-side"><details class="wo-pl-menu"><summary title="Αλλαγή κατάστασης"><?php echo $chip($t); ?><i aria-hidden="true">▾</i></summary><div><?php echo $states($t); ?></div></details><?php echo $faces($t['users']); ?></div></article>
<?php };
$now_h = $P['day'] === $P['today'] ? (int) wp_date('G') : -1; ?>
<div class="wo-pl-cols"><div class="wo-card wo-pl-day"><div class="wo-pl-sum"><span><?php echo $n(count($P['items']), 'καταχώριση', 'καταχωρίσεις'); ?></span><span><?php echo $n(count(array_filter($P['items'], [Tasks::class, 'is_open'])), 'σε εκκρεμότητα', 'σε εκκρεμότητα'); ?></span><?php if ($who_name !== ''): ?><span>Μόνο: <?php echo esc_html($who_name); ?> · <a href="<?php echo esc_url(App::url(['v' => 'calendar', 'd' => $P['day']])); ?>">όλοι</a></span><?php endif; ?></div>
<?php if ($free): ?><div class="wo-pl-row"><div class="wo-pl-hour">Χωρίς<br>ώρα</div><div class="wo-pl-slot" data-slot=""><?php foreach ($free as $t) $card($t); ?></div></div><?php endif; ?>
<?php foreach ($rows as $h => $list): $hour = sprintf('%02d:00', $h); ?><div class="wo-pl-row<?php echo $h === $now_h ? ' is-now' : ($h < $now_h ? ' is-past' : ''); ?>"><div class="wo-pl-hour"><?php echo $hour; ?></div><div class="wo-pl-slot<?php echo $list ? '' : ' is-empty'; ?>" data-slot="<?php echo $hour; ?>"><?php if ($h === $now_h): ?><span class="wo-pl-line" style="top:<?php echo round((int) wp_date('i') / 60 * 100); ?>%" aria-hidden="true"></span><?php endif; foreach ($list as $t) $card($t); ?></div></div>
<?php endforeach; ?></div>
<aside class="wo-pl-side"><section class="wo-card"><h2>Οι εργασίες μου</h2><?php if (!$P['late'] && !$P['next']): ?><p class="wo-hint">Καμία ανοιχτή εργασία σε άλλες ημέρες.</p><?php endif;
if ($P['late']): ?><h3 class="is-late">Εκκρεμούν από προηγούμενες ημέρες <b><?php echo count($P['late']); ?></b></h3><ul class="wo-pl-mini"><?php foreach (array_slice($P['late'], 0, 12) as $t) echo $mini($t); ?></ul><?php endif;
if ($P['next']): ?><h3>Τις επόμενες 7 ημέρες <b><?php echo count($P['next']); ?></b></h3><ul class="wo-pl-mini"><?php foreach (array_slice($P['next'], 0, 12) as $t) echo $mini($t); ?></ul><?php endif;
if (max(count($P['late']), count($P['next'])) > 12): ?><p class="wo-hint is-after"><a href="<?php echo esc_url(App::url(['v' => 'tasks', 'who' => 'me'])); ?>">Όλες οι εργασίες μου</a></p><?php endif; ?></section>
<?php if ($P['expiring']): ?><section class="wo-card"><h2>Άδειες &amp; υπηρεσίες που λήγουν</h2><ul class="wo-pl-mini"><?php foreach ($P['expiring'] as $s): ?><li><a href="<?php echo esc_url(App::url(['v' => 'client', 'id' => $s['client_id']])); ?>"><small><?php echo esc_html($s['client']); ?></small><strong><?php echo esc_html(Services::title($s)); ?></strong></a></li><?php endforeach; ?></ul></section><?php endif; ?>
<section class="wo-card" id="wo-bell"><h2>Ειδοποιήσεις</h2><p class="wo-hint">Όταν έρχεται η ώρα μιας εργασίας ή ενός ραντεβού σου, και η ώρα της υπενθύμισης, εμφανίζεται ειδοποίηση με ήχο σε όποια σελίδα της εφαρμογής κι αν είσαι.</p><button type="button" class="wo-btn"><?php echo Planner::icon('bell'); ?>Δοκιμή ήχου &amp; ειδοποιήσεις browser</button><small role="status"></small></section>
<a class="wo-card wo-pl-link" href="<?php echo $here($P['day'], 'notes'); ?>"><strong>Σημειώσεις ημέρας</strong><span><?php echo $notes_n ? $notes_n . ($notes_n === 1 ? ' σημείωση' : ' σημειώσεις') : 'Προσθήκη'; ?> →</span></a></aside></div>
