<?php
/**
 * Template REST integration tests.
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

	public function test_template_management_routes_require_manage_options(): void {
		$response = rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/templates' ) );
		$this->assertContains( $response->get_status(), array( 401, 403 ), '', false );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/templates' ) );
		$this->assertSame( 403, $response->get_status() );
	}

	public function test_template_crud_round_trips_through_rest_for_admins(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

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
		$update      = new WP_REST_Request( 'PUT', '/pwsocimg/v1/templates/' . $template_id );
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

		$response = rest_do_request( new WP_REST_Request( 'DELETE', '/pwsocimg/v1/templates/' . $template_id ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( get_post( $template_id ) );
	}

	public function test_post_type_template_route_is_editor_accessible_and_published_only(): void {
		$published_id = $this->template_service->create_template( 'Published Template', array(), array( 'post' ) );
		$draft_id     = $this->template_service->create_template( 'Draft Template', array(), array( 'post' ) );

		wp_update_post(
			array(
				'ID'          => $draft_id,
				'post_status' => 'draft',
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/templates/post-type/post' ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $published_id ), wp_list_pluck( $data, 'id' ) );
	}
}
