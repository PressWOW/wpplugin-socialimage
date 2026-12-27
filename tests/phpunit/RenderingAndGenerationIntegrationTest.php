<?php
/**
 * Rendering and image generation integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Admin\Asset_Loader;
use PressWOW\SocialImage\Admin\Settings_Page;
use PressWOW\SocialImage\Admin\Template_Admin;
use PressWOW\SocialImage\Frontend\Feed_Tags;
use PressWOW\SocialImage\Frontend\Meta_Tags;
use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Plugin;
use PressWOW\SocialImage\Services\Font_Resolver;
use PressWOW\SocialImage\Services\Generated_Media_Guard;
use PressWOW\SocialImage\Services\Hash_Service;
use PressWOW\SocialImage\Services\Image_Generator;
use PressWOW\SocialImage\Services\Shape_Renderer;
use PressWOW\SocialImage\Services\Template_Service;
use PressWOW\SocialImage\Services\Text_Renderer;

final class RenderingAndGenerationIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	private Template_Service $template_service;
	private Settings_Repository $settings;
	private Image_Generator $image_generator;

	public function set_up(): void {
		parent::set_up();

		$this->settings         = new Settings_Repository();
		$this->template_service = new Template_Service( $this->settings );
		$font_resolver          = new Font_Resolver( $this->settings );
		$this->image_generator  = new Image_Generator(
			new Text_Renderer( $font_resolver ),
			new Shape_Renderer(),
			new Hash_Service(),
			$this->template_service,
			$this->settings
		);
	}

	public function test_plugin_request_audience_composition_keeps_generation_and_admin_services_lazy(): void {
		$fresh = ( new \ReflectionClass( Plugin::class ) )->newInstanceWithoutConstructor();
		$fresh->init();

		foreach ( array( 'settings_repository', 'template_post_type', 'template_service', 'editor_integration', 'sidebar_panel' ) as $shared ) {
			$this->assertNotNull( $fresh->get_service( $shared ), "Expected shared service '{$shared}' at boot." );
		}

		foreach ( array(
			'settings_page',
			'template_admin',
			'asset_loader',
			'generated_media_guard',
			'meta_tags',
			'feed_tags',
			'image_data_resolver',
			'template_controller',
			'preview_controller',
			'regenerate_controller',
			'abilities_registrar',
			'font_resolver',
			'text_renderer',
			'shape_renderer',
			'hash_service',
			'image_generator',
		) as $lazy ) {
			$this->assertNull( $fresh->get_service( $lazy ), "Expected deferred service '{$lazy}' to remain lazy at boot." );
		}

		$this->assertSame( 0, has_action( 'wp', array( $fresh, 'register_frontend_hooks' ) ) );
		$this->assertSame( 5, has_action( 'rest_api_init', array( $fresh, 'register_rest_hooks' ) ) );
		$this->assertSame( 20, has_action( 'wp_after_insert_post', array( $fresh, 'maybe_generate_on_save' ) ) );
		$this->assertSame( 10, has_action( 'wp_abilities_api_categories_init', array( $fresh, 'register_ability_categories' ) ) );
		$this->assertSame( 10, has_action( 'wp_abilities_api_init', array( $fresh, 'register_abilities' ) ) );

		$fresh->maybe_generate_on_thumbnail_change( 1, 1, '_unrelated_meta', 'value' );
		$fresh->maybe_generate_on_social_image_meta_change( 1, 1, '_unrelated_meta', 'value' );
		$this->assertNull( $fresh->get_service( 'image_generator' ) );

		$fresh->register_frontend_hooks();
		$meta_tags = $fresh->get_service( 'meta_tags' );
		$feed_tags = $fresh->get_service( 'feed_tags' );
		$this->assertInstanceOf( Meta_Tags::class, $meta_tags );
		$this->assertInstanceOf( Feed_Tags::class, $feed_tags );
		$this->assertSame( 2, has_action( 'wp_head', array( $meta_tags, 'output_meta_tags' ) ) );
		$this->assertSame( 10, has_action( 'rss2_ns', array( $feed_tags, 'output_rss2_namespace' ) ) );
		$this->assertNull( $fresh->get_service( 'image_generator' ) );
		$this->assertNull( $fresh->get_service( 'settings_page' ) );

		$fresh->register_frontend_hooks();
		$this->assertSame( $meta_tags, $fresh->get_service( 'meta_tags' ) );

		$previous_rest_server     = $GLOBALS['wp_rest_server'] ?? null;
		$GLOBALS['wp_rest_server'] = new WP_REST_Server();
		try {
			do_action( 'rest_api_init' );
		} finally {
			$GLOBALS['wp_rest_server'] = $previous_rest_server;
		}

		$guard = $fresh->get_service( 'generated_media_guard' );
		$this->assertNotNull( $fresh->get_service( 'template_controller' ) );
		$this->assertNotNull( $fresh->get_service( 'preview_controller' ) );
		$this->assertNotNull( $fresh->get_service( 'regenerate_controller' ) );
		$this->assertInstanceOf( Generated_Media_Guard::class, $guard );
		$this->assertInstanceOf( Image_Generator::class, $fresh->get_service( 'image_generator' ) );
		$this->assertSame( 10, has_filter( 'rest_attachment_query', array( $guard, 'hide_generated_media_rest' ) ) );
		$this->assertSame( 10, has_filter( 'rest_request_before_callbacks', array( $guard, 'strip_readonly_generated_meta' ) ) );
	}

	public function test_admin_media_guard_hides_generated_attachments_without_composing_generator(): void {
		$post_id      = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$regular_id   = $this->create_image_attachment( $post_id );
		$generated_id = $this->create_image_attachment( $post_id );
		update_post_meta( $generated_id, '_pwsocimg_generated', '1' );

		set_current_screen( 'upload' );

		try {
			$admin_plugin = ( new \ReflectionClass( Plugin::class ) )->newInstanceWithoutConstructor();
			$admin_plugin->init();

			$guard = $admin_plugin->get_service( 'generated_media_guard' );
			$this->assertInstanceOf( Settings_Page::class, $admin_plugin->get_service( 'settings_page' ) );
			$this->assertInstanceOf( Template_Admin::class, $admin_plugin->get_service( 'template_admin' ) );
			$this->assertInstanceOf( Asset_Loader::class, $admin_plugin->get_service( 'asset_loader' ) );
			$this->assertInstanceOf( Font_Resolver::class, $admin_plugin->get_service( 'font_resolver' ) );
			$this->assertInstanceOf( Generated_Media_Guard::class, $guard );
			$this->assertNull( $admin_plugin->get_service( 'image_generator' ) );

			$existing_clause = array(
				'key'     => '_wp_attachment_metadata',
				'compare' => 'EXISTS',
			);
			$expected_meta   = array(
				'relation' => 'AND',
				array( $existing_clause ),
				array(
					'key'     => '_pwsocimg_generated',
					'compare' => 'NOT EXISTS',
				),
			);

			$media_args = apply_filters(
				'ajax_query_attachments_args',
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'posts_per_page' => 50,
					'fields'         => 'ids',
					'meta_query'     => array( $existing_clause ),
				)
			);
			$this->assertSame( $expected_meta, $media_args['meta_query'] );

			$ajax_query = new WP_Query( $media_args );
			$this->assertContains( $regular_id, $ajax_query->posts );
			$this->assertNotContains( $generated_id, $ajax_query->posts );

			$secondary_query = new WP_Query(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'posts_per_page' => 50,
					'fields'         => 'ids',
					'meta_query'     => array( $existing_clause ),
				)
			);
			$this->assertSame( array( $existing_clause ), $secondary_query->get( 'meta_query' ) );
			$this->assertContains( $regular_id, $secondary_query->posts );
			$this->assertContains( $generated_id, $secondary_query->posts );

			$main_query              = new WP_Query();
			$previous_main_query     = $GLOBALS['wp_the_query'];
			$GLOBALS['wp_the_query'] = $main_query;
			try {
				$main_ids = $main_query->query(
					array(
						'post_type'      => 'attachment',
						'post_status'    => 'inherit',
						'posts_per_page' => 50,
						'fields'         => 'ids',
						'meta_query'     => array( $existing_clause ),
					)
				);
			} finally {
				$GLOBALS['wp_the_query'] = $previous_main_query;
			}

			$this->assertSame( $expected_meta, $main_query->get( 'meta_query' ) );
			$this->assertContains( $regular_id, $main_ids );
			$this->assertNotContains( $generated_id, $main_ids );
			$this->assertNull( $admin_plugin->get_service( 'image_generator' ) );
		} finally {
			set_current_screen( 'front' );
		}
	}

	public function test_font_resolver_supports_bundled_and_custom_font_variants(): void {
		$uploads     = wp_upload_dir();
		$custom_file = trailingslashit( $uploads['basedir'] ) . 'pwsocimg-custom-font.ttf';

		$this->assertTrue( copy( PWSOCIMG_PATH . 'assets/fonts/Inter-Regular.ttf', $custom_file ) );

		update_option(
			Settings_Repository::OPTION,
			array(
				'custom_fonts' => array(
					array(
						'family_name' => 'PressWOW Custom',
						'variants'    => array(
							array(
								'weight' => '400',
								'style'  => 'normal',
								'file'   => trailingslashit( $uploads['baseurl'] ) . 'pwsocimg-custom-font.ttf?ver=1',
							),
						),
					),
				),
			)
		);

		$resolver = new Font_Resolver( new Settings_Repository() );

		$this->assertSame( PWSOCIMG_PATH . 'assets/fonts/Inter-Regular.ttf', $resolver->resolve( '"Inter", serif', 'regular', 'normal' ) );
		$this->assertSame( PWSOCIMG_PATH . 'assets/fonts/Inter-BoldItalic.ttf', $resolver->resolve( 'Inter', '900', 'italic' ) );
		$this->assertSame( $custom_file, $resolver->resolve( "'PressWOW Custom', serif", '700', 'italic' ) );
		$this->assertSame( '600', $resolver->normalize_weight( 'semibold' ) );
		$this->assertSame( '400', $resolver->normalize_weight( 'not-a-weight' ) );

		$fonts = $resolver->get_available_fonts();

		$this->assertContains( 'Inter', wp_list_pluck( $fonts, 'family' ) );
		$this->assertContains( 'PressWOW Custom', wp_list_pluck( $fonts, 'family' ) );
	}

	public function test_text_and_shape_renderers_change_the_canvas_and_wrap_text(): void {
		$font     = PWSOCIMG_PATH . 'assets/fonts/Inter-Regular.ttf';
		$text     = new Text_Renderer( new Font_Resolver( new Settings_Repository() ) );
		$shape    = new Shape_Renderer();
		$image    = imagecreatetruecolor( 320, 180 );

		$this->assertInstanceOf( GdImage::class, $image );

		$background = imagecolorallocate( $image, 0, 0, 0 );
		imagefill( $image, 0, 0, $background );
		$before = imagecolorat( $image, 20, 20 );

		$shape->render(
			$image,
			array(
				'shapeType'    => 'rectangle',
				'x'            => 10,
				'y'            => 10,
				'width'        => 80,
				'height'       => 40,
				'fillColor'    => '#ff0000',
				'strokeColor'  => '#ffffff',
				'strokeWidth'  => 2,
				'opacity'      => 1,
			)
		);
		$shape->render(
			$image,
			array(
				'shapeType'   => 'circle',
				'x'           => 110,
				'y'           => 10,
				'width'       => 50,
				'height'      => 50,
				'fillColor'   => '#00ff00',
				'opacity'     => 0.8,
			)
		);
		$shape->render(
			$image,
			array(
				'shapeType'   => 'line',
				'x'           => 10,
				'y'           => 80,
				'width'       => 150,
				'height'      => 40,
				'strokeColor' => '#0000ff',
				'strokeWidth' => 4,
				'opacity'     => 1,
			)
		);

		$text->render(
			$image,
			array(
				'x'                => 10,
				'y'                => 110,
				'width'            => 220,
				'height'           => 60,
				'fontSize'         => 18,
				'fontFamily'       => 'Inter',
				'fontWeight'       => 'normal',
				'fontStyle'        => 'normal',
				'color'            => '#ffffff',
				'textAlign'        => 'center',
				'verticalAlign'    => 'bottom',
				'lineHeight'       => 1.2,
				'textDecoration'   => 'underline',
				'textShadow'       => true,
				'textShadowColor'  => '#333333',
			),
			'Social image headline with wrapping'
		);

		$this->assertNotSame( $before, imagecolorat( $image, 20, 20 ) );
		$this->assertGreaterThan( 1, count( $text->word_wrap( 'one two three four five', 14, $font, 70 ) ) );

		$truncated = $text->truncate_to_fit(
			array( 'A long first line', 'A long second line', 'A long third line' ),
			18,
			1.2,
			22,
			$font,
			100
		);

		$this->assertCount( 1, $truncated );
		$this->assertStringEndsWith( '...', $truncated[0] );
		$this->assertGreaterThan( 0, $text->measure_text( 'PressWOW', 18, $font )[0] );
	}

	public function test_generate_composites_layers_saves_attachment_hash_and_replaces_previous_image(): void {
		$post_id     = $this->create_post_with_taxonomies();
		$featured_id = $this->create_image_attachment( $post_id );
		$overlay_id  = $this->create_image_attachment( $post_id );

		set_post_thumbnail( $post_id, $featured_id );
		update_post_meta( $post_id, '_pwsocimg_headline', 'Custom generated headline' );
		update_option(
			Settings_Repository::OPTION,
			array(
				'jpeg_quality'       => 85,
				'enabled_post_types' => array( 'post' ),
			)
		);

		$template_id = $this->template_service->create_template( 'Full Render Template', $this->generation_config( $overlay_id ), array( 'post' ) );

		$add_attachment_calls    = 0;
		$delete_attachment_calls = 0;
		add_action(
			'add_attachment',
			static function () use ( &$add_attachment_calls ): void {
				$add_attachment_calls++;
			}
		);
		add_action(
			'delete_attachment',
			static function () use ( &$delete_attachment_calls ): void {
				$delete_attachment_calls++;
			}
		);

		$first_id = $this->image_generator->generate( $post_id, $template_id );

		$this->assertIsInt( $first_id );
		$this->assertSame( 0, $add_attachment_calls );
		$this->assertSame( '1', get_post_meta( $first_id, '_pwsocimg_generated', true ) );
		$this->assertSame( $first_id, (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true ) );
		$this->assertNotSame( '', get_post_meta( $post_id, '_pwsocimg_hash', true ) );
		$generated_post_data = get_post( $first_id, ARRAY_A );
		$this->assertIsArray( $generated_post_data );
		$this->assertFalse( apply_filters( 'pwmlang_should_translate_attachment', true, $first_id, $generated_post_data ) );

		$file = get_attached_file( $first_id );
		$this->assertIsString( $file );
		$this->assertFileExists( $file );
		$this->assertSame( array( 1200, 630 ), array_slice( getimagesize( $file ), 0, 2 ) );

		$second_id = $this->image_generator->generate( $post_id, $template_id );

		$this->assertIsInt( $second_id );
		$this->assertNotSame( $first_id, $second_id );
		$this->assertNull( get_post( $first_id ) );
		$this->assertSame( 0, $delete_attachment_calls );
		$this->assertFalse( $this->image_generator->generate( $post_id, 999999 ) );

		$user_attachment_id = $this->create_image_attachment( $post_id );
		$this->assertSame( 1, $add_attachment_calls );
		wp_delete_attachment( $user_attachment_id, true );
		$this->assertSame( 1, $delete_attachment_calls );
	}

	public function test_generate_renders_avif_featured_image_layer(): void {
		if ( ! function_exists( 'imageavif' ) || ! function_exists( 'imagecreatefromavif' ) ) {
			$this->markTestSkipped( 'GD AVIF encoding and decoding are required for this regression test.' );
		}

		$post_id     = $this->create_post_with_taxonomies();
		$featured_id = $this->create_solid_avif_attachment( $post_id, 220, 30, 20 );
		$template_id = $this->template_service->create_template(
			'AVIF Featured Image Template',
			array(
				'backgroundColor' => '#000000',
				'layers'          => array(
					array(
						'type'    => 'featured_image',
						'visible' => true,
						'x'       => 0,
						'y'       => 0,
						'width'   => 1200,
						'height'  => 630,
						'fit'     => 'stretch',
					),
				),
			),
			array( 'post' )
		);

		set_post_thumbnail( $post_id, $featured_id );

		$generated_id = $this->image_generator->generate( $post_id, $template_id );

		$this->assertIsInt( $generated_id );

		$generated_file = get_attached_file( $generated_id );
		$this->assertIsString( $generated_file );

		$generated = imagecreatefromjpeg( $generated_file );
		$this->assertInstanceOf( GdImage::class, $generated );

		$color = imagecolorsforindex( $generated, imagecolorat( $generated, 600, 315 ) );
		$this->assertGreaterThan( 180, $color['red'] );
		$this->assertLessThan( 70, $color['green'] );
		$this->assertLessThan( 70, $color['blue'] );
	}

	public function test_generate_keeps_jpeg_when_global_output_format_forces_avif(): void {
		if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/avif' ) ) ) {
			$this->markTestSkipped( 'The image editor requires AVIF output support for this regression test.' );
		}

		$post_id = $this->create_post_with_taxonomies();
		$template_id = $this->template_service->create_template(
			'JPEG Delivery Template',
			array(
				'backgroundColor' => '#224466',
				'layers'          => array(),
			),
			array( 'post' )
		);

		$force_avif = static function ( array $output_format ): array {
			$output_format['image/jpeg'] = 'image/avif';

			return $output_format;
		};

		add_filter( 'image_editor_output_format', $force_avif );

		try {
			$generated_id = $this->image_generator->generate( $post_id, $template_id );
		} finally {
			remove_filter( 'image_editor_output_format', $force_avif );
		}

		$this->assertIsInt( $generated_id );

		$generated_file = get_attached_file( $generated_id );
		$metadata       = wp_get_attachment_metadata( $generated_id );
		$generated_url  = wp_get_attachment_url( $generated_id );

		$this->assertIsString( $generated_file );
		$this->assertIsArray( $metadata );
		$this->assertIsString( $generated_url );
		$this->assertStringEndsWith( '.jpg', $generated_file );
		$this->assertStringEndsWith( '.jpg', (string) $metadata['file'] );
		$this->assertStringEndsWith( '.jpg', $generated_url );
		$this->assertSame( 'image/jpeg', get_post_mime_type( $generated_id ) );
	}

	public function test_generation_hooks_respect_publish_status_post_type_hash_and_meta_changes(): void {
		$post_id     = $this->create_post_with_taxonomies();
		$featured_id = $this->create_image_attachment( $post_id );
		$template_id = $this->template_service->create_template( 'Automatic Template', $this->generation_config( 0 ), array( 'post' ) );

		set_post_thumbnail( $post_id, $featured_id );
		update_option(
			Settings_Repository::OPTION,
			array(
				'enabled_post_types' => array( 'post' ),
				'default_templates'  => array(
					array(
						'post_type' => 'post',
						'template'  => $template_id,
					),
				),
			)
		);

		$generated = 0;
		add_action(
			'pwsocimg_image_generated',
			static function () use ( &$generated ): void {
				$generated++;
			}
		);

		$this->image_generator->maybe_generate_on_save( $post_id, get_post( $post_id ) );

		$this->assertSame( 1, $generated );
		$this->assertFalse( $this->image_generator->needs_regeneration( $post_id, $template_id ) );

		$this->image_generator->maybe_generate_on_save( $post_id, get_post( $post_id ) );
		$this->assertSame( 1, $generated );

		update_post_meta( $post_id, '_pwsocimg_headline', 'Updated headline' );
		$this->image_generator->maybe_generate_on_social_image_meta_change( 1, $post_id, '_pwsocimg_headline', 'Updated headline' );
		$this->assertSame( 1, $generated );
		$this->image_generator->flush_pending_auto_generations();
		$this->assertSame( 2, $generated );

		$this->image_generator->maybe_generate_on_thumbnail_change( 1, $post_id, 'not_thumbnail', 0 );
		$this->assertSame( 2, $generated );

		// Deactivated post types skip automatic and manual generation.
		$inactive_page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Inactive Page',
			)
		);
		$page_thumb_id    = $this->create_image_attachment( $inactive_page_id );
		$page_template_id = $this->template_service->create_template( 'Page Template', $this->generation_config( 0 ), array( 'page' ) );
		set_post_thumbnail( $inactive_page_id, $page_thumb_id );
		update_post_meta( $inactive_page_id, '_pwsocimg_template_id', $page_template_id );

		$this->image_generator->maybe_generate_on_save( $inactive_page_id, get_post( $inactive_page_id ) );
		$this->assertSame( 2, $generated );
		$inactive_result = $this->image_generator->regenerate_for_post( $inactive_page_id, $page_template_id );
		$this->assertWPError( $inactive_result );
		$this->assertSame( 'post_type_inactive', $inactive_result->get_error_code() );

		// Active manual-only post types skip automatic hooks, but allow manual generation.
		update_option(
			Settings_Repository::OPTION,
			array(
				'active_post_types'  => array( 'post', 'page' ),
				'enabled_post_types' => array( 'post' ),
				'default_templates'  => array(
					array(
						'post_type' => 'post',
						'template'  => $template_id,
					),
					array(
						'post_type' => 'page',
						'template'  => $page_template_id,
					),
				),
			)
		);

		$this->image_generator->maybe_generate_on_save( $inactive_page_id, get_post( $inactive_page_id ) );
		$this->image_generator->maybe_generate_on_thumbnail_change( 1, $inactive_page_id, '_thumbnail_id', $page_thumb_id );
		$this->image_generator->maybe_generate_on_social_image_meta_change( 1, $inactive_page_id, '_pwsocimg_headline', 'Manual only' );
		$this->assertSame( 2, $generated );

		$manual_result = $this->image_generator->regenerate_for_post( $inactive_page_id, $page_template_id );
		$this->assertIsArray( $manual_result );
		$this->assertTrue( $manual_result['success'] );
		$this->assertSame( 3, $generated );
	}

	private function create_post_with_taxonomies(): int {
		$user_id = self::factory()->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'Ada Author',
			)
		);
		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Renderable Post',
				'post_author' => $user_id,
			)
		);

		$category_id = self::factory()->category->create( array( 'name' => 'Launches' ) );
		wp_set_post_categories( $post_id, array( $category_id ) );
		wp_set_post_tags( $post_id, array( 'Featured', 'PressWOW' ) );

		return $post_id;
	}

	private function create_image_attachment( int $post_id ): int {
		$attachment_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post_id );

		$this->assertGreaterThan( 0, $attachment_id );

		return $attachment_id;
	}

	private function create_solid_avif_attachment( int $post_id, int $red, int $green, int $blue ): int {
		$uploads = wp_upload_dir();
		$file    = trailingslashit( $uploads['path'] ) . uniqid( 'pwsocimg-avif-source-', true ) . '.avif';
		$image   = imagecreatetruecolor( 64, 64 );

		$this->assertInstanceOf( GdImage::class, $image );

		$color = imagecolorallocate( $image, $red, $green, $blue );
		imagefill( $image, 0, 0, $color );

		$this->assertTrue( imageavif( $image, $file, 90 ) );

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/avif',
				'post_title'     => 'AVIF source',
				'post_status'    => 'inherit',
			),
			$file,
			$post_id
		);

		$this->assertIsInt( $attachment_id );

		wp_update_attachment_metadata(
			$attachment_id,
			array(
				'width'    => 64,
				'height'   => 64,
				'file'     => _wp_relative_upload_path( $file ),
				'filesize' => (int) filesize( $file ),
				'sizes'    => array(),
			)
		);

		return $attachment_id;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function generation_config( int $overlay_id ): array {
		$layers = array(
			array(
				'type'    => 'featured_image',
				'visible' => true,
				'x'       => 0,
				'y'       => 0,
				'width'   => 400,
				'height'  => 210,
				'fit'     => 'cover',
			),
			array(
				'type'    => 'featured_image',
				'visible' => true,
				'x'       => 400,
				'y'       => 0,
				'width'   => 400,
				'height'  => 210,
				'fit'     => 'contain',
			),
			array(
				'type'    => 'featured_image',
				'visible' => true,
				'x'       => 800,
				'y'       => 0,
				'width'   => 400,
				'height'  => 210,
				'fit'     => 'stretch',
			),
			array(
				'type'        => 'shape',
				'visible'     => true,
				'shapeType'   => 'rectangle',
				'x'           => 0,
				'y'           => 220,
				'width'       => 1200,
				'height'      => 80,
				'fillColor'   => '#111111',
				'strokeColor' => '#ffffff',
				'strokeWidth' => 2,
				'opacity'     => 0.8,
			),
			array(
				'type'      => 'shape',
				'visible'   => true,
				'shapeType' => 'circle',
				'x'         => 40,
				'y'         => 340,
				'width'     => 120,
				'height'    => 120,
				'fillColor' => '#ffcc00',
				'opacity'   => 0.75,
			),
			array(
				'type'        => 'shape',
				'visible'     => true,
				'shapeType'   => 'line',
				'x'           => 40,
				'y'           => 500,
				'width'       => 400,
				'height'      => 20,
				'strokeColor' => '#ffffff',
				'strokeWidth' => 5,
				'opacity'     => 1,
			),
		);

		foreach ( array( 'title', 'image_headline', 'date', 'author', 'categories', 'tags' ) as $index => $text_type ) {
			$layers[] = array(
				'type'           => 'text',
				'visible'        => true,
				'textType'       => $text_type,
				'x'              => 190,
				'y'              => 320 + ( $index * 38 ),
				'width'          => 720,
				'height'         => 32,
				'fontSize'       => 20,
				'fontFamily'     => 'Inter',
				'fontWeight'     => 700,
				'fontStyle'      => 'normal',
				'color'          => '#ffffff',
				'textAlign'      => 'left',
				'verticalAlign'  => 'top',
				'lineHeight'     => 1.1,
				'textShadow'     => true,
			);
		}

		if ( $overlay_id > 0 ) {
			$layers[] = array(
				'type'    => 'image',
				'visible' => true,
				'imageId' => $overlay_id,
				'x'       => 940,
				'y'       => 340,
				'width'   => 180,
				'height'  => 120,
			);
		}

		$layers[] = array(
			'type'    => 'unknown',
			'visible' => true,
		);
		$layers[] = array(
			'type'    => 'text',
			'visible' => false,
		);

		return array(
			'backgroundColor' => '#0a141e',
			'layers'          => $layers,
		);
	}
}
