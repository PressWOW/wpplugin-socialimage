<?php
/**
 * Frontend image output integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Frontend\Feed_Tags;
use PressWOW\SocialImage\Frontend\Image_Data_Resolver;
use PressWOW\SocialImage\Frontend\Meta_Tags;
use PressWOW\SocialImage\Options\Settings_Repository;

final class FrontendImageOutputIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	public function tear_down(): void {
		remove_all_filters( 'pwsocimg_should_output_feed_tags' );
		remove_all_filters( 'pwsocimg_should_output_feed_enclosure' );
		remove_all_filters( 'pwsocimg_feed_image_data' );

		parent::tear_down();
	}

	public function test_resolver_prefers_generated_image_and_falls_back_to_featured_image(): void {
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

		delete_post_meta( $post_id, '_pwsocimg_generated_id' );

		$image = ( new Image_Data_Resolver() )->resolve_for_post( $post_id );

		$this->assertIsArray( $image );
		$this->assertSame( $featured_id, $image['attachment_id'] );
		$this->assertSame( 'featured', $image['source'] );
	}

	public function test_resolver_removes_stale_generated_metadata_before_fallback(): void {
		$post_id     = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$featured_id = $this->create_image_attachment( $post_id );
		$stale_id    = $this->create_image_attachment( $post_id );

		set_post_thumbnail( $post_id, $featured_id );
		wp_delete_attachment( $stale_id, true );
		update_post_meta( $post_id, '_pwsocimg_generated_id', $stale_id );
		update_post_meta( $post_id, '_pwsocimg_hash', 'stale-hash' );

		$image = ( new Image_Data_Resolver() )->resolve_for_post( $post_id );

		$this->assertIsArray( $image );
		$this->assertSame( $featured_id, $image['attachment_id'] );
		$this->assertSame( 'featured', $image['source'] );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_pwsocimg_generated_id' ) );
		$this->assertSame( 0, (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true ) );
		$this->assertSame( '', get_post_meta( $post_id, '_pwsocimg_hash', true ) );
	}

	public function test_meta_tags_emit_only_for_generated_social_images(): void {
		$post_id      = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$featured_id  = $this->create_image_attachment( $post_id );
		$generated_id = $this->create_image_attachment( $post_id );

		set_post_thumbnail( $post_id, $featured_id );
		update_post_meta( $featured_id, '_wp_attachment_image_alt', '<b>Featured Alt</b>' );
		update_post_meta( $generated_id, '_pwsocimg_generated', '1' );
		update_post_meta( $post_id, '_pwsocimg_generated_id', $generated_id );
		update_option(
			Settings_Repository::OPTION,
			array(
				'twitter_card' => 'summary',
			)
		);

		$this->go_to( get_permalink( $post_id ) );

		$meta_tags = new Meta_Tags( new Settings_Repository(), new Image_Data_Resolver() );
		ob_start();
		$meta_tags->output_meta_tags();
		$output = (string) ob_get_clean();

		$generated_url = wp_get_attachment_url( $generated_id );
		$this->assertIsString( $generated_url );
		$this->assertStringContainsString( 'property="og:image"', $output );
		$this->assertStringContainsString( esc_url( $generated_url ), $output );
		$this->assertStringContainsString( 'content="summary"', $output );
		$this->assertStringContainsString( 'content="Featured Alt"', $output );

		delete_post_meta( $post_id, '_pwsocimg_generated_id' );

		ob_start();
		$meta_tags->output_meta_tags();
		$this->assertSame( '', (string) ob_get_clean() );
	}

	public function test_meta_tags_avoid_duplicate_featured_image_lookup_without_generated_image(): void {
		$post_id     = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$featured_id = $this->create_image_attachment( $post_id );

		set_post_thumbnail( $post_id, $featured_id );
		$this->go_to( get_permalink( $post_id ) );

		$thumbnail_reads       = 0;
		$count_thumbnail_reads = static function ( mixed $value, int $object_id, string $meta_key ) use ( $post_id, &$thumbnail_reads ): mixed {
			if ( $post_id === $object_id && '_thumbnail_id' === $meta_key ) {
				++$thumbnail_reads;
			}

			return $value;
		};

		add_filter( 'get_post_metadata', $count_thumbnail_reads, 10, 3 );
		$buffer_level = ob_get_level();
		ob_start();

		try {
			( new Meta_Tags( new Settings_Repository(), new Image_Data_Resolver() ) )->output_meta_tags();
			$output = (string) ob_get_clean();
		} finally {
			remove_filter( 'get_post_metadata', $count_thumbnail_reads, 10 );
			while ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}
		}

		$this->assertSame( '', $output );
		$this->assertSame( 0, $thumbnail_reads );
	}

	public function test_meta_tag_filters_replace_seo_and_embed_images_with_generated_image(): void {
		$post_id      = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$featured_id  = $this->create_image_attachment( $post_id );
		$generated_id = $this->create_image_attachment( $post_id );

		set_post_thumbnail( $post_id, $featured_id );
		update_post_meta( $generated_id, '_pwsocimg_generated', '1' );
		update_post_meta( $post_id, '_pwsocimg_generated_id', $generated_id );

		$this->go_to( get_permalink( $post_id ) );

		$meta_tags     = new Meta_Tags( new Settings_Repository(), new Image_Data_Resolver() );
		$generated_url = wp_get_attachment_url( $generated_id );

		$this->assertIsString( $generated_url );
		$this->assertSame( $generated_url, $meta_tags->filter_og_image( 'https://example.org/fallback.jpg' ) );
		$this->assertSame( $generated_id, $meta_tags->filter_embed_thumbnail_id( $featured_id ) );

		$oembed = $meta_tags->filter_oembed_thumbnail( array( 'thumbnail_url' => 'https://example.org/old.jpg' ), get_post( $post_id ) );

		$this->assertSame( $generated_url, $oembed['thumbnail_url'] );
		$this->assertArrayHasKey( 'thumbnail_width', $oembed );
		$this->assertArrayHasKey( 'thumbnail_height', $oembed );
	}

	public function test_feed_tags_emit_media_rss_and_enclosure_for_featured_or_generated_images(): void {
		$post_id      = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$generated_id = $this->create_image_attachment( $post_id );

		update_post_meta( $generated_id, '_pwsocimg_generated', '1' );
		update_post_meta( $post_id, '_pwsocimg_generated_id', $generated_id );

		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );

		ob_start();
		( new Feed_Tags( new Image_Data_Resolver() ) )->output_rss2_item();
		$output = (string) ob_get_clean();

		wp_reset_postdata();

		$generated_url = wp_get_attachment_url( $generated_id );
		$this->assertIsString( $generated_url );
		$this->assertStringContainsString( '<media:content ', $output );
		$this->assertStringContainsString( '<media:thumbnail ', $output );
		$this->assertStringContainsString( '<enclosure ', $output );
		$this->assertStringContainsString( esc_url( $generated_url ), $output );

		add_post_meta( $post_id, 'enclosure', "https://example.org/native.jpg\n10\nimage/jpeg" );

		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );

		ob_start();
		( new Feed_Tags( new Image_Data_Resolver() ) )->output_rss2_item();
		$output = (string) ob_get_clean();

		wp_reset_postdata();

		$this->assertStringContainsString( '<media:content ', $output );
		$this->assertStringNotContainsString( '<enclosure ', $output );
	}

	private function create_image_attachment( int $post_id ): int {
		$image_path = DIR_TESTDATA . '/images/canola.jpg';

		$this->assertFileExists( $image_path );

		$attachment_id = self::factory()->attachment->create_upload_object( $image_path, $post_id );

		$this->assertGreaterThan( 0, $attachment_id );

		return $attachment_id;
	}
}
