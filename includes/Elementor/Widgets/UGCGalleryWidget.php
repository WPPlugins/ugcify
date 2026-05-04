<?php
/**
 * Elementor UGC Gallery widget.
 *
 * @package Ugcify\Elementor\Widgets
 */

namespace Ugcify\Elementor\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class UGCGalleryWidget
 */
class UGCGalleryWidget extends Widget_Base {
	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'ugcify_gallery';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'UGC Gallery', 'ugcify' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-gallery-grid';
	}

	/**
	 * Get widget categories.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'general' );
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array(
			'ugcify',
			'reviews',
			'gallery',
			'woocommerce',
		);
	}

	/**
	 * Authoritative default settings for this widget.
	 *
	 * @return array
	 */
	public static function get_default_settings() {
		return array(
			'productId'             => '',
			'categories'            => array(),
			'tags'                  => array(),
			'widgetType'            => 'grid',
			'showHeaderTitle'       => true,
			'title'                 => 'Customers are saying',
			'titleFontWeight'       => '600',
			'titleFontSize'         => 'medium',
			'emptyReviewText'       => 'No customer review yet. Be the first to review!',
			'primaryColor'          => '#201CFE',
			'titleColor'            => '#000000',
			'bodyFontColor'         => '#444444',
			'cardBgColor'           => '#FFFFFF',
			'ratingColor'           => '#FFA800',
			'buttonTextColor'       => '#FFFFFF',
			'filterFillColor'       => '#FFFFFF',
			'filterStrokeColor'     => '#201CFE',
			'filterIconColor'       => '#292D32',
			'readMoreColor'         => '#000000',
			'reviewerNameFormat'    => 'full',
			'reviewerNameFontSize'  => 'medium',
			'showVerifiedCheck'     => true,
			'reviewDateFormat'      => 'd M, Y',
			'starRatingSize'        => 'medium',
			'reviewTextSize'        => 'medium',
			'reviewTextLength'      => 'large',
			'reviewCardBorderRadius' => '10',
			'reviewColumn'          => '3',
			'reviewsPerPage'        => '3',
		);
	}

	/**
	 * Register controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->register_review_filter_controls();
		$this->register_general_controls();
		$this->register_header_controls();
		$this->register_color_style_controls();
		$this->register_review_section_controls();
		$this->register_action_controls();
	}

	/**
	 * Register review filters controls.
	 *
	 * @return void
	 */
	private function register_review_filter_controls() {
		$defaults = self::get_default_settings();

		$this->start_controls_section(
			'ugcify_review_filters',
			array(
				'label' => __( 'Review Filters', 'ugcify' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->add_control(
				'woocommerce_missing_notice',
				array(
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => esc_html__( 'WooCommerce is required for product/category/tag filter controls.', 'ugcify' ),
					'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
				)
			);
			$this->end_controls_section();
			return;
		}

		$this->add_control(
			'productId',
			array(
				'label'         => __( 'Product', 'ugcify' ),
				'type'          => Controls_Manager::SELECT2,
				'options'       => $this->get_product_options_for_control(),
				'default'       => $defaults['productId'],
				'label_block'   => true,
				'render_type'   => 'template',
				'select2options' => array(
					'ajax' => array(
						'url'      => $this->get_block_data_url(
							'block-data/products',
							array(
								'format' => 'select2',
								'limit'  => 20,
							)
						),
						'dataType' => 'json',
						'delay'    => 250,
						'cache'    => true,
					),
				),
				'description'   => __( 'Select one product. Leave empty to use taxonomy filters or current product context.', 'ugcify' ),
			)
		);

		$this->add_control(
			'categories',
			array(
				'label'         => __( 'Categories', 'ugcify' ),
				'type'          => Controls_Manager::SELECT2,
				'multiple'      => true,
				'options'       => $this->get_term_options_for_control( 'product_cat' ),
				'default'       => $defaults['categories'],
				'label_block'   => true,
				'render_type'   => 'template',
				'select2options' => array(
					'ajax' => array(
						'url'      => $this->get_block_data_url(
							'block-data/terms',
							array(
								'format'   => 'select2',
								'limit'    => 20,
								'taxonomy' => 'product_cat',
							)
						),
						'dataType' => 'json',
						'delay'    => 250,
						'cache'    => true,
					),
				),
			)
		);

		$this->add_control(
			'tags',
			array(
				'label'         => __( 'Tags', 'ugcify' ),
				'type'          => Controls_Manager::SELECT2,
				'multiple'      => true,
				'options'       => $this->get_term_options_for_control( 'product_tag' ),
				'default'       => $defaults['tags'],
				'label_block'   => true,
				'render_type'   => 'template',
				'select2options' => array(
					'ajax' => array(
						'url'      => $this->get_block_data_url(
							'block-data/terms',
							array(
								'format'   => 'select2',
								'limit'    => 20,
								'taxonomy' => 'product_tag',
							)
						),
						'dataType' => 'json',
						'delay'    => 250,
						'cache'    => true,
					),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register general controls.
	 *
	 * @return void
	 */
	private function register_general_controls() {
		$defaults = self::get_default_settings();

		$this->start_controls_section(
			'ugcify_general',
			array(
				'label' => __( 'General', 'ugcify' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'widgetType',
			array(
				'label'       => __( 'Widget Type', 'ugcify' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'grid'    => __( 'Grid', 'ugcify' ),
					'masonry' => __( 'Masonry', 'ugcify' ),
					'slider'  => __( 'Slider', 'ugcify' ),
				),
				'default'     => $defaults['widgetType'],
				'prefix_class' => 'ugcify-widget-type-',
				'render_type' => 'template',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register header controls.
	 *
	 * @return void
	 */
	private function register_header_controls() {
		$defaults = self::get_default_settings();

		$this->start_controls_section(
			'ugcify_header',
			array(
				'label' => __( 'Header Area', 'ugcify' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'showHeaderTitle',
			array(
				'label'       => __( 'Show Header Title', 'ugcify' ),
				'type'        => Controls_Manager::SWITCHER,
				'default'     => $defaults['showHeaderTitle'] ? 'yes' : '',
				'return_value' => 'yes',
				'render_type' => 'template',
			)
		);

		$this->add_control(
			'title',
			array(
				'label'       => __( 'Title', 'ugcify' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => $defaults['title'],
				'render_type' => 'template',
			)
		);

		$this->add_control(
			'titleFontWeight',
			array(
				'label'       => __( 'Title Font Weight', 'ugcify' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'400' => '400',
					'500' => '500',
					'600' => '600',
					'700' => '700',
				),
				'default'     => $defaults['titleFontWeight'],
				'render_type' => 'template',
			)
		);

		$this->add_control(
			'titleFontSize',
			array(
				'label'       => __( 'Title Font Size', 'ugcify' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'small'  => __( 'Small', 'ugcify' ),
					'medium' => __( 'Medium', 'ugcify' ),
					'large'  => __( 'Large', 'ugcify' ),
				),
				'default'     => $defaults['titleFontSize'],
				'render_type' => 'template',
			)
		);

		$this->add_control(
			'emptyReviewText',
			array(
				'label'       => __( 'Empty Review Text', 'ugcify' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => $defaults['emptyReviewText'],
				'render_type' => 'template',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register color and style controls.
	 *
	 * @return void
	 */
	private function register_color_style_controls() {
		$defaults = self::get_default_settings();

		$this->start_controls_section(
			'ugcify_colors_styles',
			array(
				'label' => __( 'Colors and Styles', 'ugcify' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'primaryColor',
			array(
				'label'   => __( 'Primary Color', 'ugcify' ),
				'type'    => Controls_Manager::COLOR,
				'default' => $defaults['primaryColor'],
			)
		);

		$this->add_control(
			'titleColor',
			array(
				'label'   => __( 'Title Color', 'ugcify' ),
				'type'    => Controls_Manager::COLOR,
				'default' => $defaults['titleColor'],
			)
		);

		$this->add_control(
			'bodyFontColor',
			array(
				'label'   => __( 'Body Font Color', 'ugcify' ),
				'type'    => Controls_Manager::COLOR,
				'default' => $defaults['bodyFontColor'],
			)
		);

		$this->add_control(
			'cardBgColor',
			array(
				'label'   => __( 'Card Background Color', 'ugcify' ),
				'type'    => Controls_Manager::COLOR,
				'default' => $defaults['cardBgColor'],
			)
		);

		$this->add_control(
			'ratingColor',
			array(
				'label'   => __( 'Rating Color', 'ugcify' ),
				'type'    => Controls_Manager::COLOR,
				'default' => $defaults['ratingColor'],
			)
		);

		$this->add_control(
			'buttonTextColor',
			array(
				'label'   => __( 'Button Text Color', 'ugcify' ),
				'type'    => Controls_Manager::COLOR,
				'default' => $defaults['buttonTextColor'],
			)
		);

		$this->add_control(
			'filterFillColor',
			array(
				'label'   => __( 'Filter Fill Color', 'ugcify' ),
				'type'    => Controls_Manager::COLOR,
				'default' => $defaults['filterFillColor'],
			)
		);

		$this->add_control(
			'filterStrokeColor',
			array(
				'label'   => __( 'Filter Stroke Color', 'ugcify' ),
				'type'    => Controls_Manager::COLOR,
				'default' => $defaults['filterStrokeColor'],
			)
		);

		$this->add_control(
			'filterIconColor',
			array(
				'label'   => __( 'Filter Icon Color', 'ugcify' ),
				'type'    => Controls_Manager::COLOR,
				'default' => $defaults['filterIconColor'],
			)
		);

		$this->add_control(
			'readMoreColor',
			array(
				'label'   => __( 'Read More Color', 'ugcify' ),
				'type'    => Controls_Manager::COLOR,
				'default' => $defaults['readMoreColor'],
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register review section controls.
	 *
	 * @return void
	 */
	private function register_review_section_controls() {
		$defaults = self::get_default_settings();

		$this->start_controls_section(
			'ugcify_review_section',
			array(
				'label' => __( 'Review Section', 'ugcify' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'reviewerNameFormat',
			array(
				'label'       => __( 'Reviewer Name Format', 'ugcify' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'full'               => __( 'Full', 'ugcify' ),
					'first_last_initial' => __( 'First + Last Initial', 'ugcify' ),
					'first_only'         => __( 'First Only', 'ugcify' ),
					'initials'           => __( 'Initials', 'ugcify' ),
				),
				'default'     => $defaults['reviewerNameFormat'],
				'render_type' => 'template',
			)
		);

		$this->add_control(
			'reviewerNameFontSize',
			array(
				'label'       => __( 'Reviewer Name Font Size', 'ugcify' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'small'  => __( 'Small', 'ugcify' ),
					'medium' => __( 'Medium', 'ugcify' ),
					'large'  => __( 'Large', 'ugcify' ),
				),
				'default'     => $defaults['reviewerNameFontSize'],
				'render_type' => 'template',
			)
		);

		$this->add_control(
			'showVerifiedCheck',
			array(
				'label'        => __( 'Show Verified Check', 'ugcify' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => $defaults['showVerifiedCheck'] ? 'yes' : '',
				'return_value' => 'yes',
				'render_type'  => 'template',
			)
		);

		$this->add_control(
			'reviewDateFormat',
			array(
				'label'       => __( 'Review Date Format', 'ugcify' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'd M, Y' => '12 Dec, 2025',
					'M d, Y' => 'Dec 12, 2025',
					'd/m/Y'  => '12/12/2025',
					'Y-m-d'  => '2025-12-12',
				),
				'default'     => $defaults['reviewDateFormat'],
				'render_type' => 'template',
			)
		);

		$this->add_control(
			'starRatingSize',
			array(
				'label'       => __( 'Star Rating Size', 'ugcify' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'small'  => __( 'Small', 'ugcify' ),
					'medium' => __( 'Medium', 'ugcify' ),
					'large'  => __( 'Large', 'ugcify' ),
				),
				'default'     => $defaults['starRatingSize'],
				'render_type' => 'template',
			)
		);

		$this->add_control(
			'reviewTextSize',
			array(
				'label'       => __( 'Review Text Size', 'ugcify' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'small'  => __( 'Small', 'ugcify' ),
					'medium' => __( 'Medium', 'ugcify' ),
					'large'  => __( 'Large', 'ugcify' ),
				),
				'default'     => $defaults['reviewTextSize'],
				'render_type' => 'template',
			)
		);

		$this->add_control(
			'reviewTextLength',
			array(
				'label'       => __( 'Review Text Length', 'ugcify' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'small'  => __( 'Small', 'ugcify' ),
					'medium' => __( 'Medium', 'ugcify' ),
					'large'  => __( 'Large', 'ugcify' ),
					'full'   => __( 'Full', 'ugcify' ),
				),
				'default'     => $defaults['reviewTextLength'],
				'render_type' => 'template',
			)
		);

		$this->add_control(
			'reviewCardBorderRadius',
			array(
				'label'       => __( 'Review Card Border Radius', 'ugcify' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 100,
				'step'        => 1,
				'default'     => absint( $defaults['reviewCardBorderRadius'] ),
				'render_type' => 'template',
			)
		);

		$this->add_control(
			'reviewColumn',
			array(
				'label'       => __( 'Review Columns', 'ugcify' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
				'default'     => $defaults['reviewColumn'],
				'render_type' => 'ui',
				'selectors'   => array(
					'{{WRAPPER}}.ugcify-widget-type-grid .ugcify-reviews-grid' => 'grid-template-columns: repeat({{VALUE}}, 1fr) !important;',
					'{{WRAPPER}}.ugcify-widget-type-masonry .ugcify-reviews-grid' => 'column-count: {{VALUE}} !important;',
				),
			)
		);

		$this->add_control(
			'reviewsPerPage',
			array(
				'label'       => __( 'Reviews Per Page', 'ugcify' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 1,
				'max'         => 50,
				'step'        => 1,
				'default'     => absint( $defaults['reviewsPerPage'] ),
				'render_type' => 'template',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register action controls.
	 *
	 * @return void
	 */
	private function register_action_controls() {
		$this->start_controls_section(
			'ugcify_actions',
			array(
				'label' => __( 'Actions', 'ugcify' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'reset_to_defaults',
			array(
				'type'        => Controls_Manager::BUTTON,
				'text'        => __( 'Reset to defaults', 'ugcify' ),
				'button_type' => 'default',
				'event'       => 'ugcCommerceElementor:resetDefaults',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget.
	 *
	 * @return void
	 */
	protected function render() {
		if ( ! shortcode_exists( 'ugcify_reviews' ) ) {
			return;
		}

		$settings = $this->get_settings_for_display();

		$product_id = isset( $settings['productId'] ) ? absint( $settings['productId'] ) : 0;
		$categories = $this->sanitize_slug_array( isset( $settings['categories'] ) ? $settings['categories'] : array() );
		$tags       = $this->sanitize_slug_array( isset( $settings['tags'] ) ? $settings['tags'] : array() );

		$instance_id = 'ugcify-el-' . sanitize_html_class( (string) $this->get_id() );
		if ( '' === $instance_id ) {
			$instance_id = 'ugcify-el-' . wp_unique_id();
		}

		$shortcode_attributes = array(
			'instance_id' => $instance_id,
		);

		if ( $product_id > 0 ) {
			$shortcode_attributes['product_id'] = (string) $product_id;
		}

		if ( ! empty( $categories ) ) {
			$shortcode_attributes['categories'] = implode( ',', $categories );
		}

		if ( ! empty( $tags ) ) {
			$shortcode_attributes['tags'] = implode( ',', $tags );
		}

		foreach ( self::get_template_control_keys() as $key ) {
			if ( ! isset( $settings[ $key ] ) ) {
				continue;
			}

			$sanitized_value = $this->sanitize_template_setting_value( $key, $settings[ $key ] );

			if ( is_bool( $sanitized_value ) ) {
				$shortcode_attributes[ $key ] = $sanitized_value ? '1' : '0';
			} else {
				$shortcode_attributes[ $key ] = (string) $sanitized_value;
			}
		}

		$shortcode = '[ugcify_reviews';
		foreach ( $shortcode_attributes as $key => $value ) {
			$shortcode .= sprintf(
				' %1$s="%2$s"',
				sanitize_key( $key ),
				esc_attr( $value )
			);
		}
		$shortcode .= ']';

		$output = do_shortcode( $shortcode );

		if ( $this->is_elementor_editor_preview() ) {
			$output = $this->wrap_editor_preview_output( $output );
		}

		echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Return template-setting keys only.
	 *
	 * @return array
	 */
	private static function get_template_control_keys() {
		$defaults = self::get_default_settings();
		unset( $defaults['productId'], $defaults['categories'], $defaults['tags'] );
		return array_keys( $defaults );
	}

	/**
	 * Sanitize template setting value.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Setting value.
	 * @return mixed
	 */
	private function sanitize_template_setting_value( $key, $value ) {
		$defaults = self::get_default_settings();
		$default  = isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';

		$size_values = array( 'small', 'medium', 'large' );

		switch ( $key ) {
			case 'widgetType':
				return in_array( $value, array( 'grid', 'masonry', 'slider' ), true ) ? $value : $default;

			case 'titleFontWeight':
				return in_array( $value, array( '400', '500', '600', '700' ), true ) ? $value : $default;

			case 'titleFontSize':
			case 'reviewerNameFontSize':
			case 'starRatingSize':
			case 'reviewTextSize':
				return in_array( $value, $size_values, true ) ? $value : $default;

			case 'reviewerNameFormat':
				return in_array(
					$value,
					array( 'full', 'first_last_initial', 'first_only', 'initials' ),
					true
				) ? $value : $default;

			case 'reviewDateFormat':
				return in_array( $value, array( 'd M, Y', 'M d, Y', 'd/m/Y', 'Y-m-d' ), true ) ? $value : $default;

			case 'reviewTextLength':
				return in_array( $value, array( 'small', 'medium', 'large', 'full' ), true ) ? $value : $default;

			case 'reviewColumn':
				return in_array( (string) $value, array( '1', '2', '3', '4' ), true ) ? (string) $value : $default;

			case 'reviewsPerPage':
				$reviews_per_page = absint( $value );
				if ( $reviews_per_page < 1 ) {
					return (string) $default;
				}
				return (string) min( 50, $reviews_per_page );

			case 'reviewCardBorderRadius':
				return (string) min( 100, absint( $value ) );

			case 'showHeaderTitle':
			case 'showVerifiedCheck':
				return ! empty( $value ) && 'no' !== $value;

			case 'primaryColor':
			case 'titleColor':
			case 'bodyFontColor':
			case 'cardBgColor':
			case 'ratingColor':
			case 'buttonTextColor':
			case 'filterFillColor':
			case 'filterStrokeColor':
			case 'filterIconColor':
			case 'readMoreColor':
				$sanitized_color = sanitize_hex_color( (string) $value );
				return $sanitized_color ? $sanitized_color : $default;

			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Sanitize slug array.
	 *
	 * @param mixed $raw_values Raw values.
	 * @return array
	 */
	private function sanitize_slug_array( $raw_values ) {
		if ( ! is_array( $raw_values ) ) {
			return array();
		}

		$values = array_map( 'sanitize_title', $raw_values );
		$values = array_filter( $values );
		$values = array_values( array_unique( $values ) );

		return $values;
	}

	/**
	 * Get block-data endpoint URL.
	 *
	 * @param string $path Endpoint path.
	 * @param array  $args Query args.
	 * @return string
	 */
	private function get_block_data_url( $path, $args = array() ) {
		$base_url = rest_url( 'ugcify/v1/' . ltrim( $path, '/' ) );
		$args     = is_array( $args ) ? $args : array();
		$args['_wpnonce'] = wp_create_nonce( 'wp_rest' );

		return add_query_arg( $args, $base_url );
	}

	/**
	 * Get initial product options for select control.
	 *
	 * @return array
	 */
	private function get_product_options_for_control() {
		$options = array();

		if ( ! function_exists( 'wc_get_products' ) || ! function_exists( 'wc_get_product' ) ) {
			return $options;
		}

		$products = wc_get_products(
			array(
				'status' => array( 'publish' ),
				'limit'  => 20,
				'return' => 'objects',
			)
		);

		foreach ( $products as $product ) {
			if ( ! $product ) {
				continue;
			}
			$options[ (string) $product->get_id() ] = (string) $product->get_name();
		}

		return $options;
	}

	/**
	 * Get initial term options for select controls.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array
	 */
	private function get_term_options_for_control( $taxonomy ) {
		$options = array();

		if ( ! taxonomy_exists( $taxonomy ) ) {
			return $options;
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => 20,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( is_array( $terms ) && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$options[ (string) $term->slug ] = (string) $term->name;
			}
		}

		return $options;
	}

	/**
	 * Determine if Elementor editor preview is active.
	 *
	 * @return bool
	 */
	private function is_elementor_editor_preview() {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}

		return \Elementor\Plugin::$instance->editor->is_edit_mode();
	}

	/**
	 * Wrap output for non-interactive editor preview.
	 *
	 * @param string $output Shortcode output.
	 * @return string
	 */
	private function wrap_editor_preview_output( $output ) {
		static $style_enqueued = false;

		if ( ! $style_enqueued ) {
			$css = '.elementor-editor-active .elementor-element.ugcify-widget-type-masonry .ugcify-reviews-grid{display:block !important;}'
				. '.elementor-editor-active .elementor-element.ugcify-widget-type-masonry .ugcify-reviews-grid .ugcify-review-card{break-inside:avoid !important;display:inline-block !important;width:100% !important;margin-bottom:30px !important;}'
				. '.elementor-editor-active .elementor-element.ugcify-widget-type-grid .ugcify-reviews-grid{display:grid !important;}'
				. '.elementor-editor-active .elementor-element.ugcify-widget-type-slider .ugcify-reviews-grid{display:grid !important;}'
				. '.elementor-editor-active .ugcify-elementor-preview-lock a,'
				. '.elementor-editor-active .ugcify-elementor-preview-lock button,'
				. '.elementor-editor-active .ugcify-elementor-preview-lock input,'
				. '.elementor-editor-active .ugcify-elementor-preview-lock select,'
				. '.elementor-editor-active .ugcify-elementor-preview-lock textarea,'
				. '.elementor-editor-active .ugcify-elementor-preview-lock .page-numbers{'
				. 'pointer-events:none !important;cursor:default !important;}';
			wp_register_style( 'ugcify-elementor-preview', false ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
			wp_enqueue_style( 'ugcify-elementor-preview' );
			wp_add_inline_style( 'ugcify-elementor-preview', $css );
			$style_enqueued = true;
		}

		return '<div class="ugcify-elementor-preview-lock">' . $output . '</div>';
	}
}
