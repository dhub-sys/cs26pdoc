<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Offer, Services};
// Services of customers. $services; $of_client: true on the card of a customer, where the name is known.
?>
<div class="wo-table"><table class="wo-services"><thead><tr><?php if (!$of_client): ?><th>Πελάτης</th><?php endif; ?><th>Υπηρεσία</th><th>Λήξη</th><th class="r">Με ΦΠΑ</th><th></th></tr></thead><tbody>
<?php foreach ($services as $s): [$text, $class] = Services::due($s); $row = array_diff_key($s, ['created_at' => 1, 'updated_at' => 1, 'client_status' => 1]) + ['gross' => Services::total($s), 'next' => Services::next($s), 'dmy' => Offer::dmy($s['expiry_date'])]; ?>
<tr data-service="<?php echo esc_attr(wp_json_encode($row, JSON_UNESCAPED_UNICODE)); ?>"><?php if (!$of_client): ?><td><a href="<?php echo esc_url(App::url(['v' => 'client', 'id' => $s['client_id']])); ?>"><strong><?php echo esc_html($s['client']); ?></strong></a></td><?php endif; ?>
<td><strong><?php echo esc_html($s['name']); ?></strong><?php if ($s['qty'] > 1): ?> <b>× <?php echo $s['qty']; ?></b><?php endif; if ($s['label'] !== ''): ?><small class="wo-code"><?php echo esc_html($s['label']); ?></small><?php endif; ?></td>
<td class="nw"><?php echo esc_html(Offer::dmy($s['expiry_date'])); ?> <span class="wo-status is-<?php echo $class; ?>"><?php echo esc_html($text); ?></span><?php if ($s['reminded']): ?><small class="wo-code">Υπενθύμιση <?php echo esc_html(Offer::dmy($s['reminded'])); ?></small><?php elseif (!$s['auto_remind'] && $s['status'] === 'active'): ?><small class="wo-code">χωρίς αυτόματη υπενθύμιση</small><?php endif; ?></td>
<td class="r nw"><?php echo esc_html(Offer::money(Services::total($s))); ?><small class="wo-code"><?php echo esc_html(Services::period($s['months'])); ?></small></td>
<td class="r nw"><?php if ($s['status'] !== 'ended'): ?><button type="button" class="wo-btn is-small is-primary" data-svc="pay">Πληρώθηκε</button> <button type="button" class="wo-btn is-small" data-svc="remind">Υπενθύμιση</button> <?php endif; ?><button type="button" class="wo-btn is-small is-soft" data-svc="edit">Επεξεργασία</button></td></tr>
<?php endforeach; if (!$services): ?><tr><td colspan="5" class="wo-empty"><?php echo $of_client ? 'Δεν υπάρχουν υπηρεσίες ακόμη. Πρόσθεσε π.χ. Antivirus Software License ή MS Office License.' : 'Καμία υπηρεσία δεν λήγει σε αυτό το διάστημα.'; ?></td></tr><?php endif; ?></tbody></table></div>
