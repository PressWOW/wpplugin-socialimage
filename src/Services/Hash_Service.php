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

	public function __construct(
		private Settings_Repository $settings = new Settings_Repository()
	) {}

	public function compute( int $post_id, int $template_id, string $headline = '' ): string {
		$parts    = array( 'tpl:' . $template_id, 'q:' . $this->settings->jpeg_quality() );
		$thumb_id = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb_id > 0 ) {
			$parts[] = $thumb_id . ':' . get_post_modified_time( 'U', true, $thumb_id );
		}

		$raw_config = get_post_meta( $template_id, '_pwsocimg_config', true );
		$parts[]    = is_string( $raw_config ) ? $raw_config : (string) wp_json_encode( $raw_config );
		$decoded    = is_string( $raw_config ) ? json_decode( $raw_config, true ) : $raw_config;
		$uses_cats  = false;
		$uses_tags  = false;

		foreach ( is_array( $decoded ) && is_array( $decoded['layers'] ?? null ) ? $decoded['layers'] : array() as $layer ) {
			if ( ! is_array( $layer ) ) {
				continue;
			}
			$type = $layer['type'] ?? '';
			if ( 'image' === $type && ! empty( $layer['imageId'] ) ) {
				$image_id = (int) $layer['imageId'];
				$parts[]  = $image_id . ':' . get_post_modified_time( 'U', true, $image_id );
			} elseif ( 'text' === $type && ! empty( $layer['visible'] ) ) {
				$text_type = $layer['textType'] ?? '';
				$uses_cats = $uses_cats || 'categories' === $text_type;
				$uses_tags = $uses_tags || 'tags' === $text_type;
			}
		}

		$post = get_post( $post_id );
		if ( $post instanceof \WP_Post ) {
			$parts[] = $post->post_title;
			$parts[] = $post->post_date;
			$parts[] = get_the_author_meta( 'display_name', (int) $post->post_author );
		}
		if ( $uses_cats ) {
			$parts[] = (string) wp_json_encode( self::term_names( $post_id, 'category' ) );
		}
		if ( $uses_tags ) {
			$parts[] = (string) wp_json_encode( self::term_names( $post_id, 'post_tag' ) );
		}
		$parts[] = $headline;

		return md5( implode( '|', $parts ) );
	}

	/** @return array<int, string> */
	public static function term_names( int $post_id, string $taxonomy ): array {
		$terms = get_the_terms( $post_id, $taxonomy );

		return is_array( $terms )
		? array_values( array_map( static fn( \WP_Term $term ): string => $term->name, $terms ) )
		: array();
	}
}
