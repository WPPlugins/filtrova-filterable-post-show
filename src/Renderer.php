<?php
/**
 * Front-end markup.
 *
 * @package FPShow
 */

namespace FPShow;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the filter bar, the result cards and the pagination. The same
 * methods serve the first page (shortcode and block) and the REST endpoint,
 * so both always produce identical markup. Every value is escaped where it
 * is printed.
 */
final class Renderer {

	/**
	 * Grids rendered on this request, for unique element IDs.
	 *
	 * @var int
	 */
	private static $instances = 0;

	/**
	 * Render depth, to stop a grid rendering inside another grid.
	 *
	 * @var int
	 */
	private static $depth = 0;

	/**
	 * Whether the script settings were added.
	 *
	 * @var bool
	 */
	private $settings_added = false;

	/**
	 * Enqueue front-end assets and their settings.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		wp_enqueue_style( 'fpshow-frontend' );
		wp_enqueue_script( 'fpshow-frontend' );

		/**
		 * Fires when a grid enqueues its assets. Add-ons enqueue theirs here.
		 */
		do_action( 'fpshow_enqueue_assets' );

		if ( $this->settings_added ) {
			return;
		}
		$this->settings_added = true;

		$settings = array(
			'restUrl'  => esc_url_raw( rest_url( 'fpshow/v1/results' ) ),
			'maxTerms' => Config::MAX_TERMS,
			'i18n'     => array(
				/* translators: %s: filter term name. */
				'removeFilter' => __( 'Remove filter: %s', 'filtrova-filterable-post-show' ),
				'error'        => __( 'Something went wrong. Please try again.', 'filtrova-filterable-post-show' ),
				'loading'      => __( 'Loading results…', 'filtrova-filterable-post-show' ),
				'termLimit'    => $this->term_limit_text(),
				/* translators: 1: current page number, 2: total number of pages. */
				'pageOf'       => __( 'Page %1$s of %2$s', 'filtrova-filterable-post-show' ),
			),
		);
		wp_add_inline_script( 'fpshow-frontend', 'window.fpshowSettings = ' . wp_json_encode( $settings ) . ';', 'before' );
	}

	/**
	 * Render a complete grid.
	 *
	 * @param array $config  Sanitized settings.
	 * @param bool  $preview True in the block editor preview: controls are shown but inactive.
	 * @return string
	 */
	public function render( array $config, $preview = false ) {
		if ( '' === $config['post_type'] || self::$depth > 0 ) {
			return '';
		}

		// Remember the post being viewed, so later pages leave it out too.
		if ( $config['exclude_current'] ) {
			$config['exclude_id'] = $preview ? (int) get_the_ID() : ( is_singular() ? (int) get_queried_object_id() : 0 );
		}

		++self::$depth;
		ob_start();
		try {
			$this->print_component( $config, (bool) $preview );
		} finally {
			$html = (string) ob_get_clean();
			--self::$depth;
		}

		if ( ! $preview ) {
			$this->enqueue_assets();
			if ( $config['show_button'] && Commerce::is_product_type( $config['post_type'] ) ) {
				Commerce::enqueue_cart_script();
			}
		}

		return $html;
	}

	/**
	 * Results for the REST endpoint.
	 *
	 * @param array $config Sanitized settings.
	 * @param array $state  Sanitized filter state.
	 * @return array
	 */
	public function results( array $config, array $state ) {
		++self::$depth;
		try {
			$query = $this->query( $config, $state );
			if ( ! $query->posts && $state['page'] > 1 ) {
				$state['page'] = 1;
				$query         = $this->query( $config, $state );
			}
			$pages = min( Config::MAX_PAGE, (int) $query->max_num_pages );

			ob_start();
			try {
				$this->print_items( $query, $config, $state );
			} finally {
				$items = (string) ob_get_clean();
			}

			ob_start();
			try {
				$this->print_pagination( $config, $state['page'], $pages, (int) $query->found_posts );
			} finally {
				$pagination = (string) ob_get_clean();
			}
		} finally {
			--self::$depth;
		}

		return array(
			'html'       => $items,
			'pagination' => $pagination,
			'total'      => (int) $query->found_posts,
			'pages'      => $pages,
			'page'       => (int) $state['page'],
			'pageInfo'   => $this->page_of( (int) $state['page'], max( 1, $pages ) ),
			'summary'    => $this->summary( (int) $query->found_posts ),
		);
	}

	/**
	 * Print the grid wrapper, filter bar, first page and pagination.
	 *
	 * @param array $config  Sanitized settings.
	 * @param bool  $preview Editor preview.
	 * @return void
	 */
	private function print_component( array $config, $preview ) {
		$uid    = 'fpshow-' . ( ++self::$instances );
		$state  = Config::sanitize_state( array(), $config );
		$query  = $this->query( $config, $state );
		$groups = $this->filter_groups( $config );
		$pages  = min( Config::MAX_PAGE, (int) $query->max_num_pages );

		$classes = array(
			'fpshow',
			'fpshow--' . $config['layout'],
			'fpshow--style-' . $config['card_style'],
			'fpshow--pills-' . $config['pills_mobile'],
			'fpshow--' . str_replace( '_', '-', $config['pagination'] ),
		);
		if ( $config['equal_heights'] ) {
			$classes[] = 'fpshow--equal';
		}
		if ( Commerce::is_product_type( $config['post_type'] ) ) {
			$classes[] = 'fpshow--products';
		}
		if ( $config['show_search'] && 'left' !== $config['search_align'] ) {
			$classes[] = 'fpshow--search-' . $config['search_align'];
		}
		if ( $preview ) {
			$classes[] = 'is-preview';
		}

		/**
		 * Filter the CSS classes of the grid wrapper.
		 *
		 * @param string[] $classes Class names.
		 * @param array    $config  Sanitized settings.
		 */
		$classes = array_filter( array_map( 'sanitize_html_class', (array) apply_filters( 'fpshow_wrapper_classes', $classes, $config ) ) );

		// In the editor preview the whole grid is inert: clicks select the
		// block, and the visible-but-inactive controls never take focus.
		printf(
			'<div id="%1$s" class="%2$s" data-fpshow="%3$s" style="%4$s"%5$s>',
			esc_attr( $uid ),
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( (string) wp_json_encode( $config ) ),
			esc_attr( $this->style( $config ) ),
			$preview ? ' inert' : ''
		);

		$page_info = 'numbers' === $config['pagination'];
		printf(
			'<div class="%1$s"><p class="%2$s" role="status">%3$s</p>',
			esc_attr( $config['show_count'] || $page_info ? 'fpshow__head' : 'fpshow__head fpshow__head--quiet' ),
			esc_attr( $config['show_count'] ? 'fpshow__count' : 'fpshow__count fpshow-sr-only' ),
			esc_html( $this->summary( (int) $query->found_posts ) )
		);
		if ( $page_info ) {
			printf(
				'<p class="fpshow__page-info"%1$s>%2$s</p>',
				$pages > 1 ? '' : ' hidden',
				esc_html( $this->page_of( 1, max( 1, $pages ) ) )
			);
		}
		echo '</div>';

		/**
		 * Filters whether the filter bar is printed. By default it is when the
		 * grid has a taxonomy filter, a search box or a sort menu. Add-ons
		 * that print their own controls return true.
		 *
		 * @param bool  $show   Print the filter bar.
		 * @param array $config Sanitized settings.
		 */
		if ( apply_filters( 'fpshow_show_bar', $groups || $config['show_search'] || $config['show_sort'], $config ) ) {
			$this->print_bar( $uid, $config, $groups, $preview );
		}

		echo '<p class="fpshow__message" role="status"></p>';
		echo '<div class="fpshow__results" tabindex="-1">';
		$this->print_items( $query, $config, $state );
		echo '</div>';

		printf( '<div class="fpshow__pagination"%s>', $preview ? '' : ' hidden' );
		$this->print_pagination( $config, 1, $pages, (int) $query->found_posts );
		echo '</div>';

		echo '</div>';
	}

	/**
	 * Inline CSS custom properties: columns, gaps, image ratio, colors and
	 * corner radius. Every value is a validated number or color.
	 *
	 * @param array $config Sanitized settings.
	 * @return string
	 */
	private function style( array $config ) {
		$values = Config::device_values( $config );
		$vars   = array(
			'--fpshow-columns'        => (string) $values['columns'][0],
			'--fpshow-columns-tablet' => (string) $values['columns'][1],
			'--fpshow-columns-mobile' => (string) $values['columns'][2],
			'--fpshow-gap'            => $values['gaps'][0] . 'px',
			'--fpshow-gap-tablet'     => $values['gaps'][1] . 'px',
			'--fpshow-gap-mobile'     => $values['gaps'][2] . 'px',
			'--fpshow-radius'         => (int) $config['radius'] . 'px',
		);
		if ( $config['show_search'] && $config['search_width'] < 100 ) {
			$vars['--fpshow-search-width'] = (int) $config['search_width'] . '%';
		}
		if ( '' !== $config['image_ratio'] ) {
			$vars['--fpshow-image-ratio'] = str_replace( '-', ' / ', $config['image_ratio'] );
		}

		$colors = array(
			'accent_color'     => '--fpshow-accent',
			'card_background'  => '--fpshow-card-bg',
			'card_border'      => '--fpshow-card-border',
			'image_background' => '--fpshow-image-bg',
			'title_color'      => '--fpshow-title',
			'sale_color'       => '--fpshow-sale',
		);
		foreach ( $colors as $key => $property ) {
			if ( '' !== $config[ $key ] ) {
				$vars[ $property ] = $config[ $key ];
			}
		}

		/**
		 * Filter the CSS custom properties set on the grid wrapper. Names
		 * must start with `--`; values may only hold numbers, units, colors
		 * and `var()` references. Anything else is dropped.
		 *
		 * @param array<string,string> $vars   Property => value.
		 * @param array                $config Sanitized settings.
		 */
		$vars = apply_filters( 'fpshow_style_vars', $vars, $config );

		$style = array();
		foreach ( is_array( $vars ) ? $vars : array() as $name => $value ) {
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';
			if ( preg_match( '/^--[a-z0-9-]+$/', (string) $name ) && '' !== $value && preg_match( '/^[a-zA-Z0-9#.,%()\/\s-]+$/', $value ) ) {
				$style[] = $name . ':' . $value;
			}
		}
		return implode( ';', $style );
	}

	/**
	 * "Page 2 of 5".
	 *
	 * @param int $page  Current page.
	 * @param int $pages Total pages.
	 * @return string
	 */
	private function page_of( $page, $pages ) {
		/* translators: 1: current page number, 2: total number of pages. */
		return sprintf( __( 'Page %1$s of %2$s', 'filtrova-filterable-post-show' ), number_format_i18n( $page ), number_format_i18n( $pages ) );
	}

	/**
	 * Run the query.
	 *
	 * @param array $config Sanitized settings.
	 * @param array $state  Sanitized filter state.
	 * @return \WP_Query
	 */
	private function query( array $config, array $state ) {
		$query = new \WP_Query( Query::args( $config, $state ) );
		if ( $config['show_image'] && $query->posts ) {
			update_post_thumbnail_cache( $query );
		}
		return $query;
	}

	/**
	 * Result count text.
	 *
	 * @param int $total Number of results.
	 * @return string
	 */
	private function summary( $total ) {
		if ( 0 === $total ) {
			return __( 'No results found.', 'filtrova-filterable-post-show' );
		}
		/* translators: %s: number of results. */
		return sprintf( _n( '%s result', '%s results', $total, 'filtrova-filterable-post-show' ), number_format_i18n( $total ) );
	}

	/**
	 * Terms offered in each taxonomy filter. The category filter shows as
	 * pills or a dropdown; taxonomies added by add-ons show as dropdowns.
	 *
	 * @param array $config Sanitized settings.
	 * @return array[]
	 */
	private function filter_groups( array $config ) {
		$groups = array();
		foreach ( $config['taxonomies'] as $taxonomy ) {
			$object = get_taxonomy( $taxonomy );
			if ( ! $object ) {
				continue;
			}
			$main = $taxonomy === $config['filter_taxonomy'];
			$args = array(
				'taxonomy'               => $taxonomy,
				'hide_empty'             => true,
				'orderby'                => 'name',
				'number'                 => 200,
				'update_term_meta_cache' => false,
			);
			if ( $main && $config['include_terms'] ) {
				$args['include'] = $config['include_terms'];
			}
			$terms = get_terms( $args );
			if ( is_wp_error( $terms ) || ! $terms ) {
				continue;
			}

			/**
			 * Filter the terms offered in a taxonomy filter.
			 *
			 * @param \WP_Term[] $terms    Terms.
			 * @param string     $taxonomy Taxonomy name.
			 * @param array      $config   Sanitized settings.
			 */
			$terms = array_filter(
				(array) apply_filters( 'fpshow_filter_terms', $terms, $taxonomy, $config ),
				static function ( $term ) {
					return $term instanceof \WP_Term;
				}
			);
			if ( ! $terms ) {
				continue;
			}

			$pills   = $main && 'pills' === $config['filter_style'];
			$options = $object->hierarchical ? $this->term_tree( $terms ) : $this->flat_terms( $terms );
			if ( $pills ) {
				// Pills show the top level only: a parent includes its children.
				$options = array_values(
					array_filter(
						$options,
						static function ( $option ) {
							return 0 === $option['depth'];
						}
					)
				);
			}

			$groups[] = array(
				'taxonomy' => $taxonomy,
				'label'    => $object->labels->name,
				'style'    => $pills ? 'pills' : 'dropdown',
				'options'  => $options,
			);
		}
		return $groups;
	}

	/**
	 * Terms without nesting.
	 *
	 * @param \WP_Term[] $terms Terms.
	 * @return array[]
	 */
	private function flat_terms( array $terms ) {
		$options = array();
		foreach ( $terms as $term ) {
			$options[] = array(
				'term'  => $term,
				'depth' => 0,
			);
		}
		return $options;
	}

	/**
	 * Terms ordered parent first, children indented below.
	 *
	 * @param \WP_Term[] $terms Terms.
	 * @return array[]
	 */
	private function term_tree( array $terms ) {
		$present = array();
		foreach ( $terms as $term ) {
			$present[ $term->term_id ] = true;
		}

		$children = array();
		foreach ( $terms as $term ) {
			$parent                = isset( $present[ $term->parent ] ) ? (int) $term->parent : 0;
			$children[ $parent ][] = $term;
		}

		$options = array();
		$seen    = array();
		$stack   = array();
		foreach ( array_reverse( isset( $children[0] ) ? $children[0] : array() ) as $term ) {
			$stack[] = array( $term, 0 );
		}

		while ( $stack ) {
			list( $term, $depth ) = array_pop( $stack );
			if ( isset( $seen[ $term->term_id ] ) ) {
				continue;
			}
			$seen[ $term->term_id ] = true;
			$options[]              = array(
				'term'  => $term,
				'depth' => min( $depth, 4 ),
			);
			if ( isset( $children[ $term->term_id ] ) ) {
				foreach ( array_reverse( $children[ $term->term_id ] ) as $child ) {
					$stack[] = array( $child, $depth + 1 );
				}
			}
		}

		return $options;
	}

	/**
	 * Print the filter bar: a panel with the search box, dropdowns and sort
	 * menu, then the category pills and the active filter chips. It is
	 * hidden until the script runs, because it needs the script to work.
	 *
	 * @param string  $uid     Grid element ID.
	 * @param array   $config  Sanitized settings.
	 * @param array[] $groups  Filter groups.
	 * @param bool    $preview Editor preview.
	 * @return void
	 */
	private function print_bar( $uid, array $config, array $groups, $preview ) {
		$type = get_post_type_object( $config['post_type'] );

		printf(
			'<form class="fpshow__bar" role="search" aria-label="%1$s"%2$s>',
			/* translators: %s: post type name, such as "Posts" or "Products". */
			esc_attr( sprintf( __( 'Filter %s', 'filtrova-filterable-post-show' ), $type->labels->name ) ),
			$preview ? '' : ' hidden'
		);

		// The panel is left out when it would be empty, for example when the
		// grid only shows category pills. An add-on hooked to the panel that
		// prints nothing leaves it empty, and the stylesheet hides it.
		$dropdowns = array_filter(
			$groups,
			static function ( $group ) {
				return 'dropdown' === $group['style'];
			}
		);
		if ( $config['show_search'] || $config['show_sort'] || $dropdowns || has_action( 'fpshow_filter_controls' ) ) {
			echo '<div class="fpshow__panel">';
			$this->print_panel( $uid, $config, $groups, $type );
			echo '</div>';
		}

		foreach ( $groups as $group ) {
			if ( 'pills' === $group['style'] ) {
				$this->print_pills( $group );
			}
		}

		/**
		 * Fires inside the filter bar, after the built-in controls. Add-ons
		 * print extra filter controls here.
		 *
		 * @param array  $config Sanitized settings.
		 * @param string $uid    Grid element ID.
		 */
		do_action( 'fpshow_filters_after', $config, $uid );

		printf(
			'<div class="fpshow__active" hidden><ul class="fpshow__chips" role="list" aria-label="%1$s"></ul><button type="button" class="fpshow__clear">%2$s</button></div>',
			esc_attr__( 'Active filters', 'filtrova-filterable-post-show' ),
			esc_html__( 'Clear all', 'filtrova-filterable-post-show' )
		);

		echo '</form>';
	}

	/**
	 * Print the panel contents: search box, dropdowns, add-on controls and
	 * the sort menu.
	 *
	 * @param string        $uid    Grid element ID.
	 * @param array         $config Sanitized settings.
	 * @param array[]       $groups Filter groups.
	 * @param \WP_Post_Type $type   Post type object.
	 * @return void
	 */
	private function print_panel( $uid, array $config, array $groups, $type ) {
		if ( $config['show_search'] ) {
			printf(
				'<div class="fpshow__search"><label class="fpshow-sr-only" for="%1$s">%2$s</label><input type="search" id="%1$s" class="fpshow__search-input" name="search" placeholder="%3$s" maxlength="%4$d" autocomplete="off" enterkeyhint="search"></div>',
				esc_attr( $uid . '-search' ),
				esc_html( $type->labels->search_items ),
				/* translators: %s: "Search Posts" or a similar label of the post type. */
				esc_attr( sprintf( __( '%s…', 'filtrova-filterable-post-show' ), $type->labels->search_items ) ),
				(int) Config::MAX_SEARCH
			);
		}

		foreach ( $groups as $group ) {
			if ( 'dropdown' !== $group['style'] ) {
				continue;
			}
			printf(
				'<details class="fpshow__filter" data-taxonomy="%1$s"><summary class="fpshow__filter-toggle"><span class="fpshow__filter-label">%2$s</span><span class="fpshow__filter-count" hidden></span></summary>',
				esc_attr( $group['taxonomy'] ),
				esc_html( $group['label'] )
			);
			printf( '<fieldset class="fpshow__filter-panel"><legend class="fpshow-sr-only">%s</legend>', esc_html( $group['label'] ) );
			if ( count( $group['options'] ) > Config::MAX_TERMS ) {
				printf( '<p class="fpshow__filter-help">%s</p>', esc_html( $this->term_limit_text() ) );
			}
			echo '<ul class="fpshow__options" role="list">';
			foreach ( $group['options'] as $option ) {
				printf(
					'<li class="fpshow__option" style="--fpshow-depth:%1$d"><label><input type="checkbox" value="%2$d" data-taxonomy="%3$s"> <span class="fpshow__option-label">%4$s</span></label></li>',
					(int) $option['depth'],
					(int) $option['term']->term_id,
					esc_attr( $group['taxonomy'] ),
					esc_html( $option['term']->name )
				);
			}
			echo '</ul></fieldset></details>';
		}

		/**
		 * Fires in the filter panel, after the taxonomy dropdowns and before
		 * the sort menu. Add-ons print extra dropdowns or toggles here.
		 *
		 * @param array  $config Sanitized settings.
		 * @param string $uid    Grid element ID.
		 */
		do_action( 'fpshow_filter_controls', $config, $uid );

		if ( $config['show_sort'] ) {
			printf(
				'<div class="fpshow__sort"><label class="fpshow__sort-label" for="%1$s">%2$s</label><select id="%1$s" class="fpshow__sort-select" name="sort">',
				esc_attr( $uid . '-sort' ),
				esc_html_x( 'Sort:', 'sort menu label', 'filtrova-filterable-post-show' )
			);
			foreach ( Config::sort_options( $config ) as $value => $label ) {
				printf( '<option value="%1$s">%2$s</option>', esc_attr( $value ), esc_html( $label ) );
			}
			echo '</select></div>';
		}
	}

	/**
	 * Explain the selection limit in the filter panel and when it is reached.
	 *
	 * @return string
	 */
	private function term_limit_text() {
		/* translators: %s: maximum number of terms a visitor can select per filter. */
		return sprintf( __( 'Select up to %s options per filter.', 'filtrova-filterable-post-show' ), number_format_i18n( Config::MAX_TERMS ) );
	}

	/**
	 * Print category pills: "All", then one button per term. One pill is
	 * pressed at a time.
	 *
	 * @param array $group Filter group.
	 * @return void
	 */
	private function print_pills( array $group ) {
		printf(
			'<div class="fpshow__pills" role="group" aria-label="%1$s" data-taxonomy="%2$s">',
			/* translators: %s: taxonomy name, such as "Categories". */
			esc_attr( sprintf( __( 'Filter by %s', 'filtrova-filterable-post-show' ), $group['label'] ) ),
			esc_attr( $group['taxonomy'] )
		);
		printf( '<button type="button" class="fpshow__pill" data-term="" aria-pressed="true">%s</button>', esc_html__( 'All', 'filtrova-filterable-post-show' ) );
		foreach ( $group['options'] as $option ) {
			printf(
				'<button type="button" class="fpshow__pill" data-term="%1$d" aria-pressed="false">%2$s</button>',
				(int) $option['term']->term_id,
				esc_html( $option['term']->name )
			);
		}
		echo '</div>';
	}

	/**
	 * Print the result cards, or the empty message.
	 *
	 * @param \WP_Query $query  Query.
	 * @param array     $config Sanitized settings.
	 * @param array     $state  Sanitized filter state.
	 * @return void
	 */
	private function print_items( \WP_Query $query, array $config, array $state ) {
		if ( ! $query->posts ) {
			printf( '<p class="fpshow__empty">%s</p>', esc_html( $this->empty_text( $config, $state ) ) );
			return;
		}

		$posts      = array_filter( array_map( 'get_post', $query->posts ) );
		$fluentcart = $config['show_price'] || $config['show_button'] ? Commerce::fluentcart_data( $posts ) : array();

		printf( '<ul class="fpshow__grid" role="list" data-page="%d">', (int) $state['page'] );
		foreach ( $posts as $post ) {
			$this->print_card( $post, $config, $fluentcart );
		}
		echo '</ul>';
	}

	/**
	 * Empty result message.
	 *
	 * @param array $config Sanitized settings.
	 * @param array $state  Sanitized filter state.
	 * @return string
	 */
	private function empty_text( array $config, array $state ) {
		if ( $state['terms'] || '' !== $state['search'] ) {
			return __( 'No results match your filters.', 'filtrova-filterable-post-show' );
		}
		$type = get_post_type_object( $config['post_type'] );
		return $type && ! empty( $type->labels->not_found ) ? $type->labels->not_found : __( 'No results found.', 'filtrova-filterable-post-show' );
	}

	/**
	 * Card data, filterable by add-ons.
	 *
	 * @param \WP_Post $post       Post.
	 * @param array    $config     Sanitized settings.
	 * @param array    $fluentcart Preloaded FluentCart data.
	 * @return array
	 */
	private function card_data( \WP_Post $post, array $config, array $fluentcart ) {
		$is_product = Commerce::is_product_type( $post->post_type );
		$title      = trim( wp_strip_all_tags( get_the_title( $post ) ) );

		$data = array(
			'title'      => '' !== $title ? $title : __( '(no title)', 'filtrova-filterable-post-show' ),
			'url'        => (string) get_permalink( $post ),
			'image_id'   => $config['show_image'] ? (int) get_post_thumbnail_id( $post ) : 0,
			'terms'      => $config['show_terms'] ? $this->card_terms( $post, $config, $is_product ? 1 : 2 ) : array(),
			'date'       => $config['show_date'] && ! $is_product ? (string) get_the_date( '', $post ) : '',
			'date_iso'   => (string) get_the_date( 'c', $post ),
			'price_html' => '',
			'badges'     => array(),
			'excerpt'    => $config['show_excerpt'] ? $this->excerpt( $post, $config['excerpt_words'] ) : '',
			'button'     => '',
			'cart'       => null,
		);

		if ( $is_product && ( $config['show_price'] || $config['show_button'] ) ) {
			$product = Commerce::product_data( $post, $fluentcart );
			if ( $config['show_price'] ) {
				$data['price_html'] = $product['price_html'];
				$data['badges']     = $product['badges'];
			}
			if ( $config['show_button'] ) {
				$data['cart']   = $product['cart'];
				$data['button'] = __( 'View product', 'filtrova-filterable-post-show' );
			}
		} elseif ( $config['show_button'] ) {
			if ( '' !== $config['button_text'] ) {
				$data['button'] = $config['button_text'];
			} else {
				$data['button'] = 'post' === $post->post_type ? __( 'Read article', 'filtrova-filterable-post-show' ) : __( 'Read more', 'filtrova-filterable-post-show' );
			}
		}

		/**
		 * Filter the data of one result card. Values are escaped when printed.
		 *
		 * @param array    $data   Card data.
		 * @param \WP_Post $post   Post.
		 * @param array    $config Sanitized settings.
		 */
		$filtered = apply_filters( 'fpshow_card_data', $data, $post, $config );

		return is_array( $filtered ) ? array_merge( $data, $filtered ) : $data;
	}

	/**
	 * Print one result card.
	 *
	 * @param \WP_Post $post       Post.
	 * @param array    $config     Sanitized settings.
	 * @param array    $fluentcart Preloaded FluentCart data.
	 * @return void
	 */
	private function print_card( \WP_Post $post, array $config, array $fluentcart ) {
		$data = $this->card_data( $post, $config, $fluentcart );

		/**
		 * Filter the card title tag.
		 *
		 * @param string $tag    Tag name: h2–h6, p or div.
		 * @param array  $config Sanitized settings.
		 */
		$tag = apply_filters( 'fpshow_title_tag', 'h3', $config );
		$tag = in_array( $tag, array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' ), true ) ? $tag : 'h3';

		echo '<li class="fpshow__item">';
		printf( '<article class="%s">', esc_attr( 'fpshow-card fpshow-card--' . sanitize_html_class( $post->post_type ) ) );

		if ( $config['show_image'] ) {
			$image_id = (int) $data['image_id'];
			echo '<div class="fpshow-card__media">';
			if ( $image_id && wp_attachment_is_image( $image_id ) ) {
				if ( $config['show_title'] ) {
					// The image link repeats the title link, so it is hidden from
					// assistive technology and the tab order, and the image gets alt="".
					printf( '<a class="fpshow-card__media-link" href="%s" tabindex="-1" aria-hidden="true">', esc_url( $data['url'] ) );
				} else {
					// Without a title, the image link is the card's main link.
					printf( '<a class="fpshow-card__media-link" href="%1$s" aria-label="%2$s">', esc_url( $data['url'] ), esc_attr( $data['title'] ) );
				}
				echo wp_get_attachment_image(
					$image_id,
					$config['image_size'],
					false,
					array(
						'class'   => 'fpshow-card__image',
						'alt'     => '',
						'loading' => 'lazy',
					)
				);
				echo '</a>';
			}
			$this->print_badges( (array) $data['badges'], false );
			echo '</div>';
		} elseif ( $data['badges'] ) {
			$this->print_badges( (array) $data['badges'], true );
		}

		echo '<div class="fpshow-card__body">';

		if ( ! empty( $data['terms']['items'] ) ) {
			printf( '<ul class="fpshow-card__terms" role="list" aria-label="%s">', esc_attr( $data['terms']['label'] ) );
			foreach ( $data['terms']['items'] as $item ) {
				if ( '' !== $item['url'] ) {
					printf( '<li><a class="fpshow-card__term" href="%1$s">%2$s</a></li>', esc_url( $item['url'] ), esc_html( $item['name'] ) );
				} else {
					printf( '<li><span class="fpshow-card__term">%s</span></li>', esc_html( $item['name'] ) );
				}
			}
			if ( ! empty( $data['terms']['more'] ) ) {
				$more = (int) $data['terms']['more'];
				printf(
					'<li><span class="fpshow-card__term fpshow-card__term--more"><span aria-hidden="true">+%1$s</span><span class="fpshow-sr-only">%2$s</span></span></li>',
					esc_html( number_format_i18n( $more ) ),
					/* translators: %s: number of further terms. */
					esc_html( sprintf( _n( 'and %s more', 'and %s more', $more, 'filtrova-filterable-post-show' ), number_format_i18n( $more ) ) )
				);
			}
			echo '</ul>';
		}

		if ( $config['show_title'] ) {
			printf(
				'<%1$s class="fpshow-card__title"><a href="%2$s">%3$s</a></%1$s>',
				tag_escape( $tag ),
				esc_url( $data['url'] ),
				esc_html( $data['title'] )
			);
		}

		if ( '' !== $data['price_html'] ) {
			printf( '<div class="fpshow-card__price">%s</div>', wp_kses( $data['price_html'], Commerce::price_allowed_html() ) );
		}

		if ( '' !== $data['excerpt'] ) {
			printf( '<p class="fpshow-card__excerpt">%s</p>', esc_html( $data['excerpt'] ) );
		}

		$has_footer = '' !== $data['date'] || '' !== $data['button'] || has_action( 'fpshow_card_footer' );
		if ( $has_footer ) {
			echo '<div class="fpshow-card__footer">';
			if ( '' !== $data['date'] ) {
				printf(
					'<time class="fpshow-card__date" datetime="%1$s">%2$s</time>',
					esc_attr( $data['date_iso'] ),
					esc_html( $data['date'] )
				);
			}
			if ( is_array( $data['cart'] ) && ! empty( $data['cart']['url'] ) ) {
				$this->print_cart_button( $data['cart'] );
			} elseif ( '' !== $data['button'] ) {
				printf(
					'<a class="fpshow-card__button" href="%1$s">%2$s<span class="fpshow-sr-only">: %3$s</span></a>',
					esc_url( $data['url'] ),
					esc_html( $data['button'] ),
					esc_html( $data['title'] )
				);
			}

			/**
			 * Fires in the card footer, after the button.
			 *
			 * @param \WP_Post $post   Post.
			 * @param array    $config Sanitized settings.
			 */
			do_action( 'fpshow_card_footer', $post, $config );
			echo '</div>';
		}

		echo '</div></article></li>';
	}

	/**
	 * Print card badges. A badge is an array with `text`, an optional
	 * screen reader `label` and a `type`, or a plain string.
	 *
	 * @param array $badges Badges.
	 * @param bool  $inline True when the card has no image.
	 * @return void
	 */
	private function print_badges( array $badges, $inline ) {
		foreach ( $badges as $badge ) {
			$badge = is_array( $badge ) ? $badge : Commerce::badge( (string) $badge );
			$text  = isset( $badge['text'] ) ? (string) $badge['text'] : '';
			if ( '' === $text ) {
				continue;
			}
			$label = isset( $badge['label'] ) ? (string) $badge['label'] : '';
			$type  = isset( $badge['type'] ) ? sanitize_html_class( (string) $badge['type'] ) : 'sale';

			printf( '<span class="%s">', esc_attr( 'fpshow-card__badge fpshow-card__badge--' . $type . ( $inline ? ' fpshow-card__badge--inline' : '' ) ) );
			if ( '' !== $label ) {
				printf( '<span aria-hidden="true">%1$s</span><span class="fpshow-sr-only">%2$s</span>', esc_html( $text ), esc_html( $label ) );
			} else {
				echo esc_html( $text );
			}
			echo '</span>';
		}
	}

	/**
	 * Print a product's cart button: WooCommerce "Add to cart" (with the
	 * store's own AJAX script), "Select options" and similar, or FluentCart
	 * "Buy now".
	 *
	 * @param array $cart Cart button data from Commerce::product_data().
	 * @return void
	 */
	private function print_cart_button( array $cart ) {
		$icon    = isset( $cart['icon'] ) && in_array( $cart['icon'], array( 'cart', 'external', 'grid', 'arrow' ), true ) ? $cart['icon'] : 'cart';
		$classes = array( 'fpshow-card__button', 'fpshow-card__button--shop', 'fpshow-card__button--' . $icon );
		if ( ! empty( $cart['ajax'] ) ) {
			$classes[] = 'add_to_cart_button';
			$classes[] = 'ajax_add_to_cart';
		}

		printf(
			'<a href="%1$s" class="%2$s" aria-label="%3$s" rel="nofollow"%4$s>%5$s</a>',
			esc_url( (string) $cart['url'] ),
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( isset( $cart['label'] ) ? (string) $cart['label'] : '' ),
			! empty( $cart['ajax'] ) ? sprintf( ' data-quantity="1" data-product_id="%1$d" data-product_sku="%2$s"', (int) $cart['product_id'], esc_attr( (string) $cart['sku'] ) ) : '',
			esc_html( isset( $cart['text'] ) ? (string) $cart['text'] : '' )
		);
	}

	/**
	 * Terms of the filter taxonomy for the card: the first few, and how many
	 * more there are.
	 *
	 * @param \WP_Post $post   Post.
	 * @param array    $config Sanitized settings.
	 * @param int      $limit  Terms shown.
	 * @return array{label:string,items:array[],more:int}|array
	 */
	private function card_terms( \WP_Post $post, array $config, $limit ) {
		$taxonomy = $config['filter_taxonomy'];
		if ( '' === $taxonomy ) {
			return array();
		}
		$terms = get_the_terms( $post, $taxonomy );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return array();
		}

		$items = array();
		foreach ( array_slice( $terms, 0, $limit ) as $term ) {
			$link    = get_term_link( $term );
			$items[] = array(
				'name' => $term->name,
				'url'  => is_wp_error( $link ) ? '' : (string) $link,
			);
		}
		$object = get_taxonomy( $taxonomy );

		return array(
			'label' => $object ? $object->labels->name : '',
			'items' => $items,
			// Product cards show one category label and no counter.
			'more'  => $limit > 1 ? max( 0, count( $terms ) - $limit ) : 0,
		);
	}

	/**
	 * Plain-text excerpt.
	 *
	 * Uses get_the_excerpt(), so membership, translation and SEO plugins can
	 * change or hide the text exactly as they do on archive pages. The length
	 * and "more" text are set only for this call. A grid inside the excerpt's
	 * content cannot render, because the render depth guard is active.
	 *
	 * @param \WP_Post $post  Post.
	 * @param int      $words Word limit.
	 * @return string
	 */
	private function excerpt( \WP_Post $post, $words ) {
		$length = static function () use ( $words ) {
			return $words;
		};
		$more   = static function () {
			return '&hellip;';
		};

		add_filter( 'excerpt_length', $length, PHP_INT_MAX );
		add_filter( 'excerpt_more', $more, PHP_INT_MAX );
		try {
			$text = (string) get_the_excerpt( $post );
		} finally {
			remove_filter( 'excerpt_length', $length, PHP_INT_MAX );
			remove_filter( 'excerpt_more', $more, PHP_INT_MAX );
		}

		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $text ) ) ) );

		return wp_trim_words( $text, $words, '&hellip;' );
	}

	/**
	 * Print the pagination controls. Page numbers collapse to
	 * "‹ Page 2 of 5 ›" on phones (in the stylesheet).
	 *
	 * @param array $config Sanitized settings.
	 * @param int   $page   Current page.
	 * @param int   $pages  Total pages.
	 * @param int   $total  Total results.
	 * @return void
	 */
	private function print_pagination( array $config, $page, $pages, $total ) {
		if ( 'none' === $config['pagination'] ) {
			return;
		}

		if ( 'numbers' !== $config['pagination'] ) {
			/**
			 * Fires for a pagination type added by an add-on through the
			 * `fpshow_choices` filter. A button with `data-page` loads that
			 * page; add `data-append` to add it below the current results.
			 *
			 * @param array $config Sanitized settings.
			 * @param int   $page   Current page.
			 * @param int   $pages  Total pages.
			 * @param int   $total  Total results.
			 */
			do_action( 'fpshow_pagination', $config, (int) $page, (int) $pages, (int) $total );
			return;
		}

		if ( $pages < 2 ) {
			return;
		}

		printf( '<nav class="fpshow__pages" aria-label="%s">', esc_attr__( 'Pagination', 'filtrova-filterable-post-show' ) );

		printf(
			'<button type="button" class="fpshow__page fpshow__page--prev" data-page="%1$d" aria-label="%2$s"%3$s></button>',
			(int) max( 1, $page - 1 ),
			esc_attr__( 'Previous page', 'filtrova-filterable-post-show' ),
			$page > 1 ? '' : ' disabled'
		);

		echo '<ul class="fpshow__page-list" role="list">';
		foreach ( $this->page_numbers( $page, $pages ) as $number ) {
			if ( 0 === $number ) {
				echo '<li><span class="fpshow__page-gap" aria-hidden="true">&hellip;</span></li>';
				continue;
			}
			printf(
				'<li><button type="button" class="fpshow__page" data-page="%1$d" aria-label="%2$s"%3$s>%4$s</button></li>',
				(int) $number,
				/* translators: %s: page number. */
				esc_attr( sprintf( __( 'Page %s', 'filtrova-filterable-post-show' ), number_format_i18n( $number ) ) ),
				$number === $page ? ' aria-current="page"' : '',
				esc_html( number_format_i18n( $number ) )
			);
		}
		echo '</ul>';

		printf( '<p class="fpshow__page-status">%s</p>', esc_html( $this->page_of( $page, $pages ) ) );

		printf(
			'<button type="button" class="fpshow__page fpshow__page--next" data-page="%1$d" aria-label="%2$s"%3$s><span class="fpshow__page-text">%4$s</span></button>',
			(int) min( $pages, $page + 1 ),
			esc_attr__( 'Next page', 'filtrova-filterable-post-show' ),
			$page < $pages ? '' : ' disabled',
			esc_html__( 'Next', 'filtrova-filterable-post-show' )
		);

		echo '</nav>';
	}

	/**
	 * Page numbers to show: first, last and the neighbors of the current
	 * page. 0 marks a gap.
	 *
	 * @param int $page  Current page.
	 * @param int $pages Total pages.
	 * @return int[]
	 */
	private function page_numbers( $page, $pages ) {
		$wanted = array_unique( array( 1, $page - 1, $page, $page + 1, $pages ) );
		$wanted = array_filter(
			$wanted,
			static function ( $number ) use ( $pages ) {
				return $number >= 1 && $number <= $pages;
			}
		);
		sort( $wanted );

		$numbers  = array();
		$previous = 0;
		foreach ( $wanted as $number ) {
			if ( $previous && $number - $previous > 1 ) {
				$numbers[] = 0;
			}
			$numbers[] = (int) $number;
			$previous  = $number;
		}
		return $numbers;
	}
}
