<?php
/**
 * Automation API
 *
 * Handles REST API endpoints for MailMint automation management.
 *
 * @package Ugcify\Admin\API
 * @since 1.0.0
 */

namespace Ugcify\Admin\API;

use Ugcify\Integrations\MailMint\MailMint;
use WP_Error;
use WP_REST_Response;
use WP_REST_Server;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AutomationAPI
 *
 * Handles REST API endpoints for MailMint automation settings.
 */
class AutomationAPI {

	/**
	 * The namespace for the REST API.
	 *
	 * @var string
	 */
	protected $namespace = 'ugcify/v1';

	/**
	 * The base route for automation endpoints.
	 *
	 * @var string
	 */
	protected $base = 'automation';

	/**
	 * Checks if the user has the required permission to manage automations.
	 *
	 * @return bool True if the user can manage options, otherwise false.
	 */
	public function check_permission() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Registers the routes for the automation endpoints.
	 */
	public function register_routes() {
		// Get all automations / Create automation.
		register_rest_route(
			$this->namespace,
			'/' . $this->base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => $this->get_collection_params(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		// Get single automation / Update automation.
		register_rest_route(
			$this->namespace,
			'/' . $this->base . '/(?P<id>[\d]+)',
			array(
				'args' => array(
					'id' => array(
						'description' => __( 'Unique identifier for the automation.', 'ugcify' ),
						'type'        => 'integer',
					),
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		// Duplicate automation.
		register_rest_route(
			$this->namespace,
			'/' . $this->base . '/(?P<id>[\d]+)/duplicate',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'duplicate_item' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		// Bulk delete automations.
		register_rest_route(
			$this->namespace,
			'/' . $this->base . '/bulk/delete',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'bulk_delete' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		// Update automation status.
		register_rest_route(
			$this->namespace,
			'/' . $this->base . '/(?P<id>[\d]+)/status',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_status' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		// Check MailMint status.
		register_rest_route(
			$this->namespace,
			'/' . $this->base . '/status',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_mailmint_status' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		// Get available triggers.
		register_rest_route(
			$this->namespace,
			'/' . $this->base . '/triggers',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_triggers' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);
	}

	/**
	 * Get collection params for pagination.
	 *
	 * @return array
	 */
	public function get_collection_params() {
		return array(
			'page'     => array(
				'description'       => __( 'Current page of the collection.', 'ugcify' ),
				'type'              => 'integer',
				'default'           => 1,
				'sanitize_callback' => 'absint',
			),
			'per_page' => array(
				'description'       => __( 'Maximum number of items to return per page.', 'ugcify' ),
				'type'              => 'integer',
				'default'           => 10,
				'sanitize_callback' => 'absint',
			),
			'search'   => array(
				'description'       => __( 'Search term.', 'ugcify' ),
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'status'   => array(
				'description'       => __( 'Filter by status.', 'ugcify' ),
				'type'              => 'string',
				'default'           => 'all',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'orderby'  => array(
				'description'       => __( 'Sort by field.', 'ugcify' ),
				'type'              => 'string',
				'default'           => 'created_at',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'order'    => array(
				'description'       => __( 'Sort order.', 'ugcify' ),
				'type'              => 'string',
				'default'           => 'desc',
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}

	/**
	 * Get MailMint integration status.
	 *
	 * @return WP_REST_Response
	 */
	public function get_mailmint_status() {
		return new WP_REST_Response(
			array(
				'is_active'      => MailMint::is_active(),
				'plugin_name'    => 'Mail Mint',
				'install_url'    => admin_url( 'plugin-install.php?s=mail+mint&tab=search&type=term' ),
				'activate_url'   => MailMint::is_active() ? '' : admin_url( 'plugins.php' ),
			),
			200
		);
	}

	/**
	 * Get available triggers for automation.
	 *
	 * @return WP_REST_Response
	 */
	public function get_triggers() {
		$triggers = array(
			array(
				'key'         => 'ugcify_order_complete',
				'label'       => __( 'Order Complete', 'ugcify' ),
				'description' => __( 'Triggered when a WooCommerce order is marked as completed.', 'ugcify' ),
			),
			array(
				'key'         => 'ugcify_review_submit',
				'label'       => __( 'Review Submitted', 'ugcify' ),
				'description' => __( 'Triggered when a customer submits a new review.', 'ugcify' ),
			),
			array(
				'key'         => 'ugcify_review_approve',
				'label'       => __( 'Review Approved', 'ugcify' ),
				'description' => __( 'Triggered when a review is approved by an admin.', 'ugcify' ),
			),
			array(
				'key'         => 'ugcify_review_reject',
				'label'       => __( 'Review Rejected', 'ugcify' ),
				'description' => __( 'Triggered when a review is rejected by an admin.', 'ugcify' ),
			),
			array(
				'key'         => 'ugcify_review_reply',
				'label'       => __( 'Review Reply Sent', 'ugcify' ),
				'description' => __( 'Triggered when an admin sends a reply to a review.', 'ugcify' ),
			),
		);

		return new WP_REST_Response( $triggers, 200 );
	}

	/**
	 * Retrieves all automations.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ) {
		if ( ! MailMint::is_active() ) {
			return new WP_Error(
				'mailmint_not_active',
				__( 'Mail Mint is not active. Please install and activate the plugin.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$page     = $request->get_param( 'page' );
		$per_page = $request->get_param( 'per_page' );
		$offset   = ( $page - 1 ) * $per_page;
		$search   = $request->get_param( 'search' );
		$status   = $request->get_param( 'status' );
		$orderby  = $request->get_param( 'orderby' );
		$order    = strtoupper( $request->get_param( 'order' ) );

		// Handle orderby format from frontend.
		if ( 'date_created_desc' === $orderby ) {
			$orderby = 'created_at';
			$order   = 'DESC';
		} elseif ( 'date_created_asc' === $orderby ) {
			$orderby = 'created_at';
			$order   = 'ASC';
		} elseif ( 'name_asc' === $orderby ) {
			$orderby = 'name';
			$order   = 'ASC';
		} elseif ( 'name_desc' === $orderby ) {
			$orderby = 'name';
			$order   = 'DESC';
		}

		$data = MailMint::get_all( array(), $orderby, $order, $offset, $per_page, $search, $status );

		if ( null === $data ) {
			return new WP_Error(
				'fetch_failed',
				__( 'Failed to fetch automations.', 'ugcify' ),
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Get a single automation.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ) {
		if ( ! MailMint::is_active() ) {
			return new WP_Error(
				'mailmint_not_active',
				__( 'Mail Mint is not active.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$id   = $request->get_param( 'id' );
		$data = MailMint::get_single( $id );

		if ( ! $data ) {
			return new WP_Error(
				'not_found',
				__( 'Automation not found.', 'ugcify' ),
				array( 'status' => 404 )
			);
		}

		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Creates a new automation.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ) {
		if ( ! MailMint::is_active() ) {
			return new WP_Error(
				'mailmint_not_active',
				__( 'Mail Mint is not active.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$data          = $request->get_json_params();
		$automation_id = MailMint::create_or_update_automation( $data );

		if ( ! $automation_id ) {
			return new WP_Error(
				'create_failed',
				__( 'Failed to create automation.', 'ugcify' ),
				array( 'status' => 500 )
			);
		}

		$automation_data = MailMint::get_single( $automation_id );

		return new WP_REST_Response(
			array(
				'status'        => 'success',
				'automation_id' => $automation_id,
				'data'          => $automation_data,
			),
			201
		);
	}

	/**
	 * Updates an existing automation.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ) {
		if ( ! MailMint::is_active() ) {
			return new WP_Error(
				'mailmint_not_active',
				__( 'Mail Mint is not active.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$id   = $request->get_param( 'id' );
		$data = $request->get_json_params();

		// Ensure we're updating the correct automation.
		$data['id'] = $id;

		$automation_id = MailMint::create_or_update_automation( $data );

		if ( ! $automation_id ) {
			return new WP_Error(
				'update_failed',
				__( 'Failed to update automation.', 'ugcify' ),
				array( 'status' => 500 )
			);
		}

		$automation_data = MailMint::get_single( $automation_id );

		return new WP_REST_Response(
			array(
				'status'        => 'success',
				'automation_id' => $automation_id,
				'data'          => $automation_data,
			),
			200
		);
	}

	/**
	 * Deletes an automation.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ) {
		if ( ! MailMint::is_active() ) {
			return new WP_Error(
				'mailmint_not_active',
				__( 'Mail Mint is not active.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$id = $request->get_param( 'id' );
		MailMint::delete_automation( $id );

		return new WP_REST_Response(
			array(
				'status'  => 'success',
				'message' => __( 'Automation deleted successfully.', 'ugcify' ),
			),
			200
		);
	}

	/**
	 * Duplicates an automation.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function duplicate_item( $request ) {
		if ( ! MailMint::is_active() ) {
			return new WP_Error(
				'mailmint_not_active',
				__( 'Mail Mint is not active.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$id                = $request->get_param( 'id' );
		$new_automation_id = MailMint::duplicate_automation( $id );

		if ( ! $new_automation_id ) {
			return new WP_Error(
				'duplicate_failed',
				__( 'Failed to duplicate automation.', 'ugcify' ),
				array( 'status' => 500 )
			);
		}

		$automation_data = MailMint::get_single( $new_automation_id );

		return new WP_REST_Response(
			array(
				'status'        => 'success',
				'automation_id' => $new_automation_id,
				'data'          => $automation_data,
			),
			201
		);
	}

	/**
	 * Bulk delete automations.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function bulk_delete( $request ) {
		if ( ! MailMint::is_active() ) {
			return new WP_Error(
				'mailmint_not_active',
				__( 'Mail Mint is not active.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$ids = $request->get_param( 'ids' );

		if ( ! is_array( $ids ) || empty( $ids ) ) {
			return new WP_Error(
				'invalid_ids',
				__( 'Invalid automation IDs.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		foreach ( $ids as $id ) {
			MailMint::delete_automation( (int) $id );
		}

		return new WP_REST_Response(
			array(
				'status'  => 'success',
				'message' => __( 'Automations deleted successfully.', 'ugcify' ),
			),
			200
		);
	}

	/**
	 * Updates automation status.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_status( $request ) {
		if ( ! MailMint::is_active() ) {
			return new WP_Error(
				'mailmint_not_active',
				__( 'Mail Mint is not active.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$id     = $request->get_param( 'id' );
		$status = $request->get_param( 'status' );

		if ( empty( $status ) ) {
			return new WP_Error(
				'invalid_status',
				__( 'Invalid status.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		MailMint::update_automation_status( $id, $status );

		return new WP_REST_Response(
			array(
				'status'  => 'success',
				'message' => __( 'Automation status updated.', 'ugcify' ),
			),
			200
		);
	}
}
