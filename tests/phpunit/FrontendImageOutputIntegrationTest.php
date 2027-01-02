<?php
/**
 * Frontend image output, meta tags, and feed integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Frontend\Feed_Tags;
use PressWOW\SocialImage\Frontend\Image_Data_Resolver;
use PressWOW\SocialImage\Frontend\Meta_Tags;
use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Services\Font_Resolver;
use PressWOW\SocialImage\Services\Hash_Service;
use PressWOW\SocialImage\Services\Image_Generator;
use PressWOW\SocialImage\Services\Shape_Renderer;
use PressWOW\SocialImage\Services\Template_Service;
use PressWOW\SocialImage\Services\Text_Renderer;

final class FrontendImageOutputIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	public function tear_down(): void {
		remove_all_filters( 'pwsocimg_should_output_feed_tags' );
		remove_all_filters( 'pwsocimg_should_output_feed_enclosure' );
		remove_all_filters( 'pwsocimg_feed_image_data' );

		parent::tear_down();
	}

	public function test_resolver_prefers_generated_falls_back_to_featured_and_cleans_stale_meta(): void {
		$post_id      = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$featured_id  = $this->create_image_attachment( $post_id );
		$generated_id = $this->create_image_attachment( $post_id );

		set_post_thumbnail( $post_id, $featured_id );
		update_post_meta( $generated_id, '_pwsocimg_generated', '1' );
		update_post_meta( $post_id, '_pwsocimg_generated_id', $generated_id );

		$image = ( new Image_Data_Resolver() )->resolve_for_post( $post_id );
		$this->assertIsArray( $image );
		$this->assertSame( $generated_id, $image['attachment_id'] );
		$this->assertSame( 'generated', $image['source'] );
		$this->assertSame( 'image/jpeg', $image['mime_type'] );
		$this->assertGreaterThan( 0, $image['width'] );
		$this->assertGreaterThan( 0, $image['height'] );
		$this->assertGreaterThan( 0, $image['file_size'] );

		// Deleting the generated attachment cleans stale meta and falls back to featured.
		wp_delete_attachment( $generated_id, true );
		update_post_meta( $post_id, '_pwsocimg_generated_id', $generated_id );
		update_post_meta( $post_id, '_pwsocimg_hash', 'stale-hash' );

		$fallback = ( new Image_Data_Resolver() )->resolve_for_post( $post_id );
		$this->assertIsArray( $fallback );
		$this->assertSame( $featured_id, $fallback['attachment_id'] );
		$this->assertSame( 'featured', $fallback['source'] );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_pwsocimg_generated_id' ) );
		$this->assertSame( '', get_post_meta( $post_id, '_pwsocimg_hash', true ) );
	}

	public function test_resolver_handles_partial_meta_memoizes_invalidates_and_meta_tags_accept_mixed(): void {
		$post_id      = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$featured_id  = $this->create_image_attachment( $post_id );
		$generated_id = self::factory()->attachment->create_object(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Partial Meta Generated',
				'post_status'    => 'inherit',
				'file'           => 'partial-generated.jpg',
			),
			$post_id
		);
		update_attached_file( $generated_id, '2026/12/partial-generated.jpg' );
		update_post_meta( $generated_id, '_wp_attachment_metadata', array( 'file' => '2026/12/partial-generated.jpg' ) );
		update_post_meta( $generated_id, '_pwsocimg_generated', '1' );
		update_post_meta( $post_id, '_pwsocimg_generated_id', $generated_id );
		set_post_thumbnail( $post_id, $featured_id );

		$resolver = new Image_Data_Resolver();
		$resolver->register_hooks();

		$generated_reads = 0;
		$thumbnail_reads = 0;
		$meta_spy        = static function ( mixed $value, int $object_id, string $meta_key ) use ( $post_id, &$generated_reads, &$thumbnail_reads ): mixed {
			if ( $post_id === $object_id && '_pwsocimg_generated_id' === $meta_key ) {
				++$generated_reads;
			} elseif ( $post_id === $object_id && '_thumbnail_id' === $meta_key ) {
				++$thumbnail_reads;
			}

			return $value;
		};
		add_filter( 'get_post_metadata', $meta_spy, 10, 3 );

		try {
			$first  = $resolver->resolve_generated_for_post( $post_id );
			$second = $resolver->resolve_generated_for_post( $post_id );

			$this->assertIsArray( $first );
			$this->assertSame( $first, $second );
			$this->assertSame( 0, $first['file_size'] );
			$this->assertSame( 1, $generated_reads );
			$this->assertSame( 0, $thumbnail_reads );

			// Mutating _pwsocimg_generated_id invalidates the memoized entry immediately.
			$replacement_id = $this->create_image_attachment( $post_id );
			update_post_meta( $replacement_id, '_pwsocimg_generated', '1' );
			update_post_meta( $post_id, '_pwsocimg_generated_id', $replacement_id );

			$generated_reads = 0;
			$third           = $resolver->resolve_generated_for_post( $post_id );
			$fourth          = $resolver->resolve_generated_for_post( $post_id );
			$this->assertIsArray( $third );
			$this->assertSame( $third, $fourth );
			$this->assertSame( $replacement_id, $third['attachment_id'] );
			$this->assertSame( 1, $generated_reads );
		} finally {
			remove_filter( 'get_post_metadata', $meta_spy, 10 );
		}

		$meta_tags = new Meta_Tags( new Settings_Repository(), $resolver );
		foreach ( array( false, 0, '', null, '42' ) as $passthrough ) {
			$this->assertSame( $passthrough, $meta_tags->filter_embed_thumbnail_id( $passthrough ) );
		}
	}

	public function test_meta_tags_emit_only_for_generated_images_avoid_thumbnail_read_and_filter_seo_embeds(): void {
		$post_id      = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$featured_id  = $this->create_image_attachment( $post_id );
		$generated_id = $this->create_image_attachment( $post_id );

		set_post_thumbnail( $post_id, $featured_id );
		update_post_meta( $featured_id, '_wp_attachment_image_alt', '<b>Featured Alt</b>' );
		update_post_meta( $generated_id, '_pwsocimg_generated', '1' );
		update_post_meta( $post_id, '_pwsocimg_generated_id', $generated_id );
		update_option( Settings_Repository::OPTION, array( 'twitter_card' => 'summary' ) );

		$this->go_to( get_permalink( $post_id ) );
		do_action( 'wp' );

		$generated_url = wp_get_attachment_url( $generated_id );
		$this->assertIsString( $generated_url );

		ob_start();
		do_action( 'wp_head' );
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'name="image" property="og:image"', $output );
		$this->assertStringContainsString( esc_url( $generated_url ), $output );
		$this->assertStringContainsString( 'property="og:image:secure_url"', $output );
		$this->assertStringContainsString( 'property="og:image:width"', $output );
		$this->assertStringContainsString( 'property="og:image:height"', $output );
		$this->assertStringContainsString( 'property="og:image:type" content="image/jpeg"', $output );
		$this->assertStringContainsString( 'name="twitter:card" content="summary"', $output );
		$this->assertStringContainsString( 'name="twitter:image:alt" content="Featured Alt"', $output );

		// Wired third-party SEO & embed filters return the generated image through real WP hooks.
		foreach (
			array(
				'wpseo_opengraph_image',
				'wpseo_twitter_image',
				'rank_math/opengraph/facebook/image',
				'rank_math/opengraph/twitter/image',
				'seopress_social_og_thumb',
			) as $seo_filter
		) {
			$this->assertSame( $generated_url, apply_filters( $seo_filter, 'https://example.org/fallback.jpg' ) );
		}
		$this->assertSame( $generated_id, apply_filters( 'embed_thumbnail_id', $featured_id ) );
		$oembed = apply_filters( 'oembed_response_data', array( 'thumbnail_url' => 'https://example.org/old.jpg' ), get_post( $post_id ), 600, 315 );
		$this->assertSame( $generated_url, $oembed['thumbnail_url'] );
		$this->assertArrayHasKey( 'thumbnail_width', $oembed );
		$this->assertArrayHasKey( 'thumbnail_height', $oembed );

		// Without generated image, output is empty and _thumbnail_id is never queried.
		delete_post_meta( $post_id, '_pwsocimg_generated_id' );

		$thumbnail_reads = 0;
		$spy             = static function ( mixed $value, int $object_id, string $meta_key ) use ( $post_id, &$thumbnail_reads ): mixed {
			if ( $post_id === $object_id && '_thumbnail_id' === $meta_key ) {
				++$thumbnail_reads;
			}
			return $value;
		};
		add_filter( 'get_post_metadata', $spy, 10, 3 );
		try {
			ob_start();
			( new Meta_Tags( new Settings_Repository(), new Image_Data_Resolver() ) )->output_meta_tags();
			$empty = (string) ob_get_clean();
		} finally {
			remove_filter( 'get_post_metadata', $spy, 10 );
		}

		$this->assertSame( '', $empty );
		$this->assertSame( 0, $thumbnail_reads );
	}

	public function test_oembed_rest_endpoint_returns_generated_social_image_without_frontend_wp_action(): void {
		$settings  = new Settings_Repository();
		$templates = new Template_Service( $settings );
		$generator = new Image_Generator(
			new Text_Renderer( new Font_Resolver( $settings ) ),
			new Shape_Renderer(),
			new Hash_Service( $settings ),
			$templates,
			$settings
		);

		$template_id = $templates->create_template(
			'oEmbed REST Template',
			array(
				'backgroundColor' => '#223344',
				'layers'          => array(
					array(
						'type'      => 'shape',
						'visible'   => true,
						'shapeType' => 'rectangle',
						'x'         => 0,
						'y'         => 0,
						'width'     => 1200,
						'height'    => 630,
						'fillColor' => '#223344',
						'opacity'   => 1,
					),
				),
			),
			array( 'post' )
		);

		$post_id     = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'oEmbed REST Post',
			)
		);
		$featured_id = $this->create_image_attachment( $post_id );
		set_post_thumbnail( $post_id, $featured_id );

		$generated_id = $generator->generate( $post_id, $template_id );
		$this->assertIsInt( $generated_id );
		$generated_url = wp_get_attachment_url( $generated_id );
		$this->assertIsString( $generated_url );

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		try {
			do_action( 'rest_api_init' );

			$request = new WP_REST_Request( 'GET', '/oembed/1.0/embed' );
			$request->set_param( 'url', get_permalink( $post_id ) );
			$response = rest_do_request( $request );
			$data     = $response->get_data();

			$this->assertSame( 200, $response->get_status() );
			$this->assertIsArray( $data );
			$this->assertSame( $generated_url, $data['thumbnail_url'] ?? null );
			$this->assertSame( 1200, $data['thumbnail_width'] ?? null );
			$this->assertSame( 630, $data['thumbnail_height'] ?? null );
		} finally {
			$wp_rest_server = null;
		}
	}

	public function test_feed_tags_emit_rss2_and_atom_and_respect_native_enclosure_password_and_filters(): void {
		$post_id      = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$generated_id = $this->create_image_attachment( $post_id );

		update_post_meta( $generated_id, '_pwsocimg_generated', '1' );
		update_post_meta( $post_id, '_pwsocimg_generated_id', $generated_id );
		$generated_url = wp_get_attachment_url( $generated_id );
		$this->assertIsString( $generated_url );

		$rss2 = $this->capture_feed_output( $post_id, 'rss2' );
		$this->assertStringContainsString( '<media:content ', $rss2 );
		$this->assertStringContainsString( '<media:thumbnail ', $rss2 );
		$this->assertStringContainsString( '<enclosure ', $rss2 );
		$this->assertStringContainsString( esc_url( $generated_url ), $rss2 );

		$atom = $this->capture_feed_output( $post_id, 'atom' );
		$this->assertStringContainsString( '<media:content ', $atom );
		$this->assertStringContainsString( 'rel="enclosure"', $atom );
		$this->assertStringContainsString( esc_url( $generated_url ), $atom );

		// Feed namespace hook emits Media RSS xmlns.
		ob_start();
		( new Feed_Tags( new Image_Data_Resolver() ) )->output_media_namespace();
		$this->assertStringContainsString( 'xmlns:media="http://search.yahoo.com/mrss/"', (string) ob_get_clean() );

		// Feed falls back to featured image when no generated social image exists.
		$featured_only_post = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$featured_id        = $this->create_image_attachment( $featured_only_post );
		set_post_thumbnail( $featured_only_post, $featured_id );
		$featured_url = wp_get_attachment_url( $featured_id );
		$this->assertIsString( $featured_url );
		$this->assertStringContainsString( esc_url( $featured_url ), $this->capture_feed_output( $featured_only_post, 'rss2' ) );

		// Filter suppression and invalid-data normalization contracts.
		add_filter( 'pwsocimg_should_output_feed_enclosure', '__return_false' );
		$no_enclosure = $this->capture_feed_output( $post_id, 'rss2' );
		remove_filter( 'pwsocimg_should_output_feed_enclosure', '__return_false' );
		$this->assertStringContainsString( '<media:content ', $no_enclosure );
		$this->assertStringNotContainsString( '<enclosure ', $no_enclosure );

		add_filter( 'pwsocimg_should_output_feed_tags', '__return_false' );
		$this->assertSame( '', $this->capture_feed_output( $post_id, 'rss2' ) );
		remove_filter( 'pwsocimg_should_output_feed_tags', '__return_false' );

		add_filter( 'pwsocimg_feed_image_data', '__return_null' );
		$this->assertSame( '', $this->capture_feed_output( $post_id, 'atom' ) );
		remove_filter( 'pwsocimg_feed_image_data', '__return_null' );

		$invalid_mime = static fn(): array => array( 'url' => 'https://example.org/file.pdf', 'mime_type' => 'application/pdf' );
		add_filter( 'pwsocimg_feed_image_data', $invalid_mime );
		$this->assertSame( '', $this->capture_feed_output( $post_id, 'rss2' ) );
		remove_filter( 'pwsocimg_feed_image_data', $invalid_mime );

		// Native enclosure metadata suppresses duplicate enclosure element.
		add_post_meta( $post_id, 'enclosure', "https://example.org/native.jpg\n10\nimage/jpeg" );
		$native_enclosure = $this->capture_feed_output( $post_id, 'rss2' );
		$this->assertStringContainsString( '<media:content ', $native_enclosure );
		$this->assertStringNotContainsString( '<enclosure ', $native_enclosure );

		// Password-protected posts emit nothing.
		$protected_id = self::factory()->post->create(
			array(
				'post_status'   => 'publish',
				'post_password' => 'secret',
			)
		);
		update_post_meta( $protected_id, '_pwsocimg_generated_id', $generated_id );
		$this->assertSame( '', $this->capture_feed_output( $protected_id, 'rss2' ) );
		$this->assertSame( '', $this->capture_feed_output( $protected_id, 'atom' ) );
	}

	private function capture_feed_output( int $post_id, string $feed_type ): string {
		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );

		ob_start();
		$feed_tags = new Feed_Tags( new Image_Data_Resolver() );
		if ( 'atom' === $feed_type ) {
			$feed_tags->output_atom_entry();
		} else {
			$feed_tags->output_rss2_item();
		}
		$output = (string) ob_get_clean();

		wp_reset_postdata();

		return $output;
	}
}
