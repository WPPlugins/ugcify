<?php
/**
 * A/B Testing REST API Controller.
 *
 * @package Ugcify\Admin\API
 */

namespace Ugcify\Admin\API;

use Ugcify\Database\ReviewRepository;
use Ugcify\Review\ReviewMeta;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Server;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ABTestingAPI
 */
class ABTestingAPI extends WP_REST_Controller {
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
	protected $rest_base = 'settings/ab-tests';

	/**
	 * Option name.
	 *
	 * @var string
	 */
	public const OPTION_NAME = 'ugcify_ab_tests';

	/**
	 * Option name storing aggregated analytics payload.
	 *
	 * @var string
	 */
	private const ANALYTICS_OPTION_NAME = 'ugcify_ab_test_analytics';

	/**
	 * Storage version.
	 *
	 * @var int
	 */
	private const STORAGE_VERSION = 1;

	/**
	 * Query page size for approved UGC validation.
	 *
	 * @var int
	 */
	private const REVIEW_PAGE_SIZE = 100;

	/**
	 * Tab to type map.
	 *
	 * @var array<string,string>
	 */
	private const TEST_TYPE_MAP = array(
		'image'        => 'Image',
		'gallery'      => 'Layout',
		'ugcify-position' => 'Position',
	);

	/**
	 * Review repository.
	 *
	 * @var ReviewRepository
	 */
	private $review_repository;

	/**
	 * Review meta helper.
	 *
	 * @var ReviewMeta
	 */
	private $review_meta;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->review_repository = new ReviewRepository();
		$this->review_meta       = new ReviewMeta();
	}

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
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[a-zA-Z0-9-]+)',
			array(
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
	}

	/**
	 * Permission check.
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

		return true;
	}

	/**
	 * Get saved A/B tests.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function get_items( $request ) {
		$storage = $this->get_storage();
		$items   = array_map( array( $this, 'enrich_item' ), $storage['items'] );

		usort(
			$items,
			static function( $left, $right ) {
				return strcmp( $right['created_at'], $left['created_at'] );
			}
		);

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => array(
					'items' => $items,
				),
			)
		);
	}

	/**
	 * Create an A/B test.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_item( $request ) {
		$params = $request->get_json_params();

		if ( empty( $params ) || ! is_array( $params ) ) {
			return new WP_Error(
				'invalid_data',
				__( 'Invalid A/B testing payload.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$validation = $this->validate_payload( $params );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$storage   = $this->get_storage();
		$item      = $validation['item'];
		$item['status'] = $this->has_running_test_for_product( $storage['items'], (int) $item['product_id'] )
			? 'paused'
			: 'running';

		$storage['items'][] = $item;
		$updated            = update_option( self::OPTION_NAME, $storage, true );

		if ( false === $updated && get_option( self::OPTION_NAME ) !== $storage ) {
			return new WP_Error(
				'update_failed',
				__( 'Failed to save A/B test.', 'ugcify' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'A/B test created successfully.', 'ugcify' ),
				'data'    => array(
					'item' => $this->enrich_item( $item ),
				),
			)
		);
	}

	/**
	 * Delete an A/B test.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ) {
		$id      = sanitize_text_field( (string) $request->get_param( 'id' ) );
		$storage = $this->get_storage();
		$items   = $storage['items'];

		if ( '' === $id ) {
			return new WP_Error(
				'invalid_ab_test_id',
				__( 'Invalid A/B test ID.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$next_items = array_values(
			array_filter(
				$items,
				static function( $item ) use ( $id ) {
					return ! isset( $item['id'] ) || (string) $item['id'] !== $id;
				}
			)
		);

		if ( count( $next_items ) === count( $items ) ) {
			return new WP_Error(
				'ab_test_not_found',
				__( 'A/B test not found.', 'ugcify' ),
				array( 'status' => 404 )
			);
		}

		$storage['items'] = $next_items;
		$updated          = update_option( self::OPTION_NAME, $storage, true );

		if ( false === $updated && get_option( self::OPTION_NAME ) !== $storage ) {
			return new WP_Error(
				'delete_failed',
				__( 'Failed to delete A/B test.', 'ugcify' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'A/B test deleted successfully.', 'ugcify' ),
			)
		);
	}

	/**
	 * Update an A/B test.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_item( $request ) {
		$id      = sanitize_text_field( (string) $request->get_param( 'id' ) );
		$params  = $request->get_json_params();
		$params  = is_array( $params ) ? $params : array();
		$has_status_update = array_key_exists( 'status', $params );
		$has_winner_update = array_key_exists( 'winner', $params );
		$status  = $has_status_update ? sanitize_key( (string) $params['status'] ) : '';
		$winner  = $has_winner_update ? sanitize_key( (string) $params['winner'] ) : '';
		$storage = $this->get_storage();
		$items   = $storage['items'];

		if ( '' === $id ) {
			return new WP_Error(
				'invalid_ab_test_id',
				__( 'Invalid A/B test ID.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		if ( ! $has_status_update && ! $has_winner_update ) {
			return new WP_Error(
				'invalid_ab_test_update',
				__( 'No valid A/B test fields provided for update.', 'ugcify' ),
				array( 'status' => 422 )
			);
		}

		if ( $has_status_update && ! in_array( $status, array( 'running', 'paused' ), true ) ) {
			return new WP_Error(
				'invalid_ab_test_status',
				__( 'Invalid A/B test status.', 'ugcify' ),
				array( 'status' => 422 )
			);
		}

		if ( $has_winner_update && ! in_array( $winner, array( '', 'original', 'ugcify' ), true ) ) {
			return new WP_Error(
				'invalid_ab_test_winner',
				__( 'Invalid A/B test winner selection.', 'ugcify' ),
				array( 'status' => 422 )
			);
		}

		$target_item = null;
		foreach ( $items as $item ) {
			if ( isset( $item['id'] ) && (string) $item['id'] === $id ) {
				$target_item = $item;
				break;
			}
		}

		if ( null === $target_item ) {
			return new WP_Error(
				'ab_test_not_found',
				__( 'A/B test not found.', 'ugcify' ),
				array( 'status' => 404 )
			);
		}

		if (
			$has_status_update
			&&
			'running' === $status
			&& $this->has_running_test_for_product( $items, (int) ( $target_item['product_id'] ?? 0 ), $id )
		) {
			return new WP_Error(
				'ab_test_running_conflict',
				__( 'Another A/B test for this product is already running. Pause it before starting this one.', 'ugcify' ),
				array(
					'status' => 409,
					'fields' => array(
						'product' => __( 'Another A/B test for this product is already running. Pause it before starting this one.', 'ugcify' ),
					),
				)
			);
		}

		$found = false;
		foreach ( $items as &$item ) {
			if ( isset( $item['id'] ) && (string) $item['id'] === $id ) {
				if ( $has_status_update ) {
					$item['status'] = $status;
				}

				if ( $has_winner_update ) {
					$item['winner'] = $winner;
				}

				$found          = true;
				break;
			}
		}
		unset( $item );

		if ( ! $found ) {
			return new WP_Error(
				'ab_test_not_found',
				__( 'A/B test not found.', 'ugcify' ),
				array( 'status' => 404 )
			);
		}

		$storage['items'] = $items;
		$updated          = update_option( self::OPTION_NAME, $storage, true );

		if ( false === $updated && get_option( self::OPTION_NAME ) !== $storage ) {
			return new WP_Error(
				'update_failed',
				__( 'Failed to update A/B test.', 'ugcify' ),
				array( 'status' => 500 )
			);
		}

		$updated_item = null;
		foreach ( $items as $item ) {
			if ( isset( $item['id'] ) && (string) $item['id'] === $id ) {
				$updated_item = $this->enrich_item( $item );
				break;
			}
		}

		$message = __( 'A/B test updated successfully.', 'ugcify' );

		if ( $has_status_update && ! $has_winner_update ) {
			$message = 'running' === $status
				? __( 'A/B test started successfully.', 'ugcify' )
				: __( 'A/B test paused successfully.', 'ugcify' );
		} elseif ( $has_winner_update && ! $has_status_update ) {
			$message = '' === $winner
				? __( 'Winner declaration cleared successfully.', 'ugcify' )
				: __( 'Winner declared successfully.', 'ugcify' );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => $message,
				'data'    => array(
					'item' => $updated_item,
				),
			)
		);
	}

	/**
	 * Validate creation payload.
	 *
	 * @param array $params Request params.
	 * @return array|WP_Error
	 */
	private function validate_payload( array $params ) {
		$fields      = array();
		$tab_key     = sanitize_key( isset( $params['tab_key'] ) ? $params['tab_key'] : '' );
		$product_id  = isset( $params['product_id'] ) ? absint( $params['product_id'] ) : 0;
		$test_name   = sanitize_text_field( isset( $params['test_name'] ) ? wp_unslash( $params['test_name'] ) : '' );
		$test_type   = isset( self::TEST_TYPE_MAP[ $tab_key ] ) ? self::TEST_TYPE_MAP[ $tab_key ] : '';
		$product     = $product_id ? get_post( $product_id ) : null;
		$product_img = $product_id ? get_the_post_thumbnail_url( $product_id, 'thumbnail' ) : '';

		if ( empty( $test_type ) ) {
			$fields['activeTab'] = __( 'Invalid A/B testing type.', 'ugcify' );
		}

		if ( $product_id < 1 || ! $product || 'product' !== $product->post_type ) {
			$fields['product'] = __( 'Please select a valid WooCommerce product.', 'ugcify' );
		}

		if ( '' === trim( $test_name ) ) {
			$fields['testName'] = __( 'Test name is required.', 'ugcify' );
		}

		if ( ! $product_img ) {
			$fields['variation'] = __( 'The selected product must have an original product image.', 'ugcify' );
		}

		$traffic_distribution = $this->sanitize_traffic_distribution(
			isset( $params['traffic_distribution'] ) && is_array( $params['traffic_distribution'] )
				? $params['traffic_distribution']
				: array()
		);

		if ( is_wp_error( $traffic_distribution ) ) {
			$fields = array_merge( $fields, $traffic_distribution->get_error_data()['fields'] ?? array() );
		}

		$variation_defaults = isset( $params['variation_defaults'] ) && is_array( $params['variation_defaults'] )
			? $params['variation_defaults']
			: array();
		$normalized_variation2_images = array();
		$gallery_layout               = 'grid';
		$gallery_distribution_mode    = 'global';
		$ugcify_position                 = 'before_related_products';

		if ( 'image' === $tab_key ) {
			$approved_images    = $product_id ? $this->get_approved_ugcify_images_for_product( $product_id ) : array();
			$product_images     = $product_id ? $this->get_product_images_for_product( $product_id ) : array();
			$gallery_count      = $product_id ? $this->get_product_gallery_count_for_product( $product_id ) : 0;
			$variation2_images  = $this->normalize_input_variation2_images( $variation_defaults );
			$seen_variation2_urls = array();

			if ( empty( $variation2_images ) ) {
				$fields['variation'] = __( 'Please choose at least one image for Variation 2.', 'ugcify' );
			} else {
				foreach ( $variation2_images as $variation2_image ) {
					$image_url = isset( $variation2_image['url'] ) ? esc_url_raw( (string) $variation2_image['url'] ) : '';
					if ( '' === $image_url ) {
						continue;
					}

					if ( isset( $seen_variation2_urls[ $image_url ] ) ) {
						continue;
					}

					if ( in_array( $image_url, $approved_images, true ) ) {
						$source = 'ugcify';
					} elseif ( in_array( $image_url, $product_images, true ) ) {
						$source = 'product';
					} else {
						$fields['variation'] = __( 'One or more selected Variation 2 images are no longer valid for this product.', 'ugcify' );
						continue;
					}

					$seen_variation2_urls[ $image_url ] = true;
					$normalized_variation2_images[]     = array(
						'url'    => $image_url,
						'source' => $source,
					);
				}
			}

			if ( empty( $normalized_variation2_images ) ) {
				$fields['variation'] = __( 'Please choose at least one valid image for Variation 2.', 'ugcify' );
			} elseif ( 0 === $gallery_count ) {
				if ( 1 !== count( $normalized_variation2_images ) ) {
					$fields['variation'] = __( 'This product has no gallery images. Please choose exactly 1 UGC image for Variation 2.', 'ugcify' );
				} elseif ( 'ugcify' !== $normalized_variation2_images[0]['source'] ) {
					$fields['variation'] = __( 'This product has no gallery images. Variation 2 must use a UGC image only.', 'ugcify' );
				}
			} else {
				$expected_count = 1 + $gallery_count;
				if ( count( $normalized_variation2_images ) !== $expected_count ) {
					$fields['variation'] = sprintf(
						/* translators: %1$d: expected total images, %2$d: gallery images count */
						__( 'Variation 2 requires exactly %1$d images: 1 featured UGC image + %2$d gallery image(s).', 'ugcify' ),
						$expected_count,
						$gallery_count
					);
				} elseif ( 'ugcify' !== $normalized_variation2_images[0]['source'] ) {
					$fields['variation'] = __( 'The featured Variation 2 image must be selected from UGC.', 'ugcify' );
				}
			}
		} elseif ( 'gallery' === $tab_key ) {
			$gallery_layout = sanitize_key( isset( $variation_defaults['gallery_layout'] ) ? (string) $variation_defaults['gallery_layout'] : 'grid' );
			if ( ! in_array( $gallery_layout, array( 'grid', 'masonry', 'slider' ), true ) ) {
				$gallery_layout         = 'grid';
				$fields['galleryLayout'] = __( 'Please select a valid gallery layout.', 'ugcify' );
			}

			$gallery_distribution_mode = sanitize_key( isset( $variation_defaults['gallery_distribution_mode'] ) ? (string) $variation_defaults['gallery_distribution_mode'] : 'global' );
			if ( ! in_array( $gallery_distribution_mode, array( 'global', 'custom' ), true ) ) {
				$gallery_distribution_mode = 'global';
			}
		} elseif ( 'ugcify-position' === $tab_key ) {
			$ugcify_position = sanitize_key( isset( $variation_defaults['ugcify_position'] ) ? (string) $variation_defaults['ugcify_position'] : 'before_related_products' );

			if ( ! in_array( $ugcify_position, array( 'before_related_products', 'after_related_products' ), true ) ) {
				$ugcify_position = 'before_related_products';
				$fields['ugcPosition'] = __( 'Please select a valid custom UGC position.', 'ugcify' );
			}
		}

		if ( ! empty( $fields ) ) {
			return new WP_Error(
				'invalid_ab_test',
				__( 'Please fix the highlighted A/B Testing fields.', 'ugcify' ),
				array(
					'status' => 422,
					'fields' => $fields,
				)
			);
		}

		return array(
			'item' => array(
				'id'                   => wp_generate_uuid4(),
				'product_id'           => $product_id,
				'test_name'            => $test_name,
				'created_at'           => gmdate( 'c' ),
				'status'               => 'paused',
				'winner'               => '',
				'test_type'            => $test_type,
				'tab_key'              => $tab_key,
				'traffic_distribution' => $traffic_distribution,
				'variation_defaults'   => array(
					'original_image'            => esc_url_raw( $product_img ),
					'ugcify_image'                 => ! empty( $normalized_variation2_images ) ? $normalized_variation2_images[0]['url'] : '',
					'variation2_images'         => $normalized_variation2_images,
					'gallery_layout'            => $gallery_layout,
					'gallery_distribution_mode' => $gallery_distribution_mode,
					'ugcify_position'              => $ugcify_position,
				),
			),
		);
	}

	/**
	 * Normalize variation2 image input from request payload.
	 *
	 * @param array $variation_defaults Variation defaults payload.
	 * @return array<int,array<string,string>>
	 */
	private function normalize_input_variation2_images( array $variation_defaults ) {
		$images = array();

		if ( isset( $variation_defaults['variation2_images'] ) && is_array( $variation_defaults['variation2_images'] ) ) {
			foreach ( $variation_defaults['variation2_images'] as $variation_image ) {
				if ( is_string( $variation_image ) ) {
					$image_url = esc_url_raw( $variation_image );
					$source    = '';
				} elseif ( is_array( $variation_image ) ) {
					$image_url = '';
					if ( ! empty( $variation_image['url'] ) ) {
						$image_url = esc_url_raw( $variation_image['url'] );
					} elseif ( ! empty( $variation_image['src'] ) ) {
						$image_url = esc_url_raw( $variation_image['src'] );
					}

					$source = isset( $variation_image['source'] ) ? sanitize_key( (string) $variation_image['source'] ) : '';
				} else {
					$image_url = '';
					$source    = '';
				}

				if ( '' !== $image_url ) {
					$images[] = array(
						'url'    => $image_url,
						'source' => $source,
					);
				}
			}
		}

		if ( empty( $images ) && ! empty( $variation_defaults['ugcify_image'] ) ) {
			$legacy_image = esc_url_raw( (string) $variation_defaults['ugcify_image'] );
			if ( '' !== $legacy_image ) {
				$images[] = array(
					'url'    => $legacy_image,
					'source' => 'ugcify',
				);
			}
		}

		return $images;
	}

	/**
	 * Check whether a product already has a running A/B test.
	 *
	 * @param array  $items Stored A/B tests.
	 * @param int    $product_id Product ID.
	 * @param string $exclude_id Optional current test ID to exclude.
	 * @return bool
	 */
	private function has_running_test_for_product( array $items, $product_id, $exclude_id = '' ) {
		$product_id = absint( $product_id );

		if ( $product_id < 1 ) {
			return false;
		}

		foreach ( $items as $item ) {
			$item_id = isset( $item['id'] ) ? (string) $item['id'] : '';

			if ( '' !== $exclude_id && $item_id === $exclude_id ) {
				continue;
			}

			if (
				isset( $item['product_id'], $item['status'] )
				&& (int) $item['product_id'] === $product_id
				&& 'running' === sanitize_key( (string) $item['status'] )
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Sanitize traffic distribution values.
	 *
	 * @param array $distribution Raw distribution.
	 * @return array|WP_Error
	 */
	private function sanitize_traffic_distribution( array $distribution ) {
		$fields       = array();
		$original_raw = isset( $distribution['original'] ) ? (string) $distribution['original'] : '';
		$ugcify_raw      = isset( $distribution['ugcify'] ) ? (string) $distribution['ugcify'] : '';
		$original     = '' !== $original_raw && is_numeric( $original_raw ) ? (int) $original_raw : null;
		$ugcify          = '' !== $ugcify_raw && is_numeric( $ugcify_raw ) ? (int) $ugcify_raw : null;

		if ( null === $original ) {
			$fields['originalTrafficShare'] = __( 'Original traffic percentage is required.', 'ugcify' );
		}

		if ( null === $ugcify ) {
			$fields['ugcTrafficShare'] = __( 'UGC traffic percentage is required.', 'ugcify' );
		}

		if ( null !== $original && ( $original < 0 || $original > 100 ) ) {
			$fields['originalTrafficShare'] = __( 'Original traffic percentage must be between 0 and 100.', 'ugcify' );
		}

		if ( null !== $ugcify && ( $ugcify < 0 || $ugcify > 100 ) ) {
			$fields['ugcTrafficShare'] = __( 'UGC traffic percentage must be between 0 and 100.', 'ugcify' );
		}

		if ( empty( $fields ) && (int) $original + (int) $ugcify !== 100 ) {
			$fields['trafficDistribution'] = __( 'Traffic distribution must total 100%.', 'ugcify' );
		}

		if ( ! empty( $fields ) ) {
			return new WP_Error(
				'invalid_traffic_distribution',
				__( 'Invalid traffic distribution.', 'ugcify' ),
				array(
					'status' => 422,
					'fields' => $fields,
				)
			);
		}

		return array(
			'original' => (int) $original,
			'ugcify'      => (int) $ugcify,
		);
	}

	/**
	 * Get approved UGC images for a product.
	 *
	 * @param int $product_id Product ID.
	 * @return array<int,string>
	 */
	private function get_approved_ugcify_images_for_product( $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id < 1 ) {
			return array();
		}

		$approved_images = array();
		$seen            = array();
		$total           = (int) $this->review_repository->count(
			array(
				'product_id' => $product_id,
				'status'     => 'approved',
				'has_image'  => true,
			)
		);
		$pages           = max( 1, (int) ceil( $total / self::REVIEW_PAGE_SIZE ) );

		for ( $page = 1; $page <= $pages; $page++ ) {
			$reviews = $this->review_repository->query(
				array(
					'product_id' => $product_id,
					'status'     => 'approved',
					'has_image'  => true,
					'page'       => $page,
					'per_page'   => self::REVIEW_PAGE_SIZE,
				)
			);

			foreach ( $reviews as $review ) {
				$images = $this->review_meta->get_meta( $review->id, 'images', true );
				foreach ( $this->extract_image_urls( $images ) as $image_url ) {
					if ( isset( $seen[ $image_url ] ) ) {
						continue;
					}

					$seen[ $image_url ] = true;
					$approved_images[]  = $image_url;
				}
			}
		}

		return $approved_images;
	}

	/**
	 * Get featured + gallery product images for a product.
	 *
	 * @param int $product_id Product ID.
	 * @return array<int,string>
	 */
	private function get_product_images_for_product( $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id < 1 || ! function_exists( 'wc_get_product' ) ) {
			return array();
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array();
		}

		$image_ids = array();
		$main_id   = (int) $product->get_image_id();
		if ( $main_id > 0 ) {
			$image_ids[] = $main_id;
		}

		$gallery_ids = $product->get_gallery_image_ids();
		if ( is_array( $gallery_ids ) ) {
			foreach ( $gallery_ids as $gallery_id ) {
				$gallery_id = (int) $gallery_id;
				if ( $gallery_id > 0 ) {
					$image_ids[] = $gallery_id;
				}
			}
		}

		$images = array();
		$seen   = array();
		foreach ( array_values( array_unique( $image_ids ) ) as $image_id ) {
			$image_url = wp_get_attachment_image_url( $image_id, 'large' );
			if ( ! $image_url ) {
				$image_url = wp_get_attachment_image_url( $image_id, 'full' );
			}

			$image_url = $image_url ? esc_url_raw( $image_url ) : '';
			if ( ! $image_url || isset( $seen[ $image_url ] ) ) {
				continue;
			}

			$seen[ $image_url ] = true;
			$images[]           = $image_url;
		}

		return $images;
	}

	/**
	 * Get WooCommerce gallery image count for a product (excluding featured image).
	 *
	 * @param int $product_id Product ID.
	 * @return int
	 */
	private function get_product_gallery_count_for_product( $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id < 1 || ! function_exists( 'wc_get_product' ) ) {
			return 0;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return 0;
		}

		$gallery_ids = $product->get_gallery_image_ids();
		if ( ! is_array( $gallery_ids ) ) {
			return 0;
		}

		return count( array_filter( array_map( 'absint', $gallery_ids ) ) );
	}

	/**
	 * Normalize stored variation defaults for backward compatibility.
	 *
	 * @param array $item Stored item.
	 * @return array
	 */
	private function normalize_variation_defaults( array $item ) {
		$variation_defaults = isset( $item['variation_defaults'] ) && is_array( $item['variation_defaults'] )
			? $item['variation_defaults']
			: array();

		$normalized_images = array();
		$seen             = array();
		if ( isset( $variation_defaults['variation2_images'] ) && is_array( $variation_defaults['variation2_images'] ) ) {
			foreach ( $variation_defaults['variation2_images'] as $variation_image ) {
				if ( is_array( $variation_image ) && ! empty( $variation_image['url'] ) ) {
					$image_url = esc_url_raw( $variation_image['url'] );
					$source    = isset( $variation_image['source'] ) ? sanitize_key( (string) $variation_image['source'] ) : '';
				} elseif ( is_string( $variation_image ) ) {
					$image_url = esc_url_raw( $variation_image );
					$source    = '';
				} else {
					$image_url = '';
					$source    = '';
				}

				if ( '' === $image_url || isset( $seen[ $image_url ] ) ) {
					continue;
				}

				$seen[ $image_url ]   = true;
				$normalized_images[]  = array(
					'url'    => $image_url,
					'source' => in_array( $source, array( 'ugcify', 'product' ), true ) ? $source : '',
				);
			}
		}

		if ( empty( $normalized_images ) && ! empty( $variation_defaults['ugcify_image'] ) ) {
			$legacy_image = esc_url_raw( (string) $variation_defaults['ugcify_image'] );
			if ( '' !== $legacy_image ) {
				$normalized_images[] = array(
					'url'    => $legacy_image,
					'source' => 'ugcify',
				);
			}
		}

		if ( ! empty( $normalized_images ) && empty( $variation_defaults['ugcify_image'] ) ) {
			$variation_defaults['ugcify_image'] = $normalized_images[0]['url'];
		}

		$ugcify_position = isset( $variation_defaults['ugcify_position'] )
			? sanitize_key( (string) $variation_defaults['ugcify_position'] )
			: 'before_related_products';
		if ( ! in_array( $ugcify_position, array( 'before_related_products', 'after_related_products' ), true ) ) {
			$ugcify_position = 'before_related_products';
		}
		$variation_defaults['ugcify_position'] = $ugcify_position;

		$variation_defaults['variation2_images'] = $normalized_images;

		return $variation_defaults;
	}

	/**
	 * Extract image URLs from serialized review images meta.
	 *
	 * @param mixed $images Images meta value.
	 * @return array<int,string>
	 */
	private function extract_image_urls( $images ) {
		$urls = array();

		if ( is_string( $images ) ) {
			$image_url = esc_url_raw( $images );
			return $image_url ? array( $image_url ) : array();
		}

		if ( ! is_array( $images ) ) {
			return $urls;
		}

		foreach ( $images as $image ) {
			if ( is_string( $image ) ) {
				$image_url = esc_url_raw( $image );
			} elseif ( is_array( $image ) ) {
				$image_url = '';
				if ( ! empty( $image['url'] ) ) {
					$image_url = esc_url_raw( $image['url'] );
				} elseif ( ! empty( $image['src'] ) ) {
					$image_url = esc_url_raw( $image['src'] );
				} elseif ( ! empty( $image['thumbnail'] ) ) {
					$image_url = esc_url_raw( $image['thumbnail'] );
				}
			} else {
				$image_url = '';
			}

			if ( $image_url ) {
				$urls[] = $image_url;
			}
		}

		return $urls;
	}

	/**
	 * Get normalized storage payload.
	 *
	 * @return array
	 */
	private function get_storage() {
		$defaults = array(
			'version' => self::STORAGE_VERSION,
			'items'   => array(),
		);
		$stored   = get_option( self::OPTION_NAME, $defaults );

		if ( ! is_array( $stored ) ) {
			return $defaults;
		}

		$stored['version'] = isset( $stored['version'] ) ? (int) $stored['version'] : self::STORAGE_VERSION;
		$stored['items']   = isset( $stored['items'] ) && is_array( $stored['items'] ) ? array_values( $stored['items'] ) : array();

		return wp_parse_args( $stored, $defaults );
	}

	/**
	 * Enrich stored item for admin table display.
	 *
	 * @param array $item Stored item.
	 * @return array
	 */
	private function enrich_item( array $item ) {
		$product_id        = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
		$product_title     = $product_id ? get_the_title( $product_id ) : '';
		$product_thumbnail = $product_id ? get_the_post_thumbnail_url( $product_id, 'thumbnail' ) : '';

		$variation_defaults = $this->normalize_variation_defaults( $item );
		$analytics          = $this->get_item_analytics_summary( $item );

		return array(
			'id'                   => isset( $item['id'] ) ? (string) $item['id'] : '',
			'product_id'           => $product_id,
			'product_name'         => $product_title ?: __( '(Deleted product)', 'ugcify' ),
			'product_thumbnail'    => $product_thumbnail ?: '',
			'test_name'            => isset( $item['test_name'] ) ? (string) $item['test_name'] : '',
			'created_at'           => isset( $item['created_at'] ) ? (string) $item['created_at'] : '',
			'status'               => isset( $item['status'] ) ? (string) $item['status'] : 'running',
			'winner'               => isset( $item['winner'] ) ? (string) $item['winner'] : '',
			'test_type'            => isset( $item['test_type'] ) ? (string) $item['test_type'] : '',
			'tab_key'              => isset( $item['tab_key'] ) ? (string) $item['tab_key'] : '',
			'traffic_distribution' => isset( $item['traffic_distribution'] ) && is_array( $item['traffic_distribution'] ) ? $item['traffic_distribution'] : array(),
			'variation_defaults'   => $variation_defaults,
			'analytics'            => $analytics,
		);
	}

	/**
	 * Build report analytics payload for an A/B test item.
	 *
	 * @param array $item Stored item.
	 * @return array<string,mixed>
	 */
	private function get_item_analytics_summary( array $item ) {
		$test_id = isset( $item['id'] ) ? sanitize_key( (string) $item['id'] ) : '';
		$tab_key = isset( $item['tab_key'] ) ? sanitize_key( (string) $item['tab_key'] ) : '';
		$test_type = isset( $item['test_type'] ) ? strtolower( sanitize_text_field( (string) $item['test_type'] ) ) : '';
		$is_layout_test = in_array( $tab_key, array( 'gallery', 'ugcify-position' ), true ) || in_array( $test_type, array( 'layout', 'position' ), true );
		$price_decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		$currency_symbol_raw = function_exists( 'get_woocommerce_currency_symbol' ) ? (string) get_woocommerce_currency_symbol() : '$';
		$currency_symbol = html_entity_decode( wp_strip_all_tags( $currency_symbol_raw ), ENT_QUOTES, 'UTF-8' );
		$currency_symbol = str_replace( "\xc2\xa0", ' ', $currency_symbol );
		$currency_symbol = trim( $currency_symbol );
		if ( '' === $currency_symbol ) {
			$currency_symbol = '$';
		}

		$summary = array(
			'updated_at' => '',
			'currency_symbol' => $currency_symbol,
			'variants'   => array(
				'original' => $this->build_empty_analytics_variant_summary( 'original', $item, $is_layout_test ),
				'ugcify'      => $this->build_empty_analytics_variant_summary( 'ugcify', $item, $is_layout_test ),
			),
		);

		if ( '' === $test_id ) {
			return $summary;
		}

		$analytics_storage = get_option(
			self::ANALYTICS_OPTION_NAME,
			array(
				'tests' => array(),
			)
		);

		if ( ! is_array( $analytics_storage ) ) {
			return $summary;
		}

		$tests = isset( $analytics_storage['tests'] ) && is_array( $analytics_storage['tests'] )
			? $analytics_storage['tests']
			: array();

		$test_analytics = isset( $tests[ $test_id ] ) && is_array( $tests[ $test_id ] )
			? $tests[ $test_id ]
			: array();

		if ( empty( $test_analytics ) ) {
			return $summary;
		}

		$summary['updated_at'] = isset( $test_analytics['updated_at'] ) ? (string) $test_analytics['updated_at'] : '';
		$variants              = isset( $test_analytics['variants'] ) && is_array( $test_analytics['variants'] )
			? $test_analytics['variants']
			: array();

		foreach ( array( 'original', 'ugcify' ) as $variant_key ) {
			$variant_metrics = isset( $variants[ $variant_key ] ) && is_array( $variants[ $variant_key ] )
				? $variants[ $variant_key ]
				: array();

			$shop_clicks = isset( $variant_metrics['shop_product_clicks'] ) ? absint( $variant_metrics['shop_product_clicks'] ) : 0;
			$page_visits = isset( $variant_metrics['product_page_visits'] ) ? absint( $variant_metrics['product_page_visits'] ) : 0;
			$visits      = max( $shop_clicks, $page_visits );

			$conversions = isset( $variant_metrics['conversion_count'] ) ? absint( $variant_metrics['conversion_count'] ) : 0;
			$add_to_cart_shop = isset( $variant_metrics['add_to_cart_shop_count'] ) ? absint( $variant_metrics['add_to_cart_shop_count'] ) : 0;
			$add_to_cart_product = isset( $variant_metrics['add_to_cart_product_page_count'] ) ? absint( $variant_metrics['add_to_cart_product_page_count'] ) : 0;
			$add_to_cart_modal = isset( $variant_metrics['add_to_cart_modal_count'] ) ? absint( $variant_metrics['add_to_cart_modal_count'] ) : 0;
			$add_to_cart_total = $add_to_cart_shop + $add_to_cart_product + $add_to_cart_modal;
			$conversion_revenue = isset( $variant_metrics['conversion_revenue_total'] ) ? (float) $variant_metrics['conversion_revenue_total'] : 0.0;

			if ( $is_layout_test ) {
				$conversion_rate = 0;
				if ( $add_to_cart_total > 0 ) {
					$conversion_rate = round( ( $conversions / $add_to_cart_total ) * 100, 1 );
				}

				$normalized_revenue = function_exists( 'wc_format_decimal' )
					? (float) wc_format_decimal( $conversion_revenue, $price_decimals )
					: (float) round( $conversion_revenue, $price_decimals );

				$summary['variants'][ $variant_key ] = array(
					'variant'             => $variant_key,
					'add_to_cart_count'   => $add_to_cart_total,
					'orders'              => $conversions,
					'revenue'             => $normalized_revenue,
					'conversion_rate'     => $conversion_rate,
					'is_winner'           => isset( $item['winner'] ) && (string) $item['winner'] === $variant_key,
				);
				continue;
			}

			$conversion_rate = 0;
			if ( $visits > 0 ) {
				$conversion_rate = round( ( $conversions / $visits ) * 100, 1 );
			}

			$summary['variants'][ $variant_key ] = array(
				'variant'           => $variant_key,
				'visits'            => $visits,
				'add_to_cart_count' => $add_to_cart_total,
				'conversions'       => $conversions,
				'conversion_rate'   => $conversion_rate,
				'is_winner'         => isset( $item['winner'] ) && (string) $item['winner'] === $variant_key,
			);
		}

		return $summary;
	}

	/**
	 * Build an empty analytics summary for a variant.
	 *
	 * @param string $variant_key Variant key.
	 * @param array  $item Stored item.
	 * @param bool   $is_layout_test Whether the test is layout/gallery.
	 * @return array<string,mixed>
	 */
	private function build_empty_analytics_variant_summary( $variant_key, array $item, $is_layout_test = false ) {
		if ( $is_layout_test ) {
			return array(
				'variant'           => $variant_key,
				'add_to_cart_count' => 0,
				'orders'            => 0,
				'revenue'           => 0,
				'conversion_rate'   => 0,
				'is_winner'         => isset( $item['winner'] ) && (string) $item['winner'] === $variant_key,
			);
		}

		return array(
			'variant'           => $variant_key,
			'visits'            => 0,
			'add_to_cart_count' => 0,
			'conversions'       => 0,
			'conversion_rate'   => 0,
			'is_winner'         => isset( $item['winner'] ) && (string) $item['winner'] === $variant_key,
		);
	}
}
