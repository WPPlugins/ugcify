<?php
/**
 * Product Linker REST API Controller.
 *
 * @package Ugcify\Admin\API
 */

namespace Ugcify\Admin\API;

use Ugcify\Database\ReviewRepository;
use Ugcify\Review\ReviewValidator;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Class LinkerAPI
 */
class LinkerAPI extends WP_REST_Controller {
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
	protected $rest_base = 'linker';

	/**
	 * Review repository.
	 *
	 * @var ReviewRepository
	 */
	private $repository;

	/**
	 * Review validator.
	 *
	 * @var ReviewValidator
	 */
	private $validator;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->repository = new ReviewRepository();
		$this->validator  = new ReviewValidator();
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/products',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'search_products' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/reviews/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_review_link' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'id' => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						),
					),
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

		return true;
	}

	/**
	 * Search WooCommerce products.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function search_products( $request ) {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return new WP_Error(
				'woocommerce_required',
				__( 'WooCommerce is required for product search.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$query = sanitize_text_field( (string) $request->get_param( 'q' ) );
		$limit = max( 1, min( 20, (int) $request->get_param( 'limit' ) ?: 10 ) );

		$products = wc_get_products(
			array(
				'status' => array( 'publish' ),
				'limit'  => $limit,
				'return' => 'objects',
				's'      => $query,
			)
		);

		$items = array();
		foreach ( $products as $product ) {
			if ( ! $product ) {
				continue;
			}

			$items[] = array(
				'id'         => $product->get_id(),
				'title'      => $product->get_name(),
				'url'        => get_permalink( $product->get_id() ),
				'thumbnail'  => get_the_post_thumbnail_url( $product->get_id(), 'thumbnail' ),
				'product_images' => $this->get_product_images( $product->get_id() ),
				'gallery_image_count' => $this->get_gallery_image_count( $product->get_id() ),
				'price_html' => $product->get_price_html(),
			);
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => $items,
			),
			200
		);
	}

	/**
	 * Link a review to a product and update review status.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_review_link( $request ) {
		$review_id = (int) $request->get_param( 'id' );
		$data      = $request->get_json_params();
		$data      = is_array( $data ) ? $data : array();

		$review = $this->repository->find( $review_id );
		if ( ! $review ) {
			return new WP_Error(
				'review_not_found',
				__( 'Review not found.', 'ugcify' ),
				array( 'status' => 404 )
			);
		}

		$product_id = isset( $data['product_id'] ) ? absint( $data['product_id'] ) : 0;
		if ( $product_id < 1 ) {
			return new WP_Error(
				'invalid_product_id',
				__( 'A valid product ID is required.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		if ( ! function_exists( 'wc_get_product' ) || ! wc_get_product( $product_id ) ) {
			return new WP_Error(
				'product_not_found',
				__( 'Selected product does not exist.', 'ugcify' ),
				array( 'status' => 404 )
			);
		}

		$next_status = isset( $data['status'] ) ? sanitize_key( (string) $data['status'] ) : '';
		if ( '' === $next_status ) {
			$next_status = 'approved';
		}

		$validation = $this->validator->validate_status( $next_status );
		if ( is_wp_error( $validation ) ) {
			return new WP_Error(
				$validation->get_error_code(),
				$validation->get_error_message(),
				array( 'status' => 400 )
			);
		}

		$result = $this->repository->update(
			$review_id,
			array(
				'product_id' => $product_id,
				'status'     => $next_status,
			)
		);

		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				$result->get_error_code(),
				$result->get_error_message(),
				array( 'status' => 500 )
			);
		}

		$updated_review = $this->repository->find( $review_id );
		$product        = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		$review_data    = $updated_review ? $updated_review->to_array() : array();
		if ( $product ) {
			$review_data['product'] = array(
				'id'         => $product->get_id(),
				'title'      => $product->get_name(),
				'url'        => get_permalink( $product->get_id() ),
				'thumbnail'  => get_the_post_thumbnail_url( $product->get_id(), 'thumbnail' ),
				'product_images' => $this->get_product_images( $product->get_id() ),
				'gallery_image_count' => $this->get_gallery_image_count( $product->get_id() ),
				'price_html' => $product->get_price_html(),
			);
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Product linked to review successfully.', 'ugcify' ),
				'data'    => $review_data,
			),
			200
		);
	}

	/**
	 * Get normalized featured + gallery product images.
	 *
	 * @param int $product_id Product ID.
	 * @return array<int,string>
	 */
	private function get_product_images( $product_id ) {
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
	 * Get WooCommerce gallery image count (excluding featured image).
	 *
	 * @param int $product_id Product ID.
	 * @return int
	 */
	private function get_gallery_image_count( $product_id ) {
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
}
