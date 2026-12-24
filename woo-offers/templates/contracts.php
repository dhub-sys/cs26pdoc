<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Contracts, Offer};
$st = $list['stats'];
$n = static fn(string $k): int => $st[$k]['n'] ?? 0;
$all = $n('active') + $n('ended');
$base = ['v' => 'contracts'] + ($filter['q'] !== '' ? ['q' => $filter['q']] : []);
$status = isset(Contracts::STATUSES[$filter['status']]) ? $filter['status'] : '';
$cards = [
    ['Ενεργά συμβόλαια', (string) $n('active'), 'με μηνιαία συντήρηση', 'is-ok'],
    ['Μηνιαία αξία', Offer::money($st['active']['fee'] ?? 0), 'ενεργά συμβόλαια, προ ΦΠΑ', ''],
    ['Αναφορές που δεν στάλθηκαν', (string) count($unsent), Contracts::month_name($last), $unsent ? 'is-over' : ''],
]; ?>
<header class="wo-head"><div><h1>Συμβόλαια συντήρησης</h1><p>Οι εργασίες κάθε μήνα και η αναφορά που παίρνει ο πελάτης.</p></div>
<a class="wo-btn is-primary" href="<?php echo esc_url(App::url(['v' => 'contract'])); ?>">＋ Νέο συμβόλαιο</a></header>
<section class="wo-kpis is-pack" aria-label="Σύνοψη συμβολαίων"><?php foreach ($cards as [$label, $value, $note, $class]): ?><article class="<?php echo $class; ?>"><span><?php echo esc_html($label); ?></span><strong><?php echo esc_html($value); ?></strong><small><?php echo esc_html($note); ?></small></article><?php endforeach; ?></section>
<section class="wo-card">
<div class="wo-listbar"><nav class="wo-tabs"><a href="<?php echo esc_url(App::url($base)); ?>"<?php echo $status === '' ? ' class="is-active"' : ''; ?>>Όλα <b><?php echo $all; ?></b></a><a href="<?php echo esc_url(App::url($base + ['status' => 'active'])); ?>"<?php echo $status === 'active' ? ' class="is-active"' : ''; ?>>Ενεργά <b><?php echo $n('active'); ?></b></a><a href="<?php echo esc_url(App::url($base + ['status' => 'ended'])); ?>"<?php echo $status === 'ended' ? ' class="is-active"' : ''; ?>>Έληξαν <b><?php echo $n('ended'); ?></b></a></nav>
<form method="get" action="<?php echo esc_url(App::url()); ?>" class="wo-filter"><?php if (!get_option('permalink_structure')): ?><input type="hidden" name="woo_offers" value="1"><?php endif; ?><input type="hidden" name="v" value="contracts"><?php if ($status): ?><input type="hidden" name="status" value="<?php echo esc_attr($status); ?>"><?php endif; ?><input type="search" name="q" value="<?php echo esc_attr($filter['q']); ?>" placeholder="Αριθμός, πελάτης, τίτλος…" aria-label="Αναζήτηση"></form></div>
<div class="wo-table"><table><thead><tr><th>Αρ.</th><th>Πελάτης</th><th class="r">Ανά μήνα</th><th><?php echo esc_html(Contracts::month_name($month)); ?></th><th>Κατάσταση</th><th></th></tr></thead><tbody>
<?php foreach ($list['rows'] as $r): $open = App::url(['v' => 'contract', 'id' => $r['id']]); ?>
<tr><td class="nw"><a href="<?php echo esc_url($open); ?>"><strong><?php echo esc_html($r['number']); ?></strong></a><small class="wo-code">από <?php echo esc_html(Offer::dmy($r['start_date'])); ?></small></td><td><?php echo esc_html($r['customer']['name']); ?><?php if ($r['title'] !== ''): ?><small class="wo-code"><?php echo esc_html($r['title']); ?></small><?php endif; ?></td><td class="r nw"><?php echo esc_html(Offer::money($r['fee'])); ?></td>
<td><?php echo $r['works'] . ($r['works'] === 1 ? ' εργασία' : ' εργασίες'); ?><small class="wo-code"><?php echo $r['sent'] ? 'στάλθηκε ' . esc_html(Offer::dmy(substr($r['sent'], 0, 10))) : 'δεν έχει σταλεί'; ?></small></td>
<td><span class="wo-status<?php echo $r['status'] === 'active' ? ' is-accepted' : ''; ?>"><?php echo esc_html(Contracts::STATUSES[$r['status']] ?? $r['status']); ?></span></td><td class="r nw"><a class="wo-btn is-small is-soft" href="<?php echo esc_url($open); ?>">Εργασίες μήνα</a></td></tr>
<?php endforeach; if (!$list['rows']): ?><tr><td colspan="6" class="wo-empty"><?php echo $all ? 'Δεν βρέθηκαν συμβόλαια με αυτά τα κριτήρια.' : 'Δεν υπάρχουν συμβόλαια ακόμη. Ξεκινήστε με «Νέο συμβόλαιο».'; ?></td></tr><?php endif; ?></tbody></table></div>
<?php if ($list['pages'] > 1): $pg = $base + ($status ? ['status' => $status] : []); ?><div class="wo-pages"><?php if ($list['page'] > 1): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url($pg + ['p' => $list['page'] - 1])); ?>">← Προηγούμενη</a><?php endif; ?><span>Σελίδα <?php echo $list['page']; ?> από <?php echo $list['pages']; ?></span><?php if ($list['page'] < $list['pages']): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url($pg + ['p' => $list['page'] + 1])); ?>">Επόμενη →</a><?php endif; ?></div><?php endif; ?>
</section>
