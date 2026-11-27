<?php

declare(strict_types=1);

namespace Valolink\Woo\Modules\DeliveryTime;

use Valolink\Woo\Context;
use Valolink\Woo\Module;
use Valolink\Woo\Settings;

/**
 * Delivery time module — a product's own delivery time as a field instead of a sentence in
 * its description.
 *
 * Most of a shop ships in the time the shop states once; the made-to-order products are the
 * exception, and a line in the short description is easy to miss. The field (Shipping tab)
 * is shown on the product page, on the product's row in cart, mini-cart and checkout, in a
 * notice above cart and checkout that lists every such product, and on the order line, so
 * it follows into the order e-mails and the order's admin screen. A product without a value
 * shows nothing anywhere.
 */
final class DeliveryTimeModule implements Module
{
    public const MODULE_ID = 'delivery_time';
    public const META = '_vlwoo_delivery_time';

    public function __construct(private readonly Settings $settings) {}

    public function should_load(Context $context): bool
    {
        return class_exists('WooCommerce');
    }

    public function register(): void
    {
        (new Display())->register();

        if (is_admin()) {
            (new Admin())->register();
        }
    }

    /** The product's delivery time, or '' when it ships like the rest of the shop. */
    public static function of(mixed $product): string
    {
        if (!$product instanceof \WC_Product) {
            return '';
        }
        $value = trim((string) $product->get_meta(self::META));
        // A variation ships like its parent.
        if ($value === '' && $product->get_parent_id() > 0) {
            $value = trim((string) get_post_meta($product->get_parent_id(), self::META, true));
        }
        return (string) apply_filters('valolink_woo_delivery_time', $value, $product);
    }

    public function uninstall(): void
    {
        delete_post_meta_by_key(self::META);
        $this->settings->forget_module(self::MODULE_ID);
    }
}
