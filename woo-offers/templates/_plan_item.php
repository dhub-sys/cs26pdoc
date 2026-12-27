<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Contracts, Offer, Packages, Planner, Tasks, Team};
$t = $P['task'];
if (!$t): ?><section class="wo-card"><p>Η καταχώριση δεν βρέθηκε. Ίσως διαγράφηκε.</p><a class="wo-btn" href="<?php echo $to(); ?>">← Στο ημερολόγιο</a></section><?php return; endif;
$day = $t['day'] ?: ($t['due'] ?: $P['today']);
$rule = explode(':', $t['rule']);
$names = implode(', ', array_map(static fn($u) => Team::get($u)['name'], $t['users']));
$with = array_filter([esc_html($t['contact_name']), $t['contact_phone'] !== '' ? '<a href="tel:' . esc_attr(preg_replace('/[^\d+]/', '', $t['contact_phone'])) . '">' . esc_html($t['contact_phone']) . '</a>' : '']);
$facts = array_filter([
    'Πότε' => esc_html($t['day'] !== '' ? Tasks::weekday($t['day']) . ' ' . Offer::dmy($t['day']) . ' · ' . Planner::hours($t) : 'Χωρίς ημερομηνία'),
    'Προθεσμία' => esc_html(Offer::dmy($t['due'])),
    count($t['users']) > 1 ? 'Υπεύθυνοι' : 'Υπεύθυνος' => $faces($t['users']) . ' ' . esc_html($names ?: 'Χωρίς ανάθεση'),
    'Με' => implode(' · ', $with),
    'Τοποθεσία' => preg_match('#^https?://#i', $t['location']) ? '<a href="' . esc_url($t['location']) . '" target="_blank" rel="noopener noreferrer">' . esc_html($t['location']) . '</a>' : esc_html($t['location'] ?: ($t['place'] === 'onsite' ? 'Επιτόπου στον πελάτη' : '')),
    'Πελάτης' => $t['client'] !== '' ? '<a href="' . esc_url(App::url(['v' => 'client', 'id' => $t['client_id']])) . '">' . esc_html($t['client']) . '</a>' : '',
    'Έγγραφο' => $t['doc'] !== '' ? '<a href="' . esc_url($t['doc_url']) . '">' . esc_html($t['doc_label']) . '</a>' : '',
    'Κατηγορία' => $t['category'] !== 'other' ? esc_html(Contracts::CATEGORIES[$t['category']][0] ?? '') : '',
    'Υπενθύμιση με email' => $t['remind'] ? esc_html(Tasks::REMIND[$t['remind']]) : '',
    'Επανάληψη' => esc_html(Tasks::REPEAT[$rule[0]] ?? ($t['series'] ? 'Μέρος επανάληψης' : '')),
    'Χρόνος που χρειάστηκε' => $t['spent'] ? esc_html(Packages::hm($t['spent']) . ' ώρες') : '',
    'Συνολικό κόστος' => $t['cost'] !== null ? esc_html(Offer::money($t['cost'])) : '',
    'Δημιουργία' => esc_html(Team::get($t['created_by'])['name'] . ' · ' . wp_date('d/m/Y H:i', get_gmt_from_date($t['created_at'], 'U'))),
]); ?>
<div class="wo-pl-cols"><div><section class="wo-card wo-pl-item is-<?php echo $t['kind']; ?>" data-id="<?php echo $t['id']; ?>"><div class="wo-pl-item-top"><a class="wo-btn" href="<?php echo $here($day, '') . '#wo-t' . $t['id']; ?>">← <?php echo Offer::dmy($day); ?></a><span><?php echo esc_html(Tasks::KINDS[$t['kind']]); ?></span><?php echo $chip($t); if ($t['priority'] !== 1): ?><span class="<?php echo $t['priority'] > 1 ? 'wo-pl-prio' : ''; ?>">Προτεραιότητα: <?php echo esc_html(Tasks::PRIORITIES[$t['priority']]); ?></span><?php endif; if ($t['late']): ?><span class="wo-pl-prio">Εκπρόθεσμη</span><?php endif; ?></div>
<dl><?php foreach ($facts as $k => $v): ?><div><dt><?php echo $k; ?></dt><dd><?php echo $v; ?></dd></div><?php endforeach; ?></dl>
<?php if ($t['description'] !== ''): ?><div class="wo-pl-desc"><?php echo nl2br(make_clickable(esc_html($t['description']))); ?></div><?php endif; ?>
<h3>Αλλαγή κατάστασης</h3><div class="wo-pl-states"><?php echo $states($t); ?></div></section>
<section class="wo-card" id="wo-talk"><h2>Σχόλια, απαντήσεις &amp; ιστορικό</h2><?php if (!$P['history']): ?><p class="wo-hint">Κανένα σχόλιο ακόμη.</p><?php endif; ?>
<ol><?php foreach ($P['history'] as $h): $own = $h['kind'] === 'comment' && $h['user'] === $me; ?><li class="is-<?php echo $h['kind'] === 'comment' ? 'comment' : 'log'; ?>"><?php echo $faces([$h['user']]); ?><div><small><strong><?php echo esc_html($h['who']); ?></strong> <?php echo esc_html($h['at']); if ($own): ?><button type="button" data-uncomment="<?php echo $h['id']; ?>">Διαγραφή</button><?php endif; ?></small><?php echo nl2br(esc_html($h['body'])); ?></div></li><?php endforeach; ?></ol>
<form id="wo-say" data-id="<?php echo $t['id']; ?>"><textarea name="body" rows="3" maxlength="5000" required placeholder="Γράψε ένα σχόλιο…" aria-label="Σχόλιο"></textarea><button class="wo-btn is-primary">Σχόλιο</button></form></section></div>
<aside class="wo-pl-side"><section class="wo-card wo-pl-do" data-id="<?php echo $t['id']; ?>"><button type="button" class="wo-btn is-primary" data-edit>Επεξεργασία</button><button type="button" class="wo-btn" data-answer>Απάντηση, χρόνος &amp; κόστος</button><button type="button" class="wo-btn is-danger" data-delete="<?php echo $here($day, ''); ?>">Διαγραφή</button></section></aside></div>
