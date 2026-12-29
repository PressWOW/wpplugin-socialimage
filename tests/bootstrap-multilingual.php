<?php
/**
 * PHPUnit bootstrap for PressWOW Multi-Language provider behavior tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );

$wp_phpunit_dir = getenv( 'WP_TESTS_DIR' ) ?: getenv( 'WP_PHPUNIT_DIR' ) ?: '';
if ( '' === $wp_phpunit_dir || ! file_exists( $wp_phpunit_dir . '/includes/functions.php' ) ) {
	if ( ! defined( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
		define( 'WP_TESTS_CONFIG_FILE_PATH', dirname( __DIR__ ) . '/tests/wp-config.php' );
	}
	$wp_phpunit_dir = dirname( __DIR__ ) . '/vendor/wp-phpunit/wp-phpunit';
}

require_once $wp_phpunit_dir . '/includes/functions.php';

$pwsocimg_provider = (string) getenv( 'PRESSWOW_MULTILINGUAL_PROVIDER' );
if ( 'presswow-multilanguage' !== $pwsocimg_provider ) {
	throw new RuntimeException( 'PRESSWOW_MULTILINGUAL_PROVIDER must be presswow-multilanguage.' );
}

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		update_option(
			'pwmlang_settings',
			array(
				'languages'        => array(
					'en' => array(
						'code'        => 'en',
						'locale'      => 'en_US',
						'name'        => 'English',
						'native_name' => 'English',
						'direction'   => 'ltr',
						'position'    => 0,
						'active'      => true,
						'flag'        => '',
					),
					'de' => array(
						'code'        => 'de',
						'locale'      => 'de_DE',
						'name'        => 'Deutsch',
						'native_name' => 'Deutsch',
						'direction'   => 'ltr',
						'position'    => 1,
						'active'      => true,
						'flag'        => '',
					),
				),
				'default_language' => 'en',
				'post_type_modes'  => array( 'attachment' => 'linked' ),
				'taxonomy_modes'   => array(),
				'type_backfills'   => array(),
				'type_generations' => array(),
			),
			false
		);

		$entrypoint = WP_PLUGIN_DIR . '/presswow-multilanguage/presswow-multilanguage.php';
		if ( ! is_readable( $entrypoint ) ) {
			throw new RuntimeException( 'The mapped PressWOW Multi-Language entrypoint is unavailable.' );
		}

		require $entrypoint;
		require dirname( __DIR__ ) . '/presswow-socialimage.php';
	}
);

require $wp_phpunit_dir . '/includes/bootstrap.php';

require_once ABSPATH . 'wp-admin/includes/plugin.php';
$pwsocimg_activation = activate_plugin( 'presswow-multilanguage/presswow-multilanguage.php' );
if ( is_wp_error( $pwsocimg_activation ) ) {
	throw new RuntimeException( $pwsocimg_activation->get_error_message() );
}

if ( ! function_exists( 'pwmlang_get_post_language' ) ) {
	throw new RuntimeException( 'PressWOW Multi-Language must be active for the multilingual behavior suite.' );
}
