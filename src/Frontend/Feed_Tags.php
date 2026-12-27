<?php
/**
 * Social image feed tag output.
 *
 * @package PressWOW\SocialImage\Frontend
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Frontend;

/**
 * Outputs Media RSS and enclosure-compatible image tags in feeds.
 */
class Feed_Tags {

	/**
	 * Constructor.
	 *
	 * @param Image_Data_Resolver $image_data_resolver Shared image data resolver.
	 */
	public function __construct( private Image_Data_Resolver $image_data_resolver ) {}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'rss2_ns', array( $this, 'output_rss2_namespace' ) );
		add_action( 'rss2_item', array( $this, 'output_rss2_item' ) );
		add_action( 'atom_ns', array( $this, 'output_atom_namespace' ) );
		add_action( 'atom_entry', array( $this, 'output_atom_entry' ) );
	}

	/**
	 * Output the Media RSS namespace for RSS2 feeds.
	 *
	 * @return void
	 */
	public function output_rss2_namespace(): void {
		$this->output_media_namespace();
	}

	/**
	 * Output RSS2 feed tags for the current post.
	 *
	 * @return void
	 */
	public function output_rss2_item(): void {
		$this->output_feed_tags( 'rss2' );
	}

	/**
	 * Output the Media RSS namespace for Atom feeds.
	 *
	 * @return void
	 */
	public function output_atom_namespace(): void {
		$this->output_media_namespace();
	}

	/**
	 * Output Atom feed tags for the current post.
	 *
	 * @return void
	 */
	public function output_atom_entry(): void {
		$this->output_feed_tags( 'atom' );
	}

	/**
	 * Output the shared Media RSS namespace.
	 *
	 * @return void
	 */
	private function output_media_namespace(): void {
		echo 'xmlns:media="http://search.yahoo.com/mrss/"' . "\n";
	}

	/**
	 * Output feed image tags for the current feed item.
	 *
	 * @param string $feed_type Feed type.
	 * @return void
	 */
	private function output_feed_tags( string $feed_type ): void {
		$post = get_post();
		if ( ! $post instanceof \WP_Post || post_password_required( $post ) ) {
			return;
		}

		$image = $this->get_feed_image_data( $post, $feed_type );
		if ( null === $image ) {
			return;
		}

		$should_output_tags = (bool) apply_filters(
			'pwsocimg_should_output_feed_tags',
			true,
			$image,
			$post->ID,
			$post,
			$feed_type
		);

		if ( ! $should_output_tags ) {
			return;
		}

		$this->output_media_content( $image );
		$this->output_media_thumbnail( $image );

		if ( $this->has_native_enclosure( $post->ID ) || $image['file_size'] <= 0 ) {
			return;
		}

		$should_output_enclosure = (bool) apply_filters(
			'pwsocimg_should_output_feed_enclosure',
			true,
			$image,
			$post->ID,
			$post,
			$feed_type
		);

		if ( ! $should_output_enclosure ) {
			return;
		}

		if ( 'atom' === $feed_type ) {
			$this->output_atom_enclosure( $image );
			return;
		}

		$this->output_rss2_enclosure( $image );
	}

	/**
	 * Get feed image data for the current post.
	 *
	 * @param \WP_Post $post      Current post.
	 * @param string   $feed_type Feed type.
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
	 */
	private function get_feed_image_data( \WP_Post $post, string $feed_type ): ?array {
		$image = apply_filters(
			'pwsocimg_feed_image_data',
			$this->image_data_resolver->resolve_for_post( $post->ID ),
			$post->ID,
			$post,
			$feed_type
		);

		return $this->normalize_image_data( $image );
	}

	/**
	 * Normalize image data before rendering.
	 *
	 * @param mixed $image Image data.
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

	/**
	 * Detect whether the current post already has native enclosure metadata.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function has_native_enclosure( int $post_id ): bool {
		$enclosures = get_post_meta( $post_id, 'enclosure', false );
		if ( ! is_array( $enclosures ) ) {
			return false;
		}

		foreach ( $enclosures as $enclosure ) {
			if ( is_string( $enclosure ) && '' !== trim( $enclosure ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Output a Media RSS content tag.
	 *
	 * @param array{
	 *     url:string,
	 *     mime_type:string,
	 *     width:int,
	 *     height:int,
	 *     file_size:int
	 * } $image Image data.
	 * @return void
	 */
	private function output_media_content( array $image ): void {
		$attributes = array(
			sprintf( 'url="%s"', esc_url( $image['url'] ) ),
			sprintf( 'type="%s"', esc_attr( $image['mime_type'] ) ),
			'medium="image"',
		);

		if ( $image['width'] > 0 ) {
			$attributes[] = sprintf( 'width="%d"', absint( $image['width'] ) );
		}

		if ( $image['height'] > 0 ) {
			$attributes[] = sprintf( 'height="%d"', absint( $image['height'] ) );
		}

		if ( $image['file_size'] > 0 ) {
			$attributes[] = sprintf( 'fileSize="%d"', absint( $image['file_size'] ) );
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute fragments are escaped while the array is built.
		printf( '<media:content %s />' . "\n", implode( ' ', $attributes ) );
	}

	/**
	 * Output a Media RSS thumbnail tag.
	 *
	 * @param array{
	 *     url:string,
	 *     width:int,
	 *     height:int
	 * } $image Image data.
	 * @return void
	 */
	private function output_media_thumbnail( array $image ): void {
		$attributes = array(
			sprintf( 'url="%s"', esc_url( $image['url'] ) ),
		);

		if ( $image['width'] > 0 ) {
			$attributes[] = sprintf( 'width="%d"', absint( $image['width'] ) );
		}

		if ( $image['height'] > 0 ) {
			$attributes[] = sprintf( 'height="%d"', absint( $image['height'] ) );
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute fragments are escaped while the array is built.
		printf( '<media:thumbnail %s />' . "\n", implode( ' ', $attributes ) );
	}

	/**
	 * Output an RSS2 enclosure tag.
	 *
	 * @param array{
	 *     url:string,
	 *     mime_type:string,
	 *     file_size:int
	 * } $image Image data.
	 * @return void
	 */
	private function output_rss2_enclosure( array $image ): void {
		printf(
			'<enclosure url="%s" length="%d" type="%s" />' . "\n",
			esc_url( $image['url'] ),
			absint( $image['file_size'] ),
			esc_attr( $image['mime_type'] )
		);
	}

	/**
	 * Output an Atom enclosure tag.
	 *
	 * @param array{
	 *     url:string,
	 *     mime_type:string,
	 *     file_size:int
	 * } $image Image data.
	 * @return void
	 */
	private function output_atom_enclosure( array $image ): void {
		printf(
			'<link href="%s" rel="enclosure" length="%d" type="%s" />' . "\n",
			esc_url( $image['url'] ),
			absint( $image['file_size'] ),
			esc_attr( $image['mime_type'] )
		);
	}
}
