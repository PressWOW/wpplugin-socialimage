<?php
/**
 * Rendering, generation, hashing, and auto-generation integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Plugin;
use PressWOW\SocialImage\Services\Font_Resolver;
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
			new Hash_Service( $this->settings ),
			$this->template_service,
			$this->settings
		);
	}

	public function tear_down(): void {
		remove_all_filters( 'wp_unique_filename' );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	public function test_plugin_init_is_idempotent_skips_textdomain_loading_and_get_service_is_pure(): void {
		$loaded_domains = array();
		$spy            = static function ( string $domain ) use ( &$loaded_domains ): void {
			$loaded_domains[] = $domain;
		};
		add_action( 'load_textdomain', $spy );

		$plugin          = Plugin::instance();
		$settings_before = $plugin->get_service( 'settings_repository' );
		$template_before = $plugin->get_service( 'template_service' );
		$hooks_before    = $this->count_save_callbacks( $plugin );

		try {
			$plugin->init();
		} finally {
			remove_action( 'load_textdomain', $spy );
		}

		$this->assertNotContains( 'presswow-socialimage', $loaded_domains );
		$this->assertSame( $settings_before, $plugin->get_service( 'settings_repository' ) );
		$this->assertSame( $template_before, $plugin->get_service( 'template_service' ) );
		$this->assertSame( $hooks_before, $this->count_save_callbacks( $plugin ) );
	}

	public function test_generate_composites_layers_uses_csprng_and_replaces_attachments_atomically(): void {
		global $wpdb;

		$post_id     = $this->create_post_with_taxonomies();
		$featured_id = $this->create_image_attachment( $post_id );
		$overlay_id  = $this->create_image_attachment( $post_id );

		set_post_thumbnail( $post_id, $featured_id );
		update_post_meta( $post_id, '_pwsocimg_headline', 'Custom generated headline' );
		update_option(
			Settings_Repository::OPTION,
			array(
				'jpeg_quality'       => 85,
				'active_post_types'  => array( 'post' ),
				'enabled_post_types' => array( 'post' ),
			)
		);

		$template_id = $this->template_service->create_template( 'Full Render Template', $this->generation_config( $overlay_id ), array( 'post' ) );

		$first_id = $this->image_generator->generate( $post_id, $template_id );
		$this->assertIsInt( $first_id );
		$this->assertSame( '1', get_post_meta( $first_id, '_pwsocimg_generated', true ) );
		$this->assertSame( $first_id, (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true ) );
		$this->assertNotSame( '', get_post_meta( $post_id, '_pwsocimg_hash', true ) );

		$generated_post_data = get_post( $first_id, ARRAY_A );
		$this->assertIsArray( $generated_post_data );
		$this->assertFalse( apply_filters( 'pwmlang_should_translate_attachment', true, $first_id, $generated_post_data ) );

		$first_file = get_attached_file( $first_id );
		$this->assertIsString( $first_file );
		$this->assertFileExists( $first_file );
		$this->assertMatchesRegularExpression( '/^social-image-' . $post_id . '-[0-9a-f]{16}\.jpg$/', basename( $first_file ) );
		$this->assertSame( array( 1200, 630 ), array_slice( getimagesize( $first_file ), 0, 2 ) );

		// _pwsocimg_generated_id is updated to the new attachment BEFORE the prior attachment is deleted.
		$meta_during_delete = null;
		$delete_spy         = static function ( int $deleted_post_id ) use ( $post_id, $first_id, &$meta_during_delete ): void {
			if ( $deleted_post_id === $first_id ) {
				$meta_during_delete = (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true );
			}
		};
		add_action( 'delete_post', $delete_spy );
		try {
			$second_id = $this->image_generator->generate( $post_id, $template_id );
		} finally {
			remove_action( 'delete_post', $delete_spy );
		}

		$this->assertIsInt( $second_id );
		$this->assertNotSame( $first_id, $second_id );
		$this->assertSame( $second_id, $meta_during_delete );
		$this->assertNull( get_post( $first_id ) );
		$second_file = get_attached_file( $second_id );
		$this->assertIsString( $second_file );
		$this->assertNotSame( $first_file, $second_file );
		$this->assertFalse( $this->image_generator->generate( $post_id, 999999 ) );

		// Failed wp_insert_attachment preserves $second_id and removes the orphaned JPEG file.
		$upload_dir   = wp_upload_dir();
		$pwsocimg_dir = trailingslashit( $upload_dir['basedir'] ) . 'pwsocimg';
		$before_files = glob( $pwsocimg_dir . '/social-image-' . $post_id . '-*.jpg' );
		$before_files = is_array( $before_files ) ? $before_files : array();

		$posts_table     = $wpdb->posts;
		$suppress_errors = $wpdb->suppress_errors( true );
		$break_insert    = static function ( array $data ) use ( $wpdb, $posts_table ): void {
			if ( 'attachment' === ( $data['post_type'] ?? '' ) ) {
				$wpdb->posts = $posts_table . '_missing';
			}
		};
		add_action( 'pre_post_insert', $break_insert );
		try {
			$failed = $this->image_generator->generate( $post_id, $template_id );
		} finally {
			remove_action( 'pre_post_insert', $break_insert );
			$wpdb->posts = $posts_table;
			$wpdb->suppress_errors( $suppress_errors );
		}

		$this->assertFalse( $failed );
		$this->assertSame( $second_id, (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true ) );
		$this->assertInstanceOf( WP_Post::class, get_post( $second_id ) );
		$this->assertFileExists( $second_file );
		$after_files = glob( $pwsocimg_dir . '/social-image-' . $post_id . '-*.jpg' );
		$this->assertSame( $before_files, is_array( $after_files ) ? $after_files : array() );

		// Equal file path between old and new attachment must never unlink the shared file.
		$forced_name = basename( $second_file );
		add_filter( 'wp_unique_filename', static fn(): string => $forced_name );
		try {
			$third_id = $this->image_generator->generate( $post_id, $template_id );
		} finally {
			remove_all_filters( 'wp_unique_filename' );
		}

		$this->assertIsInt( $third_id );
		$this->assertNotSame( $second_id, $third_id );
		$this->assertNull( get_post( $second_id ) );
		$this->assertFileExists( $second_file );
		$this->assertSame( $second_file, get_attached_file( $third_id ) );
	}

	public function test_generate_decodes_html_entities_and_tolerates_zero_dimension_layers(): void {
		$font_resolver = new Font_Resolver( $this->settings );
		$spy_renderer  = new class( $font_resolver ) extends Text_Renderer {
			/** @var array<int, string> */
			public array $rendered_texts = array();

			public function render( \GdImage $image, array $textbox, string $resolved_text ): void {
				$this->rendered_texts[] = $resolved_text;
				parent::render( $image, $textbox, $resolved_text );
			}
		};
		$generator     = new Image_Generator(
			$spy_renderer,
			new Shape_Renderer(),
			new Hash_Service( $this->settings ),
			$this->template_service,
			$this->settings
		);

		$post_id      = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Cats &amp; Dogs &#8217; Headline',
			)
		);
		$thumbnail_id = $this->create_image_attachment( $post_id );
		set_post_thumbnail( $post_id, $thumbnail_id );

		$template_id = $this->template_service->create_template(
			'Entities, Headline Fallback, and Zero Dimensions',
			array(
				'backgroundColor' => '#0000ff',
				'layers'          => array(
					array( 'type' => 'featured_image', 'visible' => true, 'width' => 0, 'height' => 200 ),
					array( 'type' => 'image', 'visible' => true, 'imageId' => $thumbnail_id, 'width' => 200, 'height' => 0 ),
					// Hidden red layer must not be drawn; green layer on top of red must win z-order.
					array( 'type' => 'shape', 'visible' => false, 'shapeType' => 'rectangle', 'x' => 0, 'y' => 0, 'width' => 1200, 'height' => 630, 'fillColor' => '#ff0000', 'opacity' => 1 ),
					array( 'type' => 'shape', 'visible' => true, 'shapeType' => 'rectangle', 'x' => 20, 'y' => 20, 'width' => 100, 'height' => 100, 'fillColor' => '#ff0000', 'opacity' => 1 ),
					array( 'type' => 'shape', 'visible' => true, 'shapeType' => 'rectangle', 'x' => 20, 'y' => 20, 'width' => 100, 'height' => 100, 'fillColor' => '#00ff00', 'opacity' => 1 ),
					array( 'type' => 'shape', 'visible' => true, 'shapeType' => 'rectangle', 'width' => 0, 'height' => 100 ),
					array( 'type' => 'text', 'visible' => true, 'textType' => 'image_headline', 'width' => 0, 'height' => 100, 'fontSize' => 24 ),
				),
			),
			array( 'post' )
		);

		$attachment_id = $generator->generate( $post_id, $template_id );
		$this->assertIsInt( $attachment_id );
		$this->assertGreaterThan( 0, $attachment_id );
		// Empty _pwsocimg_headline falls back to HTML-entity-decoded post title.
		$this->assertContains( 'Cats & Dogs ’ Headline', $spy_renderer->rendered_texts );

		$file   = get_attached_file( $attachment_id );
		$canvas = imagecreatefromjpeg( (string) $file );
		$this->assertInstanceOf( GdImage::class, $canvas );
		// Top-right corner stays blue (hidden red layer was skipped).
		$bg_pixel = imagecolorsforindex( $canvas, imagecolorat( $canvas, 1100, 50 ) );
		$this->assertGreaterThan( 180, $bg_pixel['blue'] );
		$this->assertLessThan( 70, $bg_pixel['red'] );
		// (50, 50) is green (later layer in array composites on top of earlier red layer).
		$top_pixel = imagecolorsforindex( $canvas, imagecolorat( $canvas, 50, 50 ) );
		$this->assertGreaterThan( 180, $top_pixel['green'] );
		$this->assertLessThan( 70, $top_pixel['red'] );
	}

	public function test_generate_renders_avif_featured_image_and_enforces_jpeg_delivery(): void {
		if ( ! function_exists( 'imageavif' ) || ! function_exists( 'imagecreatefromavif' ) ) {
			$this->markTestSkipped( 'GD AVIF encoding and decoding are required for this test.' );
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

		$generated = imagecreatefromjpeg( $generated_file );
		$this->assertInstanceOf( GdImage::class, $generated );
		$color = imagecolorsforindex( $generated, imagecolorat( $generated, 600, 315 ) );
		$this->assertGreaterThan( 180, $color['red'] );
		$this->assertLessThan( 70, $color['green'] );
		$this->assertLessThan( 70, $color['blue'] );
	}

	public function test_generation_hooks_coalesce_suppress_during_regenerate_and_respect_post_type_modes(): void {
		$post_id      = $this->create_post_with_taxonomies();
		$thumbnail_id = $this->create_image_attachment( $post_id );
		$template_one = $this->template_service->create_template( 'Automatic Template', $this->generation_config( 0 ), array( 'post' ) );
		$template_two = $this->template_service->create_template( 'Second Template', array( 'backgroundColor' => '#332211' ), array( 'post' ) );

		set_post_thumbnail( $post_id, $thumbnail_id );
		update_option(
			Settings_Repository::OPTION,
			array(
				'active_post_types'  => array( 'post' ),
				'enabled_post_types' => array( 'post' ),
				'default_templates'  => array(
					array(
						'post_type' => 'post',
						'template'  => $template_one,
					),
				),
			)
		);

		$generated = 0;
		$counter   = static function () use ( &$generated ): void {
			++$generated;
		};
		add_action( 'pwsocimg_image_generated', $counter );

		try {
			// Auto-save generates once and hash deduplicates unchanged saves.
			$this->image_generator->maybe_generate_on_save( $post_id, get_post( $post_id ) );
			$this->assertSame( 1, $generated );
			$this->assertFalse( $this->image_generator->needs_regeneration( $post_id, $template_one ) );

			$this->image_generator->maybe_generate_on_save( $post_id, get_post( $post_id ) );
			$this->assertSame( 1, $generated );

			// regenerate_for_post writes both meta keys and fires once without leaving pending auto-gen queued.
			$generated = 0;
			$result    = $this->image_generator->regenerate_for_post( $post_id, $template_one, 'Suppressed Headline' );
			$this->assertIsArray( $result );
			$this->assertSame( 1, $generated );
			Plugin::instance()->flush_pending_auto_generations();
			$this->assertSame( 1, $generated );

			// Multiple meta hooks in one request coalesce into a single flush.
			$generated = 0;
			Plugin::instance()->clear_pending_auto_generations();
			update_post_meta( $post_id, '_pwsocimg_template_id', $template_two );
			update_post_meta( $post_id, '_pwsocimg_headline', 'Coalesced Headline' );
			Plugin::instance()->maybe_generate_on_meta_change( 1, $post_id, '_thumbnail_id', $thumbnail_id );
			$this->assertSame( 0, $generated );
			Plugin::instance()->flush_pending_auto_generations();
			$this->assertSame( 1, $generated );

			// REST post save updating thumbnail + meta fires once via wp_after_insert_post.
			global $wp_rest_server;
			$previous_server = $wp_rest_server;
			$wp_rest_server  = new WP_REST_Server();
			do_action( 'rest_api_init' );
			try {
				$generated = 0;
				wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
				$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
				$request->set_param( 'featured_media', $thumbnail_id );
				$request->set_param(
					'meta',
					array(
						'_pwsocimg_template_id' => $template_one,
						'_pwsocimg_headline'    => 'REST Single Generation',
					)
				);
				$this->assertSame( 200, rest_do_request( $request )->get_status() );
				$this->assertSame( 1, $generated );
				Plugin::instance()->flush_pending_auto_generations();
				$this->assertSame( 1, $generated );
			} finally {
				$wp_rest_server = $previous_server;
			}

			// Deactivated post types skip automatic and manual generation.
			$page_id          = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inactive Page' ) );
			$page_thumb_id    = $this->create_image_attachment( $page_id );
			$page_template_id = $this->template_service->create_template( 'Page Template', $this->generation_config( 0 ), array( 'page' ) );
			set_post_thumbnail( $page_id, $page_thumb_id );
			update_post_meta( $page_id, '_pwsocimg_template_id', $page_template_id );

			$generated = 0;
			$this->image_generator->maybe_generate_on_save( $page_id, get_post( $page_id ) );
			$this->assertSame( 0, $generated );
			$inactive_result = $this->image_generator->regenerate_for_post( $page_id, $page_template_id );
			$this->assertWPError( $inactive_result );
			$this->assertSame( 'post_type_inactive', $inactive_result->get_error_code() );

			// Active manual-only post types skip automatic hooks but allow manual generation.
			update_option(
				Settings_Repository::OPTION,
				array(
					'active_post_types'  => array( 'post', 'page' ),
					'enabled_post_types' => array( 'post' ),
					'default_templates'  => array(
						array( 'post_type' => 'post', 'template' => $template_one ),
						array( 'post_type' => 'page', 'template' => $page_template_id ),
					),
				)
			);
			$this->image_generator->maybe_generate_on_save( $page_id, get_post( $page_id ) );
			Plugin::instance()->maybe_generate_on_meta_change( 1, $page_id, '_thumbnail_id', $page_thumb_id );
			Plugin::instance()->maybe_generate_on_meta_change( 2, $page_id, '_pwsocimg_headline', 'Manual only' );
			Plugin::instance()->flush_pending_auto_generations();
			$this->assertSame( 0, $generated );

			$manual_result = $this->image_generator->regenerate_for_post( $page_id, $page_template_id );
			$this->assertIsArray( $manual_result );
			$this->assertTrue( $manual_result['success'] );
			$this->assertSame( 1, $generated );

			// Auto-generation succeeds without a featured image when the template has no featured_image layer.
			$no_thumb_post = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'No Thumb Auto' ) );
			update_post_meta( $no_thumb_post, '_pwsocimg_template_id', $template_two );
			$generated = 0;
			$this->image_generator->maybe_generate_on_save( $no_thumb_post, get_post( $no_thumb_post ) );
			$this->assertSame( 1, $generated );
			$this->assertGreaterThan( 0, (int) get_post_meta( $no_thumb_post, '_pwsocimg_generated_id', true ) );
		} finally {
			remove_action( 'pwsocimg_image_generated', $counter );
		}
	}

	public function test_hash_service_includes_quality_and_template_id_and_skips_unused_term_queries(): void {
		$hash_service = new Hash_Service( $this->settings );
		$post_id      = $this->create_post_with_taxonomies();

		$config_without_terms = array(
			'backgroundColor' => '#112233',
			'layers'          => array(
				array( 'type' => 'text', 'visible' => true, 'textType' => 'title' ),
			),
		);
		$tpl_one              = $this->template_service->create_template( 'Hash One', $config_without_terms, array( 'post' ) );
		$tpl_two              = $this->template_service->create_template( 'Hash Two', $config_without_terms, array( 'post' ) );

		$taxonomies_queried = array();
		$term_spy           = static function ( mixed $terms, int $object_id, string $taxonomy ) use ( $post_id, &$taxonomies_queried ): mixed {
			if ( $object_id === $post_id ) {
				$taxonomies_queried[] = $taxonomy;
			}
			return $terms;
		};
		add_filter( 'get_the_terms', $term_spy, 10, 3 );

		try {
			update_option( Settings_Repository::OPTION, array( 'jpeg_quality' => 90 ) );
			$hash_q90_t1 = $hash_service->compute( $post_id, $tpl_one );
			$this->assertSame( array(), $taxonomies_queried );

			$this->assertNotSame( $hash_q90_t1, $hash_service->compute( $post_id, $tpl_two ) );

			update_option( Settings_Repository::OPTION, array( 'jpeg_quality' => 60 ) );
			$this->assertNotSame( $hash_q90_t1, $hash_service->compute( $post_id, $tpl_one ) );

			$tpl_cats = $this->template_service->create_template(
				'Hash Cats',
				array(
					'backgroundColor' => '#112233',
					'layers'          => array(
						array( 'type' => 'text', 'visible' => true, 'textType' => 'categories' ),
					),
				),
				array( 'post' )
			);
			$taxonomies_queried = array();
			$hash_cats_before   = $hash_service->compute( $post_id, $tpl_cats );
			$this->assertSame( array( 'category' ), $taxonomies_queried );

			wp_set_post_categories( $post_id, array() );
			$this->assertNotSame( $hash_cats_before, $hash_service->compute( $post_id, $tpl_cats ) );

			// Hidden category layer skips get_the_terms().
			$tpl_hidden_cats = $this->template_service->create_template(
				'Hash Hidden Cats',
				array(
					'backgroundColor' => '#112233',
					'layers'          => array(
						array( 'type' => 'text', 'visible' => false, 'textType' => 'categories' ),
					),
				),
				array( 'post' )
			);
			$taxonomies_queried = array();
			$hash_service->compute( $post_id, $tpl_hidden_cats );
			$this->assertSame( array(), $taxonomies_queried );
		} finally {
			remove_filter( 'get_the_terms', $term_spy, 10 );
		}
	}

	private function count_save_callbacks( Plugin $plugin ): int {
		global $wp_filter;

		$count = 0;
		foreach ( $wp_filter['wp_after_insert_post']->callbacks[20] ?? array() as $cb ) {
			if ( is_array( $cb['function'] ) && $cb['function'][0] === $plugin ) {
				++$count;
			}
		}

		return $count;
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
			array( 'type' => 'featured_image', 'visible' => true, 'x' => 0, 'y' => 0, 'width' => 400, 'height' => 210, 'fit' => 'cover' ),
			array( 'type' => 'featured_image', 'visible' => true, 'x' => 400, 'y' => 0, 'width' => 400, 'height' => 210, 'fit' => 'contain' ),
			array( 'type' => 'featured_image', 'visible' => true, 'x' => 800, 'y' => 0, 'width' => 400, 'height' => 210, 'fit' => 'stretch' ),
			array( 'type' => 'shape', 'visible' => true, 'shapeType' => 'rectangle', 'x' => 0, 'y' => 220, 'width' => 1200, 'height' => 80, 'fillColor' => '#111111', 'strokeColor' => '#ffffff', 'strokeWidth' => 2, 'opacity' => 0.8 ),
			array( 'type' => 'shape', 'visible' => true, 'shapeType' => 'circle', 'x' => 40, 'y' => 340, 'width' => 120, 'height' => 120, 'fillColor' => '#ffcc00', 'opacity' => 0.75 ),
			array( 'type' => 'shape', 'visible' => true, 'shapeType' => 'line', 'x' => 40, 'y' => 500, 'width' => 400, 'height' => 20, 'strokeColor' => '#ffffff', 'strokeWidth' => 5, 'opacity' => 1 ),
		);

		foreach ( array( 'title', 'image_headline', 'date', 'author', 'categories', 'tags' ) as $index => $text_type ) {
			$layers[] = array(
				'type'          => 'text',
				'visible'       => true,
				'textType'      => $text_type,
				'x'             => 190,
				'y'             => 320 + ( $index * 38 ),
				'width'         => 720,
				'height'        => 32,
				'fontSize'      => 20,
				'fontFamily'    => 'Inter',
				'fontWeight'    => 700,
				'fontStyle'     => 'normal',
				'color'         => '#ffffff',
				'textAlign'     => 'left',
				'verticalAlign' => 'top',
				'lineHeight'    => 1.1,
				'textShadow'    => true,
			);
		}

		if ( $overlay_id > 0 ) {
			$layers[] = array( 'type' => 'image', 'visible' => true, 'imageId' => $overlay_id, 'x' => 940, 'y' => 340, 'width' => 180, 'height' => 120 );
		}

		$layers[] = array( 'type' => 'unknown', 'visible' => true );
		$layers[] = array( 'type' => 'text', 'visible' => false );

		return array(
			'backgroundColor' => '#0a141e',
			'layers'          => $layers,
		);
	}
}
