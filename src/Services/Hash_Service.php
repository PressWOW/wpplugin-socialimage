<?php
/**
 * Hash service for cache invalidation.
 *
 * @package PressWOW\SocialImage\Services
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Services;

use PressWOW\SocialImage\Options\Settings_Repository;

/**
 * Computes hashes of social image inputs to detect when regeneration is needed.
 */
class Hash_Service {

	/**
	 * Constructor.
	 *
	 * @param Settings_Repository $settings Settings repository.
	 */
	public function __construct(
		private Settings_Repository $settings = new Settings_Repository()
	) {}

	/**
	 * Compute hash of social image inputs.
	 *
	 * @param int    $post_id     Post ID.
	 * @param int    $template_id Template post ID.
	 * @param string $headline    Custom headline text.
	 * @return string MD5 hash.
	 */
	public function compute( int $post_id, int $template_id, string $headline = '' ): string {
		$parts = array(
			'tpl:' . $template_id,
			'q:' . $this->settings->jpeg_quality(),
		);

		// Featured image.
		$thumb_id = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb_id > 0 ) {
			$parts[] = (string) $thumb_id;
			$parts[] = (string) get_post_modified_time( 'U', true, $thumb_id );
		}

		// Template config.
		$config  = get_post_meta( $template_id, '_pwsocimg_config', true );
		$parts[] = is_string( $config ) ? $config : (string) wp_json_encode( $config );

		$analysis = $this->analyze_template_config( $config );

		// All image IDs from layers.
		foreach ( $analysis['image_ids'] as $image_id ) {
			$parts[] = (string) $image_id;
			$parts[] = (string) get_post_modified_time( 'U', true, $image_id );
		}

		// Post data that feeds into placeholders.
		$post = get_post( $post_id );
		if ( $post instanceof \WP_Post ) {
			$parts[] = $post->post_title;
			$parts[] = $post->post_date;
			$parts[] = get_the_author_meta( 'display_name', (int) $post->post_author );
		}

		// Only query taxonomy terms when a visible template layer renders them.
		if ( $analysis['uses_categories'] ) {
			$parts[] = (string) wp_json_encode( $this->get_term_names( $post_id, 'category' ) );
		}

		if ( $analysis['uses_tags'] ) {
			$parts[] = (string) wp_json_encode( $this->get_term_names( $post_id, 'post_tag' ) );
		}

		// Custom headline.
		$parts[] = $headline;

		return md5( implode( '|', $parts ) );
	}

	/**
	 * Extract referenced image IDs and term-layer usage from template config.
	 *
	 * @param mixed $config Template config (string JSON or array).
	 * @return array{image_ids: array<int, int>, uses_categories: bool, uses_tags: bool}
	 */
	private function analyze_template_config( mixed $config ): array {
		if ( is_string( $config ) ) {
			$config = json_decode( $config, true );
		}

		if ( ! is_array( $config ) ) {
			return array(
				'image_ids'       => array(),
				'uses_categories' => false,
				'uses_tags'       => false,
			);
		}

		$ids             = array();
		$uses_categories = false;
		$uses_tags       = false;
		$layers          = $config['layers'] ?? array();

		if ( ! is_array( $layers ) ) {
			$layers = array();
		}

		foreach ( $layers as $layer ) {
			if ( ! is_array( $layer ) ) {
				continue;
			}

			$type = $layer['type'] ?? '';
			if ( 'image' === $type && ! empty( $layer['imageId'] ) ) {
				$ids[] = (int) $layer['imageId'];
				continue;
			}

			if ( 'text' === $type && ! empty( $layer['visible'] ) ) {
				$text_type = $layer['textType'] ?? '';
				if ( 'categories' === $text_type ) {
					$uses_categories = true;
				} elseif ( 'tags' === $text_type ) {
					$uses_tags = true;
				}
			}
		}

		return array(
			'image_ids'       => $ids,
			'uses_categories' => $uses_categories,
			'uses_tags'       => $uses_tags,
		);
	}

	/**
	 * Resolve cached taxonomy term names for a post.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy slug.
	 * @return array<int, string>
	 */
	private function get_term_names( int $post_id, string $taxonomy ): array {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! is_array( $terms ) ) {
			return array();
		}

		return array_values(
			array_map(
				static fn( \WP_Term $term ): string => $term->name,
				$terms
			)
		);
	}
}
