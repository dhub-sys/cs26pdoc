<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Offer, Packages, Plans};
$st = $list['stats'];
$n = static fn(string $k): int => $st[$k]['n'] ?? 0;
$all = $n('active') + $n('completed');
$base = ['v' => 'packages'] + ($filter['year'] ? ['year' => $filter['year']] : []) + ($filter['q'] !== '' ? ['q' => $filter['q']] : []);
$status = isset(Packages::STATUSES[$filter['status']]) ? $filter['status'] : '';
$cards = [
    ['Σύνολο πακέτων', (string) $all, $filter['year'] ? 'έτος ' . (int) $filter['year'] : 'όλα τα έτη', ''],
    ['Αξία πακέτων', Offer::money(($st['active']['net'] ?? 0) + ($st['completed']['net'] ?? 0)), 'καθαρή αξία, προ ΦΠΑ', ''],
    ['Ενεργά', (string) $n('active'), 'σε εξέλιξη', 'is-ok'],
    ['Ολοκληρωμένα', (string) $n('completed'), 'κλειστά πακέτα', ''],
]; ?>
<header class="wo-head"><div><h1>Πακέτα<?php echo $filter['year'] ? ' ' . (int) $filter['year'] : ''; ?></h1><p>Τα πακέτα υποστήριξης των πελατών, με τις εργασίες και το υπόλοιπό τους.</p></div>
<a class="wo-btn is-primary" href="<?php echo esc_url(App::url(['v' => 'package'])); ?>">＋ Νέο πακέτο</a></header>
<section class="wo-kpis" aria-label="Σύνοψη πακέτων"><?php foreach ($cards as [$label, $value, $note, $class]): ?>
<article class="<?php echo $class; ?>"><span><?php echo esc_html($label); ?></span><strong><?php echo esc_html($value); ?></strong><small><?php echo esc_html($note); ?></small></article>
<?php endforeach; ?></section>
<section class="wo-card">
<div class="wo-listbar"><nav class="wo-tabs"><a href="<?php echo esc_url(App::url($base)); ?>"<?php echo $status === '' ? ' class="is-active"' : ''; ?>>Όλα <b><?php echo $all; ?></b></a><a href="<?php echo esc_url(App::url($base + ['status' => 'active'])); ?>"<?php echo $status === 'active' ? ' class="is-active"' : ''; ?>>Ενεργά <b><?php echo $n('active'); ?></b></a><a href="<?php echo esc_url(App::url($base + ['status' => 'completed'])); ?>"<?php echo $status === 'completed' ? ' class="is-active"' : ''; ?>>Ολοκληρωμένα <b><?php echo $n('completed'); ?></b></a></nav>
<form method="get" action="<?php echo esc_url(App::url()); ?>" class="wo-filter"><?php if (!get_option('permalink_structure')): ?><input type="hidden" name="woo_offers" value="1"><?php endif; ?><input type="hidden" name="v" value="packages"><?php if ($status): ?><input type="hidden" name="status" value="<?php echo esc_attr($status); ?>"><?php endif; ?>
<input type="search" name="q" value="<?php echo esc_attr($filter['q']); ?>" placeholder="Αριθμός, πελάτης, τίτλος…" aria-label="Αναζήτηση">
<select name="year" aria-label="Έτος" onchange="this.form.submit()"><option value="all">Όλα τα έτη</option><?php foreach (Packages::years() as $y): ?><option<?php selected($filter['year'], $y); ?>><?php echo (int) $y; ?></option><?php endforeach; ?></select></form></div>
<div class="wo-table"><table><thead><tr><th>Αρ.</th><th>Ημ/νία</th><th>Πελάτης</th><th>Πακέτο</th><th>Χρόνος</th><th class="r">Καθαρή αξία</th><th>Κατάσταση</th><th></th></tr></thead><tbody>
<?php foreach ($list['rows'] as $r): $open = App::url(['v' => 'package', 'id' => $r['id']]); $left = $r['minutes'] - $r['used']; ?>
<tr><td class="nw"><a href="<?php echo esc_url($open); ?>"><strong><?php echo esc_html($r['number']); ?></strong></a></td><td class="nw"><?php echo esc_html(Offer::dmy($r['start_date'])); ?></td><td><?php echo esc_html($r['customer']['name']); ?></td><td><?php echo esc_html($r['title'] ?: $r['plan_name']); ?><small class="wo-code"><?php echo esc_html(Plans::MODES[$r['mode']]); ?></small></td>
<td class="nw"><?php if ($r['mode'] === 'prepaid'): ?><span class="wo-bar<?php echo $left < 0 ? ' is-over' : ''; ?>"><i style="width:<?php echo (int) min(100, round($r['used'] * 100 / max(1, $r['minutes']))); ?>%"></i></span><small class="wo-code"><?php echo esc_html($left < 0 ? 'υπέρβαση ' . Packages::hm(-$left) : 'υπόλοιπο ' . Packages::hm($left)); ?></small><?php elseif ($r['mode'] === 'subscription'): ?>έως <?php echo esc_html(Offer::dmy(Packages::ends($r))); ?><?php else: echo esc_html(Packages::hm($r['used'])); endif; ?></td>
<td class="r nw"><?php echo esc_html(Offer::money($r['net'])); ?></td><td><span class="wo-status<?php echo $r['status'] === 'active' ? ' is-accepted' : ''; ?>"><?php echo esc_html(Packages::STATUSES[$r['status']] ?? $r['status']); ?></span></td>
<td class="r nw"><a class="wo-btn is-small" href="<?php echo esc_url(App::url(['a' => 'package_pdf', 'id' => $r['id']])); ?>" target="_blank" rel="noopener">PDF</a> <a class="wo-btn is-small is-soft" href="<?php echo esc_url($open); ?>">Άνοιγμα</a></td></tr>
<?php endforeach; if (!$list['rows']): ?><tr><td colspan="8" class="wo-empty"><?php echo $all ? 'Δεν βρέθηκαν πακέτα με αυτά τα κριτήρια.' : 'Δεν υπάρχουν πακέτα εδώ ακόμη. Φτιάξτε πρώτα ένα πλάνο και μετά ένα πακέτο.'; ?></td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($list['pages'] > 1): $pg = $base + ($status ? ['status' => $status] : []); ?><div class="wo-pages"><?php if ($list['page'] > 1): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url($pg + ['p' => $list['page'] - 1])); ?>">← Προηγούμενη</a><?php endif; ?><span>Σελίδα <?php echo $list['page']; ?> από <?php echo $list['pages']; ?></span><?php if ($list['page'] < $list['pages']): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url($pg + ['p' => $list['page'] + 1])); ?>">Επόμενη →</a><?php endif; ?></div><?php endif; ?>
</section>
