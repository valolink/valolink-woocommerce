<?php

declare(strict_types=1);

namespace Valolink\Woo\Modules\Addons;

/**
 * The host product's page: the add-on groups inside the add-to-cart form, a running total,
 * and the variation dropdowns as buttons (assets/addons.js).
 */
final class ProductPage
{
    private const ASSETS = 'src/Modules/Addons/assets/';

    public function register(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'assets']);
        add_action('woocommerce_before_add_to_cart_button', [$this, 'render'], 5);
    }

    public function assets(): void
    {
        $on_cart = function_exists('is_cart') && (is_cart() || is_checkout());
        $product_id = function_exists('is_product') && is_product() ? (int) get_queried_object_id() : 0;
        $groups = Groups::for_product($product_id);
        $buttons = $product_id > 0 && Groups::has_buttons($product_id);

        if (!$on_cart && $groups === [] && !$buttons) {
            return;
        }

        wp_enqueue_style('vlwoo-addons', VALOLINK_WOO_URL . self::ASSETS . 'addons.css', [], VALOLINK_WOO_VERSION);
        if ($groups === [] && !$buttons) {
            return;
        }

        wp_enqueue_script('vlwoo-addons', VALOLINK_WOO_URL . self::ASSETS . 'addons.js', ['jquery'], VALOLINK_WOO_VERSION, true);
        wp_add_inline_script('vlwoo-addons', 'window.vlwooAddons = ' . wp_json_encode([
            'buttons'  => $buttons,
            'pictures' => array_map(static fn (string $slug): string => 'attribute_' . $slug, Groups::picture_attributes($product_id)),
            'price'    => [
                'decimals'  => wc_get_price_decimals(),
                'decimal'   => html_entity_decode(wc_get_price_decimal_separator(), ENT_QUOTES, 'UTF-8'),
                'thousand'  => html_entity_decode(wc_get_price_thousand_separator(), ENT_QUOTES, 'UTF-8'),
                'symbol'    => html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8'),
                'format'    => html_entity_decode(get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8'),
                'trim'      => (bool) apply_filters('woocommerce_price_trim_zeros', false),
            ],
        ]) . ';', 'before');
    }

    public function render(): void
    {
        global $product;
        if (!$product instanceof \WC_Product) {
            return;
        }
        $groups = Groups::for_product($product->get_id());
        if ($groups === []) {
            return;
        }

        $html = '';
        foreach ($groups as $group) {
            $html .= $this->group($group);
        }
        if ($html === '') {
            return;
        }

        $base = $product->is_type('variable') ? '' : (string) wc_get_price_to_display($product);
        echo '<div class="vlwoo-addons" data-base="' . esc_attr($base) . '">' . $html // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
            . '<p class="vlwoo-addons__total" hidden><span class="vlwoo-addons__total-label">' . esc_html(Text::get('Total')) . '</span> '
            . '<span class="vlwoo-addons__total-price"></span></p></div>';
    }

    /** @param array{id:string,label:string,mode:string,none_label:string,description:string,products:list<int>} $group */
    private function group(array $group): string
    {
        $items = Groups::items($group);
        if ($items === []) {
            return '';
        }

        $mode = $group['mode'];
        $options = '';
        // The comparison under a pick-one group: each choice's own long description.
        $details = '';

        if ($mode === 'one') {
            $none = $group['none_label'] !== '' ? $group['none_label'] : Text::get('None');
            $options .= $this->option(
                '<input type="radio" name="vlwoo_addon[' . esc_attr($group['id']) . ']" value="0" data-price="0" checked>',
                '',
                esc_html($none),
                '',
                $group['none_note'] !== '' ? '<span class="vlwoo-addons__note">' . esc_html($group['none_note']) . '</span>' : ''
            );
            if (trim($group['none_details']) !== '') {
                $details .= '<div class="vlwoo-addons__detail"><h4>' . esc_html($none) . '</h4>' . wpautop(wp_kses_post($group['none_details'])) . '</div>';
            }
        }

        foreach ($items as $item) {
            $id = $item->get_id();
            $price = (float) wc_get_price_to_display($item);
            $name = 'vlwoo_addon[' . esc_attr($group['id']) . ']';

            $input = match ($mode) {
                'one'    => '<input type="radio" name="' . $name . '" value="' . $id . '" data-price="' . esc_attr((string) $price) . '">',
                'toggle' => '<input type="checkbox" name="' . $name . '[]" value="' . $id . '" data-price="' . esc_attr((string) $price) . '">',
                default  => '<input type="number" class="vlwoo-addons__qty" name="vlwoo_addon_qty[' . esc_attr($group['id']) . '][' . $id . ']" value="0" min="0" max="99" step="1" inputmode="numeric" data-price="' . esc_attr((string) $price) . '" aria-label="' . esc_attr(Text::get('Quantity') . ': ' . $item->get_name()) . '">',
            };

            $options .= $this->option(
                $input,
                $item->get_image_id() ? $item->get_image('woocommerce_gallery_thumbnail', ['class' => 'vlwoo-addons__image', 'alt' => '']) : '',
                esc_html($item->get_name()),
                '<span class="vlwoo-addons__price">' . ($mode === 'qty' ? '' : '+ ') . $this->price_html($item) . '</span>',
                $item->get_short_description() !== '' ? '<span class="vlwoo-addons__note">' . wp_kses_post(wp_strip_all_tags($item->get_short_description())) . '</span>' : ''
            );
            if ($mode === 'one' && trim($item->get_description()) !== '') {
                $details .= '<div class="vlwoo-addons__detail"><h4>' . esc_html($item->get_name()) . '</h4>' . wpautop(wp_kses_post($item->get_description())) . '</div>';
            }
        }

        return '<fieldset class="vlwoo-addons__group vlwoo-addons__group--' . esc_attr($mode) . '">'
            . '<legend class="vlwoo-addons__label">' . esc_html($group['label']) . '</legend>'
            . ($group['description'] !== '' ? '<p class="vlwoo-addons__description">' . nl2br(esc_html($group['description'])) . '</p>' : '')
            . '<div class="vlwoo-addons__options">' . $options . '</div>'
            . ($details !== '' ? '<details class="vlwoo-addons__details"><summary>' . esc_html(Text::get('Read more and compare')) . '</summary><div class="vlwoo-addons__details-body">' . $details . '</div></details>' : '')
            . '</fieldset>';
    }

    private function option(string $input, string $image, string $name, string $price, string $note = ''): string
    {
        return '<label class="vlwoo-addons__option">' . $input
            . ($image !== '' ? '<span class="vlwoo-addons__thumb">' . $image . '</span>' : '')
            . '<span class="vlwoo-addons__text"><span class="vlwoo-addons__name">' . $name . '</span>' . $note . '</span>'
            . $price . '</label>';
    }

    private function price_html(\WC_Product $item): string
    {
        $price = wc_price((float) wc_get_price_to_display($item));
        if ($item->is_on_sale() && $item->get_regular_price() !== '') {
            $regular = wc_price((float) wc_get_price_to_display($item, ['price' => (float) $item->get_regular_price()]));
            return '<del>' . $regular . '</del> <ins>' . $price . '</ins>';
        }
        return $price;
    }
}
