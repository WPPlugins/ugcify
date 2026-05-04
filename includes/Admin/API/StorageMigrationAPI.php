<?php
/**
 * Storage Migration REST API Controller.
 *
 * @package Ugcify\Admin\API
 */

namespace Ugcify\Admin\API;

use Ugcify\Storage\S3MigrationService;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class StorageMigrationAPI
 */
class StorageMigrationAPI extends WP_REST_Controller {

	/** @var string */
	protected $namespace = 'ugcify/v1';

	/** @var string */
	protected $rest_base = 'storage-migration';

	/** @var S3MigrationService */
	private $service;

	/**
	 * Constructor.
	 */
	public function __construct() {
		require_once UGCIFY_PATH . 'includes/Storage/S3MigrationService.php';
		$this->service = new S3MigrationService();
	}

	/**
	 * Register all routes.
	 */
	public function register_routes() {
		register_rest_route( $this->namespace, '/' . $this->rest_base . '/stats', array(
			array( 'methods' => WP_REST_Server::READABLE, 'callback' => array( $this, 'stats' ), 'permission_callback' => array( $this, 'check_permission' ) ),
		) );

		register_rest_route( $this->namespace, '/' . $this->rest_base . '/start', array(
			array( 'methods' => WP_REST_Server::CREATABLE, 'callback' => array( $this, 'start' ), 'permission_callback' => array( $this, 'check_permission' ) ),
		) );

		register_rest_route( $this->namespace, '/' . $this->rest_base . '/process', array(
			array( 'methods' => WP_REST_Server::CREATABLE, 'callback' => array( $this, 'process' ), 'permission_callback' => array( $this, 'check_permission' ) ),
		) );

		register_rest_route( $this->namespace, '/' . $this->rest_base . '/status/(?P<job_id>[\d]+)', array(
			array( 'methods' => WP_REST_Server::READABLE, 'callback' => array( $this, 'status' ), 'permission_callback' => array( $this, 'check_permission' ) ),
		) );

		register_rest_route( $this->namespace, '/' . $this->rest_base . '/cancel', array(
			array( 'methods' => WP_REST_Server::CREATABLE, 'callback' => array( $this, 'cancel' ), 'permission_callback' => array( $this, 'check_permission' ) ),
		) );

		register_rest_route( $this->namespace, '/' . $this->rest_base . '/retry-failed', array(
			array( 'methods' => WP_REST_Server::CREATABLE, 'callback' => array( $this, 'retry_failed' ), 'permission_callback' => array( $this, 'check_permission' ) ),
		) );

		register_rest_route( $this->namespace, '/' . $this->rest_base . '/history', array(
			array( 'methods' => WP_REST_Server::READABLE, 'callback' => array( $this, 'history' ), 'permission_callback' => array( $this, 'check_permission' ) ),
		) );
	}

	/**
	 * Permission callback — admin only.
	 *
	 * @return bool|WP_Error
	 */
	public function check_permission() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You are not allowed to access this resource.', 'ugcify' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/** GET /stats */
	public function stats( WP_REST_Request $request ) {
		$result = $this->service->get_stats();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	/** POST /start */
	public function start( WP_REST_Request $request ) {
		$params = $request->get_json_params() ?? array();
		$result = $this->service->start_job( array(
			'remove_local'   => ! empty( $params['remove_local'] ),
			'update_db_urls' => true,
			'batch_size'     => isset( $params['batch_size'] ) ? (int) $params['batch_size'] : 20,
		) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	/** POST /process */
	public function process( WP_REST_Request $request ) {
		$params = $request->get_json_params() ?? array();
		$job_id = (int) ( $params['job_id'] ?? 0 );
		if ( $job_id <= 0 ) {
			return new WP_Error( 'invalid_job_id', __( 'Invalid job ID.', 'ugcify' ), array( 'status' => 400 ) );
		}
		$result = $this->service->process_batch( $job_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	/** GET /status/{job_id} */
	public function status( WP_REST_Request $request ) {
		$job_id = (int) $request->get_param( 'job_id' );
		if ( $job_id <= 0 ) {
			return new WP_Error( 'invalid_job_id', __( 'Invalid job ID.', 'ugcify' ), array( 'status' => 400 ) );
		}
		$result = $this->service->get_snapshot( $job_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	/** POST /cancel */
	public function cancel( WP_REST_Request $request ) {
		$params = $request->get_json_params() ?? array();
		$job_id = (int) ( $params['job_id'] ?? 0 );
		if ( $job_id <= 0 ) {
			return new WP_Error( 'invalid_job_id', __( 'Invalid job ID.', 'ugcify' ), array( 'status' => 400 ) );
		}
		$result = $this->service->cancel_job( $job_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	/** POST /retry-failed */
	public function retry_failed( WP_REST_Request $request ) {
		$params = $request->get_json_params() ?? array();
		$job_id = (int) ( $params['job_id'] ?? 0 );
		if ( $job_id <= 0 ) {
			return new WP_Error( 'invalid_job_id', __( 'Invalid job ID.', 'ugcify' ), array( 'status' => 400 ) );
		}
		$result = $this->service->retry_failed( $job_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	/** GET /history */
	public function history( WP_REST_Request $request ) {
		$limit  = (int) ( $request->get_param( 'limit' ) ?? 10 );
		$result = $this->service->get_history( max( 1, min( 50, $limit ) ) );
		return rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}
}
