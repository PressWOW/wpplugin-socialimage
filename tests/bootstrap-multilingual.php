<?php
/**
 * PHPUnit bootstrap for isolated real-provider behavior tests.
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
if ( ! in_array( $pwsocimg_provider, array( 'polylang', 'presswow-multilanguage' ), true ) ) {
	throw new RuntimeException( 'PRESSWOW_MULTILINGUAL_PROVIDER must be polylang or presswow-multilanguage.' );
}

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $pwsocimg_provider ): void {
		if ( 'polylang' === $pwsocimg_provider ) {
			if ( ! defined( 'PLL_ADMIN' ) ) {
				define( 'PLL_ADMIN', true );
			}
			$options                  = get_option( 'polylang', array() );
			$options                  = is_array( $options ) ? $options : array();
			$options['media_support'] = 1;
			update_option( 'polylang', $options, false );
			require WP_PLUGIN_DIR . '/polylang/polylang.php';
		} else {
			update_option(
				'pwmlang_settings',
				array(
					'languages'        => array(
						'en' => array(
							'code' => 'en', 'locale' => 'en_US', 'name' => 'English', 'native_name' => 'English',
							'direction' => 'ltr', 'position' => 0, 'active' => true, 'flag' => '',
						),
						'de' => array(
							'code' => 'de', 'locale' => 'de_DE', 'name' => 'Deutsch', 'native_name' => 'Deutsch',
							'direction' => 'ltr', 'position' => 1, 'active' => true, 'flag' => '',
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
			require WP_PLUGIN_DIR . '/presswow-multilanguage/presswow-multilanguage.php';
		}

		require dirname( __DIR__ ) . '/presswow-socialimage.php';
	}
);

require $wp_phpunit_dir . '/includes/bootstrap.php';

if ( 'presswow-multilanguage' === $pwsocimg_provider ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$pwsocimg_activation = activate_plugin( 'presswow-multilanguage/presswow-multilanguage.php' );
	if ( is_wp_error( $pwsocimg_activation ) ) {
		throw new RuntimeException( $pwsocimg_activation->get_error_message() );
	}
}

$pwsocimg_has_polylang      = function_exists( 'pll_get_post_language' );
$pwsocimg_has_multilanguage = function_exists( 'pwmlang_get_post_language' );
if ( ( 'polylang' === $pwsocimg_provider && ( ! $pwsocimg_has_polylang || $pwsocimg_has_multilanguage ) )
	|| ( 'presswow-multilanguage' === $pwsocimg_provider && ( ! $pwsocimg_has_multilanguage || $pwsocimg_has_polylang ) )
) {
	throw new RuntimeException(
		sprintf(
			'The multilingual behavior suite must load exactly the requested provider (requested=%s, polylang=%s, multilanguage=%s).',
			$pwsocimg_provider,
			$pwsocimg_has_polylang ? 'yes' : 'no',
			$pwsocimg_has_multilanguage ? 'yes' : 'no'
		)
	);
}
