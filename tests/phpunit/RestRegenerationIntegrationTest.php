<?php
/**
 * Regeneration REST integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Services\Template_Service;

final class RestRegenerationIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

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

	public function test_preview_regenerate_route_validates_post_thumbnail_template_and_saves_editor_meta(): void {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );

		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Preview REST Post',
			)
		);

		$response = rest_do_request( new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate/' . $post_id ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'no_thumbnail', $response->as_error()->get_error_code() );

		$thumbnail_id = $this->create_image_attachment( $post_id );
		set_post_thumbnail( $post_id, $thumbnail_id );

		$response = rest_do_request( new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate/' . $post_id ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'no_template', $response->as_error()->get_error_code() );

		$template_id = $this->template_service->create_template( 'Preview Template', $this->generation_config( true ), array( 'post' ) );

		$request = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate/' . $post_id );
		$request->set_body_params(
			array(
				'template_id' => $template_id,
				'headline'    => '<b>REST Headline</b>',
			)
		);

		$response = rest_do_request( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $data['success'] );
		$this->assertGreaterThan( 0, $data['attachment_id'] );
		$this->assertStringContainsString( 'REST Headline', get_post_meta( $post_id, '_pwsocimg_headline', true ) );

		$info = rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/image-info/' . $post_id ) )->get_data();

		$this->assertTrue( $info['has_image'] );
		$this->assertSame( $data['attachment_id'], $info['attachment_id'] );
		$this->assertSame( $data['image_url'], $info['image_url'] );

		// Deactivated post type rejects per-post regeneration.
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'REST Inactive Page',
			)
		);
		set_post_thumbnail( $page_id, $this->create_image_attachment( $page_id ) );
		$page_template_id = $this->template_service->create_template( 'Page Preview Template', $this->generation_config( true ), array( 'page' ) );

		$inactive_request = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate/' . $page_id );
		$inactive_request->set_body_params( array( 'template_id' => $page_template_id ) );
		$inactive_response = rest_do_request( $inactive_request );
		$this->assertSame( 400, $inactive_response->get_status() );
		$this->assertSame( 'post_type_inactive', $inactive_response->as_error()->get_error_code() );

		// Active manual-only post type permits manual REST regeneration.
		update_option(
			Settings_Repository::OPTION,
			array(
				'active_post_types'  => array( 'post', 'page' ),
				'enabled_post_types' => array( 'post' ),
			)
		);
		$manual_request = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate/' . $page_id );
		$manual_request->set_body_params( array( 'template_id' => $page_template_id ) );
		$manual_response = rest_do_request( $manual_request );
		$this->assertSame( 200, $manual_response->get_status() );
		$this->assertTrue( $manual_response->get_data()['success'] );
	}

	public function test_batch_regeneration_reports_skipped_error_and_generated_entries(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$response = rest_do_request( new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'missing_post_types', $response->as_error()->get_error_code() );

		$request = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' );
		$request->set_body_params( array( 'post_types' => array( 'missing' ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'invalid_post_types', $response->as_error()->get_error_code() );

		$inactive_batch_request = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' );
		$inactive_batch_request->set_body_params( array( 'post_types' => array( 'page' ) ) );
		$inactive_batch_response = rest_do_request( $inactive_batch_request );
		$this->assertSame( 400, $inactive_batch_response->get_status() );
		$this->assertSame( 'inactive_post_types', $inactive_batch_response->as_error()->get_error_code() );

		$template_with_featured = $this->template_service->create_template( 'Featured Required', $this->generation_config( true ), array( 'post' ) );
		$template_without_featured = $this->template_service->create_template( 'No Featured Required', $this->generation_config( false ), array( 'page' ) );

		update_option(
			Settings_Repository::OPTION,
			array(
				'default_templates' => array(
					array(
						'post_type' => 'post',
						'template'  => $template_with_featured,
					),
					array(
						'post_type' => 'page',
						'template'  => $template_without_featured,
					),
				),
			)
		);

		$skipped_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'No Featured Image',
			)
		);
		$generated_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Has Featured Image',
			)
		);
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Page Without Featured Requirement',
			)
		);
		set_post_thumbnail( $generated_id, $this->create_image_attachment( $generated_id ) );

		$request = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' );
		$request->set_body_params(
			array(
				'post_types' => array( 'post', 'page' ),
				'offset'     => 0,
			)
		);

		$response = rest_do_request( $request );
		$data     = $response->get_data();
		$by_id    = array_column( $data['results'], null, 'id' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 3, $data['total'] );
		$this->assertTrue( $data['done'] );
		$this->assertSame( 'skipped', $by_id[ $skipped_id ]['status'] );
		$this->assertSame( 'No featured image', $by_id[ $skipped_id ]['reason'] );
		$this->assertSame( 'generated', $by_id[ $generated_id ]['status'] );
		$this->assertSame( 'generated', $by_id[ $page_id ]['status'] );
	}

	public function test_rest_media_collection_hides_generated_social_images(): void {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );

		$post_id      = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$regular_id   = $this->create_image_attachment( $post_id );
		$generated_id = $this->create_image_attachment( $post_id );
		update_post_meta( $generated_id, '_pwsocimg_generated', 1 );

		$request = new WP_REST_Request( 'GET', '/wp/v2/media' );
		$request->set_param( 'per_page', 50 );
		$response = rest_do_request( $request );
		$ids      = wp_list_pluck( $response->get_data(), 'id' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertContains( $regular_id, $ids );
		$this->assertNotContains( $generated_id, $ids );
	}

	public function test_rest_exception_handler_hides_internal_details_when_wp_debug_is_false(): void {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );

		$template_id = $this->template_service->create_template( 'Throw Template', $this->generation_config( true ), array( 'post' ) );
		$post_id     = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		set_post_thumbnail( $post_id, $this->create_image_attachment( $post_id ) );

		$thrower = static function (): void {
			throw new \RuntimeException( 'Sensitive secret diagnostic detail' );
		};
		add_action( 'pwsocimg_image_generated', $thrower );

		try {
			$request = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate/' . $post_id );
			$request->set_body_params( array( 'template_id' => $template_id ) );
			$response = rest_do_request( $request );
		} finally {
			remove_action( 'pwsocimg_image_generated', $thrower );
		}

		$this->assertSame( 500, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'regenerate_failed', $data['code'] );
		$this->assertStringNotContainsString( 'Sensitive secret diagnostic detail', $data['message'] );
		$this->assertStringNotContainsString( '.php:', $data['message'] );
	}

	public function test_rest_post_save_ignores_readonly_generated_id_and_preserves_backend_value(): void {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );

		$template_id = $this->template_service->create_template( 'Save Compat Template', $this->generation_config( true ), array( 'post' ) );
		$post_id     = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Save Compat Post',
			)
		);
		set_post_thumbnail( $post_id, $this->create_image_attachment( $post_id ) );

		$regen_request = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate/' . $post_id );
		$regen_request->set_param( 'template_id', $template_id );
		$regen_response = rest_do_request( $regen_request );
		$regen_data     = $regen_response->get_data();

		$this->assertSame( 200, $regen_response->get_status() );
		$generated_id = (int) $regen_data['attachment_id'];
		$this->assertGreaterThan( 0, $generated_id );

		$save_request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$save_request->set_param(
			'meta',
			array(
				'_pwsocimg_template_id'  => $template_id,
				'_pwsocimg_headline'     => 'Updated headline',
				'_pwsocimg_generated_id' => 0,
			)
		);
		$save_response = rest_do_request( $save_request );
		$save_data     = $save_response->get_data();

		$this->assertSame( 200, $save_response->get_status() );
		$this->assertSame( $template_id, (int) $save_data['meta']['_pwsocimg_template_id'] );
		$this->assertSame( 'Updated headline', $save_data['meta']['_pwsocimg_headline'] );

		$post_save_generated_id = (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true );
		$this->assertGreaterThan( 0, $post_save_generated_id );
		$this->assertSame( $post_save_generated_id, (int) $save_data['meta']['_pwsocimg_generated_id'] );

		$tamper_request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$tamper_request->set_param(
			'meta',
			array(
				'_pwsocimg_generated_id' => 999999,
			)
		);
		$tamper_response = rest_do_request( $tamper_request );

		$this->assertSame( 200, $tamper_response->get_status() );
		$this->assertSame( $post_save_generated_id, (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true ) );
	}

	private function create_image_attachment( int $post_id ): int {
		$attachment_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post_id );

		$this->assertGreaterThan( 0, $attachment_id );

		return $attachment_id;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function generation_config( bool $include_featured ): array {
		$layers = array(
			array(
				'type'      => 'shape',
				'visible'   => true,
				'shapeType' => 'rectangle',
				'x'         => 0,
				'y'         => 0,
				'width'     => 1200,
				'height'    => 630,
				'fillColor' => '#334455',
				'opacity'   => 1,
			),
			array(
				'type'       => 'text',
				'visible'    => true,
				'textType'   => 'image_headline',
				'x'          => 80,
				'y'          => 80,
				'width'      => 700,
				'height'     => 120,
				'fontSize'   => 42,
				'fontFamily' => 'Inter',
				'color'      => '#ffffff',
			),
		);

		if ( $include_featured ) {
			array_unshift(
				$layers,
				array(
					'type'    => 'featured_image',
					'visible' => true,
					'x'       => 0,
					'y'       => 0,
					'width'   => 1200,
					'height'  => 630,
					'fit'     => 'cover',
				)
			);
		}

		return array(
			'backgroundColor' => '#000000',
			'layers'          => $layers,
		);
	}
}
