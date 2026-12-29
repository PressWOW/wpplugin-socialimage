<?php
/**
 * WordPress 7.2 Abilities API integration tests for PressWOW Social Image.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Plugin;
use PressWOW\SocialImage\Services\Template_Service;

final class AbilitiesIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	private int $editor_id     = 0;
	private int $author_id     = 0;
	private int $other_user_id = 0;
	private int $subscriber_id = 0;
	private Template_Service $template_service;

	public function set_up(): void {
		parent::set_up();

		$this->template_service = new Template_Service( new Settings_Repository() );
		$this->editor_id        = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->author_id        = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->other_user_id    = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->subscriber_id    = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		Plugin::instance()->init();
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	public function test_socialimage_abilities_are_registered_as_public_rest_abilities(): void {
		$this->assertTrue( wp_has_ability_category( 'presswow-socialimage' ) );

		$list_ability       = wp_get_ability( 'presswow-socialimage/list-templates' );
		$regenerate_ability = wp_get_ability( 'presswow-socialimage/regenerate-image' );

		$this->assertNotNull( $list_ability );
		$this->assertNotNull( $regenerate_ability );

		$list_meta       = $list_ability->get_meta();
		$regenerate_meta = $regenerate_ability->get_meta();

		$this->assertTrue( $list_meta['public'] ?? false );
		$this->assertTrue( $list_meta['show_in_rest'] ?? false );
		$this->assertTrue( $list_meta['annotations']['readonly'] ?? false );
		$this->assertTrue( $list_meta['annotations']['idempotent'] ?? false );
		$this->assertTrue( $regenerate_meta['public'] ?? false );
		$this->assertTrue( $regenerate_meta['show_in_rest'] ?? false );
		$this->assertTrue( $regenerate_meta['annotations']['idempotent'] ?? false );
	}

	public function test_list_templates_ability_filters_by_post_type_and_enforces_capability(): void {
		$post_tpl = $this->template_service->create_template(
			'Post Ability Template',
			array(
				'backgroundColor' => '#112233',
				'layers'          => array( array( 'type' => 'text' ) ),
			),
			array( 'post' )
		);
		$this->template_service->create_template(
			'Page Ability Template',
			array(
				'backgroundColor' => '#445566',
				'layers'          => array(),
			),
			array( 'page' )
		);

		$ability = wp_get_ability( 'presswow-socialimage/list-templates' );
		$this->assertNotNull( $ability );

		wp_set_current_user( $this->subscriber_id );
		$this->assertWPError( $ability->execute( array() ) );

		wp_set_current_user( $this->editor_id );
		$this->assertWPError( $ability->execute( array( 'unexpected_prop' => true ) ) );

		$all_result = $ability->execute( array() );
		$this->assertIsArray( $all_result );
		$this->assertCount( 2, $all_result['templates'] );

		$post_result = $ability->execute( array( 'post_type' => 'post' ) );
		$this->assertIsArray( $post_result );
		$this->assertCount( 1, $post_result['templates'] );
		$this->assertSame( $post_tpl, $post_result['templates'][0]['id'] );
		$this->assertSame( 1, $post_result['templates'][0]['layer_count'] );
	}

	public function test_regenerate_image_ability_enforces_edit_post_and_generates_attachment(): void {
		$template_id = $this->template_service->create_template(
			'Regen Ability Template',
			array(
				'backgroundColor' => '#224466',
				'layers'          => array(
					array(
						'type'     => 'text',
						'visible'  => true,
						'textType' => 'image_headline',
						'x'        => 40,
						'y'        => 40,
						'width'    => 600,
						'height'   => 120,
						'fontSize' => 42,
						'color'    => '#ffffff',
					),
				),
			),
			array( 'post' )
		);

		$post_id = self::factory()->post->create(
			array(
				'post_author' => $this->other_user_id,
				'post_status' => 'publish',
				'post_title'  => 'Ability Social Post',
			)
		);
		$thumbnail_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post_id );
		set_post_thumbnail( $post_id, $thumbnail_id );

		$ability = wp_get_ability( 'presswow-socialimage/regenerate-image' );
		$this->assertNotNull( $ability );

		wp_set_current_user( $this->subscriber_id );
		$this->assertWPError( $ability->execute( array( 'post_id' => $post_id ) ) );

		wp_set_current_user( $this->author_id );
		$this->assertWPError( $ability->execute( array( 'post_id' => $post_id ) ) );

		wp_set_current_user( $this->other_user_id );
		$this->assertWPError( $ability->execute( array( 'post_id' => 0 ) ) );
		$result = $ability->execute(
			array(
				'post_id'     => $post_id,
				'template_id' => $template_id,
				'headline'    => 'Ability Generated Headline',
			)
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( $post_id, $result['post_id'] );
		$this->assertSame( $template_id, $result['template_id'] );
		$this->assertGreaterThan( 0, $result['attachment_id'] );
		$this->assertNotSame( '', $result['image_url'] );
		$this->assertSame( $result['attachment_id'], (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true ) );
	}
}
