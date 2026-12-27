<?php
/**
 * Integration regression tests for fleet-wide and Social Image hardening items.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Admin\Asset_Loader;
use PressWOW\SocialImage\Admin\Template_Admin;
use PressWOW\SocialImage\Frontend\Image_Data_Resolver;
use PressWOW\SocialImage\Frontend\Meta_Tags;
use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Plugin;
use PressWOW\SocialImage\Services\Editor_Integration_Service;
use PressWOW\SocialImage\Services\Font_Resolver;
use PressWOW\SocialImage\Services\Generated_Media_Guard;
use PressWOW\SocialImage\Services\Hash_Service;
use PressWOW\SocialImage\Services\Image_Generator;
use PressWOW\SocialImage\Services\Shape_Renderer;
use PressWOW\SocialImage\Services\Template_Service;
use PressWOW\SocialImage\Services\Text_Renderer;

final class HardeningRegressionIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	/**
	 * Track temporary files created during tests so tear_down cleans them up.
	 *
	 * @var array<int, string>
	 */
	private array $temp_files = array();

	/**
	 * Track temporary symlinks created during tests.
	 *
	 * @var array<int, string>
	 */
	private array $temp_links = array();

	public function set_up(): void {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;

		unset( $_GET['pwsocimg_delete'], $_GET['_wpnonce'], $_GET['template_id'] );
		remove_all_filters( 'wp_unique_filename' );
		wp_set_current_user( 0 );

		foreach ( $this->temp_links as $link ) {
			if ( is_link( $link ) ) {
				unlink( $link );
			}
		}
		$this->temp_links = array();

		foreach ( $this->temp_files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		$this->temp_files = array();

		parent::tear_down();
	}

	public function test_plugin_init_is_idempotent_skips_textdomain_loading_and_get_service_is_pure(): void {
		$loaded_domains = array();
		$spy            = static function ( string $domain ) use ( &$loaded_domains ): void {
			$loaded_domains[] = $domain;
		};
		add_action( 'load_textdomain', $spy );

		$fresh = ( new \ReflectionClass( Plugin::class ) )->newInstanceWithoutConstructor();

		try {
			$fresh->init();
			$settings_before = $fresh->get_service( 'settings_repository' );
			$template_before = $fresh->get_service( 'template_service' );
			$fresh->init();
		} finally {
			remove_action( 'load_textdomain', $spy );
		}

		$this->assertNotContains( 'presswow-socialimage', $loaded_domains );
		$this->assertSame( $settings_before, $fresh->get_service( 'settings_repository' ) );
		$this->assertSame( $template_before, $fresh->get_service( 'template_service' ) );

		global $wp_filter;
		$save_callbacks = $wp_filter['wp_after_insert_post']->callbacks[20] ?? array();
		$fresh_count    = 0;
		foreach ( $save_callbacks as $cb ) {
			if ( is_array( $cb['function'] ) && $cb['function'][0] === $fresh ) {
				++$fresh_count;
			}
		}
		$this->assertSame( 1, $fresh_count );
	}

	public function test_regenerate_for_post_suppresses_meta_hooks_and_meta_updates_coalesce_per_post(): void {
		$settings         = new Settings_Repository();
		$template_service = new Template_Service( $settings );
		$font_resolver    = new Font_Resolver( $settings );
		$generator        = new Image_Generator(
			new Text_Renderer( $font_resolver ),
			new Shape_Renderer(),
			new Hash_Service( $settings ),
			$template_service,
			$settings
		);

		$template_id  = $template_service->create_template(
			'Coalesce Template',
			array(
				'backgroundColor' => '#112233',
				'layers'          => array(
					array(
						'type'     => 'text',
						'visible'  => true,
						'textType' => 'image_headline',
						'x'        => 40,
						'y'        => 40,
						'width'    => 600,
						'height'   => 80,
						'fontSize' => 28,
					),
				),
			),
			array( 'post' )
		);
		$template_two = $template_service->create_template( 'Second Coalesce Template', array( 'backgroundColor' => '#332211' ), array( 'post' ) );

		$post_id      = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Coalesce Post',
			)
		);
		$thumbnail_id = $this->create_image_attachment( $post_id );
		set_post_thumbnail( $post_id, $thumbnail_id );

		update_option(
			Settings_Repository::OPTION,
			array(
				'active_post_types'  => array( 'post' ),
				'enabled_post_types' => array( 'post' ),
				'default_templates'  => array(
					array(
						'post_type' => 'post',
						'template'  => $template_id,
					),
				),
			)
		);

		$generated_events = 0;
		$counter          = static function () use ( &$generated_events ): void {
			++$generated_events;
		};
		add_action( 'pwsocimg_image_generated', $counter );

		try {
			// Explicit regenerate_for_post writes both _pwsocimg_template_id and _pwsocimg_headline and must fire only once.
			$result = $generator->regenerate_for_post( $post_id, $template_id, 'Suppressed Headline' );
			$this->assertIsArray( $result );
			$this->assertSame( 1, $generated_events );

			// Flush Plugin's pending queue (nothing should remain queued by suppressed writes).
			Plugin::instance()->flush_pending_auto_generations();
			$this->assertSame( 1, $generated_events );

			// Multiple direct meta updates in one request must coalesce into a single generation on flush.
			$generated_events = 0;
			update_post_meta( $post_id, '_pwsocimg_template_id', $template_two );
			update_post_meta( $post_id, '_pwsocimg_headline', 'Coalesced Headline' );
			$generator->maybe_generate_on_thumbnail_change( 1, $post_id, '_thumbnail_id', $thumbnail_id );
			$generator->maybe_generate_on_social_image_meta_change( 2, $post_id, '_pwsocimg_template_id', $template_two );
			$generator->maybe_generate_on_social_image_meta_change( 3, $post_id, '_pwsocimg_headline', 'Coalesced Headline' );

			$this->assertSame( 0, $generated_events );
			$generator->flush_pending_auto_generations();
			$this->assertSame( 1, $generated_events );

			// REST post save updating featured_media + multiple meta keys fires only once via wp_after_insert_post.
			$generated_events = 0;
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
			$request->set_param( 'featured_media', $thumbnail_id );
			$request->set_param(
				'meta',
				array(
					'_pwsocimg_template_id' => $template_id,
					'_pwsocimg_headline'    => 'REST Single Generation',
				)
			);
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status() );
			$this->assertSame( 1, $generated_events );
			Plugin::instance()->flush_pending_auto_generations();
			$this->assertSame( 1, $generated_events );
		} finally {
			remove_action( 'pwsocimg_image_generated', $counter );
		}
	}

	public function test_save_image_uses_csprng_handles_wp_error_updates_meta_before_delete_and_preserves_equal_path(): void {
		global $wpdb;

		$settings         = new Settings_Repository();
		$template_service = new Template_Service( $settings );
		$font_resolver    = new Font_Resolver( $settings );
		$generator        = new Image_Generator(
			new Text_Renderer( $font_resolver ),
			new Shape_Renderer(),
			new Hash_Service( $settings ),
			$template_service,
			$settings
		);

		$template_id = $template_service->create_template( 'Atomic Template', array( 'backgroundColor' => '#223344' ), array( 'post' ) );
		$post_id     = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		$first_id = $generator->generate( $post_id, $template_id );
		$this->assertIsInt( $first_id );
		$first_file = get_attached_file( $first_id );
		$this->assertIsString( $first_file );
		$this->assertMatchesRegularExpression( '/^social-image-' . $post_id . '-[0-9a-f]{16}\.jpg$/', basename( $first_file ) );

		// Verify _pwsocimg_generated_id is already updated to the new ID BEFORE $first_id is deleted.
		$meta_during_delete = null;
		$delete_spy         = static function ( int $deleted_post_id ) use ( $post_id, $first_id, &$meta_during_delete ): void {
			if ( $deleted_post_id === $first_id ) {
				$meta_during_delete = (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true );
			}
		};
		add_action( 'delete_post', $delete_spy );

		try {
			$second_id = $generator->generate( $post_id, $template_id );
		} finally {
			remove_action( 'delete_post', $delete_spy );
		}

		$this->assertIsInt( $second_id );
		$this->assertNotSame( $first_id, $second_id );
		$this->assertSame( $second_id, $meta_during_delete );
		$second_file = get_attached_file( $second_id );
		$this->assertIsString( $second_file );
		$this->assertNotSame( $first_file, $second_file );

		// Simulate wp_insert_attachment returning WP_Error -> keeps $second_id and removes orphaned JPEG file.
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
			$failed = $generator->generate( $post_id, $template_id );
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

		// Force equal file path between $second_id and $third_id -> deleting $second_id must NOT unlink the shared path.
		$forced_name = basename( $second_file );
		add_filter(
			'wp_unique_filename',
			static fn(): string => $forced_name
		);

		try {
			$third_id = $generator->generate( $post_id, $template_id );
		} finally {
			remove_all_filters( 'wp_unique_filename' );
		}

		$this->assertIsInt( $third_id );
		$this->assertNotSame( $second_id, $third_id );
		$this->assertNull( get_post( $second_id ) );
		$this->assertFileExists( $second_file );
		$this->assertSame( $second_file, get_attached_file( $third_id ) );
	}

	public function test_ttf_upload_requires_manage_options_and_valid_sfnt_magic_bytes(): void {
		Plugin::instance()->init();

		$uploads      = wp_upload_dir();
		$real_ttf     = trailingslashit( $uploads['basedir'] ) . 'valid-upload-test.ttf';
		$spoofed_ttf  = trailingslashit( $uploads['basedir'] ) . 'spoofed-upload-test.ttf';
		$this->assertTrue( copy( PWSOCIMG_PATH . 'assets/fonts/Inter-Regular.ttf', $real_ttf ) );
		file_put_contents( $spoofed_ttf, '<?php echo "not a font";' );
		$this->temp_files[] = $real_ttf;
		$this->temp_files[] = $spoofed_ttf;

		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );
		$editor_mimes = get_allowed_mime_types();
		$this->assertArrayNotHasKey( 'ttf', $editor_mimes );

		$editor_check = wp_check_filetype_and_ext( $real_ttf, 'valid-upload-test.ttf', $editor_mimes );
		$this->assertFalse( $editor_check['ext'] );
		$this->assertFalse( $editor_check['type'] );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
		$admin_mimes = get_allowed_mime_types();
		$this->assertSame( 'font/sfnt', $admin_mimes['ttf'] ?? null );

		$valid_check = wp_check_filetype_and_ext( $real_ttf, 'valid-upload-test.ttf', $admin_mimes );
		$this->assertSame( 'ttf', $valid_check['ext'] );
		$this->assertSame( 'font/sfnt', $valid_check['type'] );

		$spoof_check = wp_check_filetype_and_ext( $spoofed_ttf, 'spoofed-upload-test.ttf', $admin_mimes );
		$this->assertFalse( $spoof_check['ext'] );
		$this->assertFalse( $spoof_check['type'] );
	}

	public function test_font_resolver_enforces_realpath_containment_and_invalidates_on_settings_change(): void {
		$uploads      = wp_upload_dir();
		$outside_ttf  = sys_get_temp_dir() . '/pwsocimg-outside-' . bin2hex( random_bytes( 4 ) ) . '.ttf';
		$symlink_ttf  = trailingslashit( $uploads['basedir'] ) . 'symlink-escape.ttf';
		$non_ttf_file = trailingslashit( $uploads['basedir'] ) . 'not-a-font.txt';
		$valid_ttf    = trailingslashit( $uploads['basedir'] ) . 'valid-contained.ttf';

		$this->assertTrue( copy( PWSOCIMG_PATH . 'assets/fonts/Inter-Regular.ttf', $outside_ttf ) );
		$this->assertTrue( copy( PWSOCIMG_PATH . 'assets/fonts/Inter-Bold.ttf', $valid_ttf ) );
		file_put_contents( $non_ttf_file, 'plain text' );
		$this->temp_files[] = $outside_ttf;
		$this->temp_files[] = $non_ttf_file;
		$this->temp_files[] = $valid_ttf;

		if ( function_exists( 'symlink' ) ) {
			symlink( $outside_ttf, $symlink_ttf );
			$this->temp_links[] = $symlink_ttf;
		}

		update_option(
			Settings_Repository::OPTION,
			array(
				'custom_fonts' => array(
					array(
						'family_name' => 'Traversal DotDot',
						'variants'    => array(
							array(
								'weight' => '400',
								'style'  => 'normal',
								'file'   => trailingslashit( $uploads['baseurl'] ) . '../../wp-config.php',
							),
						),
					),
					array(
						'family_name' => 'Traversal Encoded',
						'variants'    => array(
							array(
								'weight' => '400',
								'style'  => 'normal',
								'file'   => trailingslashit( $uploads['baseurl'] ) . '%2e%2e/%2e%2e/wp-config.php',
							),
						),
					),
					array(
						'family_name' => 'Absolute Outside',
						'variants'    => array(
							array(
								'weight' => '400',
								'style'  => 'normal',
								'file'   => $outside_ttf,
							),
						),
					),
					array(
						'family_name' => 'Non TTF Extension',
						'variants'    => array(
							array(
								'weight' => '400',
								'style'  => 'normal',
								'file'   => trailingslashit( $uploads['baseurl'] ) . 'not-a-font.txt',
							),
						),
					),
					array(
						'family_name' => 'Symlink Escape',
						'variants'    => array(
							array(
								'weight' => '400',
								'style'  => 'normal',
								'file'   => trailingslashit( $uploads['baseurl'] ) . 'symlink-escape.ttf',
							),
						),
					),
				),
			)
		);

		$settings = new Settings_Repository();
		$settings->register_hooks();
		$resolver = new Font_Resolver( $settings );
		$resolver->register_hooks();

		$fallback = PWSOCIMG_PATH . 'assets/fonts/Inter-Regular.ttf';
		$this->assertSame( $fallback, $resolver->resolve( 'Traversal DotDot' ) );
		$this->assertSame( $fallback, $resolver->resolve( 'Traversal Encoded' ) );
		$this->assertSame( $fallback, $resolver->resolve( 'Absolute Outside' ) );
		$this->assertSame( $fallback, $resolver->resolve( 'Non TTF Extension' ) );
		$this->assertSame( $fallback, $resolver->resolve( 'Symlink Escape' ) );
		$this->assertSame( $fallback, $resolver->resolve( 'Dynamic Cache Font' ) );

		// Updating options must invalidate Font_Resolver's cached custom font list immediately.
		update_option(
			Settings_Repository::OPTION,
			array(
				'custom_fonts' => array(
					array(
						'family_name' => 'Dynamic Cache Font',
						'variants'    => array(
							array(
								'weight' => '400',
								'style'  => 'normal',
								'file'   => trailingslashit( $uploads['baseurl'] ) . 'valid-contained.ttf?ver=2#frag',
							),
						),
					),
				),
			)
		);

		$this->assertSame( realpath( $valid_ttf ), $resolver->resolve( 'Dynamic Cache Font' ) );
	}

	public function test_asset_loader_print_font_faces_escapes_css_injection_vectors(): void {
		$repository = new Settings_Repository();
		$hostile    = static fn(): array => array(
			'custom_fonts' => array(
				array(
					'family_name' => "Evil'; } body { display:none } </style><script>alert(1)</script>",
					'variants'    => array(
						array(
							'weight' => '9999',
							'style'  => 'oblique',
							'file'   => "https://example.org/font.ttf')}</style><script>",
						),
						array(
							'weight' => '400',
							'style'  => 'normal',
							'file'   => 'javascript:alert(1)',
						),
					),
				),
				array(
					'family_name' => 'Clean Font',
					'variants'    => array(
						array(
							'weight' => '700',
							'style'  => 'italic',
							'file'   => 'https://example.org/clean.ttf?v=1&subset=latin',
						),
					),
				),
			),
		);
		add_filter( 'pre_option_' . Settings_Repository::OPTION, $hostile );

		try {
			$loader = new Asset_Loader(
				$repository,
				new Font_Resolver( $repository ),
				new Editor_Integration_Service( new Template_Service( $repository ) )
			);

			ob_start();
			$loader->print_font_faces();
			$css = (string) ob_get_clean();
		} finally {
			remove_filter( 'pre_option_' . Settings_Repository::OPTION, $hostile );
		}

		$this->assertStringNotContainsString( '<script', $css );
		$this->assertStringNotContainsString( '} body', $css );
		$this->assertStringNotContainsString( 'javascript:', $css );
		$this->assertStringNotContainsString( "')}", $css );
		$this->assertSame( 1, substr_count( strtolower( $css ), '</style>' ) );
		$this->assertStringContainsString( "font-family: 'Clean Font';", $css );
		$this->assertStringContainsString( "src: url('https://example.org/clean.ttf?v=1&subset=latin')", $css );
	}

	public function test_image_data_resolver_handles_partial_meta_memoizes_invalidates_and_meta_tags_accept_mixed(): void {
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

			// Mutating _pwsocimg_generated_id invalidates the memoized result immediately.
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

		// Meta_Tags::filter_embed_thumbnail_id widens parameter to mixed cleanly.
		$meta_tags = new Meta_Tags( new Settings_Repository(), $resolver );
		$this->assertFalse( $meta_tags->filter_embed_thumbnail_id( false ) );
		$this->assertSame( 0, $meta_tags->filter_embed_thumbnail_id( 0 ) );
		$this->assertSame( '', $meta_tags->filter_embed_thumbnail_id( '' ) );
		$this->assertNull( $meta_tags->filter_embed_thumbnail_id( null ) );
		$this->assertSame( '42', $meta_tags->filter_embed_thumbnail_id( '42' ) );
	}

	public function test_generated_media_guard_wraps_compound_or_meta_queries_under_and(): void {
		$post_id         = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$match_ordinary  = $this->create_image_attachment( $post_id );
		$other_ordinary  = $this->create_image_attachment( $post_id );
		$match_generated = $this->create_image_attachment( $post_id );

		update_post_meta( $match_ordinary, '_pwsocimg_test_tag', 'alpha' );
		update_post_meta( $other_ordinary, '_pwsocimg_test_tag', 'beta' );
		update_post_meta( $match_generated, '_pwsocimg_test_tag', 'alpha' );
		update_post_meta( $match_generated, '_pwsocimg_generated', '1' );

		$guard = new Generated_Media_Guard();
		$args  = $guard->hide_generated_media(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'   => '_pwsocimg_test_tag',
						'value' => 'alpha',
					),
					array(
						'key'   => '_pwsocimg_test_tag',
						'value' => 'nonexistent',
					),
				),
			)
		);

		$this->assertSame( 'AND', $args['meta_query']['relation'] ?? null );

		$query = new WP_Query( $args );
		$this->assertContains( $match_ordinary, $query->posts );
		$this->assertNotContains( $other_ordinary, $query->posts );
		$this->assertNotContains( $match_generated, $query->posts );
	}

	public function test_hash_service_includes_quality_and_template_id_and_skips_unused_term_queries(): void {
		$settings         = new Settings_Repository();
		$template_service = new Template_Service( $settings );
		$hash_service     = new Hash_Service( $settings );

		$post_id     = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Hash Post' ) );
		$category_id = self::factory()->category->create( array( 'name' => 'CatHash' ) );
		wp_set_post_categories( $post_id, array( $category_id ) );
		wp_set_post_tags( $post_id, array( 'TagHash' ) );

		$config_without_terms = array(
			'backgroundColor' => '#112233',
			'layers'          => array(
				array(
					'type'     => 'text',
					'visible'  => true,
					'textType' => 'title',
				),
			),
		);
		$tpl_one              = $template_service->create_template( 'Hash One', $config_without_terms, array( 'post' ) );
		$tpl_two              = $template_service->create_template( 'Hash Two', $config_without_terms, array( 'post' ) );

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

			$hash_q90_t2 = $hash_service->compute( $post_id, $tpl_two );
			$this->assertNotSame( $hash_q90_t1, $hash_q90_t2 );

			update_option( Settings_Repository::OPTION, array( 'jpeg_quality' => 60 ) );
			$hash_q60_t1 = $hash_service->compute( $post_id, $tpl_one );
			$this->assertNotSame( $hash_q90_t1, $hash_q60_t1 );

			// Template with visible categories layer queries ONLY category (never post_tag).
			$tpl_cats = $template_service->create_template(
				'Hash Cats',
				array(
					'backgroundColor' => '#112233',
					'layers'          => array(
						array(
							'type'     => 'text',
							'visible'  => true,
							'textType' => 'categories',
						),
					),
				),
				array( 'post' )
			);
			$taxonomies_queried = array();
			$hash_cats_before   = $hash_service->compute( $post_id, $tpl_cats );
			$this->assertSame( array( 'category' ), $taxonomies_queried );

			wp_set_post_categories( $post_id, array() );
			$hash_cats_after = $hash_service->compute( $post_id, $tpl_cats );
			$this->assertNotSame( $hash_cats_before, $hash_cats_after );
		} finally {
			remove_filter( 'get_the_terms', $term_spy, 10 );
		}
	}

	public function test_editor_integration_service_invalidates_cache_on_template_mutations(): void {
		$template_service   = new Template_Service( new Settings_Repository() );
		$editor_integration = new Editor_Integration_Service( $template_service );
		$editor_integration->register_hooks();

		$initial = wp_list_pluck( $editor_integration->get_bulk_template_options( 'post' ), 'id' );
		$this->assertSame( array( 0 ), $initial );

		$tpl_id = $template_service->create_template( 'Fresh Template', array(), array( 'post' ) );
		$after_create = wp_list_pluck( $editor_integration->get_bulk_template_options( 'post' ), 'id' );
		$this->assertSame( array( 0, $tpl_id ), $after_create );

		$template_service->update_template( $tpl_id, array( 'post_types' => array( 'page' ) ) );
		$after_reassign = wp_list_pluck( $editor_integration->get_bulk_template_options( 'post' ), 'id' );
		$this->assertSame( array( 0 ), $after_reassign );

		$template_service->update_template( $tpl_id, array( 'post_types' => array( 'post' ) ) );
		$this->assertSame( array( 0, $tpl_id ), wp_list_pluck( $editor_integration->get_bulk_template_options( 'post' ), 'id' ) );

		$template_service->delete_template( $tpl_id );
		$this->assertSame( array( 0 ), wp_list_pluck( $editor_integration->get_bulk_template_options( 'post' ), 'id' ) );
	}

	public function test_placeholder_entity_decoding_and_zero_dimension_gd_layers(): void {
		$settings         = new Settings_Repository();
		$template_service = new Template_Service( $settings );
		$font_resolver    = new Font_Resolver( $settings );
		$generator        = new Image_Generator(
			new Text_Renderer( $font_resolver ),
			new Shape_Renderer(),
			new Hash_Service( $settings ),
			$template_service,
			$settings
		);

		$post_id      = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Cats &amp; Dogs &#8217; Headline',
			)
		);
		$thumbnail_id = $this->create_image_attachment( $post_id );
		set_post_thumbnail( $post_id, $thumbnail_id );

		$resolve_method = new \ReflectionMethod( Image_Generator::class, 'resolve_placeholder' );
		$resolved_title = $resolve_method->invoke( $generator, 'title', $post_id );
		$this->assertSame( 'Cats & Dogs ’ Headline', $resolved_title );

		$template_id = $template_service->create_template(
			'Zero Dimension Layers',
			array(
				'backgroundColor' => '#112233',
				'layers'          => array(
					array(
						'type'    => 'featured_image',
						'visible' => true,
						'width'   => 0,
						'height'  => 200,
					),
					array(
						'type'    => 'image',
						'visible' => true,
						'imageId' => $thumbnail_id,
						'width'   => 200,
						'height'  => 0,
					),
					array(
						'type'      => 'shape',
						'visible'   => true,
						'shapeType' => 'rectangle',
						'width'     => 0,
						'height'    => 100,
					),
					array(
						'type'     => 'text',
						'visible'  => true,
						'textType' => 'title',
						'width'    => 0,
						'height'   => 100,
						'fontSize' => 24,
					),
				),
			),
			array( 'post' )
		);

		$attachment_id = $generator->generate( $post_id, $template_id );
		$this->assertIsInt( $attachment_id );
		$this->assertGreaterThan( 0, $attachment_id );
	}

	public function test_rest_args_validation_batch_empty_termination_and_template_service_validation(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// Malformed REST params must be rejected by route args schemas with 400.
		$bad_batch = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' );
		$bad_batch->set_param( 'post_types', 'not-an-array' );
		$this->assertSame( 400, rest_do_request( $bad_batch )->get_status() );

		$bad_offset = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' );
		$bad_offset->set_param( 'post_types', array( 'post' ) );
		$bad_offset->set_param( 'offset', -1 );
		$this->assertSame( 400, rest_do_request( $bad_offset )->get_status() );

		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$bad_tpl = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate/' . $post_id );
		$bad_tpl->set_param( 'template_id', 'not-an-int' );
		$this->assertSame( 400, rest_do_request( $bad_tpl )->get_status() );

		// Batch endpoint with high offset returning empty $posts must terminate (done === true).
		$empty_batch = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' );
		$empty_batch->set_param( 'post_types', array( 'post' ) );
		$empty_batch->set_param( 'offset', 50 );
		$empty_res = rest_do_request( $empty_batch );
		$this->assertSame( 200, $empty_res->get_status() );
		$empty_data = $empty_res->get_data();
		$this->assertTrue( $empty_data['done'] );
		$this->assertSame( 50, $empty_data['processed'] );

		// Template_Service::get_template_for_post validates CPT, status, and post-type assignment.
		$template_service = new Template_Service( new Settings_Repository() );
		$post_tpl         = $template_service->create_template( 'Post Only', array(), array( 'post' ) );
		$page_tpl         = $template_service->create_template( 'Page Only', array(), array( 'page' ) );
		$draft_tpl        = $template_service->create_template( 'Draft Post', array(), array( 'post' ) );
		wp_update_post(
			array(
				'ID'          => $draft_tpl,
				'post_status' => 'draft',
			)
		);

		update_option(
			Settings_Repository::OPTION,
			array(
				'default_templates' => array(
					array(
						'post_type' => 'post',
						'template'  => $post_tpl,
					),
				),
			)
		);

		// Override pointing to a regular post falls back to default.
		update_post_meta( $post_id, '_pwsocimg_template_id', $post_id );
		$this->assertSame( $post_tpl, $template_service->get_template_for_post( $post_id, 'post' ) );

		// Override pointing to a template assigned only to 'page' falls back to 'post' default.
		update_post_meta( $post_id, '_pwsocimg_template_id', $page_tpl );
		$this->assertSame( $post_tpl, $template_service->get_template_for_post( $post_id, 'post' ) );

		// Draft default template is rejected as well.
		update_post_meta( $post_id, '_pwsocimg_template_id', $draft_tpl );
		update_option(
			Settings_Repository::OPTION,
			array(
				'default_templates' => array(
					array(
						'post_type' => 'post',
						'template'  => $draft_tpl,
					),
				),
			)
		);
		$this->assertSame( 0, $template_service->get_template_for_post( $post_id, 'post' ) );
	}

	public function test_template_admin_delete_requires_template_bound_nonce_and_scalar_get(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$settings         = new Settings_Repository();
		$template_service = new Template_Service( $settings );
		$admin            = new Template_Admin( $template_service, $settings );

		$tpl_a = $template_service->create_template( 'Delete A', array(), array( 'post' ) );
		$tpl_b = $template_service->create_template( 'Delete B', array(), array( 'post' ) );

		// Renders delete URL with per-template nonce.
		ob_start();
		$admin->render_templates_page();
		$list_html = (string) ob_get_clean();
		$this->assertStringContainsString( wp_create_nonce( 'pwsocimg_delete_template_' . $tpl_a ), $list_html );

		// Legacy shared nonce must be rejected.
		$_GET['pwsocimg_delete'] = (string) $tpl_a;
		$_GET['_wpnonce']        = wp_create_nonce( 'pwsocimg_delete_template' );
		$this->assert_handle_actions_dies( $admin );
		$this->assertNotNull( $template_service->get_template( $tpl_a ) );

		// Nonce for template B must not delete template A.
		$_GET['pwsocimg_delete'] = (string) $tpl_a;
		$_GET['_wpnonce']        = wp_create_nonce( 'pwsocimg_delete_template_' . $tpl_b );
		$this->assert_handle_actions_dies( $admin );
		$this->assertNotNull( $template_service->get_template( $tpl_a ) );

		// Array $_GET input must fail cleanly without TypeError.
		$_GET['pwsocimg_delete'] = (string) $tpl_a;
		$_GET['_wpnonce']        = array( 'invalid' );
		$this->assert_handle_actions_dies( $admin );
		$this->assertNotNull( $template_service->get_template( $tpl_a ) );
	}

	public function test_uninstall_removes_plugin_data_and_generated_images_while_preserving_user_media_and_fonts(): void {
		$settings         = new Settings_Repository();
		$template_service = new Template_Service( $settings );
		$font_resolver    = new Font_Resolver( $settings );
		$generator        = new Image_Generator(
			new Text_Renderer( $font_resolver ),
			new Shape_Renderer(),
			new Hash_Service( $settings ),
			$template_service,
			$settings
		);

		$template_id = $template_service->create_template( 'Uninstall Template', array( 'backgroundColor' => '#112233' ), array( 'post' ) );
		$post_id     = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Keep Post' ) );
		$user_img_id = $this->create_image_attachment( $post_id );
		$font_id     = self::factory()->attachment->create_object(
			array(
				'post_mime_type' => 'font/sfnt',
				'post_title'     => 'Custom Font Attachment',
				'post_status'    => 'inherit',
			)
		);

		update_option( Settings_Repository::OPTION, array( 'jpeg_quality' => 80 ), false );
		update_post_meta( $post_id, '_pwsocimg_template_id', $template_id );
		update_post_meta( $post_id, '_pwsocimg_headline', 'To Be Deleted' );

		$generated_id = $generator->generate( $post_id, $template_id );
		$this->assertIsInt( $generated_id );
		$generated_file = get_attached_file( $generated_id );
		$this->assertIsString( $generated_file );
		$this->assertFileExists( $generated_file );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'presswow-socialimage/presswow-socialimage.php' );
		}

		require dirname( __DIR__, 2 ) . '/uninstall.php';

		$this->assertFalse( get_option( Settings_Repository::OPTION, false ) );
		$this->assertNull( get_post( $template_id ) );
		$this->assertNull( get_post( $generated_id ) );
		$this->assertFileDoesNotExist( $generated_file );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_pwsocimg_generated_id' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_pwsocimg_hash' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_pwsocimg_template_id' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_pwsocimg_headline' ) );

		// Ordinary post, user attachment, and font attachment remain untouched.
		$this->assertInstanceOf( WP_Post::class, get_post( $post_id ) );
		$this->assertInstanceOf( WP_Post::class, get_post( $user_img_id ) );
		$this->assertInstanceOf( WP_Post::class, get_post( $font_id ) );
	}

	private function assert_handle_actions_dies( Template_Admin $admin ): void {
		$caught = null;
		try {
			$admin->handle_actions();
		} catch ( \WPDieException $e ) {
			$caught = $e;
		}
		$this->assertInstanceOf( \WPDieException::class, $caught );
	}

	private function create_image_attachment( int $post_id ): int {
		$attachment_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post_id );
		$this->assertGreaterThan( 0, $attachment_id );

		return $attachment_id;
	}
}
