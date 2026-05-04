<?php
/**
 * Product Tags REST API Controller.
 *
 * @package Ugcify\Admin\API
 */

namespace Ugcify\Admin\API;

use Ugcify\Database\ProductTagRepository;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Class ProductTagsAPI
 */
class ProductTagsAPI extends WP_REST_Controller {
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
	protected $rest_base = 'tags';

	/**
	 * Repository.
	 *
	 * @var ProductTagRepository
	 */
	private $repository;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->repository = new ProductTagRepository();
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<media_id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_tags' ),
					'permission_callback' => '__return_true', // Public: frontend lightbox reads product tags for shoppable media.
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_tag' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<tag_id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_tag' ),
					'permission_callback' => array( $this, 'check_permission' ),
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
	 * Get tags by media ID.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_tags( $request ): WP_REST_Response {
		$media_id = absint( $request->get_param( 'media_id' ) );
		$tags     = $this->repository->get_by_media_id( $media_id );

		$tags = array_map(
			function ( array $tag ) {
				$tag['product'] = $this->build_product_payload( (int) $tag['product_id'] );
				return $tag;
			},
			$tags
		);

		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => $tags,
			),
			200
		);
	}

	/**
	 * Create tag.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_tag( $request ) {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();

		$media_id     = isset( $params['media_id'] ) ? absint( $params['media_id'] ) : 0;
		$product_id   = isset( $params['product_id'] ) ? absint( $params['product_id'] ) : 0;
		$x_coordinate = isset( $params['x_coordinate'] ) ? (float) $params['x_coordinate'] : -1.0;
		$y_coordinate = isset( $params['y_coordinate'] ) ? (float) $params['y_coordinate'] : -1.0;
		$custom_label = isset( $params['custom_label'] ) ? sanitize_text_field( (string) $params['custom_label'] ) : '';

		if ( $media_id < 1 ) {
			return new WP_Error(
				'invalid_media_id',
				__( 'A valid media ID is required.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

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

		if ( $x_coordinate < 0 || $x_coordinate > 100 || $y_coordinate < 0 || $y_coordinate > 100 ) {
			return new WP_Error(
				'invalid_coordinates',
				__( 'Coordinates must be between 0 and 100.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$tag = $this->repository->create( $media_id, $product_id, $x_coordinate, $y_coordinate, $custom_label );
		if ( is_wp_error( $tag ) ) {
			return new WP_Error(
				$tag->get_error_code(),
				$tag->get_error_message(),
				array( 'status' => 500 )
			);
		}

		$tag['product'] = $this->build_product_payload( (int) $tag['product_id'] );

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Product hotspot created.', 'ugcify' ),
				'data'    => $tag,
			),
			201
		);
	}

	/**
	 * Delete tag.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_tag( $request ) {
		$tag_id = absint( $request->get_param( 'tag_id' ) );
		if ( $tag_id < 1 ) {
			return new WP_Error(
				'invalid_tag_id',
				__( 'A valid tag ID is required.', 'ugcify' ),
				array( 'status' => 400 )
			);
		}

		$existing = $this->repository->find( $tag_id );
		if ( ! $existing ) {
			return new WP_Error(
				'tag_not_found',
				__( 'Product hotspot not found.', 'ugcify' ),
				array( 'status' => 404 )
			);
		}

		$deleted = $this->repository->delete( $tag_id );
		if ( is_wp_error( $deleted ) ) {
			return new WP_Error(
				$deleted->get_error_code(),
				$deleted->get_error_message(),
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Product hotspot deleted.', 'ugcify' ),
			),
			200
		);
	}

	/**
	 * Build public product payload.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string, mixed>|null
	 */
	private function build_product_payload( int $product_id ): ?array {
		if ( ! function_exists( 'wc_get_product' ) || $product_id < 1 ) {
			return null;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return null;
		}

		$payload = array(
			'id'         => $product->get_id(),
			'title'      => $product->get_name(),
			'url'        => get_permalink( $product->get_id() ),
			'permalink'  => get_permalink( $product->get_id() ),
			'thumbnail'  => get_the_post_thumbnail_url( $product->get_id(), 'thumbnail' ),
			'price_html' => $product->get_price_html(),
			'type'       => $product->get_type(),
		);

		// Add variations data for variable products
		if ( 'variable' === $product->get_type() ) {
			$variations        = array();
			$children          = $product->get_children();
			$product_attributes = $product->get_variation_attributes();
			$attribute_data    = array();

			// Build attribute structure with available options
			foreach ( $product_attributes as $attr_name => $attr_values ) {
				$taxonomy = str_replace( 'attribute_', '', $attr_name );
				$label    = wc_attribute_label( $taxonomy );
				
				$options = array();
				foreach ( $attr_values as $attr_value ) {
					$display_value = $attr_value;
					if ( taxonomy_exists( $taxonomy ) ) {
						$term = get_term_by( 'slug', $attr_value, $taxonomy );
						if ( $term ) {
							$display_value = $term->name;
						}
					}
					$options[] = array(
						'value' => $attr_value,
						'label' => $display_value,
					);
				}
				
				$attribute_data[] = array(
					'name'    => $attr_name,
					'label'   => $label,
					'options' => $options,
				);
			}

			if ( ! empty( $children ) ) {
				foreach ( $children as $variation_id ) {
					$variation = wc_get_product( $variation_id );
					if ( ! $variation ) {
						continue;
					}

					$attributes       = $variation->get_variation_attributes();
					$attributes_label = array();

					foreach ( $attributes as $attr_key => $attr_value ) {
						$taxonomy = str_replace( 'attribute_', '', $attr_key );
						if ( taxonomy_exists( $taxonomy ) ) {
							$term = get_term_by( 'slug', $attr_value, $taxonomy );
							if ( $term ) {
								$attr_value = $term->name;
							}
						}
						$attr_name          = wc_attribute_label( $taxonomy );
						$attributes_label[] = sprintf( '%s: %s', $attr_name, $attr_value );
					}

					$variations[] = array(
						'variation_id'     => $variation->get_id(),
						'attributes'       => $attributes,
						'attributes_label' => implode( ', ', $attributes_label ),
						'price_html'       => $variation->get_price_html(),
						'is_in_stock'      => $variation->is_in_stock(),
					);
				}
			}

			$payload['variation_attributes'] = $attribute_data;
			$payload['variations']           = $variations;
		}

		return $payload;
	}
}
