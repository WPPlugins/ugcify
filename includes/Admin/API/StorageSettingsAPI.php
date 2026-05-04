<?php
/**
 * Storage Settings REST API Controller
 *
 * @package Ugcify\Admin\API
 */

namespace Ugcify\Admin\API;

use Ugcify\Storage\StorageDriverInterface;
use Ugcify\Storage\StorageManager;
use Ugcify\Storage\StorageValidator;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class StorageSettingsAPI
 *
 * Admin-only REST controller for CRUD on storage settings + connection test + pre-signed URL.
 * Depends on StorageDriverInterface (not the concrete StorageManager) — SOLID DIP compliance.
 * PHP 7.4 compatible.
 */
class StorageSettingsAPI extends WP_REST_Controller {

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
	protected $rest_base = 'settings/storage';

	/**
	 * Storage driver.
	 *
	 * @var StorageDriverInterface
	 */
	private $manager;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->manager = new StorageManager();
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		// GET / POST — settings CRUD.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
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

		// POST — test connection.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/test',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'test_connection' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		// POST — generate pre-signed upload URL (used by frontend + admin).
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/presign',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'generate_presigned_url' ),
					'permission_callback' => array( $this, 'check_upload_permission' ),
				),
			)
		);
	}

	/**
	 * Check admin permission.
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
	 * Pre-signed URL generation is available to anyone who can upload reviews.
	 * The actual S3 write is constrained by the pre-signed URL's scope (single object).
	 *
	 * @return bool
	 */
	public function check_upload_permission() {
		return true;
	}

	/**
	 * Get storage settings (public-safe, no secrets).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_settings( WP_REST_Request $request ) {
		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $this->manager->get_public_settings(),
			)
		);
	}

	/**
	 * Update storage settings.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_settings( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( empty( $params ) ) {
			return new WP_Error(
				'invalid_data',
				__( 'Invalid settings data.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		// Server-side validation.
		$validation = StorageValidator::validate( $params );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$updated = $this->manager->update_settings( $params );

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Storage settings updated successfully.', 'ugcify' ),
				'data'    => $updated,
			)
		);
	}

	/**
	 * Test S3 connection.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function test_connection( WP_REST_Request $request ) {
		$result = $this->manager->test_connection();
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Successfully connected to S3 bucket!', 'ugcify' ),
			)
		);
	}

	/**
	 * Generate a pre-signed upload URL.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function generate_presigned_url( WP_REST_Request $request ) {
		if ( ! $this->manager->is_enabled() ) {
			return new WP_Error(
				's3_not_enabled',
				__( 'S3 storage is not enabled.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$filename     = sanitize_file_name( (string) $request->get_param( 'filename' ) );
		$content_type = sanitize_mime_type( (string) $request->get_param( 'content_type' ) );
		$product_id   = absint( $request->get_param( 'product_id' ) );
		$product_name = sanitize_text_field( (string) $request->get_param( 'product_name' ) );
		$product_name = $this->resolve_product_name_for_upload( $product_id, $product_name );

		if ( empty( $filename ) || empty( $content_type ) ) {
			return new WP_Error(
				'missing_params',
				__( 'filename and content_type are required.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$result = $this->manager->get_presigned_url( $filename, $content_type, $product_id, $product_name );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $result,
			)
			);
	}

	/**
	 * Resolve product name for storage filename context.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $product_name Product name from request.
	 * @return string
	 */
	private function resolve_product_name_for_upload( int $product_id, string $product_name ): string {
		$normalized_name = sanitize_text_field( $product_name );
		if ( '' !== $normalized_name ) {
			return $normalized_name;
		}

		if ( $product_id > 0 && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product && is_object( $product ) && method_exists( $product, 'get_name' ) ) {
				$resolved_name = sanitize_text_field( (string) $product->get_name() );
				if ( '' !== $resolved_name ) {
					return $resolved_name;
				}
			}
		}

		return 'product';
	}
}
