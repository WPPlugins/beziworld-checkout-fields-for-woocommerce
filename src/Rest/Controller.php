<?php
/**
 * REST API of the configuration.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Rest;

use Beziworld\CheckoutFields\Config\Settings;
use Beziworld\CheckoutFields\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under /wp-json/bwcf/v1. Every route requires the plugin capability
 * (manage_woocommerce by default); writes also need the REST nonce or an
 * application password, as usual for the WordPress REST API.
 */
class Controller {

	public const NAMESPACE_ROUTE = 'bwcf/v1';

	/**
	 * Hooks the route registration.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Permission callback.
	 *
	 * @return bool
	 */
	public static function can(): bool {
		return current_user_can( Plugin::capability() );
	}

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$ns = self::NAMESPACE_ROUTE;
		register_rest_route(
			$ns,
			'/config',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_config' ),
					'permission_callback' => array( self::class, 'can' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( self::class, 'put_config' ),
					'permission_callback' => array( self::class, 'can' ),
					'args'                => array(
						'config' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/config/reset',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'reset' ),
				'permission_callback' => array( self::class, 'can' ),
				'args'                => array(
					'section' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/config/undo',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'undo' ),
				'permission_callback' => array( self::class, 'can' ),
			)
		);
		register_rest_route(
			$ns,
			'/export',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'export' ),
				'permission_callback' => array( self::class, 'can' ),
			)
		);
		register_rest_route(
			$ns,
			'/import',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'import' ),
				'permission_callback' => array( self::class, 'can' ),
			)
		);
		register_rest_route(
			$ns,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_settings' ),
					'permission_callback' => array( self::class, 'can' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( self::class, 'put_settings' ),
					'permission_callback' => array( self::class, 'can' ),
				),
			)
		);
		register_rest_route(
			$ns,
			'/lookup',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'lookup' ),
				'permission_callback' => array( self::class, 'can' ),
				'args'                => array(
					'type'   => array(
						'type'    => 'string',
						'enum'    => array( 'product', 'category' ),
						'default' => 'product',
					),
					'search' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'include' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Configuration with the editor view.
	 *
	 * @param array<string, mixed> $extra Extra response data.
	 * @return \WP_REST_Response
	 */
	private static function config_response( array $extra = array() ): \WP_REST_Response {
		$repo = bwcf()->config();
		$repo->flush();
		return rest_ensure_response(
			array_merge(
				array(
					'config'   => $repo->get(),
					'sections' => bwcf()->detector()->editor_sections(),
					'problems' => $repo->problems(),
				),
				$extra
			)
		);
	}

	/**
	 * GET /config.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_config(): \WP_REST_Response {
		return self::config_response();
	}

	/**
	 * PUT /config.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function put_config( \WP_REST_Request $request ): \WP_REST_Response {
		$result = bwcf()->config()->save( $request->get_param( 'config' ) );
		return self::config_response( array( 'errors' => $result['errors'] ) );
	}

	/**
	 * POST /config/reset.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function reset( \WP_REST_Request $request ): \WP_REST_Response {
		bwcf()->config()->reset( (string) $request->get_param( 'section' ) );
		return self::config_response( array( 'errors' => array() ) );
	}

	/**
	 * POST /config/undo.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function undo() {
		if ( ! bwcf()->config()->undo() ) {
			return new \WP_Error( 'bwcf_no_backup', __( 'There is no earlier configuration to restore.', 'beziworld-checkout-fields-for-woocommerce' ), array( 'status' => 404 ) );
		}
		return self::config_response( array( 'errors' => array() ) );
	}

	/**
	 * GET /export.
	 *
	 * @return \WP_REST_Response
	 */
	public static function export(): \WP_REST_Response {
		return rest_ensure_response( bwcf()->config()->export() );
	}

	/**
	 * POST /import with a "json" string or a "config" object.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function import( \WP_REST_Request $request ) {
		$json = $request->get_param( 'json' );
		if ( ! is_string( $json ) ) {
			$body = $request->get_json_params();
			$json = (string) wp_json_encode( is_array( $body ) ? $body : array() );
		}
		$result = bwcf()->config()->import( $json );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}
		return self::config_response( array( 'errors' => $result['errors'] ) );
	}

	/**
	 * GET /settings.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_settings(): \WP_REST_Response {
		return rest_ensure_response( Settings::all() );
	}

	/**
	 * PUT /settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function put_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : $request->get_params();
		return rest_ensure_response( Settings::save( (array) $body ) );
	}

	/**
	 * GET /lookup: products or categories for condition rules.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function lookup( \WP_REST_Request $request ): \WP_REST_Response {
		$type    = (string) $request->get_param( 'type' );
		$search  = (string) $request->get_param( 'search' );
		$include = array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'include' ) ) ) );
		$out     = array();
		if ( 'category' === $type ) {
			$args = array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 30,
			);
			if ( ! empty( $include ) ) {
				$args['include'] = $include;
			} elseif ( '' !== $search ) {
				$args['search'] = $search;
			}
			$terms = get_terms( $args );
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$out[] = array(
					'id'    => (int) $term->term_id,
					'label' => (string) $term->name,
				);
			}
			return rest_ensure_response( $out );
		}
		$args = array(
			'limit'  => 30,
			'status' => array( 'publish', 'private' ),
			'return' => 'objects',
		);
		if ( ! empty( $include ) ) {
			$args['include'] = $include;
		} elseif ( '' !== $search ) {
			$args['s'] = $search;
		}
		foreach ( wc_get_products( $args ) as $product ) {
			$out[] = array(
				'id'    => (int) $product->get_id(),
				'label' => $product->get_name() . ( $product->get_sku() ? ' (' . $product->get_sku() . ')' : '' ),
			);
		}
		return rest_ensure_response( $out );
	}
}
