<?php
/**
 * Influencer Creators REST API Controller.
 *
 * @package Ugcify\Admin\API
 */

namespace Ugcify\Admin\API;

use Ugcify\Database\UserRepository;
use Ugcify\Influencer\InfluencerManager;
use Ugcify\Influencer\InvitationService;
use Ugcify\Influencer\RightsManager;
use Ugcify\License\LicenseHelper;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Server;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class InfluencerCreatorsAPI
 */
class InfluencerCreatorsAPI extends WP_REST_Controller {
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
	protected $rest_base = 'influencer/creators';

	/**
	 * Creator repository.
	 *
	 * @var UserRepository
	 */
	private $user_repository;

	/**
	 * Invitation service.
	 *
	 * @var InvitationService
	 */
	private $invitation_service;

	/**
	 * Creator manager.
	 *
	 * @var InfluencerManager
	 */
	private $influencer_manager;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->user_repository    = new UserRepository();
		$this->invitation_service = new InvitationService();
		$this->influencer_manager = new InfluencerManager(
			$this->user_repository,
			new RightsManager( $this->user_repository ),
			$this->invitation_service
		);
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
					'callback'            => array( $this, 'list_creators' ),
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
					'callback'            => array( $this, 'get_creator' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_creator' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/uploads',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_creator_uploads' ),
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
	 * List creators.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_creators( WP_REST_Request $request ) {
		$page     = max( 1, absint( $request->get_param( 'page' ) ?: 1 ) );
		$per_page = min( 100, max( 1, absint( $request->get_param( 'per_page' ) ?: 20 ) ) );
		$filters  = array(
			'search' => sanitize_text_field( (string) $request->get_param( 'search' ) ),
			'status' => $request->get_param( 'status' ),
			'limit'  => $per_page,
			'offset' => ( $page - 1 ) * $per_page,
			'order'  => sanitize_text_field( (string) $request->get_param( 'order' ) ) ?: 'DESC',
		);

		$items = $this->user_repository->query_creators( $filters );
		$total = $this->user_repository->count_creators( $filters );

		$items = array_map(
			function ( $creator ) {
				$user_id = isset( $creator['user_id'] ) ? absint( $creator['user_id'] ) : 0;
				$summary = $user_id > 0 ? $this->influencer_manager->get_creator_upload_status_summary( $user_id ) : array();

				$creator['upload_summary']   = $summary;
				$creator['total_uploads']    = absint( $summary['total'] ?? 0 );
				$creator['approved_uploads'] = absint( $summary['approved'] ?? 0 );
				$creator['pending_uploads']  = absint( $summary['pending'] ?? 0 );
				$creator['rejected_uploads'] = absint( $summary['rejected'] ?? 0 );

				return $creator;
			},
			$items
		);

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => array(
					'items'      => $items,
					'pagination' => array(
						'page'        => $page,
						'per_page'    => $per_page,
						'total'       => $total,
						'total_pages' => (int) ceil( $total / $per_page ),
					),
					'filters'    => array(
						'search' => $filters['search'],
						'status' => $filters['status'],
					),
				),
			)
		);
	}

	/**
	 * Get a creator detail payload.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_creator( WP_REST_Request $request ) {
		$data = $this->build_creator_payload( absint( $request->get_param( 'id' ) ) );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $data,
			)
		);
	}

	/**
	 * Update editable creator fields.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_creator( WP_REST_Request $request ) {
		$user_id = absint( $request->get_param( 'id' ) );
		$creator = $this->user_repository->get_creator( $user_id );

		if ( ! $creator ) {
			return new WP_Error(
				'creator_not_found',
				__( 'Creator not found.', 'ugcify' ),
				array( 'status' => 404 )
			);
		}

		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		if ( ! is_array( $params ) ) {
			$params = array();
		}

		$updated = false;

		if ( array_key_exists( 'status', $params ) ) {
			$next_status = sanitize_key( (string) $params['status'] );
			if ( '' !== $next_status && $next_status !== ( $creator['status'] ?? '' ) ) {
				$this->user_repository->update_creator_status( $user_id, $next_status );
				$updated = true;
			}
		}

		if ( ! empty( $params['profile'] ) && is_array( $params['profile'] ) ) {
			$this->user_repository->update_creator_profile( $user_id, $params['profile'] );
			$updated = true;
		}

		if ( ! $updated ) {
			return new WP_Error(
				'invalid_creator_update',
				__( 'No editable creator fields were provided.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$data = $this->build_creator_payload( $user_id );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Creator updated successfully.', 'ugcify' ),
				'data'    => $data,
			)
		);
	}

	/**
	 * Get creator uploads for admin detail views.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_creator_uploads( WP_REST_Request $request ) {
		$user_id = absint( $request->get_param( 'id' ) );

		if ( ! $this->user_repository->get_creator( $user_id ) ) {
			return new WP_Error(
				'creator_not_found',
				__( 'Creator not found.', 'ugcify' ),
				array( 'status' => 404 )
			);
		}

		$data = $this->influencer_manager->get_creator_uploads(
			$user_id,
			array(
				'page'     => max( 1, absint( $request->get_param( 'page' ) ?: 1 ) ),
				'per_page' => min( 100, max( 1, absint( $request->get_param( 'per_page' ) ?: 12 ) ) ),
				'status'   => sanitize_key( (string) $request->get_param( 'status' ) ),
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
	 * Build the admin creator payload.
	 *
	 * @param int $user_id Creator user ID.
	 * @return array<string,mixed>|WP_Error
	 */
	private function build_creator_payload( int $user_id ) {
		$creator = $this->user_repository->get_creator( $user_id );

		if ( ! $creator ) {
			return new WP_Error(
				'creator_not_found',
				__( 'Creator not found.', 'ugcify' ),
				array( 'status' => 404 )
			);
		}

		$invitation    = null;
		$invitation_id = absint( $creator['invitation_id'] ?? 0 );

		if ( $invitation_id > 0 ) {
			$invitation = $this->invitation_service->get_invitation( $invitation_id );
			if ( is_wp_error( $invitation ) ) {
				$invitation = null;
			}
		}

		return array(
			'creator'        => $creator,
			'context'        => $this->influencer_manager->get_creator_context( $user_id ),
			'upload_summary' => $this->influencer_manager->get_creator_upload_status_summary( $user_id ),
			'invitation'     => $invitation,
		);
	}
}