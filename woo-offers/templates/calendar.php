<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Contracts, Planner, Tasks, Team};
$P = $plan;
$mode = $P['mode'];
$me = get_current_user_id();
$to = static fn(array $x = []): string => esc_url(App::url(array_filter(['v' => 'calendar', 'who' => $P['who'] ?: ''] + $x, static fn($v) => $v !== '')));
// The page and the day one is on, for links that change only one of the two.
$here = static fn(string $day, ?string $p = null): string => $to(['d' => $day, 'p' => $p ?? ['notes' => 'notes', 'month' => 'month'][$mode] ?? '']);
$fields = static function (array $x) use ($P) { // Of the forms that load the page again.
    if (!get_option('permalink_structure')) echo '<input type="hidden" name="woo_offers" value="1">';
    foreach (array_filter(['v' => 'calendar'] + $x) as $k => $v) echo '<input type="hidden" name="' . $k . '" value="' . esc_attr((string) $v) . '">';
};
$faces = static function (array $users): string {
    $h = '';
    foreach ($users as $u) { $u = Team::get($u); $h .= '<i style="--c:' . esc_attr($u['color']) . '" title="' . esc_attr($u['name']) . '">' . esc_html($u['initials']) . '</i>'; }
    return '<span class="wo-faces">' . ($h ?: '<i class="is-none" title="Χωρίς ανάθεση">?</i>') . '</span>';
};
$chip = static fn(array $t): string => '<span class="wo-status is-' . Tasks::TONES[$t['status']] . '">' . esc_html(Tasks::label($t)) . '</span>';
// Every other status: a click changes it. "Done" asks what came out of it, "postponed" for when.
$states = static function (array $t): string {
    $h = '';
    foreach (Tasks::CHOICE[$t['kind']] as $k => $l) {
        if ($k === $t['status']) continue;
        $h .= $k === 'postponed'
            ? '<details class="wo-pl-later"><summary class="wo-pl-st is-' . Tasks::TONES[$k] . '">' . esc_html($l) . '…</summary><form><label>Νέα ημέρα<input type="date" name="day"></label><label>Ώρα<input type="time" name="time" step="300"></label><label>Σχόλιο<input name="note" maxlength="1000" placeholder="π.χ. το ζήτησε ο πελάτης"></label><button class="wo-btn is-primary">Αναβολή</button></form></details>'
            : '<button type="button" class="wo-pl-st is-' . Tasks::TONES[$k] . '" data-st="' . $k . '">' . esc_html($l) . '</button>';
    }
    return $h;
};
$mini = static fn(array $t): string => '<li><a href="' . $to(['item' => $t['id']]) . '"><small>' . esc_html(WooOffers\Offer::dmy($t['day'] ?: $t['due']) . ($t['time'] !== '' ? ' · ' . $t['time'] : '')) . '</small><strong>' . esc_html($t['title']) . '</strong></a>' . $chip($t) . '</li>';
$n = static fn(int $x, string $one, string $many): string => '<b>' . $x . '</b> ' . ($x === 1 ? $one : $many);
$who_name = $P['who'] === 'none' ? 'χωρίς ανάθεση' : ($P['who'] ? Team::get($P['who'])['name'] : '');
$heading = ['day' => Planner::long_date($P['day']), 'notes' => Planner::long_date($P['day']), 'month' => Contracts::month_name(substr($P['day'], 0, 7)), 'search' => 'Αναζήτηση', 'item' => $P['task']['title'] ?? 'Δεν βρέθηκε'][$mode];
?>
<div class="wo-pl" data-mode="<?php echo $mode; ?>" data-day="<?php echo $P['day']; ?>">
<header class="wo-pl-head"><h1><?php echo esc_html($heading); ?></h1>
<form class="wo-pl-search" method="get" action="<?php echo esc_url(App::url()); ?>" role="search"><?php $fields([]); ?><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.500-3.500"/></svg><input type="search" name="q" value="<?php echo esc_attr($P['q']); ?>" placeholder="Αναζήτηση σε εργασίες, ραντεβού, σχόλια, σημειώσεις…" aria-label="Αναζήτηση στο ημερολόγιο"></form></header>
<?php if (in_array($mode, ['day', 'notes', 'month'], true)):
$month = $mode === 'month';
$first = substr($P['day'], 0, 8) . '01';
$prev = $month ? gmdate('Y-m-d', strtotime($first . ' -1 month UTC')) : Planner::plus($P['day'], -1);
$next = $month ? gmdate('Y-m-d', strtotime($first . ' +1 month UTC')) : Planner::plus($P['day'], 1);
$is_now = $month ? substr($P['day'], 0, 7) === substr($P['today'], 0, 7) : $P['day'] === $P['today'];
$notes_n = $month ? 0 : count($P['notes']) + count($P['followups']); ?>
<nav class="wo-pl-nav" aria-label="<?php echo $month ? 'Μήνες' : 'Ημέρες'; ?>"><div class="wo-pl-arrows">
<a class="wo-pl-arrow" href="<?php echo $here($prev); ?>" aria-label="<?php echo $month ? 'Προηγούμενος μήνας' : 'Προηγούμενη ημέρα'; ?>">‹</a><a class="wo-pl-now<?php echo $is_now ? ' is-on' : ''; ?>" href="<?php echo $here($P['today']); ?>"><?php echo $month ? 'Τρέχων μήνας' : 'Σήμερα'; ?></a><a class="wo-pl-arrow" href="<?php echo $here($next); ?>" aria-label="<?php echo $month ? 'Επόμενος μήνας' : 'Επόμενη ημέρα'; ?>">›</a>
<form method="get" action="<?php echo esc_url(App::url()); ?>"><?php $fields(['who' => $P['who'], 'p' => $month ? 'month' : ($mode === 'notes' ? 'notes' : '')]); ?><input type="date" name="d" value="<?php echo $P['day']; ?>" aria-label="Μετάβαση σε ημερομηνία"></form></div>
<?php if (!$month): ?><div class="wo-pl-week"><a class="wo-pl-wk is-arrow" href="<?php echo $here(Planner::plus($P['day'], -7)); ?>" aria-label="Προηγούμενη εβδομάδα">«</a>
<?php foreach ($P['week'] as $d): $list = $P['by'][$d] ?? []; $left = count(array_filter($list, [Tasks::class, 'is_open'])); ?>
<a class="wo-pl-wk<?php echo ($d === $P['day'] ? ' is-on' : '') . ($d === $P['today'] ? ' is-today' : ''); ?>" href="<?php echo $here($d); ?>" data-drop="<?php echo $d; ?>"<?php echo $d === $P['day'] ? ' aria-current="date"' : ''; ?>><small><?php echo esc_html(mb_substr(Tasks::weekday($d), 0, 3)); ?></small><b><?php echo (int) substr($d, 8); ?></b><span class="wo-pl-dots"><?php if ($left): ?><i title="<?php echo $left; ?> σε εκκρεμότητα"><?php echo $left; ?></i><?php elseif ($list): ?><i class="is-done" title="Δεν εκκρεμεί κάτι">✓</i><?php endif; if (!empty($P['counts'][$d])): ?><i class="is-note" title="Σημειώσεις: <?php echo $P['counts'][$d]; ?>">✎</i><?php endif; ?></span></a>
<?php endforeach; ?><a class="wo-pl-wk is-arrow" href="<?php echo $here(Planner::plus($P['day'], 7)); ?>" aria-label="Επόμενη εβδομάδα">»</a></div><?php endif; ?></nav>
<div class="wo-pl-bar"><div class="wo-pl-left"><div class="wo-pl-tabs" aria-label="Προβολή"><a href="<?php echo $here($P['day'], ''); ?>"<?php echo $month ? '' : ' class="is-on" aria-current="page"'; ?>>Ημέρα</a><a href="<?php echo $here($P['day'], 'month'); ?>"<?php echo $month ? ' class="is-on" aria-current="page"' : ''; ?>>Μήνας</a></div>
<?php if (!$month): ?><div class="wo-pl-tabs" aria-label="Περιεχόμενο ημέρας"><a href="<?php echo $here($P['day'], ''); ?>"<?php echo $mode === 'day' ? ' class="is-on" aria-current="page"' : ''; ?>>Πρόγραμμα <span><?php echo count($P['items']); ?></span></a><a href="<?php echo $here($P['day'], 'notes'); ?>"<?php echo $mode === 'notes' ? ' class="is-on" aria-current="page"' : ''; ?>>Σημειώσεις <span><?php echo $notes_n; ?></span></a></div><?php endif; ?></div>
<div class="wo-pl-tools"><?php if ($mode !== 'notes'): ?><form method="get" action="<?php echo esc_url(App::url()); ?>" class="wo-pl-who"><?php $fields(['d' => $P['day'], 'p' => $month ? 'month' : '']); ?><select name="who" aria-label="Χειριστής"><option value="">Όλοι</option><?php foreach (Team::all() as $u): ?><option value="<?php echo $u['id']; ?>"<?php selected($P['who'], $u['id']); ?>><?php echo esc_html($u['name'] . ($u['id'] === $me ? ' (εγώ)' : '')); ?></option><?php endforeach; ?><option value="none"<?php selected($P['who'], 'none'); ?>>Χωρίς ανάθεση</option></select></form>
<button type="button" class="wo-btn is-primary" data-pl="task">＋ Εργασία</button><button type="button" class="wo-btn is-primary is-app" data-pl="appointment">＋ Ραντεβού</button>
<?php else: ?><button type="button" class="wo-btn is-primary is-call" data-pl-note="call">＋ Τηλεφώνημα</button><button type="button" class="wo-btn is-primary" data-pl-note="note">＋ Σημείωση</button><?php endif; ?></div></div>
<?php endif;
require __DIR__ . '/_plan_' . $mode . '.php'; ?>
</div>
