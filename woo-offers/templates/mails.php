<?php
defined('ABSPATH') || exit;
use WooOffers\{App, Mails};
$pg = ['v' => 'mails'] + array_filter(['q' => $filter['q'], 'kind' => $filter['kind'], 'status' => $filter['status']]); ?>
<header class="wo-head"><div><h1>Ιστορικό email</h1><p>Τα μηνύματα που στάλθηκαν σε πελάτες τα τελευταία 2 χρόνια, όπως ακριβώς έφυγαν.</p></div></header>
<section class="wo-card"><div class="wo-listbar"><p class="wo-hint">«Στάλθηκε» σημαίνει ότι το δέχτηκε ο διακομιστής email του site.</p>
<form method="get" action="<?php echo esc_url(App::url()); ?>" class="wo-filter"><?php if (!get_option('permalink_structure')): ?><input type="hidden" name="woo_offers" value="1"><?php endif; ?><input type="hidden" name="v" value="mails">
<select name="kind" data-auto aria-label="Είδος"><option value="">Όλα τα είδη</option><?php foreach (Mails::KINDS as $k => $l): ?><option value="<?php echo $k; ?>"<?php selected($filter['kind'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select>
<select name="status" data-auto aria-label="Κατάσταση"><option value="">Όλες οι καταστάσεις</option><?php foreach (Mails::STATUSES as $k => $l): ?><option value="<?php echo $k; ?>"<?php selected($filter['status'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select>
<input type="search" name="q" value="<?php echo esc_attr($filter['q']); ?>" placeholder="Πελάτης, email, θέμα…" aria-label="Αναζήτηση"></form></div>
<?php require __DIR__ . '/_mails.php'; require __DIR__ . '/_pages.php'; ?>
</section>
<?php require __DIR__ . '/_mailbox.php'; ?>
