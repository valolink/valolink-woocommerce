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

    private bool $wrapped = false;

    public function register(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'assets']);
        add_action('woocommerce_before_add_to_cart_button', [$this, 'render'], 5);
        add_action('woocommerce_before_single_product_summary', [$this, 'open_top'], 1);
        add_action('woocommerce_after_single_product_summary', [$this, 'close_top'], 1);
    }

    /**
     * Gallery and summary in one box of their own on products with add-ons, apart from the
     * tabs below. With add-ons the summary runs several screens tall; a theme can then keep the
     * gallery in view beside it (position: sticky needs a parent that ends where the summary
     * does). No look of its own. Filter: valolink_woo_addons_wrap_top.
     */
    public function open_top(): void
    {
        global $product;
        $this->wrapped = $product instanceof \WC_Product
            && Groups::for_product($product->get_id()) !== []
            && (bool) apply_filters('valolink_woo_addons_wrap_top', true, $product);
        if ($this->wrapped) {
            echo '<div class="vlwoo-product-top">';
        }
    }

    public function close_top(): void
    {
        if ($this->wrapped) {
            echo '</div>';
            $this->wrapped = false;
        }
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

        // WooCommerce's variation script carries the gallery's image swap, which a pictured
        // choice uses on simple products too.
        wp_enqueue_script('vlwoo-addons', VALOLINK_WOO_URL . self::ASSETS . 'addons.js', ['jquery', 'wc-add-to-cart-variation'], VALOLINK_WOO_VERSION, true);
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
        $cards = $group['images'] !== [] && $mode !== 'qty';

        if ($mode === 'one') {
            $none = $group['none_label'] !== '' ? $group['none_label'] : Text::get('None');
            $options .= $this->option(
                '<input type="radio" name="vlwoo_addon[' . esc_attr($group['id']) . ']" value="0" data-price="0" checked>',
                $this->pictures($group['images']['none'] ?? []),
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
                // An "Add" button that becomes − n + once pressed (addons.js); the bare field without scripts.
                default  => '<span class="vlwoo-addons__stepper">'
                    . '<button type="button" class="vlwoo-addons__add" hidden>' . esc_html(Text::get('Add')) . '</button>'
                    . '<button type="button" class="vlwoo-addons__minus" hidden aria-label="' . esc_attr(Text::get('Remove one') . ': ' . $item->get_name()) . '">−</button>'
                    . '<input type="number" class="vlwoo-addons__qty" name="vlwoo_addon_qty[' . esc_attr($group['id']) . '][' . $id . ']" value="0" min="0" max="99" step="1" inputmode="numeric" data-price="' . esc_attr((string) $price) . '" aria-label="' . esc_attr(Text::get('Quantity') . ': ' . $item->get_name()) . '">'
                    . '<button type="button" class="vlwoo-addons__plus" hidden aria-label="' . esc_attr(Text::get('Add one') . ': ' . $item->get_name()) . '">+</button>'
                    . '</span>',
            };

            $options .= $this->option(
                $input,
                // The group's own picture of this choice in this product, else the add-on's image.
                $this->pictures($group['images'][(string) $id] ?? ($mode !== 'qty' && $item->get_image_id() ? [['when' => [], 'image' => (int) $item->get_image_id()]] : []))
                    ?: ($item->get_image_id() ? [$item->get_image('woocommerce_thumbnail', ['class' => 'vlwoo-addons__image', 'alt' => '']), ''] : ''),
                esc_html(Groups::choice_name($item)),
                '<span class="vlwoo-addons__price">' . ($mode === 'qty' ? '' : '+ ') . $this->price_html($item) . '</span>',
                $item->get_short_description() !== '' ? '<span class="vlwoo-addons__note">' . wp_kses_post(wp_strip_all_tags($item->get_short_description())) . '</span>' : ''
            );
            if ($mode === 'one' && trim($item->get_description()) !== '') {
                $details .= '<div class="vlwoo-addons__detail"><h4>' . esc_html(Groups::choice_name($item)) . '</h4>' . wpautop(wp_kses_post($item->get_description())) . '</div>';
            }
        }

        return '<fieldset class="vlwoo-addons__group vlwoo-addons__group--' . esc_attr($mode) . '">'
            . '<legend class="vlwoo-addons__label">' . esc_html($group['label']) . '</legend>'
            . ($group['description'] !== '' ? '<p class="vlwoo-addons__description">' . nl2br(esc_html($group['description'])) . '</p>' : '')
            . '<div class="vlwoo-addons__options' . ($cards ? ' vlwoo-addons__options--cards' : '') . '">' . $options . '</div>'
            . ($details !== '' ? '<details class="vlwoo-addons__details"><summary>' . esc_html(Text::get('Read more and compare')) . '</summary><div class="vlwoo-addons__details-body">' . $details . '</div></details>' : '')
            . '</fieldset>';
    }

    /**
     * A choice's picture and the data the script needs to follow the shopper's variation
     * choices and to show the picture in the gallery: [img html, data-images JSON], or ''.
     *
     * @param list<array{when: array<string, string>, image: int}> $rules
     * @return array{0: string, 1: string}|''
     */
    private function pictures(array $rules): array|string
    {
        global $product;
        $defaults = $product instanceof \WC_Product ? array_map('strval', $product->get_default_attributes()) : [];

        $data = [];
        $first = null;
        foreach ($rules as $rule) {
            $props = wc_get_product_attachment_props($rule['image']);
            if (empty($props['src'])) {
                continue;
            }
            $when = [];
            foreach ($rule['when'] as $slug => $value) {
                $when['attribute_' . $slug] = $value;
            }
            $data[] = ['when' => $when, 'image_id' => $rule['image'], 'image' => $props];
            // Before any script runs: the picture for the product's default choices.
            if ($first === null && array_diff_assoc($rule['when'], $defaults) === []) {
                $first = $props;
            }
        }
        if ($data === []) {
            return '';
        }
        $first ??= $data[0]['image'];

        return [
            '<img class="vlwoo-addons__image" src="' . esc_url($first['thumb_src'] ?: $first['src']) . '" alt="' . esc_attr((string) $first['alt']) . '" loading="lazy" width="' . esc_attr((string) $first['thumb_src_w']) . '" height="' . esc_attr((string) $first['thumb_src_h']) . '">',
            (string) wp_json_encode($data),
        ];
    }

    /** @param array{0: string, 1: string}|string $image */
    private function option(string $input, array|string $image, string $name, string $price, string $note = ''): string
    {
        $data = '';
        if (is_array($image)) {
            $data = $image[1] !== '' ? ' data-images="' . esc_attr($image[1]) . '"' : '';
            $image = $image[0];
        }
        return '<label class="vlwoo-addons__option"' . $data . '>' . $input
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
