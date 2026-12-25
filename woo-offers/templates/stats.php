<?php
defined('ABSPATH') || exit;
use WooOffers\App;
?>
<header class="wo-head"><div><h1>Στατιστικά <?php echo $year; ?></h1><p>Εισπράξεις από ανανεώσεις, προσφορές και έργο της ομάδας.</p></div><form method="get" action="<?php echo esc_url(App::url()); ?>" class="wo-filter"><?php if (!get_option('permalink_structure')): ?><input type="hidden" name="woo_offers" value="1"><?php endif; ?><input type="hidden" name="v" value="stats"><select name="year" aria-label="Έτος" onchange="this.form.submit()"><?php foreach ($years as $y): ?><option<?php selected($year, $y); ?>><?php echo $y; ?></option><?php endforeach; ?></select></form></header>
<section class="wo-kpis is-pack" aria-label="Σύνοψη"><?php foreach ($stats['tiles'] as [$l, $v, $n]): ?><article><span><?php echo esc_html($l); ?></span><strong><?php echo esc_html($v); ?></strong><small><?php echo esc_html($n); ?></small></article><?php endforeach; ?></section>
<div class="wo-charts"><?php foreach ($stats['charts'] as [$l, $n, $data, $class]): $empty = !array_filter(array_merge(...array_column($data['series'], 'values'))); ?><section class="wo-card <?php echo $class; ?>"><h2><?php echo esc_html($l); ?></h2><p class="wo-hint"><?php echo esc_html($n); ?></p>
<?php if ($empty): ?><p class="wo-empty">Δεν υπάρχουν στοιχεία ακόμη.</p><?php else: ?><div class="wo-chart" role="img" aria-label="<?php echo esc_attr($l); ?>" data-chart="<?php echo esc_attr(wp_json_encode($data, JSON_UNESCAPED_UNICODE)); ?>"></div><?php endif; ?></section><?php endforeach; ?></div>
