<?php
/**
 * Shared attachment behavior suite executed under each real provider.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

require_once __DIR__ . '/Provider_Behavior_Fixture.php';
require_once __DIR__ . '/Polylang_Provider_Behavior_Fixture.php';
require_once __DIR__ . '/MultiLanguage_Provider_Behavior_Fixture.php';

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Services\Font_Resolver;
use PressWOW\SocialImage\Services\Hash_Service;
use PressWOW\SocialImage\Services\Image_Generator;
use PressWOW\SocialImage\Services\Shape_Renderer;
use PressWOW\SocialImage\Services\Template_Service;
use PressWOW\SocialImage\Services\Text_Renderer;

final class Attachment_Provider_Behavior_Test extends WP_UnitTestCase {
	private PWSOCIMG_Provider_Behavior_Fixture $provider;

	/** @var array<int, string> */
	private array $files = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		if ( 'polylang' !== (string) getenv( 'PRESSWOW_MULTILINGUAL_PROVIDER' ) ) {
			return;
		}

		PLL()->model->clean_languages_cache();
		foreach (
			array(
				array( 'slug' => 'en', 'locale' => 'en_US', 'name' => 'English', 'flag_code' => 'us' ),
				array( 'slug' => 'de', 'locale' => 'de_DE', 'name' => 'Deutsch', 'flag_code' => 'ch' ),
			) as $language
		) {
			if ( PLL()->model->get_language( $language['slug'] ) ) {
				continue;
			}

			$result = PLL()->model->add_language(
				array(
					'locale'         => $language['locale'],
					'name'           => $language['name'],
					'slug'           => $language['slug'],
					'flag_code'      => $language['flag_code'],
					'no_default_cat' => true,
				)
			);
			if ( is_wp_error( $result ) ) {
				throw new RuntimeException( $result->get_error_message() );
			}
		}

		PLL()->model->update_default_lang( 'en' );
		if ( null === PLL()->posts ) {
			PLL()->init();
		}
	}

	public function set_up(): void {
		parent::set_up();

		$this->provider = 'polylang' === getenv( 'PRESSWOW_MULTILINGUAL_PROVIDER' )
			? new PWSOCIMG_Polylang_Provider_Behavior_Fixture()
			: new PWSOCIMG_MultiLanguage_Provider_Behavior_Fixture();
		$this->provider->set_up();
	}

	public function tear_down(): void {
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		$this->files = array();

		parent::tear_down();
		if ( 'polylang' === (string) getenv( 'PRESSWOW_MULTILINGUAL_PROVIDER' ) ) {
			PLL()->model->clean_languages_cache();
			wp_cache_flush();
		}
	}

	public function test_selected_provider_is_real_and_exclusive(): void {
		$this->assertSame( (string) getenv( 'PRESSWOW_MULTILINGUAL_PROVIDER' ), $this->provider->provider_name() );
		$this->assertTrue( $this->provider->selected_provider_is_active() );
		$this->assertFalse( $this->provider->other_provider_is_active() );
	}

	public function test_generated_attachment_stays_single_and_untranslated_on_creation_and_recheck(): void {
		$before        = $this->attachment_count();
		$attachment_id = $this->generate_social_image();

		$this->assertSame( $before + 1, $this->attachment_count() );
		$this->assertSame( '1', get_post_meta( $attachment_id, '_pwsocimg_generated', true ) );
		$this->assertSame( array(), $this->provider->translations( $attachment_id ) );

		$post_data = get_post( $attachment_id, ARRAY_A );
		$this->assertIsArray( $post_data );
		$this->assertFalse( apply_filters( 'pwmlang_should_translate_attachment', true, $attachment_id, $post_data ) );

		$this->provider->recheck_internal_attachment( $attachment_id );
		$this->assertSame( array(), $this->provider->translations( $attachment_id ) );
	}

	public function test_font_attachment_stays_single_and_untranslated_on_creation_and_recheck(): void {
		$before        = $this->attachment_count();
		$attachment_id = $this->insert_attachment( 'font/sfnt', 'Internal font', 'font.ttf' );

		$this->assertSame( $before + 1, $this->attachment_count() );
		$this->assertSame( array(), $this->provider->translations( $attachment_id ) );
		$this->provider->recheck_internal_attachment( $attachment_id );
		$this->assertSame( array(), $this->provider->translations( $attachment_id ) );
	}

	public function test_failed_font_insert_leaves_provider_available_to_the_next_image(): void {
		global $wpdb;

		$posts_table     = $wpdb->posts;
		$suppress_errors = $wpdb->suppress_errors();
		try {
			$wpdb->posts = $posts_table . '_missing';
			$result      = wp_insert_attachment(
				array(
					'post_mime_type' => 'font/sfnt',
					'post_title'     => 'Failed font',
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
		$image_id = $this->insert_attachment( 'image/jpeg', 'Image after failure', 'after-failure.jpg' );
		$this->assertTrue( $this->provider->observed( $image_id ) );
	}

	public function test_nested_image_during_font_insert_is_provider_managed_while_font_is_not(): void {
		$nested_image_id = 0;
		$insert_nested   = function ( array $data ) use ( &$nested_image_id, &$insert_nested ): array {
			if ( 'font/sfnt' !== ( $data['post_mime_type'] ?? '' ) ) {
				return $data;
			}

			remove_filter( 'wp_insert_attachment_data', $insert_nested, 20 );
			$nested_image_id = $this->insert_attachment( 'image/jpeg', 'Nested image', 'nested.jpg' );

			return $data;
		};
		add_filter( 'wp_insert_attachment_data', $insert_nested, 20, 1 );

		try {
			$font_id = $this->insert_attachment( 'font/sfnt', 'Font with nested image', 'nested-font.ttf' );
		} finally {
			remove_filter( 'wp_insert_attachment_data', $insert_nested, 20 );
		}

		$this->assertGreaterThan( 0, $nested_image_id );
		$this->assertTrue( $this->provider->observed( $nested_image_id ) );
		$this->assertFalse( $this->provider->observed( $font_id ) );
	}

	public function test_successful_font_then_image_suppresses_only_the_font(): void {
		$font_id  = $this->insert_attachment( 'font/sfnt', 'Sequential font', 'sequential.ttf' );
		$image_id = $this->insert_attachment( 'image/jpeg', 'Sequential image', 'sequential.jpg' );

		$this->assertFalse( $this->provider->observed( $font_id ) );
		$this->assertTrue( $this->provider->observed( $image_id ) );
	}

	public function test_ordinary_user_media_remains_provider_managed(): void {
		$image_id = $this->insert_attachment( 'image/jpeg', 'Ordinary user media', 'ordinary.jpg' );

		$this->assertTrue( $this->provider->observed( $image_id ) );
		$this->assertNotSame( array(), $this->provider->translations( $image_id ) );
	}

	public function test_presswow_integrated_mode_keeps_internal_attachments_single(): void {
		if ( 'presswow-multilanguage' !== $this->provider->provider_name() ) {
			$this->markTestSkipped( 'Polylang has no integrated one-record mode.' );
		}

		$settings                                    = get_option( 'pwmlang_settings', array() );
		$settings                                    = is_array( $settings ) ? $settings : array();
		$settings['post_type_modes']                 = is_array( $settings['post_type_modes'] ?? null ) ? $settings['post_type_modes'] : array();
		$settings['post_type_modes']['attachment']   = 'integrated';
		update_option( 'pwmlang_settings', $settings, false );
		wp_cache_flush();

		$before   = $this->attachment_count();
		$image_id = $this->generate_social_image();
		$font_id  = $this->insert_attachment( 'font/sfnt', 'Integrated mode font', 'integrated.ttf' );

		$this->assertSame( $before + 2, $this->attachment_count() );
		$this->assertSame( array(), $this->provider->translations( $image_id ) );
		$this->assertSame( array(), $this->provider->translations( $font_id ) );
	}

	private function insert_attachment( string $mime_type, string $title, string $filename ): int {
		$uploads = wp_upload_dir();
		$file    = trailingslashit( $uploads['path'] ) . wp_unique_filename( $uploads['path'], $filename );
		file_put_contents( $file, 'PressWOW multilingual attachment fixture' );
		$this->files[] = $file;

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $mime_type,
				'post_title'     => $title,
				'post_status'    => 'inherit',
			),
			$file,
			0,
			true
		);

		$this->assertIsInt( $attachment_id );

		return $attachment_id;
	}

	private function generate_social_image(): int {
		update_option(
			Settings_Repository::OPTION,
			array(
				'jpeg_quality'       => 85,
				'enabled_post_types' => array( 'post' ),
			),
			false
		);

		$settings         = new Settings_Repository();
		$template_service = new Template_Service( $settings );
		$font_resolver    = new Font_Resolver( $settings );
		$generator        = new Image_Generator(
			new Text_Renderer( $font_resolver ),
			new Shape_Renderer(),
			new Hash_Service(),
			$template_service,
			$settings
		);
		$post_id          = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Provider matrix generated image',
			)
		);
		$template_id      = $template_service->create_template(
			'Provider matrix template',
			array( 'backgroundColor' => '#224466', 'layers' => array() ),
			array( 'post' )
		);
		$attachment_id    = $generator->generate( $post_id, $template_id );

		$this->assertIsInt( $attachment_id );

		return $attachment_id;
	}

	private function attachment_count(): int {
		global $wpdb;

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'" );
	}
}
