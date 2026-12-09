<?php
/**
 * Plugin Name:       Filtrova – Filterable Post Show
 * Description:       Display posts and products in grids with instant taxonomy filters, search, sorting, and pagination.
 * Version:           0.1.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            bayejid00
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       filtrova-filterable-post-show
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package FPShow
 */

defined( 'ABSPATH' ) || exit;

define( 'FPSHOW_VERSION', '0.1.2' );
define( 'FPSHOW_FILE', __FILE__ );
define( 'FPSHOW_PATH', plugin_dir_path( __FILE__ ) );
define( 'FPSHOW_URL', plugin_dir_url( __FILE__ ) );
define( 'FPSHOW_BASENAME', plugin_basename( __FILE__ ) );

/*
 * PSR-4 autoloader for the FPShow\ namespace, mapped to /src.
 */
spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'FPShow\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = FPSHOW_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * Declare compatibility with WooCommerce features. The plugin only reads
 * products and never touches orders or the cart/checkout pages.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( \FPShow\Plugin::class, 'activate' ) );

/**
 * Main plugin instance.
 *
 * @return \FPShow\Plugin
 */
function fpshow() {
	return \FPShow\Plugin::instance();
}

add_action( 'plugins_loaded', 'fpshow', 5 );
