<?php
/**
 * Grid settings and visitor filter state.
 *
 * @package FPShow
 */

namespace FPShow;

defined( 'ABSPATH' ) || exit;

/**
 * Every value that reaches a query or the markup passes through this class.
 * Settings come from shortcode attributes, block attributes or the public
 * REST endpoint, so all of them are treated as untrusted input and checked
 * against allow-lists and numeric limits.
 */
final class Config {

	const MAX_PER_PAGE   = 48;
	const MAX_COLUMNS    = 4;
	const MAX_TAXONOMIES = 5;
	const MAX_TERMS      = 20;
	const MAX_INCLUDE    = 50;
	const MAX_SEARCH     = 100;
	const MAX_PAGE       = 10000;
	const MAX_BUTTON     = 60;
	const MAX_GAP        = 80;
	const MAX_RADIUS     = 40;

	/**
	 * Block attribute names mapped to setting keys.
	 *
	 * @var array<string,string>
	 */
	const BLOCK_KEYS = array(
		'postType'        => 'post_type',
		'filterTaxonomy'  => 'filter_taxonomy',
		'includeTerms'    => 'include_terms',
		'stickyFirst'     => 'sticky_first',
		'excludeCurrent'  => 'exclude_current',
		'perPage'         => 'per_page',
		'orderBy'         => 'orderby',
		'order'           => 'order',
		'layout'          => 'layout',
		'columns'         => 'columns',
		'columnsTablet'   => 'columns_tablet',
		'columnsMobile'   => 'columns_mobile',
		'gap'             => 'gap',
		'gapTablet'       => 'gap_tablet',
		'gapMobile'       => 'gap_mobile',
		'equalHeights'    => 'equal_heights',
		'showSearch'      => 'show_search',
		'searchWidth'     => 'search_width',
		'searchAlign'     => 'search_align',
		'showFilters'     => 'show_filters',
		'filterStyle'     => 'filter_style',
		'pillsMobile'     => 'pills_mobile',
		'showSort'        => 'show_sort',
		'showCount'       => 'show_count',
		'showImage'       => 'show_image',
		'imageSize'       => 'image_size',
		'imageRatio'      => 'image_ratio',
		'showTerms'       => 'show_terms',
		'showTitle'       => 'show_title',
		'showDate'        => 'show_date',
		'showPrice'       => 'show_price',
		'showExcerpt'     => 'show_excerpt',
		'excerptWords'    => 'excerpt_words',
		'showButton'      => 'show_button',
		'buttonText'      => 'button_text',
		'pagination'      => 'pagination',
		'scrollTop'       => 'scroll_top',
		'cardStyle'       => 'card_style',
		'accentColor'     => 'accent_color',
		'cardBackground'  => 'card_background',
		'cardBorder'      => 'card_border',
		'imageBackground' => 'image_background',
		'titleColor'      => 'title_color',
		'saleColor'       => 'sale_color',
		'radius'          => 'radius',
	);

	/**
	 * Settings that hold a color.
	 *
	 * @var string[]
	 */
	const COLOR_KEYS = array( 'accent_color', 'card_background', 'card_border', 'image_background', 'title_color', 'sale_color' );

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array(
			'post_type'        => 'post',
			'filter_taxonomy'  => '',
			'include_terms'    => array(),
			'sticky_first'     => true,
			'exclude_current'  => true,
			'per_page'         => 9,
			'orderby'          => 'date',
			'order'            => 'DESC',
			'layout'           => 'grid',
			'columns'          => 3,
			'columns_tablet'   => 0,
			'columns_mobile'   => 0,
			'gap'              => 24,
			'gap_tablet'       => 20,
			'gap_mobile'       => 16,
			'equal_heights'    => true,
			'show_search'      => true,
			'search_width'     => 100,
			'search_align'     => 'left',
			'show_filters'     => true,
			'filter_style'     => 'pills',
			'pills_mobile'     => 'swipe',
			'show_sort'        => true,
			'show_count'       => true,
			'show_image'       => true,
			'image_size'       => 'medium_large',
			'image_ratio'      => '',
			'show_terms'       => true,
			'show_title'       => true,
			'show_date'        => true,
			'show_price'       => true,
			'show_excerpt'     => true,
			'excerpt_words'    => 20,
			'show_button'      => true,
			'button_text'      => '',
			'pagination'       => 'numbers',
			'scroll_top'       => true,
			'card_style'       => 'classic',
			'accent_color'     => '',
			'card_background'  => '',
			'card_border'      => '',
			'image_background' => '',
			'title_color'      => '',
			'sale_color'       => '',
			'radius'           => 18,
		);

		/**
		 * Filter the default grid settings.
		 *
		 * @param array $defaults Default settings.
		 */
		$filtered = apply_filters( 'fpshow_config_defaults', $defaults );

		return array_merge( $defaults, is_array( $filtered ) ? $filtered : array() );
	}

	/**
	 * Allowed values of a choice setting. Add-ons add their own values with
	 * the `fpshow_choices` filter, and handle them in their own code.
	 *
	 * @param string $key Setting key: layout, filter_style, pills_mobile,
	 *                    pagination, card_style or image_ratio.
	 * @return string[] The first value is the default.
	 */
	public static function choices( $key ) {
		$choices = array(
			'layout'       => array( 'grid', 'list' ),
			'filter_style' => array( 'pills', 'dropdown' ),
			'pills_mobile' => array( 'swipe', 'wrap' ),
			'pagination'   => array( 'numbers', 'none' ),
			'card_style'   => array( 'classic', 'minimal' ),
			'image_ratio'  => array( '', '16-10', '4-3', '1-1', '3-4' ),
		);
		$list    = isset( $choices[ $key ] ) ? $choices[ $key ] : array();

		/**
		 * Filter the allowed values of a choice setting.
		 *
		 * @param string[] $list Allowed values. The first one is the default.
		 * @param string   $key  Setting key.
		 */
		$filtered = apply_filters( 'fpshow_choices', $list, $key );
		if ( ! is_array( $filtered ) ) {
			return $list;
		}

		$clean = array();
		foreach ( $filtered as $value ) {
			if ( is_string( $value ) ) {
				$clean[] = sanitize_key( $value );
			}
		}
		return $clean ? array_values( array_unique( $clean ) ) : $list;
	}

	/**
	 * Post types a grid may show. Only public, viewable post types are
	 * offered, because the results endpoint is public.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $object ) {
			if ( 'attachment' !== $name && is_post_type_viewable( $object ) ) {
				$types[] = $name;
			}
		}

		/**
		 * Filter the post types a grid may show. Only add post types whose
		 * published entries are meant to be public.
		 *
		 * @param string[] $types Post type names.
		 */
		$types = apply_filters( 'fpshow_post_types', $types );

		return array_values( array_filter( array_map( 'strval', (array) $types ), 'post_type_exists' ) );
	}

	/**
	 * Taxonomies a grid may filter by: public, viewable taxonomies with an
	 * admin UI. That keeps out internal ones such as `product_visibility`.
	 *
	 * @param string $post_type Post type name.
	 * @return string[]
	 */
	public static function available_taxonomies( $post_type ) {
		$list = array();
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $name => $taxonomy ) {
			if ( $taxonomy->public && $taxonomy->show_ui && is_taxonomy_viewable( $taxonomy ) ) {
				$list[] = $name;
			}
		}

		// The main category taxonomy goes first: it leads the filter bar and
		// labels the cards. WooCommerce registers brands before categories.
		$main = array_values( array_intersect( array( 'category', 'product_cat', 'product-categories' ), $list ) );
		$list = array_values( array_unique( array_merge( $main, $list ) ) );

		/**
		 * Filter the taxonomies a grid for this post type may filter by.
		 *
		 * @param string[] $list      Taxonomy names.
		 * @param string   $post_type Post type name.
		 */
		$list = apply_filters( 'fpshow_available_taxonomies', $list, $post_type );

		return array_values( array_filter( array_map( 'strval', (array) $list ), 'taxonomy_exists' ) );
	}

	/**
	 * Sort choices offered to visitors.
	 *
	 * @param array $config Sanitized settings.
	 * @return array<string,string> Key => label.
	 */
	public static function sort_options( array $config = array() ) {
		$options = array(
			''           => __( 'Default order', 'filtrova-filterable-post-show' ),
			'newest'     => __( 'Newest first', 'filtrova-filterable-post-show' ),
			'oldest'     => __( 'Oldest first', 'filtrova-filterable-post-show' ),
			'title_asc'  => __( 'Title: A to Z', 'filtrova-filterable-post-show' ),
			'title_desc' => __( 'Title: Z to A', 'filtrova-filterable-post-show' ),
		);

		/**
		 * Filter the sort choices. Add-ons that add a choice apply it in
		 * `fpshow_query_args`, where `$state['sort']` holds its key.
		 *
		 * @param array<string,string> $options Key => label.
		 * @param array                $config  Sanitized settings.
		 */
		$filtered = apply_filters( 'fpshow_sort_options', $options, $config );

		return is_array( $filtered ) ? $filtered : $options;
	}

	/**
	 * Image sizes a grid may use.
	 *
	 * @return string[]
	 */
	public static function image_sizes() {
		$sizes   = get_intermediate_image_sizes();
		$sizes[] = 'full';
		return array_values( array_unique( $sizes ) );
	}

	/**
	 * Build settings from block attributes.
	 *
	 * @param array $attributes Block attributes.
	 * @return array
	 */
	public static function from_block( array $attributes ) {
		/**
		 * Filter the map of block attribute names to setting keys. Add-ons
		 * that register extra block attributes map them here, then sanitize
		 * the values with `fpshow_sanitize_config`.
		 *
		 * @param array<string,string> $keys Attribute name => setting key.
		 */
		$keys = apply_filters( 'fpshow_block_keys', self::BLOCK_KEYS );

		$raw = array();
		foreach ( is_array( $keys ) ? $keys : self::BLOCK_KEYS as $attribute => $key ) {
			if ( array_key_exists( $attribute, $attributes ) ) {
				$raw[ $key ] = $attributes[ $attribute ];
			}
		}
		return self::sanitize( $raw );
	}

	/**
	 * Sanitize settings. Unknown keys are dropped, invalid values fall back to
	 * the defaults. An unknown or non-public post type gives an empty
	 * `post_type`, which renders nothing.
	 *
	 * @param mixed $raw Raw settings.
	 * @return array
	 */
	public static function sanitize( $raw ) {
		$raw      = is_array( $raw ) ? $raw : array();
		$defaults = self::defaults();
		$value    = static function ( $key ) use ( $raw, $defaults ) {
			return array_key_exists( $key, $raw ) ? $raw[ $key ] : $defaults[ $key ];
		};

		$clean = array();

		$post_type          = is_scalar( $value( 'post_type' ) ) ? sanitize_key( (string) $value( 'post_type' ) ) : '';
		$clean['post_type'] = in_array( $post_type, self::post_types(), true ) ? $post_type : '';

		// The filter taxonomy also labels the cards.
		$clean['filter_taxonomy'] = '' === $clean['post_type'] ? '' : self::sanitize_taxonomy( $value( 'filter_taxonomy' ), $clean['post_type'] );
		$clean['include_terms']   = '' === $clean['filter_taxonomy'] ? array() : self::to_ids( $value( 'include_terms' ), self::MAX_INCLUDE );

		foreach ( array( 'sticky_first', 'exclude_current', 'equal_heights', 'show_search', 'show_filters', 'show_sort', 'show_count', 'show_image', 'show_terms', 'show_title', 'show_date', 'show_price', 'show_excerpt', 'show_button', 'scroll_top' ) as $key ) {
			$clean[ $key ] = self::to_bool( $value( $key ), $defaults[ $key ] );
		}

		// Taxonomies the filter bar shows: the category filter when it is on.
		// Add-ons append more in `fpshow_sanitize_config`.
		$clean['taxonomies'] = $clean['show_filters'] && '' !== $clean['filter_taxonomy'] ? array( $clean['filter_taxonomy'] ) : array();

		// Tablet and phone columns: 0 means automatic, see device_values().
		$clean['per_page']       = self::to_int( $value( 'per_page' ), 1, self::MAX_PER_PAGE, 9 );
		$clean['columns']        = self::to_int( $value( 'columns' ), 1, self::MAX_COLUMNS, 3 );
		$clean['columns_tablet'] = self::to_int( $value( 'columns_tablet' ), 0, self::MAX_COLUMNS, 0 );
		$clean['columns_mobile'] = self::to_int( $value( 'columns_mobile' ), 0, self::MAX_COLUMNS, 0 );
		$clean['gap']            = self::to_int( $value( 'gap' ), 0, self::MAX_GAP, 24 );
		$clean['gap_tablet']     = self::to_int( $value( 'gap_tablet' ), 0, self::MAX_GAP, 20 );
		$clean['gap_mobile']     = self::to_int( $value( 'gap_mobile' ), 0, self::MAX_GAP, 16 );
		$clean['excerpt_words']  = self::to_int( $value( 'excerpt_words' ), 5, 100, 20 );
		$clean['radius']         = self::to_int( $value( 'radius' ), 0, self::MAX_RADIUS, 18 );

		$clean['orderby'] = self::pick( $value( 'orderby' ), array( 'date', 'title', 'modified', 'menu_order' ), 'date', 'strtolower' );
		$clean['order']   = self::pick( $value( 'order' ), array( 'ASC', 'DESC' ), 'DESC', 'strtoupper' );

		// "50" and "50%" both mean half the row.
		$search_width          = is_scalar( $value( 'search_width' ) ) ? rtrim( trim( (string) $value( 'search_width' ) ), '%' ) : '';
		$clean['search_width'] = self::to_int( $search_width, 20, 100, 100 );
		$clean['search_align'] = self::pick( $value( 'search_align' ), array( 'left', 'center', 'right' ), 'left', 'strtolower' );

		foreach ( array( 'layout', 'filter_style', 'pills_mobile', 'pagination', 'card_style', 'image_ratio' ) as $key ) {
			$allowed       = self::choices( $key );
			$clean[ $key ] = self::pick( $value( $key ), $allowed, (string) reset( $allowed ), 'strtolower' );
		}

		foreach ( self::COLOR_KEYS as $key ) {
			$clean[ $key ] = self::color( $value( $key ) );
		}

		$size                = is_scalar( $value( 'image_size' ) ) ? (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $value( 'image_size' ) ) : '';
		$clean['image_size'] = in_array( $size, self::image_sizes(), true ) ? $size : 'medium_large';

		$button               = is_scalar( $value( 'button_text' ) ) ? sanitize_text_field( (string) $value( 'button_text' ) ) : '';
		$clean['button_text'] = trim( mb_substr( $button, 0, self::MAX_BUTTON ) );

		// The post being viewed, set by the renderer, so "Exclude current
		// post" also works for later pages. Not a shortcode attribute.
		$clean['exclude_id'] = isset( $raw['exclude_id'] ) && is_numeric( $raw['exclude_id'] ) ? absint( $raw['exclude_id'] ) : 0;

		/**
		 * Filter sanitized grid settings. Add-ons that add their own settings
		 * must sanitize them here.
		 *
		 * @param array $clean Sanitized settings.
		 * @param array $raw   Raw settings.
		 */
		$filtered = apply_filters( 'fpshow_sanitize_config', $clean, $raw );

		return is_array( $filtered ) ? array_merge( $clean, $filtered ) : $clean;
	}

	/**
	 * Sanitize the visitor's filter state: chosen terms, search, sort and page.
	 * Only filters the grid actually shows are accepted.
	 *
	 * @param mixed $raw    Raw state.
	 * @param array $config Sanitized settings.
	 * @return array
	 */
	public static function sanitize_state( $raw, array $config ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$state = array(
			'terms'  => array(),
			'search' => '',
			'sort'   => '',
			'page'   => 1,
		);

		if ( isset( $raw['terms'] ) && is_array( $raw['terms'] ) ) {
			foreach ( $config['taxonomies'] as $taxonomy ) {
				if ( empty( $raw['terms'][ $taxonomy ] ) ) {
					continue;
				}
				$ids = array_filter( (array) $raw['terms'][ $taxonomy ], 'is_scalar' );
				$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
				if ( $ids ) {
					$state['terms'][ $taxonomy ] = array_slice( $ids, 0, self::MAX_TERMS );
				}
			}
		}

		if ( $config['show_search'] && isset( $raw['search'] ) && is_scalar( $raw['search'] ) ) {
			$search          = sanitize_text_field( (string) $raw['search'] );
			$state['search'] = trim( mb_substr( $search, 0, self::MAX_SEARCH ) );
		}

		if ( $config['show_sort'] && isset( $raw['sort'] ) && is_string( $raw['sort'] ) && array_key_exists( $raw['sort'], self::sort_options( $config ) ) ) {
			$state['sort'] = $raw['sort'];
		}

		if ( isset( $raw['page'] ) && is_scalar( $raw['page'] ) ) {
			$state['page'] = min( self::MAX_PAGE, max( 1, absint( $raw['page'] ) ) );
		}

		/**
		 * Filter the sanitized filter state. Add-ons that add their own
		 * filters read and sanitize them from `$raw` here.
		 *
		 * @param array $state  Sanitized state.
		 * @param array $raw    Raw state (REST request parameters).
		 * @param array $config Sanitized settings.
		 */
		$filtered = apply_filters( 'fpshow_sanitize_state', $state, $raw, $config );

		return is_array( $filtered ) ? array_merge( $state, $filtered ) : $state;
	}

	/**
	 * Resolve the filter taxonomy. Empty or unknown means the post type's
	 * main taxonomy, such as Categories or Product categories.
	 *
	 * @param mixed  $value     Taxonomy name.
	 * @param string $post_type Post type name.
	 * @return string Empty when the post type has no usable taxonomy.
	 */
	private static function sanitize_taxonomy( $value, $post_type ) {
		$available = self::available_taxonomies( $post_type );
		$name      = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';

		if ( in_array( $name, $available, true ) ) {
			return $name;
		}
		return $available ? $available[0] : '';
	}

	/**
	 * Read a list of positive IDs from an array or a comma-separated string.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Most IDs kept.
	 * @return int[]
	 */
	public static function to_ids( $value, $max ) {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		$ids = array_filter( is_array( $value ) ? $value : array(), 'is_scalar' );
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		return array_slice( $ids, 0, (int) $max );
	}

	/**
	 * Read a color: hex (#rgb, #rgba, #rrggbb, #rrggbbaa) or an rgb()/hsl()
	 * function with numbers only. Anything else gives an empty string, which
	 * means "use the stylesheet default".
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function color( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = strtolower( trim( $value ) );
		if ( preg_match( '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $value ) ) {
			return $value;
		}
		if ( preg_match( '/^(?:rgba?|hsla?)\(\s*[0-9.%,\/\s]+\)$/', $value ) && strlen( $value ) <= 60 ) {
			return $value;
		}
		return '';
	}

	/**
	 * Read a boolean from shortcode, block or JSON input.
	 *
	 * @param mixed $value    Raw value.
	 * @param bool  $fallback Value used when $value is not recognized.
	 * @return bool
	 */
	private static function to_bool( $value, $fallback ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) ) {
			return 0 !== $value;
		}
		if ( is_string( $value ) ) {
			$value = strtolower( trim( $value ) );
			if ( in_array( $value, array( '1', 'true', 'yes', 'on' ), true ) ) {
				return true;
			}
			if ( in_array( $value, array( '0', 'false', 'no', 'off' ), true ) ) {
				return false;
			}
		}
		return (bool) $fallback;
	}

	/**
	 * Columns and gaps per device: desktop, tablets (up to 1024px wide) and
	 * phones (up to 767px). A saved 0 column count means automatic: one
	 * column fewer than on desktop when there are 3 or 4, and one column on
	 * phones (two for product grids).
	 *
	 * @param array $config Sanitized settings.
	 * @return array{columns:int[],gaps:int[]} Each list: desktop, tablet, mobile.
	 */
	public static function device_values( array $config ) {
		$columns = (int) $config['columns'];
		$product = Commerce::is_product_type( $config['post_type'] );

		$tablet = ! empty( $config['columns_tablet'] ) ? (int) $config['columns_tablet'] : ( $columns > 2 ? $columns - 1 : $columns );
		$mobile = ! empty( $config['columns_mobile'] ) ? (int) $config['columns_mobile'] : ( $product && $columns > 1 ? 2 : 1 );

		return array(
			'columns' => array( $columns, $tablet, $mobile ),
			'gaps'    => array( (int) $config['gap'], (int) $config['gap_tablet'], (int) $config['gap_mobile'] ),
		);
	}

	/**
	 * Read an integer within a range.
	 *
	 * @param mixed $value    Raw value.
	 * @param int   $min      Minimum.
	 * @param int   $max      Maximum.
	 * @param int   $fallback Value used when $value is not numeric.
	 * @return int
	 */
	private static function to_int( $value, $min, $max, $fallback ) {
		if ( ! is_numeric( $value ) ) {
			return $fallback;
		}
		return min( $max, max( $min, (int) $value ) );
	}

	/**
	 * Pick a value from an allow-list.
	 *
	 * @param mixed    $value    Raw value.
	 * @param string[] $allowed  Allowed values.
	 * @param string   $fallback Value used when $value is not allowed.
	 * @param callable $normalize Function that normalizes case.
	 * @return string
	 */
	private static function pick( $value, array $allowed, $fallback, $normalize ) {
		if ( ! is_scalar( $value ) ) {
			return $fallback;
		}
		$value = call_user_func( $normalize, trim( (string) $value ) );
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}
}
