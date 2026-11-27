<?php

declare(strict_types=1);

namespace Valolink\Woo\Modules\Addons;

/**
 * Cart rules: chosen add-ons become cart lines tied to their host line.
 *
 * Host line: cart item data `vlwoo_addons` = [add-on product id => group label]. It is part
 * of the line's identity, so the same product with other add-ons is another line.
 * Add-on line: `vlwoo_addon_of` = the host line's key, `vlwoo_addon_group` = the group label.
 * Its quantity always equals the host's; it goes when the host goes.
 */
final class Cart
{
    /** True while this class adds add-on lines itself. */
    private static bool $adding = false;
    private static bool $syncing = false;
    private static bool $loose_done = false;

    public function register(): void
    {
        add_filter('woocommerce_add_to_cart_validation', [$this, 'validate'], 10, 2);
        add_action('woocommerce_store_api_validate_add_to_cart', [$this, 'validate_store_api'], 10, 1);
        add_filter('woocommerce_add_cart_item_data', [$this, 'host_item_data'], 10, 2);
        add_action('woocommerce_add_to_cart', [$this, 'add_children'], 10, 6);

        add_action('woocommerce_after_cart_item_quantity_update', [$this, 'sync'], 20, 0);
        add_action('woocommerce_cart_item_removed', [$this, 'sync'], 20, 0);
        add_action('woocommerce_cart_loaded_from_session', [$this, 'sync'], 20, 0);
        add_action('woocommerce_cart_item_restored', [$this, 'restore_children'], 10, 2);

        add_filter('woocommerce_cart_item_quantity', [$this, 'fixed_quantity'], 10, 3);
        add_filter('woocommerce_store_api_product_quantity_editable', [$this, 'store_api_quantity_editable'], 10, 3);
        add_filter('woocommerce_cart_item_class', [$this, 'item_class'], 10, 2);
        add_filter('woocommerce_mini_cart_item_class', [$this, 'item_class'], 10, 2);
        add_filter('woocommerce_get_item_data', [$this, 'item_data'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'order_line_item'], 10, 3);
        add_filter('woocommerce_hidden_order_itemmeta', [$this, 'hidden_order_itemmeta']);
    }

    /**
     * The add-ons chosen in this request for a host product, checked against its groups.
     *
     * @return array{linked: array<int, string>, loose: array<int, int>}
     */
    public static function chosen(int $product_id): array
    {
        $chosen = ['linked' => [], 'loose' => []];
        // phpcs:disable WordPress.Security.NonceVerification -- add to cart is a public form
        $picked = isset($_POST['vlwoo_addon']) && is_array($_POST['vlwoo_addon']) ? wp_unslash($_POST['vlwoo_addon']) : [];
        $counts = isset($_POST['vlwoo_addon_qty']) && is_array($_POST['vlwoo_addon_qty']) ? wp_unslash($_POST['vlwoo_addon_qty']) : [];
        // phpcs:enable
        if ($picked === [] && $counts === []) {
            return $chosen;
        }

        foreach (Groups::for_product($product_id) as $group) {
            $allowed = [];
            foreach (Groups::items($group) as $item) {
                $allowed[$item->get_id()] = true;
            }

            if ($group['mode'] === 'qty') {
                foreach ((array) ($counts[$group['id']] ?? []) as $id => $qty) {
                    $id = absint($id);
                    $qty = min(99, absint($qty));
                    if ($qty > 0 && isset($allowed[$id])) {
                        $chosen['loose'][$id] = $qty;
                    }
                }
                continue;
            }

            $ids = array_filter(array_map('absint', (array) ($picked[$group['id']] ?? [])));
            if ($group['mode'] === 'one') {
                $ids = array_slice($ids, 0, 1);
            }
            foreach ($ids as $id) {
                if (isset($allowed[$id])) {
                    $chosen['linked'][$id] = $group['label'];
                }
            }
        }
        return $chosen;
    }

    public function validate(mixed $passed, mixed $product_id): mixed
    {
        if ($passed && !self::$adding && Groups::is_addon_only((int) $product_id)) {
            wc_add_notice(Text::get('This product is sold only as an add-on to another product.'), 'error');
            return false;
        }
        return $passed;
    }

    public function validate_store_api(mixed $product): void
    {
        if (!self::$adding && $product instanceof \WC_Product && Groups::is_addon_only($product->get_id())) {
            $message = Text::get('This product is sold only as an add-on to another product.');
            if (class_exists(\Automattic\WooCommerce\StoreApi\Exceptions\RouteException::class)) {
                throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException('vlwoo_addon_only', $message, 400);
            }
            throw new \Exception($message);
        }
    }

    public function host_item_data(mixed $data, mixed $product_id): mixed
    {
        if (self::$adding || !is_array($data)) {
            return $data;
        }
        $linked = self::chosen((int) $product_id)['linked'];
        if ($linked !== []) {
            ksort($linked);
            $data['vlwoo_addons'] = $linked;
        }
        return $data;
    }

    public function add_children(mixed $key, mixed $product_id, mixed $quantity, mixed $variation_id, mixed $variation, mixed $data): void
    {
        if (self::$adding || !function_exists('WC') || !WC()->cart) {
            return;
        }

        self::$adding = true;
        try {
            $linked = is_array($data) && isset($data['vlwoo_addons']) && is_array($data['vlwoo_addons']) ? $data['vlwoo_addons'] : [];
            foreach ($linked as $addon_id => $group) {
                WC()->cart->add_to_cart((int) $addon_id, (int) $quantity, 0, [], [
                    'vlwoo_addon_of'    => (string) $key,
                    'vlwoo_addon_group' => (string) $group,
                ]);
            }

            // Quantity add-ons are ordinary lines; once per request, whichever host line it was.
            if (!self::$loose_done) {
                self::$loose_done = true;
                foreach (self::chosen((int) $product_id)['loose'] as $addon_id => $qty) {
                    WC()->cart->add_to_cart($addon_id, $qty);
                }
            }
        } catch (\Throwable $e) {
            wc_add_notice($e->getMessage(), 'error');
        } finally {
            self::$adding = false;
        }

        $this->sync();
    }

    /** Add-on lines follow their host: same quantity, gone when it is gone. */
    public function sync(): void
    {
        if (self::$syncing || !function_exists('WC') || !WC()->cart) {
            return;
        }
        self::$syncing = true;
        try {
            $cart = WC()->cart;
            foreach ($cart->get_cart() as $key => $item) {
                if (!isset($item['vlwoo_addon_of'])) {
                    continue;
                }
                $host = $cart->get_cart_item((string) $item['vlwoo_addon_of']);
                if (!$host) {
                    $cart->remove_cart_item($key);
                } elseif ((int) $item['quantity'] !== (int) $host['quantity']) {
                    $cart->set_quantity($key, (int) $host['quantity'], false);
                }
            }
        } finally {
            self::$syncing = false;
        }
    }

    /** "Undo" on a removed host brings its add-ons back with it. */
    public function restore_children(mixed $key, mixed $cart): void
    {
        if (!$cart instanceof \WC_Cart) {
            return;
        }
        foreach ($cart->get_removed_cart_contents() as $removed_key => $item) {
            if (isset($item['vlwoo_addon_of']) && $item['vlwoo_addon_of'] === $key) {
                $cart->restore_cart_item($removed_key);
            }
        }
    }

    public function fixed_quantity(mixed $html, mixed $key, mixed $item = null): mixed
    {
        if (is_array($item) && isset($item['vlwoo_addon_of'])) {
            return '<span class="vlwoo-addon-qty">' . esc_html((string) $item['quantity']) . '</span>';
        }
        return $html;
    }

    public function store_api_quantity_editable(mixed $editable, mixed $product = null, mixed $item = null): mixed
    {
        return is_array($item) && isset($item['vlwoo_addon_of']) ? false : $editable;
    }

    public function item_class(mixed $class, mixed $item): mixed
    {
        if (is_array($item) && isset($item['vlwoo_addon_of'])) {
            return trim((string) $class . ' vlwoo-addon-item');
        }
        if (is_array($item) && !empty($item['vlwoo_addons'])) {
            return trim((string) $class . ' vlwoo-addon-host');
        }
        return $class;
    }

    public function item_data(mixed $rows, mixed $item): mixed
    {
        if (!is_array($rows) || !is_array($item) || !isset($item['vlwoo_addon_of']) || !WC()->cart) {
            return $rows;
        }
        $host = WC()->cart->get_cart_item((string) $item['vlwoo_addon_of']);
        if ($host && isset($host['data']) && $host['data'] instanceof \WC_Product) {
            $rows[] = [
                'key'   => Text::get('Add-on for'),
                'value' => wp_strip_all_tags($host['data']->get_name()),
            ];
        }
        return $rows;
    }

    public function order_line_item(mixed $line, mixed $key, mixed $item): void
    {
        if (!$line instanceof \WC_Order_Item_Product || !is_array($item) || !isset($item['vlwoo_addon_of']) || !WC()->cart) {
            return;
        }
        $host = WC()->cart->get_cart_item((string) $item['vlwoo_addon_of']);
        if ($host && isset($host['data']) && $host['data'] instanceof \WC_Product) {
            $line->add_meta_data(Text::get('Add-on for'), wp_strip_all_tags($host['data']->get_name()), true);
            $line->add_meta_data('_vlwoo_addon_of', $host['data']->get_id(), true);
        }
    }

    public function hidden_order_itemmeta(mixed $keys): mixed
    {
        if (is_array($keys)) {
            $keys[] = '_vlwoo_addon_of';
        }
        return $keys;
    }
}
