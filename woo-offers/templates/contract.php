<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Contracts, Offer, Settings};
$c = $contract; $u = $c['customer']; $id = (int) $c['id'];
$in = static function (string $name, string $label, $value, string $attr = '', string $hint = '') { echo '<label class="wo-field"><span>' . esc_html($label) . '</span><input name="' . $name . '" value="' . esc_attr((string) $value) . '" ' . $attr . '>' . ($hint ? '<small>' . esc_html($hint) . '</small>' : '') . '</label>'; };
$options = static function (array $o) { foreach ($o as $k => $l) echo '<option value="' . esc_attr($k) . '">' . esc_html(is_array($l) ? $l[0] : $l) . '</option>'; };
$name = Contracts::month_name($month);
$mail = ['to' => $u['email'], 'subject' => 'Αναφορά συντήρησης ' . $name . ' – ' . Settings::get('company'),
    'body' => 'Αγαπητέ/ή ' . ($u['contact'] ?: $u['name']) . ",\n\nσας αποστέλλουμε συνημμένη την αναφορά με τις εργασίες συντήρησης που έγιναν " . Contracts::in_month($month) . ".\n\nΕίμαστε στη διάθεσή σας για οποιαδήποτε διευκρίνιση.\n\n" . Settings::get('company')];
?>
<script<?php echo \WooOffers\App::nonce(); ?>>window.WO.con=<?php echo wp_json_encode(['id' => $id, 'month' => $month, 'day' => Contracts::day($month), 'routine' => $c['routine'], 'categories' => array_map(static fn($x) => $x[0], Contracts::CATEGORIES), 'mail' => $mail], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;</script>
<header class="wo-head is-sticky"><div><h1><?php echo $id ? 'Συμβόλαιο ' . esc_html($c['number']) : 'Νέο συμβόλαιο συντήρησης'; ?></h1><p id="wo-dirty"><?php echo $id ? esc_html($u['name'] . ($c['title'] !== '' ? ' · ' . $c['title'] : '')) : 'Οι εργασίες κάθε μήνα προστίθενται μετά την αποθήκευση.'; ?></p></div>
<div class="wo-actions"><?php if ($id): ?><button type="button" class="wo-btn" data-task="<?php echo esc_attr(wp_json_encode(WooOffers\Clients::task('contract', $id, $c['number'], $c['title']), JSON_UNESCAPED_UNICODE)); ?>">＋ Εργασία</button><button type="button" class="wo-btn" data-con="pdf">Λήψη PDF</button><button type="button" class="wo-btn" data-con="mail">Αποστολή με email</button><?php endif; ?><button type="submit" form="wo-contract" class="wo-btn is-primary">Αποθήκευση</button></div></header>
<?php if ($id): $to = static fn(int $by): string => esc_url(App::url(['v' => 'contract', 'id' => $id, 'm' => Contracts::shift($month, $by)])); ?>
<nav class="wo-month" aria-label="Μήνας"><a class="wo-btn" href="<?php echo $to(-1); ?>" aria-label="Προηγούμενος μήνας">‹</a><h2><?php echo esc_html($name); ?></h2><a class="wo-btn" href="<?php echo $to(1); ?>" aria-label="Επόμενος μήνας">›</a><span class="wo-status<?php echo $report['sent_at'] ? ' is-accepted' : ''; ?>" id="wo-sent"><?php echo $report['sent_at'] ? 'Στάλθηκε ' . esc_html(Offer::dmy(substr($report['sent_at'], 0, 10))) : 'Δεν έχει σταλεί'; ?></span></nav>
<div id="wo-monthly"><?php require __DIR__ . '/_month.php'; ?></div>
<section class="wo-card" id="wo-report"><h2>Κείμενα αναφοράς</h2><p class="wo-hint">Για την αναφορά αυτού του μήνα. Αποθηκεύονται αυτόματα.</p><div class="wo-two">
<label class="wo-field"><span>Σύνοψη μήνα</span><textarea name="summary" rows="4" placeholder="Αν μείνει κενό, μπαίνει ένα σύντομο έτοιμο κείμενο."><?php echo esc_textarea($report['summary']); ?></textarea></label>
<label class="wo-field"><span>Προτάσεις και επόμενα βήματα</span><textarea name="next" rows="4" placeholder="π.χ. Προτείνουμε αντικατάσταση του UPS."><?php echo esc_textarea($report['next']); ?></textarea></label></div></section>
<?php endif; ?>
<form id="wo-contract" autocomplete="off">
<section class="wo-card"><h2>Στοιχεία συμβολαίου</h2><div class="wo-grid"><?php
$in('number', 'Αρ. συμβολαίου', $c['number'], 'maxlength="60"'); $in('start_date', 'Ημερομηνία έναρξης', $c['start_date'], 'type="date" required'); $in('fee', 'Μηνιαία αξία προ ΦΠΑ', $c['fee'], 'type="number" min="0" step="0.01" inputmode="decimal"', 'Δεν εμφανίζεται στην αναφορά.'); ?>
<label class="wo-field"><span>Κατάσταση</span><select name="status"><?php foreach (Contracts::STATUSES as $k => $l): ?><option value="<?php echo $k; ?>"<?php selected($c['status'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label>
<?php $in('title', 'Τίτλος (προαιρετικό)', $c['title'], 'maxlength="191" placeholder="π.χ. Συντήρηση γραφείου Αθήνας"'); ?></div>
<label class="wo-field"><span>Τι καλύπτει (εμφανίζεται στην αναφορά)</span><textarea name="covers" rows="3" placeholder="π.χ. 1 server, 12 υπολογιστές, δίκτυο και εκτυπωτές"><?php echo esc_textarea($c['covers']); ?></textarea></label>
<h3>Πελάτης</h3><div class="wo-grid"><?php
echo '<input type="hidden" name="client_id" value="' . (int) ($client_id ?? 0) . '">';
$in('customer.name', 'Ονοματεπώνυμο / επωνυμία', $u['name'], 'required maxlength="191"'); $in('customer.vat_no', 'ΑΦΜ', $u['vat_no'], 'maxlength="40"'); $in('customer.contact', 'Υπεύθυνος επικοινωνίας', $u['contact']);
$in('customer.address', 'Διεύθυνση', $u['address']); $in('customer.phone', 'Τηλέφωνο', $u['phone'], 'type="tel"'); $in('customer.email', 'Email', $u['email'], 'type="email"'); ?></div>
<div class="wo-checks"><label class="wo-check"><input type="checkbox" name="show_time" value="1"<?php checked($c['show_time'], 1); ?>><span>Εμφάνιση χρόνου στην αναφορά</span></label><label class="wo-check"><input type="checkbox" name="cover" value="1"<?php checked($c['cover'], 1); ?>><span>Εξώφυλλο στο PDF</span></label></div></section>
<section class="wo-card"><h2>Πάγιες εργασίες κάθε μήνα</h2><p class="wo-hint">Με το κουμπί «Πάγιες εργασίες» μπαίνουν όλες μαζί στον μήνα ως εκκρεμείς, και τις σημειώνεις μία μία όταν γίνουν.</p><div id="wo-routine"></div><button type="button" class="wo-btn" data-con="add">＋ Πάγια εργασία</button></section>
<section class="wo-card"><label class="wo-field"><span>Εσωτερικές σημειώσεις (δεν εμφανίζονται στο PDF)</span><textarea name="notes" rows="3"><?php echo esc_textarea($c['notes']); ?></textarea></label></section>
</form>
<?php if ($id): ?>
<section class="wo-card wo-danger"><span></span><button type="button" class="wo-btn is-danger" data-con="delete">Διαγραφή συμβολαίου</button></section>
<dialog id="wo-workbox" class="wo-dialog is-narrow"><form method="dialog"><div class="wo-dialog-bar"><strong id="wo-work-title">Νέα εργασία</strong><button type="button" class="wo-close" data-close aria-label="Κλείσιμο">×</button></div><div class="wo-dialog-body"><input type="hidden" name="id">
<label class="wo-field"><span>Εργασία</span><input name="title" required maxlength="191"></label>
<div class="wo-grid"><label class="wo-field"><span>Ημερομηνία</span><input type="date" name="work_date" required></label><label class="wo-field"><span>Κατηγορία</span><select name="category"><?php $options(Contracts::CATEGORIES); ?></select></label>
<label class="wo-field"><span>Τρόπος</span><select name="place"><option value="remote">Απομακρυσμένα (remote)</option><option value="onsite">Επιτόπου (on-site)</option></select></label><label class="wo-field"><span>Κατάσταση</span><select name="status"><?php $options(Contracts::WORK); ?></select></label>
<label class="wo-field"><span>Διάρκεια σε λεπτά (προαιρετικά)</span><input type="number" name="minutes" min="0" max="100000" step="1"></label></div>
<label class="wo-field"><span>Τι έγινε (εμφανίζεται στην αναφορά)</span><textarea name="description" rows="4"></textarea></label><button type="submit" class="wo-btn is-primary">Αποθήκευση εργασίας</button></div></form></dialog>
<dialog id="wo-mail" class="wo-dialog is-narrow"><form method="dialog"><div class="wo-dialog-bar"><strong>Αποστολή αναφοράς <?php echo esc_html($name); ?></strong><button type="button" class="wo-close" data-close aria-label="Κλείσιμο">×</button></div><div class="wo-dialog-body"><p class="wo-note is-bad" id="wo-mail-planned" hidden></p><?php if ($from = Settings::sender()[0]): ?><p class="wo-hint">Αποστολέας: <strong><?php echo esc_html($from); ?></strong></p><?php endif; ?>
<label class="wo-field"><span>Προς (έως 5, με κόμμα)</span><input name="to" required></label><label class="wo-field"><span>Θέμα</span><input name="subject" required></label><label class="wo-field"><span>Μήνυμα</span><textarea name="body" rows="9"></textarea></label><p class="wo-hint">Η αναφορά επισυνάπτεται αυτόματα σε PDF.</p><button type="submit" class="wo-btn is-primary">Αποστολή</button></div></form></dialog>
<?php endif; ?>
