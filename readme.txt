=== Filtrova – Filterable Post Show ===
Contributors: bayejid00
Tags: post filter, ajax filter, product filter, post grid, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Filterable grids of posts, pages and WooCommerce or FluentCart products, with category pills, instant search, sorting and add to cart buttons.

== Description ==

**Filtrova – Filterable Post Show** shows your content in a clean, responsive grid that visitors can filter without reloading the page. Pick a content type and a category taxonomy, and the grid gets category pills or a dropdown, a search box, a sort menu, a result count and pagination.

It works with any public post type: blog posts, pages, **WooCommerce** products, **FluentCart** products, portfolios, events, team members, recipes and anything a theme or plugin registers.

= Features =

* **Any post type.** Posts, pages, WooCommerce products, FluentCart products and custom post types.
* **Quick setup.** Insert the **Filtrova** block, choose Posts or Products and a starting layout, and you're done. A **Filtrova Products** block variation starts with four columns of products.
* **Category filter.** Show the categories as pills or as a dropdown with checkboxes. Limit the grid to some categories only. On phones, pills scroll sideways on one line or wrap.
* **Instant search and sorting.** Search as you type, and sort by newest, oldest or title. The search box width and alignment are adjustable.
* **Grid and List layouts.** One to four columns, with separate columns and gaps for tablets and phones, and equal card heights.
* **Card content.** Show or hide the image, categories, title, date, price, excerpt and button. Choose the image size and shape (16:10, 4:3, 1:1 or 3:4), the excerpt length and the button text.
* **Card styles.** Classic cards with a soft shadow or Minimal cards without a box. Pick the accent, card, border, image, title and sale colors from your theme palette, and the corner radius.
* **Shop ready.** WooCommerce cards use the store's prices, sale and stock badges, catalog settings, and cart buttons. FluentCart cards show prices, price ranges, and stock badges. A single active variation can show a discount badge and a Buy now link when available. Shoppers choose options for products with multiple variations on the product page.
* **Smart defaults.** Sticky posts come first, and a grid never lists the post it is shown on.
* **Pagination.** Page numbers with "Page 2 of 5", collapsing to "‹ Page 2 of 5 ›" on phones, or no pagination.
* **Block and shortcode.** Use the block with a live preview, or the `[fpshow]` shortcode in any editor or page builder.
* **Accessible.** Real buttons and form controls, keyboard support, visible focus, result counts announced to screen readers and focus kept in place while filtering.
* **Lightweight.** Grid filtering uses vanilla JavaScript and the site's own REST API. WooCommerce handles its own AJAX cart. Filtrova's frontend assets load with a grid.

= Shortcode =

Basic use:

`[fpshow]`

WooCommerce products in four columns, with a category dropdown:

`[fpshow post_type="product" columns="4" per_page="8" filter_style="dropdown"]`

FluentCart products:

`[fpshow post_type="fluent-products"]`

All attributes:

* `post_type`: post type name. Default `post`.
* `filter_taxonomy`: the taxonomy of the category filter and the card labels. Default: the post type's categories, or its first public taxonomy.
* `include_terms`: up to 50 comma-separated term IDs. Only items in these terms are shown, and only these terms are offered as filters. Default: all.
* `sticky_first`: show sticky posts first, `yes` or `no`. Default `yes`.
* `exclude_current`: leave out the post the grid is shown on, `yes` or `no`. Default `yes`.
* `per_page`: items per page, 1 to 48. Default `9`.
* `orderby`: `date`, `modified`, `title` or `menu_order`. Default `date`.
* `order`: `DESC` or `ASC`. Default `DESC`.
* `layout`: `grid` or `list`. Default `grid`.
* `columns`: 1 to 4. Default `3`.
* `columns_tablet`, `columns_mobile`: 1 to 4 columns on screens up to 1024px and 767px wide. Default: automatic (one fewer than `columns` on tablets; one on phones, two for products).
* `gap`, `gap_tablet`, `gap_mobile`: space between cards in pixels, 0 to 80. Default `24`, `20` and `16`.
* `equal_heights`: `yes` or `no`. Default `yes`.
* `show_filters`, `show_search`, `show_sort`, `show_count`: `yes` or `no`. Default `yes`.
* `filter_style`: `pills` or `dropdown`. Default `pills`.
* `pills_mobile`: `swipe` (one line) or `wrap`. Default `swipe`.
* `search_width`: search box width in percent, 20 to 100. Default `100`.
* `search_align`: `left`, `center` or `right`. Applies when `search_width` is below 100. Default `left`.
* `show_image`, `show_terms`, `show_title`, `show_date`, `show_price`, `show_excerpt`, `show_button`: `yes` or `no`. Default `yes`.
* `image_size`: any registered image size, such as `medium`, `large` or `woocommerce_thumbnail`. Default `medium_large`.
* `image_ratio`: `16-10`, `4-3`, `1-1` or `3-4`. Default: 16:10 for posts, 4:3 for products.
* `excerpt_words`: 5 to 100. Default `20`.
* `button_text`: custom "Read more" label. Default "Read article" for posts and "Read more" for other types. Product buttons use the store's own text.
* `pagination`: `numbers` or `none`. Default `numbers`.
* `scroll_top`: scroll back to the top of the grid when the page changes, `yes` or `no`. Default `yes`.
* `card_style`: `classic` or `minimal`. Default `classic`.
* `accent_color`, `card_background`, `card_border`, `image_background`, `title_color`, `sale_color`: hex colors such as `#4338ca`. Default: the plugin's own palette.
* `radius`: corner radius in pixels, 0 to 40. Default `18`.

= For developers =

Every part of the grid can be extended without editing plugin files.

PHP filters: `fpshow_config_defaults`, `fpshow_choices`, `fpshow_block_keys`, `fpshow_sanitize_config`, `fpshow_sanitize_state`, `fpshow_post_types`, `fpshow_available_taxonomies`, `fpshow_product_types`, `fpshow_sort_options`, `fpshow_show_bar`, `fpshow_filter_terms`, `fpshow_query_args`, `fpshow_card_data`, `fpshow_title_tag`, `fpshow_wrapper_classes`, `fpshow_style_vars`, `fpshow_rest_response`, `fpshow_editor_data`.

PHP actions: `fpshow_loaded`, `fpshow_enqueue_assets`, `fpshow_filter_controls`, `fpshow_filters_after`, `fpshow_card_footer`, `fpshow_pagination`.

`fpshow_choices` adds values to the choice settings (`layout`, `filter_style`, `pills_mobile`, `pagination`, `card_style`, `image_ratio`). A pagination type added this way is printed by the `fpshow_pagination` action: inside `.fpshow__pagination`, any button with `data-page` loads that page, and `data-append` adds it below the current results.

JavaScript: `window.FPShow.init( container )` initializes grids added later, and each grid element has a `fpshow` property with `setTerms( terms )`, `refresh()` and `load( options )`. The `fpshow:init`, `fpshow:beforefetch`, `fpshow:updated`, `fpshow:filterui` and `fpshow:clear` events bubble from each grid. In the editor, two `wp.hooks` filters let add-ons extend the block settings: `fpshow.editor.options` adds options to a choice setting, and `fpshow.editor.slot` adds controls.

CSS custom properties on `.fpshow`: `--fpshow-columns`, `--fpshow-columns-tablet`, `--fpshow-columns-mobile`, `--fpshow-gap`, `--fpshow-gap-tablet`, `--fpshow-gap-mobile`, `--fpshow-radius`, `--fpshow-accent`, `--fpshow-accent-text`, `--fpshow-ink`, `--fpshow-text`, `--fpshow-muted`, `--fpshow-title`, `--fpshow-sale`, `--fpshow-card-bg`, `--fpshow-card-border`, `--fpshow-card-padding`, `--fpshow-image-bg`, `--fpshow-image-ratio`, `--fpshow-shadow`, `--fpshow-shadow-hover`, `--fpshow-control-bg` and `--fpshow-control-border`.

= Privacy =

Filtrova does not collect personal data, does not set cookies and does not connect to any external service.

== Installation ==

1. In your dashboard, go to **Plugins → Add New**, search for "Filtrova", then install and activate it. You can also upload the plugin folder to `/wp-content/plugins/`.
2. Edit a page and add the **Filtrova** block, or add the `[fpshow]` shortcode.
3. Choose Posts or Products and a starting layout. Fine-tune the content, layout, filter bar, cards and pagination in the block settings, and the colors and card style under the Styles tab.

== Frequently Asked Questions ==

= Which content types can I show? =

Any public post type. Posts, pages, WooCommerce products, FluentCart products and custom post types from your theme or other plugins all work. Media attachments are not offered.

= Which taxonomy becomes the filter? =

The post type's categories by default (Categories, Product categories). You can pick any other public taxonomy with an admin screen, such as tags or brands. Internal taxonomies, such as WooCommerce's product visibility, are never offered. Each grid filters by one taxonomy.

= How do several chosen categories combine? =

With pills, one category is chosen at a time. In a dropdown, up to 20 terms can be checked, and items in any of them are shown. Choosing a parent category includes its child categories.

= Are hidden or private items shown? =

The grid shows published items without a password. WooCommerce products follow catalog visibility when browsing and search visibility when searching. Products set to hidden in both places stay hidden, and the store's out-of-stock setting applies.

= Does it work without JavaScript? =

Yes. Visitors without JavaScript see the first page of results. The filter bar and the pagination need JavaScript, so they appear once the script runs.

= Does it work with page caching? =

Yes. The first page is regular page content, and filtered results come from a read-only REST API endpoint that needs no login or security token, so cached pages keep working.

= Filtering shows "Something went wrong" =

Filtered results load from the REST API route `fpshow/v1/results`. Some security plugins block the REST API for visitors who are not logged in. Allow this route in the security plugin's settings and filtering will work again.

= Can I show several grids on one page? =

Yes. Each grid has its own settings and filters.

= How do I change the colors? =

Select the block and open the Styles tab to pick the accent, card, border, image, title and sale colors from your theme palette. With the shortcode, use the color attributes, or add custom CSS such as `.fpshow { --fpshow-accent: #b00020; }`.

= Can I change the breakpoints? =

Tablet settings apply up to 1024px and phone settings up to 767px. These match common theme breakpoints and are fixed.

== Screenshots ==

1. Post grid with search, category filtering, sorting and pagination.
2. Instant post search with the category dropdown open.
3. WooCommerce product grid with sale badges, prices and Add to cart buttons.
4. WooCommerce products filtered to the Hoodies category.
5. FluentCart product grid with price ranges and View product links.
6. Responsive FluentCart product cards on a mobile screen.
7. Find Filtrova Posts and Filtrova Products in the WordPress block inserter.
8. Choose the content source, taxonomy and query settings in the block editor.
9. Configure grid layout, device-specific columns and spacing.
10. Customize card style, colors and corner radius in the Styles tab.

== Changelog ==

= 0.1.3 =
* Update the WordPress tested-up-to declaration to 7.2.

= 0.1.2 =
* Batch FluentCart product details, price ranges, and checkout variation data per grid page.
* Keep WooCommerce cart links on storefront pages after filtering. Link FluentCart products with multiple variations to their product pages.
* Search for categories by name in the block editor and save selections by term ID. Show filter limits and request errors in the grid.
* Load frontend block styles only when the block renders and recover when a requested results page is no longer available.

= 0.1.1 =
* Initial version.
* Filtrova block with a quick setup screen, a live preview and a Filtrova Products variation, and the `[fpshow]` shortcode.
* Category filter as pills or a dropdown, search, sorting, result count, active filter chips and page numbers.
* Grid and List layouts, columns and gaps for desktop, tablets and phones, and equal card heights.
* Classic and Minimal card styles, theme palette colors, corner radius and image shapes.
* WooCommerce and FluentCart prices, discount and stock badges, and add to cart or buy now buttons.

== Upgrade Notice ==

= 0.1.3 =
Updates the WordPress tested-up-to declaration to 7.2.

= 0.1.2 =
Improves FluentCart grid performance and fixes cart links and filter controls.

= 0.1.1 =
Initial version.
