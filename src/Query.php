<?php
/**
 * Query builder.
 *
 * @package FPShow
 */

namespace FPShow;

defined( 'ABSPATH' ) || exit;

/**
 * Turns sanitized settings and filter state into WP_Query arguments.
 */
final class Query {

	/**
	 * Build WP_Query arguments.
	 *
	 * Terms are combined with OR inside one taxonomy and AND across
	 * taxonomies, so "Red or Blue, and Shirts" works as visitors expect.
	 *
	 * @param array $config Sanitized settings.
	 * @param array $state  Sanitized filter state.
	 * @return array
	 */
	public static function args( array $config, array $state ) {
		$args = array(
			'post_type'           => $config['post_type'],
			'post_status'         => 'publish',
			'has_password'        => false,
			'ignore_sticky_posts' => true,
			'posts_per_page'      => $config['per_page'],
			'paged'               => $state['page'],
		);

		if ( '' !== $state['search'] ) {
			$args['s'] = $state['search'];
		}

		if ( $config['exclude_current'] && $config['exclude_id'] ) {
			// One ID: the post the grid is shown on, so it does not list itself.
			$args['post__not_in'] = array( (int) $config['exclude_id'] ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
		}

		$orderby = self::orderby( $config, $state );
		if ( $orderby ) {
			$args['orderby'] = $orderby;
		}

		// Sticky posts lead the default order on every page, so pages stay
		// consistent. A visitor's own sort or search turns this off.
		if ( $config['sticky_first'] && 'post' === $config['post_type'] && '' === $state['sort'] && '' === $state['search'] ) {
			$sticky = array_values( array_filter( array_map( 'absint', (array) get_option( 'sticky_posts', array() ) ) ) );
			if ( $sticky ) {
				$args['fpshow_sticky'] = array_slice( $sticky, 0, 100 );
			}
		}

		$tax_query = array();

		// "Include categories": the grid only ever shows these terms.
		if ( $config['include_terms'] && '' !== $config['filter_taxonomy'] ) {
			$tax_query[] = array(
				'taxonomy'         => $config['filter_taxonomy'],
				'field'            => 'term_id',
				'terms'            => $config['include_terms'],
				'operator'         => 'IN',
				'include_children' => true,
			);
		}

		foreach ( $state['terms'] as $taxonomy => $ids ) {
			$tax_query[] = array(
				'taxonomy'         => $taxonomy,
				'field'            => 'term_id',
				'terms'            => $ids,
				'operator'         => 'IN',
				'include_children' => true,
			);
		}

		$visibility = self::woocommerce_visibility( $config, $state );
		if ( $visibility ) {
			$tax_query[] = $visibility;
		}

		if ( $tax_query ) {
			$tax_query['relation'] = 'AND';
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filtering by taxonomy is the purpose of the plugin.
			$args['tax_query'] = $tax_query;
		}

		/**
		 * Filter the WP_Query arguments of a grid.
		 *
		 * @param array $args   Query arguments.
		 * @param array $config Sanitized settings.
		 * @param array $state  Sanitized filter state.
		 */
		return (array) apply_filters( 'fpshow_query_args', $args, $config, $state );
	}

	/**
	 * Put sticky posts first. Only queries built by args() carry the
	 * `fpshow_sticky` list, and it is not a public query var.
	 *
	 * @param string    $orderby ORDER BY clause, without the keywords.
	 * @param \WP_Query $query   Query.
	 * @return string
	 */
	public static function sticky_orderby( $orderby, $query ) {
		if ( ! $query instanceof \WP_Query ) {
			return $orderby;
		}
		$ids = $query->get( 'fpshow_sticky' );
		$ids = is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : array();
		if ( ! $ids ) {
			return $orderby;
		}

		global $wpdb;
		// The IDs are integers from absint(), so they are safe in SQL.
		$sticky = "{$wpdb->posts}.ID IN (" . implode( ',', $ids ) . ') DESC';

		return '' !== (string) $orderby ? $sticky . ', ' . $orderby : $sticky;
	}

	/**
	 * Order clause. A visitor's sort choice wins over the grid default. A
	 * search with the default order keeps WordPress relevance ordering.
	 *
	 * @param array $config Sanitized settings.
	 * @param array $state  Sanitized filter state.
	 * @return array Empty for relevance.
	 */
	private static function orderby( array $config, array $state ) {
		switch ( $state['sort'] ) {
			case 'newest':
				return array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				);
			case 'oldest':
				return array(
					'date' => 'ASC',
					'ID'   => 'ASC',
				);
			case 'title_asc':
				return array(
					'title' => 'ASC',
					'ID'    => 'ASC',
				);
			case 'title_desc':
				return array(
					'title' => 'DESC',
					'ID'    => 'DESC',
				);
		}

		if ( '' !== $state['search'] ) {
			return array();
		}

		if ( 'menu_order' === $config['orderby'] ) {
			return array(
				'menu_order' => $config['order'],
				'title'      => 'ASC',
				'ID'         => 'ASC',
			);
		}

		// A unique tie-breaker keeps pages stable when dates or titles repeat.
		return array(
			$config['orderby'] => $config['order'],
			'ID'               => $config['order'],
		);
	}

	/**
	 * Respect WooCommerce catalog visibility and the "Hide out of stock items"
	 * setting, the same way the shop page does.
	 *
	 * @param array $config Sanitized settings.
	 * @param array $state  Sanitized filter state.
	 * @return array|null Tax query clause.
	 */
	private static function woocommerce_visibility( array $config, array $state ) {
		if ( 'product' !== $config['post_type'] || ! function_exists( 'wc_get_product_visibility_term_ids' ) ) {
			return null;
		}

		$ids     = wc_get_product_visibility_term_ids();
		$exclude = array();
		$key     = '' !== $state['search'] ? 'exclude-from-search' : 'exclude-from-catalog';

		if ( ! empty( $ids[ $key ] ) ) {
			$exclude[] = (int) $ids[ $key ];
		}
		if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && ! empty( $ids['outofstock'] ) ) {
			$exclude[] = (int) $ids['outofstock'];
		}

		if ( ! $exclude ) {
			return null;
		}

		return array(
			'taxonomy' => 'product_visibility',
			'field'    => 'term_taxonomy_id',
			'terms'    => $exclude,
			'operator' => 'NOT IN',
		);
	}
}
