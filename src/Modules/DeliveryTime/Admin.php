<?php

declare(strict_types=1);

namespace Valolink\Woo\Modules\DeliveryTime;

/** The field on the product's Shipping tab. */
final class Admin
{
    public function register(): void
    {
        add_action('woocommerce_product_options_shipping', [$this, 'field']);
        add_action('woocommerce_admin_process_product_object', [$this, 'save']);
    }

    public function field(): void
    {
        global $product_object;
        woocommerce_wp_text_input([
            'id'          => DeliveryTimeModule::META,
            'value'       => $product_object instanceof \WC_Product ? (string) $product_object->get_meta(DeliveryTimeModule::META) : '',
            'label'       => __('Delivery time', 'valolink-woocommerce'),
            'placeholder' => __('e.g. 2–4 weeks', 'valolink-woocommerce'),
            'desc_tip'    => true,
            'description' => __('Only when this product ships in another time than the rest of the shop. Shown as "Delivery time: …" on the product page, in cart and checkout, and on the order. Empty: nothing is shown.', 'valolink-woocommerce'),
        ]);
    }

    public function save(mixed $product): void
    {
        // phpcs:disable WordPress.Security.NonceVerification -- WooCommerce verified its meta box nonce
        if (!$product instanceof \WC_Product || !isset($_POST[DeliveryTimeModule::META])) {
            return;
        }
        $value = sanitize_text_field(wp_unslash($_POST[DeliveryTimeModule::META]));
        // phpcs:enable
        if ($value === '') {
            $product->delete_meta_data(DeliveryTimeModule::META);
        } else {
            $product->update_meta_data(DeliveryTimeModule::META, $value);
        }
    }
}
