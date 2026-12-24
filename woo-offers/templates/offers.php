<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Offer};
$st = $list['stats'];
$count = static fn(array $k): int => array_sum(array_map(static fn($x) => $st[$x]['n'] ?? 0, $k));
$all = $count(array_keys(Offer::STATUSES));
$year = $filter['year'] ?: 'all';
$base = ['v' => 'offers', 'year' => $year] + ($filter['q'] !== '' ? ['q' => $filter['q']] : []);
$status = isset(Offer::STATUSES[$filter['status']]) ? $filter['status'] : '';
?>
<header class="wo-head"><div><h1>Προσφορές<?php echo $filter['year'] ? ' ' . (int) $filter['year'] : ''; ?></h1><p>Δημιουργήστε προσφορές από τα προϊόντα του καταστήματος και αποθηκεύστε τες σε PDF.</p></div>
<a class="wo-btn is-primary" href="<?php echo esc_url(App::url(['v' => 'offer'])); ?>">＋ Νέα προσφορά</a></header>
<?php
$sum = static fn(string $f, array $k): string => Offer::money(array_sum(array_map(static fn($x) => $st[$x][$f] ?? 0, $k)));
$n = static fn(int $x): string => $x . ($x === 1 ? ' προσφορά' : ' προσφορές');
$every = array_keys(Offer::STATUSES);
$cards = [
    ['Σύνολο προσφορών', (string) $all, $filter['year'] ? 'έτος ' . (int) $filter['year'] : 'όλα τα έτη', ''],
    ['Ύψος προσφορών', $sum('g', $every), 'με ΦΠΑ · καθαρή αξία ' . $sum('net', $every), ''],
    ['Αποδεκτές προσφορές', $sum('g', ['accepted']), $n($count(['accepted'])) . ' · καθαρή αξία ' . $sum('net', ['accepted']), 'is-ok'],
    ['Σε εκκρεμότητα', $sum('g', ['draft', 'sent']), $n($count(['draft', 'sent'])) . ', πρόχειρες & απεσταλμένες', ''],
]; ?>
<section class="wo-kpis" aria-label="Σύνοψη προσφορών"><?php foreach ($cards as [$label, $value, $note, $class]): ?>
<article class="<?php echo $class; ?>"><span><?php echo esc_html($label); ?></span><strong><?php echo esc_html($value); ?></strong><small><?php echo esc_html($note); ?></small></article>
<?php endforeach; ?></section>
<section class="wo-card">
<div class="wo-listbar"><nav class="wo-tabs"><a href="<?php echo esc_url(App::url($base)); ?>"<?php echo $status === '' ? ' class="is-active"' : ''; ?>>Όλες <b><?php echo $all; ?></b></a><?php foreach (Offer::STATUSES as $k => $l): ?><a href="<?php echo esc_url(App::url($base + ['status' => $k])); ?>"<?php echo $status === $k ? ' class="is-active"' : ''; ?>><?php echo esc_html(['draft' => 'Πρόχειρες', 'sent' => 'Απεσταλμένες', 'accepted' => 'Αποδεκτές', 'rejected' => 'Απορρίφθηκαν'][$k]); ?> <b><?php echo $count([$k]); ?></b></a><?php endforeach; ?></nav>
<form method="get" action="<?php echo esc_url(App::url()); ?>" class="wo-filter"><?php if (!get_option('permalink_structure')): ?><input type="hidden" name="woo_offers" value="1"><?php endif; ?><input type="hidden" name="v" value="offers"><?php if ($status): ?><input type="hidden" name="status" value="<?php echo esc_attr($status); ?>"><?php endif; ?>
<input type="search" name="q" value="<?php echo esc_attr($filter['q']); ?>" placeholder="Αριθμός, κωδικός, πελάτης, έργο…" aria-label="Αναζήτηση">
<select name="year" aria-label="Έτος" onchange="this.form.submit()"><?php foreach (Offer::years() as $y): ?><option<?php selected($filter['year'], $y); ?>><?php echo (int) $y; ?></option><?php endforeach; ?><option value="all"<?php selected($filter['year'], 0); ?>>Όλα τα έτη</option></select></form></div>
<div class="wo-table"><table><thead><tr><th>Αρ.</th><th>Ημ/νία</th><th>Πελάτης</th><th>Έργο / τίτλος</th><th class="r">Καθαρή αξία</th><th class="r">Σύνολο</th><th>Κατάσταση</th><th></th></tr></thead><tbody>
<?php foreach ($list['rows'] as $r): $open = App::url(['v' => 'offer', 'id' => $r['id']]); ?>
<tr><td><a href="<?php echo esc_url($open); ?>"><strong><?php echo esc_html($r['number']); ?></strong></a><?php if ($r['code'] !== ''): ?><small class="wo-code"><?php echo esc_html($r['code']); ?></small><?php endif; ?></td><td class="nw"><?php echo esc_html(Offer::dmy($r['offer_date'])); ?></td><td><?php echo esc_html($r['customer']); ?></td><td><?php echo esc_html($r['title'] ?: '—'); ?></td>
<td class="r nw"><?php echo esc_html(Offer::money((float) $r['net'])); ?></td><td class="r nw"><?php echo esc_html(Offer::money((float) $r['gross'])); ?></td><td><span class="wo-status is-<?php echo esc_attr($r['status']); ?>"><?php echo esc_html(Offer::STATUSES[$r['status']] ?? $r['status']); ?></span></td>
<td class="r nw"><a class="wo-btn is-small" href="<?php echo esc_url(App::url(['a' => 'pdf', 'id' => $r['id']])); ?>" target="_blank" rel="noopener">PDF</a> <a class="wo-btn is-small is-soft" href="<?php echo esc_url($open); ?>">Άνοιγμα</a></td></tr>
<?php endforeach; if (!$list['rows']): ?><tr><td colspan="8" class="wo-empty"><?php echo $all ? 'Δεν βρέθηκαν προσφορές με αυτά τα κριτήρια.' : 'Δεν υπάρχουν προσφορές εδώ ακόμη. Ξεκινήστε με «Νέα προσφορά».'; ?></td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($list['pages'] > 1): $pg = $base + ($status ? ['status' => $status] : []); ?><div class="wo-pages"><?php if ($list['page'] > 1): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url($pg + ['p' => $list['page'] - 1])); ?>">← Προηγούμενη</a><?php endif; ?><span>Σελίδα <?php echo $list['page']; ?> από <?php echo $list['pages']; ?></span><?php if ($list['page'] < $list['pages']): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url($pg + ['p' => $list['page'] + 1])); ?>">Επόμενη →</a><?php endif; ?></div><?php endif; ?>
</section>
