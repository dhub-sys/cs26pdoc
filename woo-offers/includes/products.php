<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Reads product information from WooCommerce. */
final class Products
{
    const PER_PAGE = 20;

    public static function search(string $q, int $cat, int $page): array
    {
        global $wpdb;
        $lookup = $wpdb->prefix . 'wc_product_meta_lookup';
        $where = ["p.post_type='product'", "p.post_status='publish'"];
        $args = [];
        $q = trim($q);
        if ($q !== '') {
            $words = [];
            foreach (array_slice(preg_split('/\s+/u', $q), 0, 6) as $w) {
                $words[] = 'p.post_title LIKE %s';
                $args[] = '%' . $wpdb->esc_like($w) . '%';
            }
            $sku = $wpdb->esc_like($q) . '%';
            // Every word in the title, or the SKU of the product or of one of its variations.
            $where[] = '((' . implode(' AND ', $words) . ") OR p.ID IN (SELECT product_id FROM $lookup WHERE sku LIKE %s)
                OR p.ID IN (SELECT v.post_parent FROM {$wpdb->posts} v JOIN $lookup l ON l.product_id=v.ID WHERE v.post_type='product_variation' AND v.post_status='publish' AND l.sku LIKE %s))";
            array_push($args, $sku, $sku);
        }
        if ($cat) {
            $ids = array_merge([$cat], array_map('intval', (array) get_term_children($cat, 'product_cat')));
            $where[] = "p.ID IN (SELECT r.object_id FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id=r.term_taxonomy_id WHERE t.taxonomy='product_cat' AND t.term_id IN (" . implode(',', $ids) . '))';
        }
        $page = max(1, $page);
        $order = 'p.post_date DESC';
        if ($q !== '') {
            $order = '(l.sku=%s) DESC, (p.post_title LIKE %s) DESC, p.post_title ASC';
            array_push($args, $q, $wpdb->esc_like($q) . '%');
        }
        array_push($args, self::PER_PAGE + 1, ($page - 1) * self::PER_PAGE);
        $ids = $wpdb->get_col($wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN $lookup l ON l.product_id=p.ID WHERE " . implode(' AND ', $where) . " ORDER BY $order, p.ID DESC LIMIT %d OFFSET %d", $args));
        $more = count($ids) > self::PER_PAGE;
        $ids = array_slice($ids, 0, self::PER_PAGE);
        _prime_post_caches($ids, true, true);
        $items = [];
        foreach ($ids as $id) {
            if ($p = wc_get_product($id)) {
                $items[] = self::card($p);
            }
        }
        return ['items' => $items, 'more' => $more];
    }

    /** Light data for the search results. */
    private static function card(\WC_Product $p): array
    {
        $variable = $p->is_type('variable');
        $price = $variable ? (float) $p->get_variation_price('min') : (float) $p->get_price();
        $regular = $variable ? 0.0 : (float) $p->get_regular_price();
        return ['id' => $p->get_id(), 'name' => self::text($p->get_name()), 'sku' => $p->get_sku(), 'thumb' => self::thumb((int) $p->get_image_id()),
            'price' => $price, 'regular' => $regular > $price ? $regular : 0, 'variable' => $variable, 'stock' => $p->is_in_stock()];
    }

    public static function variations(int $id): array
    {
        $p = wc_get_product($id);
        if (!$p || !$p->is_type('variable')) {
            return [];
        }
        $out = [];
        foreach ($p->get_children() as $child) {
            $v = wc_get_product($child);
            if ($v && $v->get_status() === 'publish') {
                $card = self::card($v);
                $card['name'] = self::text(wc_get_formatted_variation($v, true, true)) ?: $card['name'];
                $out[] = $card;
            }
        }
        return $out;
    }

    /** Full offer line for a product or variation. */
    public static function line(int $id): ?array
    {
        $p = wc_get_product($id);
        if (!$p || $p->is_type('variable') || !in_array($p->get_status(), ['publish', 'private'], true)) {
            return null;
        }
        $parent = $p->is_type('variation') ? wc_get_product($p->get_parent_id()) : null;
        $s = Settings::all();
        $desc = '';
        if ($s['pull_short']) {
            $desc .= self::rich(($parent && $p->get_description() !== '' ? $p->get_description() : ($parent ?: $p)->get_short_description()));
        }
        if ($s['pull_long']) {
            $desc .= self::rich(($parent ?: $p)->get_description());
        }
        if ($s['pull_attributes']) {
            $desc .= self::attributes($parent ?: $p, $parent ? $p : null);
        }
        $img = (int) $p->get_image_id();
        return ['pid' => $p->get_id(), 'name' => self::text($parent ? $parent->get_name() : $p->get_name()), 'sku' => (string) $p->get_sku(),
            'desc' => Offer::clean_html($desc), 'note' => '', 'img' => $img, 'thumb' => self::thumb($img), 'url' => ($parent ?: $p)->get_permalink(),
            'unit' => '', 'qty' => 1, 'price' => round((float) $p->get_price(), 2), 'disc' => 0, 'vat' => self::vat($p)];
    }

    private static function vat(\WC_Product $p): float
    {
        if (!wc_tax_enabled()) {
            return (float) Settings::get('vat_rate');
        }
        if ($p->get_tax_status() !== 'taxable') {
            return 0.0;
        }
        $rates = \WC_Tax::get_base_tax_rates($p->get_tax_class('unfiltered'));
        return $rates ? (float) array_sum(array_column($rates, 'rate')) : (float) Settings::get('vat_rate');
    }

    private static function attributes(\WC_Product $p, ?\WC_Product $variation): string
    {
        $rows = [];
        $chosen = $variation ? $variation->get_attributes() : [];
        foreach ($p->get_attributes() as $key => $a) {
            if (!$a instanceof \WC_Product_Attribute) {
                continue;
            }
            $value = '';
            if (isset($chosen[$key]) && $chosen[$key] !== '') {
                $term = $a->is_taxonomy() ? get_term_by('slug', $chosen[$key], $key) : null;
                $value = $term ? $term->name : $chosen[$key];
            } elseif ($a->get_visible() || $a->get_variation()) {
                $value = implode(', ', $a->is_taxonomy() ? wc_get_product_terms($p->get_id(), $a->get_name(), ['fields' => 'names']) : $a->get_options());
            }
            if ($value !== '') {
                $rows[] = '<li><strong>' . esc_html(self::text(wc_attribute_label($a->get_name(), $p))) . ':</strong> ' . esc_html(self::text($value)) . '</li>';
            }
        }
        return $rows ? '<ul>' . implode('', $rows) . '</ul>' : '';
    }

    private static function rich(string $html): string
    {
        $html = preg_replace('#<(script|style)\b.*?</\1>#is', '', strip_shortcodes($html));
        // Headings and table cells carry text we want to keep, but not their layout.
        $html = preg_replace(['#<h[1-6][^>]*>#i', '#</h[1-6]>#i', '#</t[dh]>#i', '#</tr>#i'], ['<p><strong>', '</strong></p>', ' ', '<br>'], $html);
        return trim($html) === '' ? '' : wpautop($html);
    }

    private static function text(string $s): string
    {
        return trim(html_entity_decode(wp_strip_all_tags($s), ENT_QUOTES, 'UTF-8'));
    }

    public static function thumb(int $id): string
    {
        return $id ? (string) wp_get_attachment_image_url($id, 'woocommerce_gallery_thumbnail') : '';
    }

    public static function categories(): array
    {
        $by = [];
        foreach ((array) get_terms(['taxonomy' => 'product_cat', 'hide_empty' => true]) as $t) {
            if ($t instanceof \WP_Term) {
                $by[$t->parent][] = $t;
            }
        }
        $out = [];
        $walk = static function (int $parent, int $depth) use (&$walk, &$out, $by): void {
            foreach ($by[$parent] ?? [] as $t) {
                $out[] = [$t->term_id, str_repeat('— ', $depth) . html_entity_decode($t->name, ENT_QUOTES, 'UTF-8')];
                if ($depth < 6) {
                    $walk($t->term_id, $depth + 1);
                }
            }
        };
        $walk(0, 0);
        return $out;
    }
}
