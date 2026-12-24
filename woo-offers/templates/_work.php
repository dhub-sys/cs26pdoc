<?php
defined('ABSPATH') || exit;
use WooOffers\{Offer, PackagePdf, Packages};
// Figures and work of a package; also sent back after every change of the work.
$t = Packages::summary($p, $entries);
$free = $p['mode'] === 'subscription'; $priced = $p['mode'] === 'fixed';
?>
<section class="wo-kpis is-pack" aria-label="Σύνοψη πακέτου"><?php foreach (PackagePdf::figures($p, $t) as $label => $value): ?><article<?php echo strpos($label, 'πέρβασ') !== false ? ' class="is-over"' : ''; ?>><span><?php echo esc_html($label); ?></span><strong><?php echo esc_html($value); ?></strong></article><?php endforeach; ?></section>
<section class="wo-card"><div class="wo-cardbar"><h2>Εργασίες <span class="wo-hint"><?php echo (int) $t['count']; ?></span></h2><button type="button" class="wo-btn is-primary is-small" data-pack="entry">＋ Νέα εργασία</button></div>
<div class="wo-table"><table><thead><tr><th>Ημ/νία</th><th>Αίτημα / εργασία</th><th class="r">Διάρκεια</th><?php if (!$free && !$priced): ?><th class="r">Χρεώσιμος</th><?php endif; if (!$free): ?><th class="r">Κόστος προ ΦΠΑ</th><?php endif; ?><th></th></tr></thead><tbody>
<?php foreach ($entries as $e): ?><tr data-entry="<?php echo esc_attr(wp_json_encode($e, JSON_UNESCAPED_UNICODE)); ?>"><td class="nw"><?php echo esc_html(Offer::dmy($e['work_date'])); ?></td><td><strong><?php echo esc_html($e['title']); ?></strong><?php if ($e['place'] === 'onsite'): ?> <span class="wo-tag">Επιτόπου<?php echo $e['travel'] ? ' + μετάβαση' : ''; ?></span><?php endif; if ($e['description'] !== ''): ?><small class="wo-code"><?php echo nl2br(esc_html($e['description'])); ?></small><?php endif; ?></td>
<td class="r nw"><?php echo $e['actual'] ? esc_html(Packages::hm($e['actual'])) : '—'; ?></td><?php if (!$free && !$priced): ?><td class="r nw"><?php echo esc_html(Packages::hm($e['billable'])); ?></td><?php endif; if (!$free): ?><td class="r nw"><?php echo esc_html(Offer::money($e['cost'])); ?></td><?php endif; ?>
<td class="r nw"><button type="button" class="wo-btn is-small is-soft" data-pack="edit">Επεξεργασία</button> <button type="button" class="wo-btn is-small is-danger" data-pack="remove">Διαγραφή</button></td></tr>
<?php endforeach; if (!$entries): ?><tr><td colspan="6" class="wo-empty">Δεν υπάρχουν εργασίες ακόμη.</td></tr><?php endif; ?></tbody></table></div></section>
