<?php
defined('ABSPATH') || exit;
use WooOffers\{Team, Trash};
$pg = ['v' => 'trash']; ?>
<header class="wo-head"><div><h1>Κάδος</h1><p>Ό,τι διαγράφεται μένει εδώ <?php echo Trash::KEEP_DAYS; ?> ημέρες και μετά σβήνεται οριστικά.</p></div></header>
<section class="wo-card" id="wo-trash"><div class="wo-table"><table><thead><tr><th>Είδος</th><th>Τι</th><th>Διαγράφηκε</th><th>Από</th><th></th></tr></thead><tbody>
<?php foreach ($list['rows'] as $r): $left = (int) ceil(((int) $r['ts'] + Trash::KEEP_DAYS * DAY_IN_SECONDS - time()) / DAY_IN_SECONDS); ?><tr><td class="nw"><?php echo esc_html(Trash::KINDS[$r['kind']] ?? $r['kind']); ?></td><td><strong><?php echo esc_html($r['label']); ?></strong></td><td class="nw"><?php echo esc_html(wp_date('d/m/Y H:i', (int) $r['ts'])); ?><small class="wo-code"><?php echo $left > 1 ? 'σβήνεται σε ' . $left . ' ημέρες' : 'σβήνεται σήμερα'; ?></small></td><td class="nw"><?php echo esc_html(Team::get((int) $r['user_id'])['name']); ?></td><td class="r nw"><button type="button" class="wo-btn is-small is-soft" data-trash="restore" data-id="<?php echo (int) $r['id']; ?>">Επαναφορά</button> <button type="button" class="wo-btn is-small is-danger" data-trash="purge" data-id="<?php echo (int) $r['id']; ?>">Οριστική διαγραφή</button></td></tr>
<?php endforeach; if (!$list['rows']): ?><tr><td colspan="5" class="wo-empty">Ο κάδος είναι άδειος.</td></tr><?php endif; ?></tbody></table></div>
<?php require __DIR__ . '/_pages.php'; ?>
</section>
