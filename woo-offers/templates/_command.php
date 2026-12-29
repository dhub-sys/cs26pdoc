<?php
defined('ABSPATH') || exit;
use WooOffers\App;
$new = static fn(string $t, array $to, string $h = ''): array => ['g' => 'Δημιουργία', 't' => $t, 'h' => $h, 'u' => App::url($to)];
$commands = [$new('Νέα εργασία', ['v' => 'tasks', 'new' => 'task'], 'ανάθεση σε χειριστή'), $new('Νέο ραντεβού', ['v' => 'calendar', 'new' => 'appointment']), $new('Νέο τηλεφώνημα', ['v' => 'calendar', 'p' => 'notes', 'note' => 'call'], 'σημείωση με στοιχεία επαφής'), $new('Νέα σημείωση', ['v' => 'calendar', 'p' => 'notes', 'note' => 'note'], 'στη σημερινή ημέρα'), $new('Νέα προσφορά', ['v' => 'offer'], 'προϊόντα από το κατάστημα'), $new('Νέο αίτημα πελάτη', ['v' => 'estimate'], 'εκτίμηση κόστους'), $new('Νέος πελάτης', ['v' => 'client']), $new('Νέα υπηρεσία πελάτη', ['v' => 'renewals', 'new' => 'service'], 'antivirus, MS Office, άδειες λογισμικού'), $new('Νέο πακέτο', ['v' => 'package'], 'προπληρωμένες ώρες ή συνδρομή'), $new('Νέο συμβόλαιο συντήρησης', ['v' => 'contract']), $new('Νέο πλάνο', ['v' => 'plan'])];
$commands[0]['task'] = ['kind' => 'task'];
$commands[1]['task'] = ['kind' => 'appointment'];
$go = static function (string $t, array $to, string $h = '', string $hash = '') use (&$commands) { $commands[] = ['g' => 'Σελίδες', 't' => $t, 'h' => $h, 'u' => App::url($to) . $hash]; };
$go('Αρχική', []); $go('Ημερολόγιο', ['v' => 'calendar']); $go('Ημερολόγιο μήνα', ['v' => 'calendar', 'p' => 'month']); $go('Σημειώσεις ημέρας', ['v' => 'calendar', 'p' => 'notes']); $go('Εργασίες', ['v' => 'tasks']); $go('Οι εργασίες μου', ['v' => 'tasks', 'who' => 'me']); $go('Αρχείο εργασιών', ['v' => 'tasks', 'show' => 'log'], 'τι έγινε και τι εκκρεμεί'); $go('Πελάτες', ['v' => 'clients']); $go('Ανανεώσεις υπηρεσιών', ['v' => 'renewals']); $go('Κατάλογος υπηρεσιών', ['v' => 'catalog']);
$go('Προσφορές', ['v' => 'offers']); $go('Πακέτα', ['v' => 'packages']); $go('Συντήρηση', ['v' => 'contracts']); $go('Πλάνα', ['v' => 'plans']); $go('Αιτήματα', ['v' => 'estimates']); $go('Documentation', ['v' => 'help'], 'οδηγίες χρήσης'); $go('Changelog', ['v' => 'changelog']); $go('Ιστορικό email', ['v' => 'mails'], 'μηνύματα που στάλθηκαν σε πελάτες');
if (App::can_configure()) {
    $go('Στατιστικά', ['v' => 'stats']);
    foreach (['company' => 'Επιχείρηση', 'brand' => 'Λογότυπα & χρώματα', 'cover' => 'Εξώφυλλο', 'banks' => 'Τράπεζες', 'prices' => 'Τιμές & προϊόντα', 'texts' => 'Κείμενα & έγγραφο', 'estimates' => 'Αιτήματα', 'renewals' => 'Ανανεώσεις', 'schedule' => 'Πρόγραμμα & χειριστές', 'mail' => 'Email', 'security' => 'Ασφάλεια'] as $k => $l) $go('Ρυθμίσεις: ' . $l, ['v' => 'settings'], '', '#' . $k);
    $go('Ιστορικό ενεργειών', ['v' => 'log']);
    $go('Κάδος', ['v' => 'trash']);
} ?>
<script<?php echo \WooOffers\App::nonce(); ?>>window.WO.commands=<?php echo wp_json_encode($commands, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;</script>
<dialog id="wo-cmd" class="wo-dialog is-cmd" aria-label="Αναζήτηση και δημιουργία"><div class="wo-cmd-bar"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg><input type="text" role="combobox" aria-expanded="true" aria-controls="wo-cmd-list" placeholder="Πελάτης, έγγραφο, εργασία ή σελίδα…" aria-label="Αναζήτηση" autocomplete="off" spellcheck="false"><button type="button" class="wo-close" data-close aria-label="Κλείσιμο">×</button></div><div id="wo-cmd-list" role="listbox"></div></dialog>
