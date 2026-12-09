<?php
/**
 * Plugin bootstrap.
 *
 * @package FPShow
 */

namespace FPShow;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every component together. Loaded on `plugins_loaded` so that
 * WooCommerce, FluentCart and add-ons are available.
 */
final class Plugin {

	const BLOCK = 'filtrova-filterable-post-show/grid';

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Front-end renderer.
	 *
	 * @var Renderer
	 */
	public $renderer;

	/**
	 * Get the plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Activation callback.
	 *
	 * @return void
	 */
	public static function activate() {
		update_option( 'fpshow_version', FPSHOW_VERSION, false );
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	private function boot() {
		$this->renderer = new Renderer();

		add_action( 'init', array( $this, 'register_assets' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_early' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'editor_data' ) );
		add_action( 'rest_api_init', array( new Rest( $this->renderer ), 'register_routes' ) );
		add_filter( 'posts_orderby', array( Query::class, 'sticky_orderby' ), 10, 2 );

		add_shortcode( 'fpshow', array( $this, 'shortcode' ) );

		/**
		 * Fires once the plugin is loaded. Add-ons boot here.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'fpshow_loaded', $this );
	}

	/**
	 * Register front-end assets. They are only enqueued when a grid renders.
	 *
	 * @return void
	 */
	public function register_assets() {
		wp_register_style(
			'fpshow-frontend',
			FPSHOW_URL . 'assets/css/frontend.css',
			array(),
			FPSHOW_VERSION
		);
		wp_register_style(
			'fpshow-editor',
			FPSHOW_URL . 'assets/css/editor.css',
			array(),
			FPSHOW_VERSION
		);
		wp_register_script(
			'fpshow-frontend',
			FPSHOW_URL . 'assets/js/frontend.js',
			array(),
			FPSHOW_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Register the dynamic block.
	 *
	 * @return void
	 */
	public function register_block() {
		register_block_type(
			FPSHOW_PATH . 'blocks/grid',
			array(
				'render_callback' => array( $this, 'render_block' ),
			)
		);
		wp_set_script_translations( 'filtrova-filterable-post-show-grid-editor-script', 'filtrova-filterable-post-show' );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_block( $attributes ) {
		$preview = $this->is_editor_preview();
		$config  = Config::from_block( is_array( $attributes ) ? $attributes : array() );
		$html    = $this->renderer->render( $config, $preview );

		if ( $preview ) {
			// The editor already wraps the block with its own props.
			return '' !== $html ? $html : $this->editor_notice( $config );
		}
		if ( '' === $html ) {
			return '';
		}

		$wrapper = get_block_wrapper_attributes( array( 'class' => 'fpshow-block' ) );
		return '<div ' . $wrapper . '>' . $html . '</div>';
	}

	/**
	 * Shortcode callback: [fpshow post_type="product" per_page="12"].
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts( Config::defaults(), is_array( $atts ) ? $atts : array(), 'fpshow' );
		return $this->renderer->render( Config::sanitize( $atts ) );
	}

	/**
	 * Enqueue the assets in <head> when the current singular post contains
	 * the shortcode or block, so there is no flash of unstyled content.
	 *
	 * @return void
	 */
	public function maybe_enqueue_early() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( ! $post ) {
			return;
		}
		if ( has_shortcode( $post->post_content, 'fpshow' ) || has_block( self::BLOCK, $post ) ) {
			$this->renderer->enqueue_assets();
		}
	}

	/**
	 * Give the block editor the post types, taxonomies and image sizes it can
	 * offer, so the settings panel needs no extra requests.
	 *
	 * @return void
	 */
	public function editor_data() {
		$types = array();
		foreach ( Config::post_types() as $name ) {
			$object = get_post_type_object( $name );
			if ( ! $object ) {
				continue;
			}
			$taxonomies = array();
			foreach ( Config::available_taxonomies( $name ) as $taxonomy ) {
				$tax_object   = get_taxonomy( $taxonomy );
				$taxonomies[] = array(
					'value'        => $taxonomy,
					'label'        => $tax_object ? $tax_object->labels->name : $taxonomy,
					'singular'     => $tax_object ? $tax_object->labels->singular_name : $taxonomy,
					'hierarchical' => $tax_object && $tax_object->hierarchical,
					'rest'         => $tax_object && $tax_object->show_in_rest,
				);
			}
			$types[] = array(
				'value'      => $name,
				'label'      => $object->labels->name,
				'taxonomies' => $taxonomies,
				'isProduct'  => Commerce::is_product_type( $name ),
			);
		}

		$names = array(
			'thumbnail'    => __( 'Thumbnail', 'filtrova-filterable-post-show' ),
			'medium'       => __( 'Medium', 'filtrova-filterable-post-show' ),
			'medium_large' => __( 'Medium large', 'filtrova-filterable-post-show' ),
			'large'        => __( 'Large', 'filtrova-filterable-post-show' ),
			'full'         => __( 'Full size', 'filtrova-filterable-post-show' ),
		);
		$sizes = array();
		foreach ( Config::image_sizes() as $size ) {
			$sizes[] = array(
				'value' => $size,
				'label' => isset( $names[ $size ] ) ? (string) $names[ $size ] : $size,
			);
		}

		$choices = array();
		foreach ( array( 'layout', 'filter_style', 'pills_mobile', 'pagination', 'card_style', 'image_ratio' ) as $key ) {
			$choices[ $key ] = Config::choices( $key );
		}

		$data = array(
			'postTypes'  => $types,
			'imageSizes' => $sizes,
			'maxPerPage' => Config::MAX_PER_PAGE,
			'maxColumns' => Config::MAX_COLUMNS,
			'maxGap'     => Config::MAX_GAP,
			'maxRadius'  => Config::MAX_RADIUS,
			'maxInclude' => Config::MAX_INCLUDE,
			'choices'    => $choices,
		);

		/**
		 * Filter the data the block settings receive.
		 *
		 * @param array $data Editor data.
		 */
		$data = (array) apply_filters( 'fpshow_editor_data', $data );

		wp_enqueue_style( 'fpshow-editor' );

		wp_add_inline_script(
			'filtrova-filterable-post-show-grid-editor-script',
			'window.fpshowEditor = ' . wp_json_encode( $data ) . ';',
			'before'
		);
	}

	/**
	 * Whether this is the block editor's server-side preview request.
	 *
	 * @return bool
	 */
	private function is_editor_preview() {
		if ( ! wp_is_serving_rest_request() ) {
			return false;
		}
		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
		return 0 === strpos( $route, '/wp/v2/block-renderer/' );
	}

	/**
	 * Notice shown in the editor when the grid cannot render.
	 *
	 * @param array $config Sanitized settings.
	 * @return string
	 */
	private function editor_notice( array $config ) {
		$message = '' === $config['post_type']
			? __( 'The chosen content type is not available. Pick another one in the block settings.', 'filtrova-filterable-post-show' )
			: __( 'Nothing to show.', 'filtrova-filterable-post-show' );
		return '<p class="fpshow-notice">' . esc_html( $message ) . '</p>';
	}
}
