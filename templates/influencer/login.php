<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>
<div class="ugcify-portal-card">
	<div class="ugcify-portal-empty-state is-inline">
		<p><?php echo esc_html( (string) ( $message ?? __( 'Sign in with your existing account to access the creator portal dashboard.', 'ugcify' ) ) ); ?></p>
		<div class="ugcify-portal-inline-actions">
			<a class="ugcify-portal-button is-primary" href="<?php echo esc_url( $login_url ?? wp_login_url( $portal_url ?? home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Sign In', 'ugcify' ); ?></a>
			<a class="ugcify-portal-button" href="<?php echo esc_url( $portal_url ?? home_url( '/' ) ); ?>"><?php esc_html_e( 'Return to portal page', 'ugcify' ); ?></a>
		</div>
	</div>
</div>