<?php

declare(strict_types=1);

namespace Valolink\Woo;

use Valolink\Woo\Admin\SettingsPage;
use Valolink\Woo\Modules\ProductCard\ProductCardModule;
use Valolink\Woo\Modules\ProductCarousel\ProductCarouselModule;
use Valolink\Woo\Modules\Polylang\PolylangModule;
use Valolink\Woo\Modules\Addons\AddonsModule;
use Valolink\Woo\Modules\DeliveryTime\DeliveryTimeModule;

final class Plugin
{
    /** The plugin this one replaces. Its module code declares the same global functions. */
    public const LEGACY_BASENAME = 'valolink-gp-woo/valolink-gp-woo.php';
    public const LEGACY_OPTION_KEY = 'valolink_gp_woo_settings';

    public static function boot(): void
    {
        // Both active would redeclare the gpwc_* functions (fatal), so stand down until the
        // old one is deactivated. Activating this plugin normally deactivates it (on_activate).
        if (defined('VALOLINK_GP_WOO_VERSION')) {
            add_action('admin_notices', [self::class, 'legacy_active_notice']);
            return;
        }

        $settings = new Settings();
        $registry = new Registry();
        self::register_modules($registry, $settings);

        // Self-updater (core infrastructure; inert unless a real repo is configured).
        if (VALOLINK_WOO_GITHUB_REPO !== 'OWNER/REPO') {
            (new Updater(VALOLINK_WOO_FILE, VALOLINK_WOO_GITHUB_REPO, VALOLINK_WOO_VERSION))->register();
        }

        if (is_admin()) {
            (new SettingsPage($settings, $registry))->register();
        }

        (new Loader($settings, $registry, Context::detect()))->load();
    }

    /**
     * Modules with EarlyHooks, as id => class. Listed here rather than read from the manifests,
     * which translate their labels: too early for that on plugins_loaded. All default to off.
     */
    private const EARLY_MODULES = [
        PolylangModule::MODULE_ID => PolylangModule::class,
    ];

    /** plugins_loaded: the EarlyHooks of enabled modules. */
    public static function early(): void
    {
        if (defined('VALOLINK_GP_WOO_VERSION')) {
            return;
        }

        $settings = new Settings();
        foreach (self::EARLY_MODULES as $id => $class) {
            if (is_subclass_of($class, EarlyHooks::class) && $settings->is_module_enabled($id, false)) {
                $class::early($settings);
            }
        }
    }

    public static function register_modules(Registry $registry, Settings $settings): void
    {
        $registry->register(new ModuleManifest(
            id: ProductCardModule::MODULE_ID,
            label: __('Product Card', 'valolink-woocommerce'),
            description: __('Render a GeneratePress Element as the WooCommerce product-loop card, with WooCommerce dynamic tags, a block condition, and an add-to-cart shortcode for GenerateBlocks. Flag an Element on its edit screen to use it as the card.', 'valolink-woocommerce'),
            class: ProductCardModule::class,
            default_enabled: true,
            constructor_args: [$settings],
        ));

        $registry->register(new ModuleManifest(
            id: ProductCarouselModule::MODULE_ID,
            label: __('Product Carousel', 'valolink-woocommerce'),
            description: __('A scrollable product-listing block (newest, on sale, category, …) that renders each product through the shared product-card template, so custom listings match the shop loop.', 'valolink-woocommerce'),
            class: ProductCarouselModule::class,
            default_enabled: true,
            constructor_args: [$settings],
        ));

        $registry->register(new ModuleManifest(
            id: PolylangModule::MODULE_ID,
            label: __('Polylang', 'valolink-woocommerce'),
            description: __('WooCommerce for the free Polylang: translatable products, categories and attributes whose prices, stock, SKUs, images and variations stay in sync across languages; cart, checkout and emails in the shopper\'s language. Needs Polylang; run its setup under Valolink WooCommerce → Polylang.', 'valolink-woocommerce'),
            class: PolylangModule::class,
            default_enabled: false,
            constructor_args: [$settings],
        ));

        $registry->register(new ModuleManifest(
            id: AddonsModule::MODULE_ID,
            label: __('Add-ons', 'valolink-woocommerce'),
            description: __('Accessories as products of their own instead of variations: add-on groups on a product\'s page (pick one, on/off, quantity) that go to the cart as lines tied to the product, and variation dropdowns as buttons with pictures. Set up on the product\'s Add-ons tab.', 'valolink-woocommerce'),
            class: AddonsModule::class,
            default_enabled: false,
            constructor_args: [$settings],
        ));

        $registry->register(new ModuleManifest(
            id: DeliveryTimeModule::MODULE_ID,
            label: __('Delivery time', 'valolink-woocommerce'),
            description: __('A delivery time field for the products that ship in another time than the rest of the shop (Shipping tab), shown on the product page, in cart and checkout and on the order.', 'valolink-woocommerce'),
            class: DeliveryTimeModule::class,
            default_enabled: false,
            constructor_args: [$settings],
        ));
    }

    public static function on_activate(): void
    {
        if (get_option(Settings::OPTION_KEY) === false) {
            // Carry over the module toggles from Valolink GP Woo. Its option stays in place
            // (harmless) in case the old plugin is reactivated.
            $legacy = get_option(self::LEGACY_OPTION_KEY);
            add_option(Settings::OPTION_KEY, is_array($legacy) ? $legacy : ['modules' => []], '', false);
        }

        // Silent: the old plugin has no deactivation hook, and its uninstall must not run
        // (it would delete the _gpwc_product_card flags this plugin still uses).
        if (function_exists('is_plugin_active') && is_plugin_active(self::LEGACY_BASENAME)) {
            deactivate_plugins(self::LEGACY_BASENAME, true);
        }
    }

    public static function legacy_active_notice(): void
    {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        echo '<div class="notice notice-error"><p>'
            . esc_html__('Valolink WooCommerce is inactive while Valolink GP Woo is active. Deactivate Valolink GP Woo (do not delete it from wp-admin: its uninstall removes the product-card flags), then remove its folder.', 'valolink-woocommerce')
            . '</p></div>';
    }

    public static function uninstall(): void
    {
        $settings = new Settings();
        $registry = new Registry();
        self::register_modules($registry, $settings);

        foreach ($registry->all() as $manifest) {
            if (class_exists($manifest->class)) {
                $module = new ($manifest->class)(...$manifest->constructor_args);
                if ($module instanceof Module) {
                    $module->uninstall();
                }
            }
        }

        delete_option(Settings::OPTION_KEY);
    }
}
