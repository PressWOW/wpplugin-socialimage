<?php
/**
 * Regenerate REST controller.
 *
 * @package PressWOW\SocialImage\REST
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\REST;

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Services\Image_Generator;
use PressWOW\SocialImage\Services\Template_Service;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST API endpoint for batch regeneration of social images.
 */
class Regenerate_Controller extends WP_REST_Controller {

	use REST_Controller_Trait;

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'pwsocimg/v1';

	/**
	 * Maximum posts per batch.
	 */
	private const BATCH_SIZE = 5;

	/**
	 * Constructor.
	 *
	 * @param Image_Generator     $image_generator  Image generator service.
	 * @param Template_Service    $template_service Template service.
	 * @param Settings_Repository $settings         Settings repository.
	 */
	public function __construct(
		private Image_Generator $image_generator,
		private Template_Service $template_service,
		private Settings_Repository $settings = new Settings_Repository()
	) {}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/regenerate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'regenerate_batch' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
				'args'                => array(
					'post_types' => array(
						'type'              => 'array',
						'validate_callback' => 'rest_validate_request_arg',
						'items'             => array(
							'type' => 'string',
						),
					),
					'offset'     => array(
						'type'              => 'integer',
						'minimum'           => 0,
						'default'           => 0,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Regenerate a batch of social images.
	 *
	 * Expects JSON body: { post_types: string[], offset: int }
	 * Returns per-post results with links for the log display.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function regenerate_batch( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$post_types = $request->get_param( 'post_types' );
		$offset     = max( 0, (int) ( $request->get_param( 'offset' ) ?? 0 ) );

		if ( empty( $post_types ) || ! is_array( $post_types ) ) {
			return $this->error( 'missing_post_types', __( 'Please select at least one post type.', 'presswow-socialimage' ) );
		}

		// Sanitize and validate post types against registered types.
		$sanitized_types = array();
		foreach ( $post_types as $post_type ) {
			if ( is_scalar( $post_type ) ) {
				$sanitized_types[] = sanitize_key( (string) $post_type );
			}
		}
		$post_types = array_values( array_unique( array_filter( $sanitized_types, 'post_type_exists' ) ) );

		if ( empty( $post_types ) ) {
			return $this->error( 'invalid_post_types', __( 'None of the selected post types are registered.', 'presswow-socialimage' ) );
		}

		$post_types = array_values(
			array_filter(
				$post_types,
				fn( string $post_type ): bool => $this->settings->is_post_type_active( $post_type )
			)
		);

		if ( empty( $post_types ) ) {
			return $this->error( 'inactive_post_types', __( 'Social images are disabled for the selected post types.', 'presswow-socialimage' ) );
		}

		// Count total posts.
		$total = $this->count_posts( $post_types );

		// Get batch of posts.
		$posts = get_posts(
			array(
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => self::BATCH_SIZE,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		$results = array();

		foreach ( $posts as $post_id ) {
			$post_id = (int) $post_id;
			$post    = get_post( $post_id );
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$entry = array(
				'id'       => $post_id,
				'title'    => get_the_title( $post_id ),
				'edit_url' => get_edit_post_link( $post_id, 'raw' ),
				'view_url' => get_permalink( $post_id ),
				'status'   => 'skipped',
				'reason'   => '',
			);

			$template_id = $this->template_service->get_template_for_post( $post_id, $post->post_type );
			if ( ! $template_id ) {
				$entry['reason'] = __( 'No template assigned', 'presswow-socialimage' );
				$results[]       = $entry;
				continue;
			}

			// Check if the template uses a featured image layer.
			$has_featured = $this->template_has_featured_image( $template_id );
			$has_thumb    = has_post_thumbnail( $post_id );

			if ( $has_featured && ! $has_thumb ) {
				$entry['reason'] = __( 'No featured image', 'presswow-socialimage' );
				$results[]       = $entry;
				continue;
			}

			try {
				$result = $this->image_generator->generate( $post_id, $template_id );
				if ( false === $result ) {
					$entry['status'] = 'error';
					$entry['reason'] = __( 'Generation failed', 'presswow-socialimage' );
				} else {
					$entry['status'] = 'generated';
				}
			} catch ( \Throwable $e ) {
				$entry['status'] = 'error';
				$entry['reason'] = __( 'Generation failed', 'presswow-socialimage' );
			}

			$results[] = $entry;
		}

		$batch_count = count( $posts );
		$new_offset  = $offset + $batch_count;
		$done        = 0 === $batch_count || $batch_count < self::BATCH_SIZE || $new_offset >= $total;

		return new WP_REST_Response(
			array(
				'processed' => $new_offset,
				'total'     => $total,
				'done'      => $done,
				'results'   => $results,
			)
		);
	}

	/**
	 * Check if a template has a featured_image layer.
	 *
	 * @param int $template_id Template post ID.
	 * @return bool
	 */
	private function template_has_featured_image( int $template_id ): bool {
		$template = $this->template_service->get_template( $template_id );
		if ( ! $template ) {
			return false;
		}

		foreach ( $template['config']['layers'] ?? array() as $layer ) {
			if ( 'featured_image' === ( $layer['type'] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Count published posts across given post types.
	 *
	 * @param array<string> $post_types Post type slugs.
	 * @return int Total count.
	 */
	private function count_posts( array $post_types ): int {
		$total = 0;
		foreach ( $post_types as $pt ) {
			$counts = wp_count_posts( $pt );
			$total += (int) ( $counts->publish ?? 0 );
		}
		return $total;
	}
}
