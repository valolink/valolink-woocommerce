<?php

declare(strict_types=1);

namespace Valolink\Woo\Modules\Polylang;

/**
 * Texts typed into WooCommerce's settings that a shopper sees, as Polylang strings (Languages →
 * Translations, group "WooCommerce"): the labels of global attributes (Products → Attributes)
 * and the titles of shipping methods. Shipping labels follow the language until the order is
 * placed, so an order line keeps the name the shopper chose.
 */
final class WooStrings
{
    private const STRING_GROUP = 'WooCommerce';

    public function register(): void
    {
        add_filter('woocommerce_attribute_label', [$this, 'translate'], 20);
        add_filter('woocommerce_shipping_rate_label', [$this, 'translate'], 20);
        if (is_admin()) {
            add_action('admin_init', [$this, 'register_strings']);
        }
    }

    public function translate($text)
    {
        if (!is_string($text) || $text === '' || (is_admin() && !wp_doing_ajax())) {
            return $text;
        }
        return pll__($text);
    }

    /** Only on Polylang's strings screen, like OrderEmails. */
    public function register_strings(): void
    {
        if (($_GET['page'] ?? '') !== 'mlang_strings' || !function_exists('pll_register_string')) {
            return;
        }
        foreach (wc_get_attribute_taxonomies() as $attribute) {
            if ((string) $attribute->attribute_label !== '') {
                pll_register_string('attribute ' . $attribute->attribute_name, $attribute->attribute_label, self::STRING_GROUP);
            }
        }

        $zones = \WC_Shipping_Zones::get_zones();
        $zones[] = ['zone_id' => 0];
        foreach ($zones as $zone) {
            foreach ((new \WC_Shipping_Zone((int) $zone['zone_id']))->get_shipping_methods() as $method) {
                $title = (string) $method->get_title();
                if ($title !== '') {
                    pll_register_string('shipping ' . $method->id . ':' . $method->get_instance_id(), $title, self::STRING_GROUP);
                }
            }
        }
    }
}
