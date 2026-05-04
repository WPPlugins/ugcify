<?php
/**
 * Influencer Invitations REST API Controller.
 *
 * @package Ugcify\Admin\API
 */

namespace Ugcify\Admin\API;

use Ugcify\Influencer\InvitationService;
use Ugcify\License\LicenseHelper;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class InfluencerInvitationsAPI
 */
class InfluencerInvitationsAPI extends WP_REST_Controller {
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
	protected $rest_base = 'influencer/invitations';

	/**
	 * Invitation service.
	 *
	 * @var InvitationService
	 */
	private $service;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->service = new InvitationService();
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_invitations' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_invitation' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/bulk',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bulk_create_invitations' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_invitation' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_invitation' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_invitation' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/revoke',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'revoke_invitation' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/resend',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'resend_invitation' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/extend',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'extend_invitation' ),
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

		if ( ! LicenseHelper::is_feature_enabled( 'influencer_portal' ) ) {
			return new WP_Error(
				'license_required',
				__( 'Influencer Portal requires a Business plan license.', 'ugcify' ),
				array(
					'status'        => 403,
					'required_plan' => 'business',
					'current_plan'  => LicenseHelper::get_license_plan(),
					'license_url'   => LicenseHelper::get_license_activation_url(),
				)
			);
		}

		return true;
	}

	/**
	 * List invitations.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function list_invitations( WP_REST_Request $request ): WP_REST_Response {
		$data = $this->service->list_invitations(
			array(
				'page'      => absint( $request->get_param( 'page' ) ?: 1 ),
				'per_page'  => absint( $request->get_param( 'per_page' ) ?: 20 ),
				'search'    => sanitize_text_field( (string) $request->get_param( 'search' ) ),
				'status'    => $request->get_param( 'status' ),
			)
		);

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $data,
			)
		);
	}

	/**
	 * Create a single invitation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_invitation( WP_REST_Request $request ) {
		$params = $this->get_body_params( $request );
		$product_ids = $this->normalize_product_ids( $params['product_ids'] ?? array() );

		if ( empty( $product_ids ) ) {
			return new WP_Error(
				'invitation_products_required',
				__( 'Select at least one WooCommerce product before sending a creator invitation.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$params['product_ids'] = $product_ids;
		$result = $this->service->create_invitation(
			array(
				'email'          => $params['email'] ?? '',
				'name'           => $params['name'] ?? '',
				'custom_message' => $params['custom_message'] ?? '',
				'expires_at'     => $params['expires_at'] ?? '',
				'metadata'       => $this->build_invitation_metadata( $params ),
				'invited_by'     => get_current_user_id(),
			),
			array(
				'send_email' => ! isset( $params['send_email'] ) || ! empty( $params['send_email'] ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Invitation created successfully.', 'ugcify' ),
				'data'    => $result,
			),
			201
		);
	}

	/**
	 * Create bulk invitations.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function bulk_create_invitations( WP_REST_Request $request ) {
		$params = $this->get_body_params( $request );
		$params['product_ids'] = $this->normalize_product_ids( $params['product_ids'] ?? array() );

		if ( empty( $params['product_ids'] ) ) {
			return new WP_Error(
				'invitation_products_required',
				__( 'Select at least one WooCommerce product before sending a creator invitation batch.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$result = $this->service->create_bulk_invitations_from_payload( $params, get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Bulk invitations processed.', 'ugcify' ),
				'data'    => $result,
			)
		);
	}

	/**
	 * Get one invitation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_invitation( WP_REST_Request $request ) {
		$result = $this->service->get_invitation( absint( $request->get_param( 'id' ) ) );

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
	 * Update one invitation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_invitation( WP_REST_Request $request ) {
		$params = $this->get_body_params( $request );
		$update = array();

		if ( array_key_exists( 'name', $params ) ) {
			$update['name'] = $params['name'];
		}
		if ( array_key_exists( 'custom_message', $params ) ) {
			$update['custom_message'] = $params['custom_message'];
		}
		if ( array_key_exists( 'expires_at', $params ) ) {
			$update['expires_at'] = $params['expires_at'];
		}
		if ( array_key_exists( 'product_ids', $params ) ) {
			$params['product_ids'] = $this->normalize_product_ids( $params['product_ids'] );

			if ( empty( $params['product_ids'] ) ) {
				return new WP_Error(
					'invitation_products_required',
					__( 'Select at least one WooCommerce product before saving this creator invitation.', 'ugcify' ),
					array( 'status' => 400 )
				);
			}

			$update['metadata'] = $this->build_invitation_metadata( $params );
		}

		$result = $this->service->update_invitation(
			absint( $request->get_param( 'id' ) ),
			$update
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Invitation updated successfully.', 'ugcify' ),
				'data'    => $result,
			)
		);
	}

	/**
	 * Revoke an invitation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function revoke_invitation( WP_REST_Request $request ) {
		$result = $this->service->revoke_invitation( absint( $request->get_param( 'id' ) ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Invitation revoked successfully.', 'ugcify' ),
				'data'    => $result,
			)
		);
	}

	/**
	 * Resend an invitation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function resend_invitation( WP_REST_Request $request ) {
		$params = $this->get_body_params( $request );
		$options = array(
			'send_email' => ! isset( $params['send_email'] ) || ! empty( $params['send_email'] ),
		);

		if ( array_key_exists( 'expires_at', $params ) ) {
			$options['expires_at'] = $params['expires_at'];
		}
		if ( array_key_exists( 'custom_message', $params ) ) {
			$options['custom_message'] = $params['custom_message'];
		}

		$result = $this->service->resend_invitation(
			absint( $request->get_param( 'id' ) ),
			$options
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Invitation resent successfully.', 'ugcify' ),
				'data'    => $result,
			)
		);
	}

	/**
	 * Extend an invitation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function extend_invitation( WP_REST_Request $request ) {
		$params = $this->get_body_params( $request );
		$result = $this->service->extend_invitation(
			absint( $request->get_param( 'id' ) ),
			array(
				'expires_at' => $params['expires_at'] ?? '',
				'days'       => $params['days'] ?? '',
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Invitation extended successfully.', 'ugcify' ),
				'data'    => $result,
			)
		);
	}

	/**
	 * Delete an invitation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_invitation( WP_REST_Request $request ) {
		$result = $this->service->delete_invitation( absint( $request->get_param( 'id' ) ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Invitation deleted successfully.', 'ugcify' ),
			)
		);
	}

	/**
	 * Get JSON or form body params.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string,mixed>
	 */
	private function get_body_params( WP_REST_Request $request ) {
		$params = $request->get_json_params();

		if ( ! is_array( $params ) || empty( $params ) ) {
			$params = $request->get_params();
		}

		return is_array( $params ) ? $params : array();
	}

	/**
	 * Build normalized invitation metadata from request params.
	 *
	 * @param array<string,mixed> $params Request params.
	 * @return array<string,mixed>
	 */
	private function build_invitation_metadata( array $params ): array {
		$metadata = array();

		if ( array_key_exists( 'metadata', $params ) && is_array( $params['metadata'] ) ) {
			$metadata = $params['metadata'];
		}

		$product_ids = $this->normalize_product_ids( $params['product_ids'] ?? ( $metadata['product_ids'] ?? array() ) );

		if ( ! empty( $product_ids ) ) {
			$metadata['product_ids'] = $product_ids;
		} else {
			unset( $metadata['product_ids'] );
		}

		return $metadata;
	}

	/**
	 * Normalize product IDs from request params.
	 *
	 * @param mixed $product_ids Raw product IDs.
	 * @return array<int,int>
	 */
	private function normalize_product_ids( $product_ids ): array {
		if ( is_string( $product_ids ) && '' !== trim( $product_ids ) ) {
			$product_ids = preg_split( '/[\s,]+/', trim( $product_ids ) );
		}

		if ( ! is_array( $product_ids ) ) {
			return array();
		}

		return array_values(
			array_unique(
				array_filter(
					array_map( 'absint', $product_ids )
				)
			)
		);
	}
}