<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Contracts, Estimates, Offer, Packages};
$o = $overview;
$y = $o['year'];
$sum = static fn(array $s, array $k, string $f) => array_sum(array_map(static fn($x) => $s[$x][$f], $k));
$open = ['draft', 'sent'];
$n = static fn(int $x, string $one, string $many): string => $x . ' ' . ($x === 1 ? $one : $many);
$cards = [
    ['Αποδεκτές προσφορές', Offer::money($o['offers']['accepted']['gross']), $n($o['offers']['accepted']['n'], 'προσφορά', 'προσφορές') . ' από ' . $sum($o['offers'], array_keys(Offer::STATUSES), 'n') . ' · με ΦΠΑ', 'is-ok', ['v' => 'offers', 'year' => $y ?: 'all', 'status' => 'accepted']],
    ['Προσφορές σε εκκρεμότητα', Offer::money($sum($o['offers'], $open, 'gross')), $n($sum($o['offers'], $open, 'n'), 'προσφορά', 'προσφορές') . ' · με ΦΠΑ', '', ['v' => 'offers', 'year' => $y ?: 'all']],
    ['Ενεργά πακέτα', (string) $o['active'], ($y ? 'Έτος ' . $y : 'Σύνολο') . ': ' . $n($o['packages_n'], 'πακέτο', 'πακέτα') . ', ' . Offer::money($o['packages_net']) . ' προ ΦΠΑ', '', ['v' => 'packages', 'status' => 'active']],
    ['Συμβόλαια συντήρησης', (string) $o['contracts']['n'], Offer::money($o['contracts']['fee']) . ' τον μήνα, προ ΦΠΑ', '', ['v' => 'contracts', 'status' => 'active']],
    ['Αιτήματα σε εκκρεμότητα', (string) $sum($o['estimates'], $open, 'n'), 'εκτιμήσεις ' . Offer::money($sum($o['estimates'], $open, 'gross')) . ' · με ΦΠΑ', '', ['v' => 'estimates']],
]; ?>
<header class="wo-head"><div><h1>Σύνοψη<?php echo $y ? ' ' . (int) $y : ''; ?></h1><p>Προσφορές, πακέτα, συντήρηση και αιτήματα με μια ματιά.</p></div>
<div class="wo-actions"><form method="get" action="<?php echo esc_url(App::url()); ?>" class="wo-filter"><?php if (!get_option('permalink_structure')): ?><input type="hidden" name="woo_offers" value="1"><?php endif; ?><input type="hidden" name="v" value="overview"><select name="year" aria-label="Έτος" onchange="this.form.submit()"><?php foreach ($o['years'] as $x): ?><option<?php selected($y, $x); ?>><?php echo (int) $x; ?></option><?php endforeach; ?><option value="all"<?php selected($y, 0); ?>>Όλα τα έτη</option></select></form>
<a class="wo-btn is-primary" href="<?php echo esc_url(App::url(['v' => 'offer'])); ?>">＋ Προσφορά</a><a class="wo-btn is-soft" href="<?php echo esc_url(App::url(['v' => 'package'])); ?>">＋ Πακέτο</a></div></header>
<section class="wo-kpis is-pack" aria-label="Σύνοψη"><?php foreach ($cards as [$label, $value, $note, $class, $to]): ?>
<a class="<?php echo $class; ?>" href="<?php echo esc_url(App::url($to)); ?>"><span><?php echo esc_html($label); ?></span><strong><?php echo esc_html($value); ?></strong><small><?php echo esc_html($note); ?></small></a>
<?php endforeach; ?></section>
<div class="wo-cols">
<section class="wo-card"><h2>Πρόσφατα έγγραφα</h2>
<?php if ($o['recent']): ?><div class="wo-table"><table class="is-compact"><tbody><?php foreach ($o['recent'] as $r): $states = ['package' => Packages::STATUSES, 'estimate' => Estimates::STATUSES][$r['view']] ?? Offer::STATUSES; ?>
<tr><td class="nw"><a href="<?php echo esc_url(App::url(['v' => $r['view'], 'id' => $r['id']])); ?>"><strong><?php echo esc_html($r['number']); ?></strong></a><small class="wo-code"><?php echo esc_html($r['label']); ?></small></td><td><?php echo esc_html($r['customer'] ?: '—'); ?><?php if ($r['title'] !== ''): ?><small class="wo-code"><?php echo esc_html($r['title']); ?></small><?php endif; ?></td><td class="r"><span class="wo-status is-<?php echo esc_attr(in_array($r['status'], ['active', 'done'], true) ? 'accepted' : $r['status']); ?>"><?php echo esc_html($states[$r['status']] ?? $r['status']); ?></span></td></tr>
<?php endforeach; ?></tbody></table></div><?php else: ?><p class="wo-hint">Δεν υπάρχουν έγγραφα εδώ ακόμη.</p><?php endif; ?></section>
<div><?php if ($o['contracts']['n']): ?><section class="wo-card" id="wo-unsent"><h2>Αναφορές συντήρησης · <?php echo esc_html(Contracts::month_name($o['last'])); ?></h2>
<?php if ($o['unsent']): ?><div class="wo-table"><table class="is-compact"><tbody><?php foreach (array_slice($o['unsent'], 0, 8) as $r): ?>
<tr><td class="nw"><a href="<?php echo esc_url(App::url(['v' => 'contract', 'id' => $r['id'], 'm' => $o['last']])); ?>"><strong><?php echo esc_html($r['number']); ?></strong></a></td><td><?php echo esc_html($r['customer']); ?></td><td class="r nw"><span class="wo-status is-draft">Δεν έχει σταλεί</span></td></tr>
<?php endforeach; ?></tbody></table></div><?php if (count($o['unsent']) > 8): ?><p class="wo-hint">και <?php echo count($o['unsent']) - 8; ?> ακόμη στα <a href="<?php echo esc_url(App::url(['v' => 'contracts', 'status' => 'active'])); ?>">συμβόλαια</a>.</p><?php endif; ?>
<?php else: ?><p class="wo-hint">Όλες οι αναφορές του προηγούμενου μήνα έχουν σταλεί.</p><?php endif; ?></section><?php endif; ?>
<section class="wo-card" id="wo-attention"><h2>Πακέτα που τελειώνουν</h2>
<?php if ($o['attention']): ?><div class="wo-table"><table class="is-compact"><tbody><?php foreach (array_slice($o['attention'], 0, 8) as $r): ?>
<tr><td class="nw"><a href="<?php echo esc_url(App::url(['v' => 'package', 'id' => $r['id']])); ?>"><strong><?php echo esc_html($r['number']); ?></strong></a></td><td><?php echo esc_html($r['customer']); ?></td><td class="r nw"><span class="wo-status is-<?php echo $r['bad'] ? 'rejected' : 'sent'; ?>"><?php echo esc_html($r['note']); ?></span></td></tr>
<?php endforeach; ?></tbody></table></div><?php if (count($o['attention']) > 8): ?><p class="wo-hint">και <?php echo count($o['attention']) - 8; ?> ακόμη στα <a href="<?php echo esc_url(App::url(['v' => 'packages', 'status' => 'active'])); ?>">ενεργά πακέτα</a>.</p><?php endif; ?>
<?php else: ?><p class="wo-hint">Κανένα ενεργό πακέτο δεν τελειώνει σύντομα. Εδώ εμφανίζονται όσα έχουν υπόλοιπο έως 20% των ωρών ή λήγουν σε 30 ημέρες.</p><?php endif; ?></section>
</div>
</div>
