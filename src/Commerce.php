<?php
/**
 * WooCommerce and FluentCart product details.
 *
 * @package FPShow
 */

namespace FPShow;

use FluentCart\App\Helpers\Helper;
use FluentCart\App\Models\ProductDetail;
use FluentCart\App\Models\ProductVariation;
use FluentCart\App\Modules\MultiCurrency\Services\StorefrontPrice;

defined( 'ABSPATH' ) || exit;

/**
 * Price, stock, sale and cart information for product cards.
 *
 * Shop plugin classes are only referenced behind class_exists() and
 * function_exists() checks, so an update or deactivation of a shop plugin
 * can never break a grid: the price simply disappears.
 */
final class Commerce {

	const WOOCOMMERCE = 'product';
	const FLUENTCART  = 'fluent-products';

	/**
	 * Whether a post type holds shop products.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public static function is_product_type( $post_type ) {
		$types = array();
		if ( function_exists( 'wc_get_product' ) ) {
			$types[] = self::WOOCOMMERCE;
		}
		if ( defined( 'FLUENTCART_VERSION' ) ) {
			$types[] = self::FLUENTCART;
		}

		/**
		 * Filter the post types treated as products (price shown, date hidden).
		 *
		 * @param string[] $types Post type names.
		 */
		$types = (array) apply_filters( 'fpshow_product_types', $types );

		return in_array( $post_type, $types, true );
	}

	/**
	 * Price HTML, badges and the cart button of a product.
	 *
	 * @param \WP_Post   $post       Product post.
	 * @param array|null $fluentcart FluentCart data for the visible cards, or null to load one product.
	 * @return array{price_html:string,badges:array[],cart:array|null}
	 */
	public static function product_data( \WP_Post $post, ?array $fluentcart = null ) {
		$data = array(
			'price_html' => '',
			'badges'     => array(),
			'cart'       => null,
		);

		if ( self::WOOCOMMERCE === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post );
			if ( $product ) {
				$data['price_html'] = (string) $product->get_price_html();
				$data['cart']       = self::woocommerce_cart( $product );
				if ( ! $product->is_in_stock() ) {
					$data['badges'][] = self::badge( __( 'Out of stock', 'filtrova-filterable-post-show' ), '', 'stock' );
				} elseif ( $product->is_on_sale() ) {
					$data['badges'][] = self::sale_badge( self::woocommerce_discount( $product ) );
				}
			}
		} elseif ( self::FLUENTCART === $post->post_type && defined( 'FLUENTCART_VERSION' ) ) {
			if ( null === $fluentcart ) {
				$fluentcart = self::fluentcart_data( array( $post ) );
			}
			if ( isset( $fluentcart[ $post->ID ] ) ) {
				$product            = $fluentcart[ $post->ID ];
				$variation          = $product['variation'];
				$data['price_html'] = self::fluentcart_price( $product['prices'] );
				if ( ! self::fluentcart_in_stock( $product['detail'] ) || ( $variation && ! self::fluentcart_variation_in_stock( $variation ) ) ) {
					$data['badges'][] = self::badge( __( 'Out of stock', 'filtrova-filterable-post-show' ), '', 'stock' );
				} elseif ( $variation ) {
					$regular = (float) $variation->compare_price;
					$sale    = (float) $variation->item_price;
					if ( $regular > 0 && $sale >= 0 && $sale < $regular ) {
						$data['badges'][] = self::sale_badge( (int) round( 100 * ( $regular - $sale ) / $regular ) );
					}
					if ( 'yes' !== ( $product['detail']->other_info['is_bundle_product'] ?? '' ) ) {
						$data['cart'] = self::fluentcart_cart( $post, $variation );
					}
				}
			}
		}

		return $data;
	}

	/**
	 * A card badge.
	 *
	 * @param string $text  Visible text.
	 * @param string $label Text for screen readers, when it differs.
	 * @param string $type  `sale`, `stock` or another class suffix.
	 * @return array{text:string,label:string,type:string}
	 */
	public static function badge( $text, $label = '', $type = 'sale' ) {
		return array(
			'text'  => (string) $text,
			'label' => (string) $label,
			'type'  => (string) $type,
		);
	}

	/**
	 * Sale badge: "−20%" when the discount is known, otherwise "Sale".
	 *
	 * @param int $percent Discount in percent, 0 when unknown.
	 * @return array
	 */
	private static function sale_badge( $percent ) {
		if ( $percent < 1 ) {
			return self::badge( __( 'Sale', 'filtrova-filterable-post-show' ) );
		}
		return self::badge(
			/* translators: %s: discount in percent, such as 20. The sign is a minus sign. */
			sprintf( __( '−%s%%', 'filtrova-filterable-post-show' ), number_format_i18n( $percent ) ),
			/* translators: %s: discount in percent, such as 20. */
			sprintf( __( 'On sale, %s%% off', 'filtrova-filterable-post-show' ), number_format_i18n( $percent ) )
		);
	}

	/**
	 * Discount of a simple or external WooCommerce product, in percent.
	 * Variable and grouped products return 0, because their prices vary.
	 *
	 * @param object $product WC_Product.
	 * @return int
	 */
	private static function woocommerce_discount( $product ) {
		if ( ! $product->is_type( array( 'simple', 'external' ) ) ) {
			return 0;
		}
		$regular = (float) $product->get_regular_price();
		$sale    = (float) $product->get_sale_price();
		if ( $regular <= 0 || $sale <= 0 || $sale >= $regular ) {
			return 0;
		}
		return (int) round( 100 * ( $regular - $sale ) / $regular );
	}

	/**
	 * WooCommerce cart button, as on the shop page: "Add to cart" for simple
	 * products (AJAX when the store allows it), "Select options" for variable
	 * products, the store link for external products.
	 *
	 * @param object $product WC_Product.
	 * @return array
	 */
	private static function woocommerce_cart( $product ) {
		$ajax = $product->supports( 'ajax_add_to_cart' ) && $product->is_purchasable() && $product->is_in_stock()
			&& 'yes' === get_option( 'woocommerce_enable_ajax_add_to_cart' );
		$url  = (string) $product->add_to_cart_url();
		$id   = (int) $product->get_id();

		// WooCommerce's default simple-product link inherits the request URL, which may be the REST route.
		if ( $product->is_type( 'simple' ) && remove_query_arg( 'added-to-cart', add_query_arg( 'add-to-cart', $id ) ) === $url ) {
			$url = add_query_arg( 'add-to-cart', $id, $product->get_permalink() );
		}

		if ( $product->is_type( 'external' ) ) {
			$icon = 'external';
		} elseif ( $product->is_type( 'grouped' ) ) {
			$icon = 'grid';
		} elseif ( $product->is_purchasable() && $product->is_in_stock() ) {
			$icon = 'cart';
		} else {
			$icon = 'arrow';
		}

		return array(
			'url'        => $url,
			'text'       => wp_strip_all_tags( (string) $product->add_to_cart_text() ),
			'label'      => wp_strip_all_tags( (string) $product->add_to_cart_description() ),
			'ajax'       => $ajax,
			'product_id' => $id,
			'sku'        => (string) $product->get_sku(),
			'icon'       => $icon,
			'external'   => $product->is_type( 'external' ),
		);
	}

	/**
	 * FluentCart instant checkout for a product with one active variation.
	 *
	 * @param \WP_Post         $post      Product post.
	 * @param ProductVariation $variation Purchasable variation.
	 * @return array|null
	 */
	private static function fluentcart_cart( \WP_Post $post, ProductVariation $variation ) {
		if ( ! method_exists( $variation, 'getPurchaseUrl' ) ) {
			return null;
		}
		try {
			$url = (string) $variation->getPurchaseUrl();
		} catch ( \Throwable $e ) {
			return null;
		}
		if ( '' === $url ) {
			return null;
		}

		return array(
			'url'        => $url,
			'text'       => __( 'Buy now', 'filtrova-filterable-post-show' ),
			/* translators: %s: product name. */
			'label'      => sprintf( __( 'Buy “%s” now', 'filtrova-filterable-post-show' ), wp_strip_all_tags( get_the_title( $post ) ) ),
			'ajax'       => false,
			'product_id' => (int) $post->ID,
			'sku'        => '',
			'icon'       => 'cart',
			'external'   => false,
		);
	}

	/**
	 * Load WooCommerce's AJAX add to cart script when the store uses it.
	 *
	 * @return void
	 */
	public static function enqueue_cart_script() {
		if ( function_exists( 'wc_get_product' ) && wp_script_is( 'wc-add-to-cart', 'registered' ) && 'yes' === get_option( 'woocommerce_enable_ajax_add_to_cart' ) ) {
			wp_enqueue_script( 'wc-add-to-cart' );
		}
	}

	/**
	 * Allowed HTML for price strings. WooCommerce prices use <bdi>, <del>,
	 * <ins> and screen reader spans.
	 *
	 * @return array
	 */
	public static function price_allowed_html() {
		$allowed         = wp_kses_allowed_html( 'post' );
		$allowed['bdi']  = array();
		$allowed['span'] = array_merge( isset( $allowed['span'] ) ? $allowed['span'] : array(), array( 'translate' => true ) );
		return $allowed;
	}

	/**
	 * Load FluentCart data for a page of results in up to three queries.
	 *
	 * Group active-variation prices in the database so the result stays bounded
	 * even for products with many variations. Only products with one active
	 * variation need a variation model for their price badge or checkout link.
	 *
	 * @param \WP_Post[] $posts Visible posts.
	 * @return array Data keyed by product post ID.
	 */
	public static function fluentcart_data( array $posts ) {
		$post_ids = wp_list_pluck( wp_filter_object_list( $posts, array( 'post_type' => self::FLUENTCART ) ), 'ID' );
		if ( ! $post_ids || ! defined( 'FLUENTCART_VERSION' ) || ! class_exists( ProductDetail::class ) || ! class_exists( ProductVariation::class ) ) {
			return array();
		}

		try {
			$details = ProductDetail::query()->whereIn( 'post_id', $post_ids )->get()->keyBy( 'post_id' );
			if ( $details->isEmpty() ) {
				return array();
			}

			$prices = ProductVariation::query()->toBase()
				->whereIn( 'post_id', $details->keys()->all() )
				->where( 'item_status', 'active' )
				->groupBy( 'post_id' )
				->selectRaw( 'post_id, MIN(item_price) AS min_price, MAX(item_price) AS max_price, COUNT(*) AS variation_count, MIN(id) AS first_id' )
				->get()->keyBy( 'post_id' );

			$single_ids = array();
			foreach ( $prices as $price ) {
				if ( 1 === (int) $price->variation_count ) {
					$single_ids[] = (int) $price->first_id;
				}
			}
			$variations = $single_ids ? ProductVariation::query()->whereIn( 'id', $single_ids )->where( 'item_status', 'active' )->get()->keyBy( 'post_id' )->all() : array();
		} catch ( \Throwable $e ) {
			return array();
		}

		$data = array();
		foreach ( $details as $post_id => $detail ) {
			$data[ $post_id ] = array(
				'detail'    => $detail,
				'prices'    => $prices->get( $post_id ),
				'variation' => $variations[ $post_id ] ?? null,
			);
		}
		return $data;
	}

	/**
	 * FluentCart price: "$10.00" or "$10.00 – $25.00".
	 *
	 * @param object|null $prices Aggregated active-variation prices in cents.
	 * @return string
	 */
	private static function fluentcart_price( $prices ) {
		if ( ! $prices || null === $prices->min_price ) {
			return '';
		}

		$min      = (float) $prices->min_price;
		$max      = (float) $prices->max_price;
		$min_text = self::fluentcart_formatted( $min );
		if ( $max > $min ) {
			return sprintf(
				'<span class="fpshow-card__price-range">%1$s <span aria-hidden="true">&ndash;</span><span class="fpshow-sr-only">%2$s</span> %3$s</span>',
				esc_html( $min_text ),
				esc_html__( 'to', 'filtrova-filterable-post-show' ),
				esc_html( self::fluentcart_formatted( $max ) )
			);
		}

		return '<span class="fpshow-card__price-amount">' . esc_html( $min_text ) . '</span>';
	}

	/**
	 * Format a preloaded price using FluentCart's storefront currency rules.
	 *
	 * @param float $cents Amount in cents.
	 * @return string
	 */
	private static function fluentcart_formatted( $cents ) {
		try {
			if ( is_callable( array( StorefrontPrice::class, 'format' ) ) ) {
				return html_entity_decode( wp_strip_all_tags( StorefrontPrice::format( $cents ) ), ENT_QUOTES, 'UTF-8' );
			}
			if ( is_callable( array( Helper::class, 'toDecimal' ) ) ) {
				return html_entity_decode( wp_strip_all_tags( (string) Helper::toDecimal( $cents ) ), ENT_QUOTES, 'UTF-8' );
			}
		} catch ( \Throwable $e ) {
			return number_format_i18n( $cents / 100, 2 );
		}

		return number_format_i18n( $cents / 100, 2 );
	}

	/**
	 * FluentCart stock state.
	 *
	 * @param object $detail ProductDetail model.
	 * @return bool
	 */
	private static function fluentcart_in_stock( $detail ) {
		if ( ! method_exists( $detail, 'getStockAvailability' ) ) {
			return true;
		}
		try {
			$stock = $detail->getStockAvailability();
		} catch ( \Throwable $e ) {
			return true;
		}
		return ! ( is_array( $stock ) && isset( $stock['class'] ) && 'out-of-stock' === $stock['class'] );
	}

	/**
	 * Check stock from the variation row without loading its product or bundle children.
	 *
	 * @param ProductVariation $variation Active variation.
	 * @return bool
	 */
	private static function fluentcart_variation_in_stock( ProductVariation $variation ) {
		return 'in-stock' === $variation->stock_status && ( ! $variation->manage_stock || (int) $variation->available > 0 );
	}
}
