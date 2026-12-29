<?php
/**
 * Social image feed tag output.
 *
 * @package PressWOW\SocialImage\Frontend
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Frontend;

/**
 * Outputs Media RSS and enclosure-compatible image tags in RSS2 and Atom feeds.
 */
class Feed_Tags {

	public function __construct( private Image_Data_Resolver $image_data_resolver ) {}

	public function register_hooks(): void {
		add_action( 'rss2_ns', array( $this, 'output_media_namespace' ) );
		add_action( 'atom_ns', array( $this, 'output_media_namespace' ) );
		add_action( 'rss2_item', array( $this, 'output_rss2_item' ) );
		add_action( 'atom_entry', array( $this, 'output_atom_entry' ) );
	}

	public function output_media_namespace(): void {
		echo 'xmlns:media="http://search.yahoo.com/mrss/"' . "\n";
	}

	public function output_rss2_item(): void {
		$this->output_feed_tags( 'rss2' );
	}

	public function output_atom_entry(): void {
		$this->output_feed_tags( 'atom' );
	}

	private function output_feed_tags( string $feed_type ): void {
		$post = get_post();
		if ( ! $post instanceof \WP_Post || post_password_required( $post ) ) {
			return;
		}

		/**
		 * Filter resolved feed image data before normalization.
		 *
		 * @param array<string, mixed>|null $image_data Resolved image metadata or null.
		 * @param int                       $post_id    Post ID.
		 * @param \WP_Post                  $post       Current post.
		 * @param string                    $feed_type  Feed type (`rss2` or `atom`).
		 */
		$image = $this->normalize_image_data(
			apply_filters( 'pwsocimg_feed_image_data', $this->image_data_resolver->resolve_for_post( $post->ID ), $post->ID, $post, $feed_type )
		);

		/**
		 * Filter whether Media RSS tags are emitted for this feed item.
		 *
		 * @param bool                 $output    Whether to output feed image tags.
		 * @param array<string, mixed> $image     Normalized image data.
		 * @param int                  $post_id   Post ID.
		 * @param \WP_Post             $post      Current post.
		 * @param string               $feed_type Feed type (`rss2` or `atom`).
		 */
		if ( null === $image || ! (bool) apply_filters( 'pwsocimg_should_output_feed_tags', true, $image, $post->ID, $post, $feed_type ) ) {
			return;
		}

		$url    = esc_url( $image['url'] );
		$mime   = esc_attr( $image['mime_type'] );
		$width  = $image['width'] > 0 ? (string) absint( $image['width'] ) : null;
		$height = $image['height'] > 0 ? (string) absint( $image['height'] ) : null;
		$size   = $image['file_size'] > 0 ? (string) absint( $image['file_size'] ) : null;

		$this->output_tag(
			'media:content',
			array(
				'url'      => $url,
				'type'     => $mime,
				'medium'   => 'image',
				'width'    => $width,
				'height'   => $height,
				'fileSize' => $size,
			)
		);
		$this->output_tag(
			'media:thumbnail',
			array(
				'url'    => $url,
				'width'  => $width,
				'height' => $height,
			)
		);

		/**
		 * Filter whether the RSS2 enclosure element or Atom enclosure link is emitted.
		 *
		 * @param bool                 $output    Whether to output an enclosure tag.
		 * @param array<string, mixed> $image     Normalized image data.
		 * @param int                  $post_id   Post ID.
		 * @param \WP_Post             $post      Current post.
		 * @param string               $feed_type Feed type (`rss2` or `atom`).
		 */
		if ( null === $size || $this->has_native_enclosure( $post->ID ) || ! (bool) apply_filters( 'pwsocimg_should_output_feed_enclosure', true, $image, $post->ID, $post, $feed_type ) ) {
			return;
		}

		$this->output_tag(
			'atom' === $feed_type ? 'link' : 'enclosure',
			'atom' === $feed_type
			? array(
				'href'   => $url,
				'rel'    => 'enclosure',
				'length' => $size,
				'type'   => $mime,
			)
			: array(
				'url'    => $url,
				'length' => $size,
				'type'   => $mime,
			)
		);
	}

	/**
	 * @return array{attachment_id: int, url: string, secure_url: string, mime_type: string, width: int, height: int, file_size: int, source: string}|null
	 */
	private function normalize_image_data( mixed $image ): ?array {
		if ( ! is_array( $image ) ) {
			return null;
		}

		$url       = trim( (string) ( $image['url'] ?? '' ) );
		$mime_type = trim( (string) ( $image['mime_type'] ?? '' ) );
		if ( '' === $url || '' === $mime_type || ! str_starts_with( $mime_type, 'image/' ) ) {
			return null;
		}

		return array(
			'attachment_id' => max( 0, (int) ( $image['attachment_id'] ?? 0 ) ),
			'url'           => $url,
			'secure_url'    => (string) ( $image['secure_url'] ?? set_url_scheme( $url, 'https' ) ),
			'mime_type'     => $mime_type,
			'width'         => max( 0, (int) ( $image['width'] ?? 0 ) ),
			'height'        => max( 0, (int) ( $image['height'] ?? 0 ) ),
			'file_size'     => max( 0, (int) ( $image['file_size'] ?? 0 ) ),
			'source'        => (string) ( $image['source'] ?? '' ),
		);
	}

	private function has_native_enclosure( int $post_id ): bool {
		$enclosures = get_post_meta( $post_id, 'enclosure', false );

		return is_array( $enclosures ) && array_any(
			$enclosures,
			static fn( mixed $enclosure ): bool => is_string( $enclosure ) && '' !== trim( $enclosure )
		);
	}

	/** @param array<string, string|null> $attributes Pre-escaped XML attributes. */
	private function output_tag( string $tag, array $attributes ): void {
		$parts = array();
		foreach ( $attributes as $name => $value ) {
			if ( null !== $value ) {
				$parts[] = sprintf( '%s="%s"', $name, $value );
			}
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Tag names are static literals and all attribute values are escaped by callers.
		printf( '<%s %s />' . "\n", $tag, implode( ' ', $parts ) );
	}
}
