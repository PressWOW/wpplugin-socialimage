<?php
/**
 * Security, font containment, media isolation, and uninstall integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Admin\Asset_Loader;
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

final class SecurityAndLifecycleIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	/** @var array<int, string> */
	private array $temp_files = array();

	/** @var array<int, string> */
	private array $temp_links = array();

	public function tear_down(): void {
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

		$uploads     = wp_upload_dir();
		$sibling_dir = rtrim( $uploads['basedir'], '/\\' ) . '-evil';
		if ( is_dir( $sibling_dir ) ) {
			rmdir( $sibling_dir );
		}

		parent::tear_down();
	}

	public function test_ttf_upload_requires_manage_options_and_valid_sfnt_magic_bytes(): void {
		Plugin::instance()->init();

		$uploads     = wp_upload_dir();
		$real_ttf    = trailingslashit( $uploads['basedir'] ) . 'valid-upload-test.ttf';
		$spoofed_ttf = trailingslashit( $uploads['basedir'] ) . 'spoofed-upload-test.ttf';
		$this->assertTrue( copy( PWSOCIMG_PATH . 'assets/fonts/Inter-Regular.ttf', $real_ttf ) );
		file_put_contents( $spoofed_ttf, '<?php echo "not a font";' );
		$this->temp_files[] = $real_ttf;
		$this->temp_files[] = $spoofed_ttf;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$editor_mimes = get_allowed_mime_types();
		$this->assertArrayNotHasKey( 'ttf', $editor_mimes );

		$editor_check = wp_check_filetype_and_ext( $real_ttf, 'valid-upload-test.ttf', $editor_mimes );
		$this->assertFalse( $editor_check['ext'] );
		$this->assertFalse( $editor_check['type'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$admin_mimes = get_allowed_mime_types();
		$this->assertSame( 'font/sfnt', $admin_mimes['ttf'] ?? null );

		$valid_check = wp_check_filetype_and_ext( $real_ttf, 'valid-upload-test.ttf', $admin_mimes );
		$this->assertSame( 'ttf', $valid_check['ext'] );
		$this->assertSame( 'font/sfnt', $valid_check['type'] );

		$spoof_check = wp_check_filetype_and_ext( $spoofed_ttf, 'spoofed-upload-test.ttf', $admin_mimes );
		$this->assertFalse( $spoof_check['ext'] );
		$this->assertFalse( $spoof_check['type'] );
	}

	public function test_font_resolver_resolves_variants_enforces_realpath_containment_and_invalidates_cache(): void {
		$uploads      = wp_upload_dir();
		$outside_ttf  = sys_get_temp_dir() . '/pwsocimg-outside-' . bin2hex( random_bytes( 4 ) ) . '.ttf';
		$sibling_dir  = rtrim( $uploads['basedir'], '/\\' ) . '-evil';
		$sibling_ttf  = $sibling_dir . '/prefix-escape.ttf';
		$symlink_ttf  = trailingslashit( $uploads['basedir'] ) . 'symlink-escape.ttf';
		$non_ttf_file = trailingslashit( $uploads['basedir'] ) . 'not-a-font.txt';
		$valid_ttf    = trailingslashit( $uploads['basedir'] ) . 'valid-contained.ttf';

		$this->assertTrue( copy( PWSOCIMG_PATH . 'assets/fonts/Inter-Regular.ttf', $outside_ttf ) );
		$this->assertTrue( is_dir( $sibling_dir ) || mkdir( $sibling_dir, 0775, true ) );
		$this->assertTrue( copy( PWSOCIMG_PATH . 'assets/fonts/Inter-Regular.ttf', $sibling_ttf ) );
		$this->assertTrue( copy( PWSOCIMG_PATH . 'assets/fonts/Inter-Bold.ttf', $valid_ttf ) );
		file_put_contents( $non_ttf_file, 'plain text' );
		$this->temp_files[] = $outside_ttf;
		$this->temp_files[] = $sibling_ttf;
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
					array( 'family_name' => 'Traversal DotDot', 'variants' => array( array( 'weight' => '400', 'style' => 'normal', 'file' => trailingslashit( $uploads['baseurl'] ) . '../../wp-config.php' ) ) ),
					array( 'family_name' => 'Traversal Encoded', 'variants' => array( array( 'weight' => '400', 'style' => 'normal', 'file' => trailingslashit( $uploads['baseurl'] ) . '%2e%2e/%2e%2e/wp-config.php' ) ) ),
					array( 'family_name' => 'Absolute Outside', 'variants' => array( array( 'weight' => '400', 'style' => 'normal', 'file' => $outside_ttf ) ) ),
					array( 'family_name' => 'Sibling Prefix', 'variants' => array( array( 'weight' => '400', 'style' => 'normal', 'file' => $sibling_ttf ) ) ),
					array( 'family_name' => 'Non TTF Extension', 'variants' => array( array( 'weight' => '400', 'style' => 'normal', 'file' => trailingslashit( $uploads['baseurl'] ) . 'not-a-font.txt' ) ) ),
					array( 'family_name' => 'Symlink Escape', 'variants' => array( array( 'weight' => '400', 'style' => 'normal', 'file' => trailingslashit( $uploads['baseurl'] ) . 'symlink-escape.ttf' ) ) ),
				),
			)
		);

		$settings = new Settings_Repository();
		$settings->register_hooks();
		$resolver = new Font_Resolver( $settings );

		$fallback = PWSOCIMG_PATH . 'assets/fonts/Inter-Regular.ttf';
		$this->assertSame( $fallback, $resolver->resolve( '"Inter", serif', 'regular', 'normal' ) );
		$this->assertSame( PWSOCIMG_PATH . 'assets/fonts/Inter-BoldItalic.ttf', $resolver->resolve( 'Inter', '900', 'italic' ) );
		$this->assertSame( '600', $resolver->normalize_weight( 'semibold' ) );
		$this->assertSame( '400', $resolver->normalize_weight( 'not-a-weight' ) );

		foreach ( array( 'Traversal DotDot', 'Traversal Encoded', 'Absolute Outside', 'Sibling Prefix', 'Non TTF Extension', 'Symlink Escape', 'Dynamic Cache Font' ) as $rejected ) {
			$this->assertSame( $fallback, $resolver->resolve( $rejected ) );
		}

		// Updating settings invalidates Font_Resolver's cached custom font list immediately.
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

		$this->assertSame( realpath( $valid_ttf ), $resolver->resolve( "'Dynamic Cache Font', serif", '700', 'italic' ) );
		$families = wp_list_pluck( $resolver->get_available_fonts(), 'family' );
		$this->assertContains( 'Inter', $families );
		$this->assertContains( 'Dynamic Cache Font', $families );
	}

	public function test_asset_loader_print_font_faces_escapes_css_injection_vectors(): void {
		$repository = new Settings_Repository();
		$hostile    = static fn(): array => array(
			'custom_fonts' => array(
				array(
					'family_name' => "Evil'; } body { display:none } </style><script>alert(1)</script>",
					'variants'    => array(
						array( 'weight' => '9999', 'style' => 'oblique', 'file' => "https://example.org/font.ttf')}</style><script>" ),
						array( 'weight' => '400', 'style' => 'normal', 'file' => 'javascript:alert(1)' ),
					),
				),
				array(
					'family_name' => 'Clean Font',
					'variants'    => array(
						array( 'weight' => '700', 'style' => 'italic', 'file' => 'https://example.org/clean.ttf?v=1&subset=latin' ),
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

	public function test_generated_media_guard_isolates_ajax_main_admin_and_compound_or_meta_queries(): void {
		$post_id         = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$match_ordinary  = $this->create_image_attachment( $post_id );
		$other_ordinary  = $this->create_image_attachment( $post_id );
		$match_generated = $this->create_image_attachment( $post_id );

		update_post_meta( $match_ordinary, '_pwsocimg_test_tag', 'alpha' );
		update_post_meta( $other_ordinary, '_pwsocimg_test_tag', 'beta' );
		update_post_meta( $match_generated, '_pwsocimg_test_tag', 'alpha' );
		update_post_meta( $match_generated, '_pwsocimg_generated', '1' );

		$guard = new Generated_Media_Guard();

		// Compound OR meta_query is wrapped under AND so generated images never leak.
		$args = $guard->hide_generated_media(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'meta_query'     => array(
					'relation' => 'OR',
					array( 'key' => '_pwsocimg_test_tag', 'value' => 'alpha' ),
					array( 'key' => '_pwsocimg_test_tag', 'value' => 'nonexistent' ),
				),
			)
		);
		$this->assertSame( 'AND', $args['meta_query']['relation'] ?? null );

		$ajax_query = new WP_Query( $args );
		$this->assertContains( $match_ordinary, $ajax_query->posts );
		$this->assertNotContains( $other_ordinary, $ajax_query->posts );
		$this->assertNotContains( $match_generated, $ajax_query->posts );

		// Main admin upload query hides generated media while secondary queries remain unaffected.
		set_current_screen( 'upload' );
		$guard->register_admin_hooks();
		try {
			$secondary = new WP_Query(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'posts_per_page' => 50,
					'fields'         => 'ids',
				)
			);
			$this->assertContains( $match_ordinary, $secondary->posts );
			$this->assertContains( $match_generated, $secondary->posts );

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
					)
				);
			} finally {
				$GLOBALS['wp_the_query'] = $previous_main_query;
			}

			$this->assertContains( $match_ordinary, $main_ids );
			$this->assertNotContains( $match_generated, $main_ids );
		} finally {
			remove_filter( 'ajax_query_attachments_args', array( $guard, 'hide_generated_media' ) );
			remove_action( 'pre_get_posts', array( $guard, 'hide_generated_media_list' ) );
			set_current_screen( 'front' );
		}
	}

	public function test_uninstall_removes_plugin_data_and_generated_images_while_preserving_user_media_and_fonts(): void {
		// Remove leftover generated files from earlier rolled-back integration tests so rmdir() is deterministic.
		$uploads      = wp_upload_dir();
		$pwsocimg_dir = trailingslashit( $uploads['basedir'] ) . 'pwsocimg';
		if ( is_dir( $pwsocimg_dir ) ) {
			foreach ( glob( $pwsocimg_dir . '/*' ) ?: array() as $leftover ) {
				if ( is_file( $leftover ) ) {
					unlink( $leftover );
				}
			}
		}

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
		$this->assertDirectoryDoesNotExist( dirname( $generated_file ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_pwsocimg_generated_id' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_pwsocimg_hash' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_pwsocimg_template_id' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_pwsocimg_headline' ) );

		$this->assertInstanceOf( WP_Post::class, get_post( $post_id ) );
		$this->assertInstanceOf( WP_Post::class, get_post( $user_img_id ) );
		$this->assertInstanceOf( WP_Post::class, get_post( $font_id ) );
	}
}
