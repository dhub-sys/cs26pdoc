<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Offer};
$st = $list['stats'];
$n = static fn(string $k): int => $st[$k]['n'] ?? 0;
$all = array_sum(array_column($st, 'n'));
$base = ['v' => 'estimates'] + ($filter['q'] !== '' ? ['q' => $filter['q']] : []);
$status = isset(Offer::STATUSES[$filter['status']]) ? $filter['status'] : ''; ?>
<header class="wo-head"><div><h1>Εκτιμήσεις κόστους</h1><p>Έγγραφα χρέωσης για αιτήματα που δεν καλύπτονται από προπληρωμένο ή συνδρομητικό πλάνο.</p></div>
<a class="wo-btn is-primary" href="<?php echo esc_url(App::url(['v' => 'estimate'])); ?>">＋ Νέα εκτίμηση</a></header>
<section class="wo-card">
<div class="wo-listbar"><nav class="wo-tabs"><a href="<?php echo esc_url(App::url($base)); ?>"<?php echo $status === '' ? ' class="is-active"' : ''; ?>>Όλες <b><?php echo $all; ?></b></a><?php foreach (Offer::STATUSES as $k => $l): ?><a href="<?php echo esc_url(App::url($base + ['status' => $k])); ?>"<?php echo $status === $k ? ' class="is-active"' : ''; ?>><?php echo esc_html($l); ?> <b><?php echo $n($k); ?></b></a><?php endforeach; ?></nav>
<form method="get" action="<?php echo esc_url(App::url()); ?>" class="wo-filter"><?php if (!get_option('permalink_structure')): ?><input type="hidden" name="woo_offers" value="1"><?php endif; ?><input type="hidden" name="v" value="estimates"><?php if ($status): ?><input type="hidden" name="status" value="<?php echo esc_attr($status); ?>"><?php endif; ?><input type="search" name="q" value="<?php echo esc_attr($filter['q']); ?>" placeholder="Αριθμός, πελάτης, τίτλος…" aria-label="Αναζήτηση"></form></div>
<div class="wo-table"><table><thead><tr><th>Αρ.</th><th>Ημ/νία</th><th>Πελάτης</th><th>Αίτημα</th><th class="r">Προ ΦΠΑ</th><th class="r">Με ΦΠΑ</th><th>Κατάσταση</th><th></th></tr></thead><tbody>
<?php foreach ($list['rows'] as $r): $open = App::url(['v' => 'estimate', 'id' => $r['id']]); ?>
<tr><td class="nw"><a href="<?php echo esc_url($open); ?>"><strong><?php echo esc_html($r['number']); ?></strong></a></td><td class="nw"><?php echo esc_html(Offer::dmy($r['estimate_date'])); ?></td><td><?php echo esc_html($r['customer']['name']); ?></td><td><?php echo esc_html($r['title'] ?: ($r['items'][0]['title'] ?? '')); ?><?php if ($r['package'] !== ''): ?><small class="wo-code">εκτός <?php echo esc_html($r['package']); ?></small><?php endif; ?></td>
<td class="r nw"><?php echo esc_html(Offer::money($r['net'])); ?></td><td class="r nw"><?php echo esc_html(Offer::money($r['gross'])); ?></td><td><span class="wo-status is-<?php echo esc_attr($r['status']); ?>"><?php echo esc_html(Offer::STATUSES[$r['status']] ?? $r['status']); ?></span></td>
<td class="r nw"><a class="wo-btn is-small" href="<?php echo esc_url(App::url(['a' => 'estimate_pdf', 'id' => $r['id']])); ?>" target="_blank" rel="noopener">PDF</a> <a class="wo-btn is-small is-soft" href="<?php echo esc_url($open); ?>">Άνοιγμα</a></td></tr>
<?php endforeach; if (!$list['rows']): ?><tr><td colspan="8" class="wo-empty"><?php echo $all ? 'Δεν βρέθηκαν εκτιμήσεις με αυτά τα κριτήρια.' : 'Δεν υπάρχουν εκτιμήσεις εδώ ακόμη.'; ?></td></tr><?php endif; ?></tbody></table></div>
<?php if ($list['pages'] > 1): $pg = $base + ($status ? ['status' => $status] : []); ?><div class="wo-pages"><?php if ($list['page'] > 1): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url($pg + ['p' => $list['page'] - 1])); ?>">← Προηγούμενη</a><?php endif; ?><span>Σελίδα <?php echo $list['page']; ?> από <?php echo $list['pages']; ?></span><?php if ($list['page'] < $list['pages']): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url($pg + ['p' => $list['page'] + 1])); ?>">Επόμενη →</a><?php endif; ?></div><?php endif; ?>
</section>
