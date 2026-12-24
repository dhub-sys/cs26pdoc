<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Estimates, Plans};
?>
<header class="wo-head"><div><h1>Πλάνα</h1><p>Τα πρότυπα από τα οποία δημιουργούνται τα πακέτα: ώρες, τιμή και κανόνες χρέωσης.</p></div>
<a class="wo-btn is-primary" href="<?php echo esc_url(App::url(['v' => 'plan'])); ?>">＋ Νέο πλάνο</a></header>
<nav class="wo-tabs is-page"><a class="is-active" href="<?php echo esc_url(App::url(['v' => 'plans'])); ?>">Πλάνα</a><a href="<?php echo esc_url(App::url(['v' => 'estimates'])); ?>">Αιτήματα <b><?php echo (int) $open; ?></b></a></nav>
<section class="wo-card"><p class="wo-hint">Για άμεσο αίτημα πελάτη, εκτός προπληρωμένου ή συνδρομής, πάτησε «Νέο αίτημα» στο πλάνο με τις χρεώσεις που θέλεις.</p><div class="wo-table"><table><thead><tr><th>Πλάνο</th><th>Τύπος</th><th>Όροι (προ ΦΠΑ)</th><th class="r">Πακέτα</th><th>Κατάσταση</th><th></th></tr></thead><tbody>
<?php foreach ($plans as $p): $href = App::url(['v' => 'plan', 'id' => $p['id']]); ?>
<tr><td><a href="<?php echo esc_url($href); ?>"><strong><?php echo esc_html($p['name']); ?></strong></a></td><td><?php echo esc_html(Plans::MODES[$p['mode']]); ?></td><td><?php echo esc_html(Plans::terms($p)); ?></td><td class="r"><?php echo (int) $p['used']; ?></td>
<td><span class="wo-status<?php echo $p['active'] ? ' is-accepted' : ''; ?>"><?php echo $p['active'] ? 'Ενεργό' : 'Ανενεργό'; ?></span></td><td class="r nw"><?php if ($p['active'] && Estimates::direct($p)): ?><a class="wo-btn is-small is-primary" href="<?php echo esc_url(App::url(['v' => 'estimate', 'plan' => $p['id']])); ?>">Νέο αίτημα</a> <?php endif; if ($p['active']): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url(['v' => 'package', 'plan' => $p['id']])); ?>">Νέο πακέτο</a> <?php endif; ?><a class="wo-btn is-small is-soft" href="<?php echo esc_url($href); ?>">Άνοιγμα</a></td></tr>
<?php endforeach; if (!$plans): ?><tr><td colspan="6" class="wo-empty">Δεν υπάρχουν πλάνα ακόμη. Ξεκινήστε με «Νέο πλάνο».</td></tr><?php endif; ?>
</tbody></table></div></section>
