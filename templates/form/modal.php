<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<!-- Review Form Modal -->
<div id="ugcify-review-modal" class="ugcify-review-modal-overlay" style="display: none;">
	<div class="ugcify-review-modal">
		<div class="ugcify-review-modal-content">
			<button class="ugcify-review-modal-close" type="button" aria-label="<?php esc_attr_e( 'Close', 'ugcify' ); ?>">
				<svg xmlns="http://www.w3.org/2000/svg" width="21" height="21" viewBox="0 0 21 21" fill="none">
					<path d="M16.8889 5.83511L14.4316 3.37778L10.1334 7.676L5.83514 3.37778L3.37781 5.83511L7.67603 10.1333L3.37781 14.4316L5.83514 16.8889L10.1334 12.5907L14.4316 16.8889L16.8889 14.4316L12.5907 10.1333L16.8889 5.83511Z" fill="#E56829"/>
				</svg>
			</button>

			<?php if ( isset( $settings['formType'] ) && $settings['formType'] === 'single-page' ) : ?>
				<div id="ugcify-single-page-form" class="ugcify-single-page-form">
					<?php include 'single-page-form.php'; ?>
				</div>
				<?php else : ?>
					<div id="ugcify-step-by-step-form" class="ugcify-step-by-step-form">
						<div class="ugcify-form-alert" id="ugcify-step-form-alert" style="display: none;" role="alert"></div>
						<?php include 'steps/step-rating.php'; ?>
						<?php include 'steps/step-upload.php'; ?>
						<?php include 'steps/step-user-info.php'; ?>
						<?php include 'steps/step-review-text.php'; ?>
						<?php include 'steps/step-thank-you.php'; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>
