<?php
defined('ABSPATH') || exit;
use WooOffers\{Offer, Settings};
$e = $estimate; $c = $e['customer']; $id = (int) $e['id'];
$in = static function (string $name, string $label, $value, string $attr = '', string $hint = '') { echo '<label class="wo-field"><span>' . esc_html($label) . '</span><input name="' . $name . '" value="' . esc_attr((string) $value) . '" ' . $attr . '>' . ($hint ? '<small>' . esc_html($hint) . '</small>' : '') . '</label>'; };
$money = 'type="number" min="0" step="0.01" inputmode="decimal"';
$name = $e['doc_title'] ?: 'Εκτίμηση κόστους';
$mail = ['to' => $c['email'], 'subject' => $name . ' ' . $e['number'] . ' – ' . Settings::get('company'),
    'body' => 'Αγαπητέ/ή ' . $c['name'] . ",\n\nσας αποστέλλουμε συνημμένη μια πρώτη εκτίμηση κόστους για το αίτημά σας (" . $e['number'] . ").\nΘα προχωρήσουμε στις εργασίες μετά την έγκρισή σας.\n\nΕίμαστε στη διάθεσή σας για οποιαδήποτε διευκρίνιση.\n\n" . Settings::get('company')];
?>
<script>window.WO.est=<?php echo wp_json_encode(['id' => $id, 'items' => $e['items'], 'packages' => (object) $sources, 'mail' => $mail], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;</script>
<form id="wo-estimate" autocomplete="off">
<header class="wo-head is-sticky"><div><h1><?php echo $id ? 'Εκτίμηση ' . esc_html($e['number']) : 'Νέα εκτίμηση κόστους'; ?></h1><p id="wo-dirty"><?php echo $id ? esc_html($c['name']) : 'Για αιτήματα εκτός προπληρωμένου ή συνδρομητικού πλάνου.'; ?></p></div>
<div class="wo-actions"><?php if ($id): ?><button type="button" class="wo-btn" data-est="pdf">Λήψη PDF</button><button type="button" class="wo-btn" data-est="mail">Αποστολή με email</button><?php endif; ?><button type="submit" class="wo-btn is-primary">Αποθήκευση</button></div></header>
<section class="wo-card"><h2>Πελάτης</h2>
<label class="wo-field"><span>Πακέτο πελάτη (προαιρετικό)</span><select name="package_id"><option value="0">— Χωρίς πακέτο —</option><?php foreach ($sources as $k => $p): ?><option value="<?php echo (int) $k; ?>"<?php selected($e['package_id'], $k); ?>><?php echo esc_html($p['customer']['name'] . ' — ' . $p['package']); ?></option><?php endforeach; ?></select><small>Με την επιλογή συμπληρώνονται τα στοιχεία του πελάτη και οι χρεώσεις του πλάνου του.</small></label>
<div class="wo-grid"><?php
$in('customer.name', 'Ονοματεπώνυμο / επωνυμία', $c['name'], 'required maxlength="191"'); $in('customer.vat_no', 'ΑΦΜ', $c['vat_no'], 'maxlength="40"'); $in('customer.contact', 'Υπεύθυνος επικοινωνίας', $c['contact']);
$in('customer.address', 'Διεύθυνση', $c['address']); $in('customer.phone', 'Τηλέφωνο', $c['phone'], 'type="tel"'); $in('customer.email', 'Email', $c['email'], 'type="email"'); ?></div></section>
<section class="wo-card"><h2>Έγγραφο</h2><div class="wo-grid"><?php
$in('doc_title', 'Τίτλος εγγράφου', $e['doc_title'], 'maxlength="191" placeholder="Εκτίμηση κόστους"'); $in('number', 'Αριθμός', $e['number'], 'maxlength="60"'); $in('estimate_date', 'Ημερομηνία', $e['estimate_date'], 'type="date" required'); $in('valid_until', 'Ισχύει έως', $e['valid_until'], 'type="date"'); ?>
<label class="wo-field"><span>Κατάσταση</span><select name="status"><?php foreach (Offer::STATUSES as $k => $l): ?><option value="<?php echo $k; ?>"<?php selected($e['status'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label>
<?php $in('title', 'Θέμα αιτήματος', $e['title'], 'maxlength="191" placeholder="π.χ. Μεταφορά ιστοσελίδας"'); ?></div>
<label class="wo-field"><span>Περιγραφή αιτήματος</span><textarea name="intro" rows="3"><?php echo esc_textarea($e['intro']); ?></textarea></label></section>
<section class="wo-card"><h2>Τρόπος χρέωσης (προ ΦΠΑ)</h2><div class="wo-grid"><?php
$in('min_cost', 'Κόστος ελάχιστης χρέωσης (€)', $e['min_cost'], $money, 'Με 0 η ελάχιστη χρέωση υπολογίζεται από το κόστος ανά ώρα.'); $in('min_minutes', 'Χρόνος ελάχιστης χρέωσης (λεπτά)', $e['min_minutes'], 'type="number" min="1" max="1440"');
$in('rate', 'Κόστος ανά ώρα (€)', $e['rate'], $money); $in('step_minutes', 'Βήμα χρέωσης (λεπτά)', $e['step_minutes'], 'type="number" min="1" max="1440"'); $in('vat_rate', 'ΦΠΑ (%)', $e['vat_rate'], 'type="number" min="0" max="100" step="0.01"'); ?></div></section>
<section class="wo-card"><h2>Εργασίες</h2><p class="wo-hint">Η ελάχιστη χρέωση ισχύει για κάθε γραμμή. Αν γράψεις τιμή, αντικαθιστά τον υπολογισμό με τον χρόνο.</p><div id="wo-est-items"></div><button type="button" class="wo-btn" data-est="add">＋ Εργασία</button>
<div class="wo-est-sum" id="wo-est-sum"></div></section>
<section class="wo-card"><label class="wo-field"><span>Σημειώσεις στο έγγραφο</span><textarea name="terms" rows="3"><?php echo esc_textarea($e['terms']); ?></textarea></label>
<label class="wo-field"><span>Εσωτερικές σημειώσεις (δεν εμφανίζονται στο PDF)</span><textarea name="notes" rows="2"><?php echo esc_textarea($e['notes']); ?></textarea></label>
<div class="wo-checks"><label class="wo-check"><input type="checkbox" name="show_banks" value="1"<?php checked($e['show_banks'], 1); ?>><span>Τραπεζικοί λογαριασμοί</span></label><label class="wo-check"><input type="checkbox" name="cover" value="1"<?php checked($e['cover'], 1); ?>><span>Εξώφυλλο στο PDF</span></label></div></section>
</form>
<?php if ($id): ?><section class="wo-card wo-danger"><span></span><button type="button" class="wo-btn is-danger" data-est="delete">Διαγραφή εκτίμησης</button></section>
<dialog id="wo-mail" class="wo-dialog is-narrow"><form method="dialog"><div class="wo-dialog-bar"><strong>Αποστολή με email</strong><button type="button" class="wo-close" data-close aria-label="Κλείσιμο">×</button></div><div class="wo-dialog-body"><?php if ($from = Settings::sender()[0]): ?><p class="wo-hint">Αποστολέας: <strong><?php echo esc_html($from); ?></strong></p><?php endif; ?>
<label class="wo-field"><span>Προς (έως 5, με κόμμα)</span><input name="to" required></label><label class="wo-field"><span>Θέμα</span><input name="subject" required></label><label class="wo-field"><span>Μήνυμα</span><textarea name="body" rows="10"></textarea></label><p class="wo-hint">Το έγγραφο επισυνάπτεται αυτόματα σε PDF.</p><button type="submit" class="wo-btn is-primary">Αποστολή</button></div></form></dialog><?php endif; ?>
