<?php
/**
 * Influencer Settings REST API Controller.
 *
 * @package Ugcify\Admin\API
 */

namespace Ugcify\Admin\API;

use Ugcify\Influencer\Settings;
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
 * Class InfluencerSettingsAPI
 */
class InfluencerSettingsAPI extends WP_REST_Controller {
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
	protected $rest_base = 'influencer/settings';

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
	 * Get creator portal settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_settings( WP_REST_Request $request ) {
		unset( $request );

		Settings::ensure_default_option();

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => Settings::get(),
			)
		);
	}

	/**
	 * Update creator portal settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_settings( WP_REST_Request $request ) {
		$params = $request->get_json_params();

		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		if ( ! is_array( $params ) ) {
			return new WP_Error(
				'invalid_settings_payload',
				__( 'Invalid influencer settings payload.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		Settings::ensure_default_option();
		$current  = Settings::get();
		$settings = Settings::sanitize_settings( wp_parse_args( $params, $current ) );

		$updated = update_option( Settings::OPTION_KEY, $settings );

		if ( ! $updated && get_option( Settings::OPTION_KEY ) !== $settings ) {
			return new WP_Error(
				'update_failed',
				__( 'Failed to update creator portal settings.', 'ugcify' ),
				array( 'status' => 500 )
			);
		}

		if ( ! empty( $settings['enabled'] ) ) {
			$settings['portal_page_id'] = Settings::ensure_portal_page();
		}

		// Flush rewrite rules to ensure WooCommerce My Account endpoint is registered.
		// This is necessary when the portal is enabled/disabled or settings change.
		flush_rewrite_rules();

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Creator portal settings updated successfully.', 'ugcify' ),
				'data'    => $settings,
			)
		);
	}
}