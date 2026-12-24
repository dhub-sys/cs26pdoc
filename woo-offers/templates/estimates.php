<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Estimates, Offer};
$st = $list['stats'];
$n = static fn(string $k): int => $st[$k]['n'] ?? 0;
$all = array_sum(array_column($st, 'n'));
$base = ['v' => 'estimates'] + ($filter['q'] !== '' ? ['q' => $filter['q']] : []);
$status = isset(Estimates::STATUSES[$filter['status']]) ? $filter['status'] : ''; ?>
<header class="wo-head"><div><h1>Αιτήματα</h1><p>Ό,τι ζητούν οι πελάτες εκτός προπληρωμένου ή συνδρομής, με την εκτίμηση κόστους του.</p></div>
<a class="wo-btn is-primary" href="<?php echo esc_url(App::url(['v' => 'estimate'])); ?>">＋ Νέο αίτημα</a></header>
<nav class="wo-tabs is-page"><a href="<?php echo esc_url(App::url(['v' => 'plans'])); ?>">Πλάνα</a><a class="is-active" href="<?php echo esc_url(App::url(['v' => 'estimates'])); ?>">Αιτήματα</a></nav>
<section class="wo-card">
<div class="wo-listbar"><nav class="wo-tabs"><a href="<?php echo esc_url(App::url($base)); ?>"<?php echo $status === '' ? ' class="is-active"' : ''; ?>>Όλα <b><?php echo $all; ?></b></a><?php foreach (Estimates::STATUSES as $k => $l): ?><a href="<?php echo esc_url(App::url($base + ['status' => $k])); ?>"<?php echo $status === $k ? ' class="is-active"' : ''; ?>><?php echo esc_html($l); ?> <b><?php echo $n($k); ?></b></a><?php endforeach; ?></nav>
<form method="get" action="<?php echo esc_url(App::url()); ?>" class="wo-filter"><?php if (!get_option('permalink_structure')): ?><input type="hidden" name="woo_offers" value="1"><?php endif; ?><input type="hidden" name="v" value="estimates"><?php if ($status): ?><input type="hidden" name="status" value="<?php echo esc_attr($status); ?>"><?php endif; ?><input type="search" name="q" value="<?php echo esc_attr($filter['q']); ?>" placeholder="Αριθμός, πελάτης, τίτλος…" aria-label="Αναζήτηση"></form></div>
<div class="wo-table"><table><thead><tr><th>Αρ.</th><th>Ημ/νία</th><th>Πελάτης</th><th>Αίτημα</th><th class="r">Προ ΦΠΑ</th><th class="r">Με ΦΠΑ</th><th>Κατάσταση</th><th></th></tr></thead><tbody>
<?php foreach ($list['rows'] as $r): $open = App::url(['v' => 'estimate', 'id' => $r['id']]); ?>
<tr><td class="nw"><a href="<?php echo esc_url($open); ?>"><strong><?php echo esc_html($r['number']); ?></strong></a></td><td class="nw"><?php echo esc_html(Offer::dmy($r['estimate_date'])); ?></td><td><?php echo esc_html($r['customer']['name']); ?></td><td><?php echo esc_html($r['title'] ?: ($r['items'][0]['title'] ?? wp_trim_words($r['intro'], 10))); ?><?php if ($r['plan'] !== '' || $r['technician'] !== ''): ?><small class="wo-code"><?php echo esc_html(implode(' · ', array_filter([$r['plan'], $r['technician']]))); ?></small><?php endif; ?></td>
<td class="r nw"><?php echo esc_html(Offer::money($r['net'])); ?></td><td class="r nw"><?php echo esc_html(Offer::money($r['gross'])); ?></td><td><span class="wo-status is-<?php echo esc_attr($r['status'] === 'done' ? 'accepted' : $r['status']); ?>"><?php echo esc_html(Estimates::STATUSES[$r['status']] ?? $r['status']); ?></span></td>
<td class="r nw"><?php if ($r['items']): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url(['a' => 'estimate_pdf', 'id' => $r['id']])); ?>" target="_blank" rel="noopener">PDF</a> <?php endif; ?><a class="wo-btn is-small is-soft" href="<?php echo esc_url($open); ?>">Άνοιγμα</a></td></tr>
<?php endforeach; if (!$list['rows']): ?><tr><td colspan="8" class="wo-empty"><?php echo $all ? 'Δεν βρέθηκαν αιτήματα με αυτά τα κριτήρια.' : 'Δεν υπάρχουν αιτήματα ακόμη.'; ?></td></tr><?php endif; ?></tbody></table></div>
<?php if ($list['pages'] > 1): $pg = $base + ($status ? ['status' => $status] : []); ?><div class="wo-pages"><?php if ($list['page'] > 1): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url($pg + ['p' => $list['page'] - 1])); ?>">← Προηγούμενη</a><?php endif; ?><span>Σελίδα <?php echo $list['page']; ?> από <?php echo $list['pages']; ?></span><?php if ($list['page'] < $list['pages']): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url($pg + ['p' => $list['page'] + 1])); ?>">Επόμενη →</a><?php endif; ?></div><?php endif; ?>
</section>
