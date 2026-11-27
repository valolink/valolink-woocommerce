<?php

declare(strict_types=1);

namespace Valolink\Woo\Modules\Addons;

use Valolink\Woo\Context;
use Valolink\Woo\Module;
use Valolink\Woo\Settings;

/**
 * Add-ons module — accessories as products of their own instead of variations.
 *
 * A product with options that each add to the price (tap, massage system, heater) multiplies
 * into dozens of variations that drift out of step. Here the host product keeps only the
 * variations that really are different articles (size, handedness), and each option is an
 * ordinary simple product offered on the host's page in a group: pick one, on/off, or a
 * quantity. Chosen add-ons go to the cart as their own lines tied to the host line — they
 * follow its quantity and leave with it — so orders, stock and exports see real rows.
 *
 * Also draws the host's variation dropdowns as buttons, optionally with the matching
 * variation's picture (which side goes against the wall), because that is the other half of
 * making such a product page readable.
 */
final class AddonsModule implements Module
{
    public const MODULE_ID = 'addons';

    public function __construct(private readonly Settings $settings) {}

    public function should_load(Context $context): bool
    {
        // The cart is rebuilt from the session on every kind of request, cron included
        // (scheduled order work), so the cart rules load everywhere.
        return class_exists('WooCommerce');
    }

    public function register(): void
    {
        (new Cart())->register();
        (new ProductPage())->register();

        if (is_admin()) {
            (new Admin())->register();
        }
        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('valolink-woo addons', new Cli());
        }
    }

    public function uninstall(): void
    {
        foreach ([Groups::META, Groups::ADDON_ONLY, Groups::BUTTONS, Groups::PICTURES, Groups::LABEL] as $key) {
            delete_post_meta_by_key($key);
        }
        $this->settings->forget_module(self::MODULE_ID);
    }
}
