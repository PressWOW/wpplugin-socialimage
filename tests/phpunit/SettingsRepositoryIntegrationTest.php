<?php
/**
 * Social Image settings repository integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Options\Settings_Repository;

final class SettingsRepositoryIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	public function tear_down(): void {
		delete_option( Settings_Repository::OPTION );
		delete_option( 'options_jpeg_quality' );
		delete_option( 'options_twitter_card' );
		delete_option( 'options_enabled_post_types' );
		delete_option( 'options_default_templates' );
		delete_option( 'options_default_templates_0_post_type' );
		delete_option( 'options_default_templates_0_template' );
		parent::tear_down();
	}

	public function test_defaults_typed_reads_sanitization_and_unknown_keys(): void {
		$fresh = new Settings_Repository();
		self::assertSame( array( 'post' ), $fresh->active_post_types() );
		self::assertSame( array( 'post' ), $fresh->enabled_post_types() );
		self::assertTrue( $fresh->is_post_type_active( 'post' ) );
		self::assertFalse( $fresh->is_post_type_active( 'page' ) );
		self::assertTrue( $fresh->is_auto_generate_enabled( 'post' ) );

		add_option( Settings_Repository::OPTION, array( 'jpeg_quality' => '35', 'future' => 'keep' ), '', false );
		$repository = new Settings_Repository();

		self::assertSame( 35, $repository->jpeg_quality() );
		self::assertSame( 'summary_large_image', $repository->twitter_card() );
		self::assertSame( array( 'post' ), $repository->active_post_types() );
		$sanitized = $repository->sanitize( array( 'jpeg_quality' => 200, 'twitter_card' => 'summary' ) );
		self::assertSame( 100, $sanitized['jpeg_quality'] );
		self::assertSame( 'summary', $sanitized['twitter_card'] );
		self::assertSame( 'keep', $sanitized['future'] );
	}

	public function test_pre_410_hydration_derives_active_post_types_and_preserves_explicit_empty(): void {
		update_option(
			Settings_Repository::OPTION,
			array(
				'enabled_post_types' => array( 'post' ),
				'default_templates'  => array(
					array(
						'post_type' => 'page',
						'template'  => 42,
					),
					array(
						'post_type' => 'attachment',
						'template'  => 0,
					),
				),
			),
			false
		);

		$repository = new Settings_Repository();

		self::assertSame( array( 'post', 'page' ), $repository->active_post_types() );
		self::assertSame( array( 'post' ), $repository->enabled_post_types() );
		self::assertTrue( $repository->is_post_type_active( 'post' ) );
		self::assertTrue( $repository->is_post_type_active( 'page' ) );
		self::assertTrue( $repository->is_auto_generate_enabled( 'post' ) );
		self::assertFalse( $repository->is_auto_generate_enabled( 'page' ) );

		update_option(
			Settings_Repository::OPTION,
			array(
				'active_post_types'  => array(),
				'enabled_post_types' => array( 'post' ),
			),
			false
		);

		self::assertSame( array(), $repository->active_post_types() );
		self::assertSame( array(), $repository->enabled_post_types() );
		self::assertFalse( $repository->is_post_type_active( 'post' ) );
		self::assertFalse( $repository->is_auto_generate_enabled( 'post' ) );
	}

	public function test_sanitize_intersects_auto_generation_with_active_post_types_and_strips_form_marker(): void {
		$repository = new Settings_Repository();

		$sanitized = $repository->sanitize(
			array(
				'_post_types_form'   => '1',
				'active_post_types'  => array( 'page' ),
				'enabled_post_types' => array( 'post', 'page' ),
			)
		);

		self::assertArrayNotHasKey( '_post_types_form', $sanitized );
		self::assertSame( array( 'page' ), $sanitized['active_post_types'] );
		self::assertSame( array( 'page' ), $sanitized['enabled_post_types'] );

		$unchecked_all = $repository->sanitize(
			array(
				'_post_types_form' => '1',
			)
		);

		self::assertArrayNotHasKey( '_post_types_form', $unchecked_all );
		self::assertSame( array(), $unchecked_all['active_post_types'] );
		self::assertSame( array(), $unchecked_all['enabled_post_types'] );
	}

	public function test_legacy_scalar_reads_are_batched(): void {
		global $wpdb;
		add_option( 'options_jpeg_quality', '55', '', false );
		add_option( 'options_twitter_card', 'summary', '', false );
		wp_cache_flush();
		$before = $wpdb->num_queries;
		$legacy = ( new Settings_Repository() )->legacy_settings();

		self::assertSame( '55', $legacy['jpeg_quality'] );
		self::assertSame( 'summary', $legacy['twitter_card'] );
		self::assertLessThanOrEqual( 2, $wpdb->num_queries - $before );
	}

	public function test_legacy_migration_is_reversible_and_non_autoloaded(): void {
		global $wpdb;
		$template_id = self::factory()->post->create(
			array(
				'post_type'   => 'pwsocimg_template',
				'post_status' => 'publish',
			)
		);
		add_option( 'options_jpeg_quality', '55', '', false );
		add_option( 'options_enabled_post_types', array( 'post' ), '', false );
		add_option( 'options_default_templates', 1, '', false );
		add_option( 'options_default_templates_0_post_type', 'page', '', false );
		add_option( 'options_default_templates_0_template', $template_id, '', false );
		$repository = new Settings_Repository();

		self::assertTrue( $repository->migrate_legacy() );
		self::assertSame( 55, $repository->jpeg_quality() );
		self::assertSame( array( 'post', 'page' ), $repository->active_post_types() );
		self::assertSame( array( 'post' ), $repository->enabled_post_types() );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Settings_Repository::OPTION ) );
		self::assertSame( 'off', $autoload );
		self::assertFalse( $repository->migrate_legacy() );
	}

	public function test_legacy_migration_on_fresh_site_preserves_defaults(): void {
		$repository = new Settings_Repository();

		self::assertTrue( $repository->migrate_legacy() );
		self::assertSame( 90, $repository->jpeg_quality() );
		self::assertSame( 'summary_large_image', $repository->twitter_card() );
		self::assertSame( array( 'post' ), $repository->active_post_types() );
		self::assertSame( array( 'post' ), $repository->enabled_post_types() );

		delete_option( Settings_Repository::OPTION );
		add_option( 'options_jpeg_quality', '65', '', false );

		$partial = new Settings_Repository();
		self::assertTrue( $partial->migrate_legacy() );
		self::assertSame( 65, $partial->jpeg_quality() );
		self::assertSame( array( 'post' ), $partial->active_post_types() );
		self::assertSame( array( 'post' ), $partial->enabled_post_types() );
	}
}
