<?php
/**
 * Template, fonts, and post-types REST integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Services\Template_Service;

final class TemplateRestIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	private Template_Service $template_service;

	public function set_up(): void {
		parent::set_up();

		$this->template_service = new Template_Service( new Settings_Repository() );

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

	public function test_admin_and_editor_routes_enforce_capabilities(): void {
		$tpl_id = $this->template_service->create_template( 'Protected Template', array(), array( 'post' ) );

		$admin_routes = array(
			array( 'GET', '/pwsocimg/v1/templates' ),
			array( 'POST', '/pwsocimg/v1/templates' ),
			array( 'GET', '/pwsocimg/v1/templates/' . $tpl_id ),
			array( 'PUT', '/pwsocimg/v1/templates/' . $tpl_id ),
			array( 'PATCH', '/pwsocimg/v1/templates/' . $tpl_id ),
			array( 'DELETE', '/pwsocimg/v1/templates/' . $tpl_id ),
			array( 'GET', '/pwsocimg/v1/fonts' ),
			array( 'GET', '/pwsocimg/v1/post-types' ),
		);

		foreach ( $admin_routes as list( $method, $route ) ) {
			$anon = rest_do_request( new WP_REST_Request( $method, $route ) );
			$this->assertSame( 401, $anon->get_status(), "Anonymous {$method} {$route} must be 401." );
		}
		$this->assertSame( 401, rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/templates/post-type/post' ) )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/templates/post-type/post' ) )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		foreach ( $admin_routes as list( $method, $route ) ) {
			$editor = rest_do_request( new WP_REST_Request( $method, $route ) );
			$this->assertSame( 403, $editor->get_status(), "Editor {$method} {$route} must be 403." );
		}
	}

	public function test_template_crud_and_error_contracts_for_admins(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// Empty title returns 400 missing_title; missing ID returns 404 not_found.
		$missing_title = new WP_REST_Request( 'POST', '/pwsocimg/v1/templates' );
		$missing_title->set_body_params( array( 'title' => '' ) );
		$missing_title_res = rest_do_request( $missing_title );
		$this->assertSame( 400, $missing_title_res->get_status() );
		$this->assertSame( 'missing_title', $missing_title_res->as_error()->get_error_code() );

		$not_found = rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/templates/999999' ) );
		$this->assertSame( 404, $not_found->get_status() );
		$this->assertSame( 'not_found', $not_found->as_error()->get_error_code() );

		$create = new WP_REST_Request( 'POST', '/pwsocimg/v1/templates' );
		$create->set_body_params(
			array(
				'title'      => 'REST Template',
				'config'     => array(
					'backgroundColor' => '#222222',
					'layers'          => array(),
				),
				'post_types' => array( 'post' ),
			)
		);
		$response = rest_do_request( $create );
		$data     = $response->get_data();

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 'REST Template', $data['title'] );
		$this->assertSame( array( 'post' ), $data['post_types'] );

		$template_id = (int) $data['id'];

		$list = rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/templates' ) );
		$this->assertSame( 200, $list->get_status() );
		$this->assertContains( $template_id, wp_list_pluck( $list->get_data(), 'id' ) );

		$single = rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/templates/' . $template_id ) );
		$this->assertSame( 200, $single->get_status() );
		$this->assertSame( 'publish', $single->get_data()['status'] );

		$update = new WP_REST_Request( 'PATCH', '/pwsocimg/v1/templates/' . $template_id );
		$update->set_body_params(
			array(
				'title'      => 'REST Template Updated',
				'post_types' => array( 'page' ),
			)
		);
		$response = rest_do_request( $update );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'REST Template Updated', $data['title'] );
		$this->assertSame( array( 'page' ), $data['post_types'] );

		$delete = rest_do_request( new WP_REST_Request( 'DELETE', '/pwsocimg/v1/templates/' . $template_id ) );
		$this->assertSame( 200, $delete->get_status() );
		$this->assertTrue( $delete->get_data()['deleted'] ?? false );
		$this->assertNull( get_post( $template_id ) );
	}

	public function test_fonts_post_types_and_editor_post_type_templates_contracts(): void {
		$published_id = $this->template_service->create_template( 'Published Template', array(), array( 'post' ) );
		$draft_id     = $this->template_service->create_template( 'Draft Template', array(), array( 'post' ) );
		wp_update_post(
			array(
				'ID'          => $draft_id,
				'post_status' => 'draft',
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$by_type = rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/templates/post-type/post' ) );
		$this->assertSame( 200, $by_type->get_status() );
		$this->assertSame( array( $published_id ), wp_list_pluck( $by_type->get_data(), 'id' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$fonts_res = rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/fonts' ) );
		$this->assertSame( 200, $fonts_res->get_status() );
		$fonts = $fonts_res->get_data();
		$this->assertContains( 'Inter', wp_list_pluck( $fonts, 'family' ) );
		$this->assertArrayHasKey( 'variants', $fonts[0] );

		$types_res = rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/post-types' ) );
		$this->assertSame( 200, $types_res->get_status() );
		$type_names = wp_list_pluck( $types_res->get_data(), 'name' );
		$this->assertContains( 'post', $type_names );
		$this->assertContains( 'page', $type_names );
		$this->assertNotContains( 'attachment', $type_names );

		// pwsocimg_excluded_post_types filter removes custom slugs from REST /post-types.
		$exclude_page = static fn( array $excluded ): array => array_merge( $excluded, array( 'page' ) );
		add_filter( 'pwsocimg_excluded_post_types', $exclude_page );
		try {
			$filtered_names = wp_list_pluck( rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/post-types' ) )->get_data(), 'name' );
			$this->assertNotContains( 'page', $filtered_names );
		} finally {
			remove_filter( 'pwsocimg_excluded_post_types', $exclude_page );
		}
	}
}
