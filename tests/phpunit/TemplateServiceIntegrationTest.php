<?php
/**
 * Template service integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\PostTypes\Template_Post_Type;
use PressWOW\SocialImage\Services\Editor_Integration_Service;
use PressWOW\SocialImage\Services\Template_Service;

final class TemplateServiceIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	private Template_Service $template_service;

	public function set_up(): void {
		parent::set_up();

		$this->template_service = new Template_Service( new Settings_Repository() );
	}

	public function test_template_post_type_is_registered_for_rest_backed_storage(): void {
		$post_type = get_post_type_object( Template_Post_Type::POST_TYPE );

		$this->assertInstanceOf( WP_Post_Type::class, $post_type );
		$this->assertFalse( $post_type->public );
		$this->assertFalse( $post_type->show_ui );
		$this->assertFalse( $post_type->show_in_rest );
	}

	public function test_create_update_and_fetch_template_round_trips_configuration(): void {
		$template_id = $this->template_service->create_template(
			'Homepage Card',
			array(
				'backgroundColor' => '#123456',
				'layers'          => array(
					array(
						'id'       => 'headline',
						'type'     => 'text',
						'textType' => 'image_headline',
					),
				),
			),
			array( 'post', 'page' )
		);

		$this->assertGreaterThan( 0, $template_id );

		$template = $this->template_service->get_template( $template_id );

		$this->assertIsArray( $template );
		$this->assertSame( 'Homepage Card', $template['title'] );
		$this->assertSame( '#123456', $template['config']['backgroundColor'] );
		$this->assertSame( array( 'post', 'page' ), $template['post_types'] );

		$this->assertTrue(
			$this->template_service->update_template(
				$template_id,
				array(
					'title'      => 'Updated Template',
					'config'     => array(
						'backgroundColor' => '#abcdef',
						'layers'          => array(),
					),
					'post_types' => array( 'post' ),
				)
			)
		);

		$updated = $this->template_service->get_template( $template_id );

		$this->assertIsArray( $updated );
		$this->assertSame( 'Updated Template', $updated['title'] );
		$this->assertSame( '#abcdef', $updated['config']['backgroundColor'] );
		$this->assertSame( array( 'post' ), $updated['post_types'] );
	}

	public function test_published_template_queries_exclude_drafts_for_editor_options(): void {
		$published_id = $this->template_service->create_template( 'Published Template', array(), array( 'post' ) );
		$draft_id     = $this->template_service->create_template( 'Draft Template', array(), array( 'post' ) );

		wp_update_post(
			array(
				'ID'          => $draft_id,
				'post_status' => 'draft',
			)
		);

		$all_for_post       = $this->template_service->get_templates_for_post_type( 'post' );
		$published_for_post = $this->template_service->get_published_templates_for_post_type( 'post' );

		$this->assertContains( $published_id, wp_list_pluck( $all_for_post, 'id' ) );
		$this->assertContains( $draft_id, wp_list_pluck( $all_for_post, 'id' ) );
		$this->assertSame( array( $published_id ), wp_list_pluck( $published_for_post, 'id' ) );

		$editor_integration = new Editor_Integration_Service( $this->template_service );
		$options            = $editor_integration->get_bulk_template_options( 'post' );

		$this->assertSame( 0, $options[0]['id'] );
		$this->assertContains( $published_id, wp_list_pluck( $options, 'id' ) );
		$this->assertNotContains( $draft_id, wp_list_pluck( $options, 'id' ) );
	}

	public function test_post_template_resolution_uses_published_override_or_post_type_default(): void {
		$default_id = $this->template_service->create_template( 'Default Template', array(), array( 'post' ) );
		$override_id = $this->template_service->create_template( 'Override Template', array(), array( 'post' ) );
		$draft_id    = $this->template_service->create_template( 'Draft Override', array(), array( 'post' ) );
		$post_id     = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		wp_update_post(
			array(
				'ID'          => $draft_id,
				'post_status' => 'draft',
			)
		);
		update_option(
			Settings_Repository::OPTION,
			array(
				'default_templates' => array(
					array(
						'post_type' => 'post',
						'template'  => $default_id,
					),
				),
			)
		);

		update_post_meta( $post_id, '_pwsocimg_template_id', $draft_id );
		$this->assertSame( $default_id, $this->template_service->get_template_for_post( $post_id, 'post' ) );

		update_post_meta( $post_id, '_pwsocimg_template_id', $override_id );
		$this->assertSame( $override_id, $this->template_service->get_template_for_post( $post_id, 'post' ) );
	}
}
