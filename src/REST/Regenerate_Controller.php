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

	protected $namespace = 'pwsocimg/v1';

	private const BATCH_SIZE = 5;

	public function __construct(
		private Image_Generator $image_generator,
		private Template_Service $template_service,
		private Settings_Repository $settings = new Settings_Repository()
	) {}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/regenerate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'regenerate_batch' ),
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'args'                => array(
					'post_types' => $this->arg( 'array', array( 'items' => array( 'type' => 'string' ) ) ),
					'offset'     => $this->arg(
						'integer',
						array(
							'minimum'           => 0,
							'default'           => 0,
							'sanitize_callback' => 'absint',
						)
					),
				),
			)
		);
	}

	public function regenerate_batch( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$raw_types = $request->get_param( 'post_types' );
		$offset    = max( 0, (int) ( $request->get_param( 'offset' ) ?? 0 ) );
		if ( ! is_array( $raw_types ) || array() === $raw_types ) {
			return $this->error( 'missing_post_types', __( 'Please select at least one post type.', 'presswow-socialimage' ) );
		}

		$post_types = array_values(
			array_unique(
				array_filter(
					array_map( static fn( mixed $pt ): string => is_scalar( $pt ) ? sanitize_key( (string) $pt ) : '', $raw_types ),
					'post_type_exists'
				)
			)
		);
		if ( array() === $post_types ) {
			return $this->error( 'invalid_post_types', __( 'None of the selected post types are registered.', 'presswow-socialimage' ) );
		}

		$post_types = array_values( array_filter( $post_types, fn( string $pt ): bool => $this->settings->is_post_type_active( $pt ) ) );
		if ( array() === $post_types ) {
			return $this->error( 'inactive_post_types', __( 'Social images are disabled for the selected post types.', 'presswow-socialimage' ) );
		}

		$total = array_sum( array_map( static fn( string $pt ): int => (int) ( wp_count_posts( $pt )->publish ?? 0 ), $post_types ) );
		$posts = get_posts(
			array(
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => self::BATCH_SIZE,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		$featured_cache = array();
		$results        = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$entry = array(
				'id'       => $post->ID,
				'title'    => get_the_title( $post ),
				'edit_url' => get_edit_post_link( $post->ID, 'raw' ),
				'view_url' => get_permalink( $post ),
				'status'   => 'skipped',
				'reason'   => '',
			);

			$template_id = $this->template_service->get_template_for_post( $post->ID, $post->post_type );
			if ( ! $template_id ) {
				$entry['reason'] = __( 'No template assigned', 'presswow-socialimage' );
				$results[]       = $entry;
				continue;
			}

			$featured_cache[ $template_id ] ??= $this->template_has_featured_image( $template_id );
			if ( $featured_cache[ $template_id ] && ! has_post_thumbnail( $post->ID ) ) {
				$entry['reason'] = __( 'No featured image', 'presswow-socialimage' );
			} else {
				try {
					$generated = $this->image_generator->generate( $post->ID, $template_id );
				} catch ( \Throwable ) {
					$generated = false;
				}
				if ( false === $generated ) {
					$entry['status'] = 'error';
					$entry['reason'] = __( 'Generation failed', 'presswow-socialimage' );
				} else {
					$entry['status'] = 'generated';
				}
			}

			$results[] = $entry;
		}

		$batch_count = count( $posts );
		$new_offset  = $offset + $batch_count;

		return new WP_REST_Response(
			array(
				'processed' => $new_offset,
				'total'     => $total,
				'done'      => $batch_count < self::BATCH_SIZE || $new_offset >= $total,
				'results'   => $results,
			)
		);
	}

	private function template_has_featured_image( int $template_id ): bool {
		$template = $this->template_service->get_template( $template_id );
		$layers   = is_array( $template['config']['layers'] ?? null ) ? $template['config']['layers'] : array();

		return array_any( $layers, static fn( mixed $layer ): bool => is_array( $layer ) && 'featured_image' === ( $layer['type'] ?? '' ) );
	}
}
