<?php
/**
 * Social REST API Controller.
 *
 * @package Ugcify\Admin\API
 */

namespace Ugcify\Admin\API;

use Ugcify\Integrations\Social\SocialManager;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Server;

/**
 * Class SocialAPI
 */
class SocialAPI extends WP_REST_Controller {
	/**
	 * Namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'ugcify/v1';

	/**
	 * Rest base.
	 *
	 * @var string
	 */
	protected $rest_base = 'social';

	/**
	 * Social manager.
	 *
	 * @var SocialManager
	 */
	private $social_manager;

	/**
	 * Constructor.
	 *
	 * @param SocialManager|null $social_manager Social manager.
	 */
	public function __construct( ?SocialManager $social_manager = null ) {
		$this->social_manager = $social_manager ? $social_manager : new SocialManager();
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/providers',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_providers' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/instagram/connect',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_instagram_connect_url' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/preview',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'fetch_preview' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/import',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import_posts' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);
	}

	/**
	 * Check permission.
	 *
	 * @return bool|WP_Error
	 */
	public function check_permission() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to access this resource.', 'ugcify' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Get settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	public function get_settings( $request ) {
		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $this->social_manager->get_public_settings(),
			)
		);
	}

	/**
	 * Update settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	public function update_settings( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}

		$this->social_manager->update_settings( $params );

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Social settings updated successfully.', 'ugcify' ),
				'data'    => $this->social_manager->get_public_settings(),
			)
		);
	}

	/**
	 * Get instagram connect URL.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	public function get_instagram_connect_url( $request ) {
		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => array(
					'url' => $this->social_manager->get_instagram_connect_url(),
				),
			)
		);
	}

	/**
	 * Get provider statuses.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	public function get_providers( $request ) {
		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $this->social_manager->get_provider_statuses(),
			)
		);
	}

	/**
	 * Fetch preview posts.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	public function fetch_preview( $request ) {
		$params   = $request->get_json_params();
		$params   = is_array( $params ) ? $params : array();
		$platform = isset( $params['platform'] ) ? sanitize_key( (string) $params['platform'] ) : 'instagram';
		$hashtags = isset( $params['hashtags'] ) && is_array( $params['hashtags'] ) ? $params['hashtags'] : array();
		$url      = isset( $params['url'] ) ? esc_url_raw( (string) $params['url'] ) : '';
		$limit    = isset( $params['limit'] ) ? (int) $params['limit'] : 20;

		if ( '' !== $url ) {
			$posts = $this->social_manager->fetch_preview_from_url( $platform, $url );
		} else {
			$posts = $this->social_manager->fetch_preview( $platform, $hashtags, $limit );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $posts,
			)
		);
	}

	/**
	 * Import selected posts.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>|WP_Error
	 */
	public function import_posts( $request ) {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();

		$platform = isset( $params['platform'] ) ? sanitize_key( (string) $params['platform'] ) : 'instagram';
		$posts    = isset( $params['posts'] ) && is_array( $params['posts'] ) ? $params['posts'] : array();
		$options  = isset( $params['options'] ) && is_array( $params['options'] ) ? $params['options'] : array();

		if ( empty( $posts ) ) {
			return new WP_Error(
				'no_posts',
				__( 'No social posts were provided for import.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$unmapped_count = 0;
		foreach ( $posts as $post ) {
			$mapped_product_id = $this->resolve_post_mapped_product_id( is_array( $post ) ? $post : array() );
			if ( $mapped_product_id < 1 ) {
				++$unmapped_count;
			}
		}

		if ( $unmapped_count > 0 ) {
			return new WP_Error(
				'mapping_required',
				__( 'Product mapping is required for all selected social posts before import.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$grouped = array();
		foreach ( $posts as $post ) {
			$key = isset( $post['platform'] ) ? sanitize_key( (string) $post['platform'] ) : $platform;
			if ( '' === $key ) {
				$key = $platform;
			}
			if ( ! isset( $grouped[ $key ] ) ) {
				$grouped[ $key ] = array();
			}
			$grouped[ $key ][] = $post;
		}

		$results = array(
			'imported'   => 0,
			'duplicates' => 0,
			'failed'     => 0,
		);

		foreach ( $grouped as $provider_key => $provider_posts ) {
			$provider_result = $this->social_manager->import_posts( $provider_key, $provider_posts, $options );
			$results['imported'] += isset( $provider_result['imported'] ) ? (int) $provider_result['imported'] : 0;
			$results['duplicates'] += isset( $provider_result['duplicates'] ) ? (int) $provider_result['duplicates'] : 0;
			$results['failed'] += isset( $provider_result['failed'] ) ? (int) $provider_result['failed'] : 0;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Social import completed.', 'ugcify' ),
				'data'    => $results,
			)
		);
	}

	/**
	 * Resolve mapped product ID from a social post payload.
	 *
	 * @param array<string, mixed> $post Social post payload.
	 * @return int
	 */
	private function resolve_post_mapped_product_id( array $post ) {
		if ( isset( $post['mapped_product_id'] ) ) {
			$mapped_product_id = absint( $post['mapped_product_id'] );
			if ( $mapped_product_id > 0 ) {
				return $mapped_product_id;
			}
		}

		if ( isset( $post['mapped_product'] ) && is_array( $post['mapped_product'] ) && isset( $post['mapped_product']['id'] ) ) {
			$nested_mapped_product_id = absint( $post['mapped_product']['id'] );
			if ( $nested_mapped_product_id > 0 ) {
				return $nested_mapped_product_id;
			}
		}

		return 0;
	}
}
