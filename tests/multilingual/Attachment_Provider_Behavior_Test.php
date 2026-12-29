<?php
/**
 * Provider-neutral attachment behavior suite executed against PressWOW Multi-Language.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

require_once __DIR__ . '/Provider_Behavior_Fixture.php';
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

	public function set_up(): void {
		parent::set_up();

		$this->provider = new PWSOCIMG_MultiLanguage_Provider_Behavior_Fixture();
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
	}

	public function test_selected_provider_is_real_and_exclusive(): void {
		$this->assertSame( (string) getenv( 'PRESSWOW_MULTILINGUAL_PROVIDER' ), $this->provider->provider_name() );
		$this->assertTrue( $this->provider->selected_provider_is_active() );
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

	public function test_ordinary_user_media_remains_provider_managed(): void {
		$image_id = $this->insert_attachment( 'image/jpeg', 'Ordinary user media', 'ordinary.jpg' );

		$this->assertTrue( $this->provider->observed( $image_id ) );
		$this->assertNotSame( array(), $this->provider->translations( $image_id ) );
	}

	public function test_presswow_integrated_mode_keeps_internal_attachments_single(): void {
		$settings                                  = get_option( 'pwmlang_settings', array() );
		$settings                                  = is_array( $settings ) ? $settings : array();
		$settings['post_type_modes']               = is_array( $settings['post_type_modes'] ?? null ) ? $settings['post_type_modes'] : array();
		$settings['post_type_modes']['attachment'] = 'integrated';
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
				'active_post_types'  => array( 'post' ),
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
			array(
				'backgroundColor' => '#224466',
				'layers'          => array(),
			),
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
