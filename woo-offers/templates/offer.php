<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Offer, Products, Settings};
$o = $offer; $c = $o['customer']; $id = (int) $o['id'];
$items = $o['items'];
foreach ($items as &$i) $i['thumb'] = Products::thumb((int) $i['img']);
unset($i);
$vars = Offer::vars($o);
$in = static function (string $name, string $label, string $value, string $attr = '') { echo '<label class="wo-field"><span>' . esc_html($label) . '</span><input name="' . $name . '" value="' . esc_attr($value) . '" ' . $attr . '></label>'; };
$check = static function (string $name, string $label) use ($o) { echo '<label class="wo-check"><input type="checkbox" name="' . $name . '" value="1"' . checked($o[$name], 1, false) . '><span>' . esc_html($label) . '</span></label>'; };
?>
<script<?php echo \WooOffers\App::nonce(); ?>>window.WO.offer=<?php echo wp_json_encode(['id' => $id, 'items' => $items, 'vat' => (float) Settings::get('vat_rate'), 'shopIncl' => Settings::shop_incl(), 'mail' => ['subject' => Settings::get('mail_subject'), 'body' => Settings::get('mail_body')], 'company' => Settings::get('company')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;</script>
<form id="wo-offer" autocomplete="off">
<header class="wo-head is-sticky"><div><h1><?php echo $id ? 'Προσφορά ' . esc_html($o['number']) : 'Νέα προσφορά'; ?></h1><p id="wo-dirty"><?php echo $id ? esc_html($c['name']) : 'Προσθέστε προϊόντα, ελέγξτε τις τιμές και αποθηκεύστε.'; ?></p></div>
<div class="wo-actions"><button type="button" class="wo-btn" data-act="preview">Προεπισκόπηση</button><?php if ($id): ?><button type="button" class="wo-btn" data-task="<?php echo esc_attr(wp_json_encode(WooOffers\Clients::task('offer', $id, $o['number'], $o['title']), JSON_UNESCAPED_UNICODE)); ?>">＋ Εργασία</button><button type="button" class="wo-btn" data-act="pdf">Λήψη PDF</button><button type="button" class="wo-btn" data-act="mail">Αποστολή με email</button><?php endif; ?><button type="submit" class="wo-btn is-primary">Αποθήκευση</button></div></header>
<section class="wo-card"><h2>Στοιχεία προσφοράς</h2><div class="wo-grid">
<?php $in('number', 'Αρ. προσφοράς', $o['number'], 'maxlength="60"'); $in('code', 'Κωδικός προσφοράς (προαιρετικό)', $o['code'], 'maxlength="60"'); $in('offer_date', 'Ημερομηνία', $o['offer_date'], 'type="date" required'); $in('valid_until', 'Ισχύει έως', $o['valid_until'], 'type="date"'); ?>
<label class="wo-field"><span>Κατάσταση</span><select name="status"><?php foreach (Offer::STATUSES as $k => $l): ?><option value="<?php echo esc_attr($k); ?>"<?php selected($o['status'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label>
<?php $in('title', 'Έργο / τίτλος (προαιρετικό)', $o['title'], 'maxlength="191"'); ?></div>
<h3>Πελάτης</h3><div class="wo-grid"><?php
echo '<input type="hidden" name="client_id" value="' . (int) ($client_id ?? 0) . '">';
$in('customer.name', 'Ονοματεπώνυμο / επωνυμία', $c['name'], 'required maxlength="191"'); $in('customer.vat_no', 'ΑΦΜ', $c['vat_no'], 'maxlength="40"'); $in('customer.contact', 'Υπεύθυνος επικοινωνίας', $c['contact']);
$in('customer.address', 'Διεύθυνση', $c['address']); $in('customer.phone', 'Τηλέφωνο', $c['phone'], 'type="tel"'); $in('customer.email', 'Email', $c['email'], 'type="email"'); ?></div></section>

<section class="wo-card"><div class="wo-cardbar"><h2>Προϊόντα</h2><div class="wo-actions"><label class="wo-inline">Τιμές <select name="incl"><option value="1"<?php selected($o['incl'], 1); ?>>με ΦΠΑ</option><option value="0"<?php selected($o['incl'], 0); ?>>προ ΦΠΑ</option></select></label><button type="button" class="wo-btn is-small" data-act="discount">Έκπτωση σε όλα</button><button type="button" class="wo-btn is-small" data-act="refresh">Ενημέρωση τιμών</button></div></div>
<div id="wo-items"></div>
<div class="wo-additems"><button type="button" class="wo-btn is-primary" data-act="pick">＋ Προϊόντα από το κατάστημα</button><button type="button" class="wo-btn" data-act="blank">＋ Ελεύθερη γραμμή</button></div>
<div class="wo-totals" id="wo-totals"></div></section>

<section class="wo-card"><h2>Κείμενα εγγράφου</h2><p class="wo-hint">Μεταβλητές: <?php foreach (array_keys($vars) as $k) echo '<code>' . esc_html($k) . '</code> '; ?>Όποιο κείμενο μείνει κενό δεν εμφανίζεται στο PDF.</p>
<?php $in('doc_title', 'Τίτλος εγγράφου', $o['doc_title']); ?>
<div class="wo-field"><span>Εισαγωγή</span><textarea name="intro" data-rich><?php echo esc_textarea($o['intro']); ?></textarea></div>
<div class="wo-field"><span>Τρόπος πληρωμής</span><textarea name="payment" data-rich><?php echo esc_textarea($o['payment']); ?></textarea></div>
<div class="wo-field"><span>Όροι προσφοράς</span><textarea name="terms" data-rich><?php echo esc_textarea($o['terms']); ?></textarea></div></section>

<section class="wo-card"><h2>Εμφάνιση στο PDF</h2><div class="wo-checks"><?php $check('cover', 'Εξώφυλλο'); $check('show_images', 'Φωτογραφίες'); $check('show_sku', 'Κωδικοί προϊόντων'); $check('show_desc', 'Περιγραφές'); $check('show_links', 'Σύνδεσμος προς το προϊόν'); $check('show_banks', 'Τραπεζικοί λογαριασμοί'); ?></div><div class="wo-places"><?php foreach (['sum' => 'Οικονομική σύνοψη', 'banks' => 'Τραπεζικοί λογαριασμοί'] as $k => $l): ?><div class="wo-place"><strong><?php echo $l; ?></strong><?php $check($k . '_brk', 'Σε νέα σελίδα στο PDF'); ?><label class="wo-gap"><span>Απόσταση από πάνω (mm)</span><input type="number" min="0" max="200" step="1" name="<?php echo $k; ?>_gap" value="<?php echo esc_attr((string) $o[$k . '_gap']); ?>"></label></div><?php endforeach; ?></div></section>
<section class="wo-card"><label class="wo-field"><span>Εσωτερικές σημειώσεις (δεν εμφανίζονται στο PDF)</span><textarea name="notes" rows="3"><?php echo esc_textarea($o['notes']); ?></textarea></label></section>
</form>
<?php if ($id): ?><section class="wo-card wo-danger"><button type="button" class="wo-btn" data-act="duplicate">Αντίγραφο ως νέα προσφορά</button><button type="button" class="wo-btn is-danger" data-act="delete">Διαγραφή προσφοράς</button></section><?php endif; ?>

<dialog id="wo-picker" class="wo-dialog"><div class="wo-dialog-bar"><strong>Προϊόντα καταστήματος</strong><span id="wo-picked"></span><button type="button" class="wo-close" data-close aria-label="Κλείσιμο">×</button></div>
<div class="wo-pick-filter"><input type="search" id="wo-q" placeholder="Όνομα ή κωδικός (SKU)" aria-label="Αναζήτηση προϊόντων"><select id="wo-cat" aria-label="Κατηγορία"><option value="0">Όλες οι κατηγορίες</option><?php foreach (Products::categories() as [$tid, $n]): ?><option value="<?php echo (int) $tid; ?>"><?php echo esc_html($n); ?></option><?php endforeach; ?></select></div>
<div class="wo-pick-list" id="wo-results"></div></dialog>
<dialog id="wo-preview" class="wo-dialog is-tall"><div class="wo-dialog-bar"><strong>Προεπισκόπηση</strong><span>Με τις τρέχουσες αλλαγές, χωρίς αποθήκευση.</span><button type="button" class="wo-close" data-close aria-label="Κλείσιμο">×</button></div><div class="wo-preview-body"><p>Δημιουργία PDF…</p><iframe title="Προεπισκόπηση PDF"></iframe></div></dialog>
<dialog id="wo-mail" class="wo-dialog is-narrow"><form method="dialog"><div class="wo-dialog-bar"><strong>Αποστολή με email</strong><button type="button" class="wo-close" data-close aria-label="Κλείσιμο">×</button></div><div class="wo-dialog-body">
<?php if ($from = \WooOffers\Settings::sender()[0]): ?><p class="wo-hint">Αποστολέας: <strong><?php echo esc_html($from); ?></strong></p><?php endif; ?><label class="wo-field"><span>Προς (έως 5, με κόμμα)</span><input name="to" required></label><label class="wo-field"><span>Θέμα</span><input name="subject" required></label><label class="wo-field"><span>Μήνυμα</span><textarea name="body" rows="9"></textarea></label><p class="wo-hint">Το PDF επισυνάπτεται αυτόματα.</p><button type="submit" class="wo-btn is-primary">Αποστολή</button></div></form></dialog>
