<?php
/**
 * Subprocess bootstrap probes for the generated plugin kernel and Console updater.
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class Plugin_Structure_Test extends TestCase {
	private string $plugin_dir;

	protected function setUp(): void {
		$this->plugin_dir = dirname( __DIR__, 3 );
	}

	public function test_plugin_bootstrap_loads_console_client_when_requirements_pass_but_composer_is_missing(): void {
		$this->run_bootstrap_probe(
			true,
			'PressWOW Social Image: Please run "composer install" in the plugin directory.',
			'PressWOW Social Image requires the PHP GD extension.'
		);
	}

	public function test_plugin_bootstrap_loads_console_client_when_gd_requirement_fails(): void {
		$this->run_bootstrap_probe(
			false,
			'PressWOW Social Image requires the PHP GD extension.',
			'PressWOW Social Image: Please run "composer install" in the plugin directory.'
		);
	}

	public function test_plugin_bootstrap_fails_safe_when_console_client_is_missing(): void {
		$this->run_bootstrap_probe(
			true,
			'PressWOW Social Image: Please run "composer install" in the plugin directory.',
			'PressWOW Social Image requires the PHP GD extension.',
			false
		);
	}

	private function run_bootstrap_probe( bool $gd_available, string $expected_notice, string $unexpected_notice, bool $include_client = true ): void {
		$fixture   = sys_get_temp_dir() . '/pwsocimg-bootstrap-' . bin2hex( random_bytes( 6 ) );
		$generated = $fixture . '/src/Generated';

		self::assertTrue( mkdir( $generated, 0775, true ) );
		$entry = file_get_contents( $this->get_main_plugin_file() );
		self::assertIsString( $entry );
		$entry = str_replace(
			"if ( extension_loaded( 'gd' ) ) {",
			$gd_available ? 'if ( true ) {' : 'if ( false ) {',
			$entry,
			$replacements
		);
		self::assertSame( 1, $replacements, 'The fixture must force exactly one GD availability branch.' );
		self::assertIsInt( file_put_contents( $fixture . '/presswow-socialimage.php', $entry ) );
		self::assertTrue( copy( $this->plugin_dir . '/src/Generated/Plugin_Kernel.php', $generated . '/Plugin_Kernel.php' ) );
		if ( $include_client ) {
			self::assertTrue( copy( $this->plugin_dir . '/src/Generated/Console_Update_Client.php', $generated . '/Console_Update_Client.php' ) );
		}

		$probe = <<<'PHP'
<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
$wp_version         = '7.2';
$GLOBALS['actions'] = array();
$GLOBALS['filters'] = array();
$expected_notice    = __EXPECTED_NOTICE__;
$unexpected_notice  = __UNEXPECTED_NOTICE__;
$include_client     = __INCLUDE_CLIENT__;

function plugin_dir_path( string $file ): string { return dirname( $file ) . '/'; }
function plugin_dir_url( string $file ): string { return ''; }
function plugin_basename( string $file ): string { return 'presswow-socialimage/' . basename( $file ); }
function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
	$GLOBALS['actions'][ $hook ][] = array( $callback, $priority, $accepted_args );
}
function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void { $GLOBALS['filters'][ $hook ] = array( $callback, $priority, $accepted_args ); }
function register_activation_hook( string $file, callable $callback ): void {}
function register_deactivation_hook( string $file, callable $callback ): void {}
function __( string $message, string $domain = '' ): string { return $message; }
function esc_html( string $message ): string { return $message; }
function esc_html__( string $message, string $domain = '' ): string { return $message; }
$GLOBALS['flush_rewrite_calls'] = 0;
function flush_rewrite_rules(): void {
	++$GLOBALS['flush_rewrite_calls'];
}

require __DIR__ . '/presswow-socialimage.php';
foreach ( array( 'plugins_loaded', 'init' ) as $hook ) {
	usort( $GLOBALS['actions'][ $hook ], static fn ( array $left, array $right ): int => $left[1] <=> $right[1] );
	foreach ( $GLOBALS['actions'][ $hook ] as $registration ) {
		$registration[0]();
	}
}

pwsocimg_activate();
pwsocimg_deactivate();

ob_start();
foreach ( $GLOBALS['actions']['admin_notices'] ?? array() as $registration ) {
	$registration[0]();
}
$notices = (string) ob_get_clean();

$client_loaded = class_exists( PressWOW\SocialImage\Generated\Console_Update_Client::class, false );
$has_updater_filters = isset( $GLOBALS['filters']['update_plugins_console.presswow.com'] )
	&& isset( $GLOBALS['filters']['plugins_api'] )
	&& isset( $GLOBALS['filters']['upgrader_pre_download'] );
$no_updater_filters = ! isset( $GLOBALS['filters']['update_plugins_console.presswow.com'] )
	&& ! isset( $GLOBALS['filters']['plugins_api'] )
	&& ! isset( $GLOBALS['filters']['upgrader_pre_download'] );
$no_early_font_filters = ! isset( $GLOBALS['filters']['upload_mimes'] )
	&& ! isset( $GLOBALS['filters']['wp_check_filetype_and_ext'] );

$client_ok = $include_client
	? ( $client_loaded && 4 === count( $GLOBALS['filters'] ) && $has_updater_filters )
	: ( ! $client_loaded && 1 === count( $GLOBALS['filters'] ) && $no_updater_filters );

exit(
	! file_exists( __DIR__ . '/vendor/autoload.php' )
	&& $client_ok
	&& $no_early_font_filters
	&& 0 === $GLOBALS['flush_rewrite_calls']
	&& str_contains( $notices, $expected_notice )
	&& ! str_contains( $notices, $unexpected_notice )
		? 0
		: 1
);
PHP;
		$probe = str_replace(
			array( '__EXPECTED_NOTICE__', '__UNEXPECTED_NOTICE__', '__INCLUDE_CLIENT__' ),
			array( var_export( $expected_notice, true ), var_export( $unexpected_notice, true ), var_export( $include_client, true ) ),
			$probe
		);

		try {
			self::assertIsInt( file_put_contents( $fixture . '/probe.php', $probe ) );
			$output = array();
			$code   = 0;
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $fixture . '/probe.php' ) . ' 2>&1', $output, $code );

			self::assertSame( 0, $code, implode( "\n", $output ) );
		} finally {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $fixture, \FilesystemIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $iterator as $entry ) {
				$entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
			}
			rmdir( $fixture );
		}
	}

	private function get_main_plugin_file(): string {
		$php_files = glob( $this->plugin_dir . '/*.php' );

		self::assertIsArray( $php_files );

		$plugin_files = array_filter(
			$php_files,
			static function ( string $file ): bool {
				$contents = file_get_contents( $file );

				return is_string( $contents ) && str_contains( $contents, 'Plugin Name:' );
			}
		);

		self::assertCount( 1, $plugin_files );

		return reset( $plugin_files );
	}
}
