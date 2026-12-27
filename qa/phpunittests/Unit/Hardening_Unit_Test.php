<?php
/**
 * Unit regression tests for hardening fixes that do not require WordPress DB runtime.
 *
 * @package PressWOW\SocialImage\Tests\Unit
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Plugin;
use PressWOW\SocialImage\REST\REST_Controller_Trait;
use PressWOW\SocialImage\Services\Font_Resolver;
use PressWOW\SocialImage\Services\Shape_Renderer;
use PressWOW\SocialImage\Services\Text_Renderer;

require_once __DIR__ . '/../bootstrap.php';

final class Hardening_Unit_Test extends TestCase {
	private string $plugin_dir;

	protected function setUp(): void {
		$this->plugin_dir = dirname( __DIR__, 3 );
	}

	public function test_uninstall_exits_immediately_without_wp_uninstall_plugin_constant(): void {
		$probe_script = $this->plugin_dir . '/uninstall.php';
		$runner       = sys_get_temp_dir() . '/pwsocimg-uninstall-guard-' . bin2hex( random_bytes( 6 ) ) . '.php';

		$code_body = <<<'PHP'
<?php
declare( strict_types=1 );
function delete_option( string $option ): bool {
	fwrite( STDERR, 'delete_option_called:' . $option );
	exit( 2 );
}
require __UNINSTALL_PATH__;
exit( 0 );
PHP;
		$code_body = str_replace( '__UNINSTALL_PATH__', var_export( $probe_script, true ), $code_body );

		file_put_contents( $runner, $code_body );

		try {
			$output    = array();
			$exit_code = 0;
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $runner ) . ' 2>&1', $output, $exit_code );

			self::assertSame( 0, $exit_code, implode( "\n", $output ) );
			self::assertSame( array(), $output );
		} finally {
			unlink( $runner );
		}
	}

	public function test_uninstall_multisite_iterates_all_sites_and_restores_blog(): void {
		$uninstall_script = $this->plugin_dir . '/uninstall.php';
		$runner           = sys_get_temp_dir() . '/pwsocimg-uninstall-ms-' . bin2hex( random_bytes( 6 ) ) . '.php';

		$code_body = <<<'PHP'
<?php
declare( strict_types=1 );
define( 'WP_UNINSTALL_PLUGIN', 'presswow-socialimage/presswow-socialimage.php' );

class WP_Post {}

$GLOBALS['log'] = array();
$GLOBALS['current_site'] = 1;

function is_multisite(): bool { return true; }
function get_sites( array $args = array() ): array { return array( 1, 2 ); }
function switch_to_blog( int $blog_id ): bool {
	$GLOBALS['current_site'] = $blog_id;
	$GLOBALS['log'][] = 'switch:' . $blog_id;
	return true;
}
function restore_current_blog(): bool {
	$GLOBALS['log'][] = 'restore:' . $GLOBALS['current_site'];
	return true;
}
function delete_option( string $option ): bool {
	$GLOBALS['log'][] = 'delete_option:' . $GLOBALS['current_site'] . ':' . $option;
	return true;
}
function get_posts( array $args = array() ): array { return array(); }
function wp_delete_post( int $post_id, bool $force = false ) { return false; }
function wp_delete_attachment( int $post_id, bool $force = false ) { return false; }
function delete_post_meta_by_key( string $key ): bool {
	$GLOBALS['log'][] = 'delete_meta:' . $GLOBALS['current_site'] . ':' . $key;
	return true;
}
function wp_upload_dir(): array {
	return array( 'basedir' => sys_get_temp_dir() . '/pwsocimg-nonexistent-' . $GLOBALS['current_site'] );
}
function trailingslashit( string $value ): string {
	return rtrim( $value, '/\\' ) . '/';
}

require __UNINSTALL_PATH__;
echo json_encode( $GLOBALS['log'] );
PHP;
		$code_body = str_replace( '__UNINSTALL_PATH__', var_export( $uninstall_script, true ), $code_body );
		file_put_contents( $runner, $code_body );

		try {
			$output    = array();
			$exit_code = 0;
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $runner ) . ' 2>&1', $output, $exit_code );

			self::assertSame( 0, $exit_code, implode( "\n", $output ) );
			$events = json_decode( implode( "\n", $output ), true );
			self::assertIsArray( $events );
			self::assertContains( 'switch:1', $events );
			self::assertContains( 'delete_option:1:pwsocimg_settings', $events );
			self::assertContains( 'restore:1', $events );
			self::assertContains( 'switch:2', $events );
			self::assertContains( 'delete_option:2:pwsocimg_settings', $events );
			self::assertContains( 'restore:2', $events );
		} finally {
			unlink( $runner );
		}
	}

	public function test_has_valid_sfnt_header_accepts_font_magic_bytes_and_rejects_spoofed_files(): void {
		$tmp_dir = sys_get_temp_dir() . '/pwsocimg-sfnt-' . bin2hex( random_bytes( 6 ) );
		self::assertTrue( mkdir( $tmp_dir, 0775, true ) );

		$valid_ttf   = $tmp_dir . '/valid.ttf';
		$apple_ttf   = $tmp_dir . '/apple.ttf';
		$otto_ttf    = $tmp_dir . '/otto.ttf';
		$php_spoof   = $tmp_dir . '/spoof.ttf';
		$png_spoof   = $tmp_dir . '/png.ttf';
		$short_file  = $tmp_dir . '/short.ttf';
		$empty_file  = $tmp_dir . '/empty.ttf';

		file_put_contents( $valid_ttf, "\x00\x01\x00\x00rest_of_font" );
		file_put_contents( $apple_ttf, 'truerest_of_font' );
		file_put_contents( $otto_ttf, 'OTTOrest_of_font' );
		file_put_contents( $php_spoof, '<?php echo "evil";' );
		file_put_contents( $png_spoof, "\x89PNG\r\n\x1a\n" );
		file_put_contents( $short_file, 'abc' );
		file_put_contents( $empty_file, '' );

		try {
			self::assertTrue( Plugin::has_valid_sfnt_header( $this->plugin_dir . '/assets/fonts/Inter-Regular.ttf' ) );
			self::assertTrue( Plugin::has_valid_sfnt_header( $valid_ttf ) );
			self::assertTrue( Plugin::has_valid_sfnt_header( $apple_ttf ) );
			self::assertTrue( Plugin::has_valid_sfnt_header( $otto_ttf ) );

			self::assertFalse( Plugin::has_valid_sfnt_header( $php_spoof ) );
			self::assertFalse( Plugin::has_valid_sfnt_header( $png_spoof ) );
			self::assertFalse( Plugin::has_valid_sfnt_header( $short_file ) );
			self::assertFalse( Plugin::has_valid_sfnt_header( $empty_file ) );
			self::assertFalse( Plugin::has_valid_sfnt_header( $tmp_dir . '/does-not-exist.ttf' ) );
		} finally {
			foreach ( array( $valid_ttf, $apple_ttf, $otto_ttf, $php_spoof, $png_spoof, $short_file, $empty_file ) as $file ) {
				if ( is_file( $file ) ) {
					unlink( $file );
				}
			}
			rmdir( $tmp_dir );
		}
	}

	public function test_shape_and_text_renderers_guard_zero_dimensions_truncate_utf8_and_measure_once(): void {
		$font_path = $this->plugin_dir . '/assets/fonts/Inter-Regular.ttf';
		$resolver  = new class( $font_path ) extends Font_Resolver {
			public function __construct( private string $path ) {}
			public function resolve( string $family, string $weight = 'normal', string $style = 'normal' ): string {
				unset( $family, $weight, $style );
				return $this->path;
			}
		};

		$text_renderer  = new class( $resolver ) extends Text_Renderer {
			public int $measure_calls = 0;

			public function measure_text( string $text, float $font_size, string $font_file ): array {
				++$this->measure_calls;
				return parent::measure_text( $text, $font_size, $font_file );
			}
		};
		$shape_renderer = new Shape_Renderer();
		$canvas         = imagecreatetruecolor( 200, 100 );
		self::assertInstanceOf( \GdImage::class, $canvas );

		// Zero-dimension shapes and text boxes must return cleanly without errors.
		$shape_renderer->render( $canvas, array( 'shapeType' => 'rectangle', 'width' => 0, 'height' => 50 ) );
		$shape_renderer->render( $canvas, array( 'shapeType' => 'circle', 'width' => 50, 'height' => 0 ) );
		$shape_renderer->render( $canvas, array( 'shapeType' => 'line', 'width' => 0, 'height' => 0 ) );
		$text_renderer->render( $canvas, array( 'width' => 0, 'height' => 50, 'fontSize' => 20 ), 'Hello' );
		$text_renderer->render( $canvas, array( 'width' => 100, 'height' => 0, 'fontSize' => 20 ), 'Hello' );
		$text_renderer->render( $canvas, array( 'width' => 100, 'height' => 50, 'fontSize' => 0 ), 'Hello' );
		$text_renderer->render( $canvas, array( 'width' => 100, 'height' => 50, 'fontSize' => 20, 'lineHeight' => 0 ), 'Hello' );
		self::assertSame( array(), $text_renderer->word_wrap( 'Hello world', 0, $font_path, 100 ) );
		self::assertSame( array(), $text_renderer->truncate_to_fit( array( 'Hello' ), 20, 0, 50, $font_path, 100 ) );

		// Multibyte UTF-8 truncation must preserve valid UTF-8 characters.
		$truncated = $text_renderer->truncate_to_fit(
			array( 'Zürich Überschrift — überlang', 'Zweite Zeile' ),
			20.0,
			1.2,
			25,
			$font_path,
			140
		);
		self::assertCount( 1, $truncated );
		self::assertStringEndsWith( '...', $truncated[0] );
		self::assertTrue( mb_check_encoding( $truncated[0], 'UTF-8' ) );

		// Rendering with shadow + center alignment + underline must compute line metrics once (not 3x).
		$text_renderer->measure_calls = 0;
		$text_renderer->render(
			$canvas,
			array(
				'x'              => 10,
				'y'              => 10,
				'width'          => 180,
				'height'         => 80,
				'fontSize'       => 16,
				'textAlign'      => 'center',
				'textDecoration' => 'underline',
				'textShadow'     => true,
			),
			'SingleWord'
		);
		// 1 call in word_wrap() + 1 call in metric calculation (zero duplicate calls for shadow or underline).
		self::assertSame( 2, $text_renderer->measure_calls );
	}

	public function test_rest_controller_trait_never_leaks_exception_details_even_when_wp_debug_is_true(): void {
		$trait_path = $this->plugin_dir . '/src/REST/REST_Controller_Trait.php';
		$error_log  = sys_get_temp_dir() . '/pwsocimg-rest-error-' . bin2hex( random_bytes( 6 ) ) . '.log';
		$runner     = sys_get_temp_dir() . '/pwsocimg-rest-probe-' . bin2hex( random_bytes( 6 ) ) . '.php';

		$code_body = <<<'PHP'
<?php
declare( strict_types=1 );

define( 'WP_DEBUG', true );
ini_set( 'error_log', __ERROR_LOG__ );

class WP_Error {
	public function __construct(
		public string $code,
		public string $message,
		public array $data = array()
	) {}
}

function __( string $text, string $domain = '' ): string {
	return $text;
}

require_once __TRAIT_PATH__;

$controller = new class {
	use PressWOW\SocialImage\REST\REST_Controller_Trait;

	public function trigger(): WP_Error {
		return $this->handle_exception( new RuntimeException( 'TOP_SECRET_SQL_CREDENTIAL' ), 'test_failed' );
	}
};

$err = $controller->trigger();
echo json_encode(
	array(
		'code'    => $err->code,
		'message' => $err->message,
		'status'  => $err->data['status'] ?? 0,
	)
);
PHP;
		$code_body = str_replace(
			array( '__ERROR_LOG__', '__TRAIT_PATH__' ),
			array( var_export( $error_log, true ), var_export( $trait_path, true ) ),
			$code_body
		);
		file_put_contents( $runner, $code_body );

		try {
			$output    = array();
			$exit_code = 0;
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $runner ) . ' 2>&1', $output, $exit_code );

			self::assertSame( 0, $exit_code, implode( "\n", $output ) );
			$decoded = json_decode( implode( "\n", $output ), true );
			self::assertIsArray( $decoded );
			self::assertSame( 'test_failed', $decoded['code'] );
			self::assertSame( 500, $decoded['status'] );
			self::assertStringNotContainsString( 'TOP_SECRET_SQL_CREDENTIAL', $decoded['message'] );
			self::assertStringNotContainsString( '.php', $decoded['message'] );

			self::assertFileExists( $error_log );
			$log_contents = (string) file_get_contents( $error_log );
			self::assertStringContainsString( 'TOP_SECRET_SQL_CREDENTIAL', $log_contents );
		} finally {
			if ( is_file( $runner ) ) {
				unlink( $runner );
			}
			if ( is_file( $error_log ) ) {
				unlink( $error_log );
			}
		}
	}
}
