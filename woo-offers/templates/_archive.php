<?php
defined('ABSPATH') || exit;
use WooOffers\{Offer, Tasks, Team};
// Items of the archive, with what was answered. $rows
?>
<ul class="wo-log"><?php foreach ($rows as $x): ?>
<li data-type="<?php echo $x['type']; ?>" data-id="<?php echo $x['id']; ?>"><div class="wo-log-main"><?php if ($x['type'] === 'note'): ?><a href="<?php echo esc_url($x['url']); ?>"><?php echo esc_html($x['title']); ?></a><?php else: ?><button type="button" data-open><?php echo esc_html($x['title']); ?></button><?php endif; ?>
<small><?php echo esc_html(implode(' · ', array_filter($x['info']))); ?></small><?php if ($x['text'] !== ''): ?><p><?php echo nl2br(esc_html(mb_strimwidth($x['text'], 0, 400, '…'))); ?></p><?php endif; ?>
<?php if ($x['answers']): ?><ol class="wo-answers"><?php foreach ($x['answers'] as $a): ?><li><small><?php echo esc_html($a['who'] . ' · ' . $a['at']); ?></small><?php echo nl2br(esc_html($a['body'])); ?></li><?php endforeach; ?></ol><?php endif; ?></div>
<div class="wo-log-side"><button type="button" class="wo-status is-<?php echo Tasks::TONES[$x['status']]; ?>" data-answer title="Κατάσταση και απάντηση"><?php echo esc_html(Tasks::STATUSES[$x['status']]); ?></button><span class="wo-task-when<?php echo $x['late'] ? ' is-late' : ''; ?>"><?php echo esc_html(Offer::dmy($x['at']) . ($x['time'] !== '' ? ' ' . $x['time'] : '')); ?></span><?php if ($x['cost'] !== null): ?><strong><?php echo esc_html(Offer::money($x['cost'])); ?></strong><?php endif; ?>
<span class="wo-faces"><?php foreach ($x['users'] as $u): $u = Team::get($u); ?><i style="--c:<?php echo esc_attr($u['color']); ?>" title="<?php echo esc_attr($u['name']); ?>"><?php echo esc_html($u['initials']); ?></i><?php endforeach; ?></span></div></li>
<?php endforeach; ?></ul>
