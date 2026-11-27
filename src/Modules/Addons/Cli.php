<?php

declare(strict_types=1);

namespace Valolink\Woo\Modules\Addons;

/**
 * Add-on groups from the command line.
 *
 * ## EXAMPLES
 *
 *     wp valolink-woo addons get 123
 *     wp valolink-woo addons set 123 groups.json
 *     wp valolink-woo addons copy 123 124 125
 */
final class Cli
{
    /**
     * A product's add-on groups and option settings as JSON.
     *
     * <product>
     * : Product id.
     */
    public function get(array $args): void
    {
        $product = $this->product($args[0]);
        \WP_CLI::line((string) wp_json_encode($this->export($product), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Set a product's add-on groups and option settings from a JSON file ("-" for stdin).
     * Shape: {"groups": [{"label", "mode", "none_label", "description", "products": [ids]}],
     * "buttons": true, "pictures": ["attribute-slug"]}. Keys left out are left as they are.
     *
     * <product>
     * : Product id.
     *
     * <file>
     * : JSON file, or - for stdin.
     */
    public function set(array $args): void
    {
        $product = $this->product($args[0]);
        $json = $args[1] === '-' ? stream_get_contents(STDIN) : file_get_contents($args[1]);
        $data = json_decode((string) $json, true);
        if (!is_array($data)) {
            \WP_CLI::error('Not valid JSON.');
        }
        $this->import($product, $data);
        \WP_CLI::success(sprintf('%s: %d groups.', $product->get_name(), count(Groups::for_product($product->get_id()))));
    }

    /**
     * Copy one product's add-on groups and option settings to others.
     *
     * <from>
     * : Product id to copy from.
     *
     * <to>...
     * : Product ids to copy to.
     */
    public function copy(array $args): void
    {
        $data = $this->export($this->product(array_shift($args)));
        foreach ($args as $id) {
            $product = $this->product($id);
            $this->import($product, $data);
            \WP_CLI::line('Copied to ' . $product->get_name());
        }
    }

    private function product(string $id): \WC_Product
    {
        $product = wc_get_product((int) $id);
        if (!$product instanceof \WC_Product) {
            \WP_CLI::error("No product $id.");
        }
        return $product;
    }

    /** @return array{groups: list<array<string, mixed>>, buttons: bool, pictures: list<string>} */
    private function export(\WC_Product $product): array
    {
        return [
            'groups'   => Groups::for_product($product->get_id()),
            'buttons'  => Groups::has_buttons($product->get_id()),
            'pictures' => Groups::picture_attributes($product->get_id()),
        ];
    }

    /** @param array<string, mixed> $data */
    private function import(\WC_Product $product, array $data): void
    {
        if (array_key_exists('groups', $data)) {
            Groups::save($product, $data['groups']);
        }
        if (array_key_exists('buttons', $data)) {
            $data['buttons'] ? $product->update_meta_data(Groups::BUTTONS, 'yes') : $product->delete_meta_data(Groups::BUTTONS);
        }
        if (array_key_exists('pictures', $data)) {
            $pictures = array_values(array_filter(array_map('sanitize_title', (array) $data['pictures'])));
            $pictures === [] ? $product->delete_meta_data(Groups::PICTURES) : $product->update_meta_data(Groups::PICTURES, $pictures);
        }
        $product->save();
    }
}
