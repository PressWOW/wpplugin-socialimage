<?php
/**
 * Social image meta tag output.
 *
 * @package PressWOW\SocialImage\Frontend
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Frontend;

use PressWOW\SocialImage\Options\Settings_Repository;

/**
 * Outputs og:image and twitter:image meta tags and filters SEO plugin / oEmbed image hooks.
 */
class Meta_Tags {

	private const SEO_IMAGE_FILTERS = array(
		'wpseo_opengraph_image',
		'wpseo_twitter_image',
		'rank_math/opengraph/facebook/image',
		'rank_math/opengraph/twitter/image',
		'seopress_social_og_thumb',
	);

	public function __construct(
		private Settings_Repository $settings,
		private Image_Data_Resolver $image_data_resolver
	) {}

	public function register_hooks(): void {
		add_action( 'wp_head', array( $this, 'output_meta_tags' ), 2 );
		foreach ( self::SEO_IMAGE_FILTERS as $filter ) {
			add_filter( $filter, array( $this, 'filter_og_image' ), 999 );
		}
		$this->register_oembed_hooks();
		add_filter( 'embed_thumbnail_id', array( $this, 'filter_embed_thumbnail_id' ) );
	}

	public function register_oembed_hooks(): void {
		add_filter( 'oembed_response_data', array( $this, 'filter_oembed_thumbnail' ), 10, 2 );
	}

	public function output_meta_tags(): void {
		$image = $this->current_singular_image();
		if ( null === $image ) {
			return;
		}

		$thumb_id  = (int) get_post_thumbnail_id( (int) get_queried_object_id() );
		$image_alt = $thumb_id > 0
		? trim( wp_strip_all_tags( (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) ) )
		: '';

		$tags = array(
			array( 'name="image" property="og:image"', esc_url( $image['url'] ) ),
			array( 'property="og:image:secure_url"', esc_url( $image['secure_url'] ) ),
			array( 'property="og:image:alt"', esc_attr( $image_alt ) ),
			$image['width'] > 0 ? array( 'property="og:image:width"', (string) absint( $image['width'] ) ) : null,
			$image['height'] > 0 ? array( 'property="og:image:height"', (string) absint( $image['height'] ) ) : null,
			array( 'property="og:image:type"', esc_attr( $image['mime_type'] ) ),
			array( 'name="twitter:card"', esc_attr( $this->settings->twitter_card() ) ),
			array( 'name="twitter:image"', esc_url( $image['url'] ) ),
			array( 'name="twitter:image:alt"', esc_attr( $image_alt ) ),
		);

		foreach ( $tags as $tag ) {
			if ( null !== $tag ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static attribute literals with pre-escaped values above.
				printf( '<meta %s content="%s" />' . "\n", $tag[0], $tag[1] );
			}
		}
		echo "\n";
	}

	public function filter_og_image( mixed $image ): mixed {
		$url = $this->current_singular_image()['url'] ?? '';

		return '' !== $url ? $url : $image;
	}

	public function filter_oembed_thumbnail( mixed $data, mixed $post ): mixed {
		if ( ! is_array( $data ) || ! $post instanceof \WP_Post ) {
			return $data;
		}

		$image = $this->get_social_image_data( $post->ID );
		if ( null !== $image ) {
			$data['thumbnail_url'] = $image['url'];
			if ( $image['width'] > 0 ) {
				$data['thumbnail_width'] = $image['width'];
			}
			if ( $image['height'] > 0 ) {
				$data['thumbnail_height'] = $image['height'];
			}
		}

		return $data;
	}

	public function filter_embed_thumbnail_id( mixed $thumbnail_id ): mixed {
		return $this->current_singular_image()['attachment_id'] ?? $thumbnail_id;
	}

	/**
	 * @return array{attachment_id: int, url: string, secure_url: string, mime_type: string, width: int, height: int, file_size: int, source: string}|null
	 */
	private function current_singular_image(): ?array {
		$post_id = is_singular() ? (int) get_queried_object_id() : 0;

		return $post_id > 0 ? $this->get_social_image_data( $post_id ) : null;
	}

	/**
	 * @return array{attachment_id: int, url: string, secure_url: string, mime_type: string, width: int, height: int, file_size: int, source: string}|null
	 */
	private function get_social_image_data( int $post_id ): ?array {
		$image = $this->image_data_resolver->resolve_generated_for_post( $post_id );

		return ( null !== $image && 'generated' === $image['source'] ) ? $image : null;
	}
}
