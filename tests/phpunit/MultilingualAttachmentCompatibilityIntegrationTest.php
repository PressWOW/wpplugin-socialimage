<?php
/**
 * Multilingual attachment compatibility integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

final class MultilingualAttachmentCompatibilityIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	public function test_generated_attachment_is_internal_and_opted_out_of_multilanguage_translation(): void {
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Generated social image',
				'post_status'    => 'inherit',
			)
		);
		update_post_meta( $attachment_id, '_pwsocimg_generated', '1' );

		$post_data = get_post( $attachment_id, ARRAY_A );

		$this->assertIsArray( $post_data );
		$this->assertTrue( pwsocimg_is_internal_attachment( $attachment_id, $post_data ) );
		$this->assertFalse( apply_filters( 'pwmlang_should_translate_attachment', true, $attachment_id, $post_data ) );
	}

	public function test_font_attachment_is_internal_and_opted_out_of_multilanguage_translation(): void {
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'post_mime_type' => 'font/sfnt',
				'post_title'     => 'Custom social image font',
				'post_status'    => 'inherit',
			)
		);
		$post_data    = get_post( $attachment_id, ARRAY_A );

		$this->assertIsArray( $post_data );
		$this->assertTrue( pwsocimg_is_internal_attachment( $attachment_id, $post_data ) );
		$this->assertFalse( apply_filters( 'pwmlang_should_translate_attachment', true, $attachment_id, $post_data ) );
	}

	public function test_user_media_and_existing_provider_decisions_remain_unchanged(): void {
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'User media',
				'post_status'    => 'inherit',
			)
		);
		$post_data    = get_post( $attachment_id, ARRAY_A );

		$this->assertIsArray( $post_data );
		$this->assertFalse( pwsocimg_is_internal_attachment( $attachment_id, $post_data ) );
		$this->assertTrue( apply_filters( 'pwmlang_should_translate_attachment', true, $attachment_id, $post_data ) );
		$this->assertFalse( apply_filters( 'pwmlang_should_translate_attachment', false, $attachment_id, $post_data ) );
	}

	public function test_failed_font_insert_restores_attachment_callbacks_immediately(): void {
		global $wpdb;

		$calls = array();
		$probe = static function ( int $attachment_id ) use ( &$calls ): void {
			$calls[] = $attachment_id;
		};
		add_action( 'add_attachment', $probe, 100, 1 );

		$posts_table     = $wpdb->posts;
		$suppress_errors = $wpdb->suppress_errors();
		try {
			$wpdb->posts = $posts_table . '_missing';
			$result      = wp_insert_attachment(
				array(
					'post_mime_type' => 'font/sfnt',
					'post_title'     => 'Failed internal font',
					'post_status'    => 'inherit',
				),
				false,
				0,
				true
			);
		} finally {
			$wpdb->posts = $posts_table;
			$wpdb->suppress_errors( $suppress_errors );
		}

		$this->assertWPError( $result );
		$this->assertSame( 'db_insert_error', $result->get_error_code() );

		$image_id = $this->insert_attachment( 'image/jpeg', 'Image after failed font' );
		$this->assertSame( array( $image_id ), $calls );

		remove_action( 'add_attachment', $probe, 100 );
	}

	public function test_nested_image_insert_during_font_insert_keeps_each_lifecycle_scoped(): void {
		$calls          = array();
		$nested_image_id = 0;
		$probe          = static function ( int $attachment_id ) use ( &$calls ): void {
			$calls[] = $attachment_id;
		};
		$insert_nested  = function ( array $data ) use ( &$nested_image_id, &$insert_nested ): array {
			if ( 'font/sfnt' !== ( $data['post_mime_type'] ?? '' ) ) {
				return $data;
			}

			remove_filter( 'wp_insert_attachment_data', $insert_nested, 20 );
			$nested_image_id = $this->insert_attachment( 'image/jpeg', 'Nested user image' );

			return $data;
		};

		add_action( 'add_attachment', $probe, 100, 1 );
		add_filter( 'wp_insert_attachment_data', $insert_nested, 20, 1 );

		try {
			$font_id = $this->insert_attachment( 'font/sfnt', 'Internal font with nested image' );

			$this->assertGreaterThan( 0, $nested_image_id );
			$this->assertSame( array( $nested_image_id ), $calls );
			$this->assertNotContains( $font_id, $calls );
		} finally {
			remove_filter( 'wp_insert_attachment_data', $insert_nested, 20 );
			remove_action( 'add_attachment', $probe, 100 );
		}
	}

	public function test_successful_font_then_image_suppresses_only_font_lifecycle(): void {
		$calls = array();
		$probe = static function ( int $attachment_id ) use ( &$calls ): void {
			$calls[] = $attachment_id;
		};
		add_action( 'add_attachment', $probe, 100, 1 );

		try {
			$font_id  = $this->insert_attachment( 'font/sfnt', 'Internal font' );
			$image_id = $this->insert_attachment( 'image/jpeg', 'User image' );

			$this->assertNotContains( $font_id, $calls );
			$this->assertSame( array( $image_id ), $calls );
		} finally {
			remove_action( 'add_attachment', $probe, 100 );
		}
	}

	private function insert_attachment( string $mime_type, string $title ): int {
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $mime_type,
				'post_title'     => $title,
				'post_status'    => 'inherit',
			)
		);

		$this->assertIsInt( $attachment_id );

		return $attachment_id;
	}
}
