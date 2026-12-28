<?php
defined('ABSPATH') || exit;
use WooOffers\App;
if ($list['pages'] > 1): ?><div class="wo-pages"><?php if ($list['page'] > 1): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url($pg + ['p' => $list['page'] - 1])); ?>">← Προηγούμενη</a><?php endif; ?><span>Σελίδα <?php echo $list['page']; ?> από <?php echo $list['pages']; ?></span><?php if ($list['page'] < $list['pages']): ?><a class="wo-btn is-small" href="<?php echo esc_url(App::url($pg + ['p' => $list['page'] + 1])); ?>">Επόμενη →</a><?php endif; ?></div><?php endif; ?>
