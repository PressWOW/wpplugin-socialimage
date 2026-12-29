<?php
/**
 * Plugin entrypoint and autoload smoke tests.
 *
 * Generated kernel and updater contracts live in root scripts/tests/plugin-kernel-test.php.
 *
 * @package PressWOW\SocialImage\Tests\Unit
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PressWOW\SocialImage\Generated\Plugin_Kernel;
use PressWOW\SocialImage\Plugin;

final class Plugin_Boot_Smoke_Test extends TestCase {

	public function test_entrypoint_files_header_and_kernel_delegation_exist(): void {
		$root       = dirname( __DIR__, 3 );
		$entrypoint = $root . '/presswow-socialimage.php';

		self::assertFileExists( $entrypoint );
		self::assertFileExists( $root . '/uninstall.php' );
		self::assertFileExists( $root . '/src/Generated/Plugin_Kernel.php' );

		$source = (string) file_get_contents( $entrypoint );
		self::assertMatchesRegularExpression( '/^\s*\*\s*Plugin Name:\s*PressWOW Social Image\s*$/m', $source );
		self::assertMatchesRegularExpression( '/^\s*\*\s*Text Domain:\s*presswow-socialimage\s*$/m', $source );
		self::assertMatchesRegularExpression( '/^\s*\*\s*Version:\s*([0-9]+\.[0-9]+\.[0-9]+)\s*$/m', $source );
		preg_match( '/^\s*\*\s*Version:\s*([0-9]+\.[0-9]+\.[0-9]+)\s*$/m', $source, $version_match );
		self::assertStringContainsString( "define( 'PWSOCIMG_VERSION', '" . $version_match[1] . "' );", $source );
		self::assertStringContainsString( 'Plugin_Kernel::register_hooks();', $source );
		self::assertStringContainsString( 'Plugin_Kernel::register_lifecycle_hooks( null, null );', $source );
		self::assertStringContainsString( 'init_update_checker', $source );
		self::assertStringNotContainsString( 'function pwsocimg_activate(', $source );
		self::assertStringNotContainsString( 'function pwsocimg_deactivate(', $source );
		self::assertTrue( class_exists( Plugin_Kernel::class ) );
	}

	public function test_plugin_singleton_is_autoloadable(): void {
		$instance = Plugin::instance();

		self::assertInstanceOf( Plugin::class, $instance );
		self::assertSame( $instance, Plugin::instance() );
	}
}
