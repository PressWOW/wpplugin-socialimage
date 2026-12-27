<?php
/**
 * Admin page and asset integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Admin\Asset_Loader;
use PressWOW\SocialImage\Admin\Settings_Page;
use PressWOW\SocialImage\Admin\Template_Admin;
use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\PostTypes\Template_Post_Type;
use PressWOW\SocialImage\Services\Editor_Integration_Service;
use PressWOW\SocialImage\Services\Font_Resolver;
use PressWOW\SocialImage\Services\Template_Service;

final class AdminSurfaceIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	private Settings_Page $settings;
	private Template_Service $template_service;
	private Template_Admin $template_admin;
	private Asset_Loader $asset_loader;

	public function set_up(): void {
		parent::set_up();

		$settings_repository    = new Settings_Repository();
		$this->settings         = new Settings_Page( $settings_repository );
		$this->template_service = new Template_Service( $settings_repository );
		$font_resolver          = new Font_Resolver( $settings_repository );
		$editor_integration     = new Editor_Integration_Service( $this->template_service );
		$this->template_admin   = new Template_Admin( $this->template_service, $settings_repository );
		$this->asset_loader     = new Asset_Loader( $settings_repository, $font_resolver, $editor_integration );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		unset( $_GET['template_id'], $_GET['deleted'], $_GET['pwsocimg_create'], $_GET['_wpnonce'] );
		wp_dequeue_style( 'pwsocimg-template-admin' );
		wp_deregister_style( 'pwsocimg-template-admin' );
		wp_dequeue_script( 'pwsocimg-regenerate' );
		wp_deregister_script( 'pwsocimg-regenerate' );
		wp_dequeue_style( 'pwsocimg-settings' );
		wp_deregister_style( 'pwsocimg-settings' );
		wp_dequeue_script( 'pwsocimg-sidebar-panel' );
		wp_deregister_script( 'pwsocimg-sidebar-panel' );
		wp_dequeue_style( 'pwsocimg-sidebar-panel' );
		wp_deregister_style( 'pwsocimg-sidebar-panel' );

		parent::tear_down();
	}

	public function test_template_admin_pages_render_empty_filled_regenerate_and_editor_states(): void {
		ob_start();
		$this->template_admin->render_templates_page();
		$empty_output = (string) ob_get_clean();

		$this->assertStringContainsString( 'No templates yet', $empty_output );
		$this->assertStringContainsString( 'nav-tab-active', $empty_output );

		$template_id = $this->template_service->create_template(
			'Admin Template',
			array(
				'backgroundColor' => '#111111',
				'layers'          => array(
					array( 'type' => 'text' ),
					array( 'type' => 'shape' ),
				),
			),
			array( 'post' )
		);

		ob_start();
		$this->template_admin->render_templates_page();
		$filled_output = (string) ob_get_clean();

		$this->assertStringContainsString( 'Admin Template', $filled_output );
		$this->assertStringContainsString( 'Clone', $filled_output );
		$this->assertStringContainsString( 'Posts', $filled_output );
		$this->assertMatchesRegularExpression( '/<td>\s*2\s*<\/td>/', $filled_output );

		add_filter( 'pwsocimg_show_clone_action', '__return_false' );
		try {
			ob_start();
			$this->template_admin->render_templates_page();
			$no_clone_output = (string) ob_get_clean();
		} finally {
			remove_filter( 'pwsocimg_show_clone_action', '__return_false' );
		}
		$this->assertStringNotContainsString( '>Clone<', $no_clone_output );

		self::factory()->post->create( array( 'post_status' => 'publish' ) );
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		ob_start();
		$this->template_admin->render_regenerate_page();
		$regenerate_output = (string) ob_get_clean();

		$this->assertStringContainsString( 'Regenerate Social Images', $regenerate_output );
		$this->assertStringContainsString( 'pwsocimg-regen-start', $regenerate_output );
		$this->assertStringContainsString( 'value="post"', $regenerate_output );
		$this->assertStringNotContainsString( 'value="page"', $regenerate_output );
		$this->assertStringNotContainsString( '<script', $regenerate_output );
		$this->assertStringNotContainsString( ' style=', $regenerate_output );

		$_GET['template_id'] = (string) $template_id;
		ob_start();
		$this->template_admin->render_editor_page();
		$editor_output = (string) ob_get_clean();

		$this->assertStringContainsString( 'id="pwsocimg-template-editor"', $editor_output );
		$this->assertStringContainsString( 'data-template-id="' . (string) $template_id . '"', $editor_output );
	}

	public function test_admin_title_and_enqueued_admin_assets_are_screen_aware(): void {
		set_current_screen( 'settings_page_pwsocimg-templates' );

		$title = $this->template_admin->set_admin_title( 'Site - WordPress', '' );

		$this->assertStringContainsString( 'Social Image Templates', $title );

		$this->template_admin->enqueue_assets( 'dashboard' );
		$this->assertFalse( wp_style_is( 'pwsocimg-template-admin', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'pwsocimg-regenerate', 'enqueued' ) );

		$this->template_admin->enqueue_assets( 'settings_page_pwsocimg-templates' );
		$this->assertTrue( wp_style_is( 'pwsocimg-template-admin', 'enqueued' ) );
		$this->assertContains( 'wp-theme', wp_styles()->registered['pwsocimg-template-admin']->deps );
		$this->assertFalse( wp_script_is( 'pwsocimg-regenerate', 'enqueued' ) );

		$this->template_admin->enqueue_assets( 'admin_page_pwsocimg-regenerate' );
		$this->assertTrue( wp_script_is( 'pwsocimg-regenerate', 'enqueued' ) );
		$this->assertSame( 'defer', wp_scripts()->get_data( 'pwsocimg-regenerate', 'strategy' ) );
		$localized = wp_scripts()->get_data( 'pwsocimg-regenerate', 'data' );
		$this->assertIsString( $localized );
		$this->assertStringContainsString( 'pwsocimgRegenerate', $localized );
		$this->assertStringContainsString( 'pwsocimg/v1/regenerate', $localized );
	}

	public function test_template_admin_handle_actions_requires_manage_options(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$_GET['pwsocimg_create'] = '1';
		$_GET['_wpnonce']        = wp_create_nonce( 'pwsocimg_create_template' );

		$caught = null;
		try {
			$this->template_admin->handle_actions();
		} catch ( \WPDieException $e ) {
			$caught = $e;
		}

		$this->assertInstanceOf( \WPDieException::class, $caught );
	}

	public function test_asset_loader_enqueues_editor_and_sidebar_data_only_on_matching_screens(): void {
		$_GET['template_id'] = '123';

		$this->asset_loader->enqueue_editor_assets( 'dashboard_page_other' );
		$this->assertFalse( wp_script_is( 'pwsocimg-template-editor', 'enqueued' ) );

		$this->asset_loader->enqueue_editor_assets( 'admin_page_pwsocimg-template-editor' );

		$this->assertTrue( wp_script_is( 'pwsocimg-template-editor', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'pwsocimg-template-editor', 'enqueued' ) );
		$this->assertSame( 'defer', wp_scripts()->get_data( 'pwsocimg-template-editor', 'strategy' ) );

		$data = wp_scripts()->get_data( 'pwsocimg-template-editor', 'data' );

		$this->assertIsString( $data );
		$this->assertStringContainsString( '"templateId":"123"', $data );
		$this->assertStringContainsString( 'Save Template', $data );

		ob_start();
		$this->asset_loader->print_font_faces();
		$font_faces = (string) ob_get_clean();

		$this->assertStringContainsString( '@font-face', $font_faces );
		$this->assertStringContainsString( 'Inter-Regular.ttf', $font_faces );

		wp_register_script( 'pwai-gutenberg', false, array(), '1.0.0', true );
		set_current_screen( 'post' );
		$screen            = get_current_screen();
		$screen->post_type = 'post';

		$this->asset_loader->enqueue_sidebar_assets();

		$this->assertTrue( wp_script_is( 'pwsocimg-sidebar-panel', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'pwsocimg-sidebar-panel', 'enqueued' ) );
		$this->assertContains( 'wp-theme', wp_styles()->registered['pwsocimg-sidebar-panel']->deps );

		$sidebar_data  = wp_scripts()->get_data( 'pwsocimg-sidebar-panel', 'data' );
		$inline_before = wp_scripts()->get_data( 'pwsocimg-sidebar-panel', 'before' );

		$this->assertIsString( $sidebar_data );
		$this->assertStringContainsString( '"postType":"post"', $sidebar_data );
		$this->assertIsArray( $inline_before );
		$this->assertContains( 'pwsocimgSidebar.aiAvailable = true;', $inline_before );
		$this->assertContains( 'pwsocimgSidebar.autoGenerate = true;', $inline_before );
		$this->assertSame( 'defer', wp_scripts()->get_data( 'pwsocimg-sidebar-panel', 'strategy' ) );

		wp_dequeue_script( 'pwsocimg-sidebar-panel' );
		wp_deregister_script( 'pwsocimg-sidebar-panel' );
		wp_dequeue_style( 'pwsocimg-sidebar-panel' );
		wp_deregister_style( 'pwsocimg-sidebar-panel' );

		// Deactivated post types do not receive sidebar assets.
		$screen->post_type = 'page';
		$this->asset_loader->enqueue_sidebar_assets();
		$this->assertFalse( wp_script_is( 'pwsocimg-sidebar-panel', 'enqueued' ) );

		// Active manual-only post types receive sidebar assets with autoGenerate disabled.
		update_option(
			Settings_Page::OPTION_NAME,
			array(
				'active_post_types'  => array( 'post', 'page' ),
				'enabled_post_types' => array( 'post' ),
			)
		);
		$this->asset_loader->enqueue_sidebar_assets();
		$this->assertTrue( wp_script_is( 'pwsocimg-sidebar-panel', 'enqueued' ) );
		$manual_inline_before = wp_scripts()->get_data( 'pwsocimg-sidebar-panel', 'before' );
		$this->assertIsArray( $manual_inline_before );
		$this->assertContains( 'pwsocimgSidebar.autoGenerate = false;', $manual_inline_before );
	}

	public function test_settings_registration_enqueue_sanitization_and_legacy_migration(): void {
		$this->settings->register_settings();

		$registered = get_registered_settings();

		$this->assertArrayHasKey( Settings_Page::OPTION_NAME, $registered );
		$this->assertSame( Settings_Page::OPTION_GROUP, $registered[ Settings_Page::OPTION_NAME ]['group'] );
		$this->assertFalse( $registered[ Settings_Page::OPTION_NAME ]['show_in_rest'] );

		$this->settings->enqueue_assets( 'dashboard_page_other' );
		$this->assertFalse( wp_script_is( 'pwsocimg-settings', 'enqueued' ) );

		$this->settings->enqueue_assets( 'settings_page_pwsocimg-settings' );
		$this->assertTrue( wp_script_is( 'pwsocimg-settings', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'pwsocimg-settings', 'enqueued' ) );
		$this->assertContains( 'wp-theme', wp_styles()->registered['pwsocimg-settings']->deps );
		$this->assertSame( 'defer', wp_scripts()->get_data( 'pwsocimg-settings', 'strategy' ) );

		$localized = wp_scripts()->get_data( 'pwsocimg-settings', 'data' );
		$this->assertIsString( $localized );
		$this->assertStringContainsString( 'Select font file', $localized );

		$template_id = $this->template_service->create_template(
			'Sanitized Default Template',
			array( 'layers' => array() ),
			array( 'post' )
		);

		$sanitized = $this->settings->sanitize(
			array(
				'jpeg_quality'       => 250,
				'twitter_card'       => 'invalid-card',
				'enabled_post_types' => array( 'post', 'post', 'attachment', 'missing' ),
				'default_templates'  => array(
					'post'       => $template_id,
					'page'       => 0,
					'attachment' => $template_id,
					array(
						'post_type' => 'page',
						'template'  => $template_id,
					),
				),
				'custom_fonts'       => array(
					'not-a-row',
					array(
						'family_name' => ' Editorial <Sans> ',
						'variants'    => array(
							array(
								'weight' => '950',
								'style'  => 'oblique',
								'file'   => 'https://example.com/fonts/editorial.ttf?ver=1',
							),
							array(
								'weight' => '700',
								'style'  => 'italic',
								'file'   => '',
							),
						),
					),
				),
			)
		);

		$this->assertSame( 100, $sanitized['jpeg_quality'] );
		$this->assertSame( 'summary_large_image', $sanitized['twitter_card'] );
		$this->assertSame( array( 'post' ), $sanitized['enabled_post_types'] );
		$this->assertSame(
			array(
				array(
					'post_type' => 'post',
					'template'  => $template_id,
				),
				array(
					'post_type' => 'page',
					'template'  => $template_id,
				),
			),
			$sanitized['default_templates']
		);
		$this->assertSame( 'Editorial', $sanitized['custom_fonts'][0]['family_name'] );
		$this->assertSame( '400', $sanitized['custom_fonts'][0]['variants'][0]['weight'] );
		$this->assertSame( 'normal', $sanitized['custom_fonts'][0]['variants'][0]['style'] );

		delete_option( Settings_Page::OPTION_NAME );
		update_option( 'options_jpeg_quality', '35' );
		update_option( 'options_twitter_card', 'summary' );
		update_option( 'options_enabled_post_types', array( 'post', 'missing' ) );
		update_option( 'options_default_templates', 1 );
		update_option( 'options_default_templates_0_post_type', 'post' );
		update_option( 'options_default_templates_0_template', $template_id );
		update_option( 'options_custom_fonts', 1 );
		update_option( 'options_custom_fonts_0_family_name', 'Legacy Sans' );
		update_option( 'options_custom_fonts_0_variants', 1 );
		update_option( 'options_custom_fonts_0_variants_0_weight', '700' );
		update_option( 'options_custom_fonts_0_variants_0_style', 'italic' );
		update_option( 'options_custom_fonts_0_variants_0_file', 'https://example.com/legacy.ttf' );

		$this->settings->maybe_migrate_from_acf();
		$migrated = get_option( Settings_Page::OPTION_NAME );

		$this->assertIsArray( $migrated );
		$this->assertSame( 35, $migrated['jpeg_quality'] );
		$this->assertSame( 'summary', $migrated['twitter_card'] );
		$this->assertSame( array( 'post' ), $migrated['enabled_post_types'] );
		$this->assertSame( $template_id, $migrated['default_templates'][0]['template'] );
		$this->assertSame( 'Legacy Sans', $migrated['custom_fonts'][0]['family_name'] );
		$this->assertSame( 'italic', $migrated['custom_fonts'][0]['variants'][0]['style'] );
	}

	public function test_settings_page_renders_defaults_templates_and_custom_font_rows(): void {
		$alpha_template_id = $this->template_service->create_template(
			'Alpha Default Template',
			array( 'layers' => array() ),
			array( 'post', 'page' )
		);
		$template_id = $this->template_service->create_template(
			'Settings Default Template',
			array( 'layers' => array() ),
			array( 'post', 'page' )
		);
		$draft_template_id = $this->template_service->create_template(
			'Draft Hidden Template',
			array( 'layers' => array() ),
			array( 'post' )
		);
		wp_update_post(
			array(
				'ID'          => $draft_template_id,
				'post_status' => 'draft',
			)
		);

		update_option(
			Settings_Page::OPTION_NAME,
			array(
				'jpeg_quality'       => 75,
				'twitter_card'       => 'summary',
				'enabled_post_types' => array( 'post', 'page' ),
				'default_templates'  => array(
					array(
						'post_type' => 'post',
						'template'  => $template_id,
					),
				),
				'custom_fonts'       => array(
					array(
						'family_name' => 'Editorial Sans',
						'variants'    => array(
							array(
								'weight' => '700',
								'style'  => 'italic',
								'file'   => 'https://example.com/editorial.ttf',
							),
						),
					),
				),
			)
		);

		$this->settings->register_settings();

		ob_start();
		$this->settings->render_page();
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'Social Image', $output );
		$this->assertStringContainsString( 'JPEG quality', $output );
		$this->assertStringContainsString( 'value="75"', $output );
		$this->assertStringContainsString( 'Twitter card', $output );
		$this->assertStringContainsString( 'Summary', $output );
		$this->assertStringNotContainsString( 'Enabled post types', $output );
		$this->assertStringNotContainsString( 'Default Templates', $output );
		$this->assertStringContainsString( 'Post Types', $output );
		$this->assertStringContainsString( 'Active', $output );
		$this->assertStringContainsString( 'Generate Automatically', $output );
		$this->assertStringContainsString( 'Default Template', $output );
		$this->assertStringContainsString( '[active_post_types][]', $output );
		$this->assertStringContainsString( '[enabled_post_types][]', $output );
		$this->assertStringContainsString( '[_post_types_form]', $output );
		$this->assertStringContainsString( 'Alpha Default Template', $output );
		$this->assertStringContainsString( 'Settings Default Template', $output );
		$this->assertStringNotContainsString( 'Draft Hidden Template', $output );
		$this->assertLessThan(
			strpos( $output, 'Settings Default Template' ),
			strpos( $output, 'Alpha Default Template' )
		);
		$this->assertGreaterThan( 0, $alpha_template_id );
		$this->assertStringContainsString( 'Custom Fonts', $output );
		$this->assertStringContainsString( 'Editorial Sans', $output );
		$this->assertStringContainsString( 'https://example.com/editorial.ttf', $output );
		$this->assertStringContainsString( 'pwsocimg-font-family-template', $output );
		$this->assertStringContainsString( 'pwsocimg-font-variant-template', $output );
		$this->assertStringContainsString( 'Save Settings', $output );
	}

	public function test_template_post_type_registers_private_rest_enabled_template_storage(): void {
		$post_type = new Template_Post_Type();

		$post_type->register_hooks();
		$post_type->register();

		$object = get_post_type_object( Template_Post_Type::POST_TYPE );

		$this->assertNotNull( $object );
		$this->assertFalse( $object->public );
		$this->assertFalse( $object->show_ui );
		$this->assertFalse( $object->show_in_rest );
		$this->assertTrue( post_type_supports( Template_Post_Type::POST_TYPE, 'title' ) );
		$this->assertFalse( post_type_supports( Template_Post_Type::POST_TYPE, 'editor' ) );
		$this->assertSame( 10, has_action( 'init', array( $post_type, 'register' ) ) );
	}
}
