<?php

declare(strict_types=1);

namespace Valolink\Woo\Modules\Addons;

/**
 * The few fixed shopper-facing strings. The plugin ships no translation files, so Finnish
 * rides along here; everything else the shopper reads is the shop's own data (group labels,
 * product names). Filter: valolink_woo_addons_text.
 */
final class Text
{
    private const FI = [
        'None'       => 'Ei valintaa',
        'Read more and compare' => 'Lue lisää ja vertaa vaihtoehtoja',
        'Total'      => 'Yhteensä',
        'Add-on for' => 'Lisävaruste tuotteeseen',
        'Quantity'   => 'Määrä',
        'Add'        => 'Lisää',
        'Add one'    => 'Lisää yksi',
        'Remove one' => 'Vähennä yksi',
        'This product is sold only as an add-on to another product.' => 'Tämän tuotteen voi ostaa vain toisen tuotteen lisävarusteena.',
    ];

    public static function get(string $text): string
    {
        $out = str_starts_with(determine_locale(), 'fi') ? (self::FI[$text] ?? $text) : $text;
        return (string) apply_filters('valolink_woo_addons_text', $out, $text);
    }
}
