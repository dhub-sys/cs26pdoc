<?php
defined('ABSPATH') || exit;
use WooOffers\{Contracts, Offer, Packages, Tasks, Team};
// Rows of tasks. $rows; $plain: without the customer, on their own card.
$plain = $plain ?? false;
?>
<ul class="wo-tasks"><?php foreach ($rows as $t): $open = Tasks::is_open($t); ?>
<li data-id="<?php echo $t['id']; ?>" class="<?php echo $open ? '' : 'is-done'; ?>"><button type="button" class="wo-tick" data-tick="<?php echo $open ? 'done' : 'open'; ?>" title="<?php echo $open ? 'Ολοκλήρωση' : 'Άνοιγμα ξανά'; ?>" aria-label="<?php echo esc_attr(($open ? 'Ολοκλήρωση: ' : 'Άνοιγμα ξανά: ') . $t['title']); ?>"><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></button>
<a class="wo-task-main" href="<?php echo esc_url(Tasks::url($t['id'])); ?>"><strong><?php echo esc_html($t['title']); ?></strong><small><?php
echo esc_html(implode(' · ', array_filter([$t['kind'] === 'appointment' ? 'Ραντεβού' : '', $plain ? '' : $t['client'], $t['contact_name'], $t['doc_label'], $t['location'] ?: ($t['place'] === 'onsite' ? 'Επιτόπου' : ''), !$open && $t['spent'] ? Packages::hm($t['spent']) . ' ώρες' : ''])) ?: Contracts::CATEGORIES[$t['category']][0]); ?></small></a>
<span class="wo-task-tags"><?php if ($t['priority'] > 1): ?><span class="wo-status is-<?php echo $t['priority'] > 2 ? 'rejected' : 'warn'; ?>"><?php echo esc_html(Tasks::PRIORITIES[$t['priority']]); ?></span><?php endif; ?><button type="button" class="wo-status is-<?php echo Tasks::TONES[$t['status']]; ?>" data-answer title="Κατάσταση και απάντηση"><?php echo esc_html(Tasks::label($t)); ?></button><?php if ($t['series']): ?><span class="wo-tag" title="Επαναλαμβάνεται">↻</span><?php endif; ?></span>
<span class="wo-task-when<?php echo $t['late'] ? ' is-late' : ''; ?>"><?php echo $open ? esc_html($t['day'] !== '' ? Offer::dmy($t['day']) . ($t['time'] !== '' ? ' ' . $t['time'] : '') : ($t['due'] !== '' ? 'έως ' . Offer::dmy($t['due']) : '')) : esc_html(Offer::dmy((string) $t['done_at'])); if ($open && $t['day'] !== '' && $t['due'] !== ''): ?><small>έως <?php echo esc_html(Offer::dmy($t['due'])); ?></small><?php endif; ?></span>
<span class="wo-faces"><?php foreach ($t['users'] as $u): $u = Team::get($u); ?><i style="--c:<?php echo esc_attr($u['color']); ?>" title="<?php echo esc_attr($u['name']); ?>"><?php echo esc_html($u['initials']); ?></i><?php endforeach; if (!$t['users']): ?><i class="is-none" title="Χωρίς ανάθεση">?</i><?php endif; ?></span></li>
<?php endforeach; ?></ul>
