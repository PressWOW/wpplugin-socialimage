<?php
/**
 * PHPUnit bootstrap for PressWOW Social Image integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );

$wp_phpunit_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $wp_phpunit_dir ) {
	$wp_phpunit_dir = getenv( 'WP_PHPUNIT_DIR' );
	if ( ! defined( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
		define( 'WP_TESTS_CONFIG_FILE_PATH', dirname( __DIR__ ) . '/tests/wp-config.php' );
	}
}

if ( ! $wp_phpunit_dir || ! file_exists( $wp_phpunit_dir . '/includes/functions.php' ) ) {
	$wp_phpunit_dir = dirname( __DIR__ ) . '/vendor/wp-phpunit/wp-phpunit';
	if ( ! defined( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
		define( 'WP_TESTS_CONFIG_FILE_PATH', dirname( __DIR__ ) . '/tests/wp-config.php' );
	}
}

require_once $wp_phpunit_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		require dirname( __DIR__ ) . '/presswow-socialimage.php';
	}
);

require $wp_phpunit_dir . '/includes/bootstrap.php';

/**
 * Base test case that isolates the plugin singleton's memoized settings.
 */
abstract class PressWOW_SocialImage_Integration_Test_Case extends WP_UnitTestCase {

	public function tear_down(): void {
		$plugin = PressWOW\SocialImage\Plugin::instance();
		$plugin->clear_pending_auto_generations();

		$settings_repository = $plugin->get_service( 'settings_repository' );
		if ( $settings_repository instanceof PressWOW\SocialImage\Options\Settings_Repository ) {
			$settings_repository->handle_delete( PressWOW\SocialImage\Options\Settings_Repository::OPTION );
		}

		parent::tear_down();
	}

	protected function create_image_attachment( int $post_id ): int {
		$attachment_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post_id );
		$this->assertGreaterThan( 0, $attachment_id );

		return $attachment_id;
	}
}
