<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Estimates, Settings};
$e = $estimate; $c = $e['customer']; $id = (int) $e['id'];
$in = static function (string $name, string $label, $value, string $attr = '', string $hint = '') { echo '<label class="wo-field"><span>' . esc_html($label) . '</span><input name="' . $name . '" value="' . esc_attr((string) $value) . '" ' . $attr . '>' . ($hint ? '<small>' . esc_html($hint) . '</small>' : '') . '</label>'; };
$money = 'type="number" min="0" step="0.01" inputmode="decimal"';
$name = $e['doc_title'] ?: 'Εκτίμηση κόστους';
$mail = ['to' => $c['email'], 'subject' => $name . ' ' . $e['number'] . ' – ' . Settings::get('company'),
    'body' => 'Αγαπητέ/ή ' . $c['name'] . ",\n\nσας αποστέλλουμε συνημμένη την εκτίμηση κόστους για το αίτημά σας (" . $e['number'] . "), με περιγραφή των εργασιών και τρόπους πληρωμής.\nΘα προχωρήσουμε στις εργασίες μετά την έγκρισή σας.\n\nΕίμαστε στη διάθεσή σας για οποιαδήποτε διευκρίνιση.\n\n" . Settings::get('company')];
?>
<script>window.WO.est=<?php echo wp_json_encode(['id' => $id, 'items' => $e['items'], 'plans' => (object) array_map([Estimates::class, 'from_plan'], array_column($plans, null, 'id')), 'customers' => $customers, 'mail' => $mail], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;</script>
<form id="wo-estimate" autocomplete="off">
<header class="wo-head is-sticky"><div><h1><?php echo $id ? 'Αίτημα ' . esc_html($e['number']) : 'Νέο αίτημα'; ?></h1><p id="wo-dirty"><?php echo $id ? esc_html($c['name'] . ' · ' . Estimates::STATUSES[$e['status']]) : 'Γράψε τι ζητά ο πελάτης, κάνε εκτίμηση και στείλ’ την πριν ξεκινήσει η εργασία.'; ?></p></div>
<div class="wo-actions"><?php if ($id): ?><button type="button" class="wo-btn" data-est="pdf">Λήψη PDF</button><button type="button" class="wo-btn is-soft" data-est="mail">Αποστολή εκτίμησης</button><?php endif; ?><button type="submit" class="wo-btn is-primary">Αποθήκευση</button></div></header>
<section class="wo-card"><h2>Αίτημα</h2><div class="wo-grid">
<label class="wo-field"><span>Πλάνο χρέωσης</span><select name="plan_id"><option value="0">— Χωρίς πλάνο —</option><?php foreach ($plans as $p): if ($p['active'] || $p['id'] === $e['plan_id']): ?><option value="<?php echo (int) $p['id']; ?>"<?php selected($e['plan_id'], $p['id']); ?>><?php echo esc_html($p['name']); ?></option><?php endif; endforeach; ?></select></label>
<?php $in('title', 'Θέμα', $e['title'], 'maxlength="191" placeholder="π.χ. Δεν τυπώνει ο εκτυπωτής"'); $in('estimate_date', 'Ημερομηνία', $e['estimate_date'], 'type="date" required'); ?>
<label class="wo-field"><span>Πώς ήρθε</span><select name="channel"><?php foreach (Estimates::CHANNELS as $k => $l): ?><option value="<?php echo $k; ?>"<?php selected($e['channel'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label>
<?php $in('technician', 'Τεχνικός', $e['technician'], 'maxlength="191"'); ?>
<label class="wo-field"><span>Κατάσταση</span><select name="status"><?php foreach (Estimates::STATUSES as $k => $l): ?><option value="<?php echo $k; ?>"<?php selected($e['status'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label></div>
<label class="wo-field"><span>Τι ζήτησε ο πελάτης (εμφανίζεται στην εκτίμηση)</span><textarea name="intro" rows="4"><?php echo esc_textarea($e['intro']); ?></textarea></label>
<h3>Πελάτης</h3><?php if ($customers): ?><label class="wo-field"><span>Υπάρχων πελάτης</span><select id="wo-customer"><option value="">— Επιλογή για συμπλήρωση —</option><?php foreach ($customers as $k => $x): ?><option value="<?php echo (int) $k; ?>"><?php echo esc_html($x['name']); ?></option><?php endforeach; ?></select></label><?php endif; ?>
<div class="wo-grid"><?php
$in('customer.name', 'Ονοματεπώνυμο / επωνυμία', $c['name'], 'required maxlength="191"'); $in('customer.contact', 'Υπεύθυνος επικοινωνίας', $c['contact']); $in('customer.phone', 'Τηλέφωνο', $c['phone'], 'type="tel"');
$in('customer.email', 'Email', $c['email'], 'type="email"'); $in('customer.vat_no', 'ΑΦΜ', $c['vat_no'], 'maxlength="40"'); $in('customer.address', 'Διεύθυνση', $c['address']); ?></div></section>
<section class="wo-card"><h2>Εκτίμηση κόστους</h2><p class="wo-hint">Γράψε χρόνο ή τιμή σε κάθε εργασία. Η ελάχιστη χρέωση ισχύει για κάθε γραμμή, και η τιμή αντικαθιστά τον υπολογισμό με τον χρόνο.</p><div id="wo-est-items"></div><button type="button" class="wo-btn" data-est="add">＋ Εργασία</button>
<div class="wo-est-sum" id="wo-est-sum"></div>
<details class="wo-more"><summary>Χρεώσεις, μετάβαση και ΦΠΑ</summary><?php $min = 'type="number" min="1" max="1440"'; ?><h3>Απομακρυσμένα (remote)</h3><div class="wo-grid"><?php
$in('min_cost', 'Κόστος ελάχιστης χρέωσης (€)', $e['min_cost'], $money, 'Με 0 η ελάχιστη χρέωση υπολογίζεται από το κόστος ανά ώρα.'); $in('min_minutes', 'Χρόνος ελάχιστης χρέωσης (λεπτά)', $e['min_minutes'], $min);
$in('rate', 'Κόστος ανά ώρα (€)', $e['rate'], $money); $in('step_minutes', 'Βήμα χρέωσης (λεπτά)', $e['step_minutes'], $min); ?></div>
<h3>Επιτόπου στον πελάτη (on-site)</h3><div class="wo-grid"><?php
$in('on_min_cost', 'Κόστος ελάχιστης χρέωσης (€)', $e['on_min_cost'], $money); $in('on_min_minutes', 'Χρόνος ελάχιστης χρέωσης (λεπτά)', $e['on_min_minutes'], $min);
$in('on_rate', 'Κόστος ανά ώρα (€)', $e['on_rate'], $money, 'Με 0 ισχύει το κόστος ανά ώρα των απομακρυσμένων.'); $in('on_step_minutes', 'Βήμα χρέωσης (λεπτά)', $e['on_step_minutes'], $min);
$in('travel', 'Κόστος μετάβασης ανά επίσκεψη (€)', $e['travel'], $money); $in('visits', 'Επισκέψεις', $e['visits'], 'type="number" min="0" max="100"'); $in('vat_rate', 'ΦΠΑ (%)', $e['vat_rate'], 'type="number" min="0" max="100" step="0.01"'); ?></div></details></section>
<section class="wo-card"><h2>Τρόποι πληρωμής</h2>
<div class="wo-field"><span>Κείμενο (προαιρετικό)</span><textarea name="payment" data-rich><?php echo esc_textarea($e['payment']); ?></textarea></div>
<div class="wo-checks"><label class="wo-check"><input type="checkbox" name="show_banks" value="1"<?php checked($e['show_banks'], 1); ?>><span>Τραπεζικοί λογαριασμοί</span></label></div>
<?php if (!Settings::get('banks')): ?><p class="wo-note is-bad">Δεν έχεις καταχωρίσει τραπεζικούς λογαριασμούς.<?php if (App::can_configure()): ?> <a href="<?php echo esc_url(App::url(['v' => 'settings']) . '#banks'); ?>">Προσθήκη στις Ρυθμίσεις</a><?php endif; ?></p><?php endif; ?></section>
<section class="wo-card"><h2>Έγγραφο</h2><div class="wo-grid"><?php
$in('doc_title', 'Τίτλος εγγράφου', $e['doc_title'], 'maxlength="191" placeholder="Εκτίμηση κόστους"'); $in('number', 'Αρ. αιτήματος', $e['number'], 'maxlength="60"'); $in('valid_until', 'Ισχύει έως', $e['valid_until'], 'type="date"'); ?></div>
<label class="wo-field"><span>Σημειώσεις στο έγγραφο</span><textarea name="terms" rows="3"><?php echo esc_textarea($e['terms']); ?></textarea></label>
<label class="wo-field"><span>Εσωτερικές σημειώσεις (δεν εμφανίζονται στο PDF)</span><textarea name="notes" rows="2"><?php echo esc_textarea($e['notes']); ?></textarea></label>
<div class="wo-checks"><label class="wo-check"><input type="checkbox" name="cover" value="1"<?php checked($e['cover'], 1); ?>><span>Εξώφυλλο στο PDF</span></label></div></section>
</form>
<?php if ($id): ?><section class="wo-card wo-danger"><span></span><button type="button" class="wo-btn is-danger" data-est="delete">Διαγραφή αιτήματος</button></section>
<dialog id="wo-mail" class="wo-dialog is-narrow"><form method="dialog"><div class="wo-dialog-bar"><strong>Αποστολή εκτίμησης</strong><button type="button" class="wo-close" data-close aria-label="Κλείσιμο">×</button></div><div class="wo-dialog-body"><?php if ($from = Settings::sender()[0]): ?><p class="wo-hint">Αποστολέας: <strong><?php echo esc_html($from); ?></strong></p><?php endif; ?>
<label class="wo-field"><span>Προς (έως 5, με κόμμα)</span><input name="to" required></label><label class="wo-field"><span>Θέμα</span><input name="subject" required></label><label class="wo-field"><span>Μήνυμα</span><textarea name="body" rows="10"></textarea></label><p class="wo-hint">Το έγγραφο επισυνάπτεται αυτόματα σε PDF.</p><button type="submit" class="wo-btn is-primary">Αποστολή</button></div></form></dialog><?php endif; ?>
