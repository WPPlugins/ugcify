<?php
/**
 * Admin Menu handler.
 *
 * @package Ugcify
 */

namespace Ugcify\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin Menu class.
 */
class Menu {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_menu_scripts' ) );
	}

	/**
	 * Register admin menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		// Main menu page.
		add_menu_page(
			__( 'UGCify', 'ugcify' ),
			__( 'UGCify', 'ugcify' ),
			'manage_options',
			'ugcify',
			array( $this, 'render_admin_page' ),
			$this->get_menu_icon(),
			30
		);

		// Dashboard submenu
		add_submenu_page(
			'ugcify',
			__( 'Dashboard', 'ugcify' ),
			__( 'Dashboard', 'ugcify' ),
			'manage_options',
			'ugcify',
			array( $this, 'render_admin_page' )
		);

		// Contents submenu
		add_submenu_page(
			'ugcify',
			__( 'Review Queue', 'ugcify' ),
			__( 'Review Queue', 'ugcify' ),
			'manage_options',
			'ugcify#/contents',
			array( $this, 'render_admin_page' )
		);

		// Influencer portal submenu - always visible; interaction gating handled in React.
		add_submenu_page(
			'ugcify',
			__( 'Influencer Portal', 'ugcify' ),
			__( 'Influencer Portal', 'ugcify' ),
			'manage_options',
			'ugcify#/influencer-portal/creators',
			array( $this, 'render_admin_page' )
		);

		// Block Studio submenu
		add_submenu_page(
			'ugcify',
			__( 'Block Studio', 'ugcify' ),
			__( 'Block Studio', 'ugcify' ),
			'manage_options',
			'ugcify#/settings/review-templates',
			array( $this, 'render_admin_page' )
		);

		// UGC Form submenu
		add_submenu_page(
			'ugcify',
			__( 'UGC Form', 'ugcify' ),
			__( 'UGC Form', 'ugcify' ),
			'manage_options',
			'ugcify#/settings/review-form',
			array( $this, 'render_admin_page' )
		);

		// Email submenu
		add_submenu_page(
			'ugcify',
			__( 'Emails', 'ugcify' ),
			__( 'Emails', 'ugcify' ),
			'manage_options',
			'ugcify#/settings/email',
			array( $this, 'render_admin_page' )
		);

		// Import & Curations submenu
		add_submenu_page(
			'ugcify',
			__( 'Import & Curations', 'ugcify' ),
			__( 'Import & Curations', 'ugcify' ),
			'manage_options',
			'ugcify#/settings/social',
			array( $this, 'render_admin_page' )
		);

		// A/B Testing submenu
		add_submenu_page(
			'ugcify',
			__( 'A/B Testing', 'ugcify' ),
			__( 'A/B Testing', 'ugcify' ),
			'manage_options',
			'ugcify#/settings/ab-testing',
			array( $this, 'render_admin_page' )
		);

		// Automation submenu
		add_submenu_page(
			'ugcify',
			__( 'Automation', 'ugcify' ),
			__( 'Automation', 'ugcify' ),
			'manage_options',
			'ugcify#/settings/automation',
			array( $this, 'render_admin_page' )
		);

		// Rewards submenu
		add_submenu_page(
			'ugcify',
			__( 'Rewards', 'ugcify' ),
			__( 'Rewards', 'ugcify' ),
			'manage_options',
			'ugcify#/settings/rewards',
			array( $this, 'render_admin_page' )
		);

		// Settings submenu
		add_submenu_page(
			'ugcify',
			__( 'Settings', 'ugcify' ),
			__( 'Settings', 'ugcify' ),
			'manage_options',
			'ugcify#/settings/spam-management',
			array( $this, 'render_admin_page' )
		);

		add_submenu_page(
			'ugcify',
			__( 'Help & Feedback', 'ugcify' ),
			'<span class="ugcify-open-new-tab">' . __( 'Help & Feedback', 'ugcify' ) . '</span>',
			'manage_options',
			'https://rextheme.com/contact-us/',
			null
		);

		// License submenu — available in both free and pro builds
		// (Free users need this to activate license and trigger upgrade to pro)
		if ( file_exists( __DIR__ . '/../License/Licensing.php' ) ) {
			add_submenu_page(
				'ugcify',
				__( 'License', 'ugcify' ),
				__( 'License', 'ugcify' ),
				'manage_options',
				'ugcify#/license',
				'__return_true'
			);
		}
	}

	public function enqueue_menu_scripts(): void {
		wp_add_inline_script( 'jquery', "jQuery(document).ready(function($){ $('.ugcify-open-new-tab').parent().attr('target','_blank'); });" );
	}

	/**
	 * Render admin page.
	 * All menu items render the same page - React handles the routing.
	 *
	 * @return void
	 */
	public function render_admin_page() {
		echo '<div id="ugcify-root"></div>';
	}

		/**
	 * Gets the SVG icon for menu
	 *
	 * @desc Gets the SVG icon for menu
	 * @return string
	 * @since 1.0.0
	 */
	private function get_menu_icon() {
		return 'data:image/svg+xml;base64,' . base64_encode(        //phpcs:ignore
			'<svg xmlns="http://www.w3.org/2000/svg" width="23" height="21" viewBox="0 0 23 21" fill="none">
				<path d="M1.07295 12.2099C8.95601 22.4512 17.5149 17.134 21.1389 12.1995C21.2266 12.0801 21.4162 12.1791 21.3662 12.3185C17.6419 22.7131 4.55123 22.7319 0.85093 12.3194C0.80255 12.1833 0.984822 12.0954 1.07295 12.2099Z" fill="white"/>
				<path d="M3.40491 14.8702C7.60268 19.4757 14.5649 19.4756 18.7821 14.8863L19.3477 18.1721C19.523 19.1907 18.7418 20.1218 17.7082 20.1218H4.43626C3.39451 20.1218 2.61064 19.1769 2.79958 18.1524L3.40491 14.8702ZM18.6063 13.8649C14.8159 17.2961 8.71454 18.8711 3.60277 13.7967L5.32159 4.47778H16.9905L18.6063 13.8649ZM11.5152 8.35761C11.2472 7.81443 10.8071 7.81443 10.5363 8.35761L10.0399 9.35878C9.97223 9.49813 9.7917 9.63183 9.64221 9.65744L8.74235 9.80808C8.16692 9.90478 8.03436 10.3258 8.44619 10.741L9.1457 11.4463C9.26416 11.5657 9.32912 11.7961 9.29246 11.9611L9.0921 12.8343C8.93417 13.5225 9.30093 13.7926 9.90455 13.4314L10.7479 12.928C10.9031 12.8371 11.1541 12.837 11.3064 12.928L12.1498 13.4314C12.7563 13.7926 13.1201 13.5253 12.9622 12.8343L12.7619 11.9611C12.7253 11.7961 12.7901 11.5657 12.9086 11.4463L13.6082 10.741C14.0228 10.3258 13.8873 9.90478 13.3119 9.80808L12.4122 9.65744C12.2599 9.63184 12.0793 9.49814 12.0116 9.35878L11.5152 8.35761Z" fill="white"/>
				<path d="M2.15261 12.2269C1.66106 12.0987 0.575385 12.1885 0.16505 13.5733C-0.476157 12.6757 0.870246 11.0087 2.15261 12.2269Z" fill="white"/>
				<path d="M21.7838 13.5741C21.7247 13.0696 21.2466 12.0907 19.8073 12.2116C20.4105 11.2881 22.4528 11.9368 21.7838 13.5741Z" fill="white"/>
				<path d="M14.1052 3.52632C14.1052 2.59108 13.781 1.69415 13.2038 1.03283C12.6267 0.371522 11.8439 7.06085e-08 11.0277 0C10.2115 -7.06084e-08 9.42872 0.371522 8.85158 1.03283C8.27443 1.69415 7.9502 2.59108 7.9502 3.52632H8.8385C8.8385 2.86103 9.06915 2.22299 9.47971 1.75257C9.89026 1.28214 10.4471 1.01785 11.0277 1.01785C11.6083 1.01785 12.1652 1.28214 12.5757 1.75257C12.9863 2.22299 13.2169 2.86103 13.2169 3.52632H14.1052Z" fill="white"/>
			</svg>'
		);
	}
}
