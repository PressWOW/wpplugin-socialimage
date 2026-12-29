<?php
/**
 * Regeneration, media isolation, and post-save REST integration tests.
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

	public function test_regenerate_and_image_info_routes_enforce_edit_post_and_manage_options(): void {
		$author_a = self::factory()->user->create( array( 'role' => 'author' ) );
		$author_b = self::factory()->user->create( array( 'role' => 'author' ) );
		$editor   = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id  = self::factory()->post->create(
			array(
				'post_author' => $author_b,
				'post_status' => 'publish',
			)
		);

		wp_set_current_user( $author_a );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate/' . $post_id ) )->get_status() );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/image-info/' . $post_id ) )->get_status() );

		wp_set_current_user( $editor );
		$batch = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' );
		$batch->set_body_params( array( 'post_types' => array( 'post' ) ) );
		$this->assertSame( 403, rest_do_request( $batch )->get_status() );
	}

	public function test_preview_regenerate_route_validates_thumbnail_template_post_type_and_saves_meta(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Preview REST Post',
			)
		);

		$response = rest_do_request( new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate/' . $post_id ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'no_thumbnail', $response->as_error()->get_error_code() );

		set_post_thumbnail( $post_id, $this->create_image_attachment( $post_id ) );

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
		$this->assertSame( 'REST Headline', get_post_meta( $post_id, '_pwsocimg_headline', true ) );

		$info = rest_do_request( new WP_REST_Request( 'GET', '/pwsocimg/v1/image-info/' . $post_id ) )->get_data();
		$this->assertTrue( $info['has_image'] );
		$this->assertSame( $data['attachment_id'], $info['attachment_id'] );
		$this->assertSame( $data['image_url'], $info['image_url'] );

		// Deactivated post type rejects per-post regeneration; active manual-only permits it.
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

	/**
	 * @return array<string, array{0: string, 1: array<string, mixed>}>
	 */
	public function malformed_rest_arg_cases(): array {
		return array(
			'non_array_post_types' => array( '/pwsocimg/v1/regenerate', array( 'post_types' => 'not-an-array' ) ),
			'negative_offset'      => array( '/pwsocimg/v1/regenerate', array( 'post_types' => array( 'post' ), 'offset' => -1 ) ),
			'non_int_template_id'  => array( '/pwsocimg/v1/regenerate/{post_id}', array( 'template_id' => 'not-an-int' ) ),
		);
	}

	/**
	 * @dataProvider malformed_rest_arg_cases
	 * @param array<string, mixed> $params Request params.
	 */
	public function test_rest_route_args_reject_malformed_parameters( string $route, array $params ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		if ( str_contains( $route, '{post_id}' ) ) {
			$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
			$route   = str_replace( '{post_id}', (string) $post_id, $route );
		}

		$request = new WP_REST_Request( 'POST', $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		$this->assertSame( 400, rest_do_request( $request )->get_status() );
	}

	public function test_batch_regeneration_reports_validation_skipped_generated_and_empty_termination(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertSame( 'missing_post_types', rest_do_request( new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' ) )->as_error()->get_error_code() );

		$invalid = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' );
		$invalid->set_body_params( array( 'post_types' => array( 'missing' ) ) );
		$this->assertSame( 'invalid_post_types', rest_do_request( $invalid )->as_error()->get_error_code() );

		$inactive = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' );
		$inactive->set_body_params( array( 'post_types' => array( 'page' ) ) );
		$this->assertSame( 'inactive_post_types', rest_do_request( $inactive )->as_error()->get_error_code() );

		$template_with_featured    = $this->template_service->create_template( 'Featured Required', $this->generation_config( true ), array( 'post' ) );
		$template_without_featured = $this->template_service->create_template( 'No Featured Required', $this->generation_config( false ), array( 'page' ) );

		update_option(
			Settings_Repository::OPTION,
			array(
				'active_post_types'  => array( 'post', 'page' ),
				'enabled_post_types' => array( 'post', 'page' ),
				'default_templates'  => array(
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

		$skipped_id   = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'No Featured' ) );
		$generated_id = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Has Featured' ) );
		$page_ids     = array();
		for ( $i = 1; $i <= 4; ++$i ) {
			$page_ids[] = self::factory()->post->create(
				array(
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_title'  => 'Page ' . $i,
				)
			);
		}
		set_post_thumbnail( $generated_id, $this->create_image_attachment( $generated_id ) );

		// 6 total posts across 2 batches (BATCH_SIZE = 5): batch 1 is incomplete, batch 2 finishes cleanly.
		$batch_one = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' );
		$batch_one->set_body_params(
			array(
				'post_types' => array( 'post', 'page' ),
				'offset'     => 0,
			)
		);
		$res_one  = rest_do_request( $batch_one );
		$data_one = $res_one->get_data();

		$this->assertSame( 200, $res_one->get_status() );
		$this->assertSame( 6, $data_one['total'] );
		$this->assertSame( 5, $data_one['processed'] );
		$this->assertFalse( $data_one['done'] );
		$this->assertCount( 5, $data_one['results'] );

		$batch_two = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' );
		$batch_two->set_body_params(
			array(
				'post_types' => array( 'post', 'page' ),
				'offset'     => $data_one['processed'],
			)
		);
		$res_two  = rest_do_request( $batch_two );
		$data_two = $res_two->get_data();

		$this->assertSame( 200, $res_two->get_status() );
		$this->assertSame( 6, $data_two['total'] );
		$this->assertSame( 6, $data_two['processed'] );
		$this->assertTrue( $data_two['done'] );
		$this->assertCount( 1, $data_two['results'] );

		$all_results = array_merge( $data_one['results'], $data_two['results'] );
		$by_id       = array_column( $all_results, null, 'id' );
		$this->assertCount( 6, $by_id );
		$this->assertSame( 'skipped', $by_id[ $skipped_id ]['status'] );
		$this->assertNotSame( '', $by_id[ $skipped_id ]['reason'] );
		$this->assertSame( 'generated', $by_id[ $generated_id ]['status'] );
		foreach ( $page_ids as $pid ) {
			$this->assertSame( 'generated', $by_id[ $pid ]['status'] );
		}

		// High offset returning zero posts terminates cleanly.
		$empty_batch = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate' );
		$empty_batch->set_param( 'post_types', array( 'post' ) );
		$empty_batch->set_param( 'offset', 50 );
		$empty_res = rest_do_request( $empty_batch );
		$this->assertSame( 200, $empty_res->get_status() );
		$this->assertTrue( $empty_res->get_data()['done'] );
		$this->assertSame( 50, $empty_res->get_data()['processed'] );
	}

	public function test_rest_media_isolation_exception_redaction_and_readonly_meta_stripping(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$post_id      = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Save Compat Post' ) );
		$regular_id   = $this->create_image_attachment( $post_id );
		$generated_id = $this->create_image_attachment( $post_id );
		update_post_meta( $generated_id, '_pwsocimg_generated', 1 );

		$media_req = new WP_REST_Request( 'GET', '/wp/v2/media' );
		$media_req->set_param( 'per_page', 50 );
		$media_ids = wp_list_pluck( rest_do_request( $media_req )->get_data(), 'id' );
		$this->assertContains( $regular_id, $media_ids );
		$this->assertNotContains( $generated_id, $media_ids );

		// Exception details are redacted on REST errors.
		$template_id = $this->template_service->create_template( 'Save Compat Template', $this->generation_config( true ), array( 'post' ) );
		set_post_thumbnail( $post_id, $regular_id );

		$thrower = static function (): void {
			throw new \RuntimeException( 'Sensitive secret diagnostic detail' );
		};
		add_action( 'pwsocimg_image_generated', $thrower );
		try {
			$err_req = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate/' . $post_id );
			$err_req->set_body_params( array( 'template_id' => $template_id ) );
			$err_res = rest_do_request( $err_req );
		} finally {
			remove_action( 'pwsocimg_image_generated', $thrower );
		}
		$this->assertSame( 500, $err_res->get_status() );
		$this->assertSame( 'regenerate_failed', $err_res->get_data()['code'] );
		$this->assertStringNotContainsString( 'Sensitive secret diagnostic detail', $err_res->get_data()['message'] );
		$this->assertStringNotContainsString( '.php:', $err_res->get_data()['message'] );

		// Post REST saves strip readonly _pwsocimg_generated_id without failing or allowing tampering.
		$regen_req = new WP_REST_Request( 'POST', '/pwsocimg/v1/regenerate/' . $post_id );
		$regen_req->set_param( 'template_id', $template_id );
		$regen_res = rest_do_request( $regen_req );
		$this->assertSame( 200, $regen_res->get_status() );
		$this->assertGreaterThan( 0, (int) $regen_res->get_data()['attachment_id'] );

		$save_req = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$save_req->set_param(
			'meta',
			array(
				'_pwsocimg_template_id'  => $template_id,
				'_pwsocimg_headline'     => 'Updated headline',
				'_pwsocimg_generated_id' => 0,
			)
		);
		$save_res  = rest_do_request( $save_req );
		$save_data = $save_res->get_data();
		$this->assertSame( 200, $save_res->get_status() );
		$this->assertSame( $template_id, (int) $save_data['meta']['_pwsocimg_template_id'] );
		$this->assertSame( 'Updated headline', $save_data['meta']['_pwsocimg_headline'] );

		$persisted_id = (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true );
		$this->assertGreaterThan( 0, $persisted_id );
		$this->assertSame( $persisted_id, (int) $save_data['meta']['_pwsocimg_generated_id'] );

		$tamper_req = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$tamper_req->set_param( 'meta', array( '_pwsocimg_generated_id' => 999999 ) );
		$this->assertSame( 200, rest_do_request( $tamper_req )->get_status() );
		$this->assertSame( $persisted_id, (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true ) );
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
