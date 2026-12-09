<?php
/**
 * REST endpoint for filtered results.
 *
 * @package FPShow
 */

namespace FPShow;

defined( 'ABSPATH' ) || exit;

/**
 * GET /wp-json/fpshow/v1/results
 */
final class Rest {

	/**
	 * Renderer.
	 *
	 * @var Renderer
	 */
	private $renderer;

	/**
	 * Constructor.
	 *
	 * @param Renderer $renderer Renderer.
	 */
	public function __construct( Renderer $renderer ) {
		$this->renderer = $renderer;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'fpshow/v1',
			'/results',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'results' ),
				// Public and read-only: it returns the same published,
				// non-password-protected posts of public post types that any
				// visitor already sees on the page. Every parameter is
				// re-sanitized against allow-lists in Config.
				'permission_callback' => '__return_true',
				'args'                => array(
					'config' => array(
						'description' => __( 'Grid settings as JSON.', 'filtrova-filterable-post-show' ),
						'type'        => 'string',
						'required'    => true,
					),
					'terms'  => array(
						'description' => __( 'Chosen term IDs, keyed by taxonomy.', 'filtrova-filterable-post-show' ),
						'type'        => 'object',
						'default'     => array(),
					),
					'search' => array(
						'description' => __( 'Search text.', 'filtrova-filterable-post-show' ),
						'type'        => 'string',
						'default'     => '',
					),
					'sort'   => array(
						'description' => __( 'Sort order.', 'filtrova-filterable-post-show' ),
						'type'        => 'string',
						'default'     => '',
					),
					'page'   => array(
						'description' => __( 'Page number.', 'filtrova-filterable-post-show' ),
						'type'        => 'integer',
						'default'     => 1,
						'minimum'     => 1,
						'maximum'     => Config::MAX_PAGE,
					),
				),
			)
		);
	}

	/**
	 * Return one page of results.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function results( \WP_REST_Request $request ) {
		$raw = json_decode( (string) $request->get_param( 'config' ), true );
		if ( ! is_array( $raw ) ) {
			return new \WP_Error( 'fpshow_invalid_config', __( 'Invalid grid settings.', 'filtrova-filterable-post-show' ), array( 'status' => 400 ) );
		}

		$config = Config::sanitize( $raw );
		if ( '' === $config['post_type'] ) {
			return new \WP_Error( 'fpshow_invalid_post_type', __( 'This content type cannot be shown.', 'filtrova-filterable-post-show' ), array( 'status' => 400 ) );
		}

		$state = Config::sanitize_state( $request->get_params(), $config );
		$data  = $this->renderer->results( $config, $state );

		/**
		 * Filter the REST response data.
		 *
		 * @param array $data   Response data.
		 * @param array $config Sanitized settings.
		 * @param array $state  Sanitized filter state.
		 */
		$data = apply_filters( 'fpshow_rest_response', $data, $config, $state );

		return rest_ensure_response( $data );
	}
}
