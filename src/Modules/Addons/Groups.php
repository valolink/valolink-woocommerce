<?php

declare(strict_types=1);

namespace Valolink\Woo\Modules\Addons;

/**
 * A product's add-on groups, as stored on the product.
 *
 * A group is a labelled set of other products offered on this product's page:
 *   one    — pick at most one (radio); the first choice is "none", labelled by none_label
 *            ("Classic", "No tap"), because leaving it out is usually a real option with a name;
 *            none_note is its one-line note, none_details its part of the comparison
 *   toggle — each product is its own on/off choice
 *   qty    — each product gets a quantity field and goes to the cart as an ordinary line
 *
 * The add-on's price is the add-on product's own price: one place to edit, nothing to keep in
 * step per host product. A price that differs by host is another add-on product.
 */
final class Groups
{
    public const META = '_vlwoo_addon_groups';
    /** 'yes' on a product that can only be bought as another product's add-on. */
    public const ADDON_ONLY = '_vlwoo_addon_only';
    /** 'yes': the variation dropdowns are drawn as buttons. */
    public const BUTTONS = '_vlwoo_option_buttons';
    /** Attribute slugs whose buttons carry the matching variation's picture. */
    public const PICTURES = '_vlwoo_option_pictures';
    /** On an add-on product: its shorter name as a choice on a host product's page. */
    public const LABEL = '_vlwoo_addon_label';

    public const MODES = ['one', 'toggle', 'qty'];

    /** @var array<int, list<array<string, mixed>>> */
    private static array $cache = [];

    /** @return list<array{id:string,label:string,mode:string,none_label:string,description:string,products:list<int>}> */
    public static function for_product(int $product_id): array
    {
        if ($product_id <= 0) {
            return [];
        }
        return self::$cache[$product_id] ??= self::sanitize(get_post_meta($product_id, self::META, true));
    }

    /** @return list<array{id:string,label:string,mode:string,none_label:string,description:string,products:list<int>}> */
    public static function sanitize(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $groups = [];
        $seen = [];
        foreach ($raw as $group) {
            if (!is_array($group)) {
                continue;
            }
            $label = sanitize_text_field((string) ($group['label'] ?? ''));
            $products = array_values(array_unique(array_filter(array_map('absint', (array) ($group['products'] ?? [])))));
            if ($label === '' || $products === []) {
                continue;
            }

            $id = sanitize_key((string) ($group['id'] ?? ''));
            if ($id === '') {
                $id = sanitize_key(sanitize_title($label));
            }
            if ($id === '') {
                $id = 'group';
            }
            $base = $id;
            for ($n = 2; isset($seen[$id]); $n++) {
                $id = $base . '-' . $n;
            }
            $seen[$id] = true;

            $mode = (string) ($group['mode'] ?? 'one');
            $groups[] = [
                'id'          => $id,
                'label'       => $label,
                'mode'        => in_array($mode, self::MODES, true) ? $mode : 'one',
                'none_label'  => sanitize_text_field((string) ($group['none_label'] ?? '')),
                'none_note'   => sanitize_text_field((string) ($group['none_note'] ?? '')),
                'none_details' => wp_kses_post((string) ($group['none_details'] ?? '')),
                'description' => sanitize_textarea_field((string) ($group['description'] ?? '')),
                'products'    => $products,
                'images'      => self::sanitize_images($group['images'] ?? []),
            ];
        }
        return $groups;
    }

    /**
     * A group's own pictures per choice, for when the choice looks different in each host
     * product (a massage system's jets in this tub). Keyed by add-on product id, or "none";
     * each a list of rules [when => [attribute slug => value], image => attachment id], the
     * first whose `when` matches the shopper's variation choices wins and one without `when`
     * always matches. A group with pictures is drawn as picture cards.
     *
     * @return array<string, list<array{when: array<string, string>, image: int}>>
     */
    private static function sanitize_images(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            return [];
        }

        $images = [];
        foreach ($raw as $choice => $rules) {
            $choice = (string) $choice === 'none' ? 'none' : (string) absint($choice);
            if ($choice === '0') {
                continue;
            }
            // Shorthand: one attachment id for every case.
            if (!is_array($rules)) {
                $rules = [['image' => $rules]];
            }
            foreach ($rules as $rule) {
                $image = is_array($rule) ? absint($rule['image'] ?? 0) : 0;
                if ($image === 0) {
                    continue;
                }
                $when = [];
                foreach ((array) ($rule['when'] ?? []) as $slug => $value) {
                    $when[sanitize_title((string) $slug)] = sanitize_text_field((string) $value);
                }
                $images[$choice][] = ['when' => $when, 'image' => $image];
            }
        }
        return $images;
    }

    public static function save(\WC_Product $product, mixed $raw): void
    {
        $groups = self::sanitize($raw);
        if ($groups === []) {
            $product->delete_meta_data(self::META);
        } else {
            $product->update_meta_data(self::META, $groups);
        }
        unset(self::$cache[$product->get_id()]);
    }

    /**
     * The group's products that can be sold right now, in the stored order.
     *
     * @param array{products:list<int>} $group
     * @return list<\WC_Product>
     */
    public static function items(array $group): array
    {
        $items = [];
        foreach ($group['products'] as $id) {
            $product = wc_get_product($id);
            if (
                $product instanceof \WC_Product
                && $product->is_type('simple')
                && $product->get_status() === 'publish'
                && $product->is_purchasable()
                && $product->is_in_stock()
            ) {
                $items[] = $product;
            }
        }
        return $items;
    }

    /** What an add-on is called as a choice: its own short label, else the product name. */
    public static function choice_name(\WC_Product $item): string
    {
        $label = trim((string) $item->get_meta(self::LABEL));
        return $label !== '' ? $label : $item->get_name();
    }

    public static function is_addon_only(int $product_id): bool
    {
        return get_post_meta($product_id, self::ADDON_ONLY, true) === 'yes';
    }

    public static function has_buttons(int $product_id): bool
    {
        return get_post_meta($product_id, self::BUTTONS, true) === 'yes';
    }

    /** @return list<string> */
    public static function picture_attributes(int $product_id): array
    {
        $stored = get_post_meta($product_id, self::PICTURES, true);
        return is_array($stored) ? array_values(array_filter(array_map('sanitize_title', $stored))) : [];
    }
}
