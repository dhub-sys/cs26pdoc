<?php
defined('ABSPATH') || exit;
use WooOffers\{Archive, Notes, Offer, Planner, Tasks};
$q = $P['q'];
$said = Archive::answers('task_id', array_column($P['tasks'], 'id'));
$text = static fn(array $parts, array $answers): string => implode(' · ', array_filter(array_merge($parts, array_column($answers, 'body')))); ?>
<p class="wo-hint">Αποτελέσματα για «<strong><?php echo esc_html($q); ?></strong>»: εργασίες και ραντεβού <?php echo count($P['tasks']); ?>, σημειώσεις <?php echo count($P['found']); ?>. <a href="<?php echo $to(); ?>">← Στο ημερολόγιο</a></p>
<?php if (!$P['tasks'] && !$P['found']): ?><section class="wo-card"><p class="wo-empty">Δεν βρέθηκε τίποτα. Η αναζήτηση ψάχνει σε τίτλους, περιγραφές, σχόλια, ονόματα, τηλέφωνα, email και τοποθεσίες.</p></section><?php endif;
if ($P['tasks']): ?><section class="wo-card wo-pl-hits"><h2>Εργασίες &amp; ραντεβού</h2><ul><?php foreach ($P['tasks'] as $t): $d = $t['day'] ?: $t['due']; $x = $text([$t['description'], $t['client'], $t['contact_name'], $t['contact_phone'], $t['location']], $said[$t['id']] ?? []); ?>
<li><a href="<?php echo $to(['item' => $t['id']]); ?>"><span><?php echo $d !== '' ? Offer::dmy($d) : '—'; ?><small><?php echo esc_html(Planner::hours($t)); ?></small></span><span><strong><?php echo Planner::mark($t['title'], $q); ?></strong><small><?php echo Planner::mark(Planner::snippet($x, $q), $q); ?></small></span></a><span class="wo-pl-hit"><?php echo esc_html(Tasks::KINDS[$t['kind']]) . ' ' . $chip($t) . $faces($t['users']); ?></span></li><?php endforeach; ?></ul></section><?php endif;
if ($P['found']): ?><section class="wo-card wo-pl-hits"><h2>Σημειώσεις</h2><ul><?php foreach ($P['found'] as $x): ?>
<li><a href="<?php echo esc_url(Notes::url($x)); ?>"><span><?php echo Offer::dmy($x['day']); ?></span><span><strong><?php echo Planner::mark(Notes::title($x), $q); ?></strong><small><?php echo Planner::mark(Planner::snippet($text([$x['body'], $x['client'], $x['contact_name'], $x['phone'], $x['email']], $x['answers']), $q), $q); ?></small></span></a><span class="wo-pl-hit"><span class="wo-pl-tag is-<?php echo $x['kind']; ?>"><?php echo esc_html(Notes::KINDS[$x['kind']]); ?></span><?php echo $faces([$x['user_id']]); ?></span></li><?php endforeach; ?></ul></section><?php endif; ?>
