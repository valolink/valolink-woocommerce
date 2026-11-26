<?php

declare(strict_types=1);

namespace Valolink\Woo\Modules\Polylang;

/**
 * Product, category, tag and brand addresses with their bases in the visitor's language:
 * /en/product/… instead of /en/tuote/…, as Polylang Pro's "translate slugs" does.
 *
 * An English language gets WooCommerce's own English bases; other languages keep the site's
 * bases unless `valolink_woo_polylang_permalink_bases` names theirs. Only Polylang's directory
 * mode (/en/…) and single-segment bases are handled. Old addresses keep resolving and are
 * redirected to the new ones.
 */
final class PermalinkBases
{
    /** Bump when the rules change, so the module flushes them once. */
    public const RULES_VERSION = 1;

    private const ENGLISH = [
        'product'       => 'product',
        'product_cat'   => 'product-category',
        'product_tag'   => 'product-tag',
        'product_brand' => 'brand',
    ];

    /** @var array<string, array<string, array{0: string, 1: string}>> */
    private array $pairs = [];

    public function register(): void
    {
        add_filter('post_type_link', [$this, 'post_link'], 30, 2);
        add_filter('term_link', [$this, 'term_link'], 30, 3);
        foreach (array_keys(self::ENGLISH) as $type) {
            // After Polylang's own filter (10), which adds the (en)/ prefix these rules copy.
            add_filter($type . '_rewrite_rules', fn ($rules) => $this->rules((array) $rules, $type), 20);
        }
        add_action('template_redirect', [$this, 'redirect_old_base'], 3);
    }

    public function post_link($link, $post)
    {
        if (!$post instanceof \WP_Post || $post->post_type !== 'product') {
            return $link;
        }
        return $this->swap((string) $link, 'product', Pll::post_language($post->ID));
    }

    public function term_link($link, $term, $taxonomy)
    {
        if (!$term instanceof \WP_Term || !isset(self::ENGLISH[$taxonomy])) {
            return $link;
        }
        return $this->swap((string) $link, (string) $taxonomy, Pll::term_language($term->term_id));
    }

    /**
     * For each language with its own base, a copy of every "(…lang…)/<base>/…" rule with the
     * language's base, placed before the original. The capture groups stay as they were.
     *
     * @param array<string, string> $rules
     * @return array<string, string>
     */
    public function rules(array $rules, string $type): array
    {
        $root = (string) $GLOBALS['wp_rewrite']->root;
        $wanted = [];
        foreach (Pll::languages() as $lang) {
            if (isset($this->pairs($lang)[$type])) {
                $wanted[$lang] = $this->pairs($lang)[$type];
            }
        }
        if ($wanted === []) {
            return $rules;
        }

        $out = [];
        foreach ($rules as $regex => $query) {
            foreach ($wanted as $lang => [$from, $to]) {
                $pattern = '#^' . preg_quote($root, '#') . '\(([^)/]+)\)/' . preg_quote($from, '#') . '/(.*)$#';
                if (preg_match($pattern, (string) $regex, $m) && in_array($lang, explode('|', $m[1]), true)) {
                    $out[$root . '(' . $lang . ')/' . $to . '/' . $m[2]] = $query;
                }
            }
            $out[$regex] = $query;
        }
        return $out;
    }

    /** An old address (/en/tuote/…) of a product or term goes to its address now. */
    public function redirect_old_base(): void
    {
        $lang = Pll::current();
        $type = '';
        if (is_singular('product')) {
            $type = 'product';
        } elseif (is_tax(array_keys(self::ENGLISH))) {
            $type = (string) (get_queried_object()->taxonomy ?? '');
        }
        $pair = $type === '' ? null : ($this->pairs($lang)[$type] ?? null);
        if ($pair === null) {
            return;
        }

        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $old = '/' . $lang . '/' . $pair[0] . '/';
        $pos = strpos($uri, $old);
        if ($pos === false) {
            return;
        }

        $home = (array) wp_parse_url((string) get_option('home'));
        $origin = ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? '') . (isset($home['port']) ? ':' . $home['port'] : '');
        wp_safe_redirect($origin . substr_replace($uri, '/' . $lang . '/' . $pair[1] . '/', $pos, strlen($old)), 301);
        exit;
    }

    private function swap(string $link, string $type, string $lang): string
    {
        $pair = $this->pairs($lang)[$type] ?? null;
        if ($pair === null) {
            return $link;
        }
        $old = '/' . $lang . '/' . $pair[0] . '/';
        $pos = strpos($link, $old);
        return $pos === false ? $link : substr_replace($link, '/' . $lang . '/' . $pair[1] . '/', $pos, strlen($old));
    }

    /**
     * The language's bases that differ from the site's, as type => [site's base, language's].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private function pairs(string $lang): array
    {
        if ($lang === '' || $lang === Pll::default_language()) {
            return [];
        }
        if (isset($this->pairs[$lang])) {
            return $this->pairs[$lang];
        }

        $language = Pll::language_object($lang);
        $english = $language !== null && str_starts_with((string) $language->locale, 'en');
        $bases = (array) apply_filters('valolink_woo_polylang_permalink_bases', $english ? self::ENGLISH : [], $lang);

        $pairs = [];
        foreach ($bases as $type => $base) {
            $from = isset(self::ENGLISH[$type]) ? $this->site_base((string) $type) : '';
            $to = trim((string) $base, '/');
            if ($from !== '' && $to !== '' && $to !== $from && !str_contains($to, '/')) {
                $pairs[(string) $type] = [$from, $to];
            }
        }
        return $this->pairs[$lang] = $pairs;
    }

    /** The base WooCommerce registered the type with, or '' when it isn't a single plain segment. */
    private function site_base(string $type): string
    {
        $object = $type === 'product' ? get_post_type_object($type) : get_taxonomy($type);
        $rewrite = is_object($object) ? $object->rewrite : false;
        $slug = is_array($rewrite) ? trim((string) ($rewrite['slug'] ?? ''), '/') : '';
        return $slug === '' || str_contains($slug, '/') || str_contains($slug, '%') ? '' : $slug;
    }
}
