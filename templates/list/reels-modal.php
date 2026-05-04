<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
/**
 * Reels Modal Template
 *
 * TikTok/Instagram Reels-style fullscreen modal.
 * Shown when a story bubble or community review card is clicked.
 * Content is injected dynamically via JavaScript.
 *
 * @package Ugcify
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$template_settings            = isset( $template_settings ) && is_array( $template_settings ) ? $template_settings : array();
$ugcify_lazy_load_enabled       = ! empty( $template_settings['lazyLoadImages'] );
$ugcify_autoplay_video_enabled  = ! empty( $template_settings['autoplayVideo'] );
$ugcify_lightbox_enabled        = ! isset( $template_settings['enableLightbox'] ) || false !== $template_settings['enableLightbox'];
$ugcify_direct_add_to_cart_enabled = ! isset( $template_settings['directAddToCart'] ) || false !== $template_settings['directAddToCart'];
$ugcify_slide_in_after_seconds     = isset( $template_settings['slideInAfterSeconds'] ) ? max( 0, intval( $template_settings['slideInAfterSeconds'] ) ) : 3;

$instance_id = isset( $instance_id ) ? (string) $instance_id : wp_unique_id( 'ugcify-reviews-' );
?>
<div
	id="<?php echo esc_attr( 'ugcify-reels-modal-' . $instance_id ); ?>"
	class="ugcify-reels-modal-overlay"
	data-ugcify-instance="<?php echo esc_attr( $instance_id ); ?>"
	data-lazy-load="<?php echo $ugcify_lazy_load_enabled ? '1' : '0'; ?>"
	data-autoplay-video="<?php echo $ugcify_autoplay_video_enabled ? '1' : '0'; ?>"
	data-lightbox="<?php echo $ugcify_lightbox_enabled ? '1' : '0'; ?>"
	data-direct-add-to-cart="<?php echo $ugcify_direct_add_to_cart_enabled ? '1' : '0'; ?>"
	data-slide-in-after="<?php echo esc_attr( $ugcify_slide_in_after_seconds ); ?>"
	style="display:none;"
	role="dialog"
	aria-modal="true"
	aria-label="<?php esc_attr_e( 'Review reel', 'ugcify' ); ?>"
	aria-hidden="true"
>
	<div class="ugcify-reels-modal-backdrop" aria-hidden="true"></div>

	<!-- Previous reel button -->
	<button
		class="ugcify-reels-nav ugcify-reels-nav-prev"
		type="button"
		aria-label="<?php esc_attr_e( 'Previous review', 'ugcify' ); ?>"
		style="display:none;"
	>
		<svg width="10" height="18" viewBox="0 0 10 18" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
			<path d="M9 1L1 9l8 8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
		</svg>
	</button>

	<!-- Next reel button -->
	<button
		class="ugcify-reels-nav ugcify-reels-nav-next"
		type="button"
		aria-label="<?php esc_attr_e( 'Next review', 'ugcify' ); ?>"
		style="display:none;"
	>
		<svg width="10" height="18" viewBox="0 0 10 18" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
			<path d="M1 1l8 8-8 8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
		</svg>
	</button>

	<div class="ugcify-reels-modal-container">

		<!-- Close button -->
		<button
			class="ugcify-reels-modal-close"
			type="button"
			aria-label="<?php esc_attr_e( 'Close', 'ugcify' ); ?>"
		>
			<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 21 21" fill="none" aria-hidden="true">
				<path d="M16.8889 5.83511L14.4316 3.37778L10.1334 7.676L5.83514 3.37778L3.37781 5.83511L7.67603 10.1333L3.37781 14.4316L5.83514 16.8889L10.1334 12.5907L14.4316 16.8889L16.8889 14.4316L12.5907 10.1333L16.8889 5.83511Z" fill="currentColor"/>
			</svg>
		</button>

		<!-- Loading state -->
		<div class="ugcify-reels-modal-loading" aria-live="polite" aria-label="<?php esc_attr_e( 'Loading review', 'ugcify' ); ?>">
			<div class="ugcify-reels-spinner" aria-hidden="true"></div>
		</div>

		<!-- Media area -->
		<div class="ugcify-reels-media-wrap" style="display:none;" aria-label="<?php esc_attr_e( 'Review media', 'ugcify' ); ?>">
			<!-- JS injects <video>, <img>, or <iframe> here -->
		</div>

		<div
			class="ugcify-reels-video-controls"
			aria-label="<?php esc_attr_e( 'Video controls', 'ugcify' ); ?>"
			aria-hidden="true"
			data-label-play="<?php esc_attr_e( 'Play video', 'ugcify' ); ?>"
			data-label-mute="<?php esc_attr_e( 'Mute video', 'ugcify' ); ?>"
			data-label-unmute="<?php esc_attr_e( 'Unmute video', 'ugcify' ); ?>"
		>
			<div class="ugcify-reels-video-controls__overlay" aria-label="<?php esc_attr_e( 'Playback controls', 'ugcify' ); ?>">
					<button
						type="button"
						class="ugcify-reels-video-control ugcify-reels-video-control--mute"
						aria-label="<?php esc_attr_e( 'Unmute video', 'ugcify' ); ?>"
					>
						<span class="ugcify-reels-video-control__icon" data-control-icon="mute" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
								<path d="M11 7.5L8.25 10H5.5V14H8.25L11 16.5V7.5Z" fill="currentColor"/>
								<path d="M14.5 10L18.5 14" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
								<path d="M18.5 10L14.5 14" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
							</svg>
						</span>
					</button>

					<button
						type="button"
						class="ugcify-reels-video-control ugcify-reels-video-control--play"
						aria-label="<?php esc_attr_e( 'Play video', 'ugcify' ); ?>"
					>
						<span class="ugcify-reels-video-control__icon" data-control-icon="play" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
								<path d="M8 6.75V17.25L17 12L8 6.75Z" fill="currentColor"/>
							</svg>
						</span>
					</button>
			</div>

			<div class="ugcify-reels-video-progress-wrap">
				<input
					type="range"
					class="ugcify-reels-video-progress"
					min="0"
					max="100"
					step="0.1"
					value="0"
					aria-label="<?php esc_attr_e( 'Video progress', 'ugcify' ); ?>"
				>
			</div>
		</div>

		<!-- Right-side engagement actions -->
		<div class="ugcify-reels-actions" style="display:none;" aria-label="<?php esc_attr_e( 'Review engagement', 'ugcify' ); ?>">
			<!-- Like -->
			<div class="ugcify-reels-action-item ugcify-reels-action-like" aria-label="<?php esc_attr_e( 'Likes', 'ugcify' ); ?>">
				<span class="ugcify-reels-action-icon" aria-hidden="true">
					<svg width="26" height="26" viewBox="0 0 26 26" fill="none" xmlns="http://www.w3.org/2000/svg">
						<path d="M13 22.75S2.438 16.25 2.438 9.719a5.688 5.688 0 0 1 10.562-2.907 5.688 5.688 0 0 1 10.562 2.907C23.563 16.25 13 22.75 13 22.75z" fill="rgba(255,255,255,0.15)" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
				</span>
				<span class="ugcify-reels-action-count ugcify-reel-like-count"></span>
			</div>

			<!-- Comment -->
			<div class="ugcify-reels-action-item ugcify-reels-action-comment" aria-label="<?php esc_attr_e( 'Comments', 'ugcify' ); ?>">
				<span class="ugcify-reels-action-icon" aria-hidden="true">
					<svg width="26" height="26" viewBox="0 0 26 26" fill="none" xmlns="http://www.w3.org/2000/svg">
						<path d="M22.75 12.188c.004 1.336-.308 2.654-.91 3.847a7.813 7.813 0 0 1-7.09 4.465c-1.336.004-2.654-.308-3.847-.91L3.25 22.75l3.16-7.653a7.563 7.563 0 0 1-.91-3.91 7.813 7.813 0 0 1 4.465-7.09 7.563 7.563 0 0 1 3.847-.91h.438a7.806 7.806 0 0 1 7.375 7.375l.125.626z" fill="rgba(255,255,255,0.15)" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
				</span>
				<span class="ugcify-reels-action-count ugcify-reel-comment-count"></span>
			</div>

			<!-- Share -->
			<div class="ugcify-reels-action-item ugcify-reels-action-share" aria-label="<?php esc_attr_e( 'Share', 'ugcify' ); ?>">
				<span class="ugcify-reels-action-icon" aria-hidden="true">
					<svg width="26" height="26" viewBox="0 0 26 26" fill="none" xmlns="http://www.w3.org/2000/svg">
						<path d="M22.75 13l-9.75 9.75V17.063C6.5 17.063 3.25 20.312 3.25 26c0-9.75 6.5-13 9.75-13V7.25L22.75 13z" fill="rgba(255,255,255,0.15)" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
				</span>
				<span class="ugcify-reels-action-count ugcify-reel-share-count"></span>
			</div>
		</div>

		<!-- Bottom overlay: author + review text -->
		<div class="ugcify-reels-overlay-info" style="display:none;">
			<div class="ugcify-reels-author-row">
				<div class="ugcify-reels-author-avatar" aria-hidden="true">
					<!-- JS injects avatar img or initial letter -->
				</div>
				<div class="ugcify-reels-author-details">
					<span class="ugcify-reels-author-name"></span>
					<span class="ugcify-reels-review-time"></span>
				</div>
			</div>

			<div class="ugcify-reels-review-text">
				<!-- JS injects review content -->
			</div>

			<!-- Star rating row (hidden for social imports) -->
			<div class="ugcify-reels-stars-row" aria-label="<?php esc_attr_e( 'Star rating', 'ugcify' ); ?>">
				<!-- JS injects star displays -->
			</div>
		</div>

		<div class="ugcify-reels-direct-cart-layer" aria-hidden="true">
			<div class="ugcify-reels-direct-cart-sheet" role="complementary" aria-label="<?php esc_attr_e( 'Quick add to cart', 'ugcify' ); ?>">
				<div class="ugcify-reels-direct-cart-header">
					<div class="ugcify-reels-direct-cart-header-copy">
						<span class="ugcify-reels-direct-cart-kicker"><?php esc_html_e( 'Shop This Product', 'ugcify' ); ?></span>
						<p class="ugcify-reels-direct-cart-caption"><?php esc_html_e( 'Add it to your cart without leaving the reel.', 'ugcify' ); ?></p>
					</div>
					<button
						type="button"
						class="ugcify-reels-direct-cart-close"
						aria-label="<?php esc_attr_e( 'Close quick add panel', 'ugcify' ); ?>"
					>
						<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 21 21" fill="none" aria-hidden="true">
							<path d="M16.8889 5.83511L14.4316 3.37778L10.1334 7.676L5.83514 3.37778L3.37781 5.83511L7.67603 10.1333L3.37781 14.4316L5.83514 16.8889L10.1334 12.5907L14.4316 16.8889L16.8889 14.4316L12.5907 10.1333L16.8889 5.83511Z" fill="currentColor"/>
						</svg>
					</button>
				</div>

				<div class="ugcify-reels-direct-cart-product">
					<div class="ugcify-reels-direct-cart-thumb" aria-hidden="true"></div>
					<div class="ugcify-reels-direct-cart-summary">
						<a href="#" class="ugcify-reels-direct-cart-title"></a>
						<div class="ugcify-reels-direct-cart-price">
							<span class="ugcify-reels-direct-cart-price-current"></span>
							<span class="ugcify-reels-direct-cart-price-original"></span>
						</div>
					</div>
				</div>

				<div class="ugcify-reels-direct-cart-variations" style="display:none;"></div>

				<div class="ugcify-reels-direct-cart-actions">
					<button type="button" class="ugcify-reels-direct-cart-button"><?php esc_html_e( 'Add To Cart', 'ugcify' ); ?></button>
				</div>
			</div>
		</div>

	</div><!-- .ugcify-reels-modal-container -->
</div><!-- .ugcify-reels-modal-overlay -->
