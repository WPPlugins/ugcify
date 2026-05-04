<?php
/**
 * Creator Portal REST API Controller.
 *
 * @package Ugcify\Admin\API
 */

namespace Ugcify\Admin\API;

use Ugcify\Database\UserRepository;
use Ugcify\Influencer\InfluencerManager;
use Ugcify\Influencer\InvitationService;
use Ugcify\Influencer\RightsManager;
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
 * Class PortalAPI
 */
class PortalAPI extends WP_REST_Controller {
	/**
	 * Namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'ugcify/v1';

	/**
	 * Invitation service.
	 *
	 * @var InvitationService
	 */
	private $invitation_service;

	/**
	 * Rights manager.
	 *
	 * @var RightsManager
	 */
	private $rights_manager;

	/**
	 * Creator manager.
	 *
	 * @var InfluencerManager
	 */
	private $influencer_manager;

	/**
	 * User repository.
	 *
	 * @var UserRepository
	 */
	private $user_repository;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->user_repository    = new UserRepository();
		$this->invitation_service = new InvitationService();
		$this->rights_manager     = new RightsManager( $this->user_repository );
		$this->influencer_manager = new InfluencerManager( $this->user_repository, $this->rights_manager, $this->invitation_service );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/portal/validate-token',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'validate_token' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/portal/register',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'register_creator' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/portal/dashboard',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_dashboard' ),
					'permission_callback' => array( $this, 'check_portal_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/portal/profile',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_profile' ),
					'permission_callback' => array( $this, 'check_portal_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_profile' ),
					'permission_callback' => array( $this, 'check_portal_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/portal/upload',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'upload_media' ),
					'permission_callback' => array( $this, 'check_submission_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/portal/submit',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'submit_uploads' ),
					'permission_callback' => array( $this, 'check_submission_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/portal/uploads',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_uploads' ),
					'permission_callback' => array( $this, 'check_submission_read_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/portal/uploads/(?P<review_id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_upload' ),
					'permission_callback' => array( $this, 'check_submission_read_permission' ),
					'args'                => array(
						'review_id' => array(
							'required'          => true,
							'validate_callback' => static function ( $param ) {
								return is_numeric( $param );
							},
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/portal/products/search',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'search_products' ),
					'permission_callback' => array( $this, 'check_submission_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/portal/mark-reviews-as-influencer',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'mark_reviews_as_influencer' ),
					'permission_callback' => array( $this, 'check_portal_permission' ),
				),
			)
		);
	}

	/**
	 * Check creator portal permission.
	 *
	 * @return bool|WP_Error
	 */
	public function check_portal_permission() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You must be logged in to access the creator portal.', 'ugcify' ),
				array( 'status' => 401 )
			);
		}

		$access = $this->influencer_manager->get_portal_access_state( get_current_user_id() );

		if ( in_array( $access['reason'], array( 'allowed', 'admin_preview', 'rights_required' ), true ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			$this->get_access_error_message( $access ),
			array( 'status' => $this->get_access_error_status( $access ) )
		);
	}

	/**
	 * Check read permission for creator submission history.
	 *
	 * @return bool|WP_Error
	 */
	public function check_submission_read_permission() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You must be logged in to access creator submissions.', 'ugcify' ),
				array( 'status' => 401 )
			);
		}

		return $this->influencer_manager->check_submission_read_permission( get_current_user_id() );
	}

	/**
	 * Check write permission for creator uploads and submissions.
	 *
	 * @return bool|WP_Error
	 */
	public function check_submission_permission() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You must be logged in to submit creator content.', 'ugcify' ),
				array( 'status' => 401 )
			);
		}

		return $this->influencer_manager->check_submission_permission( get_current_user_id() );
	}

	/**
	 * Validate a public invitation token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function validate_token( WP_REST_Request $request ) {
		$token      = sanitize_text_field( (string) $request->get_param( 'token' ) );
		$invitation = $this->invitation_service->validate_token( $token );

		if ( is_wp_error( $invitation ) ) {
			return $invitation;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => array(
					'invitation'    => array(
						'id'             => (int) $invitation['id'],
						'email'          => $invitation['email'],
						'name'           => $invitation['name'],
						'custom_message' => $invitation['custom_message'],
						'expires_at'     => $invitation['expires_at'],
						'portal_url'     => $invitation['portal_url'],
						'product_ids'    => isset( $invitation['product_ids'] ) && is_array( $invitation['product_ids'] ) ? array_map( 'absint', $invitation['product_ids'] ) : array(),
						'products'       => isset( $invitation['products'] ) && is_array( $invitation['products'] ) ? array_values( $invitation['products'] ) : array(),
						'has_product_scope' => ! empty( $invitation['has_product_scope'] ),
					),
					'existing_user'  => $this->influencer_manager->email_has_registered_user( $invitation['email'] ),
					'requires_matching_user_session' => ! empty( $invitation['user_id'] ) || $this->influencer_manager->email_has_registered_user( $invitation['email'] ),
					'rights'         => array(
						'current_version' => $this->rights_manager->get_current_version(),
						'current_text'    => $this->rights_manager->get_current_text(),
					),
				),
			)
		);
	}

	/**
	 * Complete creator onboarding from an invitation token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function register_creator( WP_REST_Request $request ) {
		$params = $this->get_body_params( $request );
		$token  = sanitize_text_field( (string) ( $params['token'] ?? $request->get_param( 'token' ) ) );

		$result = $this->influencer_manager->register_from_invitation( $token, $params, $this->get_request_context( $request, $params ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Creator onboarding completed successfully.', 'ugcify' ),
				'data'    => $result,
			),
			201
		);
	}

	/**
	 * Get portal dashboard bootstrap data.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_dashboard( WP_REST_Request $request ) {
		unset( $request );

		$user_id = get_current_user_id();
		$access  = $this->influencer_manager->get_portal_access_state( $user_id );
		$uploads = array();

		if ( ! is_wp_error( $this->influencer_manager->check_submission_read_permission( $user_id ) ) ) {
			$uploads = $this->influencer_manager->get_creator_upload_status_summary( $user_id );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => array(
					'access'  => $access,
					'creator' => $this->influencer_manager->get_creator_context( $user_id ),
					'uploads' => $uploads,
				),
			)
		);
	}

	/**
	 * Get the current creator profile.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_profile( WP_REST_Request $request ) {
		unset( $request );

		$user_id = get_current_user_id();
		$access  = $this->influencer_manager->get_portal_access_state( $user_id );

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => array(
					'access'  => $access,
					'creator' => $this->influencer_manager->get_creator_context( $user_id ),
				),
			)
		);
	}

	/**
	 * Update the current creator profile.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_profile( WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		$access  = $this->influencer_manager->get_portal_access_state( $user_id );

		if ( ! empty( $access['is_admin_preview'] ) && ! $this->user_repository->is_creator( $user_id ) ) {
			return new WP_Error(
				'admin_preview_read_only',
				__( 'Admin preview mode is read only for portal profile updates.', 'ugcify' ),
				array( 'status' => 403 )
			);
		}

		$params = $this->get_body_params( $request );
		$result = $this->influencer_manager->update_portal_profile( $user_id, $params, $this->get_request_context( $request, $params ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Creator profile updated successfully.', 'ugcify' ),
				'data'    => $result,
			)
		);
	}

	/**
	 * Upload creator media for later submission.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function upload_media( WP_REST_Request $request ) {
		$result = $this->influencer_manager->upload_portal_media( get_current_user_id(), $request->get_file_params() );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Media uploaded successfully.', 'ugcify' ),
				'data'    => $result,
			),
			201
		);
	}

	/**
	 * Submit uploaded creator media into review records.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function submit_uploads( WP_REST_Request $request ) {
		$result = $this->influencer_manager->submit_portal_uploads( get_current_user_id(), $this->get_body_params( $request ) );

		if ( is_wp_error( $result ) ) {
			if ( 'creator_submission_failed' === $result->get_error_code() ) {
				return new WP_REST_Response(
					array(
						'success' => false,
						'message' => $result->get_error_message(),
						'data'    => is_array( $result->get_error_data() ) ? $result->get_error_data() : array(),
					),
					400
				);
			}

			return $result;
		}

		$message = empty( $result['failed'] )
			? __( 'Creator content submitted successfully.', 'ugcify' )
			: __( 'Creator content submitted with some skipped items.', 'ugcify' );

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => $message,
				'data'    => $result,
			),
			201
		);
	}

	/**
	 * Get the current creator's submissions.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_uploads( WP_REST_Request $request ) {
		$filters = array(
			'page'     => absint( $request->get_param( 'page' ) ?: 1 ),
			'per_page' => absint( $request->get_param( 'per_page' ) ?: 20 ),
			'status'   => sanitize_key( (string) $request->get_param( 'status' ) ),
			'order_by' => sanitize_key( (string) ( $request->get_param( 'order_by' ) ?: 'created_at' ) ),
			'order'    => strtoupper( sanitize_text_field( (string) ( $request->get_param( 'order' ) ?: 'DESC' ) ) ),
		);

		if ( '' === $filters['status'] ) {
			unset( $filters['status'] );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $this->influencer_manager->get_creator_uploads( get_current_user_id(), $filters ),
			)
		);
	}

	/**
	 * Get a single creator submission.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_upload( WP_REST_Request $request ) {
		$review_id = absint( $request->get_param( 'review_id' ) );
		$result    = $this->influencer_manager->get_creator_upload( get_current_user_id(), $review_id );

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
	 * Search products for creator upload tagging.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function search_products( WP_REST_Request $request ) {
		$query  = sanitize_text_field( (string) $request->get_param( 'q' ) );
		$limit  = max( 1, min( 20, (int) ( $request->get_param( 'limit' ) ?: 10 ) ) );
		$result = $this->influencer_manager->search_products( $query, $limit );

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
	 * Get parsed request body params.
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
	 * Build a normalized request context.
	 *
	 * @param WP_REST_Request     $request Request.
	 * @param array<string,mixed> $params  Parsed params.
	 * @return array<string,mixed>
	 */
	private function get_request_context( WP_REST_Request $request, array $params = array() ) {
		$forwarded_for = (string) $request->get_header( 'x-forwarded-for' );
		$forwarded_ips = $forwarded_for ? explode( ',', $forwarded_for ) : array();
		$ip            = ! empty( $forwarded_ips ) ? trim( (string) $forwarded_ips[0] ) : ( $_SERVER['REMOTE_ADDR'] ?? '' );

		return array(
			'ip'              => sanitize_text_field( (string) $ip ),
			'remember'        => ! isset( $params['remember'] ) || ! empty( $params['remember'] ),
			'avatar_file_key' => 'avatar_file',
		);
	}

	/**
	 * Map access reasons to user-facing error messages.
	 *
	 * @param array<string,mixed> $access Access state.
	 * @return string
	 */
	private function get_access_error_message( array $access ) {
		switch ( $access['reason'] ?? '' ) {
			case 'disabled':
				return __( 'The creator portal is currently disabled.', 'ugcify' );
			case 'not_creator':
				return __( 'Your account does not have creator portal access.', 'ugcify' );
			case 'suspended':
				return __( 'Your creator account is currently suspended.', 'ugcify' );
			case 'deactivated':
				return __( 'Your creator account has been deactivated.', 'ugcify' );
			case 'capability_denied':
				return __( 'Your account is missing the required creator permissions.', 'ugcify' );
			default:
				return __( 'You are not allowed to access the creator portal.', 'ugcify' );
		}
	}

	/**
	 * Map access reasons to REST status codes.
	 *
	 * @param array<string,mixed> $access Access state.
	 * @return int
	 */
	private function get_access_error_status( array $access ) {
		if ( in_array( $access['reason'] ?? '', array( 'disabled', 'not_creator', 'capability_denied', 'deactivated' ), true ) ) {
			return 403;
		}

		if ( 'suspended' === ( $access['reason'] ?? '' ) ) {
			return 423;
		}

		return 403;
	}

	/**
	 * Mark existing reviews as influencer submissions.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function mark_reviews_as_influencer( WP_REST_Request $request ) {
		global $wpdb;
		
		$user_id = get_current_user_id();
		
		if ( ! $user_id ) {
			return new WP_Error(
				'not_logged_in',
				__( 'You must be logged in.', 'ugcify' ),
				array( 'status' => 401 )
			);
		}
		
		// Check if user is a creator.
		$user_repository = new \Ugcify\Database\UserRepository();
		if ( ! $user_repository->is_creator( $user_id ) ) {
			return new WP_Error(
				'not_creator',
				__( 'Only creators can mark reviews as influencer submissions.', 'ugcify' ),
				array( 'status' => 403 )
			);
		}
		
		// Get all reviews by this user that don't have the contributor type meta.
		$reviews_table = $wpdb->prefix . 'ugcify_reviews';
		$meta_table = $wpdb->prefix . 'ugcify_review_meta';
		
		$reviews_to_mark = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.id FROM {$reviews_table} AS r 
				LEFT JOIN {$meta_table} AS rm ON r.id = rm.review_id AND rm.meta_key = '_ugcify_contributor_type'
				WHERE r.user_id = %d AND rm.review_id IS NULL",
				$user_id
			)
		);
		
		if ( empty( $reviews_to_mark ) ) {
			return rest_ensure_response(
				array(
					'success' => true,
					'message' => __( 'No reviews to mark. All your reviews are already marked as influencer submissions.', 'ugcify' ),
					'count'   => 0,
				)
			);
		}
		
		// Mark each review as influencer submission.
		$marked_count = 0;
		foreach ( $reviews_to_mark as $review ) {
			$inserted = $wpdb->insert(
				$meta_table,
				array(
					'review_id'  => $review->id,
					'meta_key'   => '_ugcify_contributor_type',
					'meta_value' => 'influencer',
				)
			);
			
			if ( $inserted ) {
				$marked_count++;
			}
		}
		
		return rest_ensure_response(
			array(
				'success' => true,
				'message' => sprintf(
					/* translators: %d: number of reviews marked */
					_n(
						'Successfully marked %d review as influencer submission!',
						'Successfully marked %d reviews as influencer submissions!',
						$marked_count,
						'ugcify'
					),
					$marked_count
				),
				'count'   => $marked_count,
			)
		);
	}
}