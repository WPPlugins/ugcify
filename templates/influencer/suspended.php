<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>
<div class="ugcify-portal-card">
	<div class="ugcify-portal-empty-state is-inline">
		<p><?php echo esc_html( (string) ( $message ?? __( 'Your creator profile is currently suspended. Please contact the site administrator for help.', 'ugcify' ) ) ); ?></p>
		<?php if ( ! empty( $portal_url ) ) : ?>
			<div class="ugcify-portal-inline-actions">
				<a class="ugcify-portal-button" href="<?php echo esc_url( $portal_url ); ?>"><?php esc_html_e( 'Refresh portal status', 'ugcify' ); ?></a>
			</div>
		<?php endif; ?>
	</div>
</div>