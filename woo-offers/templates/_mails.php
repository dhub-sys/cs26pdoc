<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Mails, Team};
// List of sent messages: $list of Mails::query(); $of_client hides the customer. ?>
<div class="wo-table"><table class="is-compact"><thead><tr><th>Πότε</th><th>Προς</th><th>Θέμα</th><th>Κατάσταση</th><th></th></tr></thead><tbody>
<?php foreach ($list['rows'] as $m): ?><tr><td class="nw"><?php echo esc_html(wp_date('d/m/Y H:i', (int) $m['ts'])); ?><small class="wo-code"><?php echo esc_html((int) $m['user_id'] ? Team::get((int) $m['user_id'])['name'] : 'Αυτόματα'); ?></small></td>
<td><?php if (empty($of_client) && $m['client']): ?><a href="<?php echo esc_url(App::url(['v' => 'client', 'id' => $m['client_id']])); ?>"><strong><?php echo esc_html($m['client']); ?></strong></a><small class="wo-code"><?php echo esc_html($m['recipients']); ?></small><?php else: echo esc_html($m['recipients']); endif; ?></td>
<td><?php echo esc_html($m['subject']); ?><small class="wo-code"><?php echo esc_html(Mails::KINDS[$m['kind']] ?? $m['kind']); ?></small></td>
<td><span class="wo-status is-<?php echo $m['status'] === 'sent' ? 'accepted' : 'rejected'; ?>"><?php echo esc_html(Mails::STATUSES[$m['status']] ?? $m['status']); ?></span><?php if ($m['error'] !== ''): ?><small class="wo-code"><?php echo esc_html($m['error']); ?></small><?php endif; ?></td>
<td class="r nw"><?php if ((int) $m['doc_id'] && $m['kind'] !== 'other' && $m['kind'] !== 'renewal'): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url(['v' => $m['kind'], 'id' => $m['doc_id']])); ?>">Έγγραφο</a> <?php endif; ?><button type="button" class="wo-btn is-small is-soft" data-mail="<?php echo (int) $m['id']; ?>">Προβολή</button></td></tr>
<?php endforeach; if (!$list['rows']): ?><tr><td colspan="5" class="wo-empty">Δεν υπάρχουν μηνύματα.</td></tr><?php endif; ?></tbody></table></div>
