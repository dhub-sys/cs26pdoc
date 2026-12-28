<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Offer, Packages, Plans, Settings};
$p = $package; $c = $p['customer']; $id = (int) $p['id'];
$in = static function (string $name, string $label, $value, string $attr = '') { echo '<label class="wo-field"><span>' . esc_html($label) . '</span><input name="' . $name . '" value="' . esc_attr((string) $value) . '" ' . $attr . '></label>'; };
$locked = $id && $entries;
$mail = ['to' => $c['email'], 'subject' => 'Αναφορά πακέτου ' . $p['number'] . ' – ' . Settings::get('company'),
    'body' => 'Αγαπητέ/ή ' . $c['name'] . ",\n\nσας αποστέλλουμε συνημμένη την αναφορά του πακέτου " . $p['number'] . " με τις εργασίες έως σήμερα.\n\nΕίμαστε στη διάθεσή σας για οποιαδήποτε διευκρίνιση.\n\n" . Settings::get('company')];
$terms = array_intersect_key($p, array_flip(Packages::TERMS)) + ['hourly' => $id ? Plans::hourly($p) : 0];
?>
<script<?php echo \WooOffers\App::nonce(); ?>>window.WO.pack=<?php echo wp_json_encode(['id' => $id, 'terms' => $terms, 'mail' => $mail, 'today' => wp_date('Y-m-d')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;</script>
<form id="wo-package" autocomplete="off">
<header class="wo-head is-sticky"><div><h1><?php echo $id ? 'Πακέτο ' . esc_html($p['number']) : 'Νέο πακέτο'; ?></h1><p id="wo-dirty"><?php echo $id ? esc_html($c['name'] . ' · ' . ($p['title'] ?: $p['plan_name'])) : 'Επιλέξτε πλάνο και πελάτη. Οι εργασίες προστίθενται μετά την αποθήκευση.'; ?></p></div>
<div class="wo-actions"><?php if ($id): ?><button type="button" class="wo-btn" data-task="<?php echo esc_attr(wp_json_encode(WooOffers\Clients::task('package', $id, $p['number'], $p['title']), JSON_UNESCAPED_UNICODE)); ?>">＋ Εργασία</button><button type="button" class="wo-btn" data-pack="pdf">Λήψη PDF</button><button type="button" class="wo-btn" data-pack="mail">Αποστολή με email</button><?php endif; ?><button type="submit" class="wo-btn is-primary">Αποθήκευση</button></div></header>
<?php if ($id): ?><div id="wo-work"><?php require __DIR__ . '/_work.php'; ?></div><?php endif; ?>
<?php if (!$plans): ?><section class="wo-card"><p>Χρειάζεται πρώτα ένα πλάνο. <a href="<?php echo esc_url(App::url(['v' => 'plan'])); ?>">Δημιουργία πλάνου</a></p></section><?php endif; ?>
<section class="wo-card"><h2>Στοιχεία πακέτου</h2><div class="wo-grid">
<label class="wo-field"><span>Πλάνο</span><select name="plan_id" required<?php echo $locked ? ' disabled' : ''; ?>><option value="">— Επιλογή —</option><?php foreach ($plans as $pl): ?><option value="<?php echo (int) $pl['id']; ?>"<?php selected($p['plan_id'], $pl['id']); ?>><?php echo esc_html($id && $p['plan_id'] === $pl['id'] ? $p['plan_name'] : $pl['name'] . ' — ' . Plans::terms($pl)); ?></option><?php endforeach; ?></select><?php if ($locked): ?><small>Δεν αλλάζει όταν υπάρχουν εργασίες.</small><?php endif; ?></label>
<?php if ($locked): ?><input type="hidden" name="plan_id" value="<?php echo (int) $p['plan_id']; ?>"><?php endif; ?>
<?php $in('number', 'Αρ. πακέτου', $p['number'], 'maxlength="60"'); $in('start_date', 'Ημερομηνία αγοράς / έναρξης', $p['start_date'], 'type="date" required'); ?>
<label class="wo-field"><span>Κατάσταση</span><select name="status"><?php foreach (Packages::STATUSES as $k => $l): ?><option value="<?php echo $k; ?>"<?php selected($p['status'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label>
<?php $in('title', 'Τίτλος πακέτου (προαιρετικό)', $p['title'], 'maxlength="191" placeholder="Αν μείνει κενό: το όνομα του πλάνου"'); $in('covers', 'Καλύπτει (υπολογιστές / υπηρεσίες)', $p['covers'], 'maxlength="500"'); $in('vat_rate', 'ΦΠΑ (%)', $p['vat_rate'], 'type="number" min="0" max="100" step="0.01"'); ?></div>
<?php if ($id): ?><p class="wo-hint">Όροι του πακέτου (προ ΦΠΑ): <?php echo esc_html(Plans::MODES[$p['mode']] . ' · ' . Plans::terms($p)); ?></p><?php endif; ?>
<label class="wo-field"><span>Περιγραφή (εμφανίζεται στο PDF)</span><textarea name="description" rows="3" placeholder="Αν μείνει κενό, παίρνει την περιγραφή του πλάνου."><?php echo esc_textarea($p['description']); ?></textarea></label>
<h3>Πελάτης</h3><div class="wo-grid"><?php
echo '<input type="hidden" name="client_id" value="' . (int) ($client_id ?? 0) . '">';
$in('customer.name', 'Ονοματεπώνυμο / επωνυμία', $c['name'], 'required maxlength="191"'); $in('customer.vat_no', 'ΑΦΜ', $c['vat_no'], 'maxlength="40"'); $in('customer.contact', 'Υπεύθυνος επικοινωνίας', $c['contact']);
$in('customer.address', 'Διεύθυνση', $c['address']); $in('customer.phone', 'Τηλέφωνο', $c['phone'], 'type="tel"'); $in('customer.email', 'Email', $c['email'], 'type="email"'); ?></div>
<div class="wo-checks"><label class="wo-check"><input type="checkbox" name="cover" value="1"<?php checked($p['cover'], 1); ?>><span>Εξώφυλλο στο PDF</span></label></div></section>
<section class="wo-card"><label class="wo-field"><span>Εσωτερικές σημειώσεις (δεν εμφανίζονται στο PDF)</span><textarea name="notes" rows="3"><?php echo esc_textarea($p['notes']); ?></textarea></label></section>
</form>
<?php if ($id): ?>
<section class="wo-card wo-danger"><span></span><button type="button" class="wo-btn is-danger" data-pack="delete">Διαγραφή πακέτου</button></section>
<dialog id="wo-entry" class="wo-dialog is-narrow"><form method="dialog"><div class="wo-dialog-bar"><strong id="wo-entry-title">Νέα εργασία</strong><button type="button" class="wo-close" data-close aria-label="Κλείσιμο">×</button></div><div class="wo-dialog-body"><input type="hidden" name="id">
<div class="wo-grid"><label class="wo-field"><span>Ημερομηνία</span><input type="date" name="work_date" required></label>
<label class="wo-field"><span>Διάρκεια σε λεπτά<?php echo in_array($p['mode'], ['subscription', 'fixed'], true) ? ' (ενημερωτικά)' : ''; ?></span><input type="number" name="minutes" min="<?php echo in_array($p['mode'], ['subscription', 'fixed'], true) ? 0 : 1; ?>" max="100000" step="1" required></label>
<label class="wo-field"><span>Τρόπος</span><select name="place"><option value="remote">Απομακρυσμένα (remote)</option><option value="onsite">Επιτόπου (on-site)</option></select></label>
<?php if ($p['mode'] === 'fixed'): ?><label class="wo-field"><span>Τιμή προ ΦΠΑ</span><input type="number" name="price" min="0" step="0.01" inputmode="decimal" required></label><?php endif; ?></div>
<?php if (Packages::has_travel($p)): ?><label class="wo-check" id="wo-travel" hidden><input type="checkbox" name="travel" value="1"><span>Με μετάβαση (<?php echo esc_html($p['mode'] === 'prepaid' ? $p['travel_minutes'] . '′' : Offer::money($p['travel'])); ?>)</span></label><?php endif; ?>
<label class="wo-field"><span>Αίτημα / εργασία</span><input name="title" required maxlength="191"></label><label class="wo-field"><span>Περιγραφή (προαιρετικά)</span><textarea name="description" rows="4"></textarea></label>
<p class="wo-hint" id="wo-charge"></p><button type="submit" class="wo-btn is-primary">Αποθήκευση εργασίας</button></div></form></dialog>
<dialog id="wo-mail" class="wo-dialog is-narrow"><form method="dialog"><div class="wo-dialog-bar"><strong>Αποστολή με email</strong><button type="button" class="wo-close" data-close aria-label="Κλείσιμο">×</button></div><div class="wo-dialog-body">
<?php if ($from = \WooOffers\Settings::sender()[0]): ?><p class="wo-hint">Αποστολέας: <strong><?php echo esc_html($from); ?></strong></p><?php endif; ?><label class="wo-field"><span>Προς (έως 5, με κόμμα)</span><input name="to" required></label><label class="wo-field"><span>Θέμα</span><input name="subject" required></label><label class="wo-field"><span>Μήνυμα</span><textarea name="body" rows="9"></textarea></label><p class="wo-hint">Η αναφορά επισυνάπτεται αυτόματα σε PDF.</p><button type="submit" class="wo-btn is-primary">Αποστολή</button></div></form></dialog>
<?php endif; ?>
