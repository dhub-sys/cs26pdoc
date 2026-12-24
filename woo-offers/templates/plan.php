<?php
defined('ABSPATH') || exit;
use WooOffers\Plans;
$p = $plan;
$in = static function (string $name, string $label, $value, string $attr = '', string $modes = '', string $hint = '') { echo '<label class="wo-field"' . ($modes ? ' data-modes="' . $modes . '"' : '') . '><span>' . esc_html($label) . '</span><input name="' . $name . '" value="' . esc_attr((string) $value) . '" ' . $attr . '>' . ($hint ? '<small>' . esc_html($hint) . '</small>' : '') . '</label>'; };
$money = 'type="number" min="0" step="0.01" inputmode="decimal"';
?>
<form id="wo-plan" data-id="<?php echo (int) $p['id']; ?>" autocomplete="off">
<header class="wo-head is-sticky"><div><h1><?php echo $p['id'] ? esc_html($p['name']) : 'Νέο πλάνο'; ?></h1><p id="wo-dirty"><?php echo $p['id'] ? 'Οι αλλαγές ισχύουν για τα νέα πακέτα. Τα υπάρχοντα κρατούν τους όρους τους.' : 'Ορίστε τι περιλαμβάνει και πώς χρεώνεται.'; ?></p></div><button type="submit" class="wo-btn is-primary">Αποθήκευση</button></header>
<section class="wo-card"><h2>Στοιχεία πλάνου</h2><div class="wo-grid">
<?php $in('name', 'Όνομα πλάνου', $p['name'], 'required maxlength="191"'); ?>
<label class="wo-field"><span>Τύπος χρέωσης</span><select name="mode"><?php foreach (Plans::MODES as $k => $l): ?><option value="<?php echo $k; ?>"<?php selected($p['mode'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label>
<?php $in('hours', 'Ώρες πακέτου', $p['minutes'] ? round($p['minutes'] / 60, 2) : 10, 'type="number" min="0" step="0.25" inputmode="decimal"', 'prepaid');
$in('cost', 'Τιμή προ ΦΠΑ', $p['cost'], $money, 'prepaid subscription');
$in('months', 'Διάρκεια σε μήνες', $p['months'], 'type="number" min="1" max="120"', 'subscription');
$in('rate', 'Τιμή προ ΦΠΑ', $p['rate'], $money, 'ongoing fixed', 'Ανά ώρα στο Ongoing. Στη σταθερή τιμή είναι η προτεινόμενη για κάθε εργασία.');
$in('min_minutes', 'Ελάχιστη χρέωση (λεπτά)', $p['min_minutes'], 'type="number" min="1" max="1440"', 'prepaid ongoing');
$in('step_minutes', 'Βήμα χρέωσης (λεπτά)', $p['step_minutes'], 'type="number" min="1" max="1440"', 'prepaid ongoing', 'Μετά την ελάχιστη χρέωση ο χρόνος στρογγυλεύει προς τα πάνω σε αυτό το βήμα.'); ?></div>
<label class="wo-field"><span>Περιγραφή (εμφανίζεται στο PDF)</span><textarea name="description" rows="4" placeholder="Αν μείνει κενό, γράφονται αυτόματα οι όροι του πλάνου."><?php echo esc_textarea($p['description']); ?></textarea></label>
<div class="wo-checks"><label class="wo-check"><input type="checkbox" name="active" value="1"<?php checked($p['active'], 1); ?>><span>Διαθέσιμο για νέα πακέτα</span></label></div></section>
<section class="wo-card"><h2>Τίτλοι στο PDF</h2><p class="wo-hint">Όποιος μείνει κενός παίρνει τον προεπιλεγμένο.</p><div class="wo-grid"><?php
$in('pdf_title', 'Τίτλος εγγράφου', $p['pdf_title'], 'placeholder="Αναλυτικό δελτίο εργασιών" maxlength="191"'); $in('section_title', 'Τίτλος πληροφοριών', $p['section_title'], 'placeholder="Πληροφορίες πλάνου" maxlength="191"'); $in('work_title', 'Τίτλος εργασιών', $p['work_title'], 'placeholder="Εργασίες" maxlength="191"'); ?></div></section>
</form>
<?php if ($p['id']): ?><section class="wo-card wo-danger"><span class="wo-hint">Ένα πλάνο που χρησιμοποιείται από πακέτα δεν διαγράφεται.</span><button type="button" class="wo-btn is-danger" id="wo-plan-delete">Διαγραφή πλάνου</button></section><?php endif; ?>
