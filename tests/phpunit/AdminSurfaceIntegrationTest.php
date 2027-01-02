<?php
/**
 * Admin page, asset enqueue, and action security integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Admin\Asset_Loader;
use PressWOW\SocialImage\Admin\Settings_Page;
use PressWOW\SocialImage\Admin\Template_Admin;
use PressWOW\SocialImage\Options\Settings_Repository;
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
		unset( $_GET['template_id'], $_GET['deleted'], $_GET['pwsocimg_create'], $_GET['pwsocimg_delete'], $_GET['pwsocimg_clone'], $_GET['_wpnonce'] );

		foreach ( array( 'pwsocimg-template-admin', 'pwsocimg-settings', 'pwsocimg-sidebar-panel', 'pwsocimg-template-editor' ) as $style ) {
			wp_dequeue_style( $style );
			wp_deregister_style( $style );
		}
		foreach ( array( 'pwsocimg-regenerate', 'pwsocimg-settings', 'pwsocimg-sidebar-panel', 'pwsocimg-template-editor', 'pwai-gutenberg' ) as $script ) {
			wp_dequeue_script( $script );
			wp_deregister_script( $script );
		}

		parent::tear_down();
	}

	public function test_template_admin_pages_render_list_clone_filter_regenerate_and_editor_states(): void {
		ob_start();
		$this->template_admin->render_templates_page();
		$empty_output = (string) ob_get_clean();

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
		$this->assertStringContainsString( 'pwsocimg_clone=' . $template_id, $filled_output );
		$this->assertMatchesRegularExpression( '/<td>\s*2\s*<\/td>/', $filled_output );

		add_filter( 'pwsocimg_show_clone_action', '__return_false' );
		try {
			ob_start();
			$this->template_admin->render_templates_page();
			$no_clone_output = (string) ob_get_clean();
		} finally {
			remove_filter( 'pwsocimg_show_clone_action', '__return_false' );
		}
		$this->assertStringNotContainsString( 'pwsocimg_clone=', $no_clone_output );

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
		$this->assertStringContainsString( 'data-template-id="' . $template_id . '"', $editor_output );
	}

	public function test_admin_assets_and_sidebar_gating_are_screen_and_post_type_aware(): void {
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
		$regen_data = (string) wp_scripts()->get_data( 'pwsocimg-regenerate', 'data' );
		$this->assertStringContainsString( 'pwsocimgRegenerate', $regen_data );
		$this->assertStringContainsString( 'pwsocimg/v1/regenerate', $regen_data );

		$this->settings->enqueue_assets( 'dashboard_page_other' );
		$this->assertFalse( wp_script_is( 'pwsocimg-settings', 'enqueued' ) );

		$this->template_admin->enqueue_assets( 'settings_page_pwsocimg-settings' );
		$this->assertTrue( wp_style_is( 'pwsocimg-template-admin', 'enqueued' ) );
		$this->settings->enqueue_assets( 'settings_page_pwsocimg-settings' );
		$this->assertTrue( wp_script_is( 'pwsocimg-settings', 'enqueued' ) );
		$this->assertSame( 'defer', wp_scripts()->get_data( 'pwsocimg-settings', 'strategy' ) );
		$this->assertStringContainsString( 'pwsocimgSettings', (string) wp_scripts()->get_data( 'pwsocimg-settings', 'data' ) );

		$_GET['template_id'] = '123';
		$this->asset_loader->enqueue_editor_assets( 'dashboard_page_other' );
		$this->assertFalse( wp_script_is( 'pwsocimg-template-editor', 'enqueued' ) );

		$this->asset_loader->enqueue_editor_assets( 'admin_page_pwsocimg-template-editor' );
		$this->assertTrue( wp_script_is( 'pwsocimg-template-editor', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'pwsocimg-template-editor', 'enqueued' ) );
		$this->assertSame( 'defer', wp_scripts()->get_data( 'pwsocimg-template-editor', 'strategy' ) );
		$editor_before = implode( "\n", (array) wp_scripts()->get_data( 'pwsocimg-template-editor', 'before' ) );
		$this->assertStringContainsString( 'window.pwsocimgSettings =', $editor_before );
		$this->assertStringContainsString( '"templateId":123', $editor_before );

		ob_start();
		$this->asset_loader->print_font_faces();
		$font_faces = (string) ob_get_clean();
		$this->assertStringContainsString( '@font-face', $font_faces );
		$this->assertStringContainsString( 'Inter-Regular.ttf', $font_faces );

		wp_enqueue_script( 'pwai-gutenberg', 'https://example.com/pwai-gutenberg.js', array(), '1.0.0', true );
		set_current_screen( 'post' );
		$screen            = get_current_screen();
		$screen->post_type = 'post';

		$this->asset_loader->enqueue_sidebar_assets();
		$this->assertTrue( wp_script_is( 'pwsocimg-sidebar-panel', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'pwsocimg-sidebar-panel', 'enqueued' ) );
		$this->assertContains( 'pwai-gutenberg', wp_scripts()->registered['pwsocimg-sidebar-panel']->deps );
		$this->assertContains( 'wp-theme', wp_styles()->registered['pwsocimg-sidebar-panel']->deps );
		$this->assertSame( 'defer', wp_scripts()->get_data( 'pwsocimg-sidebar-panel', 'strategy' ) );
		$sidebar_before = implode( "\n", (array) wp_scripts()->get_data( 'pwsocimg-sidebar-panel', 'before' ) );
		$this->assertStringContainsString( 'window.pwsocimgSidebar =', $sidebar_before );
		$this->assertStringContainsString( '"postType":"post"', $sidebar_before );
		$this->assertStringContainsString( '"promptFile":"\/plugins\/presswow-socialimage\/prompt-templates\/field-image-headline.md"', $sidebar_before );
		$this->assertStringNotContainsString( 'aiTemplatePath', $sidebar_before );
		$this->assertStringContainsString( '"aiAvailable":true', $sidebar_before );
		$this->assertStringContainsString( '"autoGenerate":true', $sidebar_before );

		wp_dequeue_script( 'pwsocimg-sidebar-panel' );
		wp_deregister_script( 'pwsocimg-sidebar-panel' );
		wp_dequeue_style( 'pwsocimg-sidebar-panel' );
		wp_deregister_style( 'pwsocimg-sidebar-panel' );
		wp_dequeue_script( 'pwai-gutenberg' );

		// Deactivated post types skip sidebar assets.
		$screen->post_type = 'page';
		$this->asset_loader->enqueue_sidebar_assets();
		$this->assertFalse( wp_script_is( 'pwsocimg-sidebar-panel', 'enqueued' ) );

		// Active manual-only post types receive sidebar assets with autoGenerate disabled, and non-enqueued AI scripts stay unavailable.
		update_option(
			Settings_Page::OPTION_NAME,
			array(
				'active_post_types'  => array( 'post', 'page' ),
				'enabled_post_types' => array( 'post' ),
			)
		);
		$this->asset_loader->enqueue_sidebar_assets();
		$this->assertTrue( wp_script_is( 'pwsocimg-sidebar-panel', 'enqueued' ) );
		$this->assertNotContains( 'pwai-gutenberg', wp_scripts()->registered['pwsocimg-sidebar-panel']->deps );
		$manual_before = implode( "\n", (array) wp_scripts()->get_data( 'pwsocimg-sidebar-panel', 'before' ) );
		$this->assertStringContainsString( '"aiAvailable":false', $manual_before );
		$this->assertStringContainsString( '"autoGenerate":false', $manual_before );
	}

	public function test_template_admin_actions_enforce_manage_options_per_template_nonce_and_scalar_get(): void {
		$tpl_a = $this->template_service->create_template( 'Delete A', array(), array( 'post' ) );
		$tpl_b = $this->template_service->create_template( 'Delete B', array(), array( 'post' ) );

		ob_start();
		$this->template_admin->render_templates_page();
		$list_html = (string) ob_get_clean();
		$this->assertStringContainsString( wp_create_nonce( 'pwsocimg_delete_template_' . $tpl_a ), $list_html );

		// Legacy shared nonce, wrong template nonce, and non-scalar $_GET all fail without deleting.
		foreach (
			array(
				wp_create_nonce( 'pwsocimg_delete_template' ),
				wp_create_nonce( 'pwsocimg_delete_template_' . $tpl_b ),
				array( 'invalid' ),
			) as $bad_nonce
		) {
			$_GET['pwsocimg_delete'] = (string) $tpl_a;
			$_GET['_wpnonce']        = $bad_nonce;
			$this->assert_handle_actions_dies();
			$this->assertNotNull( $this->template_service->get_template( $tpl_a ) );
		}

		// Clone requires a template-bound nonce and manage_options.
		unset( $_GET['pwsocimg_delete'] );
		$_GET['pwsocimg_clone'] = (string) $tpl_a;
		$_GET['_wpnonce']       = wp_create_nonce( 'pwsocimg_clone_template_' . $tpl_b );
		$this->assert_handle_actions_dies();
		$this->assertCount( 2, $this->template_service->get_templates() );

		// Subscriber with valid create or clone nonce is rejected.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$_GET['_wpnonce'] = wp_create_nonce( 'pwsocimg_clone_template_' . $tpl_a );
		$this->assert_handle_actions_dies();

		unset( $_GET['pwsocimg_clone'] );
		$_GET['pwsocimg_create'] = '1';
		$_GET['_wpnonce']        = wp_create_nonce( 'pwsocimg_create_template' );
		$this->assert_handle_actions_dies();
	}

	public function test_settings_registration_and_page_rendering_exclude_drafts_and_sort_templates(): void {
		$this->settings->register_settings();

		$registered = get_registered_settings();
		$this->assertArrayHasKey( Settings_Page::OPTION_NAME, $registered );
		$this->assertSame( Settings_Page::OPTION_GROUP, $registered[ Settings_Page::OPTION_NAME ]['group'] );
		$this->assertFalse( $registered[ Settings_Page::OPTION_NAME ]['show_in_rest'] );

		$this->template_service->create_template( 'Alpha Default Template', array( 'layers' => array() ), array( 'post', 'page' ) );
		$selected_id = $this->template_service->create_template( 'Settings Default Template', array( 'layers' => array() ), array( 'post', 'page' ) );
		$draft_id    = $this->template_service->create_template( 'Draft Hidden Template', array( 'layers' => array() ), array( 'post' ) );
		wp_update_post(
			array(
				'ID'          => $draft_id,
				'post_status' => 'draft',
			)
		);

		update_option(
			Settings_Page::OPTION_NAME,
			array(
				'jpeg_quality'       => 75,
				'twitter_card'       => 'summary',
				'active_post_types'  => array( 'post', 'page' ),
				'enabled_post_types' => array( 'post', 'page' ),
				'default_templates'  => array(
					array(
						'post_type' => 'post',
						'template'  => $selected_id,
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

		ob_start();
		$this->settings->render_page();
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'value="75"', $output );
		$this->assertStringContainsString( 'value="summary"', $output );
		$this->assertStringContainsString( '[active_post_types][]', $output );
		$this->assertStringContainsString( '[enabled_post_types][]', $output );
		$this->assertStringContainsString( 'Alpha Default Template', $output );
		$this->assertStringContainsString( 'Settings Default Template', $output );
		$this->assertStringNotContainsString( 'Draft Hidden Template', $output );
		$this->assertLessThan(
			strpos( $output, 'Settings Default Template' ),
			strpos( $output, 'Alpha Default Template' )
		);
		$this->assertStringContainsString( 'Editorial Sans', $output );
		$this->assertStringContainsString( 'https://example.com/editorial.ttf', $output );
		$this->assertStringContainsString( 'pwsocimg-font-family-template', $output );
		$this->assertStringContainsString( 'pwsocimg-font-variant-template', $output );
	}

	private function assert_handle_actions_dies(): void {
		$caught = null;
		try {
			$this->template_admin->handle_actions();
		} catch ( \WPDieException $e ) {
			$caught = $e;
		}

		$this->assertInstanceOf( \WPDieException::class, $caught );
	}
}
