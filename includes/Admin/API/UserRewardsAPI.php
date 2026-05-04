<?php
/**
 * User-facing Rewards REST API.
 *
 * Returns the current user's points balance, tier, badge, and recent ledger.
 *
 * @package Ugcify\Admin\API
 */

namespace Ugcify\Admin\API;

use WP_REST_Controller;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UserRewardsAPI extends WP_REST_Controller {

	/**
	 * @var string
	 */
	protected $namespace = 'ugcify/v1';

	/**
	 * @var string
	 */
	protected $rest_base = 'user/rewards';

	/**
	 * Register routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_rewards' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);
	}

	/**
	 * Only logged-in users may access their rewards.
	 *
	 * @return bool|WP_Error
	 */
	public function check_permission() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You must be logged in to view your rewards.', 'ugcify' ),
				array( 'status' => 401 )
			);
		}
		return true;
	}

	/**
	 * Return the current user's reward summary.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_rewards( $request ) {
		$user_id = get_current_user_id();

		require_once UGCIFY_PATH . 'includes/Database/PointsRepository.php';
		require_once UGCIFY_PATH . 'includes/Points/PointsManager.php';
		require_once UGCIFY_PATH . 'includes/Points/TierManager.php';
		require_once UGCIFY_PATH . 'includes/Integrations/WooCommerce/CheckoutRedemption.php';
		require_once UGCIFY_PATH . 'includes/Rewards/BadgeResolver.php';

		$manager = new \Ugcify\Points\PointsManager();
		$manager->recalculate_user_summary( $user_id );
		$summary = $manager->get_user_summary( $user_id );
		$summary = \Ugcify\Integrations\WooCommerce\CheckoutRedemption::apply_pending_redemption_to_summary( $summary, $user_id );

		$limit  = absint( $request->get_param( 'limit' ) ?: 10 );
		$offset = absint( $request->get_param( 'offset' ) ?: 0 );
		$ledger = $manager->get_user_transactions( $user_id, min( $limit, 50 ), $offset );

		// Resolve badge details from settings.
		$settings   = RewardSettingsAPI::get_reward_settings();
		$summary['current_tier'] = ! empty( $settings['tiers_enabled'] )
			? \Ugcify\Points\TierManager::calculate_tier( $user_id, $settings )
			: 'guest';
		$badge_info = \Ugcify\Rewards\BadgeResolver::resolve_display_badge( $user_id, $summary, $settings );
		$badge_slug = $summary['current_badge'];

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => array(
					'total_earned'      => $summary['total_earned'],
					'total_used'        => $summary['total_used'],
					'available_balance' => $summary['available_balance'],
					'tier'              => $summary['current_tier'],
					'badge'             => $badge_slug,
					'badge_info'        => $badge_info,
					'ledger'            => $ledger,
				),
			)
		);
	}
}
