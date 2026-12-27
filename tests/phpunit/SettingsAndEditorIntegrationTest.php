<?php
/**
 * Settings and editor integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Admin\Settings_Page;
use PressWOW\SocialImage\Editor\Sidebar_Panel;
use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Services\Editor_Integration_Service;
use PressWOW\SocialImage\Services\Template_Service;

final class SettingsAndEditorIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	public function test_settings_sanitizer_clamps_values_and_removes_invalid_references(): void {
		$template_service = new Template_Service( new Settings_Repository() );
		$template_id      = $template_service->create_template( 'Default Template', array(), array( 'post' ) );

		$settings  = new Settings_Page();
		$sanitized = $settings->sanitize(
			array(
				'jpeg_quality'       => 250,
				'twitter_card'       => 'not-a-card',
				'active_post_types'  => array( 'post', 'attachment', 'missing_post_type', 'post' ),
				'enabled_post_types' => array( 'post', 'page', 'attachment', 'missing_post_type', 'post' ),
				'default_templates'  => array(
					'post'       => $template_id,
					'attachment' => $template_id,
					'page'       => 999999,
				),
				'custom_fonts'       => array(
					array(
						'family_name' => '<b>Acme</b>',
						'variants'    => array(
							array(
								'weight' => '950',
								'style'  => 'oblique',
								'file'   => 'https://example.org/acme.ttf',
							),
						),
					),
					array(
						'family_name' => '',
						'variants'    => array(),
					),
				),
			)
		);

		$this->assertSame( 100, $sanitized['jpeg_quality'] );
		$this->assertSame( 'summary_large_image', $sanitized['twitter_card'] );
		$this->assertSame( array( 'post' ), $sanitized['active_post_types'] );
		$this->assertSame( array( 'post' ), $sanitized['enabled_post_types'] );
		$this->assertSame(
			array(
				array(
					'post_type' => 'post',
					'template'  => $template_id,
				),
			),
			$sanitized['default_templates']
		);
		$this->assertSame( 'Acme', $sanitized['custom_fonts'][0]['family_name'] );
		$this->assertSame( '400', $sanitized['custom_fonts'][0]['variants'][0]['weight'] );
		$this->assertSame( 'normal', $sanitized['custom_fonts'][0]['variants'][0]['style'] );
	}

	public function test_sidebar_registers_rest_meta_and_bulk_fields_with_validation(): void {
		$template_service = new Template_Service( new Settings_Repository() );
		$valid_id         = $template_service->create_template( 'Post Template', array(), array( 'post' ) );
		$page_only_id     = $template_service->create_template( 'Page Template', array(), array( 'page' ) );

		$author_a = self::factory()->user->create( array( 'role' => 'author' ) );
		$author_b = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id  = self::factory()->post->create(
			array(
				'post_author' => $author_a,
				'post_status' => 'publish',
			)
		);

		$sidebar = new Sidebar_Panel( new Editor_Integration_Service( $template_service ) );
		$sidebar->register_meta();

		$registered_meta = get_registered_meta_keys( 'post' );

		$this->assertArrayHasKey( '_pwsocimg_template_id', $registered_meta );
		$this->assertArrayHasKey( '_pwsocimg_headline', $registered_meta );
		$this->assertArrayHasKey( '_pwsocimg_generated_id', $registered_meta );

		$other_post = self::factory()->post->create(
			array(
				'post_author' => $author_b,
				'post_status' => 'publish',
			)
		);

		wp_set_current_user( $author_a );
		$this->assertTrue( (bool) call_user_func( $registered_meta['_pwsocimg_template_id']['auth_callback'], true, '_pwsocimg_template_id', $post_id ) );
		$this->assertFalse( (bool) call_user_func( $registered_meta['_pwsocimg_template_id']['auth_callback'], true, '_pwsocimg_template_id', $other_post ) );
		$this->assertFalse( (bool) call_user_func( $registered_meta['_pwsocimg_headline']['auth_callback'], true, '_pwsocimg_headline', $other_post ) );
		$this->assertFalse( (bool) call_user_func( $registered_meta['_pwsocimg_generated_id']['auth_callback'], true, '_pwsocimg_generated_id', $post_id ) );

		wp_set_current_user( $author_b );
		$this->assertTrue( (bool) call_user_func( $registered_meta['_pwsocimg_template_id']['auth_callback'], true, '_pwsocimg_template_id', $other_post ) );
		$this->assertTrue( (bool) call_user_func( $registered_meta['_pwsocimg_headline']['auth_callback'], true, '_pwsocimg_headline', $other_post ) );
		$this->assertFalse( (bool) call_user_func( $registered_meta['_pwsocimg_generated_id']['auth_callback'], true, '_pwsocimg_generated_id', $other_post ) );
		wp_set_current_user( 0 );

		$fields = $sidebar->register_bulk_fields( array(), 'post' );

		$this->assertCount( 2, $fields );
		$this->assertSame( '_pwsocimg_headline', $fields[0]['key'] );
		$this->assertSame( '_pwsocimg_template_id', $fields[1]['key'] );
		$this->assertArrayHasKey( '0', $fields[1]['options'] );
		$this->assertArrayHasKey( (string) $valid_id, $fields[1]['options'] );
		$this->assertArrayNotHasKey( (string) $page_only_id, $fields[1]['options'] );

		$validate = $fields[1]['validate'];

		$this->assertTrue( $validate( $valid_id, $post_id ) );
		$this->assertTrue( $validate( 0, $post_id ) );
		$this->assertWPError( $validate( $page_only_id, $post_id ) );

		$inactive_page_fields = $sidebar->register_bulk_fields( array(), 'page' );
		$this->assertSame( array(), $inactive_page_fields );
	}
}
