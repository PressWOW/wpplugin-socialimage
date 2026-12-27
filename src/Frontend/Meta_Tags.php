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
 * Outputs og:image and twitter:image meta tags.
 * Filters SEO plugin output to use our generated image.
 */
class Meta_Tags {

	/**
	 * Constructor.
	 *
	 * @param Settings_Repository $settings            Settings repository.
	 * @param Image_Data_Resolver $image_data_resolver Shared image data resolver.
	 */
	public function __construct(
		private Settings_Repository $settings,
		private Image_Data_Resolver $image_data_resolver
	) {}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		// Output our meta tags early.
		add_action( 'wp_head', array( $this, 'output_meta_tags' ), 2 );

		// Filter Yoast SEO og:image.
		add_filter( 'wpseo_opengraph_image', array( $this, 'filter_og_image' ), 999 );
		add_filter( 'wpseo_twitter_image', array( $this, 'filter_og_image' ), 999 );

		// Filter RankMath og:image.
		add_filter( 'rank_math/opengraph/facebook/image', array( $this, 'filter_og_image' ), 999 );
		add_filter( 'rank_math/opengraph/twitter/image', array( $this, 'filter_og_image' ), 999 );

		// Filter SEOPress og:image.
		add_filter( 'seopress_social_og_thumb', array( $this, 'filter_og_image' ), 999 );

		// Filter oEmbed thumbnail to use the generated social image.
		add_filter( 'oembed_response_data', array( $this, 'filter_oembed_thumbnail' ), 10, 2 );

		// Filter the frontend embed card image.
		add_filter( 'embed_thumbnail_id', array( $this, 'filter_embed_thumbnail_id' ) );
	}

	/**
	 * Output social image meta tags in the head.
	 *
	 * @return void
	 */
	public function output_meta_tags(): void {
		$post_id = $this->get_current_post_id();
		if ( ! $post_id ) {
			return;
		}

		$image = $this->get_social_image_data( $post_id );

		if ( null === $image ) {
			return;
		}

		$image_alt = $this->get_featured_image_alt( $post_id );

		printf( '<meta name="image" property="og:image" content="%s" />' . "\n", esc_url( $image['url'] ) );
		printf( '<meta property="og:image:secure_url" content="%s" />' . "\n", esc_url( $image['secure_url'] ) );
		printf( '<meta property="og:image:alt" content="%s" />' . "\n", esc_attr( $image_alt ) );
		if ( $image['width'] > 0 ) {
			printf( '<meta property="og:image:width" content="%d" />' . "\n", absint( $image['width'] ) );
		}
		if ( $image['height'] > 0 ) {
			printf( '<meta property="og:image:height" content="%d" />' . "\n", absint( $image['height'] ) );
		}
		printf( '<meta property="og:image:type" content="%s" />' . "\n", esc_attr( $image['mime_type'] ) );
		printf(
			'<meta name="twitter:card" content="%s" />' . "\n",
			esc_attr( $this->settings->twitter_card() )
		);
		printf( '<meta name="twitter:image" content="%s" />' . "\n", esc_url( $image['url'] ) );
		printf( '<meta name="twitter:image:alt" content="%s" />' . "\n", esc_attr( $image_alt ) );
		echo "\n";
	}

	/**
	 * Filter SEO plugin og:image to use our generated image.
	 *
	 * @param mixed $image Original image value from SEO plugin.
	 * @return mixed Our social image URL, or original.
	 */
	public function filter_og_image( mixed $image ): mixed {
		$post_id = $this->get_current_post_id();
		if ( ! $post_id ) {
			return $image;
		}

		$image_data = $this->get_social_image_data( $post_id );
		$image_url  = $image_data['url'] ?? '';

		return '' !== $image_url ? $image_url : $image;
	}

	/**
	 * Filter oEmbed response to use our generated social image as thumbnail.
	 *
	 * @param mixed $data Response data.
	 * @param mixed $post The post object.
	 * @return mixed Modified response data.
	 */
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

	/**
	 * Filter the frontend embed thumbnail to use the generated social image.
	 *
	 * @param mixed $thumbnail_id Current embed thumbnail attachment ID.
	 * @return mixed Filtered embed thumbnail attachment ID.
	 */
	public function filter_embed_thumbnail_id( mixed $thumbnail_id ): mixed {
		$post_id = $this->get_current_post_id();
		if ( ! $post_id ) {
			return $thumbnail_id;
		}

		$image = $this->get_social_image_data( $post_id );

		return $image['attachment_id'] ?? $thumbnail_id;
	}

	/**
	 * Get the generated social image metadata for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{
	 *     attachment_id:int,
	 *     url:string,
	 *     secure_url:string,
	 *     mime_type:string,
	 *     width:int,
	 *     height:int,
	 *     file_size:int,
	 *     source:string
	 * }|null
	 *     Generated social image metadata, or null if not available.
	 */
	private function get_social_image_data( int $post_id ): ?array {
		$image = $this->image_data_resolver->resolve_generated_for_post( $post_id );
		if ( null === $image || 'generated' !== $image['source'] ) {
			return null;
		}

		return $image;
	}

	/**
	 * Get the current singular post ID.
	 *
	 * @return int Post ID, or 0 when not on a singular post.
	 */
	private function get_current_post_id(): int {
		if ( ! is_singular() ) {
			return 0;
		}

		return (int) get_queried_object_id();
	}

	/**
	 * Get the featured image alt text for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string Featured image alt text, or empty string if not available.
	 */
	private function get_featured_image_alt( int $post_id ): string {
		$thumbnail_id = (int) get_post_thumbnail_id( $post_id );
		if ( ! $thumbnail_id ) {
			return '';
		}

		return trim( wp_strip_all_tags( (string) get_post_meta( $thumbnail_id, '_wp_attachment_image_alt', true ) ) );
	}
}
