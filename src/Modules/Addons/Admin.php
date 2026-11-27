<?php

declare(strict_types=1);

namespace Valolink\Woo\Modules\Addons;

/**
 * Product edit screen: the "Add-ons" tab (groups, option buttons) on the host product and the
 * "Add-on only" checkbox on the add-on product.
 */
final class Admin
{
    public function register(): void
    {
        add_filter('product_type_options', [$this, 'type_option']);
        add_filter('woocommerce_product_data_tabs', [$this, 'tab']);
        add_action('woocommerce_product_data_panels', [$this, 'panel']);
        add_action('woocommerce_admin_process_product_object', [$this, 'save']);
        add_action('woocommerce_product_options_general_product_data', [$this, 'label_field']);
        // After WooCommerce has registered its admin stylesheet, which the tab's styles ride on.
        add_action('admin_enqueue_scripts', [$this, 'assets'], 20);
    }

    /** General tab: what the product is called as a choice on another product's page. */
    public function label_field(): void
    {
        global $product_object;
        echo '<div class="options_group show_if_simple">';
        woocommerce_wp_text_input([
            'id'          => Groups::LABEL,
            'value'       => $product_object instanceof \WC_Product ? (string) $product_object->get_meta(Groups::LABEL) : '',
            'label'       => __('Name as an add-on', 'valolink-woocommerce'),
            'desc_tip'    => true,
            'description' => __('A shorter name for this product where it is a choice on another product\'s page, under its group\'s heading: "Comfort" rather than "Comfort massage system". Cart and orders keep the product name.', 'valolink-woocommerce'),
        ]);
        echo '</div>';
    }

    public function type_option(mixed $options): mixed
    {
        if (!is_array($options)) {
            return $options;
        }
        $options['vlwoo_addon_only'] = [
            'id'            => '_vlwoo_addon_only',
            'wrapper_class' => 'show_if_simple',
            'label'         => __('Add-on only', 'valolink-woocommerce'),
            'description'   => __('Can be bought only as an add-on chosen on another product\'s page. Hidden from the catalogue.', 'valolink-woocommerce'),
            'default'       => Groups::is_addon_only((int) get_the_ID()) ? 'yes' : 'no',
        ];
        return $options;
    }

    public function tab(mixed $tabs): mixed
    {
        if (is_array($tabs)) {
            $tabs['vlwoo_addons'] = [
                'label'    => __('Add-ons', 'valolink-woocommerce'),
                'target'   => 'vlwoo_addons_product_data',
                'class'    => ['show_if_simple', 'show_if_variable'],
                'priority' => 65,
            ];
        }
        return $tabs;
    }

    public function assets(mixed $hook): void
    {
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'product') {
            return;
        }
        $url = VALOLINK_WOO_URL . 'src/Modules/Addons/assets/';
        wp_enqueue_media();
        wp_enqueue_script('vlwoo-addons-admin', $url . 'admin.js', ['jquery', 'wc-enhanced-select'], VALOLINK_WOO_VERSION, true);
        wp_add_inline_script('vlwoo-addons-admin', 'window.vlwooAddonsAdmin = ' . wp_json_encode($this->picker_data()) . ';', 'before');
        wp_add_inline_style('woocommerce_admin_styles', '
            #vlwoo_addons_product_data .vlwoo-group { border: 1px solid #dcdcde; margin: 12px; background: #fff; }
            #vlwoo_addons_product_data .vlwoo-group__head { display: flex; justify-content: space-between; align-items: center; padding: 6px 12px; background: #f6f7f7; border-bottom: 1px solid #dcdcde; cursor: move; }
            #vlwoo_addons_product_data .vlwoo-group .form-field .select2-container { width: 50% !important; }
            #vlwoo_addons_product_data .vlwoo-group textarea { height: 3.5em; }
            #vlwoo_addons_product_data .vlwoo-pics { padding: 0 12px 12px 162px; }
            #vlwoo_addons_product_data .vlwoo-pics select { float: none; width: auto; max-width: 100%; margin: 0 0 8px; }
            #vlwoo_addons_product_data .vlwoo-pics table { border-collapse: collapse; }
            #vlwoo_addons_product_data .vlwoo-pics th, #vlwoo_addons_product_data .vlwoo-pics td { padding: 4px 12px 4px 0; text-align: left; vertical-align: middle; font-weight: 400; }
            #vlwoo_addons_product_data .vlwoo-pics thead th { color: #646970; font-size: 12px; }
            #vlwoo_addons_product_data .vlwoo-pic { position: relative; display: inline-block; }
            #vlwoo_addons_product_data .vlwoo-pic__pick { display: block; width: 64px; height: 64px; padding: 0; border: 1px dashed #8c8f94; border-radius: 2px; background: #f6f7f7; color: #646970; font-size: 20px; line-height: 1; cursor: pointer; overflow: hidden; }
            #vlwoo_addons_product_data .vlwoo-pic__pick.has-image { border-style: solid; }
            #vlwoo_addons_product_data .vlwoo-pic__pick img { display: block; width: 100%; height: 100%; object-fit: cover; }
            #vlwoo_addons_product_data .vlwoo-pic__remove { position: absolute; top: -6px; right: -6px; width: 18px; height: 18px; padding: 0; border: 0; border-radius: 50%; background: #d63638; color: #fff; font-size: 12px; line-height: 18px; cursor: pointer; }
            #vlwoo_addons_product_data .vlwoo-pics .description { display: block; margin: 6px 0 0; }
        ');
    }

    /**
     * What the picture picker (admin.js) needs: the product's variation attributes with the
     * values the variation dropdowns submit, and a thumbnail for every picture already chosen.
     *
     * @return array<string, mixed>
     */
    private function picker_data(): array
    {
        global $post;
        $product = $post instanceof \WP_Post ? wc_get_product($post->ID) : null;

        $attributes = [];
        $thumbs = [];
        if ($product instanceof \WC_Product) {
            foreach ($product->get_attributes() as $attribute) {
                if (!$attribute instanceof \WC_Product_Attribute || !$attribute->get_variation()) {
                    continue;
                }
                $options = [];
                if ($attribute->is_taxonomy()) {
                    foreach ($attribute->get_terms() ?: [] as $term) {
                        $options[] = ['value' => $term->slug, 'label' => $term->name];
                    }
                } else {
                    foreach ($attribute->get_options() as $option) {
                        $options[] = ['value' => (string) $option, 'label' => (string) $option];
                    }
                }
                $attributes[] = [
                    'slug'    => sanitize_title($attribute->get_name()),
                    'label'   => wc_attribute_label($attribute->get_name(), $product),
                    'options' => $options,
                ];
            }
            foreach (Groups::for_product($product->get_id()) as $group) {
                foreach ($group['images'] as $rules) {
                    foreach ($rules as $rule) {
                        $thumbs[$rule['image']] = (string) wp_get_attachment_image_url($rule['image'], 'thumbnail');
                    }
                }
            }
        }

        return [
            'attributes' => $attributes,
            'thumbs'     => (object) $thumbs,
            'i18n'       => [
                'pictures' => __('Pictures', 'valolink-woocommerce'),
                'same'     => __('The same in every variation', 'valolink-woocommerce'),
                /* translators: %s: attribute name */
                'by'       => __('Differ by %s', 'valolink-woocommerce'),
                'choice'   => __('Choice', 'valolink-woocommerce'),
                'picture'  => __('Picture', 'valolink-woocommerce'),
                'none'     => __('None', 'valolink-woocommerce'),
                'choose'   => __('Choose a picture', 'valolink-woocommerce'),
                'remove'   => __('Remove the picture', 'valolink-woocommerce'),
                'help'     => __('This product\'s own pictures of the choices, such as the massage system in this tub. With them the group is drawn as picture cards; without, each add-on shows its own product image.', 'valolink-woocommerce'),
            ],
        ];
    }

    public function panel(): void
    {
        global $product_object;
        if (!$product_object instanceof \WC_Product) {
            return;
        }
        $id = $product_object->get_id();
        $groups = Groups::for_product($id);

        echo '<div id="vlwoo_addons_product_data" class="panel woocommerce_options_panel hidden">';
        echo '<div class="options_group"><p class="form-field" style="padding-left:12px!important">'
            . esc_html__('Other products offered on this product\'s page. A chosen add-on goes to the cart as its own line, tied to this product: same quantity, removed with it. The price is the add-on product\'s own price.', 'valolink-woocommerce')
            . '</p></div>';

        echo '<div class="vlwoo-groups">';
        foreach ($groups as $index => $group) {
            $this->group_fields((string) $index, $group);
        }
        echo '</div>';
        echo '<script type="text/html" id="tmpl-vlwoo-group">';
        $this->group_fields('__i__', ['id' => '', 'label' => '', 'mode' => 'one', 'none_label' => '', 'none_note' => '', 'none_details' => '', 'description' => '', 'products' => [], 'images' => []]);
        echo '</script>';
        echo '<p class="toolbar" style="padding:0 12px"><button type="button" class="button vlwoo-group-add">' . esc_html__('Add group', 'valolink-woocommerce') . '</button></p>';
        echo '<input type="hidden" name="vlwoo_addons_posted" value="1">';

        echo '<div class="options_group show_if_variable">';
        woocommerce_wp_checkbox([
            'id'          => '_vlwoo_option_buttons',
            'value'       => Groups::has_buttons($id) ? 'yes' : 'no',
            'label'       => __('Options as buttons', 'valolink-woocommerce'),
            'description' => __('Draw the variation dropdowns as buttons.', 'valolink-woocommerce'),
        ]);

        $pictured = Groups::picture_attributes($id);
        $boxes = '';
        foreach ($product_object->get_attributes() as $attribute) {
            if (!$attribute instanceof \WC_Product_Attribute || !$attribute->get_variation()) {
                continue;
            }
            $slug = sanitize_title($attribute->get_name());
            $boxes .= '<li><label><input type="checkbox" name="_vlwoo_option_pictures[]" value="' . esc_attr($slug) . '"' . checked(in_array($slug, $pictured, true), true, false) . '> '
                . esc_html(wc_attribute_label($attribute->get_name(), $product_object)) . '</label></li>';
        }
        if ($boxes !== '') {
            echo '<fieldset class="form-field"><legend>' . esc_html__('Buttons with pictures', 'valolink-woocommerce') . '</legend><ul class="wc-radios">' . $boxes . '</ul>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                . '<span class="description" style="display:block;clear:both">' . esc_html__('Each button shows the image of the variation it leads to.', 'valolink-woocommerce') . '</span></fieldset>';
        }
        echo '</div></div>';
    }

    /** @param array{id:string,label:string,mode:string,none_label:string,description:string,products:list<int>} $group */
    private function group_fields(string $index, array $group): void
    {
        $name = 'vlwoo_addon_groups[' . $index . ']';
        $modes = [
            'one'    => __('Pick one', 'valolink-woocommerce'),
            'toggle' => __('On / off each', 'valolink-woocommerce'),
            'qty'    => __('Quantity each (ordinary cart lines)', 'valolink-woocommerce'),
        ];

        echo '<div class="vlwoo-group"><div class="vlwoo-group__head"><strong>' . esc_html($group['label'] !== '' ? $group['label'] : __('New group', 'valolink-woocommerce')) . '</strong>'
            . '<a href="#" class="delete vlwoo-group-remove">' . esc_html__('Remove', 'valolink-woocommerce') . '</a></div>';
        echo '<input type="hidden" name="' . esc_attr($name) . '[id]" value="' . esc_attr($group['id']) . '">';
        // The picture picker (admin.js) keeps this in step; Groups::sanitize reads the JSON.
        echo '<input type="hidden" class="vlwoo-group-images" name="' . esc_attr($name) . '[images]" value="' . esc_attr((string) wp_json_encode((object) ($group['images'] ?? []))) . '">';

        echo '<p class="form-field"><label>' . esc_html__('Label', 'valolink-woocommerce') . '</label>'
            . '<input type="text" class="short vlwoo-group-label" name="' . esc_attr($name) . '[label]" value="' . esc_attr($group['label']) . '"></p>';

        echo '<p class="form-field"><label>' . esc_html__('Choice', 'valolink-woocommerce') . '</label><select class="select short vlwoo-group-mode" name="' . esc_attr($name) . '[mode]">';
        foreach ($modes as $value => $label) {
            echo '<option value="' . esc_attr($value) . '"' . selected($group['mode'], $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></p>';

        echo '<p class="form-field vlwoo-group-none"><label>' . esc_html__('Name of "none"', 'valolink-woocommerce') . '</label>'
            . '<input type="text" class="short vlwoo-group-none-label" name="' . esc_attr($name) . '[none_label]" value="' . esc_attr($group['none_label']) . '" placeholder="' . esc_attr__('e.g. Classic, No tap', 'valolink-woocommerce') . '">'
            . wc_help_tip(__('The first choice, selected by default, that adds nothing to the cart.', 'valolink-woocommerce')) . '</p>';

        echo '<p class="form-field vlwoo-group-none"><label>' . esc_html__('Note on "none"', 'valolink-woocommerce') . '</label>'
            . '<input type="text" class="short" name="' . esc_attr($name) . '[none_note]" value="' . esc_attr($group['none_note']) . '"></p>';
        echo '<p class="form-field vlwoo-group-none"><label>' . esc_html__('"None" in the comparison', 'valolink-woocommerce') . '</label>'
            . '<textarea class="short" style="height:7em" name="' . esc_attr($name) . '[none_details]">' . esc_textarea($group['none_details']) . '</textarea>'
            . wc_help_tip(__('Shown under the group in "Read more and compare", beside each add-on product\'s own description. HTML allowed.', 'valolink-woocommerce')) . '</p>';

        echo '<p class="form-field"><label>' . esc_html__('Products', 'valolink-woocommerce') . '</label>'
            . '<select class="wc-product-search" multiple="multiple" style="width:50%" name="' . esc_attr($name) . '[products][]" data-sortable="true" data-placeholder="' . esc_attr__('Search for a product…', 'valolink-woocommerce') . '" data-action="woocommerce_json_search_products">';
        foreach ($group['products'] as $product_id) {
            $item = wc_get_product($product_id);
            if ($item instanceof \WC_Product) {
                echo '<option value="' . esc_attr((string) $product_id) . '" selected="selected">' . esc_html(wp_strip_all_tags($item->get_formatted_name())) . '</option>';
            }
        }
        echo '</select></p>';

        echo '<p class="form-field"><label>' . esc_html__('Help text', 'valolink-woocommerce') . '</label>'
            . '<textarea class="short" name="' . esc_attr($name) . '[description]">' . esc_textarea($group['description']) . '</textarea></p>';
        echo '<div class="vlwoo-pics"></div>';
        echo '</div>';
    }

    public function save(mixed $product): void
    {
        // phpcs:disable WordPress.Security.NonceVerification -- WooCommerce verified its meta box nonce
        if (!$product instanceof \WC_Product || !isset($_POST['vlwoo_addons_posted'])) {
            return;
        }

        $addon_only = isset($_POST['_vlwoo_addon_only']) && $product->is_type('simple');
        if ($addon_only) {
            $product->update_meta_data(Groups::ADDON_ONLY, 'yes');
            $product->set_catalog_visibility('hidden');
        } else {
            $product->delete_meta_data(Groups::ADDON_ONLY);
        }

        $label = isset($_POST[Groups::LABEL]) ? sanitize_text_field(wp_unslash($_POST[Groups::LABEL])) : '';
        if ($label === '') {
            $product->delete_meta_data(Groups::LABEL);
        } else {
            $product->update_meta_data(Groups::LABEL, $label);
        }

        Groups::save($product, isset($_POST['vlwoo_addon_groups']) ? wp_unslash($_POST['vlwoo_addon_groups']) : []); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Groups::sanitize

        if (isset($_POST['_vlwoo_option_buttons'])) {
            $product->update_meta_data(Groups::BUTTONS, 'yes');
        } else {
            $product->delete_meta_data(Groups::BUTTONS);
        }

        $pictures = isset($_POST['_vlwoo_option_pictures']) ? array_values(array_filter(array_map('sanitize_title', (array) wp_unslash($_POST['_vlwoo_option_pictures'])))) : [];
        if ($pictures === []) {
            $product->delete_meta_data(Groups::PICTURES);
        } else {
            $product->update_meta_data(Groups::PICTURES, $pictures);
        }
        // phpcs:enable
    }
}
