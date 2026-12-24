<?php
defined('ABSPATH') || exit;
use WooOffers\{Contracts, Offer, Packages};
// Work of a contract in a month; also sent back after every change of it.
$t = Contracts::summary($works);
$cards = ['Εργασίες στην αναφορά' => [(string) $t['count'], ''], 'Εκκρεμούν' => [(string) $t['planned'], ''], 'Επισκέψεις' => [(string) $t['visits'], ''], 'Χρόνος' => [Packages::hm($t['minutes']), '']];
if ($t['action']) $cards['Χρειάζονται ενέργεια'] = [(string) $t['action'], 'is-over'];
?>
<section class="wo-kpis is-pack" aria-label="Σύνοψη μήνα" data-count="<?php echo $t['count']; ?>" data-planned="<?php echo $t['planned']; ?>"><?php foreach ($cards as $label => [$value, $class]): ?><article class="<?php echo $class; ?>"><span><?php echo esc_html($label); ?></span><strong><?php echo esc_html($value); ?></strong></article><?php endforeach; ?></section>
<section class="wo-card"><div class="wo-cardbar"><h2>Εργασίες</h2><div class="wo-actions"><button type="button" class="wo-btn is-small" data-con="routine">＋ Πάγιες εργασίες</button><button type="button" class="wo-btn is-primary is-small" data-con="work">＋ Νέα εργασία</button></div></div>
<div class="wo-table"><table><thead><tr><th>Ημ/νία</th><th>Εργασία</th><th>Κατηγορία</th><th class="r">Διάρκεια</th><th>Κατάσταση</th><th></th></tr></thead><tbody>
<?php foreach ($works as $w): ?><tr data-work="<?php echo esc_attr(wp_json_encode($w, JSON_UNESCAPED_UNICODE)); ?>"><td class="nw"><?php echo esc_html(Offer::dmy($w['work_date'])); ?></td><td><strong><?php echo esc_html($w['title']); ?></strong><?php if ($w['place'] === 'onsite'): ?> <span class="wo-tag">Επιτόπου</span><?php endif; if ($w['description'] !== ''): ?><small class="wo-code"><?php echo nl2br(esc_html($w['description'])); ?></small><?php endif; ?></td>
<td><?php echo esc_html(Contracts::CATEGORIES[$w['category']][0] ?? ''); ?></td><td class="r nw"><?php echo $w['minutes'] ? esc_html(Packages::hm($w['minutes'])) : '—'; ?></td><td><span class="wo-status is-<?php echo ['done' => 'accepted', 'action' => 'rejected'][$w['status']] ?? 'draft'; ?>"><?php echo esc_html(Contracts::WORK[$w['status']] ?? $w['status']); ?></span></td>
<td class="r nw"><?php if ($w['status'] === 'planned'): ?><button type="button" class="wo-btn is-small is-primary" data-con="done">✓ Έγινε</button> <?php endif; ?><button type="button" class="wo-btn is-small is-soft" data-con="edit">Επεξεργασία</button> <button type="button" class="wo-btn is-small is-danger" data-con="remove">Διαγραφή</button></td></tr>
<?php endforeach; if (!$works): ?><tr><td colspan="6" class="wo-empty">Δεν υπάρχουν εργασίες σε αυτόν τον μήνα. Ξεκινήστε με τις πάγιες εργασίες του συμβολαίου.</td></tr><?php endif; ?></tbody></table></div></section>
