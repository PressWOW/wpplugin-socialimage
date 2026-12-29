<?php
/**
 * Social Image settings repository integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Services\Template_Service;

final class SettingsRepositoryIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	public function tear_down(): void {
		delete_option( Settings_Repository::OPTION );
		parent::tear_down();
	}

	public function test_defaults_typed_reads_version_invalidation_and_unknown_keys(): void {
		$repository = new Settings_Repository();
		$repository->register_hooks();

		self::assertSame( 90, $repository->jpeg_quality() );
		self::assertSame( 'summary_large_image', $repository->twitter_card() );
		self::assertSame( array( 'post' ), $repository->active_post_types() );
		self::assertSame( array( 'post' ), $repository->enabled_post_types() );
		self::assertTrue( $repository->is_post_type_active( 'post' ) );
		self::assertFalse( $repository->is_post_type_active( 'page' ) );
		self::assertTrue( $repository->is_auto_generate_enabled( 'post' ) );

		$v1 = $repository->version();
		update_option( Settings_Repository::OPTION, array( 'jpeg_quality' => '35', 'future' => 'keep' ) );

		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Settings_Repository::OPTION ) );
		self::assertContains( $autoload, array( 'off', 'auto-off', 'no' ) );
		self::assertGreaterThan( $v1, $repository->version() );
		self::assertSame( 35, $repository->jpeg_quality() );
		self::assertSame( 'summary_large_image', $repository->twitter_card() );

		$sanitized = $repository->sanitize( array( 'jpeg_quality' => 200, 'twitter_card' => 'summary' ) );
		self::assertSame( 100, $sanitized['jpeg_quality'] );
		self::assertSame( 'summary', $sanitized['twitter_card'] );
		self::assertSame( 'keep', $sanitized['future'] );
	}

	public function test_explicit_empty_active_post_types_and_auto_generation_intersection(): void {
		update_option(
			Settings_Repository::OPTION,
			array(
				'active_post_types'  => array(),
				'enabled_post_types' => array( 'post' ),
			),
			false
		);

		$repository = new Settings_Repository();

		self::assertSame( array(), $repository->active_post_types() );
		self::assertSame( array(), $repository->enabled_post_types() );
		self::assertFalse( $repository->is_post_type_active( 'post' ) );
		self::assertFalse( $repository->is_auto_generate_enabled( 'post' ) );

		$sanitized = $repository->sanitize(
			array(
				'active_post_types'  => array( 'page' ),
				'enabled_post_types' => array( 'post', 'page' ),
			)
		);
		self::assertSame( array( 'page' ), $sanitized['active_post_types'] );
		self::assertSame( array( 'page' ), $sanitized['enabled_post_types'] );

		$unchecked_all = $repository->sanitize( array() );
		self::assertSame( array(), $unchecked_all['active_post_types'] );
		self::assertSame( array(), $unchecked_all['enabled_post_types'] );
	}

	public function test_sanitize_clamps_values_and_strips_invalid_post_types_templates_and_fonts(): void {
		$repository       = new Settings_Repository();
		$template_service = new Template_Service( $repository );
		$template_id      = $template_service->create_template( 'Default Template', array(), array( 'post' ) );

		$low = $repository->sanitize( array( 'jpeg_quality' => 1 ) );
		self::assertSame( 10, $low['jpeg_quality'] );

		$sanitized = $repository->sanitize(
			array(
				'jpeg_quality'       => 250,
				'twitter_card'       => 'invalid-card',
				'active_post_types'  => array( 'post', 'attachment', 'missing_pt', 'post' ),
				'enabled_post_types' => array( 'post', 'page', 'attachment', 'missing_pt', 'post' ),
				'default_templates'  => array(
					'post'       => $template_id,
					'attachment' => $template_id,
					'page'       => 999999,
				),
				'custom_fonts'       => array(
					'not-a-row',
					array(
						'family_name' => ' Editorial <Sans> ',
						'variants'    => array(
							array(
								'weight' => '950',
								'style'  => 'oblique',
								'file'   => 'https://example.com/fonts/editorial.ttf?ver=1',
							),
							array(
								'weight' => '700',
								'style'  => 'italic',
								'file'   => '',
							),
							array(
								'weight' => '400',
								'style'  => 'normal',
								'file'   => 'javascript:alert(1)',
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

		self::assertSame( 100, $sanitized['jpeg_quality'] );
		self::assertSame( 'summary_large_image', $sanitized['twitter_card'] );
		self::assertSame( array( 'post' ), $sanitized['active_post_types'] );
		self::assertSame( array( 'post' ), $sanitized['enabled_post_types'] );
		self::assertSame(
			array(
				array(
					'post_type' => 'post',
					'template'  => $template_id,
				),
			),
			$sanitized['default_templates']
		);
		self::assertCount( 1, $sanitized['custom_fonts'] );
		self::assertSame( 'Editorial', $sanitized['custom_fonts'][0]['family_name'] );
		self::assertCount( 1, $sanitized['custom_fonts'][0]['variants'] );
		self::assertSame( '400', $sanitized['custom_fonts'][0]['variants'][0]['weight'] );
		self::assertSame( 'normal', $sanitized['custom_fonts'][0]['variants'][0]['style'] );
	}
}
