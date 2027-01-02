<?php
/**
 * Sidebar REST post meta authorization/sanitization and Bulk Edit hook integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Services\Template_Service;

final class SettingsAndEditorIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	public function set_up(): void {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	public function test_rest_post_meta_enforces_per_post_auth_sanitization_and_bulk_edit_hook(): void {
		// Keep 'post' active for Bulk Edit & meta while disabling auto-gen so readonly _pwsocimg_generated_id stays 0.
		update_option(
			Settings_Repository::OPTION,
			array(
				'active_post_types'  => array( 'post' ),
				'enabled_post_types' => array(),
			)
		);

		$template_service = new Template_Service( new Settings_Repository() );
		$valid_id         = $template_service->create_template( 'Post Template', array(), array( 'post' ) );
		$page_only_id     = $template_service->create_template( 'Page Template', array(), array( 'page' ) );

		$author_a   = self::factory()->user->create( array( 'role' => 'author' ) );
		$author_b   = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_a     = self::factory()->post->create(
			array(
				'post_author' => $author_a,
				'post_status' => 'publish',
			)
		);
		$post_b     = self::factory()->post->create(
			array(
				'post_author' => $author_b,
				'post_status' => 'publish',
			)
		);

		// Author A can update own post meta (and headline HTML is stripped), but cannot edit Author B's post.
		wp_set_current_user( $author_a );

		$own_req = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_a );
		$own_req->set_param(
			'meta',
			array(
				'_pwsocimg_template_id'  => $valid_id,
				'_pwsocimg_headline'     => '<script>alert(1)</script>Clean Headline',
				'_pwsocimg_generated_id' => 12345,
			)
		);
		$own_res = rest_do_request( $own_req );
		$this->assertSame( 200, $own_res->get_status() );
		$this->assertSame( $valid_id, (int) get_post_meta( $post_a, '_pwsocimg_template_id', true ) );
		$this->assertSame( 'Clean Headline', get_post_meta( $post_a, '_pwsocimg_headline', true ) );
		$this->assertSame( 0, (int) get_post_meta( $post_a, '_pwsocimg_generated_id', true ) );

		$other_req = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_b );
		$other_req->set_param( 'meta', array( '_pwsocimg_headline' => 'Hijacked' ) );
		$this->assertSame( 403, rest_do_request( $other_req )->get_status() );
		$this->assertSame( '', get_post_meta( $post_b, '_pwsocimg_headline', true ) );

		wp_set_current_user( 0 );

		// Wired PressWOW Bulk Edit hook registers fields for active post types and skips inactive ones.
		$fields = apply_filters( 'pwbulk_register_fields', array(), 'post' );
		$this->assertCount( 2, $fields );
		$this->assertSame( '_pwsocimg_headline', $fields[0]['key'] );
		$this->assertTrue( $fields[0]['ai'] );
		$this->assertSame( '/plugins/presswow-socialimage/prompt-templates/field-image-headline.md', $fields[0]['ai_prompt_file'] );
		$this->assertArrayNotHasKey( 'ai_template_path', $fields[0] );
		$this->assertSame( '_pwsocimg_template_id', $fields[1]['key'] );
		$this->assertArrayHasKey( '0', $fields[1]['options'] );
		$this->assertArrayHasKey( (string) $valid_id, $fields[1]['options'] );
		$this->assertArrayNotHasKey( (string) $page_only_id, $fields[1]['options'] );

		$prompt_file = PWSOCIMG_PATH . 'prompt-templates/field-image-headline.md';
		$this->assertFileExists( $prompt_file );
		$prompt_contents = (string) file_get_contents( $prompt_file );
		$this->assertStringNotContainsString( 'parent:', $prompt_contents );
		$this->assertStringNotContainsString( 'temperature:', $prompt_contents );
		$this->assertStringNotContainsString( '{"value"', $prompt_contents );
		$this->assertStringContainsString( 'max_tokens:', $prompt_contents );
		$this->assertStringContainsString( '%post_title%', $prompt_contents );
		$this->assertStringContainsString( '%post_content%', $prompt_contents );

		$validate = $fields[1]['validate'];
		$this->assertTrue( $validate( $valid_id, $post_a ) );
		$this->assertTrue( $validate( 0, $post_a ) );
		$this->assertWPError( $validate( $page_only_id, $post_a ) );

		$this->assertSame( array(), apply_filters( 'pwbulk_register_fields', array(), 'page' ) );
	}
}
