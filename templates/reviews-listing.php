<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
/**
 * Custom Reviews Listing Template
 *
 * @package Ugcify
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'ugcify_get_youtube_embed_url_from_url' ) ) {
	/**
	 * Build a safe YouTube embed URL from a YouTube page URL.
	 *
	 * @param string $url YouTube URL.
	 * @return string
	 */
	function ugcify_get_youtube_embed_url_from_url( $url ) {
		$url = esc_url_raw( (string) $url );
		if ( '' === $url ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return '';
		}

		$host = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		$path = isset( $parts['path'] ) ? trim( (string) $parts['path'], '/' ) : '';
		$video_id = '';

		if ( false !== strpos( $host, 'youtu.be' ) ) {
			$video_id = $path;
		} else {
			if ( isset( $parts['query'] ) ) {
				parse_str( (string) $parts['query'], $query_vars );
				if ( ! empty( $query_vars['v'] ) ) {
					$video_id = (string) $query_vars['v'];
				}
			}

			if ( '' === $video_id && 0 === strpos( $path, 'shorts/' ) ) {
				$video_id = substr( $path, 7 );
			}

			if ( '' === $video_id && 0 === strpos( $path, 'embed/' ) ) {
				$video_id = substr( $path, 6 );
			}
		}

		$video_id = sanitize_text_field( (string) $video_id );
		$video_id = preg_replace( '/[^A-Za-z0-9_-]/', '', $video_id );
		if ( ! is_string( $video_id ) || '' === $video_id ) {
			return '';
		}

		return sprintf( 'https://www.youtube.com/embed/%s?rel=0&modestbranding=1', rawurlencode( $video_id ) );
	}
}

global $product;

// Support passing product_id directly (e.g. via include or shortcode)
if ( ! isset( $product_id ) ) {
	$product_id = ( $product instanceof \WC_Product ) ? $product->get_id() : 0;
}
$shortcode_tags = isset( $shortcode_tags ) && is_array( $shortcode_tags ) ? $shortcode_tags : array();
$shortcode_categories = isset( $shortcode_categories ) && is_array( $shortcode_categories ) ? $shortcode_categories : array();
$shortcode_tags_csv = implode( ',', $shortcode_tags );
$shortcode_categories_csv = implode( ',', $shortcode_categories );

// Get template customization settings if not already set.
if ( ! isset( $template_settings ) ) {
	$template_settings = array(
		'showHeaderTitle'         => true,
		'title'                   => 'Customers are saying',
		'emptyReviewText'         => 'No customer review yet.',
		'reviewsPerPage'          => '3',
		'reviewDateFormat'        => 'd M, Y',
		'showVerifiedCheck'       => true,
		'showInfluencerBadge'     => true,
		'reviewTextLength'        => 'large',
		'reviewerNameFormat'      => 'full',
	);
	$saved_settings = get_option( 'ugcify_template_customization', array() );
	if ( is_array( $saved_settings ) && ! empty( $saved_settings ) ) {
		$template_settings = array_merge( $template_settings, $saved_settings );
	}
}

$paged      = isset( $_GET['ugcify_paged'] ) ? max( 1, intval( $_GET['ugcify_paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$per_page   = ! empty( $template_settings['reviewsPerPage'] ) ? intval( $template_settings['reviewsPerPage'] ) : 3;

$widget_type                     = ! empty( $template_settings['widgetType'] ) ? strtolower( $template_settings['widgetType'] ) : 'grid';
$ugcify_default_order_by            = 'created_at';
$ugcify_default_order               = 'DESC';
$ugcify_prioritize_featured_reviews = true;
$reels_section_style             = '';
$reels_inline_css                = '';
$ugcify_lazy_load_enabled           = ! isset( $template_settings['lazyLoadImages'] ) || ! empty( $template_settings['lazyLoadImages'] );
$ugcify_autoplay_video_enabled      = ! empty( $template_settings['autoplayVideo'] );
$ugcify_lightbox_enabled            = ! isset( $template_settings['enableLightbox'] ) || false !== filter_var( $template_settings['enableLightbox'], FILTER_VALIDATE_BOOLEAN );

// Fetch reviews for this product or global.
$repository     = new \Ugcify\Database\ReviewRepository();
$review_filters = array(
	'product_id'          => $product_id,
	'status'              => 'approved',
	'tags'                => $shortcode_tags,
	'categories'          => $shortcode_categories,
	'per_page'            => $per_page,
	'page'                => $paged,
	'prioritize_pinned'   => true,
	'prioritize_featured' => true,
	'order_by'            => 'created_at',
	'order'               => 'DESC',
);
$avg_rating     = $repository->get_average_rating(
	$product_id,
	'approved',
	array(
		'tags'       => $shortcode_tags,
		'categories' => $shortcode_categories,
	)
);
$result         = $repository->get_paginated( array(
	'product_id'          => $review_filters['product_id'],
	'status'              => $review_filters['status'],
	'tags'                => $review_filters['tags'],
	'categories'          => $review_filters['categories'],
	'per_page'            => $review_filters['per_page'],
	'page'                => $review_filters['page'],
	'prioritize_pinned'   => $review_filters['prioritize_pinned'],
	'prioritize_featured' => $review_filters['prioritize_featured'],
	'order_by'            => $review_filters['order_by'],
	'order'               => $review_filters['order'],
) );

$reviews       = $result['items'];
$total_reviews = $result['total'];
$total_pages   = $result['pages'];
$distribution  = $repository->get_rating_distribution(
	$product_id,
	'approved',
	array(
		'tags'       => $shortcode_tags,
		'categories' => $shortcode_categories,
	)
);
$rated_reviews_count = array_sum( $distribution );

$heading_level = apply_filters( 'ugcify_reviews_heading_level', 'h2' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
$heading_level = in_array( $heading_level, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $heading_level : 'h2';

$product_name_for_alt = ( $product instanceof \WC_Product ) ? $product->get_name() : '';
if ( '' === $product_name_for_alt && function_exists( 'wc_get_product' ) && $product_id ) {
	$product_for_alt = wc_get_product( $product_id );
	if ( $product_for_alt ) {
		$product_name_for_alt = $product_for_alt->get_name();
	}
}
$instance_id = wp_unique_id( 'ugcify-reviews-' );
?>
<div class="wp-block-woocommerce-product-details alignwide is-style-minimal">
	<div class="ugcify-reviews-divider"></div>

	<section id="<?php echo esc_attr( $instance_id ); ?>" class="ugcify-reviews-section ugcify-custom-reviews-section<?php echo ! empty( $template_settings['tagStyle'] ) ? ' ugcify-tag-style-' . esc_attr( $template_settings['tagStyle'] ) : ''; ?>" aria-labelledby="ugcify-reviews-heading" data-ugcify-instance="<?php echo esc_attr( $instance_id ); ?>" data-per-page="<?php echo esc_attr( $per_page ); ?>" data-product-id="<?php echo esc_attr( $product_id ); ?>" data-tags="<?php echo esc_attr( $shortcode_tags_csv ); ?>" data-categories="<?php echo esc_attr( $shortcode_categories_csv ); ?>" data-status="approved" data-order-by="<?php echo esc_attr( $ugcify_default_order_by ); ?>" data-order="<?php echo esc_attr( $ugcify_default_order ); ?>" data-prioritize-pinned="1" data-prioritize-featured="<?php echo $ugcify_prioritize_featured_reviews ? '1' : '0'; ?>" data-widget-type="<?php echo esc_attr( $widget_type ); ?>" data-total-pages="<?php echo esc_attr( $total_pages ); ?>" data-total-items="<?php echo esc_attr( $total_reviews ); ?>" data-lazy-load="<?php echo $ugcify_lazy_load_enabled ? '1' : '0'; ?>" data-autoplay-video="<?php echo $ugcify_autoplay_video_enabled ? '1' : '0'; ?>" data-lightbox="<?php echo $ugcify_lightbox_enabled ? '1' : '0'; ?>" data-tag-style="<?php echo esc_attr( ! empty( $template_settings['tagStyle'] ) ? $template_settings['tagStyle'] : 'pulsing_dot' ); ?>" data-review-text-length="<?php echo esc_attr( ! empty( $template_settings['reviewTextLength'] ) ? $template_settings['reviewTextLength'] : 'large' ); ?>" data-show-verified-check="<?php echo ! empty( $template_settings['showVerifiedCheck'] ) ? '1' : '0'; ?>" data-show-influencer-badge="<?php echo ! empty( $template_settings['showInfluencerBadge'] ) ? '1' : '0'; ?>" data-reviewer-name-format="<?php echo esc_attr( ! empty( $template_settings['reviewerNameFormat'] ) ? $template_settings['reviewerNameFormat'] : 'full' ); ?>" data-review-date-format="<?php echo esc_attr( ! empty( $template_settings['reviewDateFormat'] ) ? $template_settings['reviewDateFormat'] : 'd M, Y' ); ?>" data-upvotes="<?php echo ! empty( $template_settings['enableUpvotes'] ) ? '1' : '0'; ?>" data-social-share="<?php echo ! empty( $template_settings['socialShareButtons'] ) ? '1' : '0'; ?>" data-customers-also-bought="<?php echo ! empty( $template_settings['customersAlsoBought'] ) ? '1' : '0'; ?>"<?php echo '' !== $reels_section_style ? ' style="' . esc_attr( $reels_section_style ) . '"' : ''; ?>>
			<?php if ( '' !== $reels_inline_css ) : ?>
			<style><?php echo esc_html( $reels_inline_css ); ?></style>
			<?php endif; ?>
			<!-- Header Section -->
			<?php if ( 'reels' !== $widget_type ) : ?>
			<div class="ugcify-reviews-header <?php echo $total_reviews === 0 ? 'is-empty' : ''; ?>">
				<div class="ugcify-header-left">
				<?php if ( ! empty( $template_settings['showHeaderTitle'] ) && $total_reviews > 0 ) : ?>
					<<?php echo esc_html( $heading_level ); ?> id="ugcify-reviews-heading" class="ugcify-main-title">
						<?php echo esc_html( ! empty( $template_settings['title'] ) ? $template_settings['title'] : __( 'Customers are saying', 'ugcify' ) ); ?>
					</<?php echo esc_html( $heading_level ); ?>>
				<?php endif; ?>
					<?php if ( $rated_reviews_count > 0 ) : ?>
						<div class="ugcify-reviews-stats">
							<span class="ugcify-stats-label"><?php esc_html_e( 'Ratings:', 'ugcify' ); ?></span>
							<div class="ugcify-stars-summary">
								<span class="ugcify-avg-number"><?php echo number_format( $avg_rating, 1 ); ?></span>
								<?php 
								for ( $i = 1; $i <= 5; $i++ ) {
									$star_type = 'empty';
									if ( $i <= floor( $avg_rating ) ) {
										$star_type = 'full';
									} elseif ( $i <= ceil( $avg_rating ) && ( $avg_rating - floor( $avg_rating ) >= 0.5 ) ) {
										$star_type = 'half';
									}
									echo '<span class="ugcify-star-display ' . esc_attr( $star_type ) . '"></span>';
								}
								?>
							</div>
							<span class="ugcify-total-count"><?php
					/* translators: %d: number of reviews */
					printf( esc_html__( '%d reviews', 'ugcify' ), intval( $total_reviews ) );
					?></span>
							<span class="ugcify-stats-dropdown-icon" aria-hidden="true">
								<svg width="12" height="7" viewBox="0 0 12 7" fill="none" xmlns="http://www.w3.org/2000/svg">
									<path d="M1 1L6 6L11 1" stroke="#747481" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
							</span>
		
							<!-- Rating Stats Popup -->
							<div class="ugcify-rating-stats-popup">
								<div class="ugcify-stats-popup-content">
									<div class="ugcify-stats-popup-left">
										<div class="ugcify-stats-avg"><?php echo number_format( $avg_rating, 1 ); ?></div>
										<div class="ugcify-stats-stars">
											<?php 
											for ( $i = 1; $i <= 5; $i++ ) {
												$star_type = 'empty';
												if ( $i <= floor( $avg_rating ) ) {
													$star_type = 'full';
												} elseif ( $i <= ceil( $avg_rating ) && ( $avg_rating - floor( $avg_rating ) >= 0.5 ) ) {
													$star_type = 'half';
												}
												echo '<span class="ugcify-star-display ' . esc_attr( $star_type ) . '"></span>';
											}
											?>
										</div>
										<div class="ugcify-stats-total"><?php
								/* translators: %d: number of reviews */
								printf( esc_html__( '%d reviews', 'ugcify' ), intval( $total_reviews ) );
								?></div>
									</div>
									<div class="ugcify-stats-popup-right">
										<?php 
										for ( $i = 5; $i >= 1; $i-- ) : 
											$count = isset( $distribution[$i] ) ? $distribution[$i] : 0;
											$percentage = $rated_reviews_count > 0 ? ( $count / $rated_reviews_count ) * 100 : 0;
											?>
												<div class="ugcify-stats-row" data-rating="<?php echo esc_attr( $i ); ?>">
													<span class="ugcify-stats-star-num"><?php echo esc_html( $i ); ?></span>
													<div class="ugcify-stats-bar-wrapper">
														<div class="ugcify-stats-bar-fill" style="width: <?php echo esc_attr( $percentage ); ?>%;"></div>
													</div>
													<span class="ugcify-stats-count">(<?php echo intval( $count ); ?>)</span>
											</div>
										<?php endfor; ?>
									</div>
								</div>
							</div>
						</div>
					<?php endif; ?>
				</div>
				
				<div class="ugcify-header-right" style="<?php if( 0 === $total_reviews ) : ?>flex-direction: column;<?php endif; ?>">
					<?php if ( $product_id ) : ?>
					<?php
					// Get form visibility settings
					$form_settings = get_option( 'ugcify_review_form_settings', array(
						'formVisibility' => 'logged-in',
					) );
					$form_visibility = isset( $form_settings['formVisibility'] ) ? $form_settings['formVisibility'] : 'logged-in';
					$is_logged_in = is_user_logged_in();
					$can_show_button = false;
					$help_message = '';

				// Get WooCommerce My Account URL
				$myaccount_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url( get_permalink() );

				// Check permission based on visibility setting
				if ( 'anyone' === $form_visibility ) {
					$can_show_button = true;
				} elseif ( 'logged-in' === $form_visibility ) {
					if ( $is_logged_in ) {
						$can_show_button = true;
					} else {
						$help_message = sprintf(
							/* translators: %s: My Account URL */
							__( 'Please <a href="%s">log in or register</a> to write a review.', 'ugcify' ),
							esc_url( $myaccount_url )
						);
					}
				} elseif ( 'verified-buyers' === $form_visibility ) {
					if ( ! $is_logged_in ) {
						$help_message = sprintf(
							/* translators: %s: My Account URL */
							__( 'Please <a href="%s">log in or register</a> to write a review.', 'ugcify' ),
							esc_url( $myaccount_url )
						);
					} else {
						// Check if user has purchased this product
						$is_verified = false;
						if ( function_exists( 'wc_customer_bought_product' ) ) {
							$current_user = wp_get_current_user();
							$is_verified = wc_customer_bought_product( $current_user->user_email, $current_user->ID, $product_id );
						}

						if ( $is_verified ) {
							$can_show_button = true;
						} else {
							$help_message = __( 'Only customers who have purchased this product can write a review. Please purchase the product to submit your review.', 'ugcify' );
						}
					}
				}

			if ( $can_show_button ) : ?>
				<button class="ugcify-write-review-btn" onclick="document.querySelector('.ugcify-review-form-button').click();">
					<?php esc_html_e( 'Write a review', 'ugcify' ); ?>
				</button>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( $total_reviews > 0 ) : ?>
						<div class="ugcify-filter-wrapper">
							<button class="ugcify-filter-btn" title="<?php esc_attr_e( 'Sort and Filter', 'ugcify' ); ?>">
								<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
									<path d="M22 17.5H15" stroke="currentColor" stroke-width="1.5" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
									<path d="M5 17.5H2" stroke="currentColor" stroke-width="1.5" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
									<path d="M22 6.5H19" stroke="currentColor" stroke-width="1.5" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
									<path d="M9 6.5H2" stroke="currentColor" stroke-width="1.5" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
									<path d="M7 14.5H13C14.1 14.5 15 15 15 16.5V18.5C15 20 14.1 20.5 13 20.5H7C5.9 20.5 5 20 5 18.5V16.5C5 15 5.9 14.5 7 14.5Z" stroke="currentColor" stroke-width="1.5" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
									<path d="M11 3.5H17C18.1 3.5 19 4 19 5.5V7.5C19 9 18.1 9.5 17 9.5H11C9.9 9.5 9 9 9 7.5V5.5C9 4 9.9 3.5 11 3.5Z" stroke="currentColor" stroke-width="1.5" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
							</button>
							<div class="ugcify-sort-dropdown">
								<div class="ugcify-sort-header"><?php esc_html_e( 'Sort By', 'ugcify' ); ?></div>
								<div class="ugcify-sort-options">
										<div class="ugcify-sort-item" data-sort="created_at" data-order="ASC">
										<span><?php esc_html_e( 'Oldest', 'ugcify' ); ?></span>
										<span class="ugcify-check-icon"><img src="<?php echo esc_url( UGCIFY_URL . 'assets/images/check-icon.svg' ); ?>" alt="" aria-hidden="true"></span>
									</div>
									<div class="ugcify-sort-item active" data-sort="created_at" data-order="DESC">
										<span><?php esc_html_e( 'Newest', 'ugcify' ); ?></span>
										<span class="ugcify-check-icon"><img src="<?php echo esc_url( UGCIFY_URL . 'assets/images/check-icon.svg' ); ?>" alt="" aria-hidden="true"></span>
									</div>

									<div class="ugcify-sort-divider"></div>
										<div class="ugcify-sort-item" data-sort="rating" data-order="DESC">
											<span><?php esc_html_e( 'High to low', 'ugcify' ); ?></span>
											<span class="ugcify-check-icon"><img src="<?php echo esc_url( UGCIFY_URL . 'assets/images/check-icon.svg' ); ?>" alt="" aria-hidden="true"></span>
										</div>
										<div class="ugcify-sort-item" data-sort="rating" data-order="ASC">
											<span><?php esc_html_e( 'Low to high', 'ugcify' ); ?></span>
											<span class="ugcify-check-icon"><img src="<?php echo esc_url( UGCIFY_URL . 'assets/images/check-icon.svg' ); ?>" alt="" aria-hidden="true"></span>
										</div>

										<div class="ugcify-sort-divider"></div>
											<div class="ugcify-filter-item" data-type="text">
											<span><?php esc_html_e( 'Text Only', 'ugcify' ); ?></span>
											<span class="ugcify-check-icon"><img src="<?php echo esc_url( UGCIFY_URL . 'assets/images/check-icon.svg' ); ?>" alt="" aria-hidden="true"></span>
										</div>
										<div class="ugcify-filter-item" data-type="image">
											<span><?php esc_html_e( 'Image Only', 'ugcify' ); ?></span>
											<span class="ugcify-check-icon"><img src="<?php echo esc_url( UGCIFY_URL . 'assets/images/check-icon.svg' ); ?>" alt="" aria-hidden="true"></span>
										</div>
										<div class="ugcify-filter-item" data-type="video">
											<span><?php esc_html_e( 'Video Only', 'ugcify' ); ?></span>
											<span class="ugcify-check-icon"><img src="<?php echo esc_url( UGCIFY_URL . 'assets/images/check-icon.svg' ); ?>" alt="" aria-hidden="true"></span>
										</div>
								</div>
							</div>
						</div>
					<?php endif; ?>
				</div>
				</div>
			<?php endif; // end if ( 'reels' !== $widget_type ) ?>

			<?php if ( 'reels' !== $widget_type && 0 === $total_reviews ) : ?>
					<div class="ugcify-empty-reviews-state">
						<svg xmlns="http://www.w3.org/2000/svg" width="45" height="44" viewBox="0 0 45 44" fill="none">
							<g opacity="0.3">
								<path d="M36.8297 27.4117C36.0597 28.1817 35.6197 29.7217 35.8617 30.7777L37.3797 37.4217C38.0177 40.1717 37.6217 42.2397 36.2577 43.2297C35.7077 43.6257 35.0477 43.8237 34.2776 43.8237C33.1556 43.8237 31.8356 43.4057 30.3836 42.5477L23.9375 38.7197C22.9255 38.1257 21.2534 38.1257 20.2414 38.7197L13.7953 42.5477C11.3533 43.9777 9.26323 44.2197 7.9212 43.2297C7.8332 43.1637 7.7452 43.0977 7.6792 43.0097L35.4437 15.2457C36.4557 14.2337 37.8857 13.7717 39.2937 14.0137L39.6237 14.0797C41.9558 14.4757 43.5178 15.5317 44.0238 17.0717C44.5078 18.6117 43.8478 20.3937 42.1758 22.0657L36.8297 27.4117Z" fill="black"/>
								<path d="M8.31699 30.8C8.55899 29.744 8.11899 28.182 7.34897 27.412L2.00288 22.066C0.330855 20.394 -0.329156 18.612 0.154853 17.072C0.660861 15.532 2.22289 14.476 4.55493 14.08L11.419 12.936C12.4091 12.76 13.6191 11.88 14.0811 10.978L17.8652 3.388C18.9652 1.21 20.4612 0 22.0892 0C23.7172 0 25.2133 1.21 26.3133 3.388L30.0974 10.978C30.3834 11.55 30.9774 12.1 31.6154 12.474L6.84297 37.246L8.31699 30.8Z" fill="black"/>
								<path d="M43.5814 0.506047C42.9214 -0.153952 41.8434 -0.153952 41.1833 0.506047L0.592665 41.118C-0.0673465 41.778 -0.0673465 42.856 0.592665 43.516C0.92267 43.824 1.34068 44 1.78068 44C2.22069 44 2.6387 43.824 2.9687 43.494L43.5814 2.88204C44.2634 2.22205 44.2634 1.16605 43.5814 0.506047Z" fill="black"/>
							</g>
						</svg>
						<p class="ugcify-no-reviews-text">
							<?php echo esc_html( ! empty( $template_settings['emptyReviewText'] ) ? $template_settings['emptyReviewText'] : __( 'No customer review yet.', 'ugcify' ) ); ?>
						</p>
						<?php if ( ! empty( $help_message ) ) : ?>
							<div class="ugcify-review-form-message" style="margin-top: 1rem; padding: 0.75rem 1rem; background: #f7f7f7; border-radius: 4px; font-size: 14px; color: #666; text-align: center;">
								<?php echo wp_kses_post( $help_message ); ?>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>

			<!-- Reviews Grid / Reels -->
			<?php if ( 'reels' === $widget_type ) : ?>
				<?php include UGCIFY_PATH . 'templates/list/reels-type.php'; ?>
				<?php include UGCIFY_PATH . 'templates/list/reels-modal.php'; ?>
			<?php elseif ( ! empty( $reviews ) ) : ?>
		<?php
		$layout_class = '';
		if ( 'masonry' === $widget_type ) {
			$layout_class = 'ugcify-layout-masonry';
		} elseif ( 'list' === $widget_type ) {
			$layout_class = 'ugcify-layout-list';
		} elseif ( 'slider' === $widget_type ) {
			$layout_class = 'ugcify-layout-slider';
		}
		$card_inline_style = '';
		?>
		<?php if ( 'slider' === $widget_type ) : ?>
		<div class="ugcify-slider-viewport">
			<div class="ugcify-slider-clip">
		<?php endif; ?>
		<div id="ugcify-reviews-grid" class="ugcify-reviews-grid <?php echo esc_attr( $layout_class ); ?>" role="list">
					<?php 
					$review_meta_handler = new \Ugcify\Review\ReviewMeta();
					foreach ( $reviews as $review ) : 
						$meta = $review_meta_handler->get_meta( $review->id );
						$creator_display = array(
							'contributor_type' => '',
							'wrapper_class'    => '',
							'label'            => array( 'enabled' => false ),
							'attribution'      => array(),
						);
						if ( class_exists( '\\Ugcify\\Influencer\\PublicReviewPresentation' ) ) {
							$creator_display = \Ugcify\Influencer\PublicReviewPresentation::build_review_display_data( $review, $meta );
						}
						$is_social_type = in_array( $review->type, array( 'instagram', 'youtube', 'tiktok' ), true );
						$author_name = '';
						if ( ! empty( $review->guest_name ) ) {
							$author_name = trim( (string) $review->guest_name );
						} elseif ( ! empty( $review->user_id ) ) {
							$author_name = trim( (string) get_the_author_meta( 'display_name', (int) $review->user_id ) );
						}
						// Check for images and videos
						$images = isset( $meta['images'][0] ) ? maybe_unserialize( $meta['images'][0] ) : array();
						$videos = isset( $meta['videos'][0] ) ? maybe_unserialize( $meta['videos'][0] ) : array();
						$social_media_url = isset( $meta['_social_media_url'][0] ) ? esc_url_raw( (string) $meta['_social_media_url'][0] ) : '';
						$social_source_url = isset( $meta['_social_source_url'][0] ) ? esc_url_raw( (string) $meta['_social_source_url'][0] ) : '';
						$youtube_embed_url = '';
						if ( 'youtube' === strtolower( (string) $review->type ) ) {
							$youtube_embed_url = ugcify_get_youtube_embed_url_from_url( $social_source_url );
							if ( '' === $youtube_embed_url && '' !== $social_media_url ) {
								$youtube_embed_url = ugcify_get_youtube_embed_url_from_url( $social_media_url );
							}
						}
						
						$main_image = ! empty( $images ) ? $images[0] : '';
						$main_video = ! empty( $videos ) ? $videos[0] : '';
						$show_youtube_embed = '' !== $youtube_embed_url;
						$is_social_video_url = false;
						if ( $is_social_type && '' !== $social_media_url && ! $show_youtube_embed ) {
							$social_media_path = (string) wp_parse_url( $social_media_url, PHP_URL_PATH );
							$social_media_host = strtolower( (string) wp_parse_url( $social_media_url, PHP_URL_HOST ) );
							$social_media_query = strtolower( (string) wp_parse_url( $social_media_url, PHP_URL_QUERY ) );
							$social_media_ext  = strtolower( pathinfo( $social_media_path, PATHINFO_EXTENSION ) );
							$is_social_video_url = in_array( $social_media_ext, array( 'mp4', 'webm', 'ogg', 'mov', 'm4v' ), true );
							if ( ! $is_social_video_url ) {
								$is_instagram_cdn = false !== strpos( $social_media_host, 'cdninstagram.com' ) || false !== strpos( $social_media_host, 'fbcdn.net' );
								$has_video_hint   = false !== strpos( $social_media_path, '/video' ) || false !== strpos( $social_media_query, 'video' );
								$is_social_video_url = $is_instagram_cdn && $has_video_hint;
							}

							if ( '' === $main_video && $is_social_video_url ) {
								$main_video = $social_media_url;
							} elseif ( '' === $main_image ) {
								$main_image = $social_media_url;
							}
						}
						$attachment_count = count( $images ) + count( $videos );
						if ( 0 === $attachment_count && ( '' !== $main_image || '' !== $main_video ) ) {
							$attachment_count = 1;
						}
						
						// Determine if we should show video thumbnail.
						$show_video = ! empty( $main_video ) && ! $show_youtube_embed;
						$content_plain = wp_strip_all_tags( $review->content );
						$content_long   = strlen( $content_plain ) > 120;
						$social_handle  = isset( $meta['_social_handle'][0] ) ? (string) $meta['_social_handle'][0] : '';
						$social_url     = isset( $meta['_social_source_url'][0] ) ? (string) $meta['_social_source_url'][0] : '';
						$author_name_for_alt = ! empty( $author_name ) ? $author_name : __( 'Anonymous', 'ugcify' );
						$rating_for_alt      = number_format_i18n( (float) $review->rating, 1 );
						/* translators: %1$s: product name, %2$s: reviewer's name, %3$s: rating out of 5 */
						/* translators: %1$s: reviewer's name, %2$s: rating out of 5 */
						$review_image_alt    = $product_name_for_alt
							? sprintf(
								/* translators: %1$s: product name, %2$s: reviewer's name, %3$s: rating out of 5 */
								__( 'Review image for %1$s by %2$s (%3$s/5)', 'ugcify' ),
								$product_name_for_alt,
								$author_name_for_alt,
								$rating_for_alt
							)
							: sprintf(
								/* translators: %1$s: reviewer's name, %2$s: rating out of 5 */
								__( 'Review image by %1$s (%2$s/5)', 'ugcify' ),
								$author_name_for_alt,
								$rating_for_alt
							);
						$creator_wrapper_class = ! empty( $creator_display['wrapper_class'] ) ? ' ' . sanitize_html_class( (string) $creator_display['wrapper_class'] ) : '';
						$creator_attribution  = isset( $creator_display['attribution'] ) && is_array( $creator_display['attribution'] ) ? $creator_display['attribution'] : array();
						?>
						<article class="ugcify-review-card<?php echo esc_attr( $creator_wrapper_class ); ?>" id="ugcify-review-<?php echo esc_attr( $instance_id ); ?>-<?php echo esc_attr( $review->id ); ?>" data-review-id="<?php echo esc_attr( $review->id ); ?>" data-contributor-type="<?php echo esc_attr( (string) ( $creator_display['contributor_type'] ?? '' ) ); ?>" role="listitem" style="<?php echo esc_attr( $card_inline_style ); ?>">
							<?php if ( $show_youtube_embed || $show_video || $main_image ) : ?>
								<div class="ugcify-card-media">
									<?php if ( $show_youtube_embed ) : ?>
										<iframe
											src="<?php echo esc_url( $youtube_embed_url ); ?>"
											title="<?php esc_attr_e( 'YouTube review video', 'ugcify' ); ?>"
											loading="lazy"
											allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
											allowfullscreen
											referrerpolicy="strict-origin-when-cross-origin"
											width="100%"
											height="260"
										></iframe>
									<?php elseif ( $show_video ) : ?>
										<video 
											src="<?php echo esc_url( $main_video ); ?>#t=1" 
											preload="metadata" 
											muted 
											playsinline 
											class="ugcify-video-thumbnail"
										onloadeddata="this.currentTime=1"
									></video>
								<?php elseif ( $main_image ) : ?>
									<img src="<?php echo esc_url( $main_image ); ?>" alt="<?php echo esc_attr( $review_image_alt ); ?>">
								<?php endif; ?>
									
									<?php if ( $show_video ) : ?>
										<div class="ugcify-play-overlay">
											<svg width="50" height="50" viewBox="0 0 50 50" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="25" cy="25" r="24" stroke="#fff" stroke-width="2"/><path d="M15 25.5v-4.386c0-5.445 3.91-7.675 8.693-4.952l3.86 2.193 3.86 2.192c4.783 2.723 4.783 7.183 0 9.906l-3.86 2.192-3.86 2.193C18.91 37.561 15 35.331 15 29.886z" stroke="#fff" stroke-width="2" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/></svg>
										</div>
									<?php endif; ?>
										<?php if ( $attachment_count > 1 || ! empty( $review->is_pinned ) ) : ?>
											<div class="ugcify-card-media-badges">
												<?php if ( $attachment_count > 1 ) : ?>
													<span class="ugcify-attachment-count"><?php echo intval( $attachment_count ); ?> attachments</span>
												<?php endif; ?>
												<?php if ( ! empty( $review->is_pinned ) ) : ?>
													<span class="ugcify-pinned-badge" aria-label="<?php esc_attr_e( 'Pinned review', 'ugcify' ); ?>" title="<?php esc_attr_e( 'Pinned review', 'ugcify' ); ?>">
														<img src="<?php echo esc_url( UGCIFY_URL . 'assets/images/pinned-badge.svg' ); ?>" alt="" aria-hidden="true">
													</span>
												<?php endif; ?>
											</div>
										<?php endif; ?>
										<?php if ( ! empty( $review->is_featured ) ) : ?>
											<span class="ugcify-featured-badge"><?php esc_html_e( 'Featured', 'ugcify' ); ?></span>
										<?php endif; ?>
									</div>
								<?php endif; ?>
							
								<div class="ugcify-card-content">
									<?php if ( ! $show_youtube_embed && ! $show_video && ! $main_image && ( ! empty( $review->is_pinned ) || ! empty( $review->is_featured ) ) ) : ?>
										<div class="ugcify-review-indicators">
											<?php if ( ! empty( $review->is_featured ) ) : ?>
												<span class="ugcify-featured-badge"><?php esc_html_e( 'Featured', 'ugcify' ); ?></span>
											<?php endif; ?>
											<?php if ( ! empty( $review->is_pinned ) ) : ?>
												<span class="ugcify-pinned-badge" aria-label="<?php esc_attr_e( 'Pinned review', 'ugcify' ); ?>" title="<?php esc_attr_e( 'Pinned review', 'ugcify' ); ?>">
													<img src="<?php echo esc_url( UGCIFY_URL . 'assets/images/pinned-badge.svg' ); ?>" alt="" aria-hidden="true">
												</span>
											<?php endif; ?>
										</div>
									<?php endif; ?>
									<div class="ugcify-card-author">
					<?php
					// Format author name based on settings.
					$formatted_author_name = $author_name;
					if ( ! empty( $template_settings['reviewerNameFormat'] ) && ! empty( $author_name ) ) {
						$format = $template_settings['reviewerNameFormat'];
						$name_parts = explode( ' ', trim( $author_name ), 2 );
						$first_name = isset( $name_parts[0] ) ? $name_parts[0] : '';
						$last_name = isset( $name_parts[1] ) ? $name_parts[1] : '';
						
						switch ( $format ) {
							case 'first_last_initial':
								$formatted_author_name = $first_name . ( ! empty( $last_name ) ? ' ' . substr( $last_name, 0, 1 ) . '.' : '' );
								break;
							case 'first_only':
								$formatted_author_name = $first_name;
								break;
							case 'initials':
								$formatted_author_name = substr( $first_name, 0, 1 ) . ( ! empty( $last_name ) ? substr( $last_name, 0, 1 ) : '' );
								break;
							default: // 'full'
								$formatted_author_name = $author_name;
								break;
						}
					}
					?>
					<?php if ( '' !== $formatted_author_name ) : ?>
						<span class="ugcify-author-name"><?php echo esc_html( $formatted_author_name ); ?></span>
					<?php endif; ?>
					<?php 
					$is_verified = isset( $meta['verified_purchase'][0] ) && ( $meta['verified_purchase'][0] === '1' || $meta['verified_purchase'][0] === true );
					$is_influencer = ! empty( $creator_display['label']['enabled'] );
					
					// Show Verified Badge (for verified purchases OR influencers)
					if ( ! empty( $template_settings['showVerifiedCheck'] ) && ( $is_verified || $is_influencer ) ) : ?>
						<span class="ugcify-verified-badge" title="<?php esc_attr_e( 'Verified Purchase', 'ugcify' ); ?>">
							<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
								<circle cx="8" cy="8" r="8" fill="#27AE60"></circle>
								<path d="M5 8L7 10L11 6" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
							</svg>
						</span>
					<?php endif; ?>
					<?php 
					// Show Influencer Badge
					if ( $is_influencer && ! empty( $template_settings['showInfluencerBadge'] ) ) : ?>
						<span class="ugcify-influencer-badge" title="<?php esc_attr_e( 'Influencer', 'ugcify' ); ?>">
							<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" version="1.1" width="20" height="20" viewBox="0 0 256 256" xml:space="preserve">
								<g style="stroke: none; stroke-width: 0; stroke-dasharray: none; stroke-linecap: butt; stroke-linejoin: miter; stroke-miterlimit: 10; fill: none; fill-rule: nonzero; opacity: 1;" transform="translate(1.4065934065934016 1.4065934065934016) scale(2.81 2.81)">
									<path d="M 44.759 63.847 L 56.954 90 l 9.909 -9.079 l 13.325 -1.755 L 68.323 53.721 c -9.609 -0.082 -17.439 3.046 -23.082 10.126" style="stroke: none; stroke-width: 1; stroke-dasharray: none; stroke-linecap: butt; stroke-linejoin: miter; stroke-miterlimit: 10; fill: rgb(237,99,98); fill-rule: nonzero; opacity: 1;" transform=" matrix(1 0 0 1 0 0) " stroke-linecap="round"/>
									<path d="M 45.241 63.847 L 33.046 90 l -9.909 -9.079 L 9.812 79.166 l 11.865 -25.445 C 33.52 52.826 41.539 56.026 45.241 63.847 z" style="stroke: none; stroke-width: 1; stroke-dasharray: none; stroke-linecap: butt; stroke-linejoin: miter; stroke-miterlimit: 10; fill: rgb(233,84,84); fill-rule: nonzero; opacity: 1;" transform=" matrix(1 0 0 1 0 0) " stroke-linecap="round"/>
									<path d="M 45 63.847 c 17.631 0 31.923 -14.293 31.923 -31.923 S 62.631 0 45 0 C 34.483 21.782 33.645 43.104 45 63.847 z" style="stroke: none; stroke-width: 1; stroke-dasharray: none; stroke-linecap: butt; stroke-linejoin: miter; stroke-miterlimit: 10; fill: rgb(255,204,91); fill-rule: nonzero; opacity: 1;" transform=" matrix(1 0 0 1 0 0) " stroke-linecap="round"/>
									<path d="M 45 63.847 c -17.631 0 -31.923 -14.293 -31.923 -31.923 S 27.369 0 45 0 v 63.814" style="stroke: none; stroke-width: 1; stroke-dasharray: none; stroke-linecap: butt; stroke-linejoin: miter; stroke-miterlimit: 10; fill: rgb(253,188,75); fill-rule: nonzero; opacity: 1;" transform=" matrix(1 0 0 1 0 0) " stroke-linecap="round"/>
									<path d="M 38.778 54.411 c -0.092 0 -0.186 -0.013 -0.279 -0.039 C 26.122 50.786 18.967 37.8 22.552 25.422 c 0.153 -0.531 0.707 -0.836 1.239 -0.682 c 0.53 0.153 0.836 0.708 0.682 1.239 c -3.277 11.318 3.264 23.193 14.583 26.471 c 0.53 0.154 0.836 0.709 0.682 1.239 C 39.611 54.127 39.211 54.411 38.778 54.411 z" style="stroke: none; stroke-width: 1; stroke-dasharray: none; stroke-linecap: butt; stroke-linejoin: miter; stroke-miterlimit: 10; fill: rgb(236,153,34); fill-rule: nonzero; opacity: 1;" transform=" matrix(1 0 0 1 0 0) " stroke-linecap="round"/>
									<path d="M 66.487 39.146 c -0.092 0 -0.186 -0.013 -0.278 -0.04 c -0.53 -0.154 -0.836 -0.708 -0.683 -1.239 c 1.589 -5.483 0.946 -11.256 -1.808 -16.256 c -2.755 -5 -7.291 -8.628 -12.774 -10.216 c -0.53 -0.153 -0.836 -0.708 -0.683 -1.239 c 0.154 -0.53 0.708 -0.835 1.239 -0.682 c 5.996 1.736 10.957 5.704 13.969 11.172 c 3.013 5.468 3.715 11.781 1.979 17.777 C 67.321 38.862 66.922 39.146 66.487 39.146 z" style="stroke: none; stroke-width: 1; stroke-dasharray: none; stroke-linecap: butt; stroke-linejoin: miter; stroke-miterlimit: 10; fill: rgb(236,153,34); fill-rule: nonzero; opacity: 1;" transform=" matrix(1 0 0 1 0 0) " stroke-linecap="round"/>
									<path d="M 37.058 47.693 c -0.225 0 -0.449 -0.075 -0.633 -0.227 c -0.374 -0.306 -0.476 -0.836 -0.241 -1.259 l 6.723 -12.121 l -5.127 -2.93 c -0.283 -0.162 -0.47 -0.451 -0.5 -0.776 c -0.03 -0.325 0.1 -0.644 0.348 -0.854 l 14.177 -12.04 c 0.359 -0.304 0.878 -0.317 1.253 -0.034 c 0.374 0.285 0.499 0.791 0.302 1.217 l -5.036 10.86 l 5.096 2.766 c 0.289 0.157 0.482 0.447 0.517 0.775 c 0.034 0.328 -0.095 0.651 -0.346 0.865 L 37.706 47.455 C 37.52 47.613 37.289 47.693 37.058 47.693 z" style="stroke: none; stroke-width: 1; stroke-dasharray: none; stroke-linecap: butt; stroke-linejoin: miter; stroke-miterlimit: 10; fill: rgb(236,153,34); fill-rule: nonzero; opacity: 1;" transform=" matrix(1 0 0 1 0 0) " stroke-linecap="round"/>
								</g>
							</svg>
						</span>
					<?php endif; ?>
				</div>
				<?php if ( $is_social_type ) : ?>
					<?php
					ob_start();
					$platform   = $review->type;
					$handle     = $social_handle;
					$source_url = $social_url;
					include UGCIFY_PATH . 'templates/parts/social-credit.php';
					$social_credit_html = ob_get_clean();

					if ( '' !== trim( $social_credit_html ) ) {
						$html = $social_credit_html;
						include UGCIFY_PATH . 'templates/social-ugcify-item.php';
					}
					?>
				<?php endif; ?>
				
				<div class="ugcify-card-date">
					<?php
					$date_format = ! empty( $template_settings['reviewDateFormat'] ) ? $template_settings['reviewDateFormat'] : 'd M, Y';
					echo esc_html( date_i18n( $date_format, strtotime( $review->created_at ) ) );
					?>
				</div>
				
				<?php if ( $is_social_type ) : ?>
					<div class="ugcify-card-rating ugcify-card-rating-social" aria-label="<?php esc_attr_e( 'Imported social post', 'ugcify' ); ?>">
						<?php
						printf(
							/* translators: %s: Social media platform name (e.g. Instagram, YouTube). */
							esc_html__( 'Imported from %s', 'ugcify' ),
							esc_html( ucfirst( (string) $review->type ) )
						);
						?>
					</div>
				<?php else : ?>
					<div class="ugcify-card-rating">
						<?php
						for ( $i = 1; $i <= 5; $i++ ) {
							$star_type = 'empty';
							if ( $i <= floor( $review->rating ) ) {
								$star_type = 'full';
							} elseif ( $i <= ceil( $review->rating ) && ( $review->rating - floor( $review->rating ) >= 0.5 ) ) {
								$star_type = 'half';
							}
							echo '<span class="ugcify-star-display ' . esc_attr( $star_type ) . '"></span>';
						}
						?>
					</div>
				<?php endif; ?>
				
				<?php
				$text_length = ! empty( $template_settings['reviewTextLength'] ) ? $template_settings['reviewTextLength'] : 'large';
				$length_limits = array(
					'small'  => 80,
					'medium' => 120,
					'large'  => 200,
					'full'   => PHP_INT_MAX,
				);
				$char_limit = isset( $length_limits[ $text_length ] ) ? $length_limits[ $text_length ] : 200;
				$content_length = function_exists( 'mb_strlen' ) ? mb_strlen( $content_plain ) : strlen( $content_plain );
				$content_long = $content_length > $char_limit;
				$preview_text = function_exists( 'mb_substr' ) ? mb_substr( $content_plain, 0, $char_limit ) : substr( $content_plain, 0, $char_limit );
				?>
				<div class="ugcify-card-text<?php echo $content_long ? ' ugcify-card-text--collapsible' : ''; ?>">
					<?php
					if ( $content_long ) {
						echo esc_html( $preview_text ) . '...';
						echo '<button type="button" class="ugcify-read-more">' . esc_html__( 'Read More', 'ugcify' ) . '</button>';
					} else {
						echo wp_kses_post( $review->content );
					}
					?>
				</div>
							</div>
						</article>
					<?php endforeach; ?>
			</div>
		<?php if ( 'slider' === $widget_type ) : ?>
			</div>
		</div>
		<?php endif; ?>
			<?php endif; // end elseif ( ! empty( $reviews ) ) ?>

			<?php if ( 'reels' !== $widget_type ) : ?>
			<!-- AJAX Pagination Container -->
			<div id="ugcify-pagination-container" class="ugcify-pagination-wrapper<?php echo 'slider' === $widget_type ? ' ugcify-pagination-wrapper--slider' : ''; ?>">
				<?php if ( 'slider' === $widget_type ) : ?>
					<?php if ( $total_pages > 1 ) : ?>
					<div class="ugcify-slider-pagination">
						<div class="ugcify-slider-controls">
							<div class="ugcify-slider-dots">
								<?php for ( $i = 1; $i <= $total_pages; $i++ ) : ?>
									<button class="ugcify-slider-dot<?php echo 1 === $i ? ' is-active' : ''; ?>" data-page="<?php echo esc_attr( $i ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Page %d', 'ugcify' ), $i ) ); ?>"></button>
								<?php endfor; ?>
							</div>
						</div>
					</div>
					<?php endif; ?>
				<?php elseif ( $total_pages > 1 ) : ?>
					<div class="ugcify-pagination-info">
						<?php
						/* translators: %d: Total number of reviews. */
						printf( esc_html__( '%d items', 'ugcify' ), intval( $total_reviews ) );
						?>
					</div>
					<div class="ugcify-pagination">
						<?php
						// First Page Link
						$first_class = ( $paged <= 1 ) ? 'disabled' : '';
						echo '<a class="page-numbers first ' . esc_attr( $first_class ) . '" href="' . esc_url( add_query_arg( 'ugcify_paged', 1 ) ) . '"><span>&laquo;</span></a>';

						// Previous Page Link
						$prev_class = ( $paged <= 1 ) ? 'disabled' : '';
						$prev_page  = max( 1, $paged - 1 );
						echo '<a class="page-numbers prev ' . esc_attr( $prev_class ) . '" href="' . esc_url( add_query_arg( 'ugcify_paged', $prev_page ) ) . '"><span>&lsaquo;</span></a>';

						// Page Status
						/* translators: 1: Current page number, 2: Total number of pages. */
						echo '<span class="page-status">' . sprintf( esc_html__( '%1$d of %2$d', 'ugcify' ), intval( $paged ), intval( $total_pages ) ) . '</span>';

						// Next Page Link
						$next_class = ( $paged >= $total_pages ) ? 'disabled' : '';
						$next_page  = min( $total_pages, $paged + 1 );
						echo '<a class="page-numbers next ' . esc_attr( $next_class ) . '" href="' . esc_url( add_query_arg( 'ugcify_paged', $next_page ) ) . '"><span>&rsaquo;</span></a>';

						// Last Page Link
						$last_class = ( $paged >= $total_pages ) ? 'disabled' : '';
						echo '<a class="page-numbers last ' . esc_attr( $last_class ) . '" href="' . esc_url( add_query_arg( 'ugcify_paged', $total_pages ) ) . '"><span>&raquo;</span></a>';
						?>
					</div>
				<?php endif; ?>
			</div>
			<?php endif; // end if ( 'reels' !== $widget_type ) ?>

			<?php if ( $product_id ) : ?>
				<div style="display:none;">
					<?php echo wp_kses_post( $form_renderer->render( array( 'product_id' => $product_id, 'type' => 'button' ) ) ); ?>
				</div>
			<?php endif; ?>
		
		<?php if ( 'reels' !== $widget_type ) : ?>
		<?php include plugin_dir_path( __FILE__ ) . 'list/review-details-modal.php'; ?>
		<?php endif; ?>
	</section>
	<div class="ugcify-reviews-divider"></div>
</div>
