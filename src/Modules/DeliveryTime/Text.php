<?php

declare(strict_types=1);

namespace Valolink\Woo\Modules\DeliveryTime;

/**
 * The fixed shopper-facing strings; Finnish rides along because the plugin ships no
 * translation files. Filter: valolink_woo_delivery_time_text.
 */
final class Text
{
    private const FI = [
        'Delivery time' => 'Toimitusaika',
        'Your order has products with a delivery time of their own:' => 'Tilauksessasi on tuotteita, joilla on tavallisesta poikkeava toimitusaika:',
    ];

    public static function get(string $text): string
    {
        $out = str_starts_with(determine_locale(), 'fi') ? (self::FI[$text] ?? $text) : $text;
        return (string) apply_filters('valolink_woo_delivery_time_text', $out, $text);
    }
}
