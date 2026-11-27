# Valolink WooCommerce

A **modular** WooCommerce / GeneratePress toolkit. Each feature is a module you toggle under
**Valolink WooCommerce** in wp-admin; a disabled module loads no code (zero footprint). The framework
mirrors the Valolink Plugin toolkit (Module contract, Registry, Loader, single non-autoloaded
`valolink_woo_settings` option). WooCommerce modules go here whether or not they need
GeneratePress; each module checks its own dependencies.

## Replacing Valolink GP Woo

Until 0.1.10 this plugin was **Valolink GP Woo** (`valolink-gp-woo/valolink-gp-woo.php`, repo
`valolink/valolink-gp-woo`). It got a new slug and a new repo in 0.2.0: WordPress can't move an
active plugin to another folder in an update, so the old repo keeps its last release and old installs
are never offered this one.

To switch a site over:

1. `wp plugin install valolink-woocommerce-<version>.zip`, then `wp plugin activate valolink-woocommerce`.
   Activation copies `valolink_gp_woo_settings` into `valolink_woo_settings` and deactivates the old
   plugin. While both are active this plugin stands down (both declare the `gpwc_*` functions).
2. Clear the page cache: cached pages still point at the old plugin's carousel CSS/JS.
3. Remove the old `valolink-gp-woo` folder **by hand**. Never delete it from wp-admin or with
   `wp plugin delete`: its uninstall deletes the `_gpwc_product_card` flags this plugin still uses.

Kept from the old name on purpose, because sites store them: the block name
`valolink-gp-woo/product-carousel` (in post content), the `_gpwc_product_card` Element meta, and the
`gpwc-*` CSS classes.

## Modules

### Product Card
Render a **GeneratePress Block Element** as the **WooCommerce product-loop card**, plus a set of
WooCommerce **dynamic tags**, a **block condition**, and an **add-to-cart shortcode** for
GenerateBlocks. Build your product card visually with GenerateBlocks, flag it, and it replaces
WooCommerce's default `content-product.php` on shop/archive loops.

Requires: WooCommerce, GeneratePress + GP Premium (Elements). GenerateBlocks (+ Pro for the
condition) for building the card.

### Product Carousel
A **Product Carousel** block: a horizontally-scrollable row of products with prev/next arrows.
Each product is rendered through the *same* `content-product.php` card the Product Card module
swaps in — so a carousel of "newest products" on the front page uses the exact same card as the
shop loop (one source of truth, no duplicated card markup). Sidebar settings: **source** (newest,
on sale, featured, best selling, top rated, or a category), **number of products**, **visible
columns**, and an arrows toggle. The block only owns the carousel shell (arrows + scrollable
track); card appearance comes from the shared template, and surrounding chrome (headings, panels)
is just regular blocks you wrap around it.

Requires: WooCommerce. The shared card appears only where a flagged Product Card Element's
Location matches the page the carousel sits on (otherwise WooCommerce's default card renders).

### Polylang
WooCommerce for the free Polylang (what Polylang for WooCommerce does in the paid version).
Off by default; no GeneratePress needed. Code: `src/Modules/Polylang/`.

- **Translatable:** products, product categories, tags, brands and attribute terms (regardless of
  Polylang's own settings). Variations, shipping classes and WooCommerce's internal taxonomies
  are shared.
- **Shared by a product's translations, kept in sync whichever one is edited:** prices and sale
  dates, SKU and GTIN (allowed to repeat within a family), stock, weight and dimensions,
  shipping and tax class, images and gallery, product type, visibility, categories, tags,
  brands, attributes, up-sells and cross-sells, and the variations themselves (made, updated and
  deleted to match). **Per language:** name, slug, descriptions, purchase note, button text,
  status, and the names and values of custom attributes.
- **Custom attributes match by position.** A translation keeps its own words for the attribute and
  option at the same place in the list; its variations follow. Options added later in the source
  arrive in the source language until translated. Taxonomy attribute terms (and categories) with
  no translation get one, named like the original, to be translated in wp-admin.
- **Stock moved by orders** (`wc_update_product_stock`) is applied to every language as the same
  change, so simultaneous orders in different languages don't overwrite each other.
- **A new translation** (Accesslink `create_translation`, Polylang's "+" in wp-admin, anything
  that links one) copies everything shared from the default-language product at the end of that
  request. Translations created through Accesslink therefore get their variations here.
- **Storefront:** cart, checkout, my account and terms resolve to the current language's page;
  the translated shop page is the product archive; the wc-ajax endpoint and mini-cart fragments
  keep the language; a cart filled in one language shows the other's products; coupons limited
  to products or categories accept their translations. The product archive always sits at the
  original shop page's address, whichever language last flushed the rewrite rules. Up-sells and
  cross-sells show in the shopper's language (untranslated ones are left out).
- **Settings texts:** global attribute labels and shipping method titles are Polylang strings
  (Languages → Translations, group "WooCommerce").
- **Addresses:** an English language gets WooCommerce's English bases (`/en/product/…`,
  `/en/product-category/…`, `/en/product-tag/…`, `/en/brand/…`) instead of the site's
  (`/en/tuote/…`); other languages keep the site's unless the
  `valolink_woo_polylang_permalink_bases` filter (`[type => base]`, `$lang`) names theirs. Old
  addresses 301 to the new ones. Directory mode and single-segment bases only.
- **Orders and emails:** an order stores its language (`_valolink_woo_language`); customer emails
  use it, the shop's own emails the default language, also when sent later from wp-admin. Texts
  typed into WooCommerce → Settings → Emails are Polylang strings (Languages → Translations,
  group "WooCommerce emails").

**Setup.** Enabling the module changes nothing yet. Polylang hides content without a language,
so products must have one before they become translatable: **Valolink WooCommerce → Polylang →
Run setup** (or `wp valolink-woo polylang setup`) gives every product and term without a language
the default one, makes products translatable, and adds translations of the shop, cart, checkout
and my account pages, copied from the default-language page (with whatever the site added to it,
e.g. a checkout script). Safe to run again. Then `wp valolink-woo polylang status` for counts per
language, `wp valolink-woo polylang sync --all` (or the admin button) to re-copy shared data
after changes made while the module was off.

**Coming from Polylang for WooCommerce.** The module does nothing while that add-on is active
(both would map the pages and sync products), and setup refuses. Deactivate the add-on and run
setup right after. Its page translations and products' languages are Polylang's own data, so they
carry over; WooCommerce's page settings may name the English pages, which keeps working, since the
storefront maps them to the current language. WP Rocket keeps the cart, checkout and account pages
out of its cache in every language by itself (its own Polylang support), as long as Polylang stays.

**Accesslink** (Valolink Plugin) translates products, attribute words and terms through its own
proposals; the module tells its guide (filter `valolink_accesslink_product_translations_synced`)
that the rest of a product follows from the original here.

### Delivery time
A delivery time field for the products that ship in another time than the rest of the shop.
Off by default; needs only WooCommerce. Code: `src/Modules/DeliveryTime/`.

The field is on the product's Shipping tab (meta `_vlwoo_delivery_time`, free text such as
"2–4 viikkoa"; a variation uses its parent's). A product with a value shows "Toimitusaika: …"
on its page above the add-to-cart form (`.vlwoo-delivery-time`), on its row in cart, mini-cart
and checkout, in one notice above cart and checkout that lists every such product, and on the
order line, so it is in the order e-mails and on the order's admin screen as it was promised
at the time of ordering. A product without a value shows nothing.
Filters: `valolink_woo_delivery_time` (value, product), `valolink_woo_delivery_time_text`.

## Usage

1. Create a GeneratePress **Block Element**, design the card with GenerateBlocks.
2. On the Element edit screen, tick **“Use this Element as the WooCommerce product-loop card”**
   (the *WooCommerce Product Card* box).
3. Set the Element's **GeneratePress display rules (Location)** to choose where the card applies —
   e.g. *Entire Site*, or a specific *Product Category Archive*. A location is **required**: an
   Element with no location set shows nowhere (same as a normal GeneratePress Element). Flag
   several Elements with different locations to show different cards on different archives.

### Building the card

- **Dynamic tags** (GenerateBlocks → Dynamic Data, or type them):
  `{{wc_price}}`, `{{wc_regular_price}}`, `{{wc_sale_price}}`, `{{wc_sale_percentage}}`,
  `{{wc_sale_start}}`, `{{wc_sale_end}}`, `{{wc_sale_days_left}}`,
  `{{wc_sku}}`, `{{wc_short_description}}`, `{{wc_categories}}`, `{{wc_weight}}`,
  `{{wc_dimensions}}`, `{{wc_stock_status}}`, `{{wc_stock_quantity}}`, `{{wc_availability}}`,
  `{{wc_rating}}`, `{{wc_review_count}}`, `{{wc_add_to_cart_url}}`, `{{wc_permalink}}`.
  The sale-date tags take a PHP `date()` format option, e.g. `{{wc_sale_end format:"j.n.Y"}}`.
  Product image: GenerateBlocks' built-in `{{featured_image}}` (a product image *is* the
  WordPress featured image). Empty tags hide their block unless you add `required:false`.
- **Conditions** (GenerateBlocks Pro → block conditions):
  - **WooCommerce Product** — rules `is on sale / featured / in stock / on backorder / purchasable / has reviews`.
  - **WooCommerce Product Archive** — rule `has description` (true when the current product
    category/tag archive's term description is non-empty).
- **Add to cart**: a core *Shortcode* block with `[wc_loop_cart]` (WooCommerce's ajax loop button).

## Building a release

```sh
./build.sh        # -> dist/valolink-woocommerce-<version>.zip
```

The zip contains a top-level `valolink-woocommerce/` folder, ready to install in WordPress.

## Updates from wp-admin

This plugin self-updates from this repo's GitHub **Releases**.

1. Set the repo in `valolink-woocommerce.php` (already set to `valolink/valolink-woocommerce`):
   ```php
   define('VALOLINK_WOO_GITHUB_REPO', 'valolink/valolink-woocommerce');
   ```
   (Set to `OWNER/REPO`, the updater stays disabled.)
2. Bump `Version:` in the header (and `VALOLINK_WOO_VERSION`).
3. Push a tag `vX.Y.Z`. The included GitHub Action builds the zip and publishes a Release with it
   attached. WordPress then shows the update on the Plugins screen.

A **Check for updates** row action on the Plugins screen forces an immediate re-check (clears the
cached GitHub release and WordPress's update transient) instead of waiting for the periodic cron.

### Add-ons
Accessories as products of their own instead of variations. Off by default; needs only
WooCommerce. Code: `src/Modules/Addons/`.

A product whose options each add to the price (tap, massage system, heater) multiplies into
dozens of variations that drift out of step. With this module the product keeps only the
variations that are different articles (size, handedness), and each option is an ordinary simple
product offered on its page.

- **Groups** (product edit screen → Add-ons tab): a label, a help text, the add-on products and
  how they are chosen: *pick one* (the first choice is "none", with its own name such as
  "Classic" or "No tap", an optional one-line note and a text for the comparison), *on/off each*,
  or *quantity each*. Under a pick-one group, "Read more and compare" opens each add-on product's
  long description; the short description is the one-line note on its row.
- **Price** is the add-on product's own price, sale price included. A price that differs by host
  product is another add-on product.
- **Cart:** a chosen add-on is its own line tied to the host line: same quantity, removed and
  restored with it, quantity not editable. Quantity add-ons (pillows) are ordinary lines. Orders
  get one row per add-on with its SKU, and the row says which product it belongs to.
- **Add-on only** (checkbox beside Virtual/Downloadable on a simple product): can't be added to
  the cart alone, and is hidden from the catalogue when saved.
- **Options as buttons:** the variation dropdowns drawn as buttons; for the attributes ticked
  under "Buttons with pictures" each button shows the image of the variation it leads to (which
  side goes against the wall). WooCommerce's own variation script keeps doing the matching.
- **Running total** under the groups: variation price + chosen add-ons, times the quantity.
- CLI: `wp valolink-woo addons get|set|copy` (JSON in and out) for setting up many products.
- Look: plain structure in the theme's colours; restyle through `--vlwoo-border`,
  `--vlwoo-active`, `--vlwoo-radius` or the `vlwoo-addons__*` / `vlwoo-choices__*` classes.
  Fixed shopper strings are English with Finnish built in (`Text.php`, filter
  `valolink_woo_addons_text`).
- **Pictures on choices:** an add-on with a product image shows it on its row, and choosing it
  shows the picture in the product gallery. A group can also carry its own pictures per choice
  (`images` in the group's JSON: add-on id or `none` → an attachment id, or rules
  `[{"when": {"attribute-slug": "value"}, "image": id}]`), for a choice that looks different in each
  host product and variation; such a group is drawn as picture cards that follow the shopper's
  variation choices. Picked on the Add-ons tab under each group: the same picture in every
  variation, or one per value of one variation attribute.
- **Name as an add-on** (General tab of the add-on product): a shorter name where it is a choice
  under a group's heading ("Comfort"); cart and orders keep the product name.
- **Quantity add-ons** show an "Add" button that becomes − n + once pressed.
- **Gallery in view:** on products with add-ons the gallery and summary sit in a box of their own
  (`.vlwoo-product-top`, filter `valolink_woo_addons_wrap_top`), so a theme can make the gallery
  sticky beside the long summary without it riding over the tabs. The module adds no layout.
