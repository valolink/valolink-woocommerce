<?php

declare(strict_types=1);

namespace Valolink\Woo\Modules\DeliveryTime;

/** Where the shopper meets the delivery time: product page, cart rows, a notice, the order. */
final class Display
{
    public function register(): void
    {
        // Between the short description (20) and the add-to-cart form (30).
        add_action('woocommerce_single_product_summary', [$this, 'product_page'], 25);
        add_filter('woocommerce_get_item_data', [$this, 'item_data'], 20, 2);
        add_action('woocommerce_before_cart', [$this, 'notice']);
        add_action('woocommerce_before_checkout_form', [$this, 'notice'], 5);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'order_line_item'], 20, 3);
        add_action('wp_enqueue_scripts', [$this, 'assets']);
    }

    public function assets(): void
    {
        if (function_exists('is_product') && (is_product() || is_cart() || is_checkout())) {
            wp_enqueue_style('vlwoo-delivery-time', VALOLINK_WOO_URL . 'src/Modules/DeliveryTime/assets/delivery-time.css', [], VALOLINK_WOO_VERSION);
        }
    }

    public function product_page(): void
    {
        global $product;
        $time = DeliveryTimeModule::of($product);
        if ($time !== '') {
            echo '<p class="vlwoo-delivery-time"><span class="vlwoo-delivery-time__label">' . esc_html(Text::get('Delivery time')) . ':</span> '
                . '<span class="vlwoo-delivery-time__value">' . esc_html($time) . '</span></p>';
        }
    }

    /** Cart, mini-cart and checkout rows (the Store API reads the same filter). */
    public function item_data(mixed $rows, mixed $item): mixed
    {
        if (!is_array($rows) || !is_array($item)) {
            return $rows;
        }
        $time = DeliveryTimeModule::of($item['data'] ?? null);
        if ($time !== '') {
            $rows[] = ['key' => Text::get('Delivery time'), 'value' => $time];
        }
        return $rows;
    }

    /** One notice above cart and checkout naming every product that ships in its own time. */
    public function notice(): void
    {
        if (!WC()->cart) {
            return;
        }
        $lines = [];
        foreach (WC()->cart->get_cart() as $item) {
            $product = $item['data'] ?? null;
            $time = DeliveryTimeModule::of($product);
            if ($time !== '') {
                $lines[$product->get_id()] = '<li>' . esc_html(wp_strip_all_tags($product->get_name())) . ': <strong>' . esc_html($time) . '</strong></li>';
            }
        }
        if ($lines !== []) {
            wc_print_notice(
                '<span class="vlwoo-delivery-notice">' . esc_html(Text::get('Your order has products with a delivery time of their own:'))
                    . '<ul>' . implode('', $lines) . '</ul></span>',
                'notice'
            );
        }
    }

    /** On the order line: what was promised when the order was placed, also in the e-mails. */
    public function order_line_item(mixed $line, mixed $key, mixed $item): void
    {
        if (!$line instanceof \WC_Order_Item_Product || !is_array($item)) {
            return;
        }
        $time = DeliveryTimeModule::of($item['data'] ?? null);
        if ($time !== '') {
            $line->add_meta_data(Text::get('Delivery time'), $time, true);
        }
    }
}
